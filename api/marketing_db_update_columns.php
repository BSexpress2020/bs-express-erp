<?php
// api/marketing_db_update_columns.php
// รันไฟล์นี้ 1 ครั้งเพื่อเพิ่มคอลัมน์ที่ขาดหายไป
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// ตรวจสอบสิทธิ์ Admin
requireApiLogin();
$currentUser = getCurrentUser();
if (($currentUser['role'] ?? '') !== 'admin') {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Forbidden: Admin access required.']);
    exit;
}

// *** เพิ่มบรรทัดนี้: เรียกใช้ไฟล์ Class Database ***
if (file_exists(__DIR__ . '/../includes/classes/Database.php')) {
    require_once __DIR__ . '/../includes/classes/Database.php';
}

echo "<h2>กำลังตรวจสอบและอัปเดตโครงสร้างฐานข้อมูล...</h2>";

try {
    // ตรวจสอบวิธีการเชื่อมต่อฐานข้อมูล
    if (class_exists('Database')) {
        $pdo = Database::getInstance()->getConnection();
    } elseif (isset($pdo) && $pdo instanceof PDO) {
        // ใช้ตัวแปร $pdo ที่อาจจะมาจาก db.php โดยตรง
    } else {
        throw new Exception("ไม่พบการเชื่อมต่อฐานข้อมูล (Database Class not found and \$pdo variable not set)");
    }
    
    // รายชื่อคอลัมน์ใหม่ที่ต้องการเพิ่ม
    $columnsToAdd = [
        "content_link TEXT NULL",
        "metric_views INTEGER DEFAULT 0",
        "metric_followers INTEGER DEFAULT 0",
        "metric_comments INTEGER DEFAULT 0",
        "metric_saves INTEGER DEFAULT 0",
        "metric_likes INTEGER DEFAULT 0",
        "metric_shares INTEGER DEFAULT 0"
    ];

    foreach ($columnsToAdd as $columnDef) {
        // แยกชื่อคอลัมน์เพื่อตรวจสอบ
        $colName = explode(' ', $columnDef)[0];
        
        try {
            // คำสั่ง ALTER TABLE สำหรับ SQLite (และ MySQL ส่วนใหญ่)
            $sql = "ALTER TABLE marketing_contents ADD COLUMN $columnDef";
            $pdo->exec($sql);
            echo "<p style='color: green;'>✔ เพิ่มคอลัมน์ <strong>$colName</strong> สำเร็จ</p>";
        } catch (PDOException $e) {
            // ถ้า Error แปลว่ามีคอลัมน์นี้อยู่แล้ว หรือไม่รองรับ
            if (strpos($e->getMessage(), 'duplicate column') !== false || strpos($e->getMessage(), 'already exists') !== false) {
                echo "<p style='color: orange;'>• คอลัมน์ <strong>$colName</strong> มีอยู่แล้ว (ข้าม)</p>";
            } else {
                echo "<p style='color: red;'>✘ ไม่สามารถเพิ่ม <strong>$colName</strong>: " . $e->getMessage() . "</p>";
            }
        }
    }

    echo "<hr><h3>เสร็จสิ้น! คุณสามารถกลับไปใช้งานหน้า Content Plan ได้แล้ว</h3>";
    echo "<a href='../pages/marketing_content.php'>กลับไปหน้าจัดการคอนเทนต์</a>";

} catch (Exception $e) {
    echo "<h3>Error: " . $e->getMessage() . "</h3>";
}