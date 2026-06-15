<?php
// Migration: Add delivery routing columns to pickup_jobs table.
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Helper function to check if column exists
    $columnExists = function($db, $table, $column) {
        $stmt = $db->query("PRAGMA table_info({$table})");
        $cols = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cols as $col) {
            if ($col['name'] === $column) {
                return true;
            }
        }
        return false;
    };

    echo "ตรวจสอบความพร้อมคอลัมน์ในตาราง pickup_jobs...\n";

    if (!$columnExists($db, 'pickup_jobs', 'job_type')) {
        echo "กำลังเพิ่มคอลัมน์ job_type...\n";
        $db->exec("ALTER TABLE pickup_jobs ADD COLUMN job_type TEXT DEFAULT 'pickup'");
    } else {
        echo "คอลัมน์ job_type มีอยู่แล้ว\n";
    }

    if (!$columnExists($db, 'pickup_jobs', 'delivery_status')) {
        echo "กำลังเพิ่มคอลัมน์ delivery_status...\n";
        $db->exec("ALTER TABLE pickup_jobs ADD COLUMN delivery_status TEXT DEFAULT NULL");
    } else {
        echo "คอลัมน์ delivery_status มีอยู่แล้ว\n";
    }

    if (!$columnExists($db, 'pickup_jobs', 'sales_order_id')) {
        echo "กำลังเพิ่มคอลัมน์ sales_order_id...\n";
        $db->exec("ALTER TABLE pickup_jobs ADD COLUMN sales_order_id INTEGER");
    } else {
        echo "คอลัมน์ sales_order_id มีอยู่แล้ว\n";
    }

    // สร้าง Indexes
    echo "กำลังสร้างดัชนี (Indexes) บนตาราง pickup_jobs...\n";
    $db->exec("CREATE INDEX IF NOT EXISTS idx_pickup_jobs_type ON pickup_jobs(job_type)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_pickup_jobs_sales_order ON pickup_jobs(sales_order_id)");

    echo "สำเร็จ: ปรับปรุงตาราง pickup_jobs เรียบร้อยแล้ว\n";

} catch (Exception $e) {
    echo "ข้อผิดพลาดในการทำ Migration: " . $e->getMessage() . "\n";
    exit(1);
}
