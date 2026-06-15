<?php
/**
 * tools/run_all_migrations.php
 * รัน migration ที่ค้างอยู่ทั้งหมดบน NAS ตามลำดับ (สัปดาห์ 5 — E2E deploy)
 * เรียกจาก CLI:  php tools/run_all_migrations.php
 * หรือผ่านเว็บ:  https://your-host/tools/run_all_migrations.php  (ต้องล็อกอินก่อน)
 *
 * idempotent: migration แต่ละไฟล์ป้องกันการรันซ้ำด้วย IF NOT EXISTS / PRAGMA table_info
 */

$isCli = PHP_SAPI === 'cli';

if (!$isCli) {
    // web mode: ต้องล็อกอินและเป็น admin
    require_once __DIR__ . '/../includes/functions.php';
    requireLogin();
    $u = getCurrentUser();
    if (($u['role'] ?? '') !== 'admin') {
        http_response_code(403);
        die('เฉพาะ admin เท่านั้น');
    }
}

// ── กำหนด DB_PATH ────────────────────────────────────────────────────────────
if (!$isCli) {
    // web mode ใช้ config ปกติ
    $db_path = defined('DB_PATH') ? DB_PATH : (__DIR__ . '/../database/app_database.sqlite');
} else {
    $db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
}

if (!file_exists($db_path)) {
    die("ไม่พบไฟล์ฐานข้อมูล: {$db_path}\n");
}

// ── รายการ migration ที่ต้องรัน (เรียงตามลำดับ dependency) ──────────────────
$migrations = [
    // สัปดาห์ 1
    'migrate_create_income_account_map.php',
    'migrate_create_dc_center_map.php',
    'migrate_create_fuel_rate.php',
    // สัปดาห์ 2
    'migrate_add_journal_workflow_columns.php',
    'migrate_add_accounting_role.php',
    // สัปดาห์ 3
    'migrate_add_items_posting_columns.php',
    'migrate_create_teams.php',
    'migrate_seed_customer_teams.php',
    // สัปดาห์ 4
    'migrate_add_missing_performance_indexes.php',
    'migrate_add_voucher_reconciliation_link.php',
    'migrate_add_advance_float_account.php',
    'migrate_add_balance_sheet_accounts.php',
    'migrate_add_wage_new_employee_account.php',
];

$migDir = __DIR__ . '/../migrations/';
$results = [];

foreach ($migrations as $file) {
    $path = $migDir . $file;
    if (!file_exists($path)) {
        $results[] = ['file' => $file, 'status' => 'SKIP', 'msg' => 'ไม่พบไฟล์'];
        continue;
    }
    // inject DB_PATH env สำหรับ migration ที่ใช้ getenv
    putenv("DB_PATH={$db_path}");
    ob_start();
    try {
        include $path;
        $out = trim(ob_get_clean());
        $results[] = ['file' => $file, 'status' => 'OK', 'msg' => $out ?: 'สำเร็จ'];
    } catch (Throwable $e) {
        ob_end_clean();
        $results[] = ['file' => $file, 'status' => 'ERROR', 'msg' => $e->getMessage()];
    }
}

// ── แสดงผล ────────────────────────────────────────────────────────────────────
if ($isCli) {
    echo "=== BS Migration Runner ===\n";
    echo "DB: {$db_path}\n\n";
    foreach ($results as $r) {
        $icon = $r['status'] === 'OK' ? '✅' : ($r['status'] === 'SKIP' ? '⏭' : '❌');
        printf("%s %-55s %s\n", $icon, $r['file'], $r['msg']);
    }
    $errors = array_filter($results, fn($r) => $r['status'] === 'ERROR');
    echo "\n" . (empty($errors) ? "✅ ทุก migration ผ่าน\n" : "❌ มีข้อผิดพลาด " . count($errors) . " รายการ\n");
} else {
    ?><!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<title>Migration Runner</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;600&display=swap" rel="stylesheet">
<style>
body { font-family:'Kanit',sans-serif; padding:2rem; background:#f4f6f9; }
h1 { font-size:1.4rem; margin-bottom:1.5rem; }
table { border-collapse:collapse; width:100%; max-width:900px; background:#fff; border-radius:10px; overflow:hidden; box-shadow:0 2px 8px rgba(0,0,0,.08); }
th, td { padding:.6rem 1rem; border-bottom:1px solid #e5e7eb; text-align:left; font-size:.88rem; }
th { background:#f9fafb; font-weight:700; }
.ok   { color:#166534; font-weight:700; }
.skip { color:#92400e; }
.err  { color:#991b1b; font-weight:700; }
.summary { margin-top:1.5rem; padding:1rem 1.5rem; border-radius:10px; font-size:.95rem; font-weight:600; max-width:900px; }
.summary.good { background:#dcfce7; color:#166534; }
.summary.bad  { background:#fee2e2; color:#991b1b; }
</style>
</head>
<body>
<h1>🗃 BS Migration Runner</h1>
<p style="color:#6b7280;font-size:.85rem;">DB: <?php echo htmlspecialchars($db_path); ?></p>
<table>
<thead><tr><th>#</th><th>ไฟล์</th><th>สถานะ</th><th>ผลลัพธ์</th></tr></thead>
<tbody>
<?php foreach ($results as $i => $r): ?>
<tr>
    <td><?php echo $i + 1; ?></td>
    <td><code><?php echo htmlspecialchars($r['file']); ?></code></td>
    <td class="<?php echo strtolower($r['status']); ?>"><?php echo htmlspecialchars($r['status']); ?></td>
    <td><?php echo htmlspecialchars($r['msg']); ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
<?php
    $errors = array_filter($results, fn($r) => $r['status'] === 'ERROR');
    $cls = empty($errors) ? 'good' : 'bad';
    $msg = empty($errors) ? '✅ ทุก migration รันผ่าน — ระบบพร้อมใช้งาน' : '❌ มีข้อผิดพลาด ' . count($errors) . ' รายการ กรุณาตรวจสอบ';
    echo "<div class=\"summary {$cls}\">{$msg}</div>";
    ?>
</body>
</html>
<?php
}
