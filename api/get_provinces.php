<?php
require_once __DIR__ . '/../includes/api_guard.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';

try {
    $pdo = Database::getInstance()->getConnection();
    $stmt = $pdo->query("SELECT id, name FROM provinces ORDER BY name");
    $provinces = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'data' => $provinces]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>