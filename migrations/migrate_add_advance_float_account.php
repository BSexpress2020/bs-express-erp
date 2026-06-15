<?php
// Migration: เพิ่มบัญชี "เงินสำรองจ่ายสายส่ง/เครือข่าย" (สินทรัพย์ 1070)
// เงินที่วางไว้กับเครือข่าย/พาร์ทเนอร์เพื่อสำรองจ่ายค่าส่ง/ทอนเงิน = สินทรัพย์ (เงินทดรองจ่าย)
// ยังไม่ใช่ค่าใช้จ่ายจนกว่าจะถูกใช้จริง — จัดอยู่กลุ่ม "เงินทดรอง/เงินสำรองจ่าย"
// + ตั้ง keyword 'เงินสำรองจ่าย' → บัญชีนี้ เพื่อ auto-fill ในหน้ารับ-จ่าย
// idempotent
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

$CODE    = '1070';
$NAME    = 'เงินสำรองจ่ายสายส่ง/เครือข่าย';
$CAT     = 'สินทรัพย์';
$TYPE    = 'สินทรัพย์หมุนเวียน';
$GROUP   = 'เงินทดรอง/เงินสำรองจ่าย';
$BST     = 'asset';
$KEYWORD = 'เงินสำรองจ่าย';

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // หา account id เดิม (ถ้ามี) ไม่งั้นสร้างใหม่
    $st = $db->prepare("SELECT id FROM chart_of_accounts WHERE account_code = ?");
    $st->execute([$CODE]);
    $acctId = $st->fetchColumn();

    if ($acctId === false) {
        $ins = $db->prepare(
            "INSERT INTO chart_of_accounts
                (account_code, account_name, category, type, account_group, description, balance_sheet_type, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'active', datetime('now'))"
        );
        $ins->execute([$CODE, $NAME, $CAT, $TYPE, $GROUP, $NAME, $BST]);
        $acctId = (int)$db->lastInsertId();

        $audit = $db->prepare(
            "INSERT INTO chart_of_accounts_audit_log (account_id, action, user_id, details, created_at)
             VALUES (?, 'create', NULL, ?, datetime('now'))"
        );
        $audit->execute([$acctId, json_encode([
            'after'  => ['account_code'=>$CODE,'account_name'=>$NAME,'category'=>$CAT,'type'=>$TYPE,'account_group'=>$GROUP,'balance_sheet_type'=>$BST],
            'source' => 'migrate_add_advance_float_account',
        ], JSON_UNESCAPED_UNICODE)]);
        echo "เพิ่มบัญชี {$CODE} {$NAME} (id={$acctId})\n";
    } else {
        $acctId = (int)$acctId;
        echo "บัญชี {$CODE} มีอยู่แล้ว (id={$acctId})\n";
    }

    // ตั้ง keyword → บัญชีนี้ (กันซ้ำด้วย UNIQUE(keyword))
    $kw = $db->prepare("INSERT OR IGNORE INTO payment_keywords (keyword, account_id) VALUES (?, ?)");
    $kw->execute([$KEYWORD, $acctId]);
    echo "ตั้ง keyword '{$KEYWORD}' → บัญชี id={$acctId}\n";

    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
