<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';

requireLogin();

$pdo = getPDO();
$page_title = 'ประวัติการทำงาน (Audit Log)';

$actionLabels = ['create' => 'สร้าง', 'update' => 'เปลี่ยน/แก้ไข', 'delete' => 'ลบ', 'import' => 'นำเข้า'];
$actionColors = ['create' => '#166534', 'update' => '#1e40af', 'delete' => '#991b1b', 'import' => '#9a3412'];

// ── สิทธิ์: admin/accounting เห็นทุกสาย; role อื่นเห็นเฉพาะสายที่ตัวเองเข้าถึงได้ ──
$isFullAccess   = hasAnyRole(['admin', 'accounting']);
$accessibleIds  = $isFullAccess ? [] : getUserAccessibleCenterIds();
$centerOptions  = getUserAccessibleCenters(); // สำหรับ dropdown กรองสาย

// ── ตัวกรอง ──
$fAction = $_GET['action'] ?? '';
$fSearch = trim($_GET['q'] ?? '');
$fFrom   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : '';
$fTo     = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']   ?? '') ? $_GET['to']   : '';
$fCenter = (int) ($_GET['center_id'] ?? 0);
// ถ้าเลือกสายที่ไม่มีสิทธิ์ → ตัดทิ้ง
if ($fCenter > 0 && !canAccessCenter($fCenter)) { $fCenter = 0; }

$rows = [];
$summary = ['create' => 0, 'update' => 0, 'delete' => 0, 'import' => 0];
$blocked = false; // role จำกัดสิทธิ์แต่ไม่มีสายที่เข้าถึงได้เลย → ไม่ต้อง query
try {
    ensureActivityLog($pdo);

    $sql = "SELECT al.id, al.user_name, al.action, al.entity_id, al.description, al.created_at,
                   jr.record_no, jr.center_id, ac.center_code, ac.center_name
            FROM activity_log al
            LEFT JOIN journal_reconciliation jr ON jr.id = al.entity_id
            LEFT JOIN accounting_centers      ac ON ac.id = jr.center_id
            WHERE al.entity = 'journal'";
    $params = [];

    // จำกัดตามสิทธิ์สาย (role ที่ไม่ใช่ admin/accounting)
    if (!$isFullAccess) {
        if (empty($accessibleIds)) {
            $blocked = true;
        } else {
            $ph = implode(',', array_fill(0, count($accessibleIds), '?'));
            $sql .= " AND jr.center_id IN ($ph)";
            foreach ($accessibleIds as $cid) { $params[] = $cid; }
        }
    }
    // กรองสายที่ผู้ใช้เลือก
    if (!$blocked && $fCenter > 0) { $sql .= " AND jr.center_id = ?"; $params[] = $fCenter; }
    // กรองการกระทำ
    if (!$blocked && $fAction !== '' && isset($actionLabels[$fAction])) { $sql .= " AND al.action = ?"; $params[] = $fAction; }
    // ค้นหาในรายละเอียด/เลขที่ใบ
    if (!$blocked && $fSearch !== '') { $sql .= " AND (al.description LIKE ? OR jr.record_no LIKE ?)"; $params[] = '%' . $fSearch . '%'; $params[] = '%' . $fSearch . '%'; }
    // ช่วงวันที่
    if (!$blocked && $fFrom !== '') { $sql .= " AND date(al.created_at) >= ?"; $params[] = $fFrom; }
    if (!$blocked && $fTo   !== '') { $sql .= " AND date(al.created_at) <= ?"; $params[] = $fTo; }

    $sql .= " ORDER BY al.created_at DESC, al.id DESC LIMIT 500";

    if (!$blocked) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            if (isset($summary[$r['action']])) $summary[$r['action']]++;
        }
    }
} catch (Throwable $e) { $rows = []; }

// แยกป้ายสถานะออกจาก description (รูปแบบ: "...: ร่าง → ส่งแล้ว ...") เพื่อไฮไลต์
function alHighlightArrow(string $desc): string {
    $esc = htmlspecialchars($desc);
    // ใส่สีให้ลูกศรเปลี่ยนสถานะ
    return str_replace('→', '<span style="color:#2563eb;font-weight:700">→</span>', $esc);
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
.al-page { padding:1.5rem 1.25rem; max-width:1100px; }
.page-head { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; margin-bottom:1rem; }
.page-head h1 { margin:0; font-size:1.5rem; font-weight:800; }
.al-filters { display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:.75rem; align-items:center; }
.al-filters select, .al-filters input { border:1.5px solid var(--border-color); border-radius:7px; padding:.4rem .7rem; font-size:.88rem; background:var(--bg-card); color:var(--text-primary); height:38px; }
.al-filters label { font-size:.8rem; color:var(--text-muted); }
.al-summary { display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:1rem; font-size:.82rem; }
.al-chip { display:inline-flex; align-items:center; gap:.35rem; padding:.25rem .6rem; border-radius:999px; background:var(--bg-hover); color:var(--text-primary); }
.al-chip b { font-weight:800; }
.al-card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; overflow:hidden; box-shadow:0 1px 4px rgba(0,0,0,.07); }
.al-table { width:100%; border-collapse:collapse; font-size:.88rem; }
.al-table th, .al-table td { padding:.6rem .7rem; text-align:left; border-bottom:1px solid var(--border-color); vertical-align:top; }
.al-table th { font-size:.76rem; text-transform:uppercase; color:var(--text-muted); background:var(--bg-hover); white-space:nowrap; }
.al-act { display:inline-block; padding:.1rem .5rem; border-radius:999px; font-size:.74rem; font-weight:700; color:#fff; }
.al-when { color:var(--text-muted); font-size:.82rem; white-space:nowrap; }
.al-center { display:inline-block; padding:.1rem .45rem; border-radius:6px; font-size:.74rem; font-weight:700; background:#eef2ff; color:#3730a3; white-space:nowrap; }
.al-empty { padding:2.5rem; text-align:center; color:var(--text-muted); }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<div class="main-content-pusher" id="mainContentPusher">
<main class="al-page">

<div class="page-head">
    <div>
        <div style="font-size:.8rem; color:var(--text-muted); margin-bottom:.2rem;">
            <i class="fas fa-clock-rotate-left" style="color:#2563eb"></i> ระบบบัญชี
            <?php if (!$isFullAccess): ?>
                <span style="margin-left:.4rem;color:#9a3412">· เห็นเฉพาะสายที่คุณดูแล</span>
            <?php endif; ?>
        </div>
        <h1>ประวัติการทำงาน (Audit Log)</h1>
    </div>
    <a href="<?= BASE_URL ?>pages/accounting/journal_review.php" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-arrow-left"></i> กลับ
    </a>
</div>

<form class="al-filters" method="GET">
    <?php if (!empty($centerOptions)): ?>
    <select name="center_id" title="สาย/ศูนย์">
        <option value="0">ทุกสาย</option>
        <?php foreach ($centerOptions as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= $fCenter === (int)$c['id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($c['center_code']) ?> — <?= htmlspecialchars($c['center_name']) ?>
        </option>
        <?php endforeach; ?>
    </select>
    <?php endif; ?>
    <select name="action" title="การกระทำ">
        <option value="">ทุกการกระทำ</option>
        <?php foreach ($actionLabels as $k => $l): ?>
        <option value="<?= $k ?>" <?= $fAction === $k ? 'selected' : '' ?>><?= htmlspecialchars($l) ?></option>
        <?php endforeach; ?>
    </select>
    <label>ตั้งแต่ <input type="date" name="from" value="<?= htmlspecialchars($fFrom) ?>"></label>
    <label>ถึง <input type="date" name="to" value="<?= htmlspecialchars($fTo) ?>"></label>
    <input type="text" name="q" value="<?= htmlspecialchars($fSearch) ?>" placeholder="ค้นหา (เลขที่/ข้อความ)">
    <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-search"></i> ค้นหา</button>
    <a href="<?= BASE_URL ?>pages/accounting/journal_audit.php" class="btn btn-sm btn-outline-secondary">ล้าง</a>
</form>

<div class="al-summary">
    <span class="al-chip">รวม <b><?= count($rows) ?></b> รายการ<?= count($rows) >= 500 ? ' (สูงสุด 500)' : '' ?></span>
    <?php foreach ($summary as $k => $cnt): if ($cnt <= 0) continue; ?>
    <span class="al-chip" style="background:<?= $actionColors[$k] ?>22">
        <span class="al-act" style="background:<?= $actionColors[$k] ?>"><?= htmlspecialchars($actionLabels[$k]) ?></span>
        <b><?= $cnt ?></b>
    </span>
    <?php endforeach; ?>
</div>

<div class="al-card">
    <?php if ($blocked): ?>
    <div class="al-empty"><i class="fas fa-lock" style="font-size:1.6rem; opacity:.4;"></i><br>คุณยังไม่ได้รับมอบหมายสายใด ๆ จึงไม่มีประวัติให้แสดง</div>
    <?php elseif (!$rows): ?>
    <div class="al-empty"><i class="fas fa-inbox" style="font-size:1.6rem; opacity:.4;"></i><br>ยังไม่มีประวัติ</div>
    <?php else: ?>
    <table class="al-table">
        <thead><tr><th>เมื่อ</th><th>ผู้ทำ</th><th>การกระทำ</th><th>สาย/ศูนย์</th><th>เลขที่ใบ</th><th>รายละเอียด</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td class="al-when"><?= htmlspecialchars($r['created_at']) ?></td>
            <td><?= htmlspecialchars($r['user_name'] ?? '-') ?></td>
            <td><span class="al-act" style="background:<?= $actionColors[$r['action']] ?? '#6b7280' ?>"><?= htmlspecialchars($actionLabels[$r['action']] ?? $r['action']) ?></span></td>
            <td><?php if (!empty($r['center_code'])): ?><span class="al-center" title="<?= htmlspecialchars($r['center_name'] ?? '') ?>"><?= htmlspecialchars($r['center_code']) ?></span><?php else: ?><span style="color:var(--text-muted)">-</span><?php endif; ?></td>
            <td><?= htmlspecialchars($r['record_no'] ?? '-') ?></td>
            <td><?= alHighlightArrow($r['description'] ?? '') ?></td>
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
