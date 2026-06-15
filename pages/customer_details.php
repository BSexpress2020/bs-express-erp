<?php
date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$currentUser = getCurrentUser();
$customerManager = new CustomerManager();
$page_title = "รายละเอียดลูกค้า";

// --- 1. รับ ID และดึงข้อมูล ---
$customer_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$customer = null;
$locations = [];
$jobHistory = [];
$stats = [
    'recency_days' => '-',
    'total_jobs' => '-',
    'total_revenue' => 0.0
];

// --- Flash Message from create_job.php ---
$form_message = $_SESSION['form_message_customer_details'] ?? '';
unset($_SESSION['form_message_customer_details']);

if ($customer_id > 0) {
    // ดึงข้อมูลลูกค้าและที่อยู่
    $customer = $customerManager->getCustomerById($customer_id);
    $locations = $customer ? $customer['locations'] : [];

    // สถิติลูกค้า (ถ้ามีฟังก์ชันนี้)
    if (method_exists($customerManager, 'getCustomerStats')) {
        $statsData = $customerManager->getCustomerStats($customer_id);
        if ($statsData) {
            $stats = array_merge($stats, $statsData);
        }
    }
}

// --- 2. Helper Functions for this page ---
function getStatusBadge($status) {
    $statusClasses = [
        'รอเช็ครถเข้ารับ' => 'bg-secondary',
        'รถเข้ารับแล้ว' => 'bg-success',
        'ลูกค้าเลื่อนรับ' => 'bg-warning text-dark',
        'ตัดรอบ' => 'bg-primary',
        'รถไม่เข้ารับ' => 'bg-danger',
        'ยกเลิก' => 'bg-dark',
        'มาส่งเอง' => 'bg-info text-dark'
    ];
    $class = $statusClasses[$status] ?? 'bg-light text-dark';
    return "<span class=\"badge {$class}\">" . htmlspecialchars($status) . "</span>";
}

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet"> <!-- Added Toastr CSS -->
    <link href="<?php echo BASE_URL; ?>css/style.php" rel="stylesheet">
    <style>
        .profile-card ul {
            list-style-type: none;
            padding-left: 0;
        }
        .profile-card li {
            display: flex;
            justify-content: space-between;
            padding: 0.5rem 0;
            border-bottom: 1px solid #f0f0f0;
        }
        .profile-card li strong {
            margin-right: 1rem;
            color: #6c757d;
        }
        .stat-card {
            text-align: center;
        }
        .stat-card .stat-value {
            font-size: 2rem;
            font-weight: 700;
        }
        .stat-card .stat-label {
            font-size: 0.9rem;
            color: #6c757d;
        }
        .location-card .list-group-item {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">

            <?php if ($customer): ?>
                <!-- Header -->
                <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <div>
                        <h1 class="h2"><i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($customer['branch_name']); ?></h1>
                        <p class="text-muted mb-0">รหัสสาขา: <?php echo htmlspecialchars($customer['branch_code']); ?></p>
                    </div>
                    <div>
                        <a href="<?php echo BASE_URL; ?>pages/customers.php" class="btn btn-outline-secondary me-2">
                            <i class="fas fa-list"></i> ข้อมูลลูกค้า
                        </a>
                        <a href="<?php echo BASE_URL; ?>pages/rfm_analysis.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> กลับไปหน้าวิเคราะห์
                        </a>
                        <!-- This link assumes 'edit_customer.php' exists -->
                        <a href="<?php echo BASE_URL; ?>pages/edit_customer.php?id=<?php echo $customer_id; ?>" class="btn btn-primary">
                            <i class="fas fa-edit"></i> แก้ไขข้อมูลลูกค้า
                        </a>
                        <a href="<?php echo BASE_URL; ?>pages/accounting/customer_ledger.php?customer_id=<?php echo $customer_id; ?>" class="btn btn-info">
                            <i class="fas fa-book-open"></i> สมุดบัญชีลูกค้า
                        </a>
                        <!-- === MODIFICATION START: Added New Job Button === -->
                        <a href="<?php echo BASE_URL; ?>pages/create_job.php?customer_id=<?php echo $customer_id; ?>" class="btn btn-success">
                            <i class="fas fa-plus-circle"></i> เพิ่มออเดอร์ใหม่
                        </a>
                        <!-- === MODIFICATION END === -->
                    </div>
                </div>

                <!-- Main Content -->
                <div class="row">
                    <!-- Left Column: Profile & Locations -->
                    <div class="col-lg-5">
                        <!-- Profile Card -->
                        <div class="card mb-4 profile-card">
                            <div class="card-header"><i class="fas fa-id-card"></i> โปรไฟล์ลูกค้า</div>
                            <div class="card-body">
                                <ul>
                                    <li><strong>ชื่อลูกค้า:</strong> <span><?php echo htmlspecialchars($customer['branch_name']); ?></span></li>
                                    <li><strong>รหัสสาขา:</strong> <span><?php echo htmlspecialchars($customer['branch_code']); ?></span></li>
                                    <li><strong>กลุ่มลูกค้า:</strong> <span class="badge bg-info"><?php echo htmlspecialchars($customer['customer_group']); ?></span></li>
                                    <li><strong>ผู้ติดต่อหลัก:</strong> <span><?php echo htmlspecialchars($customer['contact_name'] ?? '-'); ?></span></li>
                                    <li><strong>เบอร์โทรหลัก:</strong> <span><?php echo htmlspecialchars($customer['phone'] ?? '-'); ?></span></li>
                                    <li><strong>อีเมล:</strong> <span><?php echo htmlspecialchars($customer['email'] ?? '-'); ?></span></li>
                                    <li><strong>เลขประจำตัวผู้เสียภาษี:</strong> <span><?php echo htmlspecialchars($customer['tax_id'] ?? '-'); ?></span></li>
                                    <li><strong>ผู้ดูแล:</strong> <span><?php echo htmlspecialchars($customer['caretaker'] ?? '-'); ?></span></li>
                                </ul>
                            </div>
                        </div>
                        
                        <!-- Locations Card -->
                        <div class="card mb-4 location-card">
                            <div class="card-header"><i class="fas fa-map-marker-alt"></i> ที่อยู่สำหรับเข้ารับพัสดุ (<?php echo count($locations); ?>)</div>
                            <ul class="list-group list-group-flush">
                                <?php if (empty($locations)): ?>
                                    <li class="list-group-item">ไม่มีข้อมูลที่อยู่</li>
                                <?php else: ?>
                                    <?php foreach ($locations as $loc): ?>
                                    <li class="list-group-item">
                                        <div>
                                            <strong><?php echo htmlspecialchars($loc['location_name'] ?: 'ที่อยู่หลัก'); ?></strong>
                                            <?php if ($loc['is_primary']): ?>
                                                <span class="badge bg-success">Primary</span>
                                            <?php endif; ?>
                                            <p class="mb-1"><?php echo htmlspecialchars($loc['address']); ?></p>
                                            <?php if (!empty($loc['subdistrict']) || !empty($loc['district']) || !empty($loc['province'])): ?>
                                                <p class="mb-1 small text-muted">
                                                    <?php
                                                    $address_parts = [];
                                                    if (!empty($loc['subdistrict'])) $address_parts[] = 'ตำบล ' . $loc['subdistrict'];
                                                    if (!empty($loc['district'])) $address_parts[] = 'อำเภอ ' . $loc['district'];
                                                    if (!empty($loc['province'])) $address_parts[] = 'จังหวัด ' . $loc['province'];
                                                    if (!empty($loc['postal_code'])) $address_parts[] = 'รหัสไปรษณีย์ ' . $loc['postal_code'];
                                                    echo htmlspecialchars(implode(' ', $address_parts));
                                                    ?>
                                                </p>
                                            <?php endif; ?>
                                            <small><i class="fas fa-phone fa-xs"></i> <?php echo htmlspecialchars($loc['location_contact_name'] ? $loc['location_contact_name'] : '-'); ?> <?php echo htmlspecialchars($loc['location_phone'] ?: '-'); ?></small>
                                        </div>
                                        <?php if ($loc['location_link']): ?>
                                            <a href="<?php echo htmlspecialchars($loc['location_link']); ?>" target="_blank" class="btn btn-sm btn-outline-primary mt-2">
                                                <i class="fas fa-map"></i>
                                            </a>
                                        <?php endif; ?>
                                    </li>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>

                    <!-- Right Column: Stats & History -->
                    <div class="col-lg-7">
                        <!-- Stats Row -->
                        <div class="row">
                            <div class="col-md-4 mb-4">
                                <div class="card stat-card h-100">
                                    <div class="card-body">
                                        <div class="stat-value text-danger"><?php echo is_numeric($stats['recency_days']) ? number_format($stats['recency_days']) : '-'; ?></div>
                                        <div class="stat-label">วัน (ไม่ได้ใช้บริการ)</div>
                                    </div>
                                </div>
                            </div>
                             <div class="col-md-4 mb-4">
                                <div class="card stat-card h-100">
                                    <div class="card-body">
                                        <div class="stat-value text-primary"><?php echo is_numeric($stats['total_jobs']) ? number_format($stats['total_jobs']) : '-'; ?></div>
                                        <div class="stat-label">จำนวนงานทั้งหมด</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 mb-4">
                                <div class="card stat-card h-100">
                                    <div class="card-body">
                                        <div class="stat-value text-success"><?php echo number_format($stats['total_revenue'], 2); ?></div>
                                        <div class="stat-label">ยอดเงินรวม (บาท)</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Job History Card -->
                        <div class="card mb-4">
                            <div class="card-header"><i class="fas fa-history"></i> ประวัติการเข้ารับล่าสุด (20 รายการ)</div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th>วันที่</th>
                                                <th>คนขับ</th>
                                                <th>สถานะ</th>
                                                <th>มูลค่า</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($jobHistory)): ?>
                                                <tr><td colspan="4" class="text-center p-3">ไม่มีประวัติ</td></tr>
                                            <?php else: ?>
                                                <?php foreach ($jobHistory as $job): ?>
                                                <tr>
                                                    <td><?php echo (new DateTime($job['job_date']))->format('d/m/Y'); ?></td>
                                                    <td><?php echo htmlspecialchars($job['driver_name'] ?? '-'); ?></td>
                                                    <td><?php echo getStatusBadge($job['pickup_status']); ?></td>
                                                    <td><?php echo number_format($job['total'] ?? 0, 2); ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            <?php else: ?>
                <!-- Not Found Message -->
                <div class="alert alert-danger text-center">
                    <h4 class="alert-heading"><i class="fas fa-exclamation-triangle"></i> ไม่พบข้อมูล</h4>
                    <p>ไม่พบข้อมูลลูกค้าสำหรับ ID: <?php echo htmlspecialchars($customer_id); ?></p>
                    <a href="<?php echo BASE_URL; ?>pages/customers.php" class="btn btn-danger">กลับไปหน้ารายชื่อ</a>
                </div>
            <?php endif; ?>

        </main>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script> <!-- Added jQuery -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script> <!-- Added Toastr JS -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Toastr notification for success message
        toastr.options = { "closeButton": true, "progressBar": true, "positionClass": "toast-top-right" };
        
        <?php if (!empty($form_message)): ?>
            toastr.success('<?php echo addslashes($form_message); ?>');
        <?php endif; ?>
    });
    </script>
</body>
</html>

