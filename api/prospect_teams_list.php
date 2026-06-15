<?php
require_once __DIR__ . '/../includes/api_guard.php';
/**
 * API สำหรับดึงรายชื่อทีมทั้งหมด
 * URL: /api/prospect_teams_list.php
 */

// --- 1. การตั้งค่าพื้นฐาน ---
header('Content-Type: application/json');
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/db.php';

$response = [
    'success' => false,
    'data' => [],
    'error' => null
];

try {
    $pdo = getPDO();

    // --- 2. ดึงข้อมูลทีมทั้งหมด ---
    $sql = "SELECT id, name FROM prospect_teams ORDER BY name ASC";
    $stmt = $pdo->query($sql);
    
    $teams = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $response['success'] = true;
    $response['data'] = $teams;

} catch (Exception $e) {
    http_response_code(500);
    $response['error'] = 'Database Error: ' . $e->getMessage();
}

// --- 3. ส่งผลลัพธ์กลับเป็น JSON ---
echo json_encode($response);
