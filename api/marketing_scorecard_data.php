<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/marketing_scorecard_data.php
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

try {
    $pdo = Database::getInstance()->getConnection();

    // รับค่า Filter
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';
    $platform = $_GET['platform'] ?? ''; // รับค่า 'Reels' ได้
    $responsiblePerson = $_GET['responsible_person'] ?? ''; // <--- เพิ่ม: รับค่าผู้รับผิดชอบ

    // สร้าง Query
    // เพิ่ม responsible_person ใน SELECT เพื่อให้ Frontend นำไปใช้ต่อได้
    $sql = "SELECT 
                id,
                publish_date as date,
                platform,
                topic as content_title,
                content_type,
                responsible_person, 
                metric_views as views,
                metric_followers as followers,
                metric_comments as comments,
                metric_saves as saves,
                metric_likes as likes,
                metric_shares as shares
            FROM marketing_contents 
            WHERE 1=1";
    
    $params = [];

    if (!empty($dateFrom)) {
        $sql .= " AND publish_date >= :date_from";
        $params[':date_from'] = $dateFrom;
    }
    if (!empty($dateTo)) {
        $sql .= " AND publish_date <= :date_to";
        $params[':date_to'] = $dateTo;
    }
    if (!empty($platform)) {
        $sql .= " AND platform = :platform";
        $params[':platform'] = $platform;
    }
    
    // <--- เพิ่ม: Logic กรองผู้รับผิดชอบ
    if (!empty($responsiblePerson)) {
        $sql .= " AND responsible_person = :responsible_person";
        $params[':responsible_person'] = $responsiblePerson;
    }

    $sql .= " ORDER BY publish_date DESC, id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // แปลงตัวเลขให้เป็น Int เพื่อความถูกต้องในการคำนวณ JS
    foreach ($data as &$row) {
        $row['views'] = (int)$row['views'];
        $row['followers'] = (int)$row['followers'];
        $row['comments'] = (int)$row['comments'];
        $row['saves'] = (int)$row['saves'];
        $row['likes'] = (int)$row['likes'];
        $row['shares'] = (int)$row['shares'];
    }

    echo json_encode(['success' => true, 'data' => $data]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>