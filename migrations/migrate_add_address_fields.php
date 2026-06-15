<?php
require_once __DIR__ . '/../includes/db.php';

try {
    $pdo = getPDO();

    // เพิ่มฟิลด์ใหม่ในตาราง customer_locations (แบบปลอดภัย)
    $columns = ['subdistrict', 'district', 'province', 'postal_code'];
    foreach ($columns as $col) {
        try {
            $pdo->exec("ALTER TABLE customer_locations ADD COLUMN {$col} TEXT");
            echo "✓ Added column $col\n";
        } catch (Exception $e) {
            echo "• Column $col already exists or could not be added: " . $e->getMessage() . "\n";
        }
    }

    echo "Migration completed: Checked subdistrict, district, province, postal_code columns.\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
?>