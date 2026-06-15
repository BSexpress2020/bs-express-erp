<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/save_location.php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php'; 

requireLogin();

$response = ['success' => false, 'error' => 'An unknown error occurred.'];
$pdo = null;

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        throw new Exception('Invalid request method. Only POST is allowed.');
    }

    // 1. ดึงข้อมูลจาก Form
    $postData = $_POST;

    // 2. ตรวจสอบข้อมูลเบื้องต้น
    if (empty($postData['customer_id']) || empty($postData['address'])) {
        http_response_code(400);
        throw new Exception('Customer ID และ Address (ที่อยู่) ห้ามว่าง');
    }
    
    // 3. ❗️❗️❗️ [ส่วนที่แก้ไข] ❗️❗️❗️
    // แปลงข้อมูลจาก Form ให้ตรงกับที่ Manager คาดหวัง
    $locationData = $postData; // คัดลอกข้อมูลทั้งหมดมา
    
    // แปลง 'location_id' (จากฟอร์ม) ให้เป็น 'id' (สำหรับใช้ใน DB)
    if (!empty($postData['location_id'])) {
        $locationData['id'] = (int)$postData['location_id'];
    } else {
        $locationData['id'] = null; // ถ้าไม่มีมา = การเพิ่มใหม่
    }
    unset($locationData['location_id']); // ลบคีย์เก่าทิ้ง

    // จัดการค่า checkbox 'is_primary'
    $is_primary = isset($locationData['is_primary']) ? 1 : 0;
    $locationData['is_primary'] = $is_primary;

    // 4. เริ่ม Transaction
    $customerManager = new CustomerManager();
    $pdo = Database::getInstance()->getConnection();
    $pdo->beginTransaction();

    // ถ้ามีการตั้งค่าเป็น "ที่อยู่หลัก" (is_primary = 1)
    // เราต้องล้างค่า is_primary = 0 ของที่อยู่อื่นๆ ของลูกค้านี้ก่อน
    if ($is_primary == 1) {
        $stmt = $pdo->prepare("UPDATE customer_locations SET is_primary = 0 WHERE customer_id = ? AND id != ?");
        // อัปเดตทุกอันที่ไม่ใช่ ID ตัวเอง
        $stmt->execute([$locationData['customer_id'], $locationData['id']]); 
    }

    // 5. บันทึกข้อมูล (ตอนนี้ $locationData มี 'id' ที่ถูกต้องแล้ว)
    $savedLocation = $customerManager->saveLocation($locationData);

    if ($savedLocation) {
        $pdo->commit();
        $response['success'] = true;
        $response['message'] = 'บันทึกที่อยู่เรียบร้อยแล้ว';
        unset($response['error']);
    } else {
        throw new Exception('ไม่สามารถบันทึกข้อมูลลงฐานข้อมูลได้');
    }

} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (http_response_code() === 200) {
        http_response_code(500);
    }
    $response['error'] = $e->getMessage();
}

// 6. ส่งผลลัพธ์กลับ
echo json_encode($response);
?>