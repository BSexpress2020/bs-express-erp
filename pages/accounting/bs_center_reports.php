<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../services/AccountingHelpers.php';
requireLogin();

// [คงเดิม] ฟังก์ชันสร้าง Table หากยังไม่มี
function ensureBsCenterReportTables(PDO $pdo): void {
    if (DB_TYPE === 'mysql') return;
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS accounting_centers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            center_code TEXT NOT NULL UNIQUE,
            center_name TEXT NOT NULL,
            center_type TEXT,
            description TEXT,
            status TEXT NOT NULL DEFAULT 'active',
            effective_from DATE,
            effective_to DATE,
            deleted_at DATETIME,
            deleted_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME
        );"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS journal_reconciliation (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            record_no TEXT NOT NULL UNIQUE,
            record_date DATE NOT NULL,
            submitted_date DATE,
            center_id INTEGER NOT NULL,
            description TEXT,
            status TEXT NOT NULL DEFAULT 'draft',
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME,
            FOREIGN KEY (center_id) REFERENCES accounting_centers(id)
        );"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS journal_reconciliation_received (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            reconciliation_id INTEGER NOT NULL,
            line_no INTEGER,
            item_date DATE,
            account_category TEXT,
            description TEXT,
            store_name TEXT,
            amount REAL NOT NULL DEFAULT 0,
            cash_amount REAL NOT NULL DEFAULT 0,
            other_amount REAL NOT NULL DEFAULT 0,
            cod_amount REAL NOT NULL DEFAULT 0,
            promo_amount REAL NOT NULL DEFAULT 0,
            transfer_2020 REAL NOT NULL DEFAULT 0,
            total_received REAL NOT NULL DEFAULT 0,
            notes TEXT,
            slip_path TEXT,
            FOREIGN KEY (reconciliation_id) REFERENCES journal_reconciliation(id) ON DELETE CASCADE
        );"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS journal_reconciliation_payments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            reconciliation_id INTEGER NOT NULL,
            line_no INTEGER,
            item_description TEXT,
            item_date DATE,
            payee TEXT,
            amount REAL NOT NULL DEFAULT 0,
            withholding_tax REAL NOT NULL DEFAULT 0,
            total_paid REAL NOT NULL DEFAULT 0,
            notes TEXT,
            proof_path TEXT,
            FOREIGN KEY (reconciliation_id) REFERENCES journal_reconciliation(id) ON DELETE CASCADE
        );"
    );
}

// [คงเดิม] ฟังก์ชันช่วยเหลือ
function baht($value): string {
    return number_format((float) $value, 2);
}
function bsPctChange(float $now, float $prev): ?float {
    return acctPctChange($now, $prev);
}
function bsPctBadge(?float $pct): string {
    return acctPctBadge($pct, 'bs-pct');
}

function bsCenterReportsUrl(array $overrides = []): string {
    $params = array_merge($_GET, $overrides);
    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            unset($params[$key]);
        }
    }
    return BASE_URL . 'pages/accounting/bs_center_reports.php' . ($params ? '?' . http_build_query($params) : '');
}

// เริ่มต้น Logic การดึงข้อมูล
$page_title = 'สรุปรายวันศูนย์รายงาน BS';
$pdo = getPDO();
ensureBsCenterReportTables($pdo);
$csrf_token = generateCsrfToken();

$selectedCenterId = max(0, (int) ($_GET['center_id'] ?? 0));
$filterFrom = trim($_GET['from'] ?? date('Y-m-01'));
$filterTo = trim($_GET['to'] ?? date('Y-m-d'));
$search = trim($_GET['search'] ?? '');
$filterStatus = trim($_GET['status'] ?? '');   // '' = ทั้งหมด | 'closed' = ปิดยอดแล้ว
$compareEnabled = !empty($_GET['compare']);
$cmpFrom = $cmpTo = '';

// [ปรับปรุง SQL] ดึงข้อมูลศูนย์พร้อมยอดคงเหลือ (Sidebar)
$centerSummarySql = "
    SELECT
        c.id, c.center_code, c.center_name, c.center_type, c.status,
        COUNT(DISTINCT r.id) AS report_count,
        COALESCE(SUM(inc_sub.total_received), 0) AS total_received,
        COALESCE(SUM(pay_sub.total_paid), 0) AS total_paid
    FROM accounting_centers c
    LEFT JOIN journal_reconciliation r ON r.center_id = c.id
    LEFT JOIN (SELECT reconciliation_id, SUM(total_received) as total_received FROM journal_reconciliation_received GROUP BY reconciliation_id) inc_sub ON inc_sub.reconciliation_id = r.id
    LEFT JOIN (SELECT reconciliation_id, SUM(total_paid) as total_paid FROM journal_reconciliation_payments GROUP BY reconciliation_id) pay_sub ON pay_sub.reconciliation_id = r.id
    WHERE c.deleted_at IS NULL
    GROUP BY c.id
    ORDER BY c.center_code COLLATE NOCASE ASC
";
$centers = $pdo->query($centerSummarySql)->fetchAll(PDO::FETCH_ASSOC);

if ($selectedCenterId <= 0 && !empty($centers)) {
    $selectedCenterId = (int) $centers[0]['id'];
}

$selectedCenter = null;
foreach ($centers as $centerRow) {
    if ((int) $centerRow['id'] === $selectedCenterId) {
        $selectedCenter = $centerRow;
        break;
    }
}

// [ปรับปรุง SQL] ดึงข้อมูลสรุปรายชุดเอกสาร (Main Table)
$lineParams = [':center_id' => $selectedCenterId, ':from_date' => $filterFrom, ':to_date' => $filterTo];
$searchClause  = '';
$statusClause  = '';
if ($search !== '') {
    $searchClause = " AND (r.record_no LIKE :search OR r.description LIKE :search) ";
    $lineParams[':search'] = '%' . $search . '%';
}
if ($filterStatus !== '') {
    $statusClause = " AND r.status = :status ";
    $lineParams[':status'] = $filterStatus;
}

$dailySql = "
    SELECT
        r.id AS reconciliation_id,
        r.record_no,
        r.record_date,
        r.status,
        r.description,
        COALESCE(inc.sum_system, 0) AS sum_system,
        COALESCE(inc.sum_cash_in_hand, 0) AS sum_cash_in_hand,
        COALESCE(inc.sum_credit, 0) AS sum_credit,
        COALESCE(inc.sum_total_received, 0) AS sum_total_received,
        COALESCE(pay.sum_pay, 0) AS sum_expense,
        COALESCE(inc.cnt_inc, 0) AS count_inc,
        COALESCE(pay.cnt_pay, 0) AS count_pay,
        CASE WHEN EXISTS(SELECT 1 FROM journal_reconciliation_items i WHERE i.reconciliation_id=r.id LIMIT 1) THEN 1 ELSE 0 END AS is_posted
    FROM journal_reconciliation r
    LEFT JOIN (
        SELECT reconciliation_id,
            SUM(amount) AS sum_system,
            SUM(cash_amount + other_amount - cod_amount) AS sum_cash_in_hand,
            SUM(promo_amount + transfer_2020) AS sum_credit,
            SUM(cash_amount + other_amount - cod_amount + promo_amount + transfer_2020) AS sum_total_received,
            COUNT(id) AS cnt_inc
        FROM journal_reconciliation_received
        GROUP BY reconciliation_id
    ) inc ON inc.reconciliation_id = r.id
    LEFT JOIN (
        SELECT reconciliation_id, SUM(total_paid) AS sum_pay, COUNT(id) AS cnt_pay
        FROM journal_reconciliation_payments
        GROUP BY reconciliation_id
    ) pay ON pay.reconciliation_id = r.id
    WHERE r.center_id = :center_id
      AND r.record_date >= :from_date
      AND r.record_date <= :to_date
      {$searchClause}
      {$statusClause}
    ORDER BY r.record_date DESC, r.record_no DESC
";

$lineStmt = $pdo->prepare($dailySql);
$lineStmt->execute($lineParams);
$summaries = $lineStmt->fetchAll(PDO::FETCH_ASSOC);

// คำนวณสรุปยอดรวม (Summary Cards) — สูตรเดียวกับ journal.php
$summaryTotals = [
    'system' => 0.0,
    'cash_in_hand' => 0.0,
    'credit' => 0.0,
    'total_received' => 0.0,
    'expense' => 0.0,
    'cash_balance' => 0.0,
];
foreach ($summaries as $s) {
    $cashInHand = (float) $s['sum_cash_in_hand'];
    $expense = (float) $s['sum_expense'];
    $summaryTotals['system'] += (float) $s['sum_system'];
    $summaryTotals['cash_in_hand'] += $cashInHand;
    $summaryTotals['credit'] += (float) $s['sum_credit'];
    $summaryTotals['total_received'] += (float) $s['sum_total_received'];
    $summaryTotals['expense'] += $expense;
    $summaryTotals['cash_balance'] += $cashInHand - $expense;
}

// เปรียบเทียบช่วงก่อน
$cmpSummaryTotals = null;
if ($compareEnabled && $selectedCenterId > 0) {
    $days = max(1, (int) round((strtotime($filterTo) - strtotime($filterFrom)) / 86400));
    $cmpTo = date('Y-m-d', strtotime($filterFrom . ' -1 day'));
    $cmpFrom = date('Y-m-d', strtotime($cmpTo . ' -' . $days . ' days'));

    $cmpAggregateSql = "
        SELECT
            COALESCE(SUM(inc.sum_system), 0) AS system,
            COALESCE(SUM(inc.sum_cash_in_hand), 0) AS cash_in_hand,
            COALESCE(SUM(inc.sum_credit), 0) AS credit,
            COALESCE(SUM(inc.sum_total_received), 0) AS total_received,
            COALESCE(SUM(pay.sum_pay), 0) AS expense
        FROM journal_reconciliation r
        LEFT JOIN (
            SELECT reconciliation_id,
                SUM(amount) AS sum_system,
                SUM(cash_amount + other_amount - cod_amount) AS sum_cash_in_hand,
                SUM(promo_amount + transfer_2020) AS sum_credit,
                SUM(cash_amount + other_amount - cod_amount + promo_amount + transfer_2020) AS sum_total_received
            FROM journal_reconciliation_received
            GROUP BY reconciliation_id
        ) inc ON inc.reconciliation_id = r.id
        LEFT JOIN (
            SELECT reconciliation_id, SUM(total_paid) AS sum_pay
            FROM journal_reconciliation_payments
            GROUP BY reconciliation_id
        ) pay ON pay.reconciliation_id = r.id
        WHERE r.center_id = :center_id
          AND r.record_date >= :from_date
          AND r.record_date <= :to_date
    ";
    $cmpStmt = $pdo->prepare($cmpAggregateSql);
    $cmpStmt->execute([':center_id' => $selectedCenterId, ':from_date' => $cmpFrom, ':to_date' => $cmpTo]);
    $cmpRow = $cmpStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $cmpSummaryTotals = [
        'system'         => (float) ($cmpRow['system'] ?? 0),
        'cash_in_hand'   => (float) ($cmpRow['cash_in_hand'] ?? 0),
        'credit'         => (float) ($cmpRow['credit'] ?? 0),
        'total_received' => (float) ($cmpRow['total_received'] ?? 0),
        'expense'        => (float) ($cmpRow['expense'] ?? 0),
    ];
    $cmpSummaryTotals['cash_balance'] = $cmpSummaryTotals['cash_in_hand'] - $cmpSummaryTotals['expense'];
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบบัญชี</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        /* UI เดิมทั้งหมด */
        .bs-report-page { width: 100%; max-width: none; padding: 1.25rem; }
        .bs-report-hero, .bs-report-panel, .bs-center-card, .bs-summary-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md);
            box-shadow: var(--box-shadow);
        }
        .bs-report-hero { padding: 1.25rem; display: flex; justify-content: space-between; gap: 1rem; align-items: center; margin-bottom: 1rem; }
        .bs-report-hero h1 { margin: 0; display: flex; align-items: center; gap: .65rem; font-size: 1.75rem; }
        .bs-report-layout { display: grid; grid-template-columns: minmax(280px, 360px) 1fr; gap: 1rem; align-items: start; }
        .bs-center-list { display: grid; gap: .65rem; max-height: calc(100vh - 240px); overflow-y: auto; padding-right: .25rem; }
        .bs-center-card { display: grid; gap: .35rem; padding: .9rem; color: var(--text-main); text-decoration: none; border-left: 5px solid transparent; transition: all 0.2s; }
        .bs-center-card:hover { color: var(--text-main); border-color: var(--primary-color); background: var(--bg-hover); transform: translateX(3px); }
        .bs-center-card.is-active { border-color: var(--primary-color); background: var(--bg-hover); box-shadow: inset 0 0 0 1px var(--primary-color); }
        .bs-center-code { font-weight: 700; color: var(--primary-color); }
        .bs-center-meta { display: flex; justify-content: space-between; gap: .75rem; color: var(--text-muted); font-size: .88rem; }
        
        .bs-filter { display: grid; grid-template-columns: repeat(4, minmax(150px, 1fr)) auto; gap: .75rem; align-items: end; padding: 1.25rem; }
        .bs-summary-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; }
        .bs-summary-card { padding: 1.25rem; display: grid; gap: .35rem; }
        .bs-summary-card span { color: var(--text-muted); font-size: 0.9rem; }
        .bs-summary-card strong { font-size: 1.5rem; }
        
        .bs-report-panel { overflow: hidden; margin-bottom: 1rem; }
        .bs-panel-header { padding: 1rem 1.25rem; display: flex; justify-content: space-between; gap: 1rem; align-items: center; border-bottom: 1px solid var(--border-color); background: #fdfdfd; }
        .bs-panel-header h2 { margin: 0; font-size: 1.25rem; }
        
        .bs-lines-table { width: 100%; min-width: 1400px; border-collapse: collapse; }
        .bs-lines-table th.amount-system { background: #f8fafc; }
        .bs-lines-table th.amount-cash { background: #ecfdf5; }
        .bs-lines-table th.amount-credit { background: #eff6ff; }
        .bs-lines-table th.amount-income { background: #ecfdf5; }
        .bs-lines-table th.amount-expense { background: #fef2f2; }
        .bs-lines-table th.amount-balance { background: #fefce8; }
        .bs-lines-table th, .bs-lines-table td { padding: 0.85rem 1rem; border-bottom: 1px solid var(--border-color); text-align: left; vertical-align: middle; }
        .bs-lines-table th { background: #f8fafc; color: #64748b; font-weight: 600; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.025em; position: sticky; top: 0; z-index: 1; }
        .bs-lines-table tr:hover { background-color: #fcfcfc; }
        .bs-lines-table .text-right { text-align: right; }
        
        .status-badge { font-size: 0.75rem; padding: 0.2rem 0.5rem; border-radius: 4px; background: #eee; }
        .status-badge.draft { background: #e2e8f0; color: #475569; }
        .status-badge.submitted { background: #dcfce7; color: #166534; }
        
        .btn-attachment { font-size: 0.8rem; color: var(--primary-color); text-decoration: none; border: 1px solid var(--primary-color); padding: 2px 8px; border-radius: 4px; display: inline-flex; align-items: center; gap: .25rem; }
        .btn-attachment:hover { background: var(--primary-color); color: white; }
        .btn-attachment.btn-danger { color: #b91c1c; border-color: #b91c1c; }
        .btn-attachment.btn-danger:hover { background: #b91c1c; color: #fff; }
        .action-group { display: inline-flex; flex-wrap: wrap; gap: .35rem; justify-content: center; }
        .inline-delete-form { display: inline; margin: 0; }
        
        .bs-empty { padding: 3rem; text-align: center; color: var(--text-muted); }
        .text-xsmall { font-size: 0.75rem; }
        .bs-pct { font-size: .72rem; padding: .1rem .35rem; border-radius: 4px; font-weight: 600; display: inline-block; margin-top: .15rem; }
        .bs-pct.up { background: #dcfce7; color: #166534; }
        .bs-pct.down { background: #fee2e2; color: #991b1b; }
        .bs-pct.neutral { background: #f1f5f9; color: #64748b; }
        .bs-summary-card .cmp-row { font-size: .78rem; color: var(--text-muted); margin-top: .15rem; }

        @media (max-width: 1100px) {
            .bs-report-layout, .bs-filter { grid-template-columns: 1fr; }
            .bs-summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .bs-center-list { max-height: none; }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
    <main class="main-container-fluid bs-report-page">
        <!-- Section: Hero (คงเดิม) -->
        <section class="bs-report-hero">
            <div>
                <h1><i class="fas fa-chart-pie text-primary"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <p class="text-muted" style="margin:.35rem 0 0;">ตรวจสอบสรุปยอดรายวัน แยกตามศูนย์วิเคราะห์ (BS Center)</p>
            </div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                <a class="btn btn-primary" href="<?php echo BASE_URL; ?>pages/accounting/journal.php"><i class="fas fa-plus"></i> ลงรายการรับ-จ่าย</a>
                <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>pages/accounting/accounting_centers.php"><i class="fas fa-cog"></i> ตั้งค่าศูนย์</a>
            </div>
        </section>

        <section class="bs-report-layout">
            <!-- Aside: รายชื่อศูนย์ (คงเดิม) -->
            <aside class="bs-report-panel" style="padding:1rem;">
                <div class="bs-panel-header" style="padding:0 0 .75rem;border-bottom:0;background:transparent;">
                    <h2 style="font-size: 1rem;">เลือกศูนย์ BS</h2>
                    <span class="badge bg-light text-dark"><?php echo number_format(count($centers)); ?> ศูนย์</span>
                </div>
                <div class="bs-center-list">
                    <?php foreach ($centers as $centerRow): ?>
                        <?php
                            $centerBalance = (float) $centerRow['total_received'] - (float) $centerRow['total_paid'];
                            $centerActive = (int) $centerRow['id'] === $selectedCenterId;
                        ?>
                        <a class="bs-center-card<?php echo $centerActive ? ' is-active' : ''; ?>" href="<?php echo htmlspecialchars(bsCenterReportsUrl(['center_id' => (int) $centerRow['id']])); ?>">
                            <div class="bs-center-code"><?php echo htmlspecialchars($centerRow['center_code']); ?></div>
                            <strong style="font-size: 0.95rem;"><?php echo htmlspecialchars($centerRow['center_name']); ?></strong>
                            <div class="bs-center-meta">
                                <span><i class="far fa-file-alt"></i> <?php echo number_format((int) $centerRow['report_count']); ?> ชุด</span>
                                <span class="<?php echo $centerBalance < 0 ? 'text-danger' : 'text-success'; ?> fw-bold"><?php echo baht($centerBalance); ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </aside>

            <!-- Main Content Area -->
            <div style="display:grid;gap:1rem;">
                <!-- Filter Form (คงเดิม) -->
                <form method="GET" class="bs-report-panel bs-filter">
                    <input type="hidden" name="center_id" value="<?php echo (int) $selectedCenterId; ?>">
                    <div>
                        <label class="form-label" for="from">ตั้งแต่วันที่</label>
                        <input class="form-control" type="date" id="from" name="from" value="<?php echo htmlspecialchars($filterFrom); ?>">
                    </div>
                    <div>
                        <label class="form-label" for="to">ถึงวันที่</label>
                        <input class="form-control" type="date" id="to" name="to" value="<?php echo htmlspecialchars($filterTo); ?>">
                    </div>
                    <div style="grid-column: span 2;">
                        <label class="form-label" for="search">ค้นหาข้อมูล</label>
                        <input class="form-control" type="search" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="เลขที่เอกสาร หรือรายละเอียด...">
                    </div>
                    <div>
                        <label class="form-label" for="status_filter">สถานะเอกสาร</label>
                        <select class="form-control" id="status_filter" name="status">
                            <option value="" <?php echo $filterStatus === '' ? 'selected' : ''; ?>>— ทั้งหมด —</option>
                            <option value="draft"     <?php echo $filterStatus === 'draft'     ? 'selected' : ''; ?>>ร่าง</option>
                            <option value="submitted" <?php echo $filterStatus === 'submitted' ? 'selected' : ''; ?>>ส่งแล้ว</option>
                            <option value="closed"    <?php echo $filterStatus === 'closed'    ? 'selected' : ''; ?>>ปิดยอดแล้ว</option>
                        </select>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:.4rem;justify-content:flex-end;">
                        <button class="btn btn-primary" type="submit"><i class="fas fa-filter"></i> แสดง</button>
                        <label style="display:flex;align-items:center;gap:.4rem;margin:0;cursor:pointer;font-size:.88rem;">
                            <input type="checkbox" name="compare" value="1" <?php echo $compareEnabled ? 'checked' : ''; ?> onchange="this.form.submit()">
                            เปรียบเทียบช่วงก่อน
                        </label>
                    </div>
                </form>

                <!-- Summary Cards -->
                <?php if ($compareEnabled && $cmpSummaryTotals): ?>
                    <div style="font-size:.8rem;color:var(--text-muted);padding:.25rem .25rem 0;">
                        <i class="fas fa-arrows-left-right"></i>
                        เปรียบเทียบกับช่วง <?php echo htmlspecialchars($cmpFrom); ?> – <?php echo htmlspecialchars($cmpTo); ?>
                    </div>
                <?php endif; ?>
                <section class="bs-summary-grid">
                    <div class="bs-summary-card">
                        <span>ศูนย์วิเคราะห์</span>
                        <strong class="text-primary"><?php echo htmlspecialchars($selectedCenter['center_code'] ?? '-'); ?></strong>
                    </div>
                    <div class="bs-summary-card">
                        <span>ยอดในระบบ</span>
                        <strong><?php echo baht($summaryTotals['system']); ?></strong>
                        <?php if ($compareEnabled && $cmpSummaryTotals): ?>
                            <div class="cmp-row"><?php echo bsPctBadge(bsPctChange($summaryTotals['system'], $cmpSummaryTotals['system'])); ?> จาก <?php echo baht($cmpSummaryTotals['system']); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="bs-summary-card">
                        <span>เงินสดรับจริง</span>
                        <strong class="text-success"><?php echo baht($summaryTotals['cash_in_hand']); ?></strong>
                        <?php if ($compareEnabled && $cmpSummaryTotals): ?>
                            <div class="cmp-row"><?php echo bsPctBadge(bsPctChange($summaryTotals['cash_in_hand'], $cmpSummaryTotals['cash_in_hand'])); ?> จาก <?php echo baht($cmpSummaryTotals['cash_in_hand']); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="bs-summary-card">
                        <span>รับผ่านโอน/เครดิต</span>
                        <strong style="color:#0369a1;"><?php echo baht($summaryTotals['credit']); ?></strong>
                        <?php if ($compareEnabled && $cmpSummaryTotals): ?>
                            <div class="cmp-row"><?php echo bsPctBadge(bsPctChange($summaryTotals['credit'], $cmpSummaryTotals['credit'])); ?> จาก <?php echo baht($cmpSummaryTotals['credit']); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="bs-summary-card">
                        <span>รวมรับทั้งหมด</span>
                        <strong class="text-success"><?php echo baht($summaryTotals['total_received']); ?></strong>
                        <?php if ($compareEnabled && $cmpSummaryTotals): ?>
                            <div class="cmp-row"><?php echo bsPctBadge(bsPctChange($summaryTotals['total_received'], $cmpSummaryTotals['total_received'])); ?> จาก <?php echo baht($cmpSummaryTotals['total_received']); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="bs-summary-card">
                        <span>รวมรายจ่าย</span>
                        <strong class="text-danger"><?php echo baht($summaryTotals['expense']); ?></strong>
                        <?php if ($compareEnabled && $cmpSummaryTotals): ?>
                            <div class="cmp-row"><?php echo bsPctBadge(bsPctChange($summaryTotals['expense'], $cmpSummaryTotals['expense'])); ?> จาก <?php echo baht($cmpSummaryTotals['expense']); ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="bs-summary-card">
                        <span>เงินสดคงเหลือ</span>
                        <strong style="color:<?php echo $summaryTotals['cash_balance'] < 0 ? '#b91c1c' : '#0f766e'; ?>;"><?php echo baht($summaryTotals['cash_balance']); ?></strong>
                        <?php if ($compareEnabled && $cmpSummaryTotals): ?>
                            <div class="cmp-row"><?php echo bsPctBadge(bsPctChange($summaryTotals['cash_balance'], $cmpSummaryTotals['cash_balance'])); ?> จาก <?php echo baht($cmpSummaryTotals['cash_balance']); ?></div>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- Data Table [ปรับปรุงเป็นแบบสรุป] -->
                <section class="bs-report-panel">
                    <div class="bs-panel-header">
                        <div>
                            <h2>รายการสรุปตามชุดเอกสาร</h2>
                            <div class="text-muted text-xsmall">สรุปยอดรวมของแต่ละวัน/เลขที่เอกสาร</div>
                        </div>
                        <div class="text-end">
                            <span class="text-muted small">แสดง <?php echo number_format(count($summaries)); ?> ชุด</span>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="bs-lines-table">
                            <thead>
                                <tr>
                                    <th>วันที่ทำบัญชี</th>
                                    <th>เลขที่เอกสาร</th>
                                    <th class="text-center">จำนวนรายการ (รับ/จ่าย)</th>
                                    <th class="text-right amount-system">ยอดในระบบ</th>
                                    <th class="text-right amount-cash">เงินสดรับจริง</th>
                                    <th class="text-right amount-credit">รับผ่านโอน/เครดิต</th>
                                    <th class="text-right amount-income">รวมรับทั้งหมด</th>
                                    <th class="text-right amount-expense">รวมรายจ่าย</th>
                                    <th class="text-right amount-balance">เงินสดคงเหลือ</th>
                                    <th class="text-center">สถานะ</th>
                                    <th class="text-center">Post G/L</th>
                                    <th class="text-center">จัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($summaries)): ?>
                                    <tr><td colspan="12"><div class="bs-empty">ไม่พบข้อมูลสรุปในช่วงเวลาที่กำหนด</div></td></tr>
                                <?php else: ?>
                                    <?php foreach ($summaries as $row): ?>
                                        <?php $cashBalance = (float) $row['sum_cash_in_hand'] - (float) $row['sum_expense']; ?>
                                        <tr>
                                            <td class="text-nowrap">
                                                <strong><?php echo date('d/m/Y', strtotime($row['record_date'])); ?></strong>
                                            </td>
                                            <td>
                                                <code class="fw-bold" style="font-size: 0.9rem;"><?php echo htmlspecialchars($row['record_no']); ?></code>
                                                <?php if($row['description']): ?>
                                                    <div class="text-muted text-xsmall italic"><?php echo htmlspecialchars($row['description']); ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <span class="text-success small"><?php echo $row['count_inc']; ?> รับ</span> / 
                                                <span class="text-danger small"><?php echo $row['count_pay']; ?> จ่าย</span>
                                            </td>
                                            <td class="text-right"><?php echo baht($row['sum_system']); ?></td>
                                            <td class="text-right text-success"><?php echo baht($row['sum_cash_in_hand']); ?></td>
                                            <td class="text-right" style="color:#0369a1;"><?php echo baht($row['sum_credit']); ?></td>
                                            <td class="text-right text-success fw-bold"><?php echo baht($row['sum_total_received']); ?></td>
                                            <td class="text-right text-danger"><?php echo baht($row['sum_expense']); ?></td>
                                            <td class="text-right">
                                                <strong style="color:<?php echo $cashBalance < 0 ? '#b91c1c' : '#0f766e'; ?>;">
                                                    <?php echo baht($cashBalance); ?>
                                                </strong>
                                            </td>
                                            <td class="text-center">
                                                <span class="status-badge <?php echo htmlspecialchars($row['status']); ?>">
                                                    <?php echo strtoupper($row['status']); ?>
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <?php if ((int)$row['is_posted']): ?>
                                                    <span style="display:inline-flex;align-items:center;gap:.25rem;padding:.12rem .45rem;border-radius:999px;font-size:.72rem;font-weight:700;background:#dbeafe;color:#1e40af;" title="โพสต์ G/L แล้ว"><i class="fas fa-check"></i> G/L</span>
                                                <?php elseif ($row['status'] === 'closed'): ?>
                                                    <span style="display:inline-flex;align-items:center;gap:.25rem;padding:.12rem .45rem;border-radius:999px;font-size:.72rem;font-weight:700;background:#fee2e2;color:#991b1b;" title="ปิดยอดแล้วแต่ยังไม่ได้ Post"><i class="fas fa-exclamation-triangle"></i> ไม่มี</span>
                                                <?php else: ?>
                                                    <span style="color:var(--text-muted);font-size:.75rem;">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <?php
                                                    $journalReturn = urlencode(bsCenterReportsUrl(['center_id' => $selectedCenterId]));
                                                    $journalViewUrl = BASE_URL . 'pages/accounting/journal.php?id=' . (int) $row['reconciliation_id'] . '&return=' . $journalReturn;
                                                    $journalEditUrl = BASE_URL . 'pages/accounting/journal.php?id=' . (int) $row['reconciliation_id'] . '&edit=1&return=' . $journalReturn;
                                                ?>
                                                <div class="action-group">
                                                    <a href="<?php echo htmlspecialchars($journalViewUrl); ?>" class="btn-attachment" title="ดูข้อมูล">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <a href="<?php echo htmlspecialchars($journalEditUrl); ?>" class="btn-attachment" title="แก้ไข">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    <form method="POST" action="<?php echo BASE_URL; ?>pages/accounting/journal.php" class="inline-delete-form" onsubmit="return confirm('ต้องการลบ <?php echo htmlspecialchars($row['record_no'], ENT_QUOTES); ?> ใช่หรือไม่?\nการลบไม่สามารถย้อนกลับได้');">
                                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="reconciliation_id" value="<?php echo (int) $row['reconciliation_id']; ?>">
                                                        <input type="hidden" name="return_url" value="<?php echo htmlspecialchars(bsCenterReportsUrl(['center_id' => $selectedCenterId])); ?>">
                                                        <button type="submit" class="btn-attachment btn-danger" title="ลบ">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </section>
    </main>
    <?php include __DIR__ . '/../../includes/_footer.php'; ?>
</body>
</html>