<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/save_user_time_standards.php (สร้างใหม่)
// บันทึกค่าเวลาที่ใช้รายบุคคล (contact_name)
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
$response = ['success' => false, 'error' => 'Invalid request.'];

// เปิด Error reporting
ini_set('display_errors', 1);
error_reporting(E_ALL);

$pdo = null; 

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method.');
    }

    // รับข้อมูล JSON payload
    $json_data = file_get_contents('php://input');
    $data = json_decode($json_data, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON data');
    }

    $team_id = $data['team_id'] ?? null;
    $scorecard_type = $data['metric_type'] ?? null; // JS ส่งมาเป็น 'metric_type'
    $user_standards = $data['user_standards'] ?? [];

    if (!filter_var($team_id, FILTER_VALIDATE_INT) || empty($scorecard_type) || empty($user_standards)) {
        throw new Exception('Missing required data (team_id, metric_type, or standards)');
    }

    // requireLogin();
    $pdo = getPDO(); 
    $pdo->beginTransaction();

    // [แก้ไข] 
    // Query นี้จะบันทึกค่าลง user_scorecard_standards
    // โดยใช้ (team_id, scorecard_type, metric, contact_name) เป็น UNIQUE KEY
    // *** สำคัญ: คุณต้องสร้าง UNIQUE KEY/INDEX ในตารางนี้ก่อน ***
    // (team_id, scorecard_type, metric, contact_name)
    $sql = "INSERT INTO user_scorecard_standards 
                (team_id, scorecard_type, metric, contact_name, standard_daily, standard_weekly, standard_monthly, created_at, updated_at) 
            VALUES 
                (:team_id, :scorecard_type, 'time', :contact_name, :daily, :weekly, :monthly, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(team_id, scorecard_type, metric, contact_name) DO UPDATE SET
                standard_daily = excluded.standard_daily,
                standard_weekly = excluded.standard_weekly,
                standard_monthly = excluded.standard_monthly,
                updated_at = CURRENT_TIMESTAMP";
                
    $stmt = $pdo->prepare($sql);

    // $user_standards จะมี key เป็น "fullname" (ซึ่งก็คือ contact_name)
    foreach ($user_standards as $contact_name => $standards) {
        
        $daily = $standards['daily'] ?? null;   // JS ส่งมาเป็นวินาที (int) หรือ null
        $weekly = $standards['weekly'] ?? null;
        $monthly = $standards['monthly'] ?? null;
        
        $stmt->execute([
            ':team_id' => $team_id,
            ':scorecard_type' => $scorecard_type,
            ':contact_name' => $contact_name, // ใช้ key (fullname) ที่ได้มา
            ':daily' => $daily,
            ':weekly' => $weekly,
            ':monthly' => $monthly
        ]);
    }

    $pdo->commit();
    $response = ['success' => true, 'message' => 'บันทึกค่าเวลารายบุคคลสำเร็จ'];

} catch (PDOException $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    error_log("DB Error save_user_time_standards: " . $e->getMessage() . " (SQLSTATE: " . $e->getCode() . ")");
    // [แก้ไข] แสดง Error จริงเพื่อง่ายต่อการดีบัก
    $response['error'] = 'เกิดข้อผิดพลาดฐานข้อมูล: ' . $e->getMessage();
} catch (Exception $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(400); 
    $response['error'] = $e->getMessage();
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>