<?php
/**
 * create_address_tables.php
 * ไฟล์สำหรับสร้างตารางฐานข้อมูลสำหรับเก็บข้อมูลตำบล อำเภอ จังหวัด รหัสไปรษณีย์
 */

echo "<h1>สร้างตารางฐานข้อมูลสำหรับข้อมูลที่อยู่</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // 1. สร้างตาราง provinces (จังหวัด)
    echo "1. สร้างตาราง provinces...\n";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS provinces (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE,
            name_en TEXT,
            region TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
    ");
    echo "   ✓ สร้างตาราง provinces สำเร็จ\n";

    // ตรวจสอบและเพิ่มคอลัมน์ถ้ายังไม่มี
    try {
        $pdo->exec("ALTER TABLE provinces ADD COLUMN name_en TEXT");
    } catch (Exception $e) {
        // คอลัมน์มีอยู่แล้ว
    }
    try {
        $pdo->exec("ALTER TABLE provinces ADD COLUMN region TEXT");
    } catch (Exception $e) {
        // คอลัมน์มีอยู่แล้ว
    }

    // 2. สร้างตาราง districts (อำเภอ/เขต)
    echo "\n2. สร้างตาราง districts...\n";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS districts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            name_en TEXT,
            province_id INTEGER NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (province_id) REFERENCES provinces(id) ON DELETE CASCADE,
            UNIQUE(name, province_id)
        );
    ");
    echo "   ✓ สร้างตาราง districts สำเร็จ\n";

    // 3. สร้างตาราง subdistricts (ตำบล/แขวง)
    echo "\n3. สร้างตาราง subdistricts...\n";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS subdistricts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            name_en TEXT,
            district_id INTEGER NOT NULL,
            postal_code TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE CASCADE,
            UNIQUE(name, district_id)
        );
    ");
    echo "   ✓ สร้างตาราง subdistricts สำเร็จ\n";

    // 4. สร้างตาราง postal_codes (รหัสไปรษณีย์)
    echo "\n4. สร้างตาราง postal_codes...\n";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS postal_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT NOT NULL UNIQUE,
            subdistrict_id INTEGER,
            district_id INTEGER,
            province_id INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (subdistrict_id) REFERENCES subdistricts(id) ON DELETE SET NULL,
            FOREIGN KEY (district_id) REFERENCES districts(id) ON DELETE SET NULL,
            FOREIGN KEY (province_id) REFERENCES provinces(id) ON DELETE SET NULL
        );
    ");
    echo "   ✓ สร้างตาราง postal_codes สำเร็จ\n";

    // 5. เพิ่มข้อมูลจังหวัดทั้งหมด
    echo "\n5. เพิ่มข้อมูลจังหวัด...\n";
    $provinces = [
        ['name' => 'กรุงเทพมหานคร', 'name_en' => 'Bangkok', 'region' => 'กลาง'],
        ['name' => 'สมุทรปราการ', 'name_en' => 'Samut Prakan', 'region' => 'กลาง'],
        ['name' => 'นนทบุรี', 'name_en' => 'Nonthaburi', 'region' => 'กลาง'],
        ['name' => 'ปทุมธานี', 'name_en' => 'Pathum Thani', 'region' => 'กลาง'],
        ['name' => 'พระนครศรีอยุธยา', 'name_en' => 'Phra Nakhon Si Ayutthaya', 'region' => 'กลาง'],
        ['name' => 'อ่างทอง', 'name_en' => 'Ang Thong', 'region' => 'กลาง'],
        ['name' => 'ลพบุรี', 'name_en' => 'Lop Buri', 'region' => 'กลาง'],
        ['name' => 'สิงห์บุรี', 'name_en' => 'Sing Buri', 'region' => 'กลาง'],
        ['name' => 'ชัยนาท', 'name_en' => 'Chai Nat', 'region' => 'กลาง'],
        ['name' => 'สระบุรี', 'name_en' => 'Saraburi', 'region' => 'กลาง'],
        ['name' => 'ชลบุรี', 'name_en' => 'Chon Buri', 'region' => 'ตะวันออก'],
        ['name' => 'ระยอง', 'name_en' => 'Rayong', 'region' => 'ตะวันออก'],
        ['name' => 'จันทบุรี', 'name_en' => 'Chanthaburi', 'region' => 'ตะวันออก'],
        ['name' => 'ตราด', 'name_en' => 'Trat', 'region' => 'ตะวันออก'],
        ['name' => 'ฉะเชิงเทรา', 'name_en' => 'Chachoengsao', 'region' => 'ตะวันออก'],
        ['name' => 'ปราจีนบุรี', 'name_en' => 'Prachin Buri', 'region' => 'ตะวันออก'],
        ['name' => 'นครนายก', 'name_en' => 'Nakhon Nayok', 'region' => 'กลาง'],
        ['name' => 'สระแก้ว', 'name_en' => 'Sa Kaeo', 'region' => 'ตะวันออก'],
        ['name' => 'นครราชสีมา', 'name_en' => 'Nakhon Ratchasima', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'บุรีรัมย์', 'name_en' => 'Buri Ram', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'สุรินทร์', 'name_en' => 'Surin', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'ศรีสะเกษ', 'name_en' => 'Si Sa Ket', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'อุบลราชธานี', 'name_en' => 'Ubon Ratchathani', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'ยโสธร', 'name_en' => 'Yasothon', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'ชัยภูมิ', 'name_en' => 'Chaiyaphum', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'อำนาจเจริญ', 'name_en' => 'Amnat Charoen', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'หนองบัวลำภู', 'name_en' => 'Nong Bua Lam Phu', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'ขอนแก่น', 'name_en' => 'Khon Kaen', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'อุดรธานี', 'name_en' => 'Udon Thani', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'เลย', 'name_en' => 'Loei', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'หนองคาย', 'name_en' => 'Nong Khai', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'มหาสารคาม', 'name_en' => 'Maha Sarakham', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'ร้อยเอ็ด', 'name_en' => 'Roi Et', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'กาฬสินธุ์', 'name_en' => 'Kalasin', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'สกลนคร', 'name_en' => 'Sakon Nakhon', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'นครพนม', 'name_en' => 'Nakhon Phanom', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'มุกดาหาร', 'name_en' => 'Mukdahan', 'region' => 'ตะวันออกเฉียงเหนือ'],
        ['name' => 'เชียงใหม่', 'name_en' => 'Chiang Mai', 'region' => 'เหนือ'],
        ['name' => 'ลำพูน', 'name_en' => 'Lamphun', 'region' => 'เหนือ'],
        ['name' => 'ลำปาง', 'name_en' => 'Lampang', 'region' => 'เหนือ'],
        ['name' => 'อุตรดิตถ์', 'name_en' => 'Uttaradit', 'region' => 'เหนือ'],
        ['name' => 'แพร่', 'name_en' => 'Phrae', 'region' => 'เหนือ'],
        ['name' => 'น่าน', 'name_en' => 'Nan', 'region' => 'เหนือ'],
        ['name' => 'พะเยา', 'name_en' => 'Phayao', 'region' => 'เหนือ'],
        ['name' => 'เชียงราย', 'name_en' => 'Chiang Rai', 'region' => 'เหนือ'],
        ['name' => 'แม่ฮ่องสอน', 'name_en' => 'Mae Hong Son', 'region' => 'เหนือ'],
        ['name' => 'นครสวรรค์', 'name_en' => 'Nakhon Sawan', 'region' => 'กลาง'],
        ['name' => 'อุทัยธานี', 'name_en' => 'Uthai Thani', 'region' => 'กลาง'],
        ['name' => 'กำแพงเพชร', 'name_en' => 'Kamphaeng Phet', 'region' => 'กลาง'],
        ['name' => 'ตาก', 'name_en' => 'Tak', 'region' => 'ตะวันตก'],
        ['name' => 'สุโขทัย', 'name_en' => 'Sukhothai', 'region' => 'กลาง'],
        ['name' => 'พิษณุโลก', 'name_en' => 'Phitsanulok', 'region' => 'กลาง'],
        ['name' => 'พิจิตร', 'name_en' => 'Phichit', 'region' => 'กลาง'],
        ['name' => 'เพชรบูรณ์', 'name_en' => 'Phetchabun', 'region' => 'กลาง'],
        ['name' => 'ราชบุรี', 'name_en' => 'Ratchaburi', 'region' => 'ตะวันตก'],
        ['name' => 'กาญจนบุรี', 'name_en' => 'Kanchanaburi', 'region' => 'ตะวันตก'],
        ['name' => 'สุพรรณบุรี', 'name_en' => 'Suphan Buri', 'region' => 'กลาง'],
        ['name' => 'นครปฐม', 'name_en' => 'Nakhon Pathom', 'region' => 'กลาง'],
        ['name' => 'สมุทรสาคร', 'name_en' => 'Samut Sakhon', 'region' => 'กลาง'],
        ['name' => 'สมุทรสงคราม', 'name_en' => 'Samut Songkhram', 'region' => 'กลาง'],
        ['name' => 'เพชรบุรี', 'name_en' => 'Phetchaburi', 'region' => 'ตะวันตก'],
        ['name' => 'ประจวบคีรีขันธ์', 'name_en' => 'Prachuap Khiri Khan', 'region' => 'ตะวันตก'],
        ['name' => 'นครศรีธรรมราช', 'name_en' => 'Nakhon Si Thammarat', 'region' => 'ใต้'],
        ['name' => 'กระบี่', 'name_en' => 'Krabi', 'region' => 'ใต้'],
        ['name' => 'พังงา', 'name_en' => 'Phangnga', 'region' => 'ใต้'],
        ['name' => 'ภูเก็ต', 'name_en' => 'Phuket', 'region' => 'ใต้'],
        ['name' => 'สุราษฎร์ธานี', 'name_en' => 'Surat Thani', 'region' => 'ใต้'],
        ['name' => 'ระนอง', 'name_en' => 'Ranong', 'region' => 'ใต้'],
        ['name' => 'ชุมพร', 'name_en' => 'Chumphon', 'region' => 'ใต้'],
        ['name' => 'สงขลา', 'name_en' => 'Songkhla', 'region' => 'ใต้'],
        ['name' => 'สตูล', 'name_en' => 'Satun', 'region' => 'ใต้'],
        ['name' => 'ตรัง', 'name_en' => 'Trang', 'region' => 'ใต้'],
        ['name' => 'พัทลุง', 'name_en' => 'Phatthalung', 'region' => 'ใต้'],
        ['name' => 'ปัตตานี', 'name_en' => 'Pattani', 'region' => 'ใต้'],
        ['name' => 'ยะลา', 'name_en' => 'Yala', 'region' => 'ใต้'],
        ['name' => 'นราธิวาส', 'name_en' => 'Narathiwat', 'region' => 'ใต้'],
        ['name' => 'บึงกาฬ', 'name_en' => 'Bueng Kan', 'region' => 'ตะวันออกเฉียงเหนือ']
    ];

    $stmt = $pdo->prepare("INSERT OR IGNORE INTO provinces (name, name_en, region) VALUES (?, ?, ?)");
    $inserted_provinces = 0;
    foreach ($provinces as $province) {
        $stmt->execute([$province['name'], $province['name_en'], $province['region']]);
        if ($stmt->rowCount() > 0) {
            $inserted_provinces++;
        }
    }
    echo "   ✓ เพิ่มจังหวัดใหม่ {$inserted_provinces} จังหวัด\n";

    // 6. เพิ่มข้อมูลอำเภอของกรุงเทพฯ (ตัวอย่าง)
    echo "\n6. เพิ่มข้อมูลอำเภอของกรุงเทพมหานคร...\n";
    $bangkok_districts = [
        'พระนคร', 'ดุสิต', 'หนองจอก', 'บางรัก', 'บางเขน', 'บางกะปิ', 'ปทุมวัน',
        'ป้อมปราบศัตรูพ่าย', 'พระโขนง', 'มีนบุรี', 'ลาดกระบัง', 'ยานนาวา',
        'สัมพันธวงศ์', 'พญาไท', 'ธนบุรี', 'บางกอกใหญ่', 'ห้วยขวาง', 'คลองสาน',
        'ตลิ่งชัน', 'บางกอกน้อย', 'บางขุนเทียน', 'ภาษีเจริญ', 'หนองแขม',
        'ราษฎร์บูรณะ', 'บางพลัด', 'ดินแดง', 'บึงกุ่ม', 'สาทร', 'บางซื่อ',
        'จตุจักร', 'บางคอแหลม', 'ประเวศ', 'คลองเตย', 'สวนหลวง', 'จอมทอง',
        'ดอนเมือง', 'ราชเทวี', 'ลาดพร้าว', 'วัฒนา', 'บางแค', 'หลักสี่',
        'สายไหม', 'คันนายาว', 'สะพานสูง', 'วังทองหลาง', 'คลองสามวา',
        'บางนา', 'ทวีวัฒนา', 'ทุ่งครุ', 'บางบอน'
    ];

    $stmt = $pdo->prepare("
        INSERT OR IGNORE INTO districts (name, province_id)
        SELECT ?, id FROM provinces WHERE name = 'กรุงเทพมหานคร'
    ");
    $inserted_districts = 0;
    foreach ($bangkok_districts as $district) {
        $stmt->execute([$district]);
        if ($stmt->rowCount() > 0) {
            $inserted_districts++;
        }
    }
    echo "   ✓ เพิ่มอำเภอใหม่ {$inserted_districts} อำเภอ\n";

    // 7. สรุปผลการสร้างตาราง
    echo "\n7. สรุปผลการสร้างตาราง\n";

    $tables = ['provinces', 'districts', 'subdistricts', 'postal_codes'];
    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM {$table}");
        $count = $stmt->fetch()['count'];
        echo "   ✓ ตาราง {$table}: {$count} รายการ\n";
    }

    echo "\n✅ การสร้างตารางฐานข้อมูลเสร็จสิ้น\n";

} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
echo "<h2>เสร็จสิ้นการสร้างตารางฐานข้อมูล</h2>";
echo "<div style='background: #e8f5e8; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
echo "<h3>ตารางที่สร้าง:</h3>";
echo "<ul>";
echo "<li><strong>provinces</strong> - จังหวัดทั้ง 77 จังหวัด</li>";
echo "<li><strong>districts</strong> - อำเภอ/เขต</li>";
echo "<li><strong>subdistricts</strong> - ตำบล/แขวง</li>";
echo "<li><strong>postal_codes</strong> - รหัสไปรษณีย์</li>";
echo "</ul>";
echo "</div>";
echo "<p><a href='populate_address_data.php'>ไปที่ไฟล์เพิ่มข้อมูลตำบล อำเภอ</a></p>";
?></content>
<parameter name="filePath">d:\admin-สำรอง\create_address_tables.php