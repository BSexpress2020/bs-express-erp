<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_customers_stats.php
header('Content-Type: application/json');
require_once __DIR__ . '/../includes/functions.php';

// เปิด Error reporting สำหรับการพัฒนา
ini_set('display_errors', 1);
error_reporting(E_ALL);

try {
    $pdo = getPDO();

    // --- ส่วนนี้จะคล้ายกับไฟล์ _list.php มาก ---
    // สร้าง SQL ส่วนกลางสำหรับ Join ข้อมูลกิจกรรมล่าสุด
    $followupJoinSql = "
        LEFT JOIN (
            SELECT
                f1.prospect_id,
                f1.followup_status AS latest_status,
                f1.followup_date AS latest_activity_date
            FROM
                prospect_followups f1
            JOIN (
                SELECT prospect_id, MAX(id) AS latest_id
                FROM prospect_followups
                GROUP BY prospect_id
            ) f2 ON f1.prospect_id = f2.prospect_id AND f1.id = f2.latest_id
        ) fd ON c.id = fd.prospect_id
    ";

    // --- สร้างเงื่อนไข WHERE จาก GET parameters ---
    $params = [];
    $whereClauses = [];
    $durationParams = []; // Params specifically for the duration query date range

    // ฟิลเตอร์ต่างๆ (คัดลอก Logic มาจากไฟล์ _list.php)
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
     if (!empty($_GET['customer_type'])) {
        $whereClauses[] = "c.customer_type = :customer_type";
        $params[':customer_type'] = $_GET['customer_type'];
    }
    if (!empty($_GET['date_from'])) {
        $whereClauses[] = "date(c.created_at) >= :date_from";
        $params[':date_from'] = $_GET['date_from'];
    }
    if (!empty($_GET['date_to'])) {
        $whereClauses[] = "date(c.created_at) <= :date_to";
        $params[':date_to'] = $_GET['date_to'];
    }
    // Status filter applies only to the main stats query based on latest status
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
    // Activity date filters apply to the main stats query (based on latest activity)
    // AND to the duration query (based on actual activity date)
    if (!empty($_GET['activity_date_from'])) {
        $whereClauses[] = "date(fd.latest_activity_date) >= :activity_date_from";
        $params[':activity_date_from'] = $_GET['activity_date_from'];
        $durationParams[':activity_date_from_pf'] = $_GET['activity_date_from']; // For duration query
    }
    if (!empty($_GET['activity_date_to'])) {
        $whereClauses[] = "date(fd.latest_activity_date) <= :activity_date_to";
        $params[':activity_date_to'] = $_GET['activity_date_to'];
        $durationParams[':activity_date_to_pf'] = $_GET['activity_date_to']; // For duration query
    }


    $whereSql = !empty($whereClauses) ? " WHERE " . implode(" AND ", $whereClauses) : "";

    // --- Query 1: ดึงสถิติการนับลูกค้า ---
    $sqlStats = "SELECT
                    COUNT(c.id) AS total,
                    SUM(CASE WHEN fd.latest_status IN ('เปิดใช้งาน', 'ส่งจริง', 'รับสัญญา', 'เทรนนิ่ง') THEN 1 ELSE 0 END) AS active,
                    SUM(CASE WHEN fd.latest_status NOT IN ('เปิดใช้งาน', 'ส่งจริง', 'ไม่สนใจ') OR fd.latest_status IS NULL THEN 1 ELSE 0 END) AS prospecting,
                    SUM(CASE WHEN fd.latest_status = 'ไม่สนใจ' THEN 1 ELSE 0 END) AS inactive
                FROM prospect_customers c
                {$followupJoinSql}
                {$whereSql}";

    $stmtStats = $pdo->prepare($sqlStats);
    $stmtStats->execute($params);
    $stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

    // ตรวจสอบให้แน่ใจว่าค่าไม่ใช่ NULL แต่เป็น 0
    $stats['total'] = (int)($stats['total'] ?? 0);
    $stats['active'] = (int)($stats['active'] ?? 0);
    $stats['prospecting'] = (int)($stats['prospecting'] ?? 0);
    $stats['inactive'] = (int)($stats['inactive'] ?? 0);

    // --- Query 2: คำนวณเวลารวมตามกรอง ---
    $totalDuration = 0;
    // Only calculate duration if activity dates are provided
    if (!empty($durationParams[':activity_date_from_pf']) || !empty($durationParams[':activity_date_to_pf'])) {

        // Build WHERE clause for duration query
        $durationWhereClauses = [];
        // Add activity date filters for prospect_followups (pf)
        if (!empty($durationParams[':activity_date_from_pf'])) {
            $durationWhereClauses[] = "date(pf.followup_date) >= :activity_date_from_pf";
        }
        if (!empty($durationParams[':activity_date_to_pf'])) {
            $durationWhereClauses[] = "date(pf.followup_date) <= :activity_date_to_pf";
        }

        // Add customer filters (from $whereClauses, but remove status/latest_activity_date specific ones)
        $customerFilterClauses = [];
        foreach ($whereClauses as $clause) {
            // Exclude clauses that rely on the 'fd' alias (latest activity)
            if (strpos($clause, 'fd.') === false) {
                 $customerFilterClauses[] = $clause;
            }
        }
         if (!empty($customerFilterClauses)) {
             $durationWhereClauses[] = "(" . implode(" AND ", $customerFilterClauses) . ")";
         }


        $durationWhereSql = !empty($durationWhereClauses) ? " WHERE " . implode(" AND ", $durationWhereClauses) : "";

        $sqlDuration = "SELECT SUM(pf.contact_duration_seconds) AS total_duration
                        FROM prospect_followups pf
                        JOIN prospect_customers c ON pf.prospect_id = c.id
                        {$durationWhereSql}";

        // Combine customer filter params and duration date params
        $allDurationParams = array_merge($params, $durationParams);
         // Remove params that were only for the latest activity join ('fd.') if they exist
        unset($allDurationParams[':status']);
        unset($allDurationParams[':activity_date_from']); // Use _pf version
        unset($allDurationParams[':activity_date_to']);   // Use _pf version


        $stmtDuration = $pdo->prepare($sqlDuration);
        $stmtDuration->execute($allDurationParams);
        $durationResult = $stmtDuration->fetch(PDO::FETCH_ASSOC);
        $totalDuration = (int)($durationResult['total_duration'] ?? 0);

    } else {
         // If no activity date filter, maybe calculate total duration for ALL activities of filtered customers?
         // Or just return 0 as it's "filtered duration"? Let's return 0 for now.
         $totalDuration = 0; // Or calculate without date filter if desired.
    }


    $stats['total_duration'] = $totalDuration; // Add the calculated duration


    // ส่งผลลัพธ์
    echo json_encode(['success' => true, 'data' => $stats]);

} catch (Exception $e) {
    http_response_code(500);
    // Provide more detailed error in development, less in production
    $error_message = 'Caught Exception: ' . $e->getMessage() . ' on line ' . $e->getLine() . ' in ' . $e->getFile();
     // Log the detailed error
    error_log($error_message);
    // Send a generic error to the client
    echo json_encode(['success' => false, 'error' => 'An internal server error occurred. Please check logs.']);
    // echo json_encode(['success' => false, 'error' => $error_message]); // Uncomment for debugging on client-side
}
?>
