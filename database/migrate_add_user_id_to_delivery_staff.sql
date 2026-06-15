-- เพิ่มคอลัมน์ user_id ให้กับตาราง delivery_staff (SQLite)
ALTER TABLE delivery_staff ADD COLUMN user_id INTEGER REFERENCES users(id);
-- หมายเหตุ: SQLite จะเพิ่มคอลัมน์ user_id เฉยๆ (nullable)
-- หากต้องการ constraint foreign key จริง ต้องสร้างตารางใหม่และย้ายข้อมูล (ขั้นสูง)
