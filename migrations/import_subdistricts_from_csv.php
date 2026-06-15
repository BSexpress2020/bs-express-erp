<?php
/**
 * import_subdistricts_from_csv.php
 * Import subdistricts with postal codes from CSV
 */

echo "<h1>Import Subdistricts from CSV</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    $csv_file = __DIR__ . '/ข้อมูลจังหวัด อำเภอ ตำบล.csv';

    if (!file_exists($csv_file)) {
        echo "CSV file not found: $csv_file\n";
        exit;
    }

    $handle = fopen($csv_file, 'r');
    if (!$handle) {
        echo "Cannot open CSV file\n";
        exit;
    }

    // Skip header
    fgetcsv($handle);

    $inserted = 0;
    $updated = 0;

    while (($data = fgetcsv($handle)) !== false) {
        if (count($data) < 4) continue;

        $postal_code = trim($data[0]);
        $subdistrict = trim($data[1]);
        $district = trim($data[2]);
        $province = trim($data[3]);

        // Insert or update province
        $stmt = $pdo->prepare("INSERT OR IGNORE INTO provinces (name) VALUES (?)");
        $stmt->execute([$province]);

        // Get province id
        $stmt = $pdo->prepare("SELECT id FROM provinces WHERE name = ?");
        $stmt->execute([$province]);
        $province_id = $stmt->fetch()['id'];

        // Insert or update district
        $stmt = $pdo->prepare("INSERT OR IGNORE INTO districts (name, province_id) VALUES (?, ?)");
        $stmt->execute([$district, $province_id]);

        // Get district id
        $stmt = $pdo->prepare("SELECT id FROM districts WHERE name = ? AND province_id = ?");
        $stmt->execute([$district, $province_id]);
        $district_id = $stmt->fetch()['id'];

        // Insert or update subdistrict with postal_code
        $stmt = $pdo->prepare("INSERT OR REPLACE INTO subdistricts (name, district_id, postal_code) VALUES (?, ?, ?)");
        $stmt->execute([$subdistrict, $district_id, $postal_code]);

        if ($stmt->rowCount() > 0) {
            $inserted++;
        }
    }

    fclose($handle);

    echo "Inserted/Updated $inserted subdistricts\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "</pre>";
?></content>
<parameter name="filePath">\\nas-bssai5\web\bs-admin\import_subdistricts_from_csv.php