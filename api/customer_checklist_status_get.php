<?php
require_once __DIR__ . '/../includes/api_guard.php';
// File: /api/customer_checklist_status_get.php

header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db.php'; // ** ตรวจสอบ path นี้ให้ถูกต้อง **

$response = [
    'success' => false,
    'data' => [],
    'error' => 'Invalid request. Customer ID is required.'
];

if (isset($_GET['customer_id'])) {
    try {
        $customer_id = (int)$_GET['customer_id'];
        if ($customer_id <= 0) {
            throw new Exception('Invalid Customer ID format.');
        }

        $pdo = getPDO();
        $stmt = $pdo->prepare(
            "SELECT checklist_id FROM customer_checklist_status 
             WHERE customer_id = :customer_id AND is_checked = 1"
        );
        $stmt->execute(['customer_id' => $customer_id]);
        
        $checked_items = $stmt->fetchAll(PDO::FETCH_ASSOC); 
        
        $response['success'] = true;
        $response['data'] = $checked_items;
        unset($response['error']);

    } catch (Exception $e) {
        http_response_code(500);
        $response['error'] = 'Database Error: ' . $e->getMessage();
    }
} else {
    http_response_code(400);
}

echo json_encode($response);