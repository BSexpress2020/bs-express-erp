<?php
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die('<div style="color: #e74c3c; padding: 20px; font-family: Arial;">ไม่พบไฟล์ฐานข้อมูล: ' . htmlspecialchars($db_path) . '</div>');
}
?>
<!doctype html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Migration: Create insurance_purchases tables</title>
    <style>body{font-family:Arial,Helvetica,sans-serif;padding:20px;background:#f6f8fa} .box{background:#fff;padding:18px;border-radius:6px;box-shadow:0 2px 8px rgba(0,0,0,0.06)}</style>
</head>
<body>
<div class="box">
<h2>สร้างตารางสำหรับระบบซื้อประกันสินค้า</h2>
<?php
try {
    $pdo = new PDO('sqlite:' . $db_path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create main table
    $pdo->exec("CREATE TABLE IF NOT EXISTS insurance_purchases (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ins_code TEXT UNIQUE,
        date TEXT,
        customer_name TEXT,
        customer_address TEXT,
        customer_phone TEXT,
        parcel_number TEXT,
        total REAL DEFAULT 0,
        total_text TEXT,
        status TEXT DEFAULT 'รอดำเนินการ',
        created_by INTEGER,
        created_at TEXT DEFAULT (datetime('now'))
    );");

    // Create items table
    $pdo->exec("CREATE TABLE IF NOT EXISTS insurance_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        purchase_id INTEGER,
        qty INTEGER DEFAULT 1,
        description TEXT,
        declared_value REAL DEFAULT 0,
        rate REAL DEFAULT 0,
        total REAL DEFAULT 0,
        FOREIGN KEY(purchase_id) REFERENCES insurance_purchases(id) ON DELETE CASCADE
    );");

    echo '<div style="padding:12px;background:#e8f8f0;border-left:4px solid #2ecc71;margin-bottom:12px;">สำเร็จ: สร้างตาราง <code>insurance_purchases</code> และ <code>insurance_items</code> แล้ว (ถ้ายังไม่มี)</div>';
    $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'insurance_%'");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo '<h4>ตารางที่เกี่ยวข้อง:</h4><ul>';
    foreach ($tables as $t) echo '<li>' . htmlspecialchars($t) . '</li>';
    echo '</ul>';

} catch (Exception $e) {
    echo '<div style="padding:12px;background:#fee; border-left:4px solid #e74c3c;">เกิดข้อผิดพลาด: ' . htmlspecialchars($e->getMessage()) . '</div>';
}
?>
</div>
</body>
</html>
