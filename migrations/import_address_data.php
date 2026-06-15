<?php
/**
 * import_address_data.php
 * ไฟล์สำหรับนำเข้าข้อมูลที่อยู่จากไฟล์ CSV หรือ JSON
 */

echo "<h1>นำเข้าข้อมูลที่อยู่</h1>";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['address_file'])) {
    echo "<pre>";

    require_once __DIR__ . '/includes/db.php';

    try {
        $pdo = getPDO();

        $file = $_FILES['address_file'];
        $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        echo "📁 ประมวลผลไฟล์: {$file['name']}\n";
        echo "📊 ขนาดไฟล์: " . number_format($file['size']) . " bytes\n\n";

        $imported_count = 0;

        if ($file_extension === 'json') {
            // นำเข้าจาก JSON
            $json_content = file_get_contents($file['tmp_name']);
            $data = json_decode($json_content, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception("ไฟล์ JSON ไม่ถูกต้อง: " . json_last_error_msg());
            }

            echo "🔄 นำเข้าข้อมูลจาก JSON...\n";

            // ตรวจสอบประเภทข้อมูล
            if (isset($data[0]['province_name'])) {
                // นี่คือข้อมูล customer_locations
                $stmt = $pdo->prepare("
                    INSERT OR REPLACE INTO customer_locations
                    (customer_id, address, province, district, subdistrict, postal_code, latitude, longitude)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");

                foreach ($data as $item) {
                    $stmt->execute([
                        $item['customer_id'] ?? null,
                        $item['address'] ?? '',
                        $item['province'] ?? '',
                        $item['district'] ?? '',
                        $item['subdistrict'] ?? '',
                        $item['postal_code'] ?? '',
                        $item['latitude'] ?? null,
                        $item['longitude'] ?? null
                    ]);
                    $imported_count++;
                }

                echo "   ✓ นำเข้าข้อมูลลูกค้า {$imported_count} รายการ\n";

            } elseif (isset($data[0]['postal_code'])) {
                // นี่คือข้อมูล subdistricts
                $stmt = $pdo->prepare("
                    INSERT OR IGNORE INTO subdistricts (name, district_id, postal_code)
                    SELECT ?, d.id, ?
                    FROM districts d
                    INNER JOIN provinces p ON d.province_id = p.id
                    WHERE d.name = ? AND p.name = ?
                ");

                foreach ($data as $item) {
                    if (!empty($item['province_name']) && !empty($item['district_name']) && !empty($item['name'])) {
                        $stmt->execute([
                            $item['name'],
                            $item['postal_code'] ?? '',
                            $item['district_name'],
                            $item['province_name']
                        ]);
                        if ($stmt->rowCount() > 0) {
                            $imported_count++;
                        }
                    }
                }

                echo "   ✓ นำเข้าข้อมูลตำบล {$imported_count} รายการ\n";
            }

        } elseif ($file_extension === 'csv') {
            // นำเข้าจาก CSV
            $handle = fopen($file['tmp_name'], 'r');
            $header = fgetcsv($handle); // อ่าน header

            echo "🔄 นำเข้าข้อมูลจาก CSV...\n";
            echo "📋 Header: " . implode(', ', $header) . "\n\n";

            // ตรวจสอบประเภท CSV จาก header
            if (in_array('province', $header) && in_array('district', $header) && in_array('subdistrict', $header)) {
                // CSV ที่อยู่ลูกค้า
                $stmt = $pdo->prepare("
                    INSERT OR REPLACE INTO customer_locations
                    (customer_id, address, province, district, subdistrict, postal_code)
                    VALUES (?, ?, ?, ?, ?, ?)
                ");

                while (($row = fgetcsv($handle)) !== false) {
                    $data = array_combine($header, $row);
                    $stmt->execute([
                        $data['customer_id'] ?? '',
                        $data['address'] ?? '',
                        $data['province'] ?? '',
                        $data['district'] ?? '',
                        $data['subdistrict'] ?? '',
                        $data['postal_code'] ?? ''
                    ]);
                    $imported_count++;
                }

                echo "   ✓ นำเข้าข้อมูลลูกค้า {$imported_count} รายการ\n";

            } elseif (in_array('province', $header) && in_array('district', $header) && in_array('subdistrict', $header) && in_array('postal_code', $header)) {
                // CSV ข้อมูลตำบล
                $stmt = $pdo->prepare("
                    INSERT OR IGNORE INTO subdistricts (name, district_id, postal_code)
                    SELECT ?, d.id, ?
                    FROM districts d
                    INNER JOIN provinces p ON d.province_id = p.id
                    WHERE d.name = ? AND p.name = ?
                ");

                while (($row = fgetcsv($handle)) !== false) {
                    $data = array_combine($header, $row);
                    if (!empty($data['province']) && !empty($data['district']) && !empty($data['subdistrict'])) {
                        $stmt->execute([
                            $data['subdistrict'],
                            $data['postal_code'] ?? '',
                            $data['district'],
                            $data['province']
                        ]);
                        if ($stmt->rowCount() > 0) {
                            $imported_count++;
                        }
                    }
                }

                echo "   ✓ นำเข้าข้อมูลตำบล {$imported_count} รายการ\n";
            }

            fclose($handle);
        } else {
            throw new Exception("รองรับเฉพาะไฟล์ JSON และ CSV เท่านั้น");
        }

        echo "\n✅ การนำเข้าข้อมูลเสร็จสิ้น\n";
        echo "📊 นำเข้าข้อมูลทั้งหมด: {$imported_count} รายการ\n";

    } catch (Exception $e) {
        echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
    }

    echo "</pre>";
    echo "<p><a href='import_address_data.php'>นำเข้าไฟล์อื่น</a> | <a href='check_address_data.php'>ตรวจสอบข้อมูล</a></p>";

} else {
    // แสดงฟอร์มอัปโหลด
    ?>
    <div style="max-width: 600px; margin: 20px auto; padding: 20px; border: 1px solid #ddd; border-radius: 5px;">
        <h2>นำเข้าข้อมูลที่อยู่</h2>
        <p>เลือกไฟล์ JSON หรือ CSV ที่ต้องการนำเข้า:</p>

        <form method="post" enctype="multipart/form-data">
            <div style="margin: 15px 0;">
                <label for="address_file">เลือกไฟล์:</label><br>
                <input type="file" name="address_file" id="address_file" accept=".json,.csv" required>
            </div>

            <div style="margin: 15px 0;">
                <strong>รูปแบบไฟล์ที่รองรับ:</strong>
                <ul>
                    <li><strong>JSON:</strong> provinces.json, districts.json, subdistricts.json, customer_locations.json</li>
                    <li><strong>CSV:</strong> address_data.csv (คอลัมน์: province, district, subdistrict, postal_code)</li>
                </ul>
            </div>

            <button type="submit" style="background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 3px; cursor: pointer;">
                นำเข้าข้อมูล
            </button>
        </form>
    </div>

    <div style="max-width: 600px; margin: 20px auto;">
        <h3>ตัวอย่างไฟล์ CSV:</h3>
        <pre style="background: #f8f9fa; padding: 15px; border-radius: 3px; font-family: monospace;">
province,district,subdistrict,postal_code
กรุงเทพมหานคร,พระนคร,พระบรมมหาราชวัง,10200
กรุงเทพมหานคร,ดุสิต,ดุสิต,10300
นนทบุรี,เมืองนนทบุรี,ตลาดขวัญ,11000</pre>
    </div>

    <p style="text-align: center; margin-top: 30px;">
        <a href="export_address_data.php">ส่งออกข้อมูล</a> |
        <a href="database_maintenance.php">บำรุงรักษาฐานข้อมูล</a> |
        <a href="check_address_data.php">ตรวจสอบข้อมูล</a>
    </p>
    <?php
}
?></content>
<parameter name="filePath">d:\admin-สำรอง\import_address_data.php