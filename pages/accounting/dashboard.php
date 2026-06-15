<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../services/AccountingHelpers.php';
requireLogin();

$page_title = 'Dashboard บัญชี';
$pdo = getPDO();
ensureActivityLog($pdo);

// ── ช่วงเวลา ──────────────────────────────────────────────────────────────
$thisMonthFrom = date('Y-m-01');
$thisMonthTo   = date('Y-m-t');
$lastMonthFrom = date('Y-m-01', strtotime('-1 month'));
$lastMonthTo   = date('Y-m-t',  strtotime('-1 month'));

// ── KPI เดือนนี้ ───────────────────────────────────────────────────────────
$kpiSql = "
    SELECT
        COALESCE(SUM(rr.total_received), 0) AS total_received,
        COALESCE(SUM(rp.total_paid),     0) AS total_paid
    FROM journal_reconciliation j
    LEFT JOIN (
        SELECT reconciliation_id, SUM(total_received) AS total_received
        FROM journal_reconciliation_received GROUP BY reconciliation_id
    ) rr ON rr.reconciliation_id = j.id
    LEFT JOIN (
        SELECT reconciliation_id, SUM(total_paid) AS total_paid
        FROM journal_reconciliation_payments GROUP BY reconciliation_id
    ) rp ON rp.reconciliation_id = j.id
    WHERE j.record_date BETWEEN :from AND :to
      AND j.status = 'closed'
";

$kpiThis = $pdo->prepare($kpiSql);
$kpiThis->execute([':from' => $thisMonthFrom, ':to' => $thisMonthTo]);
$kpiThisRow = $kpiThis->fetch(PDO::FETCH_ASSOC);

$kpiLast = $pdo->prepare($kpiSql);
$kpiLast->execute([':from' => $lastMonthFrom, ':to' => $lastMonthTo]);
$kpiLastRow = $kpiLast->fetch(PDO::FETCH_ASSOC);

$receivedThis  = (float) ($kpiThisRow['total_received'] ?? 0);
$paidThis      = (float) ($kpiThisRow['total_paid']     ?? 0);
$netThis       = $receivedThis - $paidThis;

$receivedLast  = (float) ($kpiLastRow['total_received'] ?? 0);
$paidLast      = (float) ($kpiLastRow['total_paid']     ?? 0);

function pctChange(float $now, float $prev): ?float {
    return acctPctChange($now, $prev);
}

$receivedChg = pctChange($receivedThis, $receivedLast);
$paidChg     = pctChange($paidThis,     $paidLast);

// ── Journal นับตาม status ─────────────────────────────────────────────────
$statusRows = $pdo->query(
    "SELECT status, COUNT(*) AS cnt FROM journal_reconciliation
     WHERE record_date BETWEEN '{$thisMonthFrom}' AND '{$thisMonthTo}'
     GROUP BY status"
)->fetchAll(PDO::FETCH_KEY_PAIR);

$countDraft     = (int) ($statusRows['draft']     ?? 0);
$countSubmitted = (int) ($statusRows['submitted'] ?? 0);
$countClosed    = (int) ($statusRows['closed']    ?? 0);

// ── Center summary cards ──────────────────────────────────────────────────
$centerCards = $pdo->query("
    SELECT
        c.id, c.center_code, c.center_name,
        COALESCE(SUM(rr.total_received), 0) AS total_received,
        COALESCE(SUM(rp.total_paid),     0) AS total_paid,
        COUNT(DISTINCT j.id) AS journal_count
    FROM accounting_centers c
    LEFT JOIN journal_reconciliation j
        ON j.center_id = c.id
        AND j.record_date BETWEEN '{$thisMonthFrom}' AND '{$thisMonthTo}'
        AND j.status = 'closed'
    LEFT JOIN (
        SELECT reconciliation_id, SUM(total_received) AS total_received
        FROM journal_reconciliation_received GROUP BY reconciliation_id
    ) rr ON rr.reconciliation_id = j.id
    LEFT JOIN (
        SELECT reconciliation_id, SUM(total_paid) AS total_paid
        FROM journal_reconciliation_payments GROUP BY reconciliation_id
    ) rp ON rp.reconciliation_id = j.id
    WHERE c.deleted_at IS NULL AND c.status = 'active'
    GROUP BY c.id
    ORDER BY total_received DESC
")->fetchAll(PDO::FETCH_ASSOC);

// ── กราฟ 12 เดือนย้อนหลัง ────────────────────────────────────────────────
$chartLabels   = [];
$chartReceived = [];
$chartPaid     = [];

for ($i = 11; $i >= 0; $i--) {
    $ts   = strtotime("-{$i} month");
    $from = date('Y-m-01', $ts);
    $to   = date('Y-m-t',  $ts);
    $lbl  = date('M y', $ts);

    $row = $pdo->prepare($kpiSql);
    $row->execute([':from' => $from, ':to' => $to]);
    $data = $row->fetch(PDO::FETCH_ASSOC);

    $chartLabels[]   = $lbl;
    $chartReceived[] = round((float) ($data['total_received'] ?? 0));
    $chartPaid[]     = round((float) ($data['total_paid']     ?? 0));
}

// ── Activity log ล่าสุด 15 รายการ ─────────────────────────────────────────
try {
    $recentActivity = $pdo->query(
        "SELECT action, entity, entity_id, description, user_name, created_at
         FROM activity_log ORDER BY id DESC LIMIT 15"
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $_) {
    $recentActivity = [];
}

// ── Helper ────────────────────────────────────────────────────────────────
function bahtFmt(float $v): string { return number_format($v, 2); }
function pctBadge(?float $pct): string {
    if ($pct === null) return '<span class="db-pct neutral">เดือนก่อน: ไม่มีข้อมูล</span>';
    return acctPctBadge($pct, 'db-pct', 'vs เดือนก่อน');
}
function actionIcon(string $action): string {
    return match($action) {
        'create' => '🟢',
        'update' => '🔵',
        'delete' => '🔴',
        'import' => '🟡',
        default  => '⚪',
    };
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
        .db-page  { display: grid; gap: 1rem; }

        /* ── Hero ── */
        .db-hero {
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: .75rem; padding: 1.25rem 1.5rem;
            background: linear-gradient(135deg, rgba(25,118,210,.10), rgba(76,175,80,.08)), var(--bg-card);
            border: 1px solid var(--border-color); border-radius: var(--border-radius-md);
            box-shadow: var(--box-shadow);
        }
        .db-hero h1 { margin: 0; display: flex; align-items: center; gap: .55rem; font-size: 1.4rem; }
        .db-hero-sub { color: var(--text-muted); font-size: .85rem; margin: .2rem 0 0; }

        /* ── KPI row ── */
        .db-kpi-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px,1fr)); gap: 1rem; }
        .db-kpi {
            padding: 1.1rem 1.25rem; border-radius: var(--border-radius-md);
            border: 1px solid var(--border-color); background: var(--bg-card);
            box-shadow: var(--box-shadow);
        }
        .db-kpi-label { font-size: .8rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: .04em; }
        .db-kpi-value { font-size: 1.55rem; font-weight: 700; margin: .25rem 0 .3rem; }
        .db-kpi-value.positive { color: #166534; }
        .db-kpi-value.negative { color: #991b1b; }
        .db-pct { font-size: .72rem; border-radius: 999px; padding: .1rem .5rem; font-weight: 600; }
        .db-pct.up      { background: #dcfce7; color: #166534; }
        .db-pct.down    { background: #fee2e2; color: #991b1b; }
        .db-pct.neutral { background: #f1f5f9; color: #64748b; }

        /* ── Status badges row ── */
        .db-status-row { display: flex; gap: .75rem; flex-wrap: wrap; }
        .db-status-chip {
            display: flex; align-items: center; gap: .5rem;
            padding: .6rem 1rem; border-radius: .75rem;
            border: 1px solid; font-size: .875rem; font-weight: 600;
        }
        .db-status-chip .chip-count { font-size: 1.3rem; font-weight: 700; }
        .chip-draft     { background:#eff6ff; color:#1d4ed8; border-color:#bfdbfe; }
        .chip-submitted { background:#fefce8; color:#92400e; border-color:#fde68a; }
        .chip-closed    { background:#f0fdf4; color:#166534; border-color:#bbf7d0; }

        /* ── Card generic ── */
        .db-card {
            background: var(--bg-card); border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md); box-shadow: var(--box-shadow); padding: 1rem 1.25rem;
        }
        .db-card-title { font-size: 1rem; font-weight: 600; margin: 0 0 .85rem; display: flex; align-items: center; gap: .4rem; }

        /* ── Center cards ── */
        .db-center-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px,1fr)); gap: .75rem; }
        .db-center-card {
            border: 1px solid var(--border-color); border-radius: var(--border-radius-md);
            padding: .85rem 1rem; background: var(--bg-card);
        }
        .db-center-name { font-weight: 600; font-size: .9rem; }
        .db-center-code { font-size: .75rem; color: var(--text-muted); }
        .db-center-nums { display: grid; grid-template-columns: 1fr 1fr; gap: .25rem .75rem; margin-top: .6rem; font-size: .8rem; }
        .db-center-nums .lbl { color: var(--text-muted); }
        .db-center-nums .val { font-weight: 600; text-align: right; }
        .db-center-net  { font-size: .85rem; font-weight: 700; margin-top: .5rem; padding-top: .5rem; border-top: 1px solid var(--border-color); text-align: right; }

        /* ── Chart ── */
        .db-chart-wrap { position: relative; height: 260px; }

        /* ── Activity feed ── */
        .db-activity { list-style: none; margin: 0; padding: 0; }
        .db-activity li {
            display: flex; gap: .65rem; align-items: flex-start;
            padding: .5rem 0; border-bottom: 1px solid var(--border-color); font-size: .82rem;
        }
        .db-activity li:last-child { border-bottom: none; }
        .db-activity .act-icon { font-size: 1rem; flex-shrink: 0; }
        .db-activity .act-desc { flex: 1; }
        .db-activity .act-meta { color: var(--text-muted); font-size: .75rem; }
        .db-activity .act-time { color: var(--text-muted); font-size: .72rem; white-space: nowrap; flex-shrink: 0; }

        /* ── 2-col layout ── */
        .db-cols { display: grid; grid-template-columns: 1fr 340px; gap: 1rem; }
        @media (max-width: 1024px) { .db-cols { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<main class="main-container main-container-fluid">
<div class="db-page">

    <!-- ── Hero ── -->
    <div class="db-hero">
        <div>
            <h1><i class="fas fa-gauge-high"></i> <?php echo htmlspecialchars($page_title); ?></h1>
            <p class="db-hero-sub">
                สรุปภาพรวมการเงิน &bull;
                เดือน <?php echo date('F Y'); ?> &bull;
                อัปเดต <?php echo date('d/m/Y H:i'); ?>
            </p>
        </div>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
            <a class="btn btn-info" href="<?php echo BASE_URL; ?>pages/accounting/cash_flow.php">
                <i class="fas fa-water"></i> กระแสเงินสด
            </a>
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>pages/accounting.php">
                <i class="fas fa-arrow-left"></i> กลับหน้าบัญชี
            </a>
        </div>
    </div>

    <!-- ── KPI ── -->
    <div class="db-kpi-row">
        <div class="db-kpi">
            <div class="db-kpi-label"><i class="fas fa-arrow-down-to-line"></i> รายรับเดือนนี้</div>
            <div class="db-kpi-value positive"><?php echo bahtFmt($receivedThis); ?> ฿</div>
            <?php echo pctBadge($receivedChg); ?>
        </div>
        <div class="db-kpi">
            <div class="db-kpi-label"><i class="fas fa-arrow-up-from-line"></i> รายจ่ายเดือนนี้</div>
            <div class="db-kpi-value <?php echo $paidThis > 0 ? 'negative' : ''; ?>"><?php echo bahtFmt($paidThis); ?> ฿</div>
            <?php echo pctBadge($paidChg); ?>
        </div>
        <div class="db-kpi">
            <div class="db-kpi-label"><i class="fas fa-scale-balanced"></i> เงินสดสุทธิ</div>
            <div class="db-kpi-value <?php echo $netThis < 0 ? 'negative' : 'positive'; ?>"><?php echo bahtFmt($netThis); ?> ฿</div>
            <span class="db-pct neutral">รายรับ − รายจ่าย</span>
        </div>
    </div>

    <!-- ── Status summary ── -->
    <div class="db-card">
        <p class="db-card-title"><i class="fas fa-tags"></i> สถานะบันทึกบัญชีเดือนนี้</p>
        <div class="db-status-row">
            <div class="db-status-chip chip-draft">
                <span>🔵 ร่าง</span>
                <span class="chip-count"><?php echo $countDraft; ?></span>
                <span>รายการ</span>
            </div>
            <div class="db-status-chip chip-submitted">
                <span>🟡 นำส่งแล้ว</span>
                <span class="chip-count"><?php echo $countSubmitted; ?></span>
                <span>รายการ</span>
            </div>
            <div class="db-status-chip chip-closed">
                <span>🟢 ปิดยอดแล้ว</span>
                <span class="chip-count"><?php echo $countClosed; ?></span>
                <span>รายการ</span>
            </div>
            <a href="<?php echo BASE_URL; ?>pages/accounting/journal.php" class="btn btn-sm btn-primary" style="margin-left:auto;align-self:center;">
                <i class="fas fa-plus"></i> บันทึกใหม่
            </a>
        </div>
    </div>

    <!-- ── Chart + Activity ── -->
    <div class="db-cols">

        <!-- กราฟ 12 เดือน -->
        <div class="db-card">
            <p class="db-card-title"><i class="fas fa-chart-bar"></i> รายรับ-รายจ่าย 12 เดือนย้อนหลัง</p>
            <div class="db-chart-wrap">
                <canvas id="monthlyChart"></canvas>
            </div>
        </div>

        <!-- Activity feed -->
        <div class="db-card">
            <p class="db-card-title"><i class="fas fa-clock-rotate-left"></i> ประวัติล่าสุด</p>
            <?php if (empty($recentActivity)): ?>
                <p style="color:var(--text-muted);font-size:.85rem;">ยังไม่มีประวัติการทำงาน</p>
            <?php else: ?>
                <ul class="db-activity">
                    <?php foreach ($recentActivity as $act): ?>
                        <li>
                            <span class="act-icon"><?php echo actionIcon($act['action']); ?></span>
                            <span class="act-desc">
                                <?php echo htmlspecialchars($act['description'] ?? '-'); ?>
                                <div class="act-meta"><?php echo htmlspecialchars($act['user_name'] ?? 'System'); ?></div>
                            </span>
                            <span class="act-time"><?php echo date('d/m H:i', strtotime($act['created_at'])); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <!-- ── Center cards ── -->
    <?php if (!empty($centerCards)): ?>
    <div class="db-card">
        <p class="db-card-title"><i class="fas fa-building-columns"></i> ยอดแต่ละศูนย์รายงาน — เดือนนี้</p>
        <div class="db-center-grid">
            <?php foreach ($centerCards as $cc):
                $net = (float)$cc['total_received'] - (float)$cc['total_paid'];
            ?>
            <div class="db-center-card">
                <div class="db-center-name"><?php echo htmlspecialchars($cc['center_name']); ?></div>
                <div class="db-center-code"><?php echo htmlspecialchars($cc['center_code']); ?> &bull; <?php echo (int)$cc['journal_count']; ?> รายการ</div>
                <div class="db-center-nums">
                    <span class="lbl">รายรับ</span>
                    <span class="val" style="color:#166534;"><?php echo bahtFmt((float)$cc['total_received']); ?></span>
                    <span class="lbl">รายจ่าย</span>
                    <span class="val" style="color:#991b1b;"><?php echo bahtFmt((float)$cc['total_paid']); ?></span>
                </div>
                <div class="db-center-net" style="color:<?php echo $net < 0 ? '#991b1b' : '#166534'; ?>;">
                    สุทธิ <?php echo bahtFmt($net); ?> ฿
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

</div><!-- .db-page -->
</main>

<?php include __DIR__ . '/../../includes/_footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function () {
    const labels   = <?php echo json_encode($chartLabels,   JSON_UNESCAPED_UNICODE); ?>;
    const received = <?php echo json_encode($chartReceived); ?>;
    const paid     = <?php echo json_encode($chartPaid);     ?>;

    new Chart(document.getElementById('monthlyChart'), {
        type: 'bar',
        data: {
            labels,
            datasets: [
                {
                    label: 'รายรับ',
                    data: received,
                    backgroundColor: 'rgba(22,101,52,.75)',
                    borderRadius: 4,
                    order: 2,
                },
                {
                    label: 'รายจ่าย',
                    data: paid,
                    backgroundColor: 'rgba(153,27,27,.65)',
                    borderRadius: 4,
                    order: 3,
                },
                {
                    label: 'สุทธิ',
                    data: received.map((r, i) => r - paid[i]),
                    type: 'line',
                    borderColor: '#2563eb',
                    backgroundColor: 'transparent',
                    tension: .35,
                    pointRadius: 3,
                    order: 1,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom', labels: { font: { family: 'Kanit' }, boxWidth: 12 } },
                tooltip: {
                    callbacks: {
                        label: ctx => ' ' + ctx.dataset.label + ': ' +
                            new Intl.NumberFormat('th-TH').format(ctx.parsed.y) + ' ฿',
                    },
                },
            },
            scales: {
                y: {
                    ticks: {
                        callback: v => new Intl.NumberFormat('th-TH', { notation: 'compact' }).format(v),
                        font: { family: 'Kanit', size: 11 },
                    },
                    grid: { color: 'rgba(0,0,0,.06)' },
                },
                x: { ticks: { font: { family: 'Kanit', size: 11 } } },
            },
        },
    });
})();
</script>
</body>
</html>
