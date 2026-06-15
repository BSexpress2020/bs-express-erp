<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_pickup_job_details.php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$id = (int)($_GET['id'] ?? 0);
if ($id === 0) {
    http_response_code(400); exit(json_encode(['error' => 'Invalid Job ID']));
}

try {
    // 1. ดึงข้อมูล Job หลัก
    $jobManager = new PickupJobManager(); // สมมติว่ามี Class นี้
    $job = $jobManager->getJobById($id); // คุณต้องสร้าง Method นี้

    if (!$job) {
        http_response_code(404);
        throw new Exception('Job not found');
    }

    // 2. ดึงข้อมูลลูกค้าเต็มรูปแบบที่เกี่ยวข้องกับ Job นี้
    if (!empty($job['customer_id'])) {
        $customerManager = new CustomerManager();
        $job['customer'] = $customerManager->getCustomerById($job['customer_id']);
    } else {
        $job['customer'] = null;
    }
    
    // 3. ส่งข้อมูลทั้งหมดกลับไป
    echo json_encode($job);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}