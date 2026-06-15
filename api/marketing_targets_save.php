<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/marketing_targets_save.php
ob_start(); // ป้องกัน Warning/Notice
header('Content-Type: application/json');

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

try {
    $pdo = Database::getInstance()->getConnection();
    
    // ตรวจสอบประเภทฐานข้อมูล (sqlite หรือ mysql)
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $isSqlite = ($driver === 'sqlite');

    // รับค่าเดือนเป้าหมาย
    $targetMonth = $_POST['target_month'] ?? date('Y-m');
    if (empty($targetMonth)) {
        throw new Exception('Invalid target month');
    }

    // Whitelist ค่าที่อนุญาต
    $baseMetrics = ['views', 'followers', 'likes', 'comments', 'saves', 'shares', 'engage', 'er'];
    $prefixes = ['', 'facebook_', 'tiktok_', 'instagram_', 'reels_', 'youtube_', 'line_'];
    
    $keysToUpdate = [];
    foreach ($prefixes as $prefix) {
        foreach ($baseMetrics as $metric) {
            $keysToUpdate[] = $prefix . $metric;
        }
    }
    
    // ฟังก์ชันสำหรับสร้างตาราง (แยกออกมาเพื่อให้เรียกใช้ซ้ำได้)
    $createTableIfNeeded = function() use ($pdo, $isSqlite) {
        $pk = $isSqlite ? "INTEGER PRIMARY KEY AUTOINCREMENT" : "INT AUTO_INCREMENT PRIMARY KEY";
        $sql = "CREATE TABLE IF NOT EXISTS marketing_targets (
            id $pk, 
            target_month VARCHAR(10) NOT NULL,
            metric_key VARCHAR(50) NOT NULL,
            target_value REAL DEFAULT 0,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT uq_target UNIQUE (target_month, metric_key)
        )";
        $pdo->exec($sql);
    };

    // เตรียม SQL ตามชนิดฐานข้อมูล
    if ($isSqlite) {
        // SQLite Syntax
        $sql = "INSERT INTO marketing_targets (target_month, metric_key, target_value, updated_at) 
                VALUES (:month, :key, :val, :updated_at)
                ON CONFLICT(target_month, metric_key) DO UPDATE SET 
                    target_value = excluded.target_value,
                    updated_at = excluded.updated_at";
    } else {
        // MySQL Syntax
        $sql = "INSERT INTO marketing_targets (target_month, metric_key, target_value, updated_at) 
                VALUES (:month, :key, :val, :updated_at)
                ON DUPLICATE KEY UPDATE 
                    target_value = VALUES(target_value),
                    updated_at = VALUES(updated_at)";
    }

    // เริ่มการบันทึก
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare($sql);
        $now = date('Y-m-d H:i:s');

        foreach ($keysToUpdate as $key) {
            if (isset($_POST[$key])) {
                $val = ($_POST[$key] === '') ? 0 : (float)$_POST[$key];
                $stmt->execute([
                    ':month' => $targetMonth,
                    ':key' => $key, 
                    ':val' => $val,
                    ':updated_at' => $now
                ]);
            }
        }
        $pdo->commit();

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        
        // ถ้า Error เพราะไม่มีตาราง ให้สร้างตารางแล้วลองใหม่ 1 ครั้ง
        $msg = strtolower($e->getMessage());
        if (strpos($msg, 'no such table') !== false || strpos($msg, 'doesn\'t exist') !== false) {
            
            $createTableIfNeeded(); // สร้างตาราง
            
            // ลองบันทึกอีกรอบ
            $pdo->beginTransaction();
            $stmt = $pdo->prepare($sql);
            $now = date('Y-m-d H:i:s');
            foreach ($keysToUpdate as $key) {
                if (isset($_POST[$key])) {
                    $val = ($_POST[$key] === '') ? 0 : (float)$_POST[$key];
                    $stmt->execute([
                        ':month' => $targetMonth,
                        ':key' => $key, 
                        ':val' => $val,
                        ':updated_at' => $now
                    ]);
                }
            }
            $pdo->commit();
        } else {
            throw $e; // ถ้าไม่ใช่เรื่องตารางหาย ให้แจ้ง Error เดิม
        }
    }

    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => true, 'message' => "Targets updated successfully"]);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (ob_get_length()) ob_clean();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>