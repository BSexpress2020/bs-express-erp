<?php
/**
 * import_updated_customer_locations.php
 * สร้าง CSV สำหรับอัปเดตรหัสไปรษณีย์และข้อมูลตำบล อำเภอ จังหวัด
 */

echo "<h1>สร้าง CSV สำหรับอัปเดตรหัสไปรษณีย์และข้อมูลตำบล อำเภอ จังหวัด</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // อ่านไฟล์ CSV รหัสไปรษณีย์
    $postalCsvFile = __DIR__ . '/ข้อมูลจังหวัด อำเภอ ตำบล.csv';
    $postalMap = [];

    if (($handle = fopen($postalCsvFile, "r")) !== FALSE) {
        fgetcsv($handle, 1000, ",", '"', "\\"); // ข้าม header
        while (($data = fgetcsv($handle, 1000, ",", '"', "\\")) !== FALSE) {
            $postal = trim($data[0]);
            $subdistrict = trim($data[1]);
            $district = trim($data[2]);
            $province = trim($data[3]);

            $key = $province . '_' . $district . '_' . $subdistrict;
            $postalMap[$key] = $postal;
        }
        fclose($handle);
    }

    echo "โหลดข้อมูลจาก CSV รหัสไปรษณีย์ เสร็จสิ้น: " . count($postalMap) . " รายการ\n\n";

    // เลือกข้อมูล customer_locations ที่ไม่มี postal_code
    $stmt = $pdo->query('SELECT id, address FROM customer_locations WHERE (postal_code IS NULL OR postal_code = "") AND address IS NOT NULL AND address != ""');
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "พบข้อมูลที่ต้องอัปเดต: " . count($records) . " รายการ\n\n";

    $updated = 0;
    $errors = 0;

    // Prepare CSV for successful updates
    $outputCsvFile = __DIR__ . '/successful_updates.csv';
    $fp = fopen($outputCsvFile, 'w');
    fputcsv($fp, ['id', 'postal_code', 'province', 'district', 'subdistrict'], ',', '"', '\\');

    foreach ($records as $record) {
        $id = $record['id'];
        $address = $record['address'];

        // ลบ postal_code ออกจาก address ก่อน (ถ้ามี)
        $address_clean = preg_replace('/\d{5}\s*$/', '', $address);

        // แยก address เป็นส่วนๆ และแยกจากท้ายไปหน้า
        $parts = array_filter(explode(' ', trim($address_clean)));
        $parts = array_reverse($parts); // เริ่มจากท้าย

        $province = null;
        $district = null;
        $subdistrict = null;

        // จังหวัด (คำสุดท้าย หรือ ถ้ามี "จังหวัด" ก็เอา)
        if (!empty($parts)) {
            $last = array_shift($parts);
            if (strpos($last, 'จังหวัด') === 0) {
                $province = str_replace('จังหวัด', '', $last);
            } elseif (strpos($last, 'จ.') === 0) {
                $province = str_replace('จ.', '', $last);
            } else {
                $province = $last;
            }
            $province = trim($province);
        }

        // อำเภอ/เขต
        if (!empty($parts)) {
            $next = array_shift($parts);
            if (strpos($next, 'อำเภอ') === 0) {
                $district = str_replace('อำเภอ', '', $next);
            } elseif (strpos($next, 'อ.') === 0) {
                $district = str_replace('อ.', '', $next);
            } elseif (strpos($next, 'เขต') === 0) {
                $district = str_replace('เขต', '', $next);
            } else {
                $district = $next;
            }
            $district = trim($district);
        }

        // ตำบล/แขวง
        if (!empty($parts)) {
            $next = array_shift($parts);
            if (strpos($next, 'ตำบล') === 0) {
                $subdistrict = str_replace('ตำบล', '', $next);
            } elseif (strpos($next, 'ต.') === 0) {
                $subdistrict = str_replace('ต.', '', $next);
            } elseif (strpos($next, 'แขวง') === 0) {
                $subdistrict = str_replace('แขวง', '', $next);
            } else {
                $subdistrict = $next;
            }
            $subdistrict = trim($subdistrict);
        }

        // Special case for Bangkok
        if (stripos($address_clean, 'กรุงเทพมหานคร') !== false) {
            $province = 'กรุงเทพมหานคร';
        }

        if ($province && $district && $subdistrict) {
            $key = $province . '_' . $district . '_' . $subdistrict;
            if (isset($postalMap[$key])) {
                $postal_code = $postalMap[$key];
                // Write to CSV instead of updating DB
                fputcsv($fp, [$id, $postal_code, $province, $district, $subdistrict], ',', '"', '\\');
                $updated++;
                if ($updated <= 5) echo "ID {$id}: จะอัปเดต - {$province} {$district} {$subdistrict} {$postal_code}\n";
            } else {
                $errors++;
                if ($errors <= 5) echo "ID {$id}: ไม่พบรหัสไปรษณีย์สำหรับ {$province} {$district} {$subdistrict}\n";
            }
        } else {
            $errors++;
            if ($errors <= 5) echo "ID {$id}: ไม่สามารถแยกข้อมูลตำบล อำเภอ จังหวัดได้ - Province: {$province}, District: {$district}, Subdistrict: {$subdistrict}\n";
        }
    }

    fclose($fp);

    echo "\nสร้างไฟล์ CSV สำหรับอัปเดต: {$outputCsvFile}\n";
    echo "จำนวนที่จะอัปเดต: {$updated}\n";
    echo "จำนวนไม่สำเร็จ: {$errors}\n";
    echo "\nรันไฟล์ import_from_csv.php เพื่ออัปเดตฐานข้อมูล\n";

} catch(Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
?></content>
<parameter name="filePath">\\nas-bssai5\web\bs-admin\import_updated_customer_locations.php