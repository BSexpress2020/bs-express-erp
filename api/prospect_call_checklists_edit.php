<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_call_checklists_edit.php
require_once __DIR__ . '/../includes/functions.php';
requireApiLogin();
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Invalid request method.']);
    exit();
}
$id = (int)($_POST['id'] ?? 0);
$category = trim($_POST['category'] ?? '');
$topic = trim($_POST['topic'] ?? '');
$description = trim($_POST['description'] ?? '');
if ($id <= 0 || $category === '' || $topic === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'ข้อมูลไม่ครบถ้วน']);
    exit();
}
try {
    $pdo = getPDO();
    $stmt = $pdo->prepare('UPDATE prospect_call_checklists SET category=?, topic=?, description=? WHERE id=?');
    $stmt->execute([$category, $topic, $description, $id]);
    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
