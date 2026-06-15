<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_notification_mark_read.php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/functions.php';

// 1. ตรวจสอบการล็อกอินและ Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isLoggedIn()) {
    http_response_code(403); // Forbidden
    echo json_encode(['success' => false, 'message' => 'การเข้าถึงไม่ได้รับอนุญาต']);
    exit;
}

// 2. ตรวจสอบข้อมูลที่ส่งมา
if (!isset($_POST['id']) || !is_numeric($_POST['id'])) {
    http_response_code(400); // Bad Request
    echo json_encode(['success' => false, 'message' => 'ข้อมูลไม่ถูกต้อง']);
    exit;
}

try {
    // 3. ดึงข้อมูลผู้ใช้และเริ่มต้น Manager
    $currentUser = getCurrentUser();
    
    // --- [เพิ่ม] ตรวจสอบความพร้อมใช้งานของ Manager ---
    if (!isset($currentUser['managers']['notification'])) {
        throw new Exception('เกิดข้อผิดพลาดในการตั้งค่าระบบ: ไม่พบ NotificationManager');
    }
    $notificationManager = $currentUser['managers']['notification'];
    
    $userId = $currentUser['id'];
    $notificationId = (int)$_POST['id'];

    // 4. เรียกใช้เมธอดเพื่ออัปเดตสถานะ
    // ใช้ฟังก์ชัน markNotificationAsRead ที่มีการตรวจสอบ userId เพื่อความปลอดภัย
    $isSuccess = $notificationManager->markNotificationAsRead($notificationId, $userId);

    // 5. ส่งผลลัพธ์กลับไป
    if ($isSuccess) {
        echo json_encode(['success' => true]);
    } else {
        // อาจไม่สำเร็จเพราะ ID การแจ้งเตือนไม่ตรงกับ user หรือเกิดข้อผิดพลาดอื่น
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'ไม่สามารถอัปเดตสถานะได้ อาจเนื่องจากไม่มีสิทธิ์']);
    }

} catch (Exception $e) {
    http_response_code(500); // Internal Server Error
    error_log("Mark as Read API Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในระบบ: ' . $e->getMessage()]);
}
