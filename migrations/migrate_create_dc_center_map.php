<?php
// Migration: ตารางตั้งค่า map รหัส DC (Quickwin Column M) → center_code (dc_center_map)
// ย้ายกฎเฉพาะสาขาออกจากโค้ดฮาร์ดโค้ดใน import_parcel_file.php มาเป็นตารางตั้งค่า
// เพื่อให้แก้ต่อสาขา/เพิ่ม DC ใหม่ได้โดยไม่ต้องแก้โค้ด (รองรับ UI แก้ในอนาคต)
// idempotent: CREATE TABLE IF NOT EXISTS + seed ด้วย INSERT OR IGNORE
//
// match_type : 'exact'  = ตรงทั้งรหัส (เช่น DC0041 → BS-C5)
//              'prefix' = ขึ้นต้นด้วย (เช่น DP* → BS-DP, RC* → BS-PU)
// ลำดับการ resolve: exact ก่อน → prefix (ตาม qw_mapDcToCenter เดิม)
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

// [match_type, dc_code, center_code, note]
$SEED = [
    // ── exact: รหัส DC เต็ม → ศูนย์ ─────────────────────────────────────────────
    ['exact', 'DC0002', 'BS-C5',   'สาย5'],
    ['exact', 'DC0041', 'BS-C5',   'สาย5 — รบ.นา-จันทบุรี'],
    ['exact', 'DC0003', 'BS-SBE',  'ใต้ทางด่วน'],
    ['exact', 'DC0007', 'BS-NET',  'เครือข่าย'],
    ['exact', 'DC0008', 'BS-NET',  'เครือข่าย'],
    ['exact', 'DC0010', 'BS-NET',  'เครือข่าย'],
    ['exact', 'DC0013', 'BS-NET',  'เครือข่าย'],
    ['exact', 'DC0018', 'BS-NET',  'เครือข่าย'],
    ['exact', 'DC0024', 'BS-NET',  'เครือข่าย'],
    ['exact', 'DC0034', 'BS-NET',  'เครือข่าย'],
    ['exact', 'DC0051', 'BS-L3',   'สาย3'],
    ['exact', 'DC0043', 'BS-CALL', 'งาน CALLIN'],
    ['exact', 'DC0044', 'BS-SD',   'Sale Driver'],
    ['exact', 'DC0046', 'BS-ONL',  'ONLINE'],
    // ── prefix: ขึ้นต้นด้วย → ศูนย์ (ตรวจเมื่อไม่เจอใน exact) ────────────────────
    ['prefix', 'DP', 'BS-DP', 'DropPoint (DP*)'],
    ['prefix', 'RC', 'BS-PU', 'งานเข้ารับ (RC*)'],
];

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $db->exec(
        "CREATE TABLE IF NOT EXISTS dc_center_map (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            match_type  TEXT NOT NULL DEFAULT 'exact',
            dc_code     TEXT NOT NULL,
            center_code TEXT NOT NULL,
            note        TEXT,
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at  DATETIME,
            UNIQUE(match_type, dc_code)
        )"
    );
    $db->exec(
        "CREATE TRIGGER IF NOT EXISTS dc_center_map_updated_at
         AFTER UPDATE ON dc_center_map FOR EACH ROW
         BEGIN UPDATE dc_center_map SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END"
    );

    $ins = $db->prepare(
        "INSERT OR IGNORE INTO dc_center_map (match_type, dc_code, center_code, note)
         VALUES (?,?,?,?)"
    );

    $added = 0; $skipped = 0;
    foreach ($SEED as [$type, $dc, $center, $note]) {
        $ins->execute([$type, strtoupper($dc), $center, $note]);
        if ($ins->rowCount() > 0) $added++; else $skipped++;
    }

    echo "dc_center_map: เพิ่ม {$added} แถว, ข้าม(มีอยู่แล้ว) {$skipped} แถว\n";
    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
