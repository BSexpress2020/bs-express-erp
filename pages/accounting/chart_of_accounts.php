<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../services/InputHelpers.php';
requireLogin();

function ensureChartOfAccountsTableExists(PDO $pdo) {
    if (DB_TYPE === 'mysql') return;
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS chart_of_accounts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_code TEXT NOT NULL UNIQUE,
            account_name TEXT NOT NULL,
            category TEXT,
            type TEXT,
            account_group TEXT,
            description TEXT,
            status TEXT NOT NULL DEFAULT 'active',
            parent_account_id INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME,
            FOREIGN KEY (parent_account_id) REFERENCES chart_of_accounts(id) ON DELETE SET NULL
        );"
    );
    $pdo->exec(
        "CREATE TRIGGER IF NOT EXISTS update_chart_of_accounts_updated_at
        AFTER UPDATE ON chart_of_accounts FOR EACH ROW
        BEGIN
            UPDATE chart_of_accounts SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
        END;"
    );
    $existingColumns = array_column($pdo->query('PRAGMA table_info(chart_of_accounts)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    $columnsToAdd = [
        'effective_from'    => 'DATE',
        'effective_to'      => 'DATE',
        'deleted_at'        => 'DATETIME',
        'deleted_by'        => 'INTEGER',
        'balance_sheet_type'=> 'TEXT',
    ];

    foreach ($columnsToAdd as $column => $definition) {
        if (!in_array($column, $existingColumns, true)) {
            $pdo->exec("ALTER TABLE chart_of_accounts ADD COLUMN {$column} {$definition}");
        }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS chart_of_accounts_audit_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_id INTEGER,
            action TEXT NOT NULL,
            user_id INTEGER,
            details TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );"
    );
}

function getCurrentUserIdForAudit(): ?int {
    $user = getCurrentUser();
    return isset($user['id']) ? (int) $user['id'] : ($_SESSION['user_id'] ?? null);
}

function logChartOfAccountsAudit(PDO $pdo, ?int $accountId, string $action, array $details = []): void {
    try {
        $stmt = $pdo->prepare('INSERT INTO chart_of_accounts_audit_log (account_id, action, user_id, details, created_at) VALUES (:account_id, :action, :user_id, :details, datetime("now"))');
        $stmt->execute([
            ':account_id' => $accountId,
            ':action' => $action,
            ':user_id' => getCurrentUserIdForAudit(),
            ':details' => json_encode($details, JSON_UNESCAPED_UNICODE),
        ]);
    } catch (PDOException $e) {
        error_log('chart_of_accounts audit error: ' . $e->getMessage());
    }
}

function normalizePageSize(string $value, int $default = 10) {
    $allowed = ['10', '20', '50', '100', 'all'];
    return in_array($value, $allowed, true) ? $value : (string) $default;
}

function paginateRows(array $rows, string $pageSize, int $page): array {
    $total = count($rows);
    if ($pageSize === 'all') {
        return [$rows, 1, 1, $total];
    }

    $perPage = max(1, (int) $pageSize);
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;

    return [array_slice($rows, $offset, $perPage), $page, $totalPages, $total];
}

function buildChartOfAccountsUrl(array $overrides = []): string {
    $params = array_merge($_GET, $overrides);
    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            unset($params[$key]);
        }
    }
    unset($params['export'], $params['add'], $params['edit_id']);

    return BASE_URL . 'pages/accounting/chart_of_accounts.php' . ($params ? '?' . http_build_query($params) : '');
}

function accountParentCreatesCycle(PDO $pdo, int $accountId, int $parentId): bool {
    if ($accountId <= 0 || $parentId <= 0) {
        return false;
    }

    $currentParentId = $parentId;
    $visited = [];
    $stmt = $pdo->prepare('SELECT parent_account_id FROM chart_of_accounts WHERE id = ?');

    while ($currentParentId > 0) {
        if ($currentParentId === $accountId) {
            return true;
        }

        if (isset($visited[$currentParentId])) {
            return true;
        }
        $visited[$currentParentId] = true;

        $stmt->execute([$currentParentId]);
        $nextParentId = $stmt->fetchColumn();
        if ($nextParentId === false || $nextParentId === null) {
            break;
        }

        $currentParentId = (int) $nextParentId;
    }

    return false;
}

$page_title = 'ผังบัญชี';
$pdo = getPDO();
ensureChartOfAccountsTableExists($pdo);
$csrf_token = generateCsrfToken();
$search = trim($_GET['search'] ?? '');
$filter_account_name = trim($_GET['filter_account_name'] ?? '');
$filter_category = trim($_GET['filter_category'] ?? '');
$filter_type = trim($_GET['filter_type'] ?? '');
$filter_account_group = trim($_GET['filter_account_group'] ?? '');
$accountPageSize = normalizePageSize((string) ($_GET['account_page_size'] ?? '10'));
$accountPage = max(1, (int) ($_GET['account_page'] ?? 1));
$auditPageSize = normalizePageSize((string) ($_GET['audit_page_size'] ?? '10'));
$auditPage = max(1, (int) ($_GET['audit_page'] ?? 1));
$edit_id = intval($_GET['edit_id'] ?? 0);
$message = '';
$error = '';
$accounts = [];
$parentAccounts = [];
$categoryOptions = [];
$typeOptions = [];
$accountGroupOptions = [];
$auditLogs = [];
$hasFilters = $search !== '' || $filter_account_name !== '' || $filter_category !== '' || $filter_type !== '' || $filter_account_group !== '';

$account = [
    'id' => 0,
    'account_code' => '',
    'account_name' => '',
    'category' => '',
    'type' => '',
    'account_group' => '',
    'balance_sheet_type' => '',
    'description' => '',
    'status' => 'active',
    'parent_account_id' => 0,
    'effective_from' => '',
    'effective_to' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['chart_of_accounts_error'] = 'การส่งข้อมูลไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
        header('Location: ' . BASE_URL . 'pages/accounting/chart_of_accounts.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_account'])) {
    $account['id'] = intval($_POST['account_id'] ?? 0);
    $account['account_code'] = trim($_POST['account_code'] ?? '');
    $account['account_name'] = trim($_POST['account_name'] ?? '');
    $account['category'] = trim($_POST['category'] ?? '');
    $account['type'] = trim($_POST['type'] ?? '');
    $account['account_group'] = trim($_POST['account_group'] ?? '');
    $account['balance_sheet_type'] = trim($_POST['balance_sheet_type'] ?? '');
    if (!in_array($account['balance_sheet_type'], ['asset', 'liability', 'equity', ''], true)) {
        $account['balance_sheet_type'] = '';
    }
    $account['description'] = trim($_POST['description'] ?? '');
    $account['status'] = trim($_POST['status'] ?? 'active');
    $account['parent_account_id'] = intval($_POST['parent_account_id'] ?? 0);
    $account['effective_from'] = normalizeDateInput($_POST['effective_from'] ?? '') ?? '';
    $account['effective_to'] = normalizeDateInput($_POST['effective_to'] ?? '') ?? '';

    if (!in_array($account['status'], ['active', 'inactive'], true)) {
        $account['status'] = 'active';
    }

    if (empty($account['account_code']) || empty($account['account_name'])) {
        $error = 'กรุณากรอกรหัสบัญชีและชื่อบัญชี';
    } elseif ($account['effective_from'] !== '' && $account['effective_to'] !== '' && $account['effective_from'] > $account['effective_to']) {
        $error = 'วันที่เริ่มใช้ต้องไม่มากกว่าวันที่เลิกใช้';
    } elseif ($account['parent_account_id'] === $account['id'] && $account['id'] !== 0) {
        $error = 'ไม่สามารถเลือกบัญชีเป็นบัญชีหลักของตัวเองได้';
    } elseif ($account['parent_account_id'] > 0) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM chart_of_accounts WHERE id = ?');
        $stmt->execute([$account['parent_account_id']]);

        if ((int) $stmt->fetchColumn() === 0) {
            $error = 'ไม่พบบัญชีหลักที่เลือก';
        } elseif (accountParentCreatesCycle($pdo, $account['id'], $account['parent_account_id'])) {
            $error = 'ไม่สามารถเลือกบัญชีลูกหรือบัญชีในสายเดียวกันเป็นบัญชีหลักได้';
        }
    }

    if (empty($error)) {
        try {
            if ($account['id'] > 0) {
                $beforeStmt = $pdo->prepare('SELECT * FROM chart_of_accounts WHERE id = ?');
                $beforeStmt->execute([$account['id']]);
                $before = $beforeStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $stmt = $pdo->prepare(
                    'UPDATE chart_of_accounts SET account_code = :account_code, account_name = :account_name, category = :category, type = :type, account_group = :account_group, balance_sheet_type = :balance_sheet_type, description = :description, status = :status, parent_account_id = :parent_account_id, effective_from = :effective_from, effective_to = :effective_to WHERE id = :id'
                );
                $stmt->execute([
                    ':account_code' => $account['account_code'],
                    ':account_name' => $account['account_name'],
                    ':category' => $account['category'],
                    ':type' => $account['type'],
                    ':account_group' => $account['account_group'],
                    ':balance_sheet_type' => $account['balance_sheet_type'] !== '' ? $account['balance_sheet_type'] : null,
                    ':description' => $account['description'],
                    ':status' => $account['status'],
                    ':parent_account_id' => $account['parent_account_id'] > 0 ? $account['parent_account_id'] : null,
                    ':effective_from' => $account['effective_from'] !== '' ? $account['effective_from'] : null,
                    ':effective_to' => $account['effective_to'] !== '' ? $account['effective_to'] : null,
                    ':id' => $account['id'],
                ]);
                logChartOfAccountsAudit($pdo, $account['id'], 'update', ['before' => $before, 'after' => $account]);
                $_SESSION['chart_of_accounts_message'] = 'บันทึกข้อมูลบัญชีเรียบร้อยแล้ว';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO chart_of_accounts (account_code, account_name, category, type, account_group, balance_sheet_type, description, status, parent_account_id, effective_from, effective_to, created_at) VALUES (:account_code, :account_name, :category, :type, :account_group, :balance_sheet_type, :description, :status, :parent_account_id, :effective_from, :effective_to, datetime("now"))'
                );
                $stmt->execute([
                    ':account_code' => $account['account_code'],
                    ':account_name' => $account['account_name'],
                    ':category' => $account['category'],
                    ':type' => $account['type'],
                    ':account_group' => $account['account_group'],
                    ':balance_sheet_type' => $account['balance_sheet_type'] !== '' ? $account['balance_sheet_type'] : null,
                    ':description' => $account['description'],
                    ':status' => $account['status'],
                    ':parent_account_id' => $account['parent_account_id'] > 0 ? $account['parent_account_id'] : null,
                    ':effective_from' => $account['effective_from'] !== '' ? $account['effective_from'] : null,
                    ':effective_to' => $account['effective_to'] !== '' ? $account['effective_to'] : null,
                ]);
                logChartOfAccountsAudit($pdo, (int) $pdo->lastInsertId(), 'create', ['after' => $account]);
                $_SESSION['chart_of_accounts_message'] = 'เพิ่มบัญชีใหม่สำเร็จ';
            }
            header('Location: ' . BASE_URL . 'pages/accounting/chart_of_accounts.php');
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $error = 'รหัสบัญชีนี้ถูกใช้งานแล้ว กรุณาใช้รหัสบัญชีอื่น';
            } else {
                error_log('chart_of_accounts save error: ' . $e->getMessage());
                $error = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล กรุณาลองใหม่อีกครั้ง';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_account'])) {
    $delete_id = intval($_POST['delete_id'] ?? 0);

    try {
        if ($delete_id <= 0) {
            $_SESSION['chart_of_accounts_error'] = 'ไม่พบบัญชีที่ต้องการลบ';
        } else {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM chart_of_accounts WHERE parent_account_id = ? AND deleted_at IS NULL');
            $stmt->execute([$delete_id]);
            $childrenCount = (int) $stmt->fetchColumn();
        }

        if ($delete_id > 0 && $childrenCount > 0) {
            $_SESSION['chart_of_accounts_error'] = 'ไม่สามารถลบบัญชีที่ยังมีบัญชีย่อยอยู่ได้';
        } elseif ($delete_id > 0) {
            $beforeStmt = $pdo->prepare('SELECT * FROM chart_of_accounts WHERE id = ? AND deleted_at IS NULL');
            $beforeStmt->execute([$delete_id]);
            $before = $beforeStmt->fetch(PDO::FETCH_ASSOC);

            if ($before) {
                $stmt = $pdo->prepare('UPDATE chart_of_accounts SET deleted_at = datetime("now"), deleted_by = :deleted_by, status = "inactive" WHERE id = :id AND deleted_at IS NULL');
                $stmt->execute([
                    ':deleted_by' => getCurrentUserIdForAudit(),
                    ':id' => $delete_id,
                ]);
                logChartOfAccountsAudit($pdo, $delete_id, 'soft_delete', ['before' => $before]);
                $_SESSION['chart_of_accounts_message'] = 'ลบบัญชีเรียบร้อยแล้ว';
            } else {
                $_SESSION['chart_of_accounts_message'] = 'ไม่พบบัญชีที่ต้องการลบ';
            }
        }
    } catch (PDOException $e) {
        error_log('chart_of_accounts delete error: ' . $e->getMessage());
        $_SESSION['chart_of_accounts_error'] = 'เกิดข้อผิดพลาดในการลบข้อมูล กรุณาลองใหม่อีกครั้ง';
    }
    header('Location: ' . BASE_URL . 'pages/accounting/chart_of_accounts.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_accounts'])) {
    try {
        if (!isset($_FILES['accounts_file']) || $_FILES['accounts_file']['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('กรุณาเลือกไฟล์ Excel');
        }

        $extension = strtolower(pathinfo($_FILES['accounts_file']['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, ['xlsx', 'xls', 'csv'], true)) {
            throw new RuntimeException('รองรับเฉพาะไฟล์ .xlsx, .xls หรือ .csv');
        }

        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['accounts_file']['tmp_name']);
        $rows = $spreadsheet->getActiveSheet()->toArray(null, true, true, true);
        if (count($rows) < 2) {
            throw new RuntimeException('ไม่พบข้อมูลในไฟล์นำเข้า');
        }

        $headerRow = array_shift($rows);
        $headers = [];
        foreach ($headerRow as $column => $label) {
            $key = strtolower(trim((string) $label));
            $headers[$key] = $column;
        }

        $pick = function (array $row, array $names) use ($headers): string {
            foreach ($names as $name) {
                $key = strtolower($name);
                if (isset($headers[$key])) {
                    return trim((string) ($row[$headers[$key]] ?? ''));
                }
            }
            return '';
        };

        $imported = 0;
        $updated = 0;
        $pdo->beginTransaction();

        foreach ($rows as $row) {
            $code = $pick($row, ['account_code', 'รหัสบัญชี']);
            $name = $pick($row, ['account_name', 'ชื่อบัญชี']);
            if ($code === '' || $name === '') {
                continue;
            }

            $parentCode = $pick($row, ['parent_account_code', 'บัญชีหลัก']);
            $parentId = null;
            if ($parentCode !== '') {
                $parentStmt = $pdo->prepare('SELECT id FROM chart_of_accounts WHERE account_code = ? AND deleted_at IS NULL');
                $parentStmt->execute([$parentCode]);
                $parentId = $parentStmt->fetchColumn() ?: null;
            }

            $payload = [
                'account_code' => $code,
                'account_name' => $name,
                'category' => $pick($row, ['category', 'หมวดหมู่']),
                'type' => $pick($row, ['type', 'ประเภท']),
                'account_group' => $pick($row, ['account_group', 'กลุ่มบัญชี']),
                'description' => $pick($row, ['description', 'รายละเอียด']),
                'status' => in_array($pick($row, ['status', 'สถานะ']), ['inactive', 'ไม่ใช้งาน'], true) ? 'inactive' : 'active',
                'parent_account_id' => $parentId,
                'effective_from' => normalizeDateInput($pick($row, ['effective_from', 'วันที่เริ่มใช้'])),
                'effective_to' => normalizeDateInput($pick($row, ['effective_to', 'วันที่เลิกใช้'])),
            ];

            $existingStmt = $pdo->prepare('SELECT * FROM chart_of_accounts WHERE account_code = ?');
            $existingStmt->execute([$code]);
            $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $stmt = $pdo->prepare('UPDATE chart_of_accounts SET account_name = :account_name, category = :category, type = :type, account_group = :account_group, description = :description, status = :status, parent_account_id = :parent_account_id, effective_from = :effective_from, effective_to = :effective_to, deleted_at = NULL, deleted_by = NULL WHERE account_code = :account_code');
                $stmt->execute([
                    ':account_code' => $payload['account_code'],
                    ':account_name' => $payload['account_name'],
                    ':category' => $payload['category'],
                    ':type' => $payload['type'],
                    ':account_group' => $payload['account_group'],
                    ':description' => $payload['description'],
                    ':status' => $payload['status'],
                    ':parent_account_id' => $payload['parent_account_id'],
                    ':effective_from' => $payload['effective_from'],
                    ':effective_to' => $payload['effective_to'],
                ]);
                logChartOfAccountsAudit($pdo, (int) $existing['id'], 'import_update', ['before' => $existing, 'after' => $payload]);
                $updated++;
            } else {
                $stmt = $pdo->prepare('INSERT INTO chart_of_accounts (account_code, account_name, category, type, account_group, description, status, parent_account_id, effective_from, effective_to, created_at) VALUES (:account_code, :account_name, :category, :type, :account_group, :description, :status, :parent_account_id, :effective_from, :effective_to, datetime("now"))');
                $stmt->execute([
                    ':account_code' => $payload['account_code'],
                    ':account_name' => $payload['account_name'],
                    ':category' => $payload['category'],
                    ':type' => $payload['type'],
                    ':account_group' => $payload['account_group'],
                    ':description' => $payload['description'],
                    ':status' => $payload['status'],
                    ':parent_account_id' => $payload['parent_account_id'],
                    ':effective_from' => $payload['effective_from'],
                    ':effective_to' => $payload['effective_to'],
                ]);
                logChartOfAccountsAudit($pdo, (int) $pdo->lastInsertId(), 'import_create', ['after' => $payload]);
                $imported++;
            }
        }

        $pdo->commit();
        $_SESSION['chart_of_accounts_message'] = "นำเข้าผังบัญชีสำเร็จ เพิ่มใหม่ {$imported} รายการ, อัปเดต {$updated} รายการ";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('chart_of_accounts import error: ' . $e->getMessage());
        $_SESSION['chart_of_accounts_error'] = $e instanceof RuntimeException ? $e->getMessage() : 'นำเข้าข้อมูลไม่สำเร็จ กรุณาตรวจสอบไฟล์อีกครั้ง';
    }
    header('Location: ' . BASE_URL . 'pages/accounting/chart_of_accounts.php');
    exit;
}

if ($edit_id > 0 && empty($_POST)) {
        $stmt = $pdo->prepare('SELECT * FROM chart_of_accounts WHERE id = ? AND deleted_at IS NULL');
    $stmt->execute([$edit_id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        $account = array_merge($account, $existing);
        $account['parent_account_id'] = $existing['parent_account_id'] ?? 0;
    } else {
        $_SESSION['chart_of_accounts_error'] = 'ไม่พบข้อมูลบัญชีที่ต้องการแก้ไข';
        header('Location: ' . BASE_URL . 'pages/accounting/chart_of_accounts.php');
        exit;
    }
}

try {
    $parentStmt = $pdo->query('SELECT id, account_code, account_name FROM chart_of_accounts WHERE deleted_at IS NULL ORDER BY account_code ASC');
    $parentAccounts = $parentStmt->fetchAll(PDO::FETCH_ASSOC);
    $categoryOptions = $pdo->query("SELECT DISTINCT category FROM chart_of_accounts WHERE deleted_at IS NULL AND TRIM(COALESCE(category, '')) <> '' ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);
    $typeOptions = $pdo->query("SELECT DISTINCT type FROM chart_of_accounts WHERE deleted_at IS NULL AND TRIM(COALESCE(type, '')) <> '' ORDER BY type ASC")->fetchAll(PDO::FETCH_COLUMN);
    $accountGroupOptions = $pdo->query("SELECT DISTINCT account_group FROM chart_of_accounts WHERE deleted_at IS NULL AND TRIM(COALESCE(account_group, '')) <> '' ORDER BY account_group ASC")->fetchAll(PDO::FETCH_COLUMN);

    $sql = 'SELECT a.*, p.account_code AS parent_code, p.account_name AS parent_name
            FROM chart_of_accounts a
            LEFT JOIN chart_of_accounts p ON a.parent_account_id = p.id';
    $params = [];
    $where = ['a.deleted_at IS NULL'];

    if ($search !== '') {
        $where[] = '(a.account_code LIKE :search OR a.account_name LIKE :search OR a.category LIKE :search OR a.type LIKE :search OR a.account_group LIKE :search)';
        $params[':search'] = '%' . $search . '%';
    }
    if ($filter_account_name !== '') {
        $where[] = 'a.account_name LIKE :filter_account_name';
        $params[':filter_account_name'] = '%' . $filter_account_name . '%';
    }
    if ($filter_category !== '') {
        $where[] = 'a.category = :filter_category';
        $params[':filter_category'] = $filter_category;
    }
    if ($filter_type !== '') {
        $where[] = 'a.type = :filter_type';
        $params[':filter_type'] = $filter_type;
    }
    if ($filter_account_group !== '') {
        $where[] = 'a.account_group = :filter_account_group';
        $params[':filter_account_group'] = $filter_account_group;
    }
    if (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY a.account_code COLLATE NOCASE ASC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $accountCodeSeedRows = $pdo->query('SELECT id, account_code, category, parent_account_id FROM chart_of_accounts WHERE deleted_at IS NULL')->fetchAll(PDO::FETCH_ASSOC);
    $auditLogs = $pdo->query(
        'SELECT l.*, a.account_code, a.account_name, u.username
         FROM chart_of_accounts_audit_log l
         LEFT JOIN chart_of_accounts a ON l.account_id = a.id
         LEFT JOIN users u ON l.user_id = u.id
         ORDER BY l.created_at DESC'
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('chart_of_accounts load error: ' . $e->getMessage());
    $error = 'ไม่สามารถโหลดข้อมูลผังบัญชีได้ กรุณาลองใหม่อีกครั้ง';
}

if (!empty($_SESSION['chart_of_accounts_message'])) {
    $message = $_SESSION['chart_of_accounts_message'];
    unset($_SESSION['chart_of_accounts_message']);
}
if (!empty($_SESSION['chart_of_accounts_error'])) {
    $error = $_SESSION['chart_of_accounts_error'];
    unset($_SESSION['chart_of_accounts_error']);
}

if (isset($_GET['export']) && in_array($_GET['export'], ['csv', 'xlsx'], true)) {
    $exportHeaders = ['รหัสบัญชี', 'ชื่อบัญชี', 'หมวดหมู่', 'ประเภท', 'กลุ่มบัญชี', 'บัญชีหลัก', 'รายละเอียด', 'สถานะ', 'วันที่เริ่มใช้', 'วันที่เลิกใช้'];
    $exportRows = [];
    foreach ($accounts as $row) {
        $exportRows[] = [
            $row['account_code'] ?? '',
            $row['account_name'] ?? '',
            $row['category'] ?? '',
            $row['type'] ?? '',
            $row['account_group'] ?? '',
            $row['parent_code'] ?? '',
            $row['description'] ?? '',
            ($row['status'] ?? '') === 'active' ? 'ใช้งาน' : 'ไม่ใช้งาน',
            $row['effective_from'] ?? '',
            $row['effective_to'] ?? '',
        ];
    }

    $filename = 'chart_of_accounts_' . date('Ymd_His');
    if ($_GET['export'] === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        echo "\xEF\xBB\xBF";
        $output = fopen('php://output', 'w');
        fputcsv($output, $exportHeaders);
        foreach ($exportRows as $exportRow) {
            fputcsv($output, $exportRow);
        }
        fclose($output);
        exit;
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Chart of Accounts');
    $sheet->fromArray($exportHeaders, null, 'A1');
    $sheet->fromArray($exportRows, null, 'A2');
    foreach (range('A', 'J') as $column) {
        $sheet->getColumnDimension($column)->setAutoSize(true);
    }
    $sheet->getStyle('A1:J1')->getFont()->setBold(true);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

$allAccounts = $accounts;
$allAuditLogs = $auditLogs;
[$accounts, $accountPage, $accountTotalPages, $accountTotalRows] = paginateRows($allAccounts, $accountPageSize, $accountPage);
[$auditLogs, $auditPage, $auditTotalPages, $auditTotalRows] = paginateRows($allAuditLogs, $auditPageSize, $auditPage);

$totalAccounts = $accountTotalRows;
$activeAccounts = 0;
$inactiveAccounts = 0;
foreach ($allAccounts as $row) {
    if (($row['status'] ?? '') === 'active') {
        $activeAccounts++;
    } else {
        $inactiveAccounts++;
    }
}
$shouldOpenAccountModal = isset($_GET['add']) || ($account['id'] > 0) || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_account']) && !empty($error));
$shouldRedirectOnModalClose = isset($_GET['add']) || ($account['id'] > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST');
$exportQuery = http_build_query(array_filter([
    'search' => $search,
    'filter_account_name' => $filter_account_name,
    'filter_category' => $filter_category,
    'filter_type' => $filter_type,
    'filter_account_group' => $filter_account_group,
], static fn($value) => $value !== ''));
$accountPageSizeBaseUrl = buildChartOfAccountsUrl(['account_page' => 1, 'account_page_size' => null]);
$auditPageSizeBaseUrl = buildChartOfAccountsUrl(['audit_page' => 1, 'audit_page_size' => null]);
$accountPageSizeSeparator = str_contains($accountPageSizeBaseUrl, '?') ? '&' : '?';
$auditPageSizeSeparator = str_contains($auditPageSizeBaseUrl, '?') ? '&' : '?';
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
        .coa-page {
            --coa-surface: var(--bg-card);
            --coa-soft: var(--bg-hover);
            --coa-line: var(--border-color);
            --coa-ink: var(--text-main);
            --coa-muted: var(--text-muted);
        }
        .coa-page .d-flex,
        .coa-modal .d-flex {
            display: flex;
        }
        .coa-page .justify-content-between {
            justify-content: space-between;
        }
        .coa-page .align-items-center,
        .coa-modal .align-items-center {
            align-items: center;
        }
        .coa-page .gap-2,
        .coa-modal .gap-2 {
            gap: 0.5rem;
        }
        .coa-page .mt-3 {
            margin-top: 1rem;
        }
        .coa-page .mb-0 {
            margin-bottom: 0;
        }
        .coa-page .mb-3,
        .coa-modal .mb-3 {
            margin-bottom: 1rem;
        }
        .coa-page .mb-4 {
            margin-bottom: 1.5rem;
        }
        .coa-page .p-0 {
            padding: 0;
        }
        .coa-page .p-4 {
            padding: 1.5rem;
        }
        .coa-page .text-center {
            text-align: center;
        }
        .coa-page .text-muted,
        .coa-modal .text-muted {
            color: var(--text-muted);
        }
        .coa-page .row {
            display: grid;
            grid-template-columns: repeat(12, minmax(0, 1fr));
            gap: 1rem;
        }
        .coa-page .col-12 {
            grid-column: span 12;
        }
        .coa-page .col-md-4,
        .coa-page .col-md-8,
        .coa-page .col-lg-3,
        .coa-page .col-lg-9 {
            grid-column: span 12;
        }
        .coa-page .form-label,
        .coa-modal .form-label {
            display: block;
            margin-bottom: 0.45rem;
            color: var(--text-muted);
            font-size: 0.9rem;
            font-weight: 600;
        }
        .coa-page .form-control,
        .coa-page .form-select,
        .coa-modal .form-control,
        .coa-modal .form-select {
            width: 100%;
            min-height: 2.75rem;
            padding: 0.72rem 0.95rem;
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md);
            background: var(--bg-input);
            color: var(--text-main);
            font-family: inherit;
            font-size: 0.95rem;
            box-sizing: border-box;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.2s ease;
        }
        .coa-page .form-control:focus,
        .coa-page .form-select:focus,
        .coa-modal .form-control:focus,
        .coa-modal .form-select:focus {
            border-color: var(--input-focus-border-color);
            outline: 0;
            box-shadow: var(--input-focus-box-shadow);
        }
        .coa-page textarea.form-control,
        .coa-modal textarea.form-control {
            min-height: 6rem;
            resize: vertical;
        }
        .coa-page .btn-secondary,
        .coa-modal .btn-secondary {
            background: var(--text-muted);
            color: #fff;
        }
        .coa-page .btn-secondary:hover,
        .coa-modal .btn-secondary:hover {
            background: #616161;
            color: #fff;
        }
        .coa-page .btn-primary {
            background: var(--primary-color);
            color: #fff;
        }
        .coa-page .page-toolbar {
            position: relative;
            gap: 1rem;
            border: 1px solid var(--coa-line);
            border-radius: var(--border-radius-md);
            background:
                linear-gradient(135deg, rgba(25, 118, 210, 0.09), rgba(76, 175, 80, 0.08)),
                var(--coa-surface);
            box-shadow: var(--box-shadow);
            padding: 1.25rem !important;
            margin-bottom: 1.25rem !important;
            overflow: hidden;
        }
        .coa-page-title {
            display: flex;
            align-items: center;
            gap: 0.85rem;
            margin: 0;
            color: var(--coa-ink);
        }
        .coa-title-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 2.75rem;
            height: 2.75rem;
            border-radius: var(--border-radius-md);
            background: var(--primary-color);
            color: #fff;
            box-shadow: 0 10px 22px rgba(25, 118, 210, 0.22);
        }
        .coa-title-icon i {
            margin: 0;
        }
        .coa-page-actions {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-top: 1rem;
            flex-wrap: wrap;
        }
        .coa-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.75rem;
            min-width: min(100%, 500px);
        }
        .coa-summary-item {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md);
            background: var(--bg-card);
            padding: 0.9rem 1rem;
        }
        .coa-summary-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            width: 2.35rem;
            height: 2.35rem;
            border-radius: var(--border-radius-md);
            background: var(--coa-soft);
            color: var(--primary-color);
        }
        .coa-summary-label {
            color: var(--text-muted);
            font-size: 0.82rem;
            line-height: 1.2;
        }
        .coa-summary-value {
            color: var(--text-main);
            font-size: 1.35rem;
            font-weight: 700;
            line-height: 1.2;
        }
        .coa-search-card {
            border-color: transparent;
        }
        .coa-search-card .card-body {
            padding: 1rem;
        }
        .coa-filter-grid {
            display: grid;
            grid-template-columns: minmax(240px, 1.4fr) repeat(4, minmax(160px, 1fr)) auto;
            gap: 1rem;
            align-items: end;
        }
        .coa-import-form {
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border-color);
        }
        .coa-import-row {
            display: grid;
            grid-template-columns: minmax(240px, 1fr) auto;
            gap: 0.75rem;
            align-items: center;
        }
        .coa-search-input-wrap {
            position: relative;
        }
        .coa-search-input-wrap i {
            position: absolute;
            left: 0.95rem;
            top: 50%;
            transform: translateY(-50%);
            color: var(--coa-muted);
            pointer-events: none;
        }
        .coa-search-input-wrap .form-control {
            padding-left: 2.6rem;
        }
        .coa-list-card .card-header {
            background: var(--coa-surface);
        }
        .coa-card-title {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin: 0;
            font-weight: 600;
        }
        .coa-page-size-form {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
        }
        .coa-page-size-form select {
            min-height: 2.25rem;
            padding: 0.35rem 0.65rem;
            min-width: 5.25rem;
        }
        .coa-pagination {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
            padding: 1rem;
            border-top: 1px solid var(--border-color);
            color: var(--text-muted);
        }
        .coa-pagination-links {
            display: inline-flex;
            gap: 0.5rem;
            align-items: center;
        }
        .coa-pagination-links .btn[aria-disabled="true"] {
            opacity: 0.55;
            pointer-events: none;
        }
        .coa-loading-overlay {
            position: fixed;
            inset: 0;
            z-index: 1200;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            background: rgba(20, 24, 31, 0.48);
            backdrop-filter: blur(2px);
        }
        .coa-loading-overlay.is-visible {
            display: flex;
        }
        .coa-loading-box {
            display: flex;
            align-items: center;
            gap: 0.9rem;
            min-width: min(92vw, 340px);
            padding: 1rem 1.2rem;
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md);
            background: var(--bg-card);
            color: var(--text-main);
            box-shadow: 0 20px 56px rgba(0, 0, 0, 0.26);
        }
        .coa-spinner {
            width: 2rem;
            height: 2rem;
            border: 3px solid rgba(25, 118, 210, 0.18);
            border-top-color: var(--primary-color);
            border-radius: 999px;
            animation: coa-spin 0.8s linear infinite;
        }
        .coa-loading-title {
            font-weight: 700;
        }
        .coa-loading-message {
            color: var(--text-muted);
            font-size: 0.9rem;
            margin-top: 0.1rem;
        }
        .coa-is-loading {
            cursor: progress;
        }
        @keyframes coa-spin {
            to {
                transform: rotate(360deg);
            }
        }
        .coa-form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0 1rem;
        }
        .coa-form-grid .full-width {
            grid-column: 1 / -1;
        }
        .coa-code-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 0.5rem;
            align-items: center;
        }
        .coa-code-row .btn {
            min-height: 2.75rem;
            white-space: nowrap;
        }
        .coa-field-help {
            display: block;
            margin-top: 0.35rem;
            color: var(--text-muted);
            font-size: 0.82rem;
            line-height: 1.35;
        }
        .coa-table {
            min-width: 1280px;
            border-collapse: separate;
            border-spacing: 0;
        }
        .coa-table th,
        .coa-table td {
            vertical-align: middle;
        }
        .coa-table thead th {
            position: sticky;
            top: 0;
            z-index: 1;
            background: var(--coa-soft);
            font-size: 0.82rem;
            text-transform: none;
        }
        .coa-table tbody td {
            background: var(--coa-surface);
        }
        .coa-table .account-code {
            font-weight: 700;
            white-space: nowrap;
            color: var(--primary-color);
        }
        .coa-table .account-name {
            min-width: 180px;
            font-weight: 600;
        }
        .coa-table .description-cell {
            min-width: 180px;
            max-width: 280px;
            color: var(--text-muted);
            white-space: normal;
            overflow-wrap: anywhere;
        }
        .coa-table .muted-cell {
            color: var(--text-muted);
        }
        .coa-page .badge.bg-success,
        .coa-modal .badge.bg-success {
            background: var(--success-color);
            color: #fff;
        }
        .coa-page .badge.bg-secondary,
        .coa-modal .badge.bg-secondary {
            background: var(--text-muted);
            color: #fff;
        }
        .coa-page .badge.bg-info,
        .coa-modal .badge.bg-info {
            background: var(--info-color);
            color: #fff;
        }
        .coa-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.42rem 0.65rem;
            border-radius: 999px;
            font-size: 0.78rem;
            font-weight: 700;
        }
        .coa-status-badge::before {
            content: "";
            width: 0.45rem;
            height: 0.45rem;
            border-radius: 999px;
            background: currentColor;
        }
        .coa-status-active {
            background: rgba(76, 175, 80, 0.14);
            color: var(--success-color);
        }
        .coa-status-inactive {
            background: rgba(117, 117, 117, 0.14);
            color: var(--text-muted);
        }
        .coa-actions {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.4rem;
            white-space: nowrap;
        }
        .coa-actions .btn {
            width: 2.25rem;
            height: 2.25rem;
            padding: 0;
        }
        .coa-actions .btn i {
            margin-right: 0;
        }
        .coa-actions form {
            margin: 0;
        }
        .coa-modal {
            position: fixed;
            inset: 0;
            z-index: 1050;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .coa-modal.is-open {
            display: flex;
        }
        .coa-modal-backdrop {
            position: absolute;
            inset: 0;
            background: rgba(20, 24, 31, 0.55);
            backdrop-filter: blur(3px);
        }
        .coa-modal-dialog {
            position: relative;
            z-index: 1;
            width: min(100%, 760px);
            max-height: calc(100vh - 3rem);
            overflow: hidden;
            border-radius: var(--border-radius-md);
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            box-shadow: 0 24px 72px rgba(0, 0, 0, 0.28);
        }
        .coa-modal-header,
        .coa-modal-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            padding: 1rem 1.25rem;
            border-color: var(--border-color);
        }
        .coa-modal-header {
            border-bottom: 1px solid var(--border-color);
            background:
                linear-gradient(135deg, rgba(25, 118, 210, 0.08), rgba(76, 175, 80, 0.07)),
                var(--bg-card);
        }
        .coa-modal-footer {
            border-top: 1px solid var(--border-color);
            justify-content: flex-end;
        }
        .coa-modal-title {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 700;
        }
        .coa-modal-subtitle {
            color: var(--text-muted);
            margin-top: 0.2rem;
            font-size: 0.9rem;
        }
        .coa-modal-body {
            max-height: calc(100vh - 12rem);
            overflow-y: auto;
            padding: 1.25rem;
        }
        .coa-modal-close {
            width: 2.25rem;
            height: 2.25rem;
            padding: 0;
        }
        .coa-modal-close i {
            margin-right: 0;
        }
        body.coa-modal-open {
            overflow: hidden;
        }
        .coa-toast {
            position: fixed;
            right: 1.25rem;
            top: 1.25rem;
            z-index: 1100;
            display: none;
            align-items: flex-start;
            gap: 0.85rem;
            width: min(92vw, 420px);
            padding: 1rem 1.1rem;
            border: 1px solid var(--border-color);
            border-left: 5px solid var(--success-color);
            border-radius: var(--border-radius-md);
            background: var(--bg-card);
            color: var(--text-main);
            box-shadow: 0 18px 48px rgba(0, 0, 0, 0.22);
            transform: translateY(-0.75rem);
            opacity: 0;
            transition: opacity 0.2s ease, transform 0.2s ease;
        }
        .coa-toast.is-visible {
            display: flex;
            transform: translateY(0);
            opacity: 1;
        }
        .coa-toast-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            width: 2.2rem;
            height: 2.2rem;
            border-radius: 999px;
            background: rgba(76, 175, 80, 0.14);
            color: var(--success-color);
        }
        .coa-toast-title {
            font-weight: 700;
            margin-bottom: 0.15rem;
        }
        .coa-toast-message {
            color: var(--text-muted);
            line-height: 1.45;
        }
        .coa-toast-close {
            flex: 0 0 auto;
            width: 2rem;
            height: 2rem;
            padding: 0;
            margin-left: auto;
        }
        .coa-toast-close i {
            margin-right: 0;
        }
        .coa-empty-state {
            padding: 3rem 1rem;
            text-align: center;
            color: var(--text-muted);
        }
        .coa-empty-state i {
            display: block;
            margin-bottom: 0.75rem;
            font-size: 2rem;
            color: var(--primary-color);
        }
        @media (max-width: 991.98px) {
            .coa-page .page-toolbar {
                align-items: stretch !important;
                flex-direction: column;
            }
            .coa-summary {
                min-width: 0;
            }
            .coa-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .coa-import-row {
                grid-template-columns: 1fr;
            }
        }
        @media (max-width: 575.98px) {
            .coa-summary,
            .coa-form-grid,
            .coa-filter-grid {
                grid-template-columns: 1fr;
            }
            .coa-code-row {
                grid-template-columns: 1fr;
            }
            .coa-card-title {
                align-items: flex-start;
                flex-direction: column;
            }
            .coa-page-actions .btn {
                width: 100%;
            }
            .coa-modal {
                align-items: stretch;
                padding: 0.75rem;
            }
            .coa-modal-dialog {
                max-height: calc(100vh - 1.5rem);
            }
            .coa-modal-body {
                max-height: calc(100vh - 10.5rem);
            }
            .coa-toast {
                left: 0.75rem;
                right: 0.75rem;
                top: 0.75rem;
                width: auto;
            }
        }
        @media (min-width: 768px) {
            .coa-page .col-md-8 {
                grid-column: span 8;
            }
            .coa-page .col-md-4 {
                grid-column: span 4;
            }
        }
        @media (min-width: 992px) {
            .coa-page .col-lg-9 {
                grid-column: span 9;
            }
            .coa-page .col-lg-3 {
                grid-column: span 3;
            }
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
    <div class="main-content-pusher" id="mainContentPusher">
        <div class="main-content-wrapper">
            <main class="container-fluid mt-4 coa-page">
                <div class="d-flex justify-content-between align-items-center pb-3 mb-3 border-bottom page-toolbar">
                    <div>
                        <h1 class="h3 coa-page-title">
                            <span class="coa-title-icon"><i class="fas fa-sitemap"></i></span>
                            <span><?php echo htmlspecialchars($page_title); ?></span>
                        </h1>
                        <p class="text-muted mb-0">จัดการรหัสบัญชีและโครงสร้างผังบัญชีของระบบ</p>
                        <div class="coa-page-actions">
                            <button type="button" class="btn btn-success" data-open-account-modal>
                                <i class="fas fa-plus"></i> เพิ่มบัญชีใหม่
                            </button>
                            <a href="<?php echo BASE_URL; ?>pages/accounting/chart_of_accounts.php?<?php echo $exportQuery ? $exportQuery . '&' : ''; ?>export=xlsx" class="btn btn-info">
                                <i class="fas fa-file-excel"></i> Export Excel
                            </a>
                            <a href="<?php echo BASE_URL; ?>pages/accounting/chart_of_accounts.php?<?php echo $exportQuery ? $exportQuery . '&' : ''; ?>export=csv" class="btn btn-secondary">
                                <i class="fas fa-file-csv"></i> CSV
                            </a>
                        </div>
                    </div>
                    <div class="coa-summary" aria-label="สรุปจำนวนบัญชี">
                        <div class="coa-summary-item">
                            <span class="coa-summary-icon"><i class="fas fa-layer-group"></i></span>
                            <div>
                                <div class="coa-summary-label">ทั้งหมด</div>
                                <div class="coa-summary-value"><?php echo number_format($totalAccounts); ?></div>
                            </div>
                        </div>
                        <div class="coa-summary-item">
                            <span class="coa-summary-icon"><i class="fas fa-check"></i></span>
                            <div>
                                <div class="coa-summary-label">ใช้งาน</div>
                                <div class="coa-summary-value"><?php echo number_format($activeAccounts); ?></div>
                            </div>
                        </div>
                        <div class="coa-summary-item">
                            <span class="coa-summary-icon"><i class="fas fa-pause"></i></span>
                            <div>
                                <div class="coa-summary-label">ไม่ใช้งาน</div>
                                <div class="coa-summary-value"><?php echo number_format($inactiveAccounts); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <div class="card mb-4 coa-search-card">
                    <div class="card-body">
                        <form method="POST" enctype="multipart/form-data" class="coa-import-form mb-3">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            <label for="accounts_file" class="form-label">Import ผังบัญชีจาก Excel</label>
                            <div class="coa-import-row">
                                <input type="file" name="accounts_file" id="accounts_file" class="form-control" accept=".xlsx,.xls,.csv" required>
                                <button type="submit" name="import_accounts" class="btn btn-primary"><i class="fas fa-file-import"></i> นำเข้า</button>
                            </div>
                            <small class="coa-field-help">หัวคอลัมน์ที่รองรับ: account_code, account_name, category, type, account_group, parent_account_code, description, status, effective_from, effective_to</small>
                        </form>
                        <form method="GET" class="coa-filter-grid">
                            <input type="hidden" name="account_page_size" value="<?php echo htmlspecialchars($accountPageSize); ?>">
                            <input type="hidden" name="audit_page_size" value="<?php echo htmlspecialchars($auditPageSize); ?>">
                            <div>
                                <label for="search" class="form-label">ค้นหา</label>
                                <div class="coa-search-input-wrap">
                                    <i class="fas fa-search"></i>
                                    <input type="search" name="search" id="search" class="form-control" placeholder="ค้นหาจากรหัสบัญชี, ชื่อบัญชี, หมวดหมู่, ประเภท, กลุ่มบัญชี" value="<?php echo htmlspecialchars($search); ?>">
                                </div>
                            </div>
                            <div>
                                <label for="filter_account_name" class="form-label">ชื่อบัญชี</label>
                                <input type="search" name="filter_account_name" id="filter_account_name" class="form-control" placeholder="ชื่อบัญชี" value="<?php echo htmlspecialchars($filter_account_name); ?>">
                            </div>
                            <div>
                                <label for="filter_category" class="form-label">หมวดหมู่</label>
                                <select name="filter_category" id="filter_category" class="form-select">
                                    <option value="">ทั้งหมด</option>
                                    <?php foreach ($categoryOptions as $option): ?>
                                        <option value="<?php echo htmlspecialchars($option); ?>" <?php echo $option === $filter_category ? 'selected' : ''; ?>><?php echo htmlspecialchars($option); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="filter_type" class="form-label">ประเภท</label>
                                <select name="filter_type" id="filter_type" class="form-select">
                                    <option value="">ทั้งหมด</option>
                                    <?php foreach ($typeOptions as $option): ?>
                                        <option value="<?php echo htmlspecialchars($option); ?>" <?php echo $option === $filter_type ? 'selected' : ''; ?>><?php echo htmlspecialchars($option); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div>
                                <label for="filter_account_group" class="form-label">กลุ่มบัญชี</label>
                                <select name="filter_account_group" id="filter_account_group" class="form-select">
                                    <option value="">ทั้งหมด</option>
                                    <?php foreach ($accountGroupOptions as $option): ?>
                                        <option value="<?php echo htmlspecialchars($option); ?>" <?php echo $option === $filter_account_group ? 'selected' : ''; ?>><?php echo htmlspecialchars($option); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> ค้นหา</button>
                                <?php if ($hasFilters): ?>
                                    <a href="<?php echo BASE_URL; ?>pages/accounting/chart_of_accounts.php" class="btn btn-secondary"><i class="fas fa-times"></i> ล้าง</a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12 mb-4">
                        <div class="card coa-list-card">
                            <div class="card-header">
                                <div class="coa-card-title">
                                    <span>รายการผังบัญชี</span>
                                    <span class="d-flex align-items-center gap-2">
                                        <span class="text-muted"><?php echo number_format($accountTotalRows); ?> รายการ</span>
                                        <label class="coa-page-size-form">
                                            <span class="text-muted">แสดง</span>
                                            <select class="form-select" onchange="window.showChartLoading && window.showChartLoading('กำลังปรับจำนวนรายการ...'); window.location.href='<?php echo htmlspecialchars($accountPageSizeBaseUrl . $accountPageSizeSeparator); ?>account_page_size=' + encodeURIComponent(this.value)">
                                                <?php foreach (['10', '20', '50', '100', 'all'] as $sizeOption): ?>
                                                    <option value="<?php echo $sizeOption; ?>" <?php echo $accountPageSize === $sizeOption ? 'selected' : ''; ?>><?php echo $sizeOption === 'all' ? 'ทั้งหมด' : $sizeOption; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                        <button type="button" class="btn btn-sm btn-success" data-open-account-modal>
                                            <i class="fas fa-plus"></i> เพิ่ม
                                        </button>
                                    </span>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0 coa-table">
                                        <thead class="table-light">
                                            <tr>
                                                <th>รหัสบัญชี</th>
                                                <th>ชื่อบัญชี</th>
                                                <th>หมวดหมู่</th>
                                                <th>ประเภท</th>
                                                <th>กลุ่มบัญชี</th>
                                                <th>บัญชีหลัก</th>
                                                <th>รายละเอียด</th>
                                                <th>เริ่มใช้</th>
                                                <th>เลิกใช้</th>
                                                <th>สถานะ</th>
                                                <th class="text-center">จัดการ</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($accounts)): ?>
                                                <tr>
                                                    <td colspan="11">
                                                        <div class="coa-empty-state">
                                                            <i class="fas fa-folder-open"></i>
                                                            <div>ไม่พบบัญชีที่ตรงกับเงื่อนไข</div>
                                                        </div>
                                                    </td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($accounts as $row): ?>
                                                    <tr>
                                                        <td class="account-code"><?php echo htmlspecialchars($row['account_code']); ?></td>
                                                        <td class="account-name"><?php echo htmlspecialchars($row['account_name']); ?></td>
                                                        <td><?php echo htmlspecialchars($row['category'] ?: '-'); ?></td>
                                                        <td><?php echo htmlspecialchars($row['type'] ?: '-'); ?></td>
                                                        <td><?php echo htmlspecialchars($row['account_group'] ?: '-'); ?></td>
                                                        <td class="<?php echo $row['parent_code'] ? '' : 'muted-cell'; ?>"><?php echo htmlspecialchars($row['parent_code'] ? $row['parent_code'] . ' - ' . $row['parent_name'] : '-'); ?></td>
                                                        <td class="description-cell"><?php echo htmlspecialchars($row['description'] ?: '-'); ?></td>
                                                        <td><?php echo htmlspecialchars($row['effective_from'] ?: '-'); ?></td>
                                                        <td><?php echo htmlspecialchars($row['effective_to'] ?: '-'); ?></td>
                                                        <td><?php echo $row['status'] === 'active' ? '<span class="coa-status-badge coa-status-active">ใช้งาน</span>' : '<span class="coa-status-badge coa-status-inactive">ไม่ใช้งาน</span>'; ?></td>
                                                        <td class="text-center">
                                                            <div class="coa-actions">
                                                                <a href="<?php echo BASE_URL; ?>pages/accounting/chart_of_accounts.php?edit_id=<?php echo $row['id']; ?>" class="btn btn-sm btn-warning" title="แก้ไข" aria-label="แก้ไขบัญชี <?php echo htmlspecialchars($row['account_code']); ?>"><i class="fas fa-edit"></i></a>
                                                                <form method="POST" class="d-inline" onsubmit="return confirm('ยืนยันลบบัญชีนี้? หากบัญชีมีบัญชีย่อยจะลบไม่ได้');">
                                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                                                    <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($row['id']); ?>">
                                                                    <button type="submit" name="delete_account" class="btn btn-sm btn-danger" title="ลบ" aria-label="ลบบัญชี <?php echo htmlspecialchars($row['account_code']); ?>"><i class="fas fa-trash"></i></button>
                                                                </form>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="coa-pagination">
                                    <span>หน้า <?php echo number_format($accountPage); ?> / <?php echo number_format($accountTotalPages); ?></span>
                                    <div class="coa-pagination-links">
                                        <a class="btn btn-sm btn-secondary" href="<?php echo htmlspecialchars(buildChartOfAccountsUrl(['account_page' => max(1, $accountPage - 1)])); ?>" aria-disabled="<?php echo $accountPage <= 1 ? 'true' : 'false'; ?>">ก่อนหน้า</a>
                                        <a class="btn btn-sm btn-secondary" href="<?php echo htmlspecialchars(buildChartOfAccountsUrl(['account_page' => min($accountTotalPages, $accountPage + 1)])); ?>" aria-disabled="<?php echo $accountPage >= $accountTotalPages ? 'true' : 'false'; ?>">ถัดไป</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-12 mb-4">
                        <div class="card coa-list-card">
                            <div class="card-header">
                                <div class="coa-card-title">
                                    <span>Audit Log ล่าสุด</span>
                                    <span class="d-flex align-items-center gap-2">
                                        <span class="text-muted"><?php echo number_format($auditTotalRows); ?> รายการ</span>
                                        <label class="coa-page-size-form">
                                            <span class="text-muted">แสดง</span>
                                            <select class="form-select" onchange="window.showChartLoading && window.showChartLoading('กำลังปรับจำนวนรายการ...'); window.location.href='<?php echo htmlspecialchars($auditPageSizeBaseUrl . $auditPageSizeSeparator); ?>audit_page_size=' + encodeURIComponent(this.value)">
                                                <?php foreach (['10', '20', '50', '100', 'all'] as $sizeOption): ?>
                                                    <option value="<?php echo $sizeOption; ?>" <?php echo $auditPageSize === $sizeOption ? 'selected' : ''; ?>><?php echo $sizeOption === 'all' ? 'ทั้งหมด' : $sizeOption; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </label>
                                    </span>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-hover mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>เวลา</th>
                                                <th>Action</th>
                                                <th>บัญชี</th>
                                                <th>ผู้ใช้</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($auditLogs)): ?>
                                                <tr><td colspan="4"><div class="coa-empty-state"><i class="fas fa-clock-rotate-left"></i><div>ยังไม่มีประวัติการเปลี่ยนแปลง</div></div></td></tr>
                                            <?php else: ?>
                                                <?php foreach ($auditLogs as $log): ?>
                                                    <tr>
                                                        <td><?php echo htmlspecialchars($log['created_at']); ?></td>
                                                        <td><span class="badge bg-info"><?php echo htmlspecialchars($log['action']); ?></span></td>
                                                        <td><?php echo htmlspecialchars(trim(($log['account_code'] ?? '') . ' ' . ($log['account_name'] ?? '')) ?: '-'); ?></td>
                                                        <td><?php echo htmlspecialchars($log['username'] ?: '-'); ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="coa-pagination">
                                    <span>หน้า <?php echo number_format($auditPage); ?> / <?php echo number_format($auditTotalPages); ?></span>
                                    <div class="coa-pagination-links">
                                        <a class="btn btn-sm btn-secondary" href="<?php echo htmlspecialchars(buildChartOfAccountsUrl(['audit_page' => max(1, $auditPage - 1)])); ?>" aria-disabled="<?php echo $auditPage <= 1 ? 'true' : 'false'; ?>">ก่อนหน้า</a>
                                        <a class="btn btn-sm btn-secondary" href="<?php echo htmlspecialchars(buildChartOfAccountsUrl(['audit_page' => min($auditTotalPages, $auditPage + 1)])); ?>" aria-disabled="<?php echo $auditPage >= $auditTotalPages ? 'true' : 'false'; ?>">ถัดไป</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
            <div id="accountModal" class="coa-modal<?php echo $shouldOpenAccountModal ? ' is-open' : ''; ?>" role="dialog" aria-modal="true" aria-labelledby="accountModalTitle">
                <div class="coa-modal-backdrop" data-close-account-modal></div>
                <div class="coa-modal-dialog">
                    <form method="POST">
                        <div class="coa-modal-header">
                            <div>
                                <h2 class="coa-modal-title" id="accountModalTitle"><?php echo $account['id'] > 0 ? 'แก้ไขบัญชี' : 'เพิ่มบัญชีใหม่'; ?></h2>
                                <div class="coa-modal-subtitle">ระบุข้อมูลบัญชีและความสัมพันธ์กับบัญชีหลัก</div>
                                <?php if ($account['id'] > 0): ?>
                                    <span class="badge bg-info">ID <?php echo htmlspecialchars($account['id']); ?></span>
                                <?php endif; ?>
                            </div>
                            <button type="button" class="btn btn-secondary coa-modal-close" data-close-account-modal aria-label="ปิดหน้าต่าง">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="coa-modal-body">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            <input type="hidden" name="account_id" value="<?php echo htmlspecialchars($account['id']); ?>">
                            <div class="coa-form-grid">
                                <div class="mb-3">
                                    <label for="account_code" class="form-label">รหัสบัญชี <span class="text-danger">*</span></label>
                                    <div class="coa-code-row">
                                        <input type="text" name="account_code" id="account_code" class="form-control" value="<?php echo htmlspecialchars($account['account_code']); ?>" required>
                                        <button type="button" class="btn btn-primary" id="generateAccountCodeBtn">
                                            <i class="fas fa-magic"></i> รันรหัส
                                        </button>
                                    </div>
                                    <small class="coa-field-help" id="accountCodeHelp">ระบบจะรันจากบัญชีหลักก่อน ถ้าไม่เลือกบัญชีหลักจะใช้หมวดหมู่</small>
                                </div>
                                <div class="mb-3">
                                    <label for="account_name" class="form-label">ชื่อบัญชี <span class="text-danger">*</span></label>
                                    <input type="text" name="account_name" id="account_name" class="form-control" value="<?php echo htmlspecialchars($account['account_name']); ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label for="category" class="form-label">หมวดหมู่</label>
                                    <input type="text" name="category" id="category" class="form-control" value="<?php echo htmlspecialchars($account['category']); ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="type" class="form-label">ประเภท</label>
                                    <input type="text" name="type" id="type" class="form-control" value="<?php echo htmlspecialchars($account['type']); ?>">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="account_group" class="form-label">กลุ่มบัญชี</label>
                                <input type="text" name="account_group" id="account_group" class="form-control" value="<?php echo htmlspecialchars($account['account_group']); ?>">
                            </div>
                            <div class="mb-3">
                                <label for="balance_sheet_type" class="form-label">ประเภทงบดุล <span class="text-muted" style="font-weight:400;font-size:.85em;">(สำหรับงบดุล / Balance Sheet)</span></label>
                                <select name="balance_sheet_type" id="balance_sheet_type" class="form-select">
                                    <option value="">— ไม่ระบุ (รายได้/ค่าใช้จ่ายในงบกำไรขาดทุน) —</option>
                                    <option value="asset"     <?php echo ($account['balance_sheet_type'] ?? '') === 'asset'     ? 'selected' : ''; ?>>สินทรัพย์ (Asset)</option>
                                    <option value="liability" <?php echo ($account['balance_sheet_type'] ?? '') === 'liability' ? 'selected' : ''; ?>>หนี้สิน (Liability)</option>
                                    <option value="equity"    <?php echo ($account['balance_sheet_type'] ?? '') === 'equity'    ? 'selected' : ''; ?>>ส่วนของเจ้าของ (Equity)</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="parent_account_id" class="form-label">บัญชีหลัก</label>
                                <select name="parent_account_id" id="parent_account_id" class="form-select">
                                    <option value="0">- เลือกบัญชีหลัก -</option>
                                    <?php foreach ($parentAccounts as $parent): ?>
                                        <?php if ((int) $parent['id'] === (int) $account['id']) continue; ?>
                                        <option value="<?php echo $parent['id']; ?>" <?php echo $parent['id'] == $account['parent_account_id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($parent['account_code'] . ' - ' . $parent['account_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="description" class="form-label">รายละเอียด</label>
                                <textarea name="description" id="description" class="form-control" rows="3"><?php echo htmlspecialchars($account['description']); ?></textarea>
                            </div>
                            <div class="coa-form-grid">
                                <div class="mb-3">
                                    <label for="effective_from" class="form-label">วันที่เริ่มใช้</label>
                                    <input type="date" name="effective_from" id="effective_from" class="form-control" value="<?php echo htmlspecialchars($account['effective_from'] ?? ''); ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="effective_to" class="form-label">วันที่เลิกใช้</label>
                                    <input type="date" name="effective_to" id="effective_to" class="form-control" value="<?php echo htmlspecialchars($account['effective_to'] ?? ''); ?>">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="status" class="form-label">สถานะ</label>
                                <select name="status" id="status" class="form-select">
                                    <option value="active" <?php echo $account['status'] === 'active' ? 'selected' : ''; ?>>ใช้งาน</option>
                                    <option value="inactive" <?php echo $account['status'] === 'inactive' ? 'selected' : ''; ?>>ไม่ใช้งาน</option>
                                </select>
                            </div>
                        </div>
                        <div class="coa-modal-footer">
                            <button type="button" class="btn btn-secondary" data-close-account-modal><i class="fas fa-times"></i> ยกเลิก</button>
                            <button type="submit" name="save_account" class="btn btn-success"><i class="fas fa-save"></i> บันทึก</button>
                        </div>
                    </form>
                </div>
            </div>
            <?php if ($message): ?>
                <div id="coaSuccessToast" class="coa-toast" role="status" aria-live="polite">
                    <span class="coa-toast-icon"><i class="fas fa-check"></i></span>
                    <div>
                        <div class="coa-toast-title">สำเร็จ</div>
                        <div class="coa-toast-message"><?php echo htmlspecialchars($message); ?></div>
                    </div>
                    <button type="button" class="btn btn-secondary coa-toast-close" data-close-success-toast aria-label="ปิดแจ้งเตือน">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            <?php endif; ?>
            <div id="coaLoadingOverlay" class="coa-loading-overlay" role="status" aria-live="polite" aria-hidden="true">
                <div class="coa-loading-box">
                    <span class="coa-spinner" aria-hidden="true"></span>
                    <div>
                        <div class="coa-loading-title">กำลังทำงาน</div>
                        <div class="coa-loading-message" id="coaLoadingMessage">กรุณารอสักครู่...</div>
                    </div>
                </div>
            </div>
            <?php include __DIR__ . '/../../includes/_footer.php'; ?>
        </div>
    </div>
    <script>
        (function () {
            const modal = document.getElementById('accountModal');
            const accountCodeInput = document.getElementById('account_code');
            const categoryInput = document.getElementById('category');
            const parentAccountSelect = document.getElementById('parent_account_id');
            const generateAccountCodeButton = document.getElementById('generateAccountCodeBtn');
            const accountCodeHelp = document.getElementById('accountCodeHelp');
            const openButtons = document.querySelectorAll('[data-open-account-modal]');
            const closeButtons = document.querySelectorAll('[data-close-account-modal]');
            const shouldOpen = <?php echo $shouldOpenAccountModal ? 'true' : 'false'; ?>;
            const shouldRedirectOnClose = <?php echo $shouldRedirectOnModalClose ? 'true' : 'false'; ?>;
            const isEditingAccount = <?php echo $account['id'] > 0 ? 'true' : 'false'; ?>;
            const currentAccountId = <?php echo (int) $account['id']; ?>;
            const accountCodeSeeds = <?php echo json_encode($accountCodeSeedRows, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
            const loadingOverlay = document.getElementById('coaLoadingOverlay');
            const loadingMessage = document.getElementById('coaLoadingMessage');
            let accountCodeWasAutoGenerated = false;

            function showLoading(message) {
                if (!loadingOverlay) {
                    return;
                }
                if (loadingMessage && message) {
                    loadingMessage.textContent = message;
                }
                loadingOverlay.classList.add('is-visible');
                loadingOverlay.setAttribute('aria-hidden', 'false');
                document.body.classList.add('coa-is-loading');
            }

            window.showChartLoading = showLoading;

            function bindLoadingStates() {
                document.querySelectorAll('form').forEach(function (form) {
                    form.addEventListener('submit', function (event) {
                        if (event.defaultPrevented) {
                            return;
                        }

                        let message = 'กำลังประมวลผล...';
                        const submitter = event.submitter;
                        if (submitter && submitter.name === 'save_account') {
                            message = 'กำลังบันทึกบัญชี...';
                        } else if (submitter && submitter.name === 'delete_account') {
                            message = 'กำลังลบบัญชี...';
                        } else if (submitter && submitter.name === 'import_accounts') {
                            message = 'กำลังนำเข้าผังบัญชี...';
                        } else if (form.method && form.method.toLowerCase() === 'get') {
                            message = 'กำลังค้นหาข้อมูล...';
                        }

                        showLoading(message);
                        if (submitter) {
                            submitter.disabled = true;
                        }
                    });
                });

                document.querySelectorAll('a[href*="export="]').forEach(function (link) {
                    link.addEventListener('click', function () {
                        showLoading('กำลังเตรียมไฟล์ส่งออก...');
                        setTimeout(function () {
                            loadingOverlay && loadingOverlay.classList.remove('is-visible');
                            loadingOverlay && loadingOverlay.setAttribute('aria-hidden', 'true');
                            document.body.classList.remove('coa-is-loading');
                        }, 2500);
                    });
                });

                document.querySelectorAll('.coa-pagination-links a:not([aria-disabled="true"])').forEach(function (link) {
                    link.addEventListener('click', function () {
                        showLoading('กำลังโหลดหน้า...');
                    });
                });
            }

            function openModal(event) {
                if (event) {
                    event.preventDefault();
                }
                modal.classList.add('is-open');
                document.body.classList.add('coa-modal-open');
                setTimeout(function () {
                    accountCodeInput && accountCodeInput.focus();
                }, 50);
            }

            function closeModal() {
                modal.classList.remove('is-open');
                document.body.classList.remove('coa-modal-open');
                if (shouldRedirectOnClose) {
                    window.location.href = '<?php echo BASE_URL; ?>pages/accounting/chart_of_accounts.php';
                }
            }

            function onlyDigits(value) {
                const match = String(value || '').match(/\d+/g);
                return match ? match.join('') : '';
            }

            function padCode(number, length) {
                return String(number).padStart(length, '0');
            }

            function categoryPrefix(category) {
                const value = String(category || '').toLowerCase();
                const rules = [
                    { keys: ['สินทรัพย์', 'asset'], prefix: '1' },
                    { keys: ['หนี้สิน', 'liabil'], prefix: '2' },
                    { keys: ['ทุน', 'equity', 'capital'], prefix: '3' },
                    { keys: ['รายได้', 'income', 'revenue'], prefix: '4' },
                    { keys: ['ค่าใช้จ่าย', 'expense', 'cost'], prefix: '5' },
                ];

                for (const rule of rules) {
                    if (rule.keys.some(function (key) { return value.indexOf(key) !== -1; })) {
                        return rule.prefix;
                    }
                }

                return '1';
            }

            function codeExists(code) {
                return accountCodeSeeds.some(function (row) {
                    return Number(row.id) !== currentAccountId && String(row.account_code) === String(code);
                });
            }

            function nextCodeForParent(parentId) {
                const parent = accountCodeSeeds.find(function (row) {
                    return Number(row.id) === Number(parentId);
                });
                if (!parent) {
                    return '';
                }

                const parentCode = String(parent.account_code || '');
                const siblingNumbers = accountCodeSeeds
                    .filter(function (row) {
                        return Number(row.id) !== currentAccountId && Number(row.parent_account_id || 0) === Number(parentId);
                    })
                    .map(function (row) {
                        const digits = onlyDigits(row.account_code);
                        return digits === '' ? null : Number(digits);
                    })
                    .filter(function (value) {
                        return value !== null && Number.isFinite(value);
                    });

                const parentDigits = onlyDigits(parentCode);
                let nextNumber = siblingNumbers.length > 0 ? Math.max.apply(null, siblingNumbers) + 1 : Number(parentDigits || 0) + 1;
                let candidate = padCode(nextNumber, Math.max(parentCode.length, String(nextNumber).length));

                while (codeExists(candidate)) {
                    nextNumber++;
                    candidate = padCode(nextNumber, Math.max(parentCode.length, String(nextNumber).length));
                }

                return candidate;
            }

            function nextCodeForCategory(category) {
                const prefix = categoryPrefix(category);
                const samePrefixNumbers = accountCodeSeeds
                    .filter(function (row) {
                        return Number(row.id) !== currentAccountId && Number(row.parent_account_id || 0) === 0 && String(row.account_code || '').indexOf(prefix) === 0;
                    })
                    .map(function (row) {
                        const digits = onlyDigits(row.account_code);
                        return digits === '' ? null : Number(digits);
                    })
                    .filter(function (value) {
                        return value !== null && Number.isFinite(value);
                    });

                let nextNumber = samePrefixNumbers.length > 0 ? Math.max.apply(null, samePrefixNumbers) + 1 : Number(prefix + '000');
                let candidate = padCode(nextNumber, 4);

                while (codeExists(candidate)) {
                    nextNumber++;
                    candidate = padCode(nextNumber, 4);
                }

                return candidate;
            }

            function generateAccountCode(force) {
                if (!accountCodeInput || !parentAccountSelect || !categoryInput) {
                    return;
                }

                if (!force && accountCodeInput.value.trim() !== '' && !accountCodeWasAutoGenerated) {
                    return;
                }

                const parentId = Number(parentAccountSelect.value || 0);
                const generatedCode = parentId > 0 ? nextCodeForParent(parentId) : nextCodeForCategory(categoryInput.value);

                if (generatedCode !== '') {
                    accountCodeInput.value = generatedCode;
                    accountCodeWasAutoGenerated = true;
                    if (accountCodeHelp) {
                        accountCodeHelp.textContent = parentId > 0 ? 'รหัสนี้รันต่อจากบัญชีหลักที่เลือก' : 'รหัสนี้รันจากหมวดหมู่ หากต้องการสามารถแก้เองได้';
                    }
                }
            }

            accountCodeInput && accountCodeInput.addEventListener('input', function () {
                accountCodeWasAutoGenerated = false;
            });

            generateAccountCodeButton && generateAccountCodeButton.addEventListener('click', function () {
                generateAccountCode(true);
            });

            parentAccountSelect && parentAccountSelect.addEventListener('change', function () {
                generateAccountCode(false);
            });

            categoryInput && categoryInput.addEventListener('change', function () {
                generateAccountCode(false);
            });

            openButtons.forEach(function (button) {
                button.addEventListener('click', function (event) {
                    openModal(event);
                    if (!isEditingAccount && accountCodeInput && accountCodeInput.value.trim() === '') {
                        generateAccountCode(true);
                    }
                });
            });

            closeButtons.forEach(function (button) {
                button.addEventListener('click', closeModal);
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && modal.classList.contains('is-open')) {
                    closeModal();
                }
            });

            if (shouldOpen) {
                openModal();
                if (!isEditingAccount && accountCodeInput && accountCodeInput.value.trim() === '') {
                    generateAccountCode(true);
                }
            }

            bindLoadingStates();

            const successToast = document.getElementById('coaSuccessToast');
            if (successToast) {
                const closeToastButton = successToast.querySelector('[data-close-success-toast]');
                const closeToast = function () {
                    successToast.classList.remove('is-visible');
                    setTimeout(function () {
                        successToast.style.display = 'none';
                    }, 220);
                };

                requestAnimationFrame(function () {
                    successToast.classList.add('is-visible');
                });

                closeToastButton && closeToastButton.addEventListener('click', closeToast);
                setTimeout(closeToast, 3500);
            }
        })();
    </script>
</body>
</html>
