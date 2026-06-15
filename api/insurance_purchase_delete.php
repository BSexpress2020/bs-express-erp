<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/audit.php';
header('Content-Type: application/json');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode(['success' => false, 'message' => 'ID ไม่ถูกต้อง']);
    exit;
}

$id = (int) $_GET['id'];

try {
    $db = getPDO();

    $snap = $db->prepare('SELECT id, ins_code, insured_name, policy_no, premium FROM insurance_purchases WHERE id = ?');
    $snap->execute([$id]);
    $snapshot = $snap->fetch(PDO::FETCH_ASSOC) ?: [];

    $db->prepare('DELETE FROM insurance_items WHERE purchase_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM insurance_purchases WHERE id = ?')->execute([$id]);

    $insCode = $snapshot['ins_code'] ?? "ID:{$id}";
    logActivity('delete', 'insurance_purchase', $id, "ลบรายการประกัน {$insCode}", $snapshot);

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
