<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/bulk_update_jobs.php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/functions.php';

// 1. ตรวจสอบการเข้าถึง
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Invalid request method.']);
    exit;
}
requireLogin();

// 2. ดึงข้อมูลผู้ใช้และ Manager
$currentUser = getCurrentUser();
$jobManager = $currentUser['managers']['job'];
$notificationManager = $currentUser['managers']['notification'];
$pdo = Database::getInstance()->getConnection();

// 3. รับข้อมูลจากฟอร์ม
$action = $_POST['action'] ?? '';
$value = $_POST['value'] ?? null; // value สามารถเป็นค่าว่างได้
$jobIdsStr = $_POST['job_ids'] ?? '';

// 4. ตรวจสอบข้อมูลเบื้องต้น
if (empty($action) || !isset($value) || empty($jobIdsStr)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ข้อมูลไม่ครบถ้วน']);
    exit;
}

$jobIds = array_filter(explode(',', $jobIdsStr), 'is_numeric');
if (empty($jobIds)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ไม่พบ ID ของงานที่ถูกต้อง']);
    exit;
}

$successCount = 0;
$errorCount = 0;

// เริ่ม Transaction เพื่อความปลอดภัยของข้อมูล
$pdo->beginTransaction();

try {
    // --- [เพิ่ม] ตรวจสอบว่ามีฟังก์ชันที่จำเป็นใน JobManager หรือไม่ ---
    if (!method_exists($jobManager, 'getJobById')) {
        throw new Exception('ฟังก์ชันที่จำเป็นใน JobManager ไม่พร้อมใช้งาน (getJobById)');
    }

    foreach ($jobIds as $jobId) {
        $jobId = (int)$jobId;
        if ($jobId <= 0) continue;

        // ดึงข้อมูลงานปัจจุบันเพื่อเอา ID คนขับ
        $job = $jobManager->getJobById($jobId);
        if (!$job) {
            $errorCount++;
            continue;
        }

        $isSuccess = false;
        // 5. แยกการทำงานตาม action ที่ส่งมา
        switch ($action) {
            case 'change_pickup_status':
                // [เพิ่ม] ตรวจสอบฟังก์ชันก่อนเรียกใช้
                if (!method_exists($jobManager, 'updateJobStatus')) {
                    throw new Exception('ฟังก์ชันที่จำเป็นใน JobManager ไม่พร้อมใช้งาน (updateJobStatus)');
                }
                $newStatus = $value;
                $isSuccess = $jobManager->updateJobStatus($jobId, $newStatus);
                if ($isSuccess && !empty($job['delivery_staff_id'])) {
                    // ส่งแจ้งเตือนหาคนขับที่รับผิดชอบงานนี้
                    $notifMessage = "สถานะงาน #{$jobId} เปลี่ยนเป็น '{$newStatus}' โดย {$currentUser['full_name']}";
                    $notifLink = "pages/pickup_jobs.php?view=" . $jobId;
                    $notificationManager->createNotification($job['delivery_staff_id'], $notifMessage, $notifLink, 'info');
                }
                break;

            case 'assign_driver':
                // [เพิ่ม] ตรวจสอบฟังก์ชันก่อนเรียกใช้
                if (!method_exists($jobManager, 'assignDriver')) {
                    throw new Exception('ฟังก์ชันที่จำเป็นใน JobManager ไม่พร้อมใช้งาน (assignDriver)');
                }
                $newDriverId = (int)$value;
                if ($newDriverId <= 0) {
                    $errorCount++;
                    continue 2; // ข้ามไปทำงาน loop ถัดไป
                }
                $isSuccess = $jobManager->assignDriver($jobId, $newDriverId);
                if ($isSuccess) {
                    // ส่งแจ้งเตือนหาคนขับคนใหม่
                    $notifMessage = "คุณได้รับมอบหมายงานใหม่: งานเข้ารับพัสดุ #" . $jobId;
                    $notifLink = "pages/pickup_jobs.php?view=" . $jobId;
                    $notificationManager->createNotification($newDriverId, $notifMessage, $notifLink, 'task_assigned');
                }
                break;
            
            default:
                // ถ้า action ไม่ตรงกับที่กำหนด ให้ข้ามไป
                continue 2;
        }

        if ($isSuccess) {
            $successCount++;
        } else {
            $errorCount++;
        }
    }

    // 6. ยืนยันการเปลี่ยนแปลงถ้าไม่มีข้อผิดพลาด
    if ($errorCount > 0) {
        throw new Exception("เกิดข้อผิดพลาดในการอัปเดต {$errorCount} รายการ");
    }
    
    $pdo->commit();
    echo json_encode(['success' => true, 'message' => "อัปเดตข้อมูลสำเร็จ {$successCount} รายการ"]);

} catch (Exception $e) {
    $pdo->rollBack(); // ย้อนกลับการเปลี่ยนแปลงทั้งหมดหากมีข้อผิดพลาด
    http_response_code(500);
    error_log("Bulk Update Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
exit();
