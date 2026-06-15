<?php
// Migration: ระบบ "ทีมบัญชี" สำหรับงบกำไรขาดทุนแยกทีม
// หมายเหตุ: ตาราง `teams` เดิมเป็นของระบบ CRM/ขาย (ห้ามทับ) → ใช้ตารางแยก `accounting_teams`
// - ตาราง accounting_teams (5 ทีม: เชน/อ๊อต/โบว์/พี่เอ/เจมส์)
// - customer_accounting_profiles.accounting_team_id  (ทีมระดับลูกค้า — ทีม 1/3/4/5)
// - accounting_centers.accounting_team_id            (ทีม default ระดับศูนย์ — ทีม 2 = 5 สาย)
// resolve ตอนทำงบ: team ของลูกค้าก่อน ถ้าไม่มีใช้ team ของศูนย์
// idempotent
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

// team_no => ชื่อทีม
$TEAMS = [
    1 => 'เชน',
    2 => 'อ๊อต',
    3 => 'โบว์',
    4 => 'พี่เอ',
    5 => 'เจมส์',
];
// ศูนย์ที่เป็นของทีม 2 ทั้งศูนย์
$TEAM2_CENTERS = ['BS-C5', 'BS-L3', 'BS-NE', 'BS-SBE', 'BS-NET'];

function col_exists(PDO $db, string $table, string $col): bool {
    foreach ($db->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        if ($c['name'] === $col) return true;
    }
    return false;
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $db->exec(
        "CREATE TABLE IF NOT EXISTS accounting_teams (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            team_no    INTEGER NOT NULL UNIQUE,
            name       TEXT NOT NULL,
            status     TEXT NOT NULL DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME
        )"
    );

    $ins = $db->prepare("INSERT OR IGNORE INTO accounting_teams (team_no, name) VALUES (?, ?)");
    foreach ($TEAMS as $no => $name) { $ins->execute([$no, $name]); }
    echo "accounting_teams: " . $db->query("SELECT COUNT(*) FROM accounting_teams")->fetchColumn() . " ทีม\n";

    // เพิ่มคอลัมน์ accounting_team_id (ถ้ายังไม่มี)
    if (!col_exists($db, 'customer_accounting_profiles', 'accounting_team_id')) {
        $db->exec("ALTER TABLE customer_accounting_profiles ADD COLUMN accounting_team_id INTEGER");
        echo "เพิ่ม customer_accounting_profiles.accounting_team_id\n";
    } else {
        echo "customer_accounting_profiles.accounting_team_id มีอยู่แล้ว\n";
    }
    if (!col_exists($db, 'accounting_centers', 'accounting_team_id')) {
        $db->exec("ALTER TABLE accounting_centers ADD COLUMN accounting_team_id INTEGER");
        echo "เพิ่ม accounting_centers.accounting_team_id\n";
    } else {
        echo "accounting_centers.accounting_team_id มีอยู่แล้ว\n";
    }

    // ตั้ง default ทีม 2 ให้ 5 ศูนย์สาย
    $team2 = (int) $db->query("SELECT id FROM accounting_teams WHERE team_no = 2")->fetchColumn();
    if ($team2 > 0) {
        $ph = implode(',', array_fill(0, count($TEAM2_CENTERS), '?'));
        $upd = $db->prepare("UPDATE accounting_centers SET accounting_team_id = ? WHERE center_code IN ($ph) AND accounting_team_id IS NULL");
        $upd->execute(array_merge([$team2], $TEAM2_CENTERS));
        echo "ตั้งศูนย์ทีม 2 (อ๊อต): กระทบ {$upd->rowCount()} ศูนย์\n";
    }

    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
