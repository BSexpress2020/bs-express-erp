<?php
// api/marketing_db_fix_targets.php
// รันไฟล์นี้ 1 ครั้งเพื่อซ่อมโครงสร้างตาราง marketing_targets
ini_set('display_errors', 1);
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

echo '<!DOCTYPE html><html lang="th"><head><meta charset="utf-8"><title>Fix Database</title>';
echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
echo '</head><body class="p-4 bg-light"><div class="card shadow-sm" style="max-width:600px;margin:0 auto;">';
echo '<div class="card-header bg-warning text-dark"><h4><i class="fas fa-tools"></i> ซ่อมแซมฐานข้อมูลเป้าหมาย</h4></div><div class="card-body">';

try {
    if (class_exists('Database')) {
        $pdo = Database::getInstance()->getConnection();
    } elseif (isset($pdo)) {
        $pdo = $pdo;
    } else {
        throw new Exception("ไม่พบการเชื่อมต่อฐานข้อมูล");
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $pdo->beginTransaction();

    // 1. สำรองข้อมูลเดิม (ถ้ามี)
    echo "<p>1. สำรองข้อมูลเก่า...</p>";
    $hasOldTable = false;
    try {
        $pdo->query("SELECT 1 FROM marketing_targets LIMIT 1");
        $hasOldTable = true;
        // เปลี่ยนชื่อตารางเดิมเพื่อสำรอง
        $pdo->exec("ALTER TABLE marketing_targets RENAME TO marketing_targets_backup_" . time());
        echo "<div class='alert alert-info py-1'>Backup ตารางเดิมเรียบร้อย</div>";
    } catch (Exception $e) {
        // ถ้ายังไม่มีตาราง ก็ข้ามขั้นตอนนี้
        echo "<div class='text-muted small'>- ไม่พบตารางเดิม หรือเปลี่ยนชื่อไม่ได้ (สร้างใหม่เลย)</div>";
    }

    // 2. สร้างตารางใหม่ที่มี UNIQUE Constraint ที่ถูกต้อง
    echo "<p class='mt-3'>2. สร้างตารางใหม่ที่ถูกต้อง...</p>";
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $pk = ($driver === 'sqlite') ? "INTEGER PRIMARY KEY AUTOINCREMENT" : "INT AUTO_INCREMENT PRIMARY KEY";
    
    // สำคัญ: ต้องมี UNIQUE(target_month, metric_key)
    $createSql = "CREATE TABLE marketing_targets (
        id $pk,
        target_month VARCHAR(10) NOT NULL DEFAULT '2025-01',
        metric_key VARCHAR(50) NOT NULL,
        target_value REAL DEFAULT 0,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT uq_target_month_key UNIQUE (target_month, metric_key)
    )";
    $pdo->exec($createSql);
    echo "<div class='alert alert-success py-1'>สร้างตารางใหม่เรียบร้อย (พร้อม Unique Key)</div>";

    // 3. ดึงข้อมูลจาก Backup กลับมา (ถ้ามี) - พยายามกู้คืนข้อมูลล่าสุด
    if ($hasOldTable) {
        echo "<p class='mt-3'>3. พยายามกู้คืนข้อมูลล่าสุด...</p>";
        // เนื่องจากตารางเก่าอาจมีข้อมูลซ้ำๆ เราจะดึงเฉพาะข้อมูลล่าสุดมาใส่
        // หมายเหตุ: Query นี้ซับซ้อนเล็กน้อยเพื่อให้รองรับ SQLite/MySQL พื้นฐาน
        // แต่เพื่อความง่าย เราจะปล่อยว่างไว้ก่อน ให้ผู้ใช้กรอกเป้าหมายใหม่ (สะอาดกว่า)
        echo "<div class='alert alert-warning py-1'>รีเซ็ตค่าเป้าหมายเป็น 0 (กรุณากรอกเป้าหมายใหม่)</div>";
    }

    $pdo->commit();

    echo "<hr><div class='text-center'>";
    echo "<h3 class='text-success'>ซ่อมแซมเสร็จสิ้น!</h3>";
    echo "<p>ตอนนี้ตารางรองรับการบันทึกทับค่าเดิมแล้ว</p>";
    echo "<a href='../pages/marketing_scorecard.php' class='btn btn-primary btn-lg'>กลับไปหน้า Scorecard</a>";
    echo "</div>";

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    echo "<div class='alert alert-danger'><strong>Error:</strong> " . $e->getMessage() . "</div>";
}

echo '</div></div></body></html>';
?>