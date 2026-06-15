<?php
/**
 * import_from_csv.php
 * อัปเดตฐานข้อมูลจาก CSV ที่สร้างจาก import_updated_customer_locations.php
 */

echo "<h1>อัปเดตฐานข้อมูลจาก CSV</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // อ่านไฟล์ CSV ที่จะอัปเดต
    $csvFile = __DIR__ . '/successful_updates.csv';

    if (!file_exists($csvFile)) {
        echo "ไม่พบไฟล์ CSV: {$csvFile}\n";
        exit;
    }

    $updated = 0;
    $errors = 0;

    if (($handle = fopen($csvFile, "r")) !== FALSE) {
        fgetcsv($handle, 1000, ",", '"', "\\"); // ข้าม header
        while (($data = fgetcsv($handle, 1000, ",", '"', "\\")) !== FALSE) {
            $id = $data[0];
            $postal_code = $data[1];
            $province = $data[2];
            $district = $data[3];
            $subdistrict = $data[4];

            try {
                $stmt = $pdo->prepare('UPDATE customer_locations SET postal_code = ?, province = ?, district = ?, subdistrict = ? WHERE id = ?');
                $stmt->execute([$postal_code, $province, $district, $subdistrict, $id]);
                $updated++;
                if ($updated <= 5) echo "ID {$id}: อัปเดตสำเร็จ\n";
                sleep(0.1); // Sleep 0.1 second to avoid lock
            } catch (Exception $e) {
                echo "ID {$id}: อัปเดตไม่สำเร็จ - " . $e->getMessage() . "\n";
                $errors++;
            }
        }
        fclose($handle);
    }

    echo "\nสรุป:\n";
    echo "อัปเดตสำเร็จ: {$updated} รายการ\n";
    echo "ไม่สำเร็จ: {$errors} รายการ\n";

} catch(Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
?></content>
<parameter name="filePath">\\nas-bssai5\web\bs-admin\import_from_csv.php