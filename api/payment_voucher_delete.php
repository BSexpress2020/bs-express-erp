<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/audit.php';
header('Content-Type: application/json');

if (!isset($_GET['id'])) { echo json_encode(['success' => false, 'message' => 'Missing id']); exit; }
$id = intval($_GET['id']);

try {
    $db = getPDO();

    $snap = $db->prepare('SELECT id, pv_code, pv_date, payee, status FROM payment_vouchers WHERE id = ?');
    $snap->execute([$id]);
    $snapshot = $snap->fetch(PDO::FETCH_ASSOC) ?: [];

    $db->prepare('DELETE FROM payment_voucher_items WHERE voucher_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM payment_vouchers WHERE id = ?')->execute([$id]);

    $pvCode = $snapshot['pv_code'] ?? "ID:{$id}";
    logActivity('delete', 'payment_voucher', $id, "ลบใบสำคัญจ่าย {$pvCode}", $snapshot);

    echo json_encode(['success' => true]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}