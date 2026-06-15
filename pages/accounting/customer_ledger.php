<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../services/AccountingHelpers.php';
requireLogin();

function ensureCustomerLedgerTables(PDO $pdo): void {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS customer_accounting_profiles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL UNIQUE,
            rc_code TEXT,
            accounting_center_id INTEGER,
            default_account_id INTEGER,
            channel TEXT,
            withholding_rate REAL DEFAULT 0,
            tax_id TEXT,
            bank_name TEXT,
            bank_account_name TEXT,
            bank_account_no TEXT,
            notes TEXT,
            status TEXT NOT NULL DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (accounting_center_id) REFERENCES accounting_centers(id) ON DELETE SET NULL,
            FOREIGN KEY (default_account_id) REFERENCES chart_of_accounts(id) ON DELETE SET NULL
        );"
    );

    $profileColumns = array_column($pdo->query('PRAGMA table_info(customer_accounting_profiles)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    foreach ([
        'opening_balance' => 'REAL NOT NULL DEFAULT 0',
        'deduction_rate'  => 'REAL NOT NULL DEFAULT 0',
    ] as $column => $definition) {
        if (!in_array($column, $profileColumns, true)) {
            $pdo->exec("ALTER TABLE customer_accounting_profiles ADD COLUMN {$column} {$definition}");
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS customer_accounting_ledger (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL,
            entry_date DATE NOT NULL,
            credit_topup REAL NOT NULL DEFAULT 0,
            promo_credit REAL NOT NULL DEFAULT 0,
            shipping_amount REAL NOT NULL DEFAULT 0,
            deduction_rate REAL NOT NULL DEFAULT 0,
            deduction_amount REAL NOT NULL DEFAULT 0,
            net_after_deduction REAL NOT NULL DEFAULT 0,
            payable_to_bs REAL NOT NULL DEFAULT 0,
            balance REAL NOT NULL DEFAULT 0,
            source TEXT NOT NULL DEFAULT 'manual',
            source_ref TEXT,
            notes TEXT,
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
        );"
    );

    $ledgerColumns = array_column($pdo->query('PRAGMA table_info(customer_accounting_ledger)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    foreach ([
        'source_ref'            => 'TEXT',
        'other_province_amount' => 'REAL NOT NULL DEFAULT 0',
        'bs9_province_amount'   => 'REAL NOT NULL DEFAULT 0',
    ] as $column => $definition) {
        if (!in_array($column, $ledgerColumns, true)) {
            $pdo->exec("ALTER TABLE customer_accounting_ledger ADD COLUMN {$column} {$definition}");
        }
    }

    $pdo->exec(
        "CREATE TRIGGER IF NOT EXISTS update_customer_accounting_ledger_updated_at
        AFTER UPDATE ON customer_accounting_ledger FOR EACH ROW
        BEGIN
            UPDATE customer_accounting_ledger SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
        END;"
    );
}

function moneyValue($value): float {
    return round(max(0.0, (float) str_replace([',', ' '], ['', ''], trim((string) $value))), 2);
}

function rateValue($value): float {
    $rate = (float) str_replace(',', '', trim((string) $value));
    return round(max(0.0, min(100.0, $rate)), 2);
}

function formatMoney($value): string {
    return number_format((float) $value, 2);
}

function thaiMonthShort(int $m): string {
    return ['', 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'][$m] ?? '';
}

function thaiDate(string $ymd): string {
    $ts = strtotime($ymd);
    return date('j', $ts) . ' ' . thaiMonthShort((int) date('n', $ts)) . ' ' . (date('Y', $ts) + 543);
}

function buildLedgerMessage(string $branchName, float $openingBal, array $rows, string $from, string $to): string {
    $lines = [
        "📊 สมุดบัญชี BS-{$branchName}",
        '📅 ' . thaiDate($from) . ' – ' . thaiDate($to),
        str_repeat('─', 30),
        'ยอดยกมา: ' . number_format($openingBal, 2) . ' บาท',
    ];
    if ($rows) {
        $lines[] = str_repeat('─', 30);
        foreach ($rows as $i => $row) {
            $d     = date('j/n/Y', strtotime($row['entry_date']));
            $parts = [];
            if ((float) $row['credit_topup']    > 0) $parts[] = 'เติม '  . number_format((float) $row['credit_topup'], 2);
            if ((float) $row['promo_credit']     > 0) $parts[] = 'โปร '   . number_format((float) $row['promo_credit'], 2);
            if ((float) $row['shipping_amount']  > 0) $parts[] = 'ส่ง '   . number_format((float) $row['shipping_amount'], 2);
            if ((float) $row['deduction_amount'] > 0) $parts[] = 'หัก '   . number_format((float) $row['deduction_amount'], 2);
            $lines[] = ($i + 1) . '. ' . $d . ' | ' . implode(' | ', $parts)
                     . ' | คงเหลือ ' . number_format((float) $row['balance'], 2);
        }
    }
    $totCredit   = array_sum(array_column($rows, 'credit_topup'));
    $totPromo    = array_sum(array_column($rows, 'promo_credit'));
    $totShipping = array_sum(array_column($rows, 'shipping_amount'));
    $totDed      = array_sum(array_column($rows, 'deduction_amount'));
    $totPay      = array_sum(array_column($rows, 'payable_to_bs'));
    $lastBal     = $rows ? (float) end($rows)['balance'] : $openingBal;
    $lines[] = str_repeat('─', 30);
    if ($totCredit > 0)   $lines[] = 'รวมเติมเครดิต: '   . number_format($totCredit, 2);
    if ($totPromo > 0)    $lines[] = 'รวมแถมโปร: '        . number_format($totPromo, 2);
    if ($totShipping > 0) $lines[] = 'รวมค่าขนส่ง: '      . number_format($totShipping, 2);
    if ($totDed > 0)      $lines[] = 'รวมหักส่วนลด: '     . number_format($totDed, 2);
    if ($totPay > 0)      $lines[] = 'รวมยอดจ่าย BS: '   . number_format($totPay, 2);
    $lines[] = str_repeat('─', 30);
    $lines[] = '💰 ยอดคงเหลือ: ' . number_format($lastBal, 2) . ' บาท';
    return implode("\n", $lines);
}

function customerLedgerUrl(int $customerId, array $overrides = []): string {
    $params = array_merge($_GET, $overrides, ['customer_id' => $customerId]);
    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            unset($params[$key]);
        }
    }
    return BASE_URL . 'pages/accounting/customer_ledger.php?' . http_build_query($params);
}

// recalculateCustomerLedger — moved to services/AccountingHelpers.php

$pdo = getPDO();
ensureCustomerLedgerTables($pdo);
$csrfToken = generateCsrfToken();
$customerId = max(0, (int) ($_GET['customer_id'] ?? 0));

if ($customerId <= 0) {
    $_SESSION['accounting_customer_error'] = 'กรุณาเลือกลูกค้าก่อนเปิดสมุดบัญชี';
    header('Location: ' . BASE_URL . 'pages/accounting/accounting_customers.php');
    exit;
}

$customerStmt = $pdo->prepare(
    'SELECT c.*, cap.opening_balance, cap.deduction_rate, cap.rc_code, cap.channel, ac.center_code, ac.center_name
     FROM customers c
     LEFT JOIN customer_accounting_profiles cap ON cap.customer_id = c.id
     LEFT JOIN accounting_centers ac ON ac.id = cap.accounting_center_id
     WHERE c.id = ?'
);
$customerStmt->execute([$customerId]);
$customer = $customerStmt->fetch(PDO::FETCH_ASSOC);
if (!$customer) {
    $_SESSION['accounting_customer_error'] = 'ไม่พบข้อมูลลูกค้า';
    header('Location: ' . BASE_URL . 'pages/accounting/accounting_customers.php');
    exit;
}

$message = $_SESSION['customer_ledger_message'] ?? '';
$error = $_SESSION['customer_ledger_error'] ?? '';
unset($_SESSION['customer_ledger_message'], $_SESSION['customer_ledger_error']);

$openingBalance = (float) ($customer['opening_balance'] ?? 0);
$defaultDeductionRate = (float) ($customer['deduction_rate'] ?? 0);
$filterFrom = trim($_GET['from'] ?? date('Y-m-01'));
$filterTo = trim($_GET['to'] ?? date('Y-m-d'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['customer_ledger_error'] = 'การส่งข้อมูลไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
        header('Location: ' . customerLedgerUrl($customerId));
        exit;
    }

    try {
        $pdo->beginTransaction();

        if (isset($_POST['save_settings'])) {
            $openingBalance = round((float) str_replace([',', ' '], ['', ''], trim((string) ($_POST['opening_balance'] ?? 0))), 2);
            $defaultDeductionRate = rateValue($_POST['deduction_rate'] ?? 0);
            // self-heal: ธง "ลูกค้าสมุดบัญชี" (เพิ่มโดย accounting_customers.php — เผื่อยังไม่เคยเปิดหน้านั้น)
            $capCols = array_column($pdo->query('PRAGMA table_info(customer_accounting_profiles)')->fetchAll(PDO::FETCH_ASSOC), 'name');
            if (!in_array('is_ledger_customer', $capCols, true)) {
                $pdo->exec('ALTER TABLE customer_accounting_profiles ADD COLUMN is_ledger_customer INTEGER NOT NULL DEFAULT 0');
            }
            $stmt = $pdo->prepare(
                'INSERT INTO customer_accounting_profiles (customer_id, opening_balance, deduction_rate, rc_code, is_ledger_customer, created_at)
                 VALUES (:customer_id, :opening_balance, :deduction_rate, :rc_code, 1, datetime("now"))
                 ON CONFLICT(customer_id) DO UPDATE SET
                    opening_balance = excluded.opening_balance,
                    deduction_rate = excluded.deduction_rate,
                    is_ledger_customer = 1'
            );
            $stmt->execute([
                ':customer_id' => $customerId,
                ':opening_balance' => $openingBalance,
                ':deduction_rate' => $defaultDeductionRate,
                ':rc_code' => $customer['rc_code'] ?: $customer['branch_code'],
            ]);
            $pdo->prepare('UPDATE customer_accounting_ledger SET deduction_rate = ? WHERE customer_id = ?')
                ->execute([$defaultDeductionRate, $customerId]);
            recalculateCustomerLedger($pdo, $customerId, $openingBalance);
            $_SESSION['customer_ledger_message'] = 'บันทึกยอดยกมาและเปอร์เซ็นต์หักเรียบร้อยแล้ว';
        } elseif (isset($_POST['add_entry'])) {
            $entryDate = trim($_POST['entry_date'] ?? date('Y-m-d'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $entryDate)) {
                throw new RuntimeException('กรุณาระบุวันที่ให้ถูกต้อง');
            }

            $creditTopup        = moneyValue($_POST['credit_topup'] ?? 0);
            $promoCredit        = moneyValue($_POST['promo_credit'] ?? 0);
            $otherProvinceAmt   = moneyValue($_POST['other_province_amount'] ?? 0);
            $bs9ProvinceAmt     = moneyValue($_POST['bs9_province_amount'] ?? 0);
            $shippingAmount     = round($otherProvinceAmt + $bs9ProvinceAmt, 2);
            $deductionRate      = rateValue($_POST['deduction_rate'] ?? $defaultDeductionRate);
            $notes              = trim($_POST['notes'] ?? '');

            if ($creditTopup === 0.0 && $promoCredit === 0.0 && $shippingAmount === 0.0) {
                throw new RuntimeException('กรุณากรอกยอดเติมเครดิต แถมโปร หรือยอดค่าขนส่งอย่างน้อย 1 ช่อง');
            }

            $deductionAmount = round($shippingAmount * ($deductionRate / 100), 2);
            $netAfterDeduction = round($shippingAmount - $deductionAmount, 2);
            $stmt = $pdo->prepare(
                'INSERT INTO customer_accounting_ledger
                    (customer_id, entry_date, credit_topup, promo_credit, shipping_amount, other_province_amount, bs9_province_amount, deduction_rate, deduction_amount, net_after_deduction, payable_to_bs, balance, source, notes, created_by, created_at)
                 VALUES
                    (:customer_id, :entry_date, :credit_topup, :promo_credit, :shipping_amount, :other_province_amount, :bs9_province_amount, :deduction_rate, :deduction_amount, :net_after_deduction, :payable_to_bs, 0, "manual", :notes, :created_by, datetime("now"))'
            );
            $stmt->execute([
                ':customer_id'          => $customerId,
                ':entry_date'           => $entryDate,
                ':credit_topup'         => $creditTopup,
                ':promo_credit'         => $promoCredit,
                ':shipping_amount'      => $shippingAmount,
                ':other_province_amount'=> $otherProvinceAmt,
                ':bs9_province_amount'  => $bs9ProvinceAmt,
                ':deduction_rate'       => $deductionRate,
                ':deduction_amount'     => $deductionAmount,
                ':net_after_deduction'  => $netAfterDeduction,
                ':payable_to_bs'        => $netAfterDeduction,
                ':notes'                => $notes,
                ':created_by'           => $_SESSION['user_id'] ?? null,
            ]);
            recalculateCustomerLedger($pdo, $customerId, $openingBalance);
            $_SESSION['customer_ledger_message'] = 'เพิ่มรายการสมุดบัญชีเรียบร้อยแล้ว';
        } elseif (isset($_POST['delete_entry'])) {
            $entryId = max(0, (int) ($_POST['entry_id'] ?? 0));
            $stmt = $pdo->prepare('DELETE FROM customer_accounting_ledger WHERE id = ? AND customer_id = ?');
            $stmt->execute([$entryId, $customerId]);
            recalculateCustomerLedger($pdo, $customerId, $openingBalance);
            $_SESSION['customer_ledger_message'] = 'ลบรายการเรียบร้อยแล้ว';
        } elseif (isset($_POST['rebuild_journal'])) {
            // ลบ journal entries เดิมของลูกค้านี้ทั้งหมด แล้วสร้างใหม่จาก journal_reconciliation_received
            $pdo->prepare("DELETE FROM customer_accounting_ledger WHERE customer_id = ? AND source = 'journal'")->execute([$customerId]);

            $jstmt = $pdo->prepare(
                "SELECT jrr.*, jr.record_no, jr.record_date
                 FROM journal_reconciliation_received jrr
                 JOIN journal_reconciliation jr ON jr.id = jrr.reconciliation_id
                 WHERE jrr.customer_id = ?
                   AND (jrr.amount > 0 OR jrr.transfer_2020 > 0)
                 ORDER BY COALESCE(jrr.item_date, jr.record_date) ASC, jrr.id ASC"
            );
            $jstmt->execute([$customerId]);
            $jrows = $jstmt->fetchAll(PDO::FETCH_ASSOC);

            $rateStmt = $pdo->prepare('SELECT COALESCE(deduction_rate, 0) FROM customer_accounting_profiles WHERE customer_id = ?');
            $rateStmt->execute([$customerId]);
            $rateRaw = $rateStmt->fetchColumn();
            $deductionRate = $rateRaw !== false ? (float) $rateRaw : 0;

            $ins = $pdo->prepare(
                'INSERT INTO customer_accounting_ledger
                    (customer_id, entry_date, credit_topup, promo_credit, shipping_amount, other_province_amount, bs9_province_amount, deduction_rate, deduction_amount, net_after_deduction, payable_to_bs, balance, source, source_ref, notes, created_at)
                 VALUES
                    (:customer_id, :entry_date, :credit_topup, :promo_credit, :shipping_amount, :other_province_amount, :bs9_province_amount, :deduction_rate, :deduction_amount, :net_after_deduction, :payable_to_bs, 0, "journal", :source_ref, :notes, datetime("now"))'
            );
            foreach ($jrows as $row) {
                $amt      = (float) $row['amount'];
                $transfer = (float) $row['transfer_2020'];
                $ded      = round($amt * ($deductionRate / 100), 2);
                $net      = round($amt - $ded, 2);
                $ins->execute([
                    ':customer_id'          => $customerId,
                    ':entry_date'           => $row['item_date'] ?: $row['record_date'],
                    ':credit_topup'         => 0,
                    ':promo_credit'         => 0,
                    ':shipping_amount'      => $amt,
                    ':other_province_amount'=> (float) ($row['other_province_amount'] ?? 0),
                    ':bs9_province_amount'  => (float) ($row['bs9_province_amount'] ?? 0),
                    ':deduction_rate'       => $deductionRate,
                    ':deduction_amount'     => $ded,
                    ':net_after_deduction'  => $net,
                    ':payable_to_bs'        => $net,
                    ':source_ref'           => $row['record_no'] . '-' . ($row['line_no'] ?? ''),
                    ':notes'                => trim(($row['store_name'] ?? '') . ' ' . ($row['notes'] ?? '')),
                ]);
            }
            recalculateCustomerLedger($pdo, $customerId, $openingBalance);
            $_SESSION['customer_ledger_message'] = 'ดึงข้อมูลจากสมุดบันทึก ' . count($jrows) . ' รายการเรียบร้อยแล้ว';
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['customer_ledger_error'] = $e instanceof RuntimeException ? $e->getMessage() : 'บันทึกข้อมูลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
    }

    header('Location: ' . customerLedgerUrl($customerId));
    exit;
}

recalculateCustomerLedger($pdo, $customerId, $openingBalance);

$where = ['customer_id = :customer_id'];
$params = [':customer_id' => $customerId];
if ($filterFrom !== '') {
    $where[] = 'entry_date >= :from_date';
    $params[':from_date'] = $filterFrom;
}
if ($filterTo !== '') {
    $where[] = 'entry_date <= :to_date';
    $params[':to_date'] = $filterTo;
}
$ledgerStmt = $pdo->prepare('SELECT * FROM customer_accounting_ledger WHERE ' . implode(' AND ', $where) . ' ORDER BY entry_date ASC, id ASC');
$ledgerStmt->execute($params);
$ledgerRows = $ledgerStmt->fetchAll(PDO::FETCH_ASSOC);

$totalCredit        = array_sum(array_column($ledgerRows, 'credit_topup'));
$totalPromo         = array_sum(array_column($ledgerRows, 'promo_credit'));
$totalShipping      = array_sum(array_column($ledgerRows, 'shipping_amount'));
$totalOtherProvince = array_sum(array_column($ledgerRows, 'other_province_amount'));
$totalBs9Province   = array_sum(array_column($ledgerRows, 'bs9_province_amount'));
$totalDeduction = array_sum(array_column($ledgerRows, 'deduction_amount'));
$totalNet = array_sum(array_column($ledgerRows, 'net_after_deduction'));
$totalPayable = array_sum(array_column($ledgerRows, 'payable_to_bs'));
$latestBalance = $ledgerRows ? (float) end($ledgerRows)['balance'] : $openingBalance;
reset($ledgerRows);
$linePreviewText = buildLedgerMessage($customer['branch_name'], $openingBalance, $ledgerRows, $filterFrom, $filterTo);

$page_title = 'สมุดบัญชีลูกค้า';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบบัญชี</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        .ledger-page .ledger-toolbar { display:flex; justify-content:space-between; gap:1rem; align-items:flex-start; border-bottom:1px solid var(--border-color); padding-bottom:1rem; margin-bottom:1rem; }
        .ledger-page h1 { margin:0; font-size:1.75rem; font-weight:800; }
        .ledger-page .toolbar-actions { display:flex; gap:.5rem; flex-wrap:wrap; justify-content:flex-end; }
        .ledger-page .ledger-card { border:1px solid var(--border-color); border-radius:.35rem; background:var(--bg-card); box-shadow:0 2px 8px rgba(0,0,0,.08); }
        .ledger-page .ledger-table { min-width:1280px; margin-bottom:0; }
        .ledger-page .ledger-table th { background:#fff7b8; color:#111827; text-align:center; border:1px solid #222; white-space:nowrap; }
        .ledger-page .ledger-table td { border:1px solid #222; background:#fff; vertical-align:middle; }
        .ledger-page .ledger-table tfoot td { font-weight:800; background:#fff; border-top:2px solid #111; }
        .ledger-page .money { text-align:right; font-variant-numeric:tabular-nums; }
        .ledger-page .red-money { color:#e11d48; }
        .ledger-page .opening-row td { background:#dfe9c4; font-weight:800; }
        .ledger-page .form-control, .ledger-page .form-select { min-height:2.45rem; }
        @media print {
            @page { size: A4 landscape; margin: 8mm 10mm; }
            body { background: #fff !important; font-family: 'Kanit', sans-serif !important; }

            .sidebar-nav, .top-navbar-header-mobile, .navbar,
            .no-print, .toolbar-actions, footer,
            .ledger-toolbar, .row.g-3, .ledger-card:not(:last-child),
            #loadingOverlay { display:none !important; }

            html, body, .main-content-pusher, .main-container {
                margin: 0 !important; padding: 0 !important;
                max-width: 100% !important; min-height: 0 !important;
                height: auto !important; overflow: visible !important;
            }

            .ledger-page .ledger-card {
                box-shadow: none !important; border: 0 !important;
                border-radius: 0 !important;
            }

            /* header */
            .ledger-page .ledger-card .text-center.py-3 {
                padding: 4px 0 6px !important;
                border-bottom: 2px solid #222 !important;
                margin-bottom: 4px !important;
            }

            /* table */
            .ledger-page .ledger-table {
                width: 100% !important;
                min-width: 0 !important;
                font-size: 9pt !important;
                border-collapse: collapse !important;
                table-layout: fixed;
            }
            .ledger-page .ledger-table th {
                font-size: 8.5pt !important;
                padding: 3px 4px !important;
                white-space: nowrap;
                background: #fff7b8 !important;
                color: #111827 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .ledger-page .ledger-table td {
                font-size: 9pt !important;
                padding: 2px 4px !important;
                background: #fff !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .ledger-page .ledger-table tfoot td {
                border-top: 2px solid #111 !important;
                font-size: 9pt !important;
                padding: 3px 4px !important;
                font-weight: 800 !important;
            }
            .ledger-page .opening-row td {
                background: #dfe9c4 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .ledger-page .red-money { color: #e11d48 !important; }
            .table-responsive { overflow: visible !important; }
        }
        @media (max-width: 767.98px) {
            .ledger-page .ledger-toolbar { flex-direction:column; }
            .ledger-page .toolbar-actions { justify-content:flex-start; }
        }
        /* ตัวสลับลูกค้า (ค้นหา + dropdown) */
        .cust-switch { position:relative; }
        .cust-switch input { min-width:220px; height:38px; }
        .cust-switch-results {
            position:absolute; top:calc(100% + 4px); left:0; right:0; z-index:120;
            background:var(--bg-card); border:1px solid var(--border-color); border-radius:8px;
            box-shadow:0 8px 28px rgba(0,0,0,.18); max-height:320px; overflow-y:auto; display:none;
        }
        .cust-switch-results.open { display:block; }
        .cust-switch-item {
            display:block; width:100%; text-align:left; padding:.5rem .75rem; border:none;
            background:none; cursor:pointer; font-size:.86rem; color:var(--text-primary);
            border-bottom:1px solid var(--border-color);
        }
        .cust-switch-item:last-child { border-bottom:none; }
        .cust-switch-item:hover, .cust-switch-item.active { background:var(--bg-hover); }
        .cust-switch-item .cs-code { color:var(--text-muted); font-size:.78rem; }
        .cust-switch-empty { padding:.55rem .75rem; font-size:.82rem; color:var(--text-muted); }
    </style>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
</head>
<body>
    <?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
    <div class="main-content-pusher">
        <main class="main-container main-container-fluid ledger-page">
            <div class="ledger-toolbar">
                <div>
                    <h1><i class="fas fa-book-open"></i> <?php echo htmlspecialchars($customer['branch_name']); ?></h1>
                    <div class="text-muted mt-1">
                        รหัสสาขา: <?php echo htmlspecialchars($customer['branch_code'] ?: '-'); ?>
                        <?php if (!empty($customer['center_code'])): ?>
                            | ศูนย์ BS: <?php echo htmlspecialchars($customer['center_code'] . ' - ' . $customer['center_name']); ?>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="toolbar-actions no-print">
                    <div class="cust-switch">
                        <input type="text" id="custSwitchInput" class="form-control" autocomplete="off"
                               placeholder="🔍 สลับลูกค้า (ชื่อ/รหัส)">
                        <div id="custSwitchResults" class="cust-switch-results"></div>
                    </div>
                    <a href="<?php echo BASE_URL; ?>pages/accounting/accounting_customers.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> ย้อนกลับ</a>
                    <a href="<?php echo BASE_URL; ?>pages/accounting/accounting_customers.php" class="btn btn-danger"><i class="fas fa-list"></i> ข้อมูลลูกค้า</a>
                    <a href="<?php echo BASE_URL; ?>pages/customer_details.php?id=<?php echo $customerId; ?>" class="btn btn-danger"><i class="fas fa-user"></i> โปรไฟล์ลูกค้า</a>
                    <button type="button" class="btn btn-primary" onclick="window.print()"><i class="fas fa-print"></i> พิมพ์</button>
                    <button type="button" class="btn btn-success" onclick="document.getElementById('rebuildJournalForm').submit()" title="ดึงข้อมูลจากประวัติรายการ (journal) ทั้งหมดของลูกค้านี้">
                        <i class="fas fa-robot"></i> ดึงข้อมูลอัตโนมัติ
                    </button>
                    <form id="rebuildJournalForm" method="POST" style="display:none;">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                        <input type="hidden" name="rebuild_journal" value="1">
                    </form>
                    <button type="button" class="btn btn-success" id="btnCopySummary" onclick="copySummary()">
                        <i class="fas fa-copy"></i> คัดลอกสรุป
                    </button>
                </div>
            </div>

            <?php if ($message): ?><div class="alert alert-success no-print"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-danger no-print"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

            <div class="row g-3 no-print mb-3">
                <div class="col-lg-4">
                    <div class="ledger-card p-3 h-100">
                        <h5 class="mb-3"><i class="fas fa-sliders-h"></i> ตั้งค่าสมุดบัญชี</h5>
                        <form method="POST" class="row g-2">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                            <div class="col-md-6">
                                <label class="form-label">ยอดยกมา</label>
                                <input type="number" step="0.01" name="opening_balance" class="form-control" value="<?php echo htmlspecialchars((string) $openingBalance); ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">หักค่าขนส่ง (%)</label>
                                <input type="number" step="0.01" min="0" max="100" name="deduction_rate" class="form-control" value="<?php echo htmlspecialchars((string) $defaultDeductionRate); ?>">
                            </div>
                            <div class="col-12 d-grid">
                                <button type="submit" name="save_settings" class="btn btn-secondary"><i class="fas fa-save"></i> บันทึกตั้งค่า</button>
                            </div>
                        </form>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="ledger-card p-3 h-100">
                        <h5 class="mb-3"><i class="fas fa-plus-circle"></i> เพิ่มรายการ</h5>
                        <form method="POST" class="row g-2">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                            <div class="col-md-2">
                                <label class="form-label">วันที่</label>
                                <input type="date" name="entry_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">เติมเครดิต</label>
                                <input type="number" step="0.01" name="credit_topup" class="form-control" value="0.00">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">แถมโปร</label>
                                <input type="number" step="0.01" name="promo_credit" class="form-control" value="0.00">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">ต่างจังหวัด</label>
                                <input type="number" step="0.01" name="other_province_amount" class="form-control" value="0.00">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">9 จังหวัด BS</label>
                                <input type="number" step="0.01" name="bs9_province_amount" class="form-control" value="0.00">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">หัก %</label>
                                <input type="number" step="0.01" min="0" max="100" name="deduction_rate" class="form-control" value="<?php echo htmlspecialchars((string) $defaultDeductionRate); ?>">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">หมายเหตุ</label>
                                <input type="text" name="notes" class="form-control">
                            </div>
                            <div class="col-12 d-flex justify-content-end">
                                <button type="submit" name="add_entry" class="btn btn-success"><i class="fas fa-plus"></i> เพิ่มรายการ</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="ledger-card mb-3 no-print">
                <div class="p-3">
                    <form method="GET" class="row g-2 align-items-end">
                        <input type="hidden" name="customer_id" value="<?php echo $customerId; ?>">
                        <div class="col-md-3">
                            <label class="form-label">ตั้งแต่วันที่</label>
                            <input type="date" name="from" class="form-control" value="<?php echo htmlspecialchars($filterFrom); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">ถึงวันที่</label>
                            <input type="date" name="to" class="form-control" value="<?php echo htmlspecialchars($filterTo); ?>">
                        </div>
                        <div class="col-md-2 d-grid">
                            <button class="btn btn-danger" type="submit"><i class="fas fa-filter"></i> กรองข้อมูล</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="ledger-card">
                <div class="text-center py-3">
                    <img src="<?php echo BASE_URL; ?>images/logo.png" alt="BS Express" style="height:42px; width:auto; margin-right:1rem;">
                    <strong style="font-size:1.45rem;">BS-<?php echo htmlspecialchars($customer['branch_name']); ?></strong>
                </div>
                <div class="table-responsive">
                    <table class="table ledger-table">
                        <thead>
                            <tr>
                                <th>ลำดับ</th>
                                <th>วัน/เดือน/ปี</th>
                                <th>เติมเครดิต</th>
                                <th>แถมโปร</th>
                                <th>ต่างจังหวัด</th>
                                <th>9 จังหวัด BS</th>
                                <th>หัก <?php echo formatMoney($defaultDeductionRate); ?>%</th>
                                <th>ยอดหลังหัก %</th>
                                <th>ยอดจ่าย BS</th>
                                <th>ยอดคงเหลือ</th>
                                <th class="no-print">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr class="opening-row">
                                <td colspan="9" class="text-end">ยอดยกมา</td>
                                <td class="money"><?php echo formatMoney($openingBalance); ?></td>
                                <td class="no-print"></td>
                            </tr>
                            <?php if (empty($ledgerRows)): ?>
                                <tr><td colspan="11" class="text-center p-4 text-muted">ยังไม่มีรายการสมุดบัญชีลูกค้า</td></tr>
                            <?php else: ?>
                                <?php foreach ($ledgerRows as $index => $row): ?>
                                    <tr>
                                        <td class="text-center"><?php echo $index + 1; ?></td>
                                        <td class="text-center"><?php echo htmlspecialchars(date('j/n/Y', strtotime($row['entry_date']))); ?></td>
                                        <td class="money"><?php echo $row['credit_topup'] > 0 ? formatMoney($row['credit_topup']) : '-'; ?></td>
                                        <td class="money"><?php echo $row['promo_credit'] > 0 ? formatMoney($row['promo_credit']) : '-'; ?></td>
                                        <td class="money"><?php echo $row['other_province_amount'] > 0 ? formatMoney($row['other_province_amount']) : '-'; ?></td>
                                        <td class="money"><?php echo $row['bs9_province_amount'] > 0 ? formatMoney($row['bs9_province_amount']) : '-'; ?></td>
                                        <td class="money red-money"><?php echo $row['deduction_amount'] > 0 ? formatMoney($row['deduction_amount']) : '-'; ?></td>
                                        <td class="money"><?php echo $row['net_after_deduction'] > 0 ? formatMoney($row['net_after_deduction']) : '-'; ?></td>
                                        <td class="money"><?php echo $row['payable_to_bs'] > 0 ? formatMoney($row['payable_to_bs']) : '-'; ?></td>
                                        <td class="money"><?php echo formatMoney($row['balance']); ?></td>
                                        <td class="text-center no-print">
                                            <form method="POST" onsubmit="return confirm('ลบรายการนี้?');" style="display:inline;">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                                <input type="hidden" name="entry_id" value="<?php echo (int) $row['id']; ?>">
                                                <button type="submit" name="delete_entry" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="2" class="text-center">ยอดรวม</td>
                                <td class="money"><?php echo formatMoney($totalCredit); ?></td>
                                <td class="money"><?php echo formatMoney($totalPromo); ?></td>
                                <td class="money"><?php echo formatMoney($totalOtherProvince); ?></td>
                                <td class="money"><?php echo formatMoney($totalBs9Province); ?></td>
                                <td class="money red-money"><?php echo formatMoney($totalDeduction); ?></td>
                                <td class="money"><?php echo formatMoney($totalNet); ?></td>
                                <td class="money"><?php echo formatMoney($totalPayable); ?></td>
                                <td class="money"><?php echo formatMoney($latestBalance); ?></td>
                                <td class="no-print"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </main>
        <?php include __DIR__ . '/../../includes/_footer.php'; ?>
    </div>

    <div id="copyToast" style="position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;display:none;min-width:260px;">
        <div class="alert alert-success shadow mb-0 py-2 px-3" style="font-size:.9rem;">
            <i class="fas fa-check-circle me-1"></i> <span id="copyToastMsg">เสร็จแล้ว</span>
        </div>
    </div>
    <script>
    function showToast(msg, ms) {
        document.getElementById('copyToastMsg').textContent = msg;
        const t = document.getElementById('copyToast');
        t.style.display = 'block';
        setTimeout(() => { t.style.display = 'none'; }, ms || 3000);
    }
    function downloadCanvas(canvas, name) {
        const a = document.createElement('a');
        a.href = canvas.toDataURL('image/png');
        a.download = name;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        showToast('บันทึกรูปภาพแล้ว — แนบใน LINE ได้เลย');
    }
    async function copySummary() {
        const btn = document.getElementById('btnCopySummary');
        const origHtml = btn.innerHTML;

        // หา ledger-card สุดท้าย (ตาราง)
        const cards = document.querySelectorAll('.ledger-card');
        const target = cards[cards.length - 1];

        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังสร้างรูป...';
        btn.disabled = true;

        try {
            const canvas = await html2canvas(target, {
                scale: 2,
                backgroundColor: '#ffffff',
                useCORS: true,
                logging: false,
            });

            const filename = 'สมุดบัญชี-<?php echo htmlspecialchars($customer['branch_name']); ?>.png';

            // ลอง copy รูปเข้า clipboard (ต้องใช้ HTTPS)
            if (navigator.clipboard && window.ClipboardItem) {
                canvas.toBlob(async (blob) => {
                    try {
                        await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
                        showToast('คัดลอกรูปแล้ว — วางใน LINE ได้เลย');
                    } catch {
                        downloadCanvas(canvas, filename);
                    }
                }, 'image/png');
            } else {
                // HTTP / browser ไม่รองรับ → ดาวน์โหลดแทน
                downloadCanvas(canvas, filename);
            }
        } catch (e) {
            showToast('เกิดข้อผิดพลาด: ' + e.message, 4000);
        } finally {
            setTimeout(() => {
                btn.innerHTML = origHtml;
                btn.disabled = false;
            }, 1200);
        }
    }

    // ── ตัวสลับลูกค้า: พิมพ์ชื่อ/รหัส → เลือก → กระโดดไปสมุดบัญชีลูกค้าคนนั้น ──
    (function () {
        const input = document.getElementById('custSwitchInput');
        const box   = document.getElementById('custSwitchResults');
        if (!input || !box) return;
        const BASE = '<?php echo BASE_URL; ?>';
        let timer = null, items = [], active = -1;

        function close() { box.classList.remove('open'); box.innerHTML = ''; active = -1; }
        function go(id) { window.location.href = BASE + 'pages/accounting/customer_ledger.php?customer_id=' + id; }

        function render() {
            if (!items.length) { box.innerHTML = '<div class="cust-switch-empty">ไม่พบลูกค้า</div>'; box.classList.add('open'); return; }
            box.innerHTML = items.map((s, i) => {
                const d = s.data || {};
                const name = (d.branch_name || s.value || '').replace(/</g, '&lt;');
                const code = (d.branch_code || '-').replace(/</g, '&lt;');
                return `<button type="button" class="cust-switch-item${i === active ? ' active' : ''}" data-id="${d.id}">
                          ${name} <span class="cs-code">(${code})</span>
                        </button>`;
            }).join('');
            box.classList.add('open');
            box.querySelectorAll('.cust-switch-item').forEach(el => {
                el.addEventListener('click', () => go(el.dataset.id));
            });
        }

        input.addEventListener('input', function () {
            const q = this.value.trim();
            clearTimeout(timer);
            if (q.length < 2) { close(); return; }
            timer = setTimeout(() => {
                fetch(BASE + 'api/search_customers.php?query=' + encodeURIComponent(q))
                    .then(r => r.json())
                    .then(d => { items = d.suggestions || []; active = -1; render(); })
                    .catch(() => close());
            }, 250);
        });

        input.addEventListener('keydown', function (e) {
            if (!box.classList.contains('open')) return;
            if (e.key === 'ArrowDown') { e.preventDefault(); active = Math.min(active + 1, items.length - 1); render(); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); active = Math.max(active - 1, 0); render(); }
            else if (e.key === 'Enter' && active >= 0 && items[active]) { e.preventDefault(); go(items[active].data.id); }
            else if (e.key === 'Escape') { close(); }
        });

        document.addEventListener('click', function (e) {
            if (!e.target.closest('.cust-switch')) close();
        });
    })();
    </script>
</body>
</html>
