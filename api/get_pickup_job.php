<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_pickup_job.php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$id = (int)($_GET['id'] ?? 0);
// ... (error handling)

try {
    $jobManager = new PickupJobManager();
    $job = $jobManager->getJobById($id); // <-- ตรวจสอบว่าเรียกใช้ Method นี้

    if ($job) {
        echo json_encode($job);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Job not found']);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}