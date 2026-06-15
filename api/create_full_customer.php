<?php
require_once __DIR__ . '/../includes/api_guard.php';
/**
 * API Endpoint: api/create_full_customer.php
 *
 * รับผิดชอบการสร้างข้อมูลลูกค้าใหม่พร้อมที่อยู่แรกในครั้งเดียว
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/functions.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method.', 405);
    }
    
    requireLogin();
    $currentUser = getCurrentUser();
    
    $input = json_decode(file_get_contents('php://input'), true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON format.', 400);
    }
    
    // Extract customer and location data from the input
    $customerData = $input['customer'] ?? [];
    $locationData = $input['location'] ?? [];

    // Basic validation
    if (empty($customerData['branch_name']) || empty($locationData['address'])) {
        throw new Exception('ชื่อลูกค้าและที่อยู่เป็นข้อมูลที่จำเป็น', 400);
    }
    
    $customerManager = new CustomerManager();
    
    $newCustomerId = $customerManager->createCustomerWithFirstLocation($customerData, $locationData, $currentUser['id']);
    
    if (!$newCustomerId) {
        throw new Exception($customerManager->getError() ?: 'เกิดข้อผิดพลาด ไม่สามารถสร้างลูกค้าใหม่ได้', 500);
    }
    
    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => 'Customer and first location created successfully.',
        'id'      => $newCustomerId
    ]);

} catch (Exception $e) {
    $statusCode = ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 400;
    http_response_code($statusCode);
    
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ]);
}

exit;
