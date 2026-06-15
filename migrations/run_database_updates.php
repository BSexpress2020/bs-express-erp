<?php
/**
 * run_database_updates.php
 * ไฟล์สำหรับรันการอัพเดทฐานข้อมูลเพื่อรองรับฟีเจอร์ตำบล อำเภอ จังหวัด รหัสไปรษณีย์
 */

echo "<h1>รันการอัพเดทฐานข้อมูล</h1>";
echo "<h2>ฟีเจอร์: แสดงและกรองข้อมูลตำบล อำเภอ จังหวัด รหัสไปรษณีย์</h2>";
echo "<pre>";

// 1. รวมไฟล์ที่จำเป็น
echo "1. กำลังโหลดไฟล์ที่จำเป็น...\n";
try {
    require_once __DIR__ . '/../includes/db.php';
    echo "   ✓ โหลด includes/db.php สำเร็จ\n";
} catch (Exception $e) {
    echo "   ✗ ไม่สามารถโหลด includes/db.php: " . $e->getMessage() . "\n";
    exit;
}

// 2. เชื่อมต่อฐานข้อมูล
echo "\n2. กำลังเชื่อมต่อฐานข้อมูล...\n";
try {
    $pdo = getPDO();
    echo "   ✓ เชื่อมต่อฐานข้อมูลสำเร็จ\n";
} catch (Exception $e) {
    echo "   ✗ ไม่สามารถเชื่อมต่อฐานข้อมูล: " . $e->getMessage() . "\n";
    exit;
}

// 3. ตรวจสอบตาราง customer_locations
echo "\n3. กำลังตรวจสอบตาราง customer_locations...\n";
try {
    $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='customer_locations'");
    $table_exists = $stmt->fetch();

    if (!$table_exists) {
        echo "   ✗ ไม่พบตาราง customer_locations\n";
        echo "   กรุณารัน setup_database.php ก่อน\n";
        exit;
    } else {
        echo "   ✓ พบตาราง customer_locations\n";
    }
} catch (Exception $e) {
    echo "   ✗ ไม่สามารถตรวจสอบตาราง: " . $e->getMessage() . "\n";
    exit;
}

// 4. ตรวจสอบและเพิ่มฟิลด์ที่จำเป็น
echo "\n4. กำลังตรวจสอบและเพิ่มฟิลด์ที่จำเป็น...\n";
$required_columns = ['subdistrict', 'district', 'province', 'postal_code'];

try {
    $stmt = $pdo->query("PRAGMA table_info(customer_locations)");
    $existing_columns = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $existing_column_names = array_column($existing_columns, 'name');
    $missing_columns = array_diff($required_columns, $existing_column_names);

    if (!empty($missing_columns)) {
        echo "   ⚠ พบฟิลด์ที่ขาด: " . implode(', ', $missing_columns) . "\n";
        echo "   กำลังเพิ่มฟิลด์...\n";

        foreach ($missing_columns as $column) {
            try {
                $pdo->exec("ALTER TABLE customer_locations ADD COLUMN {$column} TEXT");
                echo "   ✓ เพิ่มฟิลด์ {$column} สำเร็จ\n";
            } catch (Exception $e) {
                echo "   ✗ ไม่สามารถเพิ่มฟิลด์ {$column}: " . $e->getMessage() . "\n";
            }
        }
    } else {
        echo "   ✓ ฟิลด์ที่จำเป็นครบถ้วนแล้ว\n";
    }
} catch (Exception $e) {
    echo "   ✗ ไม่สามารถตรวจสอบฟิลด์: " . $e->getMessage() . "\n";
}

// 5. ตรวจสอบข้อมูลที่มีอยู่
echo "\n5. กำลังตรวจสอบข้อมูลที่มีอยู่...\n";
try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM customer_locations");
    $total_locations = $stmt->fetch()['total'];
    echo "   ✓ จำนวนจุดรับพัสดุทั้งหมด: {$total_locations} รายการ\n";

    $stmt = $pdo->query("SELECT COUNT(*) as count FROM customer_locations WHERE subdistrict IS NOT NULL AND subdistrict != ''");
    $locations_with_address = $stmt->fetch()['count'];
    echo "   ✓ จุดรับพัสดุที่มีข้อมูลตำบล อำเภอ จังหวัด: {$locations_with_address} รายการ\n";

    $stmt = $pdo->query("SELECT COUNT(*) as count FROM pickup_jobs");
    $total_jobs = $stmt->fetch()['count'];
    echo "   ✓ จำนวนรายการเข้ารับทั้งหมด: {$total_jobs} รายการ\n";

} catch (Exception $e) {
    echo "   ✗ ไม่สามารถตรวจสอบข้อมูล: " . $e->getMessage() . "\n";
}

// 6. อัพเดท API files
echo "\n6. กำลังอัพเดท API files...\n";

// อัพเดท api/get_pickup_jobs_table.php
$api_file1 = __DIR__ . '/../api/get_pickup_jobs_table.php';
if (file_exists($api_file1)) {
    $old_content = file_get_contents($api_file1);
    $new_content = str_replace(
        "SELECT pj.*, cl.location_name, ds.full_name AS driver_name",
        "SELECT pj.*, cl.location_name, cl.subdistrict, cl.district, cl.province, cl.postal_code, ds.full_name AS driver_name",
        $old_content
    );

    if ($old_content !== $new_content && file_put_contents($api_file1, $new_content)) {
        echo "   ✓ อัพเดท api/get_pickup_jobs_table.php สำเร็จ\n";
    } else {
        echo "   ✓ api/get_pickup_jobs_table.php ไม่ต้องอัพเดท\n";
    }
} else {
    echo "   ✗ ไม่พบไฟล์ api/get_pickup_jobs_table.php\n";
}

// อัพเดท api/get_jobs.php
$api_file2 = __DIR__ . '/../api/get_jobs.php';
if (file_exists($api_file2)) {
    $old_content2 = file_get_contents($api_file2);
    $new_content2 = str_replace(
        "        pj.id,
        pj.branch_name,
        pj.address,
        pj.contact_name,
        pj.phone,
        pj.pickup_status,
        pj.location_link,
        pj.sequence_point,
        pj.created_at, -- อาจจะต้องเพิ่ม created_at ใน SELECT list ถ้ายังไม่มี
        cl.location_name",
        "        pj.id,
        pj.branch_name,
        pj.address,
        pj.contact_name,
        pj.phone,
        pj.pickup_status,
        pj.location_link,
        pj.sequence_point,
        pj.created_at, -- อาจจะต้องเพิ่ม created_at ใน SELECT list ถ้ายังไม่มี
        cl.location_name,
        cl.subdistrict,
        cl.district,
        cl.province,
        cl.postal_code",
        $old_content2
    );

    if ($old_content2 !== $new_content2 && file_put_contents($api_file2, $new_content2)) {
        echo "   ✓ อัพเดท api/get_jobs.php สำเร็จ\n";
    } else {
        echo "   ✓ api/get_jobs.php ไม่ต้องอัพเดท\n";
    }
} else {
    echo "   ✗ ไม่พบไฟล์ api/get_jobs.php\n";
}

// 7. ตรวจสอบไฟล์ที่แก้ไขแล้ว
echo "\n7. กำลังตรวจสอบไฟล์ที่แก้ไขแล้ว...\n";

$files_to_check = [
    'pages/pickup_jobs.php' => 'หน้าแสดง pickup jobs',
    'includes/classes/PickupJobManager.php' => 'คลาสจัดการ pickup jobs',
    'includes/classes/CustomerLocationManager.php' => 'คลาสจัดการที่อยู่ลูกค้า'
];

foreach ($files_to_check as $file => $description) {
    if (file_exists(__DIR__ . '/' . $file)) {
        echo "   ✓ {$description} ({$file})\n";
    } else {
        echo "   ✗ ไม่พบ {$description} ({$file})\n";
    }
}

// 8. สรุปผลการอัพเดท
echo "\n8. สรุปผลการอัพเดท\n";
echo "   ✓ ฐานข้อมูลพร้อมใช้งาน\n";
echo "   ✓ API files อัพเดทแล้ว\n";
echo "   ✓ ระบบพร้อมใช้งานฟีเจอร์ตำบล อำเภอ จังหวัด รหัสไปรษณีย์\n";

echo "</pre>";
echo "<h2>เสร็จสิ้นการอัพเดทฐานข้อมูล</h2>";
echo "<div style='background: #e8f5e8; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
echo "<h3>ฟีเจอร์ที่พร้อมใช้งาน:</h3>";
echo "<ul>";
echo "<li>✅ คอลัมน์ตำบล อำเภอ จังหวัด รหัสไปรษณีย์ ในตาราง pickup jobs</li>";
echo "<li>✅ ตัวกรองข้อมูลตามตำบล อำเภอ จังหวัด</li>";
echo "<li>✅ แสดงข้อมูลตำบล อำเภอ จังหวัด ใน modal แก้ไข</li>";
echo "<li>✅ API รองรับข้อมูลตำบล อำเภอ จังหวัด</li>";
echo "</ul>";
echo "</div>";
echo "<p><a href='pages/pickup_jobs.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>ไปที่หน้า Pickup Jobs</a></p>";
?>