<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin();
header('Content-Type: application/json');

$term = sanitize($_GET['query'] ?? '');
if (strlen($term) < 2) {
    echo json_encode(['suggestions' => []]);
    exit;
}

try {
    $pdo = Database::getInstance()->getConnection();
    
    // Step 1: Find matching customers with primary location
    $stmt = $pdo->prepare(
        "SELECT c.id, c.branch_name, c.branch_code, c.customer_group, c.contact_name, c.phone, c.caretaker, c.tax_id,
                cl.address AS primary_address, cl.location_contact_name AS primary_contact, 
                cl.location_phone AS primary_phone, cl.coordinates AS primary_coords, cl.location_link AS primary_link,
                cl.subdistrict AS primary_subdistrict, cl.district AS primary_district,
                cl.province AS primary_province, cl.postal_code AS primary_postal_code
         FROM customers c
         LEFT JOIN customer_locations cl ON c.id = cl.customer_id AND cl.is_primary = 1
         WHERE c.branch_name LIKE :term OR c.branch_code LIKE :term
         LIMIT 10"
    );
    $stmt->execute([':term' => "%{$term}%"]);
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Step 2: For each customer, get their locations
    $locationStmt = $pdo->prepare("SELECT * FROM customer_locations WHERE customer_id = ?");
    
    $suggestions = [];
    foreach ($customers as $customer) {
        $locationStmt->execute([$customer['id']]);
        $locations = $locationStmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Add locations array to the customer data
        $customer['locations'] = $locations;

        $suggestions[] = [
            'value' => $customer['branch_name'], // Main display text
            'data'  => $customer // All data including the locations array
        ];
    }

    echo json_encode(['suggestions' => $suggestions]);

} catch (Exception $e) {
    http_response_code(500);
    error_log("API Error search_customers: " . $e->getMessage());
    echo json_encode(['error' => 'An internal server error occurred.']);
}