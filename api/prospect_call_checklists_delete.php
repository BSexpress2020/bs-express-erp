<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_call_checklists_delete.php
require_once __DIR__ . '/../includes/functions.php';
requireApiLogin();
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Invalid request method.']);
    exit();
}
$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ไม่พบ ID']);
    exit();
}
try {
    $pdo = getPDO();
    $stmt = $pdo->prepare('DELETE FROM prospect_call_checklists WHERE id = ?');
    $stmt->execute([$id]);
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
