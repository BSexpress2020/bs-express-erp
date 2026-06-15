<?php
// migrations/migrate_create_journal_reconciliation_tables.php
// Migration: สร้างตารางและดัชนีสำหรับระบบบันทึกบัญชีรายวันและระบบตรวจสอบยอด (Reconciliation)
// ปรับปรุงแบบ idempotent: ตรวจสอบและสร้าง/เพิ่มคอลัมน์และสร้างดัชนีอย่างปลอดภัย

$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');
if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. ตาราง journal_reconciliation
    $db->exec(
        "CREATE TABLE IF NOT EXISTS journal_reconciliation (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            record_no TEXT NOT NULL UNIQUE,
            record_date DATE NOT NULL,
            submitted_date DATE,
            center_id INTEGER NOT NULL,
            description TEXT,
            status TEXT NOT NULL DEFAULT 'draft',
            balance_difference REAL NOT NULL DEFAULT 0,
            is_balanced INTEGER NOT NULL DEFAULT 0,
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME,
            FOREIGN KEY (center_id) REFERENCES accounting_centers(id)
        );"
    );

    $existingCols = [];
    foreach ($db->query("PRAGMA table_info(journal_reconciliation)")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $existingCols[$c['name']] = true;
    }

    $addReconCols = [
        'submitted_date' => 'DATE',
        'balance_difference' => 'REAL NOT NULL DEFAULT 0',
        'is_balanced' => 'INTEGER NOT NULL DEFAULT 0',
        'submitted_by' => 'INTEGER',
        'submitted_at' => 'DATETIME',
        'returned_by'  => 'INTEGER',
        'returned_at'  => 'DATETIME',
        'return_reason'=> 'TEXT',
        'closed_by'    => 'INTEGER',
        'closed_at'    => 'DATETIME',
        'deleted_at'   => 'DATETIME',
        'deleted_by'   => 'INTEGER',
    ];

    foreach ($addReconCols as $name => $definition) {
        if (!isset($existingCols[$name])) {
            $db->exec("ALTER TABLE journal_reconciliation ADD COLUMN {$name} {$definition}");
        }
    }

    // 2. ตาราง journal_reconciliation_received
    $db->exec(
        "CREATE TABLE IF NOT EXISTS journal_reconciliation_received (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            reconciliation_id INTEGER NOT NULL,
            line_no INTEGER,
            item_date DATE,
            store_name TEXT,
            amount REAL NOT NULL DEFAULT 0,
            cod_amount REAL NOT NULL DEFAULT 0,
            exchange_amount REAL NOT NULL DEFAULT 0,
            no_bring_2020 REAL NOT NULL DEFAULT 0,
            other_amount REAL NOT NULL DEFAULT 0,
            notes TEXT,
            FOREIGN KEY (reconciliation_id) REFERENCES journal_reconciliation(id) ON DELETE CASCADE
        );"
    );

    $existingRecCols = [];
    foreach ($db->query("PRAGMA table_info(journal_reconciliation_received)")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $existingRecCols[$c['name']] = true;
    }

    $addReceivedCols = [
        'slip_path' => 'TEXT',
        'total_received' => 'REAL NOT NULL DEFAULT 0',
        'account_category' => 'TEXT',
        'description' => 'TEXT',
        'cash_amount' => 'REAL NOT NULL DEFAULT 0',
        'promo_amount' => 'REAL NOT NULL DEFAULT 0',
        'transfer_2020' => 'REAL NOT NULL DEFAULT 0',
        'customer_id' => 'INTEGER',
        'customer_ledger_id' => 'INTEGER',
        'credit_amount' => 'REAL NOT NULL DEFAULT 0',
        'origin_collect' => 'REAL NOT NULL DEFAULT 0',
        'dest_collect' => 'REAL NOT NULL DEFAULT 0',
        'other_province_amount' => 'REAL NOT NULL DEFAULT 0',
        'bs9_province_amount' => 'REAL NOT NULL DEFAULT 0',
        'source_file' => 'TEXT',
        'imported_by' => 'INTEGER',
        'imported_at' => 'DATETIME',
        'deleted_at' => 'DATETIME',
        'deleted_by' => 'INTEGER',
        'account_id' => 'INTEGER',
        'tracking_no' => 'TEXT',
    ];

    foreach ($addReceivedCols as $name => $definition) {
        if (!isset($existingRecCols[$name])) {
            $db->exec("ALTER TABLE journal_reconciliation_received ADD COLUMN {$name} {$definition}");
        }
    }

    // 3. ตาราง journal_reconciliation_payments
    $db->exec(
        "CREATE TABLE IF NOT EXISTS journal_reconciliation_payments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            reconciliation_id INTEGER NOT NULL,
            line_no INTEGER,
            item_description TEXT,
            item_date DATE,
            withholding_tax REAL NOT NULL DEFAULT 0,
            amount REAL NOT NULL DEFAULT 0,
            notes TEXT,
            FOREIGN KEY (reconciliation_id) REFERENCES journal_reconciliation(id) ON DELETE CASCADE
        );"
    );

    $existingPayCols = [];
    foreach ($db->query("PRAGMA table_info(journal_reconciliation_payments)")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $existingPayCols[$c['name']] = true;
    }

    $addPaymentCols = [
        'proof_path' => 'TEXT',
        'total_paid' => 'REAL NOT NULL DEFAULT 0',
        'payee' => 'TEXT',
        'payment_type' => 'TEXT',
        'payment_channel' => "TEXT DEFAULT 'cash'",
        'account_id' => 'INTEGER',
        'customer_id' => 'INTEGER',
        'deleted_at' => 'DATETIME',
        'deleted_by' => 'INTEGER',
    ];

    foreach ($addPaymentCols as $name => $definition) {
        if (!isset($existingPayCols[$name])) {
            $db->exec("ALTER TABLE journal_reconciliation_payments ADD COLUMN {$name} {$definition}");
        }
    }

    // 4. ตาราง journal_reconciliation_items
    $db->exec(
        "CREATE TABLE IF NOT EXISTS journal_reconciliation_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            reconciliation_id INTEGER NOT NULL,
            line_no INTEGER,
            item_description TEXT NOT NULL,
            item_date DATE,
            amount REAL NOT NULL DEFAULT 0,
            account_id INTEGER,
            notes TEXT,
            FOREIGN KEY (reconciliation_id) REFERENCES journal_reconciliation(id) ON DELETE CASCADE,
            FOREIGN KEY (account_id) REFERENCES chart_of_accounts(id)
        );"
    );

    $existingItemCols = [];
    foreach ($db->query("PRAGMA table_info(journal_reconciliation_items)")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $existingItemCols[$c['name']] = true;
    }

    $addItemCols = [
        'debit' => 'REAL NOT NULL DEFAULT 0',
        'credit' => 'REAL NOT NULL DEFAULT 0',
        'center_id' => 'INTEGER',
        'accounting_team_id' => 'INTEGER',
        'account_category' => 'TEXT',
        'source_type' => 'TEXT',
        'source_id' => 'INTEGER',
        'posted_at' => 'DATETIME',
        'posted_by' => 'INTEGER',
    ];

    foreach ($addItemCols as $name => $definition) {
        if (!isset($existingItemCols[$name])) {
            $db->exec("ALTER TABLE journal_reconciliation_items ADD COLUMN {$name} {$definition}");
        }
    }

    // Indexes
    $db->exec("CREATE INDEX IF NOT EXISTS idx_journal_reconciliation_center_record_date ON journal_reconciliation(center_id, record_date);");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_journal_reconciliation_record_no ON journal_reconciliation(record_no);");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_journal_reconciliation_status ON journal_reconciliation(status);");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_jrr_reconciliation_id ON journal_reconciliation_received(reconciliation_id);");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_jrr_customer_id ON journal_reconciliation_received(customer_id);");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_jrp_reconciliation_id ON journal_reconciliation_payments(reconciliation_id);");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_jri_reconciliation_id ON journal_reconciliation_items(reconciliation_id);");

    echo "✓ journal_reconciliation tables, columns, and indexes ensured successfully.\n";
} catch (Exception $e) {
    echo "ข้อผิดพลาด: " . $e->getMessage() . "\n";
    exit(1);
}
