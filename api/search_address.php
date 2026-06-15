<?php
require_once __DIR__ . '/../includes/api_guard.php';
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';

$query = isset($_GET['q']) ? trim($_GET['q']) : '';

if (empty($query)) {
    echo json_encode(['success' => true, 'data' => []]);
    exit;
}

try {
    $pdo = Database::getInstance()->getConnection();
    
    // Search subdistrict, district, province, or postal code
    $sql = "
        SELECT s.name AS subdistrict, d.name AS district, p.name AS province, s.postal_code
        FROM subdistricts s
        JOIN districts d ON s.district_id = d.id
        JOIN provinces p ON d.province_id = p.id
        WHERE s.name LIKE :q 
           OR d.name LIKE :q 
           OR p.name LIKE :q 
           OR s.postal_code LIKE :q
        LIMIT 25
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':q' => "%{$query}%"]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode(['success' => true, 'data' => $results]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
