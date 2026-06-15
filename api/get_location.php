<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_location.php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php'; 

// ตรวจสอบว่ามีการ Login หรือไม่
requireLogin();

$response = ['success' => false, 'error' => 'An unknown error occurred.'];

try {
    // 1. ตรวจสอบ Method
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        throw new Exception('Invalid request method. Only GET is allowed.');
    }

    // 2. ดึง ID ที่ส่งมา
    $location_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    if ($location_id <= 0) {
        http_response_code(400);
        throw new Exception('Invalid Location ID.');
    }

    // 3. ดึงข้อมูลจากฐานข้อมูล
    $pdo = Database::getInstance()->getConnection();
    $stmt = $pdo->prepare("
        SELECT cl.*, c.branch_name as customer_name, c.branch_code, c.customer_group 
        FROM customer_locations cl 
        LEFT JOIN customers c ON cl.customer_id = c.id 
        WHERE cl.id = ?
    ");
    $stmt->execute([$location_id]);
    $location = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($location) {
        $response['success'] = true;
        // ส่งข้อมูลกลับไปใน key 'data' (ตรงกับที่ JavaScript คาดหวัง)
        $response['data'] = $location; 
        unset($response['error']);
    } else {
        http_response_code(404); // Not Found (Data)
        throw new Exception('ไม่พบข้อมูลที่อยู่ ID: ' . $location_id);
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