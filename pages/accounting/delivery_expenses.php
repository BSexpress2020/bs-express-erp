<?php
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/delivery_expense_map.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

requireLogin();

$pdo = getPDO();
$page_title = 'ค่าใช้จ่ายสายส่ง';
$csrfToken = generateCsrfToken();
$error = '';
$issuedVouchers = [];   // packing_no → ใบสำคัญจ่ายที่ออกแล้ว (กันซ้ำ + แสดง badge)
$previewRows = [];
$pkGroups = [];
$typeTotals = [];
$driverTotals = [];
$summary = [
    'rows' => 0,
    'pk_count' => 0,
    'driver_count' => 0,
    'gross_expense' => 0.0,
    'withholding' => 0.0,
    'net_total' => 0.0,
];

function dx_excel_date($value): string {
    if (is_numeric($value)) {
        try {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        } catch (Throwable $e) {
            return '';
        }
    }
    // คืนค่าตามเดิม (ถ้าเป็น Y-m-d อยู่แล้วก็ใช้เลย; ถ้าไม่ใช่ก็ส่งข้อความดิบกลับไปแสดง)
    return trim((string) $value);
}

function dx_money($value): float {
    return round((float) str_replace(',', '', (string) $value), 2);
}

function dx_expense_type(string $text): string {
    $text = trim(preg_replace('/\s+/', ' ', $text));
    if ($text === '') return 'ไม่ระบุ';
    if (str_contains($text, 'มันรถ')) return 'ค่าน้ำมันรถ';
    if (str_contains($text, 'รายวัน')) return 'ค่ารถรายวัน';
    if (str_contains($text, 'โทรศัพท์')) return 'ค่าโทรศัพท์';
    if (str_contains($text, 'ทางด่วน')) return 'ค่าทางด่วน';
    if (str_contains($text, 'หัก') || str_contains($text, 'ภงด')) return 'ภงด.หัก ณ ที่จ่าย';
    if (str_contains($text, 'เข้ารับ')) return 'ค่าเข้ารับสินค้า';
    return $text;
}

function dx_driver_name(string $driver): string {
    $driver = trim($driver);
    $driver = preg_replace('/\s+-\s+.+$/u', '', $driver);
    return trim($driver);
}

function dx_format_date(string $date): string {
    if ($date === '') return '-';
    $ts = strtotime($date);
    if (!$ts) return htmlspecialchars($date);
    return date('d/m/', $ts) . ((int) date('Y', $ts) + 543);
}

function dx_fmt(float $value): string {
    return number_format($value, 2);
}

// เลขใบสำคัญจ่ายถัดไป: DLV + ปีเดือน + running 4 หลัก
function dlv_next_voucher_no(PDO $pdo): string {
    $prefix = 'DLV' . date('Ym');
    $stmt = $pdo->prepare('SELECT voucher_no FROM delivery_line_vouchers WHERE voucher_no LIKE ? ORDER BY voucher_no DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = (string) $stmt->fetchColumn();
    $next = $last ? ((int) substr($last, -4)) + 1 : 1;
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

// เลขรายการรับ-จ่ายรายวันถัดไป (สำหรับโพสต์ค่าใช้จ่ายสายส่ง): DL + ปีเดือน + running 4 หลัก
function dlv_next_record_no(PDO $pdo): string {
    $prefix = 'DL' . date('Ym');
    $stmt = $pdo->prepare('SELECT record_no FROM journal_reconciliation WHERE record_no LIKE ? ORDER BY record_no DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = (string) $stmt->fetchColumn();
    $next = $last ? ((int) substr($last, -4)) + 1 : 1;
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

// ── ออกใบสำคัญจ่าย 1 ใบ (insert ใบ + items + โพสต์เข้า BS-LINE) ───────────────────
// ต้องเรียกภายใน transaction. คืน ['status'=>'issued'|'dup', 'id'=>int, 'voucher_no'=>string]
// ใช้ร่วมกันทั้งออกทีละใบ (issue_voucher) และออกทั้งหมด (issue_all)
function dlv_issue_one(PDO $pdo, array $g, ?int $userId): array {
    $packingNo = trim((string) ($g['packing_no'] ?? ''));
    $items = $g['items'] ?? [];
    if ($packingNo === '' || !is_array($items) || empty($items)) {
        throw new RuntimeException('ข้อมูลใบคุมไม่ครบ');
    }
    // กันซ้ำด้วยเลข PK3 (ไม่นับใบที่ยกเลิก void → ออกใหม่ได้)
    $chk = $pdo->prepare("SELECT id FROM delivery_line_vouchers WHERE packing_no = ? AND status != 'void'");
    $chk->execute([$packingNo]);
    $existingId = (int) $chk->fetchColumn();
    if ($existingId > 0) {
        return ['status' => 'dup', 'id' => $existingId, 'voucher_no' => ''];
    }

    $gross = 0.0; $wht = 0.0;
    foreach ($items as $it) {
        $amt = round((float) ($it['amount'] ?? 0), 2);
        if ($amt >= 0) $gross += $amt; else $wht += $amt;
    }
    $net = round($gross + $wht, 2);
    $voucherNo  = dlv_next_voucher_no($pdo);
    $driverName = trim((string) ($g['driver_name'] ?? ''));
    $finishDate = trim((string) ($g['finish_date'] ?? '')) ?: null;

    $pdo->prepare('INSERT INTO delivery_line_vouchers
        (voucher_no, packing_no, driver_name, driver_raw, finish_date, gross_amount, withholding, net_amount, status, created_by, created_at)
        VALUES (?,?,?,?,?,?,?,?,\'issued\',?,datetime(\'now\'))')
        ->execute([
            $voucherNo, $packingNo, $driverName,
            trim((string) ($g['driver_raw'] ?? '')),
            $finishDate, round($gross, 2), round($wht, 2), $net, $userId,
        ]);
    $voucherId = (int) $pdo->lastInsertId();

    $li = $pdo->prepare('INSERT INTO delivery_line_voucher_items (voucher_id, line_no, expense_type, expense_text, amount) VALUES (?,?,?,?,?)');
    $lineNo = 1;
    foreach ($items as $it) {
        $li->execute([
            $voucherId, $lineNo++,
            trim((string) ($it['expense_type'] ?? '')),
            trim((string) ($it['expense_text'] ?? '')),
            round((float) ($it['amount'] ?? 0), 2),
        ]);
    }

    // ── โพสต์เข้า รับ-จ่ายรายวัน ศูนย์ BS-LINE (ให้เป็นค่าใช้จ่ายจริง) ──
    // payment_type = ประเภทค่าใช้จ่าย (free text); account_id = map จากตารางตั้งค่า → ไหลเข้างบ
    $centerId = (int) $pdo->query("SELECT id FROM accounting_centers WHERE center_code='BS-LINE' AND deleted_at IS NULL LIMIT 1")->fetchColumn();
    if ($centerId > 0) {
        $itemDate = $finishDate ?: date('Y-m-d');
        $recordNo = dlv_next_record_no($pdo);
        $pdo->prepare('INSERT INTO journal_reconciliation
            (record_no, record_date, submitted_date, center_id, description, status, balance_difference, is_balanced, created_by, created_at)
            VALUES (?,?,?,?,?,\'draft\',0,0,?,datetime(\'now\'))')
            ->execute([
                $recordNo, $itemDate, $itemDate, $centerId,
                'ค่าใช้จ่ายสายส่ง ใบคุม ' . $packingNo . ' (' . $driverName . ') เลขที่ ' . $voucherNo,
                $userId,
            ]);
        $reconId = (int) $pdo->lastInsertId();

        $payStmt = $pdo->prepare('INSERT INTO journal_reconciliation_payments
            (reconciliation_id, line_no, item_description, item_date, payee, payment_type, account_id, customer_id, amount, withholding_tax, total_paid, notes, payment_channel)
            VALUES (?,?,?,?,?,?,?,?,?,0,?,?,?)');
        $payLine = 1;
        foreach ($items as $it) {
            $amt     = round((float) ($it['amount'] ?? 0), 2);
            $expType = trim((string) ($it['expense_type'] ?? ''));
            $expAccountId = resolveDeliveryExpenseAccountId($pdo, $expType);
            $payStmt->execute([
                $reconId, $payLine++,
                trim((string) ($it['expense_text'] ?? '')),
                $itemDate, $driverName, $expType,
                $expAccountId, null, $amt, $amt,
                'ใบสำคัญจ่ายสายส่ง ' . $voucherNo, 'cash',
            ]);
        }
        $pdo->prepare('UPDATE delivery_line_vouchers SET reconciliation_id = ? WHERE id = ?')->execute([$reconId, $voucherId]);
    }

    return ['status' => 'issued', 'id' => $voucherId, 'voucher_no' => $voucherNo];
}

// ── ออกใบสำคัญจ่ายต่อใบคุม PK3 (ทีละใบ) ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'issue_voucher') {
    do {
        if (!isset($_POST['csrf_token']) || !verifyCsrfToken((string) $_POST['csrf_token'])) {
            $error = 'Session หมดอายุ กรุณาลองใหม่อีกครั้ง'; break;
        }
        $g = [
            'packing_no'  => $_POST['packing_no'] ?? '',
            'driver_name' => $_POST['driver_name'] ?? '',
            'driver_raw'  => $_POST['driver_raw'] ?? '',
            'finish_date' => $_POST['finish_date'] ?? '',
            'items'       => json_decode((string) ($_POST['items_json'] ?? '[]'), true),
        ];
        if (trim((string) $g['packing_no']) === '' || !is_array($g['items']) || empty($g['items'])) {
            $error = 'ข้อมูลใบคุมไม่ครบ ออกใบสำคัญจ่ายไม่ได้'; break;
        }
        try {
            $pdo->beginTransaction();
            $r = dlv_issue_one($pdo, $g, $_SESSION['user_id'] ?? null);
            $pdo->commit();
            $dup = $r['status'] === 'dup' ? '&dup=1' : '';
            header('Location: ' . BASE_URL . 'pages/accounting/delivery_line_voucher_print.php?id=' . $r['id'] . $dup);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('issue delivery voucher error: ' . $e->getMessage());
            $error = 'บันทึกใบสำคัญจ่ายไม่สำเร็จ: ' . $e->getMessage();
        }
    } while (false);
}

// ── ออกใบสำคัญจ่ายทั้งหมดในคลิกเดียว (issue_all) ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'issue_all') {
    do {
        if (!isset($_POST['csrf_token']) || !verifyCsrfToken((string) $_POST['csrf_token'])) {
            $error = 'Session หมดอายุ กรุณาลองใหม่อีกครั้ง'; break;
        }
        $groups = json_decode((string) ($_POST['groups_json'] ?? '[]'), true);
        if (!is_array($groups) || empty($groups)) {
            $error = 'ไม่พบข้อมูลใบคุมสำหรับออกใบสำคัญจ่าย'; break;
        }
        try {
            $pdo->beginTransaction();
            $issued = 0; $dup = 0;
            foreach ($groups as $g) {
                if (!is_array($g)) continue;
                $r = dlv_issue_one($pdo, $g, $_SESSION['user_id'] ?? null);
                if ($r['status'] === 'issued') $issued++; else $dup++;
            }
            $pdo->commit();
            $msg = "ออกใบสำคัญจ่ายสำเร็จ {$issued} ใบ";
            if ($dup > 0) $msg .= " (ข้ามที่ออกไปแล้ว {$dup} ใบ)";
            $_SESSION['flash_success'] = $msg;
            header('Location: ' . BASE_URL . 'pages/accounting/delivery_line_vouchers.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('issue all delivery vouchers error: ' . $e->getMessage());
            $error = 'ออกใบสำคัญจ่ายทั้งหมดไม่สำเร็จ: ' . $e->getMessage();
        }
    } while (false);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !in_array($_POST['action'] ?? '', ['issue_voucher', 'issue_all'], true)) {
    do {
        if (!isset($_POST['csrf_token']) || !verifyCsrfToken((string) $_POST['csrf_token'])) {
            $error = 'Session หมดอายุ กรุณาลองใหม่อีกครั้ง';
            break;
        }
        if (!isset($_FILES['expense_file']) || $_FILES['expense_file']['error'] !== UPLOAD_ERR_OK) {
            $error = 'กรุณาเลือกไฟล์ Excel รายงาน 831';
            break;
        }

        $file = $_FILES['expense_file'];
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['xls', 'xlsx'], true)) {
            $error = 'รองรับเฉพาะไฟล์ .xls หรือ .xlsx';
            break;
        }
        if ((int) $file['size'] > 12 * 1024 * 1024) {
            $error = 'ไฟล์ใหญ่เกิน 12 MB';
            break;
        }

        try {
            $reader = IOFactory::createReaderForFile($file['tmp_name']);
            $reader->setReadDataOnly(true);
            $sheet = $reader->load($file['tmp_name'])->getActiveSheet();
            $highestRow = $sheet->getHighestRow();

            for ($row = 2; $row <= $highestRow; $row++) {
                $driver = trim((string) $sheet->getCell('B' . $row)->getValue());
                $packingNo = trim((string) $sheet->getCell('C' . $row)->getValue());
                $startDate = dx_excel_date($sheet->getCell('D' . $row)->getValue());
                $finishDate = dx_excel_date($sheet->getCell('E' . $row)->getValue());
                $expenseText = trim((string) $sheet->getCell('F' . $row)->getValue());
                $amount = dx_money($sheet->getCell('G' . $row)->getCalculatedValue());
                $network = trim((string) $sheet->getCell('H' . $row)->getValue());

                if ($packingNo === '' || str_contains($driver, 'Sum of') || str_contains($packingNo, 'Sum of')) {
                    continue;
                }

                $type = dx_expense_type($expenseText);
                $normalizedDriver = dx_driver_name($driver);
                $item = [
                    'driver' => $driver,
                    'driver_name' => $normalizedDriver,
                    'packing_no' => $packingNo,
                    'start_date' => $startDate,
                    'finish_date' => $finishDate,
                    'expense_text' => $expenseText,
                    'expense_type' => $type,
                    'amount' => $amount,
                    'network' => $network,
                ];
                $previewRows[] = $item;

                if (!isset($pkGroups[$packingNo])) {
                    $pkGroups[$packingNo] = [
                        'packing_no' => $packingNo,
                        'driver' => $driver,
                        'driver_name' => $normalizedDriver,
                        'finish_date' => $finishDate,
                        'gross' => 0.0,
                        'withholding' => 0.0,
                        'net' => 0.0,
                        'rows' => [],
                    ];
                }
                $pkGroups[$packingNo]['rows'][] = $item;
                $pkGroups[$packingNo]['net'] += $amount;
                if ($amount >= 0) {
                    $pkGroups[$packingNo]['gross'] += $amount;
                } else {
                    $pkGroups[$packingNo]['withholding'] += $amount;
                }

                $typeTotals[$type] = ($typeTotals[$type] ?? 0) + $amount;
                $driverTotals[$normalizedDriver] = ($driverTotals[$normalizedDriver] ?? 0) + $amount;
            }

            uasort($pkGroups, static function (array $a, array $b): int {
                return strcmp($b['finish_date'] . $b['packing_no'], $a['finish_date'] . $a['packing_no']);
            });
            arsort($typeTotals);
            arsort($driverTotals);

            $summary['rows'] = count($previewRows);
            $summary['pk_count'] = count($pkGroups);
            $summary['driver_count'] = count($driverTotals);
            $summary['gross_expense'] = array_sum(array_column($pkGroups, 'gross'));
            $summary['withholding'] = array_sum(array_column($pkGroups, 'withholding'));
            $summary['net_total'] = array_sum(array_column($pkGroups, 'net'));

            // ใบคุมไหนออกใบสำคัญจ่ายไปแล้ว → ใช้แสดง badge + กันออกซ้ำ
            if (!empty($pkGroups)) {
                $pkNos = array_keys($pkGroups);
                $place = implode(',', array_fill(0, count($pkNos), '?'));
                $vs = $pdo->prepare("SELECT id, packing_no, voucher_no FROM delivery_line_vouchers WHERE packing_no IN ($place) AND status != 'void'");
                $vs->execute(array_values($pkNos));
                foreach ($vs->fetchAll(PDO::FETCH_ASSOC) as $v) {
                    $issuedVouchers[$v['packing_no']] = $v;
                }
            }
        } catch (Throwable $e) {
            error_log('delivery expense preview error: ' . $e->getMessage());
            $error = 'อ่านไฟล์ Excel ไม่สำเร็จ กรุณาตรวจสอบว่าเป็นไฟล์รายงาน 831 จาก QW';
        }
    } while (false);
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
        .dx-wrap { padding: 0 0 3rem; }
        .dx-hero { display:flex; justify-content:space-between; gap:1rem; align-items:flex-start; padding:1.25rem 1.4rem; background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; box-shadow:var(--box-shadow); margin:1rem; }
        .dx-hero h1 { margin:.2rem 0 .35rem; display:flex; align-items:center; gap:.65rem; font-size:1.6rem; }
        .dx-hero p { margin:0; color:var(--text-muted); line-height:1.7; }
        .dx-panel { margin:1rem; padding:1rem; background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; box-shadow:var(--box-shadow); }
        .dx-upload { display:grid; grid-template-columns:minmax(260px,1fr) auto; gap:.8rem; align-items:end; }
        .dx-upload label { display:block; font-size:.85rem; font-weight:700; color:var(--text-muted); margin-bottom:.4rem; }
        .dx-upload input[type=file] { width:100%; border:1px solid var(--border-color); border-radius:8px; padding:.65rem; background:var(--bg-card); }
        .dx-cards { display:grid; grid-template-columns:repeat(6,minmax(130px,1fr)); gap:.75rem; margin:1rem; }
        .dx-card { background:var(--bg-card); border:1px solid var(--border-color); border-top:3px solid #64748b; border-radius:10px; padding:.9rem 1rem; box-shadow:var(--box-shadow); }
        .dx-card span { display:block; font-size:.78rem; color:var(--text-muted); font-weight:700; }
        .dx-card strong { display:block; margin-top:.25rem; font-size:1.18rem; }
        .dx-green { border-top-color:#16a34a; } .dx-green strong { color:#16a34a; }
        .dx-red { border-top-color:#dc2626; } .dx-red strong { color:#dc2626; }
        .dx-blue { border-top-color:#2563eb; } .dx-blue strong { color:#2563eb; }
        .dx-purple { border-top-color:#7c3aed; } .dx-purple strong { color:#7c3aed; }
        .dx-grid { display:grid; grid-template-columns:1fr 1fr; gap:1rem; margin:1rem; }
        .dx-table-wrap { overflow:auto; border:1px solid var(--border-color); border-radius:10px; }
        .dx-table { width:100%; border-collapse:collapse; min-width:920px; }
        .dx-table th, .dx-table td { padding:.62rem .7rem; border-bottom:1px solid var(--border-color); text-align:left; vertical-align:top; }
        .dx-table th { background:var(--bg-hover); font-weight:700; white-space:nowrap; }
        .dx-table td.num, .dx-table th.num { text-align:right; }
        .dx-table tr:last-child td { border-bottom:0; }
        .dx-muted { color:var(--text-muted); font-size:.85rem; }
        .dx-chip { display:inline-flex; align-items:center; border-radius:999px; padding:.14rem .5rem; font-size:.75rem; font-weight:700; background:#e0f2fe; color:#075985; }
        .dx-neg { color:#dc2626; font-weight:700; }
        .dx-pos { color:#166534; font-weight:700; }
        .dx-alert { margin:1rem; padding:.85rem 1rem; border-radius:10px; border:1px solid #fecaca; background:#fef2f2; color:#991b1b; }
        @media(max-width:1100px){ .dx-cards { grid-template-columns:repeat(3,1fr); } .dx-grid { grid-template-columns:1fr; } }
        @media(max-width:720px){ .dx-upload { grid-template-columns:1fr; } .dx-cards { grid-template-columns:1fr 1fr; } .dx-hero { flex-direction:column; } }
    </style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<main class="main-content-pusher dx-wrap">
    <section class="dx-hero">
        <div>
            <div class="dx-muted"><i class="fas fa-route"></i> ระบบบัญชี › รายงาน QW 831</div>
            <h1><i class="fas fa-truck-ramp-box"></i> ค่าใช้จ่ายสายส่ง</h1>
            <p>นำเข้า Excel รายงาน 831 ค่าใช้จ่ายใบคุมจาก QuickWin เพื่อตรวจยอดตามใบคุม PK3 ก่อนสร้างรายการจ่ายรายวัน</p>
        </div>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;" class="no-print">
            <a class="btn btn-primary" href="<?php echo BASE_URL; ?>pages/accounting/delivery_line_vouchers.php">
                <i class="fas fa-file-invoice-dollar"></i> ใบสำคัญจ่ายที่ออกแล้ว
            </a>
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>pages/accounting/daily_cashflow.php">
                <i class="fas fa-arrow-left"></i> รับ-จ่ายรายวัน
            </a>
        </div>
    </section>

    <section class="dx-panel no-print">
        <form method="POST" enctype="multipart/form-data" class="dx-upload">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <div>
                <label for="expense_file">ไฟล์ Excel รายงาน 831 (.xls / .xlsx)</label>
                <input type="file" id="expense_file" name="expense_file" accept=".xls,.xlsx" required>
                <div class="dx-muted" style="margin-top:.45rem;">ขั้นนี้เป็น Preview เท่านั้น ยังไม่บันทึกข้อมูลลงระบบรับ-จ่ายรายวัน</div>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-eye"></i> Preview รายงาน</button>
        </form>
    </section>

    <?php if ($error): ?>
        <div class="dx-alert"><i class="fas fa-triangle-exclamation"></i> <?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($summary['rows'] > 0): ?>
        <section class="dx-cards">
            <div class="dx-card dx-blue"><span>รายการย่อย</span><strong><?php echo number_format($summary['rows']); ?></strong></div>
            <div class="dx-card dx-purple"><span>ใบคุม PK3</span><strong><?php echo number_format($summary['pk_count']); ?></strong></div>
            <div class="dx-card"><span>สายส่ง</span><strong><?php echo number_format($summary['driver_count']); ?></strong></div>
            <div class="dx-card dx-green"><span>ค่าใช้จ่ายก่อนหัก</span><strong><?php echo dx_fmt($summary['gross_expense']); ?></strong></div>
            <div class="dx-card dx-red"><span>หัก ณ ที่จ่าย</span><strong><?php echo dx_fmt($summary['withholding']); ?></strong></div>
            <div class="dx-card dx-blue"><span>ยอดจ่ายสุทธิ</span><strong><?php echo dx_fmt($summary['net_total']); ?></strong></div>
        </section>

        <section class="dx-grid">
            <div class="dx-panel" style="margin:0;">
                <h2 style="margin-top:0;font-size:1.05rem;"><i class="fas fa-tags"></i> สรุปตามประเภทค่าใช้จ่าย</h2>
                <div class="dx-table-wrap">
                    <table class="dx-table" style="min-width:0;">
                        <thead><tr><th>ประเภท</th><th class="num">ยอดรวม</th></tr></thead>
                        <tbody>
                        <?php foreach ($typeTotals as $type => $amount): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($type); ?></td>
                                <td class="num <?php echo $amount < 0 ? 'dx-neg' : 'dx-pos'; ?>"><?php echo dx_fmt((float) $amount); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="dx-panel" style="margin:0;">
                <h2 style="margin-top:0;font-size:1.05rem;"><i class="fas fa-user-tie"></i> สรุปตามสายส่ง</h2>
                <div class="dx-table-wrap">
                    <table class="dx-table" style="min-width:0;">
                        <thead><tr><th>สายส่ง</th><th class="num">ยอดสุทธิ</th></tr></thead>
                        <tbody>
                        <?php foreach ($driverTotals as $driver => $amount): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($driver); ?></td>
                                <td class="num <?php echo $amount < 0 ? 'dx-neg' : 'dx-pos'; ?>"><?php echo dx_fmt((float) $amount); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        <?php
        // เตรียมข้อมูลใบคุมที่ "ยังไม่ได้ออกใบ" สำหรับปุ่มออกทั้งหมดในคลิกเดียว
        $bulkGroups = [];
        foreach ($pkGroups as $group) {
            if (isset($issuedVouchers[$group['packing_no']])) continue;
            $bulkGroups[] = [
                'packing_no'  => $group['packing_no'],
                'driver_name' => $group['driver_name'],
                'driver_raw'  => $group['driver'],
                'finish_date' => $group['finish_date'],
                'items'       => array_map(static fn($r) => [
                    'expense_type' => $r['expense_type'],
                    'expense_text' => $r['expense_text'],
                    'amount'       => $r['amount'],
                ], $group['rows']),
            ];
        }
        $pendingCount = count($bulkGroups);
        ?>
        <section class="dx-panel">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;">
                <h2 style="margin:0;font-size:1.08rem;"><i class="fas fa-list-check"></i> Preview จัดกลุ่มตามใบคุม PK3</h2>
                <div style="display:flex;gap:.5rem;" class="no-print">
                    <?php if ($pendingCount > 0): ?>
                    <form method="POST" style="margin:0;" onsubmit="return confirm('ออกใบสำคัญจ่ายทั้งหมด <?php echo $pendingCount; ?> ใบ และโพสต์เข้ารับ-จ่ายรายวัน BS-LINE?\nยืนยันหรือไม่?');">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                        <input type="hidden" name="action" value="issue_all">
                        <input type="hidden" name="groups_json" value="<?php echo htmlspecialchars(json_encode($bulkGroups, JSON_UNESCAPED_UNICODE), ENT_QUOTES); ?>">
                        <button type="submit" class="btn btn-warning" style="font-size:.85rem;"><i class="fas fa-file-invoice-dollar"></i> ออกใบสำคัญจ่ายทั้งหมด (<?php echo $pendingCount; ?> ใบ)</button>
                    </form>
                    <?php endif; ?>
                    <button type="button" class="btn btn-primary" style="font-size:.85rem;" onclick="window.print()"><i class="fas fa-print"></i> พิมพ์</button>
                    <button type="button" class="btn btn-success" style="font-size:.85rem;" onclick="reportExportCsv('#dxPkTable','ค่าใช้จ่ายสายส่ง')"><i class="fas fa-file-csv"></i> Export CSV</button>
                </div>
            </div>
            <div class="dx-table-wrap" style="margin-top:.8rem;">
                <table class="dx-table" id="dxPkTable">
                    <thead>
                        <tr>
                            <th>วันที่ Finish</th>
                            <th>เลขใบคุม</th>
                            <th>สายส่ง</th>
                            <th class="num">รายการย่อย</th>
                            <th class="num">ก่อนหัก</th>
                            <th class="num">หัก ณ ที่จ่าย</th>
                            <th class="num">สุทธิ</th>
                            <th>รายละเอียด</th>
                            <th class="no-print">ใบสำคัญจ่าย</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($pkGroups as $group): ?>
                        <tr>
                            <td><?php echo dx_format_date($group['finish_date']); ?></td>
                            <td><span class="dx-chip"><?php echo htmlspecialchars($group['packing_no']); ?></span></td>
                            <td>
                                <strong><?php echo htmlspecialchars($group['driver_name']); ?></strong>
                                <div class="dx-muted"><?php echo htmlspecialchars($group['driver']); ?></div>
                            </td>
                            <td class="num"><?php echo number_format(count($group['rows'])); ?></td>
                            <td class="num dx-pos"><?php echo dx_fmt((float) $group['gross']); ?></td>
                            <td class="num dx-neg"><?php echo dx_fmt((float) $group['withholding']); ?></td>
                            <td class="num dx-pos"><?php echo dx_fmt((float) $group['net']); ?></td>
                            <td>
                                <?php foreach ($group['rows'] as $line): ?>
                                    <div>
                                        <?php echo htmlspecialchars($line['expense_text']); ?>
                                        <strong class="<?php echo $line['amount'] < 0 ? 'dx-neg' : 'dx-pos'; ?>">
                                            <?php echo dx_fmt((float) $line['amount']); ?>
                                        </strong>
                                    </div>
                                <?php endforeach; ?>
                            </td>
                            <td class="no-print">
                                <?php if (isset($issuedVouchers[$group['packing_no']])): $v = $issuedVouchers[$group['packing_no']]; ?>
                                    <a class="btn btn-sm btn-secondary" target="_blank"
                                       href="<?php echo BASE_URL; ?>pages/accounting/delivery_line_voucher_print.php?id=<?php echo (int) $v['id']; ?>">
                                        <i class="fas fa-circle-check" style="color:#16a34a;"></i> <?php echo htmlspecialchars($v['voucher_no']); ?>
                                    </a>
                                <?php else: ?>
                                    <form method="POST" style="margin:0;">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                        <input type="hidden" name="action" value="issue_voucher">
                                        <input type="hidden" name="packing_no" value="<?php echo htmlspecialchars($group['packing_no']); ?>">
                                        <input type="hidden" name="driver_name" value="<?php echo htmlspecialchars($group['driver_name']); ?>">
                                        <input type="hidden" name="driver_raw" value="<?php echo htmlspecialchars($group['driver']); ?>">
                                        <input type="hidden" name="finish_date" value="<?php echo htmlspecialchars($group['finish_date']); ?>">
                                        <input type="hidden" name="items_json" value="<?php echo htmlspecialchars(json_encode(array_map(static fn($r) => ['expense_type' => $r['expense_type'], 'expense_text' => $r['expense_text'], 'amount' => $r['amount']], $group['rows']), JSON_UNESCAPED_UNICODE), ENT_QUOTES); ?>">
                                        <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-file-invoice-dollar"></i> ออกใบสำคัญจ่าย</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
<?php include __DIR__ . '/../../includes/_report_tools.php'; ?>
</body>
</html>
