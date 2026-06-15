<?php
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$page_title = 'ระบบบัญชี';

// ── สิทธิ์ระดับการ์ด ───────────────────────────────────────────────────────
// 'op'   = งานปฏิบัติการ (สาขา + บัญชี + แอดมิน เห็น)
// 'acct' = งานบัญชี/งบการเงิน (บัญชี + แอดมิน เท่านั้น)
$OP   = ['admin', 'accounting', 'branch', 'driver'];
$ACCT = ['admin', 'accounting'];

// ── กลุ่มเมนู (ลำดับการแสดงผล) ───────────────────────────────────────────────
$accountingGroups = [
    'daily'  => ['label' => 'งานประจำวัน',        'icon' => 'fas fa-calendar-day'],
    'close'  => ['label' => 'ตรวจสอบ / ปิดยอด',    'icon' => 'fas fa-clipboard-check'],
    'master' => ['label' => 'ฐานข้อมูล / ตั้งค่า',  'icon' => 'fas fa-database'],
    'report' => ['label' => 'รายงาน / งบการเงิน',  'icon' => 'fas fa-chart-pie'],
];

$accountingLinks = [
    // ── งานประจำวัน ─────────────────────────────────────────────────────────
    [
        'title' => 'รับ-จ่ายรายวัน',
        'description' => 'บันทึกรายการรับเงิน จ่ายเงิน สรุปยอดเงินสดคงเหลือ และพิมพ์รายงานประจำวัน',
        'url' => BASE_URL . 'pages/accounting/daily_cashflow.php',
        'icon' => 'fas fa-table-list',
        'tone' => 'success',
        'roles' => $OP,
        'group' => 'daily',
    ],
    [
        'title' => 'นำเข้าไฟล์ Quickwin',
        'description' => 'นำเข้าไฟล์รายการพัสดุจาก Quickwin เพื่อสร้างรายการรับ-จ่ายรายวันอัตโนมัติ',
        'url' => BASE_URL . 'pages/accounting/import_parcel_file.php',
        'icon' => 'fas fa-file-import',
        'tone' => 'success',
        'roles' => $OP,
        'group' => 'daily',
    ],
    [
        'title' => 'ค่าใช้จ่ายสายส่ง',
        'description' => 'นำเข้าและตรวจรายงาน 831 ค่าใช้จ่ายใบคุมจาก QuickWin ก่อนสร้างรายการจ่ายรายวัน',
        'url' => BASE_URL . 'pages/accounting/delivery_expenses.php',
        'icon' => 'fas fa-truck',
        'tone' => 'warning',
        'roles' => $ACCT,
        'group' => 'daily',
    ],
    [
        'title' => 'ค่าน้ำมัน (เลขไมล์)',
        'description' => 'คำนวณค่าน้ำมันต่อพนักงานสายส่งจากเลขไมล์ และตรวจรายการที่ส่งผ่าน LINE',
        'url' => BASE_URL . 'pages/accounting/fuel_calc.php',
        'icon' => 'fas fa-gas-pump',
        'tone' => 'warning',
        'roles' => $ACCT,
        'group' => 'daily',
    ],
    [
        'title' => 'ดูรายการศูนย์ BS',
        'description' => 'ดูยอดรวมและรายการรับ-จ่ายที่ลงไว้ของแต่ละศูนย์รายงาน BS',
        'url' => BASE_URL . 'pages/accounting/bs_center_reports.php',
        'icon' => 'fas fa-building-columns',
        'tone' => 'primary',
        'roles' => $OP,
        'group' => 'daily',
    ],
    [
        'title' => 'ใบสำคัญจ่าย',
        'description' => 'จัดทำและติดตามเอกสารใบสำคัญจ่าย',
        'url' => BASE_URL . 'pages/payment_voucher.php',
        'icon' => 'fas fa-file-invoice-dollar',
        'tone' => 'danger',
        'roles' => $ACCT,
        'group' => 'daily',
    ],

    // ── ตรวจสอบ / ปิดยอด ────────────────────────────────────────────────────
    [
        'title' => 'ส่ง-ตรวจ-ปิดยอด',
        'description' => 'ตรวจรายการและปิดยอดบัญชีตามสถานะงาน',
        'url' => BASE_URL . 'pages/accounting/journal_review.php',
        'icon' => 'fas fa-clipboard-check',
        'tone' => 'primary',
        'roles' => $ACCT,
        'group' => 'close',
    ],
    [
        'title' => 'กระทบยอด BS',
        'description' => 'บันทึกและตรวจสอบรายการกระทบยอดของศูนย์รายงาน BS',
        'url' => BASE_URL . 'pages/accounting/journal_reconciliation.php',
        'icon' => 'fas fa-scale-balanced',
        'tone' => 'primary',
        'roles' => $ACCT,
        'group' => 'close',
    ],
    [
        'title' => 'ตรวจเส้น Post (Guard)',
        'description' => 'ตรวจใบปิดยอดว่ารายการบัญชีแยกประเภทตรงกับยอดรับ-จ่าย สมดุล และ map หมวดครบ',
        'url' => BASE_URL . 'pages/accounting/post_audit.php',
        'icon' => 'fas fa-shield-halved',
        'tone' => 'primary',
        'roles' => $ACCT,
        'group' => 'close',
    ],

    // ── ฐานข้อมูล / ตั้งค่า ──────────────────────────────────────────────────
    [
        'title' => 'ลูกค้าบัญชี',
        'description' => 'ดูฐานลูกค้ากลางในมุมบัญชี และตั้งค่าศูนย์ BS ช่องทาง หมวดบัญชี และข้อมูลโอนเงิน',
        'url' => BASE_URL . 'pages/accounting/accounting_customers.php',
        'icon' => 'fas fa-address-book',
        'tone' => 'success',
        'roles' => $ACCT,
        'group' => 'master',
    ],
    [
        'title' => 'ศูนย์รายงาน BS',
        'description' => 'จัดการข้อมูลศูนย์รายงาน สาขา และสถานะการใช้งาน',
        'url' => BASE_URL . 'pages/accounting/accounting_centers.php',
        'icon' => 'fas fa-bullseye',
        'tone' => 'warning',
        'roles' => $ACCT,
        'group' => 'master',
    ],
    [
        'title' => 'ผังบัญชี',
        'description' => 'จัดการหมวดบัญชีและรหัสบัญชีที่ใช้ในระบบ',
        'url' => BASE_URL . 'pages/accounting/chart_of_accounts.php',
        'icon' => 'fas fa-sitemap',
        'tone' => 'info',
        'roles' => $ACCT,
        'group' => 'master',
    ],

    // ── รายงาน / งบการเงิน ──────────────────────────────────────────────────
    [
        'title' => 'Dashboard บัญชี',
        'description' => 'ภาพรวมการเงิน: KPI เดือนนี้ กราฟ 12 เดือน สถานะบันทึกบัญชี และยอดแต่ละศูนย์',
        'url' => BASE_URL . 'pages/accounting/dashboard.php',
        'icon' => 'fas fa-gauge-high',
        'tone' => 'primary',
        'roles' => $ACCT,
        'group' => 'report',
    ],
    [
        'title' => 'งบกระแสเงินสด',
        'description' => 'รายรับ − รายจ่าย = กระแสเงินสดสุทธิ พร้อมเปรียบเทียบช่วงก่อนหน้า (Wave-style)',
        'url' => BASE_URL . 'pages/accounting/cash_flow.php',
        'icon' => 'fas fa-water',
        'tone' => 'info',
        'roles' => $ACCT,
        'group' => 'report',
    ],
    [
        'title' => 'งบกำไรขาดทุน',
        'description' => 'รายได้ − ค่าใช้จ่าย = กำไร/ขาดทุนสุทธิ ในช่วงเวลาที่เลือก',
        'url' => BASE_URL . 'pages/accounting/profit_loss.php',
        'icon' => 'fas fa-chart-line',
        'tone' => 'success',
        'roles' => $ACCT,
        'group' => 'report',
    ],
    [
        'title' => 'งบทดลอง',
        'description' => 'แสดงยอด Debit/Credit ทุกบัญชีในช่วงเวลาที่เลือก พร้อมตรวจสอบความสมดุล',
        'url' => BASE_URL . 'pages/accounting/trial_balance.php',
        'icon' => 'fas fa-balance-scale',
        'tone' => 'info',
        'roles' => $ACCT,
        'group' => 'report',
    ],
    [
        'title' => 'งบดุล',
        'description' => 'สินทรัพย์ = หนี้สิน + ส่วนของเจ้าของ แสดงฐานะการเงิน ณ วันที่เลือก',
        'url' => BASE_URL . 'pages/accounting/balance_sheet.php',
        'icon' => 'fas fa-building',
        'tone' => 'primary',
        'roles' => $ACCT,
        'group' => 'report',
    ],
];

// กรองการ์ดตามบทบาทผู้ใช้ (แอดมินเห็นทุกอย่าง)
$currentRole = getCurrentUserRole() ?: 'user';
$accountingLinks = array_values(array_filter($accountingLinks, function ($l) use ($currentRole) {
    return $currentRole === 'admin' || in_array($currentRole, $l['roles'] ?? [], true);
}));

// จัดการ์ดเข้ากลุ่ม (คงลำดับเดิมในแต่ละกลุ่ม)
$linksByGroup = [];
foreach ($accountingLinks as $link) {
    $linksByGroup[$link['group'] ?? 'daily'][] = $link;
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        .accounting-hero {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md);
            padding: 1.5rem;
            box-shadow: var(--box-shadow);
        }
        .accounting-hero h1 {
            margin: 0 0 .4rem;
            display: flex;
            align-items: center;
            gap: .65rem;
        }
        .accounting-group {
            margin-top: 1.75rem;
        }
        .accounting-group-head {
            display: flex;
            align-items: center;
            gap: .6rem;
            margin: 0 0 .9rem;
            padding-bottom: .55rem;
            border-bottom: 2px solid var(--border-color);
            font-size: 1.05rem;
            font-weight: 600;
            color: var(--text-main);
        }
        .accounting-group-head i {
            color: var(--primary-color);
        }
        .accounting-group-head .count {
            margin-left: auto;
            font-size: .8rem;
            font-weight: 500;
            color: var(--text-muted);
            background: var(--bg-hover);
            border-radius: 999px;
            padding: .15rem .6rem;
        }
        .accounting-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 1rem;
        }
        .accounting-card {
            display: grid;
            gap: .85rem;
            align-content: start;
            min-height: 190px;
            padding: 1.25rem;
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius-md);
            background: var(--bg-card);
            color: var(--text-main);
            text-decoration: none;
            box-shadow: var(--box-shadow);
            transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
        }
        .accounting-card:hover {
            transform: translateY(-2px);
            color: var(--text-main);
            border-color: var(--primary-color);
            box-shadow: var(--box-shadow-hover);
        }
        .accounting-card-icon {
            width: 3rem;
            height: 3rem;
            border-radius: var(--border-radius-md);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: var(--bg-hover);
            color: var(--primary-color);
            font-size: 1.35rem;
        }
        .accounting-card h2 {
            margin: 0;
            font-size: 1.15rem;
        }
        .accounting-card p {
            margin: 0;
            color: var(--text-muted);
            line-height: 1.65;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <main class="main-container main-container-fluid">
        <section class="accounting-hero">
            <h1><i class="fas fa-calculator"></i> <?php echo htmlspecialchars($page_title); ?></h1>
            <p class="text-muted" style="margin:0;">เลือกงานบัญชีที่ต้องการจัดการจากเมนูด้านล่าง</p>
        </section>

        <?php foreach ($accountingGroups as $gkey => $group): ?>
            <?php $groupLinks = $linksByGroup[$gkey] ?? []; ?>
            <?php if (empty($groupLinks)) continue; ?>
            <section class="accounting-group" aria-label="<?php echo htmlspecialchars($group['label']); ?>">
                <h2 class="accounting-group-head">
                    <i class="<?php echo htmlspecialchars($group['icon']); ?>"></i>
                    <?php echo htmlspecialchars($group['label']); ?>
                    <span class="count"><?php echo count($groupLinks); ?></span>
                </h2>
                <div class="accounting-grid">
                    <?php foreach ($groupLinks as $link): ?>
                        <a class="accounting-card" href="<?php echo htmlspecialchars($link['url']); ?>">
                            <span class="accounting-card-icon"><i class="<?php echo htmlspecialchars($link['icon']); ?>"></i></span>
                            <h3><?php echo htmlspecialchars($link['title']); ?></h3>
                            <p><?php echo htmlspecialchars($link['description']); ?></p>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </main>
    <?php include __DIR__ . '/../includes/_footer.php'; ?>
