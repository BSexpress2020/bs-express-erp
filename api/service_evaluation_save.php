<?php
// api/service_evaluation_save.php
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
$response = ['success' => false, 'error' => 'Invalid request.'];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method.');
    }

    requireLogin();
    $currentUser = getCurrentUser();
    if (!$currentUser || !isset($currentUser['id'])) {
        throw new Exception('Authentication failed.');
    }

    $pdo = getPDO();

    $data = [
        ':prospect_id' => $_POST['prospect_id'] ?? null,
        ':evaluated_by_staff_id' => $currentUser['id'],
        ':score_billing' => $_POST['score_billing'] ?? null,
        ':score_tracking' => $_POST['score_tracking'] ?? null,
        ':score_shipping_cost' => $_POST['score_shipping_cost'] ?? null,
        ':score_routing' => $_POST['score_routing'] ?? null,
        ':score_pickup' => $_POST['score_pickup'] ?? null,
        ':score_claims' => $_POST['score_claims'] ?? null,
        ':score_delivery_issue' => $_POST['score_delivery_issue'] ?? null,
        ':customer_suggestion' => trim($_POST['customer_suggestion'] ?? ''),
        ':staff_customer_issues' => trim($_POST['staff_customer_issues'] ?? ''),
        ':staff_business_opportunities' => trim($_POST['staff_business_opportunities'] ?? ''),
        ':staff_internal_notes' => trim($_POST['staff_internal_notes'] ?? '')
    ];

    if (empty($data[':prospect_id'])) {
        throw new Exception("Prospect ID is required.");
    }

    // Always INSERT a new record to keep a history of evaluations.
    $sql = "INSERT INTO service_evaluations (
                prospect_id, evaluated_by_staff_id, score_billing, score_tracking, 
                score_shipping_cost, score_routing, score_pickup, score_claims, 
                score_delivery_issue, customer_suggestion, staff_customer_issues, 
                staff_business_opportunities, staff_internal_notes, evaluation_date
            ) VALUES (
                :prospect_id, :evaluated_by_staff_id, :score_billing, :score_tracking, 
                :score_shipping_cost, :score_routing, :score_pickup, :score_claims, 
                :score_delivery_issue, :customer_suggestion, :staff_customer_issues, 
                :staff_business_opportunities, :staff_internal_notes, CURRENT_TIMESTAMP
            )";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($data);

    $response = ['success' => true, 'message' => 'บันทึกการประเมินสำเร็จ'];

} catch (Exception $e) {
    http_response_code(500);
    $response['error'] = $e->getMessage();
}

echo json_encode($response);

