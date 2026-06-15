-- สร้างตาราง order_issues สำหรับแจ้งปัญหาออเดอร์
CREATE TABLE IF NOT EXISTS order_issues (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_code TEXT NOT NULL,
    issue_detail TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending', -- pending, inprogress, resolved
    created_by INTEGER,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
);
