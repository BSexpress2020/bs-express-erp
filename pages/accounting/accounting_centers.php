<?php
require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

function ensureAccountingCentersTables(PDO $pdo): void {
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
        "CREATE TRIGGER IF NOT EXISTS update_accounting_centers_updated_at
        AFTER UPDATE ON accounting_centers FOR EACH ROW
        BEGIN
            UPDATE accounting_centers SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
        END;"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS accounting_centers_audit_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            center_id INTEGER,
            action TEXT NOT NULL,
            user_id INTEGER,
            details TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );"
    );
}

function currentAuditUserId(): ?int {
    $user = getCurrentUser();
    return isset($user['id']) ? (int) $user['id'] : ($_SESSION['user_id'] ?? null);
}

function logAccountingCenterAudit(PDO $pdo, ?int $centerId, string $action, array $details = []): void {
    try {
        $stmt = $pdo->prepare('INSERT INTO accounting_centers_audit_log (center_id, action, user_id, details, created_at) VALUES (:center_id, :action, :user_id, :details, datetime("now"))');
        $stmt->execute([
            ':center_id' => $centerId,
            ':action' => $action,
            ':user_id' => currentAuditUserId(),
            ':details' => json_encode($details, JSON_UNESCAPED_UNICODE),
        ]);
    } catch (PDOException $e) {
        error_log('accounting_centers audit error: ' . $e->getMessage());
    }
}

function normalizeCenterDate(?string $value): ?string {
    $value = trim((string) $value);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
}

function centerPageSize(string $value): string {
    return in_array($value, ['10', '20', '50', '100', 'all'], true) ? $value : '10';
}

function paginateCenterRows(array $rows, string $pageSize, int $page): array {
    $total = count($rows);
    if ($pageSize === 'all') {
        return [$rows, 1, 1, $total];
    }
    $perPage = max(1, (int) $pageSize);
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));
    return [array_slice($rows, ($page - 1) * $perPage, $perPage), $page, $totalPages, $total];
}

function accountingCentersUrl(array $overrides = []): string {
    $params = array_merge($_GET, $overrides);
    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            unset($params[$key]);
        }
    }
    unset($params['add'], $params['edit_id']);
    return BASE_URL . 'pages/accounting/accounting_centers.php' . ($params ? '?' . http_build_query($params) : '');
}

function seedDefaultBsCenters(PDO $pdo): void {
    $seedRows = [
        ['BS-NE', 'รายงานส่งยอดภาคอีสาน', 'Region', 'ศูนย์รายงานยอดของภาคอีสาน'],
        ['BS-C5', 'รายงานบัญชีภาคกลางสาย5', 'Region', 'ศูนย์รายงานบัญชีภาคกลางสาย5'],
        ['BS-NET', 'บัญชีเครือข่าย', 'Channel', 'ศูนย์รายงานบัญชีเครือข่าย'],
        ['BS-LINE', 'บัญชีสายส่ง', 'Operation', 'ศูนย์รายงานสายส่ง'],
        ['BS-DP', 'บัญชี DropPoint', 'Service Point', 'ศูนย์รายงาน DropPoint'],
        ['BS-CALL', 'บัญชี Callin', 'Channel', 'ศูนย์รายงานช่องทาง Callin'],
        ['BS-SD', 'บัญชี Sale Driver', 'Sales', 'ศูนย์รายงาน Sale Driver'],
        ['BS-ONL', 'บัญชี Online', 'Channel', 'ศูนย์รายงานช่องทาง Online'],
        ['BS-PU', 'บัญชีงานเข้ารับ', 'Pickup', 'ศูนย์รายงานงานเข้ารับ'],
        ['BS-L3', 'บัญชีสาย3', 'Operation', 'ศูนย์รายงานสาย3'],
        ['BS-SBE', 'บัญชีสาขาใต้ทางด่วน', 'Branch', 'ศูนย์รายงานสาขาใต้ทางด่วน'],
    ];

    $stmt = $pdo->prepare('INSERT OR IGNORE INTO accounting_centers (center_code, center_name, center_type, description, status, created_at) VALUES (?, ?, ?, ?, "active", datetime("now"))');
    foreach ($seedRows as $row) {
        $stmt->execute($row);
    }
}

$page_title = 'ศูนย์รายงาน BS';
$pdo = getPDO();
ensureAccountingCentersTables($pdo);
seedDefaultBsCenters($pdo);
$csrf_token = generateCsrfToken();

$search = trim($_GET['search'] ?? '');
$filter_type = trim($_GET['filter_type'] ?? '');
$filter_status = trim($_GET['filter_status'] ?? '');
$pageSize = centerPageSize((string) ($_GET['page_size'] ?? '10'));
$page = max(1, (int) ($_GET['page'] ?? 1));
$edit_id = (int) ($_GET['edit_id'] ?? 0);
$message = $_SESSION['accounting_centers_message'] ?? '';
$error = $_SESSION['accounting_centers_error'] ?? '';
unset($_SESSION['accounting_centers_message'], $_SESSION['accounting_centers_error']);

$center = [
    'id' => 0,
    'center_code' => '',
    'center_name' => '',
    'center_type' => '',
    'description' => '',
    'status' => 'active',
    'effective_from' => '',
    'effective_to' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['accounting_centers_error'] = 'การส่งข้อมูลไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
        header('Location: ' . BASE_URL . 'pages/accounting/accounting_centers.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_center'])) {
    $center['id'] = (int) ($_POST['center_id'] ?? 0);
    $center['center_code'] = strtoupper(trim($_POST['center_code'] ?? ''));
    $center['center_name'] = trim($_POST['center_name'] ?? '');
    $center['center_type'] = trim($_POST['center_type'] ?? '');
    $center['description'] = trim($_POST['description'] ?? '');
    $center['status'] = in_array($_POST['status'] ?? 'active', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    $center['effective_from'] = normalizeCenterDate($_POST['effective_from'] ?? '') ?? '';
    $center['effective_to'] = normalizeCenterDate($_POST['effective_to'] ?? '') ?? '';

    if ($center['center_code'] === '' || $center['center_name'] === '') {
        $error = 'กรุณากรอกรหัสศูนย์และชื่อศูนย์รายงาน';
    } elseif ($center['effective_from'] !== '' && $center['effective_to'] !== '' && $center['effective_from'] > $center['effective_to']) {
        $error = 'วันที่เริ่มใช้ต้องไม่มากกว่าวันที่เลิกใช้';
    }

    if ($error === '') {
        try {
            if ($center['id'] > 0) {
                $beforeStmt = $pdo->prepare('SELECT * FROM accounting_centers WHERE id = ? AND deleted_at IS NULL');
                $beforeStmt->execute([$center['id']]);
                $before = $beforeStmt->fetch(PDO::FETCH_ASSOC);
                if (!$before) {
                    throw new RuntimeException('ไม่พบศูนย์รายงานที่ต้องการแก้ไข');
                }

                $stmt = $pdo->prepare('UPDATE accounting_centers SET center_code = :center_code, center_name = :center_name, center_type = :center_type, description = :description, status = :status, effective_from = :effective_from, effective_to = :effective_to WHERE id = :id');
                $stmt->execute([
                    ':center_code' => $center['center_code'],
                    ':center_name' => $center['center_name'],
                    ':center_type' => $center['center_type'],
                    ':description' => $center['description'],
                    ':status' => $center['status'],
                    ':effective_from' => $center['effective_from'] ?: null,
                    ':effective_to' => $center['effective_to'] ?: null,
                    ':id' => $center['id'],
                ]);
                logAccountingCenterAudit($pdo, $center['id'], 'update', ['before' => $before, 'after' => $center]);
                $_SESSION['accounting_centers_message'] = 'บันทึกศูนย์รายงานเรียบร้อยแล้ว';
            } else {
                $stmt = $pdo->prepare('INSERT INTO accounting_centers (center_code, center_name, center_type, description, status, effective_from, effective_to, created_at) VALUES (:center_code, :center_name, :center_type, :description, :status, :effective_from, :effective_to, datetime("now"))');
                $stmt->execute([
                    ':center_code' => $center['center_code'],
                    ':center_name' => $center['center_name'],
                    ':center_type' => $center['center_type'],
                    ':description' => $center['description'],
                    ':status' => $center['status'],
                    ':effective_from' => $center['effective_from'] ?: null,
                    ':effective_to' => $center['effective_to'] ?: null,
                ]);
                logAccountingCenterAudit($pdo, (int) $pdo->lastInsertId(), 'create', ['after' => $center]);
                $_SESSION['accounting_centers_message'] = 'เพิ่มศูนย์รายงานใหม่สำเร็จ';
            }
            header('Location: ' . BASE_URL . 'pages/accounting/accounting_centers.php');
            exit;
        } catch (PDOException $e) {
            $error = $e->getCode() === '23000' ? 'รหัสศูนย์นี้ถูกใช้งานแล้ว' : 'บันทึกข้อมูลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
            error_log('accounting_centers save error: ' . $e->getMessage());
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_center'])) {
    $delete_id = (int) ($_POST['delete_id'] ?? 0);
    try {
        $beforeStmt = $pdo->prepare('SELECT * FROM accounting_centers WHERE id = ? AND deleted_at IS NULL');
        $beforeStmt->execute([$delete_id]);
        $before = $beforeStmt->fetch(PDO::FETCH_ASSOC);
        if ($before) {
            $stmt = $pdo->prepare('UPDATE accounting_centers SET deleted_at = datetime("now"), deleted_by = :deleted_by, status = "inactive" WHERE id = :id AND deleted_at IS NULL');
            $stmt->execute([':deleted_by' => currentAuditUserId(), ':id' => $delete_id]);
            logAccountingCenterAudit($pdo, $delete_id, 'soft_delete', ['before' => $before]);
            $_SESSION['accounting_centers_message'] = 'ลบศูนย์รายงานเรียบร้อยแล้ว';
        } else {
            $_SESSION['accounting_centers_error'] = 'ไม่พบศูนย์รายงานที่ต้องการลบ';
        }
    } catch (PDOException $e) {
        error_log('accounting_centers delete error: ' . $e->getMessage());
        $_SESSION['accounting_centers_error'] = 'ลบข้อมูลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
    }
    header('Location: ' . BASE_URL . 'pages/accounting/accounting_centers.php');
    exit;
}

if ($edit_id > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $stmt = $pdo->prepare('SELECT * FROM accounting_centers WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$edit_id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        $center = array_merge($center, $existing);
    } else {
        $_SESSION['accounting_centers_error'] = 'ไม่พบศูนย์รายงานที่ต้องการแก้ไข';
        header('Location: ' . BASE_URL . 'pages/accounting/accounting_centers.php');
        exit;
    }
}

$typeOptions = $pdo->query("SELECT DISTINCT center_type FROM accounting_centers WHERE deleted_at IS NULL AND TRIM(COALESCE(center_type, '')) <> '' ORDER BY center_type")->fetchAll(PDO::FETCH_COLUMN);
$sql = 'SELECT * FROM accounting_centers WHERE deleted_at IS NULL';
$params = [];
if ($search !== '') {
    $sql .= ' AND (center_code LIKE :search OR center_name LIKE :search OR center_type LIKE :search OR description LIKE :search)';
    $params[':search'] = '%' . $search . '%';
}
if ($filter_type !== '') {
    $sql .= ' AND center_type = :center_type';
    $params[':center_type'] = $filter_type;
}
if ($filter_status !== '') {
    $sql .= ' AND status = :status';
    $params[':status'] = $filter_status;
}
$sql .= ' ORDER BY center_code COLLATE NOCASE ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$allCenters = $stmt->fetchAll(PDO::FETCH_ASSOC);
[$centers, $page, $totalPages, $totalRows] = paginateCenterRows($allCenters, $pageSize, $page);

$auditLogs = $pdo->query(
    'SELECT l.*, c.center_code, c.center_name, u.username
     FROM accounting_centers_audit_log l
     LEFT JOIN accounting_centers c ON l.center_id = c.id
     LEFT JOIN users u ON l.user_id = u.id
     ORDER BY l.created_at DESC
     LIMIT 20'
)->fetchAll(PDO::FETCH_ASSOC);

$activeCount = 0;
$inactiveCount = 0;
foreach ($allCenters as $row) {
    (($row['status'] ?? '') === 'active') ? $activeCount++ : $inactiveCount++;
}
$hasFilters = $search !== '' || $filter_type !== '' || $filter_status !== '';
$shouldOpenModal = isset($_GET['add']) || $center['id'] > 0 || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_center']) && $error !== '');
$shouldRedirectOnClose = isset($_GET['add']) || ($center['id'] > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST');
$pageSizeBaseUrl = accountingCentersUrl(['page' => 1, 'page_size' => null]);
$pageSizeSeparator = str_contains($pageSizeBaseUrl, '?') ? '&' : '?';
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
        .bs-center-page { --surface: var(--bg-card); --soft: var(--bg-hover); --line: var(--border-color); --muted: var(--text-muted); }
        .bs-center-page .d-flex, .bs-center-modal .d-flex { display: flex; }
        .bs-center-page .align-items-center { align-items: center; }
        .bs-center-page .justify-content-between { justify-content: space-between; }
        .bs-center-page .gap-2 { gap: .5rem; }
        .bs-center-page .mb-3, .bs-center-modal .mb-3 { margin-bottom: 1rem; }
        .bs-center-page .mb-4 { margin-bottom: 1.5rem; }
        .bs-center-page .mb-0 { margin-bottom: 0; }
        .bs-center-page .p-0 { padding: 0; }
        .bs-center-page .text-muted { color: var(--text-muted); }
        .bs-center-page .text-center { text-align: center; }
        .bs-center-page .form-label, .bs-center-modal .form-label { display: block; margin-bottom: .45rem; color: var(--text-muted); font-weight: 600; font-size: .9rem; }
        .bs-center-page .form-control, .bs-center-page .form-select, .bs-center-modal .form-control, .bs-center-modal .form-select {
            width: 100%; min-height: 2.75rem; padding: .72rem .95rem; border: 1px solid var(--border-color); border-radius: var(--border-radius-md);
            background: var(--bg-input); color: var(--text-main); font-family: inherit; font-size: .95rem; box-sizing: border-box;
        }
        .bs-center-page textarea.form-control, .bs-center-modal textarea.form-control { min-height: 6rem; resize: vertical; }
        .bs-center-page .btn-secondary, .bs-center-modal .btn-secondary { background: var(--text-muted); color: #fff; }
        .bs-center-page .btn-info { background: var(--info-color); color: #fff; }
        .bs-hero {
            display: flex; justify-content: space-between; gap: 1rem; align-items: center; padding: 1.25rem; margin-bottom: 1.25rem;
            border: 1px solid var(--line); border-radius: var(--border-radius-md); background: linear-gradient(135deg, rgba(25,118,210,.09), rgba(76,175,80,.08)), var(--surface); box-shadow: var(--box-shadow);
        }
        .bs-title { display: flex; align-items: center; gap: .85rem; margin: 0; }
        .bs-title-icon { display: inline-flex; align-items: center; justify-content: center; width: 2.75rem; height: 2.75rem; border-radius: var(--border-radius-md); background: var(--primary-color); color: #fff; }
        .bs-summary { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; min-width: min(100%, 500px); }
        .bs-summary-item { display: flex; align-items: center; gap: .75rem; border: 1px solid var(--line); border-radius: var(--border-radius-md); background: var(--surface); padding: .9rem 1rem; }
        .bs-summary-icon { display: inline-flex; align-items: center; justify-content: center; width: 2.35rem; height: 2.35rem; border-radius: var(--border-radius-md); background: var(--soft); color: var(--primary-color); }
        .bs-summary-label { color: var(--muted); font-size: .82rem; }
        .bs-summary-value { font-size: 1.35rem; font-weight: 700; line-height: 1.2; }
        .bs-actions { display: flex; gap: .75rem; flex-wrap: wrap; margin-top: 1rem; }
        .bs-filter-grid { display: grid; grid-template-columns: minmax(240px, 1fr) minmax(160px, .5fr) minmax(160px, .5fr) auto; gap: 1rem; align-items: end; }
        .bs-card-title { display: flex; justify-content: space-between; align-items: center; gap: 1rem; font-weight: 600; }
        .bs-table { min-width: 980px; }
        .bs-table th { background: var(--soft); white-space: nowrap; }
        .bs-code { color: var(--primary-color); font-weight: 700; white-space: nowrap; }
        .bs-status { display: inline-flex; gap: .35rem; align-items: center; padding: .42rem .65rem; border-radius: 999px; font-size: .78rem; font-weight: 700; }
        .bs-status::before { content: ""; width: .45rem; height: .45rem; border-radius: 999px; background: currentColor; }
        .bs-status.active { background: rgba(76,175,80,.14); color: var(--success-color); }
        .bs-status.inactive { background: rgba(117,117,117,.14); color: var(--text-muted); }
        .bs-actions-cell { display: inline-flex; gap: .4rem; white-space: nowrap; }
        .bs-actions-cell .btn { width: 2.25rem; height: 2.25rem; padding: 0; }
        .bs-actions-cell .btn i { margin-right: 0; }
        .bs-actions-cell form { margin: 0; }
        .bs-page-size { display: inline-flex; align-items: center; gap: .45rem; }
        .bs-page-size select { min-height: 2.25rem; padding: .35rem .65rem; min-width: 5.25rem; }
        .bs-pagination { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; padding: 1rem; border-top: 1px solid var(--line); color: var(--muted); }
        .bs-pagination-links { display: inline-flex; gap: .5rem; }
        .bs-pagination-links .btn[aria-disabled="true"] { opacity: .55; pointer-events: none; }
        .bs-modal { position: fixed; inset: 0; z-index: 1050; display: none; align-items: center; justify-content: center; padding: 1.5rem; }
        .bs-modal.is-open { display: flex; }
        .bs-modal-backdrop { position: absolute; inset: 0; background: rgba(20,24,31,.55); backdrop-filter: blur(3px); }
        .bs-modal-dialog { position: relative; z-index: 1; width: min(100%, 760px); max-height: calc(100vh - 3rem); overflow: hidden; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--border-radius-md); box-shadow: 0 24px 72px rgba(0,0,0,.28); }
        .bs-modal-header, .bs-modal-footer { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: 1rem 1.25rem; border-color: var(--border-color); }
        .bs-modal-header { border-bottom: 1px solid var(--border-color); background: linear-gradient(135deg, rgba(25,118,210,.08), rgba(76,175,80,.07)), var(--bg-card); }
        .bs-modal-footer { border-top: 1px solid var(--border-color); justify-content: flex-end; }
        .bs-modal-body { max-height: calc(100vh - 12rem); overflow-y: auto; padding: 1.25rem; }
        .bs-modal-title { margin: 0; font-size: 1.1rem; font-weight: 700; }
        .bs-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 1rem; }
        .bs-empty { padding: 2.5rem 1rem; text-align: center; color: var(--muted); }
        .bs-toast { position: fixed; right: 1.25rem; top: 1.25rem; z-index: 1100; display: none; gap: .85rem; width: min(92vw, 420px); padding: 1rem; border: 1px solid var(--border-color); border-left: 5px solid var(--success-color); border-radius: var(--border-radius-md); background: var(--bg-card); box-shadow: 0 18px 48px rgba(0,0,0,.22); }
        .bs-toast.is-visible { display: flex; }
        @media (max-width: 991.98px) { .bs-hero { align-items: stretch; flex-direction: column; } .bs-summary, .bs-filter-grid { min-width: 0; grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 575.98px) { .bs-summary, .bs-filter-grid, .bs-form-grid { grid-template-columns: 1fr; } .bs-card-title { align-items: flex-start; flex-direction: column; } .bs-modal { align-items: stretch; padding: .75rem; } }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
    <div class="main-content-pusher" id="mainContentPusher">
        <div class="main-content-wrapper">
            <main class="container-fluid mt-4 bs-center-page">
                <div class="bs-hero">
                    <div>
                        <h1 class="h3 bs-title"><span class="bs-title-icon"><i class="fas fa-bullseye"></i></span><span><?php echo htmlspecialchars($page_title); ?></span></h1>
                        <p class="text-muted mb-0">มิติที่ 2 สำหรับแยกรายงานตามพื้นที่ ช่องทาง สาขา และทีมงานของ BS</p>
                        <div class="bs-actions">
                            <button type="button" class="btn btn-success" data-open-center-modal><i class="fas fa-plus"></i> เพิ่มศูนย์รายงาน</button>
                            <a href="<?php echo BASE_URL; ?>pages/accounting/chart_of_accounts.php" class="btn btn-info"><i class="fas fa-sitemap"></i> กลับผังบัญชี</a>
                        </div>
                    </div>
                    <div class="bs-summary">
                        <div class="bs-summary-item"><span class="bs-summary-icon"><i class="fas fa-layer-group"></i></span><div><div class="bs-summary-label">ทั้งหมด</div><div class="bs-summary-value"><?php echo number_format($totalRows); ?></div></div></div>
                        <div class="bs-summary-item"><span class="bs-summary-icon"><i class="fas fa-check"></i></span><div><div class="bs-summary-label">ใช้งาน</div><div class="bs-summary-value"><?php echo number_format($activeCount); ?></div></div></div>
                        <div class="bs-summary-item"><span class="bs-summary-icon"><i class="fas fa-pause"></i></span><div><div class="bs-summary-label">ไม่ใช้งาน</div><div class="bs-summary-value"><?php echo number_format($inactiveCount); ?></div></div></div>
                    </div>
                </div>

                <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="bs-filter-grid">
                            <input type="hidden" name="page_size" value="<?php echo htmlspecialchars($pageSize); ?>">
                            <div>
                                <label for="search" class="form-label">ค้นหา</label>
                                <input type="search" name="search" id="search" class="form-control" placeholder="ค้นหาจากรหัส ชื่อ ประเภท รายละเอียด" value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div>
                                <label for="filter_type" class="form-label">ประเภท</label>
                                <select name="filter_type" id="filter_type" class="form-select">
                                    <option value="">ทั้งหมด</option>
                                    <?php foreach ($typeOptions as $type): ?>
                                        <option value="<?php echo htmlspecialchars($type); ?>" <?php echo $filter_type === $type ? 'selected' : ''; ?>><?php echo htmlspecialchars($type); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="filter_status" class="form-label">สถานะ</label>
                                <select name="filter_status" id="filter_status" class="form-select">
                                    <option value="">ทั้งหมด</option>
                                    <option value="active" <?php echo $filter_status === 'active' ? 'selected' : ''; ?>>ใช้งาน</option>
                                    <option value="inactive" <?php echo $filter_status === 'inactive' ? 'selected' : ''; ?>>ไม่ใช้งาน</option>
                                </select>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> ค้นหา</button>
                                <?php if ($hasFilters): ?><a href="<?php echo BASE_URL; ?>pages/accounting/accounting_centers.php" class="btn btn-secondary"><i class="fas fa-times"></i> ล้าง</a><?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">
                        <div class="bs-card-title">
                            <span>รายการศูนย์รายงาน BS</span>
                            <span class="d-flex align-items-center gap-2">
                                <span class="text-muted"><?php echo number_format($totalRows); ?> รายการ</span>
                                <label class="bs-page-size">
                                    <span class="text-muted">แสดง</span>
                                    <select class="form-select" onchange="window.location.href='<?php echo htmlspecialchars($pageSizeBaseUrl . $pageSizeSeparator); ?>page_size=' + encodeURIComponent(this.value)">
                                        <?php foreach (['10', '20', '50', '100', 'all'] as $option): ?>
                                            <option value="<?php echo $option; ?>" <?php echo $pageSize === $option ? 'selected' : ''; ?>><?php echo $option === 'all' ? 'ทั้งหมด' : $option; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </span>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0 bs-table">
                                <thead>
                                    <tr>
                                        <th>รหัสศูนย์</th>
                                        <th>ชื่อศูนย์รายงาน</th>
                                        <th>ประเภท</th>
                                        <th>รายละเอียด</th>
                                        <th>เริ่มใช้</th>
                                        <th>เลิกใช้</th>
                                        <th>สถานะ</th>
                                        <th class="text-center">จัดการ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($centers)): ?>
                                        <tr><td colspan="8"><div class="bs-empty"><i class="fas fa-folder-open"></i><div>ไม่พบศูนย์รายงานที่ตรงกับเงื่อนไข</div></div></td></tr>
                                    <?php else: ?>
                                        <?php foreach ($centers as $row): ?>
                                            <tr>
                                                <td class="bs-code"><?php echo htmlspecialchars($row['center_code']); ?></td>
                                                <td><?php echo htmlspecialchars($row['center_name']); ?></td>
                                                <td><?php echo htmlspecialchars($row['center_type'] ?: '-'); ?></td>
                                                <td><?php echo htmlspecialchars($row['description'] ?: '-'); ?></td>
                                                <td><?php echo htmlspecialchars($row['effective_from'] ?: '-'); ?></td>
                                                <td><?php echo htmlspecialchars($row['effective_to'] ?: '-'); ?></td>
                                                <td><span class="bs-status <?php echo $row['status'] === 'active' ? 'active' : 'inactive'; ?>"><?php echo $row['status'] === 'active' ? 'ใช้งาน' : 'ไม่ใช้งาน'; ?></span></td>
                                                <td class="text-center">
                                                    <div class="bs-actions-cell">
                                                        <a class="btn btn-sm btn-warning" href="<?php echo BASE_URL; ?>pages/accounting/accounting_centers.php?edit_id=<?php echo $row['id']; ?>" title="แก้ไข"><i class="fas fa-edit"></i></a>
                                                        <form method="POST" onsubmit="return confirm('ยืนยันลบศูนย์รายงานนี้?');">
                                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                                            <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($row['id']); ?>">
                                                            <button type="submit" name="delete_center" class="btn btn-sm btn-danger" title="ลบ"><i class="fas fa-trash"></i></button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="bs-pagination">
                            <span>หน้า <?php echo number_format($page); ?> / <?php echo number_format($totalPages); ?></span>
                            <div class="bs-pagination-links">
                                <a class="btn btn-sm btn-secondary" href="<?php echo htmlspecialchars(accountingCentersUrl(['page' => max(1, $page - 1)])); ?>" aria-disabled="<?php echo $page <= 1 ? 'true' : 'false'; ?>">ก่อนหน้า</a>
                                <a class="btn btn-sm btn-secondary" href="<?php echo htmlspecialchars(accountingCentersUrl(['page' => min($totalPages, $page + 1)])); ?>" aria-disabled="<?php echo $page >= $totalPages ? 'true' : 'false'; ?>">ถัดไป</a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header"><div class="bs-card-title"><span>Audit Log ล่าสุด</span><span class="text-muted"><?php echo number_format(count($auditLogs)); ?> รายการ</span></div></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead><tr><th>เวลา</th><th>Action</th><th>ศูนย์รายงาน</th><th>ผู้ใช้</th></tr></thead>
                                <tbody>
                                    <?php if (empty($auditLogs)): ?>
                                        <tr><td colspan="4"><div class="bs-empty">ยังไม่มีประวัติการเปลี่ยนแปลง</div></td></tr>
                                    <?php else: ?>
                                        <?php foreach ($auditLogs as $log): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($log['created_at']); ?></td>
                                                <td><span class="badge bg-info"><?php echo htmlspecialchars($log['action']); ?></span></td>
                                                <td><?php echo htmlspecialchars(trim(($log['center_code'] ?? '') . ' ' . ($log['center_name'] ?? '')) ?: '-'); ?></td>
                                                <td><?php echo htmlspecialchars($log['username'] ?: '-'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>

            <div id="centerModal" class="bs-modal<?php echo $shouldOpenModal ? ' is-open' : ''; ?>" role="dialog" aria-modal="true" aria-labelledby="centerModalTitle">
                <div class="bs-modal-backdrop" data-close-center-modal></div>
                <div class="bs-modal-dialog">
                    <form method="POST">
                        <div class="bs-modal-header">
                            <div>
                                <h2 class="bs-modal-title" id="centerModalTitle"><?php echo $center['id'] > 0 ? 'แก้ไขศูนย์รายงาน' : 'เพิ่มศูนย์รายงาน'; ?></h2>
                                <div class="text-muted">ใช้เป็นมิติที่ 2 คู่กับผังบัญชีในรายการบัญชี</div>
                            </div>
                            <button type="button" class="btn btn-secondary" data-close-center-modal><i class="fas fa-times"></i></button>
                        </div>
                        <div class="bs-modal-body">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            <input type="hidden" name="center_id" value="<?php echo htmlspecialchars($center['id']); ?>">
                            <div class="bs-form-grid">
                                <div class="mb-3">
                                    <label for="center_code" class="form-label">รหัสศูนย์ <span class="text-danger">*</span></label>
                                    <input type="text" name="center_code" id="center_code" class="form-control" value="<?php echo htmlspecialchars($center['center_code']); ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label for="center_name" class="form-label">ชื่อศูนย์รายงาน <span class="text-danger">*</span></label>
                                    <input type="text" name="center_name" id="center_name" class="form-control" value="<?php echo htmlspecialchars($center['center_name']); ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label for="center_type" class="form-label">ประเภท</label>
                                    <input type="text" name="center_type" id="center_type" class="form-control" value="<?php echo htmlspecialchars($center['center_type']); ?>" placeholder="Region, Channel, Branch">
                                </div>
                                <div class="mb-3">
                                    <label for="status" class="form-label">สถานะ</label>
                                    <select name="status" id="status" class="form-select">
                                        <option value="active" <?php echo $center['status'] === 'active' ? 'selected' : ''; ?>>ใช้งาน</option>
                                        <option value="inactive" <?php echo $center['status'] === 'inactive' ? 'selected' : ''; ?>>ไม่ใช้งาน</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="effective_from" class="form-label">วันที่เริ่มใช้</label>
                                    <input type="date" name="effective_from" id="effective_from" class="form-control" value="<?php echo htmlspecialchars($center['effective_from'] ?? ''); ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="effective_to" class="form-label">วันที่เลิกใช้</label>
                                    <input type="date" name="effective_to" id="effective_to" class="form-control" value="<?php echo htmlspecialchars($center['effective_to'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="description" class="form-label">รายละเอียด</label>
                                <textarea name="description" id="description" class="form-control" rows="3"><?php echo htmlspecialchars($center['description']); ?></textarea>
                            </div>
                        </div>
                        <div class="bs-modal-footer">
                            <button type="button" class="btn btn-secondary" data-close-center-modal><i class="fas fa-times"></i> ยกเลิก</button>
                            <button type="submit" name="save_center" class="btn btn-success"><i class="fas fa-save"></i> บันทึก</button>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($message): ?>
                <div id="bsCenterToast" class="bs-toast" role="status" aria-live="polite">
                    <span><i class="fas fa-check-circle"></i></span>
                    <div><strong>สำเร็จ</strong><div class="text-muted"><?php echo htmlspecialchars($message); ?></div></div>
                </div>
            <?php endif; ?>

            <?php include __DIR__ . '/../../includes/_footer.php'; ?>
        </div>
    </div>
    <script>
        (function () {
            const modal = document.getElementById('centerModal');
            const shouldRedirectOnClose = <?php echo $shouldRedirectOnClose ? 'true' : 'false'; ?>;
            const openButtons = document.querySelectorAll('[data-open-center-modal]');
            const closeButtons = document.querySelectorAll('[data-close-center-modal]');
            function openModal(event) {
                event && event.preventDefault();
                modal.classList.add('is-open');
                setTimeout(function () {
                    const input = document.getElementById('center_code');
                    input && input.focus();
                }, 50);
            }
            function closeModal() {
                modal.classList.remove('is-open');
                if (shouldRedirectOnClose) {
                    window.location.href = '<?php echo BASE_URL; ?>pages/accounting/accounting_centers.php';
                }
            }
            openButtons.forEach(function (button) { button.addEventListener('click', openModal); });
            closeButtons.forEach(function (button) { button.addEventListener('click', closeModal); });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
            });
            <?php if ($shouldOpenModal): ?>openModal();<?php endif; ?>
            const toast = document.getElementById('bsCenterToast');
            if (toast) {
                requestAnimationFrame(function () { toast.classList.add('is-visible'); });
                setTimeout(function () { toast.classList.remove('is-visible'); }, 3500);
            }
        })();
    </script>
</body>
</html>
