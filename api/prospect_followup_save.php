<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_followup_save.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/functions.php';

requireApiLogin();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Invalid request method.']);
    exit();
}

// รับและตรวจสอบข้อมูลจากฟอร์ม
$followup_id = !empty($_POST['followup_id']) ? (int)$_POST['followup_id'] : null;
$prospectId = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null; // JS sends customer_id, DB uses prospect_id
$status = !empty($_POST['followup_status']) ? trim($_POST['followup_status']) : null;
$datetime = !empty($_POST['followup_datetime']) ? trim($_POST['followup_datetime']) : null; // JS sends followup_datetime, DB uses followup_date
$note = !empty($_POST['followup_note']) ? trim($_POST['followup_note']) : '';
$nextFollowupDate = !empty($_POST['next_followup_date']) ? trim($_POST['next_followup_date']) : null;
$staffId = $_SESSION['user_id'] ?? null;
// --- START: ADDED CODE ---
$contactDuration = !empty($_POST['contact_duration_seconds']) ? (int)$_POST['contact_duration_seconds'] : null;
// --- END: ADDED CODE ---

// Validation
if ((!$prospectId && !$followup_id) || !$status || !$datetime || !$staffId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน']);
    exit();
}

try {
    $pdo = getPDO();
    
    if ($followup_id) {
        // --- โหมด UPDATE ---
        $sql = "UPDATE prospect_followups SET 
                    followup_status = :followup_status, 
                    note = :note, 
                    followup_date = :followup_date, 
                    next_followup_date = :next_followup_date,
                    staff_id = :staff_id,
                    contact_duration_seconds = :contact_duration_seconds
                WHERE id = :id";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':followup_status' => $status,
            ':note' => $note,
            ':followup_date' => $datetime,
            ':next_followup_date' => $nextFollowupDate,
            ':staff_id' => $staffId,
            ':contact_duration_seconds' => $contactDuration,
            ':id' => $followup_id
        ]);
        
    } else {
        // --- โหมด INSERT ---
        $sql = "INSERT INTO prospect_followups (prospect_id, followup_status, note, followup_date, next_followup_date, staff_id, contact_duration_seconds) 
                VALUES (:prospect_id, :followup_status, :note, :followup_date, :next_followup_date, :staff_id, :contact_duration_seconds)";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':prospect_id' => $prospectId,
            ':followup_status' => $status,
            ':note' => $note,
            ':followup_date' => $datetime,
            ':next_followup_date' => $nextFollowupDate,
            ':staff_id' => $staffId,
            ':contact_duration_seconds' => $contactDuration
        ]);
    }

    echo json_encode(['success' => true, 'message' => 'บันทึกกิจกรรมสำเร็จ']);

} catch (Exception $e) {
    error_log("API Error in prospect_followup_save.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'เกิดข้อผิดพลาดในการบันทึกข้อมูล', 'details' => $e->getMessage()]);
}
?>
