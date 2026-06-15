<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/delete_location.php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php'; 

// ตรวจสอบว่ามีการ Login หรือไม่
requireLogin();

$response = ['success' => false, 'error' => 'An unknown error occurred.'];

try {
    // 1. ตรวจสอบ Method
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        throw new Exception('Invalid request method. Only POST is allowed.');
    }

    // 2. ดึง ID ที่ส่งมา
    $location_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    if ($location_id <= 0) {
        http_response_code(400);
        throw new Exception('Invalid Location ID.');
    }

    // --- (Optional) เพิ่มการตรวจสอบ: ห้ามลบที่อยู่หลัก ---
    $pdo = Database::getInstance()->getConnection();
    $stmt = $pdo->prepare("SELECT is_primary FROM customer_locations WHERE id = ?");
    $stmt->execute([$location_id]);
    $location = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($location && $location['is_primary']) {
        http_response_code(400); // Bad Request
        throw new Exception('ไม่สามารถลบที่อยู่หลักได้ กรุณาเปลี่ยนที่อยู่หลักก่อน');
    }
    // ----------------------------------------------------

    // 3. เรียกใช้ CustomerLocationManager เพื่อลบที่อยู่
    $currentUser = getCurrentUser();
    $locationManager = $currentUser['managers']['customer_location'];
    
    if (!$locationManager) {
        throw new Exception('Location manager not initialized');
    }

    $deleted = $locationManager->deleteLocation($location_id);

    if ($deleted) {
        $response['success'] = true;
        $response['message'] = 'ลบที่อยู่เรียบร้อยแล้ว';
        unset($response['error']);
    } else {
        throw new Exception('ไม่สามารถลบข้อมูลออกจากฐานข้อมูลได้');
    }

} catch (Throwable $e) {
    if (http_response_code() === 200) {
        http_response_code(500); // Internal Server Error
    }
    $response['error'] = $e->getMessage();
}

// 4. ส่งผลลัพธ์กลับเป็น JSON
echo json_encode($response);
?>