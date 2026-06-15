<?php
/**
 * Migration: Add auto-calculation fields to insurance_purchases
 * Fields: weight (kg), product_category (enum), auto_insurance_amount (calculated)
 */

require_once __DIR__ . '/../includes/functions.php';

try {
    $db = getPDO();
    
    // Check if columns exist
    $columns = $db->query("PRAGMA table_info(insurance_purchases)")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($columns, 'name');
    
    if (!in_array('weight', $colNames)) {
        $db->exec("ALTER TABLE insurance_purchases ADD COLUMN weight REAL DEFAULT 0");
        echo "✓ เพิ่มคอลัมน์ weight สำเร็จ\n";
    }
    
    if (!in_array('product_category', $colNames)) {
        $db->exec("ALTER TABLE insurance_purchases ADD COLUMN product_category TEXT DEFAULT 'other'");
        echo "✓ เพิ่มคอลัมน์ product_category สำเร็จ\n";
    }
    
    if (!in_array('auto_insurance_amount', $colNames)) {
        $db->exec("ALTER TABLE insurance_purchases ADD COLUMN auto_insurance_amount REAL DEFAULT 0");
        echo "✓ เพิ่มคอลัมน์ auto_insurance_amount สำเร็จ\n";
    }
    
    echo "\nสำเร็จ: อัพเดตโครงสร้างตาราง insurance_purchases แล้ว\n";
    
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
