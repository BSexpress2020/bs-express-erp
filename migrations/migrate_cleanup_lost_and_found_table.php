<?php
// Migration: Clean up lost_and_found recovery table
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Check if table exists
    $stmt = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='lost_and_found'");
    $exists = $stmt->fetch();
    $stmt->closeCursor(); // Close the cursor to release schema read locks in SQLite

    if (!$exists) {
        echo "ตาราง lost_and_found ไม่มีอยู่แล้วหรือถูกลบไปแล้ว\n";
        exit;
    }

    $db->exec("DROP TABLE lost_and_found");
    echo "สำเร็จ: ลบตาราง lost_and_found เรียบร้อยแล้ว\n";

} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
