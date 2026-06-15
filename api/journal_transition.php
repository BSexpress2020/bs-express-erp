<?php
// api/journal_transition.php
// เปลี่ยนสถานะ workflow ของ journal_reconciliation (ส่งให้บัญชี / ดึงกลับ / ปิดยอด / เปิดแก้ / ส่งใหม่)
// ตรวจสิทธิ์ผ่าน state machine (includes/journal_workflow.php) + เขียน audit log
// api_guard.php จัดการ login + CSRF อัตโนมัติ
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/journal_workflow.php';
require_once __DIR__ . '/../includes/journal_posting.php'; // เส้น Post: ปิดยอด→โพสต์ G/L (jwApplyTransition เรียกผ่าน function_exists)
require_once __DIR__ . '/../includes/audit.php';

header('Content-Type: application/json; charset=utf-8');

$reconId = (int)($_POST['recon_id'] ?? 0);
$toStatus = trim((string)($_POST['to_status'] ?? ''));
$reason   = trim((string)($_POST['reason'] ?? ''));

if ($reconId <= 0 || $toStatus === '') {
    echo json_encode(['ok' => false, 'msg' => 'ข้อมูลไม่ครบ'], JSON_UNESCAPED_UNICODE);
    exit;
}
if (!isset(jwStatuses()[$toStatus])) {
    echo json_encode(['ok' => false, 'msg' => 'สถานะปลายทางไม่ถูกต้อง'], JSON_UNESCAPED_UNICODE);
    exit;
}

$user   = getCurrentUser();
$userId = (int)($user['id'] ?? 0);
$wfRole = jwCurrentRole();

try {
    $pdo = getPDO();
    $res = jwApplyTransition($pdo, $reconId, $toStatus, $userId, $wfRole, $reason);
    if (!$res['ok']) {
        echo json_encode(['ok' => false, 'msg' => $res['msg']], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // audit: ใคร เปลี่ยนสถานะอะไร
    $fromLabel = jwStatusMeta($res['from'])['label'];
    $toLabel   = jwStatusMeta($res['to'])['label'];
    $desc = "เปลี่ยนสถานะ {$res['record_no']}: {$fromLabel} → {$toLabel}"
          . ($reason !== '' ? " (เหตุผล: {$reason})" : '');
    logActivity('update', 'journal', $reconId, $desc);

    echo json_encode([
        'ok'         => true,
        'msg'        => $desc,
        'new_status' => $res['to'],
        'badge'      => jwStatusBadge($res['to']),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'msg' => 'ผิดพลาด: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
