<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/marketing_content_import.php
ini_set('display_errors', 0);
ob_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

try {

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('กรุณาเลือกไฟล์ที่ถูกต้อง');
    }

    $file = $_FILES['import_file']['tmp_name'];
    $handle = fopen($file, "r");
    
    if (!$handle) throw new Exception('ไม่สามารถอ่านไฟล์ได้');

    // อ่าน BOM (Byte Order Mark) สำหรับไฟล์ CSV ภาษาไทย (UTF-8)
    $bom = fread($handle, 3);
    if ($bom != "\xEF\xBB\xBF") {
        rewind($handle); // ถ้าไม่มี BOM ให้ถอยกลับไปเริ่มอ่านใหม่
    }

    $pdo = Database::getInstance()->getConnection();
    $pdo->beginTransaction();

    // ข้ามบรรทัดแรก (Header)
    fgetcsv($handle);

    $importedCount = 0;
    $sql = "INSERT INTO marketing_contents (
                publish_date, content_type, topic, content_category, content_detail, 
                content_link, responsible_person, platform, status,
                metric_views, metric_followers, metric_comments, metric_saves, metric_likes, metric_shares,
                created_at, updated_at
            ) VALUES (
                :date, :type, :topic, :cat, :detail, 
                :link, :person, :plat, :status,
                :views, :followers, :comments, :saves, :likes, :shares,
                NOW(), NOW()
            )";
    
    // ปรับ SQL สำหรับ SQLite (ใช้ datetime('now')) หรือ MySQL (ใช้ NOW())
    // เพื่อความชัวร์ใช้ PHP date
    $now = date('Y-m-d H:i:s');
    $sql = str_replace(['NOW()'], ["'$now'"], $sql);

    $stmt = $pdo->prepare($sql);

    while (($row = fgetcsv($handle, 10000, ",")) !== FALSE) {
        // ตรวจสอบจำนวนคอลัมน์ (ต้องมีอย่างน้อยตาม Template)
        // ลำดับ: Date, Type, Topic, Category, Detail, Link, Person, Platform, Status, Views, Followers, Likes, Comments, Saves, Shares
        if (count($row) < 3) continue; // ข้ามแถวว่าง

        // Mapping ข้อมูล (ป้องกัน index undefined)
        $date = !empty($row[0]) ? date('Y-m-d', strtotime(str_replace('/', '-', $row[0]))) : date('Y-m-d');
        $type = strtolower(trim($row[1] ?? 'post'));
        $topic = trim($row[2] ?? 'No Topic');
        
        // ถ้าไม่มีหัวข้อ ให้ข้าม
        if (empty($topic)) continue;

        // ตรวจสอบ Type ให้ถูกต้อง
        if (!in_array($type, ['video', 'post', 'short'])) $type = 'post';

        $params = [
            ':date' => $date,
            ':type' => $type,
            ':topic' => $topic,
            ':cat' => trim($row[3] ?? ''),
            ':detail' => trim($row[4] ?? ''),
            ':link' => trim($row[5] ?? ''),
            ':person' => trim($row[6] ?? ''),
            ':plat' => trim($row[7] ?? ''),
            ':status' => strtolower(trim($row[8] ?? 'draft')),
            ':views' => (int)str_replace(',', '', $row[9] ?? 0),
            ':followers' => (int)str_replace(',', '', $row[10] ?? 0),
            ':likes' => (int)str_replace(',', '', $row[11] ?? 0),
            ':comments' => (int)str_replace(',', '', $row[12] ?? 0),
            ':saves' => (int)str_replace(',', '', $row[13] ?? 0),
            ':shares' => (int)str_replace(',', '', $row[14] ?? 0)
        ];

        $stmt->execute($params);
        $importedCount++;
    }

    fclose($handle);
    $pdo->commit();

    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => true, 'imported_count' => $importedCount]);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    if (ob_get_length()) ob_clean();
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}