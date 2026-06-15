<?php
require_once __DIR__ . '/../includes/api_guard.php';
/**
 * api/save_pickup_job.php
 * API สำหรับสร้างและแก้ไขรายการเข้ารับพัสดุ (เวอร์ชันปรับปรุง)
 * - [แก้ไข] เปลี่ยนการแสดงผลใน Notification จาก "เลข ID ของงาน" เป็น "ชื่อจุดเข้ารับพัสดุ"
 * - [แก้ไข] เพิ่มชื่อสาขาในการแจ้งเตือนเปลี่ยนสถานะ
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$currentUser = getCurrentUser();

// --- ตรวจสอบความพร้อมใช้งานของ Manager ---
if (!isset($currentUser['managers']['job']) || !isset($currentUser['managers']['notification'])) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'เกิดข้อผิดพลาดในการตั้งค่าระบบ: ไม่พบ JobManager หรือ NotificationManager']);
    exit;
}
$jobManager = $currentUser['managers']['job'];
$notificationManager = $currentUser['managers']['notification'];

$response = ['success' => false, 'error' => 'An unknown error occurred.'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    $response['error'] = 'Invalid request method.';
    echo json_encode($response);
    exit;
}

try {
    // --- เตรียมข้อมูลจาก $_POST อย่างรัดกุม ---
    $data = [
        'id' => !empty($_POST['id']) ? (int)$_POST['id'] : null,
        'job_date' => sanitize($_POST['job_date'] ?? date('Y-m-d')),
        'control_number' => sanitize($_POST['control_number'] ?? ''),
        'customer_id' => (isset($_POST['customer_id']) && $_POST['customer_id'] > 0) ? (int)$_POST['customer_id'] : null,
        'pickup_location_id' => (isset($_POST['pickup_location_id']) && $_POST['pickup_location_id'] > 0) ? (int)$_POST['pickup_location_id'] : null,
        'delivery_staff_id' => (isset($_POST['delivery_staff_id']) && $_POST['delivery_staff_id'] > 0) ? (int)$_POST['delivery_staff_id'] : null,
        'sequence_point' => (isset($_POST['sequence_point']) && $_POST['sequence_point'] > 0) ? (int)$_POST['sequence_point'] : null,
        'customer_group' => sanitize($_POST['customer_group'] ?? ''),
        'branch_code' => sanitize($_POST['branch_code'] ?? ''),
        'branch_name' => sanitize($_POST['branch_name'] ?? ''),
        'contact_name' => sanitize($_POST['contact_name'] ?? ''),
        'phone' => sanitize($_POST['phone'] ?? ''),
        'address' => sanitize($_POST['address'] ?? ''),
        'location_link' => sanitize($_POST['location_link'] ?? ''),
        'coordinates' => sanitize($_POST['coordinates'] ?? ''),
        'driver_name' => sanitize($_POST['driver_name'] ?? ''),
        'driver_nickname' => sanitize($_POST['driver_nickname'] ?? ''),
        'pickup_status' => sanitize($_POST['pickup_status'] ?? 'รอเช็ครถเข้ารับ'),
        'payment_status' => sanitize($_POST['payment_status'] ?? 'Unchecked'),
        'printed_status' => sanitize($_POST['printed_status'] ?? 'รอสร้างใบคุม'),
        'control_sheet_status' => sanitize($_POST['control_sheet_status'] ?? 'N/A'),
        'added_orders_count' => (int)($_POST['added_orders_count'] ?? 0),
        'call_request_status' => sanitize($_POST['call_request_status'] ?? 'No'),
        'notes' => sanitize($_POST['notes'] ?? ''),
        'total_shipping_cost' => (isset($_POST['total_shipping_cost']) && $_POST['total_shipping_cost'] !== '') ? (float)$_POST['total_shipping_cost'] : null,
        'calling_staff_name' => sanitize($_POST['calling_staff_name'] ?? $currentUser['full_name']),
    ];

    $jobId = $data['id'];

    // --- Validation ---
    if (empty($data['customer_id'])) {
        throw new Exception('กรุณาเลือก "ลูกค้า" จากช่องค้นหาให้ถูกต้อง');
    }
    if (empty($data['pickup_location_id'])) {
        throw new Exception('กรุณาเลือก "จุดเข้ารับ"');
    }

    // --- ดึงข้อมูลเก่า (ถ้าเป็นการแก้ไข) ---
    $originalJob = null;
    if ($jobId) {
        $originalJob = $jobManager->getJobById($jobId);
        if (!$originalJob) {
            throw new Exception("ไม่พบรายการที่ต้องการแก้ไข (ID: {$jobId})");
        }
    }

    // --- บันทึกข้อมูล ---
    $savedId = $jobManager->saveJob($data, $jobId, $currentUser['id']);
    if (!$savedId) {
        throw new Exception($jobManager->getError() ?: 'เกิดข้อผิดพลาดในการบันทึกข้อมูล');
    }

    $finalJobId = $jobId ?: $savedId;

    // --- [สำคัญ] ดึงข้อมูลล่าสุดหลังบันทึก เพื่อให้ได้ข้อมูลที่ถูกต้องสำหรับแจ้งเตือน ---
    $updatedJobData = $jobManager->getJobById($finalJobId);
    if (!$updatedJobData) {
        // Fallback กรณีดึงข้อมูลไม่ได้ (ซึ่งไม่ควรจะเกิดขึ้น)
        $updatedJobData = $data;
        $updatedJobData['location_name'] = $originalJob['location_name'] ?? $data['branch_name'];
    }

    $response['success'] = true;
    $response['message'] = $jobId ? 'แก้ไขรายการสำเร็จ' : 'เพิ่มรายการเข้ารับสำเร็จ';
    unset($response['error']);

    // --- ส่วนของการแจ้งเตือน (Notification Logic) ---
    $notificationLink = "pages/pickup_jobs.php?view=" . $finalJobId;
    $newDriverId = $data['delivery_staff_id'];

    if (!$jobId) {
        // สร้างงานใหม่
        if ($newDriverId) {
            $driverMessage = "คุณได้รับมอบหมายงานใหม่: #" . $finalJobId . " ของ " . $updatedJobData['branch_name'];
            $notificationManager->createNotification($newDriverId, $driverMessage, $notificationLink, 'task_assigned');
        }
        $adminMessage = "มีการเพิ่มงานเข้ารับใหม่: " . $updatedJobData['branch_name'] . " โดย " . $currentUser['full_name'];
        notifyAdmins($notificationManager, $adminMessage, $notificationLink, 'info', $currentUser['id']);
    } else {
        // แก้ไขงาน
        $oldDriverId = !empty($originalJob['delivery_staff_id']) ? (int)$originalJob['delivery_staff_id'] : null;
        if ($newDriverId && $newDriverId !== $oldDriverId) {
            $driverMessage = "คุณได้รับมอบหมายงานใหม่: #" . $finalJobId . " ของ " . $originalJob['branch_name'];
            $notificationManager->createNotification($newDriverId, $driverMessage, $notificationLink, 'task_assigned');
        }
        
        // ***** START: MODIFIED LINE *****
        if (isset($data['pickup_status']) && $data['pickup_status'] !== $originalJob['pickup_status'] && $newDriverId) {
            $statusMessage = "สถานะงาน #{$finalJobId} ของ " . $originalJob['branch_name'] . " เปลี่ยนเป็น '{$data['pickup_status']}' โดย {$currentUser['full_name']}";
            $notificationManager->createNotification($newDriverId, $statusMessage, $notificationLink, 'info');
        }
        // ***** END: MODIFIED LINE *****

        $changes = getJobChanges($originalJob, $data);
        if (!empty($changes)) {
            $changeDetails = implode(', ', $changes);
            
            // [แก้ไข] เปลี่ยนรูปแบบข้อความแจ้งเตือน
            $locationNameToDisplay = $updatedJobData['location_name'] ?: $updatedJobData['branch_name']; // ใช้ชื่อจุดเข้ารับ, ถ้าไม่มีให้ใช้ชื่อสาขาแทน
            $adminMessage = "{$currentUser['full_name']} ได้แก้ไขงานที่ ({$locationNameToDisplay}): {$changeDetails}";
            
            notifyAdmins($notificationManager, $adminMessage, $notificationLink, 'warning', $currentUser['id']);
        }
    }

} catch (Exception $e) {
    http_response_code(400);
    $response['error'] = $e->getMessage();
    $_SESSION['form_values_pickup_job'] = $_POST;
    $_SESSION['form_error_pickup_job'] = $e->getMessage();
}

echo json_encode($response);
exit;

function notifyAdmins($notificationManager, $message, $link, $type, $excludeUserId) {
    if (!function_exists('getAdminUserIds')) return;
    $adminIds = getAdminUserIds();
    foreach ($adminIds as $adminId) {
        if ($adminId !== $excludeUserId) {
            $notificationManager->createNotification($adminId, $message, $link, $type);
        }
    }
}

function getJobChanges($originalJob, $newData) {
    $fieldsToTrack = [
        'job_date' => 'วันที่', 'driver_name' => 'คนขับ', 'pickup_status' => 'สถานะเข้ารับ',
        'printed_status' => 'สถานะพิมพ์', 'control_number' => 'เลขที่ใบคุม', 'total_shipping_cost' => 'ยอดค่าขนส่ง', 'notes' => 'หมายเหตุ'
    ];
    $changes = [];
    foreach ($fieldsToTrack as $field => $label) {
        $oldValue = trim((string)($originalJob[$field] ?? ''));
        $newValue = trim((string)($newData[$field] ?? ''));
        if ($oldValue !== $newValue) {
            $changes[] = "{$label} ('" . (empty($oldValue) ? '-' : $oldValue) . "' -> '" . (empty($newValue) ? '-' : $newValue) . "')";
        }
    }
    return $changes;
}
