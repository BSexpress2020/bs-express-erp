<?php
// Migration: seed ทีมให้ลูกค้า (customer_accounting_profiles.accounting_team_id) ตาม branch_code
// ที่มา: ชีต "ลงบัญชีทีม" ของผู้ใช้ (snapshot 5 มิ.ย. 2569)
// กติกา: ยึด "รหัส" (=customers.branch_code) — 1 รหัส = 1 ทีม แม้ชื่อลูกค้าจะมีหลายชื่อ
// หมายเหตุสำคัญ: ลูกค้ารายเดียวกันมีได้ "2 รหัส" (รหัสสาขา CALLIN0009 และ รหัส C009)
//   ธุรกรรมรับ-จ่ายผูกกับระเบียนรหัส C### แต่ master เป็น CALLIN### → seed "ทั้งสองรหัส" ให้ทีมเดียวกัน
//   เพื่อให้ resolve ทีมได้ไม่ว่าธุรกรรมใช้ระเบียนไหน
// อัปเดตเฉพาะ accounting_team_id (ไม่แตะฟิลด์อื่น) — idempotent
// ขึ้นกับ migrate_create_teams.php
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

// branch_code => team_no  (รวมทั้งรหัสสาขา และรหัส C จากชื่อลูกค้า ทีมเดียวกัน)
$MAP = [
    'BSTPORTWR0001' => 1,
    'C001' => 4, 'C002' => 4, 'C009' => 1, 'C020' => 1, 'C084' => 1, 'C087' => 1,
    'C089' => 1, 'C098' => 1, 'C102' => 1, 'C112' => 1, 'C116' => 1, 'C122' => 3,
    'C131' => 1, 'C138' => 1, 'C141' => 3, 'C143' => 3, 'C145' => 3, 'C149' => 1,
    'C150' => 3, 'C155' => 3, 'C178' => 1, 'C197' => 1, 'C207' => 4, 'C228' => 1,
    'C233' => 1, 'C254' => 1, 'C259' => 1, 'C273' => 4, 'C288' => 4, 'C298' => 4,
    'C326' => 4, 'C333' => 4, 'C344' => 5,
    'CALLIN0001' => 4, 'CALLIN0002' => 4, 'CALLIN0009' => 1, 'CALLIN0020' => 1,
    'CALLIN0084' => 1, 'CALLIN0087' => 1, 'CALLIN0089' => 1, 'CALLIN0098' => 1,
    'CALLIN0102' => 1, 'CALLIN0112' => 1, 'CALLIN0116' => 1, 'CALLIN0122' => 3,
    'CALLIN0131' => 1, 'CALLIN0138' => 1, 'CALLIN0141' => 3, 'CALLIN0143' => 3,
    'CALLIN0145' => 3, 'CALLIN0149' => 1, 'CALLIN0150' => 3, 'CALLIN0155' => 3,
    'CALLIN0178' => 1, 'CALLIN0197' => 1, 'CALLIN0207' => 4, 'CALLIN0228' => 1,
    'CALLIN0233' => 1, 'CALLIN0254' => 1, 'CALLIN0259' => 1, 'CALLIN0273' => 4,
    'CALLIN0288' => 4, 'CALLIN0298' => 4, 'CALLIN0326' => 4, 'CALLIN0333' => 4,
    'CALLIN0344' => 5,
    'DC0002' => 2, 'DC0044' => 5,
    'DP0014' => 1, 'DP0056' => 4, 'DP0624' => 5,
    'DPB0056' => 2, 'DPB0077' => 3, 'DPB0149' => 4, 'DPBI003' => 3,
    'DPN0050' => 1, 'DPN0062' => 1,
    'O-0073' => 3, 'O-011' => 3, 'O-019' => 3, 'O-039' => 3, 'O-041' => 3,
    'O-043' => 3, 'O-055' => 3, 'O-057' => 3, 'O-069' => 3, 'O-070' => 3,
    'O-074' => 3, 'O-079' => 3, 'O-080' => 3,
    'ON013' => 3, 'ON016' => 3, 'ON035' => 3,
    'ONLINE0011' => 3, 'ONLINE0013' => 3, 'ONLINE0016' => 3, 'ONLINE0019' => 3,
    'ONLINE0035' => 3, 'ONLINE0039' => 3, 'ONLINE0041' => 3, 'ONLINE0043' => 3,
    'ONLINE0047' => 3, 'ONLINE0052' => 3, 'ONLINE0053' => 3, 'ONLINE0055' => 3,
    'ONLINE0057' => 3, 'ONLINE0058' => 3, 'ONLINE0069' => 3, 'ONLINE0070' => 3,
    'ONLINE0073' => 3, 'ONLINE0074' => 3, 'ONLINE0079' => 3, 'ONLINE0080' => 3,
    'ONLINERC' => 3, 'RC งานเข้ารับ' => 3,
    'SD-005' => 5, 'SD-017' => 5, 'SD-032' => 5, 'SD-033' => 5, 'SD-037' => 5,
    'SD-040' => 5, 'SD-049' => 5, 'SD-054' => 5, 'SD-061' => 5, 'SD-073' => 5,
    'SD-079' => 5, 'SD-081' => 5, 'SD-090' => 5, 'SD-112' => 5, 'SD-117' => 5,
    'SD-122' => 5, 'SD-126' => 5, 'SD-130' => 5, 'SD-131' => 5,
    'SD005' => 5, 'SD017' => 5, 'SD033' => 5, 'SD037' => 5, 'SD040' => 5,
    'SD054' => 5, 'SD061' => 5, 'SD079' => 5, 'SD081' => 5, 'SD090' => 5,
    'SD117' => 5,
];

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $cols = array_column($db->query('PRAGMA table_info(customer_accounting_profiles)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('accounting_team_id', $cols, true)) {
        die("ต้องรัน migrate_create_teams.php ก่อน (ยังไม่มีคอลัมน์ accounting_team_id)\n");
    }

    $teamIdByNo = [];
    foreach ($db->query('SELECT id, team_no FROM accounting_teams')->fetchAll(PDO::FETCH_ASSOC) as $t) {
        $teamIdByNo[(int) $t['team_no']] = (int) $t['id'];
    }

    $findCust = $db->prepare('SELECT id FROM customers WHERE UPPER(branch_code) = UPPER(?)');
    $upsert = $db->prepare(
        'INSERT INTO customer_accounting_profiles (customer_id, accounting_team_id, status, created_at)
         VALUES (?, ?, \'active\', datetime(\'now\'))
         ON CONFLICT(customer_id) DO UPDATE SET accounting_team_id = excluded.accounting_team_id'
    );

    $db->beginTransaction();
    $codesMatched = 0; $codesMissing = []; $custUpdated = 0;
    foreach ($MAP as $code => $teamNo) {
        $teamId = $teamIdByNo[$teamNo] ?? null;
        if ($teamId === null) continue;
        $findCust->execute([$code]);
        $ids = $findCust->fetchAll(PDO::FETCH_COLUMN);
        if (!$ids) { $codesMissing[] = $code; continue; }
        $codesMatched++;
        foreach ($ids as $cid) { $upsert->execute([(int) $cid, $teamId]); $custUpdated++; }
    }
    $db->commit();

    echo "seed customer teams: รหัสที่ตรง {$codesMatched}/" . count($MAP) . " | ลูกค้าที่ตั้งทีม {$custUpdated} ราย\n";
    if ($codesMissing) echo "ข้าม (ไม่พบ branch_code): " . count($codesMissing) . " รหัส\n";
    echo "สำเร็จ\n";
} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
