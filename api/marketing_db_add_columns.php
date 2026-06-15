<?php
// api/marketing_db_add_columns.php
// ใช้สำหรับอัปเดตฐานข้อมูลเมื่อมีการเพิ่มฟีเจอร์ใหม่
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// ตรวจสอบสิทธิ์ Admin
requireApiLogin();
$currentUser = getCurrentUser();
if (($currentUser['role'] ?? '') !== 'admin') {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Forbidden: Admin access required.']);
    exit;
}

// โหลด Class Database
if (file_exists(__DIR__ . '/../includes/classes/Database.php')) {
    require_once __DIR__ . '/../includes/classes/Database.php';
}

echo '<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><title>Update Database</title>';
echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
echo '<style>body{padding:20px;background:#f8f9fa;} .card{max-width:600px;margin:0 auto;box-shadow:0 4px 6px rgba(0,0,0,0.1);}</style>';
echo '</head><body>';
echo '<div class="card"><div class="card-header bg-primary text-white"><h4><i class="fas fa-database"></i> อัปเดตโครงสร้างฐานข้อมูล</h4></div><div class="card-body">';

try {
    // เชื่อมต่อฐานข้อมูล
    if (class_exists('Database')) {
        $pdo = Database::getInstance()->getConnection();
    } elseif (isset($pdo) && $pdo instanceof PDO) {
        $pdo = $pdo;
    } else {
        throw new Exception("ไม่พบการเชื่อมต่อฐานข้อมูล");
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // --- 1. ตรวจสอบตาราง marketing_contents (ส่วนเดิม) ---
    echo "<h5>1. ตรวจสอบตาราง marketing_contents</h5>";
    $columnsToAddContents = [
        "metric_views" => "INTEGER DEFAULT 0",
        "metric_followers" => "INTEGER DEFAULT 0",
        "metric_likes" => "INTEGER DEFAULT 0",     // กดไลค์
        "metric_comments" => "INTEGER DEFAULT 0",  // คอมเมนต์
        "metric_saves" => "INTEGER DEFAULT 0",     // กดบันทึก
        "metric_shares" => "INTEGER DEFAULT 0"     // แชร์
    ];

    echo "<ul class='list-group mb-3'>";
    foreach ($columnsToAddContents as $colName => $colType) {
        try {
            $sql = "ALTER TABLE marketing_contents ADD COLUMN $colName $colType";
            $pdo->exec($sql);
            echo "<li class='list-group-item list-group-item-success'>✔ เพิ่มคอลัมน์ <strong>$colName</strong> สำเร็จ</li>";
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'duplicate column') !== false || strpos($e->getMessage(), 'already exists') !== false) {
                echo "<li class='list-group-item list-group-item-warning'>• คอลัมน์ <strong>$colName</strong> มีอยู่แล้ว (ข้าม)</li>";
            } else {
                echo "<li class='list-group-item list-group-item-danger'>✘ ไม่สามารถเพิ่ม <strong>$colName</strong>: " . $e->getMessage() . "</li>";
            }
        }
    }
    echo "</ul>";
    
    // --- 2. ตรวจสอบตาราง marketing_targets (ส่วนใหม่) ---
    echo "<h5>2. ตรวจสอบตาราง marketing_targets</h5>";
    
    // สร้างตารางถ้ายังไม่มี
    $pdo->exec("CREATE TABLE IF NOT EXISTS marketing_targets (
        id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
        metric_key VARCHAR(50) NOT NULL UNIQUE,
        target_value DECIMAL(15, 2) DEFAULT 0,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )");
    
    // เพิ่มคอลัมน์ target_month
    echo "<ul class='list-group mb-3'>";
    $columnsToAddTargets = [
        "target_month" => "VARCHAR(7) DEFAULT '2025-01'" // Format YYYY-MM
    ];

    foreach ($columnsToAddTargets as $colName => $colType) {
        try {
            $sql = "ALTER TABLE marketing_targets ADD COLUMN $colName $colType";
            $pdo->exec($sql);
            echo "<li class='list-group-item list-group-item-success'>✔ เพิ่มคอลัมน์ <strong>$colName</strong> สำเร็จ</li>";
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'duplicate column') !== false || strpos($e->getMessage(), 'already exists') !== false) {
                echo "<li class='list-group-item list-group-item-warning'>• คอลัมน์ <strong>$colName</strong> มีอยู่แล้ว (ข้าม)</li>";
            } else {
                echo "<li class='list-group-item list-group-item-danger'>✘ ไม่สามารถเพิ่ม <strong>$colName</strong>: " . $e->getMessage() . "</li>";
            }
        }
    }
    echo "</ul>";

    echo "<hr><div class='text-center'>";
    echo "<h5 class='text-success'>ดำเนินการเสร็จสิ้น!</h5>";
    echo "<a href='../pages/marketing_content.php' class='btn btn-primary me-2'>กลับไปหน้า Content</a>";
    echo "<a href='../pages/marketing_scorecard.php' class='btn btn-outline-primary'>กลับไปหน้า Scorecard</a>";
    echo "</div>";

} catch (Exception $e) {
    echo "<div class='alert alert-danger'><strong>Error:</strong> " . $e->getMessage() . "</div>";
}

echo '</div></div></body></html>';
?>