<?php
/**
 * export_customer_locations.php
 * ส่งออกข้อมูล customer_locations เป็น CSV
 */

echo "<h1>ส่งออกข้อมูล customer_locations</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // เลือกข้อมูลทั้งหมด
    $stmt = $pdo->query('SELECT * FROM customer_locations ORDER BY id');
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "พบข้อมูลทั้งหมด: " . count($records) . " รายการ\n\n";

    // สร้างไฟล์ CSV
    $csvFile = __DIR__ . '/customer_locations_export.csv';

    $fp = fopen($csvFile, 'w');

    // เขียน header
    fputcsv($fp, array_keys($records[0]), ',', '"', '\\');

    // เขียนข้อมูล
    foreach ($records as $record) {
        fputcsv($fp, $record, ',', '"', '\\');
    }

    fclose($fp);

    echo "ส่งออกไฟล์ CSV เสร็จสิ้น: " . $csvFile . "\n";
    echo "จำนวนแถว: " . (count($records) + 1) . " (รวม header)\n";

} catch(Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
?>