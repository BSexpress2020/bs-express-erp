<?php
require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$page_title = 'งบกระแสเงินสด';
$pdo = getPDO();

// ── ช่วงเวลาหลัก ──────────────────────────────────────────────────────────
function normalizeDate(string $v, string $fallback): string {
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($v)) ? trim($v) : $fallback;
}

$defaultFrom = date('Y-m-01');
$defaultTo   = date('Y-m-t');

$filterFrom  = normalizeDate($_GET['from']  ?? '', $defaultFrom);
$filterTo    = normalizeDate($_GET['to']    ?? '', $defaultTo);
$centerId    = max(0, (int) ($_GET['center_id'] ?? 0));
$doCompare   = isset($_GET['compare']) && $_GET['compare'] === '1';

// ช่วงเปรียบเทียบอัตโนมัติ: เลื่อนย้อนไปหนึ่งช่วงเท่ากัน
$days        = (int) ((strtotime($filterTo) - strtotime($filterFrom)) / 86400);
$cmpTo       = date('Y-m-d', strtotime($filterFrom) - 86400);
$cmpFrom     = date('Y-m-d', strtotime($cmpTo) - $days * 86400);

// ── ดึงศูนย์ทั้งหมด ────────────────────────────────────────────────────────
$centers = $pdo->query(
    'SELECT id, center_code, center_name FROM accounting_centers
     WHERE deleted_at IS NULL AND status = "active" ORDER BY center_code'
)->fetchAll(PDO::FETCH_ASSOC);

// ── SQL สรุปกระแสเงินสด ───────────────────────────────────────────────────
function fetchCashFlow(PDO $pdo, string $from, string $to, int $centerId): array {
    $centerClause = $centerId > 0 ? ' AND j.center_id = :center_id' : '';
    $p = [':from' => $from, ':to' => $to];
    if ($centerId > 0) $p[':center_id'] = $centerId;

    // รายรับรวม
    $rr = $pdo->prepare("
        SELECT COALESCE(SUM(rr.total_received),0) AS total,
               COALESCE(SUM(rr.cash_amount),0)    AS cash,
               COALESCE(SUM(rr.other_amount),0)   AS other,
               COALESCE(SUM(rr.cod_amount),0)      AS cod,
               COALESCE(SUM(rr.promo_amount),0)    AS promo,
               COALESCE(SUM(rr.credit_amount),0)   AS credit,
               COALESCE(SUM(rr.transfer_2020),0)   AS transfer
        FROM journal_reconciliation_received rr
        JOIN journal_reconciliation j ON j.id = rr.reconciliation_id
        WHERE j.status = 'closed' AND j.record_date BETWEEN :from AND :to {$centerClause}
    ");
    $rr->execute($p);
    $inflowTotals = $rr->fetch(PDO::FETCH_ASSOC);

    // รายรับแยกตาม account_category
    $rc = $pdo->prepare("
        SELECT COALESCE(NULLIF(TRIM(rr.account_category),''), '(ไม่ระบุหมวด)') AS category,
               SUM(rr.total_received) AS amount
        FROM journal_reconciliation_received rr
        JOIN journal_reconciliation j ON j.id = rr.reconciliation_id
        WHERE j.status = 'closed' AND j.record_date BETWEEN :from AND :to {$centerClause}
        GROUP BY category ORDER BY amount DESC
    ");
    $rc->execute($p);
    $inflowByCategory = $rc->fetchAll(PDO::FETCH_ASSOC);

    // รายจ่ายรวม
    $pr = $pdo->prepare("
        SELECT COALESCE(SUM(rp.total_paid),0)        AS total,
               COALESCE(SUM(rp.withholding_tax),0)   AS wht
        FROM journal_reconciliation_payments rp
        JOIN journal_reconciliation j ON j.id = rp.reconciliation_id
        WHERE j.status = 'closed' AND j.record_date BETWEEN :from AND :to {$centerClause}
    ");
    $pr->execute($p);
    $outflowTotals = $pr->fetch(PDO::FETCH_ASSOC);

    // รายจ่ายแยกตาม payment_type
    $pc = $pdo->prepare("
        SELECT COALESCE(NULLIF(TRIM(rp.payment_type),''), '(ไม่ระบุประเภท)') AS ptype,
               SUM(rp.total_paid) AS amount
        FROM journal_reconciliation_payments rp
        JOIN journal_reconciliation j ON j.id = rp.reconciliation_id
        WHERE j.status = 'closed' AND j.record_date BETWEEN :from AND :to {$centerClause}
        GROUP BY ptype ORDER BY amount DESC
    ");
    $pc->execute($p);
    $outflowByType = $pc->fetchAll(PDO::FETCH_ASSOC);

    $inflow  = (float) ($inflowTotals['total']  ?? 0);
    $outflow = (float) ($outflowTotals['total'] ?? 0);

    return [
        'inflow'           => $inflow,
        'outflow'          => $outflow,
        'net'              => $inflow - $outflow,
        'inflowTotals'     => $inflowTotals,
        'inflowByCategory' => $inflowByCategory,
        'outflowTotals'    => $outflowTotals,
        'outflowByType'    => $outflowByType,
    ];
}

$main = fetchCashFlow($pdo, $filterFrom, $filterTo, $centerId);
$cmp  = $doCompare ? fetchCashFlow($pdo, $cmpFrom, $cmpTo, $centerId) : null;

// ── Helpers ───────────────────────────────────────────────────────────────
function bf(float $v): string { return number_format($v, 2); }

function diffBadge(float $now, float $prev): string {
    if ($prev == 0) return '<span class="cf-badge neutral">—</span>';
    $pct  = round(($now - $prev) / $prev * 100, 1);
    $cls  = $pct >= 0 ? 'up' : 'down';
    $sign = $pct >= 0 ? '▲' : '▼';
    return "<span class=\"cf-badge {$cls}\">{$sign} " . abs($pct) . "%</span>";
}

$selectedCenterLabel = 'ทุกศูนย์รายงาน';
foreach ($centers as $c) {
    if ((int)$c['id'] === $centerId) {
        $selectedCenterLabel = $c['center_code'] . ' — ' . $c['center_name'];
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
        .cf-page  { display: grid; gap: 1rem; }

        .cf-hero {
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap; gap: .75rem; padding: 1.25rem 1.5rem;
            background: linear-gradient(135deg,rgba(25,118,210,.10),rgba(76,175,80,.08)),var(--bg-card);
            border: 1px solid var(--border-color); border-radius: var(--border-radius-md);
            box-shadow: var(--box-shadow);
        }
        .cf-hero h1 { margin:0; display:flex; align-items:center; gap:.5rem; }

        /* Filter bar */
        .cf-filter {
            display: flex; flex-wrap: wrap; gap: .75rem; align-items: flex-end;
            padding: 1rem 1.25rem;
            background: var(--bg-card); border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md); box-shadow: var(--box-shadow);
        }
        .cf-filter .fld { display:flex; flex-direction:column; gap:.25rem; }
        .cf-filter label { font-size:.78rem; color:var(--text-muted); }

        /* 3-box summary (Wave-style) */
        .cf-summary {
            display: grid;
            grid-template-columns: 1fr auto 1fr auto 1fr;
            align-items: center; gap: 0;
            background: var(--bg-card); border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md); box-shadow: var(--box-shadow);
            overflow: hidden;
        }
        .cf-box { padding: 1.5rem 1.75rem; text-align: center; }
        .cf-box-label { font-size:.8rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:.04em; margin-bottom:.4rem; }
        .cf-box-value { font-size:1.75rem; font-weight:700; }
        .cf-box-value.inflow  { color: #166534; }
        .cf-box-value.outflow { color: #991b1b; }
        .cf-box-value.net-pos { color: #1d4ed8; }
        .cf-box-value.net-neg { color: #991b1b; }
        .cf-sep { font-size:2.5rem; color:var(--text-muted); opacity:.35; padding:0 .25rem; user-select:none; }
        .cf-badge { font-size:.7rem; border-radius:999px; padding:.1rem .5rem; font-weight:600; display:inline-block; margin-top:.3rem; }
        .cf-badge.up      { background:#dcfce7; color:#166534; }
        .cf-badge.down    { background:#fee2e2; color:#991b1b; }
        .cf-badge.neutral { background:#f1f5f9; color:#64748b; }

        /* Detail grid */
        .cf-detail { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        @media(max-width:768px) { .cf-detail { grid-template-columns: 1fr; } .cf-summary { grid-template-columns: 1fr; } .cf-sep { display:none; } }

        .cf-card {
            background:var(--bg-card); border:1px solid var(--border-color);
            border-radius:var(--border-radius-md); box-shadow:var(--box-shadow);
            overflow:hidden;
        }
        .cf-card-head {
            display:flex; align-items:center; gap:.5rem;
            padding:.75rem 1.1rem; font-weight:600; font-size:.95rem;
            border-bottom:1px solid var(--border-color);
        }
        .cf-card-head.inflow-head  { background:#f0fdf4; color:#166534; }
        .cf-card-head.outflow-head { background:#fff1f2; color:#991b1b; }

        /* breakdown sub-table */
        .cf-sub { padding:.1rem 0; }
        .cf-sub-row {
            display:grid; gap:.5rem;
            padding:.5rem 1.1rem; font-size:.83rem;
            border-bottom:1px solid var(--border-color);
        }
        .cf-sub-row:last-child { border-bottom:none; }
        .cf-sub-row.has-cmp { grid-template-columns: 1fr 90px 90px 70px; }
        .cf-sub-row.no-cmp  { grid-template-columns: 1fr 100px; }
        .cf-sub-row.header  { background:var(--bg-card); font-size:.75rem; color:var(--text-muted); font-weight:600; }
        .cf-sub-row .label  { }
        .cf-sub-row .amt    { text-align:right; font-weight:600; }
        .cf-sub-row .amt-cmp{ text-align:right; color:var(--text-muted); }
        .cf-sub-total {
            display:grid; gap:.5rem; padding:.65rem 1.1rem;
            font-weight:700; border-top:2px solid var(--border-color);
            background:var(--bg-card); font-size:.9rem;
        }
        .cf-sub-total.has-cmp { grid-template-columns: 1fr 90px 90px 70px; }
        .cf-sub-total.no-cmp  { grid-template-columns: 1fr 100px; }

        /* breakdown detail chips */
        .cf-inflow-chips {
            display:flex; flex-wrap:wrap; gap:.4rem; padding:.75rem 1.1rem;
            border-bottom:1px solid var(--border-color); background:#f8fffe;
        }
        .cf-chip { font-size:.73rem; border-radius:.4rem; padding:.15rem .6rem; border:1px solid; }
        .cf-chip.cash     { background:#dcfce7; border-color:#86efac; color:#166534; }
        .cf-chip.other    { background:#eff6ff; border-color:#bfdbfe; color:#1d4ed8; }
        .cf-chip.cod      { background:#fefce8; border-color:#fde68a; color:#92400e; }
        .cf-chip.promo    { background:#fdf4ff; border-color:#e9d5ff; color:#7e22ce; }
        .cf-chip.credit   { background:#fff7ed; border-color:#fed7aa; color:#c2410c; }
        .cf-chip.transfer { background:#f0f9ff; border-color:#bae6fd; color:#0369a1; }

        /* compare period label */
        .cf-cmp-label { font-size:.78rem; color:var(--text-muted); padding:.35rem 1.1rem; border-bottom:1px solid var(--border-color); background:#fafbfc; }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<main class="main-container main-container-fluid">
<div class="cf-page">

    <!-- Hero -->
    <div class="cf-hero">
        <div>
            <h1><i class="fas fa-water"></i> <?php echo htmlspecialchars($page_title); ?></h1>
            <p style="margin:.2rem 0 0;color:var(--text-muted);font-size:.85rem;">
                <?php echo htmlspecialchars($selectedCenterLabel); ?> &bull;
                <?php echo $filterFrom; ?> ถึง <?php echo $filterTo; ?>
            </p>
        </div>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;" class="no-print">
            <button type="button" class="btn btn-primary" onclick="window.print()">
                <i class="fas fa-print"></i> พิมพ์
            </button>
            <a href="<?php echo BASE_URL; ?>pages/accounting/dashboard.php" class="btn btn-secondary">
                <i class="fas fa-gauge-high"></i> Dashboard
            </a>
            <a href="<?php echo BASE_URL; ?>pages/accounting.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> กลับหน้าบัญชี
            </a>
        </div>
    </div>

    <!-- Filter -->
    <div class="report-daterange no-print" style="margin-bottom:.6rem;">
        <button type="button" class="btn btn-light" onclick="reportDateRange('thisMonth')"><i class="far fa-calendar"></i> เดือนนี้</button>
        <button type="button" class="btn btn-light" onclick="reportDateRange('lastMonth')">เดือนก่อน</button>
        <button type="button" class="btn btn-light" onclick="reportDateRange('thisYear')">ปีนี้</button>
    </div>
    <form method="GET" class="cf-filter no-print">
        <div class="fld">
            <label>วันที่เริ่มต้น</label>
            <input type="date" name="from" class="form-control" value="<?php echo htmlspecialchars($filterFrom); ?>">
        </div>
        <div class="fld">
            <label>วันที่สิ้นสุด</label>
            <input type="date" name="to" class="form-control" value="<?php echo htmlspecialchars($filterTo); ?>">
        </div>
        <div class="fld">
            <label>ศูนย์รายงาน</label>
            <select name="center_id" class="form-select">
                <option value="0">ทุกศูนย์รายงาน</option>
                <?php foreach ($centers as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>" <?php echo (int)$c['id'] === $centerId ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($c['center_code'] . ' — ' . $c['center_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="fld" style="justify-content:flex-end;">
            <label>&nbsp;</label>
            <label style="display:flex;align-items:center;gap:.4rem;cursor:pointer;height:38px;">
                <input type="checkbox" name="compare" value="1" <?php echo $doCompare ? 'checked' : ''; ?>>
                <span style="font-size:.85rem;">เปรียบเทียบช่วงก่อนหน้า</span>
            </label>
        </div>
        <div class="fld" style="justify-content:flex-end;">
            <label>&nbsp;</label>
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> แสดงรายงาน</button>
        </div>
        <?php if ($doCompare): ?>
            <div style="width:100%;font-size:.78rem;color:var(--text-muted);">
                ช่วงเปรียบเทียบ: <strong><?php echo $cmpFrom; ?></strong> ถึง <strong><?php echo $cmpTo; ?></strong>
            </div>
        <?php endif; ?>
    </form>

    <!-- Wave-style 3-box summary -->
    <div class="cf-summary">
        <div class="cf-box">
            <div class="cf-box-label"><i class="fas fa-arrow-down-to-line"></i> รายรับรวม (Inflow)</div>
            <div class="cf-box-value inflow"><?php echo bf($main['inflow']); ?> ฿</div>
            <?php if ($cmp): echo diffBadge($main['inflow'], $cmp['inflow']); endif; ?>
        </div>
        <div class="cf-sep">−</div>
        <div class="cf-box">
            <div class="cf-box-label"><i class="fas fa-arrow-up-from-line"></i> รายจ่ายรวม (Outflow)</div>
            <div class="cf-box-value outflow"><?php echo bf($main['outflow']); ?> ฿</div>
            <?php if ($cmp): echo diffBadge($main['outflow'], $cmp['outflow']); endif; ?>
        </div>
        <div class="cf-sep">=</div>
        <div class="cf-box" style="background:<?php echo $main['net'] >= 0 ? '#f0f9ff' : '#fff1f2'; ?>;">
            <div class="cf-box-label"><i class="fas fa-equals"></i> กระแสเงินสดสุทธิ (Net)</div>
            <div class="cf-box-value <?php echo $main['net'] >= 0 ? 'net-pos' : 'net-neg'; ?>">
                <?php echo bf($main['net']); ?> ฿
            </div>
            <?php if ($cmp): echo diffBadge($main['net'], $cmp['net']); endif; ?>
        </div>
    </div>

    <!-- Detail: Inflow & Outflow -->
    <div class="cf-detail">

        <!-- INFLOW -->
        <div class="cf-card">
            <div class="cf-card-head inflow-head">
                <i class="fas fa-arrow-down-to-line"></i> รายรับ (Inflow)
            </div>

            <!-- breakdown chips by payment method -->
            <div class="cf-inflow-chips">
                <?php
                $it = $main['inflowTotals'];
                $chips = [
                    ['เงินสด',   (float)($it['cash'] ?? 0),     'cash'],
                    ['อื่นๆ',    (float)($it['other'] ?? 0),    'other'],
                    ['COD',      (float)($it['cod'] ?? 0),       'cod'],
                    ['โปรโมชั่น',(float)($it['promo'] ?? 0),    'promo'],
                    ['เครดิต',   (float)($it['credit'] ?? 0),   'credit'],
                    ['โอน 2020', (float)($it['transfer'] ?? 0), 'transfer'],
                ];
                foreach ($chips as [$lbl, $amt, $cls]):
                    if ($amt <= 0) continue;
                ?>
                    <span class="cf-chip <?php echo $cls; ?>">
                        <?php echo $lbl; ?>: <?php echo bf($amt); ?>
                    </span>
                <?php endforeach; ?>
            </div>

            <?php if ($doCompare && $cmp): ?>
                <div class="cf-cmp-label">
                    เปรียบเทียบช่วง <?php echo $cmpFrom; ?> ถึง <?php echo $cmpTo; ?>
                </div>
            <?php endif; ?>

            <!-- by category -->
            <div class="cf-sub">
                <div class="cf-sub-row <?php echo $doCompare ? 'has-cmp' : 'no-cmp'; ?> header">
                    <span class="label">หมวดรายรับ</span>
                    <span class="amt">ช่วงนี้ (฿)</span>
                    <?php if ($doCompare): ?>
                        <span class="amt-cmp">ช่วงก่อน (฿)</span>
                        <span class="amt">% เปลี่ยน</span>
                    <?php endif; ?>
                </div>
                <?php
                $cmpInflowMap = [];
                if ($cmp) {
                    foreach ($cmp['inflowByCategory'] as $r) {
                        $cmpInflowMap[$r['category']] = (float)$r['amount'];
                    }
                }
                foreach ($main['inflowByCategory'] as $row):
                    $prev = $cmpInflowMap[$row['category']] ?? 0;
                ?>
                <div class="cf-sub-row <?php echo $doCompare ? 'has-cmp' : 'no-cmp'; ?>">
                    <span class="label"><?php echo htmlspecialchars($row['category']); ?></span>
                    <span class="amt"><?php echo bf((float)$row['amount']); ?></span>
                    <?php if ($doCompare): ?>
                        <span class="amt-cmp"><?php echo $prev > 0 ? bf($prev) : '—'; ?></span>
                        <span class="amt"><?php echo $prev > 0 ? diffBadge((float)$row['amount'], $prev) : '<span class="cf-badge neutral">ใหม่</span>'; ?></span>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
                <?php if (empty($main['inflowByCategory'])): ?>
                    <div style="padding:.75rem 1.1rem;color:var(--text-muted);font-size:.83rem;">ไม่พบรายการรับในช่วงที่เลือก</div>
                <?php endif; ?>
                <div class="cf-sub-total <?php echo $doCompare ? 'has-cmp' : 'no-cmp'; ?>">
                    <span>รวมทั้งหมด</span>
                    <span style="text-align:right;color:#166534;"><?php echo bf($main['inflow']); ?></span>
                    <?php if ($doCompare && $cmp): ?>
                        <span style="text-align:right;color:var(--text-muted);"><?php echo bf($cmp['inflow']); ?></span>
                        <span style="text-align:right;"><?php echo diffBadge($main['inflow'], $cmp['inflow']); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- OUTFLOW -->
        <div class="cf-card">
            <div class="cf-card-head outflow-head">
                <i class="fas fa-arrow-up-from-line"></i> รายจ่าย (Outflow)
            </div>

            <!-- WHT chip -->
            <?php if ((float)($main['outflowTotals']['wht'] ?? 0) > 0): ?>
            <div class="cf-inflow-chips" style="background:#fff8f1;">
                <span class="cf-chip credit">
                    ภาษีหัก ณ ที่จ่ายรวม: <?php echo bf((float)$main['outflowTotals']['wht']); ?>
                </span>
            </div>
            <?php endif; ?>

            <?php if ($doCompare && $cmp): ?>
                <div class="cf-cmp-label">
                    เปรียบเทียบช่วง <?php echo $cmpFrom; ?> ถึง <?php echo $cmpTo; ?>
                </div>
            <?php endif; ?>

            <div class="cf-sub">
                <div class="cf-sub-row <?php echo $doCompare ? 'has-cmp' : 'no-cmp'; ?> header">
                    <span class="label">ประเภทรายจ่าย</span>
                    <span class="amt">ช่วงนี้ (฿)</span>
                    <?php if ($doCompare): ?>
                        <span class="amt-cmp">ช่วงก่อน (฿)</span>
                        <span class="amt">% เปลี่ยน</span>
                    <?php endif; ?>
                </div>
                <?php
                $cmpOutflowMap = [];
                if ($cmp) {
                    foreach ($cmp['outflowByType'] as $r) {
                        $cmpOutflowMap[$r['ptype']] = (float)$r['amount'];
                    }
                }
                foreach ($main['outflowByType'] as $row):
                    $prev = $cmpOutflowMap[$row['ptype']] ?? 0;
                ?>
                <div class="cf-sub-row <?php echo $doCompare ? 'has-cmp' : 'no-cmp'; ?>">
                    <span class="label"><?php echo htmlspecialchars($row['ptype']); ?></span>
                    <span class="amt"><?php echo bf((float)$row['amount']); ?></span>
                    <?php if ($doCompare): ?>
                        <span class="amt-cmp"><?php echo $prev > 0 ? bf($prev) : '—'; ?></span>
                        <span class="amt"><?php echo $prev > 0 ? diffBadge((float)$row['amount'], $prev) : '<span class="cf-badge neutral">ใหม่</span>'; ?></span>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
                <?php if (empty($main['outflowByType'])): ?>
                    <div style="padding:.75rem 1.1rem;color:var(--text-muted);font-size:.83rem;">ไม่พบรายการจ่ายในช่วงที่เลือก</div>
                <?php endif; ?>
                <div class="cf-sub-total <?php echo $doCompare ? 'has-cmp' : 'no-cmp'; ?>">
                    <span>รวมทั้งหมด</span>
                    <span style="text-align:right;color:#991b1b;"><?php echo bf($main['outflow']); ?></span>
                    <?php if ($doCompare && $cmp): ?>
                        <span style="text-align:right;color:var(--text-muted);"><?php echo bf($cmp['outflow']); ?></span>
                        <span style="text-align:right;"><?php echo diffBadge($main['outflow'], $cmp['outflow']); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div><!-- .cf-detail -->

    <!-- Net summary bar -->
    <div style="background:<?php echo $main['net'] >= 0 ? '#f0fdf4' : '#fff1f2'; ?>;
                border:1px solid <?php echo $main['net'] >= 0 ? '#bbf7d0' : '#fecaca'; ?>;
                border-radius:var(--border-radius-md);
                padding:1rem 1.5rem;
                display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.5rem;">
        <div style="font-size:1rem;font-weight:600;color:<?php echo $main['net'] >= 0 ? '#166534' : '#991b1b'; ?>;">
            <i class="fas fa-<?php echo $main['net'] >= 0 ? 'circle-check' : 'triangle-exclamation'; ?>"></i>
            กระแสเงินสดสุทธิ (<?php echo $filterFrom; ?> ถึง <?php echo $filterTo; ?>)
        </div>
        <div style="font-size:1.6rem;font-weight:700;color:<?php echo $main['net'] >= 0 ? '#166534' : '#991b1b'; ?>;">
            <?php echo ($main['net'] >= 0 ? '+' : '') . bf($main['net']); ?> ฿
            <?php if ($cmp): echo ' ' . diffBadge($main['net'], $cmp['net']); endif; ?>
        </div>
    </div>

</div><!-- .cf-page -->
</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
<?php include __DIR__ . '/../../includes/_report_tools.php'; ?>
</body>
</html>
