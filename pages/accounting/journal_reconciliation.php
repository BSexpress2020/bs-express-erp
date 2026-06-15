<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../services/JournalService.php';
requireLogin();

$page_title = 'บันทึกบัญชี BS (Reconciliation)';
$pdo = getPDO();
$csrf_token = generateCsrfToken();
$message = $_SESSION['reconciliation_message'] ?? '';
$error = $_SESSION['reconciliation_error'] ?? '';
unset($_SESSION['reconciliation_message'], $_SESSION['reconciliation_error']);

$selectedCenterId = max(0, (int) ($_GET['center_id'] ?? 0));
$selectedCenter = null;
if ($selectedCenterId > 0) {
    $stmt = $pdo->prepare('SELECT id, center_code, center_name FROM accounting_centers WHERE id = ? AND status = "active" AND deleted_at IS NULL');
    $stmt->execute([$selectedCenterId]);
    $selectedCenter = $stmt->fetch(PDO::FETCH_ASSOC);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['reconciliation_error'] = 'การส่งข้อมูลไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
        header('Location: ' . BASE_URL . 'pages/accounting/journal_reconciliation.php' . ($selectedCenterId ? '?center_id=' . $selectedCenterId : ''));
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_reconciliation'])) {
    $recordDate = trim($_POST['record_date'] ?? date('Y-m-d'));
    $centerIdForm = max(0, (int) ($_POST['center_id'] ?? 0));
    $description = trim($_POST['description'] ?? '');
    $receivedItems = $_POST['received_date'] ?? [];
    $receivedStores = $_POST['received_store'] ?? [];
    $receivedAmounts = $_POST['received_amount'] ?? [];
    $codAmounts = $_POST['cod_amount'] ?? [];
    $exchangeAmounts = $_POST['exchange_amount'] ?? [];
    $noBring2020 = $_POST['no_bring_2020'] ?? [];
    $otherAmounts = $_POST['other_amount'] ?? [];
    $journalItems = $_POST['journal_description'] ?? [];
    $journalDates = $_POST['journal_date'] ?? [];
    $journalAmounts = $_POST['journal_amount'] ?? [];
    $journalAccountIds = $_POST['journal_account_id'] ?? [];

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $recordDate)) {
        $error = 'กรุณาระบุวันที่ให้ถูกต้อง';
    } elseif ($centerIdForm <= 0) {
        $error = 'กรุณาเลือกศูนย์รายงาน BS';
    } elseif (empty($receivedItems) && empty($journalItems)) {
        $error = 'กรุณาเพิ่มอย่างน้อยหนึ่งรายการในด้านใดด้านหนึ่ง';
    } else {
        try {
            $pdo->beginTransaction();
            $recordNo = nextReconciliationNo($pdo, $centerIdForm);
            $stmt = $pdo->prepare('INSERT INTO journal_reconciliation (record_no, record_date, center_id, description, status, created_by, created_at) VALUES (:record_no, :record_date, :center_id, :description, "draft", :created_by, datetime("now"))');
            $stmt->execute([
                ':record_no' => $recordNo,
                ':record_date' => $recordDate,
                ':center_id' => $centerIdForm,
                ':description' => $description,
                ':created_by' => $_SESSION['user_id'] ?? null,
            ]);
            $reconciliationId = (int) $pdo->lastInsertId();

            $receivedStmt = $pdo->prepare('INSERT INTO journal_reconciliation_received (reconciliation_id, line_no, item_date, store_name, amount, cod_amount, exchange_amount, no_bring_2020, other_amount, notes) VALUES (:reconciliation_id, :line_no, :item_date, :store_name, :amount, :cod_amount, :exchange_amount, :no_bring_2020, :other_amount, :notes)');
            foreach ($receivedItems as $index => $itemDate) {
                if (trim($itemDate) !== '' || trim($receivedStores[$index] ?? '') !== '') {
                    $receivedStmt->execute([
                        ':reconciliation_id' => $reconciliationId,
                        ':line_no' => $index + 1,
                        ':item_date' => trim($itemDate) ?: null,
                        ':store_name' => trim($receivedStores[$index] ?? ''),
                        ':amount' => (float) str_replace(',', '', (string) ($receivedAmounts[$index] ?? 0)),
                        ':cod_amount' => (float) str_replace(',', '', (string) ($codAmounts[$index] ?? 0)),
                        ':exchange_amount' => (float) str_replace(',', '', (string) ($exchangeAmounts[$index] ?? 0)),
                        ':no_bring_2020' => (float) str_replace(',', '', (string) ($noBring2020[$index] ?? 0)),
                        ':other_amount' => (float) str_replace(',', '', (string) ($otherAmounts[$index] ?? 0)),
                        ':notes' => '',
                    ]);
                }
            }

            $journalStmt = $pdo->prepare('INSERT INTO journal_reconciliation_items (reconciliation_id, line_no, item_description, item_date, amount, account_id, notes) VALUES (:reconciliation_id, :line_no, :item_description, :item_date, :amount, :account_id, :notes)');
            foreach ($journalItems as $index => $description) {
                if (trim($description) !== '') {
                    $journalStmt->execute([
                        ':reconciliation_id' => $reconciliationId,
                        ':line_no' => $index + 1,
                        ':item_description' => trim($description),
                        ':item_date' => trim($journalDates[$index] ?? '') ?: null,
                        ':amount' => (float) str_replace(',', '', (string) ($journalAmounts[$index] ?? 0)),
                        ':account_id' => (int) ($journalAccountIds[$index] ?? 0) ?: null,
                        ':notes' => '',
                    ]);
                }
            }
            $pdo->commit();
            $_SESSION['reconciliation_message'] = 'บันทึกรายการคืนบัญชีเรียบร้อยแล้ว เลขที่ ' . $recordNo;
            header('Location: ' . BASE_URL . 'pages/accounting/journal_reconciliation.php' . ($centerIdForm ? '?center_id=' . $centerIdForm : ''));
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('reconciliation save error: ' . $e->getMessage());
            $error = 'บันทึกรายการคืนบัญชีไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
        }
    }
}

$centerOptions = $pdo->query('SELECT id, center_code, center_name FROM accounting_centers WHERE status = "active" AND deleted_at IS NULL ORDER BY center_code COLLATE NOCASE ASC')->fetchAll(PDO::FETCH_ASSOC);
$accountOptions = $pdo->query('SELECT id, account_code, account_name FROM chart_of_accounts WHERE status = "active" AND deleted_at IS NULL ORDER BY account_code COLLATE NOCASE ASC')->fetchAll(PDO::FETCH_ASSOC);
$reconciliations = $pdo->query(
    'SELECT r.*, c.center_code, c.center_name, COUNT(DISTINCT rr.id) as received_count, COUNT(DISTINCT ri.id) as item_count
     FROM journal_reconciliation r
     LEFT JOIN accounting_centers c ON r.center_id = c.id
     LEFT JOIN journal_reconciliation_received rr ON r.id = rr.reconciliation_id
     LEFT JOIN journal_reconciliation_items ri ON r.id = ri.reconciliation_id
     GROUP BY r.id
     ORDER BY r.record_date DESC, r.id DESC
     LIMIT 30'
)->fetchAll(PDO::FETCH_ASSOC);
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
        .reconciliation-page .form-label { display:block; margin-bottom:.45rem; color:var(--text-muted); font-weight:600; font-size:.9rem; }
        .reconciliation-page .form-control,.reconciliation-page .form-select { width:100%; min-height:2.65rem; padding:.65rem .85rem; border:1px solid var(--border-color); border-radius:var(--border-radius-md); background:var(--bg-input); color:var(--text-main); box-sizing:border-box; font-family:inherit; }
        .reconciliation-hero { display:flex; justify-content:space-between; gap:1rem; align-items:center; padding:1.25rem; margin-bottom:1.25rem; border:1px solid var(--border-color); border-radius:var(--border-radius-md); background:linear-gradient(135deg,rgba(25,118,210,.09),rgba(76,175,80,.08)),var(--bg-card); box-shadow:var(--box-shadow); }
        .reconciliation-title { display:flex; align-items:center; gap:.85rem; margin:0; }
        .reconciliation-title-icon { display:inline-flex; align-items:center; justify-content:center; width:2.75rem; height:2.75rem; border-radius:var(--border-radius-md); background:var(--primary-color); color:#fff; }
        .reconciliation-layout { display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; }
        .reconciliation-section { border:1px solid var(--border-color); border-radius:var(--border-radius-md); padding:1.25rem; background:var(--bg-card); }
        .reconciliation-section-title { display:flex; align-items:center; gap:.65rem; margin:0 0 1rem 0; font-weight:700; font-size:1rem; }
        .reconciliation-section-icon { display:inline-flex; align-items:center; justify-content:center; width:2rem; height:2rem; border-radius:var(--border-radius-md); background:var(--bg-hover); color:var(--primary-color); }
        .reconciliation-lines { min-width:100%; }
        .reconciliation-lines th { background:var(--bg-hover); white-space:nowrap; font-size:.85rem; }
        .reconciliation-lines td { padding:.5rem .65rem; vertical-align:middle; }
        .reconciliation-actions { display:flex; gap:.75rem; justify-content:center; align-items:center; flex-wrap:wrap; margin-top:1.5rem; }
        .reconciliation-totals { display:grid; grid-template-columns:1fr 1fr; gap:1rem; margin-top:1rem; padding:1rem; background:var(--bg-hover); border-radius:var(--border-radius-md); }
        .reconciliation-total-item { text-align:center; }
        .reconciliation-total-label { color:var(--text-muted); font-size:.85rem; }
        .reconciliation-total-value { font-size:1.25rem; font-weight:700; color:var(--primary-color); }
        .line-remove { width:2.25rem; height:2.25rem; padding:0; }
        .line-remove i { margin-right:0; }
        .toast-reconciliation { position:fixed; right:1.25rem; top:1.25rem; z-index:1100; display:none; padding:1rem; border:1px solid var(--border-color); border-left:5px solid var(--success-color); border-radius:var(--border-radius-md); background:var(--bg-card); box-shadow:0 18px 48px rgba(0,0,0,.22); }
        .toast-reconciliation.is-visible { display:block; }
        .center-menu { display:flex; flex-wrap:wrap; gap:.75rem; margin-top:1rem; }
        .center-chip { display:inline-flex; align-items:center; justify-content:center; padding:.6rem .9rem; border:1px solid var(--border-color); border-radius:var(--border-radius-lg); background:var(--bg-input); color:var(--text-main); text-decoration:none; transition:all .2s ease; }
        .center-chip:hover { background:var(--bg-hover); border-color:var(--primary-color); color:var(--primary-color); }
        .center-chip.selected { background:var(--primary-color); color:#fff; border-color:var(--primary-color); }
        @media (max-width: 991.98px) { .reconciliation-layout { grid-template-columns:1fr; } }
        @media (max-width: 767.98px) { .reconciliation-hero { align-items:stretch; flex-direction:column; } }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
    <div class="main-content-pusher" id="mainContentPusher">
        <div class="main-content-wrapper">
            <main class="container-fluid mt-4 reconciliation-page">
                <div class="reconciliation-hero">
                    <div>
                        <h1 class="h3 reconciliation-title"><span class="reconciliation-title-icon"><i class="fas fa-balance-scale"></i></span><span><?php echo htmlspecialchars($page_title); ?></span></h1>
                        <p class="text-muted mb-0">บันทึกรายการยอดรับ และรายการตัวอักษร สำหรับการตรวจสอบยอดบัญชี</p>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header"><strong>เลือกศูนย์รายงาน BS</strong></div>
                    <div class="card-body">
                        <div class="center-menu">
                            <?php foreach ($centerOptions as $center): ?>
                                <a class="center-chip<?php echo $selectedCenterId === (int) $center['id'] ? ' selected' : ''; ?>" href="<?php echo BASE_URL; ?>pages/accounting/journal_reconciliation.php?center_id=<?php echo (int) $center['id']; ?>">
                                    <?php echo htmlspecialchars($center['center_code'] . ' - ' . $center['center_name']); ?>
                                </a>
                            <?php endforeach; ?>
                            <?php if ($selectedCenter): ?>
                                <a class="center-chip" href="<?php echo BASE_URL; ?>pages/accounting/journal_reconciliation.php">ล้างตัวกรอง</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if ($selectedCenter): ?>
                    <div class="alert alert-info">กำลังแสดงบันทึกสำหรับศูนย์รายงาน: <strong><?php echo htmlspecialchars($selectedCenter['center_code'] . ' - ' . $selectedCenter['center_name']); ?></strong></div>
                <?php endif; ?>

                <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

                <div class="card mb-4">
                    <div class="card-header"><strong>บันทึกรายการคืนบัญชี</strong></div>
                    <div class="card-body">
                        <form method="POST" id="reconciliationForm">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            
                            <div class="row mb-3">
                                <div class="col-md-4">
                                    <label for="record_date" class="form-label">วันที่บันทึก</label>
                                    <input type="date" name="record_date" id="record_date" class="form-control" value="<?php echo htmlspecialchars($_POST['record_date'] ?? date('Y-m-d')); ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="center_id" class="form-label">ศูนย์รายงาน BS</label>
                                    <select name="center_id" id="center_id" class="form-select" required>
                                        <option value="">เลือกศูนย์รายงาน</option>
                                        <?php foreach ($centerOptions as $center): ?>
                                            <option value="<?php echo (int) $center['id']; ?>" <?php echo ($selectedCenterId === (int) $center['id'] || (int) ($_POST['center_id'] ?? 0) === (int) $center['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($center['center_code'] . ' - ' . $center['center_name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label for="description" class="form-label">หมายเหตุ</label>
                                    <input type="text" name="description" id="description" class="form-control" value="<?php echo htmlspecialchars($_POST['description'] ?? ''); ?>" placeholder="(ถ้ามี)">
                                </div>
                            </div>

                            <div class="reconciliation-layout">
                                <!-- รายการยอดรับ / ยอดยเรียม -->
                                <div class="reconciliation-section">
                                    <h5 class="reconciliation-section-title"><span class="reconciliation-section-icon"><i class="fas fa-inbox"></i></span><span>รายการยอดรับ</span></h5>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover reconciliation-lines" id="receivedTable">
                                            <thead>
                                                <tr>
                                                    <th style="width:12%">วันที่</th>
                                                    <th style="width:20%">ร้านค้า</th>
                                                    <th style="width:12%">ยอดรับ</th>
                                                    <th style="width:12%">COD</th>
                                                    <th style="width:12%">เปลี่ยน</th>
                                                    <th style="width:12%">ไม่นำ 2020</th>
                                                    <th style="width:12%">อื่นๆ</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody id="receivedBody"></tbody>
                                        </table>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-info" id="addReceivedBtn"><i class="fas fa-plus"></i> เพิ่มรายการ</button>
                                    <div class="reconciliation-totals">
                                        <div class="reconciliation-total-item">
                                            <div class="reconciliation-total-label">ยอดรับรวม</div>
                                            <div class="reconciliation-total-value" id="totalReceived">0.00</div>
                                        </div>
                                        <div class="reconciliation-total-item">
                                            <div class="reconciliation-total-label">รวมทั้งสิ้น</div>
                                            <div class="reconciliation-total-value" id="totalReceivedAll">0.00</div>
                                        </div>
                                    </div>
                                </div>

                                <!-- รายการตัวอักษร / บัญชี -->
                                <div class="reconciliation-section">
                                    <h5 class="reconciliation-section-title"><span class="reconciliation-section-icon"><i class="fas fa-list"></i></span><span>รายการตัวอักษร</span></h5>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover reconciliation-lines" id="journalTable">
                                            <thead>
                                                <tr>
                                                    <th style="width:12%">วันที่</th>
                                                    <th style="width:30%">รายการ</th>
                                                    <th style="width:15%">บัญชี</th>
                                                    <th style="width:20%">ยอดเงิน</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody id="journalBody"></tbody>
                                        </table>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-info" id="addJournalBtn"><i class="fas fa-plus"></i> เพิ่มรายการ</button>
                                    <div class="reconciliation-totals">
                                        <div class="reconciliation-total-item" style="grid-column: 1 / -1;">
                                            <div class="reconciliation-total-label">รวมทั้งสิ้น</div>
                                            <div class="reconciliation-total-value" id="totalJournal">0.00</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="reconciliation-totals" style="grid-column: 1 / -1; margin-top: 1.5rem; padding: 1.5rem; background: var(--bg-hover); border-radius: var(--border-radius-md);">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="reconciliation-total-item">
                                            <div class="reconciliation-total-label">ยอดรับทั้งสิ้น</div>
                                            <div class="reconciliation-total-value" id="grandTotalReceived">0.00</div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="reconciliation-total-item">
                                            <div class="reconciliation-total-label">ยอดตัวอักษรทั้งสิ้น</div>
                                            <div class="reconciliation-total-value" id="grandTotalJournal">0.00</div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="reconciliation-total-item">
                                            <div class="reconciliation-total-label">ส่วนต่าง</div>
                                            <div class="reconciliation-total-value" id="balanceDifference">0.00</div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="reconciliation-total-item">
                                            <div class="reconciliation-total-label">สถานะ</div>
                                            <div class="reconciliation-total-value" id="balanceStatus">ยังไม่สมดุล</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="reconciliation-actions">
                                <button type="submit" name="save_reconciliation" class="btn btn-success"><i class="fas fa-save"></i> บันทึกรายการคืนบัญชี</button>
                                <a href="<?php echo BASE_URL; ?>pages/accounting/journal.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> กลับ</a>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header"><strong>บันทึกบัญชี BS ล่าสุด</strong></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead><tr><th>เลขที่</th><th>วันที่</th><th>ศูนย์รายงาน</th><th>รายการยอดรับ</th><th>รายการตัวอักษร</th><th>สถานะ</th></tr></thead>
                                <tbody>
                                    <?php if (empty($reconciliations)): ?>
                                        <tr><td colspan="6" class="text-center p-4">ยังไม่มีบันทึกบัญชี BS</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($reconciliations as $record): ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($record['record_no']); ?></strong></td>
                                                <td><?php echo htmlspecialchars($record['record_date']); ?></td>
                                                <td><?php echo htmlspecialchars($record['center_code'] . ' - ' . $record['center_name']); ?></td>
                                                <td><?php echo number_format((int) $record['received_count']); ?> รายการ</td>
                                                <td><?php echo number_format((int) $record['item_count']); ?> รายการ</td>
                                                <td><span class="badge bg-secondary"><?php echo $record['status'] === 'draft' ? 'ร่าง' : htmlspecialchars($record['status']); ?></span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
            <?php if ($message): ?><div id="reconciliationToast" class="toast-reconciliation"><strong>สำเร็จ</strong><div class="text-muted"><?php echo htmlspecialchars($message); ?></div></div><?php endif; ?>
            <?php include __DIR__ . '/../../includes/_footer.php'; ?>
        </div>
    </div>

    <template id="receivedLineTemplate">
        <tr>
            <td><input type="date" name="received_date[]" class="form-control form-control-sm"></td>
            <td><input type="text" name="received_store[]" class="form-control form-control-sm" placeholder="ชื่อร้านค้า"></td>
            <td><input type="number" name="received_amount[]" class="form-control form-control-sm amount-input received-amount" step="0.01" min="0" value="0.00"></td>
            <td><input type="number" name="cod_amount[]" class="form-control form-control-sm amount-input received-amount" step="0.01" min="0" value="0.00"></td>
            <td><input type="number" name="exchange_amount[]" class="form-control form-control-sm amount-input received-amount" step="0.01" min="0" value="0.00"></td>
            <td><input type="number" name="no_bring_2020[]" class="form-control form-control-sm amount-input received-amount" step="0.01" min="0" value="0.00"></td>
            <td><input type="number" name="other_amount[]" class="form-control form-control-sm amount-input received-amount" step="0.01" min="0" value="0.00"></td>
            <td><button type="button" class="btn btn-sm btn-danger line-remove" title="ลบบรรทัด"><i class="fas fa-trash"></i></button></td>
        </tr>
    </template>

    <template id="journalLineTemplate">
        <tr>
            <td><input type="date" name="journal_date[]" class="form-control form-control-sm"></td>
            <td><input type="text" name="journal_description[]" class="form-control form-control-sm" placeholder="รายการ"></td>
            <td>
                <select name="journal_account_id[]" class="form-select form-select-sm">
                    <option value="">เลือกบัญชี</option>
                    <?php foreach ($accountOptions as $account): ?>
                        <option value="<?php echo (int) $account['id']; ?>"><?php echo htmlspecialchars($account['account_code'] . ' - ' . $account['account_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td><input type="number" name="journal_amount[]" class="form-control form-control-sm amount-input journal-amount" step="0.01" min="0" value="0.00"></td>
            <td><button type="button" class="btn btn-sm btn-danger line-remove" title="ลบบรรทัด"><i class="fas fa-trash"></i></button></td>
        </tr>
    </template>

    <script>
        (function () {
            const receivedBody = document.getElementById('receivedBody');
            const journalBody = document.getElementById('journalBody');
            const receivedTemplate = document.getElementById('receivedLineTemplate');
            const journalTemplate = document.getElementById('journalLineTemplate');
            const addReceivedBtn = document.getElementById('addReceivedBtn');
            const addJournalBtn = document.getElementById('addJournalBtn');

            function asAmount(value) {
                const number = parseFloat(value || '0');
                return Number.isFinite(number) ? number : 0;
            }

            function calculateTotals() {
                let totalReceived = 0, totalReceivedAll = 0, totalJournal = 0;
                receivedBody.querySelectorAll('.received-amount').forEach(input => {
                    totalReceivedAll += asAmount(input.value);
                    if (input.name === 'received_amount[]') totalReceived += asAmount(input.value);
                });
                journalBody.querySelectorAll('.journal-amount').forEach(input => totalJournal += asAmount(input.value));
                document.getElementById('totalReceived').textContent = totalReceived.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                document.getElementById('totalReceivedAll').textContent = totalReceivedAll.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                document.getElementById('totalJournal').textContent = totalJournal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                
                // Grand totals and balance check
                document.getElementById('grandTotalReceived').textContent = totalReceivedAll.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                document.getElementById('grandTotalJournal').textContent = totalJournal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                
                const difference = totalReceivedAll - totalJournal;
                const balanceStatusEl = document.getElementById('balanceStatus');
                const differenceEl = document.getElementById('balanceDifference');
                
                differenceEl.textContent = Math.abs(difference).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                if (Math.abs(difference) < 0.005) {
                    balanceStatusEl.textContent = 'สมดุล';
                    balanceStatusEl.style.color = 'var(--success-color)';
                    differenceEl.style.color = 'var(--success-color)';
                } else {
                    balanceStatusEl.textContent = 'ยังไม่สมดุล';
                    balanceStatusEl.style.color = 'var(--danger-color)';
                    differenceEl.style.color = 'var(--danger-color)';
                }
            }

            function addReceivedLine() {
                receivedBody.appendChild(receivedTemplate.content.cloneNode(true));
                calculateTotals();
            }

            function addJournalLine() {
                journalBody.appendChild(journalTemplate.content.cloneNode(true));
                calculateTotals();
            }

            addReceivedBtn.addEventListener('click', addReceivedLine);
            addJournalBtn.addEventListener('click', addJournalLine);

            receivedBody.addEventListener('input', function (event) {
                if (event.target.classList.contains('amount-input')) calculateTotals();
            });
            journalBody.addEventListener('input', function (event) {
                if (event.target.classList.contains('amount-input')) calculateTotals();
            });

            receivedBody.addEventListener('click', function (event) {
                const button = event.target.closest('.line-remove');
                if (button && receivedBody.children.length > 0) {
                    button.closest('tr').remove();
                    calculateTotals();
                }
            });
            journalBody.addEventListener('click', function (event) {
                const button = event.target.closest('.line-remove');
                if (button && journalBody.children.length > 0) {
                    button.closest('tr').remove();
                    calculateTotals();
                }
            });

            addReceivedLine();
            addJournalLine();

            const toast = document.getElementById('reconciliationToast');
            if (toast) {
                requestAnimationFrame(() => toast.classList.add('is-visible'));
                setTimeout(() => toast.classList.remove('is-visible'), 3500);
            }
        })();
    </script>
</body>
</html>
