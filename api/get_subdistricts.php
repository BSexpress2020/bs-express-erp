<?php
require_once __DIR__ . '/../includes/api_guard.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';

$district_name = isset($_GET['district']) ? $_GET['district'] : '';

if (empty($district_name)) {
    echo json_encode(['success' => false, 'error' => 'Invalid district']);
    exit;
}

try {
    $pdo = Database::getInstance()->getConnection();
    $stmt = $pdo->prepare("SELECT DISTINCT s.name, s.postal_code FROM subdistricts s JOIN districts d ON s.district_id = d.id WHERE d.name = ? ORDER BY s.name");
    $stmt->execute([$district_name]);
    $subdistricts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format data for dropdown
    $formatted_subdistricts = array_map(function($subdistrict) {
        return ['name' => $subdistrict['name'], 'postal_code' => $subdistrict['postal_code']];
    }, $subdistricts);
    echo json_encode(['success' => true, 'data' => $formatted_subdistricts]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>