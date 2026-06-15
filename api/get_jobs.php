<?php
require_once __DIR__ . '/../includes/api_guard.php';
// ตั้งค่า header ให้ตอบกลับเป็น JSON และเข้ารหัสแบบ UTF-8
header('Content-Type: application/json; charset=utf-8');

// ป้องกันการเข้าถึงโดยตรง และอนุญาตเฉพาะ GET method
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); // Method Not Allowed
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit;
}

// รวมไฟล์ที่จำเป็น (ปรับ path ตามโครงสร้างโปรเจกต์ของคุณ)
require_once __DIR__ . '/../includes/functions.php';

// --- เริ่ม Logic หลัก ---

// 1. รับและตรวจสอบ input
$staff_id = filter_input(INPUT_GET, 'staff_id', FILTER_VALIDATE_INT);

if (!$staff_id) {
    http_response_code(400); // Bad Request
    echo json_encode(['success' => false, 'error' => 'Invalid or missing staff_id']);
    exit;
}

$jobs = [];
$error_message = null;

try {
    // 2. เชื่อมต่อฐานข้อมูล
    $pdo = Database::getInstance()->getConnection();

    // 3. เตรียมและ execute SQL query
    // ดึงข้อมูลงานของพนักงานคนนี้สำหรับ "วันนี้" หรือ งานที่อยู่ในใควบคุมที่ยังไม่จบการเดินทริป
    $stmt = $pdo->prepare(
        "SELECT 
            pj.id, 
            pj.branch_name, 
            pj.address, 
            pj.contact_name, 
            pj.phone, 
            pj.pickup_status, 
            pj.location_link, 
            pj.sequence_point,
            pj.created_at,
            cl.location_name
         FROM pickup_jobs AS pj
         LEFT JOIN customer_locations AS cl ON pj.pickup_location_id = cl.id
         WHERE 
            pj.delivery_staff_id = ? 
            AND (pj.job_date = ? OR pj.control_sheet_status IN ('Pending trip', 'Start trip'))
            AND pj.control_number IS NOT NULL
            AND pj.control_number != ''
         ORDER BY 
            pj.created_at DESC"
    );

    // ใช้ date('Y-m-d') เพื่อให้แน่ใจว่าได้งานของวันปัจจุบันเสมอ
    $stmt->execute([$staff_id, date('Y-m-d')]);

    // 4. ดึงผลลัพธ์ทั้งหมด
    $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    // จัดการข้อผิดพลาดจากการเชื่อมต่อหรือการ query ฐานข้อมูล
    http_response_code(500); // Internal Server Error
    $error_message = "Database error: " . $e->getMessage();
    error_log("API get_jobs.php Error: " . $e->getMessage()); 
    $error_message = "An internal server error occurred."; // ข้อความสำหรับผู้ใช้ทั่วไป

} catch (Exception $e) {
    // จัดการข้อผิดพลาดอื่นๆ
    http_response_code(500);
    $error_message = "General error: " . $e->getMessage();
    error_log("API get_jobs.php Error: " . $e->getMessage());
    $error_message = "An unexpected error occurred.";
}

// 5. ส่งข้อมูลกลับเป็น JSON
if ($error_message) {
    echo json_encode(['success' => false, 'error' => $error_message]);
} else {
    echo json_encode(['success' => true, 'jobs' => $jobs]);
}