<?php
require_once __DIR__ . '/../includes/api_guard.php';
// Set header to return JSON
header('Content-Type: application/json');

// Include necessary files. Adjust the path if needed.
require_once __DIR__ . '/../includes/functions.php'; 

try {
    // Get database connection
    $pdo = Database::getInstance()->getConnection();

    // The prefix we are looking for
    $prefix = 'RC';
    $group = 'RC งานเข้ารับ';

    // SQL to find the highest branch_code with the 'RC' prefix for the specific group
    $stmt = $pdo->prepare(
        "SELECT MAX(branch_code) AS max_code 
         FROM customers 
         WHERE customer_group = :group AND branch_code LIKE :prefix"
    );
    $stmt->execute([':group' => $group, ':prefix' => $prefix . '%']);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    $next_code = '';
    
    if ($result && !empty($result['max_code'])) {
        // Found a previous code, e.g., "RC0015"
        // Extract the numeric part by removing the prefix
        $number_part = (int)str_replace($prefix, '', $result['max_code']);
        // Increment the number
        $next_number = $number_part + 1;
        // Format it back to a 4-digit string with leading zeros
        $next_code = $prefix . str_pad($next_number, 4, '0', STR_PAD_LEFT);
    } else {
        // No previous code found, this is the first one.
        $next_code = $prefix . '0001';
    }

    // Return the next code as JSON
    echo json_encode(['success' => true, 'next_code' => $next_code]);

} catch (Exception $e) {
    // Return error as JSON
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}