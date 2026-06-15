<?php
/**
 * export_address_data.php
 * ไฟล์สำหรับส่งออกข้อมูลที่อยู่เป็นไฟล์ JSON หรือ CSV
 */

echo "<h1>ส่งออกข้อมูลที่อยู่</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // ตรวจสอบว่าตารางมีอยู่หรือไม่
    $tables = ['provinces', 'districts', 'subdistricts', 'postal_codes'];
    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='{$table}'");
        if (!$stmt->fetch()) {
            echo "❌ ไม่พบตาราง {$table}\n";
            exit;
        }
    }

    echo "✅ พบตารางทั้งหมด\n\n";

    // 1. ส่งออกข้อมูลจังหวัด
    echo "1. ส่งออกข้อมูลจังหวัด...\n";
    $stmt = $pdo->query("SELECT * FROM provinces ORDER BY name");
    $provinces = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $provinces_json = json_encode($provinces, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    file_put_contents('exports/provinces.json', $provinces_json);
    echo "   ✓ ส่งออกจังหวัด " . count($provinces) . " รายการ เป็น provinces.json\n";

    // 2. ส่งออกข้อมูลอำเภอ
    echo "\n2. ส่งออกข้อมูลอำเภอ...\n";
    $stmt = $pdo->query("
        SELECT d.*, p.name as province_name
        FROM districts d
        LEFT JOIN provinces p ON d.province_id = p.id
        ORDER BY p.name, d.name
    ");
    $districts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $districts_json = json_encode($districts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    file_put_contents('exports/districts.json', $districts_json);
    echo "   ✓ ส่งออกอำเภอ " . count($districts) . " รายการ เป็น districts.json\n";

    // 3. ส่งออกข้อมูลตำบล
    echo "\n3. ส่งออกข้อมูลตำบล...\n";
    $stmt = $pdo->query("
        SELECT s.*, d.name as district_name, p.name as province_name
        FROM subdistricts s
        LEFT JOIN districts d ON s.district_id = d.id
        LEFT JOIN provinces p ON d.province_id = p.id
        ORDER BY p.name, d.name, s.name
    ");
    $subdistricts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $subdistricts_json = json_encode($subdistricts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    file_put_contents('exports/subdistricts.json', $subdistricts_json);
    echo "   ✓ ส่งออกตำบล " . count($subdistricts) . " รายการ เป็น subdistricts.json\n";

    // 4. ส่งออกข้อมูลรหัสไปรษณีย์
    echo "\n4. ส่งออกข้อมูลรหัสไปรษณีย์...\n";
    $stmt = $pdo->query("
        SELECT pc.*,
               s.name as subdistrict_name,
               d.name as district_name,
               p.name as province_name
        FROM postal_codes pc
        LEFT JOIN subdistricts s ON pc.subdistrict_id = s.id
        LEFT JOIN districts d ON pc.district_id = d.id
        LEFT JOIN provinces p ON pc.province_id = p.id
        ORDER BY pc.code
    ");
    $postal_codes = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $postal_json = json_encode($postal_codes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    file_put_contents('exports/postal_codes.json', $postal_json);
    echo "   ✓ ส่งออกรหัสไปรษณีย์ " . count($postal_codes) . " รายการ เป็น postal_codes.json\n";

    // 5. ส่งออกข้อมูลลูกค้า (เฉพาะที่อยู่)
    echo "\n5. ส่งออกข้อมูลที่อยู่ลูกค้า...\n";
    $stmt = $pdo->query("
        SELECT cl.*,
               p.name as province_name,
               d.name as district_name,
               s.name as subdistrict_name
        FROM customer_locations cl
        LEFT JOIN provinces p ON cl.province_id = p.id
        LEFT JOIN districts d ON cl.district_id = d.id
        LEFT JOIN subdistricts s ON cl.subdistrict_id = s.id
        ORDER BY cl.customer_id
    ");
    $customer_locations = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $customers_json = json_encode($customer_locations, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    file_put_contents('exports/customer_locations.json', $customers_json);
    echo "   ✓ ส่งออกที่อยู่ลูกค้า " . count($customer_locations) . " รายการ เป็น customer_locations.json\n";

    // 6. สร้างไฟล์ CSV สำหรับนำเข้า Excel
    echo "\n6. สร้างไฟล์ CSV...\n";

    // CSV จังหวัด
    $csv_content = "id,name,name_en,region,created_at\n";
    foreach ($provinces as $province) {
        $csv_content .= "{$province['id']},\"{$province['name']}\",\"{$province['name_en']}\",\"{$province['region']}\",\"{$province['created_at']}\"\n";
    }
    file_put_contents('exports/provinces.csv', $csv_content);
    echo "   ✓ สร้าง provinces.csv\n";

    // CSV ตำบลพร้อมรหัสไปรษณีย์
    $csv_content = "province,district,subdistrict,postal_code\n";
    foreach ($subdistricts as $subdistrict) {
        if (!empty($subdistrict['postal_code'])) {
            $csv_content .= "\"{$subdistrict['province_name']}\",\"{$subdistrict['district_name']}\",\"{$subdistrict['name']}\",\"{$subdistrict['postal_code']}\"\n";
        }
    }
    file_put_contents('exports/address_data.csv', $csv_content);
    echo "   ✓ สร้าง address_data.csv\n";

    // 7. สร้างไฟล์ ZIP
    echo "\n7. สร้างไฟล์ ZIP...\n";
    $zip = new ZipArchive();
    $zip_filename = 'exports/address_data_' . date('Y-m-d_H-i-s') . '.zip';

    if ($zip->open($zip_filename, ZipArchive::CREATE) === TRUE) {
        $files_to_zip = [
            'exports/provinces.json',
            'exports/districts.json',
            'exports/subdistricts.json',
            'exports/postal_codes.json',
            'exports/customer_locations.json',
            'exports/provinces.csv',
            'exports/address_data.csv'
        ];

        foreach ($files_to_zip as $file) {
            if (file_exists($file)) {
                $zip->addFile($file, basename($file));
            }
        }

        $zip->close();
        echo "   ✓ สร้างไฟล์ ZIP: {$zip_filename}\n";
    } else {
        echo "   ❌ ไม่สามารถสร้างไฟล์ ZIP ได้\n";
    }

    echo "\n✅ การส่งออกข้อมูลเสร็จสิ้น\n";

} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
echo "<h2>เสร็จสิ้นการส่งออกข้อมูล</h2>";
echo "<div style='background: #e8f5e8; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
echo "<h3>ไฟล์ที่สร้าง:</h3>";
echo "<ul>";
echo "<li><strong>JSON Files:</strong> provinces.json, districts.json, subdistricts.json, postal_codes.json, customer_locations.json</li>";
echo "<li><strong>CSV Files:</strong> provinces.csv, address_data.csv</li>";
echo "<li><strong>ZIP File:</strong> address_data_[วันที่].zip (รวมไฟล์ทั้งหมด)</li>";
echo "</ul>";
echo "<p>ไฟล์ทั้งหมดอยู่ในโฟลเดอร์ <strong>exports/</strong></p>";
echo "</div>";
echo "<p><a href='import_address_data.php'>นำเข้าข้อมูลที่อยู่</a> | <a href='database_maintenance.php'>บำรุงรักษาฐานข้อมูล</a></p>";
?></content>
<parameter name="filePath">d:\admin-สำรอง\export_address_data.php