<?php
// pages/accounting/post_audit.php
// Guard เส้น Post (แผนวันที่ 16 มิ.ย.) — ตรวจใบปิดยอดว่า items "ตรงทุกบาท" + สมดุล + ยัง map ครบไหม
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/journal_posting.php';
requireLogin();

$pdo = getPDO();
jpEnsureItemsColumns($pdo);
$page_title = 'ตรวจเส้น Post (Guard)';

function paNormDate(string $v, string $fb): string {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($v)) ? trim($v) : $fb;
}
$from = paNormDate($_GET['from'] ?? '', date('Y-m-01'));
$to   = paNormDate($_GET['to']   ?? '', date('Y-m-t'));
$centerId = max(0, (int)($_GET['center_id'] ?? 0));

$centers = [];
try { $centers = $pdo->query("SELECT id, center_code, center_name FROM accounting_centers WHERE deleted_at IS NULL ORDER BY center_code")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$centerName = [];
foreach ($centers as $c) { $centerName[(int)$c['id']] = $c['center_code']; }

$rows = jpVerifyRange($pdo, $from, $to, $centerId);
$okCount = 0; $issueCount = 0;
foreach ($rows as $r) { $r['ok'] ? $okCount++ : $issueCount++; }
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
.pa-page { padding:1.5rem 1.25rem; max-width:1150px; }
.pa-head { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; margin-bottom:1rem; flex-wrap:wrap; }
.pa-head h1 { margin:0; font-size:1.5rem; font-weight:800; }
.pa-filters { display:flex; gap:.5rem; flex-wrap:wrap; align-items:end; margin-bottom:1rem; }
.pa-filters label { font-size:.78rem; color:var(--text-muted); display:block; }
.pa-filters input, .pa-filters select { border:1.5px solid var(--border-color); border-radius:7px; padding:.4rem .7rem; height:38px; background:var(--bg-card); color:var(--text-primary); }
.pa-summary { display:flex; gap:.6rem; flex-wrap:wrap; margin-bottom:1rem; }
.pa-chip { padding:.3rem .8rem; border-radius:999px; font-weight:700; font-size:.85rem; }
.pa-ok { background:#dcfce7; color:#166534; }
.pa-bad { background:#fee2e2; color:#991b1b; }
.pa-card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; overflow:hidden; box-shadow:0 1px 4px rgba(0,0,0,.07); }
.pa-table { width:100%; border-collapse:collapse; font-size:.86rem; }
.pa-table th, .pa-table td { padding:.55rem .7rem; border-bottom:1px solid var(--border-color); text-align:left; white-space:nowrap; }
.pa-table th { font-size:.74rem; text-transform:uppercase; color:var(--text-muted); background:var(--bg-hover); }
.pa-table td.num { text-align:right; font-variant-numeric:tabular-nums; }
.pa-badge { display:inline-block; padding:.1rem .5rem; border-radius:999px; font-size:.74rem; font-weight:700; }
.pa-badge.good { background:#dcfce7; color:#166534; }
.pa-badge.warn { background:#fef9c3; color:#854d0e; }
.pa-badge.err  { background:#fee2e2; color:#991b1b; }
.pa-issue { color:#991b1b; font-size:.8rem; white-space:normal; }
.pa-empty { padding:2.5rem; text-align:center; color:var(--text-muted); }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<div class="main-content-pusher" id="mainContentPusher">
<main class="pa-page">

<div class="pa-head">
    <div>
        <div style="font-size:.8rem;color:var(--text-muted);margin-bottom:.2rem;"><i class="fas fa-shield-halved" style="color:#2563eb"></i> ระบบบัญชี</div>
        <h1>ตรวจเส้น Post (Guard)</h1>
        <p class="text-muted" style="margin:.25rem 0 0;font-size:.85rem;">ตรวจใบปิดยอดว่า G/L ตรงกับยอดรับ-จ่าย, สมดุล (DR=CR), และ map หมวดครบ</p>
    </div>
    <a href="<?= BASE_URL ?>pages/accounting/journal_review.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> กลับ</a>
</div>

<form class="pa-filters" method="GET">
    <div><label>ตั้งแต่</label><input type="date" name="from" value="<?= htmlspecialchars($from) ?>"></div>
    <div><label>ถึง</label><input type="date" name="to" value="<?= htmlspecialchars($to) ?>"></div>
    <div><label>ศูนย์</label>
        <select name="center_id">
            <option value="0">ทุกศูนย์</option>
            <?php foreach ($centers as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $centerId === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['center_code'].' - '.$c['center_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div><button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> ตรวจ</button></div>
</form>

<div class="pa-summary">
    <span class="pa-chip pa-ok"><i class="fas fa-check"></i> ผ่าน <?= $okCount ?> ใบ</span>
    <span class="pa-chip pa-bad"><i class="fas fa-triangle-exclamation"></i> มีปัญหา <?= $issueCount ?> ใบ</span>
    <span class="pa-chip" style="background:var(--bg-hover)">รวม <?= count($rows) ?> ใบปิดยอด</span>
</div>

<div class="pa-card">
<?php if (!$rows): ?>
    <div class="pa-empty"><i class="fas fa-inbox" style="font-size:1.6rem;opacity:.4"></i><br>ไม่มีใบปิดยอดในช่วงที่เลือก</div>
<?php else: ?>
    <table class="pa-table">
        <thead><tr>
            <th>วันที่</th><th>เลขที่ใบ</th><th>ศูนย์</th>
            <th class="num">รับ (ต้นทาง→Post)</th><th class="num">จ่าย (ต้นทาง→Post)</th>
            <th>สมดุล</th><th>สถานะ</th><th>ปัญหา</th>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= htmlspecialchars($r['record_date']) ?></td>
                <td><?= htmlspecialchars($r['record_no'] ?? '-') ?></td>
                <td><?= htmlspecialchars($centerName[(int)$r['center_id']] ?? '-') ?></td>
                <td class="num"><?= number_format($r['src_recv'],2) ?> → <?= number_format($r['posted_recv'],2) ?>
                    <?= $r['recv_match'] ? '' : ' <i class="fas fa-xmark" style="color:#991b1b"></i>' ?></td>
                <td class="num"><?= number_format($r['src_pay'],2) ?> → <?= number_format($r['posted_pay'],2) ?>
                    <?= $r['pay_match'] ? '' : ' <i class="fas fa-xmark" style="color:#991b1b"></i>' ?></td>
                <td><?= $r['balanced'] ? '<span class="pa-badge good">DR=CR</span>' : '<span class="pa-badge err">ไม่สมดุล</span>' ?></td>
                <td><?php
                    if ($r['ok']) echo '<span class="pa-badge good"><i class="fas fa-check"></i> ผ่าน</span>';
                    elseif ($r['balanced'] && $r['recv_match'] && $r['pay_match']) echo '<span class="pa-badge warn">map ไม่ครบ</span>';
                    else echo '<span class="pa-badge err">มีปัญหา</span>';
                ?></td>
                <td class="pa-issue"><?= $r['issues'] ? htmlspecialchars(implode(' · ', $r['issues'])) : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
</div>
</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
</div>
</body>
</html>
