<?php
// Migration: เพิ่มคอลัมน์ audit ของ workflow ส่งบัญชี ลงตาราง journal_reconciliation
// (status มีอยู่แล้ว) — เก็บ ใคร/เมื่อไหร่ ของแต่ละ transition + เหตุผลตอนดึงกลับ
// ออกแบบวันที่ 9 มิ.ย. 2569 (แผนสัปดาห์ 2) — ดู includes/journal_workflow.php
// idempotent: เพิ่มเฉพาะคอลัมน์ที่ยังไม่มี (เช็คผ่าน PRAGMA table_info)
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

// ชื่อคอลัมน์ => นิยาม
$COLS = [
    'submitted_by'  => 'INTEGER',
    'submitted_at'  => 'DATETIME',
    'returned_by'   => 'INTEGER',
    'returned_at'   => 'DATETIME',
    'return_reason' => 'TEXT',
    'closed_by'     => 'INTEGER',
    'closed_at'     => 'DATETIME',
];

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // คอลัมน์ที่มีอยู่ตอนนี้
    $existing = [];
    foreach ($db->query("PRAGMA table_info(journal_reconciliation)")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $existing[$c['name']] = true;
    }

    $added = 0; $skipped = 0;
    foreach ($COLS as $name => $type) {
        if (isset($existing[$name])) { $skipped++; continue; }
        $db->exec("ALTER TABLE journal_reconciliation ADD COLUMN {$name} {$type}");
        $added++;
    }

    echo "journal_reconciliation workflow columns: เพิ่ม {$added}, ข้าม(มีอยู่แล้ว) {$skipped}\n";
    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
