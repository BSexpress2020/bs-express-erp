<?php
// includes/permissions.php — Permission & Role helpers

// ── Role definitions ────────────────────────────────────────────────────────
define('ROLE_LABELS', [
    'admin'      => 'ผู้ดูแลระบบ',
    'accounting' => 'ทีมบัญชี',
    'branch'     => 'พนักงานสาขา',
    'user'       => 'ผู้ใช้ทั่วไป',
    'viewer'     => 'ผู้ดูอย่างเดียว',
    'driver'     => 'พนักงานขับรถ',
]);

// ── Menu keys (ต้องตรงกับ key ใน _navbar.php) ──────────────────────────────
define('MENU_LABELS', [
    'home'       => 'หน้าหลัก',
    'dashboard'  => 'แดชบอร์ด',
    'crm'        => 'การจัดการลูกค้า',
    'marketing'  => 'การตลาดออนไลน์',
    'operations' => 'การดำเนินงาน',
    'accounting' => 'ระบบบัญชี',
    'system'     => 'เครื่องมือและระบบ',
]);

// ── Default permissions per role (fallback ถ้าไม่มีใน DB) ──────────────────
define('MENU_DEFAULTS', [
    'admin'      => ['home'=>1,'dashboard'=>1,'crm'=>1,'marketing'=>1,'operations'=>1,'accounting'=>1,'system'=>1],
    'accounting' => ['home'=>1,'dashboard'=>1,'crm'=>0,'marketing'=>0,'operations'=>0,'accounting'=>1,'system'=>0],
    'branch'     => ['home'=>1,'dashboard'=>1,'crm'=>0,'marketing'=>0,'operations'=>1,'accounting'=>1,'system'=>0],
    'user'       => ['home'=>1,'dashboard'=>1,'crm'=>1,'marketing'=>1,'operations'=>1,'accounting'=>0,'system'=>0],
    'viewer'     => ['home'=>1,'dashboard'=>1,'crm'=>1,'marketing'=>1,'operations'=>1,'accounting'=>0,'system'=>0],
    'driver'     => ['home'=>1,'dashboard'=>1,'crm'=>0,'marketing'=>0,'operations'=>1,'accounting'=>0,'system'=>0],
]);

// ── Auto-create tables on first load ───────────────────────────────────────
function initPermissionTables(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    if (DB_TYPE === 'mysql') return;
    try {
        $pdo = getPDO();
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_center_access (
            id        INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id   INTEGER NOT NULL,
            center_id INTEGER NOT NULL,
            created_at DATETIME DEFAULT (datetime('now')),
            UNIQUE(user_id, center_id),
            FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
        )");
        $pdo->exec("CREATE TABLE IF NOT EXISTS role_menu_permissions (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            role       TEXT NOT NULL,
            menu_key   TEXT NOT NULL,
            can_access INTEGER NOT NULL DEFAULT 1,
            UNIQUE(role, menu_key)
        )");
    } catch (Exception $e) {
        error_log('initPermissionTables: ' . $e->getMessage());
    }
}
initPermissionTables();

// ── Role checks ─────────────────────────────────────────────────────────────
function hasRole(string $role): bool {
    return getCurrentUserRole() === $role;
}

function hasAnyRole(array $roles): bool {
    return in_array(getCurrentUserRole(), $roles, true);
}

function requireRole(string ...$roles): void {
    requireLogin();
    if (!hasAnyRole($roles)) {
        $_SESSION['global_alert_message'] = ['type' => 'danger', 'text' => 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้'];
        redirect(BASE_URL . 'pages/dashboard.php');
    }
}

// ── Menu permission check ───────────────────────────────────────────────────
function canAccessMenu(string $menuKey): bool {
    $role = getCurrentUserRole();
    if (!$role) return false;
    if ($role === 'admin') return true;

    static $dbPerms = null;
    if ($dbPerms === null) {
        $dbPerms = [];
        try {
            $pdo = getPDO();
            $rows = $pdo->query("SELECT role, menu_key, can_access FROM role_menu_permissions")
                        ->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $dbPerms[$r['role']][$r['menu_key']] = (int)$r['can_access'];
            }
        } catch (Exception $e) { /* table not ready yet */ }
    }

    if (isset($dbPerms[$role][$menuKey])) {
        return (bool)$dbPerms[$role][$menuKey];
    }
    return (bool)(MENU_DEFAULTS[$role][$menuKey] ?? 0);
}

// ── Center (สาขา) access ────────────────────────────────────────────────────
function canAccessCenter(int $centerId): bool {
    $role = getCurrentUserRole();
    if (!$role) return false;
    if (in_array($role, ['admin', 'accounting'], true)) return true;
    return in_array($centerId, getUserAccessibleCenterIds(), true);
}

function getUserAccessibleCenterIds(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $user = getCurrentUser();
    if (!$user) return $cache = [];
    try {
        $pdo = getPDO();
        $stmt = $pdo->prepare("SELECT center_id FROM user_center_access WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        $cache = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    } catch (Exception $e) {
        $cache = [];
    }
    return $cache;
}

function getUserAccessibleCenters(): array {
    $role = getCurrentUserRole();
    if (!$role) return [];
    try {
        $pdo = getPDO();
        if (in_array($role, ['admin', 'accounting'], true)) {
            return $pdo->query(
                "SELECT id, center_code, center_name FROM accounting_centers
                  WHERE status='active' AND deleted_at IS NULL ORDER BY center_code COLLATE NOCASE"
            )->fetchAll(PDO::FETCH_ASSOC);
        }
        $user = getCurrentUser();
        if (!$user) return [];
        $stmt = $pdo->prepare(
            "SELECT ac.id, ac.center_code, ac.center_name
               FROM accounting_centers ac
               JOIN user_center_access uca ON uca.center_id = ac.id
              WHERE uca.user_id = ? AND ac.status='active' AND ac.deleted_at IS NULL
              ORDER BY ac.center_code COLLATE NOCASE"
        );
        $stmt->execute([$user['id']]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}
