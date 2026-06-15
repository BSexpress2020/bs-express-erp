<?php
// Migration: รองรับเฟส 2 ของระบบอ่านเลขไมล์ — เชื่อม LINE OA
//   1) app_settings        — key/value เก็บค่าตั้งค่าระบบ (ใช้เก็บ token/secret ของ LINE OA)
//   2) line_staff_map       — แมป LINE userId ของคนขับ → delivery_staff (จับคู่อัตโนมัติตามผู้ส่ง)
//   3) odometer_queue       — คิวรูปเลขไมล์ที่บอทดึงมา รอบัญชีตรวจ/ยืนยันก่อนลงค่าใช้จ่าย
// idempotent: CREATE TABLE IF NOT EXISTS ทั้งหมด ไม่ seed ข้อมูล
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1) ตารางค่าตั้งค่าระบบแบบ key/value (เก็บ LINE channel token/secret ฯลฯ)
    $db->exec(
        "CREATE TABLE IF NOT EXISTS app_settings (
            setting_key   TEXT PRIMARY KEY,
            setting_value TEXT,
            updated_at    DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_by    INTEGER
        )"
    );

    // 2) แมป LINE userId → พนักงานสายส่ง (delivery_staff)
    $db->exec(
        "CREATE TABLE IF NOT EXISTS line_staff_map (
            id                INTEGER PRIMARY KEY AUTOINCREMENT,
            line_user_id      TEXT NOT NULL UNIQUE,
            delivery_staff_id INTEGER,
            display_name      TEXT,
            created_at        DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME DEFAULT CURRENT_TIMESTAMP
        )"
    );

    // 3) คิวรูปเลขไมล์รอตรวจ
    //    image_data = base64/data-URL ของรูปมิเตอร์ (เก็บในฐานข้อมูล ไม่วางใน web root — ปลอดภัย)
    //    reading_kind = ระบบเดา 'start'/'end' ตามลำดับเวลา (บัญชีแก้ได้)
    //    status = pending | confirmed | rejected
    $db->exec(
        "CREATE TABLE IF NOT EXISTS odometer_queue (
            id                INTEGER PRIMARY KEY AUTOINCREMENT,
            message_id        TEXT,
            line_user_id      TEXT,
            line_display_name TEXT,
            group_id          TEXT,
            delivery_staff_id INTEGER,
            image_data        TEXT,
            reading           INTEGER,
            reading_kind      TEXT,
            work_date         DATE,
            status            TEXT NOT NULL DEFAULT 'pending',
            confirmed_reading INTEGER,
            confirmed_by      INTEGER,
            confirmed_at      DATETIME,
            note              TEXT,
            created_at        DATETIME DEFAULT CURRENT_TIMESTAMP
        )"
    );
    $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_odoq_message ON odometer_queue(message_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_odoq_status ON odometer_queue(status)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_odoq_staff_date ON odometer_queue(delivery_staff_id, work_date)");

    echo "line_odometer: app_settings / line_staff_map / odometer_queue พร้อมใช้งาน\n";
    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
