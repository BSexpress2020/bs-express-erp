<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../services/AccountingHelpers.php';
requireLogin();

$pdo        = getPDO();
$page_title = 'กระทบยอดสายส่ง';
$csrfToken  = generateCsrfToken();

// ── Ensure delivery_line_vouchers schema ────────────────────────────────────
$pdo->exec("CREATE TABLE IF NOT EXISTS delivery_line_vouchers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    voucher_no   TEXT NOT NULL UNIQUE,
    packing_no   TEXT NOT NULL UNIQUE,
    driver_name  TEXT NOT NULL DEFAULT '',
    driver_raw   TEXT NOT NULL DEFAULT '',
    finish_date  DATE,
    gross_amount REAL NOT NULL DEFAULT 0,
    withholding  REAL NOT NULL DEFAULT 0,
    net_amount   REAL NOT NULL DEFAULT 0,
    reconciliation_id INTEGER,
    status       TEXT NOT NULL DEFAULT 'issued',
    created_by   INTEGER,
    created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME
)");
$pdo->exec("CREATE TABLE IF NOT EXISTS delivery_line_voucher_items (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    voucher_id   INTEGER NOT NULL,
    line_no      INTEGER NOT NULL DEFAULT 1,
    expense_type TEXT NOT NULL DEFAULT '',
    expense_text TEXT NOT NULL DEFAULT '',
    amount       REAL NOT NULL DEFAULT 0,
    FOREIGN KEY (voucher_id) REFERENCES delivery_line_vouchers(id) ON DELETE CASCADE
)");

// ── Filters ─────────────────────────────────────────────────────────────────
$from       = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01');
$to         = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']   ?? '') ? $_GET['to']   : date('Y-m-d');
$driverFilter = trim($_GET['driver'] ?? '');
if ($from > $to) [$from, $to] = [$to, $from];

// ── Summary totals ──────────────────────────────────────────────────────────
$totRow = $pdo->prepare("
    SELECT COUNT(*) cnt, COALESCE(SUM(gross_amount),0) gross, COALESCE(SUM(withholding),0) wht,
           COALESCE(SUM(net_amount),0) net, COUNT(DISTINCT driver_name) drivers
    FROM delivery_line_vouchers
    WHERE status='issued' AND DATE(created_at) BETWEEN ? AND ?
");
$totRow->execute([$from, $to]);
$totals = $totRow->fetch(PDO::FETCH_ASSOC);

// ── Per-driver summary ──────────────────────────────────────────────────────
$drParams = [$from, $to];
$drSearch = '';
if ($driverFilter !== '') {
    $drSearch = " AND driver_name LIKE ?";
    $drParams[] = '%' . $driverFilter . '%';
}

$driverRows = $pdo->prepare("
    SELECT driver_name,
           COUNT(*)                        AS voucher_count,
           COALESCE(SUM(gross_amount),0)   AS gross,
           COALESCE(SUM(withholding),0)    AS wht,
           COALESCE(SUM(net_amount),0)     AS net,
           MIN(finish_date)                AS date_first,
           MAX(finish_date)                AS date_last
    FROM delivery_line_vouchers
    WHERE status='issued' AND DATE(created_at) BETWEEN ? AND ? {$drSearch}
    GROUP BY driver_name
    ORDER BY net DESC
");
$driverRows->execute($drParams);
$drivers = $driverRows->fetchAll(PDO::FETCH_ASSOC);

// ── Expense-type breakdown per driver (for the selected range) ──────────────
$expParams = [$from, $to];
if ($driverFilter !== '') $expParams[] = '%' . $driverFilter . '%';

$expRows = $pdo->prepare("
    SELECT v.driver_name, i.expense_type,
           COALESCE(SUM(i.amount),0) AS total
    FROM delivery_line_voucher_items i
    JOIN delivery_line_vouchers v ON v.id = i.voucher_id
    WHERE v.status='issued' AND DATE(v.created_at) BETWEEN ? AND ?
    " . ($driverFilter !== '' ? " AND v.driver_name LIKE ?" : "") . "
    GROUP BY v.driver_name, i.expense_type
    ORDER BY v.driver_name, total DESC
");
$expRows->execute($expParams);
$expenseBreakdown = [];
foreach ($expRows->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $expenseBreakdown[$r['driver_name']][] = $r;
}

// ── All expense types (for header row) ─────────────────────────────────────
$expTypeRows = $pdo->query("
    SELECT DISTINCT i.expense_type
    FROM delivery_line_voucher_items i
    JOIN delivery_line_vouchers v ON v.id = i.voucher_id
    WHERE v.status='issued'
    ORDER BY i.expense_type
")->fetchAll(PDO::FETCH_COLUMN);

// ── Voucher list (for detail modal / export) ─────────────────────────────────
$vParams = [$from, $to];
if ($driverFilter !== '') $vParams[] = '%' . $driverFilter . '%';
$vRows = $pdo->prepare("
    SELECT id, voucher_no, packing_no, driver_name, finish_date,
           gross_amount, withholding, net_amount, created_at
    FROM delivery_line_vouchers
    WHERE status='issued' AND DATE(created_at) BETWEEN ? AND ?
    " . ($driverFilter !== '' ? " AND driver_name LIKE ?" : "") . "
    ORDER BY driver_name, finish_date, id
");
$vRows->execute($vParams);
$vouchers = $vRows->fetchAll(PDO::FETCH_ASSOC);
$vouchersByDriver = [];
foreach ($vouchers as $v) {
    $vouchersByDriver[$v['driver_name']][] = $v;
}

// ── Distinct driver names for filter dropdown ────────────────────────────────
$allDrivers = $pdo->query("SELECT DISTINCT driver_name FROM delivery_line_vouchers WHERE status='issued' AND driver_name<>'' ORDER BY driver_name")->fetchAll(PDO::FETCH_COLUMN);

function dlr_money(float $v): string { return number_format($v, 2); }
function dlr_date(?string $d): string {
    if (!$d) return '-';
    $ts = strtotime($d);
    return $ts ? date('d/m/', $ts) . ((int)date('Y', $ts) + 543) : htmlspecialchars($d);
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo htmlspecialchars($page_title); ?> - ระบบบัญชี</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
<style>
.dlr-wrap   { padding:0 0 3rem; }
.dlr-hero   { margin:1rem; background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; box-shadow:var(--box-shadow); padding:1.2rem 1.4rem; display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; flex-wrap:wrap; }
.dlr-hero h1 { margin:.2rem 0 .3rem; font-size:1.45rem; display:flex; align-items:center; gap:.5rem; }
.dlr-hero p  { margin:0; color:var(--text-muted); font-size:.85rem; }
.dlr-panel   { margin:0 1rem 1rem; background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; box-shadow:var(--box-shadow); padding:1rem; }
.dlr-filter  { display:flex; gap:.65rem; flex-wrap:wrap; align-items:flex-end; }
.dlr-filter label { display:block; font-size:.78rem; font-weight:700; color:var(--text-muted); margin-bottom:.3rem; }
.dlr-filter input, .dlr-filter select { height:38px; border:1px solid var(--border-color); border-radius:8px; padding:.4rem .7rem; background:var(--bg-card); color:var(--text-primary); }
.dlr-cards   { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:.75rem; margin:0 1rem 1rem; }
.dlr-card    { background:var(--bg-card); border:1px solid var(--border-color); border-top:3px solid #2563eb; border-radius:10px; padding:.85rem 1rem; box-shadow:var(--box-shadow); }
.dlr-card span  { font-size:.75rem; color:var(--text-muted); font-weight:700; text-transform:uppercase; }
.dlr-card strong { display:block; margin-top:.25rem; font-size:1.15rem; font-weight:700; }
.dlr-card.green { border-top-color:#16a34a; } .dlr-card.green strong { color:#16a34a; }
.dlr-card.red   { border-top-color:#dc2626; } .dlr-card.red   strong { color:#dc2626; }
.dlr-card.blue  { border-top-color:#2563eb; } .dlr-card.blue  strong { color:#2563eb; }

/* driver accordion */
.dlr-driver-block { margin:0 1rem .75rem; border:1px solid var(--border-color); border-radius:10px; overflow:hidden; background:var(--bg-card); }
.dlr-driver-head  { display:flex; align-items:center; gap:.75rem; padding:.7rem 1rem; background:var(--bg-hover); cursor:pointer; user-select:none; }
.dlr-driver-head:hover { background:var(--bg-card); }
.dlr-driver-name  { font-weight:700; font-size:.95rem; flex:1; }
.dlr-driver-meta  { font-size:.8rem; color:var(--text-muted); }
.dlr-badge        { display:inline-flex; align-items:center; gap:.3rem; border-radius:999px; padding:.15rem .6rem; font-size:.75rem; font-weight:700; }
.badge-count      { background:#dbeafe; color:#1e40af; }
.badge-net        { background:#dcfce7; color:#166534; }
.dlr-driver-body  { display:none; border-top:1px solid var(--border-color); }
.dlr-driver-body.open { display:block; }

/* inner tables */
.dlr-exp-grid { display:grid; grid-template-columns:1fr 1fr; gap:.75rem; padding:.85rem; }
@media(max-width:760px){ .dlr-exp-grid { grid-template-columns:1fr; } }
.dlr-sub-title { font-size:.82rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; margin:0 0 .4rem; }
.dlr-tbl { width:100%; border-collapse:collapse; font-size:.82rem; }
.dlr-tbl th, .dlr-tbl td { padding:.38rem .55rem; border-bottom:1px solid var(--border-color); text-align:left; }
.dlr-tbl th { background:var(--bg-hover); font-weight:700; }
.dlr-tbl td.num, .dlr-tbl th.num { text-align:right; }
.dlr-tbl tr:last-child td { border-bottom:none; }
.dlr-tbl .total-row td { font-weight:700; background:var(--bg-hover); }

/* empty state */
.dlr-empty { padding:2.5rem; text-align:center; color:var(--text-muted); }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<main class="main-container main-container-fluid">
<div class="dlr-wrap">

<!-- Hero -->
<div class="dlr-hero">
    <div>
        <h1><i class="fas fa-truck-ramp-box"></i> <?php echo htmlspecialchars($page_title); ?></h1>
        <p>สรุปค่าใช้จ่ายและกระทบยอดต่อสายส่ง / คนเดินเงิน</p>
    </div>
    <a href="<?php echo BASE_URL; ?>pages/accounting/delivery_expenses.php" class="btn btn-secondary btn-sm">
        <i class="fas fa-file-import"></i> นำเข้าค่าใช้จ่าย
    </a>
</div>

<!-- Filter -->
<div class="dlr-panel">
    <form method="get" class="dlr-filter">
        <div>
            <label>จากวันที่</label>
            <input type="date" name="from" value="<?php echo htmlspecialchars($from); ?>">
        </div>
        <div>
            <label>ถึงวันที่</label>
            <input type="date" name="to" value="<?php echo htmlspecialchars($to); ?>">
        </div>
        <div>
            <label>สายส่ง</label>
            <select name="driver" style="min-width:160px;">
                <option value="">— ทั้งหมด —</option>
                <?php foreach ($allDrivers as $d): ?>
                <option value="<?php echo htmlspecialchars($d); ?>" <?php echo $driverFilter === $d ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($d); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <button type="submit" class="btn btn-primary" style="height:38px;">
                <i class="fas fa-search"></i> ค้นหา
            </button>
            <a href="?" class="btn btn-secondary" style="height:38px;margin-left:.4rem;">ล้าง</a>
        </div>
    </form>
</div>

<!-- Summary cards -->
<div class="dlr-cards">
    <div class="dlr-card blue">
        <span><i class="fas fa-users"></i> จำนวนสายส่ง</span>
        <strong><?php echo number_format((int)$totals['drivers']); ?> คน</strong>
    </div>
    <div class="dlr-card">
        <span><i class="fas fa-file-invoice"></i> ใบสำคัญจ่าย</span>
        <strong><?php echo number_format((int)$totals['cnt']); ?> ใบ</strong>
    </div>
    <div class="dlr-card">
        <span><i class="fas fa-coins"></i> รวมก่อนหัก ภงด.</span>
        <strong><?php echo dlr_money((float)$totals['gross']); ?> ฿</strong>
    </div>
    <div class="dlr-card red">
        <span><i class="fas fa-minus-circle"></i> ภงด.หัก ณ ที่จ่าย</span>
        <strong><?php echo dlr_money((float)$totals['wht']); ?> ฿</strong>
    </div>
    <div class="dlr-card green">
        <span><i class="fas fa-check-circle"></i> ยอดจ่ายสุทธิ</span>
        <strong><?php echo dlr_money((float)$totals['net']); ?> ฿</strong>
    </div>
</div>

<!-- Driver accordion blocks -->
<?php if (empty($drivers)): ?>
<div class="dlr-panel"><div class="dlr-empty"><i class="fas fa-inbox fa-2x"></i><br>ไม่พบข้อมูลในช่วงเวลานี้</div></div>
<?php else: ?>

<?php foreach ($drivers as $drv):
    $dName   = $drv['driver_name'];
    $dExpenses = $expenseBreakdown[$dName] ?? [];
    $dVouchers = $vouchersByDriver[$dName] ?? [];
    $blockId   = 'drv-' . md5($dName);
?>
<div class="dlr-driver-block">
    <div class="dlr-driver-head" onclick="dlrToggle('<?php echo $blockId; ?>')">
        <i class="fas fa-truck" style="color:var(--primary-color);"></i>
        <span class="dlr-driver-name"><?php echo htmlspecialchars($dName ?: '(ไม่ระบุชื่อ)'); ?></span>
        <span class="dlr-driver-meta"><?php echo dlr_date($drv['date_first']); ?> – <?php echo dlr_date($drv['date_last']); ?></span>
        <span class="dlr-badge badge-count"><?php echo (int)$drv['voucher_count']; ?> ใบ</span>
        <span class="dlr-badge badge-net">สุทธิ <?php echo dlr_money((float)$drv['net']); ?> ฿</span>
        <i class="fas fa-chevron-down" id="<?php echo $blockId; ?>-caret" style="color:var(--text-muted);font-size:.8rem;transition:.2s;"></i>
    </div>
    <div class="dlr-driver-body" id="<?php echo $blockId; ?>">
        <div class="dlr-exp-grid">
            <!-- ซ้าย: แยกประเภทค่าใช้จ่าย -->
            <div>
                <p class="dlr-sub-title"><i class="fas fa-list"></i> แยกประเภทค่าใช้จ่าย</p>
                <table class="dlr-tbl">
                    <thead><tr><th>ประเภท</th><th class="num">จำนวนเงิน (฿)</th></tr></thead>
                    <tbody>
                        <?php foreach ($dExpenses as $exp): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($exp['expense_type'] ?: 'ไม่ระบุ'); ?></td>
                            <td class="num"><?php echo dlr_money((float)$exp['total']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($dExpenses)): ?>
                        <tr><td colspan="2" style="text-align:center;color:var(--text-muted);">ไม่มีรายละเอียด</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot>
                        <tr class="total-row">
                            <td>รวมก่อนหัก</td>
                            <td class="num"><?php echo dlr_money((float)$drv['gross']); ?></td>
                        </tr>
                        <?php if ((float)$drv['wht'] != 0): ?>
                        <tr class="total-row">
                            <td style="color:#dc2626;">ภงด.หัก ณ ที่จ่าย</td>
                            <td class="num" style="color:#dc2626;"><?php echo dlr_money((float)$drv['wht']); ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr class="total-row" style="background:#dcfce7;">
                            <td style="color:#166534;font-weight:800;">ยอดจ่ายสุทธิ</td>
                            <td class="num" style="color:#166534;font-weight:800;"><?php echo dlr_money((float)$drv['net']); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <!-- ขวา: รายใบสำคัญจ่าย -->
            <div>
                <p class="dlr-sub-title"><i class="fas fa-file-invoice-dollar"></i> รายใบสำคัญจ่าย</p>
                <table class="dlr-tbl">
                    <thead><tr><th>เลขใบ</th><th>เลข PK</th><th>วันที่ Finish</th><th class="num">สุทธิ (฿)</th></tr></thead>
                    <tbody>
                        <?php foreach ($dVouchers as $v): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($v['voucher_no']); ?></td>
                            <td><?php echo htmlspecialchars($v['packing_no']); ?></td>
                            <td><?php echo dlr_date($v['finish_date']); ?></td>
                            <td class="num"><?php echo dlr_money((float)$v['net_amount']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($dVouchers)): ?>
                        <tr><td colspan="4" style="text-align:center;color:var(--text-muted);">ไม่มีใบ</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

</div><!-- /dlr-wrap -->
</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
<script>
function dlrToggle(id) {
    var body  = document.getElementById(id);
    var caret = document.getElementById(id + '-caret');
    if (!body) return;
    var open = body.classList.toggle('open');
    if (caret) caret.style.transform = open ? 'rotate(180deg)' : '';
}
</script>
</body>
</html>
