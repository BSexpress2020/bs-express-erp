<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_followup_list.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/functions.php';

requireApiLogin();

header('Content-Type: application/json');

// รองรับทั้ง customer_id และ id เป็น parameter
$prospectId = null;
if (isset($_GET['customer_id']) && is_numeric($_GET['customer_id'])) {
    $prospectId = (int)$_GET['customer_id'];
} elseif (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $prospectId = (int)$_GET['id'];
}
if (!$prospectId) {
    http_response_code(400); // Bad Request
    echo json_encode(['success' => false, 'error' => 'Invalid or missing customer ID.']);
    exit();
}

try {
    $pdo = getPDO();

    $sql = "SELECT id, followup_status, note, followup_date, next_followup_date, staff_id, contact_duration_seconds
        FROM prospect_followups
        WHERE prospect_id = ?
        ORDER BY followup_date DESC, id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$prospectId]);
    $followups = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ดึง user_id ทั้งหมดที่เกี่ยวข้อง
    $staffIds = array_unique(array_filter(array_column($followups, 'staff_id'), function($v) { return is_numeric($v) && $v > 0; }));
    $staffNames = [];
    if (!empty($staffIds)) {
        $inQuery = implode(',', array_fill(0, count($staffIds), '?'));
        $userStmt = $pdo->prepare("SELECT id, full_name FROM users WHERE id IN ($inQuery)");
        $userStmt->execute(array_values($staffIds));
        foreach ($userStmt->fetchAll(PDO::FETCH_ASSOC) as $userRow) {
            $staffNames[$userRow['id']] = $userRow['full_name'];
        }
    }

    // จัดรูปแบบข้อมูลก่อนส่งกลับไปให้ Frontend
    foreach ($followups as &$fu) {
        // เปลี่ยนชื่อ key จาก 'followup_date' เป็น 'followup_datetime' และจัดฟอร์แมตวันที่ให้ JavaScript parse ได้ง่าย
        if (!empty($fu['followup_date'])) {
            try {
                $date = new DateTime($fu['followup_date']);
                $fu['followup_datetime'] = $date->format('Y-m-d H:i');
            } catch (Exception $e) {
                $fu['followup_datetime'] = $fu['followup_date'];
            }
            unset($fu['followup_date']);
        } else {
            $fu['followup_datetime'] = null;
        }
        // เพิ่ม full_name ของ staff
        $fu['staff_name'] = isset($staffNames[$fu['staff_id']]) ? $staffNames[$fu['staff_id']] : null;
        // next_followup_date ส่งออกตรง ๆ
        $fu['next_followup_date'] = $fu['next_followup_date'] ?? null;
        
        // Ensure contact_duration_seconds is present
        $fu['contact_duration_seconds'] = $fu['contact_duration_seconds'] ?? null;
    }
    unset($fu);

    echo json_encode(['success' => true, 'data' => $followups]);

} catch (Exception $e) {
    error_log("API Error in prospect_followup_list.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error while fetching followup history.', 'details' => $e->getMessage()]);
}
?>
