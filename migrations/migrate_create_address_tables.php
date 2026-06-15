<?php
require_once __DIR__ . '/../includes/db.php';

try {
    $pdo = getPDO();

    // สร้างตาราง provinces
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS provinces (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL UNIQUE
        )
    ");

    // สร้างตาราง districts
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS districts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            province_id INTEGER NOT NULL,
            FOREIGN KEY(province_id) REFERENCES provinces(id)
        )
    ");

    // สร้างตาราง subdistricts
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS subdistricts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            district_id INTEGER NOT NULL,
            postal_code TEXT,
            FOREIGN KEY(district_id) REFERENCES districts(id)
        )
    ");

    // สร้างตาราง postal_codes
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS postal_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT NOT NULL,
            subdistrict_id INTEGER NOT NULL,
            district_id INTEGER NOT NULL,
            province_id INTEGER NOT NULL,
            FOREIGN KEY(subdistrict_id) REFERENCES subdistricts(id),
            FOREIGN KEY(district_id) REFERENCES districts(id),
            FOREIGN KEY(province_id) REFERENCES provinces(id)
        )
    ");

    // Insert จังหวัดไทย
    $provinces = [
        'กรุงเทพมหานคร', 'กระบี่', 'กาญจนบุรี', 'กาฬสินธุ์', 'กำแพงเพชร', 'ขอนแก่น', 'จันทบุรี', 'ฉะเชิงเทรา', 'ชลบุรี', 'ชัยนาท', 'ชัยภูมิ', 'ชุมพร', 'เชียงราย', 'เชียงใหม่', 'ตรัง', 'ตราด', 'ตาก', 'นครนายก', 'นครปฐม', 'นครพนม', 'นครราชสีมา', 'นครศรีธรรมราช', 'นครสวรรค์', 'นนทบุรี', 'นราธิวาส', 'น่าน', 'บึงกาฬ', 'บุรีรัมย์', 'ปทุมธานี', 'ประจวบคีรีขันธ์', 'ปราจีนบุรี', 'ปัตตานี', 'พะเยา', 'พังงา', 'พัทลุง', 'พิจิตร', 'พิษณุโลก', 'เพชรบุรี', 'เพชรบูรณ์', 'แพร่', 'ภูเก็ต', 'มหาสารคาม', 'มุกดาหาร', 'แม่ฮ่องสอน', 'ยโสธร', 'ยะลา', 'ร้อยเอ็ด', 'ระนอง', 'ระยอง', 'ราชบุรี', 'ลพบุรี', 'ลำปาง', 'ลำพูน', 'เลย', 'ศรีสะเกษ', 'สกลนคร', 'สงขลา', 'สตูล', 'สมุทรปราการ', 'สมุทรสงคราม', 'สมุทรสาคร', 'สระแก้ว', 'สระบุรี', 'สิงห์บุรี', 'สุโขทัย', 'สุพรรณบุรี', 'สุราษฎร์ธานี', 'สุรินทร์', 'หนองคาย', 'หนองบัวลำภู', 'อยุธยา', 'อ่างทอง', 'อำนาจเจริญ', 'อุดรธานี', 'อุตรดิตถ์', 'อุทัยธานี', 'อุบลราชธานี'
    ];

    $stmt = $pdo->prepare("INSERT OR IGNORE INTO provinces (name) VALUES (?)");
    foreach ($provinces as $province) {
        $stmt->execute([$province]);
    }

    echo "Migration completed successfully: Created address tables (if not exist) and inserted provinces (ignoring duplicates).\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
?>