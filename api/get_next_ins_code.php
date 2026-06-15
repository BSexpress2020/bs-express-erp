<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

try {
    $db = getPDO();

    // รูปแบบ: INS-YYYYMM-NNN
    $prefix = 'INS-' . date('Ym') . '-';
    $sql = "SELECT ins_code FROM insurance_purchases WHERE ins_code LIKE :prefix ORDER BY ins_code DESC LIMIT 1";
    $stmt = $db->prepare($sql);
    $stmt->execute([':prefix' => $prefix . '%']);
    $last = $stmt->fetchColumn();

    $next_number = 1;
    if ($last) {
        $last_running = (int) substr($last, -3);
        $next_number = $last_running + 1;
    }
    $new_running = str_pad($next_number, 3, '0', STR_PAD_LEFT);
    $next_code = $prefix . $new_running;

    echo json_encode(['success' => true, 'next_ins_code' => $next_code]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'ไม่สามารถสร้างเลขที่เอกสารได้: ' . $e->getMessage()]);
}
