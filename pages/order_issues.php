<?php
require_once __DIR__ . '/../includes/functions.php';

// --- AJAX Request Handling ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['action'])) {
    header('Content-Type: application/json');
    
    $pdo = getPDO();
    $current_user = getCurrentUser();
    $user_id = $current_user['id'] ?? null;

    $action = $_POST['action'];
    $response = ['success' => false, 'message' => 'Invalid action.'];

    if (!isLoggedIn() || !$user_id) {
        http_response_code(401); // Unauthorized
        $response['message'] = 'Authentication required. Please log in again.';
        echo json_encode($response);
        exit;
    }

    try {
        $pdo->beginTransaction(); 

        switch ($action) {
            case 'get_followups':
                $issue_id = $_POST['issue_id'] ?? 0;
                $stmt = $pdo->prepare(
                    "SELECT f.*, u.full_name as user_name 
                     FROM order_issue_followups f 
                     LEFT JOIN users u ON f.user_id = u.id 
                     WHERE f.issue_id = ? 
                     ORDER BY f.created_at DESC"
                );
                $stmt->execute([$issue_id]);
                $followups = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $response = ['success' => true, 'data' => $followups];
                break;

            case 'add_followup':
                $issue_id = $_POST['issue_id'] ?? 0;
                $note = trim($_POST['followup_note'] ?? '');

                if (empty($issue_id) || empty($note)) {
                    $response['message'] = 'ข้อมูลไม่ครบถ้วน';
                } else {
                    $stmt = $pdo->prepare("INSERT INTO order_issue_followups (issue_id, user_id, followup_note) VALUES (?, ?, ?)");
                    $stmt->execute([$issue_id, $user_id, $note]);
                    
                    $new_data = [
                        'id' => $pdo->lastInsertId(),
                        'issue_id' => $issue_id,
                        'user_id' => $user_id,
                        'followup_note' => $note,
                        'created_at' => date('Y-m-d H:i:s'),
                        'user_name' => $current_user['full_name']
                    ];

                    $response = ['success' => true, 'message' => 'เพิ่มบันทึกสำเร็จ', 'data' => $new_data];
                }
                break;

            case 'get_issue':
                $stmt = $pdo->prepare("SELECT * FROM order_issues WHERE id = ?");
                $stmt->execute([$_POST['id']]);
                $issue = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($issue) {
                    if ($issue['order_date']) {
                        $issue['order_date'] = date('Y-m-d', strtotime($issue['order_date']));
                    }
                    // --- CHANGE: Format reported_at for datetime-local input ---
                    if ($issue['reported_at']) {
                        $issue['reported_at'] = date('Y-m-d\TH:i', strtotime($issue['reported_at']));
                    }
                    $response = ['success' => true, 'data' => $issue];
                } else {
                    http_response_code(404); // Not Found
                    $response['message'] = 'Issue not found.';
                }
                break;

            case 'save_issue':
                $id = $_POST['id'] ?? null;
                $order_number = trim($_POST['order_number'] ?? '');
                
                if (empty($order_number)) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $response['message'] = 'กรุณากรอกเลขที่ออเดอร์';
                    echo json_encode($response);
                    exit;
                }

                $data = [
                    'order_number' => $order_number,
                    'order_date' => empty($_POST['order_date']) ? null : $_POST['order_date'],
                    'recipient_name' => trim($_POST['recipient_name'] ?? ''),
                    'recipient_address' => trim($_POST['recipient_address'] ?? ''),
                    'branch_name' => trim($_POST['branch_name'] ?? ''),
                    'delivery_round' => trim($_POST['delivery_round'] ?? ''),
                    'warehouse_issue_desc' => trim($_POST['warehouse_issue_desc'] ?? ''),
                    'warehouse_issue_cause' => trim($_POST['warehouse_issue_cause'] ?? ''),
                    'shipping_issue_desc' => trim($_POST['shipping_issue_desc'] ?? ''),
                    'shipping_issue_cause' => trim($_POST['shipping_issue_cause'] ?? ''),
                    'bill_amount' => (isset($_POST['bill_amount']) && $_POST['bill_amount'] !== '') ? floatval($_POST['bill_amount']) : null,
                    'additional_revenue' => (isset($_POST['additional_revenue']) && $_POST['additional_revenue'] !== '') ? floatval($_POST['additional_revenue']) : null,
                    'assignee_id' => empty($_POST['assignee_id']) ? null : intval($_POST['assignee_id']),
                    'status' => $_POST['status'] ?? 'problem_found',
                ];

                if ($id) { // Update
                    $data['id'] = $id;
                    $data['updated_at'] = date('Y-m-d H:i:s');
                    // Note: reported_at is NOT updated, which is correct.
                    $sql = "UPDATE order_issues SET 
                                order_number = :order_number, order_date = :order_date, recipient_name = :recipient_name, 
                                recipient_address = :recipient_address, branch_name = :branch_name, delivery_round = :delivery_round, 
                                warehouse_issue_desc = :warehouse_issue_desc, warehouse_issue_cause = :warehouse_issue_cause, 
                                shipping_issue_desc = :shipping_issue_desc, shipping_issue_cause = :shipping_issue_cause, 
                                bill_amount = :bill_amount, additional_revenue = :additional_revenue, assignee_id = :assignee_id, 
                                status = :status, updated_at = :updated_at
                            WHERE id = :id";
                } else { // Create
                    $data['reporter_id'] = $user_id;
                    // --- CHANGE: Use reported_at from form or default to now ---
                    $data['reported_at'] = empty($_POST['reported_at']) ? date('Y-m-d H:i:s') : date('Y-m-d H:i:s', strtotime($_POST['reported_at']));

                    $sql = "INSERT INTO order_issues (
                                reporter_id, reported_at, order_number, order_date, recipient_name, recipient_address, branch_name, 
                                delivery_round, warehouse_issue_desc, warehouse_issue_cause, shipping_issue_desc, 
                                shipping_issue_cause, bill_amount, additional_revenue, assignee_id, status
                            ) VALUES (
                                :reporter_id, :reported_at, :order_number, :order_date, :recipient_name, 
                                :recipient_address, :branch_name, :delivery_round, :warehouse_issue_desc, :warehouse_issue_cause, 
                                :shipping_issue_desc, :shipping_issue_cause, :bill_amount, :additional_revenue, :assignee_id, :status
                            )";
                }
                $stmt = $pdo->prepare($sql);
                $stmt->execute($data);
                $new_id = $id ?: $pdo->lastInsertId();
                $response = [
                    'success' => true, 
                    'message' => $id ? 'อัปเดตข้อมูลเรียบร้อยแล้ว' : 'แจ้งปัญหาใหม่เรียบร้อยแล้ว',
                    'new_id' => $new_id
                ];
                break;

            case 'update_field':
                $id = $_POST['id'] ?? null;
                $field = $_POST['field'] ?? null;
                $value = isset($_POST['value']) ? trim($_POST['value']) : null;
                $value = $value === '' ? null : $value;
                
                if (!$id || !$field) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    http_response_code(400); // Bad Request
                    $response['message'] = 'ข้อมูลไม่ครบถ้วน';
                    echo json_encode($response);
                    exit;
                }

                $allowed_fields = ['status', 'assignee_id'];
                if (in_array($field, $allowed_fields)) {
                    $stmt = $pdo->prepare("UPDATE order_issues SET {$field} = ?, updated_at = ? WHERE id = ?");
                    $stmt->execute([$value, date('Y-m-d H:i:s'), $id]);
                    $response = ['success' => true, 'message' => 'อัปเดตเรียบร้อย'];
                } else {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    http_response_code(400); // Bad Request
                    $response['message'] = 'Invalid field.';
                    echo json_encode($response);
                    exit;
                }
                break;

            case 'delete_issue':
                $id = $_POST['id'] ?? 0;
                $stmt = $pdo->prepare("DELETE FROM order_issue_followups WHERE issue_id = ?");
                $stmt->execute([$id]);
                $stmt = $pdo->prepare("DELETE FROM order_issues WHERE id = ?");
                $stmt->execute([$id]);
                $response = ['success' => true, 'message' => 'ลบรายการเรียบร้อยแล้ว'];
                break;
        }
        $pdo->commit();
    } catch (Throwable $e) { 
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log($e->getMessage() . ' in ' . $e->getFile() . ' on line ' . $e->getLine());
        http_response_code(500); // Internal Server Error
        $response['message'] = 'Server Error: เกิดข้อผิดพลาดฝั่งเซิร์ฟเวอร์';
    }
    echo json_encode($response);
    exit;
}

// --- REGULAR PAGE LOAD LOGIC ---
require_once __DIR__ . '/../includes/_navbar.php';

if (!isLoggedIn()) {
    header('Location: ' . BASE_URL . 'pages/login.php');
    exit;
}

$page_title = 'จัดการปัญหาออเดอร์';
$pdo = getPDO();
$current_user = getCurrentUser();

$status_map = [
    'problem_found'     => 'เจอปัญหา',
    'in_progress'       => 'กำลังแก้ไข',
    'cannot_contact'    => 'ติดต่อไม่ได้ระหว่างวัน',
    'resolved'          => 'แก้ไขแล้ว',
    'control_sheet_added' => 'นำขึ้นใบคุมแล้ว',
    'shipping_cancelled'  => 'ยกเลิกส่ง'
];

$branch_options = [
    'สาย 5', 'สาย 3', 'อุบล', 'ใต้ทางด่วน', 'เครือข่าย', 'Callin', 
    'Drop Point', 'Online', 'Sale Driver', 'RC งานเข้ารับ', 'ยุทธนา'
];

$warehouse_issue_options = [
    'ไม่มีปัญหา', 'รถเต็ม', 'ติดต่อไม่ได้', 'เลื่อนรับ', 'หาของไม่เจอ', 
    'ข้อมูลไม่ขึ้นใบคุม', 'ไม่ได้ปล่อยงาน', 'สายส่งขึ้นงานไม่ครบ', 'แบ่งส่ง', 
    'เปิดบิลผิด', 'ที่อยู่ผิด', 'ระงับส่ง', 'พื้นที่ห่างไกล', 'สะดวกรับวันอื่น', 
    'บิลเพิ่ม', 'บิลย้าย', 'รับเอง', 'ส่งกับพาร์ทเนอร์', 'อนุมัติตัดบิล'
];

$shipping_issue_options = [
    'ไม่มีปัญหา', 'ส่งไม่ทัน', 'เลื่อนรับ', 'ติดต่อไม่ได้', 'ที่อยู่ผิด', 
    'ปฏิเสธรับของ', 'ติดบิลรับของ', 'อุบัติเหตุส่งไม่ทัน', 'อนุมัติตัดบิล'
];

$stats = array_fill_keys(array_keys($status_map), 0);
$stmt_stats = $pdo->query("SELECT status, COUNT(*) as count FROM order_issues GROUP BY status");
while ($row = $stmt_stats->fetch(PDO::FETCH_ASSOC)) {
    if (array_key_exists($row['status'], $stats)) {
        $stats[$row['status']] = $row['count'];
    }
}

$stmt_users = $pdo->query("SELECT id, full_name FROM users WHERE role IN ('admin', 'driver') AND is_approved = 1 ORDER BY full_name");
$assignable_users = $stmt_users->fetchAll(PDO::FETCH_ASSOC);

$days_passed_expr = DB_TYPE === 'mysql' 
    ? "TIMESTAMPDIFF(DAY, oi.reported_at, NOW()) AS days_passed" 
    : "CAST(julianday('now', 'localtime') - julianday(oi.reported_at) AS INTEGER) AS days_passed";

$sql = "SELECT oi.*, 
               {$days_passed_expr},
               reporter.full_name as reporter_name, 
               assignee.full_name as assignee_name
        FROM order_issues oi
        LEFT JOIN users reporter ON oi.reporter_id = reporter.id
        LEFT JOIN users assignee ON oi.assignee_id = assignee.id";
$params = [];
$where_clauses = [];

if (!empty($_GET['search_order'])) {
    $where_clauses[] = "oi.order_number LIKE ?";
    $params[] = '%' . $_GET['search_order'] . '%';
}
if (!empty($_GET['filter_status'])) {
    $where_clauses[] = "oi.status = ?";
    $params[] = $_GET['filter_status'];
}
if (!empty($_GET['filter_assignee'])) {
    $where_clauses[] = "oi.assignee_id = ?";
    $params[] = $_GET['filter_assignee'];
}
if (!empty($_GET['filter_date_from'])) {
    $where_clauses[] = "DATE(oi.reported_at) >= ?";
    $params[] = $_GET['filter_date_from'];
}
if (!empty($_GET['filter_date_to'])) {
    $where_clauses[] = "DATE(oi.reported_at) <= ?";
    $params[] = $_GET['filter_date_to'];
}

if (!empty($where_clauses)) {
    $sql .= " WHERE " . implode(' AND ', $where_clauses);
}

$sql .= " ORDER BY oi.reported_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$issues = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> | ระบบจัดการ</title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .container { max-width: 1400px; margin: 20px auto; padding: 0 15px; }
        .main-controls { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px; }
        .btn-primary { background-color: var(--primary-color); color: var(--light-text); padding: 10px 20px; border-radius: 8px; text-decoration: none; font-weight: 500; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s ease; }
        .btn-primary:hover { background-color: var(--primary-color-darker); transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
        .btn-primary:active { transform: translateY(0); }
        
        /* Stat Cards */
        .stat-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-bottom: 25px; }
        .stat-card { background: var(--bg-card); padding: 20px; border-radius: 12px; box-shadow: var(--box-shadow); border: 1px solid var(--border-color); text-decoration: none; color: inherit; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); --stat-color: var(--text-muted); border-top: 4px solid var(--stat-color); }
        .stat-card:hover { transform: translateY(-4px); box-shadow: var(--box-shadow-hover); }
        .stat-card .title { font-size: 0.95em; color: var(--text-muted); margin-bottom: 8px; font-weight: 500; }
        .stat-card .count { font-size: 2em; font-weight: 700; color: var(--stat-color); }
        
        /* Filter Bar */
        .filter-bar { background: var(--bg-card); padding: 18px; border-radius: 12px; box-shadow: var(--box-shadow); border: 1px solid var(--border-color); margin-bottom: 25px; transition: all 0.3s; }
        .filter-bar form { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .filter-bar label { font-weight: 500; font-size: 0.9em; color: var(--text-muted); }
        .filter-bar input, .filter-bar select { padding: 9px 14px; border: 1px solid var(--border-color); border-radius: 8px; font-size: 0.95em; background-color: var(--bg-input); color: var(--text-main); outline: none; transition: all 0.2s ease; }
        .filter-bar input:focus, .filter-bar select:focus { border-color: var(--primary-color); box-shadow: var(--input-focus-box-shadow); }
        .filter-bar .btn { padding: 9px 18px; border-radius: 8px; }
        .btn-link-style { color: var(--text-muted); text-decoration: none; font-size: 0.95em; transition: color 0.2s; }
        .btn-link-style:hover { color: var(--primary-color); text-decoration: underline; }
        
        /* Issues Table */
        .issues-table { width: 100%; background: var(--bg-card); border-collapse: collapse; border-radius: 12px; overflow: hidden; box-shadow: var(--box-shadow); border: 1px solid var(--border-color); }
        .issues-table th, .issues-table td { padding: 14px 18px; text-align: left; border-bottom: 1px solid var(--border-color); white-space: nowrap; color: var(--text-main); }
        .issues-table th { background-color: var(--bg-hover); font-weight: 600; color: var(--text-main); }
        .issues-table tbody tr { transition: background-color 0.2s ease; }
        .issues-table tbody tr:hover { background-color: var(--bg-hover); }
        
        /* Badged Pills Status Select */
        .status-select {
            padding: 6px 12px;
            border-radius: 20px;
            font-weight: 500;
            font-size: 0.85em;
            border: 1px solid transparent;
            cursor: pointer;
            transition: all 0.2s ease;
            outline: none;
            text-align-last: center;
        }
        .status-select.status-problem_found { background-color: rgba(211, 47, 47, 0.12); color: #D32F2F; border-color: rgba(211, 47, 47, 0.25); }
        .status-select.status-in_progress { background-color: rgba(255, 193, 7, 0.12); color: #B78A00; border-color: rgba(255, 193, 7, 0.25); }
        .status-select.status-cannot_contact { background-color: rgba(253, 126, 20, 0.12); color: #e06900; border-color: rgba(253, 126, 20, 0.25); }
        .status-select.status-resolved { background-color: rgba(76, 175, 80, 0.12); color: #388E3C; border-color: rgba(76, 175, 80, 0.25); }
        .status-select.status-control_sheet_added { background-color: rgba(25, 118, 210, 0.12); color: #1565C0; border-color: rgba(25, 118, 210, 0.25); }
        .status-select.status-shipping_cancelled { background-color: rgba(117, 117, 117, 0.12); color: #616161; border-color: rgba(117, 117, 117, 0.25); }
        
        /* Assignee Inline Select */
        .assignee-select {
            padding: 6px 12px;
            border-radius: 8px;
            border: 1px solid var(--border-color);
            background-color: var(--bg-input);
            color: var(--text-main);
            font-size: 0.9em;
            cursor: pointer;
            transition: all 0.2s ease;
            outline: none;
        }
        .assignee-select:focus { border-color: var(--primary-color); box-shadow: var(--input-focus-box-shadow); }
        
        /* SLA Badges */
        .sla-badge { display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 12px; font-weight: 500; font-size: 0.85em; }
        .sla-green { background-color: rgba(76, 175, 80, 0.12); color: #388E3C; }
        .sla-orange { background-color: rgba(255, 193, 7, 0.12); color: #B78A00; }
        .sla-red { background-color: rgba(211, 47, 47, 0.12); color: #D32F2F; font-weight: 600; animation: pulse 2s infinite; }
        @keyframes pulse { 0% { opacity: 1; } 50% { opacity: 0.75; } 100% { opacity: 1; } }
        
        /* Action Buttons */
        .action-buttons button { background: none; border: none; cursor: pointer; font-size: 1.1em; padding: 6px; border-radius: 6px; color: var(--text-muted); transition: all 0.2s; }
        .action-buttons button.view-btn:hover { background-color: rgba(25, 118, 210, 0.1); color: var(--info-color); }
        .action-buttons button.edit-btn:hover { background-color: rgba(76, 175, 80, 0.1); color: var(--success-color); }
        .action-buttons button.delete-btn:hover { background-color: rgba(211, 47, 47, 0.1); color: var(--danger-color); }
        
        /* Modal & Form */
        .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.5); backdrop-filter: blur(4px); }
        .modal-content { background-color: var(--bg-card); margin: 5% auto; padding: 25px 30px; border: 1px solid var(--border-color); width: 90%; max-width: 900px; border-radius: 12px; box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2); position: relative; color: var(--text-main); }
        .close-btn { color: var(--text-muted); float: right; font-size: 28px; font-weight: bold; position: absolute; top: 10px; right: 20px; cursor: pointer; transition: color 0.2s; }
        .close-btn:hover { color: var(--primary-color); }
        .modal-form fieldset { border: 1px solid var(--border-color); border-radius: 12px; padding: 18px; margin-bottom: 20px; background-color: rgba(0, 0, 0, 0.01); }
        .modal-form legend { font-weight: 600; color: var(--primary-color); padding: 0 10px; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        .form-group { margin-bottom: 12px; }
        .form-group.full-width { grid-column: 1 / -1; }
        .modal-form label { display: block; margin-bottom: 6px; font-weight: 500; font-size: 0.9em; color: var(--text-muted); }
        .modal-form input, .modal-form select, .modal-form textarea { width: 100%; padding: 9px 12px; border: 1px solid var(--border-color); border-radius: 8px; box-sizing: border-box; background-color: var(--bg-input); color: var(--text-main); outline: none; transition: all 0.2s; }
        .modal-form input:focus, .modal-form select:focus, .modal-form textarea:focus { border-color: var(--primary-color); box-shadow: var(--input-focus-box-shadow); }
        .modal-form textarea { resize: vertical; min-height: 70px; }
        .modal-form input:disabled, .modal-form select:disabled, .modal-form textarea:disabled { background-color: var(--bg-hover); color: var(--text-muted); cursor: not-allowed; border-style: dashed; }
        .modal-footer { text-align: right; margin-top: 20px; display: flex; justify-content: flex-end; gap: 10px; }
        .btn-success { background-color: var(--success-color); color: var(--light-text); padding: 10px 22px; border-radius: 8px; border: none; cursor: pointer; font-weight: 500; transition: all 0.2s; }
        .btn-success:hover { background-color: #388E3C; transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
        .btn-secondary { background-color: var(--text-muted); color: var(--light-text); padding: 10px 22px; border-radius: 8px; border: none; cursor: pointer; font-weight: 500; transition: all 0.2s; }
        .btn-secondary:hover { background-color: #555; transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.1); }
        
        /* Toast & Followup */
        #toast { visibility: hidden; min-width: 250px; background-color: #333; color: #fff; text-align: center; border-radius: 8px; padding: 16px; position: fixed; z-index: 1001; left: 50%; transform: translateX(-50%); bottom: 30px; box-shadow: 0 4px 15px rgba(0,0,0,0.25); }
        #toast.show { visibility: visible; animation: fadein 0.5s, fadeout 0.5s 2.5s; }
        #toast.success { background-color: var(--success-color); } #toast.error { background-color: var(--primary-color); }
        @keyframes fadein { from {bottom: 0; opacity: 0;} to {bottom: 30px; opacity: 1;} }
        @keyframes fadeout { from {bottom: 30px; opacity: 1;} to {bottom: 0; opacity: 0;} }
        
        #followup-list { max-height: 200px; overflow-y: auto; border: 1px solid var(--border-color); padding: 12px; border-radius: 8px; margin-bottom: 15px; background-color: rgba(0,0,0,0.02); }
        .followup-item { border-bottom: 1px solid var(--border-color); padding-bottom: 10px; margin-bottom: 10px; }
        .followup-item:last-child { border-bottom: none; margin-bottom: 0; }
        .followup-header { display: flex; justify-content: space-between; align-items: center; font-size: 0.9em; color: var(--text-muted); }
        .followup-header strong { color: var(--text-main); }
        .followup-note { margin-top: 6px; white-space: pre-wrap; word-wrap: break-word; color: var(--text-main); }
        #followup-form-container { display: none; }
    </style>
</head>
<body>
<div class="main-content">
    <div class="container">
        <h1 style="margin-bottom:20px;"><?php echo htmlspecialchars($page_title); ?></h1>

        <div class="stat-cards">
            <?php foreach ($status_map as $status_key => $status_name): 
                $color = 'var(--text-muted)'; // default
                if ($status_key == 'problem_found') $color = '#D32F2F';
                if ($status_key == 'in_progress') $color = '#B78A00';
                if ($status_key == 'cannot_contact') $color = '#fd7e14';
                if ($status_key == 'resolved') $color = '#388E3C';
                if ($status_key == 'control_sheet_added') $color = '#1565C0';
                if ($status_key == 'shipping_cancelled') $color = '#616161';
            ?>
            <a href="?filter_status=<?php echo $status_key; ?>" class="stat-card" style="--stat-color: <?php echo $color; ?>;">
                <div class="title"><?php echo $status_name; ?></div>
                <div class="count"><?php echo $stats[$status_key]; ?></div>
            </a>
            <?php endforeach; ?>
        </div>

        <div class="main-controls">
            <button id="add-issue-btn" class="btn btn-primary"><i class="fas fa-plus"></i> แจ้งปัญหาใหม่</button>
        </div>

        <div class="filter-bar">
            <form method="GET" action="">
                <input type="text" name="search_order" placeholder="🔍 ค้นหาเลขที่ออเดอร์..." value="<?php echo htmlspecialchars($_GET['search_order'] ?? ''); ?>">
                <label for="filter_date_from">จาก:</label>
                <input type="date" id="filter_date_from" name="filter_date_from" value="<?php echo htmlspecialchars($_GET['filter_date_from'] ?? ''); ?>">
                <label for="filter_date_to">ถึง:</label>
                <input type="date" id="filter_date_to" name="filter_date_to" value="<?php echo htmlspecialchars($_GET['filter_date_to'] ?? ''); ?>">
                <select name="filter_status">
                    <option value="">-- ทุกสถานะ --</option>
                    <?php foreach ($status_map as $key => $value): ?><option value="<?php echo $key; ?>" <?php echo (($_GET['filter_status'] ?? '') == $key) ? 'selected' : ''; ?>><?php echo $value; ?></option><?php endforeach; ?>
                </select>
                <select name="filter_assignee">
                    <option value="">-- ทุกผู้รับผิดชอบ --</option>
                     <?php foreach ($assignable_users as $user): ?><option value="<?php echo $user['id']; ?>" <?php echo (($_GET['filter_assignee'] ?? '') == $user['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($user['full_name']); ?></option><?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> ค้นหา</button>
                <a href="<?php echo BASE_URL; ?>pages/order_issues.php" class="btn-link-style"><i class="fas fa-undo"></i> ล้างตัวกรอง</a>
            </form>
        </div>

        <div style="overflow-x:auto;">
            <table class="issues-table">
                <thead>
                    <tr>
                        <th>วันที่แจ้ง</th>
                        <th>วันที่ผ่านไป</th>
                        <th>เลขที่ออเดอร์</th>
                        <th>สาขา</th>
                        <th>สถานะ</th>
                        <th>ผู้รับผิดชอบ</th>
                        <th>ผู้แจ้ง</th>
                        <th>จัดการ</th>
                    </tr>
                </thead>
                <tbody id="issues-table-body">
                    <?php if (empty($issues)): ?>
                        <tr><td colspan="8" style="text-align:center; padding: 20px; color: var(--text-muted);">ไม่พบรายการปัญหา</td></tr>
                    <?php else: ?>
                        <?php foreach ($issues as $issue): ?>
                            <tr id="issue-row-<?php echo $issue['id']; ?>">
                                <td><?php echo date('d/m/Y H:i', strtotime($issue['reported_at'])); ?></td>
                                <td>
                                    <?php 
                                    $days = intval($issue['days_passed']);
                                    if ($days === 0) {
                                        echo '<span class="sla-badge sla-green"><i class="far fa-clock"></i> วันนี้</span>';
                                    } elseif ($days < 3) {
                                        echo '<span class="sla-badge sla-orange"><i class="fas fa-exclamation-triangle"></i> ' . $days . ' วัน</span>';
                                    } else {
                                        echo '<span class="sla-badge sla-red"><i class="fas fa-fire"></i> ' . $days . ' วัน!</span>';
                                    }
                                    ?>
                                </td>
                                <td><strong><?php echo htmlspecialchars($issue['order_number']); ?></strong></td>
                                <td><?php echo htmlspecialchars($issue['branch_name']); ?></td>
                                <td>
                                    <select class="inline-update status-select status-<?php echo $issue['status']; ?>" data-id="<?php echo $issue['id']; ?>" data-field="status">
                                        <?php foreach ($status_map as $key => $value): ?><option value="<?php echo $key; ?>" <?php echo ($issue['status'] == $key) ? 'selected' : ''; ?>><?php echo $value; ?></option><?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <select class="inline-update assignee-select" data-id="<?php echo $issue['id']; ?>" data-field="assignee_id">
                                        <option value="">-- ว่าง --</option>
                                        <?php foreach ($assignable_users as $user): ?><option value="<?php echo $user['id']; ?>" <?php echo ($issue['assignee_id'] == $user['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($user['full_name']); ?></option><?php endforeach; ?>
                                    </select>
                                </td>
                                <td><?php echo htmlspecialchars($issue['reporter_name'] ?? 'N/A'); ?></td>
                                <td class="action-buttons">
                                    <button class="view-btn" data-id="<?php echo $issue['id']; ?>" title="ดูรายละเอียด"><i class="fas fa-eye"></i></button>
                                    <button class="edit-btn" data-id="<?php echo $issue['id']; ?>" title="แก้ไข"><i class="fas fa-edit"></i></button>
                                    <button class="delete-btn" data-id="<?php echo $issue['id']; ?>" title="ลบ"><i class="fas fa-trash-alt"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Issue Modal -->
<div id="issue-modal" class="modal">
    <div class="modal-content">
        <span class="close-btn">&times;</span>
        <h2 id="modal-title">แจ้งปัญหาใหม่</h2>
        <form id="issue-form" class="modal-form">
            <input type="hidden" name="id" id="issue-id">
            <input type="hidden" name="action" value="save_issue">

            <fieldset>
                <legend>ข้อมูลออเดอร์</legend>
                <div class="form-grid">
                    <div class="form-group"><label for="order_number">เลขที่ออเดอร์ <span style="color:red;">*</span></label><input type="text" name="order_number" id="order_number" required></div>
                    <div class="form-group"><label for="order_date">วันที่ออเดอร์</label><input type="date" name="order_date" id="order_date"></div>
                    
                    <!-- --- CHANGE: Add Reported At field --- -->
                    <div class="form-group">
                        <label for="reported_at">วันที่แจ้งรายการ</label>
                        <input type="datetime-local" name="reported_at" id="reported_at">
                    </div>
                    <!-- --- END CHANGE --- -->

                    <div class="form-group"><label for="recipient_name">ชื่อผู้รับ</label><input type="text" name="recipient_name" id="recipient_name"></div>
                    <div class="form-group">
                        <label for="branch_name">สาขา</label>
                        <select name="branch_name" id="branch_name">
                            <option value="">-- เลือกสาขา --</option>
                            <?php foreach ($branch_options as $option): ?>
                                <option value="<?php echo htmlspecialchars($option); ?>"><?php echo htmlspecialchars($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group full-width"><label for="recipient_address">ที่อยู่ผู้รับ</label><textarea name="recipient_address" id="recipient_address" rows="2"></textarea></div>
                    <div class="form-group"><label for="bill_amount">ราคาต่อบิล</label><input type="number" step="0.01" name="bill_amount" id="bill_amount"></div>
                    <div class="form-group"><label for="delivery_round">รอบการจัดส่ง</label><input type="text" name="delivery_round" id="delivery_round"></div>
                </div>
            </fieldset>

            <fieldset>
                <legend>รายละเอียดปัญหา</legend>
                <div class="form-grid">
                    <div class="form-group">
                        <label for="warehouse_issue_desc">ปัญหาที่คลัง</label>
                        <select name="warehouse_issue_desc" id="warehouse_issue_desc">
                            <?php foreach ($warehouse_issue_options as $option): ?>
                                <option value="<?php echo htmlspecialchars($option); ?>"><?php echo htmlspecialchars($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                     <div class="form-group">
                        <label for="shipping_issue_desc">ปัญหาจากการขนส่ง</label>
                        <select name="shipping_issue_desc" id="shipping_issue_desc">
                             <?php foreach ($shipping_issue_options as $option): ?>
                                <option value="<?php echo htmlspecialchars($option); ?>"><?php echo htmlspecialchars($option); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group"><label for="warehouse_issue_cause">สาเหตุปัญหาที่คลัง</label><textarea name="warehouse_issue_cause" id="warehouse_issue_cause"></textarea></div>
                    <div class="form-group"><label for="shipping_issue_cause">สาเหตุของขนส่ง</label><textarea name="shipping_issue_cause" id="shipping_issue_cause"></textarea></div>
                </div>
            </fieldset>

            <fieldset>
                <legend>การจัดการและอื่นๆ</legend>
                 <div class="form-grid">
                    <div class="form-group"><label for="additional_revenue">รายได้เพิ่ม</label><input type="number" step="0.01" name="additional_revenue" id="additional_revenue"></div>
                    <div class="form-group"><label for="assignee_id">ผู้รับผิดชอบ</label><select name="assignee_id" id="assignee_id"><option value="">-- มอบหมายภายหลัง --</option><?php foreach ($assignable_users as $user): ?><option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['full_name']); ?></option><?php endforeach; ?></select></div>
                    <div class="form-group full-width"><label for="status">สถานะ</label><select name="status" id="status"><?php foreach ($status_map as $key => $value): ?><option value="<?php echo $key; ?>"><?php echo $value; ?></option><?php endforeach; ?></select></div>
                 </div>
            </fieldset>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-btn-footer">ยกเลิก</button>
                <button type="submit" class="btn btn-success">บันทึกข้อมูล</button>
            </div>
        </form>

        <div id="followup-form-container">
            <fieldset>
                <legend>ประวัติการติดตามแก้ไข</legend>
                <div id="followup-list"></div>
                <form id="followup-form">
                    <div class="form-group">
                        <label for="followup_note">เพิ่มบันทึกการติดตาม</label>
                        <textarea name="followup_note" id="followup_note" rows="2" required placeholder="เพิ่มรายละเอียดการติดตาม..."></textarea>
                    </div>
                    <button type="submit" class="btn" style="background-color: #17a2b8; color: white;">เพิ่มบันทึก</button>
                </form>
            </fieldset>
        </div>
    </div>
</div>

<div id="confirm-modal" class="modal">
    <div class="modal-content">
        <h3 id="confirm-modal-title">ยืนยันการกระทำ</h3>
        <p id="confirm-modal-text">คุณแน่ใจหรือไม่?</p>
        <div class="modal-footer">
            <button id="confirm-cancel-btn" class="btn btn-secondary">ยกเลิก</button>
            <button id="confirm-ok-btn" class="btn btn-danger">ยืนยัน</button>
        </div>
    </div>
</div>

<div id="toast"></div>

<?php include __DIR__ . '/../includes/_footer.php'; ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('issue-modal');
    const modalTitle = document.getElementById('modal-title');
    const issueForm = document.getElementById('issue-form');
    const addBtn = document.getElementById('add-issue-btn');
    const closeBtns = document.querySelectorAll('.close-btn, .close-btn-footer');
    const followupFormContainer = document.getElementById('followup-form-container');
    const followupForm = document.getElementById('followup-form');
    const followupList = document.getElementById('followup-list');
    const tableBody = document.getElementById('issues-table-body');
    const confirmModal = document.getElementById('confirm-modal');
    const confirmOkBtn = document.getElementById('confirm-ok-btn');
    const confirmCancelBtn = document.getElementById('confirm-cancel-btn');
    const confirmModalText = document.getElementById('confirm-modal-text');
    let confirmCallback = null;

    function showToast(message, type = 'success') {
        const toast = document.getElementById('toast');
        toast.textContent = message;
        toast.className = 'show ' + type;
        setTimeout(() => { toast.className = toast.className.replace('show', ''); }, 3000);
    }

    function showConfirm(text, callback) {
        confirmModalText.textContent = text;
        confirmModal.style.display = 'block';
        confirmCallback = callback;
    }

    confirmOkBtn.addEventListener('click', () => {
        if (confirmCallback) {
            confirmCallback();
        }
        confirmModal.style.display = 'none';
    });
    confirmCancelBtn.addEventListener('click', () => {
        confirmModal.style.display = 'none';
        confirmCallback = null;
    });

    async function apiCall(formData) {
        try {
            const response = await fetch('', { method: 'POST', body: formData });
            const data = await response.json();
            if (!response.ok) {
                throw new Error(data.message || `Error: ${response.status}`);
            }
            return data;
        } catch (error) {
            console.error('API Call failed:', error);
            showToast(error.message || 'เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            return { success: false, message: error.message };
        }
    }

    function setModalState(mode, data = null) {
        issueForm.reset();
        followupForm.reset();
        followupList.innerHTML = '';
        document.getElementById('issue-id').value = '';
        
        const saveButton = issueForm.querySelector('.btn-success');
        
        if (data) {
            Object.keys(data).forEach(key => {
                const el = issueForm.elements[key];
                if (el) {
                    el.value = data[key] === null ? '' : data[key];
                }
            });
        }

        const isViewMode = (mode === 'view');
        const isAddMode = (mode === 'add');
        saveButton.style.display = isViewMode ? 'none' : 'block';
        followupFormContainer.style.display = isAddMode ? 'none' : 'block';

        for (const element of issueForm.elements) {
            if (element.tagName === 'BUTTON' || element.type === 'hidden') continue;
            element.disabled = isViewMode;
        }
        
        // --- CHANGE: Handle reported_at field state ---
        const reportedAtField = document.getElementById('reported_at');
        reportedAtField.disabled = !isAddMode; // Only enable for new issues

        let title = '';
        if (isAddMode) {
            title = 'แจ้งปัญหาใหม่';
            document.getElementById('status').value = 'problem_found';
            // Set current date and time for reported_at field
            const now = new Date();
            now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
            reportedAtField.value = now.toISOString().slice(0, 16);
        } else {
            title = isViewMode ? 'รายละเอียดปัญหา' : 'แก้ไขข้อมูลปัญหา';
            fetchAndDisplayFollowups(data.id);
            reportedAtField.disabled = true; // Also disable for editing
        }
        modalTitle.textContent = title;
        modal.style.display = 'block';
    }

    function closeModal() {
        modal.style.display = 'none';
    }

    async function fetchAndDisplayFollowups(issueId) {
        followupList.innerHTML = 'กำลังโหลดประวัติ...';
        const formData = new FormData();
        formData.append('action', 'get_followups');
        formData.append('issue_id', issueId);

        const data = await apiCall(formData);
        if (data.success) {
            followupList.innerHTML = '';
            if (data.data.length > 0) {
                data.data.forEach(item => {
                    const followupItem = createFollowupElement(item);
                    followupList.appendChild(followupItem);
                });
            } else {
                followupList.innerHTML = '<p style="text-align:center; color:#888;">ยังไม่มีประวัติการติดตาม</p>';
            }
        }
    }

    function createFollowupElement(item) {
        const div = document.createElement('div');
        div.className = 'followup-item';
        const date = new Date(item.created_at).toLocaleString('th-TH', {
            year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit'
        });
        div.innerHTML = `
            <div class="followup-header">
                <strong>${item.user_name || 'N/A'}</strong>
                <span>${date}</span>
            </div>
            <p class="followup-note">${item.followup_note}</p>
        `;
        return div;
    }

    addBtn.onclick = () => setModalState('add');
    closeBtns.forEach(btn => btn.onclick = closeModal);
    window.onclick = (event) => {
        if (event.target == modal || event.target == confirmModal) {
            closeModal();
            confirmModal.style.display = 'none';
        }
    };

    issueForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        const formData = new FormData(issueForm);
        const data = await apiCall(formData);
        
        if (data.success) {
            showToast(data.message);
            closeModal();
            setTimeout(() => window.location.reload(), 500);
        }
    });

    followupForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        const issueId = document.getElementById('issue-id').value;
        const noteText = this.elements.followup_note.value;
        if (!noteText.trim()) return;

        const formData = new FormData();
        formData.append('action', 'add_followup');
        formData.append('issue_id', issueId);
        formData.append('followup_note', noteText);

        const data = await apiCall(formData);
        if (data.success) {
            showToast(data.message);
            if (followupList.querySelector('p')) {
                followupList.innerHTML = '';
            }
            const newFollowupEl = createFollowupElement(data.data);
            followupList.prepend(newFollowupEl);
            followupForm.reset();
        }
    });

    tableBody.addEventListener('click', async function(e) {
        const button = e.target.closest('button');
        if (!button) return;
        
        const id = button.dataset.id;
        const actionClass = button.classList[0];

        if (actionClass === 'view-btn' || actionClass === 'edit-btn') {
            const mode = actionClass === 'view-btn' ? 'view' : 'edit';
            const formData = new FormData();
            formData.append('action', 'get_issue');
            formData.append('id', id);
            const data = await apiCall(formData);
            if (data.success) {
                setModalState(mode, data.data);
            }
        } else if (actionClass === 'delete-btn') {
            showConfirm('คุณต้องการลบรายการปัญหานี้ใช่หรือไม่?', async () => {
                const formData = new FormData();
                formData.append('action', 'delete_issue');
                formData.append('id', id);
                const data = await apiCall(formData);
                if (data.success) {
                    showToast(data.message);
                    document.getElementById('issue-row-' + id).remove();
                }
            });
        }
    });

    document.querySelectorAll('.inline-update').forEach(select => {
        select.addEventListener('change', async function() {
            const formData = new FormData();
            formData.append('action', 'update_field');
            formData.append('id', this.dataset.id);
            formData.append('field', this.dataset.field);
            formData.append('value', this.value);
            
            const data = await apiCall(formData);
            if (data.success) {
                showToast('อัปเดตเรียบร้อย');
                if (this.dataset.field === 'status') {
                    this.classList.remove('status-problem_found', 'status-in_progress', 'status-cannot_contact', 'status-resolved', 'status-control_sheet_added', 'status-shipping_cancelled');
                    this.classList.add('status-' + this.value);
                }
            }
        });
    });
});</script>
</body>
</html>
