<?php
/**
 * database_maintenance.php
 * ไฟล์สำหรับบำรุงรักษาฐานข้อมูล - ซิงค์ข้อมูลที่อยู่และทำความสะอาดข้อมูล
 */

echo "<h1>บำรุงรักษาฐานข้อมูล - จัดการข้อมูลที่อยู่</h1>";
echo "<pre>";

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

try {
    $pdo = getPDO();

    // ตรวจสอบว่าตารางมีอยู่หรือไม่
    $tables = ['provinces', 'districts', 'subdistricts', 'postal_codes', 'customer_locations'];
    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='{$table}'");
        if (!$stmt->fetch()) {
            echo "❌ ไม่พบตาราง {$table}\n";
            echo "กรุณารัน create_address_tables.php และ run_database_updates.php ก่อน\n";
            exit;
        }
    }

    echo "✅ พบตารางทั้งหมด\n\n";

    // 1. ซิงค์ข้อมูลจาก customer_locations ไปยังตารางใหม่
    echo "1. ซิงค์ข้อมูลจาก customer_locations...\n";

    // อัปเดต customer_locations ให้มีฟิลด์ใหม่ถ้ายังไม่มี
    try {
        $pdo->exec("ALTER TABLE customer_locations ADD COLUMN province_id INTEGER");
        echo "   ✓ เพิ่มฟิลด์ province_id\n";
    } catch (Exception $e) {
        // ฟิลด์มีอยู่แล้ว
    }

    try {
        $pdo->exec("ALTER TABLE customer_locations ADD COLUMN district_id INTEGER");
        echo "   ✓ เพิ่มฟิลด์ district_id\n";
    } catch (Exception $e) {
        // ฟิลด์มีอยู่แล้ว
    }

    try {
        $pdo->exec("ALTER TABLE customer_locations ADD COLUMN subdistrict_id INTEGER");
        echo "   ✓ เพิ่มฟิลด์ subdistrict_id\n";
    } catch (Exception $e) {
        // ฟิลด์มีอยู่แล้ว
    }

    // ซิงค์ข้อมูลจากฟิลด์ text ไปยัง foreign keys
    $sync_count = 0;
    $stmt = $pdo->query("
        SELECT id, province, district, subdistrict
        FROM customer_locations
        WHERE (province_id IS NULL OR district_id IS NULL OR subdistrict_id IS NULL)
        AND (province IS NOT NULL OR district IS NOT NULL OR subdistrict IS NOT NULL)
        LIMIT 100
    ");

    $update_stmt = $pdo->prepare("
        UPDATE customer_locations
        SET province_id = ?, district_id = ?, subdistrict_id = ?
        WHERE id = ?
    ");

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $province_id = null;
        $district_id = null;
        $subdistrict_id = null;

        // หาจังหวัด
        if (!empty($row['province'])) {
            $province_stmt = $pdo->prepare("SELECT id FROM provinces WHERE name = ? OR name_en = ?");
            $province_stmt->execute([$row['province'], $row['province']]);
            $province_result = $province_stmt->fetch();
            if ($province_result) {
                $province_id = $province_result['id'];
            }
        }

        // หาอำเภอ
        if (!empty($row['district']) && $province_id) {
            $district_stmt = $pdo->prepare("SELECT id FROM districts WHERE name = ? AND province_id = ?");
            $district_stmt->execute([$row['district'], $province_id]);
            $district_result = $district_stmt->fetch();
            if ($district_result) {
                $district_id = $district_result['id'];
            }
        }

        // หาตำบล
        if (!empty($row['subdistrict']) && $district_id) {
            $subdistrict_stmt = $pdo->prepare("SELECT id FROM subdistricts WHERE name = ? AND district_id = ?");
            $subdistrict_stmt->execute([$row['subdistrict'], $district_id]);
            $subdistrict_result = $subdistrict_stmt->fetch();
            if ($subdistrict_result) {
                $subdistrict_id = $subdistrict_result['id'];
            }
        }

        // อัปเดตข้อมูล
        if ($province_id || $district_id || $subdistrict_id) {
            $update_stmt->execute([$province_id, $district_id, $subdistrict_id, $row['id']]);
            $sync_count++;
        }
    }

    echo "   ✓ ซิงค์ข้อมูลสำเร็จ {$sync_count} รายการ\n";

    // 2. ทำความสะอาดข้อมูลซ้ำซ้อนในตาราง master
    echo "\n2. ทำความสะอาดข้อมูลซ้ำซ้อน...\n";

    // ลบตำบลซ้ำ
    $deleted_subdistricts = $pdo->exec("
        DELETE FROM subdistricts
        WHERE id NOT IN (
            SELECT MIN(id)
            FROM subdistricts
            GROUP BY name, district_id
        )
    ");
    echo "   ✓ ลบตำบลซ้ำ {$deleted_subdistricts} รายการ\n";

    // ลบอำเภอซ้ำ
    $deleted_districts = $pdo->exec("
        DELETE FROM districts
        WHERE id NOT IN (
            SELECT MIN(id)
            FROM districts
            GROUP BY name, province_id
        )
    ");
    echo "   ✓ ลบอำเภอซ้ำ {$deleted_districts} รายการ\n";

    // ลบจังหวัดซ้ำ
    $deleted_provinces = $pdo->exec("
        DELETE FROM provinces
        WHERE id NOT IN (
            SELECT MIN(id)
            FROM provinces
            GROUP BY name
        )
    ");
    echo "   ✓ ลบจังหวัดซ้ำ {$deleted_provinces} รายการ\n";

    // ซิงค์ district_id สำหรับ subdistricts ที่ไม่มี
    $synced_subdistricts = $pdo->exec("
        UPDATE subdistricts
        SET district_id = (
            SELECT d.id
            FROM districts d
            INNER JOIN provinces p ON d.province_id = p.id
            WHERE d.name = (
                SELECT SUBSTR(s.name, 1, INSTR(s.name || ' ', ' ') - 1)
                FROM subdistricts s WHERE s.id = subdistricts.id
            )
            LIMIT 1
        )
        WHERE district_id IS NULL
    ");
    echo "   ✓ ซิงค์ district_id สำหรับตำบล {$synced_subdistricts} รายการ\n";

    // ลบตำบลที่ยังไม่มี district_id (ข้อมูลไม่สมบูรณ์)
    $deleted_orphaned_subdistricts = $pdo->exec("
        DELETE FROM subdistricts WHERE district_id IS NULL
    ");
    echo "   ✓ ลบตำบลที่ไม่มีอำเภออ้างอิง {$deleted_orphaned_subdistricts} รายการ\n";

    // ลบตำบลที่ district_id ชี้ไปยัง districts ที่ไม่มีอยู่
    $deleted_invalid_subdistricts = $pdo->exec("
        DELETE FROM subdistricts WHERE district_id NOT IN (SELECT id FROM districts)
    ");
    echo "   ✓ ลบตำบลที่อ้างอิงอำเภอไม่ถูกต้อง {$deleted_invalid_subdistricts} รายการ\n";

    // 3. อัปเดตรหัสไปรษณีย์จากตำบล
    echo "\n3. อัปเดตรหัสไปรษณีย์...\n";

    $postal_updates = $pdo->exec("
        UPDATE customer_locations
        SET postal_code = (
            SELECT s.postal_code
            FROM subdistricts s
            WHERE s.id = customer_locations.subdistrict_id
            AND s.postal_code IS NOT NULL
            LIMIT 1
        )
        WHERE postal_code IS NULL OR postal_code = ''
    ");
    echo "   ✓ อัปเดตรหัสไปรษณีย์ {$postal_updates} รายการ\n";

    // 4. สร้าง indexes สำหรับประสิทธิภาพ
    echo "\n4. สร้าง indexes...\n";

    $indexes = [
        "CREATE INDEX IF NOT EXISTS idx_provinces_name ON provinces(name)",
        "CREATE INDEX IF NOT EXISTS idx_districts_name ON districts(name)",
        "CREATE INDEX IF NOT EXISTS idx_districts_province ON districts(province_id)",
        "CREATE INDEX IF NOT EXISTS idx_subdistricts_name ON subdistricts(name)",
        "CREATE INDEX IF NOT EXISTS idx_subdistricts_district ON subdistricts(district_id)",
        "CREATE INDEX IF NOT EXISTS idx_postal_codes_code ON postal_codes(code)",
        "CREATE INDEX IF NOT EXISTS idx_customer_locations_province ON customer_locations(province_id)",
        "CREATE INDEX IF NOT EXISTS idx_customer_locations_district ON customer_locations(district_id)",
        "CREATE INDEX IF NOT EXISTS idx_customer_locations_subdistrict ON customer_locations(subdistrict_id)"
    ];

    foreach ($indexes as $index_sql) {
        $pdo->exec($index_sql);
    }
    echo "   ✓ สร้าง indexes สำเร็จ\n";

    // 5. สรุปสถิติฐานข้อมูล
    echo "\n5. สรุปสถิติฐานข้อมูล\n";

    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM {$table}");
        $count = $stmt->fetch()['count'];
        echo "   ✓ ตาราง {$table}: {$count} รายการ\n";
    }

    // ตรวจสอบข้อมูลที่ซิงค์แล้ว
    $stmt = $pdo->query("
        SELECT
            COUNT(*) as total_locations,
            COUNT(province_id) as synced_provinces,
            COUNT(district_id) as synced_districts,
            COUNT(subdistrict_id) as synced_subdistricts
        FROM customer_locations
    ");
    $stats = $stmt->fetch();
    echo "\n   📊 สถิติการซิงค์ข้อมูล customer_locations:\n";
    echo "   - ทั้งหมด: {$stats['total_locations']} รายการ\n";
    echo "   - จังหวัด: {$stats['synced_provinces']} รายการ\n";
    echo "   - อำเภอ: {$stats['synced_districts']} รายการ\n";
    echo "   - ตำบล: {$stats['synced_subdistricts']} รายการ\n";

    // 6. ทำความสะอาดการแจ้งเตือนเก่า (Notifications Cleanup)
    echo "\n6. ทำความสะอาดการแจ้งเตือนเก่า...\n";
    $cleanup_date = date('Y-m-d H:i:s', strtotime('-30 days'));
    $deleted_notifications = $pdo->prepare("
        DELETE FROM notifications 
        WHERE is_read = 1 AND created_at < ?
    ");
    $deleted_notifications->execute([$cleanup_date]);
    $deleted_count = $deleted_notifications->rowCount();
    echo "   ✓ ลบการแจ้งเตือนที่อ่านแล้วและเก่ากว่า 30 วัน ({$cleanup_date}) จำนวน {$deleted_count} รายการ\n";

    echo "\n✅ การบำรุงรักษาฐานข้อมูลเสร็จสิ้น\n";

} catch (Exception $e) {
    echo "❌ เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
echo "<h2>เสร็จสิ้นการบำรุงรักษาฐานข้อมูล</h2>";
echo "<div style='background: #e8f5e8; padding: 15px; border-radius: 5px; margin: 20px 0;'>";
echo "<h3>การดำเนินการที่เสร็จสิ้น:</h3>";
echo "<ul>";
echo "<li>✅ ซิงค์ข้อมูลจาก customer_locations ไปยังตารางใหม่</li>";
echo "<li>✅ ทำความสะอาดข้อมูลซ้ำซ้อน</li>";
echo "<li>✅ อัปเดตรหัสไปรษณีย์</li>";
echo "<li>✅ สร้าง indexes สำหรับประสิทธิภาพ</li>";
echo "<li>✅ ทำความสะอาดการแจ้งเตือนที่อ่านแล้วเกิน 30 วัน</li>";
echo "</ul>";
echo "</div>";
echo "<p><a href='check_address_data.php'>ตรวจสอบข้อมูลที่อยู่</a> | <a href='pages/pickup_jobs.php'>ไปที่หน้าจัดการงานรับ</a></p>";
?></content>
<parameter name="filePath">d:\admin-สำรอง\database_maintenance.php