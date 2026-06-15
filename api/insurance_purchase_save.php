<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';
requireApiLogin();
header('Content-Type: application/json');

try {
    $db = getPDO();
    $user = getCurrentUser();

    $ins_id = isset($_POST['ins_id']) && is_numeric($_POST['ins_id']) ? (int)$_POST['ins_id'] : null;
    $ins_code = sanitize($_POST['ins_code'] ?? '');
    $date = sanitize($_POST['date'] ?? date('Y-m-d'));
    $customer_name = sanitize($_POST['customer_name'] ?? '');
    $customer_address = sanitize($_POST['customer_address'] ?? '');
    $customer_phone = sanitize($_POST['customer_phone'] ?? '');
    $parcel_number = sanitize($_POST['parcel_number'] ?? '');
    $status = sanitize($_POST['status'] ?? 'รอดำเนินการ');
    $weight = (float)($_POST['weight'] ?? 0);
    $product_category = sanitize($_POST['product_category'] ?? '');
    $payment_method = sanitize($_POST['payment_method'] ?? 'cash');
    $items_json = $_POST['items'] ?? '[]';
    $items = json_decode($items_json, true);

    if (empty($ins_code) || empty($customer_name) || !is_array($items) || count($items) === 0) {
        throw new Exception('ข้อมูลไม่ครบถ้วน (รหัส, ชื่อลูกค้า และรายการต้องไม่ว่าง)');
    }

    $db->beginTransaction();

    // Calculate totals
    $total = 0;
    foreach ($items as $it) {
        $qty = (float)($it['qty'] ?? 1);
        $decl = (float)($it['declared_value'] ?? ($it['unit_price'] ?? 0));
        $rate = (float)($it['rate'] ?? 0);
        $rowTotal = $decl * ($rate / 100) * $qty;
        $total += $rowTotal;
    }

    $total = round($total, 2);
    $total_text = numberToThaiText($total);

    if ($ins_id) {
        $stmt = $db->prepare("UPDATE insurance_purchases SET ins_code = ?, date = ?, customer_name = ?, customer_address = ?, customer_phone = ?, parcel_number = ?, weight = ?, product_category = ?, payment_method = ?, total = ?, total_text = ?, status = ? WHERE id = ?");
        $stmt->execute([$ins_code, $date, $customer_name, $customer_address, $customer_phone, $parcel_number, $weight, $product_category, $payment_method, $total, $total_text, $status, $ins_id]);

        $stmt = $db->prepare("DELETE FROM insurance_items WHERE purchase_id = ?");
        $stmt->execute([$ins_id]);
    } else {
        $stmt = $db->prepare("INSERT INTO insurance_purchases (ins_code, date, customer_name, customer_address, customer_phone, parcel_number, weight, product_category, payment_method, total, total_text, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$ins_code, $date, $customer_name, $customer_address, $customer_phone, $parcel_number, $weight, $product_category, $payment_method, $total, $total_text, $status, $user['id']]);
        $ins_id = (int)$db->lastInsertId();
    }

    $itemStmt = $db->prepare("INSERT INTO insurance_items (purchase_id, qty, description, declared_value, rate, total) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($items as $it) {
        $qty = (int)($it['qty'] ?? 1);
        $description = sanitize($it['description'] ?? '');
        $decl = (float)($it['declared_value'] ?? ($it['unit_price'] ?? 0));
        $rate = (float)($it['rate'] ?? 0);
        $rowTotal = round($decl * ($rate / 100) * $qty, 2);
        $itemStmt->execute([$ins_id, $qty, $description, $decl, $rate, $rowTotal]);
    }

    $db->commit();

    echo json_encode(['success' => true, 'id' => $ins_id]);

} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
