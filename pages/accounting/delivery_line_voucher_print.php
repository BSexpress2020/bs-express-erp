<?php
require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$pdo = getPDO();
$id = (int) ($_GET['id'] ?? 0);
$isDup = !empty($_GET['dup']);

$voucher = null;
$items = [];
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM delivery_line_vouchers WHERE id = ?');
    $stmt->execute([$id]);
    $voucher = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($voucher) {
        $li = $pdo->prepare('SELECT * FROM delivery_line_voucher_items WHERE voucher_id = ? ORDER BY line_no ASC');
        $li->execute([$id]);
        $items = $li->fetchAll(PDO::FETCH_ASSOC);
    }
}

function dlvp_money($v): string { return number_format((float) $v, 2); }
function dlvp_date(?string $d): string {
    if (!$d) return '-';
    $ts = strtotime($d);
    return $ts ? date('d/m/', $ts) . ((int) date('Y', $ts) + 543) : htmlspecialchars($d);
}

// แยกรายการบวก (ค่าใช้จ่าย) ออกจากรายการหัก (ภงด.)
$expenseLines = [];
$deductLines = [];
foreach ($items as $it) {
    if ((float) $it['amount'] < 0) $deductLines[] = $it;
    else $expenseLines[] = $it;
}
$printedBy = $_SESSION['username'] ?? ($_SESSION['user_name'] ?? '');
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ใบสำคัญจ่ายสายส่ง<?php echo $voucher ? ' ' . htmlspecialchars($voucher['voucher_no']) : ''; ?></title>
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    * { box-sizing: border-box; }
    body { font-family: 'Sarabun', sans-serif; color: #111; margin: 0; background: #f1f5f9; }
    .toolbar { display:flex; gap:.5rem; justify-content:center; padding:14px; }
    .toolbar button, .toolbar a {
        font-family: inherit; font-size: .95rem; padding:.5rem 1.1rem; border-radius:7px;
        border:1px solid #cbd5e1; background:#fff; cursor:pointer; text-decoration:none; color:#111; display:inline-flex; align-items:center; gap:.4rem;
    }
    .toolbar .primary { background:#2563eb; color:#fff; border-color:#2563eb; }
    .sheet {
        width: 210mm; min-height: 148mm; margin: 0 auto 24px; background:#fff; padding: 16mm 14mm;
        box-shadow: 0 2px 12px rgba(0,0,0,.12);
    }
    .v-head { display:flex; justify-content:space-between; align-items:flex-start; border-bottom:2px solid #111; padding-bottom:8px; }
    .v-title { font-size: 1.5rem; font-weight: 700; color:#c1121f; }
    .v-title small { display:block; font-size:.9rem; color:#111; font-weight:600; }
    .v-meta { text-align:right; font-size:.92rem; line-height:1.7; }
    .v-sub { margin:10px 0 14px; font-size:.95rem; line-height:1.8; }
    table.v-table { width:100%; border-collapse: collapse; margin-top:6px; }
    table.v-table th, table.v-table td { border:1px solid #111; padding:7px 10px; font-size:.95rem; }
    table.v-table th { background:#f1f5f9; }
    .num { text-align:right; white-space:nowrap; }
    .center { text-align:center; }
    .v-total td { font-weight:700; }
    .v-sign { display:flex; justify-content:space-around; margin-top:40px; gap:2rem; text-align:center; font-size:.95rem; }
    .v-sign .line { border-top:1px dotted #111; width:200px; margin:34px auto 4px; }
    .v-printed { margin-top:24px; text-align:right; font-size:.8rem; color:#64748b; }
    .v-dup { max-width:210mm; margin:0 auto 10px; padding:.7rem 1rem; background:#fef9c3; border:1px solid #fde047; border-radius:8px; color:#854d0e; text-align:center; }
    .v-missing { text-align:center; padding:40px; color:#991b1b; }
    @media print {
        body { background:#fff; }
        .toolbar, .v-dup { display:none !important; }
        .sheet { box-shadow:none; margin:0; width:auto; padding:0; }
        @page { margin: 14mm; }
    }
</style>
</head>
<body>
<div class="toolbar">
    <a href="<?php echo BASE_URL; ?>pages/accounting/delivery_expenses.php">&larr; นำเข้า 831</a>
    <a href="<?php echo BASE_URL; ?>pages/accounting/delivery_line_vouchers.php">📋 รายการใบสำคัญจ่าย</a>
    <?php if ($voucher): ?><button class="primary" onclick="window.print()">🖨️ พิมพ์</button><?php endif; ?>
</div>

<?php if ($isDup): ?>
    <div class="v-dup"><i></i> ใบคุมนี้เคยออกใบสำคัญจ่ายแล้ว — แสดงใบเดิม (กันออกซ้ำ)</div>
<?php endif; ?>
<?php if ($voucher && !empty($voucher['reconciliation_id'])): ?>
    <div class="v-dup" style="background:#dcfce7;border-color:#86efac;color:#166534;">
        <i class="fas fa-circle-check"></i> โพสต์เข้ารับ-จ่ายรายวัน ศูนย์ BS-LINE แล้ว (เป็นค่าใช้จ่ายในงบ)
    </div>
<?php endif; ?>

<?php if (!$voucher): ?>
    <div class="sheet"><div class="v-missing">ไม่พบใบสำคัญจ่าย (id: <?php echo $id; ?>)</div></div>
<?php else: ?>
<div class="sheet">
    <div class="v-head">
        <div class="v-title">BS Express
            <small>ใบสำคัญจ่ายสายส่ง (ใบคุมส่งปลายทาง)</small>
        </div>
        <div class="v-meta">
            เลขที่ : <strong><?php echo htmlspecialchars($voucher['voucher_no']); ?></strong><br>
            ใบคุม : <?php echo htmlspecialchars($voucher['packing_no']); ?><br>
            วันที่ใบคุม : <?php echo dlvp_date($voucher['finish_date']); ?>
        </div>
    </div>

    <div class="v-sub">
        สายส่ง : <strong><?php echo htmlspecialchars($voucher['driver_name'] ?: $voucher['driver_raw']); ?></strong>
        <?php if (!empty($voucher['driver_raw']) && $voucher['driver_raw'] !== $voucher['driver_name']): ?>
            <span style="color:#64748b;">(<?php echo htmlspecialchars($voucher['driver_raw']); ?>)</span>
        <?php endif; ?>
    </div>

    <table class="v-table">
        <thead>
            <tr>
                <th class="center" style="width:60px;">ลำดับ</th>
                <th>รายการ</th>
                <th class="num" style="width:140px;">ราคา</th>
            </tr>
        </thead>
        <tbody>
            <?php $n = 1; foreach ($expenseLines as $line): ?>
                <tr>
                    <td class="center"><?php echo $n++; ?></td>
                    <td><?php echo htmlspecialchars($line['expense_text'] ?: $line['expense_type']); ?></td>
                    <td class="num"><?php echo dlvp_money($line['amount']); ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="v-total">
                <td colspan="2" class="num">ยอดรวม</td>
                <td class="num"><?php echo dlvp_money($voucher['gross_amount']); ?></td>
            </tr>
            <?php if ((float) $voucher['withholding'] != 0): ?>
            <tr>
                <td colspan="2" class="num">ภงด.หัก ณ ที่จ่าย</td>
                <td class="num"><?php echo dlvp_money($voucher['withholding']); ?></td>
            </tr>
            <?php endif; ?>
            <tr class="v-total">
                <td colspan="2" class="num">คงเหลือ</td>
                <td class="num"><?php echo dlvp_money($voucher['net_amount']); ?></td>
            </tr>
        </tbody>
    </table>

    <div class="v-sign">
        <div>
            <div class="line"></div>
            ( ........................................... )<br>วันที่ ......./......./...........<br>ผู้รับเงิน
        </div>
        <div>
            <div class="line"></div>
            ( ........................................... )<br>วันที่ ......./......./...........<br>ผู้จ่ายเงิน
        </div>
    </div>

    <div class="v-printed">
        พิมพ์โดย <?php echo htmlspecialchars($printedBy); ?> เมื่อ <?php echo date('d/m/') . ((int) date('Y') + 543) . ' ' . date('H:i'); ?>
    </div>
</div>
<?php endif; ?>
</body>
</html>
