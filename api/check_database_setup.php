<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/check_database_setup.php - ตรวจสอบและแก้ไขโครงสร้างฐานข้อมูล
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = getPDO();
    $results = [];

    // 1. ตรวจสอบ Index ที่มีอยู่
    $stmt = $pdo->query("
        SELECT name, sql 
        FROM sqlite_master 
        WHERE type='index' 
        AND tbl_name='team_scorecard_standards'
    ");
    $indexes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $results['existing_indexes'] = $indexes;

    // 2. ตรวจสอบว่ามี UNIQUE constraint หรือไม่
    $hasUniqueConstraint = false;
    foreach ($indexes as $index) {
        if ($index['sql'] !== null && stripos($index['sql'], 'UNIQUE') !== false) {
            $hasUniqueConstraint = true;
            break;
        }
    }
    $results['has_unique_constraint'] = $hasUniqueConstraint;

    // 3. ถ้าไม่มี ให้สร้าง
    if (!$hasUniqueConstraint) {
        try {
            $pdo->exec("
                CREATE UNIQUE INDEX IF NOT EXISTS idx_team_scorecard_unique 
                ON team_scorecard_standards(team_id, scorecard_type, metric)
            ");
            $results['unique_index_created'] = true;
            $results['message'] = 'สร้าง UNIQUE index สำเร็จ';
        } catch (PDOException $e) {
            $results['unique_index_created'] = false;
            $results['error'] = 'ไม่สามารถสร้าง UNIQUE index: ' . $e->getMessage();
        }
    } else {
        $results['message'] = 'UNIQUE constraint มีอยู่แล้ว';
    }

    // 4. ตรวจสอบข้อมูลในตาราง
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM team_scorecard_standards");
    $results['total_records'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

    // 5. ตรวจสอบ duplicate records
    $stmt = $pdo->query("
        SELECT team_id, scorecard_type, metric, COUNT(*) as count
        FROM team_scorecard_standards
        GROUP BY team_id, scorecard_type, metric
        HAVING count > 1
    ");
    $duplicates = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $results['duplicate_records'] = $duplicates;

    echo json_encode([
        'success' => true,
        'data' => $results
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
?>