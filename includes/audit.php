<?php
// includes/audit.php
// บันทึกประวัติการทำงานของผู้ใช้ — ใช้ logActivity() ในทุก endpoint ที่ create/update/delete/import

function ensureActivityLog(PDO $pdo): void {
    static $ensured = false;
    if ($ensured) return;
    if (DB_TYPE === 'mysql') {
        $ensured = true;
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS activity_log (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id     INTEGER,
            user_name   TEXT,
            action      TEXT NOT NULL,
            entity      TEXT,
            entity_id   INTEGER,
            description TEXT,
            snapshot    TEXT,
            ip_address  TEXT,
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
        )"
    );

    // migrate old schema: เพิ่ม column ที่ขาดหายถ้า table ถูกสร้างด้วย schema เก่า
    $existing = $pdo->query("PRAGMA table_info(activity_log)")->fetchAll(PDO::FETCH_COLUMN, 1);
    foreach ([
        'user_name'   => 'TEXT',
        'entity'      => 'TEXT',
        'entity_id'   => 'INTEGER',
        'description' => 'TEXT',
        'snapshot'    => 'TEXT',
        'ip_address'  => 'TEXT',
    ] as $col => $type) {
        if (!in_array($col, $existing, true)) {
            $pdo->exec("ALTER TABLE activity_log ADD COLUMN {$col} {$type}");
        }
    }

    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_activity_log_entity  ON activity_log(entity, entity_id)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_activity_log_created ON activity_log(created_at)");
    $ensured = true;
}

/**
 * บันทึก audit log 1 รายการ — ไม่ throw exception เพื่อไม่ขัด flow หลัก
 *
 * @param string     $action      create | update | delete | import
 * @param string     $entity      ชื่อ table/module เช่น journal, payment_voucher, chart_of_accounts
 * @param int|null   $entityId    PK ของ record ที่เปลี่ยน
 * @param string     $description ประโยคอ่านง่าย เช่น "ลบบันทึกบัญชี RP202601-0001"
 * @param array|null $snapshot    ข้อมูลก่อนลบ/แก้ไข (สำหรับ delete/update)
 */
function logActivity(
    string $action,
    string $entity,
    ?int   $entityId,
    string $description,
    ?array $snapshot = null
): void {
    try {
        $pdo  = getPDO();
        ensureActivityLog($pdo);

        $user     = getCurrentUser();
        $userId   = $user ? (int) ($user['id'] ?? 0) : null;
        $userName = $user ? ($user['full_name'] ?? $user['fullname'] ?? $user['username'] ?? 'Unknown') : 'System';

        $pdo->prepare(
            'INSERT INTO activity_log (user_id, user_name, action, entity, entity_id, description, snapshot, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $userId,
            $userName,
            $action,
            $entity,
            $entityId,
            $description,
            $snapshot ? json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $_) {
        // audit failure ไม่ขัด flow หลัก
    }
}
