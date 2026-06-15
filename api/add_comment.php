<?php
// File: api/add_comment.php

header('Content-Type: application/json');
require_once realpath(__DIR__ . '/../includes/functions.php');

requireApiLogin();

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['post_id']) || !is_numeric($input['post_id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid Post ID.']);
    exit();
}
if (!isset($input['content']) || trim($input['content']) === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Comment content cannot be empty.']);
    exit();
}

$post_id = (int)$input['post_id'];
$content = trim($input['content']);
// --- เพิ่ม: รับ parent_id (ถ้ามี) สำหรับการตอบกลับ ---
$parent_id = isset($input['parent_id']) && is_numeric($input['parent_id']) ? (int)$input['parent_id'] : null;

$currentUser = getCurrentUser();
$user_id = $currentUser['id'];

try {
    $pdo = Database::getInstance()->getConnection();

    // --- ปรับปรุง: เพิ่ม parent_id ในคำสั่ง INSERT ---
    $stmt = $pdo->prepare(
        "INSERT INTO post_comments (post_id, user_id, content, parent_id, created_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP)"
    );
    $stmt->execute([$post_id, $user_id, $content, $parent_id]);
    $new_comment_id = $pdo->lastInsertId();

    // --- เพิ่ม: ส่วนสร้างการแจ้งเตือน ---
    $notificationManager = new NotificationManager();
    $post_author_stmt = $pdo->prepare("SELECT user_id FROM posts WHERE id = ?");
    $post_author_stmt->execute([$post_id]);
    $post_author_id = $post_author_stmt->fetchColumn();
    
    $message = htmlspecialchars($currentUser['full_name']) . " ได้แสดงความคิดเห็นในโพสต์ของคุณ";
    $link = "index.php#post-" . $post_id;
    
    // แจ้งเตือนเจ้าของโพสต์ (ถ้าไม่ใช่คนที่คอมเมนต์เอง)
    if ($post_author_id && $post_author_id != $user_id) {
        $notificationManager->createNotification($post_author_id, $message, $link, 'new_comment');
    }
    // --- จบส่วนสร้างการแจ้งเตือน ---

    $user_avatar = !empty($currentUser['avatar_url']) ? get_upload_url($currentUser['avatar_url']) : 'https://placehold.co/32x32/1D3557/FFFFFF?text=' . urlencode(mb_substr(explode(' ', $currentUser['full_name'])[0], 0, 1));

    $new_comment_data = [
        'id' => $new_comment_id,
        'author_name' => $currentUser['full_name'],
        'author_avatar' => $user_avatar,
        'content' => htmlspecialchars($content),
        'timestamp' => 'เมื่อสักครู่',
        'parent_id' => $parent_id // ส่ง parent_id กลับไปด้วย
    ];
    
    // นับจำนวนคอมเมนต์ทั้งหมดของโพสต์นั้นๆ
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM post_comments WHERE post_id = ?");
    $stmt->execute([$post_id]);
    $newCommentCount = $stmt->fetchColumn();

    http_response_code(201);
    echo json_encode([
        'success' => true, 
        'message' => 'Comment added successfully.', 
        'comment' => $new_comment_data,
        'commentCount' => $newCommentCount
    ]);

} catch (PDOException $e) {
    error_log("API Error (add_comment): " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error.']);
}
?>
