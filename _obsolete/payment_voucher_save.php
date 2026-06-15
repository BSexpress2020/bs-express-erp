<?php
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success'=>false,'message'=>'Invalid request']); exit;
}
try {
    $db = new PDO('sqlite:' . DB_PATH);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $id = isset($_POST['pv_id']) && $_POST['pv_id'] ? intval($_POST['pv_id']) : null;
    $pv_code = trim($_POST['pv_code'] ?? '');
    $date = trim($_POST['pv_date'] ?? '');
    $payee = trim($_POST['payee'] ?? '');
    $payee_idcard = trim($_POST['payee_idcard'] ?? '');
    $payee_address = trim($_POST['payee_address'] ?? '');
    $remark = trim($_POST['remark'] ?? '');
    $status = trim($_POST['status'] ?? 'รอตรวจสอบ');
    $items = json_decode($_POST['items'] ?? '[]', true);
    if(!$date) $date = date('Y-m-d');
    if(!$pv_code && !$id) {
        // Auto-generate pv_code: PVYYYY-XXX
        $year = date('Y', strtotime($date ?: 'now'));
        $prefix = "PV{$year}-";
        $stmt = $db->prepare("SELECT pv_code FROM payment_vouchers WHERE pv_code LIKE ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$prefix . '%']);
        $last = $stmt->fetchColumn();
        if ($last && preg_match('/PV\d{4}-(\d+)/', $last, $m)) {
            $next = str_pad(intval($m[1]) + 1, 3, '0', STR_PAD_LEFT);
        } else {
            $next = '001';
        }
        $pv_code = $prefix . $next;
    }
    if(!$pv_code || !$date || !$payee || !$items || !is_array($items) || count($items)==0) {
        echo json_encode(['success'=>false,'message'=>'กรุณากรอกข้อมูลให้ครบถ้วน']); exit;
    }
    // คำนวณยอดรวม
    $total = 0;
    foreach($items as $it) {
        $total += floatval($it['total']);
    }
    $total_text = '-'; // สามารถแปลงเป็นข้อความได้ภายหลัง
    if($id) {
        // update
        $stmt = $db->prepare("UPDATE payment_vouchers SET pv_code=?, date=?, payee_name=?, payee_address=?, payee_idcard=?, remark=?, total=?, total_text=?, status=?, updated_at=datetime('now') WHERE id=?");
        $stmt->execute([$pv_code, $date, $payee, $payee_address, $payee_idcard, $remark, $total, $total_text, $status, $id]);
        // ลบรายการเดิม
        $db->prepare("DELETE FROM payment_voucher_items WHERE voucher_id=?")->execute([$id]);
    } else {
        // insert
        $stmt = $db->prepare("INSERT INTO payment_vouchers (pv_code, date, payee_name, payee_address, payee_idcard, remark, total, total_text, status, created_at) VALUES (?,?,?,?,?,?,?,?,?,datetime('now'))");
        $stmt->execute([$pv_code, $date, $payee, $payee_address, $payee_idcard, $remark, $total, $total_text, $status]);
        $id = $db->lastInsertId();
    }
    // เพิ่มรายการจ่ายย่อย
    $stmt = $db->prepare("INSERT INTO payment_voucher_items (voucher_id, qty, description, unit_price, total) VALUES (?,?,?,?,?)");
    foreach($items as $it) {
        $stmt->execute([$id, $it['qty'], $it['description'], $it['unit_price'], $it['total']]);
    }
    echo json_encode(['success'=>true]);
} catch(Exception $e) {
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
} 