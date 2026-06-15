<?php
// Migration: เพิ่มหมวด "ค่าแรงพนักงานใหม่" (รายจ่าย 5105) ใต้กลุ่ม "ค่าแรง&เงินเดือน"
// (เดิมเพิ่มแบบ ad-hoc บน dev — ทำเป็น migration เพื่อให้ deploy ขึ้น prod ได้ครบ)
// idempotent
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

$CODE  = '5105';
$NAME  = 'ค่าแรงพนักงานใหม่';
$CAT   = 'รายจ่าย';
$TYPE  = 'ค่าแรง&เงินเดือน';
$GROUP = 'ค่าแรง&เงินเดือน';
$DESC  = 'ค่าแรงพนักงานใหม่';

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $st = $db->prepare("SELECT COUNT(*) FROM chart_of_accounts WHERE account_code = ?");
    $st->execute([$CODE]);
    if ((int)$st->fetchColumn() > 0) {
        echo "บัญชี {$CODE} มีอยู่แล้ว — ข้าม\n";
        exit;
    }

    $ins = $db->prepare(
        "INSERT INTO chart_of_accounts
            (account_code, account_name, category, type, account_group, description, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, 'active', datetime('now'))"
    );
    $ins->execute([$CODE, $NAME, $CAT, $TYPE, $GROUP, $DESC]);
    $newId = (int)$db->lastInsertId();

    $audit = $db->prepare(
        "INSERT INTO chart_of_accounts_audit_log (account_id, action, user_id, details, created_at)
         VALUES (?, 'create', NULL, ?, datetime('now'))"
    );
    $audit->execute([$newId, json_encode([
        'after'  => ['account_code'=>$CODE,'account_name'=>$NAME,'category'=>$CAT,'type'=>$TYPE,'account_group'=>$GROUP,'description'=>$DESC,'status'=>'active'],
        'source' => 'migrate_add_wage_new_employee_account',
    ], JSON_UNESCAPED_UNICODE)]);

    echo "สำเร็จ: เพิ่มบัญชี {$CODE} {$NAME} (id={$newId})\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
