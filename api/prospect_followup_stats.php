<?php
require_once __DIR__ . '/../includes/api_guard.php';
/**
 * API Endpoint to get statistics for prospect customers with upcoming follow-ups.
 *
 * [REVISED V3]
 * This version is synchronized with 'prospect_customers_list.php'. It uses the same
 * CTE logic to first identify the single most recent activity for each customer,
 * and then calculates statistics based on the 'next_followup_date' from that specific activity.
 */

// Set header to return JSON
header('Content-Type: application/json; charset=utf-8');

// Include necessary files
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

try {
    $pdo = getPDO();

    // --- 1. Handle Timezone Logic in PHP ---
    $timezone = new DateTimeZone('Asia/Bangkok');
    $now_bkk = new DateTime('now', $timezone);
    $today_bkk_str = $now_bkk->format('Y-m-d');
    $seven_days_later_bkk_str = (clone $now_bkk)->modify('+7 days')->format('Y-m-d');

    // --- 2. Build the Correct SQL Query using a synchronized CTE ---
    $sql = "
        WITH LatestFollowup AS (
            -- Step 1: Find the ID of the most recent activity for each customer.
            SELECT
                prospect_id,
                MAX(id) as latest_followup_id
            FROM prospect_followups
            GROUP BY prospect_id
        ),
        FollowupDetails AS (
            -- Step 2: Get all details for that single latest activity.
            SELECT
                lf.prospect_id,
                f.followup_status   AS latest_status,
                f.next_followup_date
            FROM LatestFollowup lf
            JOIN prospect_followups f ON f.id = lf.latest_followup_id
            -- Pre-filter here: only consider customers whose latest activity has a follow-up date.
            WHERE f.next_followup_date IS NOT NULL AND f.next_followup_date != ''
        )
        -- Step 3: Calculate stats based on the filtered latest activities.
        SELECT
            COUNT(fd.prospect_id) AS total,
            SUM(CASE WHEN fd.next_followup_date = :today THEN 1 ELSE 0 END) AS today,
            SUM(CASE WHEN fd.next_followup_date > :today AND fd.next_followup_date <= :seven_days_later THEN 1 ELSE 0 END) AS upcoming,
            SUM(CASE WHEN fd.next_followup_date < :today THEN 1 ELSE 0 END) AS overdue
        FROM FollowupDetails fd
        -- Join with customers and teams to apply frontend filters
        JOIN prospect_customers c ON c.id = fd.prospect_id
        LEFT JOIN prospect_teams t ON c.team_id = t.id
    ";

    // --- 3. Dynamically Apply Filters from the Frontend ---
    $params = [
        ':today' => $today_bkk_str,
        ':seven_days_later' => $seven_days_later_bkk_str,
    ];
    $whereClauses = [];

    if (!empty($_GET['search'])) {
        $whereClauses[] = "(c.name LIKE :searchTerm OR c.address LIKE :searchTerm OR c.province LIKE :searchTerm OR c.contact_name LIKE :searchTerm)";
        $params[':searchTerm'] = '%' . $_GET['search'] . '%';
    }
    if (!empty($_GET['team_id'])) {
        $whereClauses[] = "c.team_id = :team_id";
        $params[':team_id'] = (int)$_GET['team_id'];
    }
    if (!empty($_GET['contact_person'])) {
        $whereClauses[] = "c.contact_name = :contact_person";
        $params[':contact_person'] = $_GET['contact_person'];
    }
    // Note: The status filter now correctly checks the status of the *latest* activity.
    if (!empty($_GET['status'])) {
        if ($_GET['status'] === '-') {
            // This case might be tricky. It depends on whether 'no status' is a valid filter for this view.
            // For now, let's assume it means the latest status is NULL.
            $whereClauses[] = "fd.latest_status IS NULL";
        } else if ($_GET['status'] === 'รอดำเนินการ') {
             $whereClauses[] = "(fd.latest_status IS NOT NULL AND fd.latest_status NOT IN ('ไม่สนใจ', 'ส่งจริง', 'เปิดใช้งาน'))";
        } else {
            $whereClauses[] = "fd.latest_status = :status";
            $params[':status'] = $_GET['status'];
        }
    }
    // (You can add the other date filters here if needed)

    if (!empty($whereClauses)) {
        $sql .= " WHERE " . implode(" AND ", $whereClauses);
    }
    
    // --- 4. Prepare and Execute the Query ---
    $stmt = $pdo->prepare($sql);
    if (!$stmt) {
        throw new Exception("Failed to prepare statement: " . implode(" ", $pdo->errorInfo()));
    }
    
    $stmt->execute($params);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

    // --- 5. Format and Return the Final JSON Response ---
    $data = [
        'total'    => (int)($stats['total'] ?? 0),
        'today'    => (int)($stats['today'] ?? 0),
        'upcoming' => (int)($stats['upcoming'] ?? 0),
        'overdue'  => (int)($stats['overdue'] ?? 0),
    ];

    echo json_encode(['success' => true, 'data' => $data]);

} catch (Exception $e) {
    // --- 6. Catch any errors and return a structured error response ---
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'An error occurred while fetching followup stats.',
        'debug_message' => $e->getMessage()
    ]);
}