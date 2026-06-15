<?php
// pages/accounting/journal_review_detail.php
// หน้าตรวจรายละเอียดรายการบัญชี (รับ-จ่าย) ของ 1 ใบ ก่อนบัญชีปิดยอด/ดึงกลับ — งานแผน 12 มิ.ย. 2569
// อ่านอย่างเดียว (read-only) + ปุ่ม transition ตามสิทธิ์ (จาก journal_workflow.php) เรียก api/journal_transition.php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/journal_workflow.php';
requireLogin();

$pdo = getPDO();
jwEnsureColumns($pdo); // กันคอลัมน์ audit หาย (migration ยังไม่ deploy NAS)
$csrfToken = generateCsrfToken();
$wfRole = jwCurrentRole();

$reconId = max(0, (int) ($_GET['id'] ?? 0));

// ── โหลดหัวใบ + ศูนย์ ────────────────────────────────────────────────────────
$rec = null;
if ($reconId > 0) {
    $stmt = $pdo->prepare(
        "SELECT jr.*, COALESCE(jr.status,'draft') AS status, ac.center_code, ac.center_name,
                su.full_name AS submitted_name, cu.full_name AS closed_name, ru.full_name AS returned_name
         FROM journal_reconciliation jr
         LEFT JOIN accounting_centers ac ON ac.id = jr.center_id
         LEFT JOIN users su ON su.id = jr.submitted_by
         LEFT JOIN users cu ON cu.id = jr.closed_by
         LEFT JOIN users ru ON ru.id = jr.returned_by
         WHERE jr.id = ?"
    );
    $stmt->execute([$reconId]);
    $rec = $stmt->fetch(PDO::FETCH_ASSOC);
}

$page_title = 'ตรวจรายละเอียดบัญชี';
if (!$rec) {
    // ไม่พบใบ — แสดงข้อความสั้น ๆ
    ?>
    <!DOCTYPE html><html lang="th"><head><meta charset="UTF-8">
    <title><?= htmlspecialchars($page_title) ?></title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/style.php"></head><body>
    <?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
    <div class="main-content-pusher"><main style="padding:2rem; text-align:center;">
        <p style="color:var(--text-muted);"><i class="fas fa-triangle-exclamation"></i> ไม่พบรายการที่ต้องการ</p>
        <a href="<?= BASE_URL ?>pages/accounting/journal_review.php" class="btn btn-primary"><i class="fas fa-arrow-left"></i> กลับหน้าส่ง-ตรวจ-ปิดยอด</a>
    </main></div></body></html>
    <?php
    exit;
}

$status  = $rec['status'];
$allowed = jwAllowedTransitions($status, $wfRole);

// ── รายการรับ ────────────────────────────────────────────────────────────────
$recvStmt = $pdo->prepare('SELECT * FROM journal_reconciliation_received WHERE reconciliation_id = ? ORDER BY line_no, id');
$recvStmt->execute([$reconId]);
$received = $recvStmt->fetchAll(PDO::FETCH_ASSOC);

// ── รายการจ่าย ───────────────────────────────────────────────────────────────
$payStmt = $pdo->prepare('SELECT * FROM journal_reconciliation_payments WHERE reconciliation_id = ? ORDER BY line_no, id');
$payStmt->execute([$reconId]);
$payments = $payStmt->fetchAll(PDO::FETCH_ASSOC);

$sumReceived = 0.0;
foreach ($received as $r) { $sumReceived += (float) ($r['total_received'] ?? 0); }
$sumPaid = 0.0;
foreach ($payments as $p) { $sumPaid += (float) ($p['total_paid'] ?? 0); }
$cashBalance = $sumReceived - $sumPaid;

function jrdNum($v): string { return number_format((float) $v, 2); }
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($page_title) ?> <?= htmlspecialchars($rec['record_no']) ?> - ระบบบัญชี</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>css/style.php">
<style>
.jrd-page { padding:1.5rem 1.25rem; max-width:1150px; }
.jrd-head { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; flex-wrap:wrap; margin-bottom:1rem; }
.jrd-head h1 { margin:.2rem 0 0; font-size:1.4rem; font-weight:800; }
.jrd-meta { display:flex; gap:1.2rem; flex-wrap:wrap; font-size:.86rem; color:var(--text-muted); margin-top:.5rem; }
.jrd-meta b { color:var(--text-main); font-weight:600; }
.jrd-actions { display:flex; gap:.5rem; align-items:center; flex-wrap:wrap; }
.jrd-cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:.8rem; margin-bottom:1.2rem; }
.jrd-card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; padding:.8rem 1rem; }
.jrd-card .t { font-size:.78rem; color:var(--text-muted); }
.jrd-card .v { font-size:1.25rem; font-weight:700; font-variant-numeric:tabular-nums; }
.jrd-sec { background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; overflow:hidden; margin-bottom:1.2rem; box-shadow:0 1px 4px rgba(0,0,0,.06); }
.jrd-sec-h { padding:.7rem 1rem; font-weight:700; font-size:.95rem; border-bottom:1px solid var(--border-color); background:var(--bg-hover); }
.jrd-table { width:100%; border-collapse:collapse; font-size:.85rem; }
.jrd-table th, .jrd-table td { padding:.5rem .65rem; text-align:left; border-bottom:1px solid var(--border-color); white-space:nowrap; }
.jrd-table th { font-size:.74rem; text-transform:uppercase; letter-spacing:.3px; color:var(--text-muted); background:var(--bg-hover); }
.jrd-table td.num, .jrd-table th.num { text-align:right; font-variant-numeric:tabular-nums; }
.jrd-table tfoot td { font-weight:700; background:var(--bg-hover); }
.jrd-empty { padding:1.5rem; text-align:center; color:var(--text-muted); font-size:.88rem; }
.btn-xs { padding:.34rem .7rem; font-size:.82rem; border-radius:7px; font-weight:600; border:none; cursor:pointer; display:inline-flex; align-items:center; gap:.35rem; }
.btn-success{background:#16a34a;color:#fff;} .btn-warning{background:#ea580c;color:#fff;} .btn-primary{background:#2563eb;color:#fff;}
.jrd-actions .btn-xs:hover{opacity:.9;}
.jrd-note { font-size:.82rem; color:#9a3412; margin-top:.4rem; }
.jrd-modal-bg { position:fixed; inset:0; background:rgba(0,0,0,.5); display:none; align-items:center; justify-content:center; z-index:1000; }
.jrd-modal { background:var(--bg-card); border-radius:12px; padding:1.3rem; width:min(420px,92vw); }
.jrd-modal h3 { margin:0 0 .6rem; font-size:1.05rem; }
.jrd-modal textarea { width:100%; min-height:80px; border:1.5px solid var(--border-color); border-radius:8px; padding:.6rem; font-family:inherit; box-sizing:border-box; }
.jrd-modal-actions { display:flex; gap:.5rem; justify-content:flex-end; margin-top:.8rem; }
a.jrd-slip { color:var(--primary-color); text-decoration:none; }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<div class="main-content-pusher" id="mainContentPusher">
<main class="jrd-page">

<div class="jrd-head">
    <div>
        <div style="font-size:.8rem; color:var(--text-muted);">
            <a href="<?= BASE_URL ?>pages/accounting/journal_review.php" style="color:var(--text-muted); text-decoration:none;">
                <i class="fas fa-clipboard-check"></i> ส่ง–ตรวจ–ปิดยอด</a> /
        </div>
        <h1><?= htmlspecialchars($rec['record_no']) ?> <?= jwStatusBadge($status) ?></h1>
        <div class="jrd-meta">
            <span>ศูนย์: <b><?= htmlspecialchars(($rec['center_code'] ?? '?') . ' ' . ($rec['center_name'] ?? '')) ?></b></span>
            <span>วันที่ทำรายการ: <b><?= htmlspecialchars($rec['record_date']) ?></b></span>
            <?php if (!empty($rec['submitted_at'])): ?><span>ส่งโดย: <b><?= htmlspecialchars($rec['submitted_name'] ?? '-') ?></b> (<?= htmlspecialchars($rec['submitted_at']) ?>)</span><?php endif; ?>
            <?php if (!empty($rec['closed_at'])): ?><span>ปิดยอดโดย: <b><?= htmlspecialchars($rec['closed_name'] ?? '-') ?></b> (<?= htmlspecialchars($rec['closed_at']) ?>)</span><?php endif; ?>
        </div>
        <?php if ($status === 'returned' && !empty($rec['return_reason'])): ?>
            <div class="jrd-note"><i class="fas fa-comment-dots"></i> เหตุผลที่ดึงกลับ: <?= htmlspecialchars($rec['return_reason']) ?>
                <?php if (!empty($rec['returned_name'])): ?>(โดย <?= htmlspecialchars($rec['returned_name']) ?>)<?php endif; ?></div>
        <?php endif; ?>
    </div>
    <div class="jrd-actions">
        <?php foreach ($allowed as $t): ?>
        <button class="btn-xs <?= $t['btn'] ?>"
                onclick="jrdAct('<?= $t['to'] ?>', <?= $t['reason'] ? 'true' : 'false' ?>, '<?= htmlspecialchars($t['action'], ENT_QUOTES) ?>')">
            <i class="fas <?= $t['icon'] ?>"></i> <?= htmlspecialchars($t['action']) ?>
        </button>
        <?php endforeach; ?>
        <a href="<?= BASE_URL ?>pages/accounting/journal_review.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> กลับ</a>
    </div>
</div>

<div class="jrd-cards">
    <div class="jrd-card"><div class="t">รวมรับ</div><div class="v" style="color:#166534;"><?= jrdNum($sumReceived) ?></div></div>
    <div class="jrd-card"><div class="t">รวมจ่าย</div><div class="v" style="color:#991b1b;"><?= jrdNum($sumPaid) ?></div></div>
    <div class="jrd-card"><div class="t">เงินสดคงเหลือ (รับ−จ่าย)</div><div class="v" style="color:<?= $cashBalance < 0 ? '#991b1b' : '#166534' ?>;"><?= jrdNum($cashBalance) ?></div></div>
    <div class="jrd-card"><div class="t">สมดุล</div><div class="v"><?= ((int)($rec['is_balanced'] ?? 0)) ? '✅' : '⚠️ ต่าง ' . jrdNum(abs((float)($rec['balance_difference'] ?? 0))) ?></div></div>
</div>

<!-- ── รายการรับ ── -->
<div class="jrd-sec">
    <div class="jrd-sec-h"><i class="fas fa-inbox" style="color:#16a34a;"></i> รายการรับเงิน (<?= count($received) ?>)</div>
    <div style="overflow:auto;">
    <table class="jrd-table">
        <thead><tr>
            <th>#</th><th>วันที่</th><th>หมวดบัญชี</th><th>รายละเอียด</th>
            <th class="num">ยอดในระบบ</th><th class="num">เงินสด</th><th class="num">เครดิต</th><th class="num">โอน</th>
            <th class="num">รวมรับ</th><th>แนบ</th>
        </tr></thead>
        <tbody>
        <?php if (!$received): ?>
            <tr><td colspan="10" class="jrd-empty">ไม่มีรายการรับ</td></tr>
        <?php else: foreach ($received as $i => $r): ?>
            <tr>
                <td><?= $i + 1 ?></td>
                <td><?= htmlspecialchars($r['item_date'] ?? '-') ?></td>
                <td><?= htmlspecialchars($r['account_category'] ?? '') ?></td>
                <td><?= htmlspecialchars($r['description'] ?? $r['store_name'] ?? '') ?></td>
                <td class="num"><?= jrdNum($r['amount'] ?? 0) ?></td>
                <td class="num"><?= jrdNum($r['cash_amount'] ?? 0) ?></td>
                <td class="num"><?= jrdNum($r['credit_amount'] ?? 0) ?></td>
                <td class="num"><?= jrdNum($r['transfer_2020'] ?? 0) ?></td>
                <td class="num"><?= jrdNum($r['total_received'] ?? 0) ?></td>
                <td><?php if (!empty($r['slip_path'])): ?><a class="jrd-slip" href="<?= BASE_URL . htmlspecialchars($r['slip_path']) ?>" target="_blank"><i class="fas fa-paperclip"></i></a><?php else: ?>-<?php endif; ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
        <?php if ($received): ?>
        <tfoot><tr><td colspan="8" class="num">รวมรับทั้งสิ้น</td><td class="num"><?= jrdNum($sumReceived) ?></td><td></td></tr></tfoot>
        <?php endif; ?>
    </table>
    </div>
</div>

<!-- ── รายการจ่าย ── -->
<div class="jrd-sec">
    <div class="jrd-sec-h"><i class="fas fa-money-bill-wave" style="color:#dc2626;"></i> รายการจ่ายเงิน (<?= count($payments) ?>)</div>
    <div style="overflow:auto;">
    <table class="jrd-table">
        <thead><tr>
            <th>#</th><th>วันที่</th><th>ประเภท</th><th>รายการ / ผู้รับเงิน</th>
            <th class="num">จำนวนเงิน</th><th class="num">หัก ณ ที่จ่าย</th><th class="num">รวมจ่าย</th><th>แนบ</th>
        </tr></thead>
        <tbody>
        <?php if (!$payments): ?>
            <tr><td colspan="8" class="jrd-empty">ไม่มีรายการจ่าย</td></tr>
        <?php else: foreach ($payments as $i => $p): ?>
            <tr>
                <td><?= $i + 1 ?></td>
                <td><?= htmlspecialchars($p['item_date'] ?? '-') ?></td>
                <td><?= htmlspecialchars($p['payment_type'] ?? '') ?></td>
                <td><?= htmlspecialchars(trim(($p['item_description'] ?? '') . ' ' . ($p['payee'] ? '— ' . $p['payee'] : ''))) ?></td>
                <td class="num"><?= jrdNum($p['amount'] ?? 0) ?></td>
                <td class="num"><?= jrdNum($p['withholding_tax'] ?? 0) ?></td>
                <td class="num"><?= jrdNum($p['total_paid'] ?? 0) ?></td>
                <td><?php if (!empty($p['proof_path'])): ?><a class="jrd-slip" href="<?= BASE_URL . htmlspecialchars($p['proof_path']) ?>" target="_blank"><i class="fas fa-paperclip"></i></a><?php else: ?>-<?php endif; ?></td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
        <?php if ($payments): ?>
        <tfoot><tr><td colspan="6" class="num">รวมจ่ายทั้งสิ้น</td><td class="num"><?= jrdNum($sumPaid) ?></td><td></td></tr></tfoot>
        <?php endif; ?>
    </table>
    </div>
</div>

</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
</div>

<!-- modal เหตุผล (ดึงกลับ/เปิดแก้) -->
<div class="jrd-modal-bg" id="jrdModal">
    <div class="jrd-modal">
        <h3 id="jrdModalTitle">ระบุเหตุผล</h3>
        <textarea id="jrdReason" placeholder="เช่น ยอดไม่ตรง / เอกสารไม่ครบ ..."></textarea>
        <div class="jrd-modal-actions">
            <button class="btn btn-sm btn-outline-secondary" onclick="jrdCloseModal()">ยกเลิก</button>
            <button class="btn btn-sm btn-primary" id="jrdConfirm">ยืนยัน</button>
        </div>
    </div>
</div>

<script>
(function () {
    const CSRF = <?= json_encode($csrfToken) ?>;
    const API  = <?= json_encode(BASE_URL . 'api/journal_transition.php') ?>;
    const RID  = <?= (int) $reconId ?>;
    let pending = null;

    window.jrdAct = function (toStatus, needReason, label) {
        if (needReason) {
            pending = toStatus;
            document.getElementById('jrdModalTitle').textContent = label + ' — ระบุเหตุผล';
            document.getElementById('jrdReason').value = '';
            document.getElementById('jrdModal').style.display = 'flex';
            document.getElementById('jrdReason').focus();
            return;
        }
        if (!confirm(label + ' รายการนี้?')) return;
        jrdSend(toStatus, '');
    };
    window.jrdCloseModal = function () { document.getElementById('jrdModal').style.display = 'none'; pending = null; };
    document.getElementById('jrdConfirm').addEventListener('click', function () {
        const reason = document.getElementById('jrdReason').value.trim();
        if (!reason) { alert('กรุณาระบุเหตุผล'); return; }
        if (pending) jrdSend(pending, reason);
        jrdCloseModal();
    });
    async function jrdSend(toStatus, reason) {
        try {
            const fd = new FormData();
            fd.append('recon_id', RID);
            fd.append('to_status', toStatus);
            fd.append('reason', reason);
            fd.append('csrf_token', CSRF);
            const res = await fetch(API, { method: 'POST', headers: { 'X-CSRF-Token': CSRF }, body: fd });
            const data = await res.json();
            if (data.ok) { location.href = <?= json_encode(BASE_URL . 'pages/accounting/journal_review.php') ?>; }
            else { alert(data.msg || 'ทำรายการไม่สำเร็จ'); }
        } catch (e) { alert('เชื่อมต่อไม่สำเร็จ'); }
    }
})();
</script>
</body>
</html>
