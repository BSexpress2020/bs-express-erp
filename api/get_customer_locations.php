<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

header('Content-Type: application/json');

try {
    $pdo = Database::getInstance()->getConnection();
    
    // --- Filter Logic ---
    $groupFilter = sanitize($_GET['group'] ?? 'all');
    
    // We select from customer_locations and JOIN customers to get group info
    $sql = "
        SELECT 
            loc.id,
            loc.location_name,
            loc.address,
            loc.location_link,
            loc.coordinates,
            loc.location_contact_name,
            loc.location_phone,
            c.id as customer_id,
            c.branch_name,
            c.customer_group
        FROM customer_locations AS loc
        JOIN customers AS c ON loc.customer_id = c.id
        WHERE loc.coordinates IS NOT NULL AND loc.coordinates != '' AND loc.coordinates LIKE '%,%'
    ";

    $params = [];
    if ($groupFilter !== 'all') {
        $sql .= " AND c.customer_group = :customer_group";
        $params[':customer_group'] = $groupFilter;
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    $locations = [];
    while ($row = $stmt->fetch()) {
        $coords = explode(',', $row['coordinates']);
        
        if (count($coords) === 2 && is_numeric(trim($coords[0])) && is_numeric(trim($coords[1]))) {
            $locations[] = [
                'id' => $row['id'], // Location ID
                'customer_id' => $row['customer_id'],
                'location_name' => $row['location_name'], // Specific location name
                'branch_name' => $row['branch_name'],     // Main customer name
                'address' => $row['address'],
                'contact_name' => $row['location_contact_name'],
                'phone' => $row['location_phone'],
                'group' => $row['customer_group'],
                'link' => $row['location_link'],
                'lat' => (float) trim($coords[0]),
                'lng' => (float) trim($coords[1])
            ];
        }
    }

    echo json_encode($locations);

} catch (Exception $e) {
    http_response_code(500);
    error_log("API Error get_customer_locations: " . $e->getMessage());
    echo json_encode(['error' => 'An internal server error occurred.']);
}