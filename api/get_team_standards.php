<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_team_standards.php (Modified to include time_setting_mode and team time standards)
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
$response = ['success' => false, 'error' => 'Invalid request.'];

// เปิด Error reporting (ควรปิดใน Production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

/**
 * Converts seconds to HH:MM format.
 * @param int|null $totalSeconds
 * @return string
 */
function secondsToTime($totalSeconds) {
    if ($totalSeconds === null || !is_numeric($totalSeconds) || $totalSeconds < 0) {
        return '';
    }
    $hours = floor($totalSeconds / 3600);
    $minutes = floor(($totalSeconds % 3600) / 60);
    return sprintf('%02d:%02d', $hours, $minutes);
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' || !isset($_GET['team_id']) || !filter_var($_GET['team_id'], FILTER_VALIDATE_INT)) {
        throw new Exception('Invalid request or Team ID is missing/invalid.');
    }

    // requireLogin();
    $pdo = getPDO();
    $team_id = (int)$_GET['team_id'];

    // --- Query ดึงค่ามาตรฐานระดับทีม ---
    // *** สำคัญ: ตรวจสอบว่าตาราง team_scorecard_standards มีคอลัมน์ time_setting_mode ***
    // *** และค่า standard สำหรับ time เก็บเป็นวินาที (INTEGER) ***
    $stmt = $pdo->prepare("SELECT scorecard_type, metric, standard_daily, standard_weekly, standard_monthly, time_setting_mode
                           FROM team_scorecard_standards
                           WHERE team_id = :team_id");
    $stmt->execute([':team_id' => $team_id]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $formatted_data = [];
    foreach ($results as $row) {
        $type = $row['scorecard_type'];
        $metric = $row['metric'];

        $standard_data = [
            // ไม่ต้องแปลงเวลาใน API นี้แล้ว Frontend จะจัดการเองตอน Populate
            'standard_daily' => $row['standard_daily'], // ส่งเป็นวินาที (INT) หรือค่า number หรือ null
            'standard_weekly' => $row['standard_weekly'],
            'standard_monthly' => $row['standard_monthly'],
        ];

        // เพิ่ม time_setting_mode ถ้า metric เป็น 'time'
        if ($metric === 'time') {
            $standard_data['time_setting_mode'] = $row['time_setting_mode'] ?? 'team'; // Default to 'team' if null
        }

        if (!isset($formatted_data[$type])) {
            $formatted_data[$type] = [];
        }
        $formatted_data[$type][$metric] = $standard_data;
    }

    $response = ['success' => true, 'data' => $formatted_data];

} catch (PDOException $e) {
    http_response_code(500);
    error_log("DB Error get_team_standards: " . $e->getMessage() . " (SQLSTATE: " . $e->getCode() . ") | Team ID: " . ($team_id ?? 'N/A'));
    $response['error'] = 'เกิดข้อผิดพลาดฐานข้อมูลขณะดึงค่ามาตรฐานทีม';
} catch (Exception $e) {
    http_response_code(400);
    $response['error'] = $e->getMessage();
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>

