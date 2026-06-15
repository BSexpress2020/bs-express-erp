<?php
require_once __DIR__ . '/../includes/api_guard.php';
/**
 * API Endpoint: prospect_call_checklists_save.php
 * จัดการการสร้าง (Create) และอัปเดต (Update) ข้อมูลหัวข้อเช็คลิสต์
 * รองรับการอัปโหลดไฟล์รูปภาพ
 *
 * วิธีการเรียกใช้งาน: POST
 * Parameters (from FormData):
 * - id (int, optional): ID ของเช็คลิสต์ ถ้ามีคือการอัปเดต, ถ้าไม่มีคือการสร้างใหม่
 * - category (string, required): หมวดหมู่
 * - topic (string, required): หัวข้อ
 * - description (string, optional): รายละเอียด
 * - image (file, optional): ไฟล์รูปภาพโปรโมชั่น
 */

// --- Section 1: Error Reporting & Headers ---
ini_set('display_errors', 1);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');

// --- Section 2: Include Dependencies ---
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// (ทางเลือก) requireLogin();

// --- Section 3: Prepare Response Structure ---
$response = [
    'success' => false,
    'message' => ''
];

// --- Section 4: Input Validation ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    $response['message'] = 'Method not allowed.';
    echo json_encode($response);
    exit;
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$category = trim($_POST['category'] ?? '');
$topic = trim($_POST['topic'] ?? '');
$description = trim($_POST['description'] ?? '');

if (empty($category) || empty($topic)) {
    http_response_code(400); // Bad Request
    $response['message'] = 'กรุณากรอกข้อมูลหมวดหมู่และหัวข้อให้ครบถ้วน';
    echo json_encode($response);
    exit;
}

// --- Section 5: File Upload Handling ---
$imageUrl = null;
$uploadDir = __DIR__ . '/../uploads/promotions/'; // ตรวจสอบให้แน่ใจว่าโฟลเดอร์นี้มีอยู่และเขียนได้
$currentImage = null;

// สร้างโฟลเดอร์ถ้ายังไม่มี
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0775, true);
}

// ถ้าเป็นการแก้ไข ให้ดึง URL รูปภาพปัจจุบันมาก่อน
if ($id) {
    try {
        $pdo_check = getPDO();
        $stmt_check = $pdo_check->prepare("SELECT image FROM call_checklists WHERE id = :id");
        $stmt_check->execute([':id' => $id]);
        $currentImage = $stmt_check->fetchColumn();
    } catch (PDOException $e) {
        // ไม่ต้องทำอะไรมาก แค่ดึงรูปเก่าไม่ได้
    }
}


if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $fileTmpPath = $_FILES['image']['tmp_name'];
    $fileName = $_FILES['image']['name'];
    $fileSize = $_FILES['image']['size'];
    $fileType = $_FILES['image']['type'];
    $fileNameCmps = explode(".", $fileName);
    $fileExtension = strtolower(end($fileNameCmps));

    $newFileName = md5(time() . $fileName) . '.' . $fileExtension;
    $dest_path = $uploadDir . $newFileName;

    // ตรวจสอบว่าเป็นไฟล์รูปภาพที่อนุญาตหรือไม่
    $allowedfileExtensions = ['jpg', 'gif', 'png', 'jpeg'];
    if (in_array($fileExtension, $allowedfileExtensions)) {
        if (move_uploaded_file($fileTmpPath, $dest_path)) {
            // สร้าง URL ที่จะใช้ในหน้าเว็บ
            // ต้องปรับ path ให้ถูกต้องตามโครงสร้างเว็บของคุณ
            $imageUrl = 'uploads/promotions/' . $newFileName;
        } else {
            $response['message'] = 'เกิดข้อผิดพลาดในการย้ายไฟล์';
            http_response_code(500);
            echo json_encode($response);
            exit;
        }
    } else {
        $response['message'] = 'ประเภทไฟล์ไม่ได้รับอนุญาต';
        http_response_code(400);
        echo json_encode($response);
        exit;
    }
} else {
    // ถ้าไม่มีไฟล์ใหม่อัปโหลด และเป็นการแก้ไข ให้ใช้รูปเดิม
    $imageUrl = $currentImage;
}


// --- Section 6: Database Interaction ---
try {
    $pdo = getPDO();

    if ($id) {
        // --- Update Existing Record ---
        $sql = "UPDATE prospect_call_checklists SET category = :category, topic = :topic, description = :description, image = :image WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':category' => $category,
            ':topic' => $topic,
            ':description' => $description,
            ':image' => $imageUrl,
            ':id' => $id
        ]);
        $response['message'] = 'อัปเดตข้อมูลเช็คลิสต์สำเร็จ';
    } else {
        // --- Create New Record ---
        $sql = "INSERT INTO prospect_call_checklists (category, topic, description, image) VALUES (:category, :topic, :description, :image)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':category' => $category,
            ':topic' => $topic,
            ':description' => $description,
            ':image' => $imageUrl
        ]);
        $response['message'] = 'เพิ่มข้อมูลเช็คลิสต์ใหม่สำเร็จ';
    }

    $response['success'] = true;

} catch (PDOException $e) {
    http_response_code(500);
    $response['message'] = 'เกิดข้อผิดพลาดกับฐานข้อมูล: ' . $e->getMessage();
    error_log("API Error in prospect_call_checklists_save.php: " . $e->getMessage());
}

// --- Section 7: Output Response ---
echo json_encode($response);