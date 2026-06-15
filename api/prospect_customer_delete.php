<?php
require_once __DIR__ . '/../includes/api_guard.php';
/**
 * API สำหรับลบข้อมูลลูกค้าและกิจกรรมที่เกี่ยวข้อง
 * URL: /api/prospect_customer_delete.php
 * Method: POST
 * Parameters:
 * - customer_id (int): ID ของลูกค้าที่ต้องการลบ
 */

// --- สำหรับ Debugging เท่านั้น (เมื่อใช้งานจริงบน Production ควรลบส่วนนี้ออก) ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// -----------------------------------------------------------------------------

// ตั้งค่า Header ให้ตอบกลับเป็น JSON
header('Content-Type: application/json');

// --- การเรียกใช้งานไฟล์ที่จำเป็น ---
// ส่วนนี้คือการเรียกไฟล์ที่ใช้เชื่อมต่อฐานข้อมูลของคุณ
require_once __DIR__ . '/../includes/db.php'; 
// หากต้องการใช้ session หรือฟังก์ชันความปลอดภัยอื่นๆ ให้ uncomment บรรทัดด้านล่าง
// require_once __DIR__ . '/../includes/functions.php';
// requireApiLogin(); // ตัวอย่างการเรียกใช้ฟังก์ชันตรวจสอบการล็อกอิน

// --- การเตรียม Response เริ่มต้น ---
$response = ['success' => false, 'error' => 'An unknown error occurred.'];

// --- 1. ตรวจสอบว่าเป็น Request แบบ POST เท่านั้น ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // 405 Method Not Allowed
    $response['error'] = 'Invalid request method. Only POST is accepted.';
    echo json_encode($response);
    exit;
}

// --- 2. ตรวจสอบว่าได้รับ customer_id มาและไม่เป็นค่าว่าง ---
if (!isset($_POST['customer_id']) || empty($_POST['customer_id'])) {
    http_response_code(400); // 400 Bad Request
    $response['error'] = 'Customer ID is required.';
    echo json_encode($response);
    exit;
}

$customerId = filter_var($_POST['customer_id'], FILTER_SANITIZE_NUMBER_INT);

// --- 3. การดำเนินการกับฐานข้อมูล ---
try {
    // =============================== !! สำคัญมาก !! ===============================
    // บรรทัดนี้คือจุดที่เกิดปัญหา
    // คุณต้องเปลี่ยน YOUR_DATABASE_CONNECTION_FUNCTION()
    // ให้เป็น "ชื่อฟังก์ชัน" ที่ถูกต้องจากไฟล์ includes/db.php ของคุณ
    // ============================================================================
    $pdo = getPDO(); 


    // ตรวจสอบว่าได้ object การเชื่อมต่อมาถูกต้องหรือไม่
    if (!$pdo instanceof PDO) {
        throw new Exception("Could not get a valid database connection object. Please check your connection function in db.php.");
    }

    // เริ่มต้น Transaction เพื่อให้แน่ใจว่าข้อมูลจะถูกลบทั้งหมดหรือไม่มีอะไรถูกลบเลย
    $pdo->beginTransaction();

    // 4. (สำคัญ) ลบข้อมูลกิจกรรม (Follow-ups) ที่เกี่ยวข้องกับลูกค้ารายนี้ก่อน
    // *** [ตรวจสอบล่าสุด] ชื่อคอลัมน์คือ prospect_id ตาม Schema ที่ถูกต้อง ***
    $stmtFollowups = $pdo->prepare("DELETE FROM prospect_followups WHERE prospect_id = ?");
    $stmtFollowups->execute([$customerId]);

    // 5. ลบข้อมูลลูกค้าหลัก (ส่วนนี้ถูกต้องแล้วตาม Schema)
    $stmtCustomer = $pdo->prepare("DELETE FROM prospect_customers WHERE id = ?");
    $stmtCustomer->execute([$customerId]);

    // 6. ตรวจสอบว่ามีการลบข้อมูลเกิดขึ้นจริงหรือไม่ (มีแถวที่ได้รับผลกระทบหรือไม่)
    if ($stmtCustomer->rowCount() > 0) {
        // หากสำเร็จ ให้ยืนยันการทำรายการทั้งหมดใน Transaction
        $pdo->commit(); 
        $response['success'] = true;
        $response['message'] = 'ลบข้อมูลลูกค้าและกิจกรรมทั้งหมดสำเร็จ';
        unset($response['error']); // ลบ key 'error' ออกจาก response
    } else {
        // หากไม่พบ ID ลูกค้าที่จะลบ ให้ยกเลิก Transaction
        $pdo->rollBack();
        http_response_code(404); // 404 Not Found
        $response['error'] = 'ไม่พบข้อมูลลูกค้าที่ระบุ (ID: ' . $customerId . ')';
    }

} catch (Exception $e) { // ดักจับข้อผิดพลาดทั้งหมด รวมถึง PDOException
    // หากเกิดข้อผิดพลาด ให้ยกเลิก Transaction ที่ค้างอยู่ทั้งหมด
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500); // 500 Internal Server Error
    // ส่วนนี้จะแสดงข้อผิดพลาดที่แท้จริงออกมา เพื่อให้เราทราบสาเหตุ
    $response['error'] = 'Server error: ' . $e->getMessage();
}

// --- 7. ส่งผลลัพธ์กลับไปเป็น JSON ---
echo json_encode($response);
