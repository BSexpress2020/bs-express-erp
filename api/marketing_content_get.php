<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/marketing_content_get.php
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

try {
    if (!isset($_GET['id'])) {
        throw new Exception('Missing ID parameter');
    }

    $id = (int)$_GET['id'];
    $pdo = Database::getInstance()->getConnection();

    $stmt = $pdo->prepare("SELECT * FROM marketing_contents WHERE id = ?");
    $stmt->execute([$id]);
    $data = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($data) {
        echo json_encode(['success' => true, 'data' => $data]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Content not found']);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}