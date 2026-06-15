-- ตารางทีม (ถ้ายังไม่มี)
CREATE TABLE IF NOT EXISTS teams (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL
);

-- ตารางลูกค้าเป้าหมาย
CREATE TABLE IF NOT EXISTS prospect_customers (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    contact_date DATE NOT NULL,
    customer_type TEXT NOT NULL,
    company_name TEXT NOT NULL,
    province TEXT NOT NULL,
    team_id INTEGER,
    contact_person TEXT,
    details TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (team_id) REFERENCES teams(id)
);

-- ตารางติดตามลูกค้า
CREATE TABLE IF NOT EXISTS prospect_followups (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_id INTEGER NOT NULL,
    followup_status TEXT NOT NULL,
    followup_datetime DATETIME NOT NULL,
    note TEXT,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (customer_id) REFERENCES prospect_customers(id)
); 