<?php
require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$pdo = getPDO();
$page_title = 'ใบสำคัญจ่ายสายส่ง';
$csrfToken = generateCsrfToken();
$flash = '';

// ── ยกเลิกใบสำคัญจ่าย (soft: status=void) ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'void') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken((string) $_POST['csrf_token'])) {
        $flash = 'Session หมดอายุ กรุณาลองใหม่';
    } else {
        $vid = (int) ($_POST['voucher_id'] ?? 0);
        if ($vid > 0) {
            $uid = $_SESSION['user_id'] ?? null;
            // หา reconciliation ที่ผูกไว้ เพื่อถอนออกจากรับ-จ่ายรายวันด้วย
            $rs = $pdo->prepare('SELECT reconciliation_id FROM delivery_line_vouchers WHERE id=?');
            $rs->execute([$vid]);
            $rid = (int) $rs->fetchColumn();

            $pdo->prepare("UPDATE delivery_line_vouchers SET status='void', updated_at=datetime('now') WHERE id=?")->execute([$vid]);
            if ($rid > 0) {
                $pdo->prepare("UPDATE journal_reconciliation SET deleted_at=datetime('now'), deleted_by=? WHERE id=?")->execute([$uid, $rid]);
                $pdo->prepare("UPDATE journal_reconciliation_payments SET deleted_at=datetime('now'), deleted_by=? WHERE reconciliation_id=?")->execute([$uid, $rid]);
                $flash = 'ยกเลิกใบสำคัญจ่ายแล้ว และถอนออกจากรับ-จ่ายรายวัน BS-LINE';
            } else {
                $flash = 'ยกเลิกใบสำคัญจ่ายแล้ว';
            }
        }
    }
}

// ── ลบถาวร (hard-delete) — ทำได้เฉพาะใบที่ยกเลิกแล้ว (void) เท่านั้น ───────────────
// ลบใบ + items + recon + payments ที่ผูกไว้ออกจาก DB จริง
function dlv_hard_delete_void(PDO $pdo, int $vid): bool {
    $v = $pdo->prepare('SELECT reconciliation_id, status FROM delivery_line_vouchers WHERE id=?');
    $v->execute([$vid]);
    $row = $v->fetch(PDO::FETCH_ASSOC);
    if (!$row || $row['status'] !== 'void') return false; // กันลบใบที่ยัง active
    $rid = (int) $row['reconciliation_id'];
    $pdo->prepare('DELETE FROM delivery_line_voucher_items WHERE voucher_id=?')->execute([$vid]);
    $pdo->prepare('DELETE FROM delivery_line_vouchers WHERE id=?')->execute([$vid]);
    if ($rid > 0) {
        $pdo->prepare('DELETE FROM journal_reconciliation_payments WHERE reconciliation_id=?')->execute([$rid]);
        $pdo->prepare('DELETE FROM journal_reconciliation WHERE id=?')->execute([$rid]);
    }
    return true;
}

// ลบถาวรทีละใบ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken((string) $_POST['csrf_token'])) {
        $flash = 'Session หมดอายุ กรุณาลองใหม่';
    } else {
        $vid = (int) ($_POST['voucher_id'] ?? 0);
        $pdo->beginTransaction();
        $ok = $vid > 0 && dlv_hard_delete_void($pdo, $vid);
        $pdo->commit();
        $flash = $ok ? 'ลบใบสำคัญจ่ายถาวรแล้ว' : 'ลบไม่ได้ — ลบถาวรได้เฉพาะใบที่ยกเลิกแล้ว (ต้องกดยกเลิกก่อน)';
    }
}

// ล้างใบที่ยกเลิกทั้งหมด (ลบถาวรทุกใบที่ status=void)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_all_void') {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken((string) $_POST['csrf_token'])) {
        $flash = 'Session หมดอายุ กรุณาลองใหม่';
    } else {
        $ids = $pdo->query("SELECT id FROM delivery_line_vouchers WHERE status='void'")->fetchAll(PDO::FETCH_COLUMN);
        $pdo->beginTransaction();
        $n = 0;
        foreach ($ids as $id) { if (dlv_hard_delete_void($pdo, (int) $id)) $n++; }
        $pdo->commit();
        $flash = "ล้างใบที่ยกเลิกแล้ว {$n} ใบ";
    }
}

// ── Filters ───────────────────────────────────────────────────────────────────
$q    = trim((string) ($_GET['q'] ?? ''));
$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from'] ?? '') ? $_GET['from'] : date('Y-m-01');
$to   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to'] ?? '') ? $_GET['to'] : date('Y-m-d');
if ($from > $to) { [$from, $to] = [$to, $from]; }

$where = ['date(created_at) BETWEEN ? AND ?'];
$params = [$from, $to];
if ($q !== '') {
    $where[] = '(voucher_no LIKE ? OR packing_no LIKE ? OR driver_name LIKE ? OR driver_raw LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
$sql = 'SELECT * FROM delivery_line_vouchers WHERE ' . implode(' AND ', $where) . ' ORDER BY created_at DESC, id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$sumNet = 0.0; $sumWht = 0.0; $issuedCount = 0;
foreach ($rows as $r) {
    if ($r['status'] !== 'void') { $sumNet += (float) $r['net_amount']; $sumWht += (float) $r['withholding']; $issuedCount++; }
}
// จำนวนใบที่ยกเลิกทั้งหมด (ทุกช่วงเวลา) สำหรับปุ่มล้าง
$voidCount = (int) $pdo->query("SELECT COUNT(*) FROM delivery_line_vouchers WHERE status='void'")->fetchColumn();

function dlvl_money($v): string { return number_format((float) $v, 2); }
function dlvl_date(?string $d): string {
    if (!$d) return '-';
    $ts = strtotime($d);
    return $ts ? date('d/m/', $ts) . ((int) date('Y', $ts) + 543) : htmlspecialchars($d);
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo htmlspecialchars($page_title); ?> - ระบบบัญชี</title>
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
<style>
    .dv-wrap { padding:0 0 3rem; }
    .dv-hero, .dv-panel { margin:1rem; background:var(--bg-card); border:1px solid var(--border-color); border-radius:10px; box-shadow:var(--box-shadow); }
    .dv-hero { display:flex; justify-content:space-between; gap:1rem; align-items:flex-start; padding:1.2rem 1.4rem; }
    .dv-hero h1 { margin:.2rem 0 .3rem; font-size:1.55rem; display:flex; align-items:center; gap:.55rem; }
    .dv-hero p { margin:0; color:var(--text-muted); }
    .dv-panel { padding:1rem; }
    .dv-filter { display:grid; grid-template-columns:1fr auto auto auto auto; gap:.6rem; align-items:end; }
    .dv-filter label { display:block; font-size:.78rem; font-weight:700; color:var(--text-muted); margin-bottom:.3rem; }
    .dv-filter input { width:100%; height:38px; border:1px solid var(--border-color); border-radius:8px; padding:.45rem .7rem; background:var(--bg-card); color:var(--text-primary); }
    .dv-cards { display:grid; grid-template-columns:repeat(3,1fr); gap:.75rem; margin:1rem; }
    .dv-card { background:var(--bg-card); border:1px solid var(--border-color); border-top:3px solid #2563eb; border-radius:10px; padding:.85rem 1rem; box-shadow:var(--box-shadow); }
    .dv-card span { font-size:.78rem; color:var(--text-muted); font-weight:700; }
    .dv-card strong { display:block; margin-top:.2rem; font-size:1.18rem; }
    .dv-card.green { border-top-color:#16a34a; } .dv-card.green strong { color:#16a34a; }
    .dv-card.red { border-top-color:#dc2626; } .dv-card.red strong { color:#dc2626; }
    .dv-table-wrap { overflow:auto; border:1px solid var(--border-color); border-radius:10px; }
    .dv-table { width:100%; border-collapse:collapse; min-width:920px; }
    .dv-table th, .dv-table td { padding:.6rem .7rem; border-bottom:1px solid var(--border-color); text-align:left; white-space:nowrap; }
    .dv-table th { background:var(--bg-hover); font-weight:700; }
    .dv-table td.num, .dv-table th.num { text-align:right; }
    .dv-chip { display:inline-flex; border-radius:999px; padding:.12rem .5rem; font-size:.74rem; font-weight:700; }
    .chip-issued { background:#dcfce7; color:#166534; }
    .chip-void { background:#fee2e2; color:#991b1b; }
    .dv-flash { margin:1rem; padding:.8rem 1rem; border-radius:9px; background:#dcfce7; border:1px solid #86efac; color:#166534; }
    .dv-empty { padding:2.5rem; text-align:center; color:var(--text-muted); }
    @media(max-width:820px){ .dv-filter { grid-template-columns:1fr 1fr; } .dv-cards { grid-template-columns:1fr; } }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
<main class="main-content-pusher dv-wrap">
    <section class="dv-hero">
        <div>
            <div class="text-muted" style="font-size:.8rem;"><i class="fas fa-truck-ramp-box"></i> ระบบบัญชี</div>
            <h1><i class="fas fa-file-invoice-dollar"></i> ใบสำคัญจ่ายสายส่ง</h1>
            <p>รายการใบสำคัญจ่ายที่ออกแล้ว (ต่อใบคุม PK3)</p>
        </div>
        <a class="btn btn-secondary no-print" href="<?php echo BASE_URL; ?>pages/accounting/delivery_expenses.php">
            <i class="fas fa-file-import"></i> นำเข้า 831 / ออกใบใหม่
        </a>
    </section>

    <?php if ($flash): ?><div class="dv-flash"><i class="fas fa-circle-check"></i> <?php echo htmlspecialchars($flash); ?></div><?php endif; ?>

    <section class="dv-panel no-print">
        <div class="report-daterange" style="margin-bottom:.6rem;">
            <button type="button" class="btn btn-light" onclick="reportDateRange('thisMonth')"><i class="far fa-calendar"></i> เดือนนี้</button>
            <button type="button" class="btn btn-light" onclick="reportDateRange('lastMonth')">เดือนก่อน</button>
            <button type="button" class="btn btn-light" onclick="reportDateRange('thisYear')">ปีนี้</button>
        </div>
        <form method="GET" class="dv-filter">
            <div><label>ค้นหา (เลขใบ / ใบคุม / สายส่ง)</label><input type="text" name="q" value="<?php echo htmlspecialchars($q); ?>" placeholder="พิมพ์คำค้น…"></div>
            <div><label>ตั้งแต่</label><input type="date" name="from" value="<?php echo htmlspecialchars($from); ?>"></div>
            <div><label>ถึง</label><input type="date" name="to" value="<?php echo htmlspecialchars($to); ?>"></div>
            <button type="submit" class="btn btn-primary" style="height:38px;"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
            <button type="button" class="btn btn-success" style="height:38px;" onclick="reportExportCsv('#dvTable','ใบสำคัญจ่ายสายส่ง')"><i class="fas fa-file-csv"></i> Export</button>
        </form>
    </section>

    <section class="dv-cards">
        <div class="dv-card"><span>จำนวนใบ (ไม่รวมยกเลิก)</span><strong><?php echo number_format($issuedCount); ?></strong></div>
        <div class="dv-card green"><span>ยอดจ่ายสุทธิรวม</span><strong><?php echo dlvl_money($sumNet); ?></strong></div>
        <div class="dv-card red"><span>หัก ณ ที่จ่ายรวม</span><strong><?php echo dlvl_money($sumWht); ?></strong></div>
    </section>

    <?php if ($voidCount > 0): ?>
    <section class="dv-panel no-print" style="display:flex;justify-content:space-between;align-items:center;gap:.6rem;flex-wrap:wrap;">
        <span style="color:var(--text-muted);"><i class="fas fa-circle-info"></i> มีใบที่ยกเลิกแล้วค้างอยู่ <strong><?php echo number_format($voidCount); ?></strong> ใบ</span>
        <form method="POST" style="margin:0;"
              onsubmit="return confirm('ล้างใบที่ยกเลิกแล้วทั้งหมด <?php echo $voidCount; ?> ใบ ออกถาวร?\nลบแล้วกู้คืนไม่ได้');">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
            <input type="hidden" name="action" value="delete_all_void">
            <button type="submit" class="btn btn-danger" style="font-size:.85rem;"><i class="fas fa-trash-can"></i> ล้างใบที่ยกเลิกทั้งหมด (<?php echo $voidCount; ?>)</button>
        </form>
    </section>
    <?php endif; ?>

    <section class="dv-panel">
        <div class="dv-table-wrap">
            <table class="dv-table" id="dvTable">
                <thead>
                    <tr>
                        <th>เลขที่ใบ</th>
                        <th>ใบคุม PK3</th>
                        <th>สายส่ง</th>
                        <th>วันที่ใบคุม</th>
                        <th class="num">ก่อนหัก</th>
                        <th class="num">หัก ณ ที่จ่าย</th>
                        <th class="num">สุทธิ</th>
                        <th>สถานะ</th>
                        <th>ออกเมื่อ</th>
                        <th class="no-print">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="10" class="dv-empty">ไม่พบใบสำคัญจ่ายในช่วงที่เลือก</td></tr>
                <?php else: foreach ($rows as $r): $isVoid = $r['status'] === 'void'; ?>
                    <tr<?php echo $isVoid ? ' style="opacity:.55;"' : ''; ?>>
                        <td><strong><?php echo htmlspecialchars($r['voucher_no']); ?></strong></td>
                        <td><?php echo htmlspecialchars($r['packing_no']); ?></td>
                        <td><?php echo htmlspecialchars($r['driver_name'] ?: $r['driver_raw']); ?></td>
                        <td><?php echo dlvl_date($r['finish_date']); ?></td>
                        <td class="num"><?php echo dlvl_money($r['gross_amount']); ?></td>
                        <td class="num" style="color:#dc2626;"><?php echo dlvl_money($r['withholding']); ?></td>
                        <td class="num" style="font-weight:700;"><?php echo dlvl_money($r['net_amount']); ?></td>
                        <td>
                            <span class="dv-chip <?php echo $isVoid ? 'chip-void' : 'chip-issued'; ?>">
                                <?php echo $isVoid ? 'ยกเลิกแล้ว' : 'ออกแล้ว'; ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars((string) $r['created_at']); ?></td>
                        <td class="no-print">
                            <a class="btn btn-sm btn-secondary" target="_blank"
                               href="<?php echo BASE_URL; ?>pages/accounting/delivery_line_voucher_print.php?id=<?php echo (int) $r['id']; ?>">
                                <i class="fas fa-print"></i> พิมพ์
                            </a>
                            <?php if (!$isVoid): ?>
                                <form method="POST" style="display:inline;margin:0;"
                                      onsubmit="return confirm('ยกเลิกใบสำคัญจ่าย <?php echo htmlspecialchars($r['voucher_no']); ?> ?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                    <input type="hidden" name="action" value="void">
                                    <input type="hidden" name="voucher_id" value="<?php echo (int) $r['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-ban"></i> ยกเลิก</button>
                                </form>
                            <?php else: ?>
                                <form method="POST" style="display:inline;margin:0;"
                                      onsubmit="return confirm('ลบใบสำคัญจ่าย <?php echo htmlspecialchars($r['voucher_no']); ?> ออกถาวร?\nลบแล้วกู้คืนไม่ได้');">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="voucher_id" value="<?php echo (int) $r['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i> ลบถาวร</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
<?php include __DIR__ . '/../../includes/_report_tools.php'; ?>
</body>
</html>
