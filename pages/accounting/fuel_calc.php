<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/fuel_rate.php';

requireLogin();

$pdo = getPDO();
$page_title = 'คำนวณค่าน้ำมันสายส่ง';
$csrfToken = generateCsrfToken();
$error = '';
$flash = '';

// ─── ตั้งเรทน้ำมันใหม่ (บันทึกเป็นประวัติรายแถว) ───────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_rate') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $error = 'Session หมดอายุ กรุณาลองใหม่';
    } else {
        $rate = (float)str_replace(',', '', (string)($_POST['rate_per_km'] ?? ''));
        $effDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['effective_date'] ?? '') ? $_POST['effective_date'] : date('Y-m-d');
        $note = trim((string)($_POST['note'] ?? ''));
        if ($rate <= 0) {
            $error = 'กรุณากรอกเรทบาท/กม. ให้ถูกต้อง (มากกว่า 0)';
        } else {
            try {
                $pdo->prepare(
                    "INSERT INTO fuel_rate (rate_per_km, effective_date, note, created_by) VALUES (?,?,?,?)"
                )->execute([$rate, $effDate, $note !== '' ? $note : null, $_SESSION['user_id'] ?? null]);
                $_SESSION['flash_success'] = 'บันทึกเรทน้ำมัน ' . number_format($rate, 2) . ' บาท/กม. (มีผล ' . $effDate . ') แล้ว';
                header('Location: ' . BASE_URL . 'pages/accounting/fuel_calc.php');
                exit;
            } catch (Throwable $e) {
                $error = 'บันทึกไม่สำเร็จ: ' . $e->getMessage();
            }
        }
    }
}

if (!empty($_SESSION['flash_success'])) { $flash = $_SESSION['flash_success']; unset($_SESSION['flash_success']); }

// ─── อ่านเรทปัจจุบัน + ประวัติ + รายชื่อพนักงานสายส่ง ─────────────────────────
$currentRate = getCurrentFuelRate($pdo);

$rateHistory = [];
try {
    $rateHistory = $pdo->query(
        "SELECT rate_per_km, effective_date, note FROM fuel_rate ORDER BY effective_date DESC, id DESC LIMIT 10"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { /* ตารางยังไม่มี */ }

$staff = [];
try {
    $staff = $pdo->query(
        "SELECT id, full_name, nickname FROM delivery_staff ORDER BY full_name"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { /* ไม่มีตาราง */ }

// เรทที่ใช้จริงต่อคน (เฉพาะคันถ้ามี ไม่งั้นเรทรวม) → ส่งให้ JS คำนวณสรุป
$staffRates = [];
foreach ($staff as $s) {
    $staffRates[(int)$s['id']] = getEffectiveFuelRate($pdo, (int)$s['id']);
}

// ─── คิวรูปเลขไมล์รอตรวจ (จาก LINE OA — เฟส 2) ───────────────────────────────
$pendingQueue = [];
try {
    $pendingQueue = $pdo->query(
        "SELECT q.id, q.line_display_name, q.delivery_staff_id, q.image_data, q.reading,
                q.reading_kind, q.work_date, q.created_at, s.full_name AS staff_name
         FROM odometer_queue q
         LEFT JOIN delivery_staff s ON s.id = q.delivery_staff_id
         WHERE q.status = 'pending'
         ORDER BY q.created_at ASC"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { /* ตารางยังไม่มี (ยังไม่รัน migration) */ }

// ─── ผลที่ยืนยันแล้ว: จับคู่ต่อคนรถ+วัน → ระยะทาง (เลขมาก−เลขน้อย) × เรท ───────────
// ข้อ 4: filter ตามวันที่ (ดูย้อนหลัง) — ?date=YYYY-MM-DD ; ว่าง = แสดงทั้งหมด (ล่าสุด 50)
$filterDate = (isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'])) ? $_GET['date'] : '';
$confirmedGroups = [];
try {
    $sql = "SELECT q.delivery_staff_id, q.work_date, s.full_name AS staff_name,
                   MIN(q.confirmed_reading) AS min_r, MAX(q.confirmed_reading) AS max_r,
                   MAX(q.rate_at_confirm) AS locked_rate,
                   MIN(q.created_at) AS first_at, MAX(q.created_at) AS last_at, COUNT(*) AS n
            FROM odometer_queue q
            LEFT JOIN delivery_staff s ON s.id = q.delivery_staff_id
            WHERE q.status = 'confirmed' AND q.confirmed_reading IS NOT NULL";
    $params = [];
    if ($filterDate !== '') { $sql .= " AND q.work_date = ?"; $params[] = $filterDate; }
    $sql .= " GROUP BY q.delivery_staff_id, q.work_date
              ORDER BY q.work_date DESC, s.full_name LIMIT 50";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $confirmedGroups = $st->fetchAll(PDO::FETCH_ASSOC);
    // เติมระยะทาง + ค่าน้ำมัน — ใช้เรทที่ "ล็อกไว้ตอนยืนยัน"; รายการเก่าที่ไม่มี ค่อย fallback เรทตามวัน
    foreach ($confirmedGroups as &$g) {
        $g['distance'] = (int)$g['max_r'] - (int)$g['min_r'];
        $rateAt = $g['locked_rate'] !== null ? (float)$g['locked_rate'] : getCurrentFuelRate($pdo, $g['work_date']);
        $g['rate'] = $rateAt;
        $g['cost'] = $rateAt !== null ? $g['distance'] * $rateAt : null;
    }
    unset($g);
} catch (Throwable $e) { /* ไม่มีตาราง */ }

// แปลงเวลา created_at (UTC ใน SQLite) → เวลาไทย สำหรับโชว์ "เวลาที่ส่งรูป"
function fcLocalTime(?string $utc): string {
    if (!$utc) return '';
    try {
        return (new DateTime($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('d/m H:i น.');
    } catch (Throwable $e) { return ''; }
}
// เฉพาะเวลา ชม:นาที (ไทย) สำหรับแสดงช่วงเวลารับรูปในตารางผล
function fcLocalHM(?string $utc): string {
    if (!$utc) return '';
    try {
        return (new DateTime($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('H:i');
    } catch (Throwable $e) { return ''; }
}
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
.fc-page { padding: 1.5rem 1.25rem; max-width: 1000px; }
.fc-grid { display:grid; grid-template-columns: 300px 1fr; gap:1.25rem; align-items:start; }
@media (max-width: 860px){ .fc-grid{ grid-template-columns:1fr; } }
.fc-card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; box-shadow:0 1px 4px rgba(0,0,0,.07); overflow:hidden; }
.fc-card-head { padding:.8rem 1.1rem; border-bottom:1px solid var(--border-color); font-weight:700; display:flex; align-items:center; gap:.5rem; font-size:.92rem; }
.fc-card-body { padding:1.1rem; }
.fc-rate-now { font-size:1.9rem; font-weight:800; color:var(--primary-color); line-height:1; }
.fc-rate-unit { font-size:.85rem; color:var(--text-muted); font-weight:600; }
.fc-fg { display:flex; flex-direction:column; gap:.3rem; margin-bottom:.8rem; }
.fc-fg label { font-size:.76rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; letter-spacing:.3px; }
.fc-fg input, .fc-fg select { border:1.5px solid var(--border-color); border-radius:7px; padding:.45rem .7rem; font-size:.9rem; background:var(--bg-card); color:var(--text-primary); height:38px; outline:none; width:100%; box-sizing:border-box; }
.fc-fg input:focus, .fc-fg select:focus { border-color:var(--primary-color); }
.fc-hist { font-size:.8rem; color:var(--text-muted); margin-top:.9rem; }
.fc-hist table { width:100%; border-collapse:collapse; }
.fc-hist td { padding:.25rem .2rem; border-top:1px solid var(--border-color); }
.fc-alert-err { background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:.7rem 1rem; color:#991b1b; font-size:.9rem; margin-bottom:1rem; }
.fc-alert-ok { background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:.7rem 1rem; color:#166534; font-size:.9rem; margin-bottom:1rem; }
.fc-alert-warn { background:#fffbeb; border:1px solid #fde68a; border-radius:8px; padding:.7rem 1rem; color:#92400e; font-size:.88rem; margin-bottom:1rem; }
.fc-row { border:1px solid var(--border-color); border-radius:10px; padding:.9rem; margin-bottom:.8rem; background:var(--bg-hover); }
.fc-row-top { display:grid; grid-template-columns: 1.4fr 1fr 1fr; gap:.7rem; }
@media (max-width:600px){ .fc-row-top{ grid-template-columns:1fr; } }
.fc-imgs { display:grid; grid-template-columns:1fr 1fr; gap:.7rem; margin-top:.7rem; }
.fc-drop { border:1.5px dashed var(--border-color); border-radius:8px; padding:.6rem; text-align:center; font-size:.78rem; color:var(--text-muted); cursor:pointer; min-height:74px; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:.3rem; position:relative; }
.fc-drop:hover { border-color:var(--primary-color); }
.fc-drop img { max-width:100%; max-height:120px; border-radius:6px; }
.fc-drop .fc-soon { position:absolute; top:4px; right:4px; background:#fde68a; color:#92400e; font-size:.62rem; font-weight:700; padding:.1rem .35rem; border-radius:4px; }
.fc-drop .fc-ai { background:#bbf7d0; color:#166534; }
.fc-ocr-status { display:block; font-size:.72rem; margin-top:.25rem; min-height:1em; }
.fc-st-load { color:var(--text-muted); }
.fc-st-ok { color:#166534; }
.fc-st-warn { color:#b45309; }
.fc-result { display:flex; justify-content:flex-end; gap:1.2rem; align-items:center; margin-top:.7rem; font-size:.9rem; }
.fc-result b { font-size:1.05rem; }
.fc-cost { color:var(--primary-color); font-weight:800; }
.fc-total { display:flex; justify-content:space-between; align-items:center; padding:.9rem 1.1rem; border-top:2px solid var(--border-color); font-weight:700; }
.fc-total .amt { font-size:1.4rem; color:var(--primary-color); font-weight:800; }
.page-head { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; margin-bottom:1.25rem; }
.page-head h1 { margin:0; font-size:1.5rem; font-weight:800; }
.fc-del { background:none; border:none; color:#ef4444; cursor:pointer; font-size:.9rem; }
.fc-qbadge { background:#06c755; color:#fff; font-size:.72rem; font-weight:700; border-radius:999px; padding:.05rem .5rem; min-width:1.3rem; text-align:center; }
.fc-q-note { font-size:.8rem; color:var(--text-muted); margin-bottom:.9rem; }
.fc-q-item { display:grid; grid-template-columns:140px 1fr; gap:1rem; border:1px solid var(--border-color); border-radius:10px; padding:.9rem; margin-bottom:.8rem; background:var(--bg-hover); }
@media (max-width:600px){ .fc-q-item{ grid-template-columns:1fr; } }
.fc-q-img img { width:100%; max-height:130px; object-fit:contain; border-radius:7px; background:#fff; border:1px solid var(--border-color); }
.fc-q-fields { display:flex; flex-direction:column; gap:.6rem; }
.fc-q-sender { font-size:.85rem; font-weight:600; }
.fc-q-row { display:grid; grid-template-columns:1.4fr 1fr 1fr; gap:.6rem; }
@media (max-width:600px){ .fc-q-row{ grid-template-columns:1fr; } }
.fc-q-row label { display:flex; flex-direction:column; gap:.25rem; font-size:.72rem; font-weight:700; color:var(--text-muted); }
.fc-q-row select, .fc-q-row input { border:1.5px solid var(--border-color); border-radius:7px; padding:.4rem .6rem; font-size:.88rem; background:var(--bg-card); color:var(--text-primary); height:36px; outline:none; }
.fc-q-row select:focus, .fc-q-row input:focus { border-color:var(--primary-color); }
.fc-q-actions { display:flex; align-items:center; gap:.6rem; flex-wrap:wrap; }
.fc-q-msg { font-size:.8rem; }
.fc-q-item.is-done { opacity:.55; }
.fc-q-summary:not(:empty) { margin-top:1rem; padding-top:.8rem; border-top:2px dashed var(--border-color); }
.fc-q-sumttl { font-size:.8rem; font-weight:700; color:var(--text-muted); margin-bottom:.3rem; }
.fc-q-sumrow { display:flex; justify-content:space-between; align-items:center; gap:1rem; padding:.55rem .9rem; border:1px solid #bbf7d0; border-radius:8px; background:#f0fdf4; margin-top:.5rem; font-size:.88rem; flex-wrap:wrap; }
.fc-q-sumrow .who { font-weight:700; }
.fc-q-sumrow .calc { color:#166534; }
.fc-q-sumrow .cost { font-weight:800; color:var(--primary-color); font-size:1.05rem; }
.fc-q-sumrow.warn { background:#fffbeb; border-color:#fde68a; }
.fc-q-sumrow.warn .calc { color:#92400e; }
.fc-conf-tbl { width:100%; border-collapse:collapse; font-size:.86rem; min-width:560px; }
.fc-conf-tbl th { text-align:left; font-size:.72rem; text-transform:uppercase; color:var(--text-muted); padding:.4rem .6rem; border-bottom:1.5px solid var(--border-color); white-space:nowrap; }
.fc-conf-tbl td { padding:.5rem .6rem; border-bottom:1px solid var(--border-color); white-space:nowrap; }
.fc-conf-tbl .fc-cost { font-weight:800; color:var(--primary-color); }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<div class="main-content-pusher" id="mainContentPusher">
<main class="fc-page">

<div class="page-head">
    <div>
        <div style="font-size:.8rem; color:var(--text-muted); margin-bottom:.2rem;">
            <i class="fas fa-gas-pump" style="color:#16a34a"></i> ค่าใช้จ่ายสายส่ง
        </div>
        <h1>คำนวณค่าน้ำมัน (เลขไมล์)</h1>
    </div>
    <div style="display:flex; gap:.5rem; align-items:center; flex-shrink:0; flex-wrap:wrap; justify-content:flex-end;">
        <a href="<?= BASE_URL ?>pages/accounting/fuel_rate_staff.php" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-truck"></i> เรทต่อคัน
        </a>
        <a href="<?= BASE_URL ?>pages/accounting/line_settings.php" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-gear"></i> ตั้งค่า LINE
        </a>
        <a href="<?= BASE_URL ?>pages/accounting/delivery_expenses.php" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-arrow-left"></i> กลับ
        </a>
    </div>
</div>

<?php if ($flash): ?><div class="fc-alert-ok"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="fc-alert-err"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if ($currentRate === null): ?>
<div class="fc-alert-warn"><i class="fas fa-triangle-exclamation"></i> ยังไม่ได้ตั้งเรทน้ำมัน — กรุณาตั้งเรทบาท/กม. ทางด้านซ้ายก่อน จึงจะคำนวณค่าน้ำมันได้</div>
<?php endif; ?>

<div class="fc-grid">

    <!-- ── การ์ดเรทน้ำมัน ───────────────────────────────── -->
    <div class="fc-card">
        <div class="fc-card-head"><i class="fas fa-coins"></i> เรทน้ำมันปัจจุบัน</div>
        <div class="fc-card-body">
            <div>
                <span class="fc-rate-now"><?= $currentRate !== null ? number_format($currentRate, 2) : '—' ?></span>
                <span class="fc-rate-unit">บาท/กม.</span>
            </div>

            <form method="POST" style="margin-top:1rem;">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="action" value="set_rate">
                <div class="fc-fg">
                    <label>ตั้งเรทใหม่ (บาท/กม.)</label>
                    <input type="number" name="rate_per_km" step="0.01" min="0" placeholder="เช่น 4.50" required>
                </div>
                <div class="fc-fg">
                    <label>มีผลตั้งแต่วันที่</label>
                    <input type="date" name="effective_date" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="fc-fg">
                    <label>หมายเหตุ (ถ้ามี)</label>
                    <input type="text" name="note" placeholder="เช่น ปรับตามราคาน้ำมัน">
                </div>
                <button type="submit" class="btn btn-primary" style="width:100%;">
                    <i class="fas fa-save"></i> บันทึกเรท
                </button>
            </form>

            <?php if ($rateHistory): ?>
            <div class="fc-hist">
                <div style="font-weight:700; margin-bottom:.3rem;">ประวัติเรท</div>
                <table>
                    <?php foreach ($rateHistory as $h): ?>
                    <tr>
                        <td><?= htmlspecialchars($h['effective_date']) ?></td>
                        <td style="text-align:right; font-weight:600;"><?= number_format((float)$h['rate_per_km'], 2) ?></td>
                        <td style="color:var(--text-muted);"><?= htmlspecialchars((string)$h['note']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ── การ์ดคำนวณ ───────────────────────────────────── -->
    <div class="fc-card">
        <div class="fc-card-head"><i class="fas fa-calculator"></i> คำนวณค่าน้ำมันต่อพนักงาน</div>
        <div class="fc-card-body">
            <div id="fcRows"></div>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fcAddRow()">
                <i class="fas fa-plus"></i> เพิ่มพนักงาน
            </button>
        </div>
        <div class="fc-total">
            <span>รวมค่าน้ำมันทั้งหมด</span>
            <span class="amt" id="fcGrandTotal">0.00 บาท</span>
        </div>
    </div>

</div>

<!-- ── รายการรอตรวจจาก LINE (เฟส 2) ─────────────────────────────── -->
<div class="fc-card" style="margin-top:1.5rem;">
    <div class="fc-card-head">
        <i class="fab fa-line" style="color:#06c755"></i> รายการเลขไมล์รอตรวจ (จากกลุ่ม LINE)
        <span id="fcQCount" class="fc-qbadge"><?= count($pendingQueue) ?></span>
        <span id="fcQNew" style="display:none; font-size:.78rem; color:#16a34a; font-weight:700;"></span>
        <button type="button" class="btn btn-sm btn-outline-secondary" style="margin-left:auto;" onclick="location.reload()">
            <i class="fas fa-rotate"></i> โหลดรายการใหม่
        </button>
    </div>
    <div class="fc-card-body">
        <?php if (!$pendingQueue): ?>
            <div id="fcQEmpty" style="color:var(--text-muted); font-size:.88rem;">
                <i class="fas fa-inbox"></i> ยังไม่มีรูปรอตรวจ — เมื่อคนขับส่งรูปเลขไมล์เข้ากลุ่ม ระบบจะอ่านเลขแล้วนำมาแสดงที่นี่ให้บัญชียืนยัน
            </div>
        <?php else: ?>
            <div class="fc-q-note">ตรวจรูป + เลขที่ AI อ่าน → เลือกพนักงาน/ต้น-ปลาย → กดยืนยัน (ระบบจะจำการจับคู่ LINE→พนักงานให้ครั้งหน้า)</div>
            <div id="fcQList">
            <?php foreach ($pendingQueue as $q): ?>
                <div class="fc-q-item" data-id="<?= (int)$q['id'] ?>">
                    <div class="fc-q-img">
                        <img src="<?= htmlspecialchars((string)$q['image_data']) ?>" alt="มิเตอร์">
                    </div>
                    <div class="fc-q-fields">
                        <div class="fc-q-sender">
                            <i class="fas fa-user"></i> <?= htmlspecialchars((string)($q['line_display_name'] ?: 'ไม่ทราบชื่อผู้ส่ง')) ?>
                            <span style="color:var(--text-muted);"> · ส่งเมื่อ <?= htmlspecialchars(fcLocalTime($q['created_at'] ?? null)) ?></span>
                        </div>
                        <div class="fc-q-row">
                            <label>พนักงาน
                                <select class="fc-q-staff">
                                    <option value="">— เลือก —</option>
                                    <?php foreach ($staff as $s): ?>
                                        <option value="<?= (int)$s['id'] ?>" <?= (int)$q['delivery_staff_id'] === (int)$s['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($s['full_name'] . ($s['nickname'] ? ' (' . $s['nickname'] . ')' : '')) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>ประเภท
                                <select class="fc-q-kind">
                                    <option value="start" <?= $q['reading_kind'] === 'start' ? 'selected' : '' ?>>ไมล์ต้นทาง</option>
                                    <option value="end" <?= $q['reading_kind'] === 'end' ? 'selected' : '' ?>>ไมล์ปลายทาง</option>
                                </select>
                            </label>
                            <label>เลขไมล์ (AI อ่าน — แก้ได้)
                                <input type="number" class="fc-q-reading" value="<?= $q['reading'] !== null ? (int)$q['reading'] : '' ?>" placeholder="พิมพ์เลข">
                            </label>
                        </div>
                        <div class="fc-q-actions">
                            <button type="button" class="btn btn-sm btn-primary fc-q-confirm"><i class="fas fa-check"></i> ยืนยันถูกต้อง</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary fc-q-reject"><i class="fas fa-xmark"></i> ไม่ใช่/ทิ้ง</button>
                            <span class="fc-q-msg"></span>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
            <div id="fcQSummary" class="fc-q-summary"></div>
        <?php endif; ?>
    </div>
</div>

<!-- ── ผลที่ยืนยันแล้ว ─────────────────────────────── -->
<div class="fc-card" style="margin-top:1.5rem;">
    <div class="fc-card-head">
        <i class="fas fa-circle-check" style="color:#16a34a"></i> ผลที่ยืนยันแล้ว — ค่าน้ำมันต่อคนรถ
        <form method="GET" style="margin-left:auto; display:flex; gap:.4rem; align-items:center;">
            <label style="font-size:.76rem; color:var(--text-muted); font-weight:600;">ดูวันที่</label>
            <input type="date" name="date" value="<?= htmlspecialchars($filterDate) ?>" onchange="this.form.submit()"
                   style="border:1.5px solid var(--border-color); border-radius:7px; padding:.3rem .5rem; font-size:.84rem; height:34px;">
            <?php if ($filterDate !== ''): ?>
                <a href="<?= BASE_URL ?>pages/accounting/fuel_calc.php" class="btn btn-sm btn-outline-secondary">ทั้งหมด</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="fc-card-body" style="overflow-x:auto;">
        <?php if (!$confirmedGroups): ?>
            <div style="color:var(--text-muted); font-size:.88rem;">
                <i class="fas fa-inbox"></i> <?= $filterDate !== '' ? 'ไม่มีผลที่ยืนยันแล้วในวันที่ ' . htmlspecialchars($filterDate) : 'ยังไม่มีผลที่ยืนยันแล้ว' ?>
            </div>
        <?php else: ?>
        <table class="fc-conf-tbl">
            <thead><tr>
                <th>คนรถ</th><th>วันที่</th><th>รับรูปเมื่อ</th><th style="text-align:right;">ไมล์ต้น</th>
                <th style="text-align:right;">ไมล์ปลาย</th><th style="text-align:right;">ระยะทาง</th>
                <th style="text-align:right;">เรท</th><th style="text-align:right;">ค่าน้ำมัน</th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($confirmedGroups as $g):
                $tFirst = fcLocalHM($g['first_at'] ?? null);
                $tLast  = fcLocalHM($g['last_at'] ?? null);
                $tRange = $tFirst === $tLast ? $tFirst : ($tFirst . '–' . $tLast);
            ?>
                <tr>
                    <td><?= htmlspecialchars($g['staff_name'] ?? ('พนักงาน id ' . $g['delivery_staff_id'])) ?></td>
                    <td><?= htmlspecialchars((string)$g['work_date']) ?></td>
                    <td style="color:var(--text-muted);"><?= htmlspecialchars($tRange) ?> น.</td>
                    <td style="text-align:right;"><?= number_format((int)$g['min_r']) ?></td>
                    <td style="text-align:right;"><?= number_format((int)$g['max_r']) ?></td>
                    <td style="text-align:right;"><?= number_format($g['distance']) ?> กม.</td>
                    <td style="text-align:right;"><?= $g['rate'] !== null ? number_format((float)$g['rate'], 2) : '—' ?></td>
                    <td style="text-align:right;" class="fc-cost"><?= $g['cost'] !== null ? number_format($g['cost'], 2) . ' บาท' : '— ยังไม่ตั้งเรท' ?></td>
                    <td style="text-align:center;">
                        <button type="button" class="btn btn-sm btn-outline-secondary fc-conf-edit"
                                data-staff="<?= (int)$g['delivery_staff_id'] ?>" data-date="<?= htmlspecialchars((string)$g['work_date']) ?>">
                            <i class="fas fa-pen"></i> แก้ไข
                        </button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        <div style="font-size:.76rem; color:var(--text-muted); margin-top:.7rem; line-height:1.6;">
            <i class="fas fa-info-circle"></i> ระยะทาง = ไมล์ปลาย − ไมล์ต้น ; ค่าน้ำมัน = ระยะทาง × เรท (ล็อก ณ ตอนยืนยัน)<br>
            กด "แก้ไข" = ดึงรายการกลับไปคิวรอตรวจ เพื่อแก้คนรถ/เลขไมล์ แล้วยืนยันใหม่ · ขั้นถัดไป (เฟส 3): โพสต์เข้าบัญชีค่าใช้จ่ายจริง
        </div>
    </div>
</div>

</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
</div>

<script>
const FC_RATE = <?= $currentRate !== null ? json_encode($currentRate) : 'null' ?>;
const FC_STAFF = <?= json_encode($staff ?: [], JSON_UNESCAPED_UNICODE) ?>;
const FC_STAFF_RATES = <?= json_encode((object)$staffRates, JSON_UNESCAPED_UNICODE) ?>; // staffId -> เรทที่ใช้จริง
const FC_OCR_ENABLED = <?= (defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '') ? 'true' : 'false' ?>;
const FC_CSRF = <?= json_encode($csrfToken) ?>;
const FC_OCR_URL = <?= json_encode(BASE_URL . 'api/ocr_odometer.php') ?>;
let fcSeq = 0;

function fcStaffOptions() {
    let opts = '<option value="">— เลือกพนักงาน —</option>';
    for (const s of FC_STAFF) {
        const label = s.nickname ? (s.full_name + ' (' + s.nickname + ')') : s.full_name;
        opts += '<option value="' + s.id + '">' + label + '</option>';
    }
    return opts;
}

function fcAddRow() {
    const id = ++fcSeq;
    const div = document.createElement('div');
    div.className = 'fc-row';
    div.dataset.id = id;
    div.innerHTML = `
        <div class="fc-row-top">
            <div class="fc-fg" style="margin:0;">
                <label>พนักงานสายส่ง</label>
                <select>${fcStaffOptions()}</select>
            </div>
            <div class="fc-fg" style="margin:0;">
                <label>ไมล์ต้นทาง</label>
                <input type="number" class="fc-start" step="1" min="0" placeholder="0" oninput="fcCalc(${id})">
            </div>
            <div class="fc-fg" style="margin:0;">
                <label>ไมล์ปลายทาง</label>
                <input type="number" class="fc-end" step="1" min="0" placeholder="0" oninput="fcCalc(${id})">
            </div>
        </div>
        <div class="fc-imgs">
            <div>
                <label class="fc-drop" data-target="start">
                    <span class="${FC_OCR_ENABLED ? 'fc-soon fc-ai' : 'fc-soon'}">${FC_OCR_ENABLED ? 'AI อ่านเลข' : 'OCR เร็วๆ นี้'}</span>
                    <i class="fas fa-image"></i><span class="fc-hint">วางรูปมิเตอร์ต้นทาง</span>
                    <input type="file" accept="image/*" hidden>
                </label>
                <small class="fc-ocr-status"></small>
            </div>
            <div>
                <label class="fc-drop" data-target="end">
                    <span class="${FC_OCR_ENABLED ? 'fc-soon fc-ai' : 'fc-soon'}">${FC_OCR_ENABLED ? 'AI อ่านเลข' : 'OCR เร็วๆ นี้'}</span>
                    <i class="fas fa-image"></i><span class="fc-hint">วางรูปมิเตอร์ปลายทาง</span>
                    <input type="file" accept="image/*" hidden>
                </label>
                <small class="fc-ocr-status"></small>
            </div>
        </div>
        <div class="fc-result">
            <span>ระยะทาง: <b class="fc-dist">0</b> กม.</span>
            <span>ค่าน้ำมัน: <b class="fc-cost">0.00</b> บาท</span>
            <button type="button" class="fc-del" onclick="fcDelRow(${id})" title="ลบแถว"><i class="fas fa-trash"></i></button>
        </div>`;
    document.getElementById('fcRows').appendChild(div);
    fcBindImages(div);
}

function fcCalc(id) {
    const row = document.querySelector('.fc-row[data-id="' + id + '"]');
    if (!row) return;
    const start = parseFloat(row.querySelector('.fc-start').value) || 0;
    const end = parseFloat(row.querySelector('.fc-end').value) || 0;
    let dist = end - start;
    if (dist < 0) dist = 0; // ปลายทางต้องมากกว่าต้นทาง
    const cost = FC_RATE !== null ? dist * FC_RATE : 0;
    row.querySelector('.fc-dist').textContent = dist.toLocaleString();
    row.querySelector('.fc-cost').textContent = cost.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
    fcGrandTotal();
}

function fcGrandTotal() {
    let total = 0;
    document.querySelectorAll('.fc-row').forEach(r => {
        const start = parseFloat(r.querySelector('.fc-start').value) || 0;
        const end = parseFloat(r.querySelector('.fc-end').value) || 0;
        let dist = end - start; if (dist < 0) dist = 0;
        if (FC_RATE !== null) total += dist * FC_RATE;
    });
    document.getElementById('fcGrandTotal').textContent =
        total.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2}) + ' บาท';
}

function fcDelRow(id) {
    const row = document.querySelector('.fc-row[data-id="' + id + '"]');
    if (row) { row.remove(); fcGrandTotal(); }
}

// วางรูป/เลือกไฟล์ → แสดง preview (ยังไม่อ่านเลข — รอ API key เฟส OCR)
function fcBindImages(row) {
    row.querySelectorAll('.fc-drop').forEach(drop => {
        const input = drop.querySelector('input[type=file]');
        drop.addEventListener('click', () => input.click());
        input.addEventListener('change', () => { if (input.files[0]) fcShowPreview(drop, input.files[0]); });
        drop.addEventListener('paste', e => {
            const item = [...(e.clipboardData?.items || [])].find(i => i.type.startsWith('image/'));
            if (item) fcShowPreview(drop, item.getAsFile());
        });
        drop.setAttribute('tabindex', '0'); // ให้ paste ลงช่องนี้ได้
    });
}

function fcShowPreview(drop, file) {
    const reader = new FileReader();
    reader.onload = e => {
        drop.querySelectorAll('i,span:not(.fc-soon)').forEach(el => el.style.display = 'none');
        let img = drop.querySelector('img');
        if (!img) { img = document.createElement('img'); drop.appendChild(img); }
        img.src = e.target.result;
        if (FC_OCR_ENABLED) fcRunOcr(drop, e.target.result);
    };
    reader.readAsDataURL(file);
}

// ส่งรูปไป Gemini อ่านเลข → เติมช่องไมล์ (ต้นทาง/ปลายทาง) อัตโนมัติ
async function fcRunOcr(drop, dataUrl) {
    const row = drop.closest('.fc-row');
    const input = row.querySelector(drop.dataset.target === 'end' ? '.fc-end' : '.fc-start');
    const status = drop.parentElement.querySelector('.fc-ocr-status');
    if (status) { status.className = 'fc-ocr-status fc-st-load'; status.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังอ่านเลข...'; }
    try {
        const fd = new FormData();
        fd.append('image_data', dataUrl);
        fd.append('csrf_token', FC_CSRF);
        const res = await fetch(FC_OCR_URL, { method: 'POST', headers: { 'X-CSRF-Token': FC_CSRF }, body: fd });
        const data = await res.json();
        if (data.success && data.reading !== null && data.reading !== undefined) {
            input.value = data.reading;
            fcCalc(row.dataset.id);
            if (status) { status.className = 'fc-ocr-status fc-st-ok'; status.innerHTML = '<i class="fas fa-check"></i> อ่านได้: ' + Number(data.reading).toLocaleString() + ' (แก้ได้ถ้าผิด)'; }
        } else {
            if (status) { status.className = 'fc-ocr-status fc-st-warn'; status.textContent = '⚠ ' + (data.error || 'อ่านเลขไม่ได้ — พิมพ์เอง'); }
        }
    } catch (err) {
        if (status) { status.className = 'fc-ocr-status fc-st-warn'; status.textContent = '⚠ อ่านไม่สำเร็จ — พิมพ์เอง'; }
    }
}

// เริ่มต้น 1 แถว
fcAddRow();

// ── คิวรอตรวจจาก LINE: ยืนยัน/ปฏิเสธ ───────────────────────────────
const FC_QUEUE_URL = <?= json_encode(BASE_URL . 'api/odometer_queue_action.php') ?>;
const FC_QUEUE_COUNT_URL = <?= json_encode(BASE_URL . 'api/odometer_queue_count.php') ?>;
const FC_QUEUE_SHOWN = <?= count($pendingQueue) ?>; // จำนวนที่หน้านี้แสดงตอนโหลด

function fcQUpdateCount(delta) {
    const el = document.getElementById('fcQCount');
    if (!el) return;
    el.textContent = Math.max(0, (parseInt(el.textContent, 10) || 0) + delta);
}

async function fcQSend(item, payload) {
    const fd = new FormData();
    fd.append('csrf_token', FC_CSRF);
    Object.entries(payload).forEach(([k, v]) => fd.append(k, v));
    const res = await fetch(FC_QUEUE_URL, { method: 'POST', headers: { 'X-CSRF-Token': FC_CSRF }, body: fd });
    return res.json();
}

document.getElementById('fcQList')?.addEventListener('click', async (e) => {
    const confirmBtn = e.target.closest('.fc-q-confirm');
    const rejectBtn  = e.target.closest('.fc-q-reject');
    if (!confirmBtn && !rejectBtn) return;

    const item = e.target.closest('.fc-q-item');
    const id   = item.dataset.id;
    const msg  = item.querySelector('.fc-q-msg');

    if (rejectBtn) {
        if (!confirm('ทิ้งรายการนี้ (ไม่ใช่มิเตอร์/รูปเสีย)?')) return;
        msg.style.color = 'var(--text-muted)'; msg.textContent = 'กำลังทิ้ง...';
        const d = await fcQSend(item, { id, action: 'reject' });
        if (d.success) { item.classList.add('is-done'); item.style.display = 'none'; fcQUpdateCount(-1); fcQRecalc(); }
        else { msg.style.color = '#b91c1c'; msg.textContent = d.error || 'ไม่สำเร็จ'; }
        return;
    }

    // confirm
    const staffId = item.querySelector('.fc-q-staff').value;
    const kind    = item.querySelector('.fc-q-kind').value;
    const reading = item.querySelector('.fc-q-reading').value;
    if (!staffId) { msg.style.color = '#b91c1c'; msg.textContent = 'กรุณาเลือกพนักงาน'; return; }
    if (!reading) { msg.style.color = '#b91c1c'; msg.textContent = 'กรุณากรอกเลขไมล์'; return; }

    msg.style.color = 'var(--text-muted)'; msg.textContent = 'กำลังบันทึก...';
    const d = await fcQSend(item, { id, action: 'confirm', delivery_staff_id: staffId, reading_kind: kind, reading });
    if (d.success) {
        msg.style.color = '#166534'; msg.innerHTML = '<i class="fas fa-check"></i> ยืนยันแล้ว';
        item.classList.add('is-done');
        setTimeout(() => { item.style.display = 'none'; fcQRecalc(); }, 800);
        fcQUpdateCount(-1);
    } else {
        msg.style.color = '#b91c1c'; msg.textContent = d.error || 'ไม่สำเร็จ';
    }
});

// ── คำนวณสรุปต่อคนรถ (live): เลขมาก − เลขน้อย = ระยะทาง × เรท = ค่าน้ำมัน ──
function fcQRecalc() {
    const sum = document.getElementById('fcQSummary');
    if (!sum) return;
    const groups = {}; // staffId -> { name, readings:[] }
    document.querySelectorAll('#fcQList .fc-q-item').forEach(item => {
        if (item.style.display === 'none') return;               // ข้ามที่ยืนยัน/ทิ้งแล้ว
        const sel = item.querySelector('.fc-q-staff');
        if (!sel.value) return;
        const rd = parseFloat((item.querySelector('.fc-q-reading').value || '').replace(/,/g, ''));
        if (!isFinite(rd)) return;
        if (!groups[sel.value]) groups[sel.value] = { id: sel.value, name: sel.options[sel.selectedIndex].text, readings: [] };
        groups[sel.value].readings.push(rd);
    });
    let html = '';
    Object.values(groups).forEach(g => {
        if (g.readings.length < 2) {
            html += `<div class="fc-q-sumrow warn"><span class="who">${g.name}</span>` +
                `<span class="calc">มีเลขไมล์ ${g.readings.length} ค่า — ต้องครบ 2 ค่า (ต้นทาง+ปลายทาง) จึงคำนวณได้</span></div>`;
            return;
        }
        const mx = Math.max(...g.readings), mn = Math.min(...g.readings), dist = mx - mn;
        // ใช้เรทเฉพาะคันถ้ามี ไม่งั้นเรทรวม
        const rate = (FC_STAFF_RATES[g.id] !== undefined && FC_STAFF_RATES[g.id] !== null) ? FC_STAFF_RATES[g.id] : FC_RATE;
        const cost = rate !== null ? dist * rate : null;
        html += `<div class="fc-q-sumrow"><span class="who">${g.name}</span>` +
            `<span class="calc">${mx.toLocaleString()} − ${mn.toLocaleString()} = <b>${dist.toLocaleString()} กม.</b>` +
            (rate !== null ? ` × ${rate} บาท/กม.` : '') + `</span>` +
            `<span class="cost">${cost !== null ? cost.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' บาท' : '— ยังไม่ตั้งเรท'}</span></div>`;
    });
    sum.innerHTML = html
        ? `<div class="fc-q-sumttl"><i class="fas fa-calculator"></i> สรุปค่าน้ำมันต่อคนรถ (เลขมาก − เลขน้อย × เรท)</div>${html}`
        : '';
}

document.getElementById('fcQList')?.addEventListener('input', e => {
    if (e.target.classList.contains('fc-q-reading')) fcQRecalc();
});
document.getElementById('fcQList')?.addEventListener('change', e => {
    if (e.target.classList.contains('fc-q-staff')) fcQRecalc();
});
fcQRecalc();

// ── แก้ไขผลที่ยืนยันแล้ว: ดึงกลับไปคิวรอตรวจ (reopen) ──
document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.fc-conf-edit');
    if (!btn) return;
    if (!confirm('ดึงรายการนี้กลับไปคิว "รอตรวจ" เพื่อแก้ไข? (ค่าน้ำมันที่คำนวณไว้จะถูกยกเลิกจนกว่าจะยืนยันใหม่)')) return;
    btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    const d = await fcQSend(document.body, { action: 'reopen', delivery_staff_id: btn.dataset.staff, work_date: btn.dataset.date });
    if (d.success) { location.reload(); }
    else { btn.disabled = false; btn.innerHTML = '<i class="fas fa-pen"></i> แก้ไข'; alert(d.error || 'แก้ไขไม่สำเร็จ'); }
});

// ── คอยเช็ครูปใหม่จากไลน์ทุก 30 วิ (รับอัตโนมัติผ่าน webhook อยู่แล้ว แค่หน้านี้ยังไม่รีเฟรช) ──
async function fcQPollNew() {
    try {
        const res = await fetch(FC_QUEUE_COUNT_URL, { headers: { 'X-CSRF-Token': FC_CSRF } });
        const data = await res.json();
        if (!data.success) return;
        const hint = document.getElementById('fcQNew');
        if (data.count > FC_QUEUE_SHOWN) {
            hint.style.display = '';
            hint.innerHTML = '<i class="fas fa-circle-arrow-down"></i> มีรูปใหม่ ' + (data.count - FC_QUEUE_SHOWN) + ' รูป — กด "โหลดรายการใหม่"';
        } else {
            hint.style.display = 'none';
        }
    } catch (e) { /* เงียบไว้ */ }
}
setInterval(fcQPollNew, 30000);
fcQPollNew();
</script>
</body>
</html>
