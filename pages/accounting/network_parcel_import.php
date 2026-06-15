<?php
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../includes/functions.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

requireLogin();

$PARCEL_TYPES = ['Callin', 'DropPoint', 'Online', 'งานเข้ารับ', 'SD'];
$TYPE_OTHER   = 'อื่นๆ';
$TYPE_COLORS  = [
    'Callin'    => '#3b82f6',
    'DropPoint' => '#10b981',
    'Online'    => '#f59e0b',
    'งานเข้ารับ'=> '#8b5cf6',
    'SD'        => '#ef4444',
    'อื่นๆ'     => '#94a3b8',
];

function netParcelMoney($v): float {
    $s = str_replace([',', ' ', 'บาท'], ['', '', ''], trim((string) $v));
    return is_numeric($s) ? round((float) $s, 2) : 0.0;
}

function netParcelDetectType(string $val): string {
    $lower = mb_strtolower($val, 'UTF-8');
    $map = [
        'callin'     => 'Callin',
        'droppoint'  => 'DropPoint',
        'drop point' => 'DropPoint',
        'drop-point' => 'DropPoint',
        'online'     => 'Online',
        'เข้ารับ'    => 'งานเข้ารับ',
        'เขารับ'     => 'งานเข้ารับ',
    ];
    foreach ($map as $kw => $type) {
        if (mb_strpos($lower, $kw) !== false) {
            return $type;
        }
    }
    if (preg_match('/\bsd\b/i', $val)) {
        return 'SD';
    }
    return 'อื่นๆ';
}

function netParcelExtractBranch(string $val): string {
    if (preg_match('/([A-Z]{1,5}\d{2,})/iu', $val, $m)) {
        return strtoupper($m[1]);
    }
    $val = trim($val);
    return $val !== '' ? $val : '(ไม่ระบุ)';
}

function netParcelFmt(float $v): string {
    return number_format($v, 2);
}

$page_title = 'นำเข้าพัสดุเครือข่าย';
$pdo        = getPDO();
$csrfToken  = generateCsrfToken();
$error      = '';
$result     = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Session หมดอายุ กรุณาลองใหม่';
    } elseif (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'กรุณาเลือกไฟล์ Excel ก่อน';
    } else {
        $file = $_FILES['excel_file'];
        $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xls', 'xlsx'], true)) {
            $error = 'รองรับเฉพาะไฟล์ .xls และ .xlsx';
        } elseif (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > 20 * 1024 * 1024) {
            $error = 'ไฟล์มีขนาดไม่ถูกต้อง หรือใหญ่เกิน 20 MB';
        } else {
            try {

                $spreadsheet = IOFactory::load($file['tmp_name']);
                $sheet       = $spreadsheet->getActiveSheet();
                $maxRow      = $sheet->getHighestDataRow();
                $maxCol      = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString(
                    $sheet->getHighestDataColumn()
                );

                // Find header row
                $headerRow = 0;
                $headers   = [];
                for ($r = 1; $r <= min(20, $maxRow); $r++) {
                    $rowData = [];
                    for ($c = 1; $c <= min($maxCol, 60); $c++) {
                        $v = trim((string) $sheet->getCellByColumnAndRow($c, $r)->getCalculatedValue());
                        if ($v !== '') {
                            $rowData[$v] = $c;
                        }
                    }
                    if (count($rowData) >= 3) {
                        $headerRow = $r;
                        $headers   = $rowData;
                        break;
                    }
                }

                if ($headerRow === 0) {
                    throw new RuntimeException('ไม่พบแถวหัวตาราง กรุณาตรวจสอบรูปแบบไฟล์');
                }

                // Auto-detect amount column
                $amtCol     = null;
                $amtColName = '';
                foreach (['ยอดออเดอร์', 'ยอดใบคุม', 'ยอดส่ง', 'ยอดรวม', 'ราคา', 'Amount'] as $h) {
                    if (isset($headers[$h])) {
                        $amtCol     = $headers[$h];
                        $amtColName = $h;
                        break;
                    }
                }
                if ($amtCol === null && $maxCol >= 30) {
                    $amtCol     = 30;
                    $amtColName = 'คอลัมน์ AD (auto)';
                }

                $allTypes    = array_merge($PARCEL_TYPES, [$TYPE_OTHER]);
                $branches    = [];
                $typeTotals  = array_fill_keys($allTypes, ['count' => 0, 'amount' => 0.0]);
                $grandTotal  = ['count' => 0, 'amount' => 0.0];
                $sampleRows  = [];
                $skipped     = 0;
                $processed   = 0;

                for ($r = $headerRow + 1; $r <= $maxRow; $r++) {
                    $mVal = trim((string) $sheet->getCellByColumnAndRow(13, $r)->getCalculatedValue());
                    if ($mVal === '') {
                        $skipped++;
                        continue;
                    }

                    $branch = netParcelExtractBranch($mVal);
                    $type   = netParcelDetectType($mVal);
                    $amount = $amtCol ? netParcelMoney(
                        $sheet->getCellByColumnAndRow($amtCol, $r)->getCalculatedValue()
                    ) : 0.0;

                    if (!isset($branches[$branch])) {
                        $branches[$branch] = array_fill_keys($allTypes, ['count' => 0, 'amount' => 0.0]);
                    }

                    $branches[$branch][$type]['count']++;
                    $branches[$branch][$type]['amount'] = round(
                        $branches[$branch][$type]['amount'] + $amount, 2
                    );
                    $typeTotals[$type]['count']++;
                    $typeTotals[$type]['amount'] = round($typeTotals[$type]['amount'] + $amount, 2);
                    $grandTotal['count']++;
                    $grandTotal['amount'] = round($grandTotal['amount'] + $amount, 2);
                    $processed++;

                    if (count($sampleRows) < 30) {
                        $sampleRows[] = [
                            'row'    => $r,
                            'raw_m'  => $mVal,
                            'branch' => $branch,
                            'type'   => $type,
                            'amount' => $amount,
                        ];
                    }
                }

                ksort($branches);

                // Row totals per branch
                $branchTotals = [];
                foreach ($branches as $branch => $types) {
                    $rc = 0;
                    $ra = 0.0;
                    foreach ($types as $t) {
                        $rc += $t['count'];
                        $ra += $t['amount'];
                    }
                    $branchTotals[$branch] = ['count' => $rc, 'amount' => round($ra, 2)];
                }

                // Only show types with data (+ อื่นๆ if it has data)
                $activeTypes = [];
                foreach ($allTypes as $t) {
                    if ($typeTotals[$t]['count'] > 0) {
                        $activeTypes[] = $t;
                    }
                }
                if (empty($activeTypes)) {
                    $activeTypes = $PARCEL_TYPES;
                }

                $result = [
                    'file'        => $file['name'],
                    'total_rows'  => $maxRow - $headerRow,
                    'processed'   => $processed,
                    'skipped'     => $skipped,
                    'amt_col'     => $amtColName,
                    'branches'    => $branches,
                    'branch_tots' => $branchTotals,
                    'type_tots'   => $typeTotals,
                    'grand'       => $grandTotal,
                    'active_types'=> $activeTypes,
                    'all_types'   => $allTypes,
                    'sample'      => $sampleRows,
                ];

            } catch (Throwable $e) {
                error_log('network_parcel_import: ' . $e->getMessage());
                $error = $e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'อ่านไฟล์ไม่สำเร็จ กรุณาตรวจสอบรูปแบบไฟล์อีกครั้ง';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> — ระบบบัญชี</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        .np-page { padding: 1.25rem; }
        .np-head { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; border-bottom:1px solid #d9dee8; padding-bottom:1rem; margin-bottom:1.25rem; flex-wrap:wrap; }
        .np-head h1 { margin:0; font-size:1.75rem; font-weight:800; }

        .np-card { background:#fff; border:1px solid #d9dee8; border-radius:10px; box-shadow:0 2px 8px rgba(15,23,42,.06); margin-bottom:1.1rem; }
        .np-card-body { padding:1rem 1.15rem; }
        .np-card-head { padding:.8rem 1.15rem; border-bottom:1px solid #e5e7eb; font-weight:700; font-size:.97rem; display:flex; align-items:center; gap:.5rem; }

        .kpi-row { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:.75rem; }
        .kpi { background:#f8fafc; border:1px solid #e5e7eb; border-radius:8px; padding:.9rem 1rem; }
        .kpi .kpi-label { font-size:.8rem; color:#64748b; margin-bottom:.25rem; }
        .kpi .kpi-val { font-size:1.3rem; font-weight:800; line-height:1.2; }
        .kpi .kpi-sub { font-size:.8rem; color:#64748b; margin-top:.15rem; }

        /* ── Type tab bar ── */
        .type-tabs { display:flex; flex-wrap:wrap; gap:.45rem; margin-bottom:1rem; }
        .type-tab {
            display:flex; align-items:center; gap:.4rem;
            padding:.38rem .9rem; border-radius:999px; border:2px solid transparent;
            font-size:.88rem; font-weight:700; cursor:pointer;
            background:#f1f5f9; color:#475569;
            transition:all .15s;
        }
        .type-tab:hover { filter:brightness(.93); }
        .type-tab.active { color:#fff !important; border-color:transparent; }
        .type-tab .tab-count {
            background:rgba(255,255,255,.25); border-radius:999px;
            font-size:.75rem; font-weight:800; padding:.1rem .4rem;
            min-width:1.6em; text-align:center;
        }
        .type-tab:not(.active) .tab-count { background:rgba(0,0,0,.08); }

        /* ── Tab panels ── */
        .type-panel { display:none; }
        .type-panel.active { display:block; }

        /* ── Tables ── */
        .tw { overflow-x:auto; }
        table.cross-tab { border-collapse:collapse; min-width:700px; width:100%; font-size:.88rem; }
        .cross-tab th, .cross-tab td { padding:.5rem .75rem; border-bottom:1px solid #e5e7eb; white-space:nowrap; }
        .cross-tab thead th { background:#f1f5f9; font-weight:700; text-align:center; position:sticky; top:0; z-index:1; }
        .cross-tab th.col-branch { text-align:left; min-width:90px; }
        .cross-tab tbody tr:hover { background:#f8fafc; }
        .cross-tab tfoot td { background:#f1f5f9; font-weight:700; }
        .cross-tab .row-total-head { background:#1e293b; color:#fff; }
        .cross-tab tfoot .row-total { background:#1e293b; color:#fff; font-weight:800; }

        table.type-detail { border-collapse:collapse; width:100%; font-size:.88rem; }
        .type-detail th, .type-detail td { padding:.55rem .8rem; border-bottom:1px solid #e5e7eb; }
        .type-detail thead th { background:#f1f5f9; font-weight:700; }
        .type-detail tfoot td { background:#f1f5f9; font-weight:700; }
        .type-detail tbody tr:hover { background:#f8fafc; }
        .type-detail .rank { color:#94a3b8; font-size:.82rem; text-align:center; width:2rem; }
        .bar-wrap { background:#e5e7eb; border-radius:999px; height:7px; margin-top:3px; width:100%; min-width:60px; }
        .bar-fill  { height:7px; border-radius:999px; }

        .cell-inner { text-align:right; }
        .cell-count { font-size:.77rem; color:#94a3b8; font-weight:400; }
        .cell-amt   { font-weight:700; font-variant-numeric:tabular-nums; }
        .cell-zero  { color:#cbd5e1; font-size:.85rem; text-align:right; }
        .type-badge { display:inline-block; padding:.18rem .6rem; border-radius:999px; font-size:.78rem; font-weight:700; color:#fff; }

        table.sample-table { border-collapse:collapse; width:100%; min-width:600px; font-size:.85rem; }
        .sample-table th, .sample-table td { padding:.45rem .7rem; border-bottom:1px solid #e5e7eb; }
        .sample-table th { background:#f1f5f9; font-weight:700; }
        /* Import Stepper */
        .import-stepper { display:flex; align-items:center; background:#fff; border:1px solid #e5e7eb; border-radius:8px; padding:.85rem 1.5rem; box-shadow:0 1px 3px rgba(0,0,0,.05); margin-bottom:1rem; }
        .step-item { display:flex; flex-direction:column; align-items:center; gap:.3rem; flex:0 0 auto; }
        .step-circle { width:2rem; height:2rem; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:.9rem; background:#e2e8f0; color:#94a3b8; }
        .step-item.active .step-circle { background:#3b82f6; color:#fff; }
        .step-item.done   .step-circle { background:#22c55e; color:#fff; }
        .step-label { font-size:.75rem; font-weight:500; color:#94a3b8; white-space:nowrap; }
        .step-item.active .step-label { color:#3b82f6; font-weight:600; }
        .step-item.done   .step-label { color:#22c55e; }
        .step-line { flex:1; height:2px; background:#e2e8f0; min-width:2rem; margin:0 .5rem .9rem; }

        @media(max-width:700px){
            .np-head { flex-direction:column; }
            .kpi-row { grid-template-columns:repeat(2,1fr); }
            .type-tabs { gap:.3rem; }
            .type-tab { font-size:.8rem; padding:.3rem .65rem; }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<div class="main-content-pusher">
<main class="main-container main-container-fluid np-page">
    <?php
        $stepUpload  = $result === null ? 'active' : 'done';
        $stepPreview = $result !== null ? 'active' : '';
    ?>
    <div class="import-stepper">
        <div class="step-item <?php echo $stepUpload; ?>">
            <div class="step-circle"><?php echo $result !== null ? '<i class="fas fa-check"></i>' : '1'; ?></div>
            <div class="step-label">อัปโหลดไฟล์</div>
        </div>
        <div class="step-line"></div>
        <div class="step-item <?php echo $stepPreview; ?>">
            <div class="step-circle">2</div>
            <div class="step-label">ตรวจสอบพรีวิว</div>
        </div>
        <div class="step-line"></div>
        <div class="step-item">
            <div class="step-circle">3</div>
            <div class="step-label">นำเข้ารับ-จ่าย</div>
        </div>
    </div>

    <div class="np-head">
        <div>
            <div class="text-muted" style="font-size:.85rem;"><i class="fas fa-network-wired"></i> ระบบบัญชี › เครือข่าย</div>
            <h1><i class="fas fa-boxes-stacked" style="color:#3b82f6;"></i> <?php echo htmlspecialchars($page_title); ?></h1>
            <p class="text-muted" style="margin:0;">อัปโหลดไฟล์ Quickwin เพื่อสรุปยอดพัสดุ แยกสาขา × ประเภทงาน</p>
        </div>
        <div>
            <a href="<?php echo BASE_URL; ?>pages/accounting/journal.php" class="btn btn-outline-secondary btn-sm">
                <i class="fas fa-arrow-left"></i> รับ-จ่ายรายวัน
            </a>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger"><i class="fas fa-circle-exclamation me-1"></i><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <!-- Upload Form -->
    <div class="np-card">
        <div class="np-card-head"><i class="fas fa-file-arrow-up" style="color:#3b82f6;"></i> เลือกไฟล์ Quickwin</div>
        <div class="np-card-body">
            <form method="POST" enctype="multipart/form-data" class="row g-3 align-items-end">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                <div class="col-lg-8 col-md-7">
                    <label class="form-label">ไฟล์ Excel พัสดุเครือข่าย (.xls / .xlsx)</label>
                    <input type="file" name="excel_file" class="form-control"
                        accept=".xls,.xlsx,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        required>
                    <div class="form-text">ใช้คอลัมน์ M (สาขา DC) เพื่อจำแนกสาขาและประเภทงาน (Callin / DropPoint / Online / งานเข้ารับ / SD)</div>
                </div>
                <div class="col-lg-4 col-md-5 d-grid">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-chart-bar"></i> วิเคราะห์ไฟล์
                    </button>
                </div>
            </form>
        </div>
    </div>

<?php if ($result): ?>
<?php
    $branches    = $result['branches'];
    $branchTots  = $result['branch_tots'];
    $typeTots    = $result['type_tots'];
    $grand       = $result['grand'];
    $activeTypes = $result['active_types'];
    $allTypes    = $result['all_types'];
    $sample      = $result['sample'];
    // Max amount for bar chart scaling in per-type tabs
    $typeMaxAmt  = [];
    foreach ($activeTypes as $t) {
        $mx = 0.0;
        foreach ($branches as $branch => $types) {
            if (($types[$t]['amount'] ?? 0) > $mx) $mx = $types[$t]['amount'];
        }
        $typeMaxAmt[$t] = $mx ?: 1.0;
    }
?>

    <!-- ══ TYPE TAB BAR ══ -->
    <div class="np-card">
        <div class="np-card-body" style="padding:.85rem 1rem;">
            <div style="font-size:.8rem; color:#64748b; margin-bottom:.55rem;">
                <i class="fas fa-file-excel" style="color:#10b981;"></i>
                <strong><?php echo htmlspecialchars($result['file']); ?></strong>
                &nbsp;·&nbsp; <?php echo number_format($result['processed']); ?> แถว
                &nbsp;·&nbsp; <?php echo count($branches); ?> สาขา
                <?php if ($result['amt_col']): ?>
                &nbsp;·&nbsp; ยอดจากคอลัมน์ <strong><?php echo htmlspecialchars($result['amt_col']); ?></strong>
                <?php endif; ?>
            </div>
            <div class="type-tabs" id="typeTabs">
                <!-- ทั้งหมด tab -->
                <button class="type-tab active" data-panel="panel-all"
                    style="--tc:#1e293b;"
                    onclick="switchTab(this,'panel-all')">
                    <i class="fas fa-table-cells"></i>
                    ทั้งหมด
                    <span class="tab-count"><?php echo number_format($grand['count']); ?></span>
                </button>
                <?php foreach ($activeTypes as $t):
                    $tc = $TYPE_COLORS[$t] ?? '#94a3b8';
                ?>
                <button class="type-tab" data-panel="panel-<?php echo htmlspecialchars($t); ?>"
                    style="background:<?php echo htmlspecialchars($tc); ?>20; color:<?php echo htmlspecialchars($tc); ?>; border-color:<?php echo htmlspecialchars($tc); ?>40;"
                    data-color="<?php echo htmlspecialchars($tc); ?>"
                    onclick="switchTab(this,'panel-<?php echo htmlspecialchars($t); ?>')">
                    <?php echo htmlspecialchars($t); ?>
                    <span class="tab-count"><?php echo number_format($typeTots[$t]['count']); ?></span>
                </button>
                <?php endforeach; ?>
                <?php if ($result['skipped'] > 0): ?>
                <span style="font-size:.8rem; color:#f59e0b; align-self:center; margin-left:.3rem;">
                    <i class="fas fa-triangle-exclamation"></i> ข้ามแถว M ว่าง: <?php echo number_format($result['skipped']); ?> แถว
                </span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ══ PANEL: ทั้งหมด ══ -->
    <div class="type-panel active" id="panel-all">

        <!-- KPI row -->
        <div class="np-card">
            <div class="np-card-body">
                <div class="kpi-row">
                    <div class="kpi">
                        <div class="kpi-label">พัสดุทั้งหมด</div>
                        <div class="kpi-val"><?php echo number_format($grand['count']); ?></div>
                        <div class="kpi-sub"><?php echo number_format($grand['amount'], 2); ?> บาท</div>
                    </div>
                    <div class="kpi">
                        <div class="kpi-label">สาขา</div>
                        <div class="kpi-val"><?php echo number_format(count($branches)); ?></div>
                        <div class="kpi-sub">สาขาที่มีข้อมูล</div>
                    </div>
                    <?php foreach ($activeTypes as $t): ?>
                    <div class="kpi" style="border-left:4px solid <?php echo htmlspecialchars($TYPE_COLORS[$t] ?? '#94a3b8'); ?>;">
                        <div class="kpi-label"><?php echo htmlspecialchars($t); ?></div>
                        <div class="kpi-val" style="color:<?php echo htmlspecialchars($TYPE_COLORS[$t] ?? '#1e293b'); ?>;">
                            <?php echo number_format($typeTots[$t]['count']); ?>
                        </div>
                        <div class="kpi-sub"><?php echo number_format($typeTots[$t]['amount'], 2); ?> บาท</div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Cross-tab table -->
        <div class="np-card">
            <div class="np-card-head">
                <i class="fas fa-table-cells" style="color:#8b5cf6;"></i>
                ตารางรวม — สาขา × ประเภทงาน
            </div>
            <div class="np-card-body" style="padding:.75rem;">
                <div class="tw">
                    <table class="cross-tab">
                        <thead>
                            <tr>
                                <th class="col-branch">สาขา</th>
                                <?php foreach ($activeTypes as $t):
                                    $tc = $TYPE_COLORS[$t] ?? '#94a3b8'; ?>
                                <th style="color:<?php echo htmlspecialchars($tc); ?>; border-bottom:3px solid <?php echo htmlspecialchars($tc); ?>;">
                                    <?php echo htmlspecialchars($t); ?>
                                </th>
                                <?php endforeach; ?>
                                <th class="row-total-head">รวม</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($branches as $branch => $types):
                            $bt = $branchTots[$branch]; ?>
                            <tr>
                                <td style="font-weight:700;"><?php echo htmlspecialchars($branch); ?></td>
                                <?php foreach ($activeTypes as $t):
                                    $cell = $types[$t] ?? ['count' => 0, 'amount' => 0.0]; ?>
                                <td>
                                    <?php if ($cell['count'] > 0): ?>
                                    <div class="cell-inner">
                                        <div class="cell-count"><?php echo number_format($cell['count']); ?> ชิ้น</div>
                                        <div class="cell-amt"><?php echo number_format($cell['amount'], 2); ?></div>
                                    </div>
                                    <?php else: ?>
                                    <div class="cell-zero">—</div>
                                    <?php endif; ?>
                                </td>
                                <?php endforeach; ?>
                                <td style="text-align:right; font-weight:700;">
                                    <div class="cell-count"><?php echo number_format($bt['count']); ?> ชิ้น</div>
                                    <div><?php echo number_format($bt['amount'], 2); ?></div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>รวมทั้งหมด</td>
                                <?php foreach ($activeTypes as $t): ?>
                                <td>
                                    <?php if ($typeTots[$t]['count'] > 0): ?>
                                    <div class="cell-inner">
                                        <div class="cell-count" style="color:#94a3b8;"><?php echo number_format($typeTots[$t]['count']); ?> ชิ้น</div>
                                        <div><?php echo number_format($typeTots[$t]['amount'], 2); ?></div>
                                    </div>
                                    <?php else: ?>
                                    <div style="text-align:right;color:#64748b;">—</div>
                                    <?php endif; ?>
                                </td>
                                <?php endforeach; ?>
                                <td class="row-total" style="text-align:right;">
                                    <div style="font-size:.8rem;font-weight:400;"><?php echo number_format($grand['count']); ?> ชิ้น</div>
                                    <div><?php echo number_format($grand['amount'], 2); ?></div>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- Sample rows -->
        <div class="np-card">
            <div class="np-card-head">
                <i class="fas fa-magnifying-glass" style="color:#64748b;"></i>
                ตัวอย่างคอลัมน์ M (<?php echo min(30, count($sample)); ?> แถวแรก)
                <span style="font-weight:400;font-size:.82rem;color:#64748b;margin-left:.4rem;">ตรวจว่าจำแนกถูกต้องไหม</span>
            </div>
            <div class="np-card-body" style="padding:.75rem;">
                <div class="tw">
                    <table class="sample-table">
                        <thead>
                            <tr>
                                <th>แถว</th>
                                <th>คอลัมน์ M (ต้นฉบับ)</th>
                                <th>สาขา</th>
                                <th>ประเภท</th>
                                <th style="text-align:right;">ยอด</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($sample as $sr): ?>
                            <tr>
                                <td style="color:#94a3b8;"><?php echo (int) $sr['row']; ?></td>
                                <td style="font-family:monospace;font-size:.82rem;"><?php echo htmlspecialchars($sr['raw_m']); ?></td>
                                <td><strong><?php echo htmlspecialchars($sr['branch']); ?></strong></td>
                                <td>
                                    <span class="type-badge" style="background:<?php echo htmlspecialchars($TYPE_COLORS[$sr['type']] ?? '#94a3b8'); ?>;">
                                        <?php echo htmlspecialchars($sr['type']); ?>
                                    </span>
                                </td>
                                <td style="text-align:right;font-variant-numeric:tabular-nums;"><?php echo number_format($sr['amount'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($result['processed'] > 30): ?>
                <div class="text-muted mt-2" style="font-size:.82rem;">... และอีก <?php echo number_format($result['processed'] - 30); ?> แถว</div>
                <?php endif; ?>
            </div>
        </div>
    </div><!-- /panel-all -->

    <!-- ══ PANELS: per type ══ -->
    <?php foreach ($activeTypes as $t):
        $tc   = $TYPE_COLORS[$t] ?? '#94a3b8';
        $tCnt = $typeTots[$t]['count'];
        $tAmt = $typeTots[$t]['amount'];
        $maxA = $typeMaxAmt[$t];

        // Build sorted branch list for this type
        $typeRows = [];
        foreach ($branches as $branch => $types) {
            $cell = $types[$t] ?? ['count' => 0, 'amount' => 0.0];
            if ($cell['count'] > 0) {
                $typeRows[] = ['branch' => $branch, 'count' => $cell['count'], 'amount' => $cell['amount']];
            }
        }
        usort($typeRows, fn($a, $b) => $b['amount'] <=> $a['amount']);
    ?>
    <div class="type-panel" id="panel-<?php echo htmlspecialchars($t); ?>">
        <div class="np-card">
            <div class="np-card-head" style="border-left:4px solid <?php echo htmlspecialchars($tc); ?>; padding-left:.85rem;">
                <span style="color:<?php echo htmlspecialchars($tc); ?>; font-size:1rem;">●</span>
                <?php echo htmlspecialchars($t); ?>
                <span style="font-weight:400;font-size:.82rem;color:#64748b;margin-left:.4rem;">
                    <?php echo number_format($tCnt); ?> ชิ้น · <?php echo number_format($tAmt, 2); ?> บาท · <?php echo count($typeRows); ?> สาขา
                </span>
            </div>
            <div class="np-card-body" style="padding:.75rem;">
                <?php if (empty($typeRows)): ?>
                    <div class="text-muted text-center py-3">ไม่มีข้อมูลประเภทนี้</div>
                <?php else: ?>
                <div class="tw">
                    <table class="type-detail">
                        <thead>
                            <tr>
                                <th class="rank">#</th>
                                <th>สาขา</th>
                                <th style="text-align:right;">จำนวน (ชิ้น)</th>
                                <th style="text-align:right; min-width:110px;">ยอดรวม (บาท)</th>
                                <th style="min-width:120px;">สัดส่วน</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($typeRows as $rank => $row): ?>
                            <?php $pct = $maxA > 0 ? round($row['amount'] / $maxA * 100, 1) : 0; ?>
                            <tr>
                                <td class="rank"><?php echo $rank + 1; ?></td>
                                <td style="font-weight:700;"><?php echo htmlspecialchars($row['branch']); ?></td>
                                <td style="text-align:right;"><?php echo number_format($row['count']); ?></td>
                                <td style="text-align:right;font-variant-numeric:tabular-nums;font-weight:700;">
                                    <?php echo number_format($row['amount'], 2); ?>
                                </td>
                                <td>
                                    <div class="bar-wrap">
                                        <div class="bar-fill" style="width:<?php echo $pct; ?>%;background:<?php echo htmlspecialchars($tc); ?>;"></div>
                                    </div>
                                    <div style="font-size:.75rem;color:#94a3b8;"><?php echo $pct; ?>%</div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="2">รวม</td>
                                <td style="text-align:right;"><?php echo number_format($tCnt); ?></td>
                                <td style="text-align:right;font-variant-numeric:tabular-nums;"><?php echo number_format($tAmt, 2); ?></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div><!-- /panel-<?php echo htmlspecialchars($t); ?> -->
    <?php endforeach; ?>

<?php endif; ?>

<script>
function switchTab(btn, panelId) {
    document.querySelectorAll('.type-tab').forEach(b => {
        b.classList.remove('active');
        b.style.background = b.dataset.color
            ? b.dataset.color + '20'
            : '#f1f5f9';
        b.style.color = b.dataset.color || '#475569';
        b.style.borderColor = b.dataset.color ? b.dataset.color + '40' : 'transparent';
    });
    document.querySelectorAll('.type-panel').forEach(p => p.classList.remove('active'));

    btn.classList.add('active');
    if (btn.dataset.color) {
        btn.style.background = btn.dataset.color;
        btn.style.color = '#fff';
        btn.style.borderColor = 'transparent';
    } else {
        btn.style.background = '#1e293b';
        btn.style.color = '#fff';
        btn.style.borderColor = 'transparent';
    }
    const panel = document.getElementById(panelId);
    if (panel) panel.classList.add('active');
}
</script>
</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
</div>
</body>
</html>
