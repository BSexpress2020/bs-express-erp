<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_call_checklists_add.php
require_once __DIR__ . '/../includes/functions.php';
requireApiLogin();
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Invalid request method.']);
    exit();
}

$category = trim($_POST['category'] ?? '');
$topic = trim($_POST['topic'] ?? '');
$description = trim($_POST['description'] ?? '');
$imagePath = null;

// อัปโหลดไฟล์รูป (ถ้ามี)
if (!empty($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $uploadDir = __DIR__ . '/../uploads/promos/';
    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
    $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
    $basename = uniqid('promo_', true) . '.' . $ext;
    $targetPath = $uploadDir . $basename;
    if (move_uploaded_file($_FILES['image']['tmp_name'], $targetPath)) {
        $imagePath = '/uploads/promos/' . $basename;
    }
}

if ($category === '' || $topic === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'กรุณากรอกหมวดหมู่และหัวข้อ']);
    exit();
}
try {
    $pdo = getPDO();
    $stmt = $pdo->prepare('INSERT INTO prospect_call_checklists (category, topic, description, image) VALUES (?, ?, ?, ?)');
    $stmt->execute([$category, $topic, $description, $imagePath]);
    echo json_encode(['success' => true, 'message' => 'เพิ่มเช็คลิสต์สำเร็จ']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
