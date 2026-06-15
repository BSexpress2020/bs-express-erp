<?php
/**
 * check_address_data.php
 * ไฟล์สำหรับตรวจสอบข้อมูลที่อยู่ที่มีอยู่ในฐานข้อมูล
 */

require_once __DIR__ . '/includes/functions.php';
requireLogin();
requireAdmin();

echo "<h1>ตรวจสอบข้อมูลที่อยู่</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // นับจำนวนทั้งหมด
    $stmt = $pdo->query('SELECT COUNT(*) as total FROM customer_locations');
    $total = $stmt->fetch()['total'];
    echo "จำนวนจุดรับพัสดุทั้งหมด: {$total}\n";

    // นับที่มีที่อยู่
    $stmt = $pdo->query('SELECT COUNT(*) as with_address FROM customer_locations WHERE address IS NOT NULL AND address != ""');
    $with_address = $stmt->fetch()['with_address'];
    echo "จุดรับพัสดุที่มีที่อยู่: {$with_address}\n";

    // นับที่มีข้อมูลตำบล อำเภอ จังหวัด
    $stmt = $pdo->query('SELECT COUNT(*) as with_details FROM customer_locations WHERE subdistrict IS NOT NULL AND subdistrict != ""');
    $with_details = $stmt->fetch()['with_details'];
    echo "จุดรับพัสดุที่มีข้อมูลตำบล อำเภอ จังหวัด: {$with_details}\n";

    // แสดงตัวอย่างที่อยู่
    echo "\nตัวอย่างที่อยู่ที่มีอยู่:\n";
    $stmt = $pdo->query('SELECT id, address, subdistrict, district, province, postal_code FROM customer_locations WHERE address IS NOT NULL AND address != "" LIMIT 10');
    $addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach($addresses as $addr) {
        echo "ID {$addr['id']}: {$addr['address']}\n";
        if ($addr['subdistrict'] || $addr['district'] || $addr['province']) {
            echo "  → ตำบล: {$addr['subdistrict']}, อำเภอ: {$addr['district']}, จังหวัด: {$addr['province']}, รหัสไปรษณีย์: {$addr['postal_code']}\n";
        } else {
            echo "  → ยังไม่มีข้อมูลตำบล อำเภอ จังหวัด\n";
        }
        echo "\n";
    }

} catch(Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
?></content>
<parameter name="filePath">d:\admin-สำรอง\check_address_data.php