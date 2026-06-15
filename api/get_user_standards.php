<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_user_standards.php
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');
$response = ['success' => false, 'error' => 'Invalid request.'];

// เปิด Error reporting สำหรับการพัฒนา (ควรปิดใน Production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

/**
 * Converts seconds to HH:MM format.
 * @param int|null $totalSeconds
 * @return string
 */
function secondsToTime($totalSeconds) {
    if ($totalSeconds === null || !is_numeric($totalSeconds) || $totalSeconds < 0) {
        return ''; // Return empty string for invalid or zero seconds
    }
    $hours = floor($totalSeconds / 3600);
    $minutes = floor(($totalSeconds % 3600) / 60);
    // Pad hours potentially beyond 2 digits if needed
    return sprintf('%02d:%02d', $hours, $minutes);
}


try {
    // Expecting contact_name and team_id
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' || !isset($_GET['contact_name']) || empty($_GET['contact_name']) || !isset($_GET['team_id'])) {
        throw new Exception('Invalid request, Contact Name or Team ID is missing.');
    }

    // requireLogin(); // Ensure user is logged in
    $pdo = getPDO();
    $contact_name = $_GET['contact_name']; // Use contact_name
    $team_id = $_GET['team_id'];

    // --- Query ดึงค่ามาตรฐานสำหรับผู้ใช้ในทีมที่ระบุ โดยใช้ contact_name ---
    // *** สำคัญ: ตรวจสอบว่าตาราง user_scorecard_standards มีคอลัมน์ contact_name และ team_id ***
    // หรือต้อง JOIN กับตาราง users เพื่อกรองด้วย contact_name?
    // สมมติว่ามี contact_name ในตาราง standards โดยตรง:
    $stmt = $pdo->prepare("SELECT scorecard_type, metric, standard_daily, standard_weekly, standard_monthly
                           FROM user_scorecard_standards
                           WHERE contact_name = :contact_name AND team_id = :team_id"); // Use contact_name

    $params = [
        ':contact_name' => $contact_name, // Use contact_name
        ':team_id' => $team_id
    ];

    /*
    // --- หรือถ้าต้อง JOIN กับตาราง users ---
    // $stmt = $pdo->prepare("SELECT s.scorecard_type, s.metric, s.standard_daily, s.standard_weekly, s.standard_monthly
    //                        FROM user_scorecard_standards s
    //                        JOIN users u ON s.user_id = u.id
    //                        WHERE CONCAT(u.firstname, ' ', u.lastname) = :contact_name AND s.team_id = :team_id"); // JOIN and use user name
    // $params = [
    //     ':contact_name' => $contact_name,
    //     ':team_id' => $team_id
    // ];
    */


    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $formatted_data = [];
    foreach ($results as $row) {
        $type = $row['scorecard_type'];
        $metric = $row['metric'];

        // Convert time metrics (stored as seconds) back to HH:MM format for display
        if ($metric === 'time') {
            $row['standard_daily'] = secondsToTime((int)$row['standard_daily']);
            $row['standard_weekly'] = secondsToTime((int)$row['standard_weekly']);
            $row['standard_monthly'] = secondsToTime((int)$row['standard_monthly']);
        } else {
             $row['standard_daily'] = $row['standard_daily'];
             $row['standard_weekly'] = $row['standard_weekly'];
             $row['standard_monthly'] = $row['standard_monthly'];
        }


        if (!isset($formatted_data[$type])) {
            $formatted_data[$type] = [];
        }
        $formatted_data[$type][$metric] = [
            'standard_daily' => $row['standard_daily'],
            'standard_weekly' => $row['standard_weekly'],
            'standard_monthly' => $row['standard_monthly']
        ];
    }

    $response = ['success' => true, 'data' => $formatted_data];

} catch (PDOException $e) {
    http_response_code(500);
    error_log("Database Error getting user standards by name: " . $e->getMessage());
    $response['error'] = 'เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล';
} catch (Exception $e) {
    http_response_code(400); // Bad Request for missing ID or other client errors
    $response['error'] = $e->getMessage();
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>

