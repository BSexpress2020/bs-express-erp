<?php
// api/odometer_queue_count.php
// คืนจำนวนรายการรอตรวจในคิว (ใช้ให้หน้า ค่าน้ำมัน(ไมล์) คอยเช็คว่ามีรูปใหม่เข้ามาไหม)
require_once __DIR__ . '/../includes/api_guard.php';   // login + CSRF
header('Content-Type: application/json; charset=utf-8');

try {
    $n = (int) getPDO()->query("SELECT COUNT(*) FROM odometer_queue WHERE status = 'pending'")->fetchColumn();
    echo json_encode(['success' => true, 'count' => $n]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'count' => 0]);
}
