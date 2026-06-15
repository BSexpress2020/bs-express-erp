<?php
// pages/accounting/fuel_rate_staff.php
// ตั้งเรทน้ำมันราย "พนักงานสายส่ง" (1 คน/1 คัน) แบบเก็บประวัติมีวันมีผล
// คันไหนไม่ตั้ง = ใช้เรทรวม (fuel_rate) อัตโนมัติ
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/fuel_rate.php';

requireLogin();
$role = getCurrentUserRole();
if (!in_array($role, ['admin', 'accounting'], true)) {
    $_SESSION['global_alert_message'] = ['type' => 'danger', 'text' => 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้'];
    redirect(BASE_URL . 'pages/dashboard.php');
}

$pdo       = getPDO();
$csrfToken = generateCsrfToken();
$page_title = 'เรทน้ำมันต่อคัน';
$error = '';
$flash = '';

// ─── บันทึกเรทใหม่ของคันหนึ่ง ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_staff_rate') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Session หมดอายุ กรุณาลองใหม่';
    } else {
        $staffId = (int)($_POST['delivery_staff_id'] ?? 0);
        $rate    = (float)str_replace(',', '', (string)($_POST['rate_per_km'] ?? ''));
        $effDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['effective_date'] ?? '') ? $_POST['effective_date'] : date('Y-m-d');
        $note    = trim((string)($_POST['note'] ?? ''));
        if ($staffId <= 0)      $error = 'ไม่พบพนักงาน';
        elseif ($rate <= 0)     $error = 'กรุณากรอกเรทบาท/กม. ให้ถูกต้อง (มากกว่า 0)';
        else {
            try {
                $pdo->prepare(
                    "INSERT INTO fuel_rate_staff (delivery_staff_id, rate_per_km, effective_date, note, created_by)
                     VALUES (?,?,?,?,?)"
                )->execute([$staffId, $rate, $effDate, $note !== '' ? $note : null, $_SESSION['user_id'] ?? null]);
                $_SESSION['flash_success'] = 'ตั้งเรท ' . number_format($rate, 2) . ' บาท/กม. (มีผล ' . $effDate . ') แล้ว';
                redirect(BASE_URL . 'pages/accounting/fuel_rate_staff.php');
            } catch (Throwable $e) {
                $error = 'บันทึกไม่สำเร็จ: ' . $e->getMessage();
            }
        }
    }
}

if (!empty($_SESSION['flash_success'])) { $flash = $_SESSION['flash_success']; unset($_SESSION['flash_success']); }

$globalRate = getCurrentFuelRate($pdo);
$staff = [];
try { $staff = $pdo->query("SELECT id, full_name, nickname, license_plate FROM delivery_staff ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC); }
catch (Throwable $e) {}

// ประวัติเรทต่อคน (ล่าสุด 3 แถวต่อคน) ดึงทั้งหมดแล้วจัดกลุ่มใน PHP
$histByStaff = [];
try {
    foreach ($pdo->query("SELECT delivery_staff_id, rate_per_km, effective_date, note FROM fuel_rate_staff ORDER BY effective_date DESC, id DESC") as $h) {
        $sid = (int)$h['delivery_staff_id'];
        if (count($histByStaff[$sid] ?? []) < 3) $histByStaff[$sid][] = $h;
    }
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($page_title) ?> - ระบบบัญชี</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>css/style.php">
<style>
.frs-page { padding:1.5rem 1.25rem; max-width:1000px; }
.page-head { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; margin-bottom:1.25rem; }
.page-head h1 { margin:0; font-size:1.5rem; font-weight:800; }
.frs-card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; box-shadow:0 1px 4px rgba(0,0,0,.07); overflow:hidden; }
.frs-card-head { padding:.85rem 1.1rem; border-bottom:1px solid var(--border-color); font-weight:700; display:flex; align-items:center; gap:.5rem; }
.frs-card-body { padding:1.1rem; overflow-x:auto; }
.frs-note { background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:.7rem .9rem; color:#1e40af; font-size:.84rem; margin-bottom:1rem; }
.frs-alert-err { background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:.7rem 1rem; color:#991b1b; font-size:.9rem; margin-bottom:1rem; }
.frs-alert-ok { background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:.7rem 1rem; color:#166534; font-size:.9rem; margin-bottom:1rem; }
.frs-tbl { width:100%; border-collapse:collapse; font-size:.88rem; min-width:680px; }
.frs-tbl th { text-align:left; font-size:.72rem; text-transform:uppercase; color:var(--text-muted); padding:.5rem .6rem; border-bottom:1.5px solid var(--border-color); white-space:nowrap; }
.frs-tbl td { padding:.55rem .6rem; border-bottom:1px solid var(--border-color); vertical-align:middle; }
.frs-cur { font-weight:700; }
.frs-cur small { font-weight:400; color:var(--text-muted); }
.frs-tbl input { border:1.5px solid var(--border-color); border-radius:7px; padding:.35rem .5rem; font-size:.86rem; background:var(--bg-card); color:var(--text-primary); height:34px; outline:none; }
.frs-tbl input:focus { border-color:var(--primary-color); }
.frs-rate-in { width:90px; } .frs-date-in { width:150px; }
.frs-hist { font-size:.74rem; color:var(--text-muted); }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<div class="main-content-pusher" id="mainContentPusher">
<main class="frs-page">

<div class="page-head">
    <div>
        <div style="font-size:.8rem; color:var(--text-muted); margin-bottom:.2rem;">
            <i class="fas fa-gas-pump" style="color:#16a34a"></i> ค่าใช้จ่ายสายส่ง
        </div>
        <h1>เรทน้ำมันต่อคัน (รายพนักงานสายส่ง)</h1>
    </div>
    <a href="<?= BASE_URL ?>pages/accounting/fuel_calc.php" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-arrow-left"></i> กลับ
    </a>
</div>

<?php if ($flash): ?><div class="frs-alert-ok"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="frs-alert-err"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="frs-note">
    <i class="fas fa-info-circle"></i> ตั้งเรทเฉพาะคันได้ที่นี่ (เก็บประวัติมีวันมีผล) — <b>คันไหนไม่ตั้ง จะใช้เรทรวม
    <?= $globalRate !== null ? number_format($globalRate, 2) . ' บาท/กม.' : '(ยังไม่ตั้งเรทรวม)' ?></b> โดยอัตโนมัติ
</div>

<div class="frs-card">
    <div class="frs-card-head"><i class="fas fa-truck"></i> รายชื่อรถ/พนักงานสายส่ง</div>
    <div class="frs-card-body">
        <?php if (!$staff): ?>
            <div style="color:var(--text-muted); font-size:.9rem;">ยังไม่มีพนักงานสายส่งในระบบ</div>
        <?php else: ?>
        <table class="frs-tbl">
            <thead><tr>
                <th>คนรถ / ทะเบียน</th><th>เรทที่ใช้ตอนนี้</th>
                <th>ตั้งเรทใหม่ (บาท/กม.)</th><th>มีผลตั้งแต่</th><th></th><th>ประวัติ</th>
            </tr></thead>
            <tbody>
            <?php foreach ($staff as $s):
                $sid = (int)$s['id'];
                $staffRate = getStaffFuelRate($pdo, $sid);
                $usingGlobal = $staffRate === null;
            ?>
                <tr>
                    <td>
                        <div style="font-weight:600;"><?= htmlspecialchars($s['full_name'] . ($s['nickname'] ? ' (' . $s['nickname'] . ')' : '')) ?></div>
                        <?php if (!empty($s['license_plate'])): ?><div style="font-size:.76rem; color:var(--text-muted);"><?= htmlspecialchars($s['license_plate']) ?></div><?php endif; ?>
                    </td>
                    <td class="frs-cur">
                        <?php if ($usingGlobal): ?>
                            <?= $globalRate !== null ? number_format($globalRate, 2) : '—' ?> <small>(เรทรวม)</small>
                        <?php else: ?>
                            <?= number_format($staffRate, 2) ?> <small>(เฉพาะคัน)</small>
                        <?php endif; ?>
                    </td>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="action" value="set_staff_rate">
                        <input type="hidden" name="delivery_staff_id" value="<?= $sid ?>">
                        <td><input type="number" name="rate_per_km" step="0.01" min="0" placeholder="เช่น 4.50" class="frs-rate-in"></td>
                        <td><input type="date" name="effective_date" value="<?= date('Y-m-d') ?>" class="frs-date-in"></td>
                        <td><button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-save"></i> บันทึก</button></td>
                    </form>
                    <td class="frs-hist">
                        <?php if (!empty($histByStaff[$sid])): foreach ($histByStaff[$sid] as $h): ?>
                            <div><?= htmlspecialchars($h['effective_date']) ?> = <?= number_format((float)$h['rate_per_km'], 2) ?></div>
                        <?php endforeach; else: ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
</div>
</body>
</html>
