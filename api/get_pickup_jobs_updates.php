<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_pickup_jobs_updates.php
header('Content-Type: application/json');
header('Cache-Control: no-cache');

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/classes/PickupJobManager.php';

try {
    $jobManager = new PickupJobManager();
    $currentUser = getCurrentUser();

    // รับ Filters และ Timestamp
    $filters = [
        'start_date' => $_GET['start_date'] ?? null,
        'end_date' => $_GET['end_date'] ?? null,
        'search' => sanitize($_GET['search'] ?? ''),
        'pickup_status' => sanitize($_GET['pickup_status'] ?? 'all'),
        'printed_status' => sanitize($_GET['printed_status'] ?? 'all'),
        'control_sheet_status' => sanitize($_GET['control_sheet_status'] ?? 'all'),
        'call_request_status' => sanitize($_GET['call_request_status'] ?? 'all'),
    ];
    $last_update_timestamp = $_GET['since'] ?? '1970-01-01 00:00:00';
    $sanitized_timestamp = date('Y-m-d H:i:s', strtotime($last_update_timestamp));

    // ดึงข้อมูลอัปเดต
    $updates = $jobManager->getJobUpdatesSince($sanitized_timestamp, $filters);
    $summary = $jobManager->getJobSummary($filters);

    $response = [
        'success' => true,
        'updated_jobs' => $updates,
        'summary' => $summary,
        'new_timestamp' => (new DateTime('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d H:i:s')
    ];
    echo json_encode($response);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'An internal server error occurred.', 'details' => $e->getMessage()]);
}
