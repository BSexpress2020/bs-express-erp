<?php
// Migration: เพิ่มคอลัมน์ rate_at_confirm ใน odometer_queue
// เพื่อ "ล็อกเรทน้ำมัน ณ ตอนยืนยัน" — รายการที่ยืนยันแล้วจะไม่เปลี่ยนค่าน้ำมันแม้จะตั้งเรทใหม่ทีหลัง
// idempotent: เช็กก่อนว่ามีคอลัมน์แล้วหรือยัง
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $cols = $db->query("PRAGMA table_info(odometer_queue)")->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('rate_at_confirm', $cols, true)) {
        $db->exec("ALTER TABLE odometer_queue ADD COLUMN rate_at_confirm REAL");
        echo "เพิ่มคอลัมน์ rate_at_confirm แล้ว\n";
    } else {
        echo "มีคอลัมน์ rate_at_confirm อยู่แล้ว (ข้าม)\n";
    }
    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
