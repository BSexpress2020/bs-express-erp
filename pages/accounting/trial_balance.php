<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../services/AccountingHelpers.php';
require_once __DIR__ . '/../../includes/journal_posting.php'; // self-heal คอลัมน์ debit/credit
requireLogin();

function ensureTrialBalanceCols(PDO $pdo): void {
    $cols = array_column($pdo->query('PRAGMA table_info(chart_of_accounts)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('balance_sheet_type', $cols, true)) {
        $pdo->exec("ALTER TABLE chart_of_accounts ADD COLUMN balance_sheet_type TEXT");
    }
}

function tbNormalizeDate(string $v, string $fallback): string {
    $v = trim($v);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $fallback;
}

// Which side of trial balance an account code falls on (DR = debit-normal, CR = credit-normal)
function tbAccountSide(string $code): string {
    $first = $code[0] ?? '';
    return in_array($first, ['1', '5'], true) ? 'DR' : 'CR';
}

$page_title = 'งบทดลอง';
$pdo = getPDO();
ensureTrialBalanceCols($pdo);
jpEnsureItemsColumns($pdo); // กัน fatal: สร้างคอลัมน์ debit/credit ถ้า migration ยังไม่รัน

$filterFrom = tbNormalizeDate((string) ($_GET['from'] ?? ''), date('Y-m-01'));
$filterTo   = tbNormalizeDate((string) ($_GET['to'] ?? ''), date('Y-m-t'));
$centerId   = max(0, (int) ($_GET['center_id'] ?? 0));
$showAll    = !empty($_GET['show_all']);

if ($filterFrom > $filterTo) {
    [$filterFrom, $filterTo] = [$filterTo, $filterFrom];
}

$centers = [];
try {
    $centers = $pdo->query('SELECT id, center_code, center_name FROM accounting_centers WHERE deleted_at IS NULL ORDER BY center_code ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $_) {}

// อ่านยอดต่อบัญชีจากเส้น Post (items) — กรองเฉพาะใบปิดยอด (closed) ในช่วงวัน+ศูนย์
// ใช้ subquery group items ก่อน (กันบั๊ก: ตัวกรองใน ON ของ LEFT JOIN ไม่กรอง item จริง)
$centerClause = $centerId > 0 ? 'AND i.center_id = :center_id' : '';

$sql = "
    SELECT
        a.id,
        a.account_code,
        a.account_name,
        a.category,
        COALESCE(t.sum_debit, 0)  AS sum_debit,
        COALESCE(t.sum_credit, 0) AS sum_credit
    FROM chart_of_accounts a
    LEFT JOIN (
        SELECT i.account_id,
               SUM(i.debit)  AS sum_debit,
               SUM(i.credit) AS sum_credit
        FROM journal_reconciliation_items i
        JOIN journal_reconciliation r ON r.id = i.reconciliation_id
        WHERE r.record_date BETWEEN :from AND :to
          AND r.status = 'closed'
          {$centerClause}
        GROUP BY i.account_id
    ) t ON t.account_id = a.id
    WHERE a.deleted_at IS NULL AND a.status = 'active'
    ORDER BY a.account_code ASC
";

$params = [':from' => $filterFrom, ':to' => $filterTo];
if ($centerId > 0) {
    $params[':center_id'] = $centerId;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rawRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$rows = [];
$totalDebit  = 0.0;
$totalCredit = 0.0;

foreach ($rawRows as $r) {
    // net = เดบิตรวม − เครดิตรวม ; แสดงยอดคงเหลือบนด้านตามเครื่องหมาย (มาตรฐานงบทดลอง)
    $net = round((float) $r['sum_debit'] - (float) $r['sum_credit'], 2);
    if (!$showAll && abs($net) < 0.005) continue; // ซ่อนบัญชียอด 0 (เว้นแต่ "แสดงทั้งหมด")

    $debit  = $net > 0 ? $net : 0.0;
    $credit = $net < 0 ? -$net : 0.0;

    $totalDebit  += $debit;
    $totalCredit += $credit;

    $rows[] = [
        'code'    => $r['account_code'],
        'name'    => $r['account_name'],
        'category'=> $r['category'] ?? '',
        'debit'   => $debit,
        'credit'  => $credit,
    ];
}

$difference = abs($totalDebit - $totalCredit);
$isBalanced = $difference < 0.01;

$selectedCenterLabel = 'ทุกศูนย์รายงาน';
foreach ($centers as $c) {
    if ((int) $c['id'] === $centerId) {
        $selectedCenterLabel = trim(($c['center_code'] ?? '') . ' - ' . ($c['center_name'] ?? ''));
        break;
    }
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
        .tb-page { display: grid; gap: 1rem; }
        .tb-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md);
            box-shadow: var(--box-shadow);
            padding: 1.25rem;
        }
        .tb-hero {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .8rem;
            flex-wrap: wrap;
        }
        .tb-hero h1 { margin: 0; display: flex; align-items: center; gap: .55rem; }
        .tb-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: .75rem; align-items: end; }
        .tb-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: .75rem; }
        .tb-kpi { border: 1px solid var(--border-color); border-radius: var(--border-radius-md); padding: .9rem; background: var(--bg-card); }
        .tb-kpi-label { color: var(--text-muted); font-size: .82rem; margin-bottom: .25rem; }
        .tb-kpi-value { font-size: 1.1rem; font-weight: 700; }
        .tb-kpi-value.debit-color  { color: #0369a1; }
        .tb-kpi-value.credit-color { color: #059669; }
        .tb-kpi-value.balanced  { color: #16a34a; }
        .tb-kpi-value.unbalanced { color: #dc2626; }
        .tb-table { width: 100%; border-collapse: collapse; }
        .tb-table th, .tb-table td { padding: .6rem .85rem; border-bottom: 1px solid var(--border-color); text-align: left; white-space: nowrap; }
        .tb-table th { background: #f8fafc; color: #64748b; font-size: .82rem; text-transform: uppercase; letter-spacing: .03em; position: sticky; top: 0; z-index: 1; }
        .tb-table th.col-dr { background: #eff6ff; }
        .tb-table th.col-cr { background: #f0fdf4; }
        .tb-table tr:hover td { background: #fafafa; }
        .tb-table .total-row td { font-weight: 700; border-top: 2px solid var(--border-color); border-bottom: none; }
        .text-right { text-align: right !important; }
        .text-muted-sm { color: var(--text-muted); font-size: .78rem; }
        .badge-balanced   { background: #dcfce7; color: #166534; padding: .15rem .5rem; border-radius: 4px; font-size: .8rem; font-weight: 600; }
        .badge-unbalanced { background: #fee2e2; color: #991b1b; padding: .15rem .5rem; border-radius: 4px; font-size: .8rem; font-weight: 600; }
        .zero-amount { color: #cbd5e1; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<main class="main-container main-container-fluid">
    <section class="tb-page">
        <!-- Hero -->
        <div class="tb-card tb-hero">
            <div>
                <h1><i class="fas fa-balance-scale"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <p class="text-muted" style="margin:.25rem 0 0;">ยอดรวม Debit/Credit ทุกบัญชีในช่วงเวลาที่เลือก</p>
            </div>
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>pages/accounting.php">
                <i class="fas fa-arrow-left"></i> กลับหน้าบัญชี
            </a>
        </div>

        <!-- Filter -->
        <div class="tb-card no-print">
            <div class="report-daterange" style="margin-bottom:.75rem;">
                <button type="button" class="btn btn-light" onclick="reportDateRange('thisMonth')"><i class="far fa-calendar"></i> เดือนนี้</button>
                <button type="button" class="btn btn-light" onclick="reportDateRange('lastMonth')">เดือนก่อน</button>
                <button type="button" class="btn btn-light" onclick="reportDateRange('thisYear')">ปีนี้</button>
            </div>
            <form method="GET" class="tb-form">
                <div>
                    <label class="form-label" for="from">วันที่เริ่มต้น</label>
                    <input type="date" class="form-control" id="from" name="from" value="<?php echo htmlspecialchars($filterFrom); ?>">
                </div>
                <div>
                    <label class="form-label" for="to">วันที่สิ้นสุด</label>
                    <input type="date" class="form-control" id="to" name="to" value="<?php echo htmlspecialchars($filterTo); ?>">
                </div>
                <div>
                    <label class="form-label" for="center_id">ศูนย์รายงาน</label>
                    <select class="form-select" id="center_id" name="center_id">
                        <option value="0">ทุกศูนย์รายงาน</option>
                        <?php foreach ($centers as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo (int) $c['id'] === $centerId ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(trim(($c['center_code'] ?? '') . ' - ' . ($c['center_name'] ?? ''))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="display:flex;flex-direction:column;gap:.4rem;justify-content:flex-end;">
                    <button class="btn btn-primary" type="submit"><i class="fas fa-filter"></i> แสดงรายงาน</button>
                    <label style="display:flex;align-items:center;gap:.4rem;margin:0;cursor:pointer;font-size:.88rem;">
                        <input type="checkbox" name="show_all" value="1" <?php echo $showAll ? 'checked' : ''; ?> onchange="this.form.submit()">
                        แสดงทุกบัญชี (รวมยอด 0)
                    </label>
                </div>
            </form>
        </div>

        <!-- KPI Summary -->
        <div class="tb-kpis">
            <div class="tb-kpi">
                <div class="tb-kpi-label">ช่วงรายงาน</div>
                <div class="tb-kpi-value"><?php echo htmlspecialchars($filterFrom); ?> – <?php echo htmlspecialchars($filterTo); ?></div>
            </div>
            <div class="tb-kpi">
                <div class="tb-kpi-label">ศูนย์รายงาน</div>
                <div class="tb-kpi-value"><?php echo htmlspecialchars($selectedCenterLabel); ?></div>
            </div>
            <div class="tb-kpi">
                <div class="tb-kpi-label">รวม Debit</div>
                <div class="tb-kpi-value debit-color"><?php echo number_format($totalDebit, 2); ?></div>
            </div>
            <div class="tb-kpi">
                <div class="tb-kpi-label">รวม Credit</div>
                <div class="tb-kpi-value credit-color"><?php echo number_format($totalCredit, 2); ?></div>
            </div>
            <div class="tb-kpi">
                <div class="tb-kpi-label">ผลต่าง</div>
                <div class="tb-kpi-value <?php echo $isBalanced ? 'balanced' : 'unbalanced'; ?>">
                    <?php echo $isBalanced
                        ? '<span class="badge-balanced"><i class="fas fa-check"></i> สมดุล</span>'
                        : '<span class="badge-unbalanced"><i class="fas fa-triangle-exclamation"></i> ต่างกัน ' . number_format($difference, 2) . '</span>'; ?>
                </div>
            </div>
        </div>

        <!-- Table -->
        <div class="tb-card" style="padding:0;overflow:hidden;">
            <div style="padding:.75rem 1.25rem;border-bottom:1px solid var(--border-color);display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;">
                <div>
                    <strong>รายการบัญชี</strong>
                    <span class="text-muted" style="font-size:.85rem;margin-left:.5rem;">(<?php echo number_format(count($rows)); ?> บัญชี)</span>
                </div>
                <div style="display:flex;gap:.5rem;" class="no-print">
                    <button type="button" class="btn btn-primary" style="font-size:.85rem;" onclick="window.print()">
                        <i class="fas fa-print"></i> พิมพ์
                    </button>
                    <button type="button" class="btn btn-success" style="font-size:.85rem;" onclick="reportExportCsv('.tb-table','งบทดลอง')">
                        <i class="fas fa-file-csv"></i> Export CSV
                    </button>
                    <a href="<?php echo htmlspecialchars(BASE_URL . 'pages/accounting/balance_sheet.php?from=' . $filterFrom . '&to=' . $filterTo . ($centerId > 0 ? '&center_id=' . $centerId : '')); ?>" class="btn btn-secondary" style="font-size:.85rem;">
                        <i class="fas fa-building"></i> งบดุล
                    </a>
                    <a href="<?php echo htmlspecialchars(BASE_URL . 'pages/accounting/profit_loss.php?from=' . $filterFrom . '&to=' . $filterTo . ($centerId > 0 ? '&center_id=' . $centerId : '')); ?>" class="btn btn-secondary" style="font-size:.85rem;">
                        <i class="fas fa-chart-line"></i> งบกำไรขาดทุน
                    </a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="tb-table">
                    <thead>
                        <tr>
                            <th style="width:9rem;">รหัสบัญชี</th>
                            <th>ชื่อบัญชี</th>
                            <th class="text-right" style="width:8rem;">หมวดหมู่</th>
                            <th class="text-right col-dr" style="width:10rem;">Debit (DR)</th>
                            <th class="text-right col-cr" style="width:10rem;">Credit (CR)</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($rows)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted" style="padding:2.5rem;">
                                ไม่พบรายการในช่วงเวลาที่กำหนด
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><code><?php echo htmlspecialchars($row['code']); ?></code></td>
                                <td><?php echo htmlspecialchars($row['name']); ?></td>
                                <td class="text-right text-muted-sm"><?php echo htmlspecialchars($row['category'] ?? ''); ?></td>
                                <td class="text-right" style="color:#0369a1;">
                                    <?php if ($row['debit'] > 0): ?>
                                        <?php echo number_format($row['debit'], 2); ?>
                                    <?php else: ?>
                                        <span class="zero-amount">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right" style="color:#059669;">
                                    <?php if ($row['credit'] > 0): ?>
                                        <?php echo number_format($row['credit'], 2); ?>
                                    <?php else: ?>
                                        <span class="zero-amount">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="total-row">
                            <td colspan="3">รวมทั้งหมด</td>
                            <td class="text-right" style="color:#0369a1;"><?php echo number_format($totalDebit, 2); ?></td>
                            <td class="text-right" style="color:#059669;"><?php echo number_format($totalCredit, 2); ?></td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
<?php include __DIR__ . '/../../includes/_report_tools.php'; ?>
</body>
</html>
