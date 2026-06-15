<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_user_time_standards.php (Uses prospect_customers for names, user_scorecard_standards for data with contact_name key)
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
$response = ['success' => false, 'error' => 'Invalid request.'];

// เปิด Error reporting (ควรปิดใน Production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' || !isset($_GET['team_id']) || !filter_var($_GET['team_id'], FILTER_VALIDATE_INT)) {
        throw new Exception('Invalid request or Team ID is missing/invalid.');
    }
    $team_id = (int)$_GET['team_id'];
    $metric_type_filter = $_GET['metric_type'] ?? null;
     if (!$metric_type_filter) {
         throw new Exception('Missing metric_type parameter.');
     }

    // requireLogin();
    $pdo = getPDO();

    // --- Step 1: ดึงรายชื่อ contact_name ที่ไม่ซ้ำกันจาก prospect_customers ---
    $sql_names = "SELECT DISTINCT contact_name
                  FROM prospect_customers
                  WHERE team_id = :team_id
                    AND contact_name IS NOT NULL AND contact_name != ''
                  ORDER BY contact_name ASC";
    $stmt_names = $pdo->prepare($sql_names);
    $stmt_names->execute([':team_id' => $team_id]);
    $contacts = $stmt_names->fetchAll(PDO::FETCH_ASSOC);

    if (empty($contacts)) {
         $response = ['success' => true, 'data' => []]; // ส่ง data ว่างถ้าไม่เจอสมาชิก
         echo json_encode($response, JSON_UNESCAPED_UNICODE);
         exit;
    }

    $contactNames = array_column($contacts, 'contact_name');
    $placeholders = implode(',', array_fill(0, count($contactNames), '?'));

    // --- Step 2: ดึงค่ามาตรฐานเวลาสำหรับ contact_name เหล่านั้น จาก user_scorecard_standards ---
    // *** ตรวจสอบชื่อตาราง 'user_scorecard_standards' และคอลัมน์ ***
    $sql_standards = "SELECT
                        contact_name,
                        standard_daily,
                        standard_weekly,
                        standard_monthly
                      FROM user_scorecard_standards
                      WHERE team_id = ?
                        AND scorecard_type = ?
                        AND metric = 'time'
                        AND contact_name IN ($placeholders)";

    $stmt_standards = $pdo->prepare($sql_standards);
    $params = array_merge([$team_id, $metric_type_filter], $contactNames);
    $stmt_standards->execute($params);
    $standards_results = $stmt_standards->fetchAll(PDO::FETCH_ASSOC);

    // สร้าง array เก็บผลลัพธ์โดยมี key เป็น contact_name
    $standards_by_name = [];
    foreach ($standards_results as $row) {
        $standards_by_name[$row['contact_name']] = [
            'standard_daily' => $row['standard_daily'] !== null ? (int)$row['standard_daily'] : null,
            'standard_weekly' => $row['standard_weekly'] !== null ? (int)$row['standard_weekly'] : null,
            'standard_monthly' => $row['standard_monthly'] !== null ? (int)$row['standard_monthly'] : null
        ];
    }

    // Format data สุดท้ายให้มี key เป็น fullname (contact_name) และค่าเป็นวินาที
    $formatted_data = [];
    foreach ($contactNames as $name) {
         $standards = $standards_by_name[$name] ?? [];
         $formatted_data[$name] = [ // ใช้ contact_name เป็น key
            'standard_daily' => $standards['standard_daily'] ?? null, // ส่งเป็นวินาที
            'standard_weekly' => $standards['standard_weekly'] ?? null, // ส่งเป็นวินาที
            'standard_monthly' => $standards['standard_monthly'] ?? null, // ส่งเป็นวินาที
            'user_id' => null
        ];
    }

    $response = ['success' => true, 'data' => $formatted_data];

} catch (PDOException $e) {
    http_response_code(500);
    error_log("DB Error get_user_time_standards (using prospect_customers): " . $e->getMessage() . " (SQLSTATE: " . $e->getCode() . ") | Team ID: " . ($team_id ?? 'N/A') . " | Metric Type: " . ($metric_type_filter ?? 'N/A'));
    $response['error'] = 'เกิดข้อผิดพลาดฐานข้อมูลขณะดึงค่าเวลาผู้ใช้';
} catch (Exception $e) {
    http_response_code(400);
    $response['error'] = $e->getMessage();
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>

