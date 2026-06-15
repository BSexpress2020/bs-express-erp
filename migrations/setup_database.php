<?php
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

// --- CONFIGURATION ---
$db_path = __DIR__ . '/../database/app_database.sqlite';
$db_dir = dirname($db_path);

// --- HELPER FUNCTIONS ---

function createUsersTable(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL UNIQUE,
        email TEXT NOT NULL UNIQUE,
        password TEXT NOT NULL,
        full_name TEXT,
        role TEXT DEFAULT 'user' CHECK(role IN ('user', 'admin', 'driver')),
        is_approved INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME,
        last_login DATETIME
    );");
    $pdo->exec("
    CREATE TRIGGER update_users_updated_at
    AFTER UPDATE ON users FOR EACH ROW
    BEGIN
        UPDATE users SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
    END;");
    echo '<div class="success">สร้างตาราง `users` และ Trigger สำเร็จ</div>';
}

function createCustomersTable(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        entry_date DATE,
        customer_group TEXT,
        branch_code TEXT UNIQUE,
        branch_name TEXT NOT NULL,
        contact_name TEXT,
        phone TEXT,
        caretaker TEXT,
        referrer_channel TEXT,
        details TEXT,
        franchise_package TEXT,
        payment_slip TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME,
        created_by_user_id INTEGER,
        FOREIGN KEY(created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    );");
    $pdo->exec("
    CREATE TRIGGER update_customers_updated_at
    AFTER UPDATE ON customers FOR EACH ROW
    BEGIN
        UPDATE customers SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
    END;");
    echo '<div class="success">สร้างตาราง `customers` และ Trigger สำเร็จ</div>';
}

function createLocationsTable(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE customer_locations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        customer_id INTEGER NOT NULL,
        location_name TEXT,
        location_contact_name TEXT,
        location_phone TEXT,
        address TEXT NOT NULL,
        location_link TEXT,
        coordinates TEXT,
        is_primary INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME,
        FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE CASCADE
    );");
    $pdo->exec("
    CREATE TRIGGER update_customer_locations_updated_at
    AFTER UPDATE ON customer_locations FOR EACH ROW
    BEGIN
        UPDATE customer_locations SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
    END;");
    echo '<div class="success">สร้างตาราง `customer_locations` และ Trigger สำเร็จ</div>';
}

function createDeliveryStaffTable(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE delivery_staff (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        full_name TEXT NOT NULL,
        nickname TEXT,
        staff_type TEXT,
        phone TEXT,
        license_plate TEXT,
        photo TEXT,
        user_id INTEGER UNIQUE,
        linked_status TEXT DEFAULT 'unlinked' CHECK(linked_status IN ('linked','unlinked','pending')),
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME,
        created_by_user_id INTEGER,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY(created_by_user_id) REFERENCES users(id) ON DELETE SET NULL
    );");
    $pdo->exec("
    CREATE TRIGGER update_delivery_staff_updated_at
    AFTER UPDATE ON delivery_staff FOR EACH ROW
    BEGIN
        UPDATE delivery_staff SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
    END;");
    echo '<div class="success">สร้างตาราง `delivery_staff` และ Trigger สำเร็จ</div>';
}

function createPickupJobsTable(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE pickup_jobs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        job_date DATE NOT NULL,
        control_number TEXT UNIQUE,
        customer_id INTEGER,
        pickup_location_id INTEGER,
        customer_group TEXT,
        branch_code TEXT,
        branch_name TEXT NOT NULL,
        contact_name TEXT,
        phone TEXT,
        address TEXT,
        location_link TEXT,
        coordinates TEXT,
        delivery_staff_id INTEGER,
        driver_name TEXT,
        driver_nickname TEXT,
        pickup_status TEXT DEFAULT 'รอเช็ครถเข้ารับ' CHECK(pickup_status IN ('รอเช็ครถเข้ารับ', 'รถเข้ารับแล้ว', 'ลูกค้าเลื่อนรับ', 'ตัดรอบ', 'รถไม่เข้ารับ', 'ยกเลิก', 'มาส่งเอง')),
        payment_status TEXT DEFAULT 'Unchecked' CHECK(payment_status IN ('Unchecked', 'Checked', 'Issue')),
        printed_status TEXT DEFAULT 'รอสร้างใควบคุม' CHECK(printed_status IN ('รอสร้างใควบคุม', 'สร้างใควบคุมแล้ว', 'มีรายการเพิ่ม', 'พิมพ์แล้ว')),
        control_sheet_status TEXT DEFAULT 'N/A' CHECK(control_sheet_status IN ('N/A', 'Pending trip', 'Start trip', 'End trip')),
        added_orders_count INTEGER DEFAULT 0,
        call_request_status TEXT DEFAULT 'No',
        calling_staff_id INTEGER,
        calling_staff_name TEXT,
        notes TEXT,
        sequence_point INTEGER,
        total_shipping_cost REAL,
        amount INTEGER DEFAULT NULL,
        total REAL DEFAULT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME,
        created_by_user_id INTEGER,
        FOREIGN KEY(pickup_location_id) REFERENCES customer_locations(id) ON DELETE SET NULL,
        FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE SET NULL,
        FOREIGN KEY(delivery_staff_id) REFERENCES delivery_staff(id) ON DELETE SET NULL,
        FOREIGN KEY(created_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY(calling_staff_id) REFERENCES users(id) ON DELETE SET NULL
    );");
    
    $pdo->exec("CREATE INDEX idx_pickup_jobs_job_date ON pickup_jobs(job_date);");
    $pdo->exec("CREATE INDEX idx_pickup_jobs_customer_id ON pickup_jobs(customer_id);");
    $pdo->exec("CREATE INDEX idx_pickup_jobs_delivery_staff_id ON pickup_jobs(delivery_staff_id);");

    $pdo->exec("
    CREATE TRIGGER update_pickup_jobs_updated_at
    AFTER UPDATE ON pickup_jobs FOR EACH ROW
    BEGIN
        UPDATE pickup_jobs SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
    END;");
    echo '<div class="success">สร้างตาราง `pickup_jobs`, Indexes, และ Trigger สำเร็จ</div>';
}

function createPickupLogsTable(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE pickup_logs (
        log_id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
        job_id INTEGER,
        printed_at TEXT NOT NULL,
        job_date TEXT,
        address TEXT,
        contact_name TEXT,
        phone TEXT,
        product_type TEXT,
        quantity TEXT,
        shipping_cost REAL,
        notes TEXT,
        calling_staff_name TEXT,
        driver_name TEXT,
        driver_contact_phone TEXT,
        FOREIGN KEY(job_id) REFERENCES pickup_jobs(id) ON DELETE SET NULL
    );");
    
    $pdo->exec("CREATE INDEX idx_pickup_logs_job_id ON pickup_logs(job_id);");
    
    echo '<div class="success">สร้างตาราง `pickup_logs` สำหรับเก็บประวัติการพิมพ์สำเร็จ</div>';
}

function createUtilityTables(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS notifications (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        message TEXT NOT NULL,
        link TEXT,
        type TEXT DEFAULT 'info',
        is_read INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
    );");
     echo '<div class="success">สร้างตาราง `notifications` สำเร็จ</div>';

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS activity_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        action TEXT NOT NULL,
        details TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
    );");
    echo '<div class="success">สร้างตาราง `activity_log` สำเร็จ</div>';

    $pdo->exec("
    CREATE TABLE IF NOT EXISTS order_issues (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        reported_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME,
        order_date DATE,
        order_number TEXT NOT NULL,
        recipient_name TEXT,
        recipient_address TEXT,
        branch_name TEXT,
        status TEXT NOT NULL DEFAULT 'problem_found' CHECK(status IN ('problem_found', 'in_progress', 'cannot_contact', 'resolved', 'control_sheet_added', 'shipping_cancelled')),
        assignee_id INTEGER,
        reporter_id INTEGER,
        warehouse_issue_desc TEXT,
        warehouse_issue_cause TEXT,
        shipping_issue_desc TEXT,
        shipping_issue_cause TEXT,
        bill_amount REAL,
        additional_revenue REAL,
        delivery_round TEXT,
        FOREIGN KEY(assignee_id) REFERENCES users(id) ON DELETE SET NULL,
        FOREIGN KEY(reporter_id) REFERENCES users(id) ON DELETE SET NULL
    );");
    $pdo->exec("
    CREATE TRIGGER IF NOT EXISTS update_order_issues_updated_at
    AFTER UPDATE ON order_issues FOR EACH ROW
    BEGIN
        UPDATE order_issues SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
    END;");
    echo '<div class="success">สร้างตาราง `order_issues` (โครงสร้างใหม่) และ Trigger สำเร็จ</div>';
}

function createOrderIssueFollowupsTable(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS order_issue_followups (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        issue_id INTEGER NOT NULL,
        user_id INTEGER,
        followup_note TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(issue_id) REFERENCES order_issues(id) ON DELETE CASCADE,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL
    );");
    echo '<div class="success">สร้างตาราง `order_issue_followups` สำหรับติดตามปัญหาสำเร็จ</div>';
}



function createPaymentVoucherTables(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payment_vouchers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            pv_code TEXT NOT NULL UNIQUE,
            date TEXT NOT NULL,
            payee_name TEXT NOT NULL,
            payee_idcard TEXT,
            payee_address TEXT,
            remark TEXT,
            total REAL NOT NULL,
            total_text TEXT,
            status TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME
        );
    ");
    $pdo->exec("
        CREATE TRIGGER update_payment_vouchers_updated_at
        AFTER UPDATE ON payment_vouchers FOR EACH ROW
        BEGIN
            UPDATE payment_vouchers SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
        END;");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payment_voucher_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            voucher_id INTEGER NOT NULL,
            qty INTEGER NOT NULL,
            description TEXT NOT NULL,
            unit_price REAL NOT NULL,
            total REAL NOT NULL,
            FOREIGN KEY (voucher_id) REFERENCES payment_vouchers(id) ON DELETE CASCADE
        );
    ");
    echo '<div class="success">สร้างตาราง `payment_vouchers`, `payment_voucher_items` และ Trigger สำเร็จ</div>';
}

function createChartOfAccountsTable(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS chart_of_accounts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_code TEXT NOT NULL UNIQUE,
            account_name TEXT NOT NULL,
            category TEXT,
            type TEXT,
            account_group TEXT,
            description TEXT,
            status TEXT NOT NULL DEFAULT 'active',
            parent_account_id INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME,
            FOREIGN KEY (parent_account_id) REFERENCES chart_of_accounts(id) ON DELETE SET NULL
        );
    ");
    $pdo->exec("
        CREATE TRIGGER update_chart_of_accounts_updated_at
        AFTER UPDATE ON chart_of_accounts FOR EACH ROW
        BEGIN
            UPDATE chart_of_accounts SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
        END;");
    echo '<div class="success">สร้างตาราง `chart_of_accounts` และ Trigger สำเร็จ</div>';
}

function createCustomerAccountingProfilesTable(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS customer_accounting_profiles (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL UNIQUE,
            rc_code TEXT,
            accounting_center_id INTEGER,
            default_account_id INTEGER,
            channel TEXT,
            withholding_rate REAL DEFAULT 0,
            tax_id TEXT,
            bank_name TEXT,
            bank_account_name TEXT,
            bank_account_no TEXT,
            opening_balance REAL NOT NULL DEFAULT 0,
            deduction_rate REAL NOT NULL DEFAULT 25,
            notes TEXT,
            status TEXT NOT NULL DEFAULT 'active',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
            FOREIGN KEY (accounting_center_id) REFERENCES accounting_centers(id) ON DELETE SET NULL,
            FOREIGN KEY (default_account_id) REFERENCES chart_of_accounts(id) ON DELETE SET NULL
        );
    ");
    $profileColumns = array_column($pdo->query('PRAGMA table_info(customer_accounting_profiles)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    foreach ([
        'opening_balance' => 'REAL NOT NULL DEFAULT 0',
        'deduction_rate' => 'REAL NOT NULL DEFAULT 25',
    ] as $column => $definition) {
        if (!in_array($column, $profileColumns, true)) {
            $pdo->exec("ALTER TABLE customer_accounting_profiles ADD COLUMN {$column} {$definition}");
        }
    }
    $pdo->exec("
        CREATE TRIGGER IF NOT EXISTS update_customer_accounting_profiles_updated_at
        AFTER UPDATE ON customer_accounting_profiles FOR EACH ROW
        BEGIN
            UPDATE customer_accounting_profiles SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
        END;");
    echo '<div class="success">สร้างตาราง `customer_accounting_profiles` และ Trigger สำเร็จ</div>';
}

function createCustomerAccountingLedgerTable(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS customer_accounting_ledger (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL,
            entry_date DATE NOT NULL,
            credit_topup REAL NOT NULL DEFAULT 0,
            promo_credit REAL NOT NULL DEFAULT 0,
            shipping_amount REAL NOT NULL DEFAULT 0,
            deduction_rate REAL NOT NULL DEFAULT 25,
            deduction_amount REAL NOT NULL DEFAULT 0,
            net_after_deduction REAL NOT NULL DEFAULT 0,
            payable_to_bs REAL NOT NULL DEFAULT 0,
            balance REAL NOT NULL DEFAULT 0,
            source TEXT NOT NULL DEFAULT 'manual',
            source_ref TEXT,
            notes TEXT,
            created_by INTEGER,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME,
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
        );
    ");
    $ledgerColumns = array_column($pdo->query('PRAGMA table_info(customer_accounting_ledger)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('source_ref', $ledgerColumns, true)) {
        $pdo->exec('ALTER TABLE customer_accounting_ledger ADD COLUMN source_ref TEXT');
    }
    $pdo->exec("
        CREATE TRIGGER IF NOT EXISTS update_customer_accounting_ledger_updated_at
        AFTER UPDATE ON customer_accounting_ledger FOR EACH ROW
        BEGIN
            UPDATE customer_accounting_ledger SET updated_at = CURRENT_TIMESTAMP WHERE id = OLD.id;
        END;");
    echo '<div class="success">สร้างตาราง `customer_accounting_ledger` สำเร็จ</div>';
}

function createJournalReconciliationTables(PDO $pdo) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS journal_reconciliation (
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
            submitted_by INTEGER,
            submitted_at DATETIME,
            returned_by INTEGER,
            returned_at DATETIME,
            return_reason TEXT,
            closed_by INTEGER,
            closed_at DATETIME,
            deleted_at DATETIME,
            deleted_by INTEGER,
            FOREIGN KEY (center_id) REFERENCES accounting_centers(id)
        );
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS journal_reconciliation_received (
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
            slip_path TEXT,
            total_received REAL NOT NULL DEFAULT 0,
            account_category TEXT,
            description TEXT,
            cash_amount REAL NOT NULL DEFAULT 0,
            promo_amount REAL NOT NULL DEFAULT 0,
            transfer_2020 REAL NOT NULL DEFAULT 0,
            customer_id INTEGER,
            customer_ledger_id INTEGER,
            credit_amount REAL NOT NULL DEFAULT 0,
            origin_collect REAL NOT NULL DEFAULT 0,
            dest_collect REAL NOT NULL DEFAULT 0,
            other_province_amount REAL NOT NULL DEFAULT 0,
            bs9_province_amount REAL NOT NULL DEFAULT 0,
            source_file TEXT,
            imported_by INTEGER,
            imported_at DATETIME,
            deleted_at DATETIME,
            deleted_by INTEGER,
            account_id INTEGER,
            tracking_no TEXT,
            FOREIGN KEY (reconciliation_id) REFERENCES journal_reconciliation(id) ON DELETE CASCADE
        );
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS journal_reconciliation_payments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            reconciliation_id INTEGER NOT NULL,
            line_no INTEGER,
            item_description TEXT,
            item_date DATE,
            withholding_tax REAL NOT NULL DEFAULT 0,
            amount REAL NOT NULL DEFAULT 0,
            notes TEXT,
            proof_path TEXT,
            total_paid REAL NOT NULL DEFAULT 0,
            payee TEXT,
            payment_type TEXT,
            payment_channel TEXT DEFAULT 'cash',
            account_id INTEGER,
            customer_id INTEGER,
            deleted_at DATETIME,
            deleted_by INTEGER,
            FOREIGN KEY (reconciliation_id) REFERENCES journal_reconciliation(id) ON DELETE CASCADE
        );
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS journal_reconciliation_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            reconciliation_id INTEGER NOT NULL,
            line_no INTEGER,
            item_description TEXT NOT NULL,
            item_date DATE,
            amount REAL NOT NULL DEFAULT 0,
            account_id INTEGER,
            notes TEXT,
            debit REAL NOT NULL DEFAULT 0,
            credit REAL NOT NULL DEFAULT 0,
            center_id INTEGER,
            accounting_team_id INTEGER,
            account_category TEXT,
            source_type TEXT,
            source_id INTEGER,
            posted_at DATETIME,
            posted_by INTEGER,
            FOREIGN KEY (reconciliation_id) REFERENCES journal_reconciliation(id) ON DELETE CASCADE
        );
    ");

    // Indexes
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_journal_reconciliation_center_record_date ON journal_reconciliation(center_id, record_date);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_journal_reconciliation_record_no ON journal_reconciliation(record_no);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_journal_reconciliation_status ON journal_reconciliation(status);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_jrr_reconciliation_id ON journal_reconciliation_received(reconciliation_id);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_jrr_customer_id ON journal_reconciliation_received(customer_id);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_jrp_reconciliation_id ON journal_reconciliation_payments(reconciliation_id);");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_jri_reconciliation_id ON journal_reconciliation_items(reconciliation_id);");

    echo '<div class="success">สร้างตาราง `journal_reconciliation` และตารางย่อยสำเร็จ</div>';
}

function seedAdminUser(PDO $pdo) {
    $admin_username = 'admin';
    $admin_email = 'admin@example.com';
    $admin_password = 'password123';
    $hashed_password = password_hash($admin_password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare(
        "INSERT INTO users (username, email, password, full_name, role, is_approved)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([$admin_username, $admin_email, $hashed_password, 'ผู้ดูแลระบบ', 'admin', 1]);

    echo '<div class="info">สร้างผู้ใช้ `admin` เริ่มต้นสำเร็จ (สถานะ: อนุมัติแล้ว)<br>' .
         '<strong>Username:</strong> admin<br>' .
         '<strong>Password:</strong> password123</div>';
}

// ==================================================================
// == ส่วนของ Prospect CRM ที่แก้ไขแล้ว ==
// ==================================================================

function createTeamsTable(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS teams (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        description TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    );
    ");
    echo '<div class="success">สร้างตาราง `teams` สำเร็จ</div>';
}

function createProspectCustomersTable(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS prospect_customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        contact_name TEXT,
        phone TEXT,
        address TEXT,
        status TEXT DEFAULT 'new',
        team_id INTEGER, -- << เพิ่มคอลัมน์นี้
        created_by INTEGER,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME,
        FOREIGN KEY(team_id) REFERENCES teams(id) ON DELETE SET NULL, -- << เพิ่ม Foreign Key
        FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
    );
    ");
    echo '<div class="success">สร้างตาราง `prospect_customers` (แก้ไขแล้ว) สำเร็จ</div>';
}

function createProspectFollowupsTable(PDO $pdo) {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS prospect_followups (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        prospect_id INTEGER NOT NULL,
        followup_date DATETIME NOT NULL,
        followup_status TEXT, -- << เพิ่มคอลัมน์นี้
        note TEXT,
        staff_id INTEGER,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(prospect_id) REFERENCES prospect_customers(id) ON DELETE CASCADE,
        FOREIGN KEY(staff_id) REFERENCES users(id) ON DELETE SET NULL
    );
    ");
    echo '<div class="success">สร้างตาราง `prospect_followups` (แก้ไขแล้ว) สำเร็จ</div>';
}


// --- SCRIPT EXECUTION ---

$action = $_GET['action'] ?? null;
$db_exists = file_exists($db_path);

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ตั้งค่าฐานข้อมูลระบบ</title>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Sarabun', sans-serif; line-height: 1.6; color: #333; background: #f4f7f6; margin: 0; padding: 20px; }
        .container { max-width: 800px; margin: 20px auto; background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        h1 { color: #2c3e50; border-bottom: 2px solid #ecf0f1; padding-bottom: 10px; }
        .message { padding: 15px; margin-bottom: 15px; border-radius: 5px; border-left-width: 5px; border-left-style: solid; }
        .success { border-color: #2ecc71; background-color: #e8f8f0; color: #1a653a; }
        .error { border-color: #e74c3c; background-color: #fdedec; color: #a12c21; }
        .info { border-color: #3498db; background-color: #eaf5fb; color: #20628a; }
        .warning { border-color: #f39c12; background-color: #fef8e7; color: #9c650e; }
        .button { display: inline-block; padding: 10px 20px; background-color: #e74c3c; color: white; text-decoration: none; border-radius: 5px; font-weight: 500; }
        code { background: #ecf0f1; padding: 2px 6px; border-radius: 3px; font-family: monospace; }
    </style>
</head>
<body>
    <div class="container">
        <h1><i class="fas fa-database"></i> ตั้งค่าฐานข้อมูล</h1>

        <?php
        if ($db_exists && $action !== 'recreate') {
            echo '<div class="info message">ไฟล์ฐานข้อมูล <code>' . basename($db_path) . '</code> มีอยู่แล้ว</div>';
            echo '<p>หากต้องการลบข้อมูลเก่าและสร้างฐานข้อมูลใหม่ทั้งหมด โปรดคลิกปุ่มด้านล่าง (ข้อมูลทั้งหมดจะหายไปอย่างถาวร)</p>';
            echo '<a href="?action=recreate" class="button">ลบและสร้างฐานข้อมูลใหม่</a>';
            echo '</div></body></html>';
            exit;
        }

        try {
            if ($db_exists && $action === 'recreate') {
                if (unlink($db_path)) {
                    echo '<div class="success message">ลบไฟล์ฐานข้อมูลเก่าสำเร็จ</div>';
                } else {
                    throw new Exception('ไม่สามารถลบไฟล์ฐานข้อมูลเก่าได้ โปรดตรวจสอบ permission');
                }
            }
            
            if (!is_dir($db_dir)) {
                mkdir($db_dir, 0755, true);
            }

            $pdo = new PDO('sqlite:' . $db_path);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            echo '<div class="success message">เชื่อมต่อและสร้างไฟล์ฐานข้อมูลสำเร็จ</div><hr>';

            // Execute creation functions
            createUsersTable($pdo);
            createCustomersTable($pdo);
            createLocationsTable($pdo);
            createDeliveryStaffTable($pdo);
            createPickupJobsTable($pdo);
            createPickupLogsTable($pdo);
            createUtilityTables($pdo);
            createOrderIssueFollowupsTable($pdo);
            createPaymentVoucherTables($pdo);
            createChartOfAccountsTable($pdo);
            createCustomerAccountingProfilesTable($pdo);
            createCustomerAccountingLedgerTable($pdo);
            createJournalReconciliationTables($pdo);
            
            // --- CRM Tables ---
            createTeamsTable($pdo);
            createProspectCustomersTable($pdo);
            createProspectFollowupsTable($pdo);
            
            echo "<hr>";
            
            seedAdminUser($pdo);
            
            echo '<hr>';
            echo '<div class="message warning"><strong>การตั้งค่าเสร็จสมบูรณ์!</strong><br>เพื่อความปลอดภัย กรุณาลบไฟล์ <code>setup_database.php</code> นี้ออกจากเซิร์ฟเวอร์ทันที</div>';

        } catch (Exception $e) {
            echo '<div class="error message"><strong>เกิดข้อผิดพลาดร้ายแรง:</strong><br>' . htmlspecialchars($e->getMessage()) . '</div>';
        }
        ?>
    </div>
</body>
</html>
