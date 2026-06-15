<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../services/AccountingHelpers.php';
require_once __DIR__ . '/../../includes/journal_posting.php'; // self-heal คอลัมน์ debit/credit
requireLogin();

function ensureProfitLossTables(PDO $pdo): void {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS chart_of_accounts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_code TEXT NOT NULL UNIQUE,
            account_name TEXT NOT NULL,
            category TEXT,
            type TEXT,
            account_group TEXT,
            status TEXT NOT NULL DEFAULT 'active',
            deleted_at DATETIME
        );"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS journal_reconciliation (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            record_date DATE NOT NULL,
            center_id INTEGER
        );"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS journal_reconciliation_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            reconciliation_id INTEGER NOT NULL,
            item_description TEXT,
            amount REAL NOT NULL DEFAULT 0,
            account_id INTEGER,
            FOREIGN KEY (reconciliation_id) REFERENCES journal_reconciliation(id) ON DELETE CASCADE,
            FOREIGN KEY (account_id) REFERENCES chart_of_accounts(id)
        );"
    );
}

function normalizeDate(string $value, string $fallback): string {
    $value = trim($value);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : $fallback;
}

function classifyAccount(array $account): ?string {
    $haystack = mb_strtolower(implode(' ', [
        (string) ($account['category'] ?? ''),
        (string) ($account['type'] ?? ''),
        (string) ($account['account_group'] ?? ''),
        (string) ($account['account_name'] ?? ''),
    ]));

    $code = (string) ($account['account_code'] ?? '');
    if ($code !== '') {
        if ($code[0] === '4') {
            return 'revenue';
        }
        if ($code[0] === '5') {
            return 'expense';
        }
    }

    $revenueKeys = ['รายได้', 'income', 'revenue', 'sales'];
    foreach ($revenueKeys as $key) {
        if (mb_strpos($haystack, $key) !== false) {
            return 'revenue';
        }
    }

    $expenseKeys = ['ค่าใช้จ่าย', 'expense', 'cost'];
    foreach ($expenseKeys as $key) {
        if (mb_strpos($haystack, $key) !== false) {
            return 'expense';
        }
    }

    return null;
}

function plPctChange(float $now, float $prev): ?float {
    return acctPctChange($now, $prev);
}
function plPctBadge(?float $pct): string {
    return acctPctBadge($pct, 'pl-pct');
}

$page_title = 'งบกำไรขาดทุน';
$pdo = getPDO();
ensureProfitLossTables($pdo);
jpEnsureItemsColumns($pdo); // กัน fatal: สร้างคอลัมน์ debit/credit/accounting_team_id ถ้ายังไม่มี

$defaultFrom = date('Y-m-01');
$defaultTo = date('Y-m-t');
$filterFrom = normalizeDate((string) ($_GET['from'] ?? ''), $defaultFrom);
$filterTo = normalizeDate((string) ($_GET['to'] ?? ''), $defaultTo);
$centerId = max(0, (int) ($_GET['center_id'] ?? 0));
$teamId   = max(0, (int) ($_GET['team_id'] ?? 0)); // แตกงบรายทีม (accounting_team_id)

if ($filterFrom > $filterTo) {
    [$filterFrom, $filterTo] = [$filterTo, $filterFrom];
}

$compareEnabled = !empty($_GET['compare']);
$cmpFrom = $cmpTo = '';
if ($compareEnabled) {
    $days = max(1, (int) round((strtotime($filterTo) - strtotime($filterFrom)) / 86400));
    $cmpTo = date('Y-m-d', strtotime($filterFrom . ' -1 day'));
    $cmpFrom = date('Y-m-d', strtotime($cmpTo . ' -' . $days . ' days'));
}

$centers = [];
try {
    $centers = $pdo->query('SELECT id, center_code, center_name FROM accounting_centers WHERE deleted_at IS NULL ORDER BY center_code ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $centers = [];
}

// ทีมบัญชี (สำหรับแตกงบรายทีม: เชน/อ๊อต/โบว์/พี่เอ/เจมส์)
$teams = [];
try {
    $teams = $pdo->query('SELECT id, team_no, name FROM accounting_teams ORDER BY team_no ASC')->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $teams = [];
}

$accounts = $pdo->query('SELECT id, account_code, account_name, category, type, account_group FROM chart_of_accounts WHERE deleted_at IS NULL AND status = "active" ORDER BY account_code ASC')->fetchAll(PDO::FETCH_ASSOC);

// ── ดึงยอด debit/credit ต่อบัญชีจากเส้น Post (เฉพาะใบปิดยอด) + กรองศูนย์/ทีม ──
// คืน [account_id => ['debit'=>x,'credit'=>y]] ; คำนวณ net ตามชนิดบัญชีในลูปด้านล่าง
$plBuildFilter = function (int $centerId, int $teamId): string {
    $c = '';
    if ($centerId > 0) $c .= ' AND i.center_id = :center_id';
    if ($teamId   > 0) $c .= ' AND i.accounting_team_id = :team_id';
    return $c;
};
$plFetchTotals = function (PDO $pdo, string $from, string $to, int $centerId, int $teamId) use ($plBuildFilter): array {
    $sql = "SELECT i.account_id,
                   SUM(i.debit)  AS sum_debit,
                   SUM(i.credit) AS sum_credit
            FROM journal_reconciliation_items i
            INNER JOIN journal_reconciliation r ON r.id = i.reconciliation_id
            WHERE r.record_date BETWEEN :from AND :to
              AND r.status = 'closed'" . $plBuildFilter($centerId, $teamId) . "
            GROUP BY i.account_id";
    $params = [':from' => $from, ':to' => $to];
    if ($centerId > 0) $params[':center_id'] = $centerId;
    if ($teamId   > 0) $params[':team_id']   = $teamId;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $aid = (int) ($row['account_id'] ?? 0);
        if ($aid <= 0) continue;
        $out[$aid] = ['debit' => (float) $row['sum_debit'], 'credit' => (float) $row['sum_credit']];
    }
    return $out;
};

$totalsByAccount = $plFetchTotals($pdo, $filterFrom, $filterTo, $centerId, $teamId);

$cmpTotalsByAccount = [];
if ($compareEnabled && $cmpFrom !== '') {
    $cmpTotalsByAccount = $plFetchTotals($pdo, $cmpFrom, $cmpTo, $centerId, $teamId);
}

// net ต่อบัญชีตามชนิด: รายได้ = เครดิต−เดบิต ; ค่าใช้จ่าย = เดบิต−เครดิต
$plNet = function (array $dc, string $kind): float {
    $d = $dc['debit'] ?? 0.0; $c = $dc['credit'] ?? 0.0;
    return $kind === 'revenue' ? ($c - $d) : ($d - $c);
};

$revenueRows = [];
$expenseRows = [];
$revenueTotal = 0.0;
$expenseTotal = 0.0;
$cmpRevenueTotal = 0.0;
$cmpExpenseTotal = 0.0;

foreach ($accounts as $account) {
    $kind = classifyAccount($account);
    if ($kind === null) {
        continue;
    }

    $accountId = (int) $account['id'];
    $amount = isset($totalsByAccount[$accountId]) ? $plNet($totalsByAccount[$accountId], $kind) : 0.0;
    $cmpAmount = $compareEnabled
        ? (isset($cmpTotalsByAccount[$accountId]) ? $plNet($cmpTotalsByAccount[$accountId], $kind) : 0.0)
        : null;
    $entry = [
        'code' => (string) $account['account_code'],
        'name' => (string) $account['account_name'],
        'amount' => $amount,
        'cmp_amount' => $cmpAmount,
    ];

    if ($kind === 'revenue') {
        $revenueRows[] = $entry;
        $revenueTotal += $amount;
        $cmpRevenueTotal += $cmpAmount ?? 0;
    } else {
        $expenseRows[] = $entry;
        $expenseTotal += $amount;
        $cmpExpenseTotal += $cmpAmount ?? 0;
    }
}

$netProfit = $revenueTotal - $expenseTotal;
$cmpNetProfit = $cmpRevenueTotal - $cmpExpenseTotal;
$selectedCenterLabel = 'ทุกศูนย์รายงาน';
foreach ($centers as $center) {
    if ((int) $center['id'] === $centerId) {
        $selectedCenterLabel = trim(($center['center_code'] ?? '') . ' - ' . ($center['center_name'] ?? ''));
        break;
    }
}

$selectedTeamLabel = 'ทุกทีม';
foreach ($teams as $team) {
    if ((int) $team['id'] === $teamId) {
        $selectedTeamLabel = 'ทีม ' . ($team['team_no'] ?? '') . ' - ' . ($team['name'] ?? '');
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
        .pl-page { display: grid; gap: 1rem; }
        .pl-card {
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md);
            background: var(--bg-card);
            box-shadow: var(--box-shadow);
            padding: 1rem;
        }
        .pl-hero {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .8rem;
            flex-wrap: wrap;
            background: linear-gradient(135deg, rgba(25,118,210,.10), rgba(76,175,80,.08)), var(--bg-card);
        }
        .pl-hero h1 { margin: 0; display: flex; align-items: center; gap: .55rem; }
        .pl-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: .75rem; align-items: end; }
        .pl-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: .75rem; }
        .pl-kpi { border: 1px solid var(--border-color); border-radius: var(--border-radius-md); padding: .9rem; background: var(--bg-card); }
        .pl-kpi-label { color: var(--text-muted); font-size: .85rem; }
        .pl-kpi-value { font-size: 1.2rem; font-weight: 700; }
        .pl-kpi-value.negative { color: var(--danger-color); }
        .pl-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .pl-table th, .pl-table td { white-space: nowrap; }
        .pl-total-row td { font-weight: 700; border-top: 2px solid var(--border-color); }
        .pl-pct { font-size: .75rem; padding: .1rem .4rem; border-radius: 4px; font-weight: 600; display: inline-block; }
        .pl-pct.up { background: #dcfce7; color: #166534; }
        .pl-pct.down { background: #fee2e2; color: #991b1b; }
        .pl-pct.neutral { background: #f1f5f9; color: #64748b; }
        .pl-cmp-label { font-size: .75rem; color: var(--text-muted); padding: .25rem 0; }
        @media (max-width: 991.98px) { .pl-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<main class="main-container main-container-fluid">
    <section class="pl-page">
        <div class="pl-card pl-hero">
            <div>
                <h1><i class="fas fa-chart-line"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <p class="text-muted" style="margin:.25rem 0 0;">รายงานอิงจากผังบัญชี (กลุ่มรายได้/ค่าใช้จ่าย) และรายการบันทึกบัญชี</p>
            </div>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;" class="no-print">
                <button type="button" class="btn btn-primary" onclick="window.print()"><i class="fas fa-print"></i> พิมพ์</button>
                <button type="button" class="btn btn-success" onclick="reportExportCsv('.pl-table','งบกำไรขาดทุน')"><i class="fas fa-file-csv"></i> Export CSV</button>
                <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>pages/accounting.php"><i class="fas fa-arrow-left"></i> กลับหน้าบัญชี</a>
            </div>
        </div>

        <div class="pl-card no-print">
            <div class="report-daterange" style="margin-bottom:.75rem;">
                <button type="button" class="btn btn-light" onclick="reportDateRange('thisMonth')"><i class="far fa-calendar"></i> เดือนนี้</button>
                <button type="button" class="btn btn-light" onclick="reportDateRange('lastMonth')">เดือนก่อน</button>
                <button type="button" class="btn btn-light" onclick="reportDateRange('thisYear')">ปีนี้</button>
            </div>
            <form method="GET" class="pl-form">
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
                        <?php foreach ($centers as $center): ?>
                            <option value="<?php echo (int) $center['id']; ?>" <?php echo (int) $center['id'] === $centerId ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(trim(($center['center_code'] ?? '') . ' - ' . ($center['center_name'] ?? ''))); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if (!empty($teams)): ?>
                <div>
                    <label class="form-label" for="team_id">ทีม (แตกรายทีม)</label>
                    <select class="form-select" id="team_id" name="team_id">
                        <option value="0">ทุกทีม (ภาพรวม)</option>
                        <?php foreach ($teams as $team): ?>
                            <option value="<?php echo (int) $team['id']; ?>" <?php echo (int) $team['id'] === $teamId ? 'selected' : ''; ?>>
                                ทีม <?php echo htmlspecialchars(($team['team_no'] ?? '') . ' - ' . ($team['name'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div style="display:flex;flex-direction:column;gap:.4rem;justify-content:flex-end;">
                    <button class="btn btn-primary" type="submit"><i class="fas fa-filter"></i> แสดงรายงาน</button>
                    <label style="display:flex;align-items:center;gap:.4rem;margin:0;cursor:pointer;font-size:.9rem;">
                        <input type="checkbox" name="compare" value="1" <?php echo $compareEnabled ? 'checked' : ''; ?> onchange="this.form.submit()">
                        เปรียบเทียบช่วงก่อน
                    </label>
                </div>
            </form>
        </div>

        <div class="pl-kpis">
            <div class="pl-kpi">
                <div class="pl-kpi-label">ช่วงรายงาน</div>
                <div class="pl-kpi-value"><?php echo htmlspecialchars($filterFrom); ?> ถึง <?php echo htmlspecialchars($filterTo); ?></div>
            </div>
            <div class="pl-kpi">
                <div class="pl-kpi-label">ศูนย์รายงาน</div>
                <div class="pl-kpi-value"><?php echo htmlspecialchars($selectedCenterLabel); ?></div>
                <?php if ($teamId > 0): ?>
                    <div style="margin-top:.3rem;font-size:.82rem;color:var(--text-muted);"><i class="fas fa-users"></i> <?php echo htmlspecialchars($selectedTeamLabel); ?></div>
                <?php endif; ?>
            </div>
            <div class="pl-kpi">
                <div class="pl-kpi-label">กำไรสุทธิ</div>
                <div class="pl-kpi-value <?php echo $netProfit < 0 ? 'negative' : ''; ?>"><?php echo number_format($netProfit, 2); ?> บาท</div>
                <?php if ($compareEnabled): ?>
                    <div style="margin-top:.3rem;font-size:.82rem;color:var(--text-muted);">
                        <?php echo plPctBadge(plPctChange($netProfit, $cmpNetProfit)); ?>
                        จากช่วง <?php echo htmlspecialchars($cmpFrom); ?> – <?php echo htmlspecialchars($cmpTo); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="pl-grid">
            <div class="pl-card">
                <h2 style="margin:0 0 .8rem;"><i class="fas fa-coins"></i> รายได้</h2>
                <div class="table-responsive">
                    <table class="table table-hover pl-table">
                        <thead>
                        <tr>
                            <th>รหัสบัญชี</th>
                            <th>ชื่อบัญชี</th>
                            <th class="text-end">ยอด (บาท)</th>
                            <?php if ($compareEnabled): ?>
                                <th class="text-end pl-cmp-label">ช่วงก่อน</th>
                                <th class="text-end pl-cmp-label">เปลี่ยน</th>
                            <?php endif; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php $revColspan = $compareEnabled ? 5 : 3; ?>
                        <?php if (empty($revenueRows)): ?>
                            <tr><td colspan="<?php echo $revColspan; ?>" class="text-center text-muted">ไม่พบบัญชีรายได้ในผังบัญชี</td></tr>
                        <?php else: ?>
                            <?php foreach ($revenueRows as $row): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['code']); ?></td>
                                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                                    <td class="text-end"><?php echo number_format($row['amount'], 2); ?></td>
                                    <?php if ($compareEnabled): ?>
                                        <td class="text-end text-muted"><?php echo number_format($row['cmp_amount'] ?? 0, 2); ?></td>
                                        <td class="text-end"><?php echo plPctBadge(plPctChange($row['amount'], $row['cmp_amount'] ?? 0)); ?></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="pl-total-row">
                                <td colspan="2">รวมรายได้</td>
                                <td class="text-end"><?php echo number_format($revenueTotal, 2); ?></td>
                                <?php if ($compareEnabled): ?>
                                    <td class="text-end text-muted"><?php echo number_format($cmpRevenueTotal, 2); ?></td>
                                    <td class="text-end"><?php echo plPctBadge(plPctChange($revenueTotal, $cmpRevenueTotal)); ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="pl-card">
                <h2 style="margin:0 0 .8rem;"><i class="fas fa-file-invoice-dollar"></i> ค่าใช้จ่าย</h2>
                <div class="table-responsive">
                    <table class="table table-hover pl-table">
                        <thead>
                        <tr>
                            <th>รหัสบัญชี</th>
                            <th>ชื่อบัญชี</th>
                            <th class="text-end">ยอด (บาท)</th>
                            <?php if ($compareEnabled): ?>
                                <th class="text-end pl-cmp-label">ช่วงก่อน</th>
                                <th class="text-end pl-cmp-label">เปลี่ยน</th>
                            <?php endif; ?>
                        </tr>
                        </thead>
                        <tbody>
                        <?php $expColspan = $compareEnabled ? 5 : 3; ?>
                        <?php if (empty($expenseRows)): ?>
                            <tr><td colspan="<?php echo $expColspan; ?>" class="text-center text-muted">ไม่พบบัญชีค่าใช้จ่ายในผังบัญชี</td></tr>
                        <?php else: ?>
                            <?php foreach ($expenseRows as $row): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['code']); ?></td>
                                    <td><?php echo htmlspecialchars($row['name']); ?></td>
                                    <td class="text-end"><?php echo number_format($row['amount'], 2); ?></td>
                                    <?php if ($compareEnabled): ?>
                                        <td class="text-end text-muted"><?php echo number_format($row['cmp_amount'] ?? 0, 2); ?></td>
                                        <td class="text-end"><?php echo plPctBadge(plPctChange($row['amount'], $row['cmp_amount'] ?? 0)); ?></td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="pl-total-row">
                                <td colspan="2">รวมค่าใช้จ่าย</td>
                                <td class="text-end"><?php echo number_format($expenseTotal, 2); ?></td>
                                <?php if ($compareEnabled): ?>
                                    <td class="text-end text-muted"><?php echo number_format($cmpExpenseTotal, 2); ?></td>
                                    <td class="text-end"><?php echo plPctBadge(plPctChange($expenseTotal, $cmpExpenseTotal)); ?></td>
                                <?php endif; ?>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
<?php include __DIR__ . '/../../includes/_report_tools.php'; ?>
</body>
</html>
