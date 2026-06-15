<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_followup_get.php
require_once __DIR__ . '/../includes/functions.php';
requireApiLogin();
header('Content-Type: application/json');

if (!isset($_GET['id'])) {
    echo json_encode(['success' => false, 'error' => 'ID is required.']);
    exit;
}

$id = filter_var($_GET['id'], FILTER_SANITIZE_NUMBER_INT);

try {
    $pdo = getPDO();
    
    $sql = "SELECT 
                pf.id,
                pf.prospect_id,
                pf.followup_status,
                pf.note,
                pf.followup_date,
                pf.next_followup_date,
                pf.staff_id,
                pf.contact_duration_seconds,
                u.full_name AS staff_name 
            FROM 
                prospect_followups pf
            LEFT JOIN 
                users u ON pf.staff_id = u.id
            WHERE 
                pf.id = :id";
            
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':id' => $id]);
    $followup = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($followup) {
        // --- FIX for 'Invalid Date' in JavaScript ---
        // Reformat the date string to YYYY-MM-DD HH:MM (using space instead of T).
        // This format is universally recognized and parseable by the Date constructor in all browsers (including Safari).
        if (!empty($followup['followup_date'])) {
            try {
                $date = new DateTime($followup['followup_date']);
                $followup['followup_date'] = $date->format('Y-m-d H:i');
            } catch (Exception $e) {
                $followup['followup_date'] = str_replace('T', ' ', $followup['followup_date']);
            }
        }

        echo json_encode(['success' => true, 'data' => $followup]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Follow-up not found.']);
    }
} catch (PDOException $e) {
    error_log("API Error in prospect_followup_get.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
?>
