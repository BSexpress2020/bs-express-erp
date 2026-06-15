document.addEventListener('DOMContentLoaded', function() {
    // --- Elements ---
    const sidebarNav = document.getElementById('sidebarNav');
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebarToggleMobile = document.getElementById('sidebarToggleMobile');
    const mainContentPusher = document.getElementById('mainContentPusher');
    const body = document.body;

    // --- User Dropdown Elements ---
    const userDropdownToggle = document.getElementById('userDropdownToggle');
    const userDropdownMenu = document.getElementById('userDropdownMenu');

    // --- LocalStorage Key ---
    const SIDEBAR_COLLAPSED_KEY = 'sidebarIsCollapsed';

    // --- Main Function to Control UI State ---
    function applySidebarState() {
        if (!sidebarNav || !mainContentPusher) return;
        const isMobile = window.innerWidth <= 992;
        const isCollapsed = localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === 'true';
        const sidebarWidth = getComputedStyle(document.documentElement).getPropertyValue('--sidebar-width').trim();
        const sidebarCollapsedWidth = getComputedStyle(document.documentElement).getPropertyValue('--sidebar-width-collapsed').trim();

        if (isMobile) {
            sidebarNav.classList.remove('collapsed');
            mainContentPusher.style.paddingLeft = '0px';
        } else {
            sidebarNav.classList.remove('open');
            body.classList.remove('sidebar-open-body');
            if (isCollapsed) {
                sidebarNav.classList.add('collapsed');
                mainContentPusher.style.paddingLeft = sidebarCollapsedWidth;
            } else {
                sidebarNav.classList.remove('collapsed');
                mainContentPusher.style.paddingLeft = sidebarWidth;
            }
        }
    }

    function showLoading() {
        var overlay = document.getElementById('loadingOverlay');
        if (overlay) overlay.classList.add('active');
    }
    function hideLoading() {
        var overlay = document.getElementById('loadingOverlay');
        if (overlay) overlay.classList.remove('active');
    }

    // --- Event Listeners ---
    // 1. Desktop Sidebar Toggle (Collapse/Expand) / Mobile Close
    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
            if (sidebarNav.classList.contains('open')) {
                // mobile overlay mode: ปิด sidebar
                sidebarNav.classList.remove('open');
                body.classList.remove('sidebar-open-body');
            } else {
                // desktop mode: พับ/ขยาย — direct DOM, ไม่พึ่ง mainContentPusher
                const isCollapsed = sidebarNav.classList.toggle('collapsed');
                if (isCollapsed) {
                    localStorage.setItem(SIDEBAR_COLLAPSED_KEY, 'true');
                } else {
                    localStorage.removeItem(SIDEBAR_COLLAPSED_KEY);
                }
                if (mainContentPusher) {
                    const style = getComputedStyle(document.documentElement);
                    mainContentPusher.style.paddingLeft = isCollapsed
                        ? style.getPropertyValue('--sidebar-width-collapsed').trim()
                        : style.getPropertyValue('--sidebar-width').trim();
                }
            }
        });
    }

    // 2. Mobile Sidebar Toggle (Overlay)
    if (sidebarToggleMobile) {
        sidebarToggleMobile.addEventListener('click', function() {
            sidebarNav.classList.toggle('open');
            body.classList.toggle('sidebar-open-body');
        });
    }

    // 3. Close mobile sidebar when clicking outside
    document.addEventListener('click', function(event) {
        if (window.innerWidth <= 992 && sidebarNav.classList.contains('open')) {
            if (!sidebarNav.contains(event.target) && !sidebarToggleMobile.contains(event.target)) {
                sidebarNav.classList.remove('open');
                body.classList.remove('sidebar-open-body');
            }
        }
    });

    // 4. User Dropdown Toggle
    if (userDropdownToggle && userDropdownMenu) {
        userDropdownToggle.addEventListener('click', function(event) {
            event.preventDefault();
            if (sidebarNav.classList.contains('collapsed')) return;
            const isExpanded = userDropdownToggle.getAttribute('aria-expanded') === 'true';
            userDropdownToggle.setAttribute('aria-expanded', !isExpanded);
            userDropdownMenu.classList.toggle('show');
        });

        document.addEventListener('click', function(event) {
            if (!userDropdownToggle.contains(event.target) && !userDropdownMenu.contains(event.target)) {
                if (userDropdownMenu.classList.contains('show')) {
                    userDropdownToggle.setAttribute('aria-expanded', 'false');
                    userDropdownMenu.classList.remove('show');
                }
            }
        });
    }

    // 5. Time Update Function
    function updateCurrentTimeDisplay(elementId) {
        const timeElement = document.getElementById(elementId);
        if (timeElement) {
            const now = new Date();
            const options = {
                weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
                hour: '2-digit', minute: '2-digit', second: '2-digit', timeZone: 'Asia/Bangkok'
            };
            timeElement.textContent = now.toLocaleDateString('th-TH', options);
            return true;
        }
        return false;
    }

    if (updateCurrentTimeDisplay('current-time-display')) {
        setInterval(() => updateCurrentTimeDisplay('current-time-display'), 1000);
    }

    // --- Legacy notification polling (to be removed) ---
    // fetch('/api/check_notifications.php')
    //     .then(response => response.json())
    //     .then(data => {
    //         // ...legacy notification update logic...
    //     });

    // --- Initial Load & Resize ---
    applySidebarState();
    window.addEventListener('resize', applySidebarState);
});
