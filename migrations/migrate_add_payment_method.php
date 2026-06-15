<?php
// Migration: Add payment_method column to insurance_purchases
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $columns = $db->query("PRAGMA table_info(insurance_purchases)")->fetchAll(PDO::FETCH_ASSOC);
    $columnNames = array_column($columns, 'name');

    if (in_array('payment_method', $columnNames)) {
        echo "คอลัมน์ payment_method มีอยู่แล้ว\n";
        exit;
    }

    $db->exec("ALTER TABLE insurance_purchases ADD COLUMN payment_method VARCHAR(100) DEFAULT 'cash'");
    echo "สำเร็จ: เพิ่มคอลัมน์ payment_method ลงในตาราง insurance_purchases\n";

} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
