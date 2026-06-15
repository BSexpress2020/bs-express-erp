<?php
require_once __DIR__ . '/../includes/api_guard.php';
// File: api/toggle_pin_post.php

header('Content-Type: application/json');
require_once realpath(__DIR__ . '/../includes/functions.php');

requireApiLogin(); 

$currentUser = getCurrentUser();
// ตรวจสอบว่าเป็น Admin หรือไม่ (ปรับแก้ตาม Role ที่คุณต้องการให้มีสิทธิ์ปักหมุด)
if ($currentUser['role'] !== 'admin') {
    http_response_code(403); // Forbidden
    echo json_encode(['success' => false, 'message' => 'You do not have permission to pin posts.']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
if (!isset($input['post_id']) || !is_numeric($input['post_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid Post ID.']);
    exit();
}

$post_id = (int)$input['post_id'];

try {
    $pdo = Database::getInstance()->getConnection();

    // 1. ตรวจสอบสถานะการปักหมุดปัจจุบัน
    $stmt = $pdo->prepare("SELECT is_pinned FROM posts WHERE id = ?");
    $stmt->execute([$post_id]);
    $current_status = $stmt->fetchColumn();

    if ($current_status === false) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Post not found.']);
        exit();
    }

    // 2. สลับสถานะ (ถ้าเป็น 1 ให้เป็น 0, ถ้าเป็น 0 ให้เป็น 1)
    $new_status = $current_status == 1 ? 0 : 1;

    // 3. อัปเดตฐานข้อมูล
    $stmt = $pdo->prepare("UPDATE posts SET is_pinned = ? WHERE id = ?");
    $stmt->execute([$new_status, $post_id]);

    // 4. ส่งผลลัพธ์กลับไป
    echo json_encode([
        'success' => true,
        'isPinned' => $new_status == 1,
        'message' => $new_status == 1 ? 'Post pinned successfully.' : 'Post unpinned successfully.'
    ]);

} catch (PDOException $e) {
    error_log("API Error (toggle_pin_post): " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error.']);
}
?>
