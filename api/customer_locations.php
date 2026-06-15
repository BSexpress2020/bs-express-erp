<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/customer_locations.php

header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';

try {
    if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        requireLogin();
        // รับ id จาก query string เท่านั้น ไม่ต้อง decode body
        $locationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if (empty($locationId)) {
            throw new Exception('Location ID is required for deletion.', 400);
        }
        $locationManager = new CustomerLocationManager();
        $deleted = $locationManager->deleteLocation($locationId);
        if (!$deleted) {
            throw new Exception('Failed to delete location.', 500);
        }
        echo json_encode([
            'success' => true,
            'message' => 'Location deleted successfully.'
        ]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method. Only POST is accepted.', 405);
    }
    
    requireLogin();
    
    $input = json_decode(file_get_contents('php://input'), true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON format received.', 400);
    }
    
    // Validation
    $customer_id = (int)($input['customer_id'] ?? 0);
    $address = sanitize($input['address'] ?? '');

    if (empty($customer_id) || empty($address)) {
        throw new Exception('Customer ID and Address are required.', 400);
    }
    
    $locationData = [
        'customer_id'             => $customer_id,
        'address'                 => $address,
        'location_name'           => sanitize($input['location_name'] ?? 'ที่อยู่หลัก'),
        'location_contact_name'   => sanitize($input['location_contact_name'] ?? ''),
        'location_phone'          => sanitize($input['location_phone'] ?? ''),
        'coordinates'             => sanitize($input['coordinates'] ?? ''),
        'location_link'           => sanitize($input['location_link'] ?? ''),
        'is_primary'              => (int)($input['is_primary'] ?? 1)
    ];

    $locationManager = new CustomerLocationManager();

    // --- NEW: รองรับ update ถ้ามี id ---
    $locationId = isset($input['id']) && $input['id'] !== '' ? (int)$input['id'] : null;
    $savedLocationId = $locationManager->saveLocation($locationData, $locationId);

    if (!$savedLocationId) {
        throw new Exception('Failed to save location data to the database.', 500);
    }

    echo json_encode([
        'success' => true,
        'message' => $locationId ? 'Location updated successfully.' : 'Location created successfully.',
        'id'      => $savedLocationId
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