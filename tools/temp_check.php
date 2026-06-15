<?php
require_once 'includes/db.php';
$pdo = getPDO();
$stmt = $pdo->query('SELECT COUNT(*) as total, COUNT(district_id) as with_district FROM subdistricts');
$result = $stmt->fetch();
echo 'Total subdistricts: ' . $result['total'] . ', With district_id: ' . $result['with_district'] . PHP_EOL;

// ตรวจสอบจำนวน orphaned subdistricts
$stmt = $pdo->query('SELECT COUNT(*) as orphaned FROM subdistricts s LEFT JOIN districts d ON s.district_id = d.id WHERE d.id IS NULL');
$result = $stmt->fetch();
echo 'Orphaned subdistricts: ' . $result['orphaned'] . PHP_EOL;

// ตรวจสอบ district_id ที่ไม่ถูกต้อง
$stmt = $pdo->query('SELECT DISTINCT s.district_id FROM subdistricts s WHERE s.district_id NOT IN (SELECT id FROM districts)');
$invalid_districts = $stmt->fetchAll(PDO::FETCH_COLUMN);
echo 'Invalid district_ids: ' . count($invalid_districts) . PHP_EOL;
if (count($invalid_districts) > 0) {
    echo 'Sample invalid district_ids: ' . implode(', ', array_slice($invalid_districts, 0, 5)) . PHP_EOL;
}
?>