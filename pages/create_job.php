<?php
date_default_timezone_set('Asia/Bangkok');
// ** สำคัญ: ต้องมี vendor/autoload.php เพื่อใช้ PhpSpreadsheet **
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$currentUser = getCurrentUser();
$csrfToken = generateCsrfToken();
// ** สมมติว่ามี SalesOrderManager และ CustomerManager **
// ** คุณต้องสร้าง SalesOrderManager เอง **
$salesOrderManager = $currentUser['managers']['sales_order'] ?? null; // สมมติชื่อ manager
$customerManager = $currentUser['managers']['customer'] ?? null;
$page_title = "คีย์ออเดอร์งานขนส่ง";

// --- Flash Message Handling ---
// *** เก็บค่าไว้ในตัวแปร PHP ก่อน unset ***
$form_message = $_SESSION['form_message_sales_order'] ?? '';
$form_error = $_SESSION['form_error_sales_order'] ?? '';
// *** START: เพิ่มการดึง Session คำเตือนและไฟล์ Error จากการ Import ***
$import_warnings = $_SESSION['import_warnings_sales_order'] ?? [];
$import_error_file = $_SESSION['import_error_file'] ?? null;
// *** END: เพิ่มการดึง Session ***

unset($_SESSION['form_message_sales_order'], $_SESSION['form_error_sales_order']);
// *** START: แก้ไข: ลบเฉพาะ warnings, เก็บ error_file ไว้ให้หน้าดาวน์โหลด ***
unset($_SESSION['import_warnings_sales_order']);
// *** END: แก้ไขการ Unset ***

// --- Handle DELETE Request via POST + CSRF ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete' && isset($_POST['id']) && $salesOrderManager) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['form_error_sales_order'] = 'CSRF token ไม่ถูกต้องหรือหมดอายุ กรุณารีเฟรชหน้าแล้วลองใหม่';
        redirect(BASE_URL . 'pages/create_job.php');
    }

    $order_id_to_delete = (int)$_POST['id'];
    try {
        // ** ต้องสร้างเมธอด deleteSalesOrder ใน SalesOrderManager **
        if ($salesOrderManager->deleteSalesOrder($order_id_to_delete)) {
            $_SESSION['form_message_sales_order'] = "ลบรายการยอดขาย ID: {$order_id_to_delete} สำเร็จ";
        } else {
            $_SESSION['form_error_sales_order'] = "ไม่สามารถลบรายการยอดขาย ID: {$order_id_to_delete} ได้";
        }
    } catch (Exception $e) {
        error_log("Delete Sales Order Error: " . $e->getMessage());
        $_SESSION['form_error_sales_order'] = 'เกิดข้อผิดพลาดในการลบ: ' . $e->getMessage();
    }
    // Redirect กลับไปที่หน้าเดิม (โดยเอา action และ id ออก)
    redirect(BASE_URL . 'pages/create_job.php');
}

// --- Handle Clear All Request ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'clear_all' && $salesOrderManager) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['form_error_sales_order'] = 'CSRF token ไม่ถูกต้องหรือหมดอายุ กรุณารีเฟรชหน้าแล้วลองใหม่';
        redirect(BASE_URL . 'pages/create_job.php');
    }

    if (($currentUser['role'] ?? '') !== 'admin') {
        $_SESSION['form_error_sales_order'] = 'คุณไม่มีสิทธิ์ล้างข้อมูลออเดอร์ทั้งหมด';
        redirect(BASE_URL . 'pages/create_job.php');
    }

    try {
        $db = getPDO();
        $db->beginTransaction();
        $ordersCount = $db->exec("DELETE FROM sales_orders");
        $db->exec("DELETE FROM pickup_jobs WHERE job_type = 'delivery'");
        $db->commit();
        $_SESSION['form_message_sales_order'] = "ล้างข้อมูลออเดอร์งานส่งทั้งหมดเสร็จสิ้น (ลบออก {$ordersCount} รายการ)";
    } catch (Exception $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        error_log("Clear All Sales Orders Error: " . $e->getMessage());
        $_SESSION['form_error_sales_order'] = 'เกิดข้อผิดพลาดในการล้างข้อมูล: ' . $e->getMessage();
    }
    redirect(BASE_URL . 'pages/create_job.php');
}


// --- Handle AJAX get_next_tracking Request ---
if (isset($_GET['action']) && $_GET['action'] === 'get_next_tracking') {
    header('Content-Type: application/json');
    $branchCode = trim($_GET['branch_code'] ?? '');
    $yymm = trim($_GET['yymm'] ?? '');
    
    if (empty($branchCode)) {
        echo json_encode(['success' => false, 'error' => 'Branch code is required']);
        exit;
    }
    
    if (empty($yymm)) {
        $beYear = date('Y') + 543;
        $yy = substr($beYear, -2);
        $mm = date('m');
        $yymm = $yy . $mm;
    }
    
    $prefix = "BS" . $branchCode . $yymm;
    try {
        $db = getPDO();
        $stmt = $db->prepare("
            SELECT tracking_no 
            FROM sales_orders 
            WHERE tracking_no LIKE ? 
            ORDER BY tracking_no DESC 
            LIMIT 1
        ");
        $stmt->execute([$prefix . '%']);
        $lastTracking = $stmt->fetchColumn();
        
        $nextSeq = 1001;
        if ($lastTracking) {
            $seqStr = substr($lastTracking, -4);
            if (is_numeric($seqStr)) {
                $nextSeq = (int)$seqStr + 1;
            }
        }
        
        echo json_encode(['success' => true, 'next_seq' => $nextSeq, 'prefix' => $prefix]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// --- Handle Excel Import ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_orders']) && $salesOrderManager && $customerManager) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['form_error_sales_order'] = 'CSRF token ไม่ถูกต้องหรือหมดอายุ กรุณารีเฟรชหน้าแล้วลองใหม่';
        redirect(BASE_URL . 'pages/create_job.php');
    }

    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] == UPLOAD_ERR_OK) {
        $file_tmp_path = $_FILES['excel_file']['tmp_name'];
        try {
            // ** เรียกใช้ฟังก์ชัน import จาก SalesOrderManager **
            // ** ฟังก์ชันนี้ต้องรับ path ไฟล์, customerManager, และ user ID **
            // ** และต้อง return จำนวนแถวที่ import สำเร็จ **
            $importedCount = $salesOrderManager->importSalesOrdersFromExcel($file_tmp_path, $customerManager, $currentUser['id']);
            // *** ใช้ตัวแปร PHP ที่เก็บไว้ ***
            $_SESSION['form_message_sales_order'] = "นำเข้าข้อมูลสำเร็จ: {$importedCount} แถว";
            // (Session 'import_warnings_sales_order' และ 'import_error_file' จะถูกตั้งค่าภายในเมธอด import)

        } catch (Exception $e) {
            // ** ควร log error จริงจังกว่านี้ **
            error_log("Sales Order Import Error: " . $e->getMessage());
            // *** ใช้ตัวแปร PHP ที่เก็บไว้ ***
            $_SESSION['form_error_sales_order'] = 'เกิดข้อผิดพลาดในการนำเข้า: ' . $e->getMessage();
            // (Session 'import_warnings_sales_order' และ 'import_error_file' อาจถูกตั้งค่าภายในเมธอด import แม้จะเกิด Exception)
        }
    } else {
        $_SESSION['form_error_sales_order'] = 'ไม่พบไฟล์หรือเกิดข้อผิดพลาดในการอัปโหลด';
    }
    // *** START: แก้ไข Redirect ให้ไม่ใส่ Date Filter ***
    // Redirect กลับไปที่หน้าเดิม แต่ไม่ใส่ start_date/end_date เพื่อแสดงข้อมูลทั้งหมดก่อน
    redirect(BASE_URL . 'pages/create_job.php');
    // *** END: แก้ไข Redirect ***
}

// --- Filter Handling ---
$today = date('Y-m-d');
// *** แก้ไข: ถ้าไม่มีวันที่ส่งมา ให้เป็นค่าว่าง แทนที่จะเป็น $today ***
$filters = [
    'start_date' => sanitize($_GET['start_date'] ?? ''), // ค่าเริ่มต้นเป็นว่าง
    'end_date' => sanitize($_GET['end_date'] ?? ''),   // ค่าเริ่มต้นเป็นว่าง
    'search' => sanitize($_GET['search'] ?? ''), // ค้นหา รหัสสาขา, ชื่อลูกค้า
    'customer_group' => sanitize($_GET['customer_group'] ?? 'all'),
    'caretaker' => sanitize($_GET['caretaker'] ?? 'all'), // ผู้ดูแล
    'team_id' => sanitize($_GET['team_id'] ?? 'all'), // รับ team_id
    'sort_by' => sanitize($_GET['sort_by'] ?? 'order_date'), // Default sort by date
    'sort_order' => sanitize($_GET['sort_order'] ?? 'DESC'),
];
// *** END: แก้ไขค่าเริ่มต้น Date Filter ***

// --- Data Fetching with Filters ---
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 15; // จำนวนรายการต่อหน้า

$orders = [];
$totalOrders = 0;
$customer_group_options = [];
$caretaker_options = []; // Placeholder, ควรดึงจาก DB จริง
$team_options = [];

// *** START: เพิ่มตัวแปรสำหรับ Summary Dashboard ***
// (แก้ไข: เพิ่มการตรวจสอบ method_exists)
$summaryData = [
    'total_bill_count' => 0,
    'total_item_count' => 0,
    'total_shipping_cost' => 0.0,
    'total_cod_amount' => 0.0
];
// *** END: เพิ่มตัวแปรสำหรับ Summary Dashboard ***

if ($salesOrderManager && $customerManager) {
    
    // *** START: (แก้ไข) ตรวจสอบว่ามีเมธอด getSalesOrderSummary หรือไม่ ก่อนเรียกใช้ ***
    if (method_exists($salesOrderManager, 'getSalesOrderSummary')) {
         try {
             $summaryData = $salesOrderManager->getSalesOrderSummary($filters);
         } catch (Exception $e) {
             error_log("Error fetching summary data: " . $e->getMessage());
             // ปล่อยให้ $summaryData เป็นค่า default (0)
         }
    } else {
         error_log("Warning: SalesOrderManager::getSalesOrderSummary() method not found.");
    }
    // *** END: (แก้ไข) ตรวจสอบเมธอด ***


    // ** ฟังก์ชัน getAllSalesOrders ใน SalesOrderManager ต้อง JOIN ตาราง customers **
    $data = $salesOrderManager->getAllSalesOrders($filters, $page, $limit);
    $orders = $data['orders'] ?? [];
    $totalOrders = $data['total'] ?? 0;

    // ดึงตัวเลือกสำหรับ Filter
    try {
        $customer_group_options = $customerManager->getUniqueCustomerGroups();
        // ดึง caretaker options
        $caretaker_options = $salesOrderManager->getUniqueImportedCaretakers();
        // ดึง team options
        $team_options = $salesOrderManager->getUniqueTeams(); // เรียกฟังก์ชันใหม่ (แก้ชื่อ)
    } catch (Exception $e) {
        error_log("Error fetching filter options: " . $e->getMessage());
        $customer_group_options = [];
        $caretaker_options = [];
        $team_options = []; // ตั้งค่าเป็น array ว่างถ้า error
    }

}

$totalPages = $totalOrders > 0 ? ceil($totalOrders / $limit) : 1;


// --- Pagination Renderer Function (เหมือนเดิม) ---
function renderPagination($currentPage, $totalPages, $filters) {
    if ($totalPages <= 1) return;
    echo '<nav><ul class="pagination justify-content-center">';
    $queryParams = $filters;
    // Previous button
    $queryParams['page'] = $currentPage - 1;
    $prevLink = '?' . http_build_query($queryParams);
    $prevDisabled = ($currentPage <= 1) ? 'disabled' : '';
    echo "<li class=\"page-item {$prevDisabled}\"><a class=\"page-link\" href=\"{$prevLink}\">ก่อนหน้า</a></li>";
    // Page numbers logic (simplified for brevity)
    $window = 2;
    for ($i = 1; $i <= $totalPages; $i++) {
        if ($i == 1 || $i == $totalPages || ($i >= $currentPage - $window && $i <= $currentPage + $window)) {
            $queryParams['page'] = $i;
            $pageLink = '?' . http_build_query($queryParams);
            $activeClass = ($i == $currentPage) ? 'active' : '';
            echo "<li class=\"page-item {$activeClass}\"><a class=\"page-link\" href=\"{$pageLink}\">{$i}</a></li>";
        } elseif ($i == $currentPage - $window - 1 || $i == $currentPage + $window + 1) {
            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
        }
    }
    // Next button
    $queryParams['page'] = $currentPage + 1;
    $nextLink = '?' . http_build_query($queryParams);
    $nextDisabled = ($currentPage >= $totalPages) ? 'disabled' : '';
    echo "<li class=\"page-item {$nextDisabled}\"><a class=\"page-link\" href=\"{$nextLink}\">ถัดไป</a></li>";
    echo '</ul></nav>';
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
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Kanit:wght@300;400;500;600;700&display=swap');
        
        .main-content-wrapper {
            font-family: 'Outfit', 'Kanit', sans-serif;
            background-color: #f8fafc;
            min-height: 100vh;
        }
        
        /* Premium Buttons */
        .btn {
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.2s ease;
        }
        .btn-success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            border: none;
        }
        .btn-success:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.2);
        }
        .btn-primary {
            background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);
            border: none;
        }
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);
        }
        
        /* Modern Table Styles */
        .table-responsive {
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid rgba(0,0,0,0.05);
            box-shadow: 0 4px 20px rgba(0,0,0,0.02);
            background: #fff;
        }
        .table {
            margin-bottom: 0;
            vertical-align: middle;
        }
        .table th {
            background-color: #f1f5f9;
            color: #475569;
            font-weight: 600;
            border-bottom: 2px solid #e2e8f0;
            font-size: 0.82rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 14px 16px;
        }
        .table td {
            font-size: 0.88rem;
            padding: 12px 16px;
            border-bottom: 1px solid #f1f5f9;
        }
        .table tbody tr {
            transition: all 0.2s ease;
        }
        .table tbody tr:hover {
            background-color: rgba(59, 130, 246, 0.02) !important;
        }
        .table th.sortable a { text-decoration: none; color: inherit; display: inline-flex; align-items: center; }
        .table th.sortable a:hover { color: #3b82f6; }
        
        /* Card styles */
        .card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.03);
            transition: all 0.3s ease;
            background: #ffffff;
        }
        
        /* Summary Cards */
        .summary-card {
            border-radius: 16px;
            border-left: 6px solid #3b82f6;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.02);
            transition: transform 0.25s ease, box-shadow 0.25s ease;
            background: #ffffff;
        }
        .summary-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 25px rgba(0,0,0,0.06);
        }
        .summary-card.bills { border-left-color: #3b82f6; }
        .summary-card.items { border-left-color: #10b981; }
        .summary-card.cost { border-left-color: #f59e0b; }
        .summary-card.cod { border-left-color: #ef4444; }
        
        .summary-card .card-title {
            font-size: 0.8rem;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }
        .summary-card .card-text {
            font-size: 1.8rem;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 0;
        }
        
        /* Pills styling for modals */
        .nav-pills .nav-link {
            color: #64748b;
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.2s ease;
            margin: 0 4px;
            padding: 10px 16px;
        }
        .nav-pills .nav-link.active {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #ffffff;
            border-color: #0f172a;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.15);
        }
        .nav-pills .nav-link:hover:not(.active) {
            background-color: #e2e8f0;
            color: #0f172a;
        }

        /* Form elements focus states */
        .form-control, .form-select {
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            padding: 8px 12px;
            transition: all 0.2s ease;
        }
        .form-control:focus, .form-select:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
        }
        
        /* Soft Badge styles */
        .badge.bg-success-light { background-color: rgba(16, 185, 129, 0.1); color: #059669 !important; border: 1px solid rgba(16, 185, 129, 0.15); }
        .badge.bg-danger-light { background-color: rgba(239, 68, 68, 0.1); color: #dc2626 !important; border: 1px solid rgba(239, 68, 68, 0.15); }
        .badge.bg-warning-light { background-color: rgba(245, 158, 11, 0.1); color: #d97706 !important; border: 1px solid rgba(245, 158, 11, 0.15); }
        .badge.bg-secondary-light { background-color: rgba(100, 116, 139, 0.1); color: #475569 !important; border: 1px solid rgba(100, 116, 139, 0.15); }
        .badge.bg-info-light { background-color: rgba(59, 130, 246, 0.1); color: #1d4ed8 !important; border: 1px solid rgba(59, 130, 246, 0.15); }
        .badge.bg-light-soft { background-color: #f1f5f9; color: #475569 !important; border: 1px solid #e2e8f0; }

        /* Timeline styling for Simulation */
        .sim-timeline-item { position: relative; }
        .timeline-line {
            position: absolute;
            left: 15px;
            top: 32px;
            bottom: -16px;
            width: 2px;
            background-color: #cbd5e1;
            z-index: 1;
        }
        .timeline-icon {
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        
        /* Custom modal tab design */
        #detailsModal .nav-tabs .nav-link {
            color: #475569;
            border: none;
            border-bottom: 2px solid transparent;
            font-weight: 500;
            transition: all 0.2s ease;
        }
        #detailsModal .nav-tabs .nav-link.active {
            color: #3b82f6;
            background: transparent;
            border-bottom-color: #3b82f6;
            font-weight: 600;
        }

        /* Parcel Details expansion box style */
        .parcel-detail-row td {
            background-color: #f8fafc !important;
            border-top: none;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-file-invoice-dollar text-primary"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="btn-group me-2">
                        <a href="create_order.php" class="btn btn-success shadow-sm">
                            <i class="fas fa-plus-circle"></i> คีย์ออเดอร์ใหม่
                        </a>
                        <button type="button" class="btn btn-primary shadow-sm" data-bs-toggle="modal" data-bs-target="#importModal">
                            <i class="fas fa-file-import"></i> นำเข้า Excel
                        </button>
                        <!-- Export Button (with filters) -->
                        <a href="<?php echo BASE_URL; ?>actions/export_sales_orders.php?<?php echo http_build_query($filters); ?>" id="export-button" class="btn btn-info text-white shadow-sm" target="_blank">
                            <i class="fas fa-file-export"></i> ส่งออก Excel
                        </a>
                        <?php if (($currentUser['role'] ?? '') === 'admin'): ?>
                            <button type="button" class="btn btn-danger shadow-sm" id="btn-clear-all">
                                <i class="fas fa-trash-alt"></i> ล้างข้อมูลทั้งหมด
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- *** START: Summary Dashboard *** -->
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <div class="card summary-card bills">
                        <div class="card-body">
                            <h5 class="card-title">รวมจำนวนพัสดุ</h5>
                            <p class="card-text"><?php echo number_format($summaryData['total_bill_count'] ?? 0); ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card summary-card items">
                        <div class="card-body">
                            <h5 class="card-title">รวมจำนวนชิ้น</h5>
                            <p class="card-text"><?php echo number_format($summaryData['total_item_count'] ?? 0); ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card summary-card cost">
                        <div class="card-body">
                            <h5 class="card-title">รวมค่าขนส่ง / ยอดขาย</h5>
                            <p class="card-text"><?php echo number_format($summaryData['total_shipping_cost'] ?? 0.0, 2); ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card summary-card cod">
                        <div class="card-body">
                            <h5 class="card-title">รวมยอด COD</h5>
                            <p class="card-text"><?php echo number_format($summaryData['total_cod_amount'] ?? 0.0, 2); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            <!-- *** END: Summary Dashboard *** -->

            <!-- Filter Form Card -->
            <div class="card mb-4 shadow-sm border">
                <div class="card-body">
                    <form method="GET" class="row g-2 align-items-end">
                        <div class="col-md-2">
                            <label for="start_date" class="form-label small fw-bold">วันที่ (เริ่ม)</label>
                            <input type="date" name="start_date" id="start_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filters['start_date']); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="end_date" class="form-label small fw-bold">วันที่ (สิ้นสุด)</label>
                            <input type="date" name="end_date" id="end_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filters['end_date']); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="search" class="form-label small fw-bold">ค้นหา</label>
                            <input type="search" name="search" id="search" class="form-control form-control-sm" placeholder="รหัส, ชื่อลูกค้า..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                        </div>
                        <div class="col-md-1">
                            <label for="customer_group_filter" class="form-label small fw-bold">กลุ่ม ลค.</label>
                            <select name="customer_group" id="customer_group_filter" class="form-select form-select-sm">
                                <option value="all">ทั้งหมด</option>
                                <?php foreach ($customer_group_options as $group): ?>
                                    <option value="<?php echo htmlspecialchars($group); ?>" <?php echo ($filters['customer_group'] == $group) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($group); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="caretaker_filter" class="form-label small fw-bold">ผู้ดูแล</label>
                            <select name="caretaker" id="caretaker_filter" class="form-select form-select-sm">
                                <option value="all">ทั้งหมด</option>
                                <?php foreach ($caretaker_options as $caretaker_name): ?>
                                    <option value="<?php echo htmlspecialchars($caretaker_name); ?>" <?php echo ($filters['caretaker'] == $caretaker_name) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($caretaker_name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="team_filter" class="form-label small fw-bold">ทีม</label>
                            <select name="team_id" id="team_filter" class="form-select form-select-sm">
                                <option value="all">ทุกทีม</option>
                                <?php foreach ($team_options as $team): ?>
                                    <option value="<?php echo htmlspecialchars($team['id']); ?>" <?php echo ($filters['team_id'] == $team['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($team['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-1 d-grid">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> กรอง</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card shadow-sm border mb-4">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 40px;"><input type="checkbox" id="selectAllOrders" class="form-check-input"></th>
                                    <th>ID</th>
                                    <th class="sortable">
                                        <a href="?<?php echo http_build_query(array_merge($filters, ['sort_by' => 'order_date', 'sort_order' => ($filters['sort_by'] == 'order_date' && $filters['sort_order'] == 'ASC') ? 'DESC' : 'ASC'])); ?>">
                                        วันที่ออเดอร์ <?php echo ($filters['sort_by'] == 'order_date') ? ($filters['sort_order'] == 'ASC' ? '<i class="fas fa-sort-up ms-1"></i>' : '<i class="fas fa-sort-down ms-1"></i>') : '<i class="fas fa-sort text-muted ms-1"></i>'; ?>
                                        </a>
                                    </th>
                                    <th>รหัสพัสดุ / ออเดอร์</th>
                                    <th>สาขา/ลูกค้า</th>
                                    <th>ผู้รับ</th>
                                    <th>นน.(กก.)</th>
                                    <th>ยอดออเดอร์</th>
                                    <th>COD</th>
                                    <th>สถานะจัดส่ง</th>
                                    <th>ดำเนินการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($orders)): ?>
                                    <tr><td colspan="11" class="text-center p-4 text-muted"><i class="fas fa-inbox me-2"></i>ไม่มีข้อมูลออเดอร์งานส่ง<?php echo (!empty($filters['start_date']) || !empty($filters['end_date'])) ? ' ตามช่วงวันที่ที่เลือก' : ''; ?></td></tr>
                                <?php else: ?>
                                    <?php foreach ($orders as $order): ?>
                                        <tr>
                                            <td><input type="checkbox" class="form-check-input order-checkbox" data-id="<?php echo $order['id']; ?>"></td>
                                            <td><?php echo $order['id']; ?></td>
                                            <td><?php echo !empty($order['order_date']) ? (new DateTime($order['order_date']))->format('d/m/Y') : '-'; ?></td>
                                            <td>
                                                <div><span class="badge bg-secondary"><?php echo htmlspecialchars($order['tracking_no'] ?? ''); ?></span></div>
                                                <small class="text-muted d-block mt-1">
                                                    ออเดอร์: <?php echo htmlspecialchars($order['order_no'] ?? '-'); ?>
                                                    <?php echo getOrderTypeBadge($order['order_no']); ?>
                                                </small>
                                            </td>
                                            <td>
                                                <div class="fw-bold"><?php echo htmlspecialchars($order['branch_name'] ?? ''); ?></div>
                                                <div class="mt-1">
                                                    <?php if (!empty($order['loc_coordinates'])): ?>
                                                        <span class="badge bg-success-light text-success" style="font-size: 0.72rem;"><i class="fas fa-map-marker-alt"></i> มีพิกัดแผนที่</span>
                                                    <?php else: ?>
                                                        <span class="badge bg-danger-light text-danger" style="font-size: 0.72rem;"><i class="fas fa-exclamation-triangle"></i> ไม่มีพิกัด</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div><?php echo htmlspecialchars($order['receiver_name'] ?? '-'); ?></div>
                                                <small class="text-muted"><?php echo htmlspecialchars($order['receiver_phone'] ?? ''); ?></small>
                                            </td>
                                            <td class="text-center"><?php echo number_format($order['weight'] ?? 0.0, 3); ?></td>
                                            <td class="text-end fw-bold">฿<?php echo number_format($order['order_total'] ?? 0.0, 2); ?></td>
                                            <td class="text-end">
                                                 <?php if (!empty($order['cod_amount']) && $order['cod_amount'] > 0): ?>
                                                     ฿<?php echo number_format($order['cod_amount'], 2); ?>
                                                 <?php else: ?>
                                                     -
                                                 <?php endif; ?>
                                             </td>
                                             <td>
                                                 <div>
                                                     <?php
                                                     $lockedVoucher = $order['locked_by_voucher'] ?? '';
                                                     if (($order['current_loc'] ?? '') == 'SUCCESS') {
                                                         echo '<span class="badge bg-success-light text-success"><i class="fas fa-check-circle me-1"></i>ส่งงานแล้ว</span>';
                                                     } elseif (!empty($lockedVoucher)) {
                                                         if (strpos($lockedVoucher, 'PK1-') === 0) {
                                                             echo '<span class="badge bg-info-light text-info"><i class="fas fa-warehouse me-1"></i>จัดงานแล้ว (ใบคุมสาขา)</span>';
                                                         } elseif (strpos($lockedVoucher, 'PK3-') === 0) {
                                                             echo '<span class="badge bg-primary-light text-primary" style="background-color: rgba(13, 110, 253, 0.12); border: 1px solid rgba(13, 110, 253, 0.18);"><i class="fas fa-truck-ramp-box me-1"></i>จัดงานแล้ว (เตรียมส่งผู้รับ)</span>';
                                                         } else {
                                                             echo '<span class="badge bg-info-light text-info"><i class="fas fa-lock me-1"></i>จัดงานแล้ว (ใบคุม)</span>';
                                                         }
                                                     } else {
                                                         echo '<span class="badge bg-light-soft"><i class="fas fa-plus-circle me-1"></i>ยังไม่จัดคิว</span>';
                                                     }
                                                     ?>
                                                 </div>
                                                <?php if (!empty($lockedVoucher)): ?>
                                                    <div class="small text-info mt-1 fw-bold">
                                                        <i class="fas fa-file-invoice me-1"></i>ใบคุม: <?php echo htmlspecialchars($lockedVoucher); ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-nowrap">
                                                <button class="btn btn-sm btn-info text-white view-order-btn"
                                                    data-order="<?php echo htmlspecialchars(json_encode($order)); ?>"
                                                    title="ดูข้อมูลนำเข้าทั้งหมด (50 คอลัมน์)"
                                                >
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <a href="print_slip.php?id=<?php echo $order['id']; ?>" 
                                                   target="_blank" 
                                                   class="btn btn-sm btn-success text-white" 
                                                   title="พิมพ์สลิปใบเสร็จ (80mm)"
                                                >
                                                    <i class="fas fa-receipt"></i>
                                                </a>
                                                <a href="print_sticker.php?id=<?php echo $order['id']; ?>" 
                                                   target="_blank" 
                                                   class="btn btn-sm btn-primary text-white" 
                                                   title="พิมพ์สติ๊กเกอร์แปะพัสดุ (A6)"
                                                >
                                                    <i class="fas fa-barcode"></i>
                                                </a>
                                                <a href="edit_order.php?id=<?php echo $order['id']; ?>"
                                                   class="btn btn-sm btn-warning text-dark"
                                                   title="แก้ไขข้อมูล"
                                                >
                                                     <i class="fas fa-edit"></i>
                                                </a>
                                                <button class="btn btn-sm btn-danger delete-order-btn" 
                                                    data-id="<?php echo $order['id']; ?>" 
                                                    data-name="<?php echo htmlspecialchars($order['tracking_no'] ?? 'รายการ'); ?> (วันที่ <?php echo !empty($order['order_date']) ? (new DateTime($order['order_date']))->format('d/m/Y') : ''; ?>)"
                                                    title="ลบข้อมูล"
                                                >
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Pagination -->
            <div class="mt-4">
                <?php renderPagination($page, $totalPages, $filters); ?>
            </div>

        </main>
    </div>

    <!-- Import Modal -->
    <div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="modal-header">
                        <h5 class="modal-title" id="importModalLabel">นำเข้าออเดอร์งานส่งจาก Excel</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>อัปโหลดไฟล์ Excel (<code>.xls</code> หรือ <code>.xlsx</code>) โครงสร้าง 50 คอลัมน์พัสดุ</p>
                        <p class="small text-muted mb-2"><strong>ข้อมูลสำคัญที่ดึงมาวิเคราะห์และบันทึกอัตโนมัติ:</strong></p>
                        <div class="row g-2 mb-3 bg-light p-3 rounded" style="font-size: 0.8rem;">
                            <div class="col-6"><strong>คอลัมน์ B:</strong> Tracking ID (รหัสพัสดุ) <span class="text-danger">*</span></div>
                            <div class="col-6"><strong>คอลัมน์ M:</strong> ชื่อสาขา (ต้องมีรหัสสาขา DP นำหน้า) <span class="text-danger">*</span></div>
                            <div class="col-6"><strong>คอลัมน์ F:</strong> วันที่บันทึกออเดอร์ <span class="text-danger">*</span></div>
                            <div class="col-6"><strong>คอลัมน์ AD:</strong> ยอดค่าขนส่ง / ยอดขาย</div>
                            <div class="col-6"><strong>คอลัมน์ AA:</strong> ยอดเก็บเงินปลายทาง (COD)</div>
                            <div class="col-6"><strong>คอลัมน์ AJ-AN:</strong> ชื่อ, เบอร์โทร, และที่อยู่ผู้รับ</div>
                            <div class="col-6"><strong>คอลัมน์ AR:</strong> ข้อมูลระบุพนักงานขับรถจากภายนอก</div>
                            <div class="col-6"><strong>คอลัมน์ T-W:</strong> ขนาด (กว้าง x ยาว x สูง) และน้ำหนัก</div>
                        </div>
                        <hr>
                        <!-- Download Template Button -->
                        <div class="mb-3">
                            <a href="<?php echo BASE_URL; ?>templates/sales_order_template.xlsx" class="btn btn-success btn-sm w-100" download>
                                <i class="fas fa-download"></i> ดาวน์โหลดไฟล์ตัวอย่างนำเข้าสำหรับกรอกข้อมูล (.xlsx)
                            </a>
                        </div>
                        <div class="mb-3">
                            <label for="excel_file" class="form-label fw-bold">เลือกไฟล์ Excel (.xls, .xlsx) เพื่อตรวจสอบ</label>
                            <input class="form-control" type="file" name="excel_file" id="excel_file" accept=".xls,.xlsx" required>
                        </div>
                        
                        <!-- Client side preview wrapper -->
                        <div id="import-preview-wrapper" class="mt-3 d-none">
                            <h6 class="text-secondary border-bottom pb-1 fw-bold"><i class="fas fa-list-ol"></i> ตัวอย่างข้อมูลจากไฟล์ (แสดงแถว 1-5 แรก)</h6>
                            <div class="table-responsive" style="max-height: 250px;">
                                <table class="table table-sm table-bordered table-striped" id="import-preview-table" style="font-size: 0.76rem;">
                                    <thead class="table-dark sticky-top">
                                        <tr id="import-preview-thead"></tr>
                                    </thead>
                                    <tbody id="import-preview-tbody"></tbody>
                                </table>
                            </div>
                            <div id="import-preview-summary" class="mt-2 small text-muted"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" name="import_orders" class="btn btn-primary"><i class="fas fa-cloud-upload-alt"></i> ยืนยันนำเข้าข้อมูล</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Details Modal (Exposing 50 Columns) -->
    <div class="modal fade" id="detailsModal" tabindex="-1" aria-labelledby="detailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-light d-flex justify-content-between align-items-center">
                    <h5 class="modal-title fw-bold mb-0" id="detailsModalLabel" style="font-size: 1.1rem;">
                        <i class="fas fa-file-invoice-dollar text-primary me-2"></i>
                        ออเดอร์: <span id="det-tracking-title" class="text-primary fw-bold"></span>
                    </h5>
                    <div class="d-flex align-items-center gap-2">
                        <!-- Quick actions inside modal header -->
                        <button type="button" id="det-btn-print-slip" class="btn btn-xs btn-outline-success py-1 px-2 small shadow-sm hover-scale" style="font-size: 0.76rem; border-radius: 6px;">
                            <i class="fas fa-receipt me-1"></i> พิมพ์สลิป
                        </button>
                        <button type="button" id="det-btn-print-sticker" class="btn btn-xs btn-outline-primary py-1 px-2 small shadow-sm hover-scale" style="font-size: 0.76rem; border-radius: 6px;">
                            <i class="fas fa-barcode me-1"></i> พิมพ์สติ๊กเกอร์
                        </button>
                        <button type="button" id="det-btn-edit" class="btn btn-xs btn-outline-warning py-1 px-2 small shadow-sm hover-scale text-dark" style="font-size: 0.76rem; border-radius: 6px;">
                            <i class="fas fa-edit me-1"></i> แก้ไข
                        </button>
                        <button type="button" class="btn-close ms-2" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>
                <div class="modal-body p-0" style="background-color: #f8fafc;">
                    <div class="row g-3 px-4 py-3">
                        <!-- Left Column: Delivery Info, Stepper, Map -->
                        <div class="col-lg-7">
                            
                            <!-- Stepper Status Tracker -->
                            <div class="card border mb-3 shadow-sm" style="border-radius: 12px; overflow: hidden;">
                                <div class="card-body py-3">
                                    <h6 class="fw-bold mb-3 text-secondary" style="font-size: 0.82rem;"><i class="fas fa-route text-primary me-1"></i> เส้นทางสถานะพัสดุ (Status Tracker)</h6>
                                    <div class="d-flex align-items-center justify-content-between position-relative px-2">
                                        <!-- Stepper Line -->
                                        <div class="position-absolute" style="top: 15px; left: 10%; right: 10%; height: 3px; background-color: #e2e8f0; z-index: 1;">
                                            <div id="step-progress-line" style="width: 0%; height: 100%; background-color: #10b981; transition: width 0.4s ease;"></div>
                                        </div>
                                        <!-- Step 1: Created -->
                                        <div class="text-center position-relative" style="z-index: 2; width: 22%;">
                                            <div class="step-dot mx-auto d-flex align-items-center justify-content-center text-white bg-success" id="step-dot-1" style="width: 30px; height: 30px; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 0 0 2px #10b981; transition: all 0.3s ease;">
                                                <i class="fas fa-plus" style="font-size: 0.75rem;"></i>
                                            </div>
                                            <div class="small fw-bold mt-2" style="font-size: 0.72rem;">คีย์เข้าระบบ</div>
                                            <div class="text-muted" id="step-date-1" style="font-size: 0.65rem;">-</div>
                                        </div>
                                        <!-- Step 2: Assigned -->
                                        <div class="text-center position-relative" style="z-index: 2; width: 22%;">
                                            <div class="step-dot mx-auto d-flex align-items-center justify-content-center text-muted bg-light" id="step-dot-2" style="width: 30px; height: 30px; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 0 0 2px #cbd5e1; transition: all 0.3s ease;">
                                                <i class="fas fa-file-invoice" style="font-size: 0.75rem;"></i>
                                            </div>
                                            <div class="small fw-bold mt-2" style="font-size: 0.72rem;">จัดใบคุมคิว</div>
                                            <div class="text-muted" id="step-date-2" style="font-size: 0.65rem;">-</div>
                                        </div>
                                        <!-- Step 3: Out for Delivery -->
                                        <div class="text-center position-relative" style="z-index: 2; width: 22%;">
                                            <div class="step-dot mx-auto d-flex align-items-center justify-content-center text-muted bg-light" id="step-dot-3" style="width: 30px; height: 30px; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 0 0 2px #cbd5e1; transition: all 0.3s ease;">
                                                <i class="fas fa-truck" style="font-size: 0.75rem;"></i>
                                            </div>
                                            <div class="small fw-bold mt-2" style="font-size: 0.72rem;">ขึ้นรถจัดส่ง</div>
                                            <div class="text-muted" id="step-date-3" style="font-size: 0.65rem;">-</div>
                                        </div>
                                        <!-- Step 4: Success/Delivered -->
                                        <div class="text-center position-relative" style="z-index: 2; width: 22%;">
                                            <div class="step-dot mx-auto d-flex align-items-center justify-content-center text-muted bg-light" id="step-dot-4" style="width: 30px; height: 30px; border-radius: 50%; border: 3px solid #fff; box-shadow: 0 0 0 2px #cbd5e1; transition: all 0.3s ease;">
                                                <i class="fas fa-check" style="font-size: 0.75rem;"></i>
                                            </div>
                                            <div class="small fw-bold mt-2" style="font-size: 0.72rem;">จัดส่งสำเร็จ</div>
                                            <div class="text-muted" id="step-date-4" style="font-size: 0.65rem;">-</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Sender & Receiver Block -->
                            <div class="card border mb-3 shadow-sm" style="border-radius: 12px; overflow: hidden;">
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-5 border-end pb-3 pb-md-0">
                                            <h6 class="fw-bold mb-3 text-secondary" style="font-size: 0.82rem;"><i class="fas fa-warehouse text-primary me-1"></i> ผู้ส่ง (Sender)</h6>
                                            <div class="mb-2">
                                                <label class="text-muted small d-block" style="font-size: 0.7rem;">กลุ่มสาขา / ชื่อสาขา</label>
                                                <span class="fw-bold text-dark" style="font-size: 0.82rem;"><span id="det-branch_group">-</span> / <span id="det-branch_name">-</span></span>
                                            </div>
                                            <div class="mb-2">
                                                <label class="text-muted small d-block" style="font-size: 0.7rem;">ชื่อผู้ส่ง</label>
                                                <span id="det-sender_name" class="fw-bold text-dark" style="font-size: 0.82rem;">-</span>
                                            </div>
                                            <div>
                                                <label class="text-muted small d-block" style="font-size: 0.7rem;">เบอร์โทรศัพท์</label>
                                                <span id="det-sender_phone" class="fw-bold text-dark" style="font-size: 0.82rem;">-</span>
                                            </div>
                                        </div>
                                        <div class="col-md-7 ps-md-3 pt-3 pt-md-0 border-top border-top-md-0">
                                            <h6 class="fw-bold mb-3 text-success" style="font-size: 0.82rem;"><i class="fas fa-user-tag me-1"></i> ผู้รับ (Receiver)</h6>
                                            <div class="row g-2 mb-2">
                                                <div class="col-sm-6">
                                                    <label class="text-muted small d-block" style="font-size: 0.7rem;">ชื่อผู้รับ</label>
                                                    <span id="det-receiver_name" class="fw-bold text-dark" style="font-size: 0.82rem;">-</span>
                                                </div>
                                                <div class="col-sm-6">
                                                    <label class="text-muted small d-block" style="font-size: 0.7rem;">เบอร์โทรศัพท์</label>
                                                    <span id="det-receiver_phone" class="fw-bold text-dark" style="font-size: 0.82rem;">-</span>
                                                </div>
                                            </div>
                                            <div class="row g-2 mb-2">
                                                <div class="col-sm-6">
                                                    <label class="text-muted small d-block" style="font-size: 0.7rem;">จังหวัด</label>
                                                    <span id="det-province" class="fw-bold text-dark" style="font-size: 0.82rem;">-</span>
                                                </div>
                                                <div class="col-sm-6">
                                                    <label class="text-muted small d-block" style="font-size: 0.7rem;">ภูมิภาค</label>
                                                    <span id="det-region" class="fw-bold text-dark" style="font-size: 0.82rem;">-</span>
                                                </div>
                                            </div>
                                            <div class="mb-2">
                                                <label class="text-muted small d-block" style="font-size: 0.7rem;">ที่อยู่ผู้รับแบบย่อ</label>
                                                <span id="det-receiver_address_abbr" class="text-dark d-block" style="font-size: 0.76rem; background-color: #f8fafc; border: 1px solid #e2e8f0; padding: 4px 8px; border-radius: 6px;">-</span>
                                            </div>
                                            <div>
                                                <label class="text-muted small d-block" style="font-size: 0.7rem;">ที่อยู่ผู้รับเต็ม</label>
                                                <span id="det-receiver_address" class="text-dark d-block" style="font-size: 0.76rem; background-color: #f8fafc; border: 1px solid #e2e8f0; padding: 6px 8px; border-radius: 6px; white-space: pre-wrap;">-</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Parcel Specs -->
                            <div class="card border mb-3 shadow-sm" style="border-radius: 12px; overflow: hidden;">
                                <div class="card-body">
                                    <h6 class="fw-bold mb-3 text-secondary" style="font-size: 0.82rem;"><i class="fas fa-box-open text-primary me-1"></i> รายละเอียดพัสดุ (Specifications)</h6>
                                    <div class="row g-2 text-center">
                                        <div class="col-3 border-end">
                                            <label class="text-muted small d-block" style="font-size: 0.68rem;">น้ำหนัก</label>
                                            <span class="fw-bold text-dark" style="font-size: 0.92rem;"><span id="det-weight">-</span> <small class="text-muted" style="font-size: 0.7rem;">กก.</small></span>
                                        </div>
                                        <div class="col-3 border-end">
                                            <label class="text-muted small d-block" style="font-size: 0.68rem;">ขนาด (กxยxส)</label>
                                            <span class="fw-bold text-dark" style="font-size: 0.92rem;"><span id="det-dimensions">-</span> <small class="text-muted" style="font-size: 0.7rem;">ซม.</small></span>
                                        </div>
                                        <div class="col-3 border-end">
                                            <label class="text-muted small d-block" style="font-size: 0.68rem;">จำนวน</label>
                                            <span class="fw-bold text-dark" style="font-size: 0.92rem;"><span id="det-quantity">-</span> <small class="text-muted" id="det-unit_name" style="font-size: 0.7rem;">ชิ้น</small></span>
                                        </div>
                                        <div class="col-3">
                                            <label class="text-muted small d-block" style="font-size: 0.68rem;">ราคา/หน่วย</label>
                                            <span class="fw-bold text-dark" style="font-size: 0.92rem;">฿<span id="det-unit_price">-</span></span>
                                        </div>
                                        <div class="col-12 text-start mt-2 pt-2 border-top">
                                            <label class="text-muted small d-block" style="font-size: 0.7rem;">รายละเอียดสินค้า</label>
                                            <span id="det-parcel_details" class="text-dark small d-block" style="font-size: 0.78rem;">-</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Map Card -->
                            <div class="card border mb-3 shadow-sm" style="border-radius: 12px; overflow: hidden;">
                                <div class="card-body p-2">
                                    <div class="d-flex align-items-center justify-content-between px-2 py-1 mb-2">
                                        <span class="fw-bold text-secondary" style="font-size: 0.82rem;"><i class="fas fa-map-location-dot text-primary me-1"></i> พิกัดจัดส่งพัสดุ (Map Pin)</span>
                                        <div id="det-loc_coordinates">-</div>
                                    </div>
                                    <div id="details-map" class="w-100" style="height: 180px; border-radius: 8px; border: 1px solid #e2e8f0; background-color: #f1f5f9;">
                                        <!-- Leaflet Map Container -->
                                    </div>
                                    <div id="details-map-placeholder" class="w-100 d-none d-flex flex-column align-items-center justify-content-center text-muted" style="height: 180px; border-radius: 8px; border: 1px solid #e2e8f0; background-color: #f8fafc;">
                                        <i class="fas fa-map-marked-alt mb-2" style="font-size: 2.2rem; color: #94a3b8;"></i>
                                        <span style="font-size: 0.8rem;">ไม่มีข้อมูลพิกัดแผนที่สำหรับออเดอร์นี้</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Right Column: Sidebar (Financials & System Control) -->
                        <div class="col-lg-5">
                            
                            <!-- Financial Overview Card -->
                            <div class="card border mb-3 shadow-sm bg-white" style="border-radius: 12px; overflow: hidden;">
                                <div class="card-body">
                                    <h6 class="fw-bold mb-3 text-secondary" style="font-size: 0.82rem;"><i class="fas fa-wallet text-primary me-1"></i> ข้อมูลทางการเงิน (Financial Summary)</h6>
                                    
                                    <!-- Payment Method Block -->
                                    <div class="d-flex justify-content-between align-items-center mb-3 p-2 bg-light rounded border" style="border-radius: 8px;">
                                        <div>
                                            <span class="text-muted small d-block" style="font-size: 0.68rem; line-height: 1.2;">ประเภทการชำระ</span>
                                            <span class="fw-bold text-dark" style="font-size: 0.82rem;" id="det-payment_method">-</span>
                                        </div>
                                        <div class="text-end">
                                            <div class="mb-1">
                                                 <span class="text-muted small" style="font-size: 0.68rem;">บัญชี BS:</span>
                                                 <span class="text-dark fw-bold" style="font-size: 0.78rem;"><span id="det-bs_bank">-</span> (<span id="det-bs_bank_account">-</span>)</span>
                                             </div>
                                             <div>
                                                 <span class="text-muted small" style="font-size: 0.68rem;">บัญชี COD:</span>
                                                 <span class="text-dark fw-bold" style="font-size: 0.78rem;"><span id="det-cod_bank">-</span> (<span id="det-cod_bank_account">-</span>)</span>
                                             </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Billing Details -->
                                    <div class="row g-2 border-bottom pb-2 mb-2" style="font-size: 0.82rem;">
                                        <div class="col-6">
                                            <span class="text-muted">ยอดเงินออเดอร์</span>
                                        </div>
                                        <div class="col-6 text-end">
                                            <span class="fw-bold text-dark">฿<span id="det-order_total">-</span></span>
                                        </div>
                                        <div class="col-6">
                                            <span class="text-muted">ส่วนลด</span>
                                        </div>
                                        <div class="col-6 text-end text-danger">
                                            <span class="fw-bold">-฿<span id="det-discount">-</span></span>
                                        </div>
                                        <div class="col-6 d-flex align-items-center">
                                            <span class="fw-bold text-dark">ยอดเงินสุทธิ</span>
                                        </div>
                                        <div class="col-6 text-end">
                                            <span class="fw-bold text-primary" style="font-size: 1.1rem;">฿<span id="det-net_profit_sum">-</span></span>
                                        </div>
                                    </div>
                                    
                                    <!-- COD Details -->
                                    <div class="row g-2 pt-1" style="font-size: 0.82rem;">
                                        <div class="col-6">
                                            <span class="text-muted">ยอด COD (ตั้งรับ)</span>
                                        </div>
                                        <div class="col-6 text-end">
                                            <span class="fw-bold text-danger">฿<span id="det-cod_amount">-</span></span>
                                        </div>
                                        <div class="col-6">
                                            <span class="text-muted">ยอด COD (รับจริง)</span>
                                        </div>
                                        <div class="col-6 text-end">
                                            <span class="fw-bold text-success">฿<span id="det-cod_actual">-</span></span>
                                        </div>
                                        <div class="col-6">
                                            <span class="text-muted">ยอดเก็บปลายทาง (Dest)</span>
                                        </div>
                                        <div class="col-6 text-end">
                                            <span class="fw-bold text-dark">฿<span id="det-dest_collect_amount">-</span></span>
                                        </div>
                                        <div class="col-6">
                                            <span class="text-muted">อัตราคอมมิชชัน</span>
                                        </div>
                                        <div class="col-6 text-end">
                                            <span class="fw-bold text-dark"><span id="det-commission_rate">-</span>%</span>
                                        </div>
                                        <div class="col-6">
                                            <span class="text-muted">ยอดค่าขนส่งใบคุม</span>
                                        </div>
                                        <div class="col-6 text-end">
                                            <span class="fw-bold text-dark">฿<span id="det-voucher_total">-</span></span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Driver Dispatch Control Card -->
                            <div class="card border mb-3 shadow-sm bg-white d-none" style="border-radius: 12px; overflow: hidden;">
                                <div class="card-body" style="font-size: 0.82rem;">
                                    <h6 class="fw-bold mb-3 text-secondary" style="font-size: 0.82rem;"><i class="fas fa-truck-ramp-box text-primary me-1"></i> จัดการงานเดินรถ (Dispatch Info)</h6>
                                    
                                    <div class="mb-3">
                                        <label class="text-muted small d-block" style="font-size: 0.7rem; line-height: 1.2;">คนขับที่ถือใบส่งของจริง</label>
                                        <span id="det-active_driver_name" class="fw-bold text-primary d-block" style="font-size: 0.86rem;">-</span>
                                    </div>
                                    <div class="row g-2 mb-2 border-bottom pb-2">
                                        <div class="col-6">
                                            <label class="text-muted small d-block" style="font-size: 0.7rem; line-height: 1.2;">คนขับในไฟล์อ้างอิง</label>
                                            <span id="det-latest_driver" class="fw-bold text-dark">-</span>
                                        </div>
                                        <div class="col-6">
                                            <label class="text-muted small d-block" style="font-size: 0.7rem; line-height: 1.2;">เบอร์ติดต่อคนขับ</label>
                                            <span id="det-latest_driver_phone" class="fw-bold text-dark">-</span>
                                        </div>
                                    </div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-6">
                                            <label class="text-muted small d-block" style="font-size: 0.7rem; line-height: 1.2;">ใบคุมล่าสุด (Col AQ)</label>
                                            <span id="det-latest_voucher" class="fw-bold text-dark">-</span>
                                        </div>
                                        <div class="col-6">
                                            <label class="text-muted small d-block" style="font-size: 0.7rem; line-height: 1.2;">ล็อกโดยใบคุม (Col AO)</label>
                                            <span id="det-locked_by_voucher" class="fw-bold text-dark">-</span>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="text-muted small d-block" style="font-size: 0.7rem; line-height: 1.2;">วันที่จัดส่งสำเร็จ (Col AP)</label>
                                        <span id="det-delivered_date" class="fw-bold text-dark">-</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Metadata System Card -->
                            <div class="card border mb-3 shadow-sm bg-light bg-opacity-20" style="border-radius: 12px; border-style: dashed !important; overflow: hidden;">
                                <div class="card-body py-2 px-3" style="font-size: 0.72rem; line-height: 1.45;">
                                    <div class="d-flex justify-content-between text-muted">
                                        <span>นำเข้าอ้างอิง:</span>
                                        <span class="fw-bold text-dark" id="det-ref_no">-</span>
                                    </div>
                                    <div class="d-flex justify-content-between text-muted">
                                        <span>ผู้แลการขาย:</span>
                                        <span class="fw-bold text-dark" id="det-sales">-</span>
                                    </div>
                                    <div class="d-flex justify-content-between text-muted">
                                        <span>บันทึกโดย:</span>
                                        <span class="fw-bold text-dark" id="det-created_by">-</span>
                                    </div>
                                    <div class="d-flex justify-content-between text-muted">
                                        <span>บันทึกเมื่อ:</span>
                                        <span class="fw-bold text-dark" id="det-created_date">-</span>
                                    </div>
                                    <div class="mt-1 pt-1 border-top">
                                        <span class="text-muted small d-block">หมายเหตุระบบ:</span>
                                        <span class="text-dark fw-bold" id="det-network_notes" style="font-size: 0.7rem;">-</span>
                                    </div>
                                </div>
                            </div>
                            
                        </div>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">ปิดหน้าจอ</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Floating Bulk Actions Bar -->
    <div id="floating-bulk-actions" class="floating-bulk-bar d-none">
        <div class="container-fluid d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-2">
                <span class="bulk-selected-badge bg-primary text-white"><i class="fas fa-check-double me-1"></i> <span id="bulk-selected-count">0</span> รายการ</span>
                <span class="text-white small d-none d-md-inline">ออเดอร์งานขนส่งถูกเลือกอยู่</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" id="btn-bulk-print-slip" class="btn btn-sm btn-success text-white shadow-sm hover-scale">
                    <i class="fas fa-receipt me-1"></i> พิมพ์ใบเสร็จ (80mm)
                </button>
                <button type="button" id="btn-bulk-print-sticker" class="btn btn-sm btn-primary text-white shadow-sm hover-scale">
                    <i class="fas fa-barcode me-1"></i> พิมพ์สติ๊กเกอร์ (10x8)
                </button>
                <button type="button" id="btn-bulk-clear" class="btn btn-sm btn-outline-light border-0 text-white">
                    ยกเลิกการเลือก
                </button>
            </div>
        </div>
    </div>

    <style>
    .floating-bulk-bar {
        position: fixed;
        bottom: 24px;
        left: 50%;
        transform: translateX(-50%);
        width: 90%;
        max-width: 800px;
        background: rgba(15, 23, 42, 0.9);
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        border: 1px solid rgba(255, 255, 255, 0.1);
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        border-radius: 12px;
        padding: 12px 20px;
        z-index: 1050;
        transition: all 0.35s cubic-bezier(0.16, 1, 0.3, 1);
    }
    .bulk-selected-badge {
        padding: 6px 12px;
        border-radius: 6px;
        font-size: 0.82rem;
        font-weight: 600;
    }
    .hover-scale {
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .hover-scale:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    }
    </style>

    <!-- Modal: Print after manual order creation -->
    <div class="modal fade" id="printAfterCreateModal" tabindex="-1" aria-labelledby="printAfterCreateModalLabel" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-sm" style="max-width: 400px;">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
                <div class="modal-body p-4 text-center">
                    <div class="mb-3">
                        <div class="success-icon-ring bg-success bg-opacity-10 text-success mx-auto d-flex align-items-center justify-content-center" style="width: 70px; height: 70px; border-radius: 50%;">
                            <i class="fas fa-check-circle" style="font-size: 3rem;"></i>
                        </div>
                    </div>
                    <h5 class="fw-bold mb-2 text-dark">บันทึกออเดอร์สำเร็จ!</h5>
                    <p class="text-muted small px-2 mb-4" id="printAfterCreateMessage">
                        คีย์ออเดอร์งานขนส่งเรียบร้อยแล้ว จำนวน 0 รายการพัสดุ
                    </p>
                    
                    <div class="d-grid gap-2 mb-3">
                        <button type="button" id="btn-print-create-slip" class="btn btn-success text-white py-2 fw-bold hover-scale" style="border-radius: 10px; font-size: 0.88rem;">
                            <i class="fas fa-receipt me-2"></i> พิมพ์สลิปใบเสร็จ (80mm)
                        </button>
                        <button type="button" id="btn-print-create-sticker" class="btn btn-primary text-white py-2 fw-bold hover-scale" style="border-radius: 10px; font-size: 0.88rem;">
                            <i class="fas fa-barcode me-2"></i> พิมพ์สติ๊กเกอร์ (10x8 ซม.)
                        </button>
                    </div>
                    
                    <div class="text-center">
                        <button type="button" id="btn-print-create-close" class="btn btn-link text-decoration-none text-muted small py-1" style="font-size: 0.8rem;">
                            เสร็จสิ้น (ปิดหน้าต่าง)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
    .success-icon-ring {
        animation: scaleInCheck 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    }
    @keyframes scaleInCheck {
        from { transform: scale(0.5); opacity: 0; }
        to { transform: scale(1); opacity: 1; }
    }
    </style>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    
    <script>
    function getOrderTypeBadgeJS(orderNo) {
        if (!orderNo) return '';
        orderNo = orderNo.trim();
        if (orderNo.toUpperCase().startsWith('SO1-')) {
            return '<span class="badge" style="background-color: rgba(46, 125, 50, 0.12); color: #2e7d32; border: 1px solid rgba(46, 125, 50, 0.2); font-size: 0.72rem; font-weight: 600; padding: 3px 8px; border-radius: 4px; display: inline-flex; align-items: center;"><i class="fas fa-arrow-circle-up me-1"></i>ต้นทาง</span>';
        } else if (orderNo.toUpperCase().startsWith('SO2-')) {
            return '<span class="badge" style="background-color: rgba(21, 101, 192, 0.12); color: #1565c0; border: 1px solid rgba(21, 101, 192, 0.2); font-size: 0.72rem; font-weight: 600; padding: 3px 8px; border-radius: 4px; display: inline-flex; align-items: center;"><i class="fas fa-arrow-circle-down me-1"></i>ปลายทาง</span>';
        } else if (orderNo.toUpperCase().startsWith('SO3-')) {
            return '<span class="badge" style="background-color: rgba(239, 108, 0, 0.12); color: #ef6c00; border: 1px solid rgba(239, 108, 0, 0.2); font-size: 0.72rem; font-weight: 600; padding: 3px 8px; border-radius: 4px; display: inline-flex; align-items: center;"><i class="fas fa-credit-card me-1"></i>เครดิต</span>';
        }
        return '';
    }

    jQuery(function($) {
        toastr.options = {
            "closeButton": true,
            "progressBar": true,
            "positionClass": "toast-top-right",
            "timeOut": "5000",
            "extendedTimeOut": "2000"
        };

        const formMessage = <?php echo json_encode($form_message); ?>;
        const formError = <?php echo json_encode($form_error); ?>;
        const importWarnings = <?php echo json_encode($import_warnings); ?>;
        const importErrorFile = <?php echo json_encode($import_error_file); ?>;

        const csrfToken = <?php echo json_encode($csrfToken); ?>;

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, function(ch) {
                return ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                })[ch];
            });
        }

        function postAction(action, values = {}) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = <?php echo json_encode(BASE_URL . 'pages/create_job.php'); ?>;

            const fields = Object.assign({ action, csrf_token: csrfToken }, values);
            Object.entries(fields).forEach(([name, value]) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            });

            document.body.appendChild(form);
            form.submit();
        }

        if (formMessage) {
            toastr.success(formMessage);
        }
        if (formError) {
            toastr.error(formError);
        }
        
        if (importWarnings.length > 0) {
            let warningTitle = "มีคำเตือนการนำเข้า";
            let warningMsg = "<ul style='max-height: 200px; overflow-y: auto; list-style-position: inside; padding-left: 0; margin-bottom: 0;'>";
            importWarnings.forEach(w => warningMsg += `<li>${escapeHtml(w)}</li>`);
            warningMsg += "</ul>";
            
            if (importErrorFile) {
                warningTitle = "มีบางรายการนำเข้าไม่สำเร็จ";
                warningMsg += `<br><p class="text-center mt-2 mb-0">
                                <a href="<?php echo BASE_URL; ?>actions/download_error.php?filetype=sales_order" 
                                   target="_blank" 
                                   class="btn btn-danger btn-sm" 
                                   style="text-decoration: none; color: white;">
                                    <i class="fas fa-file-excel"></i> ดาวน์โหลดไฟล์รายการที่ล้มเหลว
                                </a>
                               </p>`;
            }

            toastr.warning(warningMsg, warningTitle, {
                "closeButton": true,
                "progressBar": true,
                "timeOut": "15000",
                "extendedTimeOut": "5000",
                "escapeHtml": false
            });
        }

        // --- Client-Side Excel Preview inside Import Modal ---
        $('#excel_file').on('change', function(e) {
            const file = e.target.files[0];
            if (!file) return;
            
            const reader = new FileReader();
            reader.onload = function(evt) {
                try {
                    const data = new Uint8Array(evt.target.result);
                    const workbook = XLSX.read(data, {type: 'array', cellDates: true});
                    const firstSheetName = workbook.SheetNames[0];
                    const worksheet = workbook.Sheets[firstSheetName];
                    
                    const rows = XLSX.utils.sheet_to_json(worksheet, {header: 1, raw: false});
                    if (rows.length < 2) {
                        toastr.error('ไม่พบแถวข้อมูลในไฟล์ Excel');
                        return;
                    }
                    
                    const headerRow = rows[0];
                    const tbody = $('#import-preview-tbody').empty();
                    const thead = $('#import-preview-thead').empty();
                    
                    const showColsCount = Math.min(headerRow.length, 12);
                    
                    // Add Col headers A, B, C..
                    let headerHtml = '';
                    for (let i = 0; i < showColsCount; i++) {
                        const colLetter = String.fromCharCode(65 + i);
                        headerHtml += `<th>Col ${colLetter}<br><span class="text-warning fw-normal">${escapeHtml(headerRow[i] || '-')}</span></th>`;
                    }
                    thead.html(headerHtml);
                    
                    // Show first 5 data rows
                    const previewRowsCount = Math.min(rows.length, 6);
                    for (let r = 1; r < previewRowsCount; r++) {
                        const dataRow = rows[r];
                        let trHtml = '<tr>';
                        for (let c = 0; c < showColsCount; c++) {
                            const val = dataRow[c] !== undefined ? dataRow[c] : '';
                            let cellStyle = '';
                            if (c === 1) cellStyle = 'font-weight: bold; color: #0d6efd;'; // Col B Tracking
                            if (c === 12) cellStyle = 'font-weight: bold; color: #198754;'; // Col M Branch
                            trHtml += `<td style="${cellStyle}">${escapeHtml(val)}</td>`;
                        }
                        trHtml += '</tr>';
                        tbody.append(trHtml);
                    }
                    
                    $('#import-preview-summary').html(`
                        <span class="badge bg-success-light text-success"><i class="fas fa-check-circle"></i> อ่านไฟล์สำเร็จ</span> 
                        พบออเดอร์งานส่งทั้งหมด <strong>${rows.length - 1}</strong> แถว และ <strong>${headerRow.length}</strong> คอลัมน์ข้อมูล
                    `);
                    $('#import-preview-wrapper').removeClass('d-none');
                } catch (err) {
                    console.error(err);
                    toastr.error('ไม่สามารถจำลองการอ่านไฟล์ Excel: ' + err.message);
                }
            };
            reader.readAsArrayBuffer(file);
        });

        // --- Bind Detailed View Button ---
        $(document).on('click', '.view-order-btn', function() {
            const btn = $(this);
            const data = btn.data('order');
            
            // Header Info
            $('#det-tracking-title').text(data.tracking_no || '-');
            
            // Sender
            $('#det-branch_group').text(data.branch_group || '-');
            $('#det-branch_name').text(data.branch_name || '-');
            $('#det-sender_name').text(data.sender_name || '-');
            $('#det-sender_phone').text(data.sender_phone || '-');
            
            // Receiver
            $('#det-receiver_name').text(data.receiver_name || '-');
            $('#det-receiver_phone').text(data.receiver_phone || '-');
            $('#det-province').text(data.province || '-');
            $('#det-region').text(data.region || '-');
            $('#det-receiver_address_abbr').text(data.receiver_address_abbr || '-');
            $('#det-receiver_address').text(data.receiver_address || '-');
            
            // Dimensions & Specs
            $('#det-weight').text(Number(data.weight || 0).toFixed(3));
            $('#det-dimensions').text(`${data.width || '0'} x ${data.length || '0'} x ${data.height || '0'}`);
            $('#det-quantity').text(data.quantity || '0');
            $('#det-unit_name').text(data.unit_name || 'ชิ้น');
            $('#det-unit_price').text(Number(data.unit_price || 0).toLocaleString('en-US', {minimumFractionDigits: 2}));
            $('#det-parcel_details').text(data.parcel_details || '-');
            
            // Financials
            let payMethodText = data.payment_method || '-';
            if (data.payment_type) payMethodText += ` (${data.payment_type})`;
            if (data.payment_term) payMethodText += ` - ${data.payment_term}`;
            $('#det-payment_method').text(payMethodText);
            $('#det-bs_bank').text(data.bs_bank || '-');
            $('#det-bs_bank_account').text(data.bs_bank_account || '-');
            $('#det-cod_bank').text(data.cod_bank || '-');
            $('#det-cod_bank_account').text(data.cod_bank_account || '-');
            
            $('#det-order_total').text(Number(data.order_total || 0).toLocaleString('en-US', {minimumFractionDigits: 2}));
            $('#det-discount').text(Number(data.discount || 0).toLocaleString('en-US', {minimumFractionDigits: 2}));
            
            // Net Profit (Order Total - Discount)
            const netVal = Number(data.order_total || 0) - Number(data.discount || 0);
            $('#det-net_profit_sum').text(netVal.toLocaleString('en-US', {minimumFractionDigits: 2}));
            
            $('#det-cod_amount').text(Number(data.cod_amount || 0).toLocaleString('en-US', {minimumFractionDigits: 2}));
            $('#det-cod_actual').text(Number(data.cod_actual || 0).toLocaleString('en-US', {minimumFractionDigits: 2}));
            $('#det-dest_collect_amount').text(Number(data.dest_collect_amount || 0).toLocaleString('en-US', {minimumFractionDigits: 2}));
            $('#det-commission_rate').text(data.commission_rate || '0');
            $('#det-voucher_total').text(Number(data.voucher_total || 0).toLocaleString('en-US', {minimumFractionDigits: 2}));
            
            // Dispatch Info
            $('#det-active_driver_name').html(data.active_driver_name ? `<i class="fas fa-truck me-1"></i><strong>${escapeHtml(data.active_driver_name)}</strong>` : '<span class="text-muted">ยังไม่จัดคิวเดินรถ</span>');
            $('#det-latest_driver').text(data.latest_driver || '-');
            $('#det-latest_driver_phone').text(data.latest_driver_phone || '-');
            $('#det-latest_voucher').text(data.latest_voucher || '-');
            $('#det-locked_by_voucher').text(data.locked_by_voucher || '-');
            $('#det-delivered_date').text(data.delivered_date || '-');
            
            // Metadata System Card
            $('#det-ref_no').text(data.ref_no || '-');
            $('#det-sales').text(data.sales || '-');
            $('#det-created_by').text(data.created_by || '-');
            $('#det-created_date').text(data.created_date || '-');
            $('#det-network_notes').text(data.network_notes || '-');

            // --- Stepper Status Tracker Logic ---
            const status = data.active_delivery_status || '';
            const loc = data.current_loc || '';
            const lockedVoucher = data.locked_by_voucher || '';
            const driverName = data.active_driver_name || '';
            const deliveredDate = data.delivered_date || '';

            // Reset dots
            $('.step-dot').removeClass('bg-success text-white bg-warning bg-primary bg-danger text-muted bg-light').addClass('bg-light text-muted');
            $('#step-dot-1, #step-dot-2, #step-dot-3, #step-dot-4').html('');
            $('#step-dot-1').html('<i class="fas fa-plus" style="font-size: 0.75rem;"></i>');
            $('#step-dot-2').html('<i class="fas fa-file-invoice" style="font-size: 0.75rem;"></i>');
            $('#step-dot-3').html('<i class="fas fa-truck" style="font-size: 0.75rem;"></i>');
            $('#step-dot-4').html('<i class="fas fa-check" style="font-size: 0.75rem;"></i>');
            
            $('#step-progress-line').css('width', '0%');
            $('#step-date-1, #step-date-2, #step-date-3, #step-date-4').text('-');

            // Step 1: Created (Always checked)
            $('#step-dot-1').removeClass('bg-light text-muted').addClass('bg-success text-white');
            $('#step-date-1').text(data.order_date ? data.order_date.split(' ')[0] : '-');
            let progressWidth = 0;

            // Step 2: Dispatched
            if (lockedVoucher) {
                $('#step-dot-2').removeClass('bg-light text-muted').addClass('bg-success text-white');
                $('#step-date-2').text(lockedVoucher.substring(0, 8));
                progressWidth = 33;
            }

            // Step 3: Out for Delivery
            if (driverName) {
                $('#step-dot-2').removeClass('bg-light text-muted').addClass('bg-success text-white');
                $('#step-dot-3').removeClass('bg-light text-muted').addClass('bg-primary text-white');
                $('#step-date-3').text(driverName.split(' ')[0]);
                progressWidth = 66;
            }

            // Step 4: Success/Fail
            if (loc === 'SUCCESS' || status === 'จัดส่งสำเร็จ') {
                $('#step-dot-2').removeClass('bg-light text-muted bg-primary bg-warning').addClass('bg-success text-white');
                $('#step-dot-3').removeClass('bg-light text-muted bg-primary bg-warning').addClass('bg-success text-white');
                $('#step-dot-4').removeClass('bg-light text-muted').addClass('bg-success text-white');
                $('#step-date-4').text(deliveredDate ? deliveredDate.split(' ')[0] : '-');
                progressWidth = 100;
            } else if (status === 'ส่งไม่สำเร็จ' || status === 'เลื่อนการจัดส่ง') {
                $('#step-dot-4').removeClass('bg-light text-muted').addClass('bg-danger text-white');
                $('#step-dot-4').html('<i class="fas fa-times" style="font-size: 0.75rem;"></i>');
                $('#step-date-4').text(status);
                progressWidth = 100;
            }

            $('#step-progress-line').css('width', progressWidth + '%');

            // --- Leaflet Mini Map Handler ---
            const coords = data.loc_coordinates || '';
            if (window.detailsMapInstance) {
                window.detailsMapInstance.remove();
                window.detailsMapInstance = null;
            }

            if (coords) {
                const parts = coords.split(',');
                const lat = parseFloat(parts[0]);
                const lng = parseFloat(parts[1]);

                if (!isNaN(lat) && !isNaN(lng)) {
                    $('#details-map').removeClass('d-none');
                    $('#details-map-placeholder').addClass('d-none');
                    $('#det-loc_coordinates').html(`<span class="badge bg-success-light text-success"><i class="fas fa-map-marker-alt me-1"></i>${lat.toFixed(5)}, ${lng.toFixed(5)}</span>`);

                    // Save coords to initialize on modal shown event
                    window.detailsMapData = { lat: lat, lng: lng, title: data.receiver_name || 'จุดจัดส่ง' };
                } else {
                    coordsFallback();
                }
            } else {
                coordsFallback();
            }

            function coordsFallback() {
                $('#details-map').addClass('d-none');
                $('#details-map-placeholder').removeClass('d-none');
                $('#det-loc_coordinates').html('<span class="badge bg-danger-light text-danger"><i class="fas fa-exclamation-triangle me-1"></i>ไม่มีพิกัด</span>');
                window.detailsMapData = null;
            }

            // --- Header Quick Actions Binding ---
            $('#det-btn-print-slip').off('click').on('click', function() {
                if (data.id) window.open(`print_slip.php?id=${data.id}`, '_blank');
            });

            $('#det-btn-print-sticker').off('click').on('click', function() {
                if (data.id) window.open(`print_sticker.php?id=${data.id}`, '_blank');
            });

            $('#det-btn-edit').off('click').on('click', function() {
                $('#detailsModal').modal('hide');
                if (data.id) window.location.href = `edit_order.php?id=${data.id}`;
            });

            $('#detailsModal').modal('show');
        });

        // Initialize Leaflet Map when detailsModal transition finishes showing
        $('#detailsModal').on('shown.bs.modal', function () {
            if (window.detailsMapData) {
                const mapData = window.detailsMapData;
                if (window.detailsMapInstance) {
                    window.detailsMapInstance.remove();
                }
                window.detailsMapInstance = L.map('details-map').setView([mapData.lat, mapData.lng], 15);
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap contributors'
                }).addTo(window.detailsMapInstance);

                L.marker([mapData.lat, mapData.lng]).addTo(window.detailsMapInstance)
                    .bindPopup(`<strong>${escapeHtml(mapData.title)}</strong>`)
                    .openPopup();

                setTimeout(() => {
                    if (window.detailsMapInstance) {
                        window.detailsMapInstance.invalidateSize();
                    }
                }, 100);
            }
        });

        // Cleanup Map instance when detailsModal is hidden
        $('#detailsModal').on('hidden.bs.modal', function () {
            if (window.detailsMapInstance) {
                window.detailsMapInstance.remove();
                window.detailsMapInstance = null;
            }
            window.detailsMapData = null;
        });

        // --- Bind Delete Button ---
        const tableBody = document.querySelector('.table tbody');
        if (tableBody) {
            tableBody.addEventListener('click', function(e) {
                const deleteButton = e.target.closest('.delete-order-btn');
                if (deleteButton) {
                    e.preventDefault();
                    const orderId = deleteButton.dataset.id;
                    let safeOrderName = '';
                    const orderName = deleteButton.dataset.name || `รายการ ID ${orderId}`;
                    safeOrderName = escapeHtml(orderName);
                    if (typeof window.showGenericConfirm === 'function') {
                        showGenericConfirm({
                            icon: '<i class="fas fa-trash-alt text-danger"></i>',
                            title: 'ยืนยันการลบ',
                            text: `คุณต้องการลบออเดอร์งานส่ง "${safeOrderName}" ใช่หรือไม่? การดำเนินการนี้ไม่สามารถย้อนกลับได้`,
                            okButtonClass: 'btn-danger',
                            okButtonText: 'ยืนยันลบ',
                            onConfirm: function() {
                                postAction('delete', { id: orderId });
                            }
                        });
                    } else {
                        if (confirm(`คุณต้องการลบออเดอร์งานส่ง "${orderName}" ใช่หรือไม่?`)) {
                            postAction('delete', { id: orderId });
                        }
                    }
                }
            });
        }
        $(document).on('click', '#btn-clear-all', function(e) {
            e.preventDefault();
            if (typeof window.showGenericConfirm === 'function') {
                showGenericConfirm({
                    icon: '<i class="fas fa-exclamation-triangle text-danger" style="font-size: 3rem;"></i>',
                    title: 'ยืนยันการล้างข้อมูลทั้งหมด',
                    text: 'คุณต้องการลบข้อมูลออเดอร์งานส่งและคิวจัดส่งทั้งหมดในระบบใช่หรือไม่? ข้อมูลทั้งหมดจะถูกลบถาวรและไม่สามารถกู้คืนได้!',
                    okButtonClass: 'btn-danger',
                    okButtonText: 'ล้างข้อมูลทั้งหมด',
                    onConfirm: function() {
                        postAction('clear_all');
                    }
                });
            } else {
                if (confirm('คุณต้องการลบข้อมูลออเดอร์งานส่งและคิวจัดส่งทั้งหมดใช่หรือไม่? (การดำเนินการนี้ไม่สามารถย้อนกลับได้)')) {
                    postAction('clear_all');
                }
            }
        });

        // --- Selection & Batch Printing Logic ---
        const $selectAll = $('#selectAllOrders');
        const $floatingBar = $('#floating-bulk-actions');
        const $selectedCount = $('#bulk-selected-count');

        function toggleFloatingActionsBar() {
            const checkedCount = $('.order-checkbox:checked').length;
            $selectedCount.text(checkedCount);
            if (checkedCount > 0) {
                $floatingBar.removeClass('d-none');
            } else {
                $floatingBar.addClass('d-none');
            }
        }

        // Master select checkbox
        $selectAll.on('change', function() {
            const isChecked = $(this).prop('checked');
            $('.order-checkbox').prop('checked', isChecked);
            toggleFloatingActionsBar();
        });

        // Individual checkboxes
        $(document).on('change', '.order-checkbox', function() {
            const totalCheckbox = $('.order-checkbox').length;
            const checkedCheckbox = $('.order-checkbox:checked').length;
            $selectAll.prop('checked', totalCheckbox === checkedCheckbox);
            toggleFloatingActionsBar();
        });

        // Clear Selection
        $('#btn-bulk-clear').on('click', function() {
            $selectAll.prop('checked', false);
            $('.order-checkbox').prop('checked', false);
            toggleFloatingActionsBar();
        });

        // Bulk Print Slip
        $('#btn-bulk-print-slip').on('click', function() {
            const ids = $('.order-checkbox:checked').map(function() {
                return $(this).data('id');
            }).get().join(',');
            if (ids) {
                window.open(`print_slip.php?ids=${ids}`, '_blank');
            }
        });

        // Bulk Print Sticker
        $('#btn-bulk-print-sticker').on('click', function() {
            const ids = $('.order-checkbox:checked').map(function() {
                return $(this).data('id');
            }).get().join(',');
            if (ids) {
                window.open(`print_sticker.php?ids=${ids}`, '_blank');
            }
        });

        // --- Post-Save Print Dialog Logic ---
        window.lastCreatedIds = [];

        $('#btn-print-create-slip').on('click', function() {
            if (window.lastCreatedIds.length > 0) {
                window.open(`print_slip.php?ids=${window.lastCreatedIds.join(',')}`, '_blank');
            }
        });

        $('#btn-print-create-sticker').on('click', function() {
            if (window.lastCreatedIds.length > 0) {
                window.open(`print_sticker.php?ids=${window.lastCreatedIds.join(',')}`, '_blank');
            }
        });

        $('#btn-print-create-close').on('click', function() {
            $('#printAfterCreateModal').modal('hide');
            window.location.reload();
        });

        // Also reload when printAfterCreateModal is hidden by other means
        $('#printAfterCreateModal').on('hidden.bs.modal', function () {
            window.location.reload();
        });
    });
    </script>
</body>
</html>
