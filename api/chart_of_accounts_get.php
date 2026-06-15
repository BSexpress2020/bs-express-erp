<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

if (!isset($_GET['id'])) {
    echo json_encode(['success' => false, 'error' => 'ID is required']);
    exit;
}

$id = intval($_GET['id']);

try {
    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT * FROM chart_of_accounts WHERE id = ?');
    $stmt->execute([$id]);
    $account = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($account) {
        echo json_encode(['success' => true, 'data' => $account]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Account not found']);
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
?>