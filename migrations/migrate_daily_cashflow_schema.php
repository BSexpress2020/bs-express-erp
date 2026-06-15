<?php
/**
 * migrate_daily_cashflow_schema.php
 *
 * รวม schema ทั้งหมดของหน้า "รับ-จ่ายรายวัน" (daily_cashflow.php) ไว้ที่เดียว
 * เดิม DDL เหล่านี้ถูกรันทุก request บนหน้า page — ย้ายมาที่ migration กลาง
 *
 * รันตรงครั้งเดียว:  php migrations/migrate_daily_cashflow_schema.php
 * หรือถูกเรียกอัตโนมัติจาก daily_cashflow.php เมื่อยังไม่เคยติดตั้ง (ดู dcf_ensure_schema)
 */

/**
 * ติดตั้ง/อัปเดต schema ของระบบรับ-จ่ายรายวัน (idempotent — รันซ้ำได้ปลอดภัย)
 */
function migrate_daily_cashflow_schema(PDO $pdo): void {
    // ── ตาราง multi-slip ──────────────────────────────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS journal_row_slips (
        id        INTEGER PRIMARY KEY AUTOINCREMENT,
        row_id    INTEGER NOT NULL,
        row_type  TEXT NOT NULL,
        slip_path TEXT NOT NULL,
        created_at DATETIME DEFAULT (datetime('now'))
    )");

    // ── คอลัมน์เสริม (ALTER แบบ idempotent ผ่าน try/catch) ─────────────────
    $addColumns = [
        "ALTER TABLE journal_reconciliation_payments ADD COLUMN payment_channel TEXT DEFAULT 'cash'",
        "ALTER TABLE journal_reconciliation_payments ADD COLUMN account_id INTEGER",
        "ALTER TABLE journal_reconciliation_payments ADD COLUMN customer_id INTEGER",
        // ผูกรายการรับเข้าผังบัญชี (เลือกตอนบันทึก/แก้ไข) เพื่อต่อยอดไปงบการเงิน
        "ALTER TABLE journal_reconciliation_received ADD COLUMN account_id INTEGER",
        // เลขแทร็กกิ้ง — import แบบ 1 แถว/พัสดุ (รองรับตรวจซ้ำในอนาคต)
        "ALTER TABLE journal_reconciliation_received ADD COLUMN tracking_no TEXT",
        "ALTER TABLE customer_accounting_ledger ADD COLUMN paid_out REAL NOT NULL DEFAULT 0",
        // soft-delete (ตั้งสถานะลบแทนการลบจริง — กู้คืนได้)
        "ALTER TABLE journal_reconciliation_received ADD COLUMN deleted_at DATETIME",
        "ALTER TABLE journal_reconciliation_received ADD COLUMN deleted_by INTEGER",
        "ALTER TABLE journal_reconciliation_payments ADD COLUMN deleted_at DATETIME",
        "ALTER TABLE journal_reconciliation_payments ADD COLUMN deleted_by INTEGER",
        "ALTER TABLE journal_reconciliation ADD COLUMN deleted_at DATETIME",
        "ALTER TABLE journal_reconciliation ADD COLUMN deleted_by INTEGER",
    ];
    foreach ($addColumns as $sql) {
        try { $pdo->exec($sql); } catch (Throwable $e) { /* คอลัมน์มีอยู่แล้ว */ }
    }

    // ── Audit log (รูปแบบเดียวกับ chart_of_accounts_audit_log) ─────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS cashflow_audit_log (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        action     TEXT NOT NULL,
        row_type   TEXT,
        row_id     INTEGER,
        center_id  INTEGER,
        user_id    INTEGER,
        details    TEXT,
        created_at DATETIME DEFAULT (datetime('now'))
    )");

    // ── ตาราง keyword → account + seed ตัวอย่าง ───────────────────────────
    $pdo->exec("CREATE TABLE IF NOT EXISTS payment_keywords (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        keyword    TEXT NOT NULL COLLATE NOCASE,
        account_id INTEGER NOT NULL,
        UNIQUE(keyword)
    )");
    $pdo->exec("INSERT OR IGNORE INTO payment_keywords (keyword, account_id) VALUES ('เฮียเบิก', 251)");

    // ── Backfill: ย้าย slip เดิม (slip_path/proof_path) → journal_row_slips ─
    // ทำแบบ set-based ครั้งเดียว แทน loop ต่อแถวทุก request บนหน้า page
    $pdo->exec("INSERT INTO journal_row_slips (row_id, row_type, slip_path)
                SELECT rr.id, 'received', rr.slip_path
                  FROM journal_reconciliation_received rr
                 WHERE rr.slip_path IS NOT NULL AND TRIM(rr.slip_path) != ''
                   AND NOT EXISTS (SELECT 1 FROM journal_row_slips s
                                    WHERE s.row_id = rr.id AND s.row_type = 'received')");
    $pdo->exec("UPDATE journal_reconciliation_received
                   SET slip_path = NULL
                 WHERE slip_path IS NOT NULL AND TRIM(slip_path) != ''");

    $pdo->exec("INSERT INTO journal_row_slips (row_id, row_type, slip_path)
                SELECT rp.id, 'payment', rp.proof_path
                  FROM journal_reconciliation_payments rp
                 WHERE rp.proof_path IS NOT NULL AND TRIM(rp.proof_path) != ''
                   AND NOT EXISTS (SELECT 1 FROM journal_row_slips s
                                    WHERE s.row_id = rp.id AND s.row_type = 'payment')");
    $pdo->exec("UPDATE journal_reconciliation_payments
                   SET proof_path = NULL
                 WHERE proof_path IS NOT NULL AND TRIM(proof_path) != ''");
}

/**
 * Guard เบาๆ สำหรับให้หน้า page เรียก — ตรวจ sentinel แล้วติดตั้งครั้งเดียวถ้ายังไม่มี
 * ต้นทุนปกติ = 1 query เบาๆ ต่อ request (แทน DDL หลายคำสั่ง)
 */
function dcf_ensure_schema(PDO $pdo): void {
    $ready = (bool) $pdo->query(
        "SELECT 1 FROM sqlite_master WHERE type='table' AND name='cashflow_audit_log'"
    )->fetchColumn();
    if (!$ready) {
        migrate_daily_cashflow_schema($pdo);
    }
}

// ── Standalone runner (รันไฟล์นี้ตรงๆ) ─────────────────────────────────────
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    require_once __DIR__ . '/../includes/functions.php';
    $pdo = getPDO();
    migrate_daily_cashflow_schema($pdo);
    $isCli = (PHP_SAPI === 'cli');
    echo $isCli ? "✓ daily_cashflow schema migrated\n"
                : "<pre>✓ daily_cashflow schema migrated</pre>";
}
