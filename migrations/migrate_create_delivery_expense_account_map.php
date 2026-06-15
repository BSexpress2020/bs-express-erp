<?php
// Migration: ตารางตั้งค่า map ประเภทค่าใช้จ่ายสายส่ง → account_id
// ใช้ตอนออกใบสำคัญจ่ายสายส่ง (delivery_expenses.php) เพื่อเติม account_id ให้ payment rows
// → ค่าใช้จ่ายสายส่งไหลเข้างบกำไรขาดทุนได้
// idempotent: CREATE TABLE IF NOT EXISTS + seed ด้วย INSERT OR IGNORE
// seed lookup account_id จาก account_code (เสถียรข้ามเครื่อง) ไม่ hardcode id
//
// บัญชีกลุ่ม "การขนส่งกระจายรายชิ้น 9 จังหวัด BS" (5001-5009) = ค่าใช้จ่ายสายส่งหลัก
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

// expense_type (ค่าที่ dx_expense_type() คืน) => account_code
$SEED = [
    'ค่าน้ำมันรถ'         => '5002', // ค่าน้ำมัน
    'ค่ารถรายวัน'         => '5001', // ค่าแรง+ค่าเช่ารถ
    'ค่าทางด่วน'          => '5003', // ค่าทางด่วน+ค่าจอดรถ
    'ค่าเข้ารับสินค้า'    => '5005', // ค่าเข้ารับสินค้า
    'ค่าโทรศัพท์'         => '5007', // ค่าโทรศัพท์สายส่ง
    'ภงด.หัก ณ ที่จ่าย'   => '5009', // ภงด.3
];

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $db->exec(
        "CREATE TABLE IF NOT EXISTS delivery_expense_account_map (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            expense_type TEXT NOT NULL UNIQUE,
            account_id   INTEGER NOT NULL,
            note         TEXT,
            created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at   DATETIME
        )"
    );
    $db->exec(
        "CREATE TRIGGER IF NOT EXISTS delivery_expense_account_map_updated_at
         AFTER UPDATE ON delivery_expense_account_map FOR EACH ROW
         BEGIN UPDATE delivery_expense_account_map SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; END"
    );

    $findAcct = $db->prepare("SELECT id FROM chart_of_accounts WHERE account_code = ? AND deleted_at IS NULL");
    $ins = $db->prepare(
        "INSERT OR IGNORE INTO delivery_expense_account_map (expense_type, account_id, note) VALUES (?,?,?)"
    );

    $added = 0; $skipped = 0; $missing = [];
    foreach ($SEED as $type => $code) {
        $findAcct->execute([$code]);
        $aid = $findAcct->fetchColumn();
        if ($aid === false) { $missing[] = "{$type}:{$code}"; continue; }
        $ins->execute([$type, (int)$aid, "seed code {$code}"]);
        if ($ins->rowCount() > 0) $added++; else $skipped++;
    }

    echo "delivery_expense_account_map: เพิ่ม {$added} แถว, ข้าม(มีอยู่แล้ว) {$skipped} แถว\n";
    if ($missing) echo "⚠ ไม่พบ account_code: " . implode(', ', $missing) . "\n";
    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
