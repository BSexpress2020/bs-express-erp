<?php

date_default_timezone_set('Asia/Bangkok');

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$currentUser = getCurrentUser();
$jobManager = new PickupJobManager();
$user_role = $currentUser['role'] ?? 'user';

// --- Helper function for status badges ---
function getStatusBadge($status, $type) {
    $statusClasses = [
        'pickup' => [
            'รอเช็ครถเข้ารับ' => 'bg-secondary',
            'รถเข้ารับแล้ว' => 'bg-success',
            'ลูกค้าเลื่อนรับ' => 'bg-warning text-dark',
            'ตัดรอบ' => 'bg-primary',
            'รถไม่เข้ารับ' => 'bg-danger',
            'ยกเลิก' => 'bg-dark',
            'มาส่งเอง' => 'bg-info text-dark'
        ],
        'printed' => [
            'รอสร้างใบคุม' => 'bg-secondary',
            'สร้างใบคุมแล้ว' => 'bg-primary',
            'มีรายการเพิ่ม' => 'bg-warning text-dark',
            'พิมพ์แล้ว' => 'bg-success',
            'สาขาพิมพ์แล้ว' => 'bg-info text-dark'
        ],
        'control_sheet' => [
            'N/A' => 'bg-light text-dark',
            'Pending trip' => 'bg-secondary',
            'Start trip' => 'bg-primary',
            'End trip' => 'bg-success'
        ],
        'call_request' => [
            'No' => 'bg-secondary',
            'Called' => 'bg-success'
        ]
    ];

    $displayText = htmlspecialchars($status ?? '');
    if ($type === 'call_request') {
        $displayText = ($status === 'No') ? 'ยังไม่เรียก' : 'เรียกแล้ว';
    }

    $class = $statusClasses[$type][$status] ?? 'bg-light text-dark';
    return "<span class=\"badge {$class}\">{$displayText}</span>";
}

// --- Initialization & Filter Handling ---
$form_error = $_SESSION['form_error_pickup_job'] ?? '';
$form_message = $_SESSION['form_message_pickup_job'] ?? '';
unset($_SESSION['form_error_pickup_job'], $_SESSION['form_message_pickup_job']);
$form_values = $_SESSION['form_values_pickup_job'] ?? [];
unset($_SESSION['form_values_pickup_job']);
$showModalOnError = !empty($form_error);
$filters = [
    'start_date' => $_GET['start_date'] ?? date('Y-m-d'),
    'end_date' => $_GET['end_date'] ?? date('Y-m-d'),
    'search' => sanitize($_GET['search'] ?? ''),
    'pickup_status' => sanitize($_GET['pickup_status'] ?? 'all'),
    'printed_status' => sanitize($_GET['printed_status'] ?? 'all'),
    'control_sheet_status' => sanitize($_GET['control_sheet_status'] ?? 'all'),
    'call_request_status' => sanitize($_GET['call_request_status'] ?? 'all'),
    'province' => sanitize($_GET['province'] ?? ''),
    'district' => sanitize($_GET['district'] ?? ''),
    'subdistrict' => sanitize($_GET['subdistrict'] ?? ''),
    'sort_by' => sanitize($_GET['sort_by'] ?? 'job_date'),
    'sort_dir' => sanitize($_GET['sort_dir'] ?? 'desc'),
    'limit' => sanitize($_GET['limit'] ?? 20),
    'view' => sanitize($_GET['view'] ?? 'active')
];

// --- Data Fetching ---
$page = max(1, (int)($_GET['page'] ?? 1));
$summary = $jobManager->getJobSummary($filters);
$driverSummary = $jobManager->getDriverJobSummary($filters);
$customerGroupSummary = $jobManager->getCustomerGroupSummary($filters);
$totalJobs = $summary['total'];

$limit = $filters['limit'];
if ($limit === 'all') {
    $limit = $totalJobs > 0 ? $totalJobs : 9999;
} else {
    $limit = (int)$limit;
}

$data = $jobManager->getAllJobs($filters, $page, $limit);
$jobs = $data['jobs'];
$totalPages = ($limit > 0 && $limit != 9999) ? ceil($totalJobs / $limit) : 1;
$page_title = "รายการเข้ารับพัสดุ";

// --- Helper functions for links ---
function getSortUrl($column, $currentSortBy, $currentSortDir, $filters) {
    $sortDir = ($currentSortBy == $column && $currentSortDir == 'asc') ? 'desc' : 'asc';
    $queryParams = array_merge($filters, ['sort_by' => $column, 'sort_dir' => $sortDir]);
    return '?' . http_build_query($queryParams);
}

function getSortIcon($column, $currentSortBy, $currentSortDir) {
    if ($currentSortBy == $column) {
        return $currentSortDir == 'asc' ? '<i class="fas fa-sort-up ms-1"></i>' : '<i class="fas fa-sort-down ms-1"></i>';
    }
    return '<i class="fas fa-sort text-muted opacity-50 ms-1"></i>';
}

function getViewUrl($view, $filters) {
    $queryParams = $filters;
    unset($queryParams['pickup_status']);
    $queryParams['view'] = $view;
    $queryParams['page'] = 1;
    return '?' . http_build_query($queryParams);
}

// --- Check if any filter is active ---
$isFilterActive = false;
if (
    !empty($_GET['search']) ||
    (isset($_GET['pickup_status']) && $_GET['pickup_status'] !== 'all') ||
    (isset($_GET['printed_status']) && $_GET['printed_status'] !== 'all') ||
    (isset($_GET['control_sheet_status']) && $_GET['control_sheet_status'] !== 'all') ||
    (isset($_GET['call_request_status']) && $_GET['call_request_status'] !== 'all') ||
    (isset($_GET['start_date']) && $_GET['start_date'] !== date('Y-m-d')) ||
    (isset($_GET['end_date']) && $_GET['end_date'] !== date('Y-m-d'))
) {
    $isFilterActive = true;
}

// --- NEW (PERFORMANCE): สร้างฟังก์ชันเรนเดอร์ตาราง และเช็คโหมด AJAX ---
function renderJobRowsHtml($jobs) {
    if (empty($jobs)) {
        echo '<tr><td colspan="18" class="text-center p-4">ไม่พบข้อมูลตามเงื่อนไขที่กำหนด</td></tr>';
        return;
    }
    foreach ($jobs as $job) {
        ?>
        <tr data-job-id="<?php echo $job['id']; ?>" data-pickup-status="<?php echo htmlspecialchars($job['pickup_status']); ?>">
            <td class="print-hide"><input type="checkbox" class="form-check-input job-checkbox" value="<?php echo $job['id']; ?>"></td>
            <td><?php echo (new DateTime($job['job_date']))->format('d/m/Y'); ?></td>
            <td><?php echo htmlspecialchars($job['control_number'] ?? ''); ?></td>
            <td class="text-end"><?php echo isset($job['total_shipping_cost']) && $job['total_shipping_cost'] != null ? number_format($job['total_shipping_cost'], 2) . ' ฿' : '-'; ?></td>
            <td><strong><?php echo htmlspecialchars($job['branch_code'] ?? ''); ?></strong></td>
            <td><?php echo htmlspecialchars(($job['location_name'] ?: $job['branch_name']) ?? ''); ?></td>
            <td class="print-hide"><?php echo htmlspecialchars($job['subdistrict'] ?? ''); ?></td>
            <td class="print-hide"><?php echo htmlspecialchars($job['district'] ?? ''); ?></td>
            <td class="print-hide"><?php echo htmlspecialchars($job['province'] ?? ''); ?></td>
            <td class="print-hide"><?php echo htmlspecialchars($job['postal_code'] ?? ''); ?></td>
            <td class="print-hide"><?php echo htmlspecialchars($job['customer_group'] ?? ''); ?></td>
            <td><?php echo htmlspecialchars($job['driver_name'] ?? ''); ?></td>
            <td><?php echo getStatusBadge($job['pickup_status'], 'pickup'); ?></td>
            <td class="print-hide"><?php echo getStatusBadge($job['printed_status'], 'printed'); ?></td>
            <td class="print-hide"><?php echo getStatusBadge($job['control_sheet_status'], 'control_sheet'); ?></td>
            <td class="print-hide"><?php echo getStatusBadge($job['call_request_status'], 'call_request'); ?></td>
            <td class="text-truncate print-truncate-reset" style="max-width: 150px;" title="<?php echo htmlspecialchars($job['notes'] ?? ''); ?>"><?php echo htmlspecialchars($job['notes'] ?? ''); ?></td>
            <td class="text-nowrap print-hide">
                <button type="button" class="btn btn-sm btn-info view-btn" data-id="<?php echo $job['id']; ?>" title="ดูรายละเอียด"><i class="fas fa-eye"></i></button>
                <button type="button" class="btn btn-sm btn-warning edit-btn" data-id="<?php echo $job['id']; ?>" title="แก้ไข"><i class="fas fa-edit"></i></button>
            </td>
        </tr>
        <?php
    }
}

// ถ้าเป็นการ Request จาก Auto Refresh (AJAX) ให้ส่งกลับแค่ HTML ของตารางแล้วหยุดการทำงาน
if (isset($_GET['ajax']) && $_GET['ajax'] === 'table_only') {
    renderJobRowsHtml($jobs);
    exit;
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
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet">
    
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.css">
    <?php include __DIR__ . '/partials/_pickup_jobs_styles.php'; ?>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">
            <!-- เพิ่มคลาส .print-hide เพื่อซ่อนแถบนี้ตอนปริ้นท์ -->
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom print-hide">
                <h1 class="h2"><i class="fas fa-calendar-alt"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <div>
                    <button type="button" class="btn btn-success" id="addJobBtn" data-bs-toggle="modal" data-bs-target="#jobModal">
                        <i class="fas fa-plus"></i> เพิ่มรายการ <span class="kbd">Ctrl+Alt+N</span>
                    </button>
                    <!-- ปุ่มพิมพ์รายงาน PDF -->
                    <button type="button" class="btn btn-outline-danger ms-2" onclick="window.print()">
                        <i class="fas fa-file-pdf"></i> พิมพ์รายงาน
                    </button>
                    <a href="<?php echo BASE_URL; ?>actions/export_pickup_jobs.php?<?php echo http_build_query($filters); ?>" class="btn btn-outline-primary ms-2" target="_blank">
                        <i class="fas fa-file-excel"></i> ส่งออก Excel
                    </a>
                    <button type="button" class="btn btn-outline-success ms-2" id="importShippingBtn" data-bs-toggle="modal" data-bs-target="#importShippingModal">
                        <i class="fas fa-file-import"></i> นำเข้าค่าขนส่ง
                    </button>
                </div>
            </div>
            
            <?php
            $pendingPickups = $summary['pending'] ?? 0;
            $issueCount = $summary['issue'] ?? 0;
            if ($pendingPickups > 10 || $issueCount > 0):
            ?>
            <!-- เพิ่มคลาส .print-hide เพื่อซ่อนแถบแจ้งเตือนตอนปริ้นท์ -->
            <div class="alert alert-warning alert-dismissible fade show alert-banner print-hide" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <strong>แจ้งเตือน:</strong>
                <?php if ($pendingPickups > 10): ?>
                    มีงานรอดำเนินการ <strong><?php echo $pendingPickups; ?></strong> รายการ
                <?php endif; ?>
                <?php if ($issueCount > 0): ?>
                    <?php if ($pendingPickups > 10) echo " | "; ?>
                    มีงานที่มีปัญหา <strong><?php echo $issueCount; ?></strong> รายการ
                <?php endif; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <div class="row mb-3 print-hide"> <!-- Added print-hide to keep original dashboard hidden in print -->
                <div class="col-lg-2 col-md-6 mb-3">
                    <div class="card text-white bg-primary h-100">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="stat-card-title"><?php echo $summary['total']; ?></div>
                                    <p class="card-text mb-0">รายการทั้งหมด</p>
                                </div>
                                <i class="fas fa-list-alt fa-3x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-2 col-md-6 mb-3">
                    <div class="card text-white bg-success h-100">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="stat-card-title"><?php echo $summary['completed']; ?></div>
                                    <p class="card-text mb-0">สำเร็จแล้ว</p>
                                </div>
                                <i class="fas fa-check-circle fa-3x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-2 col-md-6 mb-3">
                    <div class="card text-white bg-warning h-100">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="stat-card-title"><?php echo $summary['pending']; ?></div>
                                    <p class="card-text mb-0">รอ/กำลังทำ</p>
                                </div>
                                <i class="fas fa-hourglass-half fa-3x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-2 col-md-6 mb-3">
                    <div class="card text-white bg-danger h-100">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="stat-card-title"><?php echo $summary['issue']; ?></div>
                                    <p class="card-text mb-0">มีปัญหา/ยกเลิก</p>
                                </div>
                                <i class="fas fa-exclamation-triangle fa-3x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-2 col-md-6 mb-3">
                    <div class="card text-white bg-info h-100">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="stat-card-title"><?php echo number_format($summary['shipping_total'] ?? 0, 2); ?></div>
                                    <p class="card-text mb-0">ยอดค่าขนส่ง (รวม)</p>
                                </div>
                                <i class="fas fa-money-bill-wave fa-3x opacity-50"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Import Shipping Costs Modal -->
            <div class="modal fade" id="importShippingModal" tabindex="-1" aria-labelledby="importShippingModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form id="importShippingForm" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCsrfToken(); ?>">
                            <div class="modal-header">
                                <h5 class="modal-title" id="importShippingModalLabel"><i class="fas fa-file-import"></i> นำเข้ายอดค่าขนส่ง</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p>อัพโหลดไฟล์ที่มีคอลัมน์อย่างน้อย <code>control_number</code> และ <code>total_shipping_cost</code> (.xlsx หรือ .csv)</p>
                                <div class="mb-3">
                                    <label for="excel_file" class="form-label">ไฟล์ Excel / CSV</label>
                                    <input type="file" name="excel_file" id="excel_file" class="form-control" accept=".csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" required>
                                </div>
                                <div id="importResult" style="display:none;">
                                    <h6>ผลการนำเข้า</h6>
                                    <div id="importSummary" class="mb-2"></div>
                                    <div id="importErrors" style="max-height:250px; overflow:auto; font-size:0.9rem;"></div>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                                <button type="submit" class="btn btn-success" id="importSubmitBtn"><span class="spinner-border spinner-border-sm" style="display:none;"></span> นำเข้า</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="card mb-3 print-hide">
                <div class="card-body py-2">
                    <div class="d-flex align-items-center flex-wrap">
                        <span class="me-2"><i class="fas fa-calendar-day"></i> เลือกเร็ว:</span>
                        <div class="quick-filter-pills">
                            <button type="button" class="btn btn-sm btn-outline-primary quick-date-filter" data-days="0">วันนี้</button>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="quickDateTomorrow">วันพรุ่งนี้</button>
                            <button type="button" class="btn btn-sm btn-outline-primary quick-date-filter" data-days="1">เมื่อวาน</button>
                            <button type="button" class="btn btn-sm btn-outline-primary quick-date-filter" data-days="7">7 วันย้อนหลัง</button>
                            <button type="button" class="btn btn-sm btn-outline-primary quick-date-filter" data-days="30">30 วันย้อนหลัง</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="clearDateFilter">
                                <i class="fas fa-times"></i> ล้างวันที่
                            </button>
                        </div>
                        <div class="ms-auto">
                            <button type="button" class="btn btn-sm btn-outline-info" id="autoRefreshToggle">
                                <i class="fas fa-sync-alt"></i> Auto Refresh: <span id="autoRefreshStatus">OFF</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!empty($driverSummary)): ?>
            <!-- เปลี่ยนจาก aria-expanded="false" เป็น "true" และใช้ class "collapse show" เพื่อให้การ์ดกางออกเสมอในหน้าเว็บ -->
            <div class="card mb-3 print-hide">
                <div class="card-header collapsible-header" data-bs-toggle="collapse" href="#driverSummaryCollapse" role="button" aria-expanded="true" aria-controls="driverSummaryCollapse">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-user-check me-2"></i>สรุปงานที่สำเร็จแล้ว (ตามพนักงานขับรถ)</h5>
                        <i class="fas fa-chevron-down collapse-icon"></i>
                    </div>
                </div>
                <div class="collapse show" id="driverSummaryCollapse">
                    <div class="card-body">
                        <div class="row">
                            <?php foreach ($driverSummary as $driver_summary): ?>
                                <div class="col-lg-3 col-md-4 col-sm-6 mb-2">
                                    <div class="d-flex justify-content-between align-items-center border rounded p-2">
                                        <span><?php echo htmlspecialchars($driver_summary['driver_name']); ?></span>
                                        <span class="badge bg-success rounded-pill"><?php echo $driver_summary['job_count']; ?> จุด</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($customerGroupSummary)): ?>
            <!-- ให้การ์ดกางออกเสมอในหน้าเว็บเช่นเดียวกัน -->
            <div class="card mb-3 print-hide">
                <div class="card-header collapsible-header" data-bs-toggle="collapse" href="#customerGroupSummaryCollapse" role="button" aria-expanded="true" aria-controls="customerGroupSummaryCollapse">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-users me-2"></i>สรุปงานตามกลุ่มลูกค้า</h5>
                        <i class="fas fa-chevron-down collapse-icon"></i>
                    </div>
                </div>
                <div class="collapse show" id="customerGroupSummaryCollapse">
                    <div class="card-body">
                        <div class="row">
                            <?php foreach ($customerGroupSummary as $group_summary): ?>
                                <div class="col-lg-3 col-md-4 col-sm-6 mb-2">
                                    <div class="d-flex justify-content-between align-items-center border rounded p-2">
                                        <span><?php echo htmlspecialchars($group_summary['customer_group']); ?></span>
                                        <span class="badge bg-info rounded-pill"><?php echo $group_summary['job_count']; ?> รายการ</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="card mb-3 print-hide">
                <div class="card-header collapsible-header" data-bs-toggle="collapse" href="#filterCollapse" role="button" aria-expanded="<?php echo $isFilterActive ? 'true' : 'false'; ?>" aria-controls="filterCollapse">
                    <div class="d-flex justify-content-between align-items-center">
                        <span><i class="fas fa-filter"></i> ตัวกรองข้อมูล <span class="kbd">Ctrl+Alt+F</span></span>
                        <i class="fas fa-chevron-down collapse-icon"></i>
                    </div>
                </div>
                <div class="collapse <?php echo $isFilterActive ? 'show' : ''; ?>" id="filterCollapse">
                    <div class="card-body">
                        <form method="GET" class="row g-3 align-items-end" id="filterForm">
                            <div class="col-md-4">
                                <label for="date_range" class="form-label">ช่วงวันที่:</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-white"><i class="fas fa-calendar-alt text-primary"></i></span>
                                    <input type="text" id="date_range" class="form-control bg-white" placeholder="เลือกช่วงวันที่..." readonly>
                                </div>
                                <input type="hidden" name="start_date" id="start_date" value="<?php echo htmlspecialchars($filters['start_date']); ?>">
                                <input type="hidden" name="end_date" id="end_date" value="<?php echo htmlspecialchars($filters['end_date']); ?>">
                            </div>
                            
                            <div class="col-md-5">
                                <label for="search" class="form-label">ค้นหา: <span class="kbd text-muted">Ctrl+Alt+S</span></label>
                                <input type="search" name="search" id="search" class="form-control" placeholder="ชื่อสาขา, คนขับ, เลขที่ใบคุม..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                            </div>

                            <div class="col-md-3">
                                <label for="pickup_status_filter" class="form-label">สถานะเข้ารับ:</label>
                                <select name="pickup_status" id="pickup_status_filter" class="form-select">
                                    <option value="all">ทั้งหมด</option>
                                    <option value="รอเช็ครถเข้ารับ" <?php if($filters['pickup_status'] == 'รอเช็ครถเข้ารับ') echo 'selected'; ?>>รอเช็ครถเข้ารับ</option>
                                    <option value="รถเข้ารับแล้ว" <?php if($filters['pickup_status'] == 'รถเข้ารับแล้ว') echo 'selected'; ?>>รถเข้ารับแล้ว</option>
                                    <option value="ลูกค้าเลื่อนรับ" <?php if($filters['pickup_status'] == 'ลูกค้าเลื่อนรับ') echo 'selected'; ?>>ลูกค้าเลื่อนรับ</option>
                                    <option value="ตัดรอบ" <?php if($filters['pickup_status'] == 'ตัดรอบ') echo 'selected'; ?>>ตัดรอบ</option>
                                    <option value="รถไม่เข้ารับ" <?php if($filters['pickup_status'] == 'รถไม่เข้ารับ') echo 'selected'; ?>>รถไม่เข้ารับ</option>
                                    <option value="ยกเลิก" <?php if($filters['pickup_status'] == 'ยกเลิก') echo 'selected'; ?>>ยกเลิก</option>
                                    <option value="มาส่งเอง" <?php if($filters['pickup_status'] == 'มาส่งเอง') echo 'selected'; ?>>มาส่งเอง</option>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label for="printed_status_filter" class="form-label">สถานะพิมพ์:</label>
                                <select name="printed_status" id="printed_status_filter" class="form-select">
                                    <option value="all">ทั้งหมด</option>
                                    <option value="รอสร้างใบคุม" <?php if($filters['printed_status'] == 'รอสร้างใบคุม') echo 'selected'; ?>>รอสร้างใบคุม</option>
                                    <option value="สร้างใบคุมแล้ว" <?php if($filters['printed_status'] == 'สร้างใบคุมแล้ว') echo 'selected'; ?>>สร้างใบคุมแล้ว</option>
                                    <option value="มีรายการเพิ่ม" <?php if($filters['printed_status'] == 'มีรายการเพิ่ม') echo 'selected'; ?>>มีรายการเพิ่ม</option>
                                    <option value="พิมพ์แล้ว" <?php if($filters['printed_status'] == 'พิมพ์แล้ว') echo 'selected'; ?>>พิมพ์แล้ว</option>
                                    <option value="สาขาพิมพ์แล้ว" <?php if($filters['printed_status'] == 'สาขาพิมพ์แล้ว') echo 'selected'; ?>>สาขาพิมพ์แล้ว</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="control_sheet_status_filter" class="form-label">สถานะใบคุม:</label>
                                <select name="control_sheet_status" id="control_sheet_status_filter" class="form-select">
                                    <option value="all">ทั้งหมด</option>
                                    <option value="N/A" <?php if($filters['control_sheet_status'] == 'N/A') echo 'selected'; ?>>N/A</option>
                                    <option value="Pending trip" <?php if($filters['control_sheet_status'] == 'Pending trip') echo 'selected'; ?>>Pending trip</option>
                                    <option value="Start trip" <?php if($filters['control_sheet_status'] == 'Start trip') echo 'selected'; ?>>Start trip</option>
                                    <option value="End trip" <?php if($filters['control_sheet_status'] == 'End trip') echo 'selected'; ?>>End trip</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="call_request_status_filter" class="form-label">สถานะเรียกรถ:</label>
                                <select name="call_request_status" id="call_request_status_filter" class="form-select">
                                    <option value="all">ทั้งหมด</option>
                                    <option value="No" <?php if($filters['call_request_status'] == 'No') echo 'selected'; ?>>ยังไม่เรียก</option>
                                    <option value="Called" <?php if($filters['call_request_status'] == 'Called') echo 'selected'; ?>>เรียกแล้ว</option>
                                </select>
                            </div>
                            <div class="col-md-5 d-flex gap-2">
                                <input type="text" name="province" id="province_filter" class="form-control" placeholder="จังหวัด..." value="<?php echo htmlspecialchars($filters['province']); ?>">
                                <input type="text" name="district" id="district_filter" class="form-control" placeholder="อำเภอ..." value="<?php echo htmlspecialchars($filters['district']); ?>">
                                <input type="text" name="subdistrict" id="subdistrict_filter" class="form-control" placeholder="ตำบล..." value="<?php echo htmlspecialchars($filters['subdistrict']); ?>">
                            </div>
                            <div class="col-md-12 mt-3 d-flex align-items-end">
                                <div class="d-grid w-100">
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> กรองข้อมูล</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="card mb-3 print-hide" id="bulkActionsCard" style="display: none;">
                <div class="card-body bg-light">
                    <form id="bulkActionForm">
                        <input type="hidden" name="csrf_token" value="<?php echo generateCsrfToken(); ?>">
                        <div class="row align-items-end g-3">
                            <div class="col-12 col-sm-auto">
                                <strong id="selectedCount">เลือก 0 รายการ</strong>
                            </div>
                            <div class="col-12 col-sm-3">
                                <label for="bulkAction" class="form-label visually-hidden">การดำเนินการ</label>
                                <select id="bulkAction" name="action" class="form-select" required>
                                    <option value="">-- เลือกการดำเนินการ --</option>
                                    <option value="change_pickup_status">เปลี่ยนสถานะเข้ารับ</option>
                                    <option value="assign_driver">มอบหมายคนขับ</option>
                                    <option value="bulk_print" class="text-primary fw-bold">พิมพ์ใบเข้ารับ (รายการที่เลือก)</option>
                                    <option value="export_selected">ส่งออกรายการที่เลือก</option>
                                </select>
                            </div>
                            <div class="col-12 col-sm-4" id="bulkActionValueContainer" style="display: none;">
                            </div>
                            <div class="col-12 col-sm-auto">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-check"></i> ยืนยัน
                                </button>
                            </div>
                        </div>
                        <input type="hidden" name="job_ids" id="bulkJobIds">
                    </form>
                </div>
            </div>

            <ul class="nav nav-tabs mb-3 print-hide">
                <li class="nav-item">
                    <a class="nav-link <?php echo ($filters['view'] === 'active') ? 'active' : ''; ?>" href="<?php echo getViewUrl('active', $filters); ?>">รายการปกติ</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo ($filters['view'] === 'cancelled') ? 'active' : ''; ?>" href="<?php echo getViewUrl('cancelled', $filters); ?>">รายการยกเลิก</a>
                </li>
            </ul>

            <div class="card table-card">
                <div class="card-header d-flex justify-content-between align-items-center print-hide">
                    <h5 class="mb-0">ผลการค้นหา (<?php echo $totalJobs; ?> รายการ)</h5>
                    <div class="d-flex align-items-center gap-2">
                        <div class="btn-group" role="group">
                            <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown">
                                <i class="fas fa-columns"></i> คอลัมน์
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end column-toggle-dropdown">
                                <li><h6 class="dropdown-header">เลือกคอลัมน์ที่จะแสดง</h6></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="0" checked> เลือก</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="1" checked> วันที่เข้ารับ</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="2" checked> เลขที่ใบคุม</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="3" checked> ยอดค่าขนส่ง</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="4" checked> รหัสสาขา</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="5" checked> ชื่อจุดเข้ารับ</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="6" checked> ตำบล</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="7" checked> อำเภอ</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="8" checked> จังหวัด</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="9" checked> รหัสไปรษณีย์</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="10" checked> กลุ่มลูกค้า</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="11" checked> พนักงานขับรถ</label></li>
                                <li><label class="dropdown-item"><input type="checkbox" class="form-check-input me-2 column-toggle" data-column="16" checked> หมายเหตุ</label></li>
                            </ul>
                        </div>
                        
                        <div class="d-flex align-items-center">
                            <label for="limitSelect" class="form-label mb-0 me-2">แสดง:</label>
                            <select id="limitSelect" class="form-select form-select-sm" style="width: auto;">
                                <option value="20" <?php if ($filters['limit'] == 20) echo 'selected'; ?>>20</option>
                                <option value="30" <?php if ($filters['limit'] == 30) echo 'selected'; ?>>30</option>
                                <option value="50" <?php if ($filters['limit'] == 50) echo 'selected'; ?>>50</option>
                                <option value="all" <?php if ($filters['limit'] == 'all') echo 'selected'; ?>>ทั้งหมด</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="card-body p-0">
                    
                    <!-- ส่วนหัวกระดาษสำหรับเวลาสั่งพิมพ์รายงาน (Executive Summary) -->
                    <div class="print-header d-none d-print-block px-4 pt-4 pb-2">
                        <div class="text-center mb-3">
                            <h2 class="mb-1" style="font-size: 1.8rem;">รายงานสรุปการเข้ารับพัสดุประจำวัน (Executive Summary)</h2>
                            <?php 
                                $s_date = date('d/m/Y', strtotime($filters['start_date']));
                                $e_date = date('d/m/Y', strtotime($filters['end_date']));
                                $date_text = ($s_date === $e_date) ? $s_date : "$s_date ถึง $e_date";
                            ?>
                            <p class="mb-0" style="font-size: 1.1rem;">ช่วงวันที่: <strong><?php echo $date_text; ?></strong></p>
                            <p class="text-muted small mt-1">พิมพ์เมื่อ: <?php echo date('d/m/Y H:i'); ?> | พิมพ์โดย: <?php echo htmlspecialchars($currentUser['full_name'] ?? 'System'); ?></p>
                        </div>
                        
                        <div class="print-summary-box">
                            <div class="print-summary-item">
                                <strong>รายการทั้งหมด</strong>
                                <span><?php echo $summary['total']; ?></span>
                            </div>
                            <div class="print-summary-item">
                                <strong>สำเร็จแล้ว</strong>
                                <span><?php echo $summary['completed']; ?></span>
                            </div>
                            <div class="print-summary-item">
                                <strong>มีปัญหา/ยกเลิก</strong>
                                <span><?php echo $summary['issue']; ?></span>
                            </div>
                            <div class="print-summary-item">
                                <strong>รวมยอดค่าขนส่ง</strong>
                                <span><?php echo number_format($summary['shipping_total'] ?? 0, 2); ?> ฿</span>
                            </div>
                        </div>

                        <!-- เพิ่มส่วนสรุปกลุ่มลูกค้าลงในหน้าพิมพ์รายงาน -->
                        <?php if (!empty($customerGroupSummary)): ?>
                        <div class="mt-3" style="border: 1px solid #333; border-radius: 8px; padding: 10px; background-color: #f8f9fa !important; -webkit-print-color-adjust: exact;">
                            <strong style="font-size: 1rem; display: block; margin-bottom: 8px; border-bottom: 1px solid #ccc; padding-bottom: 5px;">สรุปงานตามกลุ่มลูกค้า</strong>
                            <div class="row g-2" style="font-size: 0.95rem;">
                                <?php foreach ($customerGroupSummary as $group): ?>
                                    <div class="col-4">
                                        <div class="d-flex justify-content-between pe-3">
                                            <span><?php echo htmlspecialchars($group['customer_group']); ?></span>
                                            <strong><?php echo $group['job_count']; ?> รายการ</strong>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- เพิ่มส่วนสรุปคนขับลงในหน้าพิมพ์รายงาน -->
                        <?php if (!empty($driverSummary)): ?>
                        <div class="mt-2 mb-3" style="border: 1px solid #333; border-radius: 8px; padding: 10px; background-color: #f8f9fa !important; -webkit-print-color-adjust: exact;">
                            <strong style="font-size: 1rem; display: block; margin-bottom: 8px; border-bottom: 1px solid #ccc; padding-bottom: 5px;">สรุปงานที่สำเร็จแล้ว (ตามพนักงานขับรถ)</strong>
                            <div class="row g-2" style="font-size: 0.95rem;">
                                <?php foreach ($driverSummary as $driver): ?>
                                    <div class="col-4">
                                        <div class="d-flex justify-content-between pe-3">
                                            <span><?php echo htmlspecialchars($driver['driver_name']); ?></span>
                                            <strong class="text-success" style="-webkit-print-color-adjust: exact;"><?php echo $driver['job_count']; ?> จุด</strong>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                    </div>
                    
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0" id="jobsTable">
                            <thead class="table-light">
                                <tr>
                                    <!-- ซ่อน Checkbox ตอนพิมพ์ -->
                                    <th style="width: 1%;" class="print-hide"><input type="checkbox" id="selectAllCheckbox" class="form-check-input"></th>
                                    <th class="sortable"><a href="<?php echo getSortUrl('job_date', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">วันที่เข้ารับ <?php echo getSortIcon('job_date', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="sortable"><a href="<?php echo getSortUrl('control_number', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">เลขที่ใบคุม <?php echo getSortIcon('control_number', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="text-end">ยอดค่าขนส่ง</th>
                                    <th class="sortable"><a href="<?php echo getSortUrl('branch_code', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">รหัสสาขา <?php echo getSortIcon('branch_code', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="sortable"><a href="<?php echo getSortUrl('location_name', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">ชื่อจุดเข้ารับพัสดุ <?php echo getSortIcon('location_name', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    
                                    <!-- ซ่อนข้อมูลที่อยู่ย่อยตอนพิมพ์เพื่อประหยัดพื้นที่ -->
                                    <th class="sortable print-hide"><a href="<?php echo getSortUrl('subdistrict', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">ตำบล <?php echo getSortIcon('subdistrict', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="sortable print-hide"><a href="<?php echo getSortUrl('district', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">อำเภอ <?php echo getSortIcon('district', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="sortable print-hide"><a href="<?php echo getSortUrl('province', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">จังหวัด <?php echo getSortIcon('province', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="sortable print-hide"><a href="<?php echo getSortUrl('postal_code', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">รหัสไปรษณีย์ <?php echo getSortIcon('postal_code', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    
                                    <!-- ซ่อนสถานะย่อยและกลุ่มลูกค้าตอนพิมพ์ -->
                                    <th class="sortable print-hide"><a href="<?php echo getSortUrl('customer_group', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">กลุ่มลูกค้า <?php echo getSortIcon('customer_group', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="sortable"><a href="<?php echo getSortUrl('driver_name', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">พนักงานขับรถ <?php echo getSortIcon('driver_name', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th>สถานะเข้ารับ</th>
                                    <th class="print-hide">สถานะพิมพ์</th>
                                    <th class="print-hide">สถานะใบคุม</th>
                                    <th class="print-hide">สถานะเรียกรถ</th>
                                    <th>หมายเหตุ</th>
                                    <th class="print-hide">ดำเนินการ</th> <!-- ซ่อนปุ่มกดตอนพิมพ์ -->
                                </tr>
                            </thead>
                            <tbody id="pickup-jobs-tbody">
                                <?php renderJobRowsHtml($jobs); ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="mt-4 print-hide">
                    <ul class="pagination justify-content-center">
                        <?php
                            $queryParams = $filters;
                            $queryParams['page'] = $page - 1;
                            $queryStringPrev = http_build_query($queryParams);
                            $queryParams['page'] = $page + 1;
                            $queryStringNext = http_build_query($queryParams);
                        ?>
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?<?php echo $queryStringPrev; ?>">ก่อนหน้า</a>
                        </li>
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <?php $queryParams['page'] = $i; ?>
                            <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                                <a class="page-link" href="?<?php echo http_build_query($queryParams); ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?<?php echo $queryStringNext; ?>">ถัดไป</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>

        </main>
    </div>

    <!-- ฟอร์มเพิ่ม/แก้ไขงาน -->
    <div class="modal fade" id="jobModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <form id="jobForm" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCsrfToken(); ?>">
                    <div class="modal-header">
                        <h5 class="modal-title" id="jobModalLabel"></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="id" id="job_id">
                        <ul class="nav nav-tabs" id="jobTab" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="main-info-tab" data-bs-toggle="tab" data-bs-target="#main-info-pane" type="button">ข้อมูลหลัก</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="status-tab" data-bs-toggle="tab" data-bs-target="#status-pane" type="button">สถานะ</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="details-tab" data-bs-toggle="tab" data-bs-target="#details-pane" type="button">รายละเอียดจุดเข้ารับ</button>
                            </li>
                            <li class="nav-item" role="presentation" id="newCustomerTabBtnContainer">
                                <button class="nav-link text-success" id="new-customer-tab" data-bs-toggle="tab" data-bs-target="#new-customer-pane" type="button">
                                    <i class="fas fa-user-plus me-1"></i>เพิ่มลูกค้าใหม่
                                </button>
                            </li>
                        </ul>
                        <div class="tab-content pt-3" id="jobTabContent">
                            <div class="tab-pane fade show active" id="main-info-pane" role="tabpanel">
                                <div class="row">
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">วันที่เข้ารับ*</label>
                                        <input type="date" name="job_date" id="job_date" class="form-control" required>
                                    </div>
                                    <div class="col-md-9 mb-3">
                                        <label class="form-label">ค้นหาสาขา/ลูกค้า*</label>
                                        <input type="text" id="customer_search" class="form-control" placeholder="พิมพ์ชื่อสาขาหรือรหัส..." required>
                                        <input type="hidden" name="customer_id" id="customer_id">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-5 mb-3">
                                        <label for="pickup_location_id" class="form-label">เลือกจุดเข้ารับ*</label>
                                        <select name="pickup_location_id" id="pickup_location_id" class="form-select" required disabled>
                                            <option value="">-- กรุณาเลือกสาขาก่อน --</option>
                                        </select>
                                    </div>
                                    <div class="col-md-7 mb-3">
                                        <label class="form-label">ชื่อจุดเข้ารับพัสดุ</label>
                                        <input type="text" name="location_name_display" id="location_name_display" class="form-control" readonly>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-12 mb-3">
                                        <label class="form-label">ค้นหาพนักงานขับรถ</label>
                                        <input type="text" id="driver_search" class="form-control" placeholder="พิมพ์ชื่อ...">
                                        <input type="hidden" name="delivery_staff_id" id="delivery_staff_id">
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">ชื่อสาขา (ที่เลือก)</label>
                                        <input type="text" name="branch_name" id="branch_name" class="form-control" readonly>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">ชื่อพนักงานขับรถ (ที่เลือก)</label>
                                        <input type="text" name="driver_name" id="driver_name" class="form-control" readonly>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">ยอดค่าขนส่ง</label>
                                        <input type="number" name="total_shipping_cost" id="total_shipping_cost" class="form-control" step="0.01" min="0" placeholder="0.00">
                                    </div>
                                    <div class="col-md-6 mb-3"></div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">หมายเหตุ</label>
                                    <textarea name="notes" id="notes" class="form-control" rows="3"></textarea>
                                </div>
                            </div>
                            <div class="tab-pane fade" id="status-pane" role="tabpanel">
                                <div class="row">
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">สถานะเข้ารับ</label>
                                        <select name="pickup_status" id="pickup_status" class="form-select">
                                            <option value="รอเช็ครถเข้ารับ">รอเช็ครถเข้ารับ</option>
                                            <option value="รถเข้ารับแล้ว">รถเข้ารับแล้ว</option>
                                            <option value="ลูกค้าเลื่อนรับ">ลูกค้าเลื่อนรับ</option>
                                            <option value="ตัดรอบ">ตัดรอบ</option>
                                            <option value="รถไม่เข้ารับ">รถไม่เข้ารับ</option>
                                            <option value="ยกเลิก">ยกเลิก</option>
                                            <option value="มาส่งเอง">มาส่งเอง</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">สถานะเช็คยอด</label>
                                        <select name="payment_status" id="payment_status" class="form-select">
                                            <option value="Unchecked">ยังไม่ตรวจสอบ</option>
                                            <option value="Checked">ตรวจสอบแล้ว</option>
                                            <option value="Issue">มีปัญหา</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">สถานะพิมพ์</label>
                                        <select name="printed_status" id="printed_status" class="form-select">
                                            <option value="รอสร้างใบคุม">รอสร้างใบคุม</option>
                                            <option value="สร้างใบคุมแล้ว">สร้างใบคุมแล้ว</option>
                                            <option value="มีรายการเพิ่ม">มีรายการเพิ่ม</option>
                                            <option value="พิมพ์แล้ว">พิมพ์แล้ว</option>
                                            <option value="สาขาพิมพ์แล้ว">สาขาพิมพ์แล้ว</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">สถานะใบคุม</label>
                                        <select name="control_sheet_status" id="control_sheet_status" class="form-select">
                                            <option value="N/A">N/A</option>
                                            <option value="Pending trip">Pending trip</option>
                                            <option value="Start trip">Start trip</option>
                                            <option value="End trip">End trip</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">เลขที่ใบคุม</label>
                                        <input type="text" name="control_number" id="control_number" class="form-control">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">จำนวนออเดอร์เพิ่ม</label>
                                        <input type="number" name="added_orders_count" id="added_orders_count" class="form-control" value="0" min="0">
                                    </div>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">จุดที่</label>
                                        <input type="number" name="sequence_point" id="sequence_point" class="form-control" min="1">
                                    </div>
                                </div>
                                <hr>
                                <div class="row">
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label">สถานะเรียกรถ</label>
                                        <select name="call_request_status" id="call_request_status" class="form-select">
                                            <option value="No">ยังไม่เรียก</option>
                                            <option value="Called">เรียกแล้ว</option>
                                        </select>
                                    </div>
                                    <div class="col-md-8 mb-3">
                                        <label class="form-label">พนักงานเรียกรถ</label>
                                        <input type="text" name="calling_staff_name" id="calling_staff_name" class="form-control" value="">
                                    </div>
                                </div>
                            </div>
                            <div class="tab-pane fade" id="details-pane" role="tabpanel">
                                <p class="text-muted">ข้อมูลส่วนนี้จะถูกเติมอัตโนมัติตาม "จุดเข้ารับ" ที่คุณเลือก</p>
                                <div class="row">
                                    <div class="col-md-7 mb-3">
                                        <label class="form-label">ชื่อผู้ติดต่อ ณ จุดเข้ารับ</label>
                                        <input type="text" name="contact_name" id="contact_name" class="form-control">
                                    </div>
                                    <div class="col-md-5 mb-3">
                                        <label class="form-label">เบอร์โทรติดต่อ</label>
                                        <input type="text" name="phone" id="phone" class="form-control">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">ที่อยู่</label>
                                    <textarea name="address" id="address" class="form-control" rows="2" readonly></textarea>
                                </div>
                                <div class="row">
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">ตำบล</label>
                                        <input type="text" name="subdistrict" id="subdistrict" class="form-control" readonly>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">อำเภอ</label>
                                        <input type="text" name="district" id="district" class="form-control" readonly>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">จังหวัด</label>
                                        <input type="text" name="province" id="province" class="form-control" readonly>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <label class="form-label">รหัสไปรษณีย์</label>
                                        <input type="text" name="postal_code" id="postal_code" class="form-control" readonly>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">ลิงก์ Location</label>
                                        <input type="url" name="location_link" id="location_link" class="form-control" readonly>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label class="form-label">พิกัด</label>
                                        <input type="text" name="coordinates" id="coordinates" class="form-control" readonly>
                                    </div>
                                </div>
                                <input type="hidden" name="branch_code" id="branch_code">
                                <input type="hidden" name="customer_group" id="customer_group">
                                <input type="hidden" name="driver_nickname" id="driver_nickname">
                            </div>
                            <div class="tab-pane fade" id="new-customer-pane" role="tabpanel">
                                <div id="newCustomerFormContainer">
                                    <h6><i class="fas fa-user-circle"></i> ข้อมูลหลักลูกค้าใหม่</h6>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">ชื่อสาขา/ลูกค้า*</label>
                                            <input type="text" id="new_branch_name" class="form-control" required>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">รหัสสาขา</label>
                                            <input type="text" id="new_branch_code" class="form-control">
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">ผู้ติดต่อหลัก</label>
                                            <input type="text" id="new_contact_name" class="form-control">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">เบอร์โทรหลัก</label>
                                            <input type="tel" id="new_phone" class="form-control">
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">อีเมล</label>
                                            <input type="email" id="new_email" class="form-control" placeholder="example@email.com">
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">เลขประจำตัวผู้เสียภาษี</label>
                                            <input type="text" id="new_tax_id" class="form-control">
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">กลุ่มลูกค้า</label>
                                            <select id="new_customer_group" class="form-select">
                                                <option value="">-- กรุณาเลือก --</option>
                                                <?php
                                                $groups = ['CALLIN','Drop Point','GOSHIP','ONLINE','RC งานเข้ารับ','Sale Driver','TELESALE','WAREHOUSE (WH)','สาขาใต้ทางด่วน'];
                                                foreach($groups as $g){
                                                    echo "<option value='{$g}'>".htmlspecialchars($g)."</option>";
                                                }
                                                ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6 mb-3">
                                            <label class="form-label">ผู้ดูแล</label>
                                            <input type="text" id="new_caretaker" class="form-control" value="<?php echo htmlspecialchars($currentUser['full_name']); ?>">
                                        </div>
                                    </div>
                                    <hr>
                                    <h6><i class="fas fa-map-marker-alt"></i> ที่อยู่แรก (จะถูกตั้งเป็นที่อยู่หลัก)</h6>
                                    <div>
                                        <div class="row">
                                            <div class="col-md-12 mb-2">
                                                <label class="form-label">ชื่อเรียกจุด (ถ้ามี)</label>
                                                <input type="text" class="form-control form-control-sm" id="new_location_name" placeholder="เช่น โกดังใหญ่, ออฟฟิศชั้น 2">
                                            </div>
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label">ที่อยู่*</label>
                                            <textarea class="form-control form-control-sm" id="new_address" rows="2" required></textarea>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-3 mb-2">
                                                <label class="form-label">จังหวัด</label>
                                                <select class="form-control form-control-sm" id="new_province">
                                                    <option value="">-- เลือกจังหวัด --</option>
                                                </select>
                                            </div>
                                            <div class="col-md-3 mb-2">
                                                <label class="form-label">อำเภอ</label>
                                                <select class="form-control form-control-sm" id="new_district">
                                                    <option value="">-- เลือกอำเภอ --</option>
                                                </select>
                                            </div>
                                            <div class="col-md-3 mb-2">
                                                <label class="form-label">ตำบล</label>
                                                <select class="form-control form-control-sm" id="new_subdistrict">
                                                    <option value="">-- เลือกตำบล --</option>
                                                </select>
                                            </div>
                                            <div class="col-md-3 mb-2">
                                                <label class="form-label">รหัสไปรษณีย์</label>
                                                <input type="text" class="form-control form-control-sm" id="new_postal_code" readonly>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-7 mb-2">
                                                <label class="form-label">ผู้ติดต่อ ณ จุดนี้</label>
                                                <input type="text" class="form-control form-control-sm" id="new_location_contact_name">
                                            </div>
                                            <div class="col-md-5 mb-2">
                                                <label class="form-label">เบอร์โทร</label>
                                                <input type="tel" class="form-control form-control-sm" id="new_location_phone">
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6 mb-2">
                                                <label class="form-label">พิกัด (Lat,Lng)</label>
                                                <input type="text" class="form-control form-control-sm" id="new_coordinates">
                                            </div>
                                            <div class="col-md-6 mb-2">
                                                <label class="form-label">ลิงก์ Location</label>
                                                <input type="url" class="form-control form-control-sm" id="new_location_link">
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mt-3 text-end">
                                        <button type="button" class="btn btn-success" id="saveNewCustomerBtn">
                                            <span class="spinner-border spinner-border-sm" style="display: none;"></span>
                                            <i class="fas fa-save"></i> บันทึกลูกค้าใหม่
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" name="submit_job_form" id="submitJobBtn" class="btn btn-primary">
                            <span class="spinner-border spinner-border-sm" style="display: none;"></span> บันทึกรายการ
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- View Modal -->
    <div class="modal fade" id="viewJobModal" tabindex="-1" aria-labelledby="viewJobModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="viewJobModalLabel"><i class="fas fa-file-invoice"></i> รายละเอียดการเข้ารับ</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="viewJobModalBody">
                    <div class="text-center p-5">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" id="openPrePrintModalBtn" class="btn btn-primary">
                        <i class="fas fa-print"></i> พิมพ์ใบเข้ารับ
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Print Settings Modal -->
    <div class="modal fade" id="prePrintModal" tabindex="-1" aria-labelledby="prePrintModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="prePrintForm" action="<?php echo BASE_URL; ?>pages/print_pickup_form.php" method="GET" target="_blank">
                    <input type="hidden" name="csrf_token" value="<?php echo generateCsrfToken(); ?>">
                    <div class="modal-header">
                        <h5 class="modal-title" id="prePrintModalLabel">กรอกข้อมูลเพิ่มเติมก่อนพิมพ์</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <!-- เปลี่ยนจาก name="id" เป็น id[] เพื่อรองรับการส่งไปพิมพ์แบบ Bulk ทีละหลายๆ ค่า -->
                        <input type="hidden" name="id" id="prePrintJobId">
                        <div class="mb-3">
                            <label for="productType" class="form-label">ประเภทสินค้า*</label>
                            <input type="text" class="form-control" id="productType" name="product_type" required>
                        </div>
                        <div class="mb-3">
                            <label for="quantity" class="form-label">จำนวน (กล่อง/ชิ้น)*</label>
                            <input type="number" class="form-control" id="quantity" name="quantity" required value="1" min="1">
                        </div>
                        <div class="mb-3">
                            <label for="shippingCost" class="form-label">ราคาค่าขนส่ง*</label>
                            <input type="number" class="form-control" id="shippingCost" name="shipping_cost" required step="any" min="0">
                        </div>
                        <div class="mb-3">
                            <label for="contactPhone" class="form-label">เบอร์โทรติดต่อ (พขร.)*</label>
                            <input type="text" class="form-control" id="contactPhone" name="driver_contact_phone" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-print"></i> ดำเนินการพิมพ์
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.devbridge-autocomplete/1.4.11/jquery.autocomplete.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    
    <!-- NEW FEATURE: Flatpickr JS -->
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://npmcdn.com/flatpickr/dist/l10n/th.js"></script>

<?php include __DIR__ . '/partials/_pickup_jobs_scripts.php'; ?>
</body>
</html>
