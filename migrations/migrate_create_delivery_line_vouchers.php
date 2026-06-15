<?php
// Migration: ตารางใบสำคัญจ่ายสายส่ง (ออกต่อใบคุม PK3)
// - delivery_line_vouchers (header): 1 ใบต่อ 1 ใบคุม PK3, packing_no UNIQUE = กันออกซ้ำ
// - delivery_line_voucher_items (lines): รายการค่าใช้จ่ายในใบ
// idempotent (CREATE TABLE IF NOT EXISTS)
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $db->exec("
        CREATE TABLE IF NOT EXISTS delivery_line_vouchers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            voucher_no   TEXT NOT NULL UNIQUE,
            packing_no   TEXT NOT NULL UNIQUE,            -- เลขใบคุม PK3 (กันออกซ้ำ)
            driver_name  TEXT NOT NULL DEFAULT '',        -- ชื่อสายส่ง (ตัดเลขท้าย)
            driver_raw   TEXT NOT NULL DEFAULT '',        -- ข้อความสายส่งเต็มจาก Excel
            finish_date  DATE,                            -- วันที่ Finish ใบคุม
            gross_amount REAL NOT NULL DEFAULT 0,         -- รวมก่อนหัก
            withholding  REAL NOT NULL DEFAULT 0,         -- ภงด.หัก ณ ที่จ่าย (ค่าติดลบ)
            net_amount   REAL NOT NULL DEFAULT 0,         -- ยอดจ่ายสุทธิ
            status       TEXT NOT NULL DEFAULT 'issued',  -- issued | void
            created_by   INTEGER,
            created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at   DATETIME
        )
    ");

    $db->exec("
        CREATE TABLE IF NOT EXISTS delivery_line_voucher_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            voucher_id   INTEGER NOT NULL,
            line_no      INTEGER NOT NULL DEFAULT 1,
            expense_type TEXT NOT NULL DEFAULT '',        -- ประเภทที่จัดหมวดแล้ว
            expense_text TEXT NOT NULL DEFAULT '',        -- ข้อความรายการดิบ
            amount       REAL NOT NULL DEFAULT 0,
            FOREIGN KEY (voucher_id) REFERENCES delivery_line_vouchers(id) ON DELETE CASCADE
        )
    ");

    $db->exec("CREATE INDEX IF NOT EXISTS idx_dlv_packing ON delivery_line_vouchers(packing_no)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_dlv_items_voucher ON delivery_line_voucher_items(voucher_id)");

    echo "OK: created delivery_line_vouchers + delivery_line_voucher_items\n";
} catch (Throwable $e) {
    die('Migration failed: ' . $e->getMessage());
}
