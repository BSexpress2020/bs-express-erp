<?php
require_once __DIR__ . '/../includes/functions.php';
// includes/_navbar.php (Refactored & Unified Sidebar with Collapsible ERP Groups)

// -----------------------------------------------------------------------------
// 0. [Security] CSRF bootstrap
//    ใส่ token + ติดตั้ง interceptor ให้ทุก request (fetch / XHR / jQuery / form)
//    แนบ X-CSRF-Token อัตโนมัติ โดยไม่ต้องแก้ทุกจุดที่ยิง request
// -----------------------------------------------------------------------------
$__csrf_token = htmlspecialchars(generateCsrfToken(), ENT_QUOTES, 'UTF-8');
echo '<meta name="csrf-token" content="' . $__csrf_token . '">' . "\n";
?>
<script>
(function () {
    var token = <?php echo json_encode(generateCsrfToken()); ?>;
    window.CSRF_TOKEN = token;
    var UNSAFE = /^(POST|PUT|PATCH|DELETE)$/i;

    function sameOrigin(url) {
        try { return new URL(url, window.location.href).origin === window.location.origin; }
        catch (e) { return true; } // URL สัมพัทธ์ = same-origin
    }

    // 1) patch fetch (โค้ดส่วนใหญ่ใช้ fetch(urlString, init))
    if (window.fetch) {
        var _fetch = window.fetch;
        window.fetch = function (input, init) {
            init = init || {};
            var method = init.method || (typeof input === 'object' && input && input.method) || 'GET';
            var url = (typeof input === 'string') ? input : (input && input.url) || '';
            if (UNSAFE.test(method) && sameOrigin(url)) {
                var headers = new Headers(init.headers || {});
                if (!headers.has('X-CSRF-Token')) headers.set('X-CSRF-Token', token);
                init.headers = headers;
            }
            return _fetch.call(this, input, init);
        };
    }

    // 2) patch XMLHttpRequest (คุม jQuery $.ajax และ XHR ดิบ)
    var _open = XMLHttpRequest.prototype.open;
    var _send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (method, url) {
        this.__csrfUnsafe = UNSAFE.test(method || '') && sameOrigin(url || '');
        return _open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function (body) {
        if (this.__csrfUnsafe) {
            try { this.setRequestHeader('X-CSRF-Token', token); } catch (e) {}
        }
        return _send.apply(this, arguments);
    };

    // 3) แทรก hidden input ให้ฟอร์ม POST แบบดั้งเดิม (ที่ submit ตรง ไม่ผ่าน AJAX)
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || (form.method && form.method.toUpperCase() !== 'POST')) return;
        if (form.querySelector('input[name="csrf_token"]')) return;
        var inp = document.createElement('input');
        inp.type = 'hidden'; inp.name = 'csrf_token'; inp.value = token;
        form.appendChild(inp);
    }, true);
})();
</script>
<?php

// -----------------------------------------------------------------------------
// 1. การเตรียมข้อมูล (Data Preparation)
// -----------------------------------------------------------------------------
$user_is_logged_in = isLoggedIn();
$current_user = $user_is_logged_in ? getCurrentUser() : null;

if ($current_user) {
    $user_role = $current_user['role'];
    // ตรวจสอบว่ามี Notification Manager หรือไม่ เพื่อป้องกัน Error
    $notificationManager = isset($current_user['managers']['notification']) ? $current_user['managers']['notification'] : null; 
    
    if ($notificationManager) {
        $unread_count = $notificationManager->getUnreadNotificationCount($current_user['id']);
        $notifList = $notificationManager->getNotifications($current_user['id'], 10, false);
    } else {
        $unread_count = 0;
        $notifList = [];
    }
} else {
    $user_role = null;
    $unread_count = 0;
    $notifList = [];
}

// -----------------------------------------------------------------------------
// 2. กำหนดโครงสร้างเมนูใหม่แบบกลุ่ม Dropdown
// -----------------------------------------------------------------------------
$menu_items = [
    // =========== เมนูหลักระดับบนสุด ===========
    'home' => [
        'label' => 'หน้าหลัก', 'url' => BASE_URL . 'index.php', 'icon' => 'fas fa-home',
        'requires_login' => null, 'required_role' => null,
    ],
    'dashboard' => [
        'label' => 'แดชบอร์ด', 'url' => BASE_URL . 'pages/dashboard.php', 'icon' => 'fas fa-chart-pie',
        'requires_login' => true, 'required_role' => null,
    ],

    // =========== กลุ่ม: การจัดการลูกค้า (CRM) ===========
    'crm' => [
        'label' => 'การจัดการลูกค้า', 'url' => '#', 'icon' => 'fas fa-handshake',
        'requires_login' => true, 'required_role' => null,
        'sub_menu' => [
            'prospect_customers' => [ 'label' => 'ระบบจัดการลูกค้า', 'url' => BASE_URL . 'pages/prospect_customers.php', 'icon' => 'fas fa-user-tie' ],
            'crm_reports' => [ 'label' => 'รายงานสรุป CRM', 'url' => BASE_URL . 'pages/crm_reports.php', 'icon' => 'fas fa-chart-line' ],
            'rfm_analysis' => [ 'label' => 'วิเคราะห์ลูกค้า RFM', 'url' => BASE_URL . 'pages/rfm_analysis.php', 'icon' => 'fas fa-users-cog' ],
            'customers' => [ 'label' => 'ข้อมูลลูกค้า', 'url' => BASE_URL . 'pages/customers.php', 'icon' => 'fas fa-users' ],
            'map_view' => [ 'label' => 'แผนที่ลูกค้า', 'url' => BASE_URL . 'pages/map_view.php', 'icon' => 'fas fa-map-marked-alt' ],
        ]
    ],

    // =========== กลุ่ม: การตลาดออนไลน์ (Marketing) ===========
    'marketing' => [
        'label' => 'การตลาดออนไลน์', 'url' => '#', 'icon' => 'fas fa-bullhorn',
        'requires_login' => true, 'required_role' => null,
        'sub_menu' => [
            'content_plan' => [ 'label' => 'แผนงานคอนเทนต์', 'url' => BASE_URL . 'pages/marketing_content.php', 'icon' => 'fas fa-clapperboard' ],
            'scorecard' => [ 'label' => 'สรุปผลลัพธ์ (Scorecard)', 'url' => BASE_URL . 'pages/marketing_scorecard.php', 'icon' => 'fas fa-chart-line' ],
        ]
    ],

    // =========== กลุ่ม: การดำเนินงาน ===========
    'operations' => [
        'label' => 'การดำเนินงาน', 'url' => '#', 'icon' => 'fas fa-tasks',
        'requires_login' => true, 'required_role' => null,
        'sub_menu' => [
            'shipping_calculator' => [ 'label' => 'คำนวณค่าขนส่ง', 'url' => BASE_URL . 'pages/shipping_calculator.php', 'icon' => 'fas fa-shipping-fast' ], 
            'pickup_jobs' => [ 'label' => 'รายการเข้ารับพัสดุ', 'url' => BASE_URL . 'pages/pickup_jobs.php', 'icon' => 'fas fa-calendar-check' ],
            'create_job' => [ 'label' => 'สร้างออเดอร์', 'url' => BASE_URL . 'pages/create_job.php', 'icon' => 'fas fa-plus-circle', 'requires_login' => true ],
            'vouchers' => [ 'label' => 'จัดการและสร้างใบคุม', 'url' => BASE_URL . 'pages/vouchers.php', 'icon' => 'fas fa-file-invoice-dollar' ],
            'voucher_status' => [ 'label' => 'สถานะใบคุม', 'url' => BASE_URL . 'pages/voucher_status.php', 'icon' => 'fas fa-route' ],
            'delivery_proofs' => [ 'label' => 'หลักฐานการจัดส่ง', 'url' => BASE_URL . 'pages/delivery_proofs.php', 'icon' => 'fas fa-camera-retro' ],
            'delivery_staff' => [ 'label' => 'พนักงานสายส่ง', 'url' => BASE_URL . 'pages/delivery_staff.php', 'icon' => 'fas fa-truck' ],
            'driver_app' => [ 'label' => 'แอปคนขับ', 'url' => BASE_URL . 'pages/driver_app.php', 'icon' => 'fas fa-id-badge' ],
            'order_issues' => [ 'label' => 'ออเดอร์มีปัญหา', 'url' => BASE_URL . 'pages/order_issues.php', 'icon' => 'fas fa-exclamation-circle' ],
            'insurance_purchases' => [ 'label' => 'รายการซื้อประกันสินค้า', 'url' => BASE_URL . 'pages/insurance_purchases.php', 'icon' => 'fas fa-shield-alt' ],
            ]
    ],

    // =========== กลุ่ม: ระบบบัญชี ===========
    'accounting' => [
        'label' => 'ระบบบัญชี', 'url' => BASE_URL . 'pages/accounting.php', 'icon' => 'fas fa-calculator',
        'requires_login' => true, 'required_role' => null,
        'sub_menu' => [],
    ],

    // =========== กลุ่ม: เครื่องมือและระบบ ===========
    'system' => [
        'label' => 'เครื่องมือและระบบ', 'url' => '#', 'icon' => 'fas fa-tools',
        'requires_login' => true, 'required_role' => null,
        'sub_menu' => [
            'checkers' => [ 'label' => 'เกมหมากฮอส', 'url' => BASE_URL . 'pages/checkers.php', 'icon' => 'fas fa-chess-board', 'requires_login' => true, 'required_role' => null ],
            'chat_ai' => [ 'label' => 'แชทกับ AI', 'url' => BASE_URL . 'pages/chat_ai.php', 'icon' => 'fas fa-robot' ],
            'notifications' => [ 'label' => 'การแจ้งเตือน', 'url' => BASE_URL . 'pages/notifications.php', 'icon' => 'fas fa-bell' ],
            'admin_users' => [ 'label' => 'จัดการผู้ใช้', 'url' => BASE_URL . 'pages/admin_users.php', 'icon' => 'fas fa-users-cog', 'required_role' => 'admin' ],
            'permissions' => [ 'label' => 'ตั้งค่าสิทธิ์', 'url' => BASE_URL . 'pages/admin/permissions.php', 'icon' => 'fas fa-shield-halved', 'required_role' => 'admin' ],
            'manage_standards' => [ 'label' => 'มาตรฐาน Score Card', 'url' => BASE_URL . 'pages/manage_standards.php', 'icon' => 'fas fa-sliders-h', 'required_role' => 'admin' ],
            'transporters_list' => [ 'label' => 'ข้อมูลขนส่ง', 'url' => BASE_URL . 'pages/transporters_list.php', 'icon' => 'fas fa-truck-moving' ],
            'shipping_rates' => [ 'label' => 'ข้อมูลค่าขนส่ง', 'url' => BASE_URL . 'pages/shipping_rates.php', 'icon' => 'fas fa-dollar-sign' ],
            'service_area' => [ 'label' => 'พื้นที่ให้บริการ', 'url' => BASE_URL . 'pages/service_area.php', 'icon' => 'fas fa-map-marked-alt' ],
        ]
    ],

    // =========== เมนูสำหรับผู้ที่ยังไม่ได้เข้าระบบ ===========
    'login' => [
        'label' => 'เข้าสู่ระบบ', 'url' => BASE_URL . 'pages/login.php', 'icon' => 'fas fa-sign-in-alt',
        'requires_login' => false, 'required_role' => null,
    ],
    'register' => [
        'label' => 'สมัครสมาชิก', 'url' => BASE_URL . 'pages/register.php', 'icon' => 'fas fa-user-plus',
        'requires_login' => false, 'required_role' => null,
    ],
];

// -----------------------------------------------------------------------------
// 3. Helper Functions
// -----------------------------------------------------------------------------
function normalize_nav_path($path) {
    $base_path = '/' . trim(parse_url(BASE_URL, PHP_URL_PATH) ?? '', '/');
    $normalized = '/' . trim((string) $path, '/');
    if ($base_path !== '/' && strpos($normalized, $base_path . '/') === 0) {
        $normalized = substr($normalized, strlen($base_path));
    }
    return '/' . ltrim($normalized, '/');
}

function is_nav_active($url, $sub_menu_items = []) {
    $current_path = normalize_nav_path(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH));
    $menu_path = normalize_nav_path(parse_url($url, PHP_URL_PATH));

    if ($menu_path !== '/' && $current_path === $menu_path) {
        return true;
    }

    if (!empty($sub_menu_items)) {
        foreach ($sub_menu_items as $sub_item) {
            $sub_menu_path = normalize_nav_path(parse_url($sub_item['url'], PHP_URL_PATH));
            if ($sub_menu_path !== '/' && $current_path === $sub_menu_path) {
                return true;
            }
        }
    }
    return false;
}

function generate_nav_links($items, $is_logged_in, $role, $classes, $unread_count) {
    $html = "<ul class=\"{$classes['ul']}\">";
    foreach ($items as $key => $item) {
        if (isset($item['requires_login']) && (($item['requires_login'] === true && !$is_logged_in) || ($item['requires_login'] === false && $is_logged_in))) {
            continue;
        }
        if (isset($item['required_role']) && $item['required_role'] !== null && $item['required_role'] !== $role) {
            continue;
        }
        // กรอง main menu groups ตาม canAccessMenu() สำหรับ user ที่ login แล้ว
        if ($is_logged_in && $role !== 'admin' && function_exists('canAccessMenu')
            && defined('MENU_LABELS') && isset(constant('MENU_LABELS')[$key])
            && !canAccessMenu($key)) {
            continue;
        }

        $has_sub_menu = !empty($item['sub_menu']) && is_array($item['sub_menu']);
        $is_parent_active = is_nav_active($item['url'], $has_sub_menu ? $item['sub_menu'] : []);
        $li_classes = $classes['li'] . ($has_sub_menu ? ' nav-item-dropdown' : '') . ($is_parent_active ? ' open' : '');

        $html .= "<li class=\"{$li_classes}\">";
        $link_classes = $classes['link'] . ($is_parent_active && !$has_sub_menu ? ' active' : '');
        if ($has_sub_menu) $link_classes .= ' dropdown-toggle';
        
        $html .= "<a href=\"{$item['url']}\" class=\"{$link_classes}\"";
        if ($has_sub_menu) {
            $html .= " onclick=\"event.preventDefault(); this.parentElement.classList.toggle('open');\"";
        }
        $html .= ">";
        $html .= "<i class=\"{$item['icon']} {$classes['icon']}\"></i><span class=\"{$classes['text']}\">{$item['label']}</span>";
        
        if ($has_sub_menu) $html .= "<i class=\"fas fa-chevron-down dropdown-caret nav-text\"></i>";
        if ($key === 'notifications' && $unread_count > 0) $html .= "<span class=\"badge bg-danger rounded-pill ms-auto me-2\">{$unread_count}</span>";
        $html .= "</a>";

        if ($has_sub_menu) {
            $html .= "<ul class=\"sidebar-submenu\">";
            foreach ($item['sub_menu'] as $sub_item) {
                if (isset($sub_item['requires_login']) && (($sub_item['requires_login'] === true && !$is_logged_in) || ($sub_item['requires_login'] === false && $is_logged_in))) continue;
                if (isset($sub_item['required_role']) && $sub_item['required_role'] !== null && $sub_item['required_role'] !== $role) continue;

                $sub_active_class = is_nav_active($sub_item['url']) ? ' active' : '';
                $html .= "<li class=\"{$classes['li']}\"><a href=\"{$sub_item['url']}\" class=\"{$classes['link']}{$sub_active_class}\">";
                $html .= "<i class=\"".($sub_item['icon'] ?? 'far fa-circle')." {$classes['icon']}\"></i>";
                $html .= "<span class=\"{$classes['text']}\">{$sub_item['label']}</span></a></li>";
            }
            $html .= "</ul>";
        }
        $html .= "</li>";
    }
    $html .= "</ul>";
    return $html;
}
?>

<!-- 1. แก้การกระพริบ: เช็คธีมและตั้งค่าทันทีที่โหลดเจอไฟล์นี้ (ก่อนวาด Element) -->
<script>
    (function() {
        const savedTheme = localStorage.getItem("app_theme") || "light";
        if (savedTheme === "dark") {
            document.documentElement.setAttribute("data-theme", "dark");
        }
    })();
</script>

<!-- CSS for Menu Grouping and Dropdowns -->
<style>
/* --- Root Variables & Dark Mode --- */
:root {
    --bg-main: #f4f6f9;
    --sidebar-bg: #ffffff;
    --text-main: #333333;
    --text-muted: #666666;
    --border-color: #e0e0e0;
    --submenu-bg: rgba(0, 0, 0, 0.05);
    --dropdown-bg: #ffffff;
    --hover-bg: #f8f9fa;
    --notif-header-bg: #f5faff;
    --unread-bg: #fff2f2;
    --modal-bg: #ffffff;
    --shadow-color: rgba(0,0,0,0.1);
    --modal-overlay: rgba(0,0,0,0.3);
}

[data-theme="dark"] {
    --bg-main: #121212;
    --sidebar-bg: #1e1e1e;
    --text-main: #e0e0e0;
    --text-muted: #aaaaaa;
    --border-color: #333333;
    --submenu-bg: rgba(255, 255, 255, 0.05);
    --dropdown-bg: #252525;
    --hover-bg: #333333;
    --notif-header-bg: #1a1a1a;
    --unread-bg: #3a2a2a;
    --modal-bg: #252525;
    --shadow-color: rgba(0,0,0,0.5);
    --modal-overlay: rgba(0,0,0,0.7);
}

/* นำตัวแปรไปใช้กับโครงสร้างหลัก */
body {
    background-color: var(--bg-main);
    color: var(--text-main);
    transition: background-color 0.3s ease, color 0.3s ease;
}

.sidebar-nav {
    background-color: var(--sidebar-bg);
    border-right: 1px solid var(--border-color);
    transition: background-color 0.3s ease, border-color 0.3s ease;
}

.sidebar-menu .nav-link, .sidebar-brand, .sidebar-toggle, .nav-text {
    color: var(--text-main) !important;
}

.sidebar-menu .nav-link:hover, .sidebar-menu .nav-item-dropdown.open > .nav-link {
    background-color: var(--hover-bg);
}

.page-title-mobile, .sidebar-toggle-mobile {
    color: var(--text-main);
}
.top-navbar-header-mobile {
    background-color: var(--sidebar-bg);
    border-bottom: 1px solid var(--border-color);
}

/* --- General Submenu Style --- */
.sidebar-menu .dropdown-toggle::after { display: none !important; }

.sidebar-menu .nav-item-dropdown .dropdown-toggle .dropdown-caret {
    margin-left: auto; transition: transform 0.2s ease-in-out;
}
.sidebar-menu .nav-item-dropdown.open > .dropdown-toggle .dropdown-caret {
    transform: rotate(180deg);
}
.sidebar-submenu {
    list-style: none; padding-left: 0; margin: 0; max-height: 0;
    overflow: hidden; background-color: var(--submenu-bg);
    transition: max-height 0.3s ease-in-out;
}
.nav-item-dropdown.open > .sidebar-submenu {
    max-height: 500px; padding-top: 5px; padding-bottom: 5px;
}
.sidebar-submenu .nav-link {
    padding-left: 2.5rem; font-size: 0.95em;
}
.sidebar-submenu .nav-link .nav-icon {
    font-size: 0.8em; margin-right: 12px;
}

/* --- Specific Styles for User Panel (Drop-up) --- */
.sidebar-footer {
    position: relative;
    display: flex;
    flex-direction: column;
}
.sidebar-footer .nav-item-dropdown.open > .sidebar-submenu {
    position: absolute;
    bottom: 100%;
    left: 8px;
    right: 8px;
    background-color: var(--dropdown-bg);
    border-radius: 8px;
    box-shadow: 0 -5px 20px var(--shadow-color);
    max-height: none;
    padding: 8px;
    margin-bottom: 8px;
    border: 1px solid var(--border-color);
}
.sidebar-footer .dropdown-caret {
    transform: rotate(180deg);
}
.sidebar-footer .nav-item-dropdown.open .dropdown-caret {
    transform: rotate(0deg);
}
.sidebar-footer .sidebar-submenu .dropdown-item {
    display: flex;
    align-items: center;
    padding: 0.5rem 1rem;
    border-radius: 6px;
    color: var(--text-main);
}
.sidebar-footer .sidebar-submenu .dropdown-item:hover {
    background-color: var(--hover-bg);
    color: var(--text-main);
}
.sidebar-footer .sidebar-submenu .dropdown-header {
    padding: 0.5rem 1rem;
    font-size: 0.9em;
    color: var(--text-main);
}
.sidebar-footer .sidebar-submenu .dropdown-divider {
    margin: 0.5rem 0;
    border-top-color: var(--border-color);
}

/* --- CSS สำหรับรูปโปรไฟล์ใน Navbar --- */
.user-avatar-img.nav-icon {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    object-fit: cover;
    margin-right: 10px;
    border: 1px solid var(--border-color);
}
.user-avatar-icon.nav-icon {
    font-size: 24px;
    width: 28px;
    height: 28px;
    text-align: center;
    line-height: 28px;
}

/* --- CSS สำหรับปุ่ม Theme Toggle ใน Sidebar --- */
.theme-toggle-container {
    padding: 12px 16px;
    border-bottom: 1px solid var(--border-color);
}
.sidebar-theme-toggle {
    width: 100%;
    background: var(--submenu-bg);
    color: var(--text-main);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    padding: 8px 12px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.2s;
    font-size: 0.95em;
}
.sidebar-theme-toggle:hover {
    background: var(--hover-bg);
}
/* ซ่อนตัวหนังสือเวลายุบ Sidebar (สมมติคลาส .collapsed) */
.sidebar-nav.collapsed .sidebar-theme-toggle .nav-text {
    display: none;
}
</style>

<aside class="sidebar-nav" id="sidebarNav">
    <div class="sidebar-header">
        <a href="<?php echo BASE_URL; ?>index.php" class="sidebar-brand">
            <img src="<?php echo BASE_URL; ?>images/logo.png" alt="BSEX Logo" style="height:38px;max-width:120px;object-fit:contain;vertical-align:middle;">
        </a>
        <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle sidebar">
            <i class="fas fa-times"></i>
            <i class="fas fa-bars"></i>
        </button>
    </div>

    <div class="sidebar-menu-wrapper">
        <?php
            echo generate_nav_links($menu_items, $user_is_logged_in, $user_role, [
                'ul' => 'sidebar-menu', 'li' => 'nav-item', 'link' => 'nav-link',
                'icon' => 'nav-icon', 'text' => 'nav-text'
            ], $unread_count);
        ?>
    </div>

    <div class="sidebar-footer">
        <div class="theme-toggle-container">
            <button id="themeToggleBtn" class="sidebar-theme-toggle" title="สลับโหมดหน้าจอ">
                <i class="fas fa-moon"></i>
                <span class="nav-text" style="margin-left: 5px;">โหมดมืด</span>
            </button>
        </div>

        <?php if ($user_is_logged_in && $current_user): ?>
            <ul class="sidebar-menu">
                <li class="nav-item nav-item-dropdown">
                    <a href="#" class="nav-link dropdown-toggle" onclick="event.preventDefault(); this.parentElement.classList.toggle('open');">
                        <?php if (!empty($current_user['avatar_url'])): ?>
                            <img src="<?php echo htmlspecialchars(get_upload_url($current_user['avatar_url'])); ?>" alt="Avatar" class="user-avatar-img nav-icon" onerror="this.replaceWith(Object.assign(document.createElement('i'), {className: 'fas fa-user-circle user-avatar-icon nav-icon'}));">
                        <?php else: ?>
                            <i class="fas fa-user-circle user-avatar-icon nav-icon"></i>
                        <?php endif; ?>

                        <span class="nav-text username-nav"><?php echo htmlspecialchars($current_user['full_name'] ?? $current_user['username']); ?></span>
                        <i class="fas fa-chevron-down dropdown-caret nav-text"></i>
                    </a>
                    <ul class="sidebar-submenu">
                        <li><h6 class="dropdown-header">
                            <?php echo htmlspecialchars($current_user['full_name']); ?><br>
                            <small><?php echo htmlspecialchars($current_user['email']); ?></small>
                        </h6></li>
                        <li><a class="dropdown-item <?php echo is_nav_active(BASE_URL . 'pages/profile.php') ? 'active' : ''; ?>" href="<?php echo BASE_URL; ?>pages/profile.php">
                            <i class="fas fa-user-edit me-2"></i> โปรไฟล์ของฉัน
                        </a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item logout-link" href="<?php echo BASE_URL; ?>logout.php">
                            <i class="fas fa-sign-out-alt me-2"></i> ออกจากระบบ
                        </a></li>
                    </ul>
                </li>
            </ul>
        <?php endif; ?>
    </div>
</aside>

<div class="main-content-pusher" id="mainContentPusher">
    <header class="top-navbar-header-mobile" id="topNavbarHeaderMobile">
        <button class="sidebar-toggle-mobile" id="sidebarToggleMobile" aria-label="Toggle sidebar">
            <i class="fas fa-bars"></i>
        </button>
        <span class="page-title-mobile">
            <?php
                $page_title_mobile = 'ระบบจัดการ'; // Default title
                $page_found = false;
                foreach ($menu_items as $item) {
                    if (isset($item['sub_menu'])) {
                        foreach ($item['sub_menu'] as $sub_item) {
                            if (is_nav_active($sub_item['url'])) {
                                $page_title_mobile = $sub_item['label'];
                                $page_found = true;
                                break;
                            }
                        }
                    }
                    if ($page_found) break;

                    if (is_nav_active($item['url'])) {
                        $page_title_mobile = $item['label'];
                        break;
                    }
                }
                echo htmlspecialchars($page_title_mobile);
            ?>
        </span>
        <div class="mobile-header-icons"></div>
    </header>

    <?php if ($user_is_logged_in): ?>
    <audio id="notifSound" src="<?php echo BASE_URL; ?>sounds/notification.mp3" preload="auto"></audio>
    <style>
    /* สไตล์ระบบแจ้งเตือน */
    #oilPriceBtn.fixed-bottom-right {
        position: fixed !important; right: 32px; bottom: 96px; top: auto !important; left: auto !important;
        background: var(--dropdown-bg); color: var(--text-main); border-radius: 50%; box-shadow: 0 2px 12px var(--shadow-color);
        width: 56px; height: 56px; display: flex; align-items: center; justify-content: center;
        z-index: 10001; border: 1px solid var(--border-color); transition: box-shadow 0.2s;
        cursor: pointer;
    }
    #oilPriceBtn.fixed-bottom-right:hover { box-shadow: 0 4px 24px var(--shadow-color); }
    #oilPriceBtn.fixed-bottom-right .fa-gas-pump { font-size: 1.7em; }
    @media (max-width: 600px) {
        #oilPriceBtn.fixed-bottom-right { right: 12px; bottom: 76px; width: 48px; height: 48px; }
    }
    #notificationBellBtn.fixed-bottom-right {
        position: fixed !important; right: 32px; bottom: 32px; top: auto !important; left: auto !important;
        background: var(--dropdown-bg); color: var(--text-main); border-radius: 50%; box-shadow: 0 2px 12px var(--shadow-color);
        width: 56px; height: 56px; display: flex; align-items: center; justify-content: center;
        z-index: 10001; border: 1px solid var(--border-color); transition: box-shadow 0.2s;
        cursor: pointer;
    }
    #notificationBellBtn.fixed-bottom-right:hover { box-shadow: 0 4px 24px var(--shadow-color); }
    #notificationBellBtn.fixed-bottom-right .fa-bell { font-size: 1.7em; }
    .bell-has-unread {
        color: #d32f2f !important;
    }
    .bell-shake {
        animation: bellShake 0.5s ease-in-out;
    }
    @keyframes bellShake {
        0%, 100% { transform: rotate(0deg); }
        25% { transform: rotate(-10deg); }
        75% { transform: rotate(10deg); }
    }
    #notificationBellBtn.fixed-bottom-right .notif-badge {
        top: 8px; right: 8px; min-width: 20px; font-size: 0.9em; padding: 2px 6px;
    }
    #notificationDropdownBox.fixed-bottom-right {
        top: auto !important; right: 32px; bottom: 96px; left: auto !important; position: fixed !important;
        transform: translateY(20px) scale(0.95);
        opacity: 0;
        transition: opacity 0.3s, transform 0.3s;
        pointer-events: none;
    }
    #notificationDropdownBox.fixed-bottom-right.show {
        opacity: 1;
        transform: translateY(0) scale(1);
        pointer-events: auto;
    }
    @media (max-width: 600px) {
        #notificationBellBtn.fixed-bottom-right { right: 12px; bottom: 12px; width: 48px; height: 48px; }
        #notificationDropdownBox.fixed-bottom-right { right: 12px; bottom: 64px; }
    }

    #oilPriceDropdownBox.fixed-bottom-right {
        position: fixed !important;
        right: 100px;
        bottom: 96px;
        transform: translateY(0) scale(0.95);
        opacity: 0;
        pointer-events: none;
        z-index: 10500;
    }
    #oilPriceDropdownBox.fixed-bottom-right.show {
        opacity: 1;
        transform: translateY(0) scale(1);
        pointer-events: auto;
    }
    @media (max-width: 600px) {
        #oilPriceDropdownBox.fixed-bottom-right { right: 12px; bottom: 128px; min-width: 90vw; }
    }

    #realtimeToast {
        position: fixed; right: 32px; bottom: 104px; z-index: 20001; min-width: 320px; max-width: 360px;
        background: var(--dropdown-bg); color: var(--text-main); border-radius: 10px; box-shadow: 0 5px 25px var(--shadow-color);
        display: flex; align-items: stretch; border-left: 5px solid #1976d2;
        opacity: 0; transform: translateY(20px) scale(0.95); transform-origin: bottom right;
        visibility: hidden; transition: opacity 0.3s ease, transform 0.3s ease, visibility 0.3s;
    }
    #realtimeToast.show { opacity: 1; transform: translateY(0) scale(1); visibility: visible; }
    #realtimeToast .toast-icon-wrapper {
        padding: 16px; display: flex; align-items: center; justify-content: center;
        font-size: 1.8em; color: #fff; background-color: #1976d2;
        border-top-left-radius: 5px; border-bottom-left-radius: 5px;
    }
    #realtimeToast .toast-message-wrapper { padding: 12px 16px; flex-grow: 1; }
    #realtimeToast .toast-header-text { font-weight: 600; font-size: 1.05em; color: var(--text-main); margin-bottom: 2px; }
    #toastMessage { font-size: 0.95em; color: var(--text-muted); }
    #realtimeToast .toast-close-btn {
        position: absolute; top: 4px; right: 8px; background: none; border: none;
        font-size: 1.5em; color: var(--text-muted); cursor: pointer;
    }
    @media (max-width: 600px) {
        #realtimeToast { right: 12px; bottom: 80px; left: auto; width: auto; min-width: 0; max-width: calc(100vw - 24px); }
    }
    </style>
    
    <span id="oilPriceBtn" class="fixed-bottom-right" onclick="var box = document.getElementById('oilPriceDropdownBox'); if (box.classList.contains('show')) { box.classList.remove('show'); setTimeout(() => box.style.display = 'none', 300); } else { box.style.display = 'block'; setTimeout(() => box.classList.add('show'), 10); }">
        <i class="fas fa-gas-pump"></i>
    </span>

    <span id="notificationBellBtn" class="fixed-bottom-right">
        <i class="fas fa-bell<?php echo ($unread_count > 0) ? ' bell-has-unread bell-shake' : ''; ?>"></i>
        <?php if ($unread_count > 0): ?>
            <span class="notif-badge"><?php echo $unread_count; ?></span>
        <?php endif; ?>
    </span>

    <div id="notificationDropdownBox" class="fixed-bottom-right" style="z-index: 10500; box-shadow: 0 6px 32px var(--shadow-color); background: var(--dropdown-bg); border-radius: 14px; min-width: 320px; max-width: 98vw; overflow: hidden; border: 1px solid var(--border-color); display: none;">
        <div class="notif-header" style="padding: 14px 20px; font-weight: 600; border-bottom: 1px solid var(--border-color); background: var(--notif-header-bg); font-size: 1.1em; display: flex; align-items: center; justify-content: space-between; color: var(--text-main);">
            <span><i class="fas fa-bell"></i> การแจ้งเตือนล่าสุด</span>
            <button id="notifManualRefreshBtn" title="รีเฟรช" style="background:none;border:none;padding:0 4px;cursor:pointer;font-size:1.2em;color:#1976d2;"><i class="fas fa-sync-alt"></i></button>
        </div>
        <div class="notif-list" style="max-height: 340px; overflow-y: auto;">
            <?php
            if (!empty($notifList)):
                foreach ($notifList as $notif):
                    $is_unread = !$notif['is_read'];
                    $icon_map = [
                        'warning' => 'fas fa-exclamation-triangle text-warning', 'success' => 'fas fa-check-circle text-success',
                        'danger' => 'fas fa-times-circle text-danger', 'info' => 'fas fa-info-circle text-info',
                        'new_message' => 'fas fa-envelope text-primary', 'new_customer' => 'fas fa-user-plus text-success',
                        'task_assigned' => 'fas fa-tasks text-secondary',
                    ];
                    $icon = $icon_map[$notif['type']] ?? $icon_map['info'];
                    $notif_link = !empty($notif['link']) && $notif['link'] !== '#' ? (strpos($notif['link'], 'http') === 0 ? $notif['link'] : BASE_URL . ltrim($notif['link'], '/')) : '#';
            ?>
            <div class="notif-item<?php echo $is_unread ? ' unread' : ''; ?>" data-notif-id="<?php echo $notif['id']; ?>"
    onclick="markNotificationReadAndGo(<?php echo $notif['id']; ?>, '<?php echo htmlspecialchars($notif_link); ?>', this);"
    style="display: flex; align-items: flex-start; gap: 14px; padding: 14px 20px; cursor: pointer; border-bottom: 1px solid var(--border-color); background: <?php echo $is_unread ? 'var(--unread-bg)' : 'var(--dropdown-bg)'; ?>; transition: background 0.2s; position:relative; color: var(--text-main);">
                <i class="<?php echo $icon; ?>" style="font-size:1.3em;margin-top:2px;min-width:22px;"></i>
                <div style="flex:1;">
                    <div style="font-size:1em;"><?php echo htmlspecialchars($notif['message']); ?></div>
                    <div class="notif-time" style="font-size:0.92em; color:var(--text-muted); margin-top:2px;">
                        <i class="far fa-clock"></i> 
                        <?php
                            $date = new DateTime($notif['created_at'], new DateTimeZone('UTC'));
                            $date->setTimezone(new DateTimeZone('Asia/Bangkok'));
                            echo htmlspecialchars($date->format('d M Y, H:i'));
                        ?>
                    </div>
                </div>
                <?php if ($is_unread): ?>
                    <span style="margin-left:6px;color:#d32f2f;font-size:1.2em;">•</span>
                <?php endif; ?>
            </div>
            <?php endforeach;
            else: ?>
            <div class="notif-empty" style="padding: 32px 0; text-align: center; color: var(--text-muted); font-size: 1.05em;">
                ไม่มีการแจ้งเตือน
            </div>
            <?php endif; ?>
        </div>
        <div class="notif-footer" style="padding: 10px 18px; border-top: 1px solid var(--border-color); background: var(--hover-bg); display: flex; justify-content: space-between; align-items: center;">
            <div class="mark-all-read-container">
                <?php if ($unread_count > 0): ?>
                    <button id="markAllReadDropdownBtn" class="btn btn-sm btn-outline-primary" style="font-size: 0.85em; padding: 4px 8px;">
                        <i class="fas fa-check-double"></i> อ่านทั้งหมด
                    </button>
                <?php endif; ?>
            </div>
            <a href="<?php echo BASE_URL; ?>pages/notifications.php" class="btn btn-link btn-sm" style="padding: 4px 0;">ดูทั้งหมด <i class="fas fa-chevron-right"></i></a>
        </div>
    </div>

<div id="oilPriceDropdownBox" class="fixed-bottom-right" style="z-index: 10500; box-shadow: 0 6px 32px var(--shadow-color); background: var(--dropdown-bg); border-radius: 14px; min-width: 340px; max-width: 98vw; overflow: hidden; border: 1px solid var(--border-color); display: none; bottom: 160px;">
    <div style="padding: 14px 20px; font-weight: 600; border-bottom: 1px solid var(--border-color); background: var(--notif-header-bg); font-size: 1.1em; display: flex; align-items: center; justify-content: space-between; color: var(--text-main);">
        <span><i class="fas fa-gas-pump"></i> ราคาน้ำมัน</span>
        <button id="oilPriceCloseBtn" title="ปิด" style="background:none;border:none;padding:0 4px;cursor:pointer;font-size:1.2em;color:#1976d2;" onclick="var box = document.getElementById('oilPriceDropdownBox'); box.classList.remove('show'); setTimeout(() => box.style.display = 'none', 300);"><i class="fas fa-times"></i></button>
    </div>
    <div style="max-height: 400px; overflow-y: auto;">
        <iframe width="320" height="875" src="https://oil-price.bangchak.co.th/BcpOilPrice1/th" frameborder="0" style="display: block; margin: 0 auto;"></iframe>
    </div>
</div>

<div id="realtimeToast">
    <div class="toast-icon-wrapper">
        <i id="toastIcon" class="fas fa-info-circle"></i>
    </div>
    <div class="toast-message-wrapper">
        <div class="toast-header-text">การแจ้งเตือนใหม่</div>
        <div id="toastMessage"></div>
    </div>
    <button class="toast-close-btn" onclick="document.getElementById('realtimeToast').classList.remove('show')">×</button>
</div>

    <script>
    (function(){
        var bell = document.getElementById('notificationBellBtn');
        var box = document.getElementById('notificationDropdownBox');
        var notifSound = document.getElementById('notifSound');
        var lastUnreadCount = <?php echo (int)$unread_count; ?>;
        var notifListBox = box ? box.querySelector('.notif-list') : null;
        
        // --- การปรับปรุง Performance ---
        var refreshInterval = 20; // ระยะเวลาในการดึงข้อมูลใหม่ (วินาที)
        var pollingTimer = null; // ตัวแปรเก็บ Timer สำหรับ Timeout
        window.toastTimer = null;

        document.addEventListener('DOMContentLoaded', function() {
            // --- Theme Toggle UI Update Logic ---
            const themeToggleBtn = document.getElementById("themeToggleBtn");
            
            // ฟังก์ชันอัปเดตหน้าตาปุ่มให้ตรงกับสถานะปัจจุบัน
            function updateThemeBtnUI(theme) {
                if (!themeToggleBtn) return;
                if (theme === "dark") {
                    themeToggleBtn.innerHTML = '<i class="fas fa-sun" style="color:#f1c40f;"></i> <span class="nav-text" style="margin-left: 5px;">โหมดสว่าง</span>';
                } else {
                    themeToggleBtn.innerHTML = '<i class="fas fa-moon"></i> <span class="nav-text" style="margin-left: 5px;">โหมดมืด</span>';
                }
            }

            // ตั้งค่าหน้าตาปุ่มตามธีมที่ถูก set ไว้ที่ส่วนบนของไฟล์แล้ว
            const currentTheme = document.documentElement.getAttribute("data-theme") || "light";
            updateThemeBtnUI(currentTheme);

            if (themeToggleBtn) {
                themeToggleBtn.addEventListener("click", function() {
                    let theme = document.documentElement.getAttribute("data-theme");
                    let newTheme = theme === "dark" ? "light" : "dark";
                    document.documentElement.setAttribute("data-theme", newTheme);
                    localStorage.setItem("app_theme", newTheme);
                    updateThemeBtnUI(newTheme);
                });
            }

            var manualBtn = document.getElementById('notifManualRefreshBtn');
            if(manualBtn) {
                manualBtn.onclick = function(e) {
                    e.stopPropagation();
                    fetchNotificationsRealtime(true);
                };
            }
            
            var markAllReadDropdownBtn = document.getElementById('markAllReadDropdownBtn');
            if (markAllReadDropdownBtn) {
                markAllReadDropdownBtn.addEventListener('click', function(e) {
                    e.stopPropagation(); 
                    showGenericConfirm({
                        icon: '<i class="fas fa-check-double text-primary"></i>',
                        title: 'ยืนยันการอ่านทั้งหมด',
                        text: 'คุณต้องการทำเครื่องหมายว่าอ่านแล้วทั้งหมดใช่หรือไม่?',
                        okButtonClass: 'btn btn-primary',
                        okButtonText: 'ยืนยัน',
                        onConfirm: function() {
                            performMarkAllRead();
                        }
                    });
                });
            }
        });
        
        // เริ่มต้นวงจรการตรวจสอบแจ้งเตือนครั้งแรกหลังจากผ่านไป 20 วินาที
        scheduleNextFetch();

        function scheduleNextFetch() {
            if (pollingTimer) clearTimeout(pollingTimer);
            pollingTimer = setTimeout(function() {
                fetchNotificationsRealtime(false);
            }, refreshInterval * 1000);
        }

        function fetchNotificationsRealtime(force) {
            if (force && pollingTimer) clearTimeout(pollingTimer);

            fetch('<?php echo BASE_URL; ?>api/get_notifications_realtime.php', {
                credentials: 'same-origin'
            })
            .then(res => res.json())
            .then(data => {
                if(data && typeof data.unread_count !== 'undefined') {
                    var badge = bell.querySelector('.notif-badge');
                    if(data.unread_count > 0) {
                        if(!badge) {
                            badge = document.createElement('span');
                            badge.className = 'notif-badge';
                            bell.appendChild(badge);
                        }
                        badge.textContent = data.unread_count;
                        bell.querySelector('i').classList.add('bell-has-unread','bell-shake');
                    } else {
                        if(badge) badge.remove();
                        bell.querySelector('i').classList.remove('bell-has-unread','bell-shake');
                    }
                    if (data.unread_count > lastUnreadCount) {
                        if (notifSound) {
                            notifSound.currentTime = 0;
                            notifSound.play().catch(e => console.log("Audio play failed. User interaction needed."));
                        }
                        if (data.latest_notification) {
                            showRealtimeToast(data.latest_notification);
                        }
                    }
                    lastUnreadCount = data.unread_count;
                    notifListBox = box ? box.querySelector('.notif-list') : null;
                    if(data.html && notifListBox) {
                        notifListBox.innerHTML = data.html;
                    }
                }
            })
            .catch(err => console.error("Fetch notification error:", err))
            .finally(() => {
                if (!force) scheduleNextFetch();
            });
        }

        if (bell) {
            bell.onclick = function(e){
            e.stopPropagation();
            if (box.classList.contains('show')) {
                box.classList.remove('show');
                setTimeout(() => box.style.display = 'none', 300);
            } else {
                box.style.display = 'block';
                setTimeout(() => box.classList.add('show'), 10);
            }
        };
        }
        document.addEventListener('click', function(e){
            if(box && !box.contains(e.target) && e.target !== bell && !bell.contains(e.target)){ 
                if (box.classList.contains('show')) {
                    box.classList.remove('show');
                    setTimeout(() => box.style.display = 'none', 300);
                }
            }
        });

        function showErrorToast(message) {
            var toast = document.getElementById('realtimeToast');
            if (!toast) return;
            var toastIconEl = document.getElementById('toastIcon');
            var toastMessageEl = document.getElementById('toastMessage');
            var toastHeaderText = toast.querySelector('.toast-header-text');
            
            toastIconEl.className = 'fas fa-exclamation-triangle';
            toast.style.borderColor = '#d32f2f';
            toast.querySelector('.toast-icon-wrapper').style.backgroundColor = '#d32f2f';
            toastHeaderText.textContent = 'เกิดข้อผิดพลาด';
            toastMessageEl.textContent = message;
            toast.style.cursor = 'default';
            toast.onclick = null;
            toast.classList.add('show');
            if(window.toastTimer) clearTimeout(window.toastTimer);
            window.toastTimer = setTimeout(() => toast.classList.remove('show'), 5000);
        }

        window.markNotificationReadAndGo = function(notifId, link, el) {
            if (!notifId) {
                if (link && link !== '#') window.location.href = link;
                return;
            }
            if (el) {
                el.style.opacity = '0.5';
                el.style.pointerEvents = 'none';
            }
            fetch('<?php echo BASE_URL; ?>api/get_notification_mark_read.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'id=' + encodeURIComponent(notifId),
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) return response.json().then(err => Promise.reject(err));
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    window.location.href = link;
                } else {
                    throw new Error(data.message || 'ไม่สามารถอัปเดตสถานะได้');
                }
            })
            .catch(error => {
                console.error('Notification Click Error:', error);
                showErrorToast(error.message || 'เกิดข้อผิดพลาดในการเชื่อมต่อ');
                if (el) {
                    el.style.opacity = '1';
                    el.style.pointerEvents = 'auto';
                }
            });
        };

        function showRealtimeToast(notification) {
            var toast = document.getElementById('realtimeToast');
            if (!toast) return;
            var toastIconEl = document.getElementById('toastIcon');
            var toastMessageEl = document.getElementById('toastMessage');
            var toastHeaderText = toast.querySelector('.toast-header-text');
            
            var icon_color_map = {
                'warning':     { icon: 'fas fa-exclamation-triangle', color: '#ffa000' },
                'success':     { icon: 'fas fa-check-circle',       color: '#4caf50' },
                'danger':      { icon: 'fas fa-times-circle',       color: '#d32f2f' },
                'info':        { icon: 'fas fa-info-circle',        color: '#1976d2' },
                'new_message': { icon: 'fas fa-envelope',           color: '#5e35b1' },
                'new_customer':{ icon: 'fas fa-user-plus',          color: '#00897b' },
                'task_assigned':{ icon: 'fas fa-tasks',            color: '#6d4c41' }
            };
            var config = icon_color_map[notification.type] || icon_color_map['info'];

            toastIconEl.className = config.icon;
            toast.style.borderColor = config.color;
            toast.querySelector('.toast-icon-wrapper').style.backgroundColor = config.color;
            toastHeaderText.textContent = notification.header_text || 'การแจ้งเตือนใหม่';
            toastMessageEl.textContent = notification.message;
            
            if (notification.link && notification.link !== '#') {
                toast.style.cursor = 'pointer';
                toast.onclick = function() {
                    var finalLink = notification.link.startsWith('http') ? notification.link : '<?php echo BASE_URL; ?>' + notification.link.replace(/^\//, '');
                    window.location.href = finalLink;
                };
            } else {
                toast.style.cursor = 'default';
                toast.onclick = null;
            }
            toast.classList.add('show');
            if(window.toastTimer) clearTimeout(window.toastTimer);
            window.toastTimer = setTimeout(() => toast.classList.remove('show'), 4000);
        }

        function performMarkAllRead() {
            fetch('<?php echo BASE_URL; ?>api/mark_all_notifications_read.php', {
                method: 'POST',
                credentials: 'same-origin'
            })
            .then(response => {
                if (!response.ok) throw new Error('Network response was not ok');
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    lastUnreadCount = 0;
                    var badge = bell.querySelector('.notif-badge');
                    if(badge) badge.remove();
                    bell.querySelector('i').classList.remove('bell-has-unread','bell-shake');

                    var unreadItems = notifListBox.querySelectorAll('.notif-item.unread');
                    unreadItems.forEach(function(item) {
                        item.classList.remove('unread');
                        item.style.background = 'var(--dropdown-bg)'; // อัปเดตสีตาม Theme
                        var dot = item.querySelector('span[style*="color:#d32f2f"]');
                        if (dot) dot.remove();
                    });

                    var btnContainer = document.querySelector('.mark-all-read-container');
                    if (btnContainer) btnContainer.innerHTML = '';
                    
                    showRealtimeToast({ header_text: 'สำเร็จ', type: 'success', message: 'แจ้งเตือนทั้งหมดถูกอ่านแล้ว' });
                } else {
                    showErrorToast(data.message || 'ไม่สามารถทำรายการได้');
                }
            })
            .catch(error => {
                console.error('Error marking all as read:', error);
                showErrorToast('เกิดข้อผิดพลาดในการเชื่อมต่อ');
            });
        }

    })();
    </script>
    <?php endif; ?>

    <?php
    if (isset($_SESSION['global_alert_message'])) {
        $alerts = $_SESSION['global_alert_message'];
        if (!is_array($alerts)) $alerts = [['type' => 'info', 'text' => $alerts]];
        elseif (isset($alerts['text'])) $alerts = [$alerts];
        
        foreach ($alerts as $alert_index => $alert) {
            $type = $alert['type'] ?? 'info';
            $icon_map = [
                'success' => 'fas fa-check-circle', 'danger' => 'fas fa-exclamation-triangle',
                'warning' => 'fas fa-exclamation-circle', 'info' => 'fas fa-info-circle'
            ];
            $icon = $icon_map[$type] ?? $icon_map['info'];
            $type_class = 'globalAlertBox-' . $type;
    ?>
    <div class="globalAlertBox <?php echo $type_class; ?>" data-alert-index="<?php echo $alert_index; ?>">
        <i class="<?php echo $icon; ?>"></i>
        <span><?php echo htmlspecialchars($alert['text']); ?></span>
        <button onclick="this.parentElement.style.display='none'" class="globalAlertBox-close">&times;</button>
    </div>
    <?php } ?>
    <script>
    (function(){
        var alertBoxes = document.querySelectorAll('.globalAlertBox');
        alertBoxes.forEach(function(box, idx){
            setTimeout(function(){
                if(box){
                    box.style.opacity = '0';
                    box.style.transition = 'opacity 0.7s';
                    setTimeout(function(){ box.remove(); }, 700);
                }
            }, 3500 + idx*400);
        });
    })();
    </script>
    <?php
    unset($_SESSION['global_alert_message']);
    }
    ?>
<div id="logoutModal" style="display:none;position:fixed;z-index:20000;left:0;top:0;width:100vw;height:100vh;background:var(--modal-overlay);align-items:center;justify-content:center;">
  <div style="background:var(--modal-bg);color:var(--text-main);padding:32px 24px 20px 24px;border-radius:12px;max-width:90vw;width:340px;box-shadow:0 8px 32px var(--shadow-color);text-align:center;position:relative;">
    <div style="font-size:2.2em;color:#d32f2f;margin-bottom:10px;"><i class="fas fa-sign-out-alt"></i></div>
    <div style="font-size:1.15em;font-weight:500;margin-bottom:18px;">คุณต้องการออกจากระบบใช่หรือไม่?</div>
    <div style="display:flex;gap:12px;justify-content:center;">
      <button id="logoutModalCancel" type="button" style="padding:7px 22px;border:none;border-radius:6px;background:var(--hover-bg);color:var(--text-main);font-size:1em;cursor:pointer;">ยกเลิก</button>
      <button id="logoutModalConfirm" type="button" style="padding:7px 22px;border:none;border-radius:6px;background:#d32f2f;color:#fff;font-size:1em;cursor:pointer;">ยืนยัน</button>
    </div>
  </div>
</div>
<!-- NEW: Generic Confirmation Modal -->
<div id="genericConfirmModal" style="display:none;position:fixed;z-index:20001;left:0;top:0;width:100vw;height:100vh;background:var(--modal-overlay);align-items:center;justify-content:center;">
  <div style="background:var(--modal-bg);color:var(--text-main);padding:32px 24px 20px 24px;border-radius:12px;max-width:90vw;width:380px;box-shadow:0 8px 32px var(--shadow-color);text-align:center;position:relative;">
    <div id="genericConfirmIcon" style="font-size:2.2em;margin-bottom:10px;"><i class="fas fa-question-circle text-primary"></i></div>
    <div id="genericConfirmTitle" style="font-size:1.15em;font-weight:500;margin-bottom:8px;">ยืนยันการดำเนินการ</div>
    <div id="genericConfirmText" style="font-size:1em;color:var(--text-muted);margin-bottom:18px;">คุณแน่ใจหรือไม่?</div>
    <div style="display:flex;gap:12px;justify-content:center;">
      <button id="genericConfirmCancelBtn" type="button" class="btn btn-secondary">ยกเลิก</button>
      <button id="genericConfirmOkBtn" type="button" class="btn btn-primary">ยืนยัน</button>
    </div>
  </div>
</div>
<script>
(function(){
    var modal = document.getElementById('logoutModal');
    var btnCancel = document.getElementById('logoutModalCancel');
    var btnConfirm = document.getElementById('logoutModalConfirm');
    var logoutHref = null;
    document.querySelectorAll('.logout-link').forEach(function(link){
        link.addEventListener('click', function(e){
            e.preventDefault();
            logoutHref = link.getAttribute('href');
            if(modal) modal.style.display = 'flex';
        });
    });
    if(btnCancel) btnCancel.onclick = function(){ if(modal) modal.style.display = 'none'; logoutHref = null; };
    if(btnConfirm) btnConfirm.onclick = function(){ if(logoutHref) window.location.href = logoutHref; };
    if(modal) modal.addEventListener('click', function(e){ if(e.target === modal){ modal.style.display = 'none'; logoutHref = null; }});

    // NEW: Generic Confirmation Modal Logic
    var genericModal = document.getElementById('genericConfirmModal');
    var confirmCallback = null;
    if (genericModal) {
        var gBtnCancel = document.getElementById('genericConfirmCancelBtn');
        var gBtnOk = document.getElementById('genericConfirmOkBtn');
        window.showGenericConfirm = function(options) {
            document.getElementById('genericConfirmIcon').innerHTML = options.icon || '<i class="fas fa-question-circle text-primary"></i>';
            document.getElementById('genericConfirmTitle').textContent = options.title || 'ยืนยันการดำเนินการ';
            document.getElementById('genericConfirmText').textContent = options.text || 'คุณแน่ใจหรือไม่?';
            gBtnOk.className = 'btn ' + (options.okButtonClass || 'btn-primary');
            gBtnOk.textContent = options.okButtonText || 'ยืนยัน';
            confirmCallback = options.onConfirm;
            genericModal.style.display = 'flex';
        };
        function closeGenericModal() {
            genericModal.style.display = 'none';
            confirmCallback = null;
        }
        gBtnCancel.onclick = closeGenericModal;
        gBtnOk.onclick = function() {
            if (typeof confirmCallback === 'function') {
                confirmCallback();
            }
            closeGenericModal();
        };
        genericModal.addEventListener('click', function(e) {
            if (e.target === genericModal) closeGenericModal();
        });
    }
})();
</script>
