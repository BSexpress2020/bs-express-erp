<?php
// Migration: ตารางตั้งค่า map หมวดรายรับ → account_id (income_account_map)
// ใช้ตอน import Quickwin เพื่อเติม account_id ให้แถว "รับ" อัตโนมัติ
// (งบการเงินสัปดาห์ 3 อ่าน account_id — ถ้าไม่มีจะไม่เข้างบ)
// idempotent: CREATE TABLE IF NOT EXISTS + seed ด้วย INSERT OR IGNORE
// หมายเหตุ: seed lookup account_id จาก account_code (เสถียรข้ามเครื่อง) ไม่ hardcode id
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

// center_code => [ [direction, area, pay_type, account_code], ... ]
// direction: ต้นทาง/ปลายทาง | area: 10 (9 จังหวัด BS) / 67 | pay_type: '' ปกติ, credit, return
$SEED = [
    'BS-C5'   => [ // สาย5
        ['ต้นทาง','10','','4001'],  ['ปลายทาง','10','','4002'],
        ['ต้นทาง','67','','4003'],  ['ปลายทาง','67','','4004'],
        ['ต้นทาง','','credit','4007'], // เงินสดต้นทาง-ลูกค้า Cr.
        ['ต้นทาง','','return','4006'], // เงินสดต้นทางสินค้าคืน
    ],
    'BS-L3'   => [ // สาย3
        ['ต้นทาง','10','','4009'],  ['ปลายทาง','10','','4010'],
        ['ต้นทาง','67','','4011'],  ['ปลายทาง','67','','4012'],
    ],
    'BS-SBE'  => [ // ใต้ทางด่วน
        ['ต้นทาง','10','','4017'],  ['ปลายทาง','10','','4018'],
        ['ต้นทาง','67','','4019'],  ['ปลายทาง','67','','4020'],
    ],
    'BS-CALL' => [ // งาน CALLIN
        ['ต้นทาง','10','','4055'],  ['ปลายทาง','10','','4056'],
        ['ต้นทาง','67','','4057'],  ['ปลายทาง','67','','4058'],
    ],
    'BS-SD'   => [ // Sale Driver
        ['ต้นทาง','10','','4068'],  ['ปลายทาง','10','','4069'],
        ['ต้นทาง','67','','4070'],  ['ปลายทาง','67','','4071'],
    ],
    'BS-ONL'  => [ // ONLINE
        ['ต้นทาง','10','','4064'],  ['ปลายทาง','10','','4065'],
        ['ต้นทาง','67','','4066'],  ['ปลายทาง','67','','4067'],
    ],
    'BS-PU'   => [ // RC (งานเข้ารับ) — ข้าม 4060 (ต้นทาง 10 - DP เคสพิเศษ)
        ['ต้นทาง','10','','4059'],  ['ปลายทาง','10','','4061'],
        ['ต้นทาง','67','','4062'],  ['ปลายทาง','67','','4063'],
    ],
    'BS-DP'   => [ // DropPoint → บริการ BS BIG SIZE (⚠ ทบทวน: อาจเป็น BSTP 4051-4054)
        ['ต้นทาง','10','','4047'],  ['ปลายทาง','10','','4048'],
        ['ต้นทาง','67','','4049'],  ['ปลายทาง','67','','4050'],
    ],
    'BS-NET'  => [ // เครือข่าย (⚠ มีเฉพาะ 10 จังหวัด — 67 จว ยังไม่มีบัญชี ทบทวน)
        ['ต้นทาง','10','','4021'],  ['ปลายทาง','10','','4034'],
    ],
];

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $db->exec(
        "CREATE TABLE IF NOT EXISTS income_account_map (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            center_code TEXT NOT NULL,
            direction   TEXT NOT NULL DEFAULT '',
            area        TEXT NOT NULL DEFAULT '',
            pay_type    TEXT NOT NULL DEFAULT '',
            account_id  INTEGER NOT NULL,
            note        TEXT,
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at  DATETIME,
            UNIQUE(center_code, direction, area, pay_type)
        )"
    );
    $db->exec(
        "CREATE TRIGGER IF NOT EXISTS income_account_map_updated_at
         AFTER UPDATE ON income_account_map FOR EACH ROW
         BEGIN UPDATE income_account_map SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END"
    );

    $findAcct = $db->prepare("SELECT id FROM chart_of_accounts WHERE account_code = ? AND deleted_at IS NULL");
    $ins = $db->prepare(
        "INSERT OR IGNORE INTO income_account_map (center_code, direction, area, pay_type, account_id, note)
         VALUES (?,?,?,?,?,?)"
    );

    $added = 0; $skipped = 0; $missing = [];
    foreach ($SEED as $center => $rules) {
        foreach ($rules as [$dir, $area, $pt, $code]) {
            $findAcct->execute([$code]);
            $aid = $findAcct->fetchColumn();
            if ($aid === false) { $missing[] = "{$center}:{$code}"; continue; }
            $ins->execute([$center, $dir, $area, $pt, (int)$aid, "seed code {$code}"]);
            if ($ins->rowCount() > 0) $added++; else $skipped++;
        }
    }

    echo "income_account_map: เพิ่ม {$added} แถว, ข้าม(มีอยู่แล้ว) {$skipped} แถว\n";
    if ($missing) echo "⚠ ไม่พบ account_code: " . implode(', ', $missing) . "\n";
    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
