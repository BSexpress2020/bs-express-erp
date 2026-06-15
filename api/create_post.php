<?php
// File: api/create_post.php

header('Content-Type: application/json');
require_once realpath(__DIR__ . '/../includes/functions.php');

requireApiLogin();

$token = $_POST['csrf_token'] ?? '';
if (!verifyCsrfToken($token)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
    exit();
}

$content = isset($_POST['content']) ? trim($_POST['content']) : '';
$media_file = isset($_FILES['post_media']) ? $_FILES['post_media'] : null;

if (empty($content) && ($media_file === null || $media_file['error'] !== UPLOAD_ERR_OK)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Post content or media file is required.']);
    exit();
}

$currentUser = getCurrentUser();
$user_id = $currentUser['id'];
$media_url = null;

if ($media_file && $media_file['error'] === UPLOAD_ERR_OK) {
    $upload_dir = realpath(__DIR__ . '/../uploads/posts');
    if (!$upload_dir) {
        // พยายามสร้างโฟลเดอร์ถ้ายังไม่มี
        $upload_dir = __DIR__ . '/../uploads/posts';
        if (!mkdir($upload_dir, 0775, true)) {
             error_log("API Error: Failed to create upload directory at " . $upload_dir);
             http_response_code(500);
             echo json_encode(['success' => false, 'message' => 'Server configuration error: Cannot create upload directory.']);
             exit();
        }
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $media_file['tmp_name']);
    finfo_close($finfo);

    $allowed_types = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'video/mp4' => 'mp4'
    ];
    $max_file_size = 10 * 1024 * 1024; // 10 MB

    if (!array_key_exists($mime_type, $allowed_types)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid file type. Only JPG, PNG, GIF, MP4 are allowed.']);
        exit();
    }

    if ($media_file['size'] > $max_file_size) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'File is too large. Maximum size is 10 MB.']);
        exit();
    }

    // สร้างชื่อไฟล์ใหม่และบังคับนามสกุลตาม MIME Type เพื่อป้องกัน RCE
    $file_extension = $allowed_types[$mime_type];
    $new_filename = uniqid('post_', true) . '.' . $file_extension;
    $destination = $upload_dir . '/' . $new_filename;

    if (move_uploaded_file($media_file['tmp_name'], $destination)) {
        // สร้าง URL ที่จะใช้แสดงผลในหน้าเว็บ
        $media_url = BASE_URL . 'uploads/posts/' . $new_filename;
    } else {
        error_log("API Error: Failed to move uploaded file to " . $destination);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save uploaded file.']);
        exit();
    }
}

try {
    $pdo = Database::getInstance()->getConnection();
    
    $stmt = $pdo->prepare(
        "INSERT INTO posts (user_id, content, media_url, created_at) VALUES (?, ?, ?, CURRENT_TIMESTAMP)"
    );
    
    $stmt->execute([$user_id, $content, $media_url]);
    
    $new_post_id = $pdo->lastInsertId();

    // --- เพิ่ม: ส่วนสร้างการแจ้งเตือน ---
    $notificationManager = new NotificationManager();
    $all_users_stmt = $pdo->prepare("SELECT id FROM users WHERE id != ?");
    $all_users_stmt->execute([$user_id]);
    $all_user_ids = $all_users_stmt->fetchAll(PDO::FETCH_COLUMN);

    if ($all_user_ids) {
        $message = htmlspecialchars($currentUser['full_name']) . " ได้สร้างโพสต์ใหม่";
        $link = "index.php#post-" . $new_post_id;
        
        // ใช้ฟังก์ชัน createNotification ที่มีอยู่แล้ว
        foreach($all_user_ids as $recipient_id) {
            $notificationManager->createNotification($recipient_id, $message, $link, 'new_post');
        }
    }
    // --- จบส่วนสร้างการแจ้งเตือน ---

    $user_avatar = !empty($currentUser['avatar_url']) ? get_upload_url($currentUser['avatar_url']) : 'https://placehold.co/40x40/1D3557/FFFFFF?text=' . urlencode(mb_substr(explode(' ', $currentUser['full_name'])[0], 0, 1));

    $new_post_data = [
        'id' => $new_post_id,
        'author_name' => $currentUser['full_name'],
        'author_avatar' => $user_avatar,
        'content' => htmlspecialchars($content),
        'media_url' => $media_url,
        'timestamp' => 'เมื่อสักครู่'
    ];

    http_response_code(201);
    echo json_encode(['success' => true, 'message' => 'Post created successfully.', 'post' => $new_post_data]);

} catch (PDOException $e) {
    error_log("API Error (create_post): " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An internal server error occurred while saving the post.']);
}
?>
