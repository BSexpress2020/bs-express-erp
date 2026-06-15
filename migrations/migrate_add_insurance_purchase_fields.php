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
    <title>Migration: Alter insurance_purchases</title>
    <style>body{font-family:Arial,Helvetica,sans-serif;padding:20px;background:#f6f8fa} .box{background:#fff;padding:18px;border-radius:6px;box-shadow:0 2px 8px rgba(0,0,0,0.06)}</style>
</head>
<body>
<div class="box">
<h2>เพิ่มคอลัมน์ `weight`, `product_category`, `auto_calc` ให้กับตาราง <code>insurance_purchases</code></h2>
<?php
try {
    $pdo = new PDO('sqlite:' . $db_path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Add columns if not exists (SQLite allows ADD COLUMN)
    $cols = [];
    $stmt = $pdo->query("PRAGMA table_info('insurance_purchases')");
    $existing = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($existing as $c) $cols[$c['name']] = true;

    if (!isset($cols['weight'])) {
        $pdo->exec("ALTER TABLE insurance_purchases ADD COLUMN weight REAL DEFAULT 0;");
        echo '<div style="padding:12px;background:#e8f8f0;border-left:4px solid #2ecc71;margin-bottom:12px;">เพิ่มคอลัมน์ <code>weight</code> แล้ว</div>';
    } else echo '<div>คอลัมน์ <code>weight</code> มีอยู่แล้ว</div>';

    if (!isset($cols['product_category'])) {
        $pdo->exec("ALTER TABLE insurance_purchases ADD COLUMN product_category TEXT DEFAULT '';");
        echo '<div style="padding:12px;background:#e8f8f0;border-left:4px solid #2ecc71;margin-bottom:12px;">เพิ่มคอลัมน์ <code>product_category</code> แล้ว</div>';
    } else echo '<div>คอลัมน์ <code>product_category</code> มีอยู่แล้ว</div>';

    if (!isset($cols['auto_calc'])) {
        $pdo->exec("ALTER TABLE insurance_purchases ADD COLUMN auto_calc INTEGER DEFAULT 0;");
        echo '<div style="padding:12px;background:#e8f8f0;border-left:4px solid #2ecc71;margin-bottom:12px;">เพิ่มคอลัมน์ <code>auto_calc</code> แล้ว</div>';
    } else echo '<div>คอลัมน์ <code>auto_calc</code> มีอยู่แล้ว</div>';

    echo '<h4>เสร็จสิ้น</h4>';
} catch (Exception $e) {
    echo '<div style="padding:12px;background:#fee; border-left:4px solid #e74c3c;">เกิดข้อผิดพลาด: ' . htmlspecialchars($e->getMessage()) . '</div>';
}
?>
</div>
</body>
</html>
