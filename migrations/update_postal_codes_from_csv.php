<?php
/**
 * update_postal_codes_from_csv.php
 * อัปเดตรหัสไปรษณีย์จากไฟล์ CSV
 */

echo "<h1>อัปเดตรหัสไปรษณีย์จาก CSV</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // อ่านไฟล์ CSV
    $csvFile = __DIR__ . '/ข้อมูลจังหวัด อำเภอ ตำบล.csv';
    $postalMap = [];

    if (($handle = fopen($csvFile, "r")) !== FALSE) {
        // ข้าม header
        fgetcsv($handle, 1000, ",");

        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $postal = trim($data[0]);
            $subdistrict = trim($data[1]);
            $district = trim($data[2]);
            $province = trim($data[3]);

            // สร้าง key สำหรับ mapping
            $key = $province . '_' . $district . '_' . $subdistrict;
            $postalMap[$key] = $postal;
        }
        fclose($handle);
    }

    echo "โหลดข้อมูลจาก CSV เสร็จสิ้น: " . count($postalMap) . " รายการ\n\n";

    // เลือกข้อมูลที่ไม่มี postal_code
    $stmt = $pdo->query('SELECT id, address FROM customer_locations WHERE (postal_code IS NULL OR postal_code = "") AND address IS NOT NULL AND address != ""');
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "พบข้อมูลที่ต้องอัปเดต: " . count($records) . " รายการ\n\n";

    $updated = 0;
    $errors = 0;

    foreach ($records as $record) {
        $id = $record['id'];
        $address = $record['address'];

        // พยายามแยก province, district, subdistrict จาก address
        $province = null;
        $district = null;
        $subdistrict = null;

        // Regex patterns สำหรับไทย
        // จังหวัด
        if (preg_match('/จังหวัด\s*([^0-9\s]+)/u', $address, $matches)) {
            $province = trim($matches[1]);
        }

        // อำเภอ/เขต
        if (preg_match('/อำเภอ\s*([^0-9\s]+)|เขต\s*([^0-9\s]+)/u', $address, $matches)) {
            $district = trim($matches[1] ?? $matches[2]);
        }

        // ตำบล/แขวง
        if (preg_match('/ตำบล\s*([^0-9\s]+)|แขวง\s*([^0-9\s]+)/u', $address, $matches)) {
            $subdistrict = trim($matches[1] ?? $matches[2]);
        }

        if ($province && $district && $subdistrict) {
            $key = $province . '_' . $district . '_' . $subdistrict;
            if (isset($postalMap[$key])) {
                $postal_code = $postalMap[$key];

                try {
                    $update_stmt = $pdo->prepare('UPDATE customer_locations SET postal_code = ?, province = ?, district = ?, subdistrict = ? WHERE id = ?');
                    $update_stmt->execute([$postal_code, $province, $district, $subdistrict, $id]);

                    echo "ID {$id}: อัปเดต postal_code เป็น {$postal_code} (จังหวัด: {$province}, อำเภอ: {$district}, ตำบล: {$subdistrict})\n";
                    $updated++;
                } catch (Exception $e) {
                    echo "ID {$id}: อัปเดตไม่สำเร็จ - " . $e->getMessage() . "\n";
                    $errors++;
                }
            } else {
                echo "ID {$id}: ไม่พบรหัสไปรษณีย์สำหรับ {$province} {$district} {$subdistrict}\n";
                $errors++;
            }
        } else {
            echo "ID {$id}: ไม่สามารถแยกข้อมูลตำบล อำเภอ จังหวัดได้\n";
            $errors++;
        }
    }

    echo "\nสรุป:\n";
    echo "อัปเดตสำเร็จ: {$updated} รายการ\n";
    echo "ไม่สำเร็จ: {$errors} รายการ\n";

} catch(Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
?>