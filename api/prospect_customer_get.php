<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_customer_get.php
require_once __DIR__ . '/../includes/functions.php';
requireApiLogin();
header('Content-Type: application/json');

$id = $_GET['id'] ?? null;
if (!$id || !is_numeric($id)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid customer ID.']);
    exit;
}

try {
    $pdo = getPDO();
    // SQL to get customer and also calculate the effective_customer_type
    $sql = "
        SELECT 
            c.*, 
            t.name as team_name,
            (CASE
                WHEN c.customer_type = 'New' AND DATE(c.created_at, '+3 months') < DATE('now')
                THEN 'Old'
                ELSE c.customer_type
            END) AS effective_customer_type
        FROM prospect_customers c
        LEFT JOIN prospect_teams t ON c.team_id = t.id
        WHERE c.id = :id
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $id]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($customer) {
        echo json_encode(['success' => true, 'data' => $customer]);
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Customer not found.']);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
