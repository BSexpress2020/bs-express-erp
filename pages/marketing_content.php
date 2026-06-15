<?php
// pages/marketing_content.php
require_once __DIR__ . '/../includes/functions.php';

// *** START: TOAST NOTIFICATION ***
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
// *** END: TOAST NOTIFICATION ***

requireLogin();
$page_title = "ตารางแผนงานคอนเทนต์ (Content Plan)";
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
    
    <!-- Flatpickr CSS (สำหรับ Date Picker) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        body { background-color: #f8f9fa; }
        .stat-card {
            border-left-width: 4px;
            border-left-style: solid;
            transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
            padding: 0.8rem;
            min-height: 80px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        .stat-card:hover { transform: translateY(-3px); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .stat-card .card-title { font-size: 0.9rem; color: #6c757d; font-weight: bold; text-transform: uppercase; margin-bottom: 0.5rem; }
        .stat-card .card-text { font-size: 1.8rem; font-weight: bold; color: #212529; }
        
        .table thead th { 
            vertical-align: middle; 
            background: #e9ecef; 
            font-weight: bold; 
            border-bottom: 2px solid #dee2e6; 
            white-space: nowrap;
        }
        /* เพิ่ม cursor pointer ให้รู้ว่ากดเรียงได้ */
        .table thead th.sortable {
            cursor: pointer;
            transition: background-color 0.2s;
        }
        .table thead th.sortable:hover {
            background-color: #dee2e6;
        }

        .table tbody td { vertical-align: middle; padding: 0.75rem; }
        .table-hover tbody tr:hover { background-color: #f1f3f5; }
        
        .badge-video { background-color: #dc3545; color: white; } /* YouTube Red */
        .badge-post { background-color: #0d6efd; color: white; } /* Facebook Blue */
        .badge-short { background-color: #6f42c1; color: white; } /* TikTok/Shorts Purple */
        
        /* Status Badges */
        .content-status-done { color: white; background-color: #198754; } /* Green */
        .content-status-not-started { color: white; background-color: #6c757d; } /* Grey */
        .content-status-todo { color: #000; background-color: #ffc107; } /* Yellow */

        .loading-state, .empty-state { text-align: center; padding: 3rem; color: #6c757d; }
        .pagination-controls { display: flex; justify-content: space-between; align-items: center; padding: 1rem; flex-wrap: wrap; gap: 1rem; }
        
        .avatar-circle {
            width: 30px;
            height: 30px;
            background-color: #e9ecef;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            color: #495057;
            font-weight: bold;
            margin-right: 5px;
        }

        /* Nav Pills Custom */
        .nav-pills .nav-link {
            color: #495057;
            background-color: #fff;
            border: 1px solid #dee2e6;
            margin-right: 0.5rem;
        }
        .nav-pills .nav-link.active {
            background-color: #0d6efd;
            color: #fff;
            border-color: #0d6efd;
        }
        .nav-pills .nav-link.active-warning {
            background-color: #6f42c1; /* Purple for Review */
            color: #fff;
            border-color: #6f42c1;
        }

        /* Animation: Bell Shake */
        @keyframes bell-shake {
            0% { transform: rotate(0); }
            15% { transform: rotate(15deg); }
            30% { transform: rotate(-15deg); }
            45% { transform: rotate(10deg); }
            60% { transform: rotate(-10deg); }
            75% { transform: rotate(5deg); }
            85% { transform: rotate(-5deg); }
            100% { transform: rotate(0); }
        }
        .animate-shake {
            animation: bell-shake 2s infinite;
            display: inline-block;
            transform-origin: top center;
        }
        
        /* Highlight hover on view trigger */
        .view-trigger:hover {
            text-decoration: underline;
            color: #0a58ca !important;
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/_navbar.php'; ?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2"><i class="fas fa-clapperboard text-primary"></i> <?php echo htmlspecialchars($page_title); ?></h1>
        <div class="btn-toolbar mb-2 mb-md-0">
            <div class="btn-group me-2">
                <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#importModal">
                    <i class="fas fa-file-import"></i> นำเข้า Excel
                </button>
                <button type="button" id="exportBtn" class="btn btn-outline-success">
                    <i class="fas fa-file-excel"></i> ส่งออก Excel
                </button>
            </div>
            <button type="button" id="addContentBtn" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#contentModal">
                <i class="fas fa-plus-circle"></i> เพิ่มคอนเทนต์ใหม่
            </button>
        </div>
    </div>

    <!-- Dashboard Cards -->
    <div class="row mb-4" id="stats-dashboard">
         <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card" style="border-left-color: #0d6efd;">
                <div class="d-flex justify-content-between align-items-center">
                    <div><div class="card-title">คอนเทนต์ทั้งหมด</div><div class="card-text" id="statTotal">0</div></div>
                    <i class="fas fa-layer-group fa-3x text-light" style="color: #dee2e6 !important;"></i>
                </div>
            </div>
         </div>
         <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card" style="border-left-color: #dc3545;">
                <div class="d-flex justify-content-between align-items-center">
                    <div><div class="card-title">วิดีโอ (Video)</div><div class="card-text text-danger" id="statVideo">0</div></div>
                    <i class="fas fa-video fa-3x text-light" style="color: #f8d7da !important;"></i>
                </div>
            </div>
         </div>
         <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card" style="border-left-color: #198754;">
                <div class="d-flex justify-content-between align-items-center">
                    <div><div class="card-title">โพสต์ (Post)</div><div class="card-text text-success" id="statPost">0</div></div>
                    <i class="fas fa-image fa-3x text-light" style="color: #d1e7dd !important;"></i>
                </div>
            </div>
         </div>
         <div class="col-xl-3 col-md-6 mb-3">
            <div class="stat-card" style="border-left-color: #6f42c1;">
                <div class="d-flex justify-content-between align-items-center">
                    <div><div class="card-title">Shot วิดีโอ (Shorts)</div><div class="card-text" style="color: #6f42c1;" id="statShort">0</div></div>
                    <i class="fas fa-mobile-alt fa-3x text-light" style="color: #e2d9f3 !important;"></i>
                </div>
            </div>
         </div>
    </div>

    <!-- TABS Navigation -->
    <ul class="nav nav-pills mb-3" id="pills-tab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tab-all" data-tab-type="all" type="button">
                <i class="fas fa-list me-1"></i> รายการทั้งหมด
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-todo" data-tab-type="todo" type="button">
                <i class="fas fa-clock me-1"></i> ที่ต้องทำเร็วๆนี้
            </button>
        </li>
        <li class="nav-item position-relative" role="presentation">
            <!-- Review Tab with Shaking Bell Badge -->
            <button class="nav-link" id="tab-review" data-tab-type="review" type="button">
                <i class="fas fa-clipboard-check me-1"></i> แจ้งเตือนรอสรุปผล (7 วัน+)
            </button>
            <span id="reviewNotification" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger border border-light" style="display: none; z-index: 10;">
                <i class="fas fa-bell animate-shake me-1"></i>
                <span id="reviewCountNum">0</span>
                <span class="visually-hidden">unread alerts</span>
            </span>
        </li>
    </ul>

    <!-- Filters -->
    <div class="card mb-3 shadow-sm border-0">
        <div class="card-body bg-white rounded">
            <form id="filterForm">
                <input type="hidden" id="currentTab" value="all">
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label text-muted small">ค้นหา</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                            <input type="text" id="searchInput" name="search" class="form-control border-start-0" placeholder="หัวข้อ, ผู้รับผิดชอบ...">
                        </div>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small">ประเภท</label>
                        <select class="form-select" id="typeFilter" name="content_type">
                            <option value="">ทั้งหมด</option>
                            <option value="video">วิดีโอ (Video)</option>
                            <option value="post">โพสต์ (Post)</option>
                            <option value="short">Shot วิดีโอ (Shorts)</option>
                        </select>
                    </div>
                    <!-- Platform Filter -->
                    <div class="col-md-2">
                        <label class="form-label text-muted small">แพลตฟอร์ม</label>
                        <select class="form-select" id="platformFilter" name="platform">
                            <option value="">ทั้งหมด</option>
                            <option value="Facebook">Facebook</option>
                            <option value="TikTok">TikTok</option>
                            <option value="Instagram">Instagram</option>
                            <option value="Reels">Reels</option>
                            <option value="YouTube">YouTube</option>
                            <option value="Line">Line OA</option>
                        </select>
                    </div>
                    
                    <div class="col-md-3">
                         <div class="d-flex justify-content-between align-items-center mb-1">
                             <label class="form-label text-muted small mb-0">ช่วงวันที่เผยแพร่</label>
                             <div class="btn-group" role="group">
                                 <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 date-preset" data-range="today" style="font-size: 0.7rem;">วันนี้</button>
                                 <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 date-preset" data-range="week" style="font-size: 0.7rem;">สัปดาห์</button>
                                 <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-1 date-preset" data-range="month" style="font-size: 0.7rem;">เดือน</button>
                             </div>
                         </div>
                         <div class="input-group">
                            <input type="text" id="dateFromFilter" name="date_from" class="form-control datepicker" placeholder="เริ่ม">
                            <span class="input-group-text px-1">-</span>
                            <input type="text" id="dateToFilter" name="date_to" class="form-control datepicker" placeholder="สิ้นสุด">
                         </div>
                    </div>
                    
                    <!-- Hidden Status Filter -->
                    <input type="hidden" name="status" id="statusFilter" value="">

                    <div class="col-md-2">
                         <div class="d-grid gap-1 d-md-flex">
                            <button type="submit" class="btn btn-primary flex-grow-1"><i class="fas fa-search"></i></button>
                            <button type="button" id="resetFiltersBtn" class="btn btn-outline-secondary"><i class="fas fa-redo"></i></button>
                         </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Content Table -->
    <div class="card shadow-sm border-0">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="contentTable">
                    <thead>
                        <tr>
                            <!-- เพิ่ม class sortable และ data-sort-by ให้กับหัวตารางที่ต้องการเรียง -->
                            <th width="12%" data-sort-by="publish_date" class="sortable">
                                วันที่โพสต์ <i class="fas fa-sort text-muted small ms-1"></i>
                            </th>
                            <th width="8%" data-sort-by="content_type" class="sortable text-center">
                                ประเภท <i class="fas fa-sort text-muted small ms-1"></i>
                            </th>
                            <th width="8%" data-sort-by="platform" class="sortable text-center">
                                แพลตฟอร์ม <i class="fas fa-sort text-muted small ms-1"></i>
                            </th>
                            <th width="20%" data-sort-by="topic" class="sortable">
                                หัวข้อ (Topic) <i class="fas fa-sort text-muted small ms-1"></i>
                            </th>
                            <th width="12%" data-sort-by="content_category" class="sortable">
                                หมวดหมู่ <i class="fas fa-sort text-muted small ms-1"></i>
                            </th>
                            <th width="15%" data-sort-by="responsible_person" class="sortable">
                                ผู้รับผิดชอบ <i class="fas fa-sort text-muted small ms-1"></i>
                            </th>
                            <th width="15%">กิจกรรม / เนื้อหา</th>
                            <th width="10%" data-sort-by="status" class="sortable text-center">
                                สถานะ <i class="fas fa-sort text-muted small ms-1"></i>
                            </th>
                            <th width="10%" class="text-center">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr id="loadingRow"><td colspan="9"><div class="loading-state"><div class="spinner-border text-primary"></div><p class="mt-2 text-muted">กำลังโหลดข้อมูล...</p></div></td></tr>
                        <tr id="emptyRow" style="display: none;"><td colspan="9"><div class="empty-state"><i class="fas fa-file-circle-xmark fa-3x mb-3 text-muted"></i><h4>ไม่พบข้อมูลคอนเทนต์</h4><p>เริ่มวางแผนโดยการ <a href="#" data-bs-toggle="modal" data-bs-target="#contentModal">เพิ่มคอนเทนต์ใหม่</a></p></div></td></tr>
                    </tbody>
                </table>
            </div>
            
            <div class="pagination-controls border-top">
                <div class="d-flex align-items-center">
                    <label class="form-label me-2 mb-0 text-muted small">แสดง</label>
                    <select id="perPageFilter" class="form-select form-select-sm" style="width: 70px;">
                        <option value="20">20</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                    <span class="ms-2 text-muted small" id="paginationSummary"></span>
                </div>
                <nav id="paginationNav"><ul class="pagination pagination-sm mb-0"></ul></nav>
            </div>
        </div>
    </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal fade" id="contentModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form id="contentForm" class="needs-validation" novalidate enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title" id="contentModalTitle"><i class="fas fa-edit me-2"></i> จัดการคอนเทนต์</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="max-height: calc(90vh - 120px); overflow-y: auto; overflow-x: hidden;">
                    <input type="hidden" name="id" id="contentId">
                    
                    <div class="row g-3">
                        <!-- 1. เลือกประเภท -->
                        <div class="col-12">
                            <label class="form-label fw-bold">ประเภทคอนเทนต์ <span class="text-danger">*</span></label>
                            <div class="d-flex gap-3 p-2 border rounded bg-light flex-wrap">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="content_type" id="typeVideo" value="video" required>
                                    <label class="form-check-label" for="typeVideo"><i class="fas fa-video text-danger me-1"></i> วิดีโอ</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="content_type" id="typePost" value="post">
                                    <label class="form-check-label" for="typePost"><i class="fas fa-image text-success me-1"></i> โพสต์</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="content_type" id="typeShort" value="short">
                                    <label class="form-check-label" for="typeShort"><i class="fas fa-mobile-alt text-purple me-1" style="color: #6f42c1;"></i> Shot วิดีโอ</label>
                                </div>
                            </div>
                        </div>

                        <!-- 2. วันที่โพสต์ -->
                        <div class="col-md-6">
                            <label for="publish_date" class="form-label fw-bold">วันที่ เดือน ปี ที่โพสต์ <span class="text-danger">*</span></label>
                            <input type="text" class="form-control datepicker" id="publish_date" name="publish_date" required placeholder="วว/ดด/ปปปป">
                        </div>

                        <!-- หมวดหมู่เนื้อหา -->
                        <div class="col-md-6">
                            <label for="content_category" class="form-label fw-bold">หมวดหมู่เนื้อหา (Content Category)</label>
                            <input type="text" class="form-control" id="content_category" name="content_category" placeholder="เช่น โปรโมชั่น, ให้ความรู้, บันเทิง" list="categoryList">
                            <datalist id="categoryList">
                                <option value="โปรโมชั่น (Promotion)">
                                <option value="ให้ความรู้ (Educational)">
                                <option value="บันเทิง (Entertainment)">
                                <option value="รีวิวสินค้า (Review)">
                                <option value="กิจกรรม (Activity)">
                            </datalist>
                        </div>

                        <!-- 3. หัวข้อ -->
                        <div class="col-12">
                            <label for="topic" class="form-label fw-bold">หัวข้อหลัก (Topic) <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="topic" name="topic" placeholder="เช่น โปรโมชั่นเดือนมิถุนายน, คลิปแนะนำสินค้า A" required>
                        </div>

                        <!-- 4. กิจกรรม / เนื้อหา -->
                        <div class="col-12">
                            <label for="content_detail" class="form-label fw-bold">กิจกรรม / รายละเอียดเนื้อหา</label>
                            <textarea class="form-control" id="content_detail" name="content_detail" rows="3" placeholder="รายละเอียดของคอนเทนต์, แคปชั่น, หรือสคริปต์วิดีโอ..."></textarea>
                        </div>

                        <!-- แนบลิงก์ -->
                        <div class="col-12">
                            <label for="content_link" class="form-label fw-bold">แนบลิงก์ (Link URL)</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-link"></i></span>
                                <input type="url" class="form-control" id="content_link" name="content_link" placeholder="https://example.com/...">
                            </div>
                        </div>

                        <!-- อัปโหลดวิดีโอ -->
                        <div class="col-12">
                            <label for="video_file" class="form-label fw-bold">อัปโหลดวิดีโอ / แนบไฟล์</label>
                            <input type="file" class="form-control" id="video_file" name="video_file" accept="video/*,image/*">
                            <div class="form-text text-muted">รองรับไฟล์วิดีโอ หรือรูปภาพ (ขนาดแนะนำไม่เกิน 20MB)</div>
                            <div id="currentMediaDisplay" class="mt-2 p-2 border rounded bg-light" style="display: none;">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-file-alt text-primary me-2"></i>
                                    <div>
                                        <small class="d-block text-muted">ไฟล์ปัจจุบัน:</small>
                                        <a href="#" target="_blank" id="currentMediaLink" class="text-decoration-none fw-bold text-break">ดูไฟล์แนบ</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- ผู้รับผิดชอบ -->
                        <div class="col-md-6">
                            <label for="responsible_person" class="form-label fw-bold">ผู้รับผิดชอบ (Owner)</label>
                            <input type="text" class="form-control" id="responsible_person" name="responsible_person" placeholder="ระบุชื่อผู้รับผิดชอบ" value="<?php echo htmlspecialchars($currentUserName); ?>">
                        </div>
                        
                        <!-- Platform -->
                        <div class="col-md-3">
                            <label for="platform" class="form-label text-muted small">แพลตฟอร์ม</label>
                            <select class="form-select" name="platform" id="platform">
                                <option value="">-- เลือก --</option>
                                <option value="Facebook">Facebook</option>
                                <option value="TikTok">TikTok</option>
                                <option value="Instagram">Instagram</option>
                                <option value="Reels">Reels</option>
                                <option value="YouTube">YouTube</option>
                                <option value="Line">Line OA</option>
                            </select>
                        </div>
                        
                        <!-- Status -->
                        <div class="col-md-3">
                            <label for="status" class="form-label text-muted small">สถานะ</label>
                            <select class="form-select" name="status" id="status">
                                <option value="done">ทำแล้ว</option>
                                <option value="not_started">ยังไม่ได้ทำ</option>
                                <option value="todo">ที่ต้องทำ</option>
                            </select>
                        </div>

                        <!-- ผลลัพธ์ (Performance) Section -->
                        <div class="col-12 mt-4 p-3 border rounded bg-light-subtle">
                            <h6 class="border-bottom pb-2 mb-3 text-purple" style="color: #6f42c1;"><i class="fas fa-chart-line me-2"></i>บันทึกผลลัพธ์ (หลังเผยแพร่)</h6>
                            <div class="row g-2">
                                <div class="col-6 col-md-4">
                                    <label class="form-label small fw-bold">ยอดติดตาม (Followers)</label>
                                    <input type="number" class="form-control form-control-sm" name="metric_followers" min="0" placeholder="0">
                                </div>
                                <div class="col-6 col-md-4">
                                    <label class="form-label small fw-bold">ยอดคนดู (Views)</label>
                                    <input type="number" class="form-control form-control-sm" name="metric_views" min="0" placeholder="0">
                                </div>
                                <div class="col-6 col-md-4">
                                    <label class="form-label small fw-bold">ยอดคอมเมนต์ (Comments)</label>
                                    <input type="number" class="form-control form-control-sm" name="metric_comments" min="0" placeholder="0">
                                </div>
                                <div class="col-6 col-md-4">
                                    <label class="form-label small fw-bold">ยอดกดบันทึก (Saves)</label>
                                    <input type="number" class="form-control form-control-sm" name="metric_saves" min="0" placeholder="0">
                                </div>
                                <div class="col-6 col-md-4">
                                    <label class="form-label small fw-bold">ยอดคนกดไลค์ (Likes)</label>
                                    <input type="number" class="form-control form-control-sm" name="metric_likes" min="0" placeholder="0">
                                </div>
                                <div class="col-6 col-md-4">
                                    <label class="form-label small fw-bold">ยอดแชร์ (Shares)</label>
                                    <input type="number" class="form-control form-control-sm" name="metric_shares" min="0" placeholder="0">
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-1"></i> บันทึกข้อมูล</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- View Modal (หน้าต่างดูรายละเอียดแบบอ่านง่าย) -->
<div class="modal fade" id="viewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light">
                <h5 class="modal-title text-secondary"><i class="fas fa-eye me-2"></i> รายละเอียดคอนเทนต์</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <!-- Header Section -->
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <div>
                        <span id="viewPlatformBadge" class="me-2"></span>
                        <span id="viewTypeBadge" class="me-2"></span>
                        <span id="viewDate" class="text-muted small"><i class="far fa-calendar-alt me-1"></i> -</span>
                    </div>
                    <div id="viewStatusBadge"></div>
                </div>

                <!-- Topic -->
                <h3 id="viewTopic" class="fw-bold text-dark mb-3">Loading...</h3>

                <!-- Info Grid -->
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <div class="p-3 bg-light rounded h-100 border">
                            <label class="small text-muted fw-bold text-uppercase">หมวดหมู่</label>
                            <div id="viewCategory" class="fw-bold text-dark">-</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="p-3 bg-light rounded h-100 border">
                            <label class="small text-muted fw-bold text-uppercase">ผู้รับผิดชอบ</label>
                            <div class="d-flex align-items-center mt-1">
                                <span id="viewOwnerAvatar" class="avatar-circle me-2 bg-secondary text-white">?</span>
                                <span id="viewOwner" class="fw-bold">-</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Content Detail -->
                <div class="mb-4">
                    <label class="small text-muted fw-bold text-uppercase mb-2">รายละเอียด / กิจกรรม</label>
                    <div class="p-3 bg-white border rounded text-secondary" style="min-height: 80px; white-space: pre-line;" id="viewDetail">
                        -
                    </div>
                </div>

                <!-- Link & Media -->
                <div class="row g-3 mb-4">
                    <div class="col-md-12" id="viewLinkSection" style="display: none;">
                        <label class="small text-muted fw-bold text-uppercase">ลิงก์แนบ</label>
                        <div><a href="#" target="_blank" id="viewLink" class="text-primary text-decoration-none text-truncate d-block"><i class="fas fa-external-link-alt me-1"></i> เปิดลิงก์</a></div>
                    </div>
                    <div class="col-md-12" id="viewMediaSection" style="display: none;">
                        <label class="small text-muted fw-bold text-uppercase">ไฟล์แนบ</label>
                        <div class="p-2 border rounded bg-light d-flex align-items-center">
                            <i class="fas fa-file-download text-success me-3 fa-lg"></i>
                            <a href="#" target="_blank" id="viewMedia" class="text-dark fw-bold text-decoration-none">ดาวน์โหลดไฟล์</a>
                        </div>
                    </div>
                </div>

                <!-- Metrics Section (Performance) -->
                <div class="p-3 bg-light-subtle border rounded" style="background-color: #f8f9fa;">
                    <h6 class="text-muted small fw-bold text-uppercase mb-3"><i class="fas fa-chart-bar me-1"></i> ผลลัพธ์หลังเผยแพร่</h6>
                    <div class="row g-2 text-center">
                        <div class="col-4 col-sm-2">
                            <div class="p-2 bg-white rounded shadow-sm border">
                                <div class="small text-muted" style="font-size: 0.7rem;">VIEWS</div>
                                <div id="viewMetricViews" class="fw-bold text-dark">0</div>
                            </div>
                        </div>
                        <div class="col-4 col-sm-2">
                            <div class="p-2 bg-white rounded shadow-sm border">
                                <div class="small text-muted" style="font-size: 0.7rem;">LIKES</div>
                                <div id="viewMetricLikes" class="fw-bold text-success">0</div>
                            </div>
                        </div>
                        <div class="col-4 col-sm-2">
                            <div class="p-2 bg-white rounded shadow-sm border">
                                <div class="small text-muted" style="font-size: 0.7rem;">COMMENTS</div>
                                <div id="viewMetricComments" class="fw-bold text-info">0</div>
                            </div>
                        </div>
                        <div class="col-4 col-sm-2">
                            <div class="p-2 bg-white rounded shadow-sm border">
                                <div class="small text-muted" style="font-size: 0.7rem;">SHARES</div>
                                <div id="viewMetricShares" class="fw-bold text-primary">0</div>
                            </div>
                        </div>
                        <div class="col-4 col-sm-2">
                            <div class="p-2 bg-white rounded shadow-sm border">
                                <div class="small text-muted" style="font-size: 0.7rem;">SAVES</div>
                                <div id="viewMetricSaves" class="fw-bold text-warning">0</div>
                            </div>
                        </div>
                        <div class="col-4 col-sm-2">
                            <div class="p-2 bg-white rounded shadow-sm border">
                                <div class="small text-muted" style="font-size: 0.7rem;">FOLLOWERS</div>
                                <div id="viewMetricFollowers" class="fw-bold text-dark">0</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ปิด</button>
                <button type="button" class="btn btn-primary" id="btnEditFromView"><i class="fas fa-pen me-1"></i> แก้ไขข้อมูล</button>
            </div>
        </div>
    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="importForm" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-file-import text-success me-2"></i>นำเข้าข้อมูลจาก Excel</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small">
                        <i class="fas fa-info-circle"></i> กรุณาใช้ไฟล์ Excel (.xlsx) ตามรูปแบบที่กำหนด <br>
                        <a href="<?php echo BASE_URL; ?>api/marketing_content_template.php" target="_blank" class="alert-link fw-bold"><i class="fas fa-download"></i> ดาวน์โหลดแบบฟอร์ม Excel ตัวอย่าง</a>
                    </div>
                    <div class="mb-3">
                        <label for="importFile" class="form-label">เลือกไฟล์ Excel (.xlsx)</label>
                        <input type="file" class="form-control" id="importFile" name="import_file" accept=".xlsx" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-success">นำเข้าข้อมูล</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="toast-container position-fixed top-0 end-0 p-3"></div>

<?php if ($toast_notification): ?>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        showToast('<?php echo addslashes($toast_notification['message']); ?>', '<?php echo addslashes($toast_notification['type']); ?>');
    });
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/_footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://npmcdn.com/flatpickr/dist/l10n/th.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- CONSTANTS ---
    const API_URLS = {
        LIST: '../api/marketing_content_list.php',
        SAVE: '../api/marketing_content_save.php',
        DELETE: '../api/marketing_content_delete.php',
        GET: '../api/marketing_content_get.php',
        STATS: '../api/marketing_content_stats.php',
        EXPORT: '../api/marketing_content_export.php',
        IMPORT: '../api/marketing_content_import.php'
    };
    
    // --- STATE ---
    const state = {
        currentPage: 1,
        itemsPerPage: 20,
        totalRecords: 0,
        sortBy: 'publish_date',
        sortOrder: 'DESC',
        currentTab: 'all' 
    };

    // --- ELEMENTS (SAFE INIT) ---
    const contentModalEl = document.getElementById('contentModal');
    const importModalEl = document.getElementById('importModal');

    const els = {
        filterForm: document.getElementById('filterForm'),
        tableBody: document.querySelector('#contentTable tbody'),
        loadingRow: document.getElementById('loadingRow'),
        emptyRow: document.getElementById('emptyRow'),
        paginationNav: document.getElementById('paginationNav'),
        paginationSummary: document.getElementById('paginationSummary'),
        // Safe check before Bootstrap Modal Init
        contentModal: contentModalEl ? new bootstrap.Modal(contentModalEl) : null,
        contentForm: document.getElementById('contentForm'),
        importModal: importModalEl ? new bootstrap.Modal(importModalEl) : null,
        importForm: document.getElementById('importForm'),
        tabAll: document.getElementById('tab-all'),
        tabTodo: document.getElementById('tab-todo'),
        tabReview: document.getElementById('tab-review'),
        statusFilter: document.getElementById('statusFilter'),
        reviewNotification: document.getElementById('reviewNotification'),
        reviewCountNum: document.getElementById('reviewCountNum')
    };

    // --- INITIALIZE FLATPICKR ---
    const fpConfig = {
        locale: "th",
        dateFormat: "Y-m-d", 
        altInput: true,
        altFormat: "d/m/Y",
        allowInput: true
    };
    
    const dateFromPicker = flatpickr("#dateFromFilter", fpConfig);
    const dateToPicker = flatpickr("#dateToFilter", fpConfig);
    const publishPicker = flatpickr("#publish_date", fpConfig);

    // --- UTILS ---
    const formatThaiDate = (dateStr) => {
        if(!dateStr) return '-';
        const d = new Date(dateStr);
        return d.toLocaleDateString('th-TH', { day: '2-digit', month: 'short', year: 'numeric' });
    };

    const showToast = (msg, type='success') => {
        const container = document.querySelector('.toast-container');
        const id = 'toast-' + Date.now();
        const html = `
            <div id="${id}" class="toast align-items-center text-white bg-${type} border-0 shadow" role="alert" aria-live="assertive" aria-atomic="true">
                <div class="d-flex">
                    <div class="toast-body"><i class="fas fa-info-circle me-2"></i> ${msg}</div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
                </div>
            </div>`;
        container.insertAdjacentHTML('beforeend', html);
        const el = document.getElementById(id);
        const toast = new bootstrap.Toast(el);
        toast.show();
        el.addEventListener('hidden.bs.toast', () => el.remove());
    };

    const apiCall = async (url, options = {}) => {
        try {
            const res = await fetch(url, options);
            if(!res.ok) throw new Error(`HTTP ${res.status}`);
            return await res.json();
        } catch(e) {
            console.error('API Error:', e);
            throw e;
        }
    };

    const checkReviewBadge = async () => {
        try {
            const params = new URLSearchParams();
            params.append('filter_mode', 'pending_update'); 
            params.append('limit', 1);

            const data = await apiCall(`${API_URLS.LIST}?${params.toString()}`);
            const count = data.totalRecords || 0;

            if (els.reviewCountNum) els.reviewCountNum.textContent = count > 99 ? '99+' : count;
            if (els.reviewNotification) els.reviewNotification.style.display = count > 0 ? 'block' : 'none';
        } catch (e) { console.error("Failed to check review badge", e); }
    };

    // --- RENDER ---
    const getBadge = (type) => {
        if(type === 'video') return '<span class="badge badge-video"><i class="fas fa-video me-1"></i> วิดีโอ</span>';
        if(type === 'short') return '<span class="badge badge-short"><i class="fas fa-mobile-alt me-1"></i> Shot</span>';
        return '<span class="badge badge-post"><i class="fas fa-image me-1"></i> โพสต์</span>';
    };

    const getStatusBadge = (status) => {
        const map = {
            'done': '<span class="badge content-status-done">ทำแล้ว</span>',
            'not_started': '<span class="badge content-status-not-started">ยังไม่ได้ทำ</span>',
            'todo': '<span class="badge content-status-todo">ที่ต้องทำ</span>'
        };
        return map[status] || '<span class="badge bg-secondary">-</span>';
    };

    const getPlatformIcon = (platform) => {
        if(!platform) return '<span class="text-muted">-</span>';
        
        // Normalize platform string (Title Case) to handle 'facebook' vs 'Facebook'
        const p = platform.charAt(0).toUpperCase() + platform.slice(1).toLowerCase();
        
        const map = {
            'Facebook': '<i class="fab fa-facebook fa-lg text-primary"></i>',
            'Tiktok': '<i class="fab fa-tiktok fa-lg text-dark"></i>',
            'Instagram': '<i class="fab fa-instagram fa-lg text-danger"></i>',
            'Reels': '<i class="fas fa-film fa-lg" style="color: #E1306C;"></i>',
            'Youtube': '<i class="fab fa-youtube fa-lg text-danger"></i>',
            'Line': '<i class="fab fa-line fa-lg text-success"></i>'
        };
        
        // Try normalized key first, then exact match, then just return text
        return map[p] || map[platform] || platform;
    };

    const getInitials = (name) => {
        if(!name) return '?';
        return name.charAt(0).toUpperCase();
    };

    const renderRow = (item) => {
        // Removed explicit view button
        
        let actionBtn = `<button class="btn btn-sm btn-outline-warning btn-edit me-1" data-id="${item.id}" title="แก้ไข"><i class="fas fa-pen"></i></button>`;
        let rowClass = "";
        
        if (state.currentTab === 'review') {
            actionBtn = `<button class="btn btn-sm btn-outline-primary btn-edit me-1" data-id="${item.id}" style="background-color: #6f42c1; color: white; border-color: #6f42c1;" title="บันทึกผล"><i class="fas fa-chart-line me-1"></i> บันทึกผล</button>`;
            rowClass = "table-warning"; 
        }

        return `
            <tr class="content-row ${rowClass}">
                <td>${formatThaiDate(item.publish_date)}</td>
                <td class="text-center">${getBadge(item.content_type)}</td>
                <td class="text-center">${getPlatformIcon(item.platform)}</td>
                <td class="fw-bold text-primary text-truncate view-trigger" data-id="${item.id}" style="max-width: 200px; cursor: pointer;" title="คลิกเพื่อดูรายละเอียด">${item.topic || '-'}</td>
                <td><span class="badge bg-light text-dark border">${item.content_category || 'ทั่วไป'}</span></td>
                <td>
                    <div class="d-flex align-items-center">
                        <span class="avatar-circle">${getInitials(item.responsible_person)}</span>
                        <span class="small">${item.responsible_person || '-'}</span>
                    </div>
                </td>
                <td><div class="text-muted small text-truncate" style="max-width: 150px;">${item.content_detail || '-'}</div></td>
                <td class="text-center">${getStatusBadge(item.status)}</td>
                <td class="text-center text-nowrap">
                    ${actionBtn}
                    <button class="btn btn-sm btn-outline-danger btn-delete" data-id="${item.id}" title="ลบ"><i class="fas fa-trash"></i></button>
                </td>
            </tr>
        `;
    };

    // --- SORTING ---
    const updateSortIcons = () => {
        document.querySelectorAll('th.sortable i').forEach(icon => {
            icon.className = 'fas fa-sort text-muted small ms-1';
        });
        
        const currentTh = document.querySelector(`th[data-sort-by="${state.sortBy}"]`);
        if (currentTh) {
            const icon = currentTh.querySelector('i');
            if (state.sortOrder === 'ASC') {
                icon.className = 'fas fa-sort-up text-primary ms-1';
            } else {
                icon.className = 'fas fa-sort-down text-primary ms-1';
            }
        }
    };

    document.querySelectorAll('th.sortable').forEach(th => {
        th.addEventListener('click', () => {
            const sortBy = th.dataset.sortBy;
            if (state.sortBy === sortBy) {
                state.sortOrder = state.sortOrder === 'ASC' ? 'DESC' : 'ASC';
            } else {
                state.sortBy = sortBy;
                state.sortOrder = 'DESC';
            }
            updateSortIcons();
            loadData();
        });
    });

    const loadData = async () => {
        els.loadingRow.style.display = '';
        els.emptyRow.style.display = 'none';
        document.querySelectorAll('.content-row').forEach(e => e.remove());

        const params = new URLSearchParams(new FormData(els.filterForm));
        params.append('page', state.currentPage);
        params.append('limit', state.itemsPerPage);
        params.append('sort_by', state.sortBy);
        params.append('sort_order', state.sortOrder);
        
        if(state.currentTab === 'review') {
             params.append('filter_mode', 'pending_update');
        }

        try {
            const data = await apiCall(`${API_URLS.LIST}?${params.toString()}`);
            state.totalRecords = data.totalRecords || 0;
            if(data.data && data.data.length > 0) {
                const html = data.data.map(renderRow).join('');
                els.tableBody.insertAdjacentHTML('beforeend', html);
            } else {
                els.emptyRow.style.display = '';
            }
            renderPagination();
            loadStats(); 
            checkReviewBadge(); 
            updateSortIcons();
        } catch(e) {
            showToast('โหลดข้อมูลไม่สำเร็จ: ' + e.message, 'danger');
            els.emptyRow.style.display = '';
        } finally {
            els.loadingRow.style.display = 'none';
        }
    };

    const renderPagination = () => {
        const totalPages = Math.ceil(state.totalRecords / state.itemsPerPage);
        els.paginationNav.innerHTML = '';
        els.paginationSummary.textContent = `ทั้งหมด ${state.totalRecords} รายการ`;
        if(totalPages <= 1) return;
        let html = '';
        for(let i=1; i<=totalPages; i++) {
            html += `<li class="page-item ${i === state.currentPage ? 'active' : ''}"><a class="page-link" href="#" data-page="${i}">${i}</a></li>`;
        }
        els.paginationNav.innerHTML = `<ul class="pagination pagination-sm mb-0">${html}</ul>`;
    };
    
    const loadStats = async () => {
        try {
            const data = await apiCall(API_URLS.STATS);
            if(data.success) {
                document.getElementById('statTotal').textContent = data.data.total;
                document.getElementById('statVideo').textContent = data.data.video;
                document.getElementById('statPost').textContent = data.data.post;
                document.getElementById('statShort').textContent = data.data.short;
            }
        } catch(e) { console.error("Failed to load stats", e); }
    };

    const handleTabClick = (tabType) => {
        state.currentTab = tabType;
        state.currentPage = 1;
        document.querySelectorAll('.nav-link').forEach(btn => {
            btn.classList.remove('active', 'active-warning');
        });
        
        const today = new Date();
        
        if (tabType === 'all') {
            els.tabAll.classList.add('active');
            els.statusFilter.value = '';
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            dateFromPicker.setDate(firstDay);
            dateToPicker.setDate(today);
            
        } else if (tabType === 'todo') {
            els.tabTodo.classList.add('active');
            els.statusFilter.value = 'todo';
            dateFromPicker.setDate(today); 
            dateToPicker.clear(); 
            
        } else if (tabType === 'review') {
            els.tabReview.classList.add('active', 'active-warning');
            els.statusFilter.value = 'done';
            dateFromPicker.clear();
            dateToPicker.clear();
        }
        loadData();
    };

    els.tabAll.addEventListener('click', () => handleTabClick('all'));
    els.tabTodo.addEventListener('click', () => handleTabClick('todo'));
    els.tabReview.addEventListener('click', () => handleTabClick('review'));

    const openModal = async (id = null) => {
        if (!els.contentModal) return;

        els.contentForm.reset();
        els.contentForm.classList.remove('was-validated');
        document.getElementById('contentId').value = '';
        document.getElementById('contentModalTitle').innerHTML = id ? '<i class="fas fa-edit me-2"></i> แก้ไขคอนเทนต์' : '<i class="fas fa-plus-circle me-2"></i> เพิ่มคอนเทนต์ใหม่';
        document.getElementById('responsible_person').value = '<?php echo htmlspecialchars($currentUserName); ?>';
        document.getElementById('currentMediaDisplay').style.display = 'none';
        document.getElementById('video_file').value = '';
        publishPicker.setDate(new Date());

        if(id) {
            try {
                const res = await apiCall(`${API_URLS.GET}?id=${id}`);
                if(res.success && res.data) {
                    const d = res.data;
                    document.getElementById('contentId').value = d.id;
                    const radio = document.querySelector(`input[name="content_type"][value="${d.content_type}"]`);
                    if(radio) radio.checked = true;
                    publishPicker.setDate(d.publish_date);
                    document.getElementById('content_category').value = d.content_category || '';
                    document.getElementById('topic').value = d.topic || '';
                    document.getElementById('content_detail').value = d.content_detail || '';
                    document.getElementById('content_link').value = d.content_link || '';
                    document.getElementById('responsible_person').value = d.responsible_person || '';
                    document.getElementById('platform').value = d.platform || '';
                    document.getElementById('status').value = d.status || 'draft';
                    document.querySelector('[name="metric_views"]').value = d.metric_views || 0;
                    document.querySelector('[name="metric_followers"]').value = d.metric_followers || 0;
                    document.querySelector('[name="metric_comments"]').value = d.metric_comments || 0;
                    document.querySelector('[name="metric_saves"]').value = d.metric_saves || 0;
                    document.querySelector('[name="metric_likes"]').value = d.metric_likes || 0;
                    document.querySelector('[name="metric_shares"]').value = d.metric_shares || 0;

                    if (d.media_url) {
                        const mediaDiv = document.getElementById('currentMediaDisplay');
                        const mediaLink = document.getElementById('currentMediaLink');
                        mediaDiv.style.display = 'block';
                        mediaLink.href = d.media_url; 
                        mediaLink.textContent = d.media_url.split('/').pop();
                    }
                    if (state.currentTab === 'review') {
                         setTimeout(() => {
                             document.querySelector('[name="metric_views"]').focus();
                             const modalBody = document.querySelector('.modal-body');
                             modalBody.scrollTop = modalBody.scrollHeight;
                         }, 500);
                    }
                }
            } catch(e) { showToast('ไม่สามารถดึงข้อมูลได้', 'danger'); }
        } else {
            document.getElementById('typeVideo').checked = true;
        }
        els.contentModal.show();
    };

    const saveData = async (e) => {
        e.preventDefault();
        if(!els.contentForm.checkValidity()) {
            e.stopPropagation();
            els.contentForm.classList.add('was-validated');
            return;
        }
        const formData = new FormData(els.contentForm);
        const btn = els.contentForm.querySelector('button[type="submit"]');
        const oldText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> กำลังบันทึก...';
        try {
            const res = await fetch(API_URLS.SAVE, { method: 'POST', body: formData });
            const data = await res.json();
            if(data.success) {
                showToast('บันทึกข้อมูลเรียบร้อยแล้ว');
                els.contentModal.hide();
                loadData();
            } else { throw new Error(data.error || 'บันทึกไม่สำเร็จ'); }
        } catch(e) { showToast(e.message, 'danger'); } 
        finally { btn.disabled = false; btn.innerHTML = oldText; }
    };

    const deleteItem = async (id) => {
        if(!confirm('ยืนยันการลบข้อมูล?')) return;
        try {
            const formData = new FormData();
            formData.append('id', id);
            const res = await fetch(API_URLS.DELETE, { method: 'POST', body: formData });
            const data = await res.json();
            if(data.success) { showToast('ลบข้อมูลสำเร็จ'); loadData(); } 
            else { throw new Error(data.error); }
        } catch(e) { showToast('ลบข้อมูลไม่สำเร็จ: ' + e.message, 'danger'); }
    };
    
    // --- VIEW MODAL LOGIC ---
    const viewModalEl = document.getElementById('viewModal');
    const viewModal = new bootstrap.Modal(viewModalEl);
    let currentViewId = null;

    const openViewModal = async (id) => {
        try {
            const res = await apiCall(`${API_URLS.GET}?id=${id}`);
            if(res.success && res.data) {
                const d = res.data;
                currentViewId = d.id;

                // 1. Populate Header & Meta
                document.getElementById('viewTopic').textContent = d.topic || '(ไม่มีหัวข้อ)';
                document.getElementById('viewDate').innerHTML = `<i class="far fa-calendar-alt me-1"></i> ${formatThaiDate(d.publish_date)}`;
                
                document.getElementById('viewPlatformBadge').innerHTML = getPlatformIcon(d.platform);
                document.getElementById('viewTypeBadge').innerHTML = getBadge(d.content_type);
                document.getElementById('viewStatusBadge').innerHTML = getStatusBadge(d.status);

                // 2. Info Grid
                document.getElementById('viewCategory').textContent = d.content_category || '-';
                document.getElementById('viewOwner').textContent = d.responsible_person || '-';
                document.getElementById('viewOwnerAvatar').textContent = getInitials(d.responsible_person);

                // 3. Detail
                document.getElementById('viewDetail').textContent = d.content_detail || '-';

                // 4. Links & Media
                const linkSection = document.getElementById('viewLinkSection');
                const linkEl = document.getElementById('viewLink');
                if (d.content_link) {
                    linkSection.style.display = 'block';
                    linkEl.href = d.content_link;
                    linkEl.innerHTML = `<i class="fas fa-external-link-alt me-1"></i> ${d.content_link}`;
                } else {
                    linkSection.style.display = 'none';
                }

                const mediaSection = document.getElementById('viewMediaSection');
                const mediaEl = document.getElementById('viewMedia');
                if (d.media_url) {
                    mediaSection.style.display = 'block';
                    mediaEl.href = d.media_url;
                    mediaEl.textContent = d.media_url.split('/').pop(); 
                } else {
                    mediaSection.style.display = 'none';
                }

                // 5. Metrics
                const fmtNum = (num) => new Intl.NumberFormat().format(num || 0);
                document.getElementById('viewMetricViews').textContent = fmtNum(d.metric_views);
                document.getElementById('viewMetricLikes').textContent = fmtNum(d.metric_likes);
                document.getElementById('viewMetricComments').textContent = fmtNum(d.metric_comments);
                document.getElementById('viewMetricShares').textContent = fmtNum(d.metric_shares);
                document.getElementById('viewMetricSaves').textContent = fmtNum(d.metric_saves);
                document.getElementById('viewMetricFollowers').textContent = fmtNum(d.metric_followers);

                viewModal.show();
            }
        } catch(e) {
            showToast('ไม่สามารถดึงข้อมูลได้', 'danger');
        }
    };

    // --- EVENT LISTENERS ---
    document.getElementById('exportBtn').addEventListener('click', () => {
        const params = new URLSearchParams(new FormData(els.filterForm));
        params.append('sort_by', state.sortBy);
        params.append('sort_order', state.sortOrder);
        window.location.href = `${API_URLS.EXPORT}?${params.toString()}`;
    });

    els.importForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const formData = new FormData(els.importForm);
        const btn = els.importForm.querySelector('button[type="submit"]');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> กำลังนำเข้า...';
        try {
            const res = await fetch(API_URLS.IMPORT, { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                showToast(`นำเข้าข้อมูลสำเร็จ ${data.imported_count} รายการ`);
                els.importModal.hide();
                handleTabClick('all');
                els.importForm.reset();
            } else { throw new Error(data.error || 'นำเข้าข้อมูลไม่สำเร็จ'); }
        } catch (error) { showToast(error.message, 'danger'); } 
        finally { btn.disabled = false; btn.innerHTML = 'นำเข้าข้อมูล'; }
    });

    document.getElementById('addContentBtn').addEventListener('click', () => openModal());
    els.contentForm.addEventListener('submit', saveData);
    els.filterForm.addEventListener('submit', (e) => { e.preventDefault(); state.currentPage = 1; loadData(); });
    document.getElementById('resetFiltersBtn').addEventListener('click', () => { els.filterForm.reset(); handleTabClick('all'); });
    
    document.querySelectorAll('.date-preset').forEach(btn => {
        btn.addEventListener('click', (e) => {
            const range = e.target.dataset.range;
            const today = new Date();
            const end = new Date(); 
            let start = new Date();
            if (range === 'week') start.setDate(today.getDate() - 6);
            else if (range === 'month') start.setDate(today.getDate() - 29);
            else if (range === 'year') start.setMonth(0, 1);
            dateFromPicker.setDate(start);
            dateToPicker.setDate(end);
            loadData();
        });
    });

    els.tableBody.addEventListener('click', (e) => {
        // Handle View Trigger (Topic Click)
        const viewTrigger = e.target.closest('.view-trigger');
        if(viewTrigger) {
            e.stopPropagation();
            openViewModal(viewTrigger.dataset.id);
            return;
        }

        const btnEdit = e.target.closest('.btn-edit');
        const btnDelete = e.target.closest('.btn-delete');
        
        if(btnEdit) openModal(btnEdit.dataset.id);
        if(btnDelete) deleteItem(btnDelete.dataset.id);
    });

    document.getElementById('btnEditFromView').addEventListener('click', () => {
        if(currentViewId) {
            viewModal.hide();
            setTimeout(() => openModal(currentViewId), 300);
        }
    });

    els.paginationNav.addEventListener('click', (e) => {
        e.preventDefault();
        const page = e.target.dataset.page;
        if(page) { state.currentPage = parseInt(page); loadData(); }
    });

    handleTabClick('all');
});
</script>
</body>
</html>