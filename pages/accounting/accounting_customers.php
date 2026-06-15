<?php
require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

function ensureCustomerAccountingProfilesTable(PDO $pdo): void {
    if (DB_TYPE === 'mysql') return;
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
            is_ledger_customer INTEGER NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (accounting_center_id) REFERENCES accounting_centers(id) ON DELETE SET NULL,
            FOREIGN KEY (default_account_id) REFERENCES chart_of_accounts(id) ON DELETE SET NULL
        );"
    );

    $pdo->exec(
        "CREATE TRIGGER IF NOT EXISTS update_customer_accounting_profiles_updated_at
        AFTER UPDATE ON customer_accounting_profiles FOR EACH ROW
        BEGIN
            UPDATE customer_accounting_profiles SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
        END;"
    );

    // ทีมบัญชี (สำหรับงบกำไรขาดทุนแยกทีม) — กันพังถ้ายังไม่ได้รัน migrate_create_teams.php
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS accounting_teams (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            team_no INTEGER NOT NULL UNIQUE,
            name TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME
        );"
    );
    $cols = array_column($pdo->query('PRAGMA table_info(customer_accounting_profiles)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('accounting_team_id', $cols, true)) {
        $pdo->exec('ALTER TABLE customer_accounting_profiles ADD COLUMN accounting_team_id INTEGER');
    }
    // ธง "ลูกค้าสมุดบัญชี" — 1 = สร้าง/ตั้งค่าเองผ่านหน้านี้ (ลูกค้าเติมเงิน), 0 = โปรไฟล์ที่ระบบสร้าง (เช่น seed ทีมสำหรับงบรายทีม)
    if (!in_array('is_ledger_customer', $cols, true)) {
        $pdo->exec('ALTER TABLE customer_accounting_profiles ADD COLUMN is_ledger_customer INTEGER NOT NULL DEFAULT 0');
    }
}

function accountingCustomersUrl(array $overrides = []): string {
    $params = array_merge($_GET, $overrides);
    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            unset($params[$key]);
        }
    }
    return BASE_URL . 'pages/accounting/accounting_customers.php' . ($params ? '?' . http_build_query($params) : '');
}

function normalizeRate($value): float {
    $rate = (float) str_replace(',', '', (string) $value);
    return max(0, min(100, round($rate, 2)));
}

$page_title = 'ข้อมูลลูกค้า';
$pdo = getPDO();
ensureCustomerAccountingProfilesTable($pdo);
$csrf_token = generateCsrfToken();

// ── AJAX: ค้นหาลูกค้าที่ยังไม่มี profile ────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'search_customers') {
    header('Content-Type: application/json; charset=utf-8');
    $q = '%' . trim($_GET['q'] ?? '') . '%';
    $stmt = $pdo->prepare(
        "SELECT c.id, c.branch_code, c.branch_name
         FROM customers c
         LEFT JOIN customer_accounting_profiles cap ON cap.customer_id = c.id
         WHERE cap.id IS NULL
           AND (c.branch_name LIKE ? OR c.branch_code LIKE ?)
         ORDER BY c.branch_name COLLATE NOCASE ASC
         LIMIT 30"
    );
    $stmt->execute([$q, $q]);
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE);
    exit;
}

$message = $_SESSION['accounting_customer_message'] ?? '';
$error = $_SESSION['accounting_customer_error'] ?? '';
unset($_SESSION['accounting_customer_message'], $_SESSION['accounting_customer_error']);

$search = trim($_GET['search'] ?? '');
$filterGroup = trim($_GET['customer_group'] ?? '');
$filterChannel = trim($_GET['channel'] ?? '');
$filterCenterId = max(0, (int) ($_GET['center_id'] ?? 0));
$viewAll = (($_GET['view'] ?? '') === 'all');
$editId = max(0, (int) ($_GET['edit_id'] ?? 0));
$sortBy = $_GET['sort_by'] ?? 'id';
$sortOrder = strtoupper($_GET['sort_order'] ?? 'DESC');
$allowedSorts = [
    'id' => 'c.id',
    'branch_code' => 'c.branch_code',
    'branch_name' => 'c.branch_name',
    'contact_name' => 'c.contact_name',
    'created_at' => 'c.created_at',
];
$sortColumn = $allowedSorts[$sortBy] ?? $allowedSorts['id'];
$sortOrder = $sortOrder === 'ASC' ? 'ASC' : 'DESC';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['accounting_customer_error'] = 'การส่งข้อมูลไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
        header('Location: ' . accountingCustomersUrl());
        exit;
    }

    if (isset($_POST['action']) && $_POST['action'] === 'delete_ledger') {
        $delCid = max(0, (int) ($_POST['customer_id'] ?? 0));
        if ($delCid > 0) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM customer_accounting_ledger WHERE customer_id = ?')->execute([$delCid]);
                $pdo->prepare('DELETE FROM customer_accounting_profiles WHERE customer_id = ?')->execute([$delCid]);
                $pdo->commit();
                $_SESSION['accounting_customer_message'] = 'ลบสมุดบัญชีเรียบร้อยแล้ว';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $_SESSION['accounting_customer_error'] = 'ลบสมุดบัญชีไม่สำเร็จ กรุณาลองใหม่';
            }
        }
        header('Location: ' . accountingCustomersUrl());
        exit;
    }

    $customerId = max(0, (int) ($_POST['customer_id'] ?? 0));
    $rcCode = trim($_POST['rc_code'] ?? '');
    $centerId = max(0, (int) ($_POST['accounting_center_id'] ?? 0));
    $teamId = max(0, (int) ($_POST['accounting_team_id'] ?? 0));
    $accountId = max(0, (int) ($_POST['default_account_id'] ?? 0));
    $channel = trim($_POST['channel'] ?? '');
    $taxId = trim($_POST['tax_id'] ?? '');
    $withholdingRate = normalizeRate($_POST['withholding_rate'] ?? 0);
    $bankName = trim($_POST['bank_name'] ?? '');
    $bankAccountName = trim($_POST['bank_account_name'] ?? '');
    $bankAccountNo = trim($_POST['bank_account_no'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $status = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';

    if ($customerId <= 0) {
        $_SESSION['accounting_customer_error'] = 'ไม่พบลูกค้าที่ต้องการตั้งค่าบัญชี';
        header('Location: ' . accountingCustomersUrl());
        exit;
    }

    try {
        $existsStmt = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE id = ?');
        $existsStmt->execute([$customerId]);
        if ((int) $existsStmt->fetchColumn() === 0) {
            throw new RuntimeException('ไม่พบข้อมูลลูกค้าในฐานข้อมูลกลาง');
        }

        $stmt = $pdo->prepare(
            'INSERT INTO customer_accounting_profiles
                (customer_id, rc_code, accounting_center_id, accounting_team_id, default_account_id, channel, withholding_rate, tax_id, bank_name, bank_account_name, bank_account_no, notes, status, deduction_rate, is_ledger_customer, created_at)
             VALUES
                (:customer_id, :rc_code, :accounting_center_id, :accounting_team_id, :default_account_id, :channel, :withholding_rate, :tax_id, :bank_name, :bank_account_name, :bank_account_no, :notes, :status, 0, 1, datetime("now"))
             ON CONFLICT(customer_id) DO UPDATE SET
                is_ledger_customer = 1,
                rc_code = excluded.rc_code,
                accounting_center_id = excluded.accounting_center_id,
                accounting_team_id = excluded.accounting_team_id,
                default_account_id = excluded.default_account_id,
                channel = excluded.channel,
                withholding_rate = excluded.withholding_rate,
                tax_id = excluded.tax_id,
                bank_name = excluded.bank_name,
                bank_account_name = excluded.bank_account_name,
                bank_account_no = excluded.bank_account_no,
                notes = excluded.notes,
                status = excluded.status'
        );
        $stmt->execute([
            ':customer_id' => $customerId,
            ':rc_code' => $rcCode,
            ':accounting_center_id' => $centerId > 0 ? $centerId : null,
            ':accounting_team_id' => $teamId > 0 ? $teamId : null,
            ':default_account_id' => $accountId > 0 ? $accountId : null,
            ':channel' => $channel,
            ':withholding_rate' => $withholdingRate,
            ':tax_id' => $taxId,
            ':bank_name' => $bankName,
            ':bank_account_name' => $bankAccountName,
            ':bank_account_no' => $bankAccountNo,
            ':notes' => $notes,
            ':status' => $status,
        ]);

        $_SESSION['accounting_customer_message'] = 'บันทึกข้อมูลบัญชีลูกค้าเรียบร้อยแล้ว';
        header('Location: ' . accountingCustomersUrl(['edit_id' => null]));
        exit;
    } catch (Throwable $e) {
        error_log('accounting customer profile save error: ' . $e->getMessage());
        $_SESSION['accounting_customer_error'] = $e instanceof RuntimeException ? $e->getMessage() : 'บันทึกข้อมูลบัญชีลูกค้าไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
        header('Location: ' . accountingCustomersUrl(['edit_id' => $customerId]));
        exit;
    }
}

$centers = $pdo->query('SELECT id, center_code, center_name FROM accounting_centers WHERE deleted_at IS NULL AND status = "active" ORDER BY center_code COLLATE NOCASE ASC')->fetchAll(PDO::FETCH_ASSOC);
$teams = $pdo->query('SELECT id, team_no, name FROM accounting_teams WHERE status = "active" ORDER BY team_no ASC')->fetchAll(PDO::FETCH_ASSOC);
$accounts = $pdo->query('SELECT id, account_code, account_name, account_group FROM chart_of_accounts WHERE deleted_at IS NULL AND status = "active" AND parent_account_id IS NULL ORDER BY account_code COLLATE NOCASE ASC')->fetchAll(PDO::FETCH_ASSOC);
$groups = $pdo->query("SELECT DISTINCT customer_group FROM customers WHERE TRIM(COALESCE(customer_group, '')) <> '' ORDER BY customer_group COLLATE NOCASE ASC")->fetchAll(PDO::FETCH_COLUMN);
$channels = ['DP', 'CALLIN', 'ONLINE', 'SD', 'NETWORK', 'PICKUP', 'BRANCH', 'DC สาย 5', 'OTHER'];

$where = [];
$params = [];
if ($search !== '') {
    $where[] = '(c.branch_code LIKE :search OR c.branch_name LIKE :search OR c.contact_name LIKE :search OR c.phone LIKE :search OR cap.rc_code LIKE :search)';
    $params[':search'] = '%' . $search . '%';
}
if ($filterGroup !== '') {
    $where[] = 'c.customer_group = :customer_group';
    $params[':customer_group'] = $filterGroup;
}
if ($filterChannel !== '') {
    $where[] = 'cap.channel = :channel';
    $params[':channel'] = $filterChannel;
}
if ($filterCenterId > 0) {
    $where[] = 'cap.accounting_center_id = :center_id';
    $params[':center_id'] = $filterCenterId;
}
if (!$viewAll) {
    // ค่าเริ่มต้น: เฉพาะลูกค้าสมุดบัญชีที่สร้างเอง — โปรไฟล์ที่ระบบ seed (ทีม/นำเข้า) ดูได้ผ่านมุมมอง "ทั้งหมด"
    $where[] = 'cap.is_ledger_customer = 1';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "
    SELECT
        c.id,
        c.branch_code,
        c.branch_name,
        c.customer_group,
        c.contact_name,
        c.phone,
        c.tax_id AS customer_tax_id,
        c.created_at,
        loc.address,
        loc.subdistrict,
        loc.district,
        loc.province,
        loc.postal_code,
        cap.rc_code,
        cap.channel,
        cap.withholding_rate,
        cap.tax_id AS accounting_tax_id,
        cap.bank_name,
        cap.bank_account_name,
        cap.id AS cap_id,
        cap.bank_account_no,
        cap.notes,
        cap.status AS accounting_status,
        ac.center_code,
        ac.center_name,
        cap.accounting_team_id,
        at.team_no,
        at.name AS team_name,
        coa.account_code,
        coa.account_name
    FROM customer_accounting_profiles cap
    INNER JOIN customers c ON c.id = cap.customer_id
    LEFT JOIN accounting_centers ac ON ac.id = cap.accounting_center_id
    LEFT JOIN accounting_teams at ON at.id = cap.accounting_team_id
    LEFT JOIN chart_of_accounts coa ON coa.id = cap.default_account_id
    LEFT JOIN customer_locations loc ON loc.id = (
        SELECT cl.id
        FROM customer_locations cl
        WHERE cl.customer_id = c.id
        ORDER BY cl.is_primary DESC, cl.id ASC
        LIMIT 1
    )
    {$whereSql}
    ORDER BY {$sortColumn} COLLATE NOCASE {$sortOrder}, c.id DESC
    LIMIT 300
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

$editCustomer = null;
if ($editId > 0) {
    $editStmt = $pdo->prepare($sql = "
        SELECT
            c.id,
            c.branch_code,
            c.branch_name,
            c.customer_group,
            c.contact_name,
            c.phone,
            c.tax_id AS customer_tax_id,
            cap.rc_code,
            cap.accounting_center_id,
            cap.accounting_team_id,
            cap.default_account_id,
            cap.channel,
            cap.withholding_rate,
            cap.tax_id AS accounting_tax_id,
            cap.bank_name,
            cap.bank_account_name,
            cap.bank_account_no,
            cap.id AS cap_id,
            cap.notes,
            COALESCE(cap.status, 'active') AS accounting_status
        FROM customers c
        LEFT JOIN customer_accounting_profiles cap ON cap.customer_id = c.id
        WHERE c.id = ?
    ");
    $editStmt->execute([$editId]);
    $editCustomer = $editStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$configuredCount = (int) $pdo->query('SELECT COUNT(*) FROM customer_accounting_profiles')->fetchColumn();
$totalCustomers = (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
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
        .accounting-customer-page .page-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 1rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border-color);
        }
        .accounting-customer-page .page-toolbar h1 {
            display: flex;
            align-items: center;
            gap: .55rem;
            margin: 0;
            font-size: 1.75rem;
            font-weight: 800;
        }
        .accounting-customer-page .toolbar-actions {
            display: flex;
            gap: .45rem;
            flex-wrap: wrap;
        }
        .accounting-customer-page .filter-card,
        .accounting-customer-page .data-card,
        .accounting-customer-page .form-card {
            border: 1px solid var(--border-color);
            border-radius: .35rem;
            background: var(--bg-card);
            box-shadow: 0 2px 8px rgba(0,0,0,.08);
        }
        .accounting-customer-page .filter-card {
            padding: 1.25rem;
        }
        .accounting-customer-page .customer-table {
            min-width: 1180px;
            margin-bottom: 0;
        }
        .accounting-customer-page .customer-table th {
            background: var(--bg-hover);
            white-space: nowrap;
            font-weight: 700;
        }
        .accounting-customer-page .customer-table td {
            vertical-align: middle;
        }
        .accounting-customer-page .customer-table tbody tr:nth-child(odd) {
            background: rgba(0,0,0,.035);
        }
        .accounting-customer-page .address-cell {
            max-width: 260px;
            white-space: normal;
            color: var(--text-muted);
            font-size: .9rem;
        }
        .accounting-customer-page .badge-soft {
            background: #6c757d;
            color: #fff;
            font-size: .72rem;
        }
        .accounting-customer-page .icon-btn {
            width: 44px;
            height: 30px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            margin: 0 .12rem;
            border-radius: .35rem;
        }
        .accounting-customer-page .form-card {
            border-left: 5px solid #dc3545;
        }
        @media (max-width: 767.98px) {
            .accounting-customer-page .page-toolbar {
                align-items: stretch;
                flex-direction: column;
            }
            .accounting-customer-page .toolbar-actions {
                display: grid;
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
    <div class="main-content-pusher">
        <main class="main-container main-container-fluid accounting-customer-page">
            <div class="page-toolbar mb-3">
                <h1><i class="fas fa-address-book"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <div class="toolbar-actions">
                    <button type="button" class="btn btn-danger"><i class="fas fa-file-import"></i> นำเข้า</button>
                    <a href="<?php echo BASE_URL; ?>actions/export_customers.php" class="btn btn-primary"><i class="fas fa-file-export"></i> ส่งออก</a>
                    <button type="button" class="btn btn-success" onclick="openAddCustomerModal()"><i class="fas fa-user-plus"></i> เพิ่มลูกค้า</button>
                </div>
            </div>

            <?php if ($message): ?><div class="alert alert-success"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
            <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

            <?php if ($editCustomer): ?>
                <div class="card form-card mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <strong><i class="fas fa-sliders-h"></i> ตั้งค่าบัญชีลูกค้า: <?php echo htmlspecialchars($editCustomer['branch_name']); ?></strong>
                        <a href="<?php echo accountingCustomersUrl(['edit_id' => null]); ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-times"></i> ปิด</a>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="row g-3">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            <input type="hidden" name="customer_id" value="<?php echo (int) $editCustomer['id']; ?>">
                            <div class="col-md-3">
                                <label class="form-label">รหัส RC / สาขา</label>
                                <input type="text" name="rc_code" class="form-control" value="<?php echo htmlspecialchars($editCustomer['rc_code'] ?: $editCustomer['branch_code']); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">ช่องทาง</label>
                                <select name="channel" class="form-select">
                                    <option value="">เลือกช่องทาง</option>
                                    <?php foreach ($channels as $channel): ?>
                                        <option value="<?php echo htmlspecialchars($channel); ?>" <?php echo ($editCustomer['channel'] === $channel ? 'selected' : ''); ?>><?php echo htmlspecialchars($channel); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">ศูนย์ BS</label>
                                <select name="accounting_center_id" class="form-select">
                                    <option value="">ยังไม่กำหนด</option>
                                    <?php foreach ($centers as $center): ?>
                                        <option value="<?php echo (int) $center['id']; ?>" <?php echo ((int) ($editCustomer['accounting_center_id'] ?? 0) === (int) $center['id'] ? 'selected' : ''); ?>>
                                            <?php echo htmlspecialchars($center['center_code'] . ' - ' . $center['center_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">ทีม (ลงบัญชีทีม)</label>
                                <select name="accounting_team_id" class="form-select">
                                    <option value="">ใช้ทีมตามศูนย์ (อัตโนมัติ)</option>
                                    <?php foreach ($teams as $team): ?>
                                        <option value="<?php echo (int) $team['id']; ?>" <?php echo ((int) ($editCustomer['accounting_team_id'] ?? 0) === (int) $team['id'] ? 'selected' : ''); ?>>
                                            ทีม<?php echo (int) $team['team_no']; ?> <?php echo htmlspecialchars($team['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">ระบุเฉพาะลูกค้าที่ทีมไม่ตรงกับศูนย์ (เช่น CALLIN/Online/DropPoint)</small>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">สถานะ</label>
                                <select name="status" class="form-select">
                                    <option value="active" <?php echo (($editCustomer['accounting_status'] ?? 'active') === 'active' ? 'selected' : ''); ?>>ใช้งาน</option>
                                    <option value="inactive" <?php echo (($editCustomer['accounting_status'] ?? '') === 'inactive' ? 'selected' : ''); ?>>พักใช้งาน</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">หมวดบัญชีเริ่มต้น</label>
                                <select name="default_account_id" class="form-select">
                                    <option value="">ยังไม่กำหนด</option>
                                    <?php foreach ($accounts as $account): ?>
                                        <option value="<?php echo (int) $account['id']; ?>" <?php echo ((int) ($editCustomer['default_account_id'] ?? 0) === (int) $account['id'] ? 'selected' : ''); ?>>
                                            <?php echo htmlspecialchars($account['account_code'] . ' - ' . $account['account_name'] . ($account['account_group'] ? ' / ' . $account['account_group'] : '')); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">เลขผู้เสียภาษี</label>
                                <input type="text" name="tax_id" class="form-control" value="<?php echo htmlspecialchars((string)($editCustomer['accounting_tax_id'] ?: ($editCustomer['customer_tax_id'] ?? ''))); ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label">หัก ณ ที่จ่าย (%)</label>
                                <input type="number" name="withholding_rate" class="form-control" step="0.01" min="0" max="100" value="<?php echo htmlspecialchars((string) ($editCustomer['withholding_rate'] ?? 0)); ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">ธนาคาร</label>
                                <input type="text" name="bank_name" class="form-control" value="<?php echo htmlspecialchars($editCustomer['bank_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">ชื่อบัญชี</label>
                                <input type="text" name="bank_account_name" class="form-control" value="<?php echo htmlspecialchars($editCustomer['bank_account_name'] ?? ''); ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">เลขบัญชี</label>
                                <input type="text" name="bank_account_no" class="form-control" value="<?php echo htmlspecialchars($editCustomer['bank_account_no'] ?? ''); ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label">หมายเหตุบัญชี</label>
                                <textarea name="notes" class="form-control" rows="2"><?php echo htmlspecialchars($editCustomer['notes'] ?? ''); ?></textarea>
                            </div>
                            <div class="col-12 d-flex gap-2 justify-content-end align-items-center flex-wrap">
                                <a href="<?php echo accountingCustomersUrl(['edit_id' => null]); ?>" class="btn btn-outline-secondary">ยกเลิก</a>
                                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> บันทึกตั้งค่า</button>
                                <?php if (!empty($editCustomer['cap_id'])): ?>
                                <a href="<?php echo BASE_URL; ?>pages/accounting/customer_ledger.php?customer_id=<?php echo (int)$editCustomer['id']; ?>"
                                   class="btn btn-success">
                                  <i class="fas fa-book-open"></i> เปิดสมุดบัญชี
                                </a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <div class="filter-card mb-3">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-lg-3">
                        <label class="form-label">ค้นหา</label>
                        <input type="search" name="search" class="form-control" placeholder="ค้นหาจากรหัสสาขา, ชื่อสาขา/ลูกค้า, ผู้ติดต่อ..." value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    <div class="col-lg-2">
                        <label class="form-label">มุมมอง</label>
                        <select name="view" class="form-select">
                            <option value="">ลูกค้าสมุดบัญชี</option>
                            <option value="all" <?php echo $viewAll ? 'selected' : ''; ?>>ทั้งหมด (รวมทีม/นำเข้า)</option>
                        </select>
                    </div>
                    <div class="col-lg-2">
                        <label class="form-label">กลุ่มลูกค้า</label>
                        <select name="customer_group" class="form-select">
                            <option value="">ทั้งหมด</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo htmlspecialchars($group); ?>" <?php echo ($filterGroup === $group ? 'selected' : ''); ?>><?php echo htmlspecialchars($group); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-lg-2">
                        <label class="form-label">จัดเรียงตาม</label>
                        <select name="sort_by" class="form-select">
                            <option value="id" <?php echo $sortBy === 'id' ? 'selected' : ''; ?>>ID</option>
                            <option value="branch_code" <?php echo $sortBy === 'branch_code' ? 'selected' : ''; ?>>รหัสสาขา</option>
                            <option value="branch_name" <?php echo $sortBy === 'branch_name' ? 'selected' : ''; ?>>ชื่อสาขา/ลูกค้า</option>
                            <option value="contact_name" <?php echo $sortBy === 'contact_name' ? 'selected' : ''; ?>>ผู้ติดต่อ</option>
                            <option value="created_at" <?php echo $sortBy === 'created_at' ? 'selected' : ''; ?>>วันที่สร้าง</option>
                        </select>
                    </div>
                    <div class="col-lg-1">
                        <label class="form-label">ลำดับ</label>
                        <select name="sort_order" class="form-select">
                            <option value="DESC" <?php echo $sortOrder === 'DESC' ? 'selected' : ''; ?>>มากไปน้อย</option>
                            <option value="ASC" <?php echo $sortOrder === 'ASC' ? 'selected' : ''; ?>>น้อยไปมาก</option>
                        </select>
                    </div>
                    <div class="col-lg-2 d-grid">
                        <button type="submit" class="btn btn-danger"><i class="fas fa-filter"></i> กรองข้อมูล</button>
                    </div>
                    <?php if ($search !== '' || $filterGroup !== '' || $filterChannel !== '' || $filterCenterId > 0 || $viewAll): ?>
                        <div class="col-12">
                            <a href="<?php echo BASE_URL; ?>pages/accounting/accounting_customers.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-times"></i> ล้างตัวกรอง</a>
                        </div>
                    <?php endif; ?>
                </form>
            </div>

            <div class="data-card">
                <div class="card-body p-0">
                    <div class="px-3 py-2 border-bottom small text-muted">วันที่สร้าง</div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 customer-table">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>รหัสสาขา</th>
                                    <th>ชื่อสาขา/ลูกค้า</th>
                                    <th>ผู้ติดต่อหลัก</th>
                                    <th>เบอร์โทรหลัก</th>
                                    <th>กลุ่ม</th>
                                    <th>ที่อยู่</th>
                                    <th>วันที่สร้าง</th>
                                    <th class="text-center">ดำเนินการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($customers)): ?>
                                    <tr><td colspan="9" class="text-center p-4 text-muted">ไม่พบข้อมูลลูกค้าตามเงื่อนไข</td></tr>
                                <?php else: ?>
                                    <?php foreach ($customers as $customer): ?>
                                        <?php
                                            $addressParts = array_filter([
                                                $customer['address'] ?? '',
                                                $customer['subdistrict'] ?? '',
                                                $customer['district'] ?? '',
                                                $customer['province'] ?? '',
                                                $customer['postal_code'] ?? '',
                                            ]);
                                            $hasProfile = !empty($customer['cap_id']);
                                        ?>
                                        <tr>
                                            <td><?php echo (int) $customer['id']; ?></td>
                                            <td><?php echo htmlspecialchars($customer['branch_code'] ?: '-'); ?></td>
                                            <td><strong><?php echo htmlspecialchars($customer['branch_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($customer['contact_name'] ?: '-'); ?></td>
                                            <td><?php echo htmlspecialchars($customer['phone'] ?: '-'); ?></td>
                                            <td><span class="badge badge-soft"><?php echo htmlspecialchars($customer['customer_group'] ?: '-'); ?></span></td>
                                            <td class="address-cell"><?php echo htmlspecialchars($addressParts ? implode(' ', $addressParts) : '-'); ?></td>
                                            <td><?php echo !empty($customer['created_at']) ? htmlspecialchars(date('d/m/Y', strtotime($customer['created_at']))) : '-'; ?></td>
                                            <td class="text-center text-nowrap">
                                                <a href="<?php echo BASE_URL; ?>pages/customer_details.php?id=<?php echo (int) $customer['id']; ?>" class="btn btn-success icon-btn" title="ข้อมูลลูกค้า"><i class="fas fa-user-circle"></i></a>
                                                <a href="<?php echo BASE_URL; ?>pages/edit_customer.php?id=<?php echo (int) $customer['id']; ?>" class="btn btn-warning icon-btn" title="แก้ไขข้อมูลลูกค้า"><i class="fas fa-edit"></i></a>
                                                <?php if ($hasProfile): ?>
                                                    <a href="<?php echo BASE_URL; ?>pages/accounting/customer_ledger.php?customer_id=<?php echo (int) $customer['id']; ?>" class="btn btn-info icon-btn" title="สมุดบัญชีลูกค้า"><i class="fas fa-book-open"></i></a>
                                                <?php endif; ?>
                                                <a href="<?php echo accountingCustomersUrl(['edit_id' => (int) $customer['id']]); ?>" class="btn btn-primary icon-btn" title="<?php echo $hasProfile ? 'แก้ตั้งค่าบัญชี' : 'เปิดสมุดบัญชี'; ?>"><i class="fas fa-<?php echo $hasProfile ? 'sliders-h' : 'book-medical'; ?>"></i></a>
                                                <?php if ($hasProfile): ?>
                                                    <form method="POST" style="display:inline;" onsubmit="return confirm('ลบสมุดบัญชีของ <?php echo htmlspecialchars($customer['branch_name']); ?> ?\n\nจะลบประวัติและข้อมูลทั้งหมด ไม่สามารถกู้คืนได้');">
                                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                                        <input type="hidden" name="action" value="delete_ledger">
                                                        <input type="hidden" name="customer_id" value="<?php echo (int) $customer['id']; ?>">
                                                        <button type="submit" class="btn btn-danger icon-btn" title="ลบสมุดบัญชี"><i class="fas fa-trash"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>

<!-- ── Modal: เพิ่มลูกค้าใหม่ (ต้องอยู่ก่อน _footer.php ซึ่งปิด </body>) ── -->
<div class="modal fade" id="addCustomerModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="fas fa-user-plus"></i> เลือกลูกค้าเพื่อสร้างสมุดบัญชี</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <input type="text" id="acSearchInput" class="form-control" placeholder="ค้นหาชื่อลูกค้า หรือรหัสสาขา…" autocomplete="off">
          <small class="text-muted">แสดงเฉพาะลูกค้าที่ยังไม่มีสมุดบัญชี</small>
        </div>
        <div id="acSearchResults" style="max-height:380px;overflow-y:auto">
          <div class="text-center text-muted py-4"><i class="fas fa-search"></i> พิมพ์เพื่อค้นหา</div>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const _acSearchUrl = '<?= htmlspecialchars(BASE_URL) ?>pages/accounting/accounting_customers.php?action=search_customers';
const _acBaseUrl   = '<?= htmlspecialchars(accountingCustomersUrl()) ?>';

function openAddCustomerModal() {
  document.getElementById('acSearchInput').value = '';
  document.getElementById('acSearchResults').innerHTML =
    '<div class="text-center text-muted py-4"><i class="fas fa-search"></i> พิมพ์เพื่อค้นหา</div>';
  new bootstrap.Modal(document.getElementById('addCustomerModal')).show();
  setTimeout(() => document.getElementById('acSearchInput').focus(), 400);
}

let _acTimer = null;
document.getElementById('acSearchInput').addEventListener('input', function() {
  clearTimeout(_acTimer);
  const q = this.value.trim();
  if (q.length < 1) {
    document.getElementById('acSearchResults').innerHTML =
      '<div class="text-center text-muted py-4"><i class="fas fa-search"></i> พิมพ์เพื่อค้นหา</div>';
    return;
  }
  document.getElementById('acSearchResults').innerHTML =
    '<div class="text-center text-muted py-3"><div class="spinner-border spinner-border-sm"></div> กำลังค้นหา…</div>';
  _acTimer = setTimeout(() => {
    fetch(_acSearchUrl + '&q=' + encodeURIComponent(q))
      .then(r => r.json())
      .then(rows => {
        if (!rows.length) {
          document.getElementById('acSearchResults').innerHTML =
            '<div class="text-center text-muted py-4">ไม่พบลูกค้า หรือทุกรายมีสมุดบัญชีแล้ว</div>';
          return;
        }
        document.getElementById('acSearchResults').innerHTML = rows.map(r => `
          <div class="d-flex align-items-center justify-content-between border-bottom py-2 px-1"
               style="cursor:pointer" onclick="selectCustomer(${r.id})">
            <div>
              <strong>${escHtml(r.branch_name)}</strong>
              ${r.branch_code ? `<span class="text-muted ms-2 small">${escHtml(r.branch_code)}</span>` : ''}
            </div>
            <button class="btn btn-sm btn-success">เลือก <i class="fas fa-arrow-right"></i></button>
          </div>`).join('');
      });
  }, 300);
});

function selectCustomer(customerId) {
  bootstrap.Modal.getInstance(document.getElementById('addCustomerModal'))?.hide();
  window.location.href = _acBaseUrl + '&edit_id=' + customerId;
}

function escHtml(s) {
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
</script>

        <?php include __DIR__ . '/../../includes/_footer.php'; ?>
    </div>
