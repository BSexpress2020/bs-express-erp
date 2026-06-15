<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

header('Content-Type: application/json');

// รับค่า timestamp ของการเช็คครั้งล่าสุดจาก client
$since = $_GET['since'] ?? '1970-01-01 00:00:00';

// สร้าง DateTime object ที่ถูกต้องและปลอดภัย
try {
    $sinceDateTime = new DateTime($since);
    // เพิ่ม 1 วินาทีเพื่อป้องกันการดึงข้อมูลเดิมซ้ำ
    $sinceDateTime->modify('+1 second');

    $sinceTimestamp = $sinceDateTime->format('Y-m-d H:i:s');
} catch (Exception $e) {
    // ถ้า timestamp ที่ส่งมาผิดพลาด ให้ใช้ค่าเริ่มต้น
    $sinceTimestamp = '1970-01-01 00:00:00';
}

try {
    $pdo = Database::getInstance()->getConnection();

    // ค้นหารายการที่มีการสร้างหรืออัปเดตใหม่กว่า timestamp ที่ส่งมา
    $sql = "
        SELECT 1
        FROM pickup_jobs
        WHERE COALESCE(updated_at, created_at) > :since
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':since' => $sinceTimestamp]);

    $hasUpdate = $stmt->fetchColumn() !== false;

    echo json_encode([
        'update' => $hasUpdate,
        'timestamp' => date('Y-m-d H:i:s') // ส่งเวลาปัจจุบันกลับไปให้ client อัปเดต
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error']);
}
?>
