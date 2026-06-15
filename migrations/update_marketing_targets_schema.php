<?php
/**
 * Migration: Fix 'sqlite_autoindex' issue by recreating the table
 * * Strategy:
 * 1. Check if the problematic unique constraint exists.
 * 2. If yes, RENAME old table -> CREATE new table -> COPY data -> DROP old table.
 * 3. Ensure target_month column and new indexes exist.
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

try {
    $db = Database::getInstance()->getConnection();
    echo "--- เริ่มกระบวนการแก้ไขตาราง (Recreate Strategy) ---\n";

    // 1. ตรวจสอบว่ามี Index ที่เป็นปัญหาอยู่หรือไม่
    $needsMigration = false;
    $indices = $db->query("PRAGMA index_list(marketing_targets)")->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($indices as $index) {
        // ถ้าเจอ autoindex ที่ unique บนตารางนี้ แสดงว่าต้องสร้างตารางใหม่เพื่อปลดล็อค
        if (strpos($index['name'], 'autoindex') !== false && $index['unique']) {
            $needsMigration = true;
            echo "⚠ ตรวจพบ Constraint ที่ลบไม่ได้: '{$index['name']}'\n";
            break;
        }
        // หรือถ้าเจอ index ชื่อ metric_key ที่เป็น unique ก็ถือว่าต้องแก้เหมือนกัน
        if ($index['name'] === 'metric_key' && $index['unique']) {
            // ลองลบแบบธรรมดาก่อน (เผื่อไม่ใช่ autoindex)
            try {
                $db->exec("DROP INDEX IF EXISTS metric_key");
                echo "✓ ลบ Index 'metric_key' แบบปกติสำเร็จ\n";
            } catch (Exception $ex) {
                $needsMigration = true; // ลบไม่ได้ ต้อง migrate
            }
        }
    }

    // ตรวจสอบคอลัมน์ target_month ก่อน (เผื่อสคริปต์รอบที่แล้วรันไปครึ่งๆ กลางๆ)
    $columns = $db->query("PRAGMA table_info(marketing_targets)")->fetchAll(PDO::FETCH_ASSOC);
    $colNames = array_column($columns, 'name');
    $hasMonthCol = in_array('target_month', $colNames);

    if ($needsMigration) {
        echo "⚡ กำลังเริ่มกระบวนการสร้างตารางใหม่ (Recreating Table)...\n";
        
        $db->beginTransaction();

        // 2.1 เปลี่ยนชื่อตารางเดิมเป็น Backup
        $db->exec("ALTER TABLE marketing_targets RENAME TO marketing_targets_backup_temp");

        // 2.2 สร้างตารางใหม่ (โครงสร้างที่ถูกต้อง ไม่มี UNIQUE ที่ metric_key บรรทัดเดียว)
        $createSql = "CREATE TABLE marketing_targets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            metric_key VARCHAR(50) NOT NULL,
            target_value INTEGER DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            target_month VARCHAR(7) DEFAULT '2025-01'
        )";
        $db->exec($createSql);

        // 2.3 ย้ายข้อมูลจากตารางเก่ามาตารางใหม่
        // กรณีตารางเก่ามี target_month แล้ว (จากการรันสคริปต์รอบก่อน)
        if ($hasMonthCol) {
            $db->exec("INSERT INTO marketing_targets (id, metric_key, target_value, updated_at, target_month)
                       SELECT id, metric_key, target_value, updated_at, target_month FROM marketing_targets_backup_temp");
        } else {
            // กรณีตารางเก่า "ยังไม่มี" target_month (ใส่ค่า Default ให้)
            $db->exec("INSERT INTO marketing_targets (id, metric_key, target_value, updated_at, target_month)
                       SELECT id, metric_key, target_value, updated_at, '2025-01' FROM marketing_targets_backup_temp");
        }

        // 2.4 ลบตาราง Backup ทิ้ง
        $db->exec("DROP TABLE marketing_targets_backup_temp");

        $db->commit();
        echo "✓ สร้างตารางใหม่และย้ายข้อมูลสำเร็จ\n";

    } else {
        // กรณีไม่ต้อง Recreate (เช่น รันซ้ำ หรือไม่มีปัญหา autoindex)
        // ตรวจสอบว่าต้องเพิ่มคอลัมน์ไหม
        if (!$hasMonthCol) {
            $db->exec("ALTER TABLE marketing_targets ADD COLUMN target_month VARCHAR(7) DEFAULT '2025-01'");
            echo "✓ เพิ่มคอลัมน์ target_month เพิ่มเติม\n";
        } else {
            echo "- โครงสร้างตารางถูกต้องอยู่แล้ว (ไม่ต้องสร้างใหม่)\n";
        }
    }

    // 3. สร้าง Index ใหม่ที่ถูกต้อง (Unique คู่กันทั้ง Key และ Month)
    // ใช้ IF NOT EXISTS เสมอ
    $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_targets_key_month ON marketing_targets(metric_key, target_month)");
    echo "✓ ตรวจสอบ/สร้าง Index ใหม่ (idx_targets_key_month) เรียบร้อย\n";

    echo "\nสรุป: ปลดล็อคตารางเสร็จสมบูรณ์ พร้อมใช้งานระบบเป้าหมายรายเดือนครับ\n";
    
} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack();
    echo "ข้อผิดพลาดร้ายแรง: " . $e->getMessage() . "\n";
    echo "สถานะ: หากเกิด Error ระหว่างย้ายข้อมูล ข้อมูลเดิมยังอยู่ในตาราง 'marketing_targets' หรือ 'marketing_targets_backup_temp' ครับ\n";
    exit(1);
}