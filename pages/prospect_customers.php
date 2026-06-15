<?php
// pages/prospect_customers.php
require_once __DIR__ . '/../includes/functions.php';

// *** START: ADDED CODE FOR TOAST NOTIFICATION ***
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$toast_notification = null;
if (isset($_SESSION['toast_message'])) {
    $toast_notification = [
        'message' => $_SESSION['toast_message'],
        'type' => $_SESSION['toast_type'] ?? 'info'
    ];
    unset($_SESSION['toast_message']);
    unset($_SESSION['toast_type']);
}
// *** END: ADDED CODE FOR TOAST NOTIFICATION ***

requireLogin();
$page_title = "ระบบจัดการลูกค้า (CRM)";
$currentUser = getCurrentUser();
$currentUserName = trim(($currentUser['firstname'] ?? '') . ' ' . ($currentUser['lastname'] ?? ''));
?>
<html lang="th">
<head>
    <meta charset="utf-8">
    <script>
        const BASE_URL = '<?php echo BASE_URL; ?>';
    </script>
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        body { background-color: #f8f9fa; }
        .stat-card {
            border-left-width: 4px;
            border-left-style: solid;
            transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
            padding: 0.45rem 0.5rem 0.3rem 0.5rem;
            min-height: 60px; /* Adjusted min-height */
        }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        .stat-card .card-title {
            font-size: 0.9rem; /* Adjusted font size for title */
            font-weight: bold;
            color: #6c757d;
            margin-bottom: 0.1rem; /* Adjusted margin */
            white-space: nowrap; /* Prevent title wrapping */
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .stat-card .card-text {
            font-size: 1.5rem; /* Adjusted font size for value */
            font-weight: bold;
        }
        .stat-card i.fa-3x {
            font-size: 1.3em;
        }
        .table thead th { vertical-align: middle; background: #e9ecef; font-weight: bold; text-align: center; border-bottom: 2px solid #dee2e6; position: sticky; top: 0; z-index: 10; }
        .table tbody td { vertical-align: middle; padding: 0.65em 0.5em; max-width: 200px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .table tbody td[data-label="การจัดการ"] { white-space: nowrap; overflow: visible; }
        .toast-container { z-index: 2100; }
        .table tbody tr:hover { background-color: #f6faff; }
        .empty-state, .loading-state { text-align: center; padding: 3rem; color: #6c757d; }
        .pagination-controls { display: flex; justify-content: space-between; align-items: center; padding: 1rem; flex-wrap: wrap; gap: 1rem; }

        /* ===== START: Clickable Row Style ===== */
        .table tbody tr.clickable-row:hover {
            background-color: #e9ecef; /* Slightly darker background on hover */
            cursor: pointer; /* Cursor changes to a pointer */
        }
        /* ===== END: Clickable Row Style ===== */

        /* ===== START: Evaluation Modal Custom Styles ===== */
        .evaluation-body-content .rating-group .btn {
            border-color: #dc3545;
            color: #dc3545;
            min-width: 45px;
        }

        .evaluation-body-content .rating-group .btn-check:checked + .btn {
            background-color: #dc3545;
            border-color: #dc3545;
            color: #fff;
            box-shadow: none;
        }

        .evaluation-body-content .btn:hover {
            background-color: #f8d7da;
        }
        /* ===== END: Evaluation Modal Custom Styles ===== */

        /* ===== START: Evaluation Summary Card Styles ===== */
        .evaluation-summary-card {
            border: 1px solid #e9ecef;
            border-left: 4px solid #0dcaf0;
            background-color: #f8f9fa;
        }
        /* ===== END: Evaluation Summary Card Styles ===== */

        .modal {
            overflow-x: hidden;
            overflow-y: auto;
        }

        .sortable-header th[data-sort-by] {
            cursor: pointer;
            position: relative;
            padding-right: 20px;
        }
        .sortable-header th[data-sort-by] i {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            color: #aaa;
            font-size: 0.9em;
        }
        .sortable-header th.sort-asc i,
        .sortable-header th.sort-desc i {
            color: #0d6efd; /* Blue color when active */
        }
         /* Adjust stat cards for smaller screens */
        @media (max-width: 1200px) {
            .stat-card .card-title { font-size: 0.8rem; }
            .stat-card .card-text { font-size: 1.3rem; }
             .stat-card i.fa-3x { font-size: 1.1em; }
        }
         @media (max-width: 992px) {
             .stat-card { min-height: 55px; }
             .stat-card .card-title { font-size: 0.75rem; }
             .stat-card .card-text { font-size: 1.2rem; }
         }
         @media (max-width: 768px) {
             .stat-card { padding: 0.3rem 0.4rem; }
             .stat-card i.fa-3x { display: none; } /* Hide icon on smaller screens if needed */
         }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/_navbar.php'; ?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2"><i class="fas fa-users"></i> <?php echo htmlspecialchars($page_title); ?></h1>
        <div class="btn-toolbar mb-2 mb-md-0">
            <div class="btn-group me-2">
                <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#addChecklistModal" title="เพิ่มหัวข้อเช็คลิสต์"><i class="fas fa-plus"></i> เพิ่มเช็คลิสต์</button>
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#manageChecklistModal" title="จัดการหัวข้อเช็คลิสต์"><i class="fas fa-list-check"></i> จัดการ</button>
            </div>
            <div class="btn-group me-2">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#importModal"><i class="fas fa-file-import"></i> นำเข้า</button>
                <a href="../ตัวอย่างไฟล์นำเข้า.xlsx" class="btn btn-link" download style="vertical-align: middle; padding-left: 0.5em;">ดาวน์โหลดไฟล์ตัวอย่าง</a>
                <button type="button" id="exportBtn" class="btn btn-info"><i class="fas fa-file-export"></i> ส่งออก</button>
            </div>
            <button type="button" id="addCustomerBtn" class="btn btn-success" data-current-user-name="<?php echo htmlspecialchars($currentUserName, ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-user-plus"></i> เพิ่มลูกค้าใหม่</button>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form id="filterForm">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-2 col-md-4"><label class="form-label">ค้นหาทั่วไป</label><div class="input-group"><span class="input-group-text"><i class="fas fa-search"></i></span><input type="text" id="searchInput" class="form-control" placeholder="ชื่อ, ที่อยู่..."></div></div>
                    <div class="col-lg-2 col-md-4"><label class="form-label">ทีม</label><select class="form-select" id="teamFilter"><option value="">ทุกทีม</option></select></div>
                    <div class="col-lg-2 col-md-4"><label class="form-label">ผู้รับผิดชอบ</label><select class="form-select" id="contactFilter"><option value="">ทุกคน</option></select></div>
                    <div class="col-lg-2 col-md-4"><label class="form-label">สถานะ</label><select class="form-select" id="statusFilter"><option value="">ทุกสถานะ</option><option value="เปิดใช้งาน">เปิดใช้งาน</option><option value="ส่งจริง">ส่งจริง</option><option value="ไม่สนใจ">ไม่สนใจ</option><option value="รอดำเนินการ">รอดำเนินการ</option><option value="-">ยังไม่มีสถานะ</option></select></div>
                    <div class="col-lg-2 col-md-4"><label class="form-label">ประเภทลูกค้า</label><select class="form-select" id="customerTypeFilter" name="customer_type"><option value="">ทั้งหมด</option><option value="New">ลูกค้าใหม่</option><option value="Old">ลูกค้าเก่า</option></select></div>
                    <!-- START: Updated Button Section -->
                    <div class="col-lg-2 col-md-4 d-flex align-items-end">
                        <div class="btn-group w-100" role="group">
                            <button type="submit" id="searchBtn" class="btn btn-primary"><i class="fas fa-search"></i> ค้นหา</button>
                            <button type="button" id="resetFiltersBtn" class="btn btn-outline-secondary" title="ล้างตัวกรอง"><i class="fas fa-times"></i> ล้างตัวกรอง</button>
                        </div>
                    </div>
                    <!-- END: Updated Button Section -->
                    <div class="col-lg-6 col-md-12">
                        <div class="row">
                            <div class="col-lg-6 col-md-6"><label class="form-label">ช่วงวันที่สร้าง</label><div class="input-group"><input type="date" id="dateFromFilter" class="form-control"><span class="input-group-text">ถึง</span><input type="date" id="dateToFilter" class="form-control"></div></div>
                            <div class="col-lg-6 col-md-6"><label class="form-label">ช่วงวันที่กิจกรรมล่าสุด</label><div class="input-group"><input type="date" id="activityDateFromFilter" class="form-control"><span class="input-group-text">ถึง</span><input type="date" id="activityDateToFilter" class="form-control"></div></div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" id="prospectTabs" role="tablist">
        <li class="nav-item" role="presentation"><button class="nav-link active" id="all-tab" data-bs-toggle="tab" data-bs-target="#allTabPane" type="button" role="tab" aria-controls="allTabPane" aria-selected="true">ลูกค้าทั้งหมด</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" id="no-activity-tab" data-bs-toggle="tab" data-bs-target="#noActivityTabPane" type="button" role="tab" aria-controls="noActivityTabPane" aria-selected="false">ยังไม่มีกิจกรรม</button></li>
        <li class="nav-item position-relative" role="presentation">
            <button class="nav-link position-relative pe-4" id="followup-tab" data-bs-toggle="tab" data-bs-target="#followupTabPane" type="button" role="tab" aria-controls="followupTabPane" aria-selected="false">
                มีนัดติดต่อลูกค้าอีกครั้ง
                <span id="followupBell" class="position-absolute top-0 end-0 translate-middle badge rounded-pill bg-danger" style="font-size:0.8em;min-width:1.8em;right:-0.7em;z-index:2;">0</span>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="prospectTabsContent">
        <div class="tab-pane fade show active" id="allTabPane" role="tabpanel" aria-labelledby="all-tab">
            <!-- Dashboard Cards -->
            <div class="row mb-4" id="crm-stats-dashboard">
                 <div class="col-xl col-md-4 mb-3"><div class="card stat-card h-100" style="border-left-color: #0d6efd;"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><div><h5 class="card-title text-uppercase">ลูกค้าทั้งหมด</h5><span class="card-text" id="statTotalCustomers">0</span></div><i class="fas fa-users fa-3x text-muted"></i></div></div></div></div>
                 <div class="col-xl col-md-4 mb-3"><div class="card stat-card h-100" style="border-left-color: #198754;"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><div><h5 class="card-title text-uppercase">Active</h5><span class="card-text text-success" id="statActiveCustomers">0</span></div><i class="fas fa-user-check fa-3x text-muted"></i></div></div></div></div>
                 <div class="col-xl col-md-4 mb-3"><div class="card stat-card h-100" style="border-left-color: #ffc107;"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><div><h5 class="card-title text-uppercase">Prospecting</h5><span class="card-text text-warning" id="statProspectingCustomers">0</span></div><i class="fas fa-user-clock fa-3x text-muted"></i></div></div></div></div>
                 <div class="col-xl col-md-6 mb-3"><div class="card stat-card h-100" style="border-left-color: #dc3545;"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><div><h5 class="card-title text-uppercase">Inactive/Lost</h5><span class="card-text text-danger" id="statInactiveCustomers">0</span></div><i class="fas fa-user-times fa-3x text-muted"></i></div></div></div></div>
                 <div class="col-xl col-md-6 mb-3"><div class="card stat-card h-100" style="border-left-color: #6f42c1;"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><div><h5 class="card-title text-uppercase">เวลาติดต่อลูกค้า</h5><span class="card-text" id="statTotalContactDuration">00:00</span></div><i class="fas fa-stopwatch fa-3x text-muted"></i></div></div></div></div>
            </div>
            <!-- Customer Table -->
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle mb-0" id="customersTable">
                            <thead class="table-light sortable-header">
                                <tr>
                                    <th data-sort-by="company_name">ชื่อบริษัท/สาขา <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="product_type">ประเภทสินค้า <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="team_name">ทีม <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="contact_person">ผู้รับผิดชอบ <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="customer_type">ประเภท <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="province">จังหวัด <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="created_at">วันที่เพิ่ม <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="latest_activity_date">กิจกรรมล่าสุด <i class="fas fa-sort"></i></th>
                                    <!-- START: REMOVED Total Duration Header -->
                                    <!-- END: REMOVED Total Duration Header -->
                                    <th data-sort-by="latest_status">สถานะล่าสุด <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="latest_note">หมายเหตุล่าสุด <i class="fas fa-sort"></i></th>
                                    <th class="text-center">การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- START: MODIFIED - Updated colspan to 11 -->
                                <tr id="loadingStateRow"><td colspan="11"><div class="loading-state"><div class="spinner-border text-primary"></div><p class="mt-2">กำลังโหลดข้อมูล...</p></div></td></tr>
                                <tr id="emptyStateRow" style="display: none;"><td colspan="11"><div class="empty-state"><i class="fas fa-folder-open fa-3x mb-3"></i><h4>ไม่พบข้อมูลลูกค้า</h4><p>ลองเปลี่ยนตัวกรอง หรือ <a href="#" id="addCustomerFromEmptyState">เพิ่มลูกค้าใหม่</a></p></div></td></tr>
                                <!-- END: MODIFIED -->
                            </tbody>
                        </table>
                    </div>
                    <div class="pagination-controls"><div class="d-flex align-items-center"><label for="perPageFilter" class="form-label me-2 mb-0">แสดง</label><select id="perPageFilter" class="form-select form-select-sm" style="width: auto;"><option value="20">20</option><option value="50">50</option><option value="100">100</option></select><span class="ms-2 text-muted" id="paginationSummary"></span></div><nav id="paginationNav"><ul class="pagination mb-0"></ul></nav></div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="noActivityTabPane" role="tabpanel" aria-labelledby="no-activity-tab">
             <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle mb-0" id="noActivityCustomersTable">
                            <thead class="table-light sortable-header"><tr><th data-sort-by="company_name">ชื่อบริษัท/สาขา <i class="fas fa-sort"></i></th><th data-sort-by="product_type">ประเภทสินค้า <i class="fas fa-sort"></i></th><th data-sort-by="team_name">ทีม <i class="fas fa-sort"></i></th><th data-sort-by="contact_person">ผู้รับผิดชอบ <i class="fas fa-sort"></i></th><th data-sort-by="customer_type">ประเภท <i class="fas fa-sort"></i></th><th data-sort-by="province">จังหวัด <i class="fas fa-sort"></i></th><th data-sort-by="created_at">วันที่เพิ่ม <i class="fas fa-sort"></i></th><th class="text-center">การจัดการ</th></tr></thead>
                            <tbody><tr id="loadingStateRowNoActivity"><td colspan="8"><div class="loading-state"><div class="spinner-border text-primary"></div><p class="mt-2">กำลังโหลดข้อมูล...</p></div></td></tr><tr id="emptyStateRowNoActivity" style="display: none;"><td colspan="8"><div class="empty-state"><i class="fas fa-check-circle fa-3x mb-3 text-success"></i><h4>ยอดเยี่ยม!</h4><p>ลูกค้าทุกรายได้รับการติดต่อแล้ว</p></div></td></tr></tbody>
                        </table>
                    </div>
                    <div class="pagination-controls"><div class="d-flex align-items-center"><label for="perPageFilterNoActivity" class="form-label me-2 mb-0">แสดง</label><select id="perPageFilterNoActivity" class="form-select form-select-sm" style="width: auto;"><option value="20">20</option><option value="50">50</option><option value="100">100</option></select><span class="ms-2 text-muted" id="paginationSummaryNoActivity"></span></div><nav id="paginationNavNoActivity"><ul class="pagination mb-0"></ul></nav></div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="followupTabPane" role="tabpanel" aria-labelledby="followup-tab">
            <div class="row mb-4" id="followup-stats-dashboard">
                <div class="col-xl-3 col-md-6 mb-3"><div class="card stat-card h-100" style="border-left-color: #0dcaf0;"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><div><h5 class="card-title text-uppercase">นัดหมายทั้งหมด</h5><span class="card-text" id="statFollowupTotal">0</span></div><i class="fas fa-calendar-alt fa-3x text-muted"></i></div></div></div></div>
                <div class="col-xl-3 col-md-6 mb-3"><div class="card stat-card h-100" style="border-left-color: #ffc107;"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><div><h5 class="card-title text-uppercase">นัดหมายวันนี้</h5><span class="card-text text-warning" id="statFollowupToday">0</span></div><i class="fas fa-calendar-day fa-3x text-muted"></i></div></div></div></div>
                <div class="col-xl-3 col-md-6 mb-3"><div class="card stat-card h-100" style="border-left-color: #198754;"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><div><h5 class="card-title text-uppercase">นัดหมาย 7 วันข้างหน้า</h5><span class="card-text text-success" id="statFollowupUpcoming">0</span></div><i class="fas fa-calendar-week fa-3x text-muted"></i></div></div></div></div>
                <div class="col-xl-3 col-md-6 mb-3"><div class="card stat-card h-100" style="border-left-color: #dc3545;"><div class="card-body"><div class="d-flex justify-content-between align-items-center"><div><h5 class="card-title text-uppercase">เกินกำหนดนัดหมาย</h5><span class="card-text text-danger" id="statFollowupOverdue">0</span></div><i class="fas fa-calendar-times fa-3x text-muted"></i></div></div></div></div>
            </div>
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle mb-0" id="followupCustomersTable">
                             <thead class="table-light sortable-header">
                                <tr>
                                    <th data-sort-by="company_name">ชื่อบริษัท/สาขา <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="product_type">ประเภทสินค้า <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="team_name">ทีม <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="contact_person">ผู้รับผิดชอบ <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="customer_type">ประเภท <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="province">จังหวัด <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="next_followup_date">นัดครั้งถัดไป <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="latest_activity_date">กิจกรรมล่าสุด <i class="fas fa-sort"></i></th>
                                    <!-- START: REMOVED Total Duration Header -->
                                    <!-- END: REMOVED Total Duration Header -->
                                    <th data-sort-by="latest_status">สถานะล่าสุด <i class="fas fa-sort"></i></th>
                                    <th data-sort-by="latest_note">หมายเหตุล่าสุด <i class="fas fa-sort"></i></th>
                                    <th class="text-center">การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody id="followupTableBody">
                                <!-- START: MODIFIED - Updated colspan to 11 -->
                                <tr id="loadingStateRowFollowup"><td colspan="11"><div class="loading-state"><div class="spinner-border text-primary"></div><p class="mt-2">กำลังโหลดข้อมูล...</p></div></td></tr>
                                <tr id="emptyStateRowFollowup" style="display: none;"><td colspan="11"><div class="empty-state"><i class="fas fa-calendar-check fa-3x mb-3"></i><h4>ไม่พบลูกค้านัดหมาย</h4><p>ลองเปลี่ยนตัวกรองหรือเพิ่มนัดหมายใหม่</p></div></td></tr>
                                <!-- END: MODIFIED -->
                            </tbody>
                        </table>
                    </div>
                    <div class="pagination-controls"><div class="d-flex align-items-center"><label for="perPageFilterFollowup" class="form-label me-2 mb-0">แสดง</label><select id="perPageFilterFollowup" class="form-select form-select-sm" style="width: auto;"><option value="20">20</option><option value="50">50</option><option value="100">100</option></select><span class="ms-2 text-muted" id="paginationSummaryFollowup"></span></div><nav id="paginationNavFollowup"><ul class="pagination mb-0"></ul></nav></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- All modals remain unchanged except followupModal -->
<!-- MODALS -->
<div class="modal fade" id="customerModal" tabindex="-1" aria-labelledby="customerModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form id="customerForm" class="needs-validation" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="customerModalTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="max-height: calc(90vh - 200px); overflow-y: auto; overflow-x: hidden;">
                    <input type="hidden" name="customer_id" id="customerId">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="company_name_input" class="form-label">ชื่อบริษัท/สาขา <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="company_name_input" name="company_name" required>
                            <div class="invalid-feedback">กรุณากรอกชื่อบริษัท/สาขา</div>
                        </div>
                        <div class="col-md-6">
                            <label for="product_type_input" class="form-label">ประเภทสินค้า</label>
                            <input type="text" class="form-control" id="product_type_input" name="product_type" placeholder="เช่น POS, CRM, ERP">
                        </div>
                        <div class="col-12">
                            <label for="product_details_input" class="form-label">รายละเอียดสินค้า</label>
                            <textarea class="form-control" id="product_details_input" name="product_details" rows="2"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label for="contact_person_input" class="form-label">ผู้รับผิดชอบ</label>
                            <input type="text" class="form-control" id="contact_person_input" name="contact_person">
                        </div>
                        <div class="col-md-6">
                             <label for="phone_input" class="form-label">เบอร์โทรติดต่อ</label>
                             <input type="text" class="form-control" id="phone_input" name="phone">
                        </div>
                        <div class="col-12">
                            <label for="address_input" class="form-label">ที่อยู่</label>
                            <textarea class="form-control" id="address_input" name="address" rows="2"></textarea>
                        </div>
                        <div class="col-md-6">
                            <label for="province_input" class="form-label">จังหวัด <span class="text-danger">*</span></label>
                            <select class="form-select" id="province_input" name="province" required>
                                <option value="">-- เลือกจังหวัด --</option>
                            </select>
                            <div class="invalid-feedback">กรุณาเลือกจังหวัด</div>
                        </div>
                        <div class="col-md-6">
                            <label for="modalTeamSelect" class="form-label">ทีม <span class="text-danger">*</span></label>
                            <select class="form-select" name="team_id" id="modalTeamSelect" required>
                                <option value="" selected>-- กรุณาเลือกทีม --</option>
                            </select>
                            <div class="invalid-feedback">กรุณาเลือกทีม</div>
                        </div>
                        <div class="col-md-6">
                            <label for="line_id_input" class="form-label">ไอดีไลน์</label>
                            <input type="text" class="form-control" id="line_id_input" name="line_id">
                        </div>
                        <div class="col-md-6">
                            <label for="website_input" class="form-label">ลิงค์เว็บไซต์</label>
                            <input type="url" class="form-control" id="website_input" name="website" placeholder="https://example.com">
                        </div>
                         <div class="col-md-6">
                            <label class="form-label">ประเภทลูกค้า</label>
                            <div id="customerTypeRadioGroup">
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="customer_type" id="customerTypeOld" value="Old" checked>
                                    <label class="form-check-label" for="customerTypeOld">ลูกค้าเก่า</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="customer_type" id="customerTypeNew" value="New">
                                    <label class="form-check-label" for="customerTypeNew">ลูกค้าใหม่</label>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6" id="createdAtField" style="display: none;">
                            <label class="form-label">วันที่เพิ่มรายการ</label>
                            <input type="text" class="form-control" name="created_at_display" disabled>
                        </div>
                        <div class="col-12">
                            <label for="note_input" class="form-label">หมายเหตุ (ทั่วไป)</label>
                            <textarea class="form-control" id="note_input" name="note" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> บันทึก</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="followupModal" tabindex="-1" aria-labelledby="followupModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="followupModalTitle">กิจกรรม: <span id="modalCompanyName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-lg-5">
                        <form id="followupCustomerForm" class="mb-3" novalidate>
                            <input type="hidden" name="customer_id">
                            <div class="card">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0">ข้อมูลลูกค้า</h6>
                                    <button type="submit" id="saveCustomerFromFollowupBtn" class="btn btn-sm btn-primary"><i class="fas fa-save me-1"></i>บันทึกข้อมูลลูกค้า</button>
                                </div>
                                <div class="card-body">
                                    <div class="row g-2">
                                        <div class="col-12"><label class="form-label form-label-sm">ชื่อบริษัท/สาขา</label><input type="text" class="form-control form-control-sm" name="company_name" required></div>
                                        <div class="col-12"><label class="form-label form-label-sm">ประเภทลูกค้า</label><div id="followupCustomerTypeRadioGroup"><div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="customer_type" id="followupCustomerTypeOld" value="Old"><label class="form-check-label" for="followupCustomerTypeOld">ลูกค้าเก่า</label></div><div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="customer_type" id="followupCustomerTypeNew" value="New"><label class="form-check-label" for="followupCustomerTypeNew">ลูกค้าใหม่</label></div></div></div>
                                        <div class="col-6"><label class="form-label form-label-sm">ทีม</label><select class="form-select form-select-sm" name="team_id" id="followupTeamSelect" required></select></div>
                                        <div class="col-6"><label class="form-label form-label-sm">ผู้รับผิดชอบ</label><input type="text" class="form-control form-control-sm" name="contact_person"></div>
                                        <div class="col-6"><label class="form-label form-label-sm">เบอร์โทร</label><input type="text" class="form-control form-control-sm" name="phone"></div>
                                        <div class="col-6"><label class="form-label form-label-sm">ไอดีไลน์</label><input type="text" class="form-control form-control-sm" name="line_id"></div>
                                        <hr class="my-2">
                                        <div class="col-6"><label class="form-label form-label-sm">ประเภทสินค้า</label><input type="text" class="form-control form-control-sm" name="product_type"></div>
                                        <div class="col-6"><label class="form-label form-label-sm">จังหวัด</label><select class="form-select form-select-sm" name="province" id="followupProvinceSelect" required><option value="">-- เลือกจังหวัด --</option></select></div>
                                        <div class="col-12"><label class="form-label form-label-sm">รายละเอียดสินค้า</label><textarea class="form-control form-control-sm" name="product_details" rows="2"></textarea></div>
                                        <div class="col-12"><label class="form-label form-label-sm">ที่อยู่</label><textarea class="form-control form-control-sm" name="address" rows="2"></textarea></div>
                                        <div class="col-12"><label class="form-label form-label-sm">เว็บไซต์</label><input type="url" class="form-control form-control-sm" name="website"></div>
                                        <div class="col-12"><label class="form-label form-label-sm">หมายเหตุ (ทั่วไป)</label><textarea class="form-control form-control-sm" name="note" rows="2"></textarea></div>
                                    </div>
                                </div>
                            </div>
                        </form>
                        <div class="card p-3 bg-light">

                            <h6 class="mb-3" id="addFollowupFormTitle">เพิ่มกิจกรรมใหม่</h6>
                            <form id="addFollowupForm">
                                <input type="hidden" name="customer_id" id="followupCustomerId">
                                <input type="hidden" name="followup_id" id="followupId">
                                <input type="hidden" name="staff_name" value="<?php echo htmlspecialchars($currentUserName, ENT_QUOTES, 'UTF-8'); ?>">
                                <div class="row g-2">
                                    <div class="col-md-6 mb-2">
                                        <label class="form-label">ประเภท</label>
                                        <select class="form-select" name="followup_status" required>
                                            <option value="">เลือก...</option>
                                            <optgroup label="กิจกรรม">
                                                <option>โทรติดตาม</option>
                                                <option>ส่งอีเมล</option>
                                                <option>นัดประชุม</option>
                                                <option>ส่งข้อความ</option>
                                                <option>บันทึกทั่วไป</option>
                                                <option>แบบประเมินความพึงพอใจ</option>
                                                <option>ตอบรับโปรโมชั่น</option>
                                            </optgroup>
                                            <optgroup label="อัปเดตสถานะ">
                                                <option>นำเสนอ</option>
                                                <option>ส่งเอกสาร</option>
                                                <option>ส่งสัญญา</option>
                                                <option>รับสัญญา</option>
                                                <option>เทรนนิ่ง</option>
                                                <option>เปิดใช้งาน</option>
                                                <option>ส่งจริง</option>
                                                <option>ไม่สนใจ</option>
                                            </optgroup>
                                            <optgroup label="หัวข้อเช็คลิสต์" id="checklistOptgroup"></optgroup>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <label class="form-label">วันที่กิจกรรม</label>
                                        <input type="datetime-local" class="form-control" name="followup_datetime" required>
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <label class="form-label">ติดตามครั้งถัดไป</label>
                                        <input type="date" class="form-control" name="next_followup_date">
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <label class="form-label">หมายเหตุ</label>
                                        <input type="text" class="form-control" name="followup_note">
                                    </div>
                                    <div class="col-12 mb-3">
                                        <label class="form-label">บันทึกเวลาการติดต่อ</label>
                                        <div class="d-flex align-items-center p-2 border rounded bg-white">
                                            <button type="button" id="timerStartBtn" class="btn btn-success btn-sm me-2"><i class="fas fa-play me-1"></i> เริ่มจับเวลา</button>
                                            <button type="button" id="timerStopBtn" class="btn btn-danger btn-sm me-2" disabled><i class="fas fa-stop me-1"></i> หยุด</button>
                                            <span id="timerDisplay" class="fw-bold fs-5" style="font-family: monospace;">00:00</span>
                                            <input type="hidden" name="contact_duration_seconds" id="contactDurationSeconds">
                                        </div>
                                    </div>
                                    <div class="col-12 d-flex">
                                        <button type="submit" id="submitFollowupBtn" class="btn btn-success w-100"><i class="fas fa-plus"></i> เพิ่มกิจกรรม</button>
                                        <button type="button" id="cancelEditFollowupBtn" class="btn btn-secondary ms-2" style="display: none;">ยกเลิก</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <div class="mb-3" id="followupHistoryContainer">
                            <!-- START: MODIFIED - Added header with total duration -->
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6 class="mb-0">ประวัติกิจกรรม</h6>
                                <span class="badge bg-dark fs-6" id="totalContactDurationDisplay">
                                    <i class="fas fa-clock me-1"></i> เวลารวม: 00:00
                                </span>
                            </div>
                            <!-- END: MODIFIED -->
                            <div class="table-responsive" style="max-height: 250px;">
                                <table class="table table-sm table-bordered" id="followupTable">
                                    <thead class="table-light">
                                        <tr>
                                            <th>วันที่</th>
                                            <th>กิจกรรม/สถานะ</th>
                                            <th>ผู้บันทึก</th>
                                            <th>หมายเหตุ</th>
                                            <th>ระยะเวลา</th>
                                            <th>ติดตามอีกครั้ง</th>
                                        </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="mt-3">
                            <h6 class="mb-2">เช็คลิสต์หัวข้อที่ต้องคุย</h6>
                            <div id="callChecklistContainer" class="border rounded p-2 bg-white" style="max-height: 350px; overflow:auto; font-size:0.97em"></div>
                        </div>
                        <!-- ===== START: Evaluation Summary Section (MOVED) ===== -->
                        <div id="evaluationSummaryContainer" class="p-3 mt-3 rounded evaluation-summary-card" style="display: none;">
                            <h6 class="mb-2 border-bottom pb-2"><i class="fas fa-star text-info"></i> สรุปการประเมินล่าสุด</h6>
                            <p class="mb-1 small"><strong>วันที่ประเมิน:</strong> <span id="followupEvalDate"></span></p>
                            <p class="mb-1"><strong>คะแนนเฉลี่ย:</strong> <span id="followupEvalAvgScore" class="fw-bold fs-5"></span></p>
                            <p class="mb-2"><strong>ระดับความพึงพอใจ:</strong> <span id="followupEvalSatisfaction"></span></p>
                            <button id="openEvaluationFromFollowupBtn" type="button" class="btn btn-sm btn-outline-primary w-100">
                                <i class="fas fa-search-plus"></i> ดู/แก้ไขการประเมินฉบับเต็ม
                            </button>
                        </div>
                        <div id="noEvaluationSummary" class="text-center text-muted p-3 mt-3" style="display: none;">
                            ยังไม่มีข้อมูลการประเมิน
                        </div>
                        <!-- ===== END: Evaluation Summary Section ===== -->
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="addChecklistModal" tabindex="-1" aria-labelledby="addChecklistModalLabel" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><form id="addChecklistForm"><input type="hidden" name="id" id="checklistId"><div class="modal-header"><h5 class="modal-title" id="addChecklistModalLabel">เพิ่มเช็คลิสต์หัวข้อที่ต้องคุย</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><div class="mb-3"><label class="form-label">หมวดหมู่ (Category)</label><input type="text" class="form-control" name="category" required placeholder="เช่น Upsell, Cross-sell"></div><div class="mb-3"><label class="form-label">หัวข้อ (Topic)</label><input type="text" class="form-control" name="topic" required></div><div class="mb-3"><label class="form-label">รายละเอียด/หมายเหตุ (ถ้ามี)</label><input type="text" class="form-control" name="description"></div><div class="mb-3"><label class="form-label">รูปโปรโมชั่น (ถ้ามี)</label><input type="file" class="form-control" name="image" accept="image/*"><div id="currentImagePreview" class="mt-2"></div></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="submit" class="btn btn-primary">บันทึก</button></div></form></div></div></div>

<div class="modal fade" id="manageChecklistModal" tabindex="-1" aria-labelledby="manageChecklistModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="manageChecklistModalLabel">รายการเช็คลิสต์หัวข้อที่ต้องคุย</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" style="max-height: calc(90vh - 200px); overflow-y: auto; overflow-x: hidden;">
                <div id="checklistManageTableContainer">
                    <div class="text-muted">กำลังโหลด...</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- NEW: Activity Detail Modal -->
<div class="modal fade" id="activityDetailModal" tabindex="-1" aria-labelledby="activityDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="activityDetailModalLabel"><i class="fas fa-info-circle me-2"></i>รายละเอียดกิจกรรม</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="activityDetailContent" style="display: none;">
                    <p><strong>วันที่กิจกรรม:</strong> <span id="detailActivityDate">-</span></p>
                    <p><strong>ระยะเวลาติดต่อ:</strong> <span id="detailActivityDuration" class="fw-bold">-</span></p>
                    <p><strong>กิจกรรม/สถานะ:</strong> <span id="detailActivityStatus">-</span></p>
                    <p><strong>ผู้บันทึก:</strong> <span id="detailActivityStaff">-</span></p>
                    <p class="mb-1"><strong>หมายเหตุ:</strong></p>
                    <div id="detailActivityNote" class="p-2 bg-light rounded" style="min-height: 50px; white-space: pre-wrap; word-wrap: break-word;">-</div>
                    <p class="mt-3"><strong>นัดติดตามครั้งถัดไป:</strong> <span id="detailNextFollowupDate" class="text-danger fw-bold">-</span></p>
                </div>
                 <div id="activityDetailLoading" class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true"><div class="modal-dialog"><div class="modal-content"><form action="../actions/import_prospect_customers.php" method="POST" enctype="multipart/form-data"><div class="modal-header"><h5 class="modal-title" id="importModalLabel">นำเข้าข้อมูลจาก Excel</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><p>อัปโหลดไฟล์ <code>.xlsx</code> ตามรูปแบบที่ได้จากการส่งออก</p><hr><div class="mb-3"><label for="excel_file" class="form-label">เลือกไฟล์ Excel</label><input class="form-control" type="file" name="excel_file" id="excel_file" accept=".xlsx" required></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="submit" name="import_prospect_customers" class="btn btn-primary">นำเข้า</button></div></form></div></div></div>

<div class="modal fade" id="promoImgModal" tabindex="-1" aria-labelledby="promoImgModalLabel" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="promoImgModalLabel">รูปโปรโมชั่น</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body text-center"><img id="promoImgModalImg" src="" alt="promo" style="max-width:100%;max-height:70vh;"></div></div></div></div>

<!-- Service Evaluation Modal -->
<div class="modal fade" id="evaluationModal" tabindex="-1" aria-labelledby="evaluationModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form id="evaluationForm">
                <div class="modal-header bg-primary text-white border-0">
                    <h5 class="modal-title" id="evaluationModalLabel">
                        <i class="fas fa-star me-2"></i>ประเมินการให้บริการ: <span class="customer-name-placeholder"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body bg-light p-3 p-md-4 evaluation-body-content" style="max-height: calc(90vh - 200px); overflow-y: auto; overflow-x: hidden;">
                    <input type="hidden" name="prospect_id" id="evaluationProspectId">

                    <div id="evaluation-history-alert" class="alert alert-info" style="display:none;">
                        <i class="fas fa-info-circle me-2"></i>เคยมีการประเมินแล้วเมื่อวันที่ <strong id="lastEvalDate"></strong> โดย <strong id="lastEvalBy"></strong>.
                    </div>

                    <div class="section-header bg-white p-3 mb-4 rounded d-flex align-items-center shadow-sm">
                         <i class="fas fa-user-edit text-primary me-3 fs-4"></i>
                         <h6 class="mb-0">ส่วนที่ 1: การประเมินจากลูกค้า</h6>
                    </div>
                    <div id="score-container" class="mb-4"></div>
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <label for="customer_suggestion" class="form-label fw-bold">ข้อเสนอแนะเพิ่มเติมจากลูกค้า</label>
                            <textarea class="form-control" name="customer_suggestion" id="customer_suggestion" rows="3" placeholder="ลูกค้ามีความคิดเห็นหรือต้องการให้ปรับปรุงเรื่องใดบ้าง..."></textarea>
                        </div>
                    </div>

                    <div class="section-header bg-white p-3 mt-5 mb-4 rounded d-flex align-items-center shadow-sm">
                         <i class="fas fa-clipboard-list text-success me-3 fs-4"></i>
                         <h6 class="mb-0">ส่วนที่ 2: บันทึกสำหรับเจ้าหน้าที่</h6>
                    </div>
                    <div class="card shadow-sm">
                        <div class="card-body">
                            <div class="mb-3">
                                <label for="staff_customer_issues" class="form-label fw-bold">ปัญหาที่ลูกค้าเจอและต้องการให้ปรับปรุง</label>
                                <textarea class="form-control" name="staff_customer_issues" id="staff_customer_issues" rows="3" placeholder="สรุปปัญหาหลักที่พบจากการพูดคุย..."></textarea>
                            </div>
                            <div class="mb-3">
                                <label for="staff_business_opportunities" class="form-label fw-bold">โอกาสในการต่อยอดธุรกิจ / เพิ่มรายได้</label>
                                <textarea class="form-control" name="staff_business_opportunities" id="staff_business_opportunities" rows="3" placeholder="มีโอกาสเสนอขายสินค้า/บริการอื่นเพิ่มเติมหรือไม่..."></textarea>
                            </div>
                            <div>
                                <label for="staff_internal_notes" class="form-label fw-bold">ข้อเสนอแนะเพิ่มเติม (เจ้าหน้าที่)</label>
                                <textarea class="form-control" name="staff_internal_notes" id="staff_internal_notes" rows="3" placeholder="บันทึกอื่นๆ สำหรับทีม..."></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-2"></i>บันทึกการประเมิน</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="toast-container position-fixed top-0 end-0 p-3"></div>

<?php if ($toast_notification): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof showToast === 'function') {
            showToast(
                '<?php echo addslashes($toast_notification['message']); ?>',
                '<?php echo addslashes($toast_notification['type']); ?>'
            );
        } else {
            alert('<?php echo addslashes($toast_notification['message']); ?>');
        }
    });
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/_footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {

    // =================================================================
    // SECTION 0: SET DEFAULT DATE FILTER (7 DAYS BACK)
    // =================================================================
    (function setDefaultDateFilter() {
        const dateFromInput = document.getElementById('dateFromFilter');
        const dateToInput = document.getElementById('dateToFilter');
        if (dateFromInput && dateToInput && !dateFromInput.value && !dateToInput.value) {
            const today = new Date();
            const prior = new Date();
            prior.setDate(today.getDate() - 7);
            const pad = n => n.toString().padStart(2, '0');
            const toYMD = d => `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
            dateFromInput.value = toYMD(prior);
            dateToInput.value = toYMD(today);
        }
    })();

    // =================================================================
    // SECTION 1: CONSTANTS & CONFIGURATION
    // =================================================================
    const FILTERS_STORAGE_KEY = 'prospectCustomerFilters';
    const API_URLS = {
        CUSTOMER_LIST: '../api/prospect_customers_list.php',
        CUSTOMER_GET: '../api/prospect_customer_get.php',
        CUSTOMER_SAVE: '../api/prospect_customers_save.php',
        CUSTOMER_DELETE: '../api/prospect_customer_delete.php',
        FOLLOWUP_LIST: '../api/prospect_followup_list.php',
        FOLLOWUP_GET: '../api/prospect_followup_get.php',
        FOLLOWUP_SAVE: '../api/prospect_followup_save.php',
        TEAMS_LIST: '../api/prospect_teams_list.php',
        CONTACTS_LIST: '../api/prospect_contacts_list.php',
        MAIN_STATS: '../api/prospect_customers_stats.php', // This API needs to be updated
        FOLLOWUP_STATS: '../api/prospect_followup_stats.php',
        CHECKLIST_LIST: '../api/prospect_call_checklists_list.php',
        CHECKLIST_SAVE: '../api/prospect_call_checklists_save.php',
        CHECKLIST_DELETE: '../api/prospect_call_checklists_delete.php',
        CUSTOMER_CHECKLIST_GET: '../api/customer_checklist_status_get.php',
        CUSTOMER_CHECKLIST_SAVE: '../api/customer_checklist_status_save.php',
        EVALUATION_SAVE: '../api/service_evaluation_save.php',
        EVALUATION_GET: '../api/service_evaluation_get.php',
    };

    const EVALUATION_TOPICS = {
        score_billing: 'การออกบิลให้ลูกค้า',
        score_tracking: 'การติดตามสินค้า',
        score_shipping_cost: 'การเช็คราคาค่าขนส่ง',
        score_routing: 'การเช็คเส้นทางหรือพื้นที่จัดส่ง',
        score_pickup: 'การเรียกรถเข้ารับ',
        score_claims: 'การร้องเรียนเคลมสินค้า',
        score_delivery_issue: 'การแก้ไขปัญหาการจัดส่งล่าช้า (รวดเร็ว ถูกต้อง สะดวก)'
    };

    // =================================================================
    // SECTION 2: STATE MANAGEMENT & DOM ELEMENTS
    // =================================================================
    const state = {
        all: { currentPage: 1, itemsPerPage: 20, totalRecords: 0, sortBy: 'latest_activity_date', sortOrder: 'DESC' },
        followup: { currentPage: 1, itemsPerPage: 20, totalRecords: 0, sortBy: 'next_followup_date', sortOrder: 'ASC' },
        no_activity: { currentPage: 1, itemsPerPage: 20, totalRecords: 0, sortBy: 'created_at', sortOrder: 'DESC' },
        teams: []
    };

    const elements = {
        searchInput: document.getElementById('searchInput'),
        teamFilter: document.getElementById('teamFilter'),
        contactFilter: document.getElementById('contactFilter'),
        statusFilter: document.getElementById('statusFilter'),
        customerTypeFilter: document.getElementById('customerTypeFilter'),
        dateFromFilter: document.getElementById('dateFromFilter'),
        dateToFilter: document.getElementById('dateToFilter'),
        activityDateFromFilter: document.getElementById('activityDateFromFilter'),
        activityDateToFilter: document.getElementById('activityDateToFilter'),
        resetFiltersBtn: document.getElementById('resetFiltersBtn'),
        exportButton: document.getElementById('exportBtn'),
        addCustomerBtn: document.getElementById('addCustomerBtn'),
        allTab: {
            tableBody: document.querySelector('#customersTable tbody'),
            loadingRow: document.getElementById('loadingStateRow'),
            emptyRow: document.getElementById('emptyStateRow'),
            perPageFilter: document.getElementById('perPageFilter'),
            paginationNav: document.getElementById('paginationNav'),
            paginationSummary: document.getElementById('paginationSummary')
        },
        followupTab: {
            tableBody: document.getElementById('followupTableBody'),
            loadingRow: document.getElementById('loadingStateRowFollowup'),
            emptyRow: document.getElementById('emptyStateRowFollowup'),
            perPageFilter: document.getElementById('perPageFilterFollowup'),
            paginationNav: document.getElementById('paginationNavFollowup'),
            paginationSummary: document.getElementById('paginationSummaryFollowup')
        },
        noActivityTab: {
            tableBody: document.querySelector('#noActivityCustomersTable tbody'),
            loadingRow: document.getElementById('loadingStateRowNoActivity'),
            emptyRow: document.getElementById('emptyStateRowNoActivity'),
            perPageFilter: document.getElementById('perPageFilterNoActivity'),
            paginationNav: document.getElementById('paginationNavNoActivity'),
            paginationSummary: document.getElementById('paginationSummaryNoActivity')
        },
        customerForm: document.getElementById('customerForm'),
        addFollowupForm: document.getElementById('addFollowupForm'),
        followupCustomerForm: document.getElementById('followupCustomerForm'),
        addChecklistForm: document.getElementById('addChecklistForm'),
        modalTeamSelect: document.getElementById('modalTeamSelect'),
        customerModal: new bootstrap.Modal(document.getElementById('customerModal')),
        followupModal: new bootstrap.Modal(document.getElementById('followupModal')),
        addChecklistModalEl: document.getElementById('addChecklistModal'),
        addChecklistModal: new bootstrap.Modal(document.getElementById('addChecklistModal')),
        manageChecklistModalEl: document.getElementById('manageChecklistModal'),
        promoImgModal: new bootstrap.Modal(document.getElementById('promoImgModal')),
        evaluationModal: new bootstrap.Modal(document.getElementById('evaluationModal')),
        evaluationForm: document.getElementById('evaluationForm'),
        activityDetailModal: new bootstrap.Modal(document.getElementById('activityDetailModal')),
    };

    // =================================================================
    // SECTION 3: UTILITY & HELPER FUNCTIONS
    // =================================================================
    let timerInterval = null;
    let timerStartTime = 0;

    const formatDuration = (totalSeconds) => {
        if (totalSeconds === null || totalSeconds === undefined || totalSeconds < 0) return '00:00'; // Return '00:00' for invalid input
        totalSeconds = parseInt(totalSeconds, 10);
        if (isNaN(totalSeconds)) return '00:00'; // Return '00:00' if parsing fails

        const hours = Math.floor(totalSeconds / 3600);
        const minutes = Math.floor((totalSeconds % 3600) / 60);
        const seconds = totalSeconds % 60;

        const pad = n => String(n).padStart(2, '0');

        if (hours > 0) {
            return `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
        }
        return `${pad(minutes)}:${pad(seconds)}`;
    };


    const showToast = (message, type = 'success') => {
        const container = document.querySelector('.toast-container');
        if (!container) return;
        const id = 'toast-' + Date.now();
        const toastHTML = `<div id="${id}" class="toast align-items-center text-white bg-${type} border-0" role="alert" aria-live="assertive" aria-atomic="true"><div class="d-flex"><div class="toast-body">${message}</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div></div>`;
        container.insertAdjacentHTML('beforeend', toastHTML);
        const toastEl = document.getElementById(id);
        const toast = new bootstrap.Toast(toastEl, { delay: 5000 });
        toast.show();
        toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
    };

    const formatThaiDate = (dateString) => {
        if (!dateString) return '-';
        try {
            const date = new Date(dateString);
            if (isNaN(date.getTime())) return dateString;
            return date.toLocaleDateString('th-TH', { year: 'numeric', month: '2-digit', day: '2-digit' });
        } catch (e) {
            return dateString;
        }
    };

    const escapeHTML = (str) => {
        if (str === null || str === undefined) return '';
        return String(str).replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m]);
    };

    const debounce = (func, delay) => {
        let timeout;
        return (...args) => {
            clearTimeout(timeout);
            timeout = setTimeout(() => func.apply(this, args), delay);
        };
    };

    const apiCall = async (url, options = {}) => {
        try {
            const response = await fetch(url, options);
            if (!response.ok) {
                const errorData = await response.json().catch(() => ({ error: `HTTP error! status: ${response.status}` }));
                 throw new Error(errorData.error || `HTTP error! status: ${response.status}`);
            }
            return await response.json();
        } catch (error) {
            console.error(`API call to ${url} failed:`, error);
            throw error;
        }
    };

    const getSatisfactionLevel = (score) => {
        if (score >= 4.51) return { text: 'มากที่สุด', class: 'bg-success' };
        if (score >= 3.51) return { text: 'มาก', class: 'bg-primary' };
        if (score >= 2.51) return { text: 'ปานกลาง', class: 'bg-warning text-dark' };
        if (score >= 1.51) return { text: 'น้อย', class: 'bg-danger' };
        if (score > 0) return { text: 'น้อยที่สุด', class: 'bg-dark' };
        return { text: 'N/A', class: 'bg-light text-dark'};
    };

    // =================================================================
    // SECTION 4: RENDERING FUNCTIONS
    // =================================================================
    const getStatusBadge = (status) => {
        if (!status || status === '-') return `<span class="badge bg-secondary">-</span>`;
        let colorClass = 'bg-secondary';
        if (status.includes('ไม่สนใจ')) colorClass = 'bg-danger';
        else if (status.includes('เปิดใช้งาน') || status.includes('ส่งจริง')) colorClass = 'bg-success';
        else if (status.includes('นำเสนอ')) colorClass = 'bg-info text-dark';
        else if (['ส่งเอกสาร', 'ส่งสัญญา'].some(term => status.includes(term))) colorClass = 'bg-warning text-dark';
        else if (status.includes('เทรนนิ่ง')) colorClass = 'bg-primary';
        return `<span class="badge ${colorClass}">${escapeHTML(status)}</span>`;
    };

    const getCustomerTypeBadge = (type) => {
        if (type === 'New') {
            return `<span class="badge bg-info text-dark">ลูกค้าใหม่</span>`;
        }
        return `<span class="badge bg-light text-dark">ลูกค้าเก่า</span>`;
    };

    const createCustomerRowHTML = (customer, tabKey) => {
        const manageButtons = `
            <td class="text-nowrap text-center" data-label="การจัดการ" data-customer-id="${customer.id}">
                <button class="btn btn-sm btn-info me-1 btn-show-activity" title="กิจกรรม"><i class="fas fa-tasks"></i></button>
                <button class="btn btn-sm btn-primary me-1 btn-evaluate-service" title="ประเมินบริการ"><i class="fas fa-star"></i></button>
                <button class="btn btn-sm btn-warning me-1 btn-edit-customer" title="แก้ไข"><i class="fas fa-edit"></i></button>
                <button class="btn btn-sm btn-danger btn-delete-customer" title="ลบ"><i class="fas fa-trash-alt"></i></button>
            </td>`;

        const customerTds = `
            <td title="${escapeHTML(customer.name || '')}">${escapeHTML(customer.name) || '-'}</td>
            <td>${escapeHTML(customer.product_type) || '-'}</td>
            <td>${escapeHTML(customer.team_name) || '-'}</td>
            <td title="${escapeHTML(customer.contact_name || '')}">${escapeHTML(customer.contact_name) || '-'}</td>
            <td>${getCustomerTypeBadge(customer.effective_customer_type)}</td>
            <td>${escapeHTML(customer.province) || '-'}</td>`;

        if (tabKey === 'no_activity') {
            return `<tr class="customer-row">${customerTds}<td>${formatThaiDate(customer.created_at)}</td>${manageButtons}</tr>`;
        }

        // START: MODIFIED - Removed total_contact_duration td
        const statusTds = `
            <td>${formatThaiDate(customer.latest_activity_date)}</td>
            <td>${getStatusBadge(customer.latest_status)}</td>
            <td title="${escapeHTML(customer.latest_note || '')}">${escapeHTML(customer.latest_note) || '-'}</td>`;
        // END: MODIFIED

        if (tabKey === 'followup') {
            return `<tr class="customer-row">
                ${customerTds}
                <td class="text-danger fw-bold">${formatThaiDate(customer.next_followup_date)}</td>
                ${statusTds}
                ${manageButtons}
            </tr>`;
        }

        // Default 'all' tab
        return `<tr class="customer-row">
            ${customerTds}
            <td>${formatThaiDate(customer.created_at)}</td>
            ${statusTds}
            ${manageButtons}
        </tr>`;
    };

    const renderPagination = (stateKey, tabElements) => {
        const s = state[stateKey];
        const totalPages = Math.ceil(s.totalRecords / s.itemsPerPage);
        const paginationList = tabElements.paginationNav.querySelector('ul');
        paginationList.innerHTML = '';

        if (totalPages <= 1) {
            tabElements.paginationSummary.textContent = s.totalRecords > 0 ? `แสดงทั้งหมด ${s.totalRecords} รายการ` : '';
            return;
        }

        const startRecord = (s.currentPage - 1) * s.itemsPerPage + 1;
        const endRecord = Math.min(s.currentPage * s.itemsPerPage, s.totalRecords);
        tabElements.paginationSummary.textContent = `แสดง ${startRecord} - ${endRecord} จาก ${s.totalRecords} รายการ`;

        let html = `<li class="page-item ${s.currentPage === 1 ? 'disabled' : ''}"><a class="page-link" href="#" data-page="${s.currentPage - 1}">ก่อนหน้า</a></li>`;
        const pages = [];
        if (totalPages <= 7) {
            for (let i = 1; i <= totalPages; i++) pages.push(i);
        } else {
            pages.push(1);
            if (s.currentPage > 3) pages.push('...');
            let start = Math.max(2, s.currentPage - 1), end = Math.min(totalPages - 1, s.currentPage + 1);
            if (s.currentPage <= 2) end = 3;
            if (s.currentPage >= totalPages - 1) start = totalPages - 2;
            for (let i = start; i <= end; i++) pages.push(i);
            if (s.currentPage < totalPages - 2) pages.push('...');
            pages.push(totalPages);
        }
        pages.forEach(pg => {
            html += (pg === '...')
                ? `<li class="page-item disabled"><span class="page-link">...</span></li>`
                : `<li class="page-item ${pg === s.currentPage ? 'active' : ''}"><a class="page-link" href="#" data-page="${pg}">${pg}</a></li>`;
        });
        html += `<li class="page-item ${s.currentPage === totalPages ? 'disabled' : ''}"><a class="page-link" href="#" data-page="${s.currentPage + 1}">ถัดไป</a></li>`;
        paginationList.innerHTML = html;
    };

    // =================================================================
    // SECTION 5: CORE LOGIC & API INTERACTIONS
    // =================================================================
    const getActiveTabData = () => {
        const activeTabId = document.querySelector('#prospectTabs .nav-link.active')?.id;
        switch (activeTabId) {
            case 'followup-tab':
                return { key: 'followup', elements: elements.followupTab, loader: loadFollowupCustomers };
            case 'no-activity-tab':
                return { key: 'no_activity', elements: elements.noActivityTab, loader: loadNoActivityCustomers };
            case 'all-tab':
            default:
                return { key: 'all', elements: elements.allTab, loader: loadAllCustomers };
        }
    };

    const getApiParams = (tabKey) => {
        const params = new URLSearchParams({
            search: elements.searchInput.value,
            team_id: elements.teamFilter.value,
            contact_person: elements.contactFilter.value,
            status: elements.statusFilter.value,
            customer_type: elements.customerTypeFilter.value,
            date_from: elements.dateFromFilter.value,
            date_to: elements.dateToFilter.value,
            activity_date_from: elements.activityDateFromFilter.value, // Include activity dates
            activity_date_to: elements.activityDateToFilter.value     // Include activity dates
        });
        if (tabKey === 'followup') {
            params.append('only_next_followup', '1');
        }
        if (tabKey === 'no_activity') {
            params.append('no_activity', '1');
        }
        return params;
    };

    const loadData = async (stateKey, tabElements) => {
        saveFilters();
        tabElements.loadingRow.style.display = '';
        tabElements.emptyRow.style.display = 'none';
        tabElements.tableBody.querySelectorAll('.customer-row').forEach(row => row.remove());

        const params = getApiParams(stateKey);
        params.append('page', state[stateKey].currentPage);
        params.append('limit', state[stateKey].itemsPerPage);

        if (state[stateKey].sortBy && state[stateKey].sortOrder) {
            params.append('sort_by', state[stateKey].sortBy);
            params.append('sort_order', state[stateKey].sortOrder);
        }

        try {
            const data = await apiCall(`${API_URLS.CUSTOMER_LIST}?${params.toString()}`);
            state[stateKey].totalRecords = data.totalRecords || 0;

            if (data.success && data.data.length > 0) {
                const html = data.data.map(customer => createCustomerRowHTML(customer, stateKey)).join('');
                tabElements.tableBody.insertAdjacentHTML('beforeend', html);
            } else {
                tabElements.emptyRow.style.display = '';
            }
            renderPagination(stateKey, tabElements);
            updateSortIcons(tabElements.tableBody.closest('table'), state[stateKey].sortBy, state[stateKey].sortOrder);
        } catch (error) {
            showToast('ไม่สามารถโหลดข้อมูลลูกค้าได้', 'danger');
            tabElements.emptyRow.style.display = '';
        } finally {
            tabElements.loadingRow.style.display = 'none';
        }
    };

    const loadAllCustomers = () => {
        loadData('all', elements.allTab);
        loadMainStats(); // Reload stats which now include filtered duration
    };

    const loadFollowupCustomers = () => {
        loadData('followup', elements.followupTab);
        loadFollowupStats();
    };

    const loadNoActivityCustomers = () => {
        loadData('no_activity', elements.noActivityTab);
    };

    const debouncedReloadActiveTab = debounce(() => {
        const { key, loader } = getActiveTabData();
        state[key].currentPage = 1;
        loader();
    }, 300);

    const saveFilters = () => {
        const filters = {
            search: elements.searchInput.value, team: elements.teamFilter.value, contact: elements.contactFilter.value,
            status: elements.statusFilter.value, customerType: elements.customerTypeFilter.value,
            dateFrom: elements.dateFromFilter.value, dateTo: elements.dateToFilter.value,
            activityDateFrom: elements.activityDateFromFilter.value, activityDateTo: elements.activityDateToFilter.value,
            perPageAll: state.all.itemsPerPage, perPageFollowup: state.followup.itemsPerPage, perPageNoActivity: state.no_activity.itemsPerPage
        };
        sessionStorage.setItem(FILTERS_STORAGE_KEY, JSON.stringify(filters));
    };

    const loadFilters = () => {
        const saved = sessionStorage.getItem(FILTERS_STORAGE_KEY);
        if (saved) {
            const f = JSON.parse(saved);
            elements.searchInput.value = f.search || ''; elements.teamFilter.value = f.team || '';
            elements.contactFilter.value = f.contact || ''; elements.statusFilter.value = f.status || '';
            elements.customerTypeFilter.value = f.customerType || '';
            elements.dateFromFilter.value = f.dateFrom || ''; elements.dateToFilter.value = f.dateTo || '';
            elements.activityDateFromFilter.value = f.activityDateFrom || ''; elements.activityDateToFilter.value = f.activityDateTo || '';
            elements.allTab.perPageFilter.value = f.perPageAll || '20';
            elements.followupTab.perPageFilter.value = f.perPageFollowup || '20';
            elements.noActivityTab.perPageFilter.value = f.perPageNoActivity || '20';
            state.all.itemsPerPage = parseInt(elements.allTab.perPageFilter.value, 10);
            state.followup.itemsPerPage = parseInt(elements.followupTab.perPageFilter.value, 10);
            state.no_activity.itemsPerPage = parseInt(elements.noActivityTab.perPageFilter.value, 10);
        }
    };

    const loadDynamicFilters = async () => {
        try {
            const [teamData, contactData, provinceData] = await Promise.all([
                apiCall(API_URLS.TEAMS_LIST),
                apiCall(API_URLS.CONTACTS_LIST),
                fetch('<?php echo BASE_URL; ?>api/get_provinces.php').then(res => res.json())
            ]);

            if (teamData.success) {
                state.teams = teamData.data; // Store teams data globally
                const populateSelect = (selectEl, currentValue) => {
                    const defaultText = selectEl.id.includes('modal') || selectEl.id.includes('followup') ? '-- กรุณาเลือกทีม --' : 'ทุกทีม';
                    selectEl.innerHTML = `<option value="">${defaultText}</option>` +
                        state.teams.map(t => `<option value="${t.id}">${escapeHTML(t.name)}</option>`).join('');
                    selectEl.value = currentValue;
                };
                populateSelect(elements.teamFilter, elements.teamFilter.value);
                populateSelect(elements.modalTeamSelect, '');
                populateSelect(document.getElementById('followupTeamSelect'), '');
            }
            if (contactData.success) {
                const currentContact = elements.contactFilter.value;
                elements.contactFilter.innerHTML = '<option value="">ทุกคน</option>' +
                    contactData.data.map(c => `<option value="${escapeHTML(c.contact_name)}">${escapeHTML(c.contact_name)}</option>`).join('');
                elements.contactFilter.value = currentContact;
            }
            if (provinceData.success) {
                const provinceSelect = document.getElementById('province_input');
                if (provinceSelect) {
                    provinceSelect.innerHTML = '<option value="">-- เลือกจังหวัด --</option>' +
                        provinceData.data.map(p => `<option value="${escapeHTML(p.name)}">${escapeHTML(p.name)}</option>`).join('');
                }
                const followupProvinceSelect = document.getElementById('followupProvinceSelect');
                if (followupProvinceSelect) {
                    followupProvinceSelect.innerHTML = '<option value="">-- เลือกจังหวัด --</option>' +
                        provinceData.data.map(p => `<option value="${escapeHTML(p.name)}">${escapeHTML(p.name)}</option>`).join('');
                }
            }
        } catch (error) {
            console.error('Error loading dynamic filters:', error);
            throw error;
        }
    };

    const loadMainStats = async () => {
        try {
            // Pass activity date filters to the stats API
            const params = getApiParams('all');
            // Remove parameters not relevant for stats or potentially conflicting if API isn't updated fully
            params.delete('search');
            params.delete('status'); // Keep team, contact, customer type? API needs adjustment

            const data = await apiCall(`${API_URLS.MAIN_STATS}?${params.toString()}`);
            if (data.success) {
                const s = data.data;
                document.getElementById('statTotalCustomers').textContent = s.total || 0;
                document.getElementById('statActiveCustomers').textContent = s.active || 0;
                document.getElementById('statProspectingCustomers').textContent = s.prospecting || 0;
                document.getElementById('statInactiveCustomers').textContent = s.inactive || 0;
                // START: MODIFIED - Update total duration display
                document.getElementById('statTotalContactDuration').textContent = formatDuration(s.total_duration); // Assumes API returns 'total_duration'
                // END: MODIFIED
            } else {
                 // Reset duration on error
                 document.getElementById('statTotalContactDuration').textContent = '00:00';
            }
        } catch (error) {
             console.error('Error loading main stats:', error);
             document.getElementById('statTotalContactDuration').textContent = 'Error'; // Show error in card
        }
    };


    const loadFollowupStats = async (updateFullDashboard = true) => {
        try {
            const data = await apiCall(`${API_URLS.FOLLOWUP_STATS}?${getApiParams().toString()}`);
            if (data.success) {
                const s = data.data;

                if (updateFullDashboard) {
                    document.getElementById('statFollowupTotal').textContent = s.total || 0;
                    document.getElementById('statFollowupToday').textContent = s.today || 0;
                    document.getElementById('statFollowupUpcoming').textContent = s.upcoming || 0;
                    document.getElementById('statFollowupOverdue').textContent = s.overdue || 0;
                }

                const bell = document.getElementById('followupBell');
                if (bell) {
                    const todayCount = parseInt(s.today || 0, 10);
                    if (todayCount > 0) {
                        bell.textContent = todayCount;
                        bell.style.display = '';
                    } else {
                        bell.textContent = '0';
                        bell.style.display = 'none';
                    }
                }
            }
        } catch (error) { console.error('Error loading followup stats:', error); }
    };

    // =================================================================
    // SECTION 6: MODAL & ACTION FUNCTIONS
    // =================================================================
    const openActivityDetailModal = async (followupId) => {
        const modal = elements.activityDetailModal._element;
        const loadingEl = modal.querySelector('#activityDetailLoading');
        const contentEl = modal.querySelector('#activityDetailContent');

        loadingEl.style.display = 'block';
        contentEl.style.display = 'none';
        elements.activityDetailModal.show();

        try {
            const result = await apiCall(`${API_URLS.FOLLOWUP_GET}?id=${followupId}`);
            if (result.success && result.data) {
                const data = result.data;

                const date = new Date(data.followup_date);
                if (!isNaN(date.getTime())) {
                    const day = String(date.getDate()).padStart(2, '0');
                    const month = String(date.getMonth() + 1).padStart(2, '0');
                    const year = date.getFullYear() + 543; // Convert to Buddhist Era
                    const hours = String(date.getHours()).padStart(2, '0');
                    const minutes = String(date.getMinutes()).padStart(2, '0');
                    modal.querySelector('#detailActivityDate').textContent = `${day}/${month}/${year} ${hours}:${minutes}`;
                } else {
                    modal.querySelector('#detailActivityDate').textContent = 'Invalid Date';
                }

                modal.querySelector('#detailActivityDuration').textContent = formatDuration(data.contact_duration_seconds);
                modal.querySelector('#detailActivityStatus').innerHTML = `<strong>${escapeHTML(data.followup_status)}</strong>`;
                modal.querySelector('#detailActivityStaff').textContent = escapeHTML(data.staff_name) || '-';
                modal.querySelector('#detailActivityNote').textContent = escapeHTML(data.note) || 'ไม่มี';
                modal.querySelector('#detailNextFollowupDate').textContent = formatThaiDate(data.next_followup_date);
                contentEl.style.display = 'block';
            } else {
                throw new Error(result.error || 'ไม่พบข้อมูลกิจกรรม');
            }
        } catch (error) {
            contentEl.innerHTML = `<div class="alert alert-danger">${error.message}</div>`;
            contentEl.style.display = 'block';
        } finally {
            loadingEl.style.display = 'none';
        }
    };

    const openCustomerModal = async (id = null, defaultName = '') => {
        const form = elements.customerForm;
        form.reset();
        form.classList.remove('was-validated');
        document.getElementById('customerId').value = '';
        document.getElementById('createdAtField').style.display = 'none';
        document.getElementById('customerModalTitle').textContent = id ? 'แก้ไขข้อมูลลูกค้า' : 'เพิ่มลูกค้าใหม่';

        if (id) {
            document.getElementById('createdAtField').style.display = 'block';
            try {
                const data = await apiCall(`${API_URLS.CUSTOMER_GET}?id=${id}`);
                if (data.success && data.data) {
                    const c = data.data;
                    form.querySelector('[name="company_name"]').value = c.name || '';
                    form.querySelector('[name="product_type"]').value = c.product_type || '';
                    form.querySelector('[name="product_details"]').value = c.product_details || '';
                    form.querySelector('[name="contact_person"]').value = c.contact_name || '';
                    form.querySelector('[name="address"]').value = c.address || '';
                    form.querySelector('[name="province"]').value = c.province || '';
                    form.querySelector('[name="team_id"]').value = c.team_id || '';
                    form.querySelector('[name="phone"]').value = c.phone || '';
                    form.querySelector('[name="line_id"]').value = c.line_id || '';
                    form.querySelector('[name="website"]').value = c.website || '';
                    form.querySelector('[name="note"]').value = c.note || '';
                    form.querySelector('[name="created_at_display"]').value = formatThaiDate(c.created_at);
                    const type = c.customer_type || 'Old';
                    form.querySelector(`input[name="customer_type"][value="${type}"]`).checked = true;
                    document.getElementById('customerId').value = c.id;
                } else {
                    throw new Error(data.error || 'Customer not found');
                }
            } catch (error) {
                showToast('ไม่สามารถดึงข้อมูลลูกค้าได้', 'danger');
                return;
            }
        } else {
            form.querySelector('[name="contact_person"]').value = defaultName;
            form.querySelector('input[name="customer_type"][value="New"]').checked = true;
        }
        elements.customerModal.show();
    };

    const openFollowupModal = async (id) => {
        resetTimer();
        populateChecklistDropdown();
        document.getElementById('modalCompanyName').textContent = 'กำลังโหลด...';

        // START: ADDED - Reset total duration display
        const totalDurationEl = document.getElementById('totalContactDurationDisplay');
        if (totalDurationEl) {
            totalDurationEl.innerHTML = '<i class="fas fa-clock me-1"></i> เวลารวม: 00:00';
        }
        // END: ADDED

        document.getElementById('openEvaluationFromFollowupBtn').dataset.customerId = id;
        document.getElementById('evaluationSummaryContainer').style.display = 'none';
        document.getElementById('noEvaluationSummary').style.display = 'none';

        const activityForm = elements.addFollowupForm;
        activityForm.reset();
        activityForm.querySelector('#followupCustomerId').value = id;
        const now = new Date();
        now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
        activityForm.querySelector('input[name="followup_datetime"]').value = now.toISOString().slice(0, 16);

        elements.followupModal.show();

        const customerForm = elements.followupCustomerForm;
        customerForm.reset();
        customerForm.querySelector('[name="customer_id"]').value = id;

        const historyTableBody = document.querySelector('#followupTable tbody');
        historyTableBody.innerHTML = '<tr><td colspan="6" class="text-center"><div class="spinner-border spinner-border-sm"></div></td></tr>';

        try {
            const [customerData, historyData, checklistStatusData, evaluationData] = await Promise.all([
                apiCall(`${API_URLS.CUSTOMER_GET}?id=${id}`),
                apiCall(`${API_URLS.FOLLOWUP_LIST}?customer_id=${id}`),
                apiCall(`${API_URLS.CUSTOMER_CHECKLIST_GET}?customer_id=${id}`),
                apiCall(`${API_URLS.EVALUATION_GET}?prospect_id=${id}`)
            ]);

            const checkedIds = checklistStatusData.success ? checklistStatusData.data.map(item => Number(item.checklist_id)) : [];
            loadCallChecklist(id, checkedIds);

            if (customerData.success && customerData.data) {
                const c = customerData.data;
                document.getElementById('modalCompanyName').textContent = c.name || 'ไม่พบชื่อ';

                // Populate the customer edit form
                customerForm.querySelector('[name="company_name"]').value = c.name || '';
                customerForm.querySelector('[name="contact_person"]').value = c.contact_name || '';
                customerForm.querySelector('[name="phone"]').value = c.phone || '';
                customerForm.querySelector('[name="line_id"]').value = c.line_id || '';
                customerForm.querySelector('[name="product_type"]').value = c.product_type || '';
                customerForm.querySelector('[name="province"]').value = c.province || '';
                customerForm.querySelector('[name="product_details"]').value = c.product_details || '';
                customerForm.querySelector('[name="address"]').value = c.address || '';
                customerForm.querySelector('[name="website"]').value = c.website || '';
                customerForm.querySelector('[name="note"]').value = c.note || '';

                const teamSelect = customerForm.querySelector('#followupTeamSelect');
                teamSelect.innerHTML = '<option value="">-- กรุณาเลือกทีม --</option>' + state.teams.map(t => `<option value="${t.id}">${escapeHTML(t.name)}</option>`).join('');
                teamSelect.value = c.team_id || '';

                const type = c.customer_type || 'Old';
                customerForm.querySelector(`input[name="customer_type"][value="${type}"]`).checked = true;

            } else {
                 document.getElementById('modalCompanyName').textContent = 'ไม่พบข้อมูลลูกค้า';
            }

            // START: ADDED - Calculate and display total duration
            let totalDuration = 0;
            // END: ADDED

            if (historyData.success && historyData.data.length > 0) {
                // START: ADDED - Calculate total duration
                totalDuration = historyData.data.reduce((acc, f) => {
                    return acc + (parseInt(f.contact_duration_seconds, 10) || 0);
                }, 0);
                // END: ADDED

                historyTableBody.innerHTML = historyData.data.map(f => {
                    let dateDisplay = '-';
                    if (f.followup_datetime) {
                        const date = new Date(f.followup_datetime);
                        if (!isNaN(date.getTime())) {
                            dateDisplay = date.toLocaleString('th-TH', {day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'}).replace(',', '');
                        } else {
                            dateDisplay = f.followup_datetime; // Fallback to raw string instead of 'Invalid Date'
                        }
                    }
                    return `<tr class="clickable-row" data-followup-id="${f.id}">
                        <td>${dateDisplay}</td>
                        <td>${escapeHTML(f.followup_status)}</td>
                        <td>${escapeHTML(f.staff_name)}</td>
                        <td title="${escapeHTML(f.note || '')}">${escapeHTML(f.note) || '-'}</td>
                        <td>${formatDuration(f.contact_duration_seconds)}</td>
                        <td class="text-danger fw-bold">${formatThaiDate(f.next_followup_date)}</td>
                    </tr>`;
                }).join('');
            } else {
                historyTableBody.innerHTML = '<tr><td colspan="6" class="text-center text-muted">ยังไม่มีประวัติการติดตาม</td></tr>';
            }

            // START: ADDED - Update total duration display
            if (totalDurationEl) {
                totalDurationEl.innerHTML = `<i class="fas fa-clock me-1"></i> เวลารวม: ${formatDuration(totalDuration)}`;
            }
            // END: ADDED

            if (evaluationData.success && evaluationData.data) {
                const evalData = evaluationData.data;
                const scores = [
                    parseFloat(evalData.score_billing),
                    parseFloat(evalData.score_tracking),
                    parseFloat(evalData.score_shipping_cost),
                    parseFloat(evalData.score_routing),
                    parseFloat(evalData.score_pickup),
                    parseFloat(evalData.score_claims),
                    parseFloat(evalData.score_delivery_issue)
                ].filter(s => !isNaN(s) && s > 0);
                const avgScore = scores.length > 0 ? scores.reduce((a, b) => a + b, 0) / scores.length : 0;
                const satisfaction = getSatisfactionLevel(avgScore);

                document.getElementById('followupEvalDate').textContent = new Date(evalData.evaluation_date).toLocaleDateString('th-TH');
                document.getElementById('followupEvalAvgScore').textContent = avgScore.toFixed(2);
                document.getElementById('followupEvalSatisfaction').innerHTML = `<span class="badge ${satisfaction.class}">${satisfaction.text}</span>`;

                document.getElementById('evaluationSummaryContainer').style.display = 'block';
            } else {
                document.getElementById('noEvaluationSummary').style.display = 'block';
            }

        } catch (error) {
            showToast('เกิดข้อผิดพลาดในการโหลดข้อมูลกิจกรรม', 'danger');
            historyTableBody.innerHTML = `<tr><td colspan="6" class="text-center text-danger">เกิดข้อผิดพลาด: ${error.message}</td></tr>`;
        }
    };

    const deleteCustomer = async (id) => {
        if (!confirm('คุณแน่ใจหรือไม่ว่าต้องการลบลูกค้ารายนี้และข้อมูลกิจกรรมทั้งหมด?')) return;

        try {
            const data = await apiCall(API_URLS.CUSTOMER_DELETE, {
                method: 'POST',
                body: new URLSearchParams({ customer_id: id })
            });
            if (data.success) {
                showToast('ลบข้อมูลลูกค้าสำเร็จ');
                document.dispatchEvent(new Event('customersUpdated'));
            } else {
                throw new Error(data.error || 'ลบข้อมูลไม่สำเร็จ');
            }
        } catch (error) {
            showToast(error.message, 'danger');
        }
    };

    // =================================================================
    // SECTION 7: EVALUATION & CHECKLIST FUNCTIONS
    // =================================================================
    function renderEvaluationScoreForm() {
        const container = document.getElementById('score-container');
        let html = '';

        for (const [key, label] of Object.entries(EVALUATION_TOPICS)) {
            html += `
                <div class="card shadow-sm mb-3">
                    <div class="card-body">
                        <div class="h6 mb-3">${label}</div>
                        <div class="d-flex justify-content-between align-items-center">
                            <small class="text-muted" style="flex-basis: 15%; text-align: left;">ควรปรับปรุง</small>
                            <div class="btn-group rating-group" role="group" style="flex-basis: 70%; justify-content: center;">
                                ${[1, 2, 3, 4, 5].map(score => `
                                    <input type="radio" class="btn-check" name="${key}" id="${key}-${score}" value="${score}" autocomplete="off">
                                    <label class="btn" for="${key}-${score}">${score}</label>
                                `).join('')}
                            </div>
                            <small class="text-muted" style="flex-basis: 15%; text-align: right;">ดีมาก</small>
                        </div>
                    </div>
                </div>
            `;
        }
        container.innerHTML = html;
    }

    async function openEvaluationModal(customerId) {
        elements.evaluationForm.reset();
        document.getElementById('evaluationProspectId').value = customerId;

        const customerRow = document.querySelector(`.customer-row [data-customer-id="${customerId}"]`)?.closest('.customer-row');
        const customerName = customerRow ? customerRow.querySelector('td:first-child').textContent : '...';
        elements.evaluationModal._element.querySelectorAll('.customer-name-placeholder').forEach(el => el.textContent = customerName);

        document.getElementById('evaluation-history-alert').style.display = 'none';
        elements.evaluationModal.show();

        try {
            const response = await apiCall(`${API_URLS.EVALUATION_GET}?prospect_id=${customerId}`);
            if (response.success && response.data) {
                const data = response.data;
                const evalDate = new Date(data.evaluation_date).toLocaleDateString('th-TH', { day: '2-digit', month: '2-digit', year: 'numeric' });
                document.getElementById('lastEvalDate').textContent = evalDate;
                document.getElementById('lastEvalBy').textContent = `${data.firstname || ''} ${data.lastname || ''}`.trim();
                document.getElementById('evaluation-history-alert').style.display = 'block';

                for (const key in data) {
                    if (key.startsWith('score_')) {
                        const radioToCheck = elements.evaluationForm.querySelector(`[name="${key}"][value="${data[key]}"]`);
                        if (radioToCheck) radioToCheck.checked = true;
                    } else {
                        const input = elements.evaluationForm.querySelector(`[name="${key}"]`);
                        if (input) input.value = data[key] || '';
                    }
                }
            }
        } catch (error) {
            console.error("Could not fetch last evaluation:", error);
        }
    }

    async function populateChecklistDropdown() {
        const optgroup = document.getElementById('checklistOptgroup');
        optgroup.innerHTML = '';
        try {
            const checklistData = await apiCall(API_URLS.CHECKLIST_LIST);
            if(checklistData.success && checklistData.data.length > 0) {
                checklistData.data.forEach(item => {
                    const option = document.createElement('option');
                    option.value = `เช็คลิสต์: ${item.topic}`;
                    option.textContent = item.topic;
                    optgroup.appendChild(option);
                });
            }
        } catch(error) {
            console.error("Could not populate checklist dropdown", error);
        }
    }

    async function loadCallChecklist(customerId, checkedIds = []) {
        const container = document.getElementById('callChecklistContainer');
        container.innerHTML = '<div class="text-center text-muted p-3"><div class="spinner-border spinner-border-sm"></div> กำลังโหลดเช็คลิสต์...</div>';

        try {
            const checklistData = await apiCall(API_URLS.CHECKLIST_LIST);
            if(!checklistData.success || checklistData.data.length === 0) {
                container.innerHTML = '<div class="text-center text-muted p-3">ไม่มีรายการเช็คลิสต์</div>';
                return;
            }

            const checkedIdSet = new Set(Array.isArray(checkedIds) ? checkedIds.map(Number) : []);
            const grouped = checklistData.data.reduce((acc, item) => {
                (acc[item.category] = acc[item.category] || []).push(item);
                return acc;
            }, {});

            let html = '';
            for (const category in grouped) {
                html += `<h6 class="text-primary mt-2 mb-1">${escapeHTML(category)}</h6>`;
                grouped[category].forEach(item => {
                    const idNum = Number(item.id);
                    const isChecked = checkedIdSet.has(idNum);
                    let imgSrc = item.image ? `${BASE_URL}${item.image}` : '';
                    const imageIcon = item.image ? ` <a href="#" class="view-promo-img" data-img-src="${escapeHTML(imgSrc)}" data-img-title="${escapeHTML(item.topic)}"><i class="fas fa-image text-info ms-1"></i></a>` : '';
                    const descriptionHtml = item.description ? `<div class="text-muted small ps-4">${escapeHTML(item.description)}</div>` : '';

                    html += `
                        <div class="form-check mb-2">
                            <input class="form-check-input checklist-item" type="checkbox" value="${item.id}" id="checklist-${item.id}" ${isChecked ? 'checked' : ''} data-checklist-id="${item.id}">
                            <label class="form-check-label" for="checklist-${item.id}">
                                <strong>${escapeHTML(item.topic)}</strong>${imageIcon}
                            </label>
                            ${descriptionHtml}
                        </div>`;
                });
            }
            container.innerHTML = html;
        } catch (error) {
            container.innerHTML = `<div class="text-center text-danger p-3">เกิดข้อผิดพลาดในการโหลดเช็คลิสต์: ${error.message}</div>`;
        }
    }

    async function loadChecklistManageTable() {
        const container = document.getElementById('checklistManageTableContainer');
        container.innerHTML = '<div class="text-center text-muted p-3"><div class="spinner-border spinner-border-sm"></div> กำลังโหลด...</div>';

        try {
            const data = await apiCall(API_URLS.CHECKLIST_LIST);
            if (!data.success || data.data.length === 0) {
                container.innerHTML = '<div class="text-center text-muted p-3">ไม่พบข้อมูลเช็คลิสต์</div>';
                return;
            }

            const tableHTML = `
                <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead><tr><th>หมวดหมู่</th><th>หัวข้อ</th><th>รายละเอียด</th><th>รูป</th><th>จัดการ</th></tr></thead>
                        <tbody>
                            ${data.data.map(item => {
                                let imgSrc = item.image ? `${BASE_URL}${item.image}` : '';
                                return `<tr>
                                    <td>${escapeHTML(item.category)}</td>
                                    <td>${escapeHTML(item.topic)}</td>
                                    <td>${escapeHTML(item.description)}</td>
                                    <td>${imgSrc ? `<a href="${escapeHTML(imgSrc)}" target="_blank">ดูรูป</a>` : ''}</td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-primary btn-edit-checklist" data-id="${item.id}">แก้ไข</button>
                                        <button type="button" class="btn btn-sm btn-danger btn-delete-checklist" data-id="${item.id}">ลบ</button>
                                    </td>
                                </tr>`;
                            }).join('')}
                        </tbody>
                    </table>
                </div>`;
            container.innerHTML = tableHTML;
        } catch (error) {
            container.innerHTML = `<div class="text-center text-danger p-3">เกิดข้อผิดพลาด: ${error.message}</div>`;
        }
    }

    // =================================================================
    // SECTION 8: EVENT HANDLERS
    // =================================================================
    const startTimer = () => {
        timerStartTime = Date.now();
        document.getElementById('timerStartBtn').disabled = true;
        document.getElementById('timerStopBtn').disabled = false;
        document.getElementById('submitFollowupBtn').disabled = true;

        timerInterval = setInterval(() => {
            const elapsedTime = Math.round((Date.now() - timerStartTime) / 1000);
            document.getElementById('timerDisplay').textContent = formatDuration(elapsedTime);
        }, 1000);
    };

    const stopTimer = () => {
        clearInterval(timerInterval);
        const durationInSeconds = Math.round((Date.now() - timerStartTime) / 1000);
        document.getElementById('contactDurationSeconds').value = durationInSeconds;
        document.getElementById('timerDisplay').textContent = formatDuration(durationInSeconds);

        document.getElementById('timerStartBtn').disabled = false;
        document.getElementById('timerStopBtn').disabled = true;
        document.getElementById('submitFollowupBtn').disabled = false;
    };

    const resetTimer = () => {
        if (timerInterval) {
            clearInterval(timerInterval);
        }
        timerInterval = null;
        timerStartTime = 0;
        document.getElementById('timerDisplay').textContent = '00:00';
        document.getElementById('contactDurationSeconds').value = '';
        const startBtn = document.getElementById('timerStartBtn');
        const stopBtn = document.getElementById('timerStopBtn');
        if(startBtn) startBtn.disabled = false;
        if(stopBtn) stopBtn.disabled = true;

        const submitBtn = document.getElementById('submitFollowupBtn');
        if (submitBtn) submitBtn.disabled = true; // Timer must be stopped before submitting
    };

    const updateSortIcons = (tableElement, sortBy, sortOrder) => {
        if (!tableElement) return;
        const headers = tableElement.querySelectorAll('th[data-sort-by]');
        headers.forEach(th => {
            th.classList.remove('sort-asc', 'sort-desc');
            const icon = th.querySelector('i');
            if (icon) icon.className = 'fas fa-sort'; // Reset to default

            if (th.dataset.sortBy === sortBy) {
                if (sortOrder.toUpperCase() === 'ASC') {
                    th.classList.add('sort-asc');
                    if (icon) icon.className = 'fas fa-sort-up';
                } else {
                    th.classList.add('sort-desc');
                    if (icon) icon.className = 'fas fa-sort-down';
                }
            }
        });
    };

    const initializeSortHeaders = () => {
        document.querySelectorAll('.sortable-header').forEach(header => {
            header.addEventListener('click', (e) => {
                const th = e.target.closest('th[data-sort-by]');
                if (!th) return;

                const newSortBy = th.dataset.sortBy;
                const { key, loader } = getActiveTabData();
                const currentSort = state[key];

                if (newSortBy === currentSort.sortBy) {
                    currentSort.sortOrder = currentSort.sortOrder === 'ASC' ? 'DESC' : 'ASC';
                } else {
                    currentSort.sortBy = newSortBy;
                    // START: MODIFIED - Removed 'total_contact_duration'
                    currentSort.sortOrder = ['created_at', 'latest_activity_date', 'next_followup_date'].includes(newSortBy) ? 'DESC' : 'ASC';
                    // END: MODIFIED
                }

                state[key].currentPage = 1;
                loader();
            });
        });
    };

    const handleCustomerFormSubmit = async (event, form) => {
        event.preventDefault();

        if (form.checkValidity() === false) {
            event.stopPropagation();
            form.classList.add('was-validated');
            showToast('กรุณากรอกข้อมูลที่จำเป็นให้ครบถ้วน', 'warning');
            return;
        }
        form.classList.remove('was-validated');

        const submitBtn = form.querySelector('button[type="submit"]');
        const originalBtnHTML = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> กำลังบันทึก...`;

        try {
            const data = await apiCall(API_URLS.CUSTOMER_SAVE, { method: 'POST', body: new FormData(form) });
            if (data.success) {
                showToast(data.message || 'บันทึกข้อมูลสำเร็จ');

                const modalInstance = bootstrap.Modal.getInstance(form.closest('.modal'));
                if (modalInstance && form.id === 'customerForm') { // Only hide the main customer modal
                    modalInstance.hide();
                }

                document.dispatchEvent(new Event('customersUpdated'));
            } else {
                throw new Error(data.error || 'เกิดข้อผิดพลาด');
            }
        } catch (error) {
            showToast(error.message, 'danger');
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHTML;
        }
    };

    const handleAddFollowupFormSubmit = async (event) => {
        event.preventDefault();
        const form = event.target;
        const submitBtn = form.querySelector('button[type="submit"]');
        const originalBtnHTML = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = `<span class="spinner-border spinner-border-sm"></span> Adding...`;

        try {
            const data = await apiCall(API_URLS.FOLLOWUP_SAVE, { method: 'POST', body: new FormData(form) });
            if (data.success) {
                showToast('บันทึกกิจกรรมสำเร็จ');
                resetFollowupForm();
                openFollowupModal(document.getElementById('followupCustomerId').value);
                document.dispatchEvent(new Event('customersUpdated')); // Trigger data refresh
            } else {
                throw new Error(data.error || 'เกิดข้อผิดพลาด');
            }
        } catch (error) {
            showToast(error.message, 'danger');
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHTML;
        }
    };

    const handleAddChecklistFormSubmit = async (event) => {
        event.preventDefault();
        const form = event.target;
        const submitBtn = form.querySelector('button[type="submit"]');
        const originalBtnHTML = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = `<span class="spinner-border spinner-border-sm"></span> Saving...`;

        try {
            const data = await apiCall(API_URLS.CHECKLIST_SAVE, { method: 'POST', body: new FormData(form) });
            if(data.success) {
                showToast('บันทึกเช็คลิสต์สำเร็จ');
                elements.addChecklistModal.hide();
                loadChecklistManageTable();
                populateChecklistDropdown();
            } else {
                throw new Error(data.error || 'บันทึกเช็คลิสต์ไม่สำเร็จ');
            }
        } catch(error) {
            showToast(error.message, 'danger');
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHTML;
        }
    };

    const handleEvaluationFormSubmit = async (event) => {
        event.preventDefault();
        const form = event.target;
        const submitBtn = form.querySelector('button[type="submit"]');
        const originalBtnHTML = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = `<span class="spinner-border spinner-border-sm"></span> กำลังบันทึก...`;

        try {
            const response = await apiCall(API_URLS.EVALUATION_SAVE, {
                method: 'POST',
                body: new FormData(form)
            });
            if (response.success) {
                showToast(response.message || 'บันทึกสำเร็จ');
                elements.evaluationModal.hide();
            } else {
                throw new Error(response.error || 'เกิดข้อผิดพลาด');
            }
        } catch (error) {
            showToast(error.message, 'danger');
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHTML;
        }
    };

    const handleTableClick = (event) => {
        const button = event.target.closest('button');
        if (!button) return;

        const customerId = button.closest('[data-customer-id]')?.dataset.customerId;
        if (!customerId) return;

        if (button.classList.contains('btn-evaluate-service')) {
            openEvaluationModal(customerId);
        } else if (button.classList.contains('btn-show-activity')) {
            openFollowupModal(customerId);
        } else if (button.classList.contains('btn-edit-customer')) {
            openCustomerModal(customerId);
        } else if (button.classList.contains('btn-delete-customer')) {
            deleteCustomer(customerId);
        }
    };

    const handlePaginationClick = (event, stateKey, loader) => {
        event.preventDefault();
        const page = parseInt(event.target.dataset.page, 10);
        if (page && page !== state[stateKey].currentPage) {
            state[stateKey].currentPage = page;
            loader();
        }
    };

    const resetFollowupForm = () => {
        const form = elements.addFollowupForm;
        const customerId = form.querySelector('#followupCustomerId').value;
        form.reset();
        form.querySelector('#followupId').value = '';
        form.querySelector('#followupCustomerId').value = customerId;

        resetTimer();
        document.getElementById('addFollowupFormTitle').textContent = 'เพิ่มกิจกรรมใหม่';
        const submitBtn = document.getElementById('submitFollowupBtn');
        submitBtn.innerHTML = '<i class="fas fa-plus"></i> เพิ่มกิจกรรม';
        submitBtn.classList.replace('btn-primary', 'btn-success');

        document.getElementById('cancelEditFollowupBtn').style.display = 'none';
    };

    // =================================================================
    // SECTION 9: INITIALIZATION
    // =================================================================
    function initialize() {
        // Filter Form submission listener
        const filterForm = document.getElementById('filterForm');
        if (filterForm) {
            filterForm.addEventListener('submit', (event) => {
                event.preventDefault(); // Prevent page reload
                debouncedReloadActiveTab(); // Call the search/reload function
            });
        }
        // Listener for changes in activity date filters specifically to reload main stats
        elements.activityDateFromFilter.addEventListener('change', debouncedReloadActiveTab);
        elements.activityDateToFilter.addEventListener('change', debouncedReloadActiveTab);


        elements.resetFiltersBtn.addEventListener('click', () => {
            sessionStorage.removeItem(FILTERS_STORAGE_KEY);
            document.getElementById('filterForm').reset();
            // Reset dates to default (last 7 days) after clearing
            setDefaultDateFilter();
            Object.keys(state).forEach(key => state[key].currentPage = 1);
            debouncedReloadActiveTab();
        });

        elements.exportButton.addEventListener('click', () => {
            const { key } = getActiveTabData();
            window.location.href = `../actions/export_prospect_customers.php?${getApiParams(key).toString()}`;
        });
        elements.addCustomerBtn.addEventListener('click', () => {
            openCustomerModal(null, elements.addCustomerBtn.dataset.currentUserName);
        });
        document.getElementById('addCustomerFromEmptyState').addEventListener('click', (e) => {
            e.preventDefault();
            openCustomerModal(null, elements.addCustomerBtn.dataset.currentUserName);
        });

        // Per-page listeners
        elements.allTab.perPageFilter.addEventListener('change', (e) => { state.all.itemsPerPage = parseInt(e.target.value, 10); state.all.currentPage = 1; loadAllCustomers(); });
        elements.followupTab.perPageFilter.addEventListener('change', (e) => { state.followup.itemsPerPage = parseInt(e.target.value, 10); state.followup.currentPage = 1; loadFollowupCustomers(); });
        elements.noActivityTab.perPageFilter.addEventListener('change', (e) => { state.no_activity.itemsPerPage = parseInt(e.target.value, 10); state.no_activity.currentPage = 1; loadNoActivityCustomers(); });

        // Pagination listeners
        elements.allTab.paginationNav.addEventListener('click', (e) => handlePaginationClick(e, 'all', loadAllCustomers));
        elements.followupTab.paginationNav.addEventListener('click', (e) => handlePaginationClick(e, 'followup', loadFollowupCustomers));
        elements.noActivityTab.paginationNav.addEventListener('click', (e) => handlePaginationClick(e, 'no_activity', loadNoActivityCustomers));

        // Tab listener
        document.querySelectorAll('#prospectTabs .nav-link').forEach(tab => tab.addEventListener('shown.bs.tab', () => getActiveTabData().loader()));

        // Custom event listener for data updates (e.g., after saving/deleting)
        document.addEventListener('customersUpdated', () => {
             getActiveTabData().loader(); // Reload current tab data
             loadMainStats(); // Also reload main stats as totals might change
             loadFollowupStats(false); // Reload bell count
        });

        // Form submission listeners
        elements.customerForm.addEventListener('submit', (e) => handleCustomerFormSubmit(e, elements.customerForm));
        elements.followupCustomerForm.addEventListener('submit', (e) => handleCustomerFormSubmit(e, elements.followupCustomerForm));
        elements.addFollowupForm.addEventListener('submit', handleAddFollowupFormSubmit);
        elements.addChecklistForm.addEventListener('submit', handleAddChecklistFormSubmit);
        elements.evaluationForm.addEventListener('submit', handleEvaluationFormSubmit);

        // Table action listener (Event Delegation)
        elements.allTab.tableBody.addEventListener('click', handleTableClick);
        elements.followupTab.tableBody.addEventListener('click', handleTableClick);
        elements.noActivityTab.tableBody.addEventListener('click', handleTableClick);

        // Checklist related listeners
        elements.manageChecklistModalEl.addEventListener('show.bs.modal', loadChecklistManageTable);
        elements.addChecklistModalEl.addEventListener('hidden.bs.modal', () => {
            elements.addChecklistForm.reset();
            document.getElementById('checklistId').value = '';
            document.getElementById('currentImagePreview').innerHTML = '';
            document.getElementById('addChecklistModalLabel').textContent = 'เพิ่มเช็คลิสต์หัวข้อที่ต้องคุย';
        });

        document.getElementById('checklistManageTableContainer').addEventListener('click', async (e) => {
            const editBtn = e.target.closest('.btn-edit-checklist');
            const deleteBtn = e.target.closest('.btn-delete-checklist');

            if (editBtn) {
                const id = editBtn.dataset.id;
                try {
                    // Fetch specific item data, use cache busting param `_`
                    const data = await apiCall(`${API_URLS.CHECKLIST_LIST}?id=${id}&_=${Date.now()}`);
                    if (data.success && data.data) {
                         // API might return array even for single ID, handle both cases
                        const item = Array.isArray(data.data) ? data.data[0] : data.data;
                        if (!item) throw new Error('Checklist item not found or data is empty.'); // Check if item exists

                        document.getElementById('checklistId').value = item.id || '';
                        elements.addChecklistForm.querySelector('[name="category"]').value = item.category || '';
                        elements.addChecklistForm.querySelector('[name="topic"]').value = item.topic || '';
                        elements.addChecklistForm.querySelector('[name="description"]').value = item.description || '';
                        document.getElementById('addChecklistModalLabel').textContent = 'แก้ไขเช็คลิสต์';
                        // Handle image preview path correctly
                        if(item.image) {
                             let imgSrc = item.image;
                             // Prepend BASE_URL if it's a relative path
                             if (imgSrc && !/^https?:\/\//.test(imgSrc) && imgSrc[0] !== '/') {
                                 imgSrc = BASE_URL + imgSrc;
                             }
                             document.getElementById('currentImagePreview').innerHTML = `<p class="mb-1">รูปปัจจุบัน: <a href="${imgSrc}" target="_blank">ดูรูป</a></p>`;
                         } else {
                             document.getElementById('currentImagePreview').innerHTML = '';
                         }
                        const manageModal = bootstrap.Modal.getInstance(elements.manageChecklistModalEl);
                        if (manageModal) { manageModal.hide(); } // Hide manage modal first
                         // Show add/edit modal after a short delay for smooth transition
                        setTimeout(() => { elements.addChecklistModal.show(); }, 200);
                    } else { throw new Error(data.error || 'Checklist item not found'); }
                } catch(error) { showToast('ไม่สามารถโหลดข้อมูลเช็คลิสต์เพื่อแก้ไขได้: ' + error.message, 'danger'); }

            } else if (deleteBtn) {
                const id = deleteBtn.dataset.id;
                if (confirm('ยืนยันการลบเช็คลิสต์นี้?')) {
                    try {
                        const result = await apiCall(API_URLS.CHECKLIST_DELETE, { method: 'POST', body: new URLSearchParams({ id }) });
                        if(result.success) {
                            showToast('ลบเช็คลิสต์สำเร็จ');
                            loadChecklistManageTable(); // Refresh the management table
                            populateChecklistDropdown(); // Refresh dropdown in followup modal
                        } else throw new Error(result.error);
                    } catch (error) {
                        showToast(error.message, 'danger');
                    }
                }
            }
        });

        // Listener for viewing promo image from checklist
        document.body.addEventListener('click', (e) => {
            const promoLink = e.target.closest('.view-promo-img');
            if (promoLink) {
                e.preventDefault();
                document.getElementById('promoImgModalImg').src = promoLink.dataset.imgSrc;
                document.getElementById('promoImgModalLabel').textContent = promoLink.dataset.imgTitle;
                elements.promoImgModal.show();
            }
        });

        // Listener for checklist item changes in followup modal
        document.getElementById('callChecklistContainer').addEventListener('change', async (e) => {
            if (!e.target.classList.contains('checklist-item')) {
                return;
            }
            const customerId = document.getElementById('followupCustomerId').value;
            const checklistId = e.target.dataset.checklistId;
            const isChecked = e.target.checked;
            try {
                const response = await apiCall(API_URLS.CUSTOMER_CHECKLIST_SAVE, {
                    method: 'POST',
                    body: new URLSearchParams({
                        customer_id: customerId,
                        checklist_id: checklistId,
                        is_checked: isChecked ? 1 : 0
                    })
                });
                // Optional: Show subtle feedback on success?
                if (!response.success) {
                    throw new Error(response.error || 'API reported a failure.');
                }
            } catch (error) {
                console.error('Failed to save checklist state:', error);
                showToast('ไม่สามารถบันทึกสถานะเช็คลิสต์ได้', 'danger');
                e.target.checked = !isChecked; // Revert checkbox state on error
            }
        });

        // Listener for button to open evaluation modal from followup modal
        document.getElementById('openEvaluationFromFollowupBtn').addEventListener('click', (e) => {
            const customerId = e.target.dataset.customerId;
            if (customerId) {
                elements.followupModal.hide();
                setTimeout(() => {
                    openEvaluationModal(customerId);
                }, 150); // Delay slightly for modal transition
            }
        });

        // Listener to cancel followup edit
        document.getElementById('cancelEditFollowupBtn').addEventListener('click', resetFollowupForm);

        // Listener to open activity detail modal from history table row click
        document.getElementById('followupTable').addEventListener('click', (e) => {
            const row = e.target.closest('tr.clickable-row');
            if (!row) return;
            const followupId = row.dataset.followupId;
            openActivityDetailModal(followupId);
        });

        // Timer buttons
        document.getElementById('timerStartBtn').addEventListener('click', startTimer);
        document.getElementById('timerStopBtn').addEventListener('click', stopTimer);

        // Auto-start timer when followup modal is shown and reset on hidden
        elements.followupModal._element.addEventListener('shown.bs.modal', startTimer);
        elements.followupModal._element.addEventListener('hidden.bs.modal', resetTimer);

        // --- Initialization Sequence ---
        initializeSortHeaders();
        loadFilters(); // Load saved filters first
        renderEvaluationScoreForm(); // Prepare evaluation modal structure

        // Load dynamic filters (teams, contacts) and then initial data
        loadDynamicFilters()
            .then(() => {
                loadAllCustomers(); // Load initial data for the default tab ('all')
                loadFollowupStats(false); // Load bell count initially without updating full dashboard

                // Poll for followup stats updates (bell icon) every 2 minutes
                setInterval(() => {
                    console.log('Polling for follow-up updates...');
                    const isFollowupTabActive = document.querySelector('#followup-tab')?.classList.contains('active');
                    loadFollowupStats(isFollowupTabActive); // Update full dashboard only if tab is active
                }, 120000); // 120000ms = 2 minutes
            })
            .catch(error => {
                console.error("Initialization failed:", error);
                showToast('ไม่สามารถโหลดข้อมูลเริ่มต้นที่จำเป็นได้ โปรดรีเฟรชหน้าเว็บ', 'danger');
                // Display empty state for all tabs on critical init failure
                elements.allTab.loadingRow.style.display = 'none';
                elements.allTab.emptyRow.style.display = '';
                elements.followupTab.loadingRow.style.display = 'none';
                elements.followupTab.emptyRow.style.display = '';
                elements.noActivityTab.loadingRow.style.display = 'none';
                elements.noActivityTab.emptyRow.style.display = '';
            });
    }

    // Run initialization
    initialize();
});
</script>
</body>
</html>

