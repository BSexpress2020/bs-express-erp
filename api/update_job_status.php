<?php
/**
 * API Endpoint: อัปเดตสถานะงาน (pickup_status) ของ pickup_jobs
 * Method: POST
 * Input (JSON/Form-Data): { "job_id": 123, "new_status": "รถเข้ารับแล้ว" }
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/functions.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        throw new Exception('Method Not Allowed: Only POST method is accepted.');
    }

    requireLogin();
    $currentUser = getCurrentUser();
    if (!$currentUser) {
        http_response_code(401);
        throw new Exception('Unauthorized: User not logged in.');
    }

    // --- รองรับ multipart/form-data และ urlencoded ---
    $jobId = isset($_POST['job_id']) ? intval($_POST['job_id']) : 0;
    $newStatus = isset($_POST['new_status']) ? sanitize($_POST['new_status']) : '';
    $amount = isset($_POST['amount']) ? intval($_POST['amount']) : null;
    $total = isset($_POST['total']) ? floatval($_POST['total']) : null;
    
    // ข้อมูลรับของ / ส่งพัสดุ
    $receiverName = isset($_POST['receiver_name']) ? sanitize($_POST['receiver_name']) : '';
    $receiverPhone = isset($_POST['receiver_phone']) ? sanitize($_POST['receiver_phone']) : '';
    $paymentMethod = isset($_POST['payment_method']) ? sanitize($_POST['payment_method']) : '';
    $failureReason = isset($_POST['failure_reason']) ? sanitize($_POST['failure_reason']) : '';

    $signatureData = $_POST['signature'] ?? null;
    $allowed_statuses = ['รอเช็ครถเข้ารับ', 'รถเข้ารับแล้ว', 'ลูกค้าเลื่อนรับ', 'ตัดรอบ', 'รถไม่เข้ารับ', 'ยกเลิก', 'มาส่งเอง', 'กำลังจัดส่ง'];
    
    if ($jobId <= 0 || empty($newStatus) || !in_array($newStatus, $allowed_statuses)) {
        http_response_code(400);
        throw new Exception('Invalid or missing data: "job_id" and "new_status" are required.');
    }

    $pdo = Database::getInstance()->getConnection();
    
    // ดึงข้อมูลพนักงาน
    $stmt_staff = $pdo->prepare("SELECT id FROM delivery_staff WHERE user_id = ? LIMIT 1");
    $stmt_staff->execute([$currentUser['id']]);
    $staff = $stmt_staff->fetch(PDO::FETCH_ASSOC);
    if (!$staff) {
        http_response_code(403);
        throw new Exception('Forbidden: User is not linked to any delivery staff.');
    }
    $deliveryStaffId = $staff['id'];

    // ดึงข้อมูลงานปัจจุบัน
    $stmt_job = $pdo->prepare("SELECT sales_order_id, job_type, notes FROM pickup_jobs WHERE id = ? LIMIT 1");
    $stmt_job->execute([$jobId]);
    $jobInfo = $stmt_job->fetch(PDO::FETCH_ASSOC);

    // เตรียมข้อมูลสำหรับอัปเดตตาราง pickup_jobs
    $updateFields = [
        'pickup_status' => $newStatus,
        'updated_at' => date('Y-m-d H:i:s')
    ];

    if ($jobInfo && $jobInfo['job_type'] === 'delivery') {
        if (in_array($newStatus, ['รถเข้ารับแล้ว', 'มาส่งเอง'])) {
            $updateFields['delivery_status'] = 'จัดส่งสำเร็จ';
        } elseif ($newStatus === 'ลูกค้าเลื่อนรับ') {
            $updateFields['delivery_status'] = 'เลื่อนการจัดส่ง';
        } elseif (in_array($newStatus, ['รถไม่เข้ารับ', 'ยกเลิก', 'ตัดรอบ'])) {
            $updateFields['delivery_status'] = 'ส่งไม่สำเร็จ';
        } elseif (in_array($newStatus, ['กำลังจัดส่ง', 'รอเช็ครถเข้ารับ'])) {
            $updateFields['delivery_status'] = 'รอนำส่ง';
        }
    }

    $updateParams = [];

    // --- อัปโหลดรูปถ่ายหลักฐาน ---
    $photoPath = null;
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
        $photoPath = 'uploads/delivery_staff/job_' . $jobId . '_' . time() . '.' . $ext;
        if (!move_uploaded_file($_FILES['photo']['tmp_name'], '../' . $photoPath)) {
            // ลองสร้าง directory ถ้าไม่มี
            if (!is_dir('../uploads/delivery_staff')) {
                mkdir('../uploads/delivery_staff', 0777, true);
            }
            if (!move_uploaded_file($_FILES['photo']['tmp_name'], '../' . $photoPath)) {
                throw new Exception('ไม่สามารถอัปโหลดรูปถ่ายได้');
            }
        }
        $updateFields['photo_path'] = $photoPath;
    }

    // --- จำนวนและยอดเงินในใบงาน ---
    if ($amount !== null) {
        $updateFields['amount'] = $amount;
    }
    if ($total !== null) {
        $updateFields['total'] = $total;
    }
    if (!empty($failureReason)) {
        $updateFields['notes'] = $failureReason . (!empty($_POST['notes']) ? ' - ' . sanitize($_POST['notes']) : '');
    } elseif (!empty($_POST['notes'])) {
        $updateFields['notes'] = sanitize($_POST['notes']);
    }

    // --- บันทึกลายเซ็น (base64) ---
    if ($signatureData && strpos($signatureData, 'data:image/png;base64,') === 0) {
        $signatureBase64 = substr($signatureData, strlen('data:image/png;base64,'));
        $signaturePath = 'uploads/delivery_staff/signature_' . $jobId . '_' . time() . '.png';
        if (file_put_contents('../' . $signaturePath, base64_decode($signatureBase64)) === false) {
            throw new Exception('ไม่สามารถบันทึกลายเซ็นได้');
        }
        $updateFields['signature_path'] = $signaturePath;
    }

    // --- อัปเดตตาราง pickup_jobs ---
    $setSql = [];
    foreach ($updateFields as $k => $v) {
        $setSql[] = "$k = :$k";
        $updateParams[":$k"] = $v;
    }
    $updateParams[':id'] = $jobId;
    $updateParams[':delivery_staff_id'] = $deliveryStaffId;
    $sql_update = "UPDATE pickup_jobs SET " . implode(", ", $setSql) . " WHERE id = :id AND delivery_staff_id = :delivery_staff_id";
    $stmt_update = $pdo->prepare($sql_update);
    $stmt_update->execute($updateParams);

    // --- อัปเดตตาราง sales_orders (สำหรับงานส่งพัสดุ delivery) ---
    if ($jobInfo && !empty($jobInfo['sales_order_id'])) {
        $soId = $jobInfo['sales_order_id'];
        $soFields = [];
        $soParams = [];

        if (!empty($receiverName)) {
            $soFields[] = "receiver_name = :receiver_name";
            $soParams[':receiver_name'] = $receiverName;
        }
        if (!empty($receiverPhone)) {
            $soFields[] = "receiver_phone = :receiver_phone";
            $soParams[':receiver_phone'] = $receiverPhone;
        }
        if ($amount !== null) {
            $soFields[] = "quantity = :quantity";
            $soParams[':quantity'] = $amount;
        }
        if ($total !== null) {
            $soFields[] = "cod_actual = :cod_actual";
            $soParams[':cod_actual'] = $total;
        }
        if (!empty($paymentMethod)) {
            $soFields[] = "payment_method = :payment_method";
            $soParams[':payment_method'] = $paymentMethod;
        }

        if (in_array($newStatus, ['รถเข้ารับแล้ว', 'มาส่งเอง'])) {
            $soFields[] = "delivered_date = :delivered_date";
            $soParams[':delivered_date'] = date('Y-m-d H:i:s');
        }

        if (!empty($soFields)) {
            $soParams[':id'] = $soId;
            $sql_so = "UPDATE sales_orders SET " . implode(", ", $soFields) . " WHERE id = :id";
            $stmt_so = $pdo->prepare($sql_so);
            $stmt_so->execute($soParams);
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'อัปเดตสถานะงานและข้อมูลอ้างอิงสำเร็จ'
    ]);

} catch (Exception $e) {
    if (http_response_code() === 200) {
        http_response_code(500);
    }
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}