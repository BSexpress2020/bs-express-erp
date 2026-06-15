<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_contacts_by_team.php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

$response = ['success' => false, 'error' => 'Invalid request'];
$team_id = $_GET['team_id'] ?? null;

if (!$team_id) {
    $response['error'] = 'Team ID is required.';
    echo json_encode($response);
    exit;
}

try {
    $pdo = getPDO();
    if (!$pdo) {
        throw new Exception('Database connection failed.');
    }

    $sql = "SELECT DISTINCT contact_name 
            FROM prospect_customers 
            WHERE team_id = :team_id 
            AND contact_name IS NOT NULL 
            AND contact_name != '' 
            ORDER BY contact_name ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(['team_id' => $team_id]);
    $contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $response['success'] = true;
    $response['data'] = $contacts;
    unset($response['error']);

} catch (Exception $e) {
    $response['error'] = $e->getMessage();
    http_response_code(500);
}

echo json_encode($response);
