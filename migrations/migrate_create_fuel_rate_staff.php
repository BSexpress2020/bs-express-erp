<?php
// Migration: ตารางเรทน้ำมันราย "พนักงานสายส่ง" (= 1 คน/1 คัน) แบบเก็บประวัติมีวันมีผล
// ใช้คู่กับ fuel_rate (เรทรวม) — ถ้าคันไหนมีเรทเฉพาะ ใช้เรทเฉพาะ ไม่งั้น fallback เรทรวม
// อ่านแถว effective_date ล่าสุด <= วันที่ ของ delivery_staff_id นั้น
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $db->exec(
        "CREATE TABLE IF NOT EXISTS fuel_rate_staff (
            id                INTEGER PRIMARY KEY AUTOINCREMENT,
            delivery_staff_id INTEGER NOT NULL,
            rate_per_km       REAL NOT NULL,
            effective_date    DATE NOT NULL,
            note              TEXT,
            created_by        INTEGER,
            created_at        DATETIME DEFAULT CURRENT_TIMESTAMP
        )"
    );
    $db->exec("CREATE INDEX IF NOT EXISTS idx_fuel_rate_staff ON fuel_rate_staff(delivery_staff_id, effective_date DESC)");

    echo "fuel_rate_staff: ตารางพร้อมใช้งาน\n";
    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
