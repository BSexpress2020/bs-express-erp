<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

try {
    $db = getPDO();

    // รูปแบบ: PV-YYYYMM-NNN (เช่น PV-202405-001)
    $prefix = 'PV-' . date('Ym') . '-';
    
    // ค้นหา pv_code ล่าสุดของเดือนปัจจุบัน
    $sql = "SELECT pv_code FROM payment_vouchers WHERE pv_code LIKE :prefix ORDER BY pv_code DESC LIMIT 1";
    $stmt = $db->prepare($sql);
    $stmt->execute([':prefix' => $prefix . '%']);
    $last_pv_code = $stmt->fetchColumn();

    $next_number = 1;
    if ($last_pv_code) {
        // ดึงเลขรันนิ่ง 3 ตัวท้ายออกมา (เช่น จาก PV-202405-009 จะได้ '009')
        $last_running_number = (int) substr($last_pv_code, -3);
        $next_number = $last_running_number + 1;
    }

    // จัดรูปแบบให้เป็นเลข 3 หลักเสมอ (เช่น 1 -> '001', 12 -> '012')
    $new_running_number = str_pad($next_number, 3, '0', STR_PAD_LEFT);

    // ประกอบร่างเป็นเลขที่เอกสารใหม่
    $next_pv_code = $prefix . $new_running_number;

    // ส่งผลลัพธ์กลับไปเป็น JSON
    echo json_encode(['success' => true, 'next_pv_code' => $next_pv_code]);

} catch (Exception $e) {
    // กรณีเกิดข้อผิดพลาด
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'ไม่สามารถสร้างเลขที่เอกสารได้: ' . $e->getMessage()]);
}