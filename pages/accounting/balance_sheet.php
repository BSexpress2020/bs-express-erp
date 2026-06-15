<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../services/AccountingHelpers.php';
require_once __DIR__ . '/../../includes/journal_posting.php'; // self-heal คอลัมน์ debit/credit ของ items (เผื่อ migration ยังไม่รัน)
requireLogin();

function ensureBalanceSheetCols(PDO $pdo): void {
    $cols = array_column($pdo->query('PRAGMA table_info(chart_of_accounts)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('balance_sheet_type', $cols, true)) {
        $pdo->exec("ALTER TABLE chart_of_accounts ADD COLUMN balance_sheet_type TEXT");
    }
}

function bsNormalizeDate(string $v, string $fallback): string {
    $v = trim($v);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $fallback;
}

$BS_TYPES = [
    'asset'     => ['label' => 'สินทรัพย์ (Assets)',         'icon' => 'fas fa-building',         'color' => '#0369a1', 'bg' => '#eff6ff'],
    'liability' => ['label' => 'หนี้สิน (Liabilities)',      'icon' => 'fas fa-file-invoice-dollar','color' => '#dc2626', 'bg' => '#fef2f2'],
    'equity'    => ['label' => 'ส่วนของเจ้าของ (Equity)',    'icon' => 'fas fa-landmark',          'color' => '#059669', 'bg' => '#f0fdf4'],
];

$page_title = 'งบดุล';
$pdo = getPDO();
ensureBalanceSheetCols($pdo);
jpEnsureItemsColumns($pdo); // กัน fatal: สร้างคอลัมน์ debit/credit ของ journal_reconciliation_items ถ้ายังไม่มี

$filterTo   = bsNormalizeDate((string) ($_GET['to'] ?? ''), date('Y-m-t'));
$filterFrom = bsNormalizeDate((string) ($_GET['from'] ?? ''), date('Y-m-01'));
$centerId   = max(0, (int) ($_GET['center_id'] ?? 0));

$centers = [];
try {
    $centers = $pdo->query('SELECT id, center_code, center_name FROM accounting_centers WHERE deleted_at IS NULL ORDER BY center_code ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $_) {}

// Check how many accounts have balance_sheet_type set
$classifiedCount = (int) $pdo->query("SELECT COUNT(*) FROM chart_of_accounts WHERE balance_sheet_type IS NOT NULL AND balance_sheet_type != '' AND deleted_at IS NULL AND status = 'active'")->fetchColumn();

// ── ดึงยอดต่อบัญชีจาก "เส้น Post" (journal_reconciliation_items) ──
// อ่านเฉพาะใบที่ปิดยอด (status='closed') ในช่วงวันที่ + ศูนย์ที่เลือก
// ใช้ subquery กรอง item ก่อน group (กันบั๊ก: ตัวกรองใน ON ของ LEFT JOIN ไม่กรอง item จริง)
// ยอดต่อบัญชี = net ตามด้านปกติ: สินทรัพย์ = debit−credit ; หนี้สิน/ทุน = credit−debit
$centerClause = $centerId > 0 ? 'AND i.center_id = :center_id' : '';

$sql = "
    SELECT
        a.id,
        a.account_code,
        a.account_name,
        a.balance_sheet_type,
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
    WHERE a.deleted_at IS NULL
      AND a.status = 'active'
      AND a.balance_sheet_type IN ('asset', 'liability', 'equity')
    ORDER BY a.balance_sheet_type ASC, a.account_code ASC
";

$params = [':from' => $filterFrom, ':to' => $filterTo];
if ($centerId > 0) {
    $params[':center_id'] = $centerId;
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$allRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group by type — net ตามด้านปกติของหมวด
$sections = ['asset' => [], 'liability' => [], 'equity' => []];
$sectionTotals = ['asset' => 0.0, 'liability' => 0.0, 'equity' => 0.0];

foreach ($allRows as $r) {
    $type = $r['balance_sheet_type'];
    if (!isset($sections[$type])) continue;
    $debit  = (float) $r['sum_debit'];
    $credit = (float) $r['sum_credit'];
    // สินทรัพย์ = ยอดด้านเดบิต (debit−credit) ; หนี้สิน/ทุน = ยอดด้านเครดิต (credit−debit)
    $net = ($type === 'asset') ? ($debit - $credit) : ($credit - $debit);
    $sections[$type][] = ['code' => $r['account_code'], 'name' => $r['account_name'], 'amount' => $net];
    $sectionTotals[$type] += $net;
}

// ── กำไร(ขาดทุน)สุทธิงวดนี้ → เข้าส่วนของเจ้าของ (P&L ปิดเข้ากำไรสะสม) ──
// ทำให้สมการงบดุลสมดุล: เงินสดที่ถือ (สินทรัพย์) = กำไรที่ทำได้ (ทุน)
$niSql = "
    SELECT
        COALESCE(SUM(CASE WHEN a.category = 'รายรับ'  OR a.account_code LIKE '4%' THEN i.credit - i.debit ELSE 0 END), 0) AS revenue,
        COALESCE(SUM(CASE WHEN a.category = 'รายจ่าย' OR a.account_code LIKE '5%' THEN i.debit - i.credit ELSE 0 END), 0) AS expense
    FROM journal_reconciliation_items i
    JOIN journal_reconciliation r ON r.id = i.reconciliation_id
    JOIN chart_of_accounts a       ON a.id = i.account_id
    WHERE r.record_date BETWEEN :from AND :to
      AND r.status = 'closed'
      {$centerClause}
";
$niStmt = $pdo->prepare($niSql);
$niStmt->execute($params);
$ni = $niStmt->fetch(PDO::FETCH_ASSOC) ?: ['revenue' => 0, 'expense' => 0];
$netIncome = (float) $ni['revenue'] - (float) $ni['expense'];

if (abs($netIncome) > 0.005) {
    $sections['equity'][] = [
        'code' => '—',
        'name' => 'กำไร(ขาดทุน)สุทธิงวดนี้',
        'amount' => $netIncome,
    ];
    $sectionTotals['equity'] += $netIncome;
}

$totalAssets = $sectionTotals['asset'];
$totalLiabEquity = $sectionTotals['liability'] + $sectionTotals['equity'];
$isBalanced = abs($totalAssets - $totalLiabEquity) < 0.01;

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
        .bs-page { display: grid; gap: 1rem; }
        .bs-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md);
            box-shadow: var(--box-shadow);
            padding: 1.25rem;
        }
        .bs-hero {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .8rem;
            flex-wrap: wrap;
        }
        .bs-hero h1 { margin: 0; display: flex; align-items: center; gap: .55rem; }
        .bs-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: .75rem; align-items: end; }
        .bs-layout { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .bs-section-header {
            display: flex;
            align-items: center;
            gap: .55rem;
            padding: .7rem 1rem;
            border-radius: var(--border-radius-sm);
            margin-bottom: .75rem;
        }
        .bs-section-header h3 { margin: 0; font-size: 1rem; }
        .bs-table { width: 100%; border-collapse: collapse; }
        .bs-table th, .bs-table td { padding: .55rem .75rem; border-bottom: 1px solid var(--border-color); text-align: left; }
        .bs-table th { font-size: .8rem; color: var(--text-muted); text-transform: uppercase; }
        .bs-table tr:hover td { background: #fafafa; }
        .bs-table .section-total td { font-weight: 700; border-top: 2px solid var(--border-color); border-bottom: none; }
        .text-right { text-align: right !important; }
        .bs-equation {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
            padding: 1rem 1.25rem;
        }
        .bs-eq-item { text-align: center; }
        .bs-eq-item .label { font-size: .82rem; color: var(--text-muted); }
        .bs-eq-item .value { font-size: 1.35rem; font-weight: 700; }
        .bs-eq-op { font-size: 1.5rem; color: var(--text-muted); }
        .badge-balanced   { background: #dcfce7; color: #166534; padding: .2rem .6rem; border-radius: 4px; font-size: .82rem; font-weight: 600; }
        .badge-unbalanced { background: #fee2e2; color: #991b1b; padding: .2rem .6rem; border-radius: 4px; font-size: .82rem; font-weight: 600; }
        .setup-notice { background: #fef9c3; border: 1px solid #fde047; border-radius: var(--border-radius-md); padding: 1.25rem 1.5rem; }
        .setup-notice h3 { margin: 0 0 .5rem; color: #92400e; }
        .zero-amount { color: #cbd5e1; }
        @media (max-width: 900px) { .bs-layout { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<main class="main-container main-container-fluid">
    <section class="bs-page">
        <!-- Hero -->
        <div class="bs-card bs-hero">
            <div>
                <h1><i class="fas fa-building"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <p class="text-muted" style="margin:.25rem 0 0;">
                    สินทรัพย์ = หนี้สิน + ส่วนของเจ้าของ &nbsp;·&nbsp; ณ วันที่ <?php echo htmlspecialchars($filterTo); ?>
                </p>
            </div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;" class="no-print">
                <button type="button" class="btn btn-primary" onclick="window.print()">
                    <i class="fas fa-print"></i> พิมพ์
                </button>
                <button type="button" class="btn btn-success" onclick="reportExportCsv('.bs-table','งบดุล')">
                    <i class="fas fa-file-csv"></i> Export CSV
                </button>
                <a href="<?php echo htmlspecialchars(BASE_URL . 'pages/accounting/trial_balance.php?from=' . $filterFrom . '&to=' . $filterTo . ($centerId > 0 ? '&center_id=' . $centerId : '')); ?>" class="btn btn-secondary">
                    <i class="fas fa-balance-scale"></i> งบทดลอง
                </a>
                <a href="<?php echo BASE_URL; ?>pages/accounting/chart_of_accounts.php" class="btn btn-secondary">
                    <i class="fas fa-sitemap"></i> จัดการผังบัญชี
                </a>
                <a href="<?php echo BASE_URL; ?>pages/accounting.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> กลับหน้าบัญชี
                </a>
            </div>
        </div>

        <!-- Filter -->
        <div class="bs-card no-print">
            <div class="report-daterange" style="margin-bottom:.75rem;">
                <button type="button" class="btn btn-light" onclick="reportDateRange('thisMonth')"><i class="far fa-calendar"></i> เดือนนี้</button>
                <button type="button" class="btn btn-light" onclick="reportDateRange('lastMonth')">เดือนก่อน</button>
                <button type="button" class="btn btn-light" onclick="reportDateRange('thisYear')">ปีนี้</button>
            </div>
            <form method="GET" class="bs-form">
                <div>
                    <label class="form-label" for="from">ตั้งแต่วันที่</label>
                    <input type="date" class="form-control" id="from" name="from" value="<?php echo htmlspecialchars($filterFrom); ?>">
                </div>
                <div>
                    <label class="form-label" for="to">ถึงวันที่ (ณ วันที่)</label>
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
                <div>
                    <button class="btn btn-primary" type="submit"><i class="fas fa-filter"></i> แสดงรายงาน</button>
                </div>
            </form>
        </div>

        <?php if ($classifiedCount === 0): ?>
        <!-- Setup Notice -->
        <div class="setup-notice">
            <h3><i class="fas fa-triangle-exclamation"></i> ต้องตั้งค่าประเภทงบดุลก่อน</h3>
            <p style="margin:.25rem 0 .75rem;">บัญชีในผังบัญชียังไม่ได้ระบุว่าเป็น <strong>สินทรัพย์ / หนี้สิน / ส่วนของเจ้าของ</strong> ต้องเข้าไปตั้งค่าในหน้าผังบัญชีก่อน</p>
            <p style="margin:0;font-size:.9rem;color:#78350f;">
                วิธีตั้งค่า: ไปที่ <strong>ผังบัญชี</strong> → แก้ไขบัญชีแต่ละรายการ → เลือก "ประเภทงบดุล" เป็น สินทรัพย์ / หนี้สิน / ส่วนของเจ้าของ
            </p>
            <div style="margin-top:.75rem;">
                <a href="<?php echo BASE_URL; ?>pages/accounting/chart_of_accounts.php" class="btn btn-primary">
                    <i class="fas fa-sitemap"></i> ไปตั้งค่าผังบัญชี
                </a>
            </div>
        </div>
        <?php else: ?>

        <!-- Equation Bar -->
        <div class="bs-card">
            <div class="bs-equation">
                <div class="bs-eq-item">
                    <div class="label">สินทรัพย์รวม</div>
                    <div class="value" style="color:#0369a1;"><?php echo number_format($totalAssets, 2); ?></div>
                </div>
                <div class="bs-eq-op">=</div>
                <div class="bs-eq-item">
                    <div class="label">หนี้สินรวม</div>
                    <div class="value" style="color:#dc2626;"><?php echo number_format($sectionTotals['liability'], 2); ?></div>
                </div>
                <div class="bs-eq-op">+</div>
                <div class="bs-eq-item">
                    <div class="label">ส่วนของเจ้าของรวม</div>
                    <div class="value" style="color:#059669;"><?php echo number_format($sectionTotals['equity'], 2); ?></div>
                </div>
                <div class="bs-eq-op">=</div>
                <div class="bs-eq-item">
                    <div class="label">หนี้สิน + ส่วนของเจ้าของ</div>
                    <div class="value"><?php echo number_format($totalLiabEquity, 2); ?></div>
                </div>
                <div class="bs-eq-item">
                    <?php echo $isBalanced
                        ? '<span class="badge-balanced"><i class="fas fa-check"></i> สมดุล</span>'
                        : '<span class="badge-unbalanced"><i class="fas fa-triangle-exclamation"></i> ไม่สมดุล</span>'; ?>
                </div>
            </div>
        </div>

        <!-- Two-column layout: Assets | Liabilities + Equity -->
        <div class="bs-layout">
            <!-- Assets Column -->
            <div class="bs-card" style="padding:0;overflow:hidden;">
                <?php $cfg = $BS_TYPES['asset']; ?>
                <div class="bs-section-header" style="background:<?php echo $cfg['bg']; ?>;border-radius:0;margin:0;padding:1rem 1.25rem;">
                    <i class="<?php echo $cfg['icon']; ?>" style="color:<?php echo $cfg['color']; ?>"></i>
                    <h3 style="color:<?php echo $cfg['color']; ?>"><?php echo $cfg['label']; ?></h3>
                </div>
                <div class="table-responsive">
                    <table class="bs-table">
                        <thead>
                            <tr>
                                <th>รหัส</th>
                                <th>ชื่อบัญชี</th>
                                <th class="text-right">ยอด (บาท)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($sections['asset'])): ?>
                            <tr><td colspan="3" class="text-center text-muted" style="padding:1.5rem;">ไม่พบบัญชีสินทรัพย์</td></tr>
                        <?php else: ?>
                            <?php foreach ($sections['asset'] as $r): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($r['code']); ?></code></td>
                                    <td><?php echo htmlspecialchars($r['name']); ?></td>
                                    <td class="text-right"><?php echo $r['amount'] != 0 ? number_format($r['amount'], 2) : '<span class="zero-amount">—</span>'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="section-total">
                                <td colspan="2">รวมสินทรัพย์</td>
                                <td class="text-right" style="color:#0369a1;"><?php echo number_format($sectionTotals['asset'], 2); ?></td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Liabilities + Equity Column -->
            <div style="display:grid;gap:1rem;">
                <!-- Liabilities -->
                <div class="bs-card" style="padding:0;overflow:hidden;">
                    <?php $cfg = $BS_TYPES['liability']; ?>
                    <div class="bs-section-header" style="background:<?php echo $cfg['bg']; ?>;border-radius:0;margin:0;padding:1rem 1.25rem;">
                        <i class="<?php echo $cfg['icon']; ?>" style="color:<?php echo $cfg['color']; ?>"></i>
                        <h3 style="color:<?php echo $cfg['color']; ?>"><?php echo $cfg['label']; ?></h3>
                    </div>
                    <div class="table-responsive">
                        <table class="bs-table">
                            <thead>
                                <tr><th>รหัส</th><th>ชื่อบัญชี</th><th class="text-right">ยอด (บาท)</th></tr>
                            </thead>
                            <tbody>
                            <?php if (empty($sections['liability'])): ?>
                                <tr><td colspan="3" class="text-center text-muted" style="padding:1.5rem;">ไม่พบบัญชีหนี้สิน</td></tr>
                            <?php else: ?>
                                <?php foreach ($sections['liability'] as $r): ?>
                                    <tr>
                                        <td><code><?php echo htmlspecialchars($r['code']); ?></code></td>
                                        <td><?php echo htmlspecialchars($r['name']); ?></td>
                                        <td class="text-right"><?php echo $r['amount'] != 0 ? number_format($r['amount'], 2) : '<span class="zero-amount">—</span>'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="section-total">
                                    <td colspan="2">รวมหนี้สิน</td>
                                    <td class="text-right" style="color:#dc2626;"><?php echo number_format($sectionTotals['liability'], 2); ?></td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Equity -->
                <div class="bs-card" style="padding:0;overflow:hidden;">
                    <?php $cfg = $BS_TYPES['equity']; ?>
                    <div class="bs-section-header" style="background:<?php echo $cfg['bg']; ?>;border-radius:0;margin:0;padding:1rem 1.25rem;">
                        <i class="<?php echo $cfg['icon']; ?>" style="color:<?php echo $cfg['color']; ?>"></i>
                        <h3 style="color:<?php echo $cfg['color']; ?>"><?php echo $cfg['label']; ?></h3>
                    </div>
                    <div class="table-responsive">
                        <table class="bs-table">
                            <thead>
                                <tr><th>รหัส</th><th>ชื่อบัญชี</th><th class="text-right">ยอด (บาท)</th></tr>
                            </thead>
                            <tbody>
                            <?php if (empty($sections['equity'])): ?>
                                <tr><td colspan="3" class="text-center text-muted" style="padding:1.5rem;">ไม่พบบัญชีส่วนของเจ้าของ</td></tr>
                            <?php else: ?>
                                <?php foreach ($sections['equity'] as $r): ?>
                                    <tr>
                                        <td><code><?php echo htmlspecialchars($r['code']); ?></code></td>
                                        <td><?php echo htmlspecialchars($r['name']); ?></td>
                                        <td class="text-right"><?php echo $r['amount'] != 0 ? number_format($r['amount'], 2) : '<span class="zero-amount">—</span>'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="section-total">
                                    <td colspan="2">รวมส่วนของเจ้าของ</td>
                                    <td class="text-right" style="color:#059669;"><?php echo number_format($sectionTotals['equity'], 2); ?></td>
                                </tr>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Equation check -->
                <div class="bs-card" style="text-align:center;padding:.85rem;">
                    <div style="font-size:.82rem;color:var(--text-muted);">หนี้สิน + ส่วนของเจ้าของ</div>
                    <div style="font-size:1.3rem;font-weight:700;"><?php echo number_format($totalLiabEquity, 2); ?></div>
                    <?php if (!$isBalanced): ?>
                        <div style="margin-top:.4rem;font-size:.82rem;color:#dc2626;">
                            ต่างจากสินทรัพย์ <?php echo number_format(abs($totalAssets - $totalLiabEquity), 2); ?> บาท
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </section>
</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
<?php include __DIR__ . '/../../includes/_report_tools.php'; ?>
</body>
</html>
