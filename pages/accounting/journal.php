<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';
require_once __DIR__ . '/../../includes/journal_workflow.php';
require_once __DIR__ . '/../../services/InputHelpers.php';
require_once __DIR__ . '/../../services/JournalService.php';
requireLogin();

$currentUser = getCurrentUser();
$currentUserName = $currentUser['fullname'] ?? $currentUser['name'] ?? $_SESSION['user_name'] ?? ('User ' . ($_SESSION['user_id'] ?? '-'));

$page_title = 'ระบบบันทึกบัญชีรับ-จ่าย';
$pdo = getPDO();
$csrf_token = generateCsrfToken();
$wfRole = jwCurrentRole(); // บทบาท workflow ของผู้ใช้ปัจจุบัน (branch/accounting) สำหรับปุ่มในประวัติ
$message = $_SESSION['journal_message'] ?? '';
$error = $_SESSION['journal_error'] ?? '';
unset($_SESSION['journal_message'], $_SESSION['journal_error']);

$selectedCenterId = max(0, (int) ($_GET['filter_center_id'] ?? 0));
$filterFrom = trim($_GET['filter_from'] ?? '');
$filterTo = trim($_GET['filter_to'] ?? '');
$searchTerm = trim($_GET['search'] ?? '');
$loadId = max(0, (int) ($_GET['load_id'] ?? 0));

$receivedRows = [];
$paymentRows = [];
$loadedRecord = null;

// Load existing record for view/edit
if ($loadId > 0 && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $recStmt = $pdo->prepare('SELECT r.*, c.center_code, c.center_name FROM journal_reconciliation r LEFT JOIN accounting_centers c ON r.center_id = c.id WHERE r.id = :id');
    $recStmt->execute([':id' => $loadId]);
    $loadedRecord = $recStmt->fetch(PDO::FETCH_ASSOC);
    if ($loadedRecord) {
        $rrStmt = $pdo->prepare('SELECT * FROM journal_reconciliation_received WHERE reconciliation_id = :id ORDER BY line_no');
        $rrStmt->execute([':id' => $loadId]);
        foreach ($rrStmt->fetchAll(PDO::FETCH_ASSOC) as $rr) {
            $receivedRows[] = [
                'category'       => $rr['account_category'] ?? '',
                'description'    => $rr['description'] ?? '',
                'customer_id'    => (int) ($rr['customer_id'] ?? 0),
                'item_date'      => $rr['item_date'] ?? '',
                'amount'         => (float) ($rr['amount'] ?? 0),
                'origin_collect'        => (float) ($rr['origin_collect'] ?? 0),
                'dest_collect'          => (float) ($rr['dest_collect'] ?? 0),
                'other_province_amount' => (float) ($rr['other_province_amount'] ?? 0),
                'bs9_province_amount'   => (float) ($rr['bs9_province_amount'] ?? 0),
                'cash_amount'    => (float) ($rr['cash_amount'] ?? 0),
                'other_amount'   => (float) ($rr['other_amount'] ?? 0),
                'cod_amount'     => (float) ($rr['cod_amount'] ?? 0),
                'promo_amount'   => (float) ($rr['promo_amount'] ?? 0),
                'credit_amount'  => (float) ($rr['credit_amount'] ?? 0),
                'transfer_2020'  => (float) ($rr['transfer_2020'] ?? 0),
                'notes'          => $rr['notes'] ?? '',
                'slip_path'      => $rr['slip_path'] ?? '',
            ];
        }
        $rpStmt = $pdo->prepare('SELECT * FROM journal_reconciliation_payments WHERE reconciliation_id = :id ORDER BY line_no');
        $rpStmt->execute([':id' => $loadId]);
        foreach ($rpStmt->fetchAll(PDO::FETCH_ASSOC) as $rp) {
            $paymentRows[] = [
                'payment_type'   => $rp['payment_type'] ?? '',
                'item_description' => $rp['item_description'] ?? '',
                'payee'          => $rp['payee'] ?? '',
                'item_date'      => $rp['item_date'] ?? '',
                'amount'         => (float) ($rp['amount'] ?? 0),
                'withholding_tax'=> (float) ($rp['withholding_tax'] ?? 0),
                'notes'          => $rp['notes'] ?? '',
                'proof_path'     => $rp['proof_path'] ?? '',
            ];
        }
        $selectedCenterId = (int) ($loadedRecord['center_id'] ?? 0);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['journal_error'] = 'การส่งข้อมูลไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
        header('Location: ' . BASE_URL . 'pages/accounting/journal.php');
        exit;
    }

    if (isset($_POST['action']) && $_POST['action'] === 'delete') {
        $delId = max(0, (int) ($_POST['del_id'] ?? 0));
        if ($delId > 0) {
            $delError = null;
            if (deleteJournalReconciliation($pdo, $delId, $wfRole, $delError)) {
                $_SESSION['journal_message'] = 'ลบรายการเรียบร้อยแล้ว';
            } else {
                $_SESSION['journal_error'] = $delError ?: 'ลบรายการไม่สำเร็จ';
            }
        }
        header('Location: ' . BASE_URL . 'pages/accounting/journal.php');
        exit;
    }

    $saveError = null;
    $insertedId = saveJournalReconciliation($pdo, $_POST, $_FILES, $_SESSION['user_id'] ?? null, $saveError);
    if ($insertedId !== null) {
        $recStmt = $pdo->prepare('SELECT record_no FROM journal_reconciliation WHERE id = ?');
        $recStmt->execute([$insertedId]);
        $recordNo = $recStmt->fetchColumn() ?: 'N/A';
        
        $ledgerCountStmt = $pdo->prepare('SELECT COUNT(*) FROM customer_accounting_ledger WHERE source = "journal" AND source_ref LIKE ?');
        $ledgerCountStmt->execute([$recordNo . '%']);
        $ledgerInsertedCount = (int) $ledgerCountStmt->fetchColumn();

        $_SESSION['journal_message'] = 'บันทึกรายงานเรียบร้อยแล้ว เลขที่ ' . $recordNo;
        if ($ledgerInsertedCount > 0) {
            $_SESSION['journal_message'] .= ' และลงสมุดบัญชีลูกค้า ' . $ledgerInsertedCount . ' รายการ';
        }
    } else {
        $_SESSION['journal_error'] = $saveError ?: 'บันทึกรายงานไม่สำเร็จ';
    }
    header('Location: ' . BASE_URL . 'pages/accounting/journal.php');
    exit;
}


$centerOptions = $pdo->query('SELECT id, center_code, center_name FROM accounting_centers WHERE status = "active" AND deleted_at IS NULL ORDER BY center_code COLLATE NOCASE ASC')->fetchAll(PDO::FETCH_ASSOC);
$chartAccountsIncome = $pdo->query("SELECT id, account_code, account_group, description FROM chart_of_accounts WHERE category = 'รายรับ' AND status = 'active' ORDER BY account_code ASC")->fetchAll(PDO::FETCH_ASSOC);
$accountingCustomerOptions = $pdo->query(
    "SELECT c.id, c.branch_code, c.branch_name, c.contact_name, cap.rc_code
     FROM customers c
     LEFT JOIN customer_accounting_profiles cap ON cap.customer_id = c.id
     ORDER BY c.id DESC
     LIMIT 2000"
)->fetchAll(PDO::FETCH_ASSOC);
$historyStmt = $pdo->prepare(
    'SELECT r.id,
        r.record_no,
        r.record_date,
        r.submitted_date,
        r.status,
        r.return_reason,
        r.is_balanced,
        r.balance_difference,
        c.center_code,
        c.center_name,
        COALESCE(rr_tot.total_received, 0) AS total_received,
        COALESCE(rr_tot.cash_received, 0) AS cash_received,
        COALESCE(rp_tot.total_paid, 0) AS total_paid
     FROM journal_reconciliation r
     LEFT JOIN accounting_centers c ON r.center_id = c.id
     LEFT JOIN (
         SELECT reconciliation_id,
             SUM(cash_amount + other_amount + promo_amount + credit_amount + transfer_2020) AS total_received,
             SUM(cash_amount + other_amount) AS cash_received
         FROM journal_reconciliation_received
         GROUP BY reconciliation_id
     ) rr_tot ON rr_tot.reconciliation_id = r.id
     LEFT JOIN (
         SELECT reconciliation_id, SUM(total_paid) AS total_paid
         FROM journal_reconciliation_payments
         GROUP BY reconciliation_id
     ) rp_tot ON rp_tot.reconciliation_id = r.id
     WHERE COALESCE(r.status, "draft") <> "deleted"'
);
$params = [];
$where = '';
if ($selectedCenterId > 0) {
    $where .= ' AND r.center_id = :filter_center_id';
    $params[':filter_center_id'] = $selectedCenterId;
}
if ($filterFrom !== '') {
    $where .= ' AND r.record_date >= :filter_from';
    $params[':filter_from'] = $filterFrom;
}
if ($filterTo !== '') {
    $where .= ' AND r.record_date <= :filter_to';
    $params[':filter_to'] = $filterTo;
}
if ($searchTerm !== '') {
    $where .= ' AND (
        c.center_code LIKE :search OR
        c.center_name LIKE :search
    )';
    $params[':search'] = '%' . $searchTerm . '%';
}
$historyQuery = $historyStmt->queryString . $where . ' GROUP BY r.id ORDER BY r.record_date DESC, r.id DESC LIMIT 50';
$historyStmt = $pdo->prepare($historyQuery);
$historyStmt->execute($params);
$historyRecords = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

$initialReceivedData = json_encode($receivedRows, JSON_UNESCAPED_UNICODE);
$initialPaymentData = json_encode($paymentRows, JSON_UNESCAPED_UNICODE);
$filterCenterId = $selectedCenterId;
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
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/journal.css">
</head>
<body>
    <?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
    <div class="page-container">
        <form method="POST" enctype="multipart/form-data" id="journalForm" class="journal-shell">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="record_date" value="<?php echo date('Y-m-d'); ?>">

            <div class="print-header">
                <div class="ph-left">
                    <div class="ph-company">BS Express</div>
                    <div class="ph-title">รายงานรับ-จ่าย &ndash; <span id="printBranchName">-</span></div>
                    <div class="ph-rec-no" id="printRecordNoWrap" style="display:none;">เลขที่: <strong id="printRecordNo"></strong></div>
                </div>
                <div class="ph-right">
                    <div class="ph-meta">วันที่ทำส่งยอด</div>
                    <div class="ph-meta-date" id="printReportDate">-</div>
                </div>
            </div>

            <div class="page-header no-print">
                <div>
                    <div class="eyebrow"><i class="fas fa-receipt"></i> ระบบบัญชีธุรกิจขนส่ง</div>
                    <h1>บันทึกบัญชีรับ-จ่ายรายวัน</h1>
                    <p class="text-muted">คำนวณเงินสดคงเหลือจากรับเงินสด (รวม COD) ลบ รายจ่ายทั้งหมด</p>
                </div>
                <div class="header-controls">
                    <select name="center_id" class="form-select">
                        <option value="">เลือกสาขา</option>
                        <?php foreach ($centerOptions as $center): ?>
                            <option value="<?php echo (int) $center['id']; ?>"<?php echo (($selectedCenterId === (int) $center['id']) || ((int) ($_POST['center_id'] ?? 0) === (int) $center['id'])) ? ' selected' : ''; ?>>
                                <?php echo htmlspecialchars($center['center_code'] . ' - ' . $center['center_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php
                        $formDate   = $loadedRecord['submitted_date'] ?? ($_POST['submitted_date'] ?? date('Y-m-d'));
                        $formStatus = $loadedRecord['status'] ?? ($_POST['status'] ?? 'draft');
                        $formDesc   = $loadedRecord['description'] ?? ($_POST['description'] ?? '');
                    ?>
                    <input type="date" name="submitted_date" class="form-control" value="<?php echo htmlspecialchars($formDate); ?>" required>
                    <?php // สถานะจัดการผ่าน workflow (ปุ่มในประวัติ) แล้ว — บันทึกจากหน้านี้สร้างรายการใหม่เป็น "ร่าง" เสมอ ?>
                    <input type="hidden" name="status" value="draft">
                    <span style="align-self:center; display:inline-flex; align-items:center; gap:.4rem;">
                        <?php if ($loadedRecord): ?>
                            <?php echo jwStatusBadge($loadedRecord['status'] ?? 'draft'); ?>
                            <small style="color:#64748b;">(บันทึก = สร้างรายการใหม่เป็นร่าง)</small>
                        <?php else: ?>
                            <span class="status-badge draft">🔵 ร่าง (บันทึกเป็นแบบร่าง)</span>
                        <?php endif; ?>
                    </span>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> บันทึก</button>
                    <textarea name="description" class="form-control" rows="1" placeholder="หมายเหตุ" style="grid-column: 1 / -1;"><?php echo htmlspecialchars($formDesc); ?></textarea>
                    <input type="hidden" value="<?php echo htmlspecialchars($currentUserName); ?>">
                </div>
            </div>

            <?php if ($error): ?><div class="alert-negative no-print"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
            <?php if ($message): ?><div class="alert-success no-print"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>

            <div id="negativeAlert" class="alert-negative no-print" style="display:none;"></div>

            <div class="summary-grid no-print">
                <div class="summary-card summary-system"><span class="title">ยอดในระบบ</span><strong id="summary-system">0.00</strong></div>
                <div class="summary-card summary-cash"><span class="title">รับเงินสด</span><strong id="summary-cash-in-hand">0.00</strong></div>
                <div class="summary-card summary-credit"><span class="title">รับผ่านโอน/เครดิต</span><strong id="summary-credit-income">0.00</strong></div>
                <div class="summary-card summary-income"><span class="title">รวมรับทั้งหมด</span><strong id="summary-total-received">0.00</strong></div>
                <div class="summary-card summary-expense"><span class="title">รวมรายจ่าย</span><strong id="summary-total-paid">0.00</strong></div>
                <div class="summary-card summary-balance" id="summaryBalanceCard"><span class="title">เงินสดคงเหลือ</span><strong id="summary-balance">0.00</strong></div>
            </div>

            <div class="toolbar no-print">
                <div style="position:relative;">
                    <i class="fas fa-search" style="position:absolute; left:1rem; top:.8rem; color:#94a3b8;"></i>
                    <input type="search" id="journalSearch" class="form-control" placeholder="ค้นหารายการ ชื่อ วันที่ หมายเหตุ..." style="padding-left:2.5rem;">
                </div>
                <div class="toolbar-actions">
                    <a href="<?php echo BASE_URL; ?>pages/accounting/import_parcel_file.php" class="btn btn-secondary"><i class="fas fa-file-import"></i> นำเข้าไฟล์พัสดุ</a>
                    <button type="button" class="btn btn-secondary" id="exportCsv"><i class="fas fa-file-csv"></i> Export CSV</button>
                    <button type="button" class="btn btn-secondary" onclick="window.print();"><i class="fas fa-print"></i> พิมพ์</button>
                    <button type="button" class="btn btn-ghost" id="clearDraft">ล้างแบบร่าง</button>
                </div>
            </div>

            <div class="tabbar no-print" role="tablist">
                <button type="button" class="btn btn-active" data-tab="all">ทั้งหมด</button>
                <button type="button" class="btn btn-ghost" data-tab="income">รับเงิน</button>
                <button type="button" class="btn btn-ghost" data-tab="expense">จ่ายเงิน</button>
                <button type="button" class="btn btn-ghost" data-tab="cash">เงินสด</button>
            </div>

            <div class="print-layout">
                <section class="section-card" data-tab-panel="income">
                    <div class="section-header">
                        <h2 class="income-title">รายการรับเงิน</h2>
                        <div class="section-actions no-print">
                            <button type="button" class="btn btn-secondary" id="importQuickwinBtn"><i class="fas fa-file-excel"></i> นำเข้าจาก Quickwin</button>
                            <button type="button" class="btn btn-primary" id="addReceivedRow"><i class="fas fa-plus"></i> เพิ่มรายการรับเงิน</button>
                        </div>
                    </div>
                    <div class="table-responsive print-table">
                        <table class="journal-table" id="receivedTable">
                            <thead>
                                <tr>
                                    <th class="col-num print-hide">#</th>
                                    <th>หมวดบัญชี</th>
                                    <th>รายละเอียด</th>
                                    <th class="print-hide">ลูกค้าบัญชี</th>
                                    <th class="compact">วันที่</th>
                                    <th class="text-right col-amt">ยอดในระบบ</th>
                                    <th class="text-right col-amt col-print-hide" title="เก็บเงินต้นทาง">ต้นทาง</th>
                                    <th class="text-right col-amt col-print-hide" title="เก็บเงินปลายทาง">ปลายทาง</th>
                                    <th class="text-right col-amt col-print-hide" title="ต่างจังหวัด">ต่างจังหวัด</th>
                                    <th class="text-right col-amt col-print-hide" title="9 จังหวัด BS">9 จว.BS</th>
                                    <th class="text-right col-amt">รับเงินสด</th>
                                    <th class="text-right col-amt print-hide income-col-show">รายได้อื่น</th>
                                    <th class="text-right col-amt print-hide income-col-show">หัก COD</th>
                                    <th class="text-right col-amt print-hide income-col-show">เติมโปร</th>
                                    <th class="text-right col-amt">เครดิต</th>
                                    <th class="text-right col-amt">โอนบัญชี</th>
                                    <th class="text-right col-amt">รวมรับเงิน</th>
                                    <th class="print-hide">แนบไฟล์</th>
                                    <th class="print-hide">หมายเหตุ</th>
                                    <th class="text-center compact print-hide"></th>
                                </tr>
                            </thead>
                            <tbody id="receivedBody"></tbody>
                        </table>
                    </div>
                </section>
                <section class="section-card" data-tab-panel="expense">
                    <div class="section-header">
                        <h2 class="expense-title">รายการจ่ายเงิน</h2>
                        <div class="section-actions no-print">
                            <button type="button" class="btn btn-secondary" id="managePaymentTypesBtn" style="font-size:.82rem;"><i class="fas fa-tags"></i> จัดการประเภท</button>
                            <button type="button" class="btn btn-primary" id="addPaymentRow"><i class="fas fa-plus"></i> เพิ่มรายการจ่าย</button>
                        </div>
                    </div>
                    <div class="table-responsive print-table">
                        <table class="journal-table" id="paymentTable">
                            <thead>
                                <tr>
                                    <th class="col-num print-hide">#</th>
                                    <th style="min-width:110px;">ประเภท</th>
                                    <th style="min-width:120px;">สาขา/ประเภท</th>
                                    <th>รายการ / ชื่อผู้รับเงิน</th>
                                    <th class="compact">วันที่</th>
                                    <th class="text-right col-amt">จำนวนเงิน</th>
                                    <th class="text-right col-amt">หัก ณ ที่จ่าย</th>
                                    <th class="text-right col-amt">รวมจ่าย</th>
                                    <th class="print-hide">แนบไฟล์</th>
                                    <th class="print-hide">หมายเหตุ</th>
                                    <th class="text-center compact print-hide"></th>
                                </tr>
                            </thead>
                            <tbody id="paymentBody"></tbody>
                        </table>
                    </div>
                </section>
                <section class="section-card" data-tab-panel="cash">
                    <div class="section-header">
                        <h2 style="color:#0369a1;"><i class="fas fa-coins"></i> สรุปเงินสด</h2>
                    </div>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:1rem; margin-top:1rem;">
                        <div class="summary-card">
                            <span class="title">เก็บเงินต้นทาง</span>
                            <strong id="cash-origin-total">0.00</strong>
                        </div>
                        <div class="summary-card">
                            <span class="title">เก็บเงินปลายทาง</span>
                            <strong id="cash-dest-total">0.00</strong>
                        </div>
                        <div class="summary-card summary-income">
                            <span class="title">รวมเงินสดรับ</span>
                            <strong id="cash-total-in">0.00</strong>
                        </div>
                        <div class="summary-card summary-expense">
                            <span class="title">รวมรายจ่าย</span>
                            <strong id="cash-total-out">0.00</strong>
                        </div>
                        <div class="summary-card summary-balance" id="cashSummaryBalanceCard">
                            <span class="title">เงินสดคงเหลือ</span>
                            <strong id="cash-balance-summary">0.00</strong>
                        </div>
                    </div>
                    <div style="margin-top:1.5rem;">
                        <h3 style="font-size:.92rem; font-weight:600; color:#374151; margin-bottom:.6rem;"><i class="fas fa-table" style="color:#0369a1; margin-right:.35rem;"></i>แยกตามประเภท/สาขา</h3>
                        <div class="table-responsive">
                            <table class="journal-table" style="font-size:.85rem;">
                                <thead>
                                    <tr>
                                        <th>ประเภท/สาขา</th>
                                        <th class="text-right">เก็บต้นทาง</th>
                                        <th class="text-right">เก็บปลายทาง</th>
                                        <th class="text-right">รวมรับ</th>
                                        <th class="text-right">รวมจ่าย</th>
                                        <th class="text-right">คงเหลือ</th>
                                    </tr>
                                </thead>
                                <tbody id="category-breakdown-body"></tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </div>

            <div class="journal-summary-footer print-summary">
                <div class="footer-card" style="background:#fffde7;">
                    <span>เก็บเงินต้นทาง</span>
                    <strong id="footer-origin-collect">0.00</strong>
                </div>
                <div class="footer-card" style="background:#fffde7;">
                    <span>เก็บเงินปลายทาง</span>
                    <strong id="footer-dest-collect">0.00</strong>
                </div>
                <div class="footer-card">
                    <span>รับเงินสด</span>
                    <strong id="footer-cash-received">0.00</strong>
                </div>
                <div class="footer-card" style="opacity:.8;">
                    <span style="font-size:.82em; color:#dc2626;">COD ค้างจ่ายคืน</span>
                    <strong id="footer-cod-payable" style="color:#dc2626;">0.00</strong>
                </div>
                <div class="footer-card">
                    <span>รับผ่านโอน/เครดิต</span>
                    <strong id="footer-transfer-received">0.00</strong>
                </div>
                <div class="footer-card">
                    <span>ยอดเงินในระบบ</span>
                    <strong id="footer-total-received">0.00</strong>
                </div>
                <div class="footer-card">
                    <span>รวมรายจ่าย</span>
                    <strong id="footer-total-paid">0.00</strong>
                </div>
                <div class="footer-card balance">
                    <span>เงินสดคงเหลือจริง</span>
                    <strong id="footer-cash-balance">0.00</strong>
                </div>
            </div>
        </form>

        <form method="GET" class="filter-panel history-card no-print" action="<?php echo BASE_URL; ?>pages/accounting/journal.php">
            <input type="date" name="filter_from" value="<?php echo htmlspecialchars($filterFrom); ?>" class="form-control">
            <input type="date" name="filter_to" value="<?php echo htmlspecialchars($filterTo); ?>" class="form-control">
            <select name="filter_center_id" class="form-select">
                <option value="">ทุกสาขา</option>
                <?php foreach ($centerOptions as $center): ?>
                    <option value="<?php echo (int) $center['id']; ?>"<?php echo $filterCenterId === (int) $center['id'] ? ' selected' : ''; ?>><?php echo htmlspecialchars($center['center_code'] . ' - ' . $center['center_name']); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="search" class="form-control" value="<?php echo htmlspecialchars($searchTerm); ?>" placeholder="ค้นหาประวัติ">
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> กรอง</button>
            <a href="<?php echo BASE_URL; ?>pages/accounting/journal.php" class="btn btn-ghost">รีเซ็ต</a>
        </form>

        <div class="history-card no-print">
            <div class="section-header">
                <h2>ประวัติรายการ</h2>
                <div class="section-actions">
                    <span class="text-muted">แสดงรายการล่าสุด 50 รายการ</span>
                </div>
            </div>
            <?php if (empty($historyRecords)): ?>
                <p class="text-center" style="color:#9ca3af;padding:1rem;">ไม่พบประวัติรายการ</p>
            <?php else: ?>
                <?php
                    // Group records by center
                    $groupedHistory = [];
                    foreach ($historyRecords as $record) {
                        $key = $record['center_code'] . '||' . $record['center_name'];
                        $groupedHistory[$key][] = $record;
                    }
                ?>
                <?php foreach ($groupedHistory as $centerKey => $centerRecords): ?>
                    <?php
                        [$centerCode, $centerName] = explode('||', $centerKey, 2);
                        $grpReceived = array_sum(array_column($centerRecords, 'total_received'));
                        $grpPaid     = array_sum(array_column($centerRecords, 'total_paid'));
                        $grpBalance  = array_sum(array_map(fn($r) => asFloat($r['cash_received']) - asFloat($r['total_paid']), $centerRecords));
                        $grpId = 'hist-' . preg_replace('/[^a-z0-9]/i', '-', $centerCode);
                    ?>
                    <div style="margin-bottom:1.25rem;">
                        <div style="display:flex; align-items:center; justify-content:space-between; padding:.5rem .75rem; background:#f1f5f9; border-radius:.5rem .5rem 0 0; border:1px solid #e2e8f0; cursor:pointer; user-select:none;"
                             onclick="this.nextElementSibling.style.display = this.nextElementSibling.style.display==='none'?'':'none'; this.querySelector('.hist-toggle').textContent = this.nextElementSibling.style.display==='none'?'▶':'▼';">
                            <span style="font-weight:600; font-size:.93rem; color:#1e40af;">
                                <span class="hist-toggle" style="margin-right:.4rem; font-size:.75rem;">▼</span>
                                <?php echo htmlspecialchars($centerCode . ' - ' . $centerName); ?>
                                <span style="font-size:.8rem; color:#64748b; font-weight:400; margin-left:.5rem;">(<?php echo count($centerRecords); ?> รายการ)</span>
                            </span>
                            <span style="display:flex; gap:1.25rem; font-size:.82rem; color:#475569;">
                                <span>รับ <strong style="color:#166534;"><?php echo number_format($grpReceived, 2); ?></strong></span>
                                <span>จ่าย <strong style="color:#991b1b;"><?php echo number_format($grpPaid, 2); ?></strong></span>
                                <span>คงเหลือ <strong style="color:<?php echo $grpBalance < 0 ? '#991b1b' : '#166534'; ?>;"><?php echo number_format($grpBalance, 2); ?></strong></span>
                            </span>
                        </div>
                        <div id="<?php echo $grpId; ?>" style="border:1px solid #e2e8f0; border-top:none; border-radius:0 0 .5rem .5rem; overflow:hidden;">
                            <div class="table-responsive">
                                <table class="journal-table" style="margin:0;">
                                    <thead>
                                        <tr>
                                            <th>เลขที่</th>
                                            <th>วันที่ทำรายการ</th>
                                            <th>วันที่นำส่ง</th>
                                            <th>สถานะ</th>
                                            <th class="text-right">ยอดรับ</th>
                                            <th class="text-right">ยอดจ่าย</th>
                                            <th class="text-right">เงินสดคงเหลือ</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($centerRecords as $record): ?>
                                            <?php
                                                $cashBalance = asFloat($record['cash_received']) - asFloat($record['total_paid']);
                                                $rid = (int) $record['id'];
                                                $loadUrl = '?load_id=' . $rid;
                                                $recStatus = $record['status'] ?: 'draft';
                                                $jwAllowed  = jwAllowedTransitions($recStatus, $wfRole); // ปุ่ม transition ที่ role นี้กดได้
                                                $isBalanced = (int) ($record['is_balanced'] ?? 0);
                                                $balDiff    = (float) ($record['balance_difference'] ?? 0);
                                            ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($record['record_no'] ?? 'N/A'); ?></strong></td>
                                                <td><?php echo htmlspecialchars($record['record_date']); ?></td>
                                                <td><?php echo htmlspecialchars($record['submitted_date'] ?? '-'); ?></td>
                                                <td>
                                                    <?php echo jwStatusBadge($recStatus); ?>
                                                    <?php if ($recStatus === 'returned' && !empty($record['return_reason'])): ?>
                                                        <div class="balance-diff" title="เหตุผลที่ดึงกลับ">↩️ <?php echo htmlspecialchars($record['return_reason']); ?></div>
                                                    <?php endif; ?>
                                                    <?php if ($isBalanced): ?>
                                                        <div class="balance-ok">✅ สมดุล</div>
                                                    <?php elseif (abs($balDiff) > 0): ?>
                                                        <div class="balance-diff">⚠️ ต่างยอด <?php echo number_format(abs($balDiff), 2); ?> บาท</div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-right"><?php echo number_format(asFloat($record['total_received']), 2); ?></td>
                                                <td class="text-right"><?php echo number_format(asFloat($record['total_paid']), 2); ?></td>
                                                <td class="text-right" style="color:<?php echo $cashBalance < 0 ? '#991b1b' : '#166534'; ?>;"><?php echo number_format($cashBalance, 2); ?></td>
                                                <td style="white-space:nowrap;">
                                                    <?php foreach ($jwAllowed as $t): ?>
                                                        <button type="button" class="btn btn-sm jw-<?php echo str_replace('btn-', '', $t['btn']); ?>" style="font-size:0.75rem;padding:2px 8px;"
                                                                onclick="jwfAct(<?php echo $rid; ?>, '<?php echo $t['to']; ?>', <?php echo $t['reason'] ? 'true' : 'false'; ?>, '<?php echo htmlspecialchars($t['action'], ENT_QUOTES); ?>')">
                                                            <i class="fas <?php echo $t['icon']; ?>"></i> <?php echo htmlspecialchars($t['action']); ?>
                                                        </button>
                                                    <?php endforeach; ?>
                                                    <a href="<?php echo $loadUrl; ?>" class="btn btn-sm" style="font-size:0.75rem;padding:2px 8px;">ดูรายการ</a>
                                                    <?php if (jwCanEdit($recStatus, $wfRole)): ?>
                                                        <a href="<?php echo $loadUrl; ?>" class="btn btn-sm btn-primary" style="font-size:0.75rem;padding:2px 8px;">แก้ไข</a>
                                                    <?php endif; ?>
                                                    <?php if (jwCanEdit($recStatus, $wfRole)): ?>
                                                    <form method="POST" style="display:inline;" onsubmit="return confirm('ลบรายการ <?php echo htmlspecialchars($record['record_no'] ?? ''); ?> ?\n\nการลบจะไม่สามารถกู้คืนได้');">
                                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="del_id" value="<?php echo $rid; ?>">
                                                        <button type="submit" class="btn btn-sm btn-danger" style="font-size:0.75rem;padding:2px 8px;">ลบ</button>
                                                    </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    </div><!-- close .main-content-pusher from _navbar.php -->

    <template id="receivedRowTemplate">
        <tr>
            <td class="col-num print-hide"></td>
            <td><input type="text" name="received_category[]" class="form-control"></td>
            <td><input type="text" name="received_description[]" class="form-control"></td>
            <td class="print-hide">
                <select name="received_customer_id[]" class="form-select">
                    <option value="">ไม่ลงสมุดลูกค้า</option>
                    <?php foreach ($accountingCustomerOptions as $customerOption): ?>
                        <?php
                            $custCode = $customerOption['rc_code'] ?: $customerOption['branch_code'] ?: '-';
                            $custDisplayName = !empty($customerOption['contact_name'])
                                ? $customerOption['contact_name']
                                : $customerOption['branch_name'];
                            $customerLabel = trim($custCode . ' - ' . $custDisplayName);
                        ?>
                        <option value="<?php echo (int) $customerOption['id']; ?>"><?php echo htmlspecialchars($customerLabel); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td><input type="date" name="received_date[]" class="form-control"></td>
            <td><input type="number" name="received_amount[]" class="form-control compute-received" step="0.01" min="0" value="0.00"></td>
            <td class="col-print-hide"><input type="number" name="received_origin_collect[]" class="form-control compute-origin-collect" step="0.01" min="0" value="0.00"></td>
            <td class="col-print-hide"><input type="number" name="received_dest_collect[]" class="form-control compute-dest-collect" step="0.01" min="0" value="0.00"></td>
            <td class="col-print-hide"><input type="number" name="received_other_province[]" class="form-control" step="0.01" min="0" value="0.00"></td>
            <td class="col-print-hide"><input type="number" name="received_bs9_province[]" class="form-control" step="0.01" min="0" value="0.00"></td>
            <td><input type="number" name="received_cash[]" class="form-control compute-cash" step="0.01" min="0" value="0.00"></td>
            <td class="print-hide income-col-show"><input type="number" name="received_other[]" class="form-control compute-other" step="0.01" min="0" value="0.00"></td>
            <td class="print-hide income-col-show"><input type="number" name="received_cod[]" class="form-control compute-cod" step="0.01" min="0" value="0.00"></td>
            <td class="print-hide income-col-show"><input type="number" name="received_promo[]" class="form-control compute-promo" step="0.01" min="0" value="0.00"></td>
            <td><input type="number" name="received_credit[]" class="form-control compute-credit" step="0.01" min="0" value="0.00"></td>
            <td><input type="number" name="received_transfer[]" class="form-control compute-transfer" step="0.01" min="0" value="0.00"></td>
            <td><input type="number" name="received_total[]" class="form-control text-right received-total" readonly value="0.00"></td>
            <td class="print-hide"><input type="file" name="received_slip[]" class="form-control"></td>
            <td class="print-hide"><input type="text" name="received_notes[]" class="form-control"></td>
            <td class="print-hide"><input type="hidden" name="received_contact_name_update[]" value=""></td>
            <td class="text-center print-hide"><button type="button" class="btn btn-danger btn-icon remove-row"><i class="fas fa-trash"></i></button></td>
        </tr>
    </template>

    <template id="paymentRowTemplate">
        <tr>
            <td class="col-num print-hide"></td>
            <td>
                <div style="display:flex; align-items:center; gap:.3rem;">
                    <select name="payment_type[]" class="form-select" style="font-size:.82rem; flex:1;">
                        <option value="">— เลือก —</option>
                        <option value="COD ปลายทาง">💰 COD ปลายทาง</option>
                        <option value="ค่าเดินทาง">🚗 ค่าเดินทาง</option>
                        <option value="ค่าแรง">👷 ค่าแรง</option>
                        <option value="เฉลี่ยส่งปิก">📦 เฉลี่ยส่งปิก</option>
                        <option value="ค่าน้ำมัน">⛽ ค่าน้ำมัน</option>
                        <option value="ค่าใช้จ่ายอื่นๆ">📋 ค่าใช้จ่ายอื่นๆ</option>
                    </select>
                    <button type="button" class="del-custom-type" title="ลบประเภทนี้ออกจากระบบ" style="display:none; background:#fef2f2; border:1px solid #fecaca; border-radius:.35rem; padding:.25rem .45rem; font-size:.78rem; color:#dc2626; cursor:pointer; flex-shrink:0;"><i class="fas fa-trash"></i></button>
                </div>
            </td>
            <td><select name="payment_branch[]" class="form-select payment-branch-sel" style="font-size:.82rem;"><option value="">— ทั้งหมด —</option></select></td>
            <td>
                <input type="text" name="payment_description[]" class="form-control" placeholder="รายการ...">
                <input type="hidden" name="payment_payee[]">
            </td>
            <td><input type="date" name="payment_date[]" class="form-control"></td>
            <td><input type="number" name="payment_amount[]" class="form-control compute-payment-amount" step="0.01" min="0" value="0.00"></td>
            <td><input type="number" name="payment_wht[]" class="form-control compute-payment-wht" step="0.01" min="0" value="0.00"></td>
            <td><input type="number" name="payment_total[]" class="form-control text-right payment-total" readonly value="0.00"></td>
            <td class="print-hide"><input type="file" name="payment_proof[]" class="form-control"></td>
            <td class="print-hide"><input type="text" name="payment_notes[]" class="form-control"></td>
            <td class="text-center print-hide"><button type="button" class="btn btn-danger btn-icon remove-row"><i class="fas fa-trash"></i></button></td>
        </tr>
    </template>

    <script>
    window.JOURNAL_CONFIG = {
        baseUrl: <?php echo json_encode(BASE_URL); ?>,
        csrfToken: <?php echo json_encode($csrf_token); ?>,
        currentDate: <?php echo json_encode(date('Y-m-d')); ?>,
        initialReceivedData: <?php echo $initialReceivedData ?: '[]'; ?>,
        initialPaymentData: <?php echo $initialPaymentData ?: '[]'; ?>,
        message: <?php echo $message ? 'true' : 'false'; ?>,
        loadedRecord: <?php echo $loadedRecord ? 'true' : 'false'; ?>,
        loadedRecordNo: <?php echo $loadedRecord ? json_encode($loadedRecord['record_no'] ?? '') : "''"; ?>,
        currentUserName: <?php echo json_encode($currentUserName); ?>,
        chartAccountsGroups: <?php echo json_encode($chartAccountsGroups ?? []); ?>,
        chartAccountsIncome: <?php echo json_encode($chartAccountsIncome ?? []); ?>,
        accountingCustomerOptions: <?php echo json_encode($accountingCustomerOptions ?? []); ?>,
        qwAccountsByGroup: <?php echo json_encode(
            array_map(fn($accts) => array_map(fn($a) => [
                'account_code' => $a['account_code'],
                'description'  => $a['description'],
            ], $accts), $chartAccountsGroups ?? []),
            JSON_UNESCAPED_UNICODE
        ) ?>
    };
    </script>
    <script src="<?php echo BASE_URL; ?>js/journal_main.js"></script>
    <script src="<?php echo BASE_URL; ?>js/main.js"></script>

<!-- ===== Manage Payment Types Modal ===== -->
<div id="manageTypesModal" style="display:none; position:fixed; inset:0; z-index:9998; background:rgba(0,0,0,.45); align-items:center; justify-content:center;">
    <div style="background:var(--journal-card,#fff); border-radius:1rem; width:min(96vw,420px); box-shadow:0 8px 32px rgba(0,0,0,.18); display:flex; flex-direction:column; max-height:85vh;">
        <div style="padding:1rem 1.25rem; border-bottom:1px solid var(--journal-border,#e2e8f0); display:flex; justify-content:space-between; align-items:center;">
            <h3 style="margin:0; font-size:1.05rem;"><i class="fas fa-tags" style="color:#6366f1;"></i> จัดการประเภทรายจ่าย</h3>
            <button type="button" id="closeManageTypesModal" style="background:none; border:none; font-size:1.4rem; cursor:pointer; color:#94a3b8; line-height:1;">&times;</button>
        </div>
        <div style="padding:1rem 1.25rem; overflow-y:auto; flex:1;">
            <p style="font-size:.85rem; color:#64748b; margin:0 0 .75rem;">ประเภทค่าเริ่มต้น (ลบไม่ได้)</p>
            <div style="display:flex; flex-direction:column; gap:.35rem; margin-bottom:1rem;">
                <?php foreach (['💰 COD ปลายทาง','🚗 ค่าเดินทาง','👷 ค่าแรง','📦 เฉลี่ยส่งปิก','⛽ ค่าน้ำมัน','📋 ค่าใช้จ่ายอื่นๆ'] as $pt): ?>
                <div style="padding:.4rem .75rem; background:#f8fafc; border-radius:.4rem; font-size:.88rem; color:#475569;"><?php echo $pt; ?></div>
                <?php endforeach; ?>
            </div>
            <p style="font-size:.85rem; color:#64748b; margin:0 0 .5rem;">ประเภทที่สร้างเอง</p>
            <div id="customTypesList" style="display:flex; flex-direction:column; gap:.35rem; margin-bottom:1rem; min-height:32px;"></div>
            <div style="display:flex; gap:.5rem;">
                <input type="text" id="newTypeInput" placeholder="ชื่อประเภทใหม่..." maxlength="60"
                    style="flex:1; padding:.5rem .75rem; border:1px solid var(--journal-border,#e2e8f0); border-radius:.5rem; font-size:.9rem; font-family:inherit; background:var(--journal-input,#fff); color:var(--journal-text,#0f172a);">
                <button type="button" id="addTypeBtn" class="btn btn-primary" style="white-space:nowrap;"><i class="fas fa-plus"></i> เพิ่ม</button>
            </div>
            <div id="manageTypesError" style="display:none; color:#dc2626; font-size:.82rem; margin-top:.4rem;"></div>
        </div>
    </div>
</div>

<!-- ===== Quickwin Import Modal ===== -->
<div id="quickwinImportModal" style="display:none; position:fixed; inset:0; z-index:9999; background:rgba(0,0,0,.5); align-items:center; justify-content:center;">
    <div style="background:var(--journal-card,#fff); border-radius:1.25rem; width:min(98vw,860px); max-height:90vh; display:flex; flex-direction:column; box-shadow:0 8px 32px rgba(0,0,0,.18);">
        <div style="padding:1.25rem 1.5rem; border-bottom:1px solid var(--journal-border,#e2e8f0); display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap;">
            <div style="display:flex; align-items:center; gap:.75rem; flex-wrap:wrap;">
                <h3 style="margin:0; font-size:1.15rem;"><i class="fas fa-file-excel" style="color:#16a34a;"></i> <span id="qwModalTitle">นำเข้ารายการรับเงินจาก Quickwin Excel</span></h3>
                <div id="qwModeBar" style="display:flex; flex-wrap:wrap; gap:.3rem; font-size:.82rem;">
                    <button type="button" data-qwmode="normal"   class="qw-mode-btn qw-mode-active" style="--mc:#2563eb;">ปกติ</button>
                    <button type="button" data-qwmode="network"  class="qw-mode-btn" style="--mc:#7c3aed;">เครือข่าย</button>
                    <button type="button" data-qwmode="dcwork"   class="qw-mode-btn" style="--mc:#0d9488;">งานเข้ารับ</button>
                </div>
                <style>
                .qw-mode-btn {
                    padding:.28rem .75rem; border-radius:999px; border:2px solid var(--mc,#94a3b8);
                    cursor:pointer; font-family:inherit; font-size:.82rem; font-weight:600;
                    background:transparent; color:var(--mc,#94a3b8); transition:all .12s;
                }
                .qw-mode-btn.qw-mode-active {
                    background:var(--mc,#2563eb); color:#fff; border-color:var(--mc,#2563eb);
                }
                </style>
            </div>
            <button type="button" id="closeQuickwinModal" style="background:none; border:none; font-size:1.5rem; cursor:pointer; color:#94a3b8; line-height:1;">&times;</button>
        </div>

        <div style="padding:1.25rem 1.5rem; overflow-y:auto; flex:1;">
            <!-- Step 1: Upload -->
            <div id="qwStep1">
                <p style="color:#64748b; margin-bottom:1rem; font-size:.95rem;">ดาวน์โหลด Excel จาก <strong>Quickwin → รายการพัสดุ → Download Excel</strong> แล้วอัปโหลดที่นี่</p>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem; margin-bottom:1rem;">
                    <div>
                        <label style="font-size:.9rem; font-weight:500; display:block; margin-bottom:.4rem;">ไฟล์ Excel จาก Quickwin <span style="color:#dc2626;">*</span></label>
                        <input type="file" id="qwExcelFile" accept=".xls,.xlsx" style="width:100%; padding:.5rem; border:1px solid var(--journal-border,#e2e8f0); border-radius:.5rem; font-family:inherit; font-size:.9rem; box-sizing:border-box;">
                    </div>
                    <div>
                        <label style="font-size:.9rem; font-weight:500; display:block; margin-bottom:.4rem;">วันที่รายการ</label>
                        <input type="date" id="qwItemDate" value="<?php echo date('Y-m-d'); ?>" style="width:100%; padding:.55rem .75rem; border:1px solid var(--journal-border,#e2e8f0); border-radius:.5rem; font-family:inherit; font-size:.9rem; box-sizing:border-box; background:var(--journal-input,#fff); color:var(--journal-text,#0f172a);">
                    </div>
                </div>
                <div style="margin-bottom:1rem;">
                    <label style="font-size:.9rem; font-weight:500; display:block; margin-bottom:.4rem;">หมวดบัญชีหลัก <span style="font-weight:400; color:#64748b;">(ระบบจะเลือกบัญชีย่อยอัตโนมัติตามประเภทชำระ)</span></label>
                    <select id="qwDefaultGroup" style="width:100%; padding:.55rem .75rem; border:1px solid var(--journal-border,#e2e8f0); border-radius:.5rem; font-family:inherit; font-size:.9rem; background:var(--journal-input,#fff); color:var(--journal-text,#0f172a);">
                        <option value="">— ไม่ระบุ (กรอกเองภายหลัง) —</option>
                        <?php
                        $chartAccountsGroups = [];
                        foreach ($chartAccountsIncome as $acct) {
                            $g = $acct['account_group'];
                            if (!isset($chartAccountsGroups[$g])) $chartAccountsGroups[$g] = [];
                            $chartAccountsGroups[$g][] = $acct;
                        }
                        foreach (array_keys($chartAccountsGroups) as $g):
                        ?>
                        <option value="<?php echo htmlspecialchars($g); ?>"><?php echo htmlspecialchars($g); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="qwError" style="display:none; background:#fef2f2; border:1px solid #fecaca; border-radius:.5rem; padding:.75rem 1rem; color:#991b1b; font-size:.9rem; margin-bottom:1rem;"></div>
                <button type="button" id="qwParseBtn" class="btn btn-primary"><i class="fas fa-search"></i> วิเคราะห์ไฟล์</button>
            </div>

            <!-- Step 2: Preview -->
            <div id="qwStep2" style="display:none;">
                <div id="qwSummaryBar" style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:.5rem; padding:.75rem 1rem; margin-bottom:1rem; font-size:.9rem; display:flex; gap:1.5rem; flex-wrap:wrap;"></div>
                <p style="font-size:.9rem; color:#64748b; margin-bottom:.75rem;">ตรวจสอบรายการด้านล่าง แล้วกด <strong>เพิ่มเข้าฟอร์ม</strong> — แถวที่ไม่ต้องการสามารถยกเลิกได้</p>
                <div style="overflow:auto; max-height:380px; border:1px solid var(--journal-border,#e2e8f0); border-radius:.75rem;">
                    <table style="width:100%; border-collapse:collapse; font-size:.85rem; min-width:780px;">
                        <thead>
                            <tr style="background:#f8fafc; position:sticky; top:0;">
                                <th style="padding:.5rem .6rem; text-align:left; border-bottom:1px solid #e2e8f0; width:36px;"></th>
                                <th style="padding:.5rem .6rem; text-align:left; border-bottom:1px solid #e2e8f0;">รหัส/ลูกค้า</th>
                                <th style="padding:.5rem .6rem; text-align:right; border-bottom:1px solid #e2e8f0;">ยอดระบบ</th>
                                <th style="padding:.5rem .6rem; text-align:right; border-bottom:1px solid #e2e8f0;">เงินสด</th>
                                <th style="padding:.5rem .6rem; text-align:right; border-bottom:1px solid #e2e8f0;">หัก COD</th>
                                <th style="padding:.5rem .6rem; text-align:right; border-bottom:1px solid #e2e8f0;">เติมโปร</th>
                                <th style="padding:.5rem .6rem; text-align:right; border-bottom:1px solid #e2e8f0;">เครดิต</th>
                                <th style="padding:.5rem .6rem; text-align:right; border-bottom:1px solid #e2e8f0;">โอน</th>
                                <th style="padding:.5rem .6rem; text-align:left; border-bottom:1px solid #e2e8f0; min-width:160px;">จับคู่ / ชื่อลูกค้า</th>
                                <th style="padding:.5rem .6rem; text-align:left; border-bottom:1px solid #e2e8f0; min-width:140px;">หมวดบัญชี (auto)</th>
                            </tr>
                        </thead>
                        <tbody id="qwPreviewBody"></tbody>
                    </table>
                </div>
                <div style="margin-top:1rem; display:flex; gap:.75rem; justify-content:space-between; align-items:center;">
                    <button type="button" id="qwBackBtn" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> เลือกไฟล์ใหม่</button>
                    <button type="button" id="qwConfirmBtn" class="btn btn-primary"><i class="fas fa-check"></i> เพิ่มเข้าฟอร์ม</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?php echo BASE_URL; ?>js/journal_quickwin.js"></script>

<!-- ===== Workflow transition (ส่งให้บัญชี / ดึงกลับ / ปิดยอด) ===== -->
<style>
    .jw-success { background:#16a34a; color:#fff; border:none; }
    .jw-warning { background:#ea580c; color:#fff; border:none; }
    .jw-primary { background:#2563eb; color:#fff; border:none; }
    .jw-success:hover, .jw-warning:hover, .jw-primary:hover { opacity:.9; }
</style>
<div id="jwfModal" style="position:fixed; inset:0; background:rgba(0,0,0,.5); display:none; align-items:center; justify-content:center; z-index:10000;">
    <div style="background:var(--journal-card,#fff); border-radius:12px; padding:1.3rem; width:min(420px,92vw); box-shadow:0 8px 32px rgba(0,0,0,.2);">
        <h3 id="jwfModalTitle" style="margin:0 0 .6rem; font-size:1.05rem;">ระบุเหตุผล</h3>
        <textarea id="jwfReason" placeholder="เช่น ยอดไม่ตรง / เอกสารไม่ครบ ..." style="width:100%; min-height:80px; border:1.5px solid var(--journal-border,#e2e8f0); border-radius:8px; padding:.6rem; font-family:inherit; box-sizing:border-box;"></textarea>
        <div style="display:flex; gap:.5rem; justify-content:flex-end; margin-top:.8rem;">
            <button type="button" class="btn btn-ghost" onclick="jwfCloseModal()">ยกเลิก</button>
            <button type="button" class="btn btn-primary" id="jwfConfirm">ยืนยัน</button>
        </div>
    </div>
</div>
<script>
(function () {
    const CSRF = <?php echo json_encode($csrf_token); ?>;
    const API  = <?php echo json_encode(BASE_URL . 'api/journal_transition.php'); ?>;
    let pending = null;

    window.jwfAct = function (reconId, toStatus, needReason, label) {
        if (needReason) {
            pending = { reconId, toStatus };
            document.getElementById('jwfModalTitle').textContent = label + ' — ระบุเหตุผล';
            document.getElementById('jwfReason').value = '';
            document.getElementById('jwfModal').style.display = 'flex';
            document.getElementById('jwfReason').focus();
            return;
        }
        if (!confirm(label + ' รายการนี้?')) return;
        jwfSend(reconId, toStatus, '');
    };
    window.jwfCloseModal = function () {
        document.getElementById('jwfModal').style.display = 'none';
        pending = null;
    };
    document.getElementById('jwfConfirm').addEventListener('click', function () {
        const reason = document.getElementById('jwfReason').value.trim();
        if (!reason) { alert('กรุณาระบุเหตุผล'); return; }
        if (pending) jwfSend(pending.reconId, pending.toStatus, reason);
        jwfCloseModal();
    });
    async function jwfSend(reconId, toStatus, reason) {
        try {
            const fd = new FormData();
            fd.append('recon_id', reconId);
            fd.append('to_status', toStatus);
            fd.append('reason', reason);
            fd.append('csrf_token', CSRF);
            const res = await fetch(API, { method: 'POST', headers: { 'X-CSRF-Token': CSRF }, body: fd });
            const data = await res.json();
            if (data.ok) { location.reload(); }
            else { alert(data.msg || 'ทำรายการไม่สำเร็จ'); }
        } catch (e) { alert('เชื่อมต่อไม่สำเร็จ'); }
    }
})();
</script>
</body>
</html>
