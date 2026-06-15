<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/journal_workflow.php';

requireLogin();

$pdo = getPDO();
jwEnsureColumns($pdo); // กันคอลัมน์ audit หาย (migration ยังไม่ deploy NAS)
$page_title = 'ส่ง–ตรวจ–ปิดยอด';
$csrfToken = generateCsrfToken();
$wfRole = jwCurrentRole();
$isAdmin = ($wfRole === 'admin');                         // ผู้ดูแล = ทำได้ทุกขั้น
$isAcct  = ($wfRole === 'accounting' || $isAdmin);

// ── ตัวกรองสถานะ (tab) ─────────────────────────────────────────────────────
$statusKeys = array_keys(jwStatuses());
// แท็บเริ่มต้น: ผู้ดูแล=ทั้งหมด, บัญชี=ส่งแล้ว(รอตรวจ), สาขา=ร่าง(รอส่ง)
$filter = $_GET['status'] ?? ($isAdmin ? 'all' : ($isAcct ? 'submitted' : 'draft'));
if ($filter !== 'all' && !in_array($filter, $statusKeys, true)) $filter = 'all';

// นับจำนวนต่อสถานะ (สำหรับ badge บน tab)
$counts = ['all' => 0];
foreach ($statusKeys as $k) $counts[$k] = 0;
try {
    // ไม่นับใบที่ลบแล้ว (status='deleted') — กันของที่ลบไปโผล่ในหน้า workflow
    foreach ($pdo->query("SELECT COALESCE(status,'draft') s, COUNT(*) c FROM journal_reconciliation WHERE COALESCE(status,'draft') <> 'deleted' GROUP BY COALESCE(status,'draft')") as $r) {
        $counts[$r['s']] = (int)$r['c'];
        $counts['all'] += (int)$r['c'];
    }
} catch (Throwable $e) { /* ตารางยังไม่พร้อม */ }

// ── ดึงรายการ ───────────────────────────────────────────────────────────────
// แท็บ "ทั้งหมด" = ทุกสถานะ ยกเว้นที่ลบแล้ว
$where = $filter === 'all'
    ? "WHERE COALESCE(jr.status,'draft') <> 'deleted'"
    : "WHERE COALESCE(jr.status,'draft') = " . $pdo->quote($filter);
$rows = [];
try {
    $rows = $pdo->query(
        "SELECT jr.id, jr.record_no, jr.record_date, COALESCE(jr.status,'draft') AS status,
                jr.submitted_at, jr.closed_at, jr.return_reason,
                ac.center_code, ac.center_name,
                (SELECT COUNT(*) FROM journal_reconciliation_received r WHERE r.reconciliation_id = jr.id) AS n_items,
                (SELECT COALESCE(SUM(total_received),0) FROM journal_reconciliation_received r WHERE r.reconciliation_id = jr.id) AS sum_recv
         FROM journal_reconciliation jr
         LEFT JOIN accounting_centers ac ON ac.id = jr.center_id
         $where
         ORDER BY jr.record_date DESC, jr.id DESC
         LIMIT 300"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $rows = []; }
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
.jr-page { padding:1.5rem 1.25rem; max-width:1100px; }
.page-head { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; margin-bottom:1rem; }
.page-head h1 { margin:0; font-size:1.5rem; font-weight:800; }
.jr-role { font-size:.8rem; color:var(--text-muted); }
.jr-tabs { display:flex; gap:.4rem; flex-wrap:wrap; margin-bottom:1rem; }
.jr-tab { display:inline-flex; align-items:center; gap:.4rem; padding:.4rem .8rem; border-radius:999px; font-size:.85rem; font-weight:600;
          text-decoration:none; border:1.5px solid var(--border-color); color:var(--text-muted); background:var(--bg-card); }
.jr-tab.active { border-color:var(--primary-color); color:var(--primary-color); background:var(--bg-hover); }
.jr-tab .cnt { font-size:.72rem; background:var(--bg-hover); border-radius:999px; padding:0 .4rem; }
.jr-card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; overflow:hidden; box-shadow:0 1px 4px rgba(0,0,0,.07); }
.jr-table { width:100%; border-collapse:collapse; font-size:.88rem; }
.jr-table th, .jr-table td { padding:.6rem .7rem; text-align:left; border-bottom:1px solid var(--border-color); white-space:nowrap; }
.jr-table th { font-size:.76rem; text-transform:uppercase; letter-spacing:.3px; color:var(--text-muted); background:var(--bg-hover); }
.jr-table td.num { text-align:right; font-variant-numeric:tabular-nums; }
.jr-actions { display:flex; gap:.35rem; justify-content:flex-end; }
.jr-empty { padding:2.5rem; text-align:center; color:var(--text-muted); }
.btn-xs { padding:.28rem .6rem; font-size:.78rem; border-radius:6px; font-weight:600; border:none; cursor:pointer; display:inline-flex; align-items:center; gap:.3rem; }
.btn-success{background:#16a34a;color:#fff;} .btn-warning{background:#ea580c;color:#fff;}
.btn-primary{background:#2563eb;color:#fff;} .jr-actions .btn-xs:hover{opacity:.9;}
.jr-modal-bg { position:fixed; inset:0; background:rgba(0,0,0,.5); display:none; align-items:center; justify-content:center; z-index:1000; }
.jr-modal { background:var(--bg-card); border-radius:12px; padding:1.3rem; width:min(420px,92vw); }
.jr-modal h3 { margin:0 0 .6rem; font-size:1.05rem; }
.jr-modal textarea { width:100%; min-height:80px; border:1.5px solid var(--border-color); border-radius:8px; padding:.6rem; font-family:inherit; box-sizing:border-box; }
.jr-modal-actions { display:flex; gap:.5rem; justify-content:flex-end; margin-top:.8rem; }
.jr-note { font-size:.78rem; color:#9a3412; }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<div class="main-content-pusher" id="mainContentPusher">
<main class="jr-page">

<div class="page-head">
    <div>
        <div style="font-size:.8rem; color:var(--text-muted); margin-bottom:.2rem;">
            <i class="fas fa-clipboard-check" style="color:#2563eb"></i> ระบบบัญชี
        </div>
        <h1>ส่ง–ตรวจ–ปิดยอด</h1>
        <div class="jr-role">บทบาทของคุณ: <strong><?= $isAdmin ? 'ผู้ดูแล (ทำได้ทุกขั้น)' : ($isAcct ? 'ทีมบัญชี (ตรวจ/ปิดยอด)' : 'พนักงานสาขา (ส่งให้บัญชี)') ?></strong></div>
    </div>
    <a href="<?= BASE_URL ?>pages/accounting/journal_audit.php" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-clock-rotate-left"></i> ประวัติ (Audit Log)
    </a>
</div>

<div class="jr-tabs">
    <?php
    $tabs = ['all' => 'ทั้งหมด'] + array_map(fn($m) => $m['label'], jwStatuses());
    foreach ($tabs as $k => $label):
        $active = ($k === $filter) ? ' active' : '';
    ?>
    <a class="jr-tab<?= $active ?>" href="?status=<?= $k ?>">
        <?php if ($k !== 'all') { $m = jwStatuses()[$k]; echo '<i class="fas '.$m['icon'].'" style="color:'.$m['color'].'"></i>'; } ?>
        <?= htmlspecialchars($label) ?>
        <span class="cnt"><?= $counts[$k] ?? 0 ?></span>
    </a>
    <?php endforeach; ?>
</div>

<div class="jr-card">
    <?php if (!$rows): ?>
    <div class="jr-empty"><i class="fas fa-inbox" style="font-size:1.6rem; opacity:.4;"></i><br>ไม่มีรายการในสถานะนี้</div>
    <?php else: ?>
    <table class="jr-table">
        <thead><tr>
            <th>เลขที่</th><th>วันที่</th><th>ศูนย์</th><th class="num">รายการ</th><th class="num">ยอดรับ</th>
            <th>สถานะ</th><th style="text-align:right;">การทำงาน</th>
        </tr></thead>
        <tbody>
        <?php foreach ($rows as $r):
            $allowed = jwAllowedTransitions($r['status'], $wfRole);
        ?>
        <tr data-id="<?= (int)$r['id'] ?>">
            <td><strong><?= htmlspecialchars($r['record_no']) ?></strong></td>
            <td><?= htmlspecialchars($r['record_date']) ?></td>
            <td><?= htmlspecialchars($r['center_code'] ?? '?') ?><span style="color:var(--text-muted);font-size:.8rem;"> <?= htmlspecialchars($r['center_name'] ?? '') ?></span></td>
            <td class="num"><?= (int)$r['n_items'] ?></td>
            <td class="num"><?= number_format((float)$r['sum_recv'], 2) ?></td>
            <td class="jr-status"><?= jwStatusBadge($r['status']) ?>
                <?php if ($r['status'] === 'returned' && $r['return_reason']): ?>
                    <div class="jr-note" title="เหตุผลที่ดึงกลับ"><i class="fas fa-comment-dots"></i> <?= htmlspecialchars($r['return_reason']) ?></div>
                <?php endif; ?>
            </td>
            <td>
                <div class="jr-actions">
                    <a class="btn-xs" style="background:var(--bg-hover);color:var(--text-main);text-decoration:none;border:1px solid var(--border-color);"
                       href="<?= BASE_URL ?>pages/accounting/journal_review_detail.php?id=<?= (int)$r['id'] ?>">
                        <i class="fas fa-magnifying-glass"></i> ตรวจ
                    </a>
                    <?php foreach ($allowed as $t): ?>
                    <button class="btn-xs <?= $t['btn'] ?>"
                            onclick="jrAct(<?= (int)$r['id'] ?>, '<?= $t['to'] ?>', <?= $t['reason'] ? 'true' : 'false' ?>, '<?= htmlspecialchars($t['action'], ENT_QUOTES) ?>')">
                        <i class="fas <?= $t['icon'] ?>"></i> <?= htmlspecialchars($t['action']) ?>
                    </button>
                    <?php endforeach; ?>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</div>
</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
</div>

<!-- modal เหตุผล (ดึงกลับ/เปิดแก้) -->
<div class="jr-modal-bg" id="jrModal">
    <div class="jr-modal">
        <h3 id="jrModalTitle">ระบุเหตุผล</h3>
        <textarea id="jrReason" placeholder="เช่น ยอดไม่ตรง / เอกสารไม่ครบ ..."></textarea>
        <div class="jr-modal-actions">
            <button class="btn btn-sm btn-outline-secondary" onclick="jrCloseModal()">ยกเลิก</button>
            <button class="btn btn-sm btn-primary" id="jrConfirm">ยืนยัน</button>
        </div>
    </div>
</div>

<script>
const JR_CSRF = <?= json_encode($csrfToken) ?>;
const JR_URL  = <?= json_encode(BASE_URL . 'api/journal_transition.php') ?>;
let jrPending = null;

function jrAct(reconId, toStatus, needReason, actionLabel) {
    if (needReason) {
        jrPending = { reconId, toStatus };
        document.getElementById('jrModalTitle').textContent = actionLabel + ' — ระบุเหตุผล';
        document.getElementById('jrReason').value = '';
        document.getElementById('jrModal').style.display = 'flex';
        document.getElementById('jrReason').focus();
        return;
    }
    if (!confirm(actionLabel + ' รายการนี้?')) return;
    jrSend(reconId, toStatus, '');
}

document.getElementById('jrConfirm').addEventListener('click', () => {
    const reason = document.getElementById('jrReason').value.trim();
    if (!reason) { alert('กรุณาระบุเหตุผล'); return; }
    if (jrPending) jrSend(jrPending.reconId, jrPending.toStatus, reason);
    jrCloseModal();
});
function jrCloseModal() { document.getElementById('jrModal').style.display = 'none'; jrPending = null; }

async function jrSend(reconId, toStatus, reason) {
    try {
        const fd = new FormData();
        fd.append('recon_id', reconId);
        fd.append('to_status', toStatus);
        fd.append('reason', reason);
        fd.append('csrf_token', JR_CSRF);
        const res = await fetch(JR_URL, { method:'POST', headers:{'X-CSRF-Token':JR_CSRF}, body:fd });
        const data = await res.json();
        if (data.ok) { location.reload(); }
        else { alert(data.msg || 'ทำรายการไม่สำเร็จ'); }
    } catch (e) { alert('เชื่อมต่อไม่สำเร็จ'); }
}
</script>
</body>
</html>
