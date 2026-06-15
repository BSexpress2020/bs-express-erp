<?php
require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    $csv_file = __DIR__ . '/ข้อมูลจังหวัด อำเภอ ตำบล.csv';

    if (!file_exists($csv_file)) {
        die("File not found: $csv_file\n");
    }

    $handle = fopen($csv_file, 'r');
    $header = fgetcsv($handle, 0, ',', '"', "\\");

    echo "Header: " . implode(', ', $header) . "\n";

    // Map header to English keys
    $header_map = [
        'รหัสไปรษณีย์' => 'postal_code',
        'ตำบล/แขวง' => 'subdistrict',
        'อำเภอ/เขต' => 'district',
        'จังหวัด' => 'province'
    ];

    $english_header = array_map(function($h) use ($header_map) {
        return $header_map[$h] ?? $h;
    }, $header);

    $stmt_district = $pdo->prepare("INSERT OR IGNORE INTO districts (name, province_id) SELECT ?, id FROM provinces WHERE name = ?");
    $stmt_subdistrict = $pdo->prepare("INSERT OR IGNORE INTO subdistricts (name, district_id, postal_code) SELECT ?, d.id, ? FROM districts d INNER JOIN provinces p ON d.province_id = p.id WHERE d.name = ? AND p.name = ?");

    $district_count = 0;
    $subdistrict_count = 0;
    $counter = 0;

    while (($row = fgetcsv($handle, 0, ',', '"', "\\")) !== false) {
        $data = array_combine($english_header, $row);

        $province = trim($data['province'] ?? '');
        $district = trim($data['district'] ?? '');
        $subdistrict = trim($data['subdistrict'] ?? '');
        $postal = trim($data['postal_code'] ?? '');

        if (empty($province) || empty($district) || empty($subdistrict)) continue;

        $counter++;
        if ($counter % 1000 == 0) echo "Processed $counter rows\n";

        // Insert district
        $stmt_district->execute([$district, $province]);
        if ($stmt_district->rowCount() > 0) {
            $district_count++;
        }

        // Insert subdistrict
        $stmt_subdistrict->execute([$subdistrict, $postal, $district, $province]);
        if ($stmt_subdistrict->rowCount() > 0) {
            $subdistrict_count++;
        }
    }

    fclose($handle);

    echo "Total processed: $counter\n";
    echo "Inserted $district_count districts and $subdistrict_count subdistricts.\n";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>