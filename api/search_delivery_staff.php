<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';
// requireLogin();

header('Content-Type: application/json');

// The jQuery.Autocomplete plugin sends the query in a 'query' parameter
$term = sanitize($_GET['query'] ?? '');

if (strlen($term) < 2) {
    echo json_encode(['suggestions' => []]);
    exit;
}

try {
    $pdo = Database::getInstance()->getConnection();
    
    // Select fields needed for the form
    $stmt = $pdo->prepare(
        "SELECT id, full_name, nickname, license_plate, user_id 
         FROM delivery_staff 
         WHERE (full_name LIKE :term OR nickname LIKE :term) 
         AND user_id IS NOT NULL
         LIMIT 15"
    );
    
    $stmt->execute([':term' => "%{$term}%"]);
    $results = $stmt->fetchAll();

    $suggestions = [];
    foreach ($results as $row) {
        $suggestions[] = [
            'value' => $row['full_name'], // Display the full name
            'data'  => $row               // Pass all data to onSelect
        ];
    }

    echo json_encode(['suggestions' => $suggestions]);

} catch (Exception $e) {
    http_response_code(500);
    error_log("API Error search_delivery_staff: " . $e->getMessage());
    echo json_encode(['error' => 'An internal server error occurred.']);
}