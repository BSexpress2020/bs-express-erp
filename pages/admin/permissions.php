<?php
require_once __DIR__ . '/../../includes/functions.php';
requireAdmin();

$pdo   = getPDO();
$page_title = 'ตั้งค่าสิทธิ์';

// ── AJAX handlers ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    // อัปเดต role ของ user
    if ($action === 'update_role') {
        $userId  = (int)($_POST['user_id'] ?? 0);
        $role    = trim($_POST['role'] ?? '');
        $allowed = array_keys(ROLE_LABELS);
        if (!$userId || !in_array($role, $allowed, true)) {
            echo json_encode(['ok' => false, 'msg' => 'ข้อมูลไม่ถูกต้อง']); exit;
        }
        $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$role, $userId]);
        echo json_encode(['ok' => true]); exit;
    }

    // อัปเดตการเข้าถึงสาขาของ user
    if ($action === 'update_center') {
        $userId   = (int)($_POST['user_id']   ?? 0);
        $centerId = (int)($_POST['center_id'] ?? 0);
        $access   = (int)($_POST['access']    ?? 0);
        if (!$userId || !$centerId) { echo json_encode(['ok' => false]); exit; }
        if ($access) {
            $pdo->prepare("INSERT OR IGNORE INTO user_center_access (user_id, center_id) VALUES (?,?)")
                ->execute([$userId, $centerId]);
        } else {
            $pdo->prepare("DELETE FROM user_center_access WHERE user_id = ? AND center_id = ?")
                ->execute([$userId, $centerId]);
        }
        echo json_encode(['ok' => true]); exit;
    }

    // อัปเดต permission เมนูตาม role
    if ($action === 'update_menu_perm') {
        $role      = trim($_POST['role']      ?? '');
        $menuKey   = trim($_POST['menu_key']  ?? '');
        $canAccess = (int)($_POST['can_access'] ?? 0);
        if (!isset(ROLE_LABELS[$role]) || !isset(MENU_LABELS[$menuKey])) {
            echo json_encode(['ok' => false]); exit;
        }
        $pdo->prepare("INSERT INTO role_menu_permissions (role, menu_key, can_access)
                       VALUES (?,?,?)
                       ON CONFLICT(role, menu_key) DO UPDATE SET can_access = excluded.can_access")
            ->execute([$role, $menuKey, $canAccess]);
        echo json_encode(['ok' => true]); exit;
    }

    // แก้ไขข้อมูล user
    if ($action === 'edit_user') {
        $userId     = (int)($_POST['user_id']    ?? 0);
        $fullName   = trim($_POST['full_name']   ?? '');
        $username   = trim($_POST['username']    ?? '');
        $email      = trim($_POST['email']       ?? '');
        $role       = trim($_POST['role']        ?? '');
        $isApproved = (int)($_POST['is_approved'] ?? 0);
        $newPass    = trim($_POST['new_password'] ?? '');
        if (!$userId || !$fullName || !$username || !$email || !in_array($role, array_keys(ROLE_LABELS), true)) {
            echo json_encode(['ok' => false, 'msg' => 'ข้อมูลไม่ครบหรือไม่ถูกต้อง']); exit;
        }
        // ตรวจ username/email ซ้ำจาก user อื่น
        $dup = $pdo->prepare("SELECT id FROM users WHERE (username=? OR email=?) AND id != ?");
        $dup->execute([$username, $email, $userId]);
        if ($dup->fetch()) { echo json_encode(['ok' => false, 'msg' => 'Username หรือ Email ซ้ำกับ user อื่น']); exit; }

        if ($newPass !== '') {
            $pdo->prepare("UPDATE users SET full_name=?,username=?,email=?,role=?,is_approved=?,password=? WHERE id=?")
                ->execute([$fullName, $username, $email, $role, $isApproved, password_hash($newPass, PASSWORD_DEFAULT), $userId]);
        } else {
            $pdo->prepare("UPDATE users SET full_name=?,username=?,email=?,role=?,is_approved=? WHERE id=?")
                ->execute([$fullName, $username, $email, $role, $isApproved, $userId]);
        }
        echo json_encode(['ok' => true]); exit;
    }

    // ลบ user
    if ($action === 'delete_user') {
        $userId    = (int)($_POST['user_id'] ?? 0);
        $myId      = (int)($_SESSION['user_id'] ?? 0);
        if (!$userId) { echo json_encode(['ok' => false, 'msg' => 'ไม่พบ user']); exit; }
        if ($userId === $myId) { echo json_encode(['ok' => false, 'msg' => 'ไม่สามารถลบบัญชีตัวเองได้']); exit; }
        // ป้องกันลบ admin คนสุดท้าย
        $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
        $targetRole = $pdo->prepare("SELECT role FROM users WHERE id=?");
        $targetRole->execute([$userId]);
        $tRole = $targetRole->fetchColumn();
        if ($tRole === 'admin' && $adminCount <= 1) {
            echo json_encode(['ok' => false, 'msg' => 'ไม่สามารถลบ Admin คนสุดท้ายได้']); exit;
        }
        $pdo->prepare("DELETE FROM user_center_access WHERE user_id=?")->execute([$userId]);
        $pdo->prepare("DELETE FROM users WHERE id=?")->execute([$userId]);
        echo json_encode(['ok' => true]); exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'unknown action']); exit;
}

// ── ดึงข้อมูล users ────────────────────────────────────────────────────────
$users = $pdo->query(
    "SELECT id, username, full_name, email, role, is_approved FROM users ORDER BY full_name COLLATE NOCASE"
)->fetchAll(PDO::FETCH_ASSOC);

// ── ดึงสาขาทั้งหมด ─────────────────────────────────────────────────────────
$allCenters = $pdo->query(
    "SELECT id, center_code, center_name FROM accounting_centers
      WHERE status='active' AND deleted_at IS NULL ORDER BY center_code COLLATE NOCASE"
)->fetchAll(PDO::FETCH_ASSOC);

// ── ดึง center access ทั้งหมด (user_id → [center_ids]) ────────────────────
$accessRows = $pdo->query("SELECT user_id, center_id FROM user_center_access")->fetchAll(PDO::FETCH_ASSOC);
$accessMap  = [];
foreach ($accessRows as $r) {
    $accessMap[(int)$r['user_id']][] = (int)$r['center_id'];
}

// ── ดึง role_menu_permissions ที่ override ─────────────────────────────────
$permRows = $pdo->query("SELECT role, menu_key, can_access FROM role_menu_permissions")->fetchAll(PDO::FETCH_ASSOC);
$permMap  = [];
foreach ($permRows as $r) {
    $permMap[$r['role']][$r['menu_key']] = (int)$r['can_access'];
}
// รวมกับ defaults
$effectivePerms = [];
foreach (array_keys(ROLE_LABELS) as $role) {
    foreach (array_keys(MENU_LABELS) as $mk) {
        $effectivePerms[$role][$mk] = $permMap[$role][$mk] ?? (MENU_DEFAULTS[$role][$mk] ?? 0);
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title><?= htmlspecialchars($page_title) ?> - ระบบบัญชี</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>css/style.php">
<style>
.perm-wrap { padding: 0 0 80px; }
/* ── Tab ── */
.perm-tabs { display:flex; gap:0; border-bottom:2px solid var(--border-color); background:var(--bg-card); padding:0 16px; }
.perm-tab  { padding:10px 20px; font-size:13px; font-weight:700; color:var(--text-muted); cursor:pointer; border-bottom:3px solid transparent; margin-bottom:-2px; user-select:none; }
.perm-tab.active { color:var(--primary-color); border-bottom-color:var(--primary-color); }
.perm-panel { display:none; padding:16px; }
.perm-panel.active { display:block; }

/* ── User table ── */
.user-table { width:100%; border-collapse:collapse; font-size:12px; }
.user-table thead tr { background:var(--bg-hover); }
.user-table th { padding:9px 10px; text-align:left; font-weight:700; font-size:11px; color:var(--text-muted); text-transform:uppercase; letter-spacing:.3px; white-space:nowrap; border-bottom:2px solid var(--border-color); }
.user-table td { padding:8px 10px; border-bottom:1px solid var(--bg-hover); vertical-align:middle; }
.user-table tr:hover td { background:var(--bg-hover); }
.role-select { border:1.5px solid var(--border-color); border-radius:6px; padding:4px 8px; font-size:12px; background:var(--bg-card); color:var(--text-primary); cursor:pointer; }
.role-select:focus { outline:none; border-color:var(--primary-color); }
.center-chips { display:flex; flex-wrap:wrap; gap:4px; }
.center-chip  { display:inline-flex; align-items:center; gap:4px; padding:2px 8px; background:#dbeafe; color:#1d4ed8; border-radius:99px; font-size:10px; font-weight:600; }

/* ── Center access modal ── */
.perm-modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); backdrop-filter:blur(3px); z-index:9999; align-items:center; justify-content:center; }
.perm-modal-overlay.open { display:flex; }
.perm-modal-box { background:var(--bg-card); border-radius:14px; width:500px; max-width:95vw; overflow:hidden; box-shadow:0 20px 60px rgba(0,0,0,.25); }
.perm-modal-head { display:flex; align-items:center; justify-content:space-between; padding:13px 16px; border-bottom:1px solid var(--border-color); background:var(--bg-hover); }
.perm-modal-head h3 { font-size:14px; font-weight:700; color:var(--primary-color); }
.perm-modal-close { border:none; background:none; font-size:17px; cursor:pointer; color:var(--text-muted); padding:3px 7px; border-radius:5px; }
.perm-modal-body { padding:16px; max-height:60vh; overflow-y:auto; }
.center-check-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(180px,1fr)); gap:8px; }
.center-check-item { display:flex; align-items:center; gap:8px; padding:8px 10px; border:1.5px solid var(--border-color); border-radius:8px; cursor:pointer; transition:all .15s; }
.center-check-item:hover { border-color:var(--primary-color); background:#eff6ff; }
.center-check-item input[type=checkbox] { width:16px; height:16px; accent-color:var(--primary-color); cursor:pointer; }
.center-check-item.checked { border-color:#2563eb; background:#eff6ff; }
.center-check-item label { font-size:12px; font-weight:600; cursor:pointer; flex:1; }
.center-check-item small { font-size:10px; color:var(--text-muted); }
.perm-modal-foot { display:flex; justify-content:flex-end; gap:8px; padding:11px 16px; border-top:1px solid var(--border-color); background:var(--bg-hover); }

/* ── Permission matrix ── */
.perm-matrix { border-collapse:collapse; font-size:12px; min-width:600px; }
.perm-matrix th, .perm-matrix td { padding:9px 14px; border:1px solid var(--border-color); text-align:center; }
.perm-matrix thead th { background:var(--bg-hover); font-weight:700; font-size:11px; text-transform:uppercase; letter-spacing:.3px; color:var(--text-muted); }
.perm-matrix thead th.role-head { background:#1d4ed8; color:#fff; min-width:110px; }
.perm-matrix tbody td:first-child { text-align:left; font-weight:600; background:var(--bg-hover); white-space:nowrap; }
.perm-matrix tbody tr:hover td { background:var(--bg-hover); }
.perm-toggle { position:relative; display:inline-block; width:40px; height:22px; }
.perm-toggle input { opacity:0; width:0; height:0; }
.perm-slider { position:absolute; inset:0; background:#cbd5e1; border-radius:99px; cursor:pointer; transition:.2s; }
.perm-slider:before { content:''; position:absolute; width:16px; height:16px; left:3px; top:3px; background:#fff; border-radius:50%; transition:.2s; }
.perm-toggle input:checked + .perm-slider { background:#16a34a; }
.perm-toggle input:checked + .perm-slider:before { transform:translateX(18px); }
.perm-toggle.disabled .perm-slider { opacity:.4; cursor:not-allowed; }

/* action buttons */
.btn-icon-edit, .btn-icon-del {
  border:none; background:none; cursor:pointer; padding:5px 7px; border-radius:6px; font-size:13px; transition:all .15s;
}
.btn-icon-edit { color:#2563eb; } .btn-icon-edit:hover { background:#eff6ff; }
.btn-icon-del  { color:#dc2626; } .btn-icon-del:hover  { background:#fef2f2; }

/* edit modal */
.eu-label { display:block; font-size:.74rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; letter-spacing:.3px; margin-bottom:.25rem; }
.eu-inp   { width:100%; padding:.42rem .65rem; border:1.5px solid var(--border-color); border-radius:6px; background:var(--bg-card); color:var(--text-primary); font-size:.9rem; box-sizing:border-box; }
.eu-inp:focus { outline:none; border-color:var(--primary-color); }
.eu-grid2 { display:grid; grid-template-columns:1fr 1fr; gap:.6rem; }

/* role badge */
.rbadge { display:inline-block; padding:2px 8px; border-radius:99px; font-size:10px; font-weight:700; }
.rbadge-admin      { background:#fef9c3; color:#a16207; }
.rbadge-accounting { background:#dbeafe; color:#1d4ed8; }
.rbadge-branch     { background:#dcfce7; color:#15803d; }
.rbadge-user       { background:#f1f5f9; color:#475569; }
.rbadge-viewer     { background:#f5f3ff; color:#6d28d9; }
.rbadge-driver     { background:#fce7f3; color:#9d174d; }

/* ── Center matrix ── */
.center-matrix-wrap { overflow:auto; max-height:72vh; background:var(--bg-card); border-radius:10px; box-shadow:0 1px 4px rgba(0,0,0,.06); }
.center-matrix { border-collapse:collapse; font-size:11px; white-space:nowrap; }
.center-matrix th, .center-matrix td { border:1px solid var(--border-color); padding:0; }
.center-matrix thead th { background:var(--bg-hover); font-weight:700; font-size:10px; text-transform:uppercase; color:var(--text-muted); letter-spacing:.3px; padding:7px 10px; position:sticky; top:0; z-index:2; }
.center-matrix thead th.center-col { min-width:90px; text-align:center; padding:6px 4px; background:#1d4ed8; color:#fff; }
.center-matrix thead th.user-head  { min-width:160px; position:sticky; top:0; left:0; z-index:3; background:var(--bg-hover); }
.center-matrix tbody td:first-child { position:sticky; left:0; z-index:1; background:var(--bg-card); padding:6px 10px; font-weight:600; font-size:11px; min-width:160px; border-right:2px solid var(--border-color); }
.center-matrix tbody tr:hover td { background:var(--bg-hover); }
.center-matrix tbody tr:hover td:first-child { background:var(--bg-hover); }
.center-matrix td.chk-cell { text-align:center; padding:6px 8px; min-width:90px; }
.cm-cb { width:16px; height:16px; accent-color:#2563eb; cursor:pointer; }
.cm-all-text { font-size:10px; color:#2563eb; font-weight:700; }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>

<div class="perm-wrap">
  <div style="padding:14px 16px 0;display:flex;align-items:center;gap:10px">
    <i class="fas fa-shield-halved" style="color:var(--primary-color);font-size:18px"></i>
    <h2 style="font-size:16px;font-weight:700;margin:0">ตั้งค่าสิทธิ์การใช้งาน</h2>
  </div>

  <!-- Tabs -->
  <div class="perm-tabs" style="margin-top:12px">
    <div class="perm-tab active" onclick="switchTab('users',this)"><i class="fas fa-users me-1"></i> จัดการผู้ใช้</div>
    <div class="perm-tab" onclick="switchTab('menus',this)"><i class="fas fa-lock me-1"></i> สิทธิ์เมนูตาม Role</div>
    <div class="perm-tab" onclick="switchTab('centers',this)"><i class="fas fa-building me-1"></i> สิทธิ์สาขาบัญชี</div>
  </div>

  <!-- Tab: Users -->
  <div id="tab-users" class="perm-panel active">
    <div style="overflow-x:auto;background:var(--bg-card);border-radius:10px;box-shadow:0 1px 4px rgba(0,0,0,.06)">
      <table class="user-table">
        <thead>
          <tr>
            <th>#</th>
            <th>ชื่อ - Username</th>
            <th>Email</th>
            <th style="min-width:160px">Role</th>
            <th style="min-width:220px">สาขาที่เข้าถึงได้</th>
            <th>สถานะ</th>
            <th class="center" style="width:90px">จัดการ</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $i => $u):
            $userCenters = $accessMap[(int)$u['id']] ?? [];
        ?>
          <tr>
            <td class="v-dim"><?= $i + 1 ?></td>
            <td>
              <div style="font-weight:600"><?= htmlspecialchars($u['full_name']) ?></div>
              <div style="font-size:10px;color:var(--text-muted)">@<?= htmlspecialchars($u['username']) ?></div>
            </td>
            <td style="font-size:11px;color:var(--text-muted)"><?= htmlspecialchars($u['email']) ?></td>
            <td>
              <select class="role-select" data-uid="<?= (int)$u['id'] ?>" onchange="updateRole(this)">
                <?php foreach (ROLE_LABELS as $rk => $rl): ?>
                  <option value="<?= $rk ?>" <?= $u['role'] === $rk ? 'selected' : '' ?>><?= htmlspecialchars($rl) ?></option>
                <?php endforeach; ?>
              </select>
            </td>
            <td>
              <?php if (in_array($u['role'], ['admin','accounting'])): ?>
                <span style="font-size:11px;color:var(--text-muted);font-style:italic">เข้าถึงได้ทุกสาขา</span>
              <?php else: ?>
                <div class="center-chips" id="chips-<?= (int)$u['id'] ?>">
                  <?php foreach ($allCenters as $c):
                      if (in_array((int)$c['id'], $userCenters)): ?>
                    <span class="center-chip"><?= htmlspecialchars($c['center_code']) ?></span>
                  <?php endif; endforeach; ?>
                  <?php if (empty($userCenters)): ?>
                    <span style="font-size:11px;color:var(--text-muted)">—</span>
                  <?php endif; ?>
                </div>
                <button class="btn btn-sm btn-outline-secondary" style="margin-top:4px;font-size:10px;padding:2px 8px"
                        onclick="openCenterModal(<?= (int)$u['id'] ?>, '<?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>')">
                  <i class="fas fa-pen"></i> กำหนดสาขา
                </button>
              <?php endif; ?>
            </td>
            <td>
              <span class="tbadge" style="background:<?= $u['is_approved'] ? '#dcfce7' : '#fef9c3' ?>;color:<?= $u['is_approved'] ? '#15803d' : '#a16207' ?>">
                <?= $u['is_approved'] ? 'อนุมัติแล้ว' : 'รออนุมัติ' ?>
              </span>
            </td>
            <td class="center">
              <div style="display:inline-flex;gap:4px">
                <button class="btn-icon-edit" title="แก้ไข"
                  onclick="openEditModal(<?= (int)$u['id'] ?>,<?= htmlspecialchars(json_encode([
                    'full_name'  => $u['full_name'],
                    'username'   => $u['username'],
                    'email'      => $u['email'],
                    'role'       => $u['role'],
                    'is_approved'=> (int)$u['is_approved'],
                  ]), ENT_QUOTES) ?>)">
                  <i class="fas fa-pen-to-square"></i>
                </button>
                <button class="btn-icon-del" title="ลบ"
                  onclick="deleteUser(<?= (int)$u['id'] ?>, '<?= htmlspecialchars($u['full_name'], ENT_QUOTES) ?>', this)">
                  <i class="fas fa-trash-alt"></i>
                </button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Tab: Center (สาขา) Permissions -->
  <div id="tab-centers" class="perm-panel">
    <p style="font-size:12px;color:var(--text-muted);margin-bottom:12px">
      <i class="fas fa-info-circle"></i>
      กำหนดว่าแต่ละ User จะเข้าถึงสาขาบัญชีใดได้บ้าง
      — <strong>Admin และ ทีมบัญชี</strong> เข้าถึงได้ทุกสาขาเสมอ
    </p>
    <?php if (empty($allCenters)): ?>
      <div style="text-align:center;padding:40px;color:var(--text-muted)"><i class="fas fa-building" style="font-size:32px;display:block;margin-bottom:8px"></i>ยังไม่มีสาขาในระบบ</div>
    <?php else: ?>
    <div class="center-matrix-wrap">
      <table class="center-matrix">
        <thead>
          <tr>
            <th class="user-head">ผู้ใช้ / Role</th>
            <?php foreach ($allCenters as $c): ?>
              <th class="center-col" title="<?= htmlspecialchars($c['center_name']) ?>">
                <?= htmlspecialchars($c['center_code']) ?><br>
                <span style="font-size:9px;font-weight:400;opacity:.85"><?= htmlspecialchars(mb_strimwidth($c['center_name'], 0, 12, '…')) ?></span>
              </th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u):
            $uRole      = $u['role'];
            $isFullAccess = in_array($uRole, ['admin', 'accounting'], true);
            $userCenters  = $accessMap[(int)$u['id']] ?? [];
        ?>
          <tr>
            <td>
              <div style="font-weight:700;font-size:11px"><?= htmlspecialchars($u['full_name']) ?></div>
              <div style="display:flex;align-items:center;gap:4px;margin-top:2px">
                <span style="font-size:9px;color:var(--text-muted)">@<?= htmlspecialchars($u['username']) ?></span>
                <span class="rbadge rbadge-<?= htmlspecialchars($uRole) ?>" style="font-size:9px;padding:1px 5px"><?= htmlspecialchars(ROLE_LABELS[$uRole] ?? $uRole) ?></span>
              </div>
            </td>
            <?php foreach ($allCenters as $c):
                $checked = $isFullAccess || in_array((int)$c['id'], $userCenters, true);
            ?>
              <td class="chk-cell">
                <input type="checkbox" class="cm-cb"
                       id="cm-<?= (int)$u['id'] ?>-<?= (int)$c['id'] ?>"
                       <?= $checked   ? 'checked'  : '' ?>
                       <?= $isFullAccess ? 'disabled title="Role นี้เข้าถึงได้ทุกสาขาโดยอัตโนมัติ"' : "onchange=\"toggleCenterMatrix({$u['id']}, {$c['id']}, this.checked, this)\"" ?>>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <!-- Tab: Menu Permissions -->
  <div id="tab-menus" class="perm-panel">
    <p style="font-size:12px;color:var(--text-muted);margin-bottom:12px">
      <i class="fas fa-info-circle"></i> กำหนดว่าแต่ละ Role จะมองเห็นเมนูใดได้บ้าง
      (Admin เห็นทุกเมนูเสมอ ไม่สามารถปิดได้)
    </p>
    <div style="overflow-x:auto;background:var(--bg-card);border-radius:10px;box-shadow:0 1px 4px rgba(0,0,0,.06);padding:4px">
      <table class="perm-matrix">
        <thead>
          <tr>
            <th style="min-width:140px">เมนู</th>
            <?php foreach (ROLE_LABELS as $rk => $rl): ?>
              <th class="role-head"><?= htmlspecialchars($rl) ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach (MENU_LABELS as $mk => $ml): ?>
          <tr>
            <td><?= htmlspecialchars($ml) ?></td>
            <?php foreach (array_keys(ROLE_LABELS) as $rk):
                $val     = $effectivePerms[$rk][$mk] ?? 0;
                $isAdmin = $rk === 'admin';
            ?>
              <td>
                <label class="perm-toggle <?= $isAdmin ? 'disabled' : '' ?>">
                  <input type="checkbox" <?= $val ? 'checked' : '' ?>
                         <?= $isAdmin ? 'disabled' : '' ?>
                         data-role="<?= $rk ?>" data-menu="<?= $mk ?>"
                         onchange="updateMenuPerm(this)">
                  <span class="perm-slider"></span>
                </label>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Edit User Modal -->
<div class="perm-modal-overlay" id="editUserModal">
  <div class="perm-modal-box" style="max-width:520px">
    <div class="perm-modal-head">
      <h3><i class="fas fa-pen-to-square"></i> แก้ไขข้อมูลผู้ใช้</h3>
      <button class="perm-modal-close" onclick="closeEditModal()">✕</button>
    </div>
    <div class="perm-modal-body" style="display:flex;flex-direction:column;gap:.7rem">
      <div class="eu-grid2">
        <div><label class="eu-label">ชื่อ-นามสกุล <span style="color:red">*</span></label>
          <input class="eu-inp" id="ef_full_name" type="text" placeholder="ชื่อ-นามสกุล"></div>
        <div><label class="eu-label">Username <span style="color:red">*</span></label>
          <input class="eu-inp" id="ef_username" type="text" placeholder="username"></div>
      </div>
      <div><label class="eu-label">Email <span style="color:red">*</span></label>
        <input class="eu-inp" id="ef_email" type="email" placeholder="email@example.com"></div>
      <div class="eu-grid2">
        <div><label class="eu-label">Role <span style="color:red">*</span></label>
          <select class="eu-inp" id="ef_role">
            <?php foreach (ROLE_LABELS as $rk => $rl): ?>
              <option value="<?= $rk ?>"><?= htmlspecialchars($rl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div style="display:flex;flex-direction:column;justify-content:flex-end;padding-bottom:.3rem">
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;font-weight:600">
            <input type="checkbox" id="ef_is_approved" style="width:16px;height:16px;accent-color:var(--primary-color)">
            อนุมัติบัญชี
          </label>
        </div>
      </div>
      <div>
        <label class="eu-label">รหัสผ่านใหม่ <span style="font-weight:400;font-size:10px">(เว้นว่างไว้ถ้าไม่ต้องการเปลี่ยน)</span></label>
        <input class="eu-inp" id="ef_new_password" type="password" placeholder="••••••••" autocomplete="new-password">
      </div>
    </div>
    <div class="perm-modal-foot">
      <button class="btn btn-sm btn-secondary" onclick="closeEditModal()">ยกเลิก</button>
      <button class="btn btn-sm btn-primary" id="btnSaveEdit" onclick="saveEditUser()">
        <i class="fas fa-save"></i> บันทึก
      </button>
    </div>
  </div>
</div>

<!-- Center Access Modal -->
<div class="perm-modal-overlay" id="centerModal">
  <div class="perm-modal-box">
    <div class="perm-modal-head">
      <h3 id="centerModalTitle"><i class="fas fa-building"></i> กำหนดสาขา</h3>
      <button class="perm-modal-close" onclick="closeCenterModal()">✕</button>
    </div>
    <div class="perm-modal-body">
      <div class="center-check-grid" id="centerCheckGrid"></div>
    </div>
    <div class="perm-modal-foot">
      <button class="btn btn-sm btn-secondary" onclick="closeCenterModal()">ปิด</button>
    </div>
  </div>
</div>

<script>
const ALL_CENTERS = <?= json_encode($allCenters) ?>;
const ACCESS_MAP  = <?= json_encode($accessMap) ?>;
let _modalUserId  = 0;

function switchTab(name, el) {
  document.querySelectorAll('.perm-panel').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.perm-tab').forEach(t => t.classList.remove('active'));
  document.getElementById('tab-' + name).classList.add('active');
  el.classList.add('active');
}

// ── Role update ──
function updateRole(sel) {
  const uid  = sel.dataset.uid;
  const role = sel.value;
  fetch(location.pathname, {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({ action:'update_role', user_id:uid, role })
  }).then(r => r.json()).then(d => {
    if (!d.ok) { alert('บันทึกไม่สำเร็จ'); sel.value = sel.dataset.prev; return; }
    sel.dataset.prev = role;
    // ซ่อน/แสดง center button ตาม role ใหม่
    location.reload();
  });
}

// ── Center modal ──
function openCenterModal(userId, name) {
  _modalUserId = userId;
  document.getElementById('centerModalTitle').innerHTML =
    '<i class="fas fa-building"></i> สาขาของ ' + name;
  const userCenters = ACCESS_MAP[userId] || [];
  const grid = document.getElementById('centerCheckGrid');
  grid.innerHTML = ALL_CENTERS.map(c => {
    const checked = userCenters.includes(c.id);
    return `<div class="center-check-item ${checked ? 'checked' : ''}" id="ci-${c.id}">
      <input type="checkbox" id="cc-${userId}-${c.id}" ${checked ? 'checked' : ''}
             onchange="toggleCenter(${userId}, ${c.id}, this.checked, this)">
      <label for="cc-${userId}-${c.id}">
        <div style="font-size:11px;font-weight:700">${c.center_code}</div>
        <div style="font-size:10px;color:#64748b">${c.center_name}</div>
      </label>
    </div>`;
  }).join('');
  document.getElementById('centerModal').classList.add('open');
}
function closeCenterModal() {
  document.getElementById('centerModal').classList.remove('open');
}
document.getElementById('centerModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeCenterModal();
});

function toggleCenter(userId, centerId, access, el) {
  const item = document.getElementById('ci-' + centerId);
  fetch(location.pathname, {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({ action:'update_center', user_id:userId, center_id:centerId, access: access ? 1 : 0 })
  }).then(r => r.json()).then(d => {
    if (!d.ok) { el.checked = !access; return; }
    item.classList.toggle('checked', access);
    // อัปเดต chips
    updateChips(userId);
  });
}

function updateChips(userId) {
  // re-fetch current checkboxes
  const grid  = document.getElementById('centerCheckGrid');
  const chips = document.getElementById('chips-' + userId);
  if (!chips || !grid) return;
  const checked = [...grid.querySelectorAll('input:checked')].map(cb => {
    const cid = parseInt(cb.id.split('-').pop());
    const c = ALL_CENTERS.find(x => x.id === cid);
    return c ? `<span class="center-chip">${c.center_code}</span>` : '';
  });
  chips.innerHTML = checked.length ? checked.join('') : '<span style="font-size:11px;color:var(--text-muted)">—</span>';
}

// ── Edit user modal ──
const ROLE_LABELS = <?= json_encode(ROLE_LABELS) ?>;
let _editUserId = 0;

function openEditModal(userId, data) {
  _editUserId = userId;
  document.getElementById('ef_full_name').value   = data.full_name   || '';
  document.getElementById('ef_username').value    = data.username    || '';
  document.getElementById('ef_email').value       = data.email       || '';
  document.getElementById('ef_role').value        = data.role        || 'user';
  document.getElementById('ef_is_approved').checked = data.is_approved == 1;
  document.getElementById('ef_new_password').value = '';
  document.getElementById('editUserModal').classList.add('open');
}
function closeEditModal() {
  document.getElementById('editUserModal').classList.remove('open');
}
document.getElementById('editUserModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeEditModal();
});

function saveEditUser() {
  const btn = document.getElementById('btnSaveEdit');
  btn.disabled = true; btn.textContent = 'กำลังบันทึก…';
  fetch(location.pathname, {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({
      action:       'edit_user',
      user_id:      _editUserId,
      full_name:    document.getElementById('ef_full_name').value,
      username:     document.getElementById('ef_username').value,
      email:        document.getElementById('ef_email').value,
      role:         document.getElementById('ef_role').value,
      is_approved:  document.getElementById('ef_is_approved').checked ? 1 : 0,
      new_password: document.getElementById('ef_new_password').value,
    })
  }).then(r => r.json()).then(d => {
    btn.disabled = false; btn.innerHTML = '<i class="fas fa-save"></i> บันทึก';
    if (d.ok) { closeEditModal(); location.reload(); }
    else alert('บันทึกไม่สำเร็จ: ' + (d.msg || ''));
  });
}

// ── Delete user ──
function deleteUser(userId, name, btn) {
  if (!confirm('ลบผู้ใช้ "' + name + '" ใช่ไหม?\n\nการลบนี้ไม่สามารถกู้คืนได้')) return;
  fetch(location.pathname, {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({ action:'delete_user', user_id:userId })
  }).then(r => r.json()).then(d => {
    if (d.ok) { btn.closest('tr').remove(); }
    else alert('ลบไม่สำเร็จ: ' + (d.msg || ''));
  });
}

// ── Center matrix toggle ──
function toggleCenterMatrix(userId, centerId, access, el) {
  fetch(location.pathname, {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({ action:'update_center', user_id:userId, center_id:centerId, access: access ? 1 : 0 })
  }).then(r => r.json()).then(d => {
    if (!d.ok) {
      el.checked = !access;
      alert('บันทึกไม่สำเร็จ');
    }
  });
}

// ── Menu permission toggle ──
function updateMenuPerm(el) {
  const role  = el.dataset.role;
  const menu  = el.dataset.menu;
  const val   = el.checked ? 1 : 0;
  fetch(location.pathname, {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: new URLSearchParams({ action:'update_menu_perm', role, menu_key:menu, can_access:val })
  }).then(r => r.json()).then(d => {
    if (!d.ok) { el.checked = !el.checked; alert('บันทึกไม่สำเร็จ'); }
  });
}
</script>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
