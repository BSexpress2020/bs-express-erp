<?php
// Migration: Add missing performance indexes
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "กำลังสร้างดัชนีประสิทธิภาพ (Performance Indexes)...\n";

    // 1. Index on customer_locations(customer_id)
    $db->exec("CREATE INDEX IF NOT EXISTS idx_customer_locations_customer_id ON customer_locations(customer_id)");
    echo "✓ สร้าง Index idx_customer_locations_customer_id สำเร็จ\n";

    // 2. Index on customers(phone)
    $db->exec("CREATE INDEX IF NOT EXISTS idx_customers_phone ON customers(phone)");
    echo "✓ สร้าง Index idx_customers_phone สำเร็จ\n";

    // 3. Index on customers(contact_name)
    $db->exec("CREATE INDEX IF NOT EXISTS idx_customers_contact_name ON customers(contact_name)");
    echo "✓ สร้าง Index idx_customers_contact_name สำเร็จ\n";

    echo "เสร็จสิ้น: การสร้างดัชนีประสิทธิภาพฐานข้อมูลสำเร็จเรียบร้อย\n";

} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
