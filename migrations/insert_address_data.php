<?php
require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // Sample districts for Bangkok (กรุงเทพมหานคร)
    $districts = [
        ['name' => 'พระนคร', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ดุสิต', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'หนองจอก', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางรัก', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางเขน', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางกะปิ', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ปทุมวัน', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ป้อมปราบศัตรูพ่าย', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'พระโขนง', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'มีนบุรี', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ลาดกระบัง', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ยานนาวา', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'สัมพันธวงศ์', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'พญาไท', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ธนบุรี', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางกอกใหญ่', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ห้วยขวาง', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'คลองสาน', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ตลิ่งชัน', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางกอกน้อย', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางขุนเทียน', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ภาษีเจริญ', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'หนองแขม', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ราษฎร์บูรณะ', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางพลัด', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ดินแดง', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บึงกุ่ม', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'สาทร', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางซื่อ', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'จตุจักร', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางคอแหลม', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ประเวศ', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'คลองเตย', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'สวนหลวง', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'จอมทอง', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ดอนเมือง', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ราชเทวี', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ลาดพร้าว', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'วัฒนา', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางแค', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'หลักสี่', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'สายไหม', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'คันนายาว', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'สะพานสูง', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'วังทองหลาง', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'คลองสามวา', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางนา', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ทวีวัฒนา', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'ทุ่งครุ', 'province_name' => 'กรุงเทพมหานคร'],
        ['name' => 'บางบอน', 'province_name' => 'กรุงเทพมหานคร']
    ];

    $stmt = $pdo->prepare("INSERT INTO districts (name, province_id) SELECT ?, id FROM provinces WHERE name = ?");
    foreach ($districts as $district) {
        $stmt->execute([$district['name'], $district['province_name']]);
    }

    echo "Inserted districts for Bangkok.\n";

    // Sample subdistricts for a few districts
    $subdistricts = [
        ['name' => 'พระบรมมหาราชวัง', 'district_name' => 'พระนคร', 'postal_code' => '10200'],
        ['name' => 'วังบูรพาภิรมย์', 'district_name' => 'พระนคร', 'postal_code' => '10200'],
        ['name' => 'วัดราชบพิธ', 'district_name' => 'พระนคร', 'postal_code' => '10200'],
        ['name' => 'สำราญราษฎร์', 'district_name' => 'พระนคร', 'postal_code' => '10200'],
        ['name' => 'ศาลเจ้าพ่อเสือ', 'district_name' => 'พระนคร', 'postal_code' => '10200'],
        ['name' => 'เสาชิงช้า', 'district_name' => 'พระนคร', 'postal_code' => '10200'],
        ['name' => 'บวรนิเวศ', 'district_name' => 'พระนคร', 'postal_code' => '10200'],
        ['name' => 'ตลาดยอด', 'district_name' => 'พระนคร', 'postal_code' => '10200'],
        ['name' => 'ชนะสงคราม', 'district_name' => 'พระนคร', 'postal_code' => '10200'],
        ['name' => 'บ้านพานถม', 'district_name' => 'พระนคร', 'postal_code' => '10200'],
        ['name' => 'บางขุนพรหม', 'district_name' => 'ดุสิต', 'postal_code' => '10300'],
        ['name' => 'วชิรพยาบาล', 'district_name' => 'ดุสิต', 'postal_code' => '10300'],
        ['name' => 'สวนจิตรลดา', 'district_name' => 'ดุสิต', 'postal_code' => '10300'],
        ['name' => 'สี่แยกมหานาค', 'district_name' => 'ดุสิต', 'postal_code' => '10300'],
        ['name' => 'ถนนนครไชยศรี', 'district_name' => 'ดุสิต', 'postal_code' => '10300']
    ];

    $stmt = $pdo->prepare("INSERT INTO subdistricts (name, district_id, postal_code) SELECT ?, id, ? FROM districts WHERE name = ?");
    foreach ($subdistricts as $subdistrict) {
        $stmt->execute([$subdistrict['name'], $subdistrict['postal_code'], $subdistrict['district_name']]);
    }

    echo "Inserted sample subdistricts.\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>