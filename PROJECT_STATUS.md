# PROJECT STATUS — bs-admin
สร้าง: 2026-05-25 | ตรวจโดย Claude Code

## โครงสร้างระบบ
- **Working directory:** `\\DESKTOP-0BE5LED\bs-admin`  
- **ฐานข้อมูล:** `database/app_database.sqlite` (285 MB, SQLite)
- **PHP pages:** `pages/` และ `pages/accounting/`
- **API:** `api/` (98 ไฟล์)
- **Config:** `includes/config.php`

---

## สถานะแผนปรับโครงสร้าง (10 ลำดับ)

### ✅ ลำดับ 1 — สำรองและกำหนดตัวจริง (เสร็จบางส่วน)
**ทำแล้ว:**
- ตัวจริงชัดเจนคือ `\\DESKTOP-0BE5LED\bs-admin` เพียงชุดเดียว
- ไม่มี bs-admin-current คู่ขนานอีก

**ยังค้าง:**
- backup ซ้อนกัน 3 ชุดในโฟลเดอร์ `database/` รวม ~560 MB (Copy.sqlite, Copy 2.sqlite, backup.sqlite)
- ยังไม่มีโฟลเดอร์ `backup/` แยกออกจาก working files

---

### ✅ ลำดับ 2 — แก้ภาษาไทยเพี้ยน / Encoding (เสร็จแล้ว)
**ทำแล้ว:**
- ไฟล์ทั้งหมดใน `pages/`, `pages/accounting/`, `api/` เป็น valid UTF-8
- ตรวจยืนยัน: `_print_template.php`, `functions.php`, `index.php`, `add_comment.php` ไม่มีการเข้ารหัสผิด

**หมายเหตุ:** ถ้าเปิดไฟล์ใน PowerShell Get-Content แล้วเห็นตัวอักษรเพี้ยน (`à¸...`) เป็น display issue ของ PS 5.1 อ่านไฟล์เป็น Windows-1252 ไม่ใช่ปัญหาของไฟล์จริง

---

### ❌ ลำดับ 3 — จัด Config และความปลอดภัย (ยังไม่ได้ทำ)
**ปัญหาที่พบ:**
- `includes/config.php` บรรทัด 5: `ini_set('display_errors', 1)` เปิดค้าง (ควรปิดตอน production)
- `includes/config.php` บรรทัด 13-14: `GEMINI_API_KEY` และ `HUGGINGFACE_API_KEY` อยู่โต้งๆ ในไฟล์
- ไม่มีไฟล์ `.env` เลย

**งานที่ต้องทำ:**
1. สร้าง `.env` หรือ `config.local.php` สำหรับ API keys และ secrets
2. แก้ `config.php` ให้อ่าน key จาก env แทน hardcode
3. ตั้ง `display_errors = 0` เมื่อ ENVIRONMENT = 'production'
4. เพิ่ม `.env` ใน `.gitignore`

---

### ❌ ลำดับ 4 — รวมระบบฐานข้อมูล / Migration (ยังไม่ได้ทำ)
**ปัญหาที่พบ:**
- ไม่มีโฟลเดอร์ `migrations/`
- มีไฟล์ `migrate_*.php` กระจายที่ root อย่างน้อย 8 ไฟล์:
  - `migrate_add_insurance_fields.php`
  - `migrate_add_insurance_auto_calc.php`
  - `migrate_add_insurance_purchase_fields.php`
  - `migrate_add_payment_method.php`
  - `migrate_add_shipping_cost.php`
  - `migrate_create_address_tables.php`
  - `migrate_create_insurance_purchases.php`
  - `migrate_add_insurance_fields.php`
- หน้า PHP หลายหน้ายังรัน `CREATE TABLE IF NOT EXISTS` และ `ALTER TABLE` เองทุก request

**งานที่ต้องทำ:**
1. สร้างโฟลเดอร์ `migrations/`
2. ย้ายไฟล์ migrate_*.php เข้า migrations/
3. สร้าง table `schema_migrations` เพื่อ track ว่า migration ไหนรันแล้ว
4. สร้าง `run_migrations.php` script กลาง
5. ตัด CREATE TABLE / ALTER TABLE ออกจากหน้า PHP ปกติ

---

### ⚠️ ลำดับ 5 — แยกโครงระบบบัญชีเป็นโมดูล (ทำบางส่วน)
**ทำแล้ว:**
- มีโฟลเดอร์ `pages/accounting/` แยกไฟล์บัญชีออกมาแล้ว
- ไฟล์ใน accounting/: `journal.php`, `customer_ledger.php`, `chart_of_accounts.php`, `parse_quickwin_excel.php`, `import_parcel_file.php`, `network_parcel_import.php`, `profit_loss.php`, `bs_center_reports.php`

**ยังค้าง:**
- ไม่มีโฟลเดอร์ `services/` — logic ทั้งหมดยังอยู่ในไฟล์ page โดยตรง
- ยังไม่มี: `JournalService`, `CustomerLedgerService`, `AccountingRepository`

---

### ⚠️ ลำดับ 6 — ระบบ Import แบบปลอดภัย (ทำบางส่วน)
**ทำแล้ว:**
- `pages/accounting/parse_quickwin_excel.php` — parse ไฟล์ Quickwin/Excel
- `pages/accounting/import_parcel_file.php` — import พัสดุ
- `pages/accounting/network_parcel_import.php` — import เครือข่าย
- **Feature origin_collect / dest_collect เสร็จสมบูรณ์** (journal.php ครบทุก layer: DB, PHP, HTML, JS, autosave, CSV export) — เสร็จ 2026-05-20/21
- **Feature bs9_province_amount / other_province_amount เสร็จสมบูรณ์** ใน 3 ไฟล์ (parse_quickwin_excel.php, journal.php, customer_ledger.php) — เสร็จ 2026-05-25

**ยังค้าง:**
- ยังไม่มีหน้า "Preview ก่อนยืนยัน" ที่ชัดเจนก่อน import เข้าบัญชีจริง
- ยังไม่มี mapping table: DC code / สาขา → ลูกค้าบัญชี

---

### ❌ ลำดับ 7 — Audit Trail / ตามรอยรายการ (ยังไม่ได้ทำ)
**ปัญหาที่พบ:**
- ตรวจ `journal.php` และ `parse_quickwin_excel.php` ไม่พบ field audit trail เลย
- ไม่มี `import_source` / `source_file` — ไม่รู้ว่ารายการมาจากไฟล์ไหน
- ไม่มี `imported_by` / `created_by` — ไม่รู้ว่าใคร import
- ไม่มี `imported_at` — ไม่รู้ว่า import วันไหน
- ไม่มี duplicate check — นำไฟล์เดิมเข้าซ้ำได้โดยไม่มีการเตือน

**งานที่ต้องทำ:**
1. เพิ่ม column ใน `journal_reconciliation_received`:
   - `source_file TEXT` — ชื่อไฟล์ที่นำเข้า
   - `imported_by INTEGER` — user_id ที่ import
   - `imported_at DATETIME`
2. เพิ่ม table `import_history` เพื่อ track ไฟล์ที่เคย import แล้ว (ป้องกันซ้ำ)
3. ใส่ tracking_no UNIQUE constraint หรือ check ก่อน insert

---

### ❌ ลำดับ 8 — แยกไฟล์หน้าใหญ่ (ยังไม่ได้ทำ)
**ขนาดไฟล์ปัจจุบัน:**
| ไฟล์ | บรรทัด |
|------|--------|
| `pages/accounting/journal.php` | 2,779 |
| `pages/pickup_jobs.php` | 2,351 |
| `pages/prospect_customers.php` | 2,095 |
| `pages/accounting/chart_of_accounts.php` | 1,889 |
| `pages/marketing_content.php` | 1,212 |
| `pages/accounting/customer_ledger.php` | 743 |

**งานที่ต้องทำ (แนะนำเริ่มจาก journal.php ก่อน เพราะพัฒนาหนักสุด):**
- แยก DB queries → `services/JournalRepository.php`
- แยก business logic → `services/JournalService.php`
- แยก JS → `js/journal.js`
- เหลือแค่ render + รับ input ใน journal.php

---

### ❌ ลำดับ 9 — จัด API ให้เป็นมาตรฐาน (ยังไม่ได้ทำ)
**ปัญหาที่พบ:**
- มี 98 ไฟล์ใน `api/`
- **12 ไฟล์ไม่มี auth check เลย** (ใครก็เรียกได้):
  - `chart_of_accounts_delete.php` ⚠️ อันตราย
  - `chart_of_accounts_get.php`
  - `crm_reports_data.php`
  - `crm_scorecard_data.php`
  - `customer_checklist_status_get.php`
  - `customer_checklist_status_save.php`
  - `generate_insurance_pdf.php`
  - `generate_pv_pdf.php`
  - `ai_chat_handler.php`
  - `checkers_lobby_handler.php`
  - `checkers_save_score.php`
  - `check_database_setup.php`
- ไม่มี CSRF token สำหรับ write operations
- Response format ไม่สม่ำเสมอ (บางไฟล์ return ต่างกัน)

**งานที่ต้องทำ (เร่งด่วนคือ auth ก่อน):**
1. เพิ่ม `requireApiLogin()` ใน 12 ไฟล์ที่ขาด — โดยเฉพาะ `chart_of_accounts_delete.php`
2. กำหนด response format มาตรฐาน: `{"success": bool, "data": ..., "message": "..."}`
3. แยก GET / POST / DELETE ให้ชัดด้วย `$_SERVER['REQUEST_METHOD']`

---

### ❌ ลำดับ 10 — จัดฐานข้อมูลและประสิทธิภาพ (ยังไม่ได้ทำ)
**ปัญหาที่พบ:**
- `database/app_database.sqlite` ขนาด **285 MB**
- Backup ซ้อนกันในโฟลเดอร์เดียวกัน รวม ~560 MB:
  - `app_database - Copy.sqlite` (176 MB)
  - `app_database - Copy (2).sqlite` (210 MB)
  - `backup.sqlite` (175 MB)
- ยังไม่พบ `CREATE INDEX` ใน schema สำคัญ
- ไม่มีโฟลเดอร์ `backup/` แยก

**งานที่ต้องทำ:**
1. ย้าย backup ไปโฟลเดอร์ `backup/` แยก (ห้ามอยู่ใน database/ ที่ใช้งานจริง)
2. ตรวจ table `notifications` ว่าใหญ่เกินไปไหม — Archive หรือล้างข้อมูลเก่า
3. เพิ่ม index ให้ตารางที่ query บ่อย เช่น `journal_reconciliation_received(date)`, `tracking_no`
4. วางแผนย้ายไป MySQL/MariaDB ถ้าผู้ใช้พร้อมกันเพิ่มขึ้น

---

## สรุปลำดับความสำคัญ

| ลำดับ | งาน | สถานะ | ความเร่งด่วน |
|-------|-----|--------|--------------|
| 1 | สำรองและตัวจริง | ⚠️ บางส่วน | ต่ำ |
| 2 | Encoding UTF-8 | ✅ เสร็จ | — |
| 3 | Config/Security | ❌ ยังไม่ทำ | **สูง** (API key โผล่) |
| 4 | Migration กลาง | ❌ ยังไม่ทำ | กลาง |
| 5 | แยก Service layer | ⚠️ บางส่วน | กลาง |
| 6 | Import Preview | ⚠️ บางส่วน | กลาง |
| 7 | Audit Trail | ❌ ยังไม่ทำ | กลาง |
| 8 | แยกไฟล์ใหญ่ | ❌ ยังไม่ทำ | ต่ำ |
| 9 | API มาตรฐาน | ❌ ยังไม่ทำ | **สูง** (12 ไฟล์ไม่มี auth) |
| 10 | DB Performance | ❌ ยังไม่ทำ | กลาง |

## แนะนำทำต่อลำดับนี้
1. **ลำดับ 3** — ย้าย API key ออกจาก config.php, ปิด display_errors
2. **ลำดับ 9 (เฉพาะ auth)** — เพิ่ม requireApiLogin() ใน 12 ไฟล์ที่ขาด
3. **ลำดับ 4** — สร้าง migrations/ และ schema_migrations table
4. ค่อยทำ 7, 8, 10 ตามลำดับ
