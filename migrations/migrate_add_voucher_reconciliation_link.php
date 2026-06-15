<?php
// Migration: ผูกใบสำคัญจ่ายสายส่ง → รายการรับ-จ่ายรายวัน (journal_reconciliation)
// เพิ่ม reconciliation_id ใน delivery_line_vouchers เพื่อรู้ว่าโพสต์เข้าบัญชีแล้ว (กันโพสต์ซ้ำ)
// idempotent
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $cols = array_column($db->query("PRAGMA table_info(delivery_line_vouchers)")->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('reconciliation_id', $cols, true)) {
        $db->exec("ALTER TABLE delivery_line_vouchers ADD COLUMN reconciliation_id INTEGER");
        echo "OK: added delivery_line_vouchers.reconciliation_id\n";
    } else {
        echo "skip: reconciliation_id already exists\n";
    }
} catch (Throwable $e) {
    die('Migration failed: ' . $e->getMessage());
}
