<?php
/**
 * check_postal_codes.php
 * ไฟล์สำหรับตรวจสอบข้อมูลรหัสไปรษณีย์
 */

echo "<h1>ตรวจสอบข้อมูลรหัสไปรษณีย์</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // นับจำนวนทั้งหมด
    $stmt = $pdo->query('SELECT COUNT(*) as total FROM customer_locations');
    $total = $stmt->fetch()['total'];
    echo "จำนวนจุดรับพัสดุทั้งหมด: {$total}\n";

    // นับที่มีรหัสไปรษณีย์
    $stmt = $pdo->query('SELECT COUNT(*) as with_postal FROM customer_locations WHERE postal_code IS NOT NULL AND postal_code != ""');
    $with_postal = $stmt->fetch()['with_postal'];
    echo "จุดรับพัสดุที่มีรหัสไปรษณีย์: {$with_postal}\n";

    // นับที่ไม่มีรหัสไปรษณีย์
    $without_postal = $total - $with_postal;
    echo "จุดรับพัสดุที่ไม่มีรหัสไปรษณีย์: {$without_postal}\n";

    // แสดงตัวอย่างรหัสไปรษณีย์ที่มีอยู่
    echo "\nตัวอย่างรหัสไปรษณีย์ที่มีอยู่:\n";
    $stmt = $pdo->query('SELECT id, address, postal_code FROM customer_locations WHERE postal_code IS NOT NULL AND postal_code != "" LIMIT 10');
    $addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach($addresses as $addr) {
        echo "ID {$addr['id']}: รหัสไปรษณีย์ {$addr['postal_code']} - {$addr['address']}\n";
    }

    // แสดงตัวอย่างที่ไม่มีรหัสไปรษณีย์
    echo "\nตัวอย่างที่ไม่มีรหัสไปรษณีย์:\n";
    $stmt = $pdo->query('SELECT id, address FROM customer_locations WHERE postal_code IS NULL OR postal_code = "" LIMIT 10');
    $no_postal = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach($no_postal as $addr) {
        echo "ID {$addr['id']}: {$addr['address']}\n";
    }

} catch(Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
?>