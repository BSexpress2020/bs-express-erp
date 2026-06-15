<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/prospect_customers_save.php
require_once __DIR__ . '/../includes/functions.php';
requireApiLogin();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Invalid request method.']);
    exit();
}

try {
    $pdo = getPDO();
    $id = !empty($_POST['customer_id']) ? (int)$_POST['customer_id'] : null;
    $userId = $_SESSION['user_id'] ?? null;

    $customerType = $_POST['customer_type'] ?? 'Old';

    // Base parameters for both insert and update
    $params = [
        ':name' => $_POST['company_name'] ?? '',
        ':product_type' => $_POST['product_type'] ?? null,
        ':product_details' => $_POST['product_details'] ?? null,
        ':contact_name' => $_POST['contact_person'] ?? null,
        ':address' => $_POST['address'] ?? null,
        ':province' => $_POST['province'] ?? '',
        // --- START: MODIFIED CODE - Handle empty team_id ---
        ':team_id' => !empty($_POST['team_id']) ? (int)$_POST['team_id'] : null,
        // --- END: MODIFIED CODE ---
        ':phone' => $_POST['phone'] ?? null,
        ':line_id' => $_POST['line_id'] ?? null,
        ':website' => $_POST['website'] ?? null,
        ':note' => $_POST['note'] ?? null,
        ':customer_type' => $customerType
    ];

    if (empty($params[':name']) || empty($params[':province'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'ชื่อบริษัทและจังหวัดเป็นข้อมูลที่จำเป็น']);
        exit();
    }

    if ($id) {
        // --- UPDATE ---
        $params[':id'] = $id;

        $sql = "UPDATE prospect_customers SET 
                    name = :name, product_type = :product_type, product_details = :product_details,
                    contact_name = :contact_name, address = :address, province = :province, 
                    team_id = :team_id, phone = :phone, line_id = :line_id, website = :website, note = :note,
                    customer_type = :customer_type
                WHERE id = :id";
        
        $message = 'อัปเดตข้อมูลลูกค้าสำเร็จ';

    } else {
        // --- INSERT ---
        // The created_by column seems to be missing in your schema, so it's removed.
        $sql = "INSERT INTO prospect_customers 
                    (name, product_type, product_details, contact_name, address, province, team_id, phone, line_id, website, note, customer_type) 
                VALUES 
                    (:name, :product_type, :product_details, :contact_name, :address, :province, :team_id, :phone, :line_id, :website, :note, :customer_type)";
        
        $message = 'เพิ่มลูกค้าใหม่สำเร็จ';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    echo json_encode(['success' => true, 'message' => $message]);

} catch (Exception $e) {
    // Log the detailed error for debugging
    error_log("API Error in prospect_customers_save.php: " . $e->getMessage());
    
    // Provide a generic error to the user
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'เกิดข้อผิดพลาดในการบันทึกข้อมูลเซิร์ฟเวอร์']);
}
?>

