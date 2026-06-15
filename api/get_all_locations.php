<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_all_locations.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

try {
    $locationManager = new CustomerLocationManager();
    
    // รับพารามิเตอร์
    $filters = [
        'search' => sanitize($_GET['search'] ?? ''),
        'province' => sanitize($_GET['province'] ?? ''),
        'customer_id' => !empty($_GET['customer_id']) ? (int)$_GET['customer_id'] : null,
        'sort_by' => sanitize($_GET['sort_by'] ?? 'cl.id'),
        'sort_order' => sanitize($_GET['sort_order'] ?? 'DESC')
    ];
    
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = (int)($_GET['limit'] ?? 20);
    
    $result = $locationManager->getAllLocations($filters, $page, $limit);
    
    echo json_encode([
        'success' => true,
        'data' => $result
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>