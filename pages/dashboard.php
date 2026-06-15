<?php
// pages/dashboard.php
require_once __DIR__ . '/../includes/functions.php'; // Includes config.php
requireLogin(); // User must be logged in to see the dashboard
$currentUser = getCurrentUser();

// --- Dummy Data for Dashboard - Replace with real data fetching logic ---
// $dashboardManager = new DashboardManager(); // You might create a class for dashboard data
// $stats = $dashboardManager->getOverallStats();
// $userActivity = $dashboardManager->getUserActivity($currentUser['id']);
// $systemAlerts = $dashboardManager->getSystemAlerts();

$stats_data = [
    'total_users_example' => 152,
    'active_projects_example' => 28,
    'pending_tasks_example' => 12,
    'system_status_example' => "ปกติ", // หรือ "ต้องการการดูแล", "ออฟไลน์"
    'new_customers_last_7_days' => 5, // Example
    'revenue_this_month_example' => '฿75,000', // Example
];

$recent_activities_example = [
    ['icon' => 'fas fa-user-plus', 'user' => 'Admin', 'action' => 'เพิ่มลูกค้าใหม่: บริษัท ก้าวหน้า จำกัด', 'time' => '25 นาทีที่แล้ว', 'type' => 'customer'],
    ['icon' => 'fas fa-sign-in-alt', 'user' => htmlspecialchars($currentUser['username']), 'action' => 'เข้าสู่ระบบสำเร็จ', 'time' => '50 นาทีที่แล้ว', 'type' => 'auth'],
    ['icon' => 'fas fa-file-invoice-dollar', 'user' => 'พนักงานขาย A', 'action' => 'สร้างใบสั่งขาย #INV00123', 'time' => '2 ชั่วโมงที่แล้ว', 'type' => 'order'],
    ['icon' => 'fas fa-exclamation-triangle', 'user' => 'ระบบ', 'action' => 'พื้นที่เก็บข้อมูลใกล้เต็ม (85%)', 'time' => '3 ชั่วโมงที่แล้ว', 'type' => 'system_warning'],
];

$page_title = "แดชบอร์ดภาพรวม";
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        /* Dashboard specific fine-tuning, should be minimal if style.css is comprehensive */
        .page-header { /* Reusable page header style */
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border-color);
        }
        .page-header h1 {
            font-size: 1.8rem;
            margin-bottom: 0.25rem;
            color: var(--dark-text);
        }
        .page-header h1 i {
            color: var(--primary-color); /* Red icon for header */
            margin-right: 0.75rem;
        }
        .page-header .breadcrumb-or-subtitle {
            font-size: 0.95rem;
            color: var(--muted-text);
        }

        .activity-log ul { list-style: none; padding: 0; margin: 0; }
        .activity-log li {
            display: flex;
            align-items: flex-start; /* Align icon with first line of text */
            padding: 0.8rem 0;
            border-bottom: 1px dashed var(--border-color);
        }
        .activity-log li:last-child { border-bottom: none; }
        .activity-log .activity-icon {
            font-size: 1.1rem;
            color: var(--muted-text);
            margin-right: 1rem;
            width: 20px; /* For alignment */
            text-align: center;
            padding-top: 0.15rem; /* Align with text */
        }
        .activity-log .activity-details {
            flex-grow: 1;
        }
        .activity-log .activity-action {
            color: var(--dark-text);
            margin-bottom: 0.2rem;
            display:block; /* Make sure it takes full width before time */
        }
        .activity-log .activity-action strong { color: var(--primary-color); } /* Highlight user/actor */
        .activity-log .activity-time {
            font-size: 0.8rem;
            color: var(--muted-text);
        }

        /* For quick actions that might look better in a grid on dashboard */
        .dashboard-quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }
        .dashboard-quick-actions .btn {
            width: 100%; /* Make buttons in this grid take full width of their cell */
            justify-content: flex-start; /* Align icon and text to start */
            padding: 0.8rem 1rem;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>

    <main class="main-container" style="max-width: 1320px; margin-top: 80px;">
        <div class="page-header">
            <h1><i class="fas fa-chart-pie"></i> <?php echo htmlspecialchars($page_title); ?></h1>
            <p class="breadcrumb-or-subtitle">
                ยินดีต้อนรับกลับ, <strong><?php echo htmlspecialchars($currentUser['full_name']); ?>!</strong> ภาพรวมข้อมูลและกิจกรรมล่าสุดในระบบ
            </p>
        </div>

        <?php if (isset($_GET['action_success'])): echo showAlert(htmlspecialchars($_GET['action_success']), 'success'); endif; ?>

        <section class="stats-grid" style="display: flex; justify-content: center; gap: 2rem; flex-wrap: wrap; margin-bottom: 2rem;">
            <div class="stat-card primary" style="min-width:200px;">
            <div class="stat-icon"><i class="fas fa-users"></i></div>
            <div class="stat-number"><?php echo number_format($stats_data['total_users_example']); ?></div>
            <div class="stat-label">ผู้ใช้งานทั้งหมด</div>
            </div>
            <div class="stat-card info" style="min-width:200px;"> 
            <div class="stat-icon"><i class="fas fa-user-plus"></i></div>
            <div class="stat-number"><?php echo number_format($stats_data['new_customers_last_7_days']); ?></div>
            <div class="stat-label">ลูกค้าใหม่ (7 วัน)</div>
            </div>
            <div class="stat-card success" style="min-width:200px;"> 
            <div class="stat-icon"><i class="fas fa-hand-holding-usd"></i></div>
            <div class="stat-number"><?php echo htmlspecialchars($stats_data['revenue_this_month_example']); ?></div>
            <div class="stat-label">รายรับเดือนนี้ (ตัวอย่าง)</div>
            </div>
            <div class="stat-card warning" style="min-width:200px;">
            <div class="stat-icon"><i class="fas fa-tasks-alt"></i></div>
            <div class="stat-number"><?php echo number_format($stats_data['pending_tasks_example']); ?></div>
            <div class="stat-label">งานที่ค้างอยู่</div>
            </div>
        </section>

        <div class="card">
            <div class="card-header"><h3><i class="fas fa-history" style="color:var(--secondary-color);"></i> กิจกรรมล่าสุดในระบบ</h3></div>
            <div class="card-body activity-log">
                <?php if (!empty($recent_activities_example)): ?>
                    <ul>
                        <?php foreach ($recent_activities_example as $activity): ?>
                            <li>
                                <div class="activity-icon"><i class="<?php echo htmlspecialchars($activity['icon']); ?>"></i></div>
                                <div class="activity-details">
                                    <span class="activity-action">
                                        <strong><?php echo htmlspecialchars($activity['user']); ?>:</strong>
                                        <?php echo htmlspecialchars($activity['action']); ?>
                                    </span>
                                    <span class="activity-time"><?php echo htmlspecialchars($activity['time']); ?></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="no-notifications" style="text-align:center; padding:1rem; color:var(--muted-text);">ไม่มีกิจกรรมล่าสุด</p>
                <?php endif; ?>
            </div>
            <?php if (count($recent_activities_example) >= 4): // Example limit ?>
            <div class="card-footer" style="text-align: right; background-color:#fcfdff; padding:0.75rem 1.5rem;">
                <a href="#" class="btn btn-sm btn-outline-primary"><i class="fas fa-list"></i> ดูกิจกรรมทั้งหมด</a>
            </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="card-header"><h3><i class="fas fa-bolt" style="color:var(--secondary-color);"></i> ทางลัดด่วน</h3></div>
            <div class="card-body">
                <div class="dashboard-quick-actions">
                    <a href="<?php echo BASE_URL; ?>pages/customers.php?action=add#customerFormContainer" class="btn btn-success">
                        <i class="fas fa-user-plus"></i> เพิ่มลูกค้าใหม่
                    </a>
                    <a href="<?php echo BASE_URL; ?>pages/customers.php" class="btn btn-info">
                        <i class="fas fa-search"></i> ค้นหาข้อมูลลูกค้า
                    </a>
                    <a href="<?php echo BASE_URL; ?>pages/profile.php" class="btn btn-outline-primary">
                        <i class="fas fa-user-cog"></i> ตั้งค่าโปรไฟล์
                    </a>
                    <a href="#" class="btn btn-outline-primary" onclick="alert('ฟีเจอร์รายงานกำลังพัฒนา'); return false;">
                        <i class="fas fa-file-alt"></i> ดูรายงาน (ตัวอย่าง)
                    </a>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3><i class="fas fa-user-tie" style="color:var(--primary-color);"></i> ข้อมูลสรุปส่วนตัว</h3></div>
            <div class="card-body">
                <div class="user-info-grid">
                    <div class="user-info-item">
                        <strong><i class="fas fa-id-badge"></i> ชื่อเต็ม:</strong>
                        <span><?php echo htmlspecialchars($currentUser['full_name']); ?></span>
                    </div>
                    <div class="user-info-item">
                        <strong><i class="fas fa-at"></i> อีเมล:</strong>
                        <span><?php echo htmlspecialchars($currentUser['email']); ?></span>
                    </div>
                    <div class="user-info-item">
                        <strong><i class="fas fa-sign-in-alt"></i> เข้าสู่ระบบล่าสุด:</strong>
                        <span><?php echo $currentUser['last_login'] ? date('d F Y, H:i น.', strtotime($currentUser['last_login'])) : 'ไม่มีข้อมูล'; ?></span>
                    </div>
                    <div class="user-info-item">
                        <strong><i class="fas fa-calendar-plus"></i> สมัครเมื่อ:</strong>
                        <span><?php echo date('d F Y', strtotime($currentUser['created_at'])); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3><i class="fas fa-bell" style="color:var(--danger-color);"></i> แจ้งเตือนระบบ</h3></div>
            <div class="card-body">
                <ul style="list-style:none; padding:0; margin:0;">
                    <li><i class="fas fa-exclamation-triangle" style="color:orange;"></i> พื้นที่เก็บข้อมูลใกล้เต็ม (85%)</li>
                    <li><i class="fas fa-server" style="color:#888;"></i> เซิร์ฟเวอร์ทำงานปกติ</li>
                    <li><i class="fas fa-user-shield" style="color:#007bff;"></i> มีการเข้าสู่ระบบจากอุปกรณ์ใหม่</li>
                </ul>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3><i class="fas fa-chart-line" style="color:var(--success-color);"></i> กราฟลูกค้าใหม่ 7 วันล่าสุด</h3></div>
            <div class="card-body">
                <canvas id="newCustomersChart" height="80"></canvas>
            </div>
        </div>
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
        <script>
        // ตัวอย่างข้อมูลกราฟ (สามารถดึงจาก backend ได้จริง)
        const ctx = document.getElementById('newCustomersChart').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['วันจันทร์', 'อังคาร', 'พุธ', 'พฤหัส', 'ศุกร์', 'เสาร์', 'อาทิตย์'],
                datasets: [{
                    label: 'ลูกค้าใหม่',
                    data: [1, 2, 0, 1, 0, 0, 1],
                    borderColor: 'rgba(54, 162, 235, 1)',
                    backgroundColor: 'rgba(54, 162, 235, 0.1)',
                    tension: 0.3,
                    fill: true,
                    pointRadius: 5,
                    pointBackgroundColor: 'rgba(54, 162, 235, 1)'
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false },
                },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });
        </script>

    </main>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
</body>
</html>