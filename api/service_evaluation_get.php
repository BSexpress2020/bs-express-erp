<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/service_evaluation_get.php
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
$response = ['success' => false, 'error' => 'Invalid request.'];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' || !isset($_GET['prospect_id'])) {
        throw new Exception('Invalid request or Prospect ID is missing.');
    }

    requireLogin();
    $pdo = getPDO();

    $prospect_id = $_GET['prospect_id'];

    // [FIXED] Changed to select u.username as firstname since 'firstname' column does not exist.
    $sql = "SELECT se.*, u.username as firstname, '' as lastname 
            FROM service_evaluations se
            LEFT JOIN users u ON se.evaluated_by_staff_id = u.id
            WHERE se.prospect_id = ?
            ORDER BY se.evaluation_date DESC
            LIMIT 1";
            
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$prospect_id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($data) {
        $response = ['success' => true, 'data' => $data];
    } else {
        $response = ['success' => false, 'error' => 'No evaluation found for this customer.'];
    }

} catch (Exception $e) {
    http_response_code(400);
    $response['error'] = $e->getMessage();
}

echo json_encode($response);

