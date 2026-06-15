<?php
require_once __DIR__ . '/../includes/api_guard.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';

$province_name = isset($_GET['province']) ? $_GET['province'] : '';

if (empty($province_name)) {
    echo json_encode(['success' => false, 'error' => 'Invalid province']);
    exit;
}

try {
    $pdo = Database::getInstance()->getConnection();
    $stmt = $pdo->prepare("SELECT DISTINCT d.name FROM districts d JOIN provinces p ON d.province_id = p.id WHERE p.name = ? ORDER BY d.name");
    $stmt->execute([$province_name]);
    $districts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format data for dropdown
    $formatted_districts = array_map(function($district) {
        return ['name' => $district['name']];
    }, $districts);
    echo json_encode(['success' => true, 'data' => $formatted_districts]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>