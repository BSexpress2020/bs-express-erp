<?php
require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json');
if (!isset($_GET['id'])) { echo json_encode(['success'=>false,'message'=>'Missing id']); exit; }
$id = intval($_GET['id']);
try {
    $db = new PDO('sqlite:' . DB_PATH);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->prepare('DELETE FROM payment_voucher_items WHERE voucher_id=?')->execute([$id]);
    $db->prepare('DELETE FROM payment_vouchers WHERE id=?')->execute([$id]);
    echo json_encode(['success'=>true]);
} catch(Exception $e) {
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
} 