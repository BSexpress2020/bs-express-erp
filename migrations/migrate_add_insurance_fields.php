<?php
// Migration: Add weight, product_category, and auto_calc fields to insurance_purchases

$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die('<div style="color: #e74c3c; padding: 20px; font-family: Arial;">ไม่พบไฟล์ฐานข้อมูล: ' . htmlspecialchars($db_path) . '</div>');
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Check if columns already exist
    $columns = $db->query("PRAGMA table_info(insurance_purchases)")->fetchAll(PDO::FETCH_ASSOC);
    $columnNames = array_column($columns, 'name');
    
    $newColumns = ['weight', 'product_category', 'auto_calc'];
    $toAdd = array_diff($newColumns, $columnNames);
    
    if (empty($toAdd)) {
        echo "สำเร็จ: คอลัมน์ weight, product_category, auto_calc มีอยู่แล้ว\n";
        exit;
    }
    
    // Add weight column (decimal)
    if (in_array('weight', $toAdd)) {
        $db->exec("ALTER TABLE insurance_purchases ADD COLUMN weight DECIMAL(8,2)");
        echo "✓ เพิ่มคอลัมน์ weight\n";
    }
    
    // Add product_category column (text)
    if (in_array('product_category', $toAdd)) {
        $db->exec("ALTER TABLE insurance_purchases ADD COLUMN product_category VARCHAR(50)");
        echo "✓ เพิ่มคอลัมน์ product_category\n";
    }
    
    // Add auto_calc flag (boolean/integer)
    if (in_array('auto_calc', $toAdd)) {
        $db->exec("ALTER TABLE insurance_purchases ADD COLUMN auto_calc INTEGER DEFAULT 1");
        echo "✓ เพิ่มคอลัมน์ auto_calc\n";
    }
    
    echo "\nสำเร็จ: เพิ่มคอลัมน์ weight, product_category, auto_calc ลงในตาราง insurance_purchases แล้ว\n";
    
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
?>

