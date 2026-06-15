<?php
// Migration: เสริมตาราง journal_reconciliation_items ให้เป็น "เส้น Post" (G/L) แบบ double-entry
// แผนสัปดาห์ 3 วันที่ 15 มิ.ย. 2569 — ดู includes/journal_posting.php
// เพิ่ม debit/credit + center_id/accounting_team_id (สำหรับงบแยกศูนย์/ทีม) + แหล่งที่มา + posted metadata
// idempotent: สร้างตารางถ้ายังไม่มี + เพิ่มเฉพาะคอลัมน์ที่ขาด (PRAGMA table_info)
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

$COLS = [
    'debit'              => 'REAL NOT NULL DEFAULT 0',
    'credit'             => 'REAL NOT NULL DEFAULT 0',
    'center_id'          => 'INTEGER',
    'accounting_team_id' => 'INTEGER',
    'account_category'   => 'TEXT',   // snapshot หมวด (รายรับ/รายจ่าย/สินทรัพย์...) เพื่อรายงานเร็ว
    'source_type'        => 'TEXT',   // received | payment | cash
    'source_id'          => 'INTEGER',// id ของแถว received/payment ต้นทาง
    'posted_at'          => 'DATETIME',
    'posted_by'          => 'INTEGER',
];

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // กันกรณีตารางยังไม่มี (บาง DB) — สร้างโครงพื้นฐานก่อน
    $db->exec("CREATE TABLE IF NOT EXISTS journal_reconciliation_items (
        id                INTEGER PRIMARY KEY AUTOINCREMENT,
        reconciliation_id INTEGER NOT NULL,
        line_no           INTEGER,
        item_description  TEXT NOT NULL,
        item_date         DATE,
        amount            REAL NOT NULL DEFAULT 0,
        account_id        INTEGER,
        notes             TEXT
    )");

    $existing = [];
    foreach ($db->query("PRAGMA table_info(journal_reconciliation_items)")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $existing[$c['name']] = true;
    }

    $added = 0; $skipped = 0;
    foreach ($COLS as $name => $type) {
        if (isset($existing[$name])) { $skipped++; continue; }
        $db->exec("ALTER TABLE journal_reconciliation_items ADD COLUMN {$name} {$type}");
        $added++;
    }

    // index สำหรับรายงาน (TB/PL/BS อ่านตาม recon/account/center)
    $db->exec("CREATE INDEX IF NOT EXISTS idx_jri_recon   ON journal_reconciliation_items(reconciliation_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_jri_account ON journal_reconciliation_items(account_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_jri_center  ON journal_reconciliation_items(center_id)");

    echo "journal_reconciliation_items posting columns: เพิ่ม {$added}, ข้าม(มีอยู่แล้ว) {$skipped}\n";
    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
