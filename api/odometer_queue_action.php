<?php
// api/odometer_queue_action.php
// บัญชีกดยืนยัน/ปฏิเสธ รายการเลขไมล์ในคิว (จากหน้า ค่าน้ำมัน(ไมล์))
//   action=confirm : เก็บค่าที่บัญชีตรวจแล้ว (พนักงาน/ต้น-ปลาย/เลขไมล์) → status=confirmed
//                    + จำการจับคู่ LINE userId → พนักงาน ไว้ให้ครั้งหน้าจับอัตโนมัติ
//   action=reject  : status=rejected (ไม่ใช่มิเตอร์/รูปเสีย)
require_once __DIR__ . '/../includes/api_guard.php';   // login + CSRF
require_once __DIR__ . '/../includes/fuel_rate.php';   // getCurrentFuelRate (ล็อกเรท ณ ตอนยืนยัน)
header('Content-Type: application/json; charset=utf-8');

$role = getCurrentUserRole();
if (!in_array($role, ['admin', 'accounting'], true)) {
    echo json_encode(['success' => false, 'error' => 'เฉพาะบัญชีเท่านั้น'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo    = getPDO();
$id     = (int)($_POST['id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$uid    = $_SESSION['user_id'] ?? null;

// reopen: ดึงทั้งกลุ่ม (คนรถ+วัน) กลับไปสถานะ pending เพื่อแก้ไข (ไม่ใช้ id เดี่ยว)
if ($action === 'reopen') {
    $staffId = ($_POST['delivery_staff_id'] ?? '') !== '' ? (int)$_POST['delivery_staff_id'] : null;
    $workDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['work_date'] ?? '') ? $_POST['work_date'] : '';
    if ($staffId === null || $workDate === '') {
        echo json_encode(['success' => false, 'error' => 'ข้อมูลไม่ครบ'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        // คืนค่าที่แก้ไว้ (confirmed_reading) กลับเข้าช่อง reading + เคลียร์สถานะยืนยัน
        $n = $pdo->prepare(
            "UPDATE odometer_queue
                SET status='pending',
                    reading = COALESCE(confirmed_reading, reading),
                    confirmed_reading=NULL, rate_at_confirm=NULL, confirmed_by=NULL, confirmed_at=NULL
              WHERE status='confirmed' AND delivery_staff_id=? AND work_date=?"
        );
        $n->execute([$staffId, $workDate]);
        echo json_encode(['success' => true, 'reopened' => $n->rowCount()], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => 'ดึงกลับไม่สำเร็จ: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($id <= 0) { echo json_encode(['success' => false, 'error' => 'id ไม่ถูกต้อง']); exit; }

$row = $pdo->prepare('SELECT * FROM odometer_queue WHERE id = ?');
$row->execute([$id]);
$item = $row->fetch(PDO::FETCH_ASSOC);
if (!$item) { echo json_encode(['success' => false, 'error' => 'ไม่พบรายการ']); exit; }

try {
    if ($action === 'reject') {
        $pdo->prepare("UPDATE odometer_queue SET status='rejected', confirmed_by=?, confirmed_at=CURRENT_TIMESTAMP WHERE id=?")
            ->execute([$uid, $id]);
        echo json_encode(['success' => true]);
        exit;
    }

    if ($action === 'confirm') {
        $staffId = ($_POST['delivery_staff_id'] ?? '') !== '' ? (int)$_POST['delivery_staff_id'] : null;
        $kind    = in_array($_POST['reading_kind'] ?? '', ['start', 'end'], true) ? $_POST['reading_kind'] : null;
        $reading = ($_POST['reading'] ?? '') !== '' ? (int)preg_replace('/[^\d]/', '', (string)$_POST['reading']) : null;

        if ($staffId === null) { echo json_encode(['success' => false, 'error' => 'กรุณาเลือกพนักงาน']); exit; }
        if ($kind === null)    { echo json_encode(['success' => false, 'error' => 'กรุณาเลือกต้นทาง/ปลายทาง']); exit; }
        if ($reading === null) { echo json_encode(['success' => false, 'error' => 'กรุณากรอกเลขไมล์']); exit; }

        // ล็อกเรท ณ ตอนยืนยัน — ใช้เรทเฉพาะคันถ้ามี ไม่งั้นเรทรวม (ตามวันที่ของรายการ)
        $rateAtConfirm = getEffectiveFuelRate($pdo, $staffId, $item['work_date'] ?? null);

        $pdo->prepare(
            "UPDATE odometer_queue
                SET status='confirmed', delivery_staff_id=?, reading_kind=?, confirmed_reading=?,
                    rate_at_confirm=?, confirmed_by=?, confirmed_at=CURRENT_TIMESTAMP
              WHERE id=?"
        )->execute([$staffId, $kind, $reading, $rateAtConfirm, $uid, $id]);

        // จำการจับคู่ LINE userId → พนักงาน ไว้ให้ครั้งหน้าจับอัตโนมัติ
        if (!empty($item['line_user_id'])) {
            $pdo->prepare(
                "INSERT INTO line_staff_map (line_user_id, delivery_staff_id, display_name, updated_at)
                 VALUES (?,?,?,CURRENT_TIMESTAMP)
                 ON CONFLICT(line_user_id) DO UPDATE SET
                    delivery_staff_id = excluded.delivery_staff_id,
                    updated_at = CURRENT_TIMESTAMP"
            )->execute([$item['line_user_id'], $staffId, $item['line_display_name'] ?? null]);
        }

        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'action ไม่ถูกต้อง']);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => 'บันทึกไม่สำเร็จ: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
