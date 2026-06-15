<?php
require_once __DIR__ . '/../includes/api_guard.php';
// File: api/toggle_comment_like.php

header('Content-Type: application/json');
require_once realpath(__DIR__ . '/../includes/functions.php');

// ใช้ฟังก์ชันที่มีอยู่แล้วเพื่อตรวจสอบการล็อกอิน
// ฟังก์ชันนี้จะจัดการส่ง error 401 และ exit เองถ้าไม่ผ่าน
requireApiLogin(); 

// รับข้อมูล JSON ที่ส่งมาจาก Client
$input = json_decode(file_get_contents('php://input'), true);

// ตรวจสอบว่ามี comment_id ส่งมาและเป็นตัวเลขหรือไม่
if (!isset($input['comment_id']) || !is_numeric($input['comment_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid Comment ID.']);
    exit();
}

$comment_id = (int)$input['comment_id'];
$currentUser = getCurrentUser();
$user_id = $currentUser['id'];

try {
    $pdo = Database::getInstance()->getConnection();

    // 1. ตรวจสอบว่าเคยไลค์คอมเมนต์นี้แล้วหรือยัง
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM comment_likes WHERE comment_id = ? AND user_id = ?");
    $stmt->execute([$comment_id, $user_id]);
    $is_liked = $stmt->fetchColumn() > 0;

    // 2. ทำการไลค์ หรือ unlike
    if ($is_liked) {
        // ถ้าเคยไลค์แล้ว -> ให้ unlike (ลบ record)
        $stmt = $pdo->prepare("DELETE FROM comment_likes WHERE comment_id = ? AND user_id = ?");
        $stmt->execute([$comment_id, $user_id]);
        $userLikedNow = false;
    } else {
        // ถ้ายังไม่เคยไลค์ -> ให้ไลค์ (เพิ่ม record)
        $stmt = $pdo->prepare("INSERT INTO comment_likes (comment_id, user_id) VALUES (?, ?)");
        $stmt->execute([$comment_id, $user_id]);
        $userLikedNow = true;
    }

    // 3. นับจำนวนไลค์ล่าสุดของคอมเมนต์นี้
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM comment_likes WHERE comment_id = ?");
    $stmt->execute([$comment_id]);
    $newLikeCount = $stmt->fetchColumn();

    // 4. ส่งผลลัพธ์กลับไป
    echo json_encode([
        'success' => true,
        'userLiked' => $userLikedNow,
        'likeCount' => $newLikeCount
    ]);

} catch (PDOException $e) {
    error_log("API Error (toggle_comment_like): " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error.']);
}
?>
