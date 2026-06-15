<?php
// pages/accounting/line_settings.php
// หน้าตั้งค่า LINE OA — กรอก Channel access token / secret เพื่อเชื่อมระบบกับ LINE Messaging API
// + จัดการแมป LINE userId ของคนขับ → พนักงานสายส่ง (delivery_staff)
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/app_settings.php';

requireLogin();
// เฉพาะบัญชี/แอดมินเท่านั้น (ข้อมูลลับ token)
$role = getCurrentUserRole();
if (!in_array($role, ['admin', 'accounting'], true)) {
    $_SESSION['global_alert_message'] = ['type' => 'danger', 'text' => 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้'];
    redirect(BASE_URL . 'pages/dashboard.php');
}

$pdo       = getPDO();
$csrfToken = generateCsrfToken();
$page_title = 'ตั้งค่า LINE OA';
$error = '';
$flash = '';
$uid   = $_SESSION['user_id'] ?? null;

// ─── บันทึกค่าตั้งค่า ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_settings') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Session หมดอายุ กรุณาลองใหม่';
    } else {
        $tokenIn  = trim((string)($_POST['channel_access_token'] ?? ''));
        $secretIn = trim((string)($_POST['channel_secret'] ?? ''));
        $groupIn  = trim((string)($_POST['target_group_id'] ?? ''));
        // กันพลาด: token จริงของ LINE ยาว ~170 ตัว — ถ้าใส่มาสั้นเกินไป (เช่น พิมพ์มั่ว/ก็อปไม่ครบ)
        // ไม่ให้เขียนทับของเดิม เพื่อกัน token จริงหาย
        if ($tokenIn !== '' && strlen($tokenIn) < 100) {
            $error = 'Channel access token สั้นผิดปกติ (' . strlen($tokenIn) . ' ตัว) — token จริงยาว ~170 ตัว กรุณาก็อปให้ครบทั้งเส้น (ไม่บันทึกทับของเดิม)';
        } else {
            // ถ้าเว้นว่าง = ไม่เปลี่ยนค่าเดิม (กันเผลอล้าง token ตอนแก้ค่าอื่น)
            if ($tokenIn !== '')  setAppSetting('line_channel_access_token', $tokenIn, $uid);
            setAppSetting('line_channel_secret', $secretIn, $uid);   // secret อาจสั้น แก้ได้ตรงๆ
            setAppSetting('line_target_group_id', $groupIn, $uid);
            $_SESSION['flash_success'] = 'บันทึกการตั้งค่า LINE OA แล้ว';
            redirect(BASE_URL . 'pages/accounting/line_settings.php');
        }
    }
}

// ─── แมป LINE user → พนักงาน ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_map') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Session หมดอายุ กรุณาลองใหม่';
    } else {
        $mapId   = (int)($_POST['map_id'] ?? 0);
        $staffId = ($_POST['delivery_staff_id'] ?? '') !== '' ? (int)$_POST['delivery_staff_id'] : null;
        if ($mapId > 0) {
            $pdo->prepare('UPDATE line_staff_map SET delivery_staff_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                ->execute([$staffId, $mapId]);
            $_SESSION['flash_success'] = 'อัปเดตการจับคู่พนักงานแล้ว';
        }
        redirect(BASE_URL . 'pages/accounting/line_settings.php');
    }
}

if (!empty($_SESSION['flash_success'])) { $flash = $_SESSION['flash_success']; unset($_SESSION['flash_success']); }

$token   = getAppSetting('line_channel_access_token', '');
$secret  = getAppSetting('line_channel_secret', '');
$groupId = getAppSetting('line_target_group_id', '');
$configured = $token !== '' && $secret !== '';
$webhookUrl = BASE_URL . 'api/line_webhook.php';

$staff = [];
try { $staff = $pdo->query("SELECT id, full_name, nickname FROM delivery_staff ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC); }
catch (Throwable $e) {}

$maps = [];
try { $maps = $pdo->query(
    "SELECT m.id, m.line_user_id, m.display_name, m.delivery_staff_id, s.full_name
     FROM line_staff_map m LEFT JOIN delivery_staff s ON s.id = m.delivery_staff_id
     ORDER BY m.updated_at DESC"
)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}

function ls_mask(string $v): string {
    $n = strlen($v);
    if ($n <= 8) return str_repeat('•', $n);
    return substr($v, 0, 4) . str_repeat('•', 12) . substr($v, -4) . "  ({$n} ตัวอักษร)";
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($page_title) ?> - ระบบบัญชี</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>css/style.php">
<style>
.ls-page { padding:1.5rem 1.25rem; max-width:880px; }
.page-head { display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; margin-bottom:1.25rem; }
.page-head h1 { margin:0; font-size:1.5rem; font-weight:800; }
.ls-card { background:var(--bg-card); border:1px solid var(--border-color); border-radius:12px; box-shadow:0 1px 4px rgba(0,0,0,.07); margin-bottom:1.25rem; overflow:hidden; }
.ls-card-head { padding:.85rem 1.1rem; border-bottom:1px solid var(--border-color); font-weight:700; display:flex; align-items:center; gap:.5rem; }
.ls-card-body { padding:1.1rem; }
.ls-fg { display:flex; flex-direction:column; gap:.3rem; margin-bottom:.9rem; }
.ls-fg label { font-size:.78rem; font-weight:700; color:var(--text-muted); }
.ls-fg input, .ls-fg select { border:1.5px solid var(--border-color); border-radius:7px; padding:.5rem .7rem; font-size:.9rem; background:var(--bg-card); color:var(--text-primary); outline:none; width:100%; box-sizing:border-box; }
.ls-fg input:focus, .ls-fg select:focus { border-color:var(--primary-color); }
.ls-fg .hint { font-size:.74rem; color:var(--text-muted); font-weight:400; }
.ls-status { display:inline-flex; align-items:center; gap:.4rem; font-size:.82rem; font-weight:700; padding:.25rem .6rem; border-radius:999px; }
.ls-on { background:#dcfce7; color:#166534; }
.ls-off { background:#fef9c3; color:#854d0e; }
.ls-url { display:flex; gap:.5rem; align-items:center; background:var(--bg-hover); border:1px dashed var(--border-color); border-radius:7px; padding:.55rem .7rem; font-family:monospace; font-size:.82rem; word-break:break-all; }
.ls-alert-err { background:#fef2f2; border:1px solid #fecaca; border-radius:8px; padding:.7rem 1rem; color:#991b1b; font-size:.9rem; margin-bottom:1rem; }
.ls-alert-ok { background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; padding:.7rem 1rem; color:#166534; font-size:.9rem; margin-bottom:1rem; }
.ls-note { background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; padding:.7rem .9rem; color:#1e40af; font-size:.82rem; margin-bottom:1rem; line-height:1.6; }
.ls-tbl { width:100%; border-collapse:collapse; font-size:.85rem; }
.ls-tbl th, .ls-tbl td { padding:.5rem .55rem; border-top:1px solid var(--border-color); text-align:left; vertical-align:middle; }
.ls-tbl th { color:var(--text-muted); font-size:.74rem; text-transform:uppercase; }
.ls-cur { font-family:monospace; font-size:.78rem; color:var(--text-muted); }
.ls-test-out { font-size:.84rem; margin-top:.6rem; min-height:1.2em; }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<div class="main-content-pusher" id="mainContentPusher">
<main class="ls-page">

<div class="page-head">
    <div>
        <div style="font-size:.8rem; color:var(--text-muted); margin-bottom:.2rem;">
            <i class="fab fa-line" style="color:#06c755"></i> เชื่อมต่อระบบเลขไมล์อัตโนมัติ (เฟส 2)
        </div>
        <h1>ตั้งค่า LINE OA</h1>
    </div>
    <a href="<?= BASE_URL ?>pages/accounting/fuel_calc.php" class="btn btn-sm btn-outline-secondary">
        <i class="fas fa-arrow-left"></i> ไปหน้าค่าน้ำมัน
    </a>
</div>

<?php if ($flash): ?><div class="ls-alert-ok"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="ls-alert-err"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>

<div class="ls-note">
    <b>ขั้นตอน:</b> สร้าง LINE Official Account → เปิด Messaging API ที่ developers.line.biz →
    คัดลอก <b>Channel access token</b> และ <b>Channel secret</b> มาวางด้านล่าง → กดบันทึก →
    กด "ทดสอบการเชื่อมต่อ" เพื่อยืนยันว่า token ใช้ได้.
    จากนั้นนำ <b>Webhook URL</b> ไปใส่ในคอนโซล LINE (ต้องเป็น HTTPS สาธารณะ — เรื่องนี้ค่อยตั้ง Cloudflare Tunnel ทีหลัง)
    แล้วเชิญบอทเข้ากลุ่มสายส่ง + เปิด "Allow bot to join group chats"
</div>

<!-- ── การ์ดตั้งค่า token ─────────────────────────────── -->
<div class="ls-card">
    <div class="ls-card-head">
        <i class="fas fa-key"></i> ข้อมูลเชื่อมต่อ
        <span style="margin-left:auto;">
            <?php if ($configured): ?>
                <span class="ls-status ls-on"><i class="fas fa-circle-check"></i> ตั้งค่าครบแล้ว</span>
            <?php else: ?>
                <span class="ls-status ls-off"><i class="fas fa-circle-exclamation"></i> ยังไม่ได้ตั้งค่า</span>
            <?php endif; ?>
        </span>
    </div>
    <div class="ls-card-body">
        <form method="POST" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
            <input type="hidden" name="action" value="save_settings">

            <div class="ls-fg">
                <label>Channel access token (long-lived)</label>
                <?php if ($token !== ''): ?>
                    <div class="ls-cur" style="margin-bottom:.3rem;">ค่าปัจจุบัน: <?= htmlspecialchars(ls_mask($token)) ?></div>
                <?php endif; ?>
                <input type="password" name="channel_access_token" placeholder="<?= $token !== '' ? 'เว้นว่างไว้ = ใช้ค่าเดิม' : 'วาง token ที่นี่' ?>">
                <span class="hint">โทเคนยาว คัดลอกจากหน้า Messaging API → Channel access token</span>
            </div>

            <div class="ls-fg">
                <label>Channel secret</label>
                <input type="text" name="channel_secret" value="<?= htmlspecialchars($secret) ?>" placeholder="วาง channel secret">
                <span class="hint">ใช้ตรวจลายเซ็น webhook ให้เชื่อถือได้ว่าข้อมูลมาจาก LINE จริง</span>
            </div>

            <div class="ls-fg">
                <label>Group ID ของกลุ่มสายส่ง (ถ้ามี — เว้นว่าง = รับทุกกลุ่ม)</label>
                <input type="text" name="target_group_id" value="<?= htmlspecialchars($groupId) ?>" placeholder="Cxxxxxxxx... (ดูได้จาก log/ทดสอบ)">
                <span class="hint">ถ้าใส่ ระบบจะรับรูปเฉพาะกลุ่มนี้ ตัดรบกวนจากแชตอื่น</span>
            </div>

            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> บันทึกการตั้งค่า</button>
            <button type="button" class="btn btn-outline-secondary" id="lsTestBtn"<?= $configured ? '' : ' disabled' ?>>
                <i class="fas fa-plug"></i> ทดสอบการเชื่อมต่อ
            </button>
            <div class="ls-test-out" id="lsTestOut"></div>
        </form>
    </div>
</div>

<!-- ── Webhook URL ─────────────────────────────── -->
<div class="ls-card">
    <div class="ls-card-head"><i class="fas fa-link"></i> Webhook URL (นำไปใส่ในคอนโซล LINE)</div>
    <div class="ls-card-body">
        <div class="ls-url">
            <span id="lsWebhook"><?= htmlspecialchars($webhookUrl) ?></span>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="lsCopy()" style="margin-left:auto;flex-shrink:0;">
                <i class="fas fa-copy"></i> คัดลอก
            </button>
        </div>
        <div class="hint" style="margin-top:.5rem; font-size:.78rem; color:var(--text-muted);">
            หมายเหตุ: ตอนนี้เป็น URL ภายใน (localhost) — เมื่อเปิด Cloudflare Tunnel แล้ว ให้เปลี่ยนเป็นโดเมน HTTPS สาธารณะ
            แล้วต่อท้ายด้วย <code>/api/line_webhook.php</code>
        </div>
    </div>
</div>

<!-- ── การจับคู่ผู้ส่ง → พนักงาน ─────────────────────────────── -->
<div class="ls-card">
    <div class="ls-card-head"><i class="fas fa-people-arrows"></i> จับคู่ LINE → พนักงานสายส่ง</div>
    <div class="ls-card-body">
        <?php if (!$maps): ?>
            <div style="color:var(--text-muted); font-size:.85rem;">
                ยังไม่มีข้อมูล — รายชื่อจะปรากฏอัตโนมัติเมื่อมีคนส่งรูปเลขไมล์เข้ากลุ่มครั้งแรก แล้วค่อยเลือกว่าเป็นพนักงานคนไหน
            </div>
        <?php else: ?>
            <table class="ls-tbl">
                <thead><tr><th>ชื่อใน LINE</th><th>LINE userId</th><th>พนักงานสายส่ง</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($maps as $m): ?>
                    <tr>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                            <input type="hidden" name="action" value="save_map">
                            <input type="hidden" name="map_id" value="<?= (int)$m['id'] ?>">
                            <td><?= htmlspecialchars((string)($m['display_name'] ?? '—')) ?></td>
                            <td class="ls-cur"><?= htmlspecialchars(ls_mask((string)$m['line_user_id'])) ?></td>
                            <td>
                                <select name="delivery_staff_id" class="ls-fg" style="margin:0;">
                                    <option value="">— ยังไม่ระบุ —</option>
                                    <?php foreach ($staff as $s): ?>
                                        <option value="<?= (int)$s['id'] ?>" <?= (int)$m['delivery_staff_id'] === (int)$s['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($s['full_name'] . ($s['nickname'] ? ' (' . $s['nickname'] . ')' : '')) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-check"></i></button></td>
                        </form>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
</div>

<script>
const LS_CSRF = <?= json_encode($csrfToken) ?>;
const LS_TEST_URL = <?= json_encode(BASE_URL . 'api/line_test_connection.php') ?>;

function lsCopy() {
    const t = document.getElementById('lsWebhook').textContent.trim();
    navigator.clipboard.writeText(t).then(() => { alert('คัดลอก Webhook URL แล้ว'); });
}

document.getElementById('lsTestBtn')?.addEventListener('click', async () => {
    const out = document.getElementById('lsTestOut');
    out.style.color = 'var(--text-muted)';
    out.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังทดสอบ...';
    try {
        const res = await fetch(LS_TEST_URL, { method: 'POST', headers: { 'X-CSRF-Token': LS_CSRF } });
        const data = await res.json();
        if (data.success) {
            out.style.color = '#166534';
            out.innerHTML = '<i class="fas fa-circle-check"></i> เชื่อมต่อสำเร็จ — บอท: <b>' +
                (data.bot_name || '?') + '</b>' + (data.premium_id ? ' (' + data.premium_id + ')' : '');
        } else {
            out.style.color = '#b91c1c';
            out.innerHTML = '<i class="fas fa-circle-xmark"></i> ' + (data.error || 'เชื่อมต่อไม่สำเร็จ');
        }
    } catch (e) {
        out.style.color = '#b91c1c';
        out.innerHTML = '<i class="fas fa-circle-xmark"></i> เรียก API ไม่สำเร็จ';
    }
});
</script>
</body>
</html>
