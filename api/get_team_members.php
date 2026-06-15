<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_team_members.php (แก้ไข)
// ดึง "สมาชิก" จากตาราง prospect_customers
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
$response = ['success' => false, 'error' => 'Invalid request.'];

// เปิด Error reporting
ini_set('display_errors', 1);
error_reporting(E_ALL);

$pdo = null;

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        throw new Exception('Invalid request method.');
    }

    // requireLogin(); 
    $pdo = getPDO(); // ใช้ getPDO()

    $team_id = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT);
    if (!$team_id) {
        throw new Exception('Missing or invalid team_id.');
    }

    // [แก้ไข] 
    // Query ตาราง prospect_customers เพื่อดึง "สมาชิก" (contact_name)
    // ตั้งชื่อเล่น (Alias) contact_name เป็น 'fullname' 
    // เพราะ JavaScript (StandardsManager) คาดหวัง key ที่ชื่อ 'fullname'
    $sql = "SELECT DISTINCT contact_name AS fullname 
            FROM prospect_customers
            WHERE team_id = :team_id 
              AND contact_name IS NOT NULL AND contact_name != ''
            ORDER BY contact_name ASC";
                           
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':team_id' => $team_id]);
    
    // ผลลัพธ์จะเป็น array เช่น:
    // [ {"fullname": "นาย A"}, {"fullname": "นางสาว B"} ]
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $response = ['success' => true, 'data' => $members];

} catch (PDOException $e) {
    http_response_code(500);
    // [แก้ไข] แสดง Error จริงเพื่อง่ายต่อการดีบัก
    error_log("DB Error get_team_members: " . $e->getMessage());
    $response['error'] = 'เกิดข้อผิดพลาดฐานข้อมูล: ' . $e->getMessage(); 
} catch (Exception $e) {
    http_response_code(400); 
    $response['error'] = $e->getMessage();
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>