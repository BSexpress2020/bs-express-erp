<?php
// Migration: เพิ่มบัญชีงบดุล (สินทรัพย์ 1xxx / หนี้สิน 2xxx / ส่วนของเจ้าของ 3xxx)
// เดิมผังบัญชีมีแค่ รายรับ (4xxx) + รายจ่าย (5xxx) ทำให้งบดุลทำงานไม่ได้
// ตั้ง balance_sheet_type ให้ครบเพื่อให้ balance_sheet.php / trial_balance.php ใช้งานได้
// idempotent: ข้ามรหัสที่มีอยู่แล้ว
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

// [code, name, category, type(=account_group), balance_sheet_type]
$accounts = [
    // สินทรัพย์ (asset, เดบิต)
    ['1010', 'เงินสด',                       'สินทรัพย์', 'สินทรัพย์หมุนเวียน',    'asset'],
    ['1020', 'เงินฝากธนาคาร',                'สินทรัพย์', 'สินทรัพย์หมุนเวียน',    'asset'],
    ['1030', 'ลูกหนี้การค้า',                 'สินทรัพย์', 'สินทรัพย์หมุนเวียน',    'asset'],
    ['1040', 'ลูกหนี้สายส่ง / COD ค้างรับ',   'สินทรัพย์', 'สินทรัพย์หมุนเวียน',    'asset'],
    ['1050', 'เงินทดรองจ่าย',                'สินทรัพย์', 'สินทรัพย์หมุนเวียน',    'asset'],
    ['1060', 'อุปกรณ์/สินทรัพย์ถาวร',         'สินทรัพย์', 'สินทรัพย์ไม่หมุนเวียน', 'asset'],
    // หนี้สิน (liability, เครดิต)
    ['2010', 'เจ้าหนี้การค้า',                'หนี้สิน',   'หนี้สินหมุนเวียน',      'liability'],
    ['2020', 'ภาษีหัก ณ ที่จ่าย ค้างนำส่ง',   'หนี้สิน',   'หนี้สินหมุนเวียน',      'liability'],
    ['2030', 'เงินกู้ยืม',                    'หนี้สิน',   'หนี้สินหมุนเวียน',      'liability'],
    ['2040', 'ค่าใช้จ่ายค้างจ่าย',            'หนี้สิน',   'หนี้สินหมุนเวียน',      'liability'],
    ['2050', 'ประกันสังคมค้างนำส่ง',          'หนี้สิน',   'หนี้สินหมุนเวียน',      'liability'],
    // ส่วนของเจ้าของ (equity, เครดิต)
    ['3010', 'ทุนเจ้าของ',                   'ส่วนของเจ้าของ', 'ส่วนของเจ้าของ',   'equity'],
    ['3020', 'กำไรสะสม',                     'ส่วนของเจ้าของ', 'ส่วนของเจ้าของ',   'equity'],
    ['3030', 'ถอนใช้ส่วนตัว',                'ส่วนของเจ้าของ', 'ส่วนของเจ้าของ',   'equity'],
];

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $exists = $db->prepare("SELECT COUNT(*) FROM chart_of_accounts WHERE account_code = ?");
    $ins = $db->prepare(
        "INSERT INTO chart_of_accounts
            (account_code, account_name, category, type, account_group, description, balance_sheet_type, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, 'active', datetime('now'))"
    );
    $audit = $db->prepare(
        "INSERT INTO chart_of_accounts_audit_log (account_id, action, user_id, details, created_at)
         VALUES (?, 'create', NULL, ?, datetime('now'))"
    );

    $db->beginTransaction();
    $added = 0; $skipped = 0;
    foreach ($accounts as [$code, $name, $cat, $group, $bst]) {
        $exists->execute([$code]);
        if ((int)$exists->fetchColumn() > 0) { $skipped++; continue; }
        $ins->execute([$code, $name, $cat, $group, $group, $name, $bst]);
        $newId = (int)$db->lastInsertId();
        $audit->execute([$newId, json_encode([
            'after'  => ['account_code'=>$code,'account_name'=>$name,'category'=>$cat,'type'=>$group,'account_group'=>$group,'balance_sheet_type'=>$bst,'status'=>'active'],
            'source' => 'migrate_add_balance_sheet_accounts',
        ], JSON_UNESCAPED_UNICODE)]);
        $added++;
    }
    $db->commit();

    echo "สำเร็จ: เพิ่มบัญชีงบดุลใหม่ {$added} รายการ, ข้าม (มีอยู่แล้ว) {$skipped} รายการ\n";
} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) { $db->rollBack(); }
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
