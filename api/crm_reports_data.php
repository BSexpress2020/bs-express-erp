<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/crm_reports_data.php

// For debugging: Uncomment these lines to see the exact PHP error
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

require_once dirname(__DIR__) . '/includes/classes/Database.php';
require_once dirname(__DIR__) . '/includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
    exit;
}

header('Content-Type: application/json');

try {
    $db = Database::getInstance();
    $pdo = $db->getConnection();

    if (!$pdo) {
        throw new Exception("ไม่สามารถเชื่อมต่อฐานข้อมูลได้");
    }

    $section = $_GET['section'] ?? 'overview';

    // --- Build Filter Conditions ---

    $base_params = [];
    $base_where_clauses = [];
    if (!empty($_GET['team_id'])) {
        $base_where_clauses[] = "pc.team_id = ?";
        $base_params[] = $_GET['team_id'];
    }
    if (!empty($_GET['contact_person'])) {
        $base_where_clauses[] = "pc.contact_name = ?";
        $base_params[] = $_GET['contact_person'];
    }
    $base_where_sql = count($base_where_clauses) > 0 ? ' AND ' . implode(' AND ', $base_where_clauses) : '';

    // [ปรับปรุง] 2. Customer creation date filters (Avoid DATE() function)
    $customer_date_params = [];
    $customer_date_clauses = [];
    if (!empty($_GET['date_from'])) { 
        $customer_date_clauses[] = "pc.created_at >= ?"; // 'Y-m-d' is treated as 'Y-m-d 00:00:00'
        $customer_date_params[] = $_GET['date_from']; 
    }
    if (!empty($_GET['date_to'])) { 
        $customer_date_clauses[] = "pc.created_at < ?"; // Use '<' for upper bound
        // Add 1 day to the 'date_to' to get a non-inclusive 'YYYY-MM-DD+1 00:00:00'
        $date_to_customer = date('Y-m-d', strtotime($_GET['date_to'] . ' +1 day'));
        $customer_date_params[] = $date_to_customer; 
    }
    $customer_where_sql = $base_where_sql . (count($customer_date_clauses) > 0 ? ' AND ' . implode(' AND ', $customer_date_clauses) : '');
    $customer_params = array_merge($base_params, $customer_date_params);
    
    // [ปรับปรุง] 3. Activity/Followup date filters (Avoid DATE() function)
    $activity_date_params = [];
    $activity_date_clauses = [];
    if (!empty($_GET['activity_date_from'])) { 
        $activity_date_clauses[] = "pf.followup_date >= ?"; 
        $activity_date_params[] = $_GET['activity_date_from']; 
    }
    if (!empty($_GET['activity_date_to'])) { 
        $activity_date_clauses[] = "pf.followup_date < ?"; // Use '<'
        $date_to_activity = date('Y-m-d', strtotime($_GET['activity_date_to'] . ' +1 day'));
        $activity_date_params[] = $date_to_activity;
    }
    $activity_where_sql = $base_where_sql . (count($activity_date_clauses) > 0 ? ' AND ' . implode(' AND ', $activity_date_clauses) : '');
    $activity_params = array_merge($base_params, $activity_date_params);

    // [ปรับปรุง] 4. Service Evaluation date filters (Avoid DATE() function)
    $eval_date_params = [];
    $eval_date_clauses = [];
    if (!empty($_GET['eval_date_from'])) { 
        $eval_date_clauses[] = "se.evaluation_date >= ?"; 
        $eval_date_params[] = $_GET['eval_date_from']; 
    }
    if (!empty($_GET['eval_date_to'])) { 
        $eval_date_clauses[] = "se.evaluation_date < ?"; // Use '<'
        $date_to_eval = date('Y-m-d', strtotime($_GET['eval_date_to'] . ' +1 day'));
        $eval_date_params[] = $date_to_eval;
    }
    $eval_where_sql = $base_where_sql . (count($eval_date_clauses) > 0 ? ' AND ' . implode(' AND ', $eval_date_clauses) : '');
    $eval_params = array_merge($base_params, $eval_date_params);


    $response = ['success' => true, 'data' => []];

    if ($section === 'overview') {
        
        // --- 1. Key Metrics (KPIs) [คงเดิม] ---
        // (KPIs ยังคงใช้ตัวกรองวันที่ของตัวเอง ซึ่งถูกต้องแล้ว)
        // Query 1: Customer Data
        $kpi_sql_cust = "
            SELECT
                COUNT(pc.id) as new_customers,
                SUM(CASE WHEN pc.status IN ('เปิดใช้งาน', 'ส่งจริง') THEN 1 ELSE 0 END) as converted_customers
            FROM prospect_customers pc
            WHERE 1=1 {$customer_where_sql}
        ";
        $stmt_kpi_cust = $pdo->prepare($kpi_sql_cust);
        $stmt_kpi_cust->execute($customer_params);
        $kpi_cust = $stmt_kpi_cust->fetch(PDO::FETCH_ASSOC);

        // Query 2: Activity Data
        $kpi_sql_act = "
            SELECT COUNT(pf.id) as total_activities
            FROM prospect_followups pf
            JOIN prospect_customers pc ON pf.prospect_id = pc.id
            WHERE 1=1 {$activity_where_sql}
        ";
        $stmt_kpi_act = $pdo->prepare($kpi_sql_act);
        $stmt_kpi_act->execute($activity_params);
        $kpi_act = $stmt_kpi_act->fetch(PDO::FETCH_ASSOC);

        // Query 3: Evaluation Data
        $avg_score_calculation = "
            AVG(
                (
                    IFNULL(score_billing, 0) + IFNULL(score_tracking, 0) + IFNULL(score_shipping_cost, 0) +
                    IFNULL(score_routing, 0) + IFNULL(score_pickup, 0) + IFNULL(score_claims, 0) +
                    IFNULL(score_delivery_issue, 0)
                ) /
                NULLIF(
                    (CASE WHEN score_billing IS NOT NULL THEN 1 ELSE 0 END +
                     CASE WHEN score_tracking IS NOT NULL THEN 1 ELSE 0 END +
                     CASE WHEN score_shipping_cost IS NOT NULL THEN 1 ELSE 0 END +
                     CASE WHEN score_routing IS NOT NULL THEN 1 ELSE 0 END +
                     CASE WHEN score_pickup IS NOT NULL THEN 1 ELSE 0 END +
                     CASE WHEN score_claims IS NOT NULL THEN 1 ELSE 0 END +
                     CASE WHEN score_delivery_issue IS NOT NULL THEN 1 ELSE 0 END),
                0)
            )
        ";
        $kpi_sql_eval = "
            SELECT {$avg_score_calculation} as avg_evaluation_score
            FROM service_evaluations se
            JOIN prospect_customers pc ON se.prospect_id = pc.id
            WHERE 1=1 {$eval_where_sql}
        ";
        $stmt_kpi_eval = $pdo->prepare($kpi_sql_eval);
        $stmt_kpi_eval->execute($eval_params);
        $kpi_eval = $stmt_kpi_eval->fetch(PDO::FETCH_ASSOC);

        $new_customers = (int)($kpi_cust['new_customers'] ?? 0);
        $converted_customers = (int)($kpi_cust['converted_customers'] ?? 0);
        
        $response['data']['keyMetrics'] = [
            'newCustomers' => $new_customers,
            'totalActivities' => (int)($kpi_act['total_activities'] ?? 0),
            'conversionRate' => ($new_customers > 0) ? round(($converted_customers / $new_customers) * 100, 1) : 0,
            'avgEvaluationScore' => $kpi_eval['avg_evaluation_score'] ? (float)$kpi_eval['avg_evaluation_score'] : null
        ];

        // --- 2. Staff Performance [ปรับปรุง] ---
        // เปลี่ยนมาใช้ $activity_where_sql (ตัวกรองวันที่กิจกรรม)
        $staff_sql = "
            SELECT
                pc.contact_name,
                COUNT(DISTINCT pf.prospect_id) as unique_customer_contacted,
                COUNT(pf.id) as activity_count
            FROM prospect_followups pf
            JOIN prospect_customers pc ON pf.prospect_id = pc.id
            WHERE 1=1 {$activity_where_sql} AND pc.contact_name IS NOT NULL AND pc.contact_name != ''
            GROUP BY pc.contact_name
            HAVING activity_count > 0
            ORDER BY unique_customer_contacted DESC, activity_count DESC
        ";
        $stmt_staff = $pdo->prepare($staff_sql);
        $stmt_staff->execute($activity_params); // ใช้ $activity_params
        $response['data']['staffPerformance'] = $stmt_staff->fetchAll(PDO::FETCH_ASSOC);


        // --- 3. Sales Funnel [ปรับปรุง] ---
        // เปลี่ยนมาใช้ $activity_where_sql (ตัวกรองวันที่กิจกรรม)
        $funnel_sql = "
            SELECT 
                COALESCE(pc.status, 'ยังไม่มีสถานะ') as status, 
                COUNT(DISTINCT pc.id) as count
            FROM prospect_customers pc
            JOIN prospect_followups pf ON pc.id = pf.prospect_id
            WHERE 1=1 {$activity_where_sql} 
              AND pc.status IS NOT NULL 
              AND pc.status NOT IN ('-', 'ยังไม่มีสถานะ', 'ไม่สนใจ', 'รอดำเนินการ')
            GROUP BY status
            ORDER BY 
                CASE status
                    WHEN 'นำเสนอ' THEN 1 WHEN 'ส่งเอกสาร' THEN 2 WHEN 'ส่งสัญญา' THEN 3
                    WHEN 'รับสัญญา' THEN 4 WHEN 'เทรนนิ่ง' THEN 5 WHEN 'เปิดใช้งาน' THEN 6
                    WHEN 'ส่งจริง' THEN 7 ELSE 8
                END
        ";
        $stmt_funnel = $pdo->prepare($funnel_sql);
        $stmt_funnel->execute($activity_params); // ใช้ $activity_params
        $response['data']['salesFunnel'] = $stmt_funnel->fetchAll(PDO::FETCH_ASSOC);

    } elseif ($section === 'customer') {

        // --- 4. Top Provinces ---
        $province_sql = "
            SELECT province, COUNT(*) as count
            FROM prospect_customers pc
            WHERE 1=1 {$customer_where_sql} AND province IS NOT NULL AND province != ''
            GROUP BY province ORDER BY count DESC LIMIT 10
        ";
        $stmt_province = $pdo->prepare($province_sql);
        $stmt_province->execute($customer_params);
        $response['data']['topProvinces'] = $stmt_province->fetchAll(PDO::FETCH_ASSOC);

        // --- 5. Top Promotions ---
        $promo_sql = "
            SELECT 
                cc.topic, 
                COUNT(ccs.customer_id) as interested_customers
            FROM customer_checklist_status ccs
            JOIN prospect_call_checklists cc ON ccs.checklist_id = cc.id
            JOIN prospect_customers pc ON ccs.customer_id = pc.id
            WHERE 1=1 {$customer_where_sql} AND ccs.is_checked = 1
            GROUP BY cc.topic
            ORDER BY interested_customers DESC
            LIMIT 5
        ";
        $stmt_promo = $pdo->prepare($promo_sql);
        $stmt_promo->execute($customer_params);
        $response['data']['topPromotions'] = $stmt_promo->fetchAll(PDO::FETCH_ASSOC);

        // --- 7. Stale Customers ---
        $stale_date = date('Y-m-d H:i:s', strtotime('-30 days'));
        $stale_params = array_merge($customer_params, [$stale_date]);
        $stale_sql = "
            SELECT
                pc.id, pc.name, pc.contact_name,
                latest_followups.last_activity as latest_activity_date,
                pt.name as team_name
            FROM prospect_customers pc
            LEFT JOIN prospect_teams pt ON pc.team_id = pt.id
            LEFT JOIN (
                SELECT 
                    prospect_id, 
                    MAX(followup_date) as last_activity
                FROM prospect_followups
                GROUP BY prospect_id
            ) as latest_followups ON pc.id = latest_followups.prospect_id
            WHERE (1=1 {$customer_where_sql})
                AND (latest_followups.last_activity IS NULL OR latest_followups.last_activity < ?)
                AND (pc.status IS NULL OR pc.status NOT IN ('เปิดใช้งาน', 'ส่งจริง', 'ไม่สนใจ'))
            ORDER BY latest_followups.last_activity ASC, pc.created_at ASC
        ";
        $stmt_stale = $pdo->prepare($stale_sql);
        $stmt_stale->execute($stale_params);
        $response['data']['staleCustomers'] = $stmt_stale->fetchAll(PDO::FETCH_ASSOC);

    } elseif ($section === 'service') {

        // --- 6. Evaluation Scores ---
        $eval_sql = "
            SELECT
                AVG(se.score_billing) as avg_billing, AVG(se.score_tracking) as avg_tracking,
                AVG(se.score_shipping_cost) as avg_shipping_cost, AVG(se.score_routing) as avg_routing,
                AVG(se.score_pickup) as avg_pickup, AVG(se.score_claims) as avg_claims,
                AVG(se.score_delivery_issue) as avg_delivery_issue
            FROM service_evaluations se
            JOIN prospect_customers pc ON se.prospect_id = pc.id
            WHERE 1=1 {$eval_where_sql}
        ";
        $stmt_eval = $pdo->prepare($eval_sql);
        $stmt_eval->execute($eval_params);
        $eval_scores = $stmt_eval->fetch(PDO::FETCH_ASSOC);
        $evaluation_topics = [
            'avg_billing' => 'การออกบิล', 'avg_tracking' => 'การติดตามสินค้า',
            'avg_shipping_cost' => 'การเช็คราคาค่าขนส่ง', 'avg_routing' => 'การเช็คเส้นทาง',
            'avg_pickup' => 'การเรียกรถเข้ารับ', 'avg_claims' => 'การร้องเรียนเคลม',
            'avg_delivery_issue' => 'แก้ไขปัญหาส่งช้า'
        ];
        $formatted_evals = [];
        if ($eval_scores) {
            foreach($evaluation_topics as $key => $label) {
                if (isset($eval_scores[$key])) {
                    $topic_key = str_replace('avg_', 'score_', $key);
                    $formatted_evals[] = [
                        'topic_key'   => $topic_key,
                        'topic_label' => $label,
                        'avg_score'   => (float)$eval_scores[$key]
                    ];
                }
            }
        }
        $response['data']['evaluationScores'] = $formatted_evals;

        // --- 8. Individual Evaluations ---
        $ind_eval_sql = "
            SELECT
                pc.name as prospect_name,
                se.*
            FROM service_evaluations se
            JOIN prospect_customers pc ON se.prospect_id = pc.id
            WHERE 1=1 {$eval_where_sql}
            ORDER BY se.evaluation_date DESC
        ";
        $stmt_ind_eval = $pdo->prepare($ind_eval_sql);
        $stmt_ind_eval->execute($eval_params);
        $response['data']['individualEvaluations'] = $stmt_ind_eval->fetchAll(PDO::FETCH_ASSOC);

        // --- 9. Staff Evaluation Summary ---
        $staff_eval_sql = "
            SELECT
                pc.contact_name,
                COUNT(se.id) as evaluation_count,
                AVG(se.score_billing) as avg_billing,
                AVG(se.score_tracking) as avg_tracking,
                AVG(se.score_shipping_cost) as avg_shipping_cost,
                AVG(se.score_routing) as avg_routing,
                AVG(se.score_pickup) as avg_pickup,
                AVG(se.score_claims) as avg_claims,
                AVG(se.score_delivery_issue) as avg_delivery_issue
            FROM service_evaluations se
            JOIN prospect_customers pc ON se.prospect_id = pc.id
            WHERE 1=1 {$eval_where_sql} AND pc.contact_name IS NOT NULL AND pc.contact_name != ''
            GROUP BY pc.contact_name
            ORDER BY pc.contact_name ASC
        ";
        $stmt_staff_eval = $pdo->prepare($staff_eval_sql);
        $stmt_staff_eval->execute($eval_params);
        $response['data']['staffEvaluationSummary'] = $stmt_staff_eval->fetchAll(PDO::FETCH_ASSOC);

    } elseif ($section === 'contactSummary') {

        // --- 10. Contact Summary ---
        $contact_summary_sql = "
            SELECT
                pt.name as team_name,
                pc.contact_name as staff_name,
                COUNT(DISTINCT pf.prospect_id) as unique_customer_contacts
            FROM prospect_followups pf
            JOIN prospect_customers pc ON pf.prospect_id = pc.id
            LEFT JOIN prospect_teams pt ON pc.team_id = pt.id
            WHERE 1=1 {$activity_where_sql} AND pc.contact_name IS NOT NULL AND pc.contact_name != ''
            GROUP BY pt.name, pc.contact_name
            ORDER BY pt.name, unique_customer_contacts DESC
        ";
        $stmt_contact_summary = $pdo->prepare($contact_summary_sql);
        $stmt_contact_summary->execute($activity_params);
        $raw_summary = $stmt_contact_summary->fetchAll(PDO::FETCH_ASSOC);
        
        $contact_summary_grouped = [];
        foreach ($raw_summary as $row) {
            $team_name = $row['team_name'] ?? 'ไม่ระบุทีม';
            if (!isset($contact_summary_grouped[$team_name])) {
                $contact_summary_grouped[$team_name] = [
                    'team_name' => $team_name,
                    'team_total' => 0,
                    'members' => []
                ];
            }
            $contact_summary_grouped[$team_name]['members'][] = [
                'staff_name' => $row['staff_name'],
                'unique_customer_contacts' => (int)$row['unique_customer_contacts']
            ];
            $contact_summary_grouped[$team_name]['team_total'] += (int)$row['unique_customer_contacts'];
        }

        usort($contact_summary_grouped, function($a, $b) {
            return $b['team_total'] <=> $a['team_total'];
        });

        $response['data']['contactSummary'] = array_values($contact_summary_grouped);
    }

    // --- Final Output ---
    echo json_encode($response);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Server error: ' . $e->getMessage(), 'trace' => $e->getTraceAsString()]);
}
?>

