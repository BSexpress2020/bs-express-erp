<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/save_team_standards.php
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
$response = ['success' => false, 'error' => 'Invalid request.'];

// เปิด Error reporting (ควรปิดใน Production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

$pdo = null;

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method.');
    }

    // 🔍 Debug: ดูโครงสร้าง $_POST
    error_log("========== POST Data Structure ==========");
    error_log(print_r($_POST, true));

    $pdo = getPDO();

    // รับ team_id
    if (!isset($_POST['team_id']) || !filter_var($_POST['team_id'], FILTER_VALIDATE_INT)) {
        throw new Exception('Missing or invalid team_id.');
    }
    $team_id = (int)$_POST['team_id'];

    $pdo->beginTransaction();

    $sql = "INSERT INTO team_scorecard_standards
                (team_id, scorecard_type, metric, standard_daily, standard_weekly, standard_monthly, time_setting_mode, created_at, updated_at)
            VALUES
                (:team_id, :scorecard_type, :metric, :daily, :weekly, :monthly, :mode, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(team_id, scorecard_type, metric) DO UPDATE SET
                standard_daily = excluded.standard_daily,
                standard_weekly = excluded.standard_weekly,
                standard_monthly = excluded.standard_monthly,
                time_setting_mode = excluded.time_setting_mode,
                updated_at = CURRENT_TIMESTAMP";

    $stmt = $pdo->prepare($sql);

    $metrics_config_php = [
        'new_customer' => ['sales' => 'number', 'time' => 'time', 'contacts' => 'number', 'results' => 'number'],
        'existing_customer' => ['sales' => 'number', 'time' => 'time', 'contacts' => 'number', 'promo_resp' => 'number'],
        'satisfaction' => ['score' => 'number', 'time' => 'time', 'contacts' => 'number', 'respondents' => 'number']
    ];

    foreach ($metrics_config_php as $type => $metrics) {
        foreach ($metrics as $key => $metric_type_config) {
            $is_time_metric = ($metric_type_config === 'time');
            $mode = null;
            $daily = null;
            $weekly = null;
            $monthly = null;

            if ($is_time_metric) {
                // 🔧 อ่าน mode จาก $_POST['time_setting_mode'][$type]
                if (isset($_POST['time_setting_mode'][$type])) {
                    $mode = $_POST['time_setting_mode'][$type];
                    $mode = in_array($mode, ['team', 'individual']) ? $mode : 'team';
                } else {
                    $mode = 'team';
                }

                if ($mode === 'team') {
                    // 🔧 อ่านค่าจาก $_POST[$type][$key]['daily'] เป็นต้น
                    $daily_val = $_POST[$type][$key]['daily'] ?? '';
                    $weekly_val = $_POST[$type][$key]['weekly'] ?? '';
                    $monthly_val = $_POST[$type][$key]['monthly'] ?? '';

                    // แปลงเป็น INT หรือ NULL
                    $daily = ($daily_val === '' || $daily_val === null) ? null : (int)$daily_val;
                    $weekly = ($weekly_val === '' || $weekly_val === null) ? null : (int)$weekly_val;
                    $monthly = ($monthly_val === '' || $monthly_val === null) ? null : (int)$monthly_val;
                } else {
                    // mode = 'individual' -> ไม่มีค่าทีม
                    $daily = null;
                    $weekly = null;
                    $monthly = null;
                }
            } else {
                // สำหรับ metric ตัวเลข
                $daily_val = $_POST[$type][$key]['daily'] ?? '';
                $weekly_val = $_POST[$type][$key]['weekly'] ?? '';
                $monthly_val = $_POST[$type][$key]['monthly'] ?? '';

                // แปลงเป็น FLOAT หรือ NULL
                $daily = ($daily_val === '' || $daily_val === null) ? null : (float)$daily_val;
                $weekly = ($weekly_val === '' || $weekly_val === null) ? null : (float)$weekly_val;
                $monthly = ($monthly_val === '' || $monthly_val === null) ? null : (float)$monthly_val;
                $mode = null;
            }

            // 🔍 Debug
            error_log("Saving: type=$type, metric=$key, daily=$daily, weekly=$weekly, monthly=$monthly, mode=$mode");

            // Execute UPSERT
            $stmt->execute([
                ':team_id' => $team_id,
                ':scorecard_type' => $type,
                ':metric' => $key,
                ':daily' => $daily,
                ':weekly' => $weekly,
                ':monthly' => $monthly,
                ':mode' => $mode
            ]);
        }
    }

    $pdo->commit();
    $response = ['success' => true, 'message' => 'บันทึกค่ามาตรฐานทีมสำเร็จ'];

} catch (PDOException $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    error_log("DB Error save_team_standards: " . $e->getMessage());
    $response['error'] = 'เกิดข้อผิดพลาดฐานข้อมูล: ' . $e->getMessage();
} catch (Exception $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(400);
    error_log("Error save_team_standards: " . $e->getMessage());
    $response['error'] = $e->getMessage();
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
?>