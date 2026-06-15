<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/marketing_content_delete.php
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $id = $_POST['id'] ?? '';
    if (empty($id)) {
        throw new Exception('Missing ID parameter');
    }

    $pdo = Database::getInstance()->getConnection();

    // ลบไฟล์มีเดียก่อน (ถ้ามี)
    $stmt = $pdo->prepare("SELECT media_url FROM marketing_contents WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($row && !empty($row['media_url'])) {
        $filePath = __DIR__ . '/..' . $row['media_url'];
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
    }

    // ลบข้อมูลในฐานข้อมูล
    $stmt = $pdo->prepare("DELETE FROM marketing_contents WHERE id = ?");
    $stmt->execute([$id]);

    echo json_encode(['success' => true]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}