<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../services/AccountingHelpers.php';
require_once __DIR__ . '/../../includes/journal_workflow.php';
require_once __DIR__ . '/../../includes/journal_posting.php'; // เส้น Post: ปิดยอด → โพสต์ G/L items
requireLogin();

$page_title = 'รับ-จ่ายรายวัน';
$pdo = getPDO();

// Schema ทั้งหมดของหน้านี้รวมไว้ที่ migration กลาง — ติดตั้งครั้งเดียวถ้ายังไม่มี
require_once __DIR__ . '/../../migrations/migrate_daily_cashflow_schema.php';
dcf_ensure_schema($pdo);

// ลูกค้าที่มี accounting profile (สำหรับ dropdown)
$ledgerCustomers = $pdo->query(
    "SELECT c.id, c.branch_name, c.branch_code, cap.rc_code, cap.deduction_rate, cap.opening_balance
     FROM customer_accounting_profiles cap
     INNER JOIN customers c ON c.id = cap.customer_id
     WHERE cap.status = 'active'
     ORDER BY c.branch_name COLLATE NOCASE ASC"
)->fetchAll(PDO::FETCH_ASSOC);

// โหลด keywords สำหรับ JS (ตาราง payment_keywords ติดตั้งจาก migration กลาง)
$payKeywords = $pdo->query("SELECT keyword, account_id FROM payment_keywords ORDER BY keyword")->fetchAll(PDO::FETCH_ASSOC);

// โหลดผังบัญชีสำหรับ dropdown — ทุกแถว (ระดับชื่อละเอียด description)
// จัดกลุ่มด้วย type + account_group แล้วโชว์ description เป็นรายการย่อย
// รายจ่าย: รวมบัญชีค่าใช้จ่าย + บัญชีกลุ่ม "เงินทดรอง/เงินสำรองจ่าย" (สินทรัพย์)
// เพราะการจ่ายเงินสำรอง/ทดรองออกไปก็คือเงินสดออกจริง (แต่ทางบัญชียังเป็นสินทรัพย์)
$coaExpense = $pdo->query(
    "SELECT id, type, account_group, account_name, description, account_code
     FROM chart_of_accounts
     WHERE deleted_at IS NULL AND status='active'
       AND (category='รายจ่าย' OR account_group='เงินทดรอง/เงินสำรองจ่าย')
     ORDER BY type, account_group, account_code"
)->fetchAll(PDO::FETCH_ASSOC);
$coaIncome = $pdo->query(
    "SELECT id, type, account_group, account_name, description, account_code
     FROM chart_of_accounts
     WHERE category='รายรับ' AND deleted_at IS NULL AND status='active'
     ORDER BY type, account_group, account_code"
)->fetchAll(PDO::FETCH_ASSOC);

// เรียนรู้จากประวัติจริง: รายละเอียดที่เคยพิมพ์ → บัญชีที่เลือกบ่อยสุด (แยกรายรับ/รายจ่าย)
// ใช้ทำ auto-fill ประเภทบัญชีตอนผู้ใช้พิมพ์ช่องรายละเอียด (เติมเฉพาะเมื่อยังไม่ได้เลือก)
$dcfBestByDesc = function(array $rows): array {
    $best = []; // desc => [account_id, count]
    foreach ($rows as $r) {
        $d = trim((string)$r['d']);
        if ($d === '') continue;
        if (!isset($best[$d]) || (int)$r['c'] > $best[$d][1]) {
            $best[$d] = [(int)$r['account_id'], (int)$r['c']];
        }
    }
    return array_map(fn($v) => $v[0], $best); // desc(lower) => account_id
};
$learnExpense = $dcfBestByDesc($pdo->query(
    "SELECT TRIM(LOWER(item_description)) AS d, account_id, COUNT(*) c
     FROM journal_reconciliation_payments
     WHERE account_id IS NOT NULL AND TRIM(COALESCE(item_description,'')) <> ''
     GROUP BY d, account_id"
)->fetchAll(PDO::FETCH_ASSOC));
$learnIncome = $dcfBestByDesc($pdo->query(
    "SELECT TRIM(LOWER(description)) AS d, account_id, COUNT(*) c
     FROM journal_reconciliation_received
     WHERE account_id IS NOT NULL AND TRIM(COALESCE(description,'')) <> ''
     GROUP BY d, account_id"
)->fetchAll(PDO::FETCH_ASSOC));

// ── Security guard for every write action (CSRF + center access) ──────────
// ส่ง JSON error กลับเสมอเพราะ action ทั้งหมดเป็น AJAX
function dcfJsonDeny(int $status, string $msg): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'msg' => $msg]);
    exit;
}

// คืน center_id ที่เป็นเจ้าของแถว (received/payment) — null ถ้าไม่พบ
function dcfRowCenterId(PDO $pdo, int $rowId, string $rowType): ?int {
    if ($rowId <= 0) return null;
    $table = $rowType === 'payment'
        ? 'journal_reconciliation_payments'
        : 'journal_reconciliation_received';
    $stmt = $pdo->prepare(
        "SELECT j.center_id
           FROM {$table} t
           JOIN journal_reconciliation j ON j.id = t.reconciliation_id
          WHERE t.id = ?"
    );
    $stmt->execute([$rowId]);
    $cid = $stmt->fetchColumn();
    return $cid === false ? null : (int) $cid;
}

// ยืนยันว่า user มีสิทธิ์จัดการสาขานี้ ไม่งั้นตอบ 403 แล้วจบ
// admin/accounting เข้าถึงได้ทุกสาขา (รวม center_id = 0 = ทุกสาขา)
function dcfGuardCenter(int $centerId): void {
    $role = getCurrentUserRole();
    if (in_array($role, ['admin', 'accounting'], true)) return;
    // centerId=0 หมายถึง "ทุกศูนย์ของตัวเอง" — ผ่านได้ แต่ SQL ต้องกรองด้วย accessible centers
    if ($centerId > 0 && !canAccessCenter($centerId)) {
        dcfJsonDeny(403, 'ไม่มีสิทธิ์จัดการรายการของสาขานี้');
    }
}

// คืนสถานะของใบสำคัญ (header) ที่เป็นเจ้าของแถว — null ถ้าไม่พบ
function dcfRowJournalStatus(PDO $pdo, int $rowId, string $rowType): ?string {
    if ($rowId <= 0) return null;
    $table = $rowType === 'payment'
        ? 'journal_reconciliation_payments'
        : 'journal_reconciliation_received';
    $stmt = $pdo->prepare(
        "SELECT j.status
           FROM {$table} t
           JOIN journal_reconciliation j ON j.id = t.reconciliation_id
          WHERE t.id = ?"
    );
    $stmt->execute([$rowId]);
    $s = $stmt->fetchColumn();
    return $s === false ? null : (string) $s;
}

// กันแก้/ลบรายการตามสิทธิ์ workflow (ปิดยอด=ล็อกทุกคน, ส่งแล้ว=สาขาแก้ไม่ได้)
function dcfDenyIfClosed(PDO $pdo, int $rowId, string $rowType): void {
    $status = dcfRowJournalStatus($pdo, $rowId, $rowType);
    if ($status === null) return;
    if (!jwCanEdit($status, jwCurrentRole())) {
        $msg = jwIsLocked($status)
            ? 'รายการนี้ปิดยอดแล้ว ไม่สามารถแก้ไขหรือลบได้'
            : 'รายการนี้ส่งให้บัญชีแล้ว สาขาแก้ไข/ลบไม่ได้ (ต้องให้บัญชีดึงกลับก่อน)';
        dcfJsonDeny(409, $msg);
    }
}

// บันทึก audit log — error ของ log ต้องไม่กระทบงานหลัก
function dcfAudit(PDO $pdo, string $action, array $ctx = []): void {
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO cashflow_audit_log (action, row_type, row_id, center_id, user_id, details, created_at)
             VALUES (?,?,?,?,?,?,datetime('now'))"
        );
        $stmt->execute([
            $action,
            $ctx['row_type'] ?? null,
            isset($ctx['row_id'])    ? (int) $ctx['row_id']    : null,
            isset($ctx['center_id']) ? (int) $ctx['center_id'] : null,
            $_SESSION['user_id'] ?? null,
            isset($ctx['details']) ? json_encode($ctx['details'], JSON_UNESCAPED_UNICODE) : null,
        ]);
    } catch (Exception $e) {
        error_log('cashflow audit error: ' . $e->getMessage());
    }
}

// ตรวจ CSRF token กับทุก POST ที่มี action (ก่อนแตะข้อมูลใดๆ)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== '') {
    if (!verifyCsrfToken((string) ($_POST['csrf_token'] ?? ''))) {
        dcfJsonDeny(403, 'เซสชันหมดอายุหรือคำขอไม่ถูกต้อง กรุณารีเฟรชหน้าแล้วลองใหม่');
    }
}

// ── Slip upload action (multi — max 5) ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_slip') {
    header('Content-Type: application/json; charset=utf-8');
    $rowId   = (int)($_POST['row_id']   ?? 0);
    $rowType = ($_POST['row_type'] ?? '') === 'payment' ? 'payment' : 'received';
    dcfGuardCenter((int) dcfRowCenterId($pdo, $rowId, $rowType));

    $file = $_FILES['slip'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK || $rowId <= 0) {
        echo json_encode(['ok' => false, 'msg' => 'ข้อมูลไม่ถูกต้อง']); exit;
    }

    // ตรวจจำนวน slip ที่มีอยู่แล้ว
    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM journal_row_slips WHERE row_id=? AND row_type=?");
    $cntStmt->execute([$rowId, $rowType]);
    if ((int)$cntStmt->fetchColumn() >= 5) {
        echo json_encode(['ok' => false, 'msg' => 'แนบสลิปได้สูงสุด 5 รูปต่อรายการ']); exit;
    }

    $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','application/pdf'=>'pdf'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']);
    if (!isset($allowed[$mime]) || $file['size'] > 10 * 1024 * 1024) {
        echo json_encode(['ok' => false, 'msg' => 'ไฟล์ไม่รองรับหรือใหญ่เกิน 10 MB']); exit;
    }

    $dir = __DIR__ . '/../../uploads/slips/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $fname = date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . $fname)) {
        echo json_encode(['ok' => false, 'msg' => 'อัปโหลดไม่สำเร็จ']); exit;
    }

    $webPath = 'uploads/slips/' . $fname;
    $pdo->prepare("INSERT INTO journal_row_slips (row_id, row_type, slip_path) VALUES (?,?,?)")
        ->execute([$rowId, $rowType, $webPath]);
    $newSlipId = (int)$pdo->lastInsertId();
    echo json_encode(['ok' => true, 'slip_id' => $newSlipId, 'path' => $webPath, 'name' => $fname]);
    exit;
}

// ── Slip delete action ────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_slip') {
    header('Content-Type: application/json; charset=utf-8');
    $slipId = (int)($_POST['slip_id'] ?? 0);
    if ($slipId > 0) {
        $s = $pdo->prepare("SELECT row_id, row_type, slip_path FROM journal_row_slips WHERE id=?");
        $s->execute([$slipId]);
        $slip = $s->fetch(PDO::FETCH_ASSOC);
        if (!$slip) { echo json_encode(['ok' => true]); exit; }
        dcfGuardCenter((int) dcfRowCenterId($pdo, (int) $slip['row_id'], (string) $slip['row_type']));
        $path = $slip['slip_path'];
        if ($path) {
            $fullPath = __DIR__ . '/../../' . $path;
            if (is_file($fullPath)) @unlink($fullPath);
        }
        $pdo->prepare("DELETE FROM journal_row_slips WHERE id=?")->execute([$slipId]);
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ── Get row data for edit modal ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'get_row') {
    header('Content-Type: application/json; charset=utf-8');
    $rowId   = (int)($_POST['row_id'] ?? 0);
    $rowType = ($_POST['row_type'] ?? '') === 'payment' ? 'payment' : 'received';
    if ($rowId <= 0) { echo json_encode(['ok' => false]); exit; }
    dcfGuardCenter((int) dcfRowCenterId($pdo, $rowId, $rowType));
    if ($rowType === 'payment') {
        $stmt = $pdo->prepare('SELECT * FROM journal_reconciliation_payments WHERE id = ?');
    } else {
        $stmt = $pdo->prepare('SELECT * FROM journal_reconciliation_received WHERE id = ?');
    }
    $stmt->execute([$rowId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    echo json_encode(['ok' => (bool)$row, 'row' => $row ?: null, 'row_type' => $rowType]);
    exit;
}

// ── Update row ────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_row') {
    header('Content-Type: application/json; charset=utf-8');
    $rowId   = (int)($_POST['row_id'] ?? 0);
    $rowType = ($_POST['row_type'] ?? '') === 'payment' ? 'payment' : 'received';
    if ($rowId <= 0) { echo json_encode(['ok' => false, 'msg' => 'row_id ไม่ถูกต้อง']); exit; }
    dcfGuardCenter((int) dcfRowCenterId($pdo, $rowId, $rowType));
    dcfDenyIfClosed($pdo, $rowId, $rowType);
    $accountId = (int)($_POST['account_id'] ?? 0) ?: null;

    if ($rowType === 'payment') {
        $pdo->prepare(
            'UPDATE journal_reconciliation_payments SET payment_type=?, item_description=?, payee=?, amount=?, total_paid=?, account_id=? WHERE id=?'
        )->execute([
            trim($_POST['payment_type']    ?? ''),
            trim($_POST['item_description'] ?? ''),
            trim($_POST['payee']           ?? ''),
            normalizeAmount($_POST['amount'] ?? 0),
            normalizeAmount($_POST['amount'] ?? 0),
            $accountId,
            $rowId,
        ]);
    } else {
        $cash     = normalizeAmount($_POST['cash_amount']   ?? 0);
        $transfer = normalizeAmount($_POST['transfer_2020'] ?? 0);
        $credit   = normalizeAmount($_POST['credit_amount'] ?? 0);
        $promo    = normalizeAmount($_POST['promo_amount']  ?? 0);
        $totalRec = round($cash + $transfer + $credit + $promo, 2);
        $pdo->prepare(
            'UPDATE journal_reconciliation_received SET account_category=?, account_id=?, description=?, store_name=?,
             amount=?, cash_amount=?, transfer_2020=?, cod_amount=?, credit_amount=?, promo_amount=?,
             origin_collect=?, dest_collect=?, total_received=? WHERE id=?'
        )->execute([
            trim($_POST['account_category'] ?? ''),
            $accountId,
            trim($_POST['description']      ?? ''),
            trim($_POST['store_name']       ?? ''),
            normalizeAmount($_POST['amount']        ?? 0),
            $cash, $transfer,
            normalizeAmount($_POST['cod_amount']    ?? 0),
            $credit, $promo,
            normalizeAmount($_POST['origin_collect'] ?? 0),
            normalizeAmount($_POST['dest_collect']   ?? 0),
            $totalRec, $rowId,
        ]);
    }
    dcfAudit($pdo, 'update_row', [
        'row_type'  => $rowType,
        'row_id'    => $rowId,
        'center_id' => dcfRowCenterId($pdo, $rowId, $rowType),
        'details'   => ['amount' => normalizeAmount($_POST['amount'] ?? 0)],
    ]);
    echo json_encode(['ok' => true]);
    exit;
}

// ── Delete row (received or payment) ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_row') {
    header('Content-Type: application/json; charset=utf-8');
    $rowId   = (int)($_POST['row_id'] ?? 0);
    $rowType = ($_POST['row_type'] ?? '') === 'payment' ? 'payment' : 'received';
    if ($rowId <= 0) { echo json_encode(['ok' => false, 'msg' => 'row_id ไม่ถูกต้อง']); exit; }
    $centerId = dcfRowCenterId($pdo, $rowId, $rowType);
    dcfGuardCenter((int) $centerId);
    dcfDenyIfClosed($pdo, $rowId, $rowType);
    $uid = $_SESSION['user_id'] ?? null;
    if ($rowType === 'payment') {
        $pdo->prepare('UPDATE journal_reconciliation_payments SET deleted_at = datetime("now"), deleted_by = ? WHERE id = ?')->execute([$uid, $rowId]);
    } else {
        $pdo->prepare('UPDATE journal_reconciliation_received SET deleted_at = datetime("now"), deleted_by = ? WHERE id = ?')->execute([$uid, $rowId]);
    }
    dcfAudit($pdo, 'delete_row', ['row_type' => $rowType, 'row_id' => $rowId, 'center_id' => $centerId]);
    echo json_encode(['ok' => true]);
    exit;
}

// ── Clear data (delete journal_reconciliation records for date+center) ────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'clear_data') {
    header('Content-Type: application/json; charset=utf-8');
    $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date_from'] ?? '') ? $_POST['date_from'] : null;
    $dateTo   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date_to']   ?? '') ? $_POST['date_to']   : $dateFrom;
    $centerId = (int)($_POST['center_id'] ?? 0);
    if (!$dateFrom) { echo json_encode(['ok' => false, 'msg' => 'ไม่ระบุวันที่']); exit; }
    dcfGuardCenter($centerId);
    $params = [$_SESSION['user_id'] ?? null, $dateFrom, $dateTo];
    $sql = "UPDATE journal_reconciliation
               SET status = 'deleted', deleted_at = datetime('now'), deleted_by = ?
             WHERE record_date BETWEEN ? AND ?
               AND COALESCE(status,'') NOT IN ('closed', 'deleted')";
    if ($centerId > 0) { $sql .= ' AND center_id = ?'; $params[] = $centerId; }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $deleted = (int) $stmt->rowCount();
    if ($deleted === 0) {
        echo json_encode(['ok' => false, 'msg' => 'ไม่พบรายการที่ล้างได้ (อาจปิดยอดแล้วทั้งหมด)']);
        exit;
    }
    dcfAudit($pdo, 'clear_data', ['center_id' => $centerId ?: null, 'details' => ['from' => $dateFrom, 'to' => $dateTo, 'count' => $deleted]]);
    echo json_encode(['ok' => true, 'deleted' => $deleted]);
    exit;
}

// â”€â”€ Delete one day (current date block) â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_day') {
    header('Content-Type: application/json; charset=utf-8');
    $dayDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['day_date'] ?? '') ? $_POST['day_date'] : null;
    $centerId = (int)($_POST['center_id'] ?? 0);
    if (!$dayDate) {
        echo json_encode(['ok' => false, 'msg' => 'ไม่พบวันที่ที่ต้องการลบ']);
        exit;
    }
    dcfGuardCenter($centerId);
    $params = [$_SESSION['user_id'] ?? null, $dayDate];
    $sql = "UPDATE journal_reconciliation
               SET status = 'deleted', deleted_at = datetime('now'), deleted_by = ?
             WHERE record_date = ?
               AND COALESCE(status,'') NOT IN ('closed', 'deleted')";
    if ($centerId > 0) {
        $sql .= ' AND center_id = ?';
        $params[] = $centerId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $deleted = (int) $stmt->rowCount();
    if ($deleted === 0) {
        echo json_encode(['ok' => false, 'msg' => 'ไม่พบรายการที่ลบได้ (อาจปิดยอดแล้ว)']);
        exit;
    }
    dcfAudit($pdo, 'delete_day', ['center_id' => $centerId ?: null, 'details' => ['date' => $dayDate, 'count' => $deleted]]);
    echo json_encode(['ok' => true]);
    exit;
}

// ── Add payment row ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_payment') {
    header('Content-Type: application/json; charset=utf-8');
    $centerId   = (int)($_POST['center_id'] ?? 0);
    $itemDate   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['item_date'] ?? '') ? $_POST['item_date'] : date('Y-m-d');
    $entryType  = ($_POST['entry_type'] ?? 'expense') === 'income' ? 'income' : 'expense';
    $incomeChannel = ($_POST['income_channel'] ?? 'cash') === 'transfer' ? 'transfer' : 'cash';
    $payType    = trim($_POST['payment_type']    ?? '');
    $accountId  = (int)($_POST['account_id'] ?? 0) ?: null;
    $desc       = trim($_POST['item_description'] ?? '');
    $payee      = trim($_POST['payee']           ?? '');
    $amount     = normalizeAmount($_POST['amount'] ?? 0);
    if ($centerId <= 0 || $amount <= 0) { echo json_encode(['ok' => false, 'msg' => 'ข้อมูลไม่ครบ']); exit; }
    dcfGuardCenter($centerId);

    // Find or create journal_reconciliation for date+center
    $stmt = $pdo->prepare('SELECT id, status FROM journal_reconciliation WHERE record_date = ? AND center_id = ? AND status != "deleted" ORDER BY id DESC LIMIT 1');
    $stmt->execute([$itemDate, $centerId]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existing && !jwCanEdit($existing['status'] ?? 'draft', jwCurrentRole())) {
        $msg = jwIsLocked($existing['status'] ?? '')
            ? 'วันที่นี้ปิดยอดแล้ว ไม่สามารถเพิ่มรายการได้'
            : 'รายการของวันนี้ส่งให้บัญชีแล้ว สาขาเพิ่มรายการไม่ได้ (ต้องให้บัญชีดึงกลับก่อน)';
        echo json_encode(['ok' => false, 'msg' => $msg]); exit;
    }
    $recId = (int)($existing['id'] ?? 0);
    if (!$recId) {
        $prefix = 'RP' . date('Ym', strtotime($itemDate));
        $last   = $pdo->prepare('SELECT record_no FROM journal_reconciliation WHERE record_no LIKE ? ORDER BY record_no DESC LIMIT 1');
        $last->execute([$prefix . '%']);
        $lastNo  = (string)$last->fetchColumn();
        $nextSeq = $lastNo ? ((int)substr($lastNo, -4)) + 1 : 1;
        $recordNo = $prefix . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);
        $pdo->prepare('INSERT INTO journal_reconciliation (record_no, record_date, submitted_date, center_id, description, status, balance_difference, is_balanced, created_by, created_at) VALUES (?,?,?,?,?,?,0,0,?,datetime("now"))')
            ->execute([$recordNo, $itemDate, $itemDate, $centerId, 'รายจ่าย', 'draft', $_SESSION['user_id'] ?? null]);
        $recId = (int)$pdo->lastInsertId();
    }

    if ($entryType === 'income') {
        $pdo->prepare('UPDATE journal_reconciliation SET description = ? WHERE id = ?')
            ->execute(['รายรับอื่น', $recId]);
    }

    if ($entryType === 'income') {
        $lineNo = (int)$pdo->query("SELECT COALESCE(MAX(line_no),0)+1 FROM journal_reconciliation_received WHERE reconciliation_id = $recId")->fetchColumn();
        $cashAmount = $incomeChannel === 'cash' ? $amount : 0.0;
        $transferAmount = $incomeChannel === 'transfer' ? $amount : 0.0;
        $pdo->prepare('INSERT INTO journal_reconciliation_received (reconciliation_id, line_no, item_date, account_category, account_id, description, store_name, customer_id, amount, cash_amount, other_amount, cod_amount, promo_amount, transfer_2020, total_received, notes, origin_collect, dest_collect) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([
                $recId, $lineNo, $itemDate,
                $payType !== '' ? $payType : 'รายรับอื่น',
                $accountId,
                $desc !== '' ? $desc : 'เพิ่มรายการรับ',
                $payee !== '' ? $payee : null,
                null,
                $amount, $cashAmount, 0, 0, 0, $transferAmount, $amount, '', $amount, 0
            ]);
        dcfAudit($pdo, 'add_income', ['row_type' => 'received', 'row_id' => (int)$pdo->lastInsertId(), 'center_id' => $centerId, 'details' => ['amount' => $amount, 'channel' => $incomeChannel]]);
        echo json_encode(['ok' => true, 'msg' => 'บันทึกรายรับเรียบร้อยแล้ว']);
        exit;
    }

    $payChannel = ($_POST['payment_channel'] ?? 'cash') === 'transfer' ? 'transfer' : 'cash';
    $lineNo = (int)$pdo->query("SELECT COALESCE(MAX(line_no),0)+1 FROM journal_reconciliation_payments WHERE reconciliation_id = $recId")->fetchColumn();
    $pdo->prepare('INSERT INTO journal_reconciliation_payments (reconciliation_id, line_no, item_description, item_date, payee, payment_type, account_id, customer_id, amount, withholding_tax, total_paid, notes, payment_channel) VALUES (?,?,?,?,?,?,?,?,?,0,?,?,?)')
        ->execute([$recId, $lineNo, $desc, $itemDate, $payee, $payType, $accountId, null, $amount, $amount, '', $payChannel]);
    dcfAudit($pdo, 'add_payment', ['row_type' => 'payment', 'row_id' => (int)$pdo->lastInsertId(), 'center_id' => $centerId, 'details' => ['amount' => $amount, 'channel' => $payChannel]]);
    echo json_encode(['ok' => true, 'msg' => 'บันทึกรายจ่ายแล้ว']);
    exit;
}

// ── Submit journal to accounting (status: draft/returned → submitted) ─────
// สาขากด "ส่งให้บัญชี" — ส่งใบในช่วงวันที่ที่เลือกเข้าสู่การตรวจของบัญชี
// บัญชีจะเป็นผู้ "ปิดยอด" เอง (สาขาปิดยอดไม่ได้)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_journal') {
    header('Content-Type: application/json; charset=utf-8');
    $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date_from'] ?? '') ? $_POST['date_from'] : null;
    $dateTo   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date_to']   ?? '') ? $_POST['date_to']   : $dateFrom;
    $centerId = (int)($_POST['center_id'] ?? 0);
    if (!$dateFrom) { echo json_encode(['ok' => false, 'msg' => 'ไม่ระบุวันที่']); exit; }
    dcfGuardCenter($centerId);
    jwEnsureColumns($pdo);

    // ใบที่ส่งได้ = draft หรือ returned (ถูกดึงกลับมาแก้แล้วส่งใหม่)
    $idSql = "SELECT id FROM journal_reconciliation WHERE record_date BETWEEN ? AND ? AND status IN ('draft','returned')";
    $idParams = [$dateFrom, $dateTo];
    if ($centerId > 0) {
        $idSql .= ' AND center_id = ?';
        $idParams[] = $centerId;
    } elseif (!in_array(jwCurrentRole(), ['admin', 'accounting'], true)) {
        // branch + center=0: กรองเฉพาะศูนย์ที่ตัวเองมีสิทธิ์
        $accessIds = getUserAccessibleCenterIds();
        if (!$accessIds) { echo json_encode(['ok' => false, 'msg' => 'ไม่มีศูนย์ที่มีสิทธิ์']); exit; }
        $idSql .= ' AND center_id IN (' . implode(',', array_map('intval', $accessIds)) . ')';
    }
    $idStmt = $pdo->prepare($idSql);
    $idStmt->execute($idParams);
    $submitIds = array_map('intval', $idStmt->fetchAll(PDO::FETCH_COLUMN));

    if (!$submitIds) {
        echo json_encode(['ok' => false, 'msg' => 'ไม่พบรายการที่ส่งได้ (อาจส่งให้บัญชีหรือปิดยอดไปแล้ว)']);
        exit;
    }

    $wfRole = jwCurrentRole();
    $userId = (int)($_SESSION['user_id'] ?? 0);
    $sentCount = 0;
    foreach ($submitIds as $rid) {
        $res = jwApplyTransition($pdo, $rid, 'submitted', $userId, $wfRole);
        if (!empty($res['ok'])) $sentCount++;
    }

    dcfAudit($pdo, 'submit_journal', ['center_id' => $centerId ?: null, 'details' => ['from' => $dateFrom, 'to' => $dateTo, 'count' => $sentCount]]);
    if ($sentCount === 0) { echo json_encode(['ok' => false, 'msg' => 'ส่งไม่สำเร็จ (ไม่มีสิทธิ์หรือสถานะไม่ถูกต้อง)']); exit; }
    echo json_encode(['ok' => true, 'sent' => $sentCount]);
    exit;
}

// ── Close journal (status = closed) ──────────────────────────────────────
// เฉพาะบัญชี/ผู้ดูแล — สาขาปิดยอดไม่ได้ (ต้องส่งให้บัญชีก่อน)
// บัญชี: ปิดได้เฉพาะใบที่ส่งแล้ว (submitted) ; ผู้ดูแล(admin): ปิดได้ทุกใบที่ยังเปิดอยู่
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'close_journal') {
    header('Content-Type: application/json; charset=utf-8');
    $dateFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date_from'] ?? '') ? $_POST['date_from'] : null;
    $dateTo   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date_to']   ?? '') ? $_POST['date_to']   : $dateFrom;
    $centerId = (int)($_POST['center_id'] ?? 0);
    if (!$dateFrom) { echo json_encode(['ok' => false, 'msg' => 'ไม่ระบุวันที่']); exit; }
    dcfGuardCenter($centerId);
    jwEnsureColumns($pdo);

    // สิทธิ์: สาขาปิดยอดไม่ได้
    $wfRole = jwCurrentRole();
    if ($wfRole === 'branch') {
        echo json_encode(['ok' => false, 'msg' => 'สาขาไม่มีสิทธิ์ปิดยอด — กรุณากด "ส่งให้บัญชี" เพื่อให้บัญชีปิดยอด']);
        exit;
    }
    // บัญชีปิดได้เฉพาะใบที่ส่งแล้ว ; admin ปิดได้ทุกใบที่เปิดอยู่ (superuser)
    $closeable = ($wfRole === 'admin') ? ['draft', 'returned', 'submitted'] : ['submitted'];
    $inClause  = implode(',', array_fill(0, count($closeable), '?'));
    $balanceSql = "
        SELECT COUNT(*) AS unbalanced_count
        FROM journal_reconciliation_received rr
        JOIN journal_reconciliation j ON j.id = rr.reconciliation_id
        WHERE j.record_date BETWEEN ? AND ?
          AND j.status IN ($inClause)
          AND rr.deleted_at IS NULL
          AND COALESCE(rr.credit_amount, 0) <= 0
          AND ABS(
                COALESCE(rr.amount, 0)
                - (COALESCE(rr.origin_collect, 0) + COALESCE(rr.dest_collect, 0))
              ) > 0.01
    ";
    $balanceParams = array_merge([$dateFrom, $dateTo], $closeable);
    if ($centerId > 0) {
        $balanceSql .= ' AND j.center_id = ?';
        $balanceParams[] = $centerId;
    }
    // ตรวจสอบว่ามีรายการที่ปิดยอดได้ในช่วงวันที่นี้ไหม
    $checkSql = "SELECT COUNT(*) FROM journal_reconciliation WHERE record_date BETWEEN ? AND ? AND status IN ($inClause)";
    $checkParams = array_merge([$dateFrom, $dateTo], $closeable);
    if ($centerId > 0) { $checkSql .= ' AND center_id = ?'; $checkParams[] = $centerId; }
    $checkStmt = $pdo->prepare($checkSql);
    $checkStmt->execute($checkParams);
    if ((int) $checkStmt->fetchColumn() === 0) {
        echo json_encode(['ok' => false, 'msg' => $wfRole === 'admin'
            ? 'ไม่พบรายการที่สามารถปิดยอดได้ในช่วงวันที่ที่เลือก'
            : 'ไม่พบใบที่ส่งให้บัญชีแล้ว (รอปิดยอด) ในช่วงวันที่ที่เลือก']);
        exit;
    }

    $balanceStmt = $pdo->prepare($balanceSql);
    $balanceStmt->execute($balanceParams);
    $unbalancedCount = (int) $balanceStmt->fetchColumn();

    if ($unbalancedCount > 0) {
        echo json_encode([
            'ok' => false,
            'msg' => 'ยังมีรายการไม่สมดุล ' . $unbalancedCount . ' ชุด กรุณาตรวจสอบยอดรับ/ยอดจ่ายก่อนปิดยอด'
        ]);
        exit;
    }

    // หา id ที่จะปิดยอด (ก่อน UPDATE) เพื่อโพสต์ลง G/L ทีละใบหลังปิด
    $idSql = "SELECT id FROM journal_reconciliation WHERE record_date BETWEEN ? AND ? AND status IN ($inClause)";
    $idParams = array_merge([$dateFrom, $dateTo], $closeable);
    if ($centerId > 0) { $idSql .= ' AND center_id = ?'; $idParams[] = $centerId; }
    $idStmt = $pdo->prepare($idSql);
    $idStmt->execute($idParams);
    $closingIds = array_map('intval', $idStmt->fetchAll(PDO::FETCH_COLUMN));

    // บันทึก audit ผู้ปิดยอด (closed_by/closed_at) ด้วย
    $nowTs  = date('Y-m-d H:i:s');
    $params = array_merge(['closed', (int)($_SESSION['user_id'] ?? 0), $nowTs, $nowTs, $dateFrom, $dateTo], $closeable);
    $sql = "UPDATE journal_reconciliation SET status = ?, closed_by = ?, closed_at = ?, updated_at = ? WHERE record_date BETWEEN ? AND ? AND status IN ($inClause)";
    if ($centerId > 0) { $sql .= ' AND center_id = ?'; $params[] = $centerId; }
    $closeStmt = $pdo->prepare($sql);
    $closeStmt->execute($params);

    // เส้น Post: โพสต์ทุกใบที่เพิ่งปิด → journal_reconciliation_items (ห่อ try/catch ไม่ให้ขัดการปิดยอด)
    $postedCount = 0;
    foreach ($closingIds as $rid) {
        try { $res = jpPostReconciliation($pdo, $rid, $_SESSION['user_id'] ?? null); if (!empty($res['ok'])) $postedCount++; }
        catch (\Throwable $e) { error_log('jpPost (bulk close) failed for #' . $rid . ': ' . $e->getMessage()); }
    }

    dcfAudit($pdo, 'close_journal', ['center_id' => $centerId ?: null, 'details' => ['from' => $dateFrom, 'to' => $dateTo, 'count' => (int)$closeStmt->rowCount(), 'posted' => $postedCount]]);
    echo json_encode(['ok' => true, 'posted' => $postedCount]);
    exit;
}

// ── Filters ───────────────────────────────────────────────────────────────
$today       = date('Y-m-d');
$filterFrom  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : $today;
$filterTo    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']   ?? '') ? $_GET['to']   : $today;
$filterCenter = (int) ($_GET['center_id'] ?? 0);
$search       = trim($_GET['q'] ?? '');

// ── Centers for tabs (กรองตามสิทธิ์ของ user) ─────────────────────────────
$centers = getUserAccessibleCenters();

// ถ้า user เลือกสาขาที่ตัวเองไม่มีสิทธิ์ → reset เป็น 0
if ($filterCenter > 0 && !canAccessCenter($filterCenter)) {
    $filterCenter = 0;
}

// ── Build WHERE clauses ───────────────────────────────────────────────────
$baseParams = [':from' => $filterFrom, ':to' => $filterTo];
$centerClause = '';
if ($filterCenter > 0) {
    $centerClause = ' AND j.center_id = :center_id';
    $baseParams[':center_id'] = $filterCenter;
}

// branch/สาขา: เห็น draft + returned (แก้ได้) + closed (ดูได้อย่างเดียว) — ไม่เห็น submitted (อยู่กับบัญชี)
$_dcfRole = function_exists('jwCurrentRole') ? jwCurrentRole() : 'branch';
$statusClause = (!in_array($_dcfRole, ['admin', 'accounting'], true))
    ? " AND j.status IN ('draft','returned','closed')"
    : '';
$searchClauseRR = '';
$searchClauseRP = '';
$searchParams   = [];
if ($search !== '') {
    $searchClauseRR = ' AND (rr.description LIKE :q OR rr.account_category LIKE :q OR cu.branch_name LIKE :q)';
    $searchClauseRP = ' AND (rp.item_description LIKE :q OR rp.payee LIKE :q OR rp.payment_type LIKE :q)';
    $searchParams[':q'] = '%' . $search . '%';
}

// ── Query: รับ ────────────────────────────────────────────────────────────
$rrSQL = "
    SELECT
        rr.id                                     AS row_id,
        'received'                                AS row_type,
        j.id                                      AS reconciliation_id,
        j.record_date                             AS item_date,
        j.center_id,
        c.center_name,
        c.center_code,
        COALESCE(NULLIF(TRIM(rr.account_category),''), '(ไม่ระบุ)') AS category,
        COALESCE(NULLIF(TRIM(rr.description),''), '-')               AS detail,
        rr.customer_id,
        COALESCE(cu.branch_name, rr.store_name, 'ไม่ระบุลูกค้า')   AS customer_name,
        COALESCE(rr.amount, 0)                    AS sys_amount,
        COALESCE(rr.origin_collect, 0)            AS origin_collect,
        COALESCE(rr.dest_collect, 0)              AS dest_collect,
        COALESCE(rr.cash_amount, 0)               AS cash_amount,
        COALESCE(rr.transfer_2020, 0)             AS transfer_amount,
        COALESCE(rr.credit_amount, 0)             AS credit_amount,
        COALESCE(rr.total_received, 0)            AS total_received,
        rr.slip_path,
        j.status                                  AS journal_status,
        j.record_no                               AS record_no
    FROM journal_reconciliation_received rr
    JOIN journal_reconciliation j ON j.id = rr.reconciliation_id
    LEFT JOIN accounting_centers c ON c.id = j.center_id
    LEFT JOIN customers cu ON cu.id = rr.customer_id
    WHERE j.record_date BETWEEN :from AND :to
      AND COALESCE(j.status,'') != 'deleted'
      AND rr.deleted_at IS NULL
      {$centerClause}
      {$statusClause}
      {$searchClauseRR}
";

// ── Query: จ่าย ───────────────────────────────────────────────────────────
$rpSQL = "
    SELECT
        rp.id                                      AS row_id,
        'payment'                                  AS row_type,
        j.id                                       AS reconciliation_id,
        j.record_date                              AS item_date,
        j.center_id,
        c.center_name,
        c.center_code,
        COALESCE(NULLIF(TRIM(rp.payment_type),''), '(ไม่ระบุ)')      AS category,
        COALESCE(NULLIF(TRIM(rp.item_description),''), '-')           AS detail,
        NULL                                       AS customer_id,
        COALESCE(NULLIF(TRIM(rp.payee),''), '-')  AS customer_name,
        -COALESCE(rp.total_paid, 0)               AS sys_amount,
        0                                          AS origin_collect,
        0                                          AS dest_collect,
        CASE WHEN COALESCE(rp.payment_channel,'cash') = 'transfer'
             THEN 0 ELSE COALESCE(rp.total_paid, 0) END AS cash_amount,
        CASE WHEN rp.payment_channel = 'transfer'
             THEN COALESCE(rp.total_paid, 0) ELSE 0 END AS transfer_amount,
        0                                          AS credit_amount,
        COALESCE(rp.total_paid, 0)                AS total_paid,
        rp.proof_path                              AS slip_path,
        j.status                                   AS journal_status,
        j.record_no                                AS record_no
    FROM journal_reconciliation_payments rp
    JOIN journal_reconciliation j ON j.id = rp.reconciliation_id
    LEFT JOIN accounting_centers c ON c.id = j.center_id
    WHERE j.record_date BETWEEN :from AND :to
      AND COALESCE(j.status,'') != 'deleted'
      AND rp.deleted_at IS NULL
      {$centerClause}
      {$statusClause}
      {$searchClauseRP}
";

$rrStmt = $pdo->prepare($rrSQL);
$rrStmt->execute(array_merge($baseParams, $searchParams));
$receivedRows = $rrStmt->fetchAll(PDO::FETCH_ASSOC);

$rpStmt = $pdo->prepare($rpSQL);
$rpStmt->execute(array_merge($baseParams, $searchParams));
$paymentRows = $rpStmt->fetchAll(PDO::FETCH_ASSOC);

$allRows = array_merge($receivedRows, $paymentRows);

// (DC grouping ทำ inline ในตาราง — ดูส่วน render ด้านล่าง)

// (slip เดิมถูก backfill เข้าตาราง journal_row_slips จาก migration กลางแล้ว — ไม่ต้อง migrate ต่อ request)

// ── Build slips map from journal_row_slips ────────────────────────────────
$slipsMap = [];
if (!empty($allRows)) {
    $receivedIds = array_map('intval', array_column($receivedRows, 'row_id'));
    $paymentIds  = array_map('intval', array_column($paymentRows,  'row_id'));
    $allIdSets   = [];
    if (!empty($receivedIds)) $allIdSets[] = "row_type='received' AND row_id IN (" . implode(',', $receivedIds) . ")";
    if (!empty($paymentIds))  $allIdSets[] = "row_type='payment'  AND row_id IN (" . implode(',', $paymentIds)  . ")";
    if (!empty($allIdSets)) {
        $slipRows = $pdo->query(
            "SELECT id, row_id, row_type, slip_path FROM journal_row_slips
              WHERE (" . implode(') OR (', $allIdSets) . ") ORDER BY id"
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($slipRows as $_sr) {
            $slipsMap[$_sr['row_type']][(int)$_sr['row_id']][] = [
                'id'   => (int)$_sr['id'],
                'path' => $_sr['slip_path'],
                'name' => basename($_sr['slip_path']),
            ];
        }
    }
}

// ── Group by date + center (แยกแต่ละสาขา) ───────────────────────────────
$byDate = [];
foreach ($allRows as $row) {
    $byDate[$row['item_date']][(int)$row['center_id']][] = $row;
}
krsort($byDate);
foreach ($byDate as &$_cg) {
    ksort($_cg);
    foreach ($_cg as &$_rows) {
        usort($_rows, static function ($a, $b) {
            // รับ ก่อน จ่าย
            $t = ($a['row_type'] === 'payment' ? 1 : 0) - ($b['row_type'] === 'payment' ? 1 : 0);
            if ($t !== 0) return $t;
            // สาขาเดียวกันติดกัน (เรียงตาม category = DC code)
            return strnatcasecmp($a['category'] ?? '', $b['category'] ?? '');
        });
    }
    unset($_rows);
}
unset($_cg);

// Center lookup map
$centersMap = [];
foreach ($centers as $_c) { $centersMap[(int)$_c['id']] = $_c; }

// ── Summary totals ────────────────────────────────────────────────────────
$totalIn       = array_sum(array_map(static fn($row) => normalizeAmount($row['sys_amount'] ?? 0), $receivedRows));
$totalOut      = array_sum(array_map(static fn($row) => normalizeAmount($row['total_paid'] ?? 0), $paymentRows));
$totalCash     = array_sum(array_map(static fn($row) => normalizeAmount($row['cash_amount'] ?? 0), $receivedRows))
               - array_sum(array_map(static fn($row) => normalizeAmount($row['cash_amount'] ?? 0), $paymentRows));
$totalTransfer = array_sum(array_map(static fn($row) => normalizeAmount($row['transfer_amount'] ?? 0), $receivedRows))
               - array_sum(array_map(static fn($row) => normalizeAmount($row['transfer_amount'] ?? 0), $paymentRows));
$totalCount  = count($allRows);

// Count rows with slips (from new table)
$slipCount = 0;
foreach ($allRows as $_r) {
    if (!empty($slipsMap[$_r['row_type']][(int)$_r['row_id']])) $slipCount++;
}

// Count per center for tabs
$centerCounts = [];
foreach ($allRows as $row) {
    $cid = (int) $row['center_id'];
    $centerCounts[$cid] = ($centerCounts[$cid] ?? 0) + 1;
}

// Thai date helper
function thaiDateFull(string $date): string {
    $months = ['','มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน',
               'กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
    $days   = ['อาทิตย์','จันทร์','อังคาร','พุธ','พฤหัสบดี','ศุกร์','เสาร์'];
    $ts  = strtotime($date);
    $dow = $days[(int) date('w', $ts)];
    $d   = (int) date('j', $ts);
    $m   = $months[(int) date('n', $ts)];
    $y   = (int) date('Y', $ts) + 543;
    return "วัน{$dow}ที่ {$d} {$m} {$y}";
}

function fmt(float $v): string {
    return number_format($v, 2);
}

function normalizeAmount($value): float {
    // ตัดคอมมา/ช่องว่างจาก input ที่ผู้ใช้พิมพ์ เช่น "1,200.50" → 1200.50
    if (is_string($value)) {
        $value = str_replace([',', ' ', "\t", "\xc2\xa0"], '', trim($value));
    }
    return round((float) $value, 2);
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> - ระบบบัญชี</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>css/style.php">
<style>
/* ── Page layout ── */
.dcf-wrap { padding: 0 0 80px; }

/* ── Cards ── */
.dcf-cards { display: grid; grid-template-columns: repeat(6,1fr); gap: 10px; padding: 14px 16px 0; }
@media(max-width:1100px){ .dcf-cards { grid-template-columns: repeat(3,1fr); } }
.dcf-card { background: var(--bg-card); border-radius: 10px; padding: 12px 14px; border-top: 3px solid transparent; box-shadow: 0 1px 3px rgba(0,0,0,.06); }
.dcf-card.c-green  { border-color: #16a34a; }
.dcf-card.c-red    { border-color: #dc2626; }
.dcf-card.c-blue   { border-color: #2563eb; }
.dcf-card.c-orange { border-color: #ea580c; }
.dcf-card.c-purple { border-color: #7c3aed; }
.dcf-card.c-gray   { border-color: var(--text-muted); }
.dcf-card-label { font-size: 10px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: .4px; }
.dcf-card-val   { font-size: 19px; font-weight: 800; margin-top: 3px; line-height: 1; }
.dcf-card-unit  { font-size: 10px; color: var(--text-muted); margin-top: 2px; }
.c-green  .dcf-card-val { color: #16a34a; }
.c-red    .dcf-card-val { color: #dc2626; }
.c-blue   .dcf-card-val { color: #2563eb; }
.c-orange .dcf-card-val { color: #ea580c; }
.c-purple .dcf-card-val { color: #7c3aed; }

/* ── Filter bar ── */
.dcf-filters {
    display: flex; align-items: flex-end; gap: 10px; flex-wrap: wrap;
    padding: 10px 16px; background: var(--bg-card);
    border-bottom: 1px solid var(--border-color); margin-top: 10px;
}
.dcf-fg { display: flex; flex-direction: column; gap: 3px; }
.dcf-fg label { font-size: 10px; font-weight: 700; color: var(--text-muted); text-transform: uppercase; letter-spacing: .3px; }
.dcf-fg input, .dcf-fg select {
    border: 1.5px solid var(--border-color); border-radius: 6px; padding: 0 10px;
    height: 32px; font-size: 12px; background: var(--bg-card); color: var(--text-primary); outline: none;
    min-width: 120px;
}
.dcf-fg input:focus, .dcf-fg select:focus { border-color: var(--primary-color); }
.dcf-fg.wide input { min-width: 200px; }
.dcf-divider { width: 1px; background: var(--border-color); height: 32px; }

/* ── Tabs ── */
.dcf-tabs { display: flex; padding: 0 16px; border-bottom: 2px solid var(--border-color); background: var(--bg-card); overflow-x: auto; scrollbar-width: none; }
.dcf-tabs::-webkit-scrollbar { display: none; }
.dcf-tab {
    display: flex; align-items: center; gap: 5px; padding: 9px 14px;
    font-size: 12px; font-weight: 600; cursor: pointer; color: var(--text-muted);
    border-bottom: 2px solid transparent; margin-bottom: -2px; white-space: nowrap;
    text-decoration: none;
}
.dcf-tab:hover { color: var(--primary-color); }
.dcf-tab.active { color: var(--primary-color); border-bottom-color: var(--primary-color); }
.dcf-badge { background: var(--bg-hover); color: var(--text-muted); border-radius: 99px; padding: 1px 6px; font-size: 10px; font-weight: 700; }
.dcf-tab.active .dcf-badge { background: #dbeafe; color: #1d4ed8; }

/* ── Content ── */
.dcf-content { padding: 14px 16px 20px; }

/* ── Day block ── */
.dcf-day { margin-bottom: 16px; border-radius: 10px; overflow: hidden; box-shadow: 0 1px 4px rgba(0,0,0,.06); }

.dcf-day-header {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    background: var(--bg-hover); border: 1px solid var(--border-color); border-bottom: none;
    padding: 9px 12px;
}
.dcf-day-left  { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; min-width: 0; }
.dcf-day-date  { font-weight: 700; font-size: 13px; color: var(--primary-color); }
.dcf-day-count { background: #dbeafe; color: #1d4ed8; border-radius: 99px; padding: 1px 9px; font-size: 11px; font-weight: 600; white-space: nowrap; }
.slip-ok   { background: #dcfce7; color: #15803d; border-radius: 99px; padding: 1px 9px; font-size: 11px; font-weight: 600; white-space: nowrap; }
.slip-warn { background: #fef9c3; color: #a16207; border-radius: 99px; padding: 1px 9px; font-size: 11px; font-weight: 600; white-space: nowrap; }
.balance-ok {
    background: #ecfdf5;
    color: #166534;
    border: 1px solid #86efac;
    border-radius: 99px;
    padding: 1px 9px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}
.balance-warn {
    background: #fef2f2;
    color: #b91c1c;
    border: 1px solid #ef4444;
    border-radius: 99px;
    padding: 1px 9px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

.collapse-btn {
    display: inline-flex; align-items: center; justify-content: center;
    width: 24px; height: 24px; border-radius: 6px; border: 1.5px solid var(--border-color);
    background: var(--bg-card); cursor: pointer; color: var(--text-muted); font-size: 10px;
    transition: all .15s; flex-shrink: 0;
}
.collapse-btn:hover { border-color: var(--primary-color); color: var(--primary-color); }

.dcf-day-summary { display: flex; gap: 14px; white-space: nowrap; flex-shrink: 0; }
.ds { font-size: 11px; font-weight: 700; }
.ds.in  { color: #16a34a; }
.ds.out { color: #dc2626; }
.ds.net { color: #2563eb; }
.center-badge {
    background:#1d4ed8; color:#fff; border-radius:6px; padding:2px 8px;
    font-size:11px; font-weight:700; white-space:nowrap;
}
.day-del-btn {
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-muted);
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
    padding: 4px 8px;
    cursor: pointer;
    opacity: .55;
    transition: color .15s, background .15s, border-color .15s, opacity .15s;
}
.day-del-btn:hover { background: #fff1f2; color: #b91c1c; border-color: #fecaca; opacity: 1; }

/* ── Table ── */
.tbl-wrap { overflow-x: auto; border: 1px solid var(--border-color); border-top: none; border-radius: 0 0 10px 10px; background: var(--bg-card); }
.tbl-wrap.dcf-collapsed { display: none !important; }
table.dcf-tbl { width: 100%; border-collapse: collapse; min-width: 860px; }

.dcf-tbl thead tr.grp-row th {
    font-size: 10px; font-weight: 700; text-align: center; padding: 5px 8px;
    border-bottom: 1px solid var(--border-color); text-transform: uppercase; letter-spacing: .3px;
}
.grp-info    { background: #f0f9ff; color: #0369a1; border-right: 2px solid #bae6fd; }
.grp-amount  { background: #fdf4ff; color: #7e22ce; border-right: 2px solid #e9d5ff; }
.grp-channel { background: #f0fdf4; color: #15803d; border-right: 2px solid #bbf7d0; }
.grp-manage  { background: var(--bg-hover); color: var(--text-muted); }

.dcf-tbl thead tr.col-row th {
    background: var(--bg-hover); font-size: 11px; font-weight: 700; color: var(--text-muted);
    padding: 7px 8px; text-align: right; white-space: nowrap; border-bottom: 2px solid var(--border-color);
}
.dcf-tbl thead tr.col-row th.left   { text-align: left; }
.dcf-tbl thead tr.col-row th.center { text-align: center; }
.dcf-tbl thead tr.col-row th.th-orig { color: #0f4c75; }
.dcf-tbl thead tr.col-row th.th-dest { color: #7c3aed; }
.bdr-r { border-right: 2px solid var(--border-color) !important; }

.dcf-tbl tbody tr { border-bottom: 1px solid var(--bg-hover); transition: background .1s; }
.dcf-tbl tbody tr:last-child { border-bottom: none; }
.dcf-tbl tbody tr:hover { background: var(--bg-hover); }
.dcf-tbl tbody tr.row-unbalanced td {
    background: #fff7f7;
    border-top: 1px solid #ef4444;
    border-bottom: 1px solid #ef4444;
}
.dcf-tbl tbody tr.row-unbalanced {
    outline: 1px solid #ef4444;
    outline-offset: -1px;
}
.dcf-tbl tbody tr.row-unbalanced td:first-child { border-left: 2px solid #ef4444; }
.dcf-tbl tbody tr.row-unbalanced td:last-child  { border-right: 2px solid #ef4444; }
.dcf-tbl tbody tr.row-unbalanced td.act {
    background: #fff7f7;
    border-top: 1px solid #ef4444;
    border-bottom: 1px solid #ef4444;
    border-right: 2px solid #ef4444;
}
.dcf-tbl tbody td { padding: 7px 8px; font-size: 12px; text-align: right; vertical-align: middle; }
.dcf-tbl tbody td.left   { text-align: left; }
.dcf-tbl tbody td.center { text-align: center; }
.dcf-tbl tbody td.bdr    { border-right: 2px solid var(--bg-hover); }

.row-in  td:first-child { border-left: 3px solid #16a34a; }
.row-out td:first-child { border-left: 3px solid #dc2626; }

/* tfoot */
.dcf-tbl tfoot tr { border-top: 2px solid var(--border-color); }
.dcf-tbl tfoot td { background: var(--bg-hover); font-weight: 700; padding: 8px 8px; font-size: 12px; text-align: right; }
.dcf-tbl tfoot td.left { text-align: left; color: var(--text-muted); font-size: 11px; font-weight: 600; }

/* badges / chips */
.tbadge { display: inline-flex; align-items: center; border-radius: 5px; padding: 2px 7px; font-size: 10px; font-weight: 700; white-space: nowrap; }
.tb-in     { background: #dcfce7; color: #15803d; }
.tb-out    { background: #fee2e2; color: #b91c1c; }
.tb-done   { background: #dcfce7; color: #15803d; }
.tb-unbalanced { background: #fee2e2; color: #b91c1c; border: 1px solid #ef4444; }
.tb-pending { background: #fef9c3; color: #a16207; border: 1px solid #facc15; }
.tb-info { background: #e0f2fe; color: #0c4a6e; border: 1px solid #7dd3fc; }
.tb-draft  { background: #fef9c3; color: #a16207; }

.chip { display: inline-flex; align-items: center; border-radius: 99px; padding: 2px 7px; font-size: 10px; font-weight: 700; white-space: nowrap; }
.chip-cash { background: #dcfce7; color: #15803d; }
.chip-trf  { background: #dbeafe; color: #1d4ed8; }

/* value colors */
.v-in   { color: #16a34a; font-weight: 700; }
.v-out  { color: #dc2626; font-weight: 700; }
.v-orig { color: #0f4c75; font-weight: 700; }
.v-dest { color: #7c3aed; font-weight: 700; }
.v-dim  { color: var(--text-muted); }
.v-net  { color: #2563eb; font-weight: 800; }

/* multi-slip cell */
.slip-multi { display:flex; flex-wrap:wrap; gap:3px; align-items:center; justify-content:center; }
.slip-thumb-item { display:inline-flex; align-items:center; gap:2px; background:#f0fdf4; border:1px solid #86efac; border-radius:6px; padding:2px 5px; }
.slip-thumb-btn  { border:none; background:none; cursor:pointer; display:flex; align-items:center; gap:3px; padding:1px 2px; border-radius:4px; }
.slip-thumb-btn:hover { background:#dcfce7; }
.slip-thumb-btn .sname { font-size:9px; color:#15803d; font-weight:600; max-width:55px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.slip-del-btn { border:none; background:none; cursor:pointer; color:#dc2626; font-size:9px; padding:1px 3px; border-radius:3px; line-height:1; }
.slip-del-btn:hover { background:#fee2e2; }
.slip-add-btn { display:inline-flex; align-items:center; gap:3px; border:1.5px dashed var(--border-color); border-radius:6px; padding:2px 7px; font-size:10px; color:var(--text-muted); background:none; cursor:pointer; white-space:nowrap; transition:all .15s; }
.slip-add-btn:hover { border-color:var(--primary-color); color:var(--primary-color); background:#eff6ff; }
.slip-cash-na { font-size:12px; color:var(--border-color); user-select:none; }
.slip-cnt { background:#dbeafe; color:#1d4ed8; border-radius:99px; padding:0 5px; font-size:9px; font-weight:700; }

/* slip (เก่า ใช้แค่ view) */
.slip-empty {
    display: inline-flex; align-items: center; gap: 4px;
    border: 1.5px dashed var(--border-color); border-radius: 6px;
    padding: 3px 8px; font-size: 11px; color: var(--text-muted);
    background: none; cursor: pointer; white-space: nowrap; transition: all .15s;
}
.slip-empty:hover { border-color: var(--primary-color); color: var(--primary-color); background: #eff6ff; }

.slip-done {
    display: inline-flex; align-items: center; gap: 5px;
    background: #f0fdf4; border: 1.5px solid #86efac;
    border-radius: 6px; padding: 2px 7px; cursor: pointer; white-space: nowrap;
}
.slip-done .sname { font-size: 10px; color: #15803d; font-weight: 600; max-width: 90px; overflow: hidden; text-overflow: ellipsis; }
.slip-del { border: none; background: none; font-size: 10px; color: #dc2626; cursor: pointer; padding: 1px 3px; border-radius: 3px; }
.slip-del:hover { background: #fee2e2; }

/* action col */
.act { white-space: nowrap; }
.act-wrap { display: inline-flex; gap: 2px; justify-content: center; align-items: center; }
.act-wrap a, .act-wrap button { border: none; background: none; cursor: pointer; padding: 4px 5px; border-radius: 5px; font-size: 12px; color: var(--text-muted); text-decoration: none; }
.act-wrap a:hover, .act-wrap button:hover { background: var(--bg-hover); color: var(--primary-color); }

/* ── Modal ── */
.dcf-modal-overlay {
    display: none; position: fixed; inset: 0;
    background: rgba(0,0,0,.45); backdrop-filter: blur(3px);
    z-index: 9999; align-items: center; justify-content: center;
}
.dcf-modal-overlay.open { display: flex; }
.dcf-modal-box { background: var(--bg-card); border-radius: 14px; width: 460px; max-width: 95vw; overflow: hidden; box-shadow: 0 20px 60px rgba(0,0,0,.25); }
.dcf-modal-head { display: flex; align-items: center; justify-content: space-between; padding: 13px 16px; border-bottom: 1px solid var(--border-color); background: var(--bg-hover); }
.dcf-modal-head h3 { font-size: 14px; font-weight: 700; color: var(--primary-color); }
.dcf-modal-close { border: none; background: none; font-size: 17px; cursor: pointer; color: var(--text-muted); padding: 3px 7px; border-radius: 5px; }
.dcf-modal-close:hover { background: var(--bg-hover); }
.dcf-modal-body { padding: 16px; }
.dcf-modal-foot { display: flex; justify-content: flex-end; gap: 8px; padding: 11px 16px; border-top: 1px solid var(--border-color); background: var(--bg-hover); }

.drop-zone {
    border: 2px dashed var(--border-color); border-radius: 10px; padding: 32px 20px;
    text-align: center; cursor: pointer; background: var(--bg-hover); transition: all .2s;
}
.drop-zone:hover, .drop-zone.over { border-color: var(--primary-color); background: #eff6ff; }
.drop-zone .dz-icon  { font-size: 32px; margin-bottom: 8px; }
.drop-zone .dz-title { font-size: 13px; font-weight: 700; }
.drop-zone .dz-sub   { font-size: 11px; color: var(--text-muted); margin-top: 3px; }
.drop-zone input[type=file] { display: none; }

.preview-wrap { display: none; flex-direction: column; align-items: center; gap: 10px; }
.preview-wrap.show { display: flex; }
.preview-wrap img { max-width: 100%; max-height: 300px; border-radius: 8px; border: 1px solid var(--border-color); }
.preview-fname { font-size: 11px; color: var(--text-muted); }

/* ── Bottom bar ── */
.dcf-bottombar {
    position: fixed; bottom: 0; left: var(--sidebar-width, 260px); right: 0;
    background: var(--bg-card); border-top: 1px solid var(--border-color);
    padding: 10px 16px; display: flex; align-items: center; justify-content: space-between;
    box-shadow: 0 -2px 10px rgba(0,0,0,.06); z-index: 100;
    transition: left 0.3s ease-in-out;
}
.sidebar-nav.collapsed ~ .main-content-pusher .dcf-bottombar {
    left: var(--sidebar-width-collapsed, 75px);
}
@media (max-width: 992px) {
    .dcf-bottombar { left: 0; }
}
.bb-totals { display: flex; }
.bb-item { display: flex; flex-direction: column; align-items: center; padding: 0 14px; border-right: 1px solid var(--border-color); }
.bb-item:last-child { border-right: none; }
.bb-label { font-size: 10px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; letter-spacing: .3px; }
.bb-val   { font-size: 15px; font-weight: 800; margin-top: 1px; }
.bb-actions { display: flex; gap: 8px; }

/* empty state */
.dcf-empty { text-align: center; padding: 48px 20px; color: var(--text-muted); }
.dcf-empty i { font-size: 36px; margin-bottom: 10px; display: block; }
/* ── Collapsed day summary strip ── */
.dcf-day-summary-strip {
  display: none;
  align-items: center; gap: 20px; flex-wrap: wrap;
  padding: 8px 14px;
  border: 1px solid var(--border-color); border-top: none;
  border-radius: 0 0 10px 10px;
  background: var(--bg-card);
  font-size: 12px;
}
.dss-label { color: var(--text-muted); font-weight: 600; font-size: 11px; margin-right: 4px; }
.dss-sep   { width: 1px; height: 16px; background: var(--border-color); }
.dss-item  { display: flex; align-items: center; gap: 4px; font-size: 12px; }
.dss-item .dss-k { color: var(--text-muted); font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: .3px; }
.dss-item .dss-v { font-weight: 700; }
.dss-print-btn {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 4px 12px; font-size: 11px; font-weight: 700;
  border: 1.5px solid #2563eb; border-radius: 6px;
  background: #eff6ff; color: #2563eb; cursor: pointer; white-space: nowrap;
  transition: all .15s;
}
.dss-print-btn:hover { background: #2563eb; color: #fff; }
/* DC subtotal row */
.dc-subtotal-row { background:#eff6ff; border-top:2px solid #93c5fd; border-bottom:2px solid #93c5fd; }
.dc-sub-label { font-weight:700; color:#1e40af; font-size:.83rem; padding:5px 8px; }
.dc-sub-label i { margin-right:4px; }
.dc-sub-count { text-align:center; font-weight:700; color:#374151; font-size:.83rem; }
.dc-sub-cash { text-align:right; font-weight:700; color:#16a34a; font-size:.83rem; padding-right:12px; }

/* ── Bulk select ── */
.row-checkbox { width:15px; height:15px; accent-color:#dc2626; cursor:pointer; }
.th-check, .td-check { width:28px; padding:4px 6px !important; text-align:center !important; }
.bulk-bar {
  display:none; align-items:center; gap:10px; flex-wrap:wrap;
  background:#fee2e2; border-bottom:2px solid #ef4444;
  padding:7px 14px; font-size:12px; font-weight:700; color:#b91c1c;
}
.bulk-bar.show { display:flex; }
.bulk-del-btn { background:#dc2626; color:#fff; border:none; padding:4px 12px; border-radius:6px; cursor:pointer; font-size:11px; font-weight:700; }
.bulk-del-btn:hover { background:#b91c1c; }
.bulk-cancel-btn { background:none; border:1.5px solid #ef4444; color:#b91c1c; border-radius:6px; padding:3px 10px; cursor:pointer; font-size:11px; font-weight:700; }

/* action buttons per row */
.act { white-space:nowrap; }
.act-edit { display:inline-flex; align-items:center; color:var(--text-muted); padding:3px 5px; border-radius:4px; border:none; background:none; cursor:pointer; font-size:.82rem; transition:color .15s,background .15s; }
.act-edit:hover { color:#2563eb; background:#eff6ff; }
/* edit modal fields */
.em-label { display:block; font-size:.74rem; font-weight:700; color:var(--text-muted); text-transform:uppercase; letter-spacing:.3px; margin-bottom:.2rem; }
.em-inp { width:100%; padding:.42rem .65rem; border:1.5px solid var(--border-color); border-radius:6px; background:var(--bg-card); color:var(--text-primary); font-size:.9rem; box-sizing:border-box; }
.em-inp:focus { outline:none; border-color:var(--primary-color); }
.act-del { background:none; border:none; cursor:pointer; color:var(--text-muted); padding:3px 5px; border-radius:4px; transition:color .15s,background .15s; font-size:.82rem; }
.act-del:hover { color:#dc2626; background:#fef2f2; }
/* bottom bar new buttons */
.btn-outline-warning { border:1.5px solid #ea580c; color:#ea580c; background:transparent; }
.btn-outline-warning:hover { background:#ea580c; color:#fff; }
/* ปุ่มหลัก "เพิ่มรายการ" ให้เด่น (ทำหน้าที่เหมือน FAB บนแถบที่ติดล่างตลอด) */
.btn-add-primary { background:#ea580c; color:#fff; border:1.5px solid #ea580c; font-weight:700; padding:.5rem 1.1rem; box-shadow:0 2px 10px rgba(234,88,12,.4); }
.btn-add-primary:hover { background:#c2410c; border-color:#c2410c; color:#fff; }
.btn-outline-success { border:1.5px solid #16a34a; color:#15803d; background:transparent; }
.btn-outline-success:hover { background:#16a34a; color:#fff; }
/* เมนู ⋯ เพิ่มเติม (เก็บปุ่มอันตราย) */
.bb-more { position:relative; display:inline-flex; }
.bb-more-menu { position:absolute; bottom:calc(100% + 8px); right:0; background:var(--bg-card); border:1px solid var(--border-color); border-radius:8px; box-shadow:0 8px 28px rgba(0,0,0,.2); padding:6px; min-width:215px; display:none; z-index:60; }
.bb-more-menu.open { display:block; }
.bb-more-item { display:flex; align-items:center; gap:.55rem; width:100%; padding:.55rem .7rem; border:none; background:none; cursor:pointer; border-radius:6px; font-size:.86rem; color:var(--text-primary); text-align:left; text-decoration:none; box-sizing:border-box; }
.bb-more-item:hover { background:var(--bg-hover); }
.bb-more-item.danger { color:#dc2626; }
.bb-more-item.danger:hover { background:#fef2f2; }
.bb-more-sep { height:1px; background:var(--border-color); margin:5px 4px; }
/* เว้นที่ฝั่งขวาให้ปุ่มลอย (กระดิ่ง/ราคาน้ำมัน) ไม่ทับปุ่มบนแถบ */
@media (min-width: 993px) { .dcf-bottombar { padding-right: 104px; } }
/* ── ยุบ/กางคอลัมน์ละเอียด: เมื่อยุบ ซ่อนคอลัมน์ที่ทำเครื่องหมาย col-opt ── */
.dcf-tbl.dcf-collapsed .col-opt { display: none; }
#dcf-col-toggle.active { background: #eef2ff; border-color: #6366f1; color: #4338ca; }
#dcf-col-toggle i { font-size: 12px; }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>

<?php if (!empty($_SESSION['flash_success'])): ?>
<div id="dcf-flash" style="margin:10px 16px 0;padding:10px 14px;background:#dcfce7;border:1px solid #86efac;border-radius:8px;color:#15803d;font-size:.9rem;display:flex;align-items:center;gap:8px;">
  <i class="fas fa-circle-check"></i>
  <span><?= htmlspecialchars($_SESSION['flash_success']) ?></span>
  <button onclick="this.parentElement.remove()" style="margin-left:auto;background:none;border:none;cursor:pointer;color:#15803d;font-size:1rem;">✕</button>
</div>
<script>setTimeout(()=>{const el=document.getElementById('dcf-flash');if(el)el.remove();},6000);</script>
<?php unset($_SESSION['flash_success']); ?>
<?php endif; ?>


<div class="dcf-wrap">

<!-- ── Summary Cards ── -->
<div class="dcf-cards">
  <div class="dcf-card c-green">
    <div class="dcf-card-label">รับรวม</div>
    <div class="dcf-card-val"><?= fmt($totalIn) ?></div>
    <div class="dcf-card-unit">บาท</div>
  </div>
  <div class="dcf-card c-red">
    <div class="dcf-card-label">จ่ายรวม</div>
    <div class="dcf-card-val"><?= fmt($totalOut) ?></div>
    <div class="dcf-card-unit">บาท</div>
  </div>
  <div class="dcf-card c-blue">
    <div class="dcf-card-label">คงเหลือสุทธิ</div>
    <div class="dcf-card-val"><?= fmt($totalIn - $totalOut) ?></div>
    <div class="dcf-card-unit">บาท</div>
  </div>
  <div class="dcf-card c-orange">
    <div class="dcf-card-label">รับเงินสด</div>
    <div class="dcf-card-val"><?= fmt($totalCash) ?></div>
    <div class="dcf-card-unit">บาท</div>
  </div>
  <div class="dcf-card c-purple">
    <div class="dcf-card-label">โอนบัญชี</div>
    <div class="dcf-card-val"><?= fmt($totalTransfer) ?></div>
    <div class="dcf-card-unit">บาท</div>
  </div>
  <div class="dcf-card c-gray">
    <div class="dcf-card-label">รายการทั้งหมด</div>
    <div class="dcf-card-val"><?= $totalCount ?></div>
    <div class="dcf-card-unit">รายการ</div>
  </div>
</div>

<!-- ── Filter Bar ── -->
<form method="GET" class="dcf-filters">
  <div class="dcf-fg">
    <label>จาก</label>
    <input type="date" name="from" value="<?= htmlspecialchars($filterFrom) ?>">
  </div>
  <div class="dcf-fg">
    <label>ถึง</label>
    <input type="date" name="to" value="<?= htmlspecialchars($filterTo) ?>">
  </div>
  <div class="dcf-fg wide">
    <label>ค้นหา</label>
    <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="หมวด, รายละเอียด, ลูกค้า…">
  </div>
  <div class="dcf-fg">
    <label>สาขา</label>
    <select name="center_id">
      <option value="0">ทั้งหมด</option>
      <?php foreach ($centers as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= $filterCenter === (int)$c['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($c['center_code'] . ' - ' . $c['center_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="dcf-divider"></div>
  <button type="submit" class="btn btn-sm btn-primary" style="height:32px">
    <i class="fas fa-search"></i> ค้นหา
  </button>
  <a href="?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>" class="btn btn-sm btn-outline-secondary" style="height:32px;display:inline-flex;align-items:center">ล้าง</a>
  <button type="button" id="dcf-col-toggle" class="btn btn-sm btn-outline-secondary"
          style="height:32px;display:inline-flex;align-items:center;gap:5px;margin-left:auto"
          onclick="toggleDcfColumns()" title="ยุบ/กางคอลัมน์รับต้นทาง·ปลายทาง·เงินสด·โอน·เครดิต·ช่องทาง">
    <i class="fas fa-table-columns"></i> <span id="dcf-col-toggle-txt">แสดงคอลัมน์ละเอียด</span>
  </button>
</form>

<!-- ── Tabs ── -->
<div class="dcf-tabs">
  <?php
  $allCount = count($allRows);
  $qstr = http_build_query(['from' => $filterFrom, 'to' => $filterTo, 'q' => $search]);
  ?>
  <a class="dcf-tab <?= $filterCenter === 0 ? 'active' : '' ?>"
     href="?<?= $qstr ?>&center_id=0">
    ทั้งหมด <span class="dcf-badge"><?= $allCount ?></span>
  </a>
  <?php foreach ($centers as $c): ?>
    <?php $cnt = $centerCounts[(int)$c['id']] ?? 0; ?>
    <a class="dcf-tab <?= $filterCenter === (int)$c['id'] ? 'active' : '' ?>"
       href="?<?= $qstr ?>&center_id=<?= (int)$c['id'] ?>">
      <?= htmlspecialchars($c['center_name']) ?>
      <span class="dcf-badge"><?= $cnt ?></span>
    </a>
  <?php endforeach; ?>
</div>

<!-- ── Content ── -->
<div class="dcf-content">


<?php if (empty($byDate)): ?>
  <div class="dcf-empty">
    <i class="fas fa-inbox"></i>
    ไม่พบข้อมูลในช่วงวันที่ที่เลือก
  </div>
<?php else: ?>
  <?php foreach ($byDate as $date => $centerGroups): ?>
  <?php foreach ($centerGroups as $centerId => $rows): ?>
    <?php
    $centerInfo = $centersMap[$centerId] ?? null;
    $centerCode = $centerInfo['center_code'] ?? '';
    $centerName = $centerInfo['center_name'] ?? '';
    $dayIn  = array_sum(array_column(array_filter($rows, fn($r) => $r['row_type'] === 'received'), 'sys_amount'));
    $dayOut = array_sum(array_column(array_filter($rows, fn($r) => $r['row_type'] === 'payment'),  'total_paid'));
    $dayNet = $dayIn - $dayOut;
    $dayUnbalancedWork = 0;
    foreach ($rows as $workRow) {
        if (($workRow['row_type'] ?? '') !== 'received') {
            continue;
        }
        if ((float) ($workRow['credit_amount'] ?? 0) > 0) {
            continue; // ignore credit rows for now
        }
        $sys = (float) ($workRow['sys_amount'] ?? 0);
        $origin = (float) ($workRow['origin_collect'] ?? 0);
        $dest = (float) ($workRow['dest_collect'] ?? 0);
        if (abs(round($sys - ($origin + $dest), 2)) > 0.01) {
            $dayUnbalancedWork++;
        }
    }
    $isBalanced = $dayUnbalancedWork === 0;
    $dayCount = count($rows);
    $daySlips = 0;
    foreach ($rows as $_r) {
        if (!empty($slipsMap[$_r['row_type']][(int)$_r['row_id']])) $daySlips++;
    }
    $slipLabel = $daySlips . '/' . $dayCount;
    $slipClass = $daySlips === $dayCount ? 'slip-ok' : 'slip-warn';
    $slipIcon  = $daySlips === $dayCount ? '✅' : '⚠';
    $dayOrigSum  = array_sum(array_column($rows, 'origin_collect'));
    $dayDestSum  = array_sum(array_column($rows, 'dest_collect'));
    $dayCashSum  = array_sum(array_column(array_filter($rows, fn($r) => $r['row_type'] === 'received'), 'cash_amount'))
               - array_sum(array_column(array_filter($rows, fn($r) => $r['row_type'] === 'payment'), 'cash_amount'));
    $dayTrfSum   = array_sum(array_column(array_filter($rows, fn($r) => $r['row_type'] === 'received'), 'transfer_amount'))
               - array_sum(array_column(array_filter($rows, fn($r) => $r['row_type'] === 'payment'), 'transfer_amount'));
    // รายจ่ายแสดง 0 ในคอลัมน์ยอดในระบบ → นับ 0 ในผลรวมท้ายวันด้วย
    $daySysSum   = array_sum(array_map(static function ($r) {
        if ($r['row_type'] === 'payment') return 0.0;
        return (float)($r['sys_amount'] ?? 0);
    }, $rows));
    $dayIsClosed = false;
    if (!empty($rows)) {
        $dayIsClosed = true;
        foreach ($rows as $_chk) {
            if (($_chk['journal_status'] ?? '') !== 'closed') { $dayIsClosed = false; break; }
        }
    }
    $dayRecordNo = $rows[0]['record_no'] ?? '-';
    $lineNo = 0;
    // กาง "วันนี้" อัตโนมัติ (ลดคลิก) — วันอื่นพับไว้
    $collapsed = ($date !== date('Y-m-d'));
    ?>
    <div class="dcf-day">
      <div class="dcf-day-header">
        <div class="dcf-day-left">
          <button class="collapse-btn" onclick="toggleDay(this)" title="<?= $collapsed ? 'ขยาย' : 'พับ/ขยาย' ?>"><?= $collapsed ? '▶' : '▼' ?></button>
          <span class="dcf-day-date">📅 <?= thaiDateFull($date) ?></span>
          <?php if ($centerCode): ?>
          <span class="center-badge"><?= htmlspecialchars($centerCode) ?></span>
          <?php endif; ?>
          <span class="dcf-day-count"><?= $dayCount ?> รายการ</span>
          <span class="<?= $slipClass ?>"><?= $slipIcon ?> สลิป <?= $slipLabel ?></span>
          <span class="<?= $isBalanced ? 'balance-ok' : 'balance-warn' ?>">
            <?= $isBalanced ? 'สมดุลงาน' : ('ไม่สมดุลงาน ' . $dayUnbalancedWork . ' แถว') ?>
          </span>
        </div>
        <div class="dcf-day-summary">
          <span class="ds in">▲ รับ <?= fmt($dayIn) ?></span>
          <span class="ds out">▼ จ่าย <?= fmt($dayOut) ?></span>
          <span class="ds net">= <?= fmt($dayNet) ?> บาท</span>
          <button type="button" class="day-del-btn" onclick="confirmDeleteDay('<?= htmlspecialchars($date, ENT_QUOTES) ?>', <?= $centerId ?>)">
            <i class="fas fa-trash-alt"></i> ลบวันนี้
          </button>
        </div>
      </div>
      <div class="tbl-wrap<?= $collapsed ? ' dcf-collapsed' : '' ?>">
      <div class="bulk-bar" id="bulk-<?= $date ?>-<?= $centerId ?>">
        <i class="fas fa-check-square"></i>
        <span class="bulk-count"></span>
        <button class="bulk-del-btn" onclick="bulkDelete(this)"><i class="fas fa-trash-alt"></i> ลบที่เลือก</button>
        <button class="bulk-cancel-btn" onclick="clearSelection(this)">ยกเลิก</button>
      </div>
      <table class="dcf-tbl">
        <thead>
          <tr class="grp-row">
            <th class="grp-info" colspan="5">ข้อมูลรายการ</th>
            <th class="grp-amount" colspan="5" data-cs-full="5" data-cs-min="1">ยอดคำนวณ</th>
            <th class="grp-channel" colspan="3" data-cs-full="3" data-cs-min="1">ช่องทางรับเงิน</th>
            <th class="grp-manage" colspan="2">จัดการ</th>
          </tr>
          <tr class="col-row">
            <th class="th-check">
              <input type="checkbox" class="row-checkbox select-all-cb"
                     onchange="toggleSelectAll(this)"
                     title="เลือกทั้งหมด">
            </th>
            <th class="left" style="width:32px">#</th>
            <th class="left" style="width:52px">ประเภท</th>
            <th class="left" style="min-width:150px">หมวด / รายละเอียด</th>
            <th class="left bdr-r" style="min-width:120px">ลูกค้า</th>
            <th style="width:88px">ยอดในระบบ</th>
            <th class="th-orig col-opt" style="width:96px">รับต้นทาง</th>
            <th class="th-dest col-opt" style="width:96px">รับปลายทาง</th>
            <th class="col-opt" style="width:88px">รับเงินสด</th>
            <th class="bdr-r col-opt" style="width:80px">โอนบัญชี</th>
            <th class="col-opt" style="width:72px">เครดิต</th>
            <th class="col-opt" style="width:68px">ช่องทาง</th>
            <th class="center bdr-r" style="min-width:110px">สลิป</th>
            <th style="width:78px">สถานะ</th>
            <th class="center" style="width:56px">Action</th>
          </tr>
        </thead>
        <tbody>
        <?php
        // ── BS-NET: sort ตาม DC แล้วแทรก subtotal row ──────────────────────
        $_isNet = in_array($centerId, [3], true); // center_id 3 = บัญชีเครือข่าย
        // รับ row: DC อยู่ใน category; จ่าย row: DC อยู่ใน detail (item_description)
        $_dcKey = function(array $r): string {
            $k = ($r['row_type'] === 'received') ? ($r['category'] ?? '') : ($r['detail'] ?? '');
            return in_array($k, ['-', '(ไม่ระบุ)', ''], true) ? '' : $k;
        };
        if ($_isNet) {
            usort($rows, fn($a, $b) => strnatcasecmp($_dcKey($a), $_dcKey($b)));
        }
        $_prevDC = null; $_dcSys = 0; $_dcOrigin = 0; $_dcDest = 0; $_dcCash = 0; $_dcTransfer = 0; $_dcCount = 0;
        ?>
        <?php foreach ($rows as $row): ?>
          <?php
          // ── แทรก subtotal เมื่อ DC เปลี่ยน (BS-NET ทุก row ที่มี DC key) ──
          $_curDCKey = $_dcKey($row);
          if ($_isNet && $_curDCKey !== '') {
              $_curDC = $_curDCKey;
              if ($_prevDC !== null && $_curDC !== $_prevDC && $_dcCount > 0): ?>
          <tr class="dc-subtotal-row">
            <td colspan="3" class="dc-sub-label"><i class="fas fa-layer-group"></i> รวม <?= htmlspecialchars($_prevDC) ?></td>
            <td class="dc-sub-count"><?= number_format($_dcCount) ?> ใบ</td>
            <td></td>
            <td class="dc-sub-amt"><?= number_format($_dcSys, 2) ?></td>
            <td class="dc-sub-amt v-orig"><?= number_format($_dcOrigin, 2) ?></td>
            <td class="dc-sub-amt v-dest"><?= number_format($_dcDest, 2) ?></td>
            <td class="dc-sub-amt dc-sub-cash"><?= number_format($_dcCash, 2) ?></td>
            <td class="dc-sub-amt"><?= number_format($_dcTransfer, 2) ?></td>
            <td colspan="5"></td>
          </tr>
          <?php
              endif;
              if ($_prevDC !== $_curDC) { $_dcSys = 0; $_dcOrigin = 0; $_dcDest = 0; $_dcCash = 0; $_dcTransfer = 0; $_dcCount = 0; }
              $_dcSys      += (float)($row['sys_amount']       ?? 0);
              $_dcOrigin   += (float)($row['origin_collect']   ?? 0);
              $_dcDest     += (float)($row['dest_collect']     ?? 0);
              $_dcCash     += (float)($row['cash_amount']      ?? 0);
              $_dcTransfer += (float)($row['transfer_amount']  ?? 0);
              $_dcCount++;
              $_prevDC = $_curDC;
          }
          $lineNo++;
          $isRec   = $row['row_type'] === 'received';
          $rowCls  = $isRec ? 'row-in' : 'row-out';
          $badgeCls = $isRec ? 'tb-in' : 'tb-out';
          $label    = $isRec ? 'รับ' : 'จ่าย';
          $slipPath = $row['slip_path'] ?? '';
          $slipName = $slipPath ? basename($slipPath) : '';
          $hasSlip  = $slipPath !== '';
          $isTransfer = (float) $row['transfer_amount'] > 0;
          $channel  = $isTransfer ? 'chip-trf' : 'chip-cash';
          $channelTxt = $isTransfer ? 'โอน' : 'เงินสด';
          // รายจ่ายแนบสลิปได้เสมอ / รายรับเฉพาะที่เป็นการโอน
          $canAttachSlip = !$isRec || $isTransfer;
          $jobExpected = $isRec
              ? (float) ($row['sys_amount'] ?? 0)
              : (float) ($row['total_paid'] ?? 0);
          $jobActual = $isRec
              ? (float) ($row['origin_collect'] ?? 0) + (float) ($row['dest_collect'] ?? 0)
              : (float) ($row['total_paid'] ?? 0);
          $jobDiff = round($jobExpected - $jobActual, 2);
          $isJobBalanced = abs($jobDiff) <= 0.01;

          // Temporary rule: exclude credit work from unbalanced highlight/status.
          // Accounting team requested to ignore credit rows for now.
          $hasCredit = $isRec && (float) ($row['credit_amount'] ?? 0) > 0;
          if ($hasCredit) {
              $isJobBalanced = true;
              $jobDiff = 0.0;
          }
          $rowDiff = $jobDiff;
          $isRowBalanced = $isJobBalanced;

          $isCashInBalanced = true;
          $cashInDiff = 0.0;
          if ($isRec) {
              $cashInExpected = (float) ($row['origin_collect'] ?? 0);
              $cashInActual = (float) ($row['cash_amount'] ?? 0) + (float) ($row['transfer_amount'] ?? 0);
              $cashInDiff = round($cashInExpected - $cashInActual, 2);
              $isCashInBalanced = abs($cashInDiff) <= 0.01;
          }
          ?>
          <tr class="<?= $rowCls ?><?= $isJobBalanced ? '' : ' row-unbalanced' ?>" data-row-id="<?= (int)$row['row_id'] ?>" data-row-type="<?= $row['row_type'] ?>">
            <td class="td-check">
              <input type="checkbox" class="row-checkbox row-cb"
                     onchange="onRowCheck(this)">
            </td>
            <td class="left v-dim"><?= $lineNo ?></td>
            <td class="left"><span class="tbadge <?= $badgeCls ?>"><?= $label ?></span></td>
            <td class="left">
              <?= htmlspecialchars($row['category']) ?>
              <?php if ($row['detail'] !== '-'): ?>
                <br><small style="color:var(--text-muted)"><?= htmlspecialchars(mb_strimwidth($row['detail'], 0, 40, '…')) ?></small>
              <?php endif; ?>
            </td>
            <td class="left bdr">
              <?php if ((int)$row['customer_id'] > 0): ?>
                <a href="<?= BASE_URL ?>pages/accounting/accounting_customers.php?customer_id=<?= (int)$row['customer_id'] ?>"
                   style="color:inherit;text-decoration:none;border-bottom:1px dashed var(--text-muted)"
                   title="ดูข้อมูลลูกค้าบัญชี">
                  <?= htmlspecialchars(mb_strimwidth($row['customer_name'], 0, 30, '…')) ?>
                </a>
              <?php else: ?>
                <?= htmlspecialchars(mb_strimwidth($row['customer_name'], 0, 30, '…')) ?>
              <?php endif; ?>
            </td>
            <td><?= !$isRec ? fmt(0) : fmt((float)$row['sys_amount']) ?></td>
            <td class="col-opt <?= $isRec ? 'v-orig' : 'v-dim' ?>"><?= fmt((float)$row['origin_collect']) ?></td>
            <td class="col-opt <?= $isRec ? 'v-dest' : 'v-dim' ?>"><?= fmt((float)$row['dest_collect']) ?></td>
            <td class="col-opt <?= $isRec ? 'v-in' : 'v-out' ?>"><?= fmt((float)$row['cash_amount']) ?></td>
            <td class="col-opt bdr"><?= fmt((float)$row['transfer_amount']) ?></td>
            <td class="col-opt <?= (float)$row['credit_amount'] > 0 ? 'v-dest' : 'v-dim' ?>"><?= fmt((float)$row['credit_amount']) ?></td>
            <td class="col-opt"><span class="chip <?= $channel ?>"><?= $channelTxt ?></span></td>
            <?php
            $rowSlips   = $slipsMap[$row['row_type']][(int)$row['row_id']] ?? [];
            $rowSlipCnt = count($rowSlips);
            $canAdd     = $rowSlipCnt < 5;
            $cKey       = $row['row_type'] . '-' . (int)$row['row_id'];
            ?>
            <td class="center bdr">
              <div class="slip-multi" id="slips-<?= $cKey ?>"
                   data-row-id="<?= (int)$row['row_id'] ?>" data-row-type="<?= $row['row_type'] ?>"
                   data-can-attach="<?= $canAttachSlip ? '1' : '0' ?>">
                <?php foreach ($rowSlips as $sl): ?>
                  <div class="slip-thumb-item" id="slip-item-<?= $sl['id'] ?>">
                    <button class="slip-thumb-btn"
                            onclick="viewSlip('<?= BASE_URL . htmlspecialchars($sl['path'], ENT_QUOTES) ?>')"
                            title="<?= htmlspecialchars($sl['name'], ENT_QUOTES) ?>">
                      <i class="fas fa-file-image" style="color:#16a34a;font-size:13px"></i>
                      <span class="sname"><?= htmlspecialchars(mb_strimwidth($sl['name'], 0, 8, '…')) ?></span>
                    </button>
                    <button class="slip-del-btn"
                            onclick="removeSlip(<?= $sl['id'] ?>, '<?= $cKey ?>')"
                            title="ลบสลิป">✕</button>
                  </div>
                <?php endforeach; ?>
                <?php if (!$canAttachSlip): ?>
                  <?php if ($rowSlipCnt === 0): ?>
                    <span class="slip-cash-na" title="รายรับเงินสดไม่ต้องแนบสลิป">—</span>
                  <?php endif; ?>
                <?php elseif ($canAdd): ?>
                  <button class="slip-add-btn"
                          onclick="triggerSlipUpload(<?= (int)$row['row_id'] ?>, '<?= $row['row_type'] ?>')">
                    <i class="fas fa-paperclip"></i>
                    <?= $rowSlipCnt === 0 ? 'แนบสลิป' : 'เพิ่ม' ?>
                    <?php if ($rowSlipCnt > 0): ?>
                      <span class="slip-cnt"><?= $rowSlipCnt ?>/5</span>
                    <?php endif; ?>
                  </button>
                <?php else: ?>
                  <span style="font-size:10px;color:#16a34a;font-weight:700">5/5 ✓</span>
                <?php endif; ?>
              </div>
            </td>
            <?php if ($row['journal_status'] === 'closed'): ?>
            <td><span class="tbadge" style="background:#dcfce7;color:#15803d">ปิดยอด</span></td>
            <?php else: ?>
            <td>
              <?php if ($isJobBalanced): ?>
                <span class="tbadge tb-done">สมดุล</span>
              <?php else: ?>
                <span class="tbadge tb-unbalanced">ไม่สมดุล <?= fmt(abs($rowDiff)) ?></span>
              <?php endif; ?>
            </td>
            <?php endif; ?>
            <td class="act">
              <div class="act-wrap">
                <button class="act-edit" onclick="openEditModal(<?= (int)$row['row_id'] ?>, '<?= $row['row_type'] ?>')" title="แก้ไข"><i class="fas fa-pen-to-square"></i></button>
                <button class="act-del" onclick="deleteRow(<?= (int)$row['row_id'] ?>, '<?= $row['row_type'] ?>', this)" title="ลบรายการ"><i class="fas fa-trash-alt"></i></button>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php // subtotal ของ DC กลุ่มสุดท้าย (BS-NET)
        if ($_isNet && $_prevDC !== null && $_dcCount > 0): ?>
        <tr class="dc-subtotal-row">
          <td colspan="3" class="dc-sub-label"><i class="fas fa-layer-group"></i> รวม <?= htmlspecialchars($_prevDC) ?></td>
          <td class="dc-sub-count"><?= number_format($_dcCount) ?> ใบ</td>
          <td></td>
          <td class="dc-sub-amt"><?= number_format($_dcSys, 2) ?></td>
          <td class="dc-sub-amt v-orig"><?= number_format($_dcOrigin, 2) ?></td>
          <td class="dc-sub-amt v-dest"><?= number_format($_dcDest, 2) ?></td>
          <td class="dc-sub-amt dc-sub-cash"><?= number_format($_dcCash, 2) ?></td>
          <td class="dc-sub-amt"><?= number_format($_dcTransfer, 2) ?></td>
          <td colspan="5"></td>
        </tr>
        <?php endif; ?>
        </tbody>
        <tfoot>
          <tr>
            <td class="left" colspan="5">รวมวันที่ <?= date('d/m/', strtotime($date)) . ((int)date('Y', strtotime($date)) + 543) ?></td>
            <td><?= fmt($daySysSum) ?></td>
            <td class="v-orig"><?= fmt($dayOrigSum) ?></td>
            <td class="v-dest"><?= fmt($dayDestSum) ?></td>
            <td class="v-in"><?= fmt($dayCashSum) ?></td>
            <td><?= fmt($dayTrfSum) ?></td>
            <td class="v-dim">0.00</td>
            <td colspan="4" data-cs-full="4" data-cs-min="3"></td>
          </tr>
        </tfoot>
      </table>
      </div>
      <div class="dcf-day-summary-strip" data-date="<?= htmlspecialchars($date) ?>" data-center-id="<?= $centerId ?>"
           style="<?= $collapsed ? 'display:flex' : '' ?>">
        <span class="dss-label">รวม <?= date('d/m/', strtotime($date)) . ((int)date('Y', strtotime($date)) + 543) ?></span>
        <span class="dss-sep"></span>
        <span class="dss-item"><span class="dss-k">เลขที่</span><span class="dss-v" style="color:#0369a1"><?= htmlspecialchars($dayRecordNo) ?></span></span>
        <span class="dss-sep"></span>
        <span class="dss-item"><span class="dss-k">ยอดรวม</span><span class="dss-v"><?= fmt($daySysSum) ?></span></span>
        <span class="dss-item"><span class="dss-k">ต้นทาง</span><span class="dss-v v-orig"><?= fmt($dayOrigSum) ?></span></span>
        <span class="dss-item"><span class="dss-k">ปลายทาง</span><span class="dss-v v-dest"><?= fmt($dayDestSum) ?></span></span>
        <span class="dss-item"><span class="dss-k">เงินสด</span><span class="dss-v v-in"><?= fmt($dayCashSum) ?></span></span>
        <span class="dss-item"><span class="dss-k">โอน</span><span class="dss-v" style="color:#7c3aed"><?= fmt($dayTrfSum) ?></span></span>
        <span class="dss-sep"></span>
        <span class="dss-item"><span class="dss-k">รับ</span><span class="dss-v v-in"><?= fmt($dayIn) ?></span></span>
        <span class="dss-item"><span class="dss-k">จ่าย</span><span class="dss-v v-out"><?= fmt($dayOut) ?></span></span>
        <span class="dss-item"><span class="dss-k">คงเหลือ</span><span class="dss-v v-net"><?= fmt($dayNet) ?></span></span>
        <button class="dss-print-btn" onclick="printDay('<?= htmlspecialchars($date) ?>')" style="margin-left:auto">
          <i class="fas fa-print"></i> พิมพ์
        </button>
      </div>
    </div>
  <?php endforeach; // center loop ?>
  <?php endforeach; // date loop ?>
<?php endif; ?>
</div><!-- /content -->

<!-- ── Bottom bar ── -->
<div class="dcf-bottombar">
  <div class="bb-totals">
    <div class="bb-item"><span class="bb-label">รับรวม</span><span class="bb-val v-in"><?= fmt($totalIn) ?></span></div>
    <div class="bb-item"><span class="bb-label">จ่ายรวม</span><span class="bb-val v-out"><?= fmt($totalOut) ?></span></div>
    <div class="bb-item"><span class="bb-label">คงเหลือสุทธิ</span><span class="bb-val v-net"><?= fmt($totalIn - $totalOut) ?></span></div>
    <div class="bb-item"><span class="bb-label">เงินสด</span><span class="bb-val" style="color:#ea580c"><?= fmt($totalCash) ?></span></div>
    <div class="bb-item"><span class="bb-label">โอนบัญชี</span><span class="bb-val" style="color:#7c3aed"><?= fmt($totalTransfer) ?></span></div>
  </div>
  <div class="bb-actions">
    <!-- เมนู ⋯ : เก็บปุ่มที่ใช้นาน ๆ ครั้ง + ปุ่มอันตราย (ล้างข้อมูล) ให้พ้นมือ ลดการกดพลาด -->
    <div class="bb-more">
      <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleBbMore(this)" title="เพิ่มเติม"><i class="fas fa-ellipsis-vertical"></i></button>
      <div class="bb-more-menu">
        <a href="?<?= http_build_query(['from'=>$filterFrom,'to'=>$filterTo,'center_id'=>$filterCenter,'q'=>$search,'export'=>'excel']) ?>"
           class="bb-more-item"><i class="fas fa-file-excel"></i> ส่งออก Excel</a>
        <a href="<?= BASE_URL ?>pages/accounting/import_parcel_file.php"
           class="bb-more-item"><i class="fas fa-file-import" style="color:#16a34a"></i> นำเข้าจาก Quickwin</a>
        <div class="bb-more-sep"></div>
        <button onclick="confirmClearData()" class="bb-more-item danger"><i class="fas fa-trash"></i> ล้างข้อมูลทั้งช่วง</button>
      </div>
    </div>
    <?php $bbWfRole = jwCurrentRole(); ?>
    <?php if ($bbWfRole === 'branch' || $bbWfRole === 'admin'): ?>
      <!-- สาขา: ส่งให้บัญชีตรวจ (draft/returned → submitted) — สาขาปิดยอดเองไม่ได้ -->
      <button onclick="confirmSubmitJournal()" class="btn btn-sm btn-outline-success"><i class="fas fa-paper-plane"></i> ส่งให้บัญชี</button>
    <?php endif; ?>
    <?php if ($bbWfRole === 'accounting' || $bbWfRole === 'admin'): ?>
      <!-- บัญชี: ปิดยอด (submitted → closed) -->
      <button onclick="confirmCloseJournal()" class="btn btn-sm btn-outline-primary"><i class="fas fa-lock"></i> ปิดยอด</button>
    <?php endif; ?>
    <button onclick="openPaymentModal()" class="btn btn-sm btn-add-primary"><i class="fas fa-plus"></i> เพิ่มรายการ รับ-จ่าย</button>
  </div>
</div>

</div><!-- /dcf-wrap -->

<!-- ── Edit Row Modal ── -->
<div class="dcf-modal-overlay" id="editModal">
  <div class="dcf-modal-box" style="max-width:560px">
    <div class="dcf-modal-head">
      <h3 id="editModalTitle"><i class="fas fa-pen-to-square"></i> แก้ไขรายการ</h3>
      <button class="dcf-modal-close" onclick="closeEditModal()">✕</button>
    </div>
    <div class="dcf-modal-body" id="editModalBody" style="display:flex;flex-direction:column;gap:.7rem">
      <div style="text-align:center;padding:20px;color:var(--text-muted)"><i class="fas fa-spinner fa-spin"></i> กำลังโหลด…</div>
    </div>
    <div class="dcf-modal-foot">
      <button class="btn btn-sm btn-secondary" onclick="closeEditModal()">ยกเลิก</button>
      <button class="btn btn-sm btn-primary" id="btnSaveEdit" onclick="saveEdit()">
        <i class="fas fa-save"></i> บันทึก
      </button>
    </div>
  </div>
</div>

<!-- ── Payment Modal ── -->
<div class="dcf-modal-overlay" id="paymentModal">
  <div class="dcf-modal-box" style="max-width:480px">
    <div class="dcf-modal-head">
      <h3><i class="fas fa-plus-minus" style="color:#ea580c"></i> เพิ่มรายการ รับ - จ่าย</h3>
      <button class="dcf-modal-close" onclick="closePaymentModal()">✕</button>
    </div>
    <div class="dcf-modal-body" style="display:flex;flex-direction:column;gap:.75rem">
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem">
        <div>
          <label style="font-size:.76rem;font-weight:700;color:var(--text-muted)">สาขา/ศูนย์ <span style="color:red">*</span></label>
          <select id="pm_center" style="width:100%;padding:.45rem .6rem;border:1.5px solid var(--border-color);border-radius:6px;background:var(--bg-card);color:var(--text-primary);font-size:.9rem">
            <?php foreach ($centers as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $filterCenter === (int)$c['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($c['center_code'].' - '.$c['center_name']) ?>
            </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label style="font-size:.76rem;font-weight:700;color:var(--text-muted)">วันที่</label>
          <input type="date" id="pm_date" value="<?= htmlspecialchars(date('Y-m-d')) ?>" onchange="pmCheckDate()" style="width:100%;padding:.45rem .6rem;border:1.5px solid var(--border-color);border-radius:6px;background:var(--bg-card);color:var(--text-primary);font-size:.9rem;box-sizing:border-box">
          <div id="pm_date_warn" style="display:none;margin-top:.25rem;font-size:.72rem;color:#c2410c;font-weight:700"><i class="fas fa-triangle-exclamation"></i> ไม่ใช่วันนี้ — ตรวจสอบวันที่ก่อนบันทึก</div>
        </div>
      </div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem">
        <div>
          <label style="font-size:.76rem;font-weight:700;color:var(--text-muted)">ประเภทรายการ <span style="color:red">*</span></label>
          <input type="hidden" id="pm_entry_type" value="expense">
          <div style="display:flex;gap:.45rem">
            <button type="button" id="pmBtnIncome" onclick="setPaymentEntryType('income')" style="flex:1;padding:.45rem .6rem;border:1.5px solid #16a34a;border-radius:6px;background:#fff;color:#166534;font-size:.9rem;font-weight:700;cursor:pointer">รายรับ</button>
            <button type="button" id="pmBtnExpense" onclick="setPaymentEntryType('expense')" style="flex:1;padding:.45rem .6rem;border:1.5px solid #dc2626;border-radius:6px;background:#dc2626;color:#fff;font-size:.9rem;font-weight:700;cursor:pointer">รายจ่าย</button>
          </div>
        </div>
        <div id="incomeChannelWrap">
          <label id="pm_channel_label" style="font-size:.76rem;font-weight:700;color:var(--text-muted)">ช่องทางจ่ายเงิน</label>
          <select id="pm_income_channel" style="width:100%;padding:.45rem .6rem;border:1.5px solid var(--border-color);border-radius:6px;background:var(--bg-card);color:var(--text-primary);font-size:.9rem;box-sizing:border-box">
            <option value="cash">เงินสด</option>
            <option value="transfer">โอนบัญชี</option>
          </select>
        </div>
      </div>
      <div>
        <label id="pm_type_label" style="font-size:.76rem;font-weight:700;color:var(--text-muted)">ประเภทรายจ่าย</label>
        <select id="pm_type" style="width:100%;padding:.45rem .6rem;border:1.5px solid var(--border-color);border-radius:6px;background:var(--bg-card);color:var(--text-primary);font-size:.9rem;box-sizing:border-box">
          <option value="">-- เลือกประเภทบัญชี --</option>
        </select>
      </div>
      <div>
        <label style="font-size:.76rem;font-weight:700;color:var(--text-muted)">รายละเอียด</label>
        <input type="text" id="pm_desc" placeholder="รายละเอียดรายการ" style="width:100%;padding:.45rem .6rem;border:1.5px solid var(--border-color);border-radius:6px;background:var(--bg-card);color:var(--text-primary);font-size:.9rem;box-sizing:border-box">
      </div>
      <div>
        <label id="pm_party_label" style="font-size:.76rem;font-weight:700;color:var(--text-muted)">ผู้รับเงิน/เจ้าหนี้</label>
        <input type="text" id="pm_payee" placeholder="ชื่อผู้เกี่ยวข้อง" style="width:100%;padding:.45rem .6rem;border:1.5px solid var(--border-color);border-radius:6px;background:var(--bg-card);color:var(--text-primary);font-size:.9rem;box-sizing:border-box">
      </div>
      <div>
        <label style="font-size:.76rem;font-weight:700;color:var(--text-muted)">จำนวนเงิน (บาท) <span style="color:red">*</span></label>
        <input type="number" id="pm_amount" min="0" step="0.01" placeholder="0.00" onkeydown="if(event.key==='Enter'){event.preventDefault();savePayment(true);}" style="width:100%;padding:.45rem .6rem;border:1.5px solid var(--border-color);border-radius:6px;background:var(--bg-card);color:var(--text-primary);font-size:.9rem;box-sizing:border-box">
      </div>
    </div>
    <div id="pm_msg" style="display:none;margin:.2rem 1.25rem 0;padding:.5rem .7rem;border-radius:6px;font-size:.85rem;font-weight:600"></div>
    <div class="dcf-modal-foot" style="gap:.4rem;flex-wrap:wrap">
      <button class="btn btn-sm btn-secondary" onclick="closePaymentModal()">ยกเลิก</button>
      <button class="btn btn-sm btn-success" id="btnSavePaymentAddMore" onclick="savePayment(true)" title="บันทึกแล้วเปิดฟอร์มว่างให้กรอกต่อทันที (กด Enter ที่ช่องจำนวนเงินก็ได้)">
        <i class="fas fa-plus"></i> บันทึก &amp; เพิ่มต่อ
      </button>
      <button class="btn btn-sm btn-primary" id="btnSavePayment" onclick="savePayment(false)">
        <i class="fas fa-save"></i> บันทึก &amp; ปิด
      </button>
    </div>
  </div>
</div>


<script>
// CSRF token แนบไปกับทุกคำขอที่เปลี่ยนแปลงข้อมูล
const CSRF_TOKEN = '<?= htmlspecialchars(generateCsrfToken(), ENT_QUOTES) ?>';
const PM_TODAY = '<?= date('Y-m-d') ?>'; // วันนี้ (ฝั่งเซิร์ฟเวอร์) สำหรับเตือนเมื่อเลือกวันที่ไม่ใช่วันนี้

// ── ยุบ/กางคอลัมน์ละเอียด (รับต้นทาง·ปลายทาง·เงินสด·โอน·เครดิต·ช่องทาง) ───────
// ค่าเริ่มต้น = ยุบ (พอดีจอ) จำค่าที่ผู้ใช้เลือกไว้ใน localStorage
function applyDcfColumns(collapsed) {
  document.querySelectorAll('.dcf-tbl').forEach(function (tbl) {
    tbl.classList.toggle('dcf-collapsed', collapsed);
    // ปรับ colspan ของหัวกลุ่ม/แถวรวม ให้พอดีกับจำนวนคอลัมน์ที่เหลือ
    tbl.querySelectorAll('[data-cs-full]').forEach(function (cell) {
      cell.colSpan = collapsed
        ? parseInt(cell.dataset.csMin, 10)
        : parseInt(cell.dataset.csFull, 10);
    });
  });
  var txt = document.getElementById('dcf-col-toggle-txt');
  if (txt) txt.textContent = collapsed ? 'แสดงคอลัมน์ละเอียด' : 'ย่อคอลัมน์';
  var btn = document.getElementById('dcf-col-toggle');
  if (btn) btn.classList.toggle('active', !collapsed);
}
function toggleDcfColumns() {
  var collapsed = !(localStorage.getItem('dcfColsCollapsed') !== '0');
  localStorage.setItem('dcfColsCollapsed', collapsed ? '1' : '0');
  applyDcfColumns(collapsed);
}
document.addEventListener('DOMContentLoaded', function () {
  var saved = localStorage.getItem('dcfColsCollapsed');
  applyDcfColumns(saved === null ? true : saved === '1'); // ค่าเริ่มต้น = ยุบ
});
// เตือนถ้าวันที่ในฟอร์มเพิ่มรายการ ไม่ใช่วันนี้ (กันลงผิดวัน)
function pmCheckDate() {
  const inp = document.getElementById('pm_date');
  const warn = document.getElementById('pm_date_warn');
  if (!inp || !warn) return;
  warn.style.display = (inp.value && inp.value !== PM_TODAY) ? 'block' : 'none';
}

// ── เมนู ⋯ เพิ่มเติม (bottom bar) ─────────────────────────────────────────
function toggleBbMore(btn) {
  const menu = btn.parentElement.querySelector('.bb-more-menu');
  const willOpen = !menu.classList.contains('open');
  menu.classList.toggle('open', willOpen);
  if (willOpen) {
    setTimeout(() => {
      document.addEventListener('click', function h(e) {
        if (!btn.parentElement.contains(e.target)) {
          menu.classList.remove('open');
          document.removeEventListener('click', h);
        }
      });
    }, 0);
  }
}

// ── Collapse/Expand ──────────────────────────────────────────────────────
function toggleDay(btn) {
  const day = btn.closest('.dcf-day');
  const wrap = day.querySelector('.tbl-wrap');
  const strip = day.querySelector('.dcf-day-summary-strip');
  const collapsed = wrap.classList.toggle('dcf-collapsed');
  btn.textContent = collapsed ? '▶' : '▼';
  btn.title = collapsed ? 'ขยาย' : 'พับ';
  if (strip) strip.style.display = collapsed ? 'flex' : 'none';
}

// ── Multi-Slip ───────────────────────────────────────────────────────────
let _slipRowId = 0, _slipRowType = '';

// สร้าง hidden file input หนึ่งตัวสำหรับทุก row
(function() {
  const inp = document.createElement('input');
  inp.type = 'file'; inp.id = 'slipFileInput';
  inp.accept = 'image/*,.pdf'; inp.style.display = 'none';
  inp.addEventListener('change', handleSlipFile);
  document.body.appendChild(inp);
})();

function triggerSlipUpload(rowId, rowType) {
  _slipRowId = rowId; _slipRowType = rowType;
  document.getElementById('slipFileInput').value = '';
  document.getElementById('slipFileInput').click();
}

function handleSlipFile(e) {
  const file = e.target.files[0];
  if (!file) return;
  const addBtn = document.querySelector('#slips-' + _slipRowType + '-' + _slipRowId + ' .slip-add-btn');
  if (addBtn) { addBtn.disabled = true; addBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>'; }

  const fd = new FormData();
  fd.append('action',   'upload_slip');
  fd.append('csrf_token', CSRF_TOKEN);
  fd.append('row_id',   _slipRowId);
  fd.append('row_type', _slipRowType);
  fd.append('slip', file);

  fetch(location.pathname, { method: 'POST', body: fd })
    .then(r => r.json())
    .then(d => {
      if (!d.ok) { alert('อัปโหลดไม่สำเร็จ: ' + (d.msg || '')); location.reload(); return; }
      // เพิ่ม thumb ลง DOM
      const key       = _slipRowType + '-' + _slipRowId;
      const container = document.getElementById('slips-' + key);
      if (!container) { location.reload(); return; }
      const btn = container.querySelector('.slip-add-btn');
      const div = document.createElement('div');
      div.className = 'slip-thumb-item';
      div.id = 'slip-item-' + d.slip_id;
      div.innerHTML =
        `<button class="slip-thumb-btn" onclick="viewSlip('<?= BASE_URL ?>${d.path}')" title="${d.name}">` +
          `<i class="fas fa-file-image" style="color:#16a34a;font-size:13px"></i>` +
          `<span class="sname">${d.name.substring(0,8)}</span>` +
        `</button>` +
        `<button class="slip-del-btn" onclick="removeSlip(${d.slip_id},'${key}')" title="ลบ">✕</button>`;
      container.insertBefore(div, btn);
      refreshAddBtn(container);
    });
}

function removeSlip(slipId, key) {
  if (!confirm('ลบสลิปนี้ใช่ไหม?')) return;
  fetch(location.pathname, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ action: 'delete_slip', slip_id: slipId, csrf_token: CSRF_TOKEN })
  }).then(r => r.json()).then(d => {
    if (!d.ok) { alert('ลบไม่สำเร็จ'); return; }
    const el = document.getElementById('slip-item-' + slipId);
    if (el) el.remove();
    const container = document.getElementById('slips-' + key);
    if (container) refreshAddBtn(container);
  });
}

function refreshAddBtn(container) {
  const cnt    = container.querySelectorAll('.slip-thumb-item').length;
  let   addBtn = container.querySelector('.slip-add-btn');
  const rowId  = container.dataset.rowId;
  const rowType= container.dataset.rowType;
  // แนบสลิปได้เฉพาะแถวที่อนุญาต (รายจ่ายเสมอ / รายรับเฉพาะโอน)
  if (container.dataset.canAttach !== '1') {
    if (addBtn) addBtn.remove();
    return;
  }
  if (cnt < 5) {
    if (!addBtn) {
      addBtn = document.createElement('button');
      addBtn.className = 'slip-add-btn';
      container.appendChild(addBtn);
    }
    addBtn.style.display = '';
    addBtn.disabled = false;
    addBtn.onclick = () => triggerSlipUpload(rowId, rowType);
    addBtn.innerHTML = `<i class="fas fa-paperclip"></i> ${cnt===0?'แนบสลิป':'เพิ่ม'}` +
                       (cnt > 0 ? ` <span class="slip-cnt">${cnt}/5</span>` : '');
  } else {
    if (addBtn) addBtn.style.display = 'none';
    // แสดง 5/5
    if (!container.querySelector('.slip-full')) {
      const sp = document.createElement('span');
      sp.className = 'slip-full';
      sp.style.cssText = 'font-size:10px;color:#16a34a;font-weight:700';
      sp.textContent = '5/5 ✓';
      container.appendChild(sp);
    }
  }
}

function viewSlip(url) {
  window.open(url, '_blank');
}

// slipModal ถูกแทนด้วย multi-slip inline — ลบ listener เดิมออก
document.getElementById('paymentModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closePaymentModal();
});
document.getElementById('editModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeEditModal();
});

// ── Edit row modal ───────────────────────────────────────────────────────
let _editRowId = 0, _editRowType = '';

function openEditModal(rowId, rowType) {
  _editRowId = rowId; _editRowType = rowType;
  document.getElementById('editModalBody').innerHTML = '<div style="text-align:center;padding:20px;color:var(--text-muted)"><i class="fas fa-spinner fa-spin"></i> กำลังโหลด…</div>';
  document.getElementById('editModal').classList.add('open');
  fetch(location.pathname, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ action: 'get_row', row_id: rowId, row_type: rowType, csrf_token: CSRF_TOKEN })
  }).then(r => r.json()).then(d => {
    if (!d.ok || !d.row) { document.getElementById('editModalBody').innerHTML = '<p style="color:red">โหลดข้อมูลไม่สำเร็จ</p>'; return; }
    const r = d.row;
    document.getElementById('editModalTitle').innerHTML = rowType === 'payment'
      ? '<i class="fas fa-pen-to-square"></i> แก้ไขรายจ่าย'
      : '<i class="fas fa-pen-to-square"></i> แก้ไขรายรับ';
    if (rowType === 'payment') {
      document.getElementById('editModalBody').innerHTML = `
        <div><label class="em-label">ประเภทรายจ่าย</label><input class="em-inp" id="ef_payment_type" value="${esc(r.payment_type||'')}"></div>
        <div><label class="em-label">ผังบัญชี (รายจ่าย)</label><select class="em-inp" id="ef_account_id">${accountOptionsHtml(COA_EXPENSE, r.account_id)}</select></div>
        <div><label class="em-label">รายละเอียด</label><input class="em-inp" id="ef_item_description" value="${esc(r.item_description||'')}"></div>
        <div><label class="em-label">ผู้รับเงิน</label><input class="em-inp" id="ef_payee" value="${esc(r.payee||'')}"></div>
        <div><label class="em-label">จำนวนเงิน (บาท)</label><input class="em-inp" type="number" step="0.01" id="ef_amount" value="${r.amount||0}"></div>
      `;
    } else {
      document.getElementById('editModalBody').innerHTML = `
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem">
          <div><label class="em-label">หมวดหมู่</label><input class="em-inp" id="ef_account_category" value="${esc(r.account_category||'')}"></div>
          <div><label class="em-label">ชื่อร้าน/ผู้ส่ง</label><input class="em-inp" id="ef_store_name" value="${esc(r.store_name||'')}"></div>
        </div>
        <div><label class="em-label">ผังบัญชี (รายรับ)</label><select class="em-inp" id="ef_account_id">${accountOptionsHtml(COA_INCOME, r.account_id)}</select></div>
        <div><label class="em-label">รายละเอียด</label><input class="em-inp" id="ef_description" value="${esc(r.description||'')}"></div>
        <div><label class="em-label">ยอดในระบบ (บาท)</label><input class="em-inp" type="number" step="0.01" id="ef_amount" value="${r.amount||0}"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:.6rem">
          <div><label class="em-label">เงินสด</label><input class="em-inp" type="number" step="0.01" id="ef_cash_amount" value="${r.cash_amount||0}"></div>
          <div><label class="em-label">โอนบัญชี</label><input class="em-inp" type="number" step="0.01" id="ef_transfer_2020" value="${r.transfer_2020||0}"></div>
          <div><label class="em-label">COD</label><input class="em-inp" type="number" step="0.01" id="ef_cod_amount" value="${r.cod_amount||0}"></div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:.6rem">
          <div><label class="em-label">เครดิต</label><input class="em-inp" type="number" step="0.01" id="ef_credit_amount" value="${r.credit_amount||0}"></div>
          <div><label class="em-label">ต้นทาง</label><input class="em-inp" type="number" step="0.01" id="ef_origin_collect" value="${r.origin_collect||0}"></div>
          <div><label class="em-label">ปลายทาง</label><input class="em-inp" type="number" step="0.01" id="ef_dest_collect" value="${r.dest_collect||0}"></div>
        </div>
      `;
    }
  });
}

function closeEditModal() {
  document.getElementById('editModal').classList.remove('open');
}

function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;'); }

// สร้าง <option> ผังบัญชี (จัดกลุ่มตาม type) พร้อม preselect ค่าปัจจุบัน
function accountOptionsHtml(list, selectedId) {
  let html = '<option value="">-- ไม่ผูกบัญชี --</option>';
  let lastKey = null;
  (list || []).forEach(a => {
    const groupLabel = coaGroupLabel(a);
    if (groupLabel !== lastKey) {
      if (lastKey !== null) html += '</optgroup>';
      html += '<optgroup label="' + esc(groupLabel) + '">';
      lastKey = groupLabel;
    }
    const sel = (selectedId && String(a.id) === String(selectedId)) ? ' selected' : '';
    html += '<option value="' + a.id + '"' + sel + '>' + esc(coaItemLabel(a)) + '</option>';
  });
  if (lastKey !== null) html += '</optgroup>';
  return html;
}

function saveEdit() {
  const btn = document.getElementById('btnSaveEdit');
  btn.disabled = true; btn.textContent = 'กำลังบันทึก…';
  const v = id => { const el = document.getElementById(id); return el ? el.value : ''; };
  const params = { action: 'update_row', row_id: _editRowId, row_type: _editRowType, csrf_token: CSRF_TOKEN };
  if (_editRowType === 'payment') {
    Object.assign(params, { payment_type: v('ef_payment_type'), item_description: v('ef_item_description'), payee: v('ef_payee'), amount: v('ef_amount'), account_id: v('ef_account_id') });
  } else {
    Object.assign(params, { account_category: v('ef_account_category'), account_id: v('ef_account_id'), description: v('ef_description'), store_name: v('ef_store_name'), amount: v('ef_amount'), cash_amount: v('ef_cash_amount'), transfer_2020: v('ef_transfer_2020'), cod_amount: v('ef_cod_amount'), credit_amount: v('ef_credit_amount'), promo_amount: '0', origin_collect: v('ef_origin_collect'), dest_collect: v('ef_dest_collect') });
  }
  fetch(location.pathname, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams(params)
  }).then(r => r.json()).then(d => {
    btn.disabled = false; btn.innerHTML = '<i class="fas fa-save"></i> บันทึก';
    if (d.ok) { closeEditModal(); location.reload(); }
    else alert('บันทึกไม่สำเร็จ: ' + (d.msg || ''));
  });
}

// ── Bulk select ──────────────────────────────────────────────────────────
function toggleSelectAll(masterCb) {
  const table   = masterCb.closest('table');
  const dayWrap = masterCb.closest('.tbl-wrap');
  table.querySelectorAll('.row-cb').forEach(cb => { cb.checked = masterCb.checked; });
  updateBulkBar(dayWrap);
}

function onRowCheck(cb) {
  const dayWrap = cb.closest('.tbl-wrap');
  const table   = cb.closest('table');
  const all     = [...table.querySelectorAll('.row-cb')];
  const master  = dayWrap.querySelector('.select-all-cb');
  if (master) master.checked = all.every(c => c.checked);
  updateBulkBar(dayWrap);
}

function updateBulkBar(dayWrap) {
  const bar     = dayWrap.querySelector('.bulk-bar');
  const checked = dayWrap.querySelectorAll('.row-cb:checked');
  if (!bar) return;
  if (checked.length > 0) {
    bar.querySelector('.bulk-count').textContent = 'เลือก ' + checked.length + ' รายการ';
    bar.classList.add('show');
  } else {
    bar.classList.remove('show');
  }
}

function clearSelection(btn) {
  const dayWrap = btn.closest('.tbl-wrap');
  dayWrap.querySelectorAll('.row-cb, .select-all-cb').forEach(cb => { cb.checked = false; });
  updateBulkBar(dayWrap);
}

async function bulkDelete(btn) {
  const dayWrap = btn.closest('.tbl-wrap');
  const checked = [...dayWrap.querySelectorAll('.row-cb:checked')];
  if (checked.length === 0) return;
  if (!confirm('ลบ ' + checked.length + ' รายการที่เลือก ใช่ไหม?\n\nการลบนี้ไม่สามารถกู้คืนได้')) return;
  btn.disabled = true;
  btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังลบ…';
  let okCount = 0, failCount = 0, lastMsg = '';
  for (const cb of checked) {
    const tr      = cb.closest('tr');
    const rowId   = tr.dataset.rowId;
    const rowType = tr.dataset.rowType;
    try {
      const d = await fetch(location.pathname, {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ action:'delete_row', row_id:rowId, row_type:rowType, csrf_token: CSRF_TOKEN })
      }).then(r => r.json());
      if (d.ok) { okCount++; tr.remove(); }
      else { failCount++; if (d.msg) lastMsg = d.msg; }
    } catch(e) { failCount++; }
  }
  // แจ้งผลให้ชัด — ไม่ให้ "กดแล้วเงียบ" (เคสรายการปิดยอดแล้วจะถูกล็อกลบไม่ได้)
  if (failCount > 0) {
    alert('ลบสำเร็จ ' + okCount + ' รายการ\nลบไม่ได้ ' + failCount + ' รายการ'
        + (lastMsg ? '\n\nสาเหตุ: ' + lastMsg : ''));
  }
  if (okCount > 0) {
    location.reload();
  } else {
    btn.disabled = false;
    btn.innerHTML = '<i class="fas fa-trash-alt"></i> ลบที่เลือก';
  }
}

// ── Delete row ───────────────────────────────────────────────────────────
function deleteRow(rowId, rowType, btn) {
  if (!confirm('ลบรายการนี้ใช่ไหม?')) return;
  fetch(location.pathname, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ action: 'delete_row', row_id: rowId, row_type: rowType, csrf_token: CSRF_TOKEN })
  }).then(r => r.json()).then(d => {
    if (d.ok) btn.closest('tr').remove();
    else alert('ลบไม่สำเร็จ: ' + (d.msg || ''));
  });
}

// ── Clear data ───────────────────────────────────────────────────────────
function confirmClearData() {
  const center = <?= $filterCenter ?>;
  const centerName = center > 0 ? '<?= addslashes(array_column($centers, 'center_name', 'id')[$filterCenter] ?? 'ทั้งหมด') ?>' : 'ทั้งหมด';
  if (!confirm('ล้างข้อมูลวันที่ <?= htmlspecialchars($filterFrom) ?> ถึง <?= htmlspecialchars($filterTo) ?> สาขา: ' + centerName + '\n\nการลบนี้ไม่สามารถกู้คืนได้ ยืนยันหรือไม่?')) return;
  fetch(location.pathname, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ action: 'clear_data', date_from: '<?= $filterFrom ?>', date_to: '<?= $filterTo ?>', center_id: center, csrf_token: CSRF_TOKEN })
  }).then(r => r.json()).then(d => {
    if (d.ok) location.reload();
    else alert('ล้างไม่สำเร็จ: ' + (d.msg || ''));
  });
}

function confirmDeleteDay(dayDate, specificCenterId) {
  const center = specificCenterId !== undefined ? specificCenterId : <?= $filterCenter ?>;
  const centerLabels = <?= json_encode(array_column($centers, 'center_name', 'id')) ?>;
  const centerName = center > 0 ? (centerLabels[center] || 'สาขา ' + center) : 'ทั้งหมด';
  if (!confirm('ยืนยันลบข้อมูลวันที่ ' + dayDate + ' สาขา: ' + centerName + '\n\nการลบนี้ไม่สามารถกู้คืนได้ ต้องการลบหรือไม่?')) return;
  fetch(location.pathname, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ action: 'delete_day', day_date: dayDate, center_id: center, csrf_token: CSRF_TOKEN })
  }).then(r => r.json()).then(d => {
    if (d.ok) location.reload();
    else alert('ลบไม่สำเร็จ: ' + (d.msg || ''));
  });
}

// ── Payment modal ────────────────────────────────────────────────────────
let _pmAddedCount = 0; // นับรายการที่เพิ่มในรอบเปิด modal นี้ (ใช้ตัดสินใจรีโหลดตอนปิด)
function openPaymentModal() {
  document.getElementById('paymentModal').classList.add('open');
  setPaymentEntryType(document.getElementById('pm_entry_type').value || 'expense');
  _pmAddedCount = 0;
  pmClearFields();
  pmHideMsg();
  pmCheckDate();
  document.getElementById('pm_desc').focus(); // เริ่มที่รายละเอียด → auto-fill ประเภทบัญชี → จำนวนเงิน
}
const COA_EXPENSE    = <?= json_encode($coaExpense,   JSON_UNESCAPED_UNICODE) ?>;
const COA_INCOME     = <?= json_encode($coaIncome,    JSON_UNESCAPED_UNICODE) ?>;
const PAY_KEYWORDS   = <?= json_encode($payKeywords,  JSON_UNESCAPED_UNICODE) ?>;
// เรียนรู้จากประวัติ: { "รายละเอียด(ตัวพิมพ์เล็ก)": account_id } แยกตามชนิดรายการ
const LEARN_ACCOUNT  = {
  expense: <?= json_encode((object)$learnExpense, JSON_UNESCAPED_UNICODE) ?>,
  income:  <?= json_encode((object)$learnIncome,  JSON_UNESCAPED_UNICODE) ?>
};

// ป้ายกำกับกลุ่ม (optgroup) = "ประเภท – กลุ่มบัญชี" และรายการย่อย = ชื่อละเอียด (description)
function coaGroupLabel(a) {
  return (a.account_group && a.account_group !== a.type)
    ? a.type + ' – ' + a.account_group
    : a.type;
}
function coaItemLabel(a) {
  const d = (a.description || '').trim();
  return d !== '' ? d : (a.account_name || a.account_group || a.type);
}

function populateAccountSelect(entryType) {
  const sel      = document.getElementById('pm_type');
  const accounts = entryType === 'income' ? COA_INCOME : COA_EXPENSE;
  sel.innerHTML  = '<option value="">-- เลือกประเภทบัญชี --</option>';
  let lastKey = null, og = null;
  accounts.forEach(a => {
    const groupLabel = coaGroupLabel(a);
    if (groupLabel !== lastKey) {
      og = document.createElement('optgroup');
      og.label = groupLabel;
      sel.appendChild(og);
      lastKey = groupLabel;
    }
    const itemLabel = coaItemLabel(a);
    const opt = document.createElement('option');
    opt.value = a.id;
    opt.dataset.paytype = itemLabel;
    opt.textContent = itemLabel;
    og.appendChild(opt);
  });
}

// ── เดาประเภทบัญชีจากรายละเอียด: keyword → ประวัติ(ตรงเป๊ะ) → ให้คะแนนตามคำที่ตรง ──
function _pmNorm(s){ return String(s || '').toLowerCase().trim(); }
function _pmTokens(s){ return _pmNorm(s).split(/[\s,/()+\-.]+/).filter(x => x.length >= 2); }

function guessAccountId(entryType, text) {
  const t = _pmNorm(text);
  if (t.length < 2) return null;
  const tTokens = _pmTokens(t);
  if (!tTokens.length) return null;

  // 1) คำสำคัญที่ตั้งเอง (override)
  for (const k of PAY_KEYWORDS) {
    const kw = _pmNorm(k.keyword);
    if (kw && t.includes(kw)) return k.account_id;
  }
  // 2) ประวัติที่ตรงเป๊ะ (override)
  const map = entryType === 'income' ? LEARN_ACCOUNT.income : LEARN_ACCOUNT.expense;
  if (map && map[t] != null) return map[t];

  // 3) ให้คะแนน: นับว่าคำที่ "ผู้ใช้พิมพ์" ตรงกับชื่อบัญชีกี่คำ (ยิ่งครบ = ยิ่งเจาะจง)
  const list = entryType === 'income' ? COA_INCOME : COA_EXPENSE;
  let bestId = null, bestScore = 0;
  const tokMatch = (a, b) => a === b || a.includes(b) || b.includes(a);
  function consider(id, label) {
    const cTokens = _pmTokens(label);
    if (!cTokens.length) return;
    let typedMatched = 0;
    for (const tt of tTokens) if (cTokens.some(ct => tokMatch(ct, tt))) typedMatched++;
    if (!typedMatched) return;
    let acctMatched = 0;
    for (const ct of cTokens) if (tTokens.some(tt => tokMatch(ct, tt))) acctMatched++;
    // คำที่พิมพ์ตรงเป็นหลัก, รองด้วยความพอดีของชื่อบัญชี, หักความยาวส่วนเกินเล็กน้อย
    const score = typedMatched * 100 + acctMatched * 10 - cTokens.length;
    if (score > bestScore) { bestScore = score; bestId = id; }
  }
  for (const a of list) { consider(a.id, a.description); consider(a.id, a.account_name); consider(a.id, a.account_group); }
  if (map) for (const d in map) consider(map[d], d);

  return bestScore >= 100 ? bestId : null; // ต้องตรงคำที่พิมพ์อย่างน้อย 1 คำ
}

// เติมประเภทบัญชีอัตโนมัติ — อัปเดตเรื่อย ๆ ตามที่พิมพ์ จนกว่าผู้ใช้จะเลือกเอง
let _pmAutoFilled = false;
function autoFillAccountFromDesc() {
  const sel = document.getElementById('pm_type');
  if (sel.value !== '' && !_pmAutoFilled) return;  // ผู้ใช้เลือกเอง → ไม่แตะ
  const entryType = document.getElementById('pm_entry_type').value;
  const id = guessAccountId(entryType, document.getElementById('pm_desc').value);
  if (id == null) return;                          // เดาไม่ได้ → คงค่าเดิม
  if (String(id) === sel.value) return;            // เหมือนเดิม
  if (!sel.querySelector('option[value="' + id + '"]')) return; // ไม่มีในชนิดรายการนี้
  sel.value = String(id);
  _pmAutoFilled = true;
  sel.style.outline = '2px solid #16a34a';
  setTimeout(() => sel.style.outline = '', 1200);
}

document.getElementById('pm_desc').addEventListener('input', autoFillAccountFromDesc);
// ผู้ใช้เลือกประเภทบัญชีเอง → หยุดเติมอัตโนมัติทับ
document.getElementById('pm_type').addEventListener('change', function () { _pmAutoFilled = false; });

function closePaymentModal() {
  document.getElementById('paymentModal').classList.remove('open');
  document.getElementById('pm_type').value = '';
  // ถ้ามีรายการที่เพิ่งเพิ่ม (ผ่าน "เพิ่มต่อ") รีโหลดครั้งเดียวเพื่อให้ตารางอัปเดต
  if (_pmAddedCount > 0) { location.reload(); }
}
function setPaymentEntryType(type) {
  const entryTypeInput = document.getElementById('pm_entry_type');
  const incomeBtn = document.getElementById('pmBtnIncome');
  const expenseBtn = document.getElementById('pmBtnExpense');
  entryTypeInput.value = type === 'income' ? 'income' : 'expense';
  if (entryTypeInput.value === 'income') {
    incomeBtn.style.background = '#16a34a';
    incomeBtn.style.color = '#fff';
    expenseBtn.style.background = '#fff';
    expenseBtn.style.color = '#991b1b';
  } else {
    expenseBtn.style.background = '#dc2626';
    expenseBtn.style.color = '#fff';
    incomeBtn.style.background = '#fff';
    incomeBtn.style.color = '#166534';
  }
  toggleEntryTypeFields();
}
function toggleEntryTypeFields() {
  const type = document.getElementById('pm_entry_type').value;
  const channelLabel = document.getElementById('pm_channel_label');
  const typeLabel  = document.getElementById('pm_type_label');
  const partyLabel = document.getElementById('pm_party_label');
  const typeInput  = document.getElementById('pm_type');
  const saveBtn    = document.getElementById('btnSavePayment');
  if (type === 'income') {
    channelLabel.textContent = 'ช่องทางรับเงิน';
    typeLabel.textContent    = 'ประเภทรายรับ';
    partyLabel.textContent   = 'ผู้จ่ายเงิน/ผู้เกี่ยวข้อง';
    saveBtn.innerHTML        = '<i class="fas fa-save"></i> บันทึกรายการรับ';
  } else {
    channelLabel.textContent = 'ช่องทางจ่ายเงิน';
    typeLabel.textContent    = 'ประเภทรายจ่าย';
    partyLabel.textContent   = 'ผู้รับเงิน/เจ้าหนี้';
    saveBtn.innerHTML        = '<i class="fas fa-save"></i> บันทึกรายการจ่าย';
  }
  populateAccountSelect(type);
  autoFillAccountFromDesc(); // เผื่อพิมพ์รายละเอียดไว้ก่อนสลับชนิดรายการ
}
// ── แจ้งผล/เคลียร์ฟอร์มใน payment modal ───────────────────────────────────
function pmShowMsg(text, ok) {
  const el = document.getElementById('pm_msg');
  if (!el) return;
  el.textContent = text;
  el.style.display = 'block';
  el.style.background = ok ? '#dcfce7' : '#fef2f2';
  el.style.color      = ok ? '#15803d' : '#b91c1c';
  el.style.border     = '1px solid ' + (ok ? '#86efac' : '#fecaca');
}
function pmHideMsg() { const el = document.getElementById('pm_msg'); if (el) el.style.display = 'none'; }
function pmClearFields() {
  document.getElementById('pm_desc').value = '';
  document.getElementById('pm_payee').value = '';
  document.getElementById('pm_amount').value = '';
  document.getElementById('pm_type').value = '';
  _pmAutoFilled = false;
}

// addMore = true → บันทึกแล้วเปิดฟอร์มว่างให้กรอกต่อ (ไม่รีโหลด) ; false → บันทึกแล้วปิด (รีโหลดให้เห็นแถว)
function savePayment(addMore) {
  const centerId = document.getElementById('pm_center').value;
  const amount   = parseFloat(document.getElementById('pm_amount').value || 0);
  if (!centerId || amount <= 0) {
    pmShowMsg('กรุณาเลือกสาขาและกรอกจำนวนเงินให้ถูกต้อง', false);
    document.getElementById('pm_amount').focus();
    return;
  }
  const btnSave = document.getElementById('btnSavePayment');
  const btnMore = document.getElementById('btnSavePaymentAddMore');
  const activeBtn = addMore ? btnMore : btnSave;
  const activeHtml = activeBtn.innerHTML;
  btnSave.disabled = btnMore.disabled = true;
  activeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังบันทึก…';
  fetch(location.pathname, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({
      action: 'add_payment',
      csrf_token: CSRF_TOKEN,
      center_id: centerId,
      item_date: document.getElementById('pm_date').value,
      entry_type: document.getElementById('pm_entry_type').value,
      income_channel:   document.getElementById('pm_income_channel').value,
      payment_channel:  document.getElementById('pm_income_channel').value,
      account_id:          document.getElementById('pm_type').value,
      payment_type:        document.getElementById('pm_type').selectedOptions[0]?.dataset?.paytype || '',
      item_description: document.getElementById('pm_desc').value,
      payee: document.getElementById('pm_payee').value,
      amount: amount
    })
  }).then(r => r.json()).then(d => {
    btnSave.disabled = btnMore.disabled = false;
    activeBtn.innerHTML = activeHtml;
    if (!d.ok) { pmShowMsg('บันทึกไม่สำเร็จ: ' + (d.msg || ''), false); return; }
    _pmAddedCount++;
    if (addMore) {
      pmClearFields();
      pmShowMsg('บันทึกแล้ว ✓ — รวมรอบนี้ ' + _pmAddedCount + ' รายการ (กรอกต่อได้เลย)', true);
      document.getElementById('pm_desc').focus();
    } else {
      closePaymentModal(); // รีโหลดเองเพราะ _pmAddedCount > 0
    }
  }).catch(() => {
    btnSave.disabled = btnMore.disabled = false;
    activeBtn.innerHTML = activeHtml;
    pmShowMsg('เกิดข้อผิดพลาดในการเชื่อมต่อ ลองใหม่อีกครั้ง', false);
  });
}

// ── Print day ────────────────────────────────────────────────────────────
function printDay(dateStr) {
  const strip = document.querySelector(`.dcf-day-summary-strip[data-date="${dateStr}"]`);
  if (!strip) return;
  const day = strip.closest('.dcf-day');
  const dateLabel = day.querySelector('.dcf-day-date')?.textContent?.trim() || dateStr;
  const tblHtml = day.querySelector('.tbl-wrap table')?.outerHTML || '';
  const summaryItems = [...strip.querySelectorAll('.dss-item')].map(el => {
    const k = el.querySelector('.dss-k')?.textContent || '';
    const v = el.querySelector('.dss-v')?.textContent || '';
    return `<span style="margin-right:18px"><span style="color:#64748b;font-size:10px;text-transform:uppercase;font-weight:600">${k}</span> <strong>${v}</strong></span>`;
  }).join('');

  const w = window.open('', '_blank', 'width=1050,height=750');
  w.document.write(`<!DOCTYPE html><html lang="th"><head><meta charset="UTF-8">
  <title>รับ-จ่ายรายวัน ${dateStr}</title>
  <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;600;700&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Kanit', sans-serif; font-size: 12px; color: #1e293b; padding: 20px 28px; }
    h2 { font-size: 16px; font-weight: 700; color: #1d4ed8; margin-bottom: 6px; }
    .summary-bar { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 14px; margin-bottom: 14px; font-size: 12px; }
    table { width: 100%; border-collapse: collapse; font-size: 11px; }
    thead tr th { background: #f1f5f9; font-weight: 700; padding: 6px 7px; text-align: right; border-bottom: 2px solid #cbd5e1; white-space: nowrap; }
    thead tr th.left { text-align: left; }
    thead tr th.center { text-align: center; }
    tbody tr td { padding: 5px 7px; text-align: right; border-bottom: 1px solid #f1f5f9; }
    tbody tr td.left { text-align: left; }
    tbody tr td.center { text-align: center; }
    tfoot tr td { background: #f8fafc; font-weight: 700; padding: 6px 7px; text-align: right; border-top: 2px solid #cbd5e1; }
    tfoot tr td.left { text-align: left; color: #64748b; font-size: 10px; }
    .row-in td:first-child { border-left: 3px solid #16a34a; }
    .row-out td:first-child { border-left: 3px solid #dc2626; }
    .v-in { color: #16a34a; font-weight: 700; }
    .v-out { color: #dc2626; font-weight: 700; }
    .v-orig { color: #0f4c75; font-weight: 700; }
    .v-dest { color: #7c3aed; font-weight: 700; }
    .v-dim { color: #94a3b8; }
    .v-net { color: #2563eb; font-weight: 800; }
    .tbadge { display: inline-flex; align-items: center; border-radius: 4px; padding: 1px 6px; font-size: 10px; font-weight: 700; }
    .tb-in  { background: #dcfce7; color: #15803d; }
    .tb-out { background: #fee2e2; color: #b91c1c; }
    .chip { display: inline-flex; align-items: center; border-radius: 99px; padding: 1px 6px; font-size: 10px; font-weight: 700; }
    .chip-cash { background: #dcfce7; color: #15803d; }
    .chip-trf  { background: #dbeafe; color: #1d4ed8; }
    .bdr { border-right: 2px solid #e2e8f0; }
    .bdr-r { border-right: 2px solid #e2e8f0; }
    .act, .slip-empty, .slip-done, .act-wrap { display: none !important; }
    .grp-row th { font-size: 9px; font-weight: 700; text-align: center; padding: 4px 6px; border-bottom: 1px solid #e2e8f0; }
    .grp-info    { background: #f0f9ff; color: #0369a1; }
    .grp-amount  { background: #fdf4ff; color: #7e22ce; }
    .grp-channel { background: #f0fdf4; color: #15803d; }
    .grp-manage  { background: #f8fafc; color: #64748b; }
    .row-unbalanced td { background: #fff7f7; }
    @media print { body { padding: 10px; } }
  </style></head><body>
  <h2>📊 รับ-จ่ายรายวัน</h2>
  <p style="color:#64748b;font-size:11px;margin-bottom:10px">${dateLabel} &nbsp;|&nbsp; พิมพ์: ${new Date().toLocaleString('th-TH')}</p>
  <div class="summary-bar">${summaryItems}</div>
  ${tblHtml}
  </body></html>`);
  w.document.close();
  setTimeout(() => { w.focus(); w.print(); }, 400);
}

// ── Submit to accounting (สาขาส่งให้บัญชีตรวจ) ─────────────────────────────
function confirmSubmitJournal() {
  const center = <?= $filterCenter ?>;
  const centerName = center > 0 ? '<?= addslashes(array_column($centers, 'center_name', 'id')[$filterCenter] ?? 'ทั้งหมด') ?>' : 'ทั้งหมด';
  if (!confirm('ส่งให้บัญชีตรวจ — วันที่ <?= htmlspecialchars($filterFrom) ?> ถึง <?= htmlspecialchars($filterTo) ?> สาขา: ' + centerName + '\n\nหลังส่งแล้ว สาขาจะแก้ไข/ลบไม่ได้ จนกว่าบัญชีจะดึงกลับ ยืนยันหรือไม่?')) return;
  fetch(location.pathname, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ action: 'submit_journal', date_from: '<?= $filterFrom ?>', date_to: '<?= $filterTo ?>', center_id: center, csrf_token: CSRF_TOKEN })
  }).then(r => r.json()).then(d => {
    if (d.ok) { alert('ส่งให้บัญชีแล้ว ' + (d.sent || 0) + ' ใบ'); location.reload(); }
    else alert('ส่งไม่สำเร็จ: ' + (d.msg || ''));
  });
}

// ── Close journal ────────────────────────────────────────────────────────
function confirmCloseJournal() {
  const center = <?= $filterCenter ?>;
  const centerName = center > 0 ? '<?= addslashes(array_column($centers, 'center_name', 'id')[$filterCenter] ?? 'ทั้งหมด') ?>' : 'ทั้งหมด';
  if (!confirm('ปิดยอดวันที่ <?= htmlspecialchars($filterFrom) ?> ถึง <?= htmlspecialchars($filterTo) ?> สาขา: ' + centerName + '\n\nหลังปิดยอดแล้วจะไม่สามารถแก้ไขได้ ยืนยันหรือไม่?')) return;
  fetch(location.pathname, {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ action: 'close_journal', date_from: '<?= $filterFrom ?>', date_to: '<?= $filterTo ?>', center_id: center, csrf_token: CSRF_TOKEN })
  }).then(r => r.json()).then(d => {
    if (d.ok) { alert('ปิดยอดสำเร็จ'); location.reload(); }
    else alert('ปิดยอดไม่สำเร็จ: ' + (d.msg || ''));
  });
}
</script>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
