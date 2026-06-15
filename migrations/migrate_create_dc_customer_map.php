<?php
// migrations/migrate_create_dc_customer_map.php
// Migration: ตารางตั้งค่าเชื่อมโยงรหัส DC/สาขา (Quickwin) -> ลูกค้าบัญชี (customers.id)
// ช่วยให้สามารถตั้งค่าแมปปิ้งให้รหัส DC หลายรหัสเชื่อมโยงไปยังบัญชีลูกค้ารายเดียวกันได้
// idempotent: CREATE TABLE IF NOT EXISTS + seed จากข้อมูลเดิมใน customer_accounting_profiles.rc_code

$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. สร้างตาราง dc_customer_map
    $db->exec(
        "CREATE TABLE IF NOT EXISTS dc_customer_map (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            dc_code     TEXT NOT NULL UNIQUE,
            customer_id INTEGER NOT NULL,
            note        TEXT,
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at  DATETIME,
            FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE CASCADE
        )"
    );

    // สร้าง Trigger อัปเดต updated_at อัตโนมัติ
    $db->exec(
        "CREATE TRIGGER IF NOT EXISTS dc_customer_map_updated_at
         AFTER UPDATE ON dc_customer_map FOR EACH ROW
         BEGIN 
            UPDATE dc_customer_map SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id; 
         END"
    );

    // สร้าง Index เพื่อความรวดเร็วในการสืบค้นตาม dc_code
    $db->exec("CREATE INDEX IF NOT EXISTS idx_dc_customer_map_dc_code ON dc_customer_map(dc_code)");

    // 2. Seed ข้อมูลตั้งต้นโดยดึงข้อมูลจาก rc_code เดิมในตาราง customer_accounting_profiles
    $checkProfilesTable = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='customer_accounting_profiles'")->fetchColumn();
    
    $seededCount = 0;
    if ($checkProfilesTable) {
        $profiles = $db->query("SELECT customer_id, rc_code, notes FROM customer_accounting_profiles WHERE rc_code IS NOT NULL AND TRIM(rc_code) <> ''")->fetchAll(PDO::FETCH_ASSOC);
        
        $ins = $db->prepare("INSERT OR IGNORE INTO dc_customer_map (dc_code, customer_id, note) VALUES (?, ?, ?)");
        
        foreach ($profiles as $p) {
            $dcCode = strtoupper(trim($p['rc_code']));
            $ins->execute([$dcCode, $p['customer_id'], 'โอนย้ายมาจากโปรไฟล์ลูกค้าบัญชี: ' . ($p['notes'] ?: '')]);
            if ($ins->rowCount() > 0) {
                $seededCount++;
            }
        }
    }

    echo "dc_customer_map: สร้างตารางและโอนย้ายข้อมูลเดิมสำเร็จ ({$seededCount} รายการ)\n";
    echo "สำเร็จ\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาดในการรัน migration: " . $e->getMessage() . "\n";
    exit(1);
}
