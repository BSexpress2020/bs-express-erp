<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_customers_list.php
ini_set('display_errors', 1);
error_reporting(E_ALL);
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';

try {
    $pdo = getPDO();
    
    $isFollowupTab = isset($_GET['only_next_followup']) && $_GET['only_next_followup'] === '1';
    $isNoActivityTab = isset($_GET['no_activity']) && $_GET['no_activity'] === '1';
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 20;
    $offset = ($page - 1) * $limit;

    $followupJoinSql = "
        LEFT JOIN (
            SELECT
                f1.prospect_id,
                f1.followup_status   AS latest_status,
                f1.note              AS latest_note,
                f1.followup_date     AS latest_activity_date,
                f1.next_followup_date
            FROM prospect_followups f1
            JOIN (
                SELECT prospect_id, MAX(id) AS latest_id
                FROM prospect_followups
                GROUP BY prospect_id
            ) f2 ON f1.prospect_id = f2.prospect_id AND f1.id = f2.latest_id
        ) fd ON c.id = fd.prospect_id
    ";

    $params = [];
    $whereClauses = [];

    if ($isFollowupTab) {
        $whereClauses[] = "fd.next_followup_date IS NOT NULL AND fd.next_followup_date != ''";
    }
    if ($isNoActivityTab) {
        $whereClauses[] = "fd.latest_activity_date IS NULL";
    }
    
    // --- Filters ---
    if (!empty($_GET['search'])) {
        $whereClauses[] = "(c.name LIKE :searchTerm OR c.address LIKE :searchTerm OR c.province LIKE :searchTerm OR c.contact_name LIKE :searchTerm OR c.product_type LIKE :searchTerm)";
        $params[':searchTerm'] = '%' . ($_GET['search'] ?? '') . '%';
    }
    if (!empty($_GET['team_id'])) {
        $whereClauses[] = "c.team_id = :team_id";
        $params[':team_id'] = $_GET['team_id'];
    }
    if (!empty($_GET['contact_person'])) {
        $whereClauses[] = "c.contact_name = :contact_person";
        $params[':contact_person'] = $_GET['contact_person'];
    }
    if (!empty($_GET['date_from'])) {
        $whereClauses[] = "date(c.created_at) >= :date_from";
        $params[':date_from'] = $_GET['date_from'];
    }
    if (!empty($_GET['date_to'])) {
        $whereClauses[] = "date(c.created_at) <= :date_to";
        $params[':date_to'] = $_GET['date_to'];
    }
    if (!empty($_GET['status'])) {
        $status = $_GET['status'];
        if ($status === '-') {
            $whereClauses[] = "fd.latest_status IS NULL";
        } else if ($status === 'รอดำเนินการ') {
             $whereClauses[] = "(fd.latest_status IS NOT NULL AND fd.latest_status NOT IN ('ไม่สนใจ', 'ส่งจริง', 'เปิดใช้งาน'))";
        } else {
            $whereClauses[] = "fd.latest_status = :status";
            $params[':status'] = $status;
        }
    }
    if (!empty($_GET['activity_date_from'])) {
        $whereClauses[] = "date(fd.latest_activity_date) >= :activity_date_from";
        $params[':activity_date_from'] = $_GET['activity_date_from'];
    }
    if (!empty($_GET['activity_date_to'])) {
        $whereClauses[] = "date(fd.latest_activity_date) <= :activity_date_to";
        $params[':activity_date_to'] = $_GET['activity_date_to'];
    }
    
    if (!empty($_GET['customer_type'])) {
        $customer_type = $_GET['customer_type'];
        // This sub-query logic ensures the 3-month rule is applied before filtering
        $whereClauses[] = "
            (CASE
                WHEN c.customer_type = 'New' AND DATE(c.created_at, '+3 months') < DATE('now', 'localtime')
                THEN 'Old'
                ELSE c.customer_type
            END) = :customer_type
        ";
        $params[':customer_type'] = $customer_type;
    }

    $whereSql = !empty($whereClauses) ? " WHERE " . implode(" AND ", $whereClauses) : "";

    // Count Query
    $countSql = "SELECT COUNT(c.id) 
                 FROM prospect_customers c 
                 LEFT JOIN prospect_teams t ON c.team_id = t.id 
                 {$followupJoinSql} 
                 {$whereSql}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalRecords = $countStmt->fetchColumn();

    // Data Query
    $allowed_sort_columns = [
        'company_name' => 'c.name', 'product_type' => 'c.product_type', 'team_name' => 't.name',
        'contact_person' => 'c.contact_name', 'province' => 'c.province', 'created_at' => 'c.created_at',
        'latest_activity_date' => 'fd.latest_activity_date', 'latest_status' => 'fd.latest_status',
        'next_followup_date' => 'fd.next_followup_date', 'customer_type' => 'effective_customer_type'
    ];
    $sort_by = $allowed_sort_columns[$_GET['sort_by'] ?? ''] ?? ($isFollowupTab ? "fd.next_followup_date" : "fd.latest_activity_date");
    $sort_order = isset($_GET['sort_order']) && in_array(strtoupper($_GET['sort_order']), ['ASC', 'DESC']) ? strtoupper($_GET['sort_order']) : ($isFollowupTab ? "ASC" : "DESC");
    $orderByClause = "ORDER BY {$sort_by} {$sort_order}, c.id DESC";

    $dataSql = "SELECT 
                    c.id, c.name, c.contact_name, c.address, c.province, c.phone, c.line_id, c.website, c.note, c.team_id, c.created_at,
                    c.product_type, c.product_details,
                    t.name as team_name, 
                    fd.latest_status, fd.latest_note, fd.latest_activity_date, fd.next_followup_date,
                    c.customer_type,
                    (CASE
                        WHEN c.customer_type = 'New' AND DATE(c.created_at, '+3 months') < DATE('now', 'localtime')
                        THEN 'Old'
                        ELSE c.customer_type
                    END) AS effective_customer_type
                FROM prospect_customers c 
                LEFT JOIN prospect_teams t ON c.team_id = t.id 
                {$followupJoinSql} 
                {$whereSql} 
                {$orderByClause} 
                LIMIT :limit OFFSET :offset";
    
    $dataStmt = $pdo->prepare($dataSql);
    foreach ($params as $key => &$val) {
        $dataStmt->bindParam($key, $val);
    }
    $dataStmt->bindParam(':limit', $limit, PDO::PARAM_INT);
    $dataStmt->bindParam(':offset', $offset, PDO::PARAM_INT);
    $dataStmt->execute();
    $customers = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true, 
        'data' => $customers,
        'totalRecords' => (int)$totalRecords
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Caught Exception: ' . $e->getMessage()]);
}
?>

