<?php
// Migration: Recreate sales_orders table with new 50-column layout for parcel list import.
$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die('ไม่พบไฟล์ฐานข้อมูล: ' . $db_path);
}

try {
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "กำลังลบตาราง sales_orders เดิม (ถ้ามี)...\n";
    $db->exec("DROP TABLE IF EXISTS sales_orders");

    echo "กำลังสร้างตาราง sales_orders ใหม่ด้วยโครงสร้าง 50 คอลัมน์...\n";
    
    $sql = "CREATE TABLE sales_orders (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tracking_no TEXT UNIQUE,
        shipper_provider TEXT,
        order_no TEXT,
        service_type TEXT,
        order_date DATE,
        cutoff_date DATE,
        branch_group TEXT,
        current_storage TEXT,
        payment_type TEXT,
        ref_no TEXT,
        sales TEXT,
        branch_name TEXT,
        sender_name TEXT,
        payment_term TEXT,
        payment_method TEXT,
        bs_bank_account TEXT,
        bs_bank TEXT,
        parcel_details TEXT,
        weight REAL,
        width REAL,
        length REAL,
        height REAL,
        quantity INTEGER,
        unit_price REAL,
        unit_name TEXT,
        cod_amount REAL,
        cod_actual REAL,
        commission_rate REAL,
        order_total REAL,
        voucher_total REAL,
        dest_collect_amount REAL,
        net_profit REAL,
        discount REAL,
        current_loc TEXT,
        receiver_name TEXT,
        sender_phone TEXT,
        receiver_phone TEXT,
        receiver_address_abbr TEXT,
        receiver_address TEXT,
        locked_by_voucher TEXT,
        delivered_date TEXT,
        latest_voucher TEXT,
        latest_driver TEXT,
        latest_driver_phone TEXT,
        network_notes TEXT,
        province TEXT,
        region TEXT,
        created_by TEXT,
        created_date TEXT,
        
        -- System tracking columns (for CRM / Scorecard compatibility)
        customer_id INTEGER,
        team_id INTEGER,
        caretaker TEXT,
        shipping_cost REAL,
        created_by_user_id INTEGER,
        system_created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(customer_id) REFERENCES customers(id) ON DELETE SET NULL,
        FOREIGN KEY(team_id) REFERENCES prospect_teams(id) ON DELETE SET NULL
    )";
    
    $db->exec($sql);
    
    echo "กำลังสร้างดัชนี (Indexes) บนตาราง sales_orders...\n";
    $db->exec("CREATE INDEX IF NOT EXISTS idx_sales_orders_tracking ON sales_orders(tracking_no)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_sales_orders_order_date ON sales_orders(order_date)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_sales_orders_customer_id ON sales_orders(customer_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_sales_orders_team_id ON sales_orders(team_id)");
    $db->exec("CREATE INDEX IF NOT EXISTS idx_sales_orders_caretaker ON sales_orders(caretaker)");

    echo "สำเร็จ: สร้างตาราง sales_orders โครงสร้างใหม่เรียบร้อยแล้ว\n";

} catch (Exception $e) {
    echo "ข้อผิดพลาดในการทำ Migration: " . $e->getMessage() . "\n";
    exit(1);
}
