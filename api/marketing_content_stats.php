<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/marketing_content_stats.php
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

try {
    $pdo = Database::getInstance()->getConnection();

    // 1. นับจำนวนคอนเทนต์ทั้งหมด
    $stmt = $pdo->query("SELECT COUNT(*) FROM marketing_contents");
    $total = $stmt->fetchColumn();

    // 2. นับจำนวนแยกตามประเภท
    $stmt = $pdo->query("SELECT content_type, COUNT(*) as count FROM marketing_contents GROUP BY content_type");
    $typeCounts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    // 3. (NEW) นับจำนวนที่รออัปเดตผลลัพธ์ (Status=done, ผ่านมา 7 วัน, ยอดวิว=0)
    // Logic: publish_date <= วันที่ปัจจุบัน - 7 วัน
    $sevenDaysAgo = date('Y-m-d', strtotime('-7 days'));
    $sqlPending = "SELECT COUNT(*) FROM marketing_contents 
                   WHERE status = 'done' 
                   AND publish_date <= :seven_days_ago 
                   AND metric_views = 0"; // สมมติว่าถ้า View = 0 คือยังไม่ได้กรอก
    $stmt = $pdo->prepare($sqlPending);
    $stmt->execute([':seven_days_ago' => $sevenDaysAgo]);
    $pendingCount = $stmt->fetchColumn();

    $data = [
        'total' => (int)$total,
        'video' => (int)($typeCounts['video'] ?? 0),
        'post'  => (int)($typeCounts['post'] ?? 0),
        'short' => (int)($typeCounts['short'] ?? 0),
        'pending_results' => (int)$pendingCount // ส่งค่าใหม่กลับไป
    ];

    echo json_encode(['success' => true, 'data' => $data]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}