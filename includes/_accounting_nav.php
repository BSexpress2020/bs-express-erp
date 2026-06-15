<?php
$_acctNavLinks = [
    ['label' => 'Dashboard',       'icon' => 'fas fa-gauge-high',        'url' => BASE_URL . 'pages/accounting/dashboard.php',             'file' => 'dashboard.php'],
    ['label' => 'รับ-จ่ายรายวัน', 'icon' => 'fas fa-table-list',        'url' => BASE_URL . 'pages/accounting/daily_cashflow.php',          'file' => 'daily_cashflow.php'],
    ['label' => 'นำเข้าไฟล์',     'icon' => 'fas fa-file-import',        'url' => BASE_URL . 'pages/accounting/import_parcel_file.php',      'file' => 'import_parcel_file.php'],
    ['label' => 'ค่าใช้จ่ายสายส่ง','icon' => 'fas fa-truck-ramp-box',    'url' => BASE_URL . 'pages/accounting/delivery_expenses.php',          'file' => 'delivery_expenses.php'],
    ['label' => 'กระทบยอดสายส่ง', 'icon' => 'fas fa-scale-unbalanced',  'url' => BASE_URL . 'pages/accounting/delivery_line_reconciliation.php','file' => 'delivery_line_reconciliation.php'],
    ['label' => 'ค่าน้ำมัน(ไมล์)','icon' => 'fas fa-gas-pump',          'url' => BASE_URL . 'pages/accounting/fuel_calc.php',                  'file' => 'fuel_calc.php'],
    ['label' => 'งบกระแสเงินสด',  'icon' => 'fas fa-water',             'url' => BASE_URL . 'pages/accounting/cash_flow.php',              'file' => 'cash_flow.php'],
    ['label' => 'งบกำไรขาดทุน',   'icon' => 'fas fa-chart-line',        'url' => BASE_URL . 'pages/accounting/profit_loss.php',            'file' => 'profit_loss.php'],
    ['label' => 'ศูนย์ BS',        'icon' => 'fas fa-building-columns',  'url' => BASE_URL . 'pages/accounting/bs_center_reports.php',      'file' => 'bs_center_reports.php'],
    ['label' => 'ส่ง-ตรวจ-ปิดยอด','icon' => 'fas fa-clipboard-check',   'url' => BASE_URL . 'pages/accounting/journal_review.php',         'file' => 'journal_review.php'],
    ['label' => 'กระทบยอด',       'icon' => 'fas fa-scale-balanced',    'url' => BASE_URL . 'pages/accounting/journal_reconciliation.php', 'file' => 'journal_reconciliation.php'],
    ['label' => 'ตรวจเส้น Post',  'icon' => 'fas fa-shield-halved',     'url' => BASE_URL . 'pages/accounting/post_audit.php',             'file' => 'post_audit.php'],
    ['label' => 'ผังบัญชี',       'icon' => 'fas fa-sitemap',           'url' => BASE_URL . 'pages/accounting/chart_of_accounts.php',      'file' => 'chart_of_accounts.php'],
    ['label' => 'ลูกค้าบัญชี',   'icon' => 'fas fa-address-book',      'url' => BASE_URL . 'pages/accounting/accounting_customers.php',   'file' => 'accounting_customers.php'],
    ['label' => 'ศูนย์รายงาน',    'icon' => 'fas fa-bullseye',          'url' => BASE_URL . 'pages/accounting/accounting_centers.php',     'file' => 'accounting_centers.php'],
    ['label' => 'ตั้งค่ารหัส DC',  'icon' => 'fas fa-map-location-dot',  'url' => BASE_URL . 'pages/accounting/dc_center_map.php',          'file' => 'dc_center_map.php'],
    ['label' => 'เชื่อมโยง DC - ลูกค้า', 'icon' => 'fas fa-link',  'url' => BASE_URL . 'pages/accounting/dc_customer_map.php',          'file' => 'dc_customer_map.php'],
    ['label' => 'ใบสำคัญจ่าย',   'icon' => 'fas fa-file-invoice-dollar','url' => BASE_URL . 'pages/payment_voucher.php',                   'file' => 'payment_voucher.php'],
    ['label' => 'งบทดลอง',       'icon' => 'fas fa-balance-scale',     'url' => BASE_URL . 'pages/accounting/trial_balance.php',          'file' => 'trial_balance.php'],
    ['label' => 'งบดุล',          'icon' => 'fas fa-building',          'url' => BASE_URL . 'pages/accounting/balance_sheet.php',          'file' => 'balance_sheet.php'],
    ['label' => 'ตั้งค่า LINE',    'icon' => 'fab fa-line',              'url' => BASE_URL . 'pages/accounting/line_settings.php',          'file' => 'line_settings.php'],
];
// กรองเมนูตามบทบาท: สาขา/พนักงานขับรถ เห็นเฉพาะงานปฏิบัติการ; บัญชี/แอดมิน เห็นครบ
$_acctRole = function_exists('getCurrentUserRole') ? (getCurrentUserRole() ?: 'user') : 'user';
if (!in_array($_acctRole, ['admin', 'accounting'], true)) {
    $_acctOpFiles = ['daily_cashflow.php', 'import_parcel_file.php', 'bs_center_reports.php'];
    $_acctNavLinks = array_values(array_filter($_acctNavLinks, function ($l) use ($_acctOpFiles) {
        return in_array($l['file'], $_acctOpFiles, true);
    }));
}
$_acctCurrentFile = basename($_SERVER['SCRIPT_FILENAME'] ?? '');
?>
<nav class="acct-subnav" aria-label="Accounting navigation">
    <div class="acct-subnav-inner">
        <a class="acct-subnav-home" href="<?php echo BASE_URL; ?>pages/accounting.php" title="ระบบบัญชี หน้าหลัก">
            <i class="fas fa-calculator"></i>
        </a>
        <div class="acct-subnav-divider"></div>
        <?php foreach ($_acctNavLinks as $_acctLink): ?>
            <?php $_acctActive = $_acctCurrentFile === $_acctLink['file']; ?>
            <a class="acct-subnav-item<?php echo $_acctActive ? ' is-active' : ''; ?>"
               href="<?php echo htmlspecialchars($_acctLink['url']); ?>"
               title="<?php echo htmlspecialchars($_acctLink['label']); ?>">
                <i class="<?php echo htmlspecialchars($_acctLink['icon']); ?>"></i>
                <span><?php echo htmlspecialchars($_acctLink['label']); ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</nav>
<style>
.acct-subnav {
    background: var(--bg-card);
    border-bottom: 1px solid var(--border-color);
    box-shadow: 0 1px 4px rgba(0,0,0,.07);
    position: sticky;
    top: 0;
    z-index: 90;
}
@media (max-width: 992px) {
    .acct-subnav { top: var(--top-navbar-mobile-height, 60px); }
}
.acct-subnav-inner {
    display: flex;
    align-items: stretch;
    overflow-x: auto;
    scrollbar-width: none;
    padding: 0 1rem;
    max-width: 100%;
    gap: 0;
}
.acct-subnav-inner::-webkit-scrollbar { display: none; }
.acct-subnav-home {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 2.4rem;
    flex-shrink: 0;
    color: var(--text-muted);
    text-decoration: none;
    transition: background .15s, color .15s;
}
.acct-subnav-home:hover { color: var(--primary-color); }
.acct-subnav-divider {
    width: 1px;
    background: var(--border-color);
    margin: .45rem .5rem;
    flex-shrink: 0;
}
.acct-subnav-item {
    display: flex;
    align-items: center;
    gap: .38rem;
    padding: .55rem .7rem;
    color: var(--text-muted);
    text-decoration: none;
    font-size: .82rem;
    font-weight: 500;
    white-space: nowrap;
    border-bottom: 2px solid transparent;
    flex-shrink: 0;
    transition: color .15s, border-color .15s, background .15s;
}
.acct-subnav-item:hover {
    color: var(--primary-color);
    background: var(--bg-hover);
}
.acct-subnav-item.is-active {
    color: var(--primary-color);
    border-bottom-color: var(--primary-color);
    font-weight: 600;
}
.acct-subnav-item i { font-size: .82rem; }
@media (max-width: 600px) {
    .acct-subnav-item span { display: none; }
    .acct-subnav-item { padding: .55rem .6rem; }
}
</style>
