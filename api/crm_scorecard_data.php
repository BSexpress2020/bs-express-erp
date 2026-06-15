<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/crm_scorecard_data.php

// เริ่ม Output Buffer ทันที เพื่อจับ output ทั้งหมด
ob_start();

// ตั้งค่า Error Reporting
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// กำหนด Content-Type เป็น JSON
header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'error' => 'An unknown server error occurred.'];

// ฟังก์ชันสำหรับส่ง JSON Response และจบการทำงาน
function sendJsonResponse($data, $statusCode = 200) {
    // ล้าง output buffer ที่อาจมี error/warning
    ob_clean();
    
    http_response_code($statusCode);
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
    // ส่ง output buffer และจบการทำงาน
    ob_end_flush();
    exit;
}

// ฟังก์ชันที่ทำงานเมื่อ Script จบ
register_shutdown_function(function() use (&$response) {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        if (!headers_sent()) {
            ob_clean();
            $response['error'] = 'เกิดข้อผิดพลาดร้ายแรงบนเซิร์ฟเวอร์: ' . $error['message'];
            $response['error_file'] = basename($error['file']);
            $response['error_line'] = $error['line'];
            sendJsonResponse($response, 500);
        }
    }
});

try {
    // โหลดไฟล์ที่จำเป็น
    require_once __DIR__ . '/../includes/db.php';
    require_once __DIR__ . '/../includes/functions.php';

    // ตรวจสอบว่ามี output ที่ไม่ต้องการหรือไม่
    $unwantedOutput = ob_get_contents();
    if (!empty(trim($unwantedOutput))) {
        error_log("Unwanted output detected in crm_scorecard_data.php: " . $unwantedOutput);
        ob_clean();
    }

    // ดึง Connection
    $pdo = getPDO();
    if (!$pdo instanceof PDO) {
        throw new Exception('ไม่สามารถเชื่อมต่อฐานข้อมูลได้');
    }

    // --- Get Parameters ---
    $period = $_GET['period'] ?? 'monthly';
    $team_id = $_GET['team_id'] ?? '';
    $contact_person = $_GET['contact_person'] ?? '';
    $date_from = $_GET['date_from'] ?? date('Y-m-01');
    $date_to = $_GET['date_to'] ?? date('Y-m-t');
    $eval_date_from = $_GET['eval_date_from'] ?? $date_from;
    $eval_date_to = $_GET['eval_date_to'] ?? $date_to;

    // ตรวจสอบ team_id
    if (empty($team_id)) {
        throw new Exception('กรุณาระบุทีม (team_id) เพื่อดูข้อมูล');
    }

    // กำหนดพารามิเตอร์วันที่
    $activity_date_from_param = $date_from;
    $activity_date_to_inclusive_param = $date_to;
    $eval_date_from_param = $eval_date_from . ' 00:00:00';
    $eval_date_to_inclusive_param = $eval_date_to . ' 23:59:59';
    $cutoff_date_3_months_param = (new DateTime())->modify('-3 months')->format('Y-m-d') . ' 00:00:00';

    // รายการสถานะที่ถือว่า "ตอบรับโปรโมชั่น"
    $promo_status_checklist = ['ตอบรับโปรโมชั่น'];

    // --- Step 1: Get team members ---
    $team_member_sql = "SELECT contact_name FROM prospect_customers WHERE team_id = :team_id AND contact_name IS NOT NULL AND contact_name != '' GROUP BY contact_name";
    $team_stmt = $pdo->prepare($team_member_sql);
    $team_stmt->execute(['team_id' => $team_id]);
    $team_members = $team_stmt->fetchAll(PDO::FETCH_COLUMN);
    $actual_total_members = count($team_members);
    if ($actual_total_members === 0) $actual_total_members = 1;

    $is_individual_view = !empty($contact_person);

    // --- Step 2: Get Team Standards ---
    $stmt_team_standards = $pdo->prepare("
        SELECT scorecard_type, metric, standard_daily, standard_weekly, standard_monthly, time_setting_mode
        FROM team_scorecard_standards
        WHERE team_id = ?
    ");
    $stmt_team_standards->execute([$team_id]);
    $team_standards_raw = $stmt_team_standards->fetchAll(PDO::FETCH_ASSOC);

    $team_standards = [];
    foreach ($team_standards_raw as $row) {
        $team_standards[$row['scorecard_type']][$row['metric']] = [
            'daily'   => $row['standard_daily'],
            'weekly'  => $row['standard_weekly'],
            'monthly' => $row['standard_monthly'],
            'mode'    => $row['time_setting_mode']
        ];
    }

    // --- Step 3: Get User-Specific Time Standards ---
    $user_time_standards = [];
    $user_time_standards_raw = [];

    if ($is_individual_view) {
        $stmt_user_time = $pdo->prepare("
            SELECT scorecard_type, contact_name, standard_daily, standard_weekly, standard_monthly
            FROM user_scorecard_standards
            WHERE team_id = ? AND contact_name = ?
        ");
        $stmt_user_time->execute([$team_id, $contact_person]);
        $user_time_standards_raw = $stmt_user_time->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt_user_time = $pdo->prepare("
            SELECT scorecard_type, contact_name, standard_daily, standard_weekly, standard_monthly
            FROM user_scorecard_standards
            WHERE team_id = ?
        ");
        $stmt_user_time->execute([$team_id]);
        $user_time_standards_raw = $stmt_user_time->fetchAll(PDO::FETCH_ASSOC);
    }

    foreach ($user_time_standards_raw as $row) {
        $user_time_standards[$row['scorecard_type']][$row['contact_name']] = [
            'daily'   => $row['standard_daily'],
            'weekly'  => $row['standard_weekly'],
            'monthly' => $row['standard_monthly']
        ];
    }

    // --- Default Standards ---
    $default_standards = [
        'new_customer' => [
            'sales'    => ['daily' => 1250, 'weekly' => 7500, 'monthly' => 30000],
            'time'     => ['daily' => 5400, 'weekly' => 32400, 'monthly' => 140400],
            'contacts' => ['daily' => 115.38, 'weekly' => 692.31, 'monthly' => 3000],
            'results'  => ['daily' => 1.15, 'weekly' => 6.92, 'monthly' => 30]
        ],
        'existing_customer' => [
            'sales'      => ['daily' => 13197.23, 'weekly' => 92380.60, 'monthly' => 400000],
            'time'       => ['daily' => 1800, 'weekly' => 10800, 'monthly' => 54000],
            'contacts'   => ['daily' => 3, 'weekly' => 9, 'monthly' => 75],
            'promo_resp' => ['daily' => 3, 'weekly' => 9, 'monthly' => 75]
        ],
        'satisfaction' => [
            'score'       => ['daily' => 5, 'weekly' => 5, 'monthly' => 5],
            'time'        => ['daily' => 162, 'weekly' => 817, 'monthly' => 3600],
            'contacts'    => ['daily' => 0.91, 'weekly' => 4.55, 'monthly' => 20],
            'respondents' => ['daily' => 0.45, 'weekly' => 2.27, 'monthly' => 10]
        ]
    ];

    // --- $get_standard Function ---
    $get_standard = function($type, $metric) use ($team_standards, $user_time_standards, $default_standards, $is_individual_view, $contact_person) {
        $is_time_metric = ($metric === 'time');
        $mode = $team_standards[$type][$metric]['mode'] ?? 'team';

        if (!$is_time_metric) {
            if (isset($team_standards[$type][$metric])) {
                return $team_standards[$type][$metric];
            }
            return $default_standards[$type][$metric] ?? ['daily' => 0, 'weekly' => 0, 'monthly' => 0];
        }

        if ($is_individual_view) {
            if ($mode === 'individual' && isset($user_time_standards[$type][$contact_person])) {
                return $user_time_standards[$type][$contact_person];
            }
            if (isset($team_standards[$type][$metric])) {
                return $team_standards[$type][$metric];
            }
            return $default_standards[$type][$metric] ?? ['daily' => 0, 'weekly' => 0, 'monthly' => 0];
        }

        if ($mode === 'individual') {
            $summed_standards = ['daily' => 0, 'weekly' => 0, 'monthly' => 0];
            if (isset($user_time_standards[$type])) {
                foreach ($user_time_standards[$type] as $user_data) {
                    $summed_standards['daily']   += (float)($user_data['daily'] ?? 0);
                    $summed_standards['weekly']  += (float)($user_data['weekly'] ?? 0);
                    $summed_standards['monthly'] += (float)($user_data['monthly'] ?? 0);
                }
            }
            return $summed_standards;
        }

        if (isset($team_standards[$type][$metric])) {
            return $team_standards[$type][$metric];
        }

        return $default_standards[$type][$metric] ?? ['daily' => 0, 'weekly' => 0, 'monthly' => 0];
    };

    // --- Divisor/Multiplier ---
    $divisor_for_standards = $is_individual_view ? $actual_total_members : 1;

    // --- Base Parameters ---
    $base_params = [
        'team_id' => $team_id,
        'activity_date_from' => $activity_date_from_param,
        'activity_date_to_inclusive' => $activity_date_to_inclusive_param,
    ];
    $sql_contact_filter = '';
    if ($is_individual_view) {
        $sql_contact_filter = " AND pc.contact_name = :contact_person";
        $base_params['contact_person'] = $contact_person;
    }

    $base_params_sales = [
        'team_id' => $team_id,
        'activity_date_from' => $activity_date_from_param,
        'activity_date_to_inclusive' => $activity_date_to_inclusive_param,
        'cutoff_date_3_months' => $cutoff_date_3_months_param
    ];
    $sql_contact_filter_sales = '';
    if ($is_individual_view) {
        $sql_contact_filter_sales = " AND so.caretaker = :contact_person";
        $base_params_sales['contact_person'] = $contact_person;
    }

    // --- Helper Functions ---
    $calculateScore = function($actual_total, $standard_for_period) {
        return $standard_for_period > 0 ? ($actual_total / $standard_for_period) * 100 : 0;
    };

    $get_time_multiplier = function($type, $metric) use ($team_standards, $is_individual_view, $actual_total_members) {
        if ($is_individual_view) {
            return 1;
        }
        $mode = $team_standards[$type][$metric]['mode'] ?? 'team';
        return ($mode === 'team') ? $actual_total_members : 1;
    };

    // ==========================================================
    // SCORECARD 1: NEW CUSTOMERS
    // ==========================================================

    $sql_new_cust = "
        SELECT
            SUM(pf.contact_duration_seconds) as total_duration_seconds,
            COUNT(pf.id) as total_contact_count,
            COUNT(CASE WHEN pf.followup_status = 'ส่งจริง' THEN pf.id ELSE NULL END) as total_results_count
        FROM prospect_followups pf
        JOIN prospect_customers pc ON pf.prospect_id = pc.id
        WHERE pc.team_id = :team_id {$sql_contact_filter}
        AND DATE(pf.followup_date) >= :activity_date_from AND DATE(pf.followup_date) <= :activity_date_to_inclusive
        AND pc.customer_type = 'New'
    ";
    $stmt_new = $pdo->prepare($sql_new_cust);
    $stmt_new->execute($base_params);
    $rawDataNew = $stmt_new->fetch(PDO::FETCH_ASSOC);

    $sql_new_sales = "
        SELECT COALESCE(SUM(so.shipping_cost), 0) as total_sales
        FROM sales_orders so
        JOIN customers c ON so.customer_id = c.id
        WHERE so.team_id = :team_id {$sql_contact_filter_sales}
        AND DATE(so.order_date) >= :activity_date_from AND DATE(so.order_date) <= :activity_date_to_inclusive
        AND c.entry_date >= :cutoff_date_3_months
    ";
    $stmt_new_sales = $pdo->prepare($sql_new_sales);
    $stmt_new_sales->execute($base_params_sales);
    $rawDataNewSales = $stmt_new_sales->fetch(PDO::FETCH_ASSOC);
    
    $rawDataNew['total_sales'] = $rawDataNewSales['total_sales'] ?? 0;

    $base_standards_new = [
        'sales'    => $get_standard('new_customer', 'sales'),
        'time'     => $get_standard('new_customer', 'time'),
        'contacts' => $get_standard('new_customer', 'contacts'),
        'results'  => $get_standard('new_customer', 'results')
    ];

    $multiplier_for_time_new = $get_time_multiplier('new_customer', 'time');

    $new_customer_scorecard = [
        'period' => $period,
        'rows' => [
            [
                'score_card' => 'ยอดขาย',
                'standards' => [
                    'daily'   => ($base_standards_new['sales']['daily'] ?? 0) / $divisor_for_standards,
                    'weekly'  => ($base_standards_new['sales']['weekly'] ?? 0) / $divisor_for_standards,
                    'monthly' => ($base_standards_new['sales']['monthly'] ?? 0) / $divisor_for_standards
                ],
                'actual_values' => ['total' => (float)($rawDataNew['total_sales'] ?? 0)],
                'score' => $calculateScore(
                    (float)($rawDataNew['total_sales'] ?? 0),
                    ($base_standards_new['sales'][$period] ?? 0) / $divisor_for_standards
                ),
                'calculation_details' => [
                    'base_standards' => $base_standards_new['sales'],
                    'member_count'   => $divisor_for_standards,
                    'operator'       => '/'
                ]
            ],
            [
                'score_card' => 'เวลาที่ใช้',
                'standards' => [
                    'daily'   => (($base_standards_new['time']['daily'] ?? 0) / 3600) * $multiplier_for_time_new,
                    'weekly'  => (($base_standards_new['time']['weekly'] ?? 0) / 3600) * $multiplier_for_time_new,
                    'monthly' => (($base_standards_new['time']['monthly'] ?? 0) / 3600) * $multiplier_for_time_new
                ],
                'actual_values' => [
                    'total' => ($rawDataNew['total_duration_seconds'] ?? 0) / 3600
                ],
                'score' => $calculateScore(
                    ($rawDataNew['total_duration_seconds'] ?? 0) / 3600,
                    ((($base_standards_new['time'][$period] ?? 0) / 3600) * $multiplier_for_time_new)
                ),
                'calculation_details' => [
                    'base_standards' => [
                        'daily' => ($base_standards_new['time']['daily'] ?? 0) / 3600,
                        'weekly' => ($base_standards_new['time']['weekly'] ?? 0) / 3600,
                        'monthly' => ($base_standards_new['time']['monthly'] ?? 0) / 3600
                    ],
                    'member_count'   => $multiplier_for_time_new,
                    'operator'       => '*'
                ]
            ],
            [
                'score_card' => 'จำนวนการติดต่อ',
                'standards' => [
                    'daily'   => ($base_standards_new['contacts']['daily'] ?? 0) / $divisor_for_standards,
                    'weekly'  => ($base_standards_new['contacts']['weekly'] ?? 0) / $divisor_for_standards,
                    'monthly' => ($base_standards_new['contacts']['monthly'] ?? 0) / $divisor_for_standards
                ],
                'actual_values' => [
                    'total' => (int)($rawDataNew['total_contact_count'] ?? 0)
                ],
                'score' => $calculateScore(
                    (int)($rawDataNew['total_contact_count'] ?? 0),
                    ($base_standards_new['contacts'][$period] ?? 0) / $divisor_for_standards
                ),
                'calculation_details' => [
                    'base_standards' => $base_standards_new['contacts'],
                    'member_count'   => $divisor_for_standards,
                    'operator'       => '/'
                ]
            ],
            [
                'score_card' => 'ผลลัพธ์',
                'standards' => [
                    'daily'   => ($base_standards_new['results']['daily'] ?? 0) / $divisor_for_standards,
                    'weekly'  => ($base_standards_new['results']['weekly'] ?? 0) / $divisor_for_standards,
                    'monthly' => ($base_standards_new['results']['monthly'] ?? 0) / $divisor_for_standards
                ],
                'actual_values' => [
                    'total' => (int)($rawDataNew['total_results_count'] ?? 0)
                ],
                'score' => $calculateScore(
                    (int)($rawDataNew['total_results_count'] ?? 0),
                    ($base_standards_new['results'][$period] ?? 0) / $divisor_for_standards
                ),
                'calculation_details' => [
                    'base_standards' => $base_standards_new['results'],
                    'member_count'   => $divisor_for_standards,
                    'operator'       => '/'
                ]
            ]
        ]
    ];

    // ==========================================================
    // SCORECARD 2: EXISTING CUSTOMERS
    // ==========================================================
    
    $placeholders = implode(',', array_fill(0, count($promo_status_checklist), '?'));

    $sql_existing_cust = "
        SELECT
            SUM(pf.contact_duration_seconds) as total_duration_seconds,
            COUNT(pf.id) as total_contact_count,
            COUNT(DISTINCT CASE WHEN pf.followup_status IN ($placeholders) THEN pf.prospect_id ELSE NULL END) as total_promo_responses
        FROM prospect_followups pf
        JOIN prospect_customers pc ON pf.prospect_id = pc.id
        WHERE pc.team_id = :team_id {$sql_contact_filter}
        AND DATE(pf.followup_date) >= :activity_date_from AND DATE(pf.followup_date) <= :activity_date_to_inclusive
        AND pc.customer_type != 'New'
    ";
    $stmt_existing = $pdo->prepare($sql_existing_cust);
    
    $execute_params_existing = $base_params;
    foreach ($promo_status_checklist as $value) {
        $execute_params_existing[] = $value;
    }

    $stmt_existing->execute($execute_params_existing);
    $rawDataExisting = $stmt_existing->fetch(PDO::FETCH_ASSOC);

    $sql_existing_sales = "
        SELECT COALESCE(SUM(so.shipping_cost), 0) as total_sales
        FROM sales_orders so
        JOIN customers c ON so.customer_id = c.id
        WHERE so.team_id = :team_id {$sql_contact_filter_sales}
        AND DATE(so.order_date) >= :activity_date_from AND DATE(so.order_date) <= :activity_date_to_inclusive
        AND c.entry_date < :cutoff_date_3_months
    ";
    $stmt_existing_sales = $pdo->prepare($sql_existing_sales);
    $stmt_existing_sales->execute($base_params_sales);
    $rawDataExistingSales = $stmt_existing_sales->fetch(PDO::FETCH_ASSOC);
    
    $rawDataExisting['total_sales'] = $rawDataExistingSales['total_sales'] ?? 0;

    $base_standards_existing = [
        'sales'      => $get_standard('existing_customer', 'sales'),
        'time'       => $get_standard('existing_customer', 'time'),
        'contacts'   => $get_standard('existing_customer', 'contacts'),
        'promo_resp' => $get_standard('existing_customer', 'promo_resp')
    ];

    $multiplier_for_time_existing = $get_time_multiplier('existing_customer', 'time');

    $existing_customer_scorecard = [
        'period' => $period,
        'rows' => [
            [
                'score_card' => 'ยอดขาย',
                'standards' => [
                    'daily'   => ($base_standards_existing['sales']['daily'] ?? 0) / $divisor_for_standards,
                    'weekly'  => ($base_standards_existing['sales']['weekly'] ?? 0) / $divisor_for_standards,
                    'monthly' => ($base_standards_existing['sales']['monthly'] ?? 0) / $divisor_for_standards
                ],
                'actual_values' => ['total' => (float)($rawDataExisting['total_sales'] ?? 0)],
                'score' => $calculateScore(
                    (float)($rawDataExisting['total_sales'] ?? 0),
                    ($base_standards_existing['sales'][$period] ?? 0) / $divisor_for_standards
                ),
                'calculation_details' => [
                    'base_standards' => $base_standards_existing['sales'],
                    'member_count'   => $divisor_for_standards,
                    'operator'       => '/'
                ]
            ],
            [
                'score_card' => 'เวลาที่ใช้',
                'standards' => [
                    'daily'   => (($base_standards_existing['time']['daily'] ?? 0) / 3600) * $multiplier_for_time_existing,
                    'weekly'  => (($base_standards_existing['time']['weekly'] ?? 0) / 3600) * $multiplier_for_time_existing,
                    'monthly' => (($base_standards_existing['time']['monthly'] ?? 0) / 3600) * $multiplier_for_time_existing
                ],
                'actual_values' => [
                    'total' => ($rawDataExisting['total_duration_seconds'] ?? 0) / 3600
                ],
                'score' => $calculateScore(
                    ($rawDataExisting['total_duration_seconds'] ?? 0) / 3600,
                    ((($base_standards_existing['time'][$period] ?? 0) / 3600) * $multiplier_for_time_existing)
                ),
                'calculation_details' => [
                    'base_standards' => [
                        'daily' => ($base_standards_existing['time']['daily'] ?? 0) / 3600,
                        'weekly' => ($base_standards_existing['time']['weekly'] ?? 0) / 3600,
                        'monthly' => ($base_standards_existing['time']['monthly'] ?? 0) / 3600
                    ],
                    'member_count'   => $multiplier_for_time_existing,
                    'operator'       => '*'
                ]
            ],
            [
                'score_card' => 'จำนวนการติดต่อ',
                'standards' => [
                    'daily'   => ($base_standards_existing['contacts']['daily'] ?? 0) / $divisor_for_standards,
                    'weekly'  => ($base_standards_existing['contacts']['weekly'] ?? 0) / $divisor_for_standards,
                    'monthly' => ($base_standards_existing['contacts']['monthly'] ?? 0) / $divisor_for_standards
                ],
                'actual_values' => [
                    'total' => (int)($rawDataExisting['total_contact_count'] ?? 0)
                ],
                'score' => $calculateScore(
                    (int)($rawDataExisting['total_contact_count'] ?? 0),
                    ($base_standards_existing['contacts'][$period] ?? 0) / $divisor_for_standards
                ),
                'calculation_details' => [
                    'base_standards' => $base_standards_existing['contacts'],
                    'member_count'   => $divisor_for_standards,
                    'operator'       => '/'
                ]
            ],
            [
                'score_card' => 'จำนวนลูกค้าตอบรับโปรโมชั่น',
                'standards' => [
                    'daily'   => ($base_standards_existing['promo_resp']['daily'] ?? 0) / $divisor_for_standards,
                    'weekly'  => ($base_standards_existing['promo_resp']['weekly'] ?? 0) / $divisor_for_standards,
                    'monthly' => ($base_standards_existing['promo_resp']['monthly'] ?? 0) / $divisor_for_standards
                ],
                'actual_values' => [
                    'total' => (int)($rawDataExisting['total_promo_responses'] ?? 0)
                ],
                'score' => $calculateScore(
                    (int)($rawDataExisting['total_promo_responses'] ?? 0),
                    ($base_standards_existing['promo_resp'][$period] ?? 0) / $divisor_for_standards
                ),
                'calculation_details' => [
                    'base_standards' => $base_standards_existing['promo_resp'],
                    'member_count'   => $divisor_for_standards,
                    'operator'       => '/'
                ]
            ]
        ]
    ];

    // ==========================================================
    // SCORECARD 3: SATISFACTION
    // ==========================================================
    
    $eval_params = [
        'team_id' => $team_id,
        'eval_date_from' => $eval_date_from_param,
        'eval_date_to_inclusive' => $eval_date_to_inclusive_param
    ];
    if ($is_individual_view) {
        $eval_params['contact_person'] = $contact_person;
    }

    $sql_satisfaction = "
        SELECT
            COUNT(DISTINCT ce.id) as total_respondents,
            AVG(
                (
                    COALESCE(ce.score_billing, 0) + COALESCE(ce.score_tracking, 0) + COALESCE(ce.score_shipping_cost, 0) +
                    COALESCE(ce.score_routing, 0) + COALESCE(ce.score_pickup, 0) + COALESCE(ce.score_claims, 0) +
                    COALESCE(ce.score_delivery_issue, 0)
                ) / NULLIF(
                    (CASE WHEN ce.score_billing > 0 THEN 1 ELSE 0 END) + (CASE WHEN ce.score_tracking > 0 THEN 1 ELSE 0 END) +
                    (CASE WHEN ce.score_shipping_cost > 0 THEN 1 ELSE 0 END) + (CASE WHEN ce.score_routing > 0 THEN 1 ELSE 0 END) +
                    (CASE WHEN ce.score_pickup > 0 THEN 1 ELSE 0 END) + (CASE WHEN ce.score_claims > 0 THEN 1 ELSE 0 END) +
                    (CASE WHEN ce.score_delivery_issue > 0 THEN 1 ELSE 0 END), 0
                )
            ) as average_score
        FROM service_evaluations ce
        JOIN prospect_customers pc ON ce.prospect_id = pc.id
        WHERE pc.team_id = :team_id {$sql_contact_filter}
        AND ce.evaluation_date >= :eval_date_from AND ce.evaluation_date <= :eval_date_to_inclusive
    ";
    $stmt_satisfaction = $pdo->prepare($sql_satisfaction);
    $stmt_satisfaction->execute($eval_params);
    $rawDataSatisfaction = $stmt_satisfaction->fetch(PDO::FETCH_ASSOC);

    $eval_contact_status_list = ['ติดต่อประเมินผล', 'ส่ง Link ประเมิน'];
    $eval_placeholders = implode(',', array_fill(0, count($eval_contact_status_list), '?'));

    $sql_eval_activity = "
        SELECT
            SUM(pf.contact_duration_seconds) as total_eval_duration_seconds,
            COUNT(pf.id) as total_eval_contact_count
        FROM prospect_followups pf
        JOIN prospect_customers pc ON pf.prospect_id = pc.id
        WHERE pc.team_id = :team_id {$sql_contact_filter}
        AND pf.followup_date >= :eval_date_from
        AND pf.followup_date <= :eval_date_to_inclusive
        AND pf.followup_status IN ($eval_placeholders)
    ";

    $stmt_eval_activity = $pdo->prepare($sql_eval_activity);
    
    $eval_activity_params = $eval_params;
    foreach ($eval_contact_status_list as $value) {
        $eval_activity_params[] = $value;
    }

    $stmt_eval_activity->execute($eval_activity_params);
    $rawDataEvalActivity = $stmt_eval_activity->fetch(PDO::FETCH_ASSOC);

    $base_standards_satisfaction = [
        'score'       => $get_standard('satisfaction', 'score'),
        'time'        => $get_standard('satisfaction', 'time'),
        'contacts'    => $get_standard('satisfaction', 'contacts'),
        'respondents' => $get_standard('satisfaction', 'respondents')
    ];

    $multiplier_for_time_satisfaction = $get_time_multiplier('satisfaction', 'time');

    $satisfaction_scorecard = [
        'period' => $period,
        'rows' => [
            [
                'score_card' => 'คะแนนประเมิน',
                'standards' => $base_standards_satisfaction['score'],
                'actual_values' => [
                    'total' => (float)($rawDataSatisfaction['average_score'] ?? 0)
                ],
                'score' => $calculateScore(
                    (float)($rawDataSatisfaction['average_score'] ?? 0),
                    ($base_standards_satisfaction['score'][$period] ?? 5)
                ),
                'calculation_details' => [
                    'base_standards' => $base_standards_satisfaction['score'],
                    'member_count'   => 1,
                    'operator'       => '/'
                ]
            ],
            [
                'score_card' => 'เวลาที่ใช้',
                'standards' => [
                    'daily'   => (($base_standards_satisfaction['time']['daily'] ?? 0) / 3600) * $multiplier_for_time_satisfaction,
                    'weekly'  => (($base_standards_satisfaction['time']['weekly'] ?? 0) / 3600) * $multiplier_for_time_satisfaction,
                    'monthly' => (($base_standards_satisfaction['time']['monthly'] ?? 0) / 3600) * $multiplier_for_time_satisfaction
                ],
                'actual_values' => ['total' => ($rawDataEvalActivity['total_eval_duration_seconds'] ?? 0) / 3600],
                'score' => $calculateScore(
                    ($rawDataEvalActivity['total_eval_duration_seconds'] ?? 0) / 3600,
                    ((($base_standards_satisfaction['time'][$period] ?? 0) / 3600) * $multiplier_for_time_satisfaction)
                ),
                'calculation_details' => [
                    'base_standards' => [
                        'daily' => ($base_standards_satisfaction['time']['daily'] ?? 0) / 3600,
                        'weekly' => ($base_standards_satisfaction['time']['weekly'] ?? 0) / 3600,
                        'monthly' => ($base_standards_satisfaction['time']['monthly'] ?? 0) / 3600
                    ],
                    'member_count'   => $multiplier_for_time_satisfaction,
                    'operator'       => '*'
                ]
            ],
            [
                'score_card' => 'จำนวนการติดต่อ',
                'standards' => [
                    'daily'   => ($base_standards_satisfaction['contacts']['daily'] ?? 0) / $divisor_for_standards,
                    'weekly'  => ($base_standards_satisfaction['contacts']['weekly'] ?? 0) / $divisor_for_standards,
                    'monthly' => ($base_standards_satisfaction['contacts']['monthly'] ?? 0) / $divisor_for_standards
                ],
                'actual_values' => ['total' => (int)($rawDataEvalActivity['total_eval_contact_count'] ?? 0)],
                'score' => $calculateScore(
                    (int)($rawDataEvalActivity['total_eval_contact_count'] ?? 0),
                    ($base_standards_satisfaction['contacts'][$period] ?? 0) / $divisor_for_standards
                ),
                'calculation_details' => [
                    'base_standards' => $base_standards_satisfaction['contacts'],
                    'member_count'   => $divisor_for_standards,
                    'operator'       => '/'
                ]
            ],
            [
                'score_card' => 'จำนวนผู้ตอบแบบประเมิน',
                'standards' => [
                    'daily'   => ($base_standards_satisfaction['respondents']['daily'] ?? 0) / $divisor_for_standards,
                    'weekly'  => ($base_standards_satisfaction['respondents']['weekly'] ?? 0) / $divisor_for_standards,
                    'monthly' => ($base_standards_satisfaction['respondents']['monthly'] ?? 0) / $divisor_for_standards
                ],
                'actual_values' => [
                    'total' => (int)($rawDataSatisfaction['total_respondents'] ?? 0)
                ],
                'score' => $calculateScore(
                    (int)($rawDataSatisfaction['total_respondents'] ?? 0),
                    ($base_standards_satisfaction['respondents'][$period] ?? 0) / $divisor_for_standards
                ),
                'calculation_details' => [
                    'base_standards' => $base_standards_satisfaction['respondents'],
                    'member_count'   => $divisor_for_standards,
                    'operator'       => '/'
                ]
            ]
        ]
    ];

    // --- Final Response ---
    $response['success'] = true;
    $response['data'] = [
        'new_customer_scorecard'      => $new_customer_scorecard,
        'existing_customer_scorecard' => $existing_customer_scorecard,
        'satisfaction_scorecard'      => $satisfaction_scorecard,
    ];
    unset($response['error']);
    
    sendJsonResponse($response, 200);

} catch (PDOException $e) {
    error_log("Database Error in crm_scorecard_data.php: " . $e->getMessage());
    $response['error'] = 'เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล';
    $response['error_details'] = $e->getMessage();
    sendJsonResponse($response, 500);
    
} catch (Exception $e) {
    error_log("General Error in crm_scorecard_data.php: " . $e->getMessage());
    $response['error'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
    sendJsonResponse($response, 400);
}

// ถ้าถึงจุดนี้ แสดงว่ามีปัญหา
sendJsonResponse(['success' => false, 'error' => 'Unknown error occurred'], 500);
?>