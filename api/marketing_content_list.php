<?php
// api/marketing_content_list.php
ob_start();
header('Content-Type: application/json');

try {
    // เชื่อมต่อฐานข้อมูล
    require_once __DIR__ . '/../includes/config.php';
    require_once __DIR__ . '/../includes/db.php';
    require_once __DIR__ . '/../includes/functions.php';
    
    // ตรวจสอบสิทธิ์ผู้ใช้งาน
    requireApiLogin();
    
    // ตรวจสอบ Class Database (เผื่อกรณีใช้รูปแบบ Singleton)
    if (!class_exists('Database') && file_exists(__DIR__ . '/../includes/classes/Database.php')) {
        require_once __DIR__ . '/../includes/classes/Database.php';
    }
    
    // รับ Connection PDO
    // ปรับตามรูปแบบที่คุณใช้งานจริง (บางคนใช้ $pdo = dbConnect(); หรือ $pdo = Database::getInstance()->getConnection();)
    // ตรงนี้ใช้ตามไฟล์เดิมที่คุณส่งมา
    $pdo = Database::getInstance()->getConnection();

    // 1. รับค่า Parameters
    $search = $_GET['search'] ?? '';
    $contentType = $_GET['content_type'] ?? '';
    $platform = $_GET['platform'] ?? ''; // (NEW) รับค่า Platform
    $status = $_GET['status'] ?? '';     // (NEW) รับค่า Status มาด้วย
    
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';
    $filterMode = $_GET['filter_mode'] ?? ''; // รับค่าโหมดกรอง
    
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
    $sortBy = $_GET['sort_by'] ?? 'publish_date';
    $sortOrder = strtoupper($_GET['sort_order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

    // Whitelist Sort
    $allowedSorts = ['publish_date', 'content_type', 'topic', 'status', 'created_at', 'platform'];
    if (!in_array($sortBy, $allowedSorts)) $sortBy = 'publish_date';

    // 2. สร้างเงื่อนไข SQL
    $whereClauses = ["1=1"]; // Default true
    $params = [];

    // (NEW) Logic สำหรับ Tab "รออัปเดตผลลัพธ์" (pending_update)
    if ($filterMode === 'pending_update') {
        // หางานที่สถานะ Done + เก่ากว่า 7 วัน + ยังไม่มี Views (เป็น 0 หรือ NULL)
        $sevenDaysAgo = date('Y-m-d', strtotime('-7 days'));
        
        $whereClauses[] = "status = 'done'";
        $whereClauses[] = "publish_date <= :seven_days_ago";
        $whereClauses[] = "(metric_views IS NULL OR metric_views = 0)"; // ครอบคลุมทั้ง NULL และ 0
        
        $params[':seven_days_ago'] = $sevenDaysAgo;
    }

    // --- Filter: Search ---
    if (!empty($search)) {
        $whereClauses[] = "(topic LIKE :search OR responsible_person LIKE :search OR content_category LIKE :search)";
        $params[':search'] = "%$search%";
    }

    // --- Filter: Content Type ---
    if (!empty($contentType)) {
        $whereClauses[] = "content_type = :content_type";
        $params[':content_type'] = $contentType;
    }

    // --- Filter: Platform (ส่วนที่เพิ่มใหม่) ---
    if (!empty($platform)) {
        $whereClauses[] = "platform = :platform";
        $params[':platform'] = $platform;
    }

    // --- Filter: Status ---
    // กรอง Status ปกติ (ถ้าไม่ใช่โหมด pending_update เพราะโหมดนั้นบังคับ status='done' ไปแล้ว)
    if (!empty($status) && $filterMode !== 'pending_update') {
        $whereClauses[] = "status = :status";
        $params[':status'] = $status;
    }
    
    // --- Filter: Date Range ---
    // ใช้เฉพาะเมื่อไม่ใช่โหมด pending_update (เพราะโหมดนั้นดูย้อนหลังทั้งหมด)
    if ($filterMode !== 'pending_update') {
        if (!empty($dateFrom)) {
            $whereClauses[] = "publish_date >= :date_from";
            $params[':date_from'] = $dateFrom;
        }
        if (!empty($dateTo)) {
            $whereClauses[] = "publish_date <= :date_to";
            $params[':date_to'] = $dateTo;
        }
    }

    $whereSql = implode(' AND ', $whereClauses);

    // 3. Count Total Records (สำหรับ Pagination)
    $countSql = "SELECT COUNT(*) FROM marketing_contents WHERE $whereSql";
    $stmt = $pdo->prepare($countSql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->execute();
    $totalRecords = $stmt->fetchColumn();

    // 4. Query Data
    $offset = ($page - 1) * $limit;
    $sql = "SELECT * FROM marketing_contents 
            WHERE $whereSql 
            ORDER BY $sortBy $sortOrder 
            LIMIT :limit OFFSET :offset";
    
    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    
    $stmt->execute();
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 5. ส่งผลลัพธ์กลับ
    if (ob_get_length()) ob_clean();
    echo json_encode([
        'success' => true,
        'totalRecords' => (int)$totalRecords,
        'page' => $page,
        'limit' => $limit,
        'totalPages' => ceil($totalRecords / $limit),
        'data' => $data
    ]);

} catch (Exception $e) {
    if (ob_get_length()) ob_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>