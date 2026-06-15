<?php
require_once __DIR__ . '/../includes/api_guard.php';
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$response = ['success' => false, 'error' => 'An unknown error occurred.'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    $response['error'] = 'Invalid request method.';
    echo json_encode($response);
    exit;
}

try {
    $jobManager = getCurrentUser()['managers']['job'];
    $currentUser = getCurrentUser();
    
    $jobId = !empty($_POST['id']) ? (int)$_POST['id'] : null;
    if (!$jobId) {
        throw new Exception('Job ID is required.');
    }

    // Fetch full job details to get context for the log
    $jobDetails = $jobManager->getJobById($jobId);
    if (!$jobDetails) {
        throw new Exception('Job not found.');
    }

    $logData = [
        'job_id' => $jobId,
        'job_date' => $jobDetails['job_date'], // Add job_date to the log
        'product_type' => sanitize($_POST['product_type'] ?? ''),
        'quantity' => (int)($_POST['quantity'] ?? 0),
        'shipping_cost' => (float)($_POST['shipping_cost'] ?? 0),
        'driver_contact_phone' => sanitize($_POST['driver_contact_phone'] ?? ''),
        'driver_name' => $jobDetails['driver_name'] ?? null,
        'calling_staff_name' => $currentUser['full_name'], // The person printing is the caller
        'notes' => $jobDetails['notes'] ?? null,
        'address' => $jobDetails['address'] ?? null,
        'contact_name' => $jobDetails['contact_name'] ?? null,
        'phone' => $jobDetails['phone'] ?? null,
    ];

    if ($jobManager->savePrintLog($logData)) {
        $response['success'] = true;
        $response['message'] = 'Print log saved successfully.';
        unset($response['error']);
    } else {
        throw new Exception($jobManager->getError() ?: 'Failed to save print log.');
    }

} catch (Exception $e) {
    http_response_code(400);
    $response['error'] = $e->getMessage();
}

echo json_encode($response);
exit;
