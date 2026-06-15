# 🚀 Deploy Checklist — งานวันที่ 4 มิ.ย. 2569

> สรุปการ deploy ขึ้น NAS (Synology) สำหรับงานที่ทำวันที่ 4 มิ.ย.
> ทำตามลำดับ **บนลงล่าง** — ข้อ ⚠️ คือจุดที่พลาดแล้วระบบพัง

---

## 0) ก่อนเริ่ม — สำรองให้ครบ (ทำทุกครั้ง)
- [ ] สำรองไฟล์ DB ตัวจริงบน NAS (`app_database.sqlite`) เก็บไว้ก่อน 1 ชุด
- [ ] สำรองโฟลเดอร์เว็บเดิมทั้งหมด (zip) เผื่อ rollback
- [ ] จดเวลา deploy ไว้ (เผื่อย้อนกลับ)

---

## 1) ไฟล์ที่แก้วันนี้ — อัปโหลดทับของเดิม
```
includes/config.php
includes/config.local.php.example
includes/functions.php
includes/api_guard.php
includes/_navbar.php
pages/accounting/daily_cashflow.php
migrations/run_migrations.php
migrations/migrate_add_advance_float_account.php
migrations/migrate_add_balance_sheet_accounts.php
migrations/migrate_add_wage_new_employee_account.php
migrations/migrate_add_insurance_fields.php
migrations/migrate_add_insurance_purchase_fields.php
migrations/migrate_add_payment_method.php
migrations/migrate_add_shipping_cost.php
migrations/migrate_create_insurance_purchases.php
migrations/optimize_database_indices.php
```
> ⚠️ **อย่าทับ** `includes/config.local.php` ตัวจริงบน NAS (ไฟล์นี้ไม่อยู่ใน git — มี API key + path DB เฉพาะเครื่อง)

---

## 2) ⚠️ ย้าย DB ออก web root (Synology / nginx)
เหตุผล: `.htaccess` กันการโหลด DB ผ่านเว็บ **ไม่ได้** บน nginx ของ Synology — ต้องเอาไฟล์ออกนอกโฟลเดอร์ที่เว็บเสิร์ฟจริง

สมมติเว็บอยู่ที่ `/volume1/web/bs-admin` →

- [ ] สร้างโฟลเดอร์นอก web root เช่น `/volume1/bs-admin-data/`
- [ ] **ย้าย** (ไม่ใช่ copy) ไฟล์เหล่านี้ออกไปไว้ที่นั่น:
  - `app_database.sqlite`  ← ตัวจริง
- [ ] ตั้งสิทธิ์ให้ web user (เช่น `http`) เขียนโฟลเดอร์ + ไฟล์ได้
- [ ] แก้ `includes/config.local.php` บน NAS ให้ชี้ path ใหม่ (สำหรับ "ฝั่งเว็บ"):
  ```php
  define('DB_PATH', '/volume1/bs-admin-data/app_database.sqlite');
  ```
  > โค้ดรองรับแล้ว: `config.php` จะอ่าน `DB_PATH` จาก config.local.php → env var → default ในโปรเจกต์ ตามลำดับ

- [ ] **ลบไฟล์ DB/สำเนาที่ยังค้างใน web root** (เสี่ยงโดนโหลด):
  - `database/app_database.sqlite` (ตัวเก่า หลังย้ายแล้ว)
  - `database/app_database.sqbpro` (ไฟล์ DB Browser ~4MB)
  - `database/database.db` (ไฟล์ว่าง)
  - `app_database-สำเนา.sqlite` (อยู่ที่ **root** — โดน .htaccess บน Apache แต่ nginx ไม่กัน)
  - `_tmp_find.php` (ไฟล์ทดสอบที่ค้าง)

---

## 3) ⚠️ รัน Migration (สำคัญ — ต้องชี้ DB ตัวใหม่ด้วย)
CLI ไม่อ่าน `config.local.php` → ต้องส่ง path ผ่าน **env var** `DB_PATH`

ผ่าน SSH บน NAS:
```bash
cd /volume1/web/bs-admin
DB_PATH=/volume1/bs-admin-data/app_database.sqlite php migrations/run_migrations.php
```
- [ ] ดูผลให้ขึ้น `✓ ... completed` หรือ `already up to date` ทุกตัว ไม่มี ❌
- [ ] migration ที่ควรรันรอบนี้ (จากงานก่อน): `balance_sheet_accounts`, `advance_float_account` (1070), `wage_new_employee` (5105)

> หมายเหตุ: ถ้าไม่ตั้ง `DB_PATH` ตอนรัน migration มันจะไปแก้ DB เปล่าในโปรเจกต์แทน DB จริง — **ต้องใส่ทุกครั้ง**

---

## 4) ทดสอบหลัง deploy (อย่าข้าม — โค้ดยังไม่เคยรันจริง)

### 4.1 ⚠️ CSRF (เสี่ยงสุด — บังคับทั้ง 72 endpoint แล้ว)
- [ ] เข้าหน้า **รับ-จ่ายรายวัน** → กด "บันทึก" รายการใหม่ → ต้องบันทึกได้ ไม่ขึ้น error "CSRF token ไม่ถูกต้อง"
- [ ] หน้า **ผังบัญชี** → เพิ่ม/แก้บัญชี → บันทึกได้
- [ ] หน้า **นำเข้าจาก Quickwin** → อัปโหลดไฟล์ทดสอบ → นำเข้าได้
- [ ] ลองกด "ลบ" สักรายการ → ทำงานได้
> ถ้าเจอ error CSRF: แปลว่าหน้านั้นไม่ได้โหลด `_navbar.php` (interceptor ไม่ติดตั้ง) — แจ้งผมพร้อมชื่อหน้า

### 4.2 ตารางยุบ/กางคอลัมน์ (หน้ารับ-จ่าย)
- [ ] ค่าเริ่มต้นต้องเหลือ **9 คอลัมน์ พอดีจอ ไม่ต้องเลื่อนแนวนอน**
- [ ] กดปุ่ม **"แสดงคอลัมน์ละเอียด"** (มุมขวาบน) → กางครบ 15 คอลัมน์ หัวตารางตรงกับข้อมูล
- [ ] กด "ย่อคอลัมน์" → กลับมา 9 คอลัมน์ / รีเฟรชหน้าแล้วยังจำค่าที่เลือกไว้

---

## 5) Rollback (ถ้าพัง)
- [ ] เอาโฟลเดอร์เว็บเดิม (zip ข้อ 0) กลับมาทับ
- [ ] เอา DB สำรองกลับ
- [ ] migration เป็น idempotent (รันซ้ำปลอดภัย) — ไม่ต้อง rollback DB ยกเว้นข้อมูลเสีย

---

## 6) งานค้าง / Follow-up (ยังไม่ทำวันนี้ — ไม่กระทบ deploy นี้)
- [ ] **23 endpoint ที่ไม่มี api_guard** (เช่น `api/update_job_status.php`) — ยังไม่ login-protected + ไม่มี CSRF เป็นงานแยก ต้องเทสต์
- [ ] **auto-detect คอลัมน์ Import อื่น** (J/N/P/AA/AD/AU/M) — ตอนนี้ detect แค่ Tracking
- [ ] **เลิก ALTER ตอนโหลดหน้า** (6 ไฟล์บัญชี) → ทำเป็น migration = **งานสัปดาห์ 5 (29 มิ.ย.)**
- [ ] one-off scripts ที่ยัง hardcode path DB: `setup_database*.php`, `import_sqlite_to_mysql.php` (ไม่ใช้ตอน deploy ปกติ)

---

*สร้างโดย Claude — 4 มิ.ย. 2569*
