<?php
// Migration: ตารางเรทราคาน้ำมันต่อกิโลเมตร (fuel_rate) สำหรับคำนวณค่าน้ำมันสายส่ง
// คำนวณ: (ไมล์ปลายทาง − ไมล์ต้นทาง) กม. × rate_per_km = ค่าน้ำมัน
// เก็บเป็นประวัติรายแถว (มี effective_date) เพื่ออ้างราคา ณ วันนั้นได้ — อ่านแถว effective_date ล่าสุด <= วันที่
// idempotent: CREATE TABLE IF NOT EXISTS. ไม่ seed ตัวเลข (เรทจริงให้ผู้ใช้ตั้งเองในหน้าจอ)
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $db->exec(
        "CREATE TABLE IF NOT EXISTS fuel_rate (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            rate_per_km    REAL NOT NULL,
            effective_date DATE NOT NULL,
            note           TEXT,
            created_by      INTEGER,
            created_at     DATETIME DEFAULT CURRENT_TIMESTAMP
        )"
    );
    $db->exec("CREATE INDEX IF NOT EXISTS idx_fuel_rate_effective ON fuel_rate(effective_date DESC)");

    echo "fuel_rate: ตารางพร้อมใช้งาน (ยังไม่ตั้งเรท — ตั้งในหน้าค่าน้ำมันสายส่ง)\n";
    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
