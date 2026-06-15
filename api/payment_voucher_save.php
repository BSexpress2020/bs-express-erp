<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';

// เปิดแสดง error เพื่อช่วยในการดีบัก (ควรปิดเมื่อใช้งานจริง)
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

header('Content-Type: application/json');

// ตรวจสอบว่าเป็นการส่งข้อมูลแบบ POST หรือไม่
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

// รับข้อมูลจากฟอร์ม
$pv_id = $_POST['pv_id'] ?? null;
$pv_code = trim($_POST['pv_code'] ?? '');
$pv_date = trim($_POST['pv_date'] ?? '');
$payee_name = trim($_POST['payee'] ?? '');
$payee_idcard = trim($_POST['payee_idcard'] ?? '');
$payee_address = trim($_POST['payee_address'] ?? '');
$remark = trim($_POST['remark'] ?? '');
$status = trim($_POST['status'] ?? 'รอตรวจสอบ');
$items_json = $_POST['items'] ?? '[]';
$items = json_decode($items_json, true);

// --- Validation ---
if (empty($pv_code) || empty($pv_date) || empty($payee_name) || !is_array($items) || empty($items)) {
    echo json_encode(['success' => false, 'message' => 'กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน: เลขที่ใบสำคัญ, วันที่, ผู้รับเงิน, และรายการจ่ายอย่างน้อย 1 รายการ']);
    exit;
}

// --- [NEW] Server-side calculation ---
$grand_total = 0;
$calculated_items = [];
foreach ($items as $item) {
    $qty = floatval($item['qty'] ?? 0);
    $unit_price = floatval($item['unit_price'] ?? 0);
    $description = trim($item['description'] ?? '');

    if ($qty > 0 && $unit_price >= 0 && !empty($description)) {
        $item_total = $qty * $unit_price;
        $grand_total += $item_total;
        $calculated_items[] = [
            'qty' => $qty,
            'description' => $description,
            'unit_price' => $unit_price,
            'total' => $item_total,
        ];
    }
}

if (empty($calculated_items)) {
    echo json_encode(['success' => false, 'message' => 'รายการจ่ายไม่ถูกต้อง']);
    exit;
}

// [NEW] Convert number to Thai text
$total_text = numberToThaiText($grand_total);

try {
    $db = new PDO('sqlite:' . DB_PATH);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->beginTransaction();

    if (empty($pv_id)) { // --- CREATE NEW ---
        $sql = "INSERT INTO payment_vouchers (pv_code, date, payee_name, payee_idcard, payee_address, remark, total, total_text, status) 
                VALUES (:pv_code, :date, :payee_name, :payee_idcard, :payee_address, :remark, :total, :total_text, :status)";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':pv_code' => $pv_code,
            ':date' => $pv_date,
            ':payee_name' => $payee_name,
            ':payee_idcard' => $payee_idcard,
            ':payee_address' => $payee_address,
            ':remark' => $remark,
            ':total' => $grand_total,
            ':total_text' => $total_text,
            ':status' => $status
        ]);
        $new_pv_id = $db->lastInsertId();
    } else { // --- UPDATE EXISTING ---
        $sql = "UPDATE payment_vouchers SET 
                    pv_code = :pv_code, date = :date, payee_name = :payee_name, 
                    payee_idcard = :payee_idcard, payee_address = :payee_address, 
                    remark = :remark, total = :total, total_text = :total_text, status = :status
                WHERE id = :id";
        $stmt = $db->prepare($sql);
        $stmt->execute([
            ':pv_code' => $pv_code,
            ':date' => $pv_date,
            ':payee_name' => $payee_name,
            ':payee_idcard' => $payee_idcard,
            ':payee_address' => $payee_address,
            ':remark' => $remark,
            ':total' => $grand_total,
            ':total_text' => $total_text,
            ':status' => $status,
            ':id' => $pv_id
        ]);
        // [CHANGED] Delete old items before inserting new ones for simplicity
        $db->prepare("DELETE FROM payment_voucher_items WHERE voucher_id = ?")->execute([$pv_id]);
        $new_pv_id = $pv_id;
    }

    // --- Insert Items ---
    $item_sql = "INSERT INTO payment_voucher_items (voucher_id, qty, description, unit_price, total) 
                 VALUES (:voucher_id, :qty, :description, :unit_price, :total)";
    $item_stmt = $db->prepare($item_sql);
    foreach ($calculated_items as $item) {
        $item_stmt->execute([
            ':voucher_id' => $new_pv_id,
            ':qty' => $item['qty'],
            ':description' => $item['description'],
            ':unit_price' => $item['unit_price'],
            ':total' => $item['total']
        ]);
    }

    $db->commit();
    $_SESSION['form_message_pv'] = 'บันทึกข้อมูลใบสำคัญจ่ายสำเร็จ';
    echo json_encode(['success' => true]);

} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    echo json_encode(['success' => false, 'message' => 'เกิดข้อผิดพลาดในการบันทึกข้อมูล: ' . $e->getMessage()]);
}
?>