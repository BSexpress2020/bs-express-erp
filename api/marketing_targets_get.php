<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/marketing_targets_get.php
ob_start(); // ป้องกัน Warning/Notice หลุดไปทำลาย JSON
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

try {
    $pdo = Database::getInstance()->getConnection();

    // รับค่าเดือนที่ต้องการดึงข้อมูล
    $month = $_GET['month'] ?? date('Y-m');

    $sql = "SELECT metric_key, target_value FROM marketing_targets WHERE target_month = :month";
    
    // ลอง Query ข้อมูล
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':month' => $month]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $ex) {
        // เช็คว่า Error เกิดจากไม่มีตารางหรือไม่ (รองรับทั้ง SQLite และ MySQL)
        $msg = strtolower($ex->getMessage());
        if (strpos($msg, 'no such table') !== false || strpos($msg, 'doesn\'t exist') !== false) {
            
            // สร้างตารางให้อัตโนมัติ (เน้น Syntax SQLite เป็นหลักตามบริบทเดิม)
            $createSql = "CREATE TABLE IF NOT EXISTS marketing_targets (
                id INTEGER PRIMARY KEY AUTOINCREMENT, 
                target_month VARCHAR(10) NOT NULL,
                metric_key VARCHAR(50) NOT NULL,
                target_value REAL DEFAULT 0,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT uq_target UNIQUE (target_month, metric_key)
            )";
            
            // หมายเหตุ: หากใช้ MySQL บน NAS อาจต้องแก้ 'INTEGER PRIMARY KEY AUTOINCREMENT' เป็น 'INT AUTO_INCREMENT PRIMARY KEY'
            
            $pdo->exec($createSql);
            
            // ลอง Query ใหม่อีกครั้งหลังสร้างตาราง
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':month' => $month]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            throw $ex; // ถ้าเป็น Error อื่น ให้โยนต่อไป
        }
    }

    // จัดรูปแบบข้อมูลให้เป็น Key-Value Pair เพื่อง่ายต่อการใช้งานใน JS
    // ตัวอย่าง output: { "facebook_views": 1000, "tiktok_likes": 500 }
    $data = [];
    if ($rows) {
        foreach ($rows as $row) {
            $data[$row['metric_key']] = $row['target_value'];
        }
    }

    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => true, 'data' => $data]);

} catch (Exception $e) {
    if (ob_get_length()) ob_clean();
    // ส่ง 200 OK แต่ success=false เพื่อให้ Client อ่าน error msg ได้ง่ายขึ้น ไม่ติดแดงที่ Console
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>