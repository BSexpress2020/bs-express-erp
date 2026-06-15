<?php
/**
 * check_subdistricts.php
 * Check subdistricts with postal codes
 */

echo "<h1>ตรวจสอบข้อมูลตำบล</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    $stmt = $pdo->query('SELECT COUNT(*) as total FROM subdistricts');
    $total = $stmt->fetch()['total'];
    echo "จำนวนตำบลทั้งหมด: {$total}\n";

    $stmt = $pdo->query('SELECT COUNT(*) as with_postal FROM subdistricts WHERE postal_code IS NOT NULL AND postal_code != ""');
    $with_postal = $stmt->fetch()['with_postal'];
    echo "ตำบลที่มีรหัสไปรษณีย์: {$with_postal}\n";

    echo "\nตัวอย่างตำบลที่มีรหัสไปรษณีย์:\n";
    $stmt = $pdo->query('SELECT s.name as subdistrict, d.name as district, p.name as province, s.postal_code FROM subdistricts s JOIN districts d ON s.district_id = d.id JOIN provinces p ON d.province_id = p.id WHERE s.postal_code IS NOT NULL AND s.postal_code != "" LIMIT 10');
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        echo "{$row['subdistrict']} - {$row['district']} - {$row['province']} : {$row['postal_code']}\n";
    }

} catch (Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
?></content>
<parameter name="filePath">\\nas-bssai5\web\bs-admin\check_subdistricts.php