<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_customer.php
require_once __DIR__ . '/../includes/functions.php';
requireLogin();
header('Content-Type: application/json');

$id = (int)($_GET['id'] ?? 0);
if ($id === 0) {
    http_response_code(400); exit(json_encode(['error' => 'Invalid ID']));
}

try {
    $customerManager = new CustomerManager();
    $customer = $customerManager->getCustomerById($id); // เมธอดนี้ต้องถูกแก้ไขให้ดึง locations มาด้วย

    if ($customer) {
        // แปลง <br> กลับเป็น newline สำหรับ textarea ในฟอร์มแก้ไข
        $customer['details'] = preg_replace('/<br\s*?\/??>/i', '', $customer['details'] ?? '');
        foreach ($customer['locations'] as &$location) {
            $location['address'] = preg_replace('/<br\s*?\/??>/i', '', $location['address'] ?? '');
        }
        echo json_encode($customer);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Customer not found']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}