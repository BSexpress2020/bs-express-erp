<?php
/**
 * update_address_data.php
 * ไฟล์สำหรับอัพเดทข้อมูลตำบล อำเภอ จังหวัด รหัสไปรษณีย์ ใน customer_locations
 * โดยการ parse ข้อมูลที่อยู่ที่มีอยู่แล้ว
 */

echo "<h1>อัพเดทข้อมูลตำบล อำเภอ จังหวัด รหัสไปรษณีย์</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // ฟังก์ชันสำหรับ parse ที่อยู่
    function parseAddress($address) {
        $result = [
            'subdistrict' => '',
            'district' => '',
            'province' => '',
            'postal_code' => ''
        ];

        if (empty($address)) {
            return $result;
        }

        // แปลงเป็น lowercase เพื่อให้ง่ายต่อการค้นหา
        $address_lower = mb_strtolower($address, 'UTF-8');

        // Pattern สำหรับจังหวัด
        $province_patterns = [
            'กรุงเทพมหานคร', 'กทม', 'กรุงเทพฯ', 'กรุงเทพ',
            'นครราชสีมา', 'นครสวรรค์', 'นครปฐม', 'นครพนม',
            'นนทบุรี', 'นราธิวาส', 'น่าน', 'บึงกาฬ',
            'บุรีรัมย์', 'ปทุมธานี', 'ประจวบคีรีขันธ์',
            'ปราจีนบุรี', 'ปัตตานี', 'พะเยา', 'พังงา',
            'พัทลุง', 'พิจิตร', 'พิษณุโลก', 'ภูเก็ต',
            'มหาสารคาม', 'มุกดาหาร', 'ยะลา', 'ยโสธร',
            'ระนอง', 'ระยอง', 'ราชบุรี', 'ร้อยเอ็ด',
            'ลพบุรี', 'ลำปาง', 'ลำพูน', 'ศรีสะเกษ',
            'สกลนคร', 'สงขลา', 'สตูล', 'สมุทรปราการ',
            'สมุทรสงคราม', 'สมุทรสาคร', 'สระแก้ว',
            'สระบุรี', 'สิงห์บุรี', 'สุโขทัย', 'สุพรรณบุรี',
            'สุราษฎร์ธานี', 'สุรินทร์', 'หนองคาย',
            'หนองบัวลำภู', 'อ่างทอง', 'อำนาจเจริญ',
            'อุดรธานี', 'อุตรดิตถ์', 'อุทัยธานี', 'อุบลราชธานี',
            'เชียงราย', 'เชียงใหม่', 'ตรัง', 'ตราด',
            'ตาก', 'ชัยนาท', 'ชัยภูมิ', 'ชุมพร',
            'ชลบุรี', 'ฉะเชิงเทรา', 'จันทบุรี', 'กาญจนบุรี',
            'กาฬสินธุ์', 'กำแพงเพชร', 'ขอนแก่น', 'แพร่'
        ];

        // ค้นหาจังหวัด
        foreach ($province_patterns as $province) {
            if (strpos($address_lower, mb_strtolower($province, 'UTF-8')) !== false) {
                $result['province'] = $province;
                break;
            }
        }

        // ค้นหาอำเภอ (อำเภอ, อ., เขต)
        $district_patterns = ['อำเภอ', 'อ.', 'เขต'];
        foreach ($district_patterns as $pattern) {
            if (preg_match('/' . preg_quote($pattern, '/') . '\s*([^,\n\r]+)/u', $address, $matches)) {
                $district = trim($matches[1]);
                // ลบคำว่า "อำเภอ", "อ.", "เขต" ออกจากชื่ออำเภอ
                $district = str_replace(['อำเภอ', 'อ.', 'เขต'], '', $district);
                $district = trim($district);
                if (!empty($district)) {
                    $result['district'] = $district;
                    break;
                }
            }
        }

        // ค้นหาตำบล (ตำบล, ต., แขวง)
        $subdistrict_patterns = ['ตำบล', 'ต.', 'แขวง'];
        foreach ($subdistrict_patterns as $pattern) {
            if (preg_match('/' . preg_quote($pattern, '/') . '\s*([^,\n\r]+)/u', $address, $matches)) {
                $subdistrict = trim($matches[1]);
                // ลบคำว่า "ตำบล", "ต.", "แขวง" ออกจากชื่อตำบล
                $subdistrict = str_replace(['ตำบล', 'ต.', 'แขวง'], '', $subdistrict);
                $subdistrict = trim($subdistrict);
                if (!empty($subdistrict)) {
                    $result['subdistrict'] = $subdistrict;
                    break;
                }
            }
        }

        // ค้นหารหัสไปรษณีย์ (5 หลัก)
        if (preg_match('/\b(\d{5})\b/', $address, $matches)) {
            $result['postal_code'] = $matches[1];
        }

        return $result;
    }

    // ดึงข้อมูลที่อยู่ทั้งหมดที่ยังไม่มีข้อมูลตำบล อำเภอ จังหวัด
    $stmt = $pdo->query("
        SELECT id, address
        FROM customer_locations
        WHERE address IS NOT NULL
        AND address != ''
        AND (subdistrict IS NULL OR subdistrict = '')
        LIMIT 100
    ");

    $locations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $updated_count = 0;

    echo "พบข้อมูลที่ต้องอัพเดท: " . count($locations) . " รายการ\n\n";

    foreach ($locations as $location) {
        $parsed = parseAddress($location['address']);

        if (!empty($parsed['subdistrict']) || !empty($parsed['district']) || !empty($parsed['province']) || !empty($parsed['postal_code'])) {
            $update_stmt = $pdo->prepare("
                UPDATE customer_locations
                SET subdistrict = ?, district = ?, province = ?, postal_code = ?
                WHERE id = ?
            ");

            $update_stmt->execute([
                $parsed['subdistrict'],
                $parsed['district'],
                $parsed['province'],
                $parsed['postal_code'],
                $location['id']
            ]);

            echo "ID {$location['id']}: อัพเดทสำเร็จ\n";
            echo "  ที่อยู่: {$location['address']}\n";
            echo "  → ตำบล: {$parsed['subdistrict']}, อำเภอ: {$parsed['district']}, จังหวัด: {$parsed['province']}, รหัสไปรษณีย์: {$parsed['postal_code']}\n\n";

            $updated_count++;
        } else {
            echo "ID {$location['id']}: ไม่พบข้อมูลที่สามารถ parse ได้\n";
            echo "  ที่อยู่: {$location['address']}\n\n";
        }
    }

    echo "สรุป: อัพเดทสำเร็จ {$updated_count} รายการ\n";

    // แสดงสถิติหลังการอัพเดท
    $stmt = $pdo->query('SELECT COUNT(*) as with_details FROM customer_locations WHERE subdistrict IS NOT NULL AND subdistrict != ""');
    $with_details = $stmt->fetch()['with_details'];
    echo "จำนวนจุดรับพัสดุที่มีข้อมูลตำบล อำเภอ จังหวัด หลังการอัพเดท: {$with_details} รายการ\n";

} catch(Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
echo "<h2>เสร็จสิ้นการอัพเดทข้อมูล</h2>";
echo "<p><a href='check_address_data.php'>ตรวจสอบข้อมูลหลังการอัพเดท</a></p>";
?></content>
<parameter name="filePath">d:\admin-สำรอง\update_address_data.php