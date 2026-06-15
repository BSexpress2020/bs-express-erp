<?php
/**
 * populate_address_data.php
 * ไฟล์สำหรับเพิ่มข้อมูลตำบล อำเภอ และรหัสไปรษณีย์
 */

echo "<h1>เพิ่มข้อมูลตำบล อำเภอ และรหัสไปรษณีย์</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // ตรวจสอบว่าตารางมีอยู่หรือไม่
    $tables = ['provinces', 'districts', 'subdistricts', 'postal_codes'];
    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='{$table}'");
        if (!$stmt->fetch()) {
            echo "❌ ไม่พบตาราง {$table} กรุณารัน create_address_tables.php ก่อน\n";
            exit;
        }
    }

    echo "✅ พบตารางทั้งหมด\n\n";

    // 1. เพิ่มข้อมูลอำเภอของจังหวัดอื่นๆ (ตัวอย่าง)
    echo "1. เพิ่มข้อมูลอำเภอของจังหวัดอื่นๆ...\n";

    $province_districts = [
        'นนทบุรี' => ['เมืองนนทบุรี', 'บางกรวย', 'บางใหญ่', 'บางบัวทอง', 'ไทรน้อย', 'ปากเกร็ด'],
        'ปทุมธานี' => ['เมืองปทุมธานี', 'คลองหลวง', 'ธัญบุรี', 'หนองเสือ', 'ลาดหลุมแก้ว', 'ลำลูกกา', 'สามโคก'],
        'สมุทรปราการ' => ['เมืองสมุทรปราการ', 'บางบ่อ', 'บางพลี', 'พระประแดง', 'พระสมุทรเจดีย์', 'บางเสาธง'],
        'นครราชสีมา' => ['เมืองนครราชสีมา', 'ครบุรี', 'เสิงสาง', 'คง', 'บ้านเหลื่อม', 'จักราช', 'โชคชัย', 'ด่านขุนทด', 'โนนไทย', 'โนนสูง', 'ขามสะแกแสง', 'บัวใหญ่', 'ประทาย', 'ปักธงชัย', 'พิมาย', 'ห้วยแถลง', 'ชุมพวง', 'สูงเนิน', 'ขามทะเลสอ', 'สีคิ้ว', 'ปากช่อง', 'หนองบุญมาก', 'แก้งสนามนาง', 'โนนแดง', 'วังน้ำเขียว', 'เทพารักษ์', 'เมืองยาง', 'พระทองคำ', 'ลำทะเมนชัย', 'บัวลาย', 'สีดา', 'เฉลิมพระเกียรติ'],
        'เชียงใหม่' => ['เมืองเชียงใหม่', 'จอมทอง', 'แม่แจ่ม', 'เชียงดาว', 'ดอยสะเก็ด', 'แม่แตง', 'แม่ริม', 'สะเมิง', 'ฝาง', 'แม่อาย', 'พร้าว', 'สันป่าตอง', 'สันกำแพง', 'สันทราย', 'หางดง', 'ฮอด', 'ดอยเต่า', 'อมก๋อย', 'สารภี', 'เวียงแหง', 'ไชยปราการ', 'แม่วาง', 'แม่ออน', 'ดอยหล่อ', 'กัลยาณิวัฒนา'],
        'ภูเก็ต' => ['เมืองภูเก็ต', 'กะทู้', 'ถลาง'],
        'สงขลา' => ['เมืองสงขลา', 'สทิงพระ', 'จะนะ', 'นาทวี', 'เทพา', 'สะบ้าย้อย', 'ระโนด', 'กระแสสินธุ์', 'รัตภูมิ', 'สะเดา', 'หาดใหญ่', 'นาหม่อม', 'ควนเนียง', 'บางกล่ำ', 'สิงหนคร', 'คลองหอยโข่ง']
    ];

    $stmt = $pdo->prepare("
        INSERT OR IGNORE INTO districts (name, province_id)
        SELECT ?, id FROM provinces WHERE name = ?
    ");

    $total_inserted = 0;
    foreach ($province_districts as $province_name => $districts) {
        foreach ($districts as $district_name) {
            $stmt->execute([$district_name, $province_name]);
            if ($stmt->rowCount() > 0) {
                $total_inserted++;
            }
        }
    }
    echo "   ✓ เพิ่มอำเภอใหม่ {$total_inserted} อำเภอ\n";

    // 2. เพิ่มข้อมูลตำบลและรหัสไปรษณีย์ (ตัวอย่างสำหรับกรุงเทพฯ)
    echo "\n2. เพิ่มข้อมูลตำบลและรหัสไปรษณีย์...\n";

    $bangkok_data = [
        'พระนคร' => [
            ['name' => 'พระบรมมหาราชวัง', 'postal' => '10200'],
            ['name' => 'วังบูรพาภิรมย์', 'postal' => '10200'],
            ['name' => 'วัดราชบพิธ', 'postal' => '10200'],
            ['name' => 'สำราญราษฎร์', 'postal' => '10200'],
            ['name' => 'ศาลเจ้าพ่อเสือ', 'postal' => '10200'],
            ['name' => 'เสาชิงช้า', 'postal' => '10200'],
            ['name' => 'บวรนิเวศ', 'postal' => '10200'],
            ['name' => 'ตลาดยอด', 'postal' => '10200'],
            ['name' => 'ชนะสงคราม', 'postal' => '10200'],
            ['name' => 'บ้านพานถม', 'postal' => '10200'],
            ['name' => 'บางขุนพรหม', 'postal' => '10200'],
            ['name' => 'วัดสามพระยา', 'postal' => '10200']
        ],
        'ดุสิต' => [
            ['name' => 'ดุสิต', 'postal' => '10300'],
            ['name' => 'วชิรพยาบาล', 'postal' => '10300'],
            ['name' => 'สวนจิตรลดา', 'postal' => '10300'],
            ['name' => 'สี่แยกมหานาค', 'postal' => '10300'],
            ['name' => 'ถนนนครไชยศรี', 'postal' => '10300']
        ],
        'หนองจอก' => [
            ['name' => 'กระทุ่มราย', 'postal' => '10530'],
            ['name' => 'หนองจอก', 'postal' => '10530'],
            ['name' => 'คลองสิบ', 'postal' => '10530'],
            ['name' => 'คลองสิบสอง', 'postal' => '10530'],
            ['name' => 'โคกแฝด', 'postal' => '10530'],
            ['name' => 'คู้ฝั่งเหนือ', 'postal' => '10530'],
            ['name' => 'ลำผักชี', 'postal' => '10530'],
            ['name' => 'ลำต้อยติ่ง', 'postal' => '10530']
        ]
    ];

    $stmt_subdistrict = $pdo->prepare("
        INSERT OR IGNORE INTO subdistricts (name, district_id, postal_code)
        SELECT ?, d.id, ? FROM districts d
        INNER JOIN provinces p ON d.province_id = p.id
        WHERE d.name = ? AND p.name = 'กรุงเทพมหานคร'
    ");

    $stmt_postal = $pdo->prepare("
        INSERT OR IGNORE INTO postal_codes (code, subdistrict_id, district_id, province_id)
        SELECT ?, s.id, d.id, p.id
        FROM subdistricts s
        INNER JOIN districts d ON s.district_id = d.id
        INNER JOIN provinces p ON d.province_id = p.id
        WHERE s.name = ? AND d.name = ? AND p.name = 'กรุงเทพมหานคร'
    ");

    $subdistrict_count = 0;
    $postal_count = 0;

    foreach ($bangkok_data as $district_name => $subdistricts) {
        foreach ($subdistricts as $subdistrict) {
            // เพิ่มตำบล
            $stmt_subdistrict->execute([$subdistrict['name'], $district_name, $subdistrict['postal']]);
            if ($stmt_subdistrict->rowCount() > 0) {
                $subdistrict_count++;
            }

            // เพิ่มรหัสไปรษณีย์
            $stmt_postal->execute([$subdistrict['postal'], $subdistrict['name'], $district_name]);
            if ($stmt_postal->rowCount() > 0) {
                $postal_count++;
            }
        }
    }

    echo "   ✓ เพิ่มตำบลใหม่ {$subdistrict_count} ตำบล\n";
    echo "   ✓ เพิ่มรหัสไปรษณีย์ใหม่ {$postal_count} รหัส\n";

    // 3. เพิ่มข้อมูลตัวอย่างสำหรับจังหวัดอื่นๆ
    echo "\n3. เพิ่มข้อมูลตัวอย่างสำหรับจังหวัดอื่นๆ...\n";

    $sample_data = [
        'นนทบุรี' => [
            'เมืองนนทบุรี' => [
                ['name' => 'สวนใหญ่', 'postal' => '11000'],
                ['name' => 'ตลาดขวัญ', 'postal' => '11000']
            ]
        ],
        'ปทุมธานี' => [
            'เมืองปทุมธานี' => [
                ['name' => 'บางปรอก', 'postal' => '12000'],
                ['name' => 'บ้านใหม่', 'postal' => '12000']
            ]
        ]
    ];

    foreach ($sample_data as $province_name => $districts) {
        foreach ($districts as $district_name => $subdistricts) {
            foreach ($subdistricts as $subdistrict) {
                // เพิ่มตำบล
                $stmt_subdistrict->execute([$subdistrict['name'], $district_name, $subdistrict['postal']]);
                if ($stmt_subdistrict->rowCount() > 0) {
                    $subdistrict_count++;
                }

                // เพิ่มรหัสไปรษณีย์
                $stmt_postal->execute([$subdistrict['postal'], $subdistrict['name'], $district_name]);
                if ($stmt_postal->rowCount() > 0) {
                    $postal_count++;
                }
            }
        }
    }

    echo "   ✓ เพิ่มตำบลตัวอย่างเพิ่มเติม {$subdistrict_count} ตำบล\n";
    echo "   ✓ เพิ่มรหัสไปรษณีย์ตัวอย่างเพิ่มเติม {$postal_count} รหัส\n";

    // 3.5. นำเข้าข้อมูลจาก CSV
    echo "\n3.5. นำเข้าข้อมูลตำบลและรหัสไปรษณีย์จาก CSV...\n";

    $csv_file = __DIR__ . '/ข้อมูลจังหวัด อำเภอ ตำบล.csv';
    if (file_exists($csv_file)) {
        $handle = fopen($csv_file, 'r');
        fgetcsv($handle); // Skip header

        $inserted_csv = 0;
        while (($data = fgetcsv($handle)) !== false) {
            if (count($data) < 4) continue;

            $postal_code = trim($data[0]);
            $subdistrict = trim($data[1]);
            $district = trim($data[2]);
            $province = trim($data[3]);

            // Insert province
            $stmt = $pdo->prepare("INSERT OR IGNORE INTO provinces (name) VALUES (?)");
            $stmt->execute([$province]);

            // Get province id
            $stmt = $pdo->prepare("SELECT id FROM provinces WHERE name = ?");
            $stmt->execute([$province]);
            $province_row = $stmt->fetch();
            if (!$province_row) continue;
            $province_id = $province_row['id'];

            // Insert district
            $stmt = $pdo->prepare("INSERT OR IGNORE INTO districts (name, province_id) VALUES (?, ?)");
            $stmt->execute([$district, $province_id]);

            // Get district id
            $stmt = $pdo->prepare("SELECT id FROM districts WHERE name = ? AND province_id = ?");
            $stmt->execute([$district, $province_id]);
            $district_row = $stmt->fetch();
            if (!$district_row) continue;
            $district_id = $district_row['id'];

            // Insert subdistrict with postal_code
            $stmt = $pdo->prepare("INSERT OR REPLACE INTO subdistricts (name, district_id, postal_code) VALUES (?, ?, ?)");
            $stmt->execute([$subdistrict, $district_id, $postal_code]);
            $inserted_csv++;
        }
        fclose($handle);
        echo "   ✓ นำเข้าข้อมูลจาก CSV {$inserted_csv} รายการ\n";
    } else {
        echo "   ❌ ไม่พบไฟล์ CSV\n";
    }

    // 4. สรุปผลการเพิ่มข้อมูล
    echo "\n4. สรุปผลการเพิ่มข้อมูล\n";

    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM {$table}");
        $count = $stmt->fetch()['count'];
        echo "   ✓ ตาราง {$table}: {$count} รายการ\n";
    }

    echo "\n✅ การเพิ่มข้อมูลตำบล อำเภอ และรหัสไปรษณีย์เสร็จสิ้น\n";

} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
echo "<h2>เสร็จสิ้นการเพิ่มข้อมูล</h2>";
echo "<div style='background: #e8f5e8; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
echo "<h3>ข้อมูลที่เพิ่ม:</h3>";
echo "<ul>";
echo "<li>จังหวัดทั้ง 77 จังหวัด</li>";
echo "<li>อำเภอของกรุงเทพฯ และจังหวัดอื่นๆ</li>";
echo "<li>ตำบลและรหัสไปรษณีย์ตัวอย่าง</li>";
echo "</ul>";
echo "<p><strong>หมายเหตุ:</strong> นี่เป็นข้อมูลตัวอย่าง คุณสามารถเพิ่มข้อมูลตำบล อำเภอ และรหัสไปรษณีย์ให้ครบถ้วนได้</p>";
echo "</div>";
echo "<p><a href='check_address_data.php'>ตรวจสอบข้อมูลที่อยู่</a> | <a href='update_address_data.php'>อัปเดตข้อมูลลูกค้า</a></p>";
?></content>
<parameter name="filePath">d:\admin-สำรอง\populate_address_data.php