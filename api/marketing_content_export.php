<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/marketing_content_export.php

// ปิดการแสดง error เพื่อไม่ให้ปนไปกับไฟล์ CSV
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

try {
    $pdo = Database::getInstance()->getConnection();

    // 1. รับค่า Parameters (เหมือนกับ list api แต่ไม่มี pagination)
    $search = $_GET['search'] ?? '';
    $contentType = $_GET['content_type'] ?? '';
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';
    
    $sortBy = $_GET['sort_by'] ?? 'publish_date';
    $sortOrder = strtoupper($_GET['sort_order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

    // Whitelist Sort Columns
    $allowedSorts = ['publish_date', 'content_type', 'topic', 'status', 'created_at'];
    if (!in_array($sortBy, $allowedSorts)) $sortBy = 'publish_date';

    // 2. สร้างเงื่อนไข SQL
    $whereClauses = [];
    $params = [];

    if (!empty($search)) {
        $whereClauses[] = "(topic LIKE :search OR responsible_person LIKE :search OR content_category LIKE :search)";
        $params[':search'] = "%$search%";
    }
    if (!empty($contentType)) {
        $whereClauses[] = "content_type = :content_type";
        $params[':content_type'] = $contentType;
    }
    if (!empty($dateFrom)) {
        $whereClauses[] = "publish_date >= :date_from";
        $params[':date_from'] = $dateFrom;
    }
    if (!empty($dateTo)) {
        $whereClauses[] = "publish_date <= :date_to";
        $params[':date_to'] = $dateTo;
    }

    $whereSql = '';
    if (count($whereClauses) > 0) {
        $whereSql = 'WHERE ' . implode(' AND ', $whereClauses);
    }

    // 3. ดึงข้อมูล (ไม่จำกัด Limit หรือจำกัดไว้สูงๆ)
    $sql = "SELECT * FROM marketing_contents 
            $whereSql 
            ORDER BY $sortBy $sortOrder";
    
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->execute();
    
    // 4. ตั้งค่า Header สำหรับดาวน์โหลดไฟล์ CSV
    $filename = "content_plan_export_" . date('Y-m-d_His') . ".csv";
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    // เปิด Output Stream
    $output = fopen('php://output', 'w');

    // เขียน BOM สำหรับ UTF-8 (เพื่อให้ Excel เปิดภาษาไทยได้ถูกต้อง)
    fputs($output, "\xEF\xBB\xBF");

    // 5. เขียนหัวตาราง
    $headers = [
        'ID',
        'วันที่เผยแพร่',
        'ประเภท',
        'หมวดหมู่',
        'หัวข้อ (Topic)',
        'รายละเอียด',
        'ลิงก์',
        'ผู้รับผิดชอบ',
        'แพลตฟอร์ม',
        'สถานะ',
        'ยอดคนดู (Views)',
        'ผู้ติดตาม (Followers)',
        'คอมเมนต์',
        'กดบันทึก (Saves)',
        'ไลค์ (Likes)',
        'แชร์ (Shares)',
        'วันที่สร้าง'
    ];
    // FIX: เพิ่มพารามิเตอร์ escape (ตัวที่ 5) เป็น "\\" เพื่อรองรับ PHP 8.1+ และป้องกัน error
    fputcsv($output, $headers, ",", "\"", "\\");

    // 6. วนลูปเขียนข้อมูล
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        // แปลงสถานะเป็นภาษาไทยให้อ่านง่าย
        $statusLabel = $row['status'];
        if ($row['status'] == 'done') $statusLabel = 'ทำแล้ว';
        elseif ($row['status'] == 'not_started') $statusLabel = 'ยังไม่ได้ทำ';
        elseif ($row['status'] == 'todo') $statusLabel = 'ที่ต้องทำ';

        // แปลงประเภทเป็นภาษาไทย
        $typeLabel = $row['content_type'];
        if ($row['content_type'] == 'video') $typeLabel = 'วิดีโอ';
        elseif ($row['content_type'] == 'post') $typeLabel = 'โพสต์';
        elseif ($row['content_type'] == 'short') $typeLabel = 'Shot วิดีโอ';

        $lineData = [
            $row['id'],
            $row['publish_date'],
            $typeLabel,
            $row['content_category'],
            $row['topic'],
            $row['content_detail'],
            $row['content_link'],
            $row['responsible_person'],
            $row['platform'],
            $statusLabel,
            $row['metric_views'],
            $row['metric_followers'],
            $row['metric_comments'],
            $row['metric_saves'],
            $row['metric_likes'],
            $row['metric_shares'],
            $row['created_at']
        ];
        // FIX: เพิ่มพารามิเตอร์ escape ให้ครบถ้วน
        fputcsv($output, $lineData, ",", "\"", "\\");
    }

    fclose($output);
    exit;

} catch (Exception $e) {
    exit("Error exporting data: " . $e->getMessage());
}
?>