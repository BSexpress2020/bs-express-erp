<?php
// Migration: sync CHECK ของ users.role ให้ตรงกับ ROLE_LABELS (includes/permissions.php)
// ปัญหา: users.role เดิม CHECK(role IN ('user','admin','driver')) แต่ระบบสิทธิ์ใช้
//        role 'accounting'/'branch'/'viewer' ด้วย → ตั้ง role พวกนี้ในหน้า permissions แล้ว error
// แก้: ขยาย CHECK ให้ครบทุก role ใน ROLE_LABELS = user/admin/driver/accounting/branch/viewer
// SQLite แก้ CHECK ไม่ได้ตรงๆ → สร้างตารางใหม่แล้วสลับ (12-step) อย่างปลอดภัย:
//   - อ่าน CREATE statement จริงจาก DB เอง (ไม่ assume คอลัมน์)
//   - คงคอลัมน์/trigger/index เดิมครบ
// idempotent: ถ้ามี accounting+branch+viewer ครบใน CHECK แล้ว (หรือไม่มี CHECK) → ข้าม
// ดู includes/journal_workflow.php (jwWorkflowRole: admin+accounting = บัญชี)
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $tableSql = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='users'")->fetchColumn();
    if ($tableSql === false) {
        echo "ไม่พบตาราง users\n"; exit(1);
    }

    // idempotent: มี accounting+branch+viewer ครบแล้ว หรือไม่มี CHECK เลย → ไม่ต้องทำ
    $need = ['accounting', 'branch', 'viewer'];
    $allPresent = true;
    foreach ($need as $r) {
        if (strpos($tableSql, "'$r'") === false) { $allPresent = false; break; }
    }
    if ($allPresent || stripos($tableSql, 'CHECK') === false) {
        echo "users.role CHECK ครบทุก role แล้ว (หรือไม่มี CHECK) — ข้าม\nสำเร็จ\n";
        exit(0);
    }

    // ขยาย CHECK list ให้ครบทุก role ใน ROLE_LABELS (รองรับชื่อคอลัมน์มี/ไม่มีเครื่องหมายคำพูด)
    $newSql = preg_replace(
        '/CHECK\s*\(\s*"?role"?\s+IN\s*\(([^)]*)\)\s*\)/i',
        'CHECK("role" IN (\'user\', \'admin\', \'driver\', \'accounting\', \'branch\', \'viewer\'))',
        $tableSql, 1, $cnt
    );
    if ($cnt === 0) {
        echo "⚠ หา CHECK(role IN ...) ไม่เจอ — ไม่แก้เพื่อความปลอดภัย\n"; exit(1);
    }
    // เปลี่ยนชื่อตารางใน CREATE → users_new
    $newSql = preg_replace('/^\s*CREATE\s+TABLE\s+"?users"?/i', 'CREATE TABLE "users_new"', $newSql, 1);

    // รายชื่อคอลัมน์จริง (กันสคีมาที่ migration อื่นเพิ่มไว้)
    $cols = array_map(
        fn($c) => '"' . $c['name'] . '"',
        $db->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_ASSOC)
    );
    $colList = implode(', ', $cols);

    // เก็บ trigger/index ที่ผู้ใช้สร้าง (sql NOT NULL = ไม่ใช่ auto-index) ไว้สร้างใหม่
    $aux = $db->query(
        "SELECT sql FROM sqlite_master WHERE tbl_name='users' AND type IN ('trigger','index') AND sql IS NOT NULL"
    )->fetchAll(PDO::FETCH_COLUMN);

    // PRAGMA foreign_keys ต้องตั้งนอก transaction
    $db->exec('PRAGMA foreign_keys=OFF');
    $db->beginTransaction();
    $db->exec($newSql);
    $db->exec("INSERT INTO \"users_new\" ($colList) SELECT $colList FROM \"users\"");
    $db->exec('DROP TABLE "users"');
    $db->exec('ALTER TABLE "users_new" RENAME TO "users"');
    foreach ($aux as $sql) { $db->exec($sql); } // สร้าง trigger/index เดิมกลับ
    $db->commit();
    $db->exec('PRAGMA foreign_keys=ON');

    $verify = $db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='users'")->fetchColumn();
    if (strpos($verify, "'accounting'") !== false) {
        echo "users.role: เพิ่ม role 'accounting' สำเร็จ\nสำเร็จ\n";
    } else {
        echo "⚠ ทำเสร็จแต่ไม่เห็น 'accounting' ใน schema — ตรวจสอบ\n"; exit(1);
    }
} catch (Exception $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
