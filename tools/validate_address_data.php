<?php
/**
 * validate_address_data.php
 * ไฟล์สำหรับตรวจสอบความสมบูรณ์และความถูกต้องของข้อมูลที่อยู่
 */

echo "<h1>ตรวจสอบความสมบูรณ์ข้อมูลที่อยู่</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    $issues = [];
    $warnings = [];
    $stats = [];

    // 1. ตรวจสอบตารางหลัก
    echo "1. ตรวจสอบตารางหลัก...\n";

    $tables = ['provinces', 'districts', 'subdistricts', 'postal_codes', 'customer_locations'];
    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM {$table}");
        $count = $stmt->fetch()['count'];
        $stats[$table] = $count;
        echo "   ✓ ตาราง {$table}: {$count} รายการ\n";
    }

    // 2. ตรวจสอบความสัมพันธ์ของข้อมูล
    echo "\n2. ตรวจสอบความสัมพันธ์ของข้อมูล...\n";

    // ตรวจสอบอำเภอที่ไม่มีจังหวัด
    $stmt = $pdo->query("
        SELECT COUNT(*) as count FROM districts
        WHERE province_id NOT IN (SELECT id FROM provinces)
    ");
    $orphaned_districts = $stmt->fetch()['count'];
    if ($orphaned_districts > 0) {
        $issues[] = "พบอำเภอที่ไม่มีจังหวัดอ้างอิง: {$orphaned_districts} รายการ";
    } else {
        echo "   ✓ อำเภอทั้งหมดมีจังหวัดอ้างอิง\n";
    }

    // ตรวจสอบตำบลที่ไม่มีอำเภอ
    $stmt = $pdo->query("
        SELECT COUNT(*) as count FROM subdistricts
        WHERE district_id NOT IN (SELECT id FROM districts)
    ");
    $orphaned_subdistricts = $stmt->fetch()['count'];
    if ($orphaned_subdistricts > 0) {
        $issues[] = "พบตำบลที่ไม่มีอำเภออ้างอิง: {$orphaned_subdistricts} รายการ";
    } else {
        echo "   ✓ ตำบลทั้งหมดมีอำเภออ้างอิง\n";
    }

    // ตรวจสอบรหัสไปรษณีย์ที่ซ้ำ
    $stmt = $pdo->query("
        SELECT code, COUNT(*) as count
        FROM postal_codes
        GROUP BY code
        HAVING COUNT(*) > 1
    ");
    $duplicate_postal = $stmt->fetchAll();
    if (count($duplicate_postal) > 0) {
        $warnings[] = "พบรหัสไปรษณีย์ซ้ำ: " . count($duplicate_postal) . " รหัส";
    } else {
        echo "   ✓ ไม่พบรหัสไปรษณีย์ซ้ำ\n";
    }

    // 3. ตรวจสอบข้อมูล customer_locations
    echo "\n3. ตรวจสอบข้อมูล customer_locations...\n";

    // ตรวจสอบรายการที่ไม่มีข้อมูลที่อยู่
    $stmt = $pdo->query("
        SELECT COUNT(*) as count FROM customer_locations
        WHERE (province IS NULL OR province = '')
        AND (district IS NULL OR district = '')
        AND (subdistrict IS NULL OR subdistrict = '')
    ");
    $empty_locations = $stmt->fetch()['count'];
    if ($empty_locations > 0) {
        $warnings[] = "พบรายการที่ไม่มีข้อมูลที่อยู่: {$empty_locations} รายการ";
    }

    // ตรวจสอบรายการที่ซิงค์แล้ว
    $stmt = $pdo->query("
        SELECT
            COUNT(*) as total,
            COUNT(province_id) as has_province_id,
            COUNT(district_id) as has_district_id,
            COUNT(subdistrict_id) as has_subdistrict_id
        FROM customer_locations
    ");
    $sync_stats = $stmt->fetch();
    echo "   📊 สถิติการซิงค์:\n";
    echo "   - ทั้งหมด: {$sync_stats['total']} รายการ\n";
    echo "   - มี province_id: {$sync_stats['has_province_id']} รายการ\n";
    echo "   - มี district_id: {$sync_stats['has_district_id']} รายการ\n";
    echo "   - มี subdistrict_id: {$sync_stats['has_subdistrict_id']} รายการ\n";

    // 4. ตรวจสอบความสอดคล้องของข้อมูล
    echo "\n4. ตรวจสอบความสอดคล้องของข้อมูล...\n";

    // ตรวจสอบ province text ไม่ตรงกับ province_id
    $stmt = $pdo->query("
        SELECT COUNT(*) as count FROM customer_locations cl
        LEFT JOIN provinces p ON cl.province_id = p.id
        WHERE cl.province IS NOT NULL AND cl.province != ''
        AND cl.province_id IS NOT NULL
        AND cl.province != p.name AND cl.province != p.name_en
    ");
    $inconsistent_provinces = $stmt->fetch()['count'];
    if ($inconsistent_provinces > 0) {
        $issues[] = "พบข้อมูลจังหวัดไม่สอดคล้อง: {$inconsistent_provinces} รายการ";
    } else {
        echo "   ✓ ข้อมูลจังหวัดสอดคล้องกัน\n";
    }

    // ตรวจสอบ district text ไม่ตรงกับ district_id
    $stmt = $pdo->query("
        SELECT COUNT(*) as count FROM customer_locations cl
        LEFT JOIN districts d ON cl.district_id = d.id
        WHERE cl.district IS NOT NULL AND cl.district != ''
        AND cl.district_id IS NOT NULL
        AND cl.district != d.name
    ");
    $inconsistent_districts = $stmt->fetch()['count'];
    if ($inconsistent_districts > 0) {
        $issues[] = "พบข้อมูลอำเภอไม่สอดคล้อง: {$inconsistent_districts} รายการ";
    } else {
        echo "   ✓ ข้อมูลอำเภอสอดคล้องกัน\n";
    }

    // 5. ตรวจสอบรหัสไปรษณีย์
    echo "\n5. ตรวจสอบรหัสไปรษณีย์...\n";

    // รหัสไปรษณีย์ที่ไม่ถูกต้อง (ไม่ใช่ตัวเลข 5 หลัก)
    $stmt = $pdo->query("
        SELECT COUNT(*) as count FROM customer_locations
        WHERE postal_code IS NOT NULL AND postal_code != ''
        AND (LENGTH(postal_code) != 5 OR postal_code NOT GLOB '[0-9][0-9][0-9][0-9][0-9]')
    ");
    $invalid_postal = $stmt->fetch()['count'];
    if ($invalid_postal > 0) {
        $warnings[] = "พบรหัสไปรษณีย์ไม่ถูกต้อง: {$invalid_postal} รายการ";
    } else {
        echo "   ✓ รหัสไปรษณีย์ถูกต้อง\n";
    }

    // 6. สรุปผลการตรวจสอบ
    echo "\n6. สรุปผลการตรวจสอบ\n";

    if (empty($issues) && empty($warnings)) {
        echo "✅ ข้อมูลทั้งหมดสมบูรณ์และถูกต้อง\n";
    } else {
        if (!empty($issues)) {
            echo "❌ พบปัญหาที่ต้องแก้ไข:\n";
            foreach ($issues as $issue) {
                echo "   - {$issue}\n";
            }
        }

        if (!empty($warnings)) {
            echo "⚠️ พบคำเตือน:\n";
            foreach ($warnings as $warning) {
                echo "   - {$warning}\n";
            }
        }
    }

    // 7. สร้างรายงาน
    echo "\n7. สร้างรายงาน...\n";

    $report = [
        'timestamp' => date('Y-m-d H:i:s'),
        'stats' => $stats,
        'issues' => $issues,
        'warnings' => $warnings,
        'sync_stats' => $sync_stats
    ];

    $report_json = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    $report_file = 'reports/validation_report_' . date('Y-m-d_H-i-s') . '.json';
    file_put_contents($report_file, $report_json);
    echo "   ✓ สร้างรายงาน: {$report_file}\n";

} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
echo "<h2>เสร็จสิ้นการตรวจสอบ</h2>";

if (!empty($issues) || !empty($warnings)) {
    echo "<div style='background: #fff3cd; padding: 15px; border-radius: 5px; margin: 20px 0; border-left: 4px solid #ffc107;'>";
    echo "<h3>⚠️ พบปัญหา</h3>";
    if (!empty($issues)) {
        echo "<h4>ปัญหาที่ต้องแก้ไข:</h4><ul>";
        foreach ($issues as $issue) {
            echo "<li>{$issue}</li>";
        }
        echo "</ul>";
    }
    if (!empty($warnings)) {
        echo "<h4>คำเตือน:</h4><ul>";
        foreach ($warnings as $warning) {
            echo "<li>{$warning}</li>";
        }
        echo "</ul>";
    }
    echo "</div>";
} else {
    echo "<div style='background: #d4edda; padding: 15px; border-radius: 5px; margin: 20px 0; border-left: 4px solid #28a745;'>";
    echo "<h3>✅ ข้อมูลสมบูรณ์</h3>";
    echo "<p>ฐานข้อมูลอยู่ในสภาพที่ดี ไม่พบปัญหาใดๆ</p>";
    echo "</div>";
}

echo "<p><a href='database_maintenance.php'>บำรุงรักษาฐานข้อมูล</a> | <a href='export_address_data.php'>ส่งออกข้อมูล</a> | <a href='pages/pickup_jobs.php'>จัดการงานรับ</a></p>";
?></content>
<parameter name="filePath">d:\admin-สำรอง\validate_address_data.php