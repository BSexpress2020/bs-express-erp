<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

header('Content-Type: application/json');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Staff ID is required.']);
    exit;
}

try {
    $staffId = (int)$_GET['id'];
    $staffManager = new DeliveryStaffManager();
    $staff = $staffManager->getStaffById($staffId);

    if ($staff) {
        echo json_encode($staff);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Staff not found.']);
    }
} catch (Exception $e) {
    http_response_code(500);
    error_log("API Error get_delivery_staff: " . $e->getMessage());
    echo json_encode(['error' => 'An internal server error occurred.']);
}