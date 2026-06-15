<?php
date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$currentUser = getCurrentUser();
$salesOrderManager = $currentUser['managers']['sales_order'] ?? null;
$customerManager = $currentUser['managers']['customer'] ?? null;
$page_title = "คีย์ออเดอร์งานขนส่งใหม่";

// --- Handle Manual Create Request ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create' && $salesOrderManager) {
    header('Content-Type: application/json');
    $orderDate = sanitize($_POST['order_date'] ?? '');
    $orderType = sanitize($_POST['order_type'] ?? '');
    $orderNoSuffix = sanitize($_POST['order_no_suffix'] ?? '');
    $orderNo = $orderType . $orderNoSuffix;
    $customerId = (int)($_POST['customer_id'] ?? 0);
    $sales = sanitize($_POST['sales'] ?? '');
    $shipperProvider = sanitize($_POST['shipper_provider'] ?? 'BS');
    $serviceType = sanitize($_POST['service_type'] ?? 'Standard');
    $refNo = sanitize($_POST['ref_no'] ?? '');
    $paymentMethod = sanitize($_POST['payment_method'] ?? 'เงินสด');
    $paymentRefNo = sanitize($_POST['payment_ref_no'] ?? '');
    $networkNotes = sanitize($_POST['network_notes'] ?? '');
    $bsBank = sanitize($_POST['bs_bank'] ?? '');
    $bsBankAccount = sanitize($_POST['bs_bank_account'] ?? '');
    $codBank = sanitize($_POST['cod_bank'] ?? '');
    $codBankAccount = sanitize($_POST['cod_bank_account'] ?? '');
    
    // Sender Info
    $senderName = sanitize($_POST['sender_name'] ?? '');
    $senderPhone = sanitize($_POST['sender_phone'] ?? '');

    // Receiver Info
    $receiverName = sanitize($_POST['receiver_name'] ?? '');
    $receiverPhone = sanitize($_POST['receiver_phone'] ?? '');
    $receiverProvince = sanitize($_POST['receiver_province'] ?? '');
    
    // Receiver full address concatenated
    $receiverAddressHouse = sanitize($_POST['receiver_address_house'] ?? '');
    $receiverAddressSub = sanitize($_POST['receiver_address_sub'] ?? '');
    $receiverAddressDist = sanitize($_POST['receiver_address_dist'] ?? '');
    $receiverAddressZip = sanitize($_POST['receiver_address_zip'] ?? '');
    $receiverCoords = sanitize($_POST['receiver_coords'] ?? '');
    
    $fullReceiverAddress = $receiverAddressHouse;
    if (!empty($receiverAddressSub)) $fullReceiverAddress .= " ต.{$receiverAddressSub}";
    if (!empty($receiverAddressDist)) $fullReceiverAddress .= " อ.{$receiverAddressDist}";
    if (!empty($receiverProvince)) $fullReceiverAddress .= " จ.{$receiverProvince}";
    if (!empty($receiverAddressZip)) $fullReceiverAddress .= " {$receiverAddressZip}";
    if (!empty($receiverCoords)) $fullReceiverAddress .= " (พิกัด: {$receiverCoords})";

    $headerData = [
        'order_date' => $orderDate,
        'order_no' => $orderNo,
        'customer_id' => $customerId,
        'sales' => $sales,
        'shipper_provider' => $shipperProvider,
        'service_type' => $serviceType,
        'ref_no' => $refNo,
        'payment_method' => $paymentMethod,
        'payment_ref_no' => $paymentRefNo,
        'network_notes' => $networkNotes,
        'bs_bank' => $bsBank,
        'bs_bank_account' => $bsBankAccount,
        'cod_bank' => $codBank,
        'cod_bank_account' => $codBankAccount,
        'sender_name' => $senderName,
        'sender_phone' => $senderPhone,
        'receiver_name' => $receiverName,
        'receiver_phone' => $receiverPhone,
        'receiver_address' => $fullReceiverAddress,
        'receiver_province' => $receiverProvince,
    ];

    $parcels = [];
    $rawTracking = $_POST['tracking_no'] ?? [];
    $rawRefTracking = $_POST['ref_tracking'] ?? [];
    $rawDetails = $_POST['parcel_details'] ?? [];
    $rawTotal = $_POST['order_total'] ?? [];
    $rawQuantity = $_POST['quantity'] ?? [];
    $rawWeight = $_POST['weight'] ?? [];
    $rawCod = $_POST['cod_amount'] ?? [];
    $rawUnitPrice = $_POST['unit_price'] ?? [];
    $rawCommission = $_POST['commission'] ?? [];

    if (is_array($rawTracking)) {
        foreach ($rawTracking as $idx => $trackingVal) {
            $trackingVal = trim($trackingVal);
            if (!empty($trackingVal)) {
                $parcels[] = [
                    'tracking_no' => sanitize($trackingVal),
                    'ref_tracking' => sanitize($rawRefTracking[$idx] ?? ''),
                    'parcel_details' => sanitize($rawDetails[$idx] ?? ''),
                    'order_total' => (float)($rawTotal[$idx] ?? 0.0),
                    'quantity' => (int)($rawQuantity[$idx] ?? 1),
                    'weight' => (float)($rawWeight[$idx] ?? 0.0),
                    'cod_amount' => (float)($rawCod[$idx] ?? 0.0),
                    'unit_price' => (float)($rawUnitPrice[$idx] ?? 0.0),
                    'commission_rate' => (float)($rawCommission[$idx] ?? 0.0),
                ];
            }
        }
    }

    try {
        $result = $salesOrderManager->createManualOrders($headerData, $parcels, $currentUser['id'], $currentUser['username']);
        if ($result['success']) {
            echo json_encode([
                'success' => true, 
                'message' => $result['message'],
                'inserted_ids' => $result['inserted_ids'] ?? []
            ]);
            exit;
        } else {
            http_response_code(400);
            echo json_encode(['error' => $result['message']]);
            exit;
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'เกิดข้อผิดพลาดในการประมวลผล: ' . $e->getMessage()]);
        exit;
    }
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
        echo json_encode(['success' => true, 'prefix' => $prefix, 'next_seq' => $nextSeq]);
        exit;
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

// Unused customersList query has been removed for AJAX optimization
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - ระบบจัดการ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Kanit:wght@300;400;500;600;700&display=swap');
        
        .main-content-wrapper {
            font-family: 'Outfit', 'Kanit', sans-serif;
            background-color: #f8fafc;
            min-height: 100vh;
            padding-left: var(--sidebar-width, 260px);
            transition: padding-left 0.3s ease-in-out;
        }
        .main-content-wrapper > main.container {
            max-width: min(1280px, 100%);
            margin-left: 0;
            margin-right: auto;
            padding-left: 1.5rem;
            padding-right: 1.5rem;
        }
        .sidebar-nav.collapsed ~ .main-content-wrapper {
            padding-left: var(--sidebar-width-collapsed, 75px);
        }
        @media (max-width: 992px) {
            .main-content-wrapper {
                padding-left: 0;
                padding-top: var(--top-navbar-mobile-height, 60px);
            }
            .main-content-wrapper > main.container {
                max-width: 100%;
                padding-left: 1rem;
                padding-right: 1rem;
            }
        }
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
        .card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.03);
            transition: all 0.3s ease;
            background: #ffffff;
        }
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
        .hover-scale:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper main-content-pusher" id="mainContentPusher">
        <main class="container mt-4 pb-5">
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-4 border-bottom">
                <h1 class="h2"><i class="fas fa-plus-circle text-success me-2"></i><?php echo $page_title; ?></h1>
                <div>
                    <a href="create_job.php" class="btn btn-outline-secondary shadow-sm">
                        <i class="fas fa-arrow-left me-1"></i> ย้อนกลับไปหน้าจัดการ
                    </a>
                </div>
            </div>

            <div class="card shadow-lg p-0">
                <form id="createOrderForm" method="POST">
                    <input type="hidden" name="action" value="create">
                    
                    <div class="card-body p-4">
                        <!-- Navigation Tabs -->
                        <ul class="nav nav-pills nav-fill mb-4" id="createOrderTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="tab-general-tab" data-bs-toggle="pill" data-bs-target="#tab-general" type="button" role="tab" aria-controls="tab-general" aria-selected="true">
                                    <i class="fas fa-info-circle me-2"></i>1. ข้อมูลทั่วไป & ลูกค้า
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-contacts-tab" data-bs-toggle="pill" data-bs-target="#tab-contacts" type="button" role="tab" aria-controls="tab-contacts" aria-selected="false">
                                    <i class="fas fa-users me-2"></i>2. ข้อมูลผู้ส่ง & ผู้รับ
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="tab-parcels-tab" data-bs-toggle="pill" data-bs-target="#tab-parcels" type="button" role="tab" aria-controls="tab-parcels" aria-selected="false">
                                    <i class="fas fa-boxes me-2"></i>3. รายการพัสดุ & การเงิน
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content" id="createOrderTabsContent">
                            <!-- Tab 1: General & Customer -->
                            <div class="tab-pane fade show active" id="tab-general" role="tabpanel" aria-labelledby="tab-general-tab">
                                <div class="card border shadow-sm">
                                    <div class="card-body p-4">
                                        <div class="row g-3">
                                            <div class="col-md-3">
                                                <label for="manual_order_date" class="form-label small fw-bold">กำหนดส่ง (Order Date) <span class="text-danger">*</span></label>
                                                <input type="date" name="order_date" id="manual_order_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="manual_cutoff_date" class="form-label small fw-bold">วันตัดรอบ (Cutoff Date)</label>
                                                <input type="date" name="cutoff_date" id="manual_cutoff_date" class="form-control">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="manual_shipper_provider" class="form-label small fw-bold">ผู้ให้บริการขนส่ง <span class="text-danger">*</span></label>
                                                <select name="shipper_provider" id="manual_shipper_provider" class="form-select" required>
                                                    <option value="BSEX BS Express" selected>BSEX BS Express</option>
                                                    <option value="Kerry">Kerry Express</option>
                                                    <option value="Flash">Flash Express</option>
                                                    <option value="J&T">J&T Express</option>
                                                    <option value="BS">BS Transport</option>
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="manual_service_type" class="form-label small fw-bold">ประเภทบริการ <span class="text-danger">*</span></label>
                                                <select name="service_type" id="manual_service_type" class="form-select" required>
                                                    <option value="Standard" selected>Standard</option>
                                                    <option value="Express">Express</option>
                                                    <option value="COD">COD</option>
                                                    <option value="Bulky">Bulky (ชิ้นใหญ่)</option>
                                                </select>
                                            </div>

                                            <div class="col-md-4">
                                                <label class="form-label small fw-bold">เลขที่ออเดอร์ (SO Number) <span class="text-danger">*</span></label>
                                                <div class="input-group">
                                                    <select name="order_type" id="manual_order_type" class="form-select" style="max-width: 110px;" required>
                                                        <option value="SO1-">SO1 (ต้นทาง)</option>
                                                        <option value="SO2-">SO2 (ปลายทาง)</option>
                                                        <option value="SO3-">SO3 (เครดิต)</option>
                                                    </select>
                                                    <input type="text" name="order_no_suffix" id="manual_order_no_suffix" class="form-control" placeholder="ระบุเลขที่..." required>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="position-relative">
                                                    <label for="manual_customer_search" class="form-label small fw-bold">ค้นหาลูกค้า/สาขา <span class="text-danger">*</span></label>
                                                    <div class="input-group">
                                                        <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                                        <input type="text" id="manual_customer_search" class="form-control border-start-0" placeholder="พิมพ์ชื่อ, รหัสสาขา DP..." autocomplete="off">
                                                    </div>
                                                    <input type="hidden" name="customer_id" id="manual_customer_id">
                                                    <div id="manual_customer_dropdown" class="dropdown-menu w-100 shadow-sm" style="max-height: 250px; overflow-y: auto; display: none; z-index: 1055;">
                                                        <!-- Dynamic Items -->
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="manual_sales" class="form-label small fw-bold">Sales (ผู้ขาย)</label>
                                                <input type="text" name="sales" id="manual_sales" class="form-control" placeholder="ดึงอัตโนมัติหรือป้อนเอง...">
                                            </div>

                                            <div class="col-md-4">
                                                <label for="manual_branch_group" class="form-label small fw-bold">กลุ่มสาขา (Branch Group)</label>
                                                <input type="text" name="branch_group" id="manual_branch_group" class="form-control" placeholder="ระบุกลุ่มสาขา...">
                                            </div>
                                            <div class="col-md-4">
                                                <label for="manual_current_storage" class="form-label small fw-bold">คลังสินค้าปัจจุบัน (Current Storage)</label>
                                                <input type="text" name="current_storage" id="manual_current_storage" class="form-control" placeholder="ระบุคลังเก็บสินค้า...">
                                            </div>
                                            <div class="col-md-4">
                                                <label for="manual_ref_no" class="form-label small fw-bold">เลขอ้างอิงนำเข้า (Ref No)</label>
                                                <input type="text" name="ref_no" id="manual_ref_no" class="form-control" placeholder="เลขอ้างอิงออเดอร์...">
                                            </div>
                                        </div>

                                        <!-- Customer Info Preview Box (Hidden initially) -->
                                        <div id="manual_customer_info_box" class="mt-4 p-3 bg-light border rounded d-none" style="font-size: 0.85rem;">
                                            <h6 class="fw-bold border-bottom pb-2 mb-2"><i class="fas fa-id-card text-primary me-1"></i> ข้อมูลลูกค้าที่เลือก</h6>
                                            <div class="row g-2">
                                                <div class="col-md-3"><strong>รหัสสาขา:</strong> <span id="info_cust_code">-</span></div>
                                                <div class="col-md-4"><strong>ผู้ดูแล:</strong> <span id="info_cust_caretaker">-</span></div>
                                                <div class="col-md-5"><strong>ที่อยู่หลัก:</strong> <span id="info_cust_address">-</span></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Tab 2: Contacts -->
                            <div class="tab-pane fade" id="tab-contacts" role="tabpanel" aria-labelledby="tab-contacts-tab">
                                <!-- Address Helper Utilities -->
                                <div class="card border shadow-sm mb-3">
                                    <div class="card-body bg-light p-3">
                                        <div class="row g-3">
                                            <div class="col-md-6 border-end">
                                                <label class="form-label small fw-bold mb-1"><i class="fas fa-magic text-primary me-1"></i> วางข้อความที่อยู่แบบเร็ว (Address Parser)</label>
                                                <textarea id="manual_address_parser" class="form-control form-control-sm" rows="3" placeholder="วางข้อความที่อยู่ออเดอร์จากแชทเพื่อแยกฟิลด์อัตโนมัติ เช่น:&#10;นายสมชาย ดีงาม 081-234-5678 123/4 ต.บางเขน อ.เมือง จ.นนทบุรี 11000"></textarea>
                                                <div class="mt-2 d-flex justify-content-between align-items-center">
                                                    <small class="text-muted" style="font-size: 0.72rem;">* ระบบจะแยกวิเคราะห์ข้อมูล ชื่อ เบอร์โทร และที่อยู่ปลายทางลงฟิลด์ทันที</small>
                                                    <button type="button" id="btn-parse-address" class="btn btn-xs btn-primary py-1 px-2 fw-bold" style="font-size: 0.76rem;"><i class="fas fa-wand-magic-sparkles me-1"></i> แยกที่อยู่</button>
                                                </div>
                                            </div>
                                            <div class="col-md-6 ps-md-4">
                                                <div class="position-relative">
                                                    <label for="manual_global_address_search" class="form-label small fw-bold mb-1"><i class="fas fa-search-location text-success me-1"></i> ค้นหาตำบล/อำเภอ/จังหวัด/รหัสไปรษณีย์</label>
                                                    <div class="input-group input-group-sm">
                                                        <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                                        <input type="text" id="manual_global_address_search" class="form-control border-start-0" placeholder="พิมพ์ชื่อตำบล อำเภอ หรือรหัสไปรษณีย์..." autocomplete="off">
                                                    </div>
                                                    <div id="manual_global_address_dropdown" class="dropdown-menu w-100 shadow-sm" style="max-height: 250px; overflow-y: auto; display: none; z-index: 1055;">
                                                        <!-- Address search items -->
                                                    </div>
                                                </div>
                                                <div class="mt-2 d-flex gap-3 justify-content-start align-items-center">
                                                    <span class="small fw-bold text-muted" style="font-size: 0.76rem;">ป้อนข้อมูลค้นหาสำหรับ:</span>
                                                    <div class="form-check form-check-inline">
                                                        <input class="form-check-input" type="radio" name="address_target" id="target_receiver" value="receiver" checked>
                                                        <label class="form-check-label small" for="target_receiver">ผู้รับ (Receiver)</label>
                                                    </div>
                                                    <div class="form-check form-check-inline">
                                                        <input class="form-check-input" type="radio" name="address_target" id="target_sender" value="sender">
                                                        <label class="form-check-label small" for="target_sender">ผู้ส่ง (Sender)</label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="row g-3">
                                    <!-- Sender Card -->
                                    <div class="col-md-6">
                                        <div class="card border shadow-sm h-100">
                                            <div class="card-header py-3 text-white d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);">
                                                <span class="fw-bold"><i class="fas fa-paper-plane me-2"></i>ข้อมูลผู้ส่ง (Sender)</span>
                                                <button type="button" class="btn btn-light btn-sm fw-bold" id="btn-set-sender-as-customer" style="font-size: 0.75rem;">
                                                    <i class="fas fa-user-check me-1"></i> ตั้งผู้ส่งเป็นลูกค้า
                                                </button>
                                            </div>
                                            <div class="card-body p-3">
                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <label for="manual_sender_name" class="form-label small fw-bold mb-1">ชื่อผู้ส่ง <span class="text-danger">*</span></label>
                                                        <input type="text" name="sender_name" id="manual_sender_name" class="form-control form-control-sm" placeholder="ระบุชื่อผู้ส่ง..." required>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_sender_phone" class="form-label small fw-bold mb-1">เบอร์โทรศัพท์</label>
                                                        <input type="text" name="sender_phone" id="manual_sender_phone" class="form-control form-control-sm" placeholder="ระบุเบอร์โทร...">
                                                    </div>
                                                    <div class="col-12">
                                                        <label for="manual_sender_address" class="form-label small fw-bold mb-1">ที่อยู่ผู้ส่งแบบเต็ม <span class="text-danger">*</span></label>
                                                        <input type="text" name="sender_address" id="manual_sender_address" class="form-control form-control-sm" placeholder="บ้านเลขที่, ถนน, ซอย..." required>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_sender_subdistrict" class="form-label small fw-bold mb-1">ตำบล/แขวง</label>
                                                        <input type="text" name="sender_subdistrict" id="manual_sender_subdistrict" class="form-control form-control-sm" placeholder="ตำบล...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_sender_district" class="form-label small fw-bold mb-1">อำเภอ/เขต</label>
                                                        <input type="text" name="sender_district" id="manual_sender_district" class="form-control form-control-sm" placeholder="อำเภอ...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_sender_province" class="form-label small fw-bold mb-1">จังหวัด</label>
                                                        <input type="text" name="sender_province" id="manual_sender_province" class="form-control form-control-sm" placeholder="จังหวัด...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_sender_zipcode" class="form-label small fw-bold mb-1">รหัสไปรษณีย์</label>
                                                        <input type="text" name="sender_zipcode" id="manual_sender_zipcode" class="form-control form-control-sm" placeholder="ไปรษณีย์...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_sender_coords" class="form-label small fw-bold mb-1">พิกัดแผนที่ (GeoLocation)</label>
                                                        <input type="text" name="manual_sender_coords" id="manual_sender_coords" class="form-control form-control-sm" placeholder="ละติจูด, ลองจิจูด...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_sender_id_card" class="form-label small fw-bold mb-1">เลขบัตรประชาชน/Tax ID</label>
                                                        <input type="text" name="sender_id_card" id="manual_sender_id_card" class="form-control form-control-sm" placeholder="เลขประจำตัว...">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Receiver Card -->
                                    <div class="col-md-6">
                                        <div class="card border shadow-sm h-100">
                                            <div class="card-header py-3 text-dark d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);">
                                                <span class="fw-bold text-white"><i class="fas fa-user-tag me-2 text-white"></i>ข้อมูลผู้รับ (Receiver)</span>
                                                <button type="button" class="btn btn-light btn-sm fw-bold" id="btn-copy-branch-info" style="font-size: 0.75rem;">
                                                    <i class="fas fa-copy me-1"></i> คัดลอกจากข้อมูลสาขา
                                                </button>
                                            </div>
                                            <div class="card-body p-3">
                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <label for="manual_receiver_name" class="form-label small fw-bold mb-1">ชื่อผู้รับ <span class="text-danger">*</span></label>
                                                        <input type="text" name="receiver_name" id="manual_receiver_name" class="form-control form-control-sm" placeholder="ระบุชื่อผู้รับ..." required>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_receiver_phone" class="form-label small fw-bold mb-1">เบอร์โทรศัพท์ <span class="text-danger">*</span></label>
                                                        <input type="text" name="receiver_phone" id="manual_receiver_phone" class="form-control form-control-sm" placeholder="ระบุเบอร์โทร..." required>
                                                    </div>
                                                    <div class="col-12">
                                                        <label for="manual_receiver_address_house" class="form-label small fw-bold mb-1">ที่อยู่ผู้รับแบบเต็ม <span class="text-danger">*</span></label>
                                                        <input type="text" name="receiver_address_house" id="manual_receiver_address_house" class="form-control form-control-sm" placeholder="บ้านเลขที่, ถนน, ซอย..." required>
                                                    </div>
                                                    <div class="col-12">
                                                        <label for="manual_receiver_address_abbr" class="form-label small fw-bold mb-1">ที่อยู่ผู้รับแบบย่อ (Receiver Address Abbr)</label>
                                                        <input type="text" name="receiver_address_abbr" id="manual_receiver_address_abbr" class="form-control form-control-sm" placeholder="ตำบล อำเภอ ย่อ...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_receiver_address_sub" class="form-label small fw-bold mb-1">ตำบล/แขวง</label>
                                                        <input type="text" name="receiver_address_sub" id="manual_receiver_address_sub" class="form-control form-control-sm" placeholder="ตำบล...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_receiver_address_dist" class="form-label small fw-bold mb-1">อำเภอ/เขต</label>
                                                        <input type="text" name="receiver_address_dist" id="manual_receiver_address_dist" class="form-control form-control-sm" placeholder="อำเภอ...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_receiver_province" class="form-label small fw-bold mb-1">จังหวัด</label>
                                                        <input type="text" name="receiver_province" id="manual_receiver_province" class="form-control form-control-sm" placeholder="จังหวัด...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_receiver_address_zip" class="form-label small fw-bold mb-1">รหัสไปรษณีย์</label>
                                                        <input type="text" name="receiver_address_zip" id="manual_receiver_address_zip" class="form-control form-control-sm" placeholder="ไปรษณีย์...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_receiver_coords" class="form-label small fw-bold mb-1">พิกัดแผนที่ (GeoLocation)</label>
                                                        <input type="text" name="receiver_coords" id="manual_receiver_coords" class="form-control form-control-sm" placeholder="ละติจูด, ลองจิจูด...">
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="manual_receiver_id_card" class="form-label small fw-bold mb-1">เลขบัตรประชาชน/Tax ID</label>
                                                        <input type="text" name="receiver_id_card" id="manual_receiver_id_card" class="form-control form-control-sm" placeholder="เลขประจำตัว...">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Tab 3: Parcels & Financials -->
                            <div class="tab-pane fade" id="tab-parcels" role="tabpanel" aria-labelledby="tab-parcels-tab">
                                <!-- Parcels Grid -->
                                <div class="card border shadow-sm mb-4">
                                    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
                                        <div class="d-flex align-items-center gap-3">
                                            <h6 class="fw-bold mb-0 text-dark"><i class="fas fa-boxes me-2 text-primary"></i>รายละเอียดพัสดุ</h6>
                                            <div class="btn-group btn-group-sm" role="group">
                                                <input type="radio" class="btn-check" name="parcel_entry_mode" id="mode_single" value="single" checked>
                                                <label class="btn btn-outline-primary" for="mode_single"><i class="fas fa-box"></i> ชิ้นเดียว (Single)</label>
                                                
                                                <input type="radio" class="btn-check" name="parcel_entry_mode" id="mode_multi" value="multi">
                                                <label class="btn btn-outline-primary" for="mode_multi"><i class="fas fa-boxes"></i> หลายชิ้น (Multi-Grid)</label>
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-outline-primary btn-sm d-none" id="btn-add-parcel-row">
                                            <i class="fas fa-plus me-1"></i> เพิ่มพัสดุ
                                        </button>
                                    </div>
                                    
                                    <!-- Single Parcel Form Mode -->
                                    <div class="card-body p-4 border-bottom" id="single-parcel-form-container">
                                        <div class="row g-3">
                                            <div class="col-md-3">
                                                <label for="single_tracking_no" class="form-label small fw-bold">รหัสพัสดุ (Tracking No)</label>
                                                <input type="text" id="single_tracking_no" class="form-control bg-light font-weight-bold text-primary" placeholder="รหัสพัสดุ (สร้างอัตโนมัติ)..." readonly>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="single_ref_tracking" class="form-label small fw-bold">Ref Tracking</label>
                                                <input type="text" id="single_ref_tracking" class="form-control" placeholder="ระบุเลขอ้างอิงพัสดุ...">
                                            </div>
                                            <div class="col-md-2">
                                                <label for="single_weight" class="form-label small fw-bold">น้ำหนัก (กก.)</label>
                                                <input type="number" step="0.001" min="0" id="single_weight" class="form-control text-center" placeholder="0.000">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label small fw-bold">ขนาดพัสดุ (กว้าง x ยาว x สูง) ซม.</label>
                                                <div class="input-group">
                                                    <input type="number" step="0.1" min="0" id="single_width" class="form-control text-center" placeholder="กว้าง">
                                                    <input type="number" step="0.1" min="0" id="single_length" class="form-control text-center" placeholder="ยาว">
                                                    <input type="number" step="0.1" min="0" id="single_height" class="form-control text-center" placeholder="สูง">
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <label for="single_quantity" class="form-label small fw-bold">จำนวนชิ้น</label>
                                                <input type="number" min="1" id="single_quantity" class="form-control text-center" value="1">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="single_cod_amount" class="form-label small fw-bold text-danger">ยอด COD เก็บปลายทาง</label>
                                                <input type="number" step="0.01" min="0" id="single_cod_amount" class="form-control text-end" placeholder="0.00">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="single_order_total" class="form-label small fw-bold text-primary">ค่าขนส่ง/ยอดขาย (Shipping Cost)</label>
                                                <input type="number" step="0.01" min="0" id="single_order_total" class="form-control text-end" placeholder="0.00">
                                            </div>
                                            <div class="col-md-4">
                                                <label for="single_parcel_details" class="form-label small fw-bold">รายละเอียดสินค้า</label>
                                                <input type="text" id="single_parcel_details" class="form-control" placeholder="ระบุรายละเอียดสินค้าในพัสดุ...">
                                            </div>
                                            
                                            <!-- Additional fields matching the toggle details -->
                                            <div class="col-12 mt-3 border-top pt-2">
                                                <a class="text-decoration-none small fw-bold d-inline-flex align-items-center gap-1" data-bs-toggle="collapse" href="#singleAdditionalFields" role="button" aria-expanded="false" aria-controls="singleAdditionalFields">
                                                    <i class="fas fa-cog text-muted"></i> แสดงข้อมูลทางบัญชีเพิ่มเติม (ส่วนลด/ค่าคอม/ราคาต่อชิ้น)
                                                </a>
                                            </div>
                                            <div class="collapse col-12" id="singleAdditionalFields">
                                                <div class="row g-2 bg-light p-3 rounded border">
                                                    <div class="col-md-2">
                                                        <label for="single_unit_price" class="form-label small text-muted mb-1">ราคา/ชิ้น</label>
                                                        <input type="number" step="0.01" min="0" id="single_unit_price" class="form-control form-control-sm text-end" placeholder="0.00">
                                                    </div>
                                                    <div class="col-md-2">
                                                        <label for="single_unit_name" class="form-label small text-muted mb-1">หน่วย</label>
                                                        <input type="text" id="single_unit_name" class="form-control form-control-sm text-center" value="ชิ้น">
                                                    </div>
                                                    <div class="col-md-2">
                                                        <label for="single_cod_actual" class="form-label small text-muted mb-1">COD รับจริง</label>
                                                        <input type="number" step="0.01" min="0" id="single_cod_actual" class="form-control form-control-sm text-end" placeholder="0.00">
                                                    </div>
                                                    <div class="col-md-2">
                                                        <label for="single_commission" class="form-label small text-muted mb-1">คอมมิชชัน (%)</label>
                                                        <input type="number" step="0.01" min="0" id="single_commission" class="form-control form-control-sm text-end" placeholder="0.00">
                                                    </div>
                                                    <div class="col-md-2">
                                                        <label for="single_discount" class="form-label small text-muted mb-1">ส่วนลด (฿)</label>
                                                        <input type="number" step="0.01" min="0" id="single_discount" class="form-control form-control-sm text-end" placeholder="0.00">
                                                    </div>
                                                    <div class="col-md-2">
                                                        <label for="single_dest_collect" class="form-label small text-muted mb-1">เก็บปลายทาง (Dest)</label>
                                                        <input type="number" step="0.01" min="0" id="single_dest_collect" class="form-control form-control-sm text-end" placeholder="0.00">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="card-body p-0 d-none" id="multi-parcels-table-container">
                                        <div class="table-responsive" style="max-height: 320px; overflow-y: auto;">
                                            <table class="table table-bordered table-striped mb-0 align-middle" id="manual-parcels-table" style="font-size: 0.78rem;">
                                                <thead class="table-light sticky-top">
                                                    <tr>
                                                        <th style="width: 4%;" class="text-center">#</th>
                                                        <th style="width: 22%;">Tracking (รันออโต้)</th>
                                                        <th style="width: 12%;">Ref Tracking</th>
                                                        <th style="width: 10%;">นน.(กก.)</th>
                                                        <th style="width: 16%;">ขนาด (ก x ย x ส) ซม.</th>
                                                        <th style="width: 8%;" class="text-center">จำนวน</th>
                                                        <th style="width: 10%;" class="text-end">ยอด COD</th>
                                                        <th style="width: 10%;" class="text-end">ค่าส่ง/ยอดขาย</th>
                                                        <th style="width: 8%;" class="text-center">จัดการ</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <!-- Dynamic rows will go here -->
                                                </tbody>
                                                <tfoot class="table-light fw-bold text-end">
                                                    <tr>
                                                        <td colspan="3" class="text-center">รวมทั้งหมด (Total)</td>
                                                        <td id="tot_weight" class="text-center">-</td>
                                                        <td>-</td>
                                                        <td id="tot_qty" class="text-center">0</td>
                                                        <td id="tot_cod_amount">0.00</td>
                                                        <td id="tot_shipping_cost" class="text-danger">0.00</td>
                                                        <td></td>
                                                    </tr>
                                                    <tr style="font-size: 0.72rem; color: #475569;" class="bg-light">
                                                        <td colspan="3" class="text-center">รวมฟิลด์บัญชีเสริม</td>
                                                        <td colspan="2" class="text-start">
                                                            ราคา/ชิ้น: <span id="tot_unit_price">0.00</span> | 
                                                            COD จริง: <span id="tot_cod_actual">0.00</span>
                                                        </td>
                                                        <td colspan="4" class="text-end">
                                                            ส่วนลด: <span id="tot_discount">0.00</span> | 
                                                            กำไรสุทธิ: <span id="tot_net_profit">0.00</span> | 
                                                            เก็บปลายทาง: <span id="tot_dest_collect">0.00</span> | 
                                                            Comm: <span id="tot_commission">0.00</span>
                                                        </td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                    </div>
                                </div>

                                <!-- Billing, Payment & Driver -->
                                <div class="card border shadow-sm">
                                    <div class="card-header bg-dark text-white py-3">
                                        <h6 class="fw-bold mb-0 text-white"><i class="fas fa-wallet me-2 text-warning"></i>การชำระเงิน, บัญชี และข้อมูลเดินรถ</h6>
                                    </div>
                                    <div class="card-body p-4">
                                        <div class="row g-3">
                                            <!-- Payment Options -->
                                            <div class="col-md-3">
                                                <label for="manual_payment_type" class="form-label small fw-bold">ประเภทการชำระเงิน (Col J)</label>
                                                <input type="text" name="payment_type" id="manual_payment_type" class="form-control form-control-sm" placeholder="เงินสด, โอนเงิน...">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="manual_payment_term" class="form-label small fw-bold">เงื่อนไขการชำระ (Col O)</label>
                                                <input type="text" name="payment_term" id="manual_payment_term" class="form-control form-control-sm" placeholder="เช่น 30 วัน, เงินสด...">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="manual_payment_method" class="form-label small fw-bold">วิธีชำระเงิน (Col P)</label>
                                                <select name="payment_method" id="manual_payment_method" class="form-select form-select-sm">
                                                    <option value="เงินสด" selected>เงินสด</option>
                                                    <option value="โอนเงิน">โอนเงิน</option>
                                                    <option value="เครดิต">เครดิต</option>
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="manual_payment_ref_no" class="form-label small fw-bold">เลขที่อ้างอิงชำระ (บิล/สลิป)</label>
                                                <input type="text" name="payment_ref_no" id="manual_payment_ref_no" class="form-control form-control-sm" placeholder="เลขอ้างอิงชำระเงิน...">
                                            </div>

                                            <div class="col-md-3">
                                                <label for="manual_bs_bank" class="form-label small fw-bold">ธนาคาร BS (Col R)</label>
                                                <input type="text" name="bs_bank" id="manual_bs_bank" class="form-control form-control-sm" placeholder="ระบุธนาคาร...">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="manual_bs_bank_account" class="form-label small fw-bold">เลขบัญชี BS (Col Q)</label>
                                                <input type="text" name="bs_bank_account" id="manual_bs_bank_account" class="form-control form-control-sm" placeholder="ระบุเลขบัญชี...">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="manual_cod_bank" class="form-label small fw-bold text-success">ธนาคาร COD</label>
                                                <input type="text" name="cod_bank" id="manual_cod_bank" class="form-control form-control-sm" placeholder="ระบุธนาคาร COD...">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="manual_cod_bank_account" class="form-label small fw-bold text-success">เลขบัญชี COD</label>
                                                <input type="text" name="cod_bank_account" id="manual_cod_bank_account" class="form-control form-control-sm" placeholder="ระบุเลขบัญชี COD...">
                                            </div>
                                            <div class="col-md-12 mt-2">
                                                <label for="manual_network_notes" class="form-label small fw-bold">หมายเหตุ (Network Notes)</label>
                                                <input type="text" name="network_notes" id="manual_network_notes" class="form-control form-control-sm" placeholder="ระบุหมายเหตุเครือข่าย...">
                                            </div>
                                        </div>

                                        <!-- Summary Box -->
                                        <div class="row border-top pt-3 mt-4" id="manual_summary_container" style="font-size: 0.85rem; line-height: 1.8;">
                                            <div class="col-md-4 border-end">
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">ค่าขนส่งรวม:</span>
                                                    <span class="fw-bold text-danger" id="lbl_manual_shipping">฿0.00</span>
                                                </div>
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">คอมมิชชันเฉลี่ย:</span>
                                                    <span class="fw-bold" id="lbl_manual_commission">0.00% (0.00 บาท)</span>
                                                </div>
                                            </div>
                                            <div class="col-md-4 border-end">
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">ยอดรวม COD:</span>
                                                    <span class="fw-bold text-primary" id="lbl_manual_cod">0.00 บาท</span>
                                                </div>
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">ยอดเก็บได้จริง:</span>
                                                    <span class="fw-bold text-success" id="lbl_manual_collect">0.00 บาท</span>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">ส่วนลดรวม:</span>
                                                    <span class="fw-bold text-secondary" id="lbl_manual_discount">0.00 บาท</span>
                                                </div>
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">กำไรสุทธิรวม:</span>
                                                    <span class="fw-bold text-success" id="lbl_manual_net_profit">0.00 บาท</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card-footer bg-light p-3 d-flex justify-content-end gap-2" style="border-bottom-left-radius: 16px; border-bottom-right-radius: 16px;">
                        <a href="create_job.php" class="btn btn-secondary"><i class="fas fa-times me-1"></i>ยกเลิก</a>
                        <button type="submit" class="btn btn-success fw-bold"><i class="fas fa-save me-1"></i>บันทึกออเดอร์งานขนส่ง</button>
                    </div>
                </form>
            </div>
        </main>
    </div>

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
                            เสร็จสิ้น (กลับหน้าหลัก)
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo BASE_URL; ?>js/main.js?v=20260527b"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    
    <script>
    jQuery(function($) {
        toastr.options = {
            "closeButton": true,
            "progressBar": true,
            "positionClass": "toast-top-right",
            "timeOut": "5000",
            "extendedTimeOut": "2000"
        };

        let isDirty = false;

        // Monitor changes to show beforeunload warning
        $(document).on('change input', '#createOrderForm input, #createOrderForm select, #createOrderForm textarea', function() {
            isDirty = true;
        });

        // --- Customer Autocomplete ---
        const $custSearch = $('#manual_customer_search');
        const $custDropdown = $('#manual_customer_dropdown');
        const $custHiddenId = $('#manual_customer_id');
        const $infoBox = $('#manual_customer_info_box');
        let selectedCustData = null;

        let debounceTimer = null;
        function debounce(func, delay) {
            return function(...args) {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => func.apply(this, args), delay);
            };
        }

        function filterCustomers(query) {
            $custDropdown.empty();
            query = query.trim();
            if (query.length < 2) {
                $custDropdown.hide();
                return;
            }
            
            // Show loading indicator
            $custDropdown.html('<span class="dropdown-item disabled text-muted"><i class="fas fa-spinner fa-spin me-2"></i>กำลังค้นหา...</span>').show();
            
            $.ajax({
                url: '<?php echo BASE_URL; ?>api/search_customers.php',
                type: 'GET',
                data: { query: query },
                dataType: 'json',
                success: function(response) {
                    $custDropdown.empty();
                    const suggestions = response.suggestions || [];
                    if (suggestions.length === 0) {
                        $custDropdown.append('<a class="dropdown-item disabled text-muted">ไม่พบข้อมูลลูกค้า</a>');
                        $custDropdown.show();
                        return;
                    }
                    
                    suggestions.forEach(item => {
                        const c = item.data;
                        const label = `${c.branch_code} - ${c.branch_name} (${c.contact_name || 'N/A'})`;
                        const $item = $('<a class="dropdown-item" href="#"></a>')
                            .text(label)
                            .data('customer', c);
                        $custDropdown.append($item);
                    });
                    $custDropdown.show();
                },
                error: function(xhr, status, error) {
                    console.error("Error searching customers:", error);
                    $custDropdown.empty();
                    $custDropdown.append('<a class="dropdown-item disabled text-danger">เกิดข้อผิดพลาดในการค้นหา</a>');
                    $custDropdown.show();
                }
            });
        }

        const debouncedFilter = debounce(function(val) {
            filterCustomers(val);
        }, 250);

        $custSearch.on('input', function() {
            debouncedFilter($(this).val());
        });

        $custSearch.on('focus', function() {
            const val = $(this).val();
            if (val.trim().length >= 2) {
                filterCustomers(val);
            }
        });

        $(document).on('click', function(e) {
            if (!$(e.target).closest('.position-relative').length) {
                $custDropdown.hide();
            }
        });

        $custDropdown.on('click', '.dropdown-item', function(e) {
            e.preventDefault();
            const c = $(this).data('customer');
            if (!c) return;

            selectedCustData = c;
            $custHiddenId.val(c.id);
            $custSearch.val(`${c.branch_code} - ${c.branch_name}`);
            $custDropdown.hide();

            $('#info_cust_code').text(c.branch_code);
            $('#info_cust_caretaker').text(c.caretaker || '-');
            $('#info_cust_address').text(c.primary_address || 'ไม่มีที่อยู่หลัก');
            $infoBox.removeClass('d-none');

            $('#manual_sales').val(c.caretaker || '');
            $('#manual_sender_name').val(c.branch_name || '');
            
            autoGenerateTrackingNos();
        });

        $('#btn-copy-branch-info').on('click', function() {
            if (!selectedCustData) {
                toastr.warning('กรุณาเลือกสาขา/ลูกค้าก่อนคัดลอกข้อมูล');
                return;
            }
            $('#manual_receiver_name').val(selectedCustData.primary_contact || selectedCustData.contact_name || '');
            $('#manual_receiver_phone').val(selectedCustData.primary_phone || selectedCustData.phone || '');
            $('#manual_receiver_address_house').val(selectedCustData.primary_address || '');
            $('#manual_receiver_address_zip').val(selectedCustData.primary_postal_code || '');
            $('#manual_receiver_address_sub').val(selectedCustData.primary_subdistrict || '');
            $('#manual_receiver_address_dist').val(selectedCustData.primary_district || '');
            $('#manual_receiver_province').val(selectedCustData.primary_province || '');
            $('#manual_receiver_coords').val(selectedCustData.primary_coords || '');
            toastr.success('คัดลอกข้อมูลสาขาไปยังข้อมูลผู้รับเรียบร้อยแล้ว');
        });

        $('#btn-set-sender-as-customer').on('click', function() {
            if (!selectedCustData) {
                toastr.warning('กรุณาเลือกสาขา/ลูกค้าก่อนตั้งผู้ส่ง');
                return;
            }
            $('#manual_sender_name').val(selectedCustData.branch_name || '');
            $('#manual_sender_phone').val(selectedCustData.phone || selectedCustData.primary_phone || '');
            $('#manual_sender_address').val(selectedCustData.primary_address || '');
            $('#manual_sender_zipcode').val(selectedCustData.primary_postal_code || '');
            $('#manual_sender_subdistrict').val(selectedCustData.primary_subdistrict || '');
            $('#manual_sender_district').val(selectedCustData.primary_district || '');
            $('#manual_sender_province').val(selectedCustData.primary_province || '');
            $('#manual_sender_coords').val(selectedCustData.primary_coords || '');
            $('#manual_sender_id_card').val(selectedCustData.tax_id || '');
            toastr.success('ตั้งข้อมูลผู้ส่งเป็นข้อมูลลูกค้าเรียบร้อยแล้ว');
        });

        // --- Address Parser JS Logic ---
        function parseRawAddress(rawText) {
            if (!rawText) return null;
            let text = rawText.trim();
            
            const phoneRegex = /(0[0-9]{1,2}-?[0-9]{3}-?[0-9]{4}|0[0-9]{8,9})/g;
            const phoneMatch = text.match(phoneRegex);
            let phone = '';
            if (phoneMatch) {
                phone = phoneMatch[0].replace(/-/g, '');
                text = text.replace(phoneMatch[0], '');
            }
            
            const zipRegex = /\b([1-9][0-9]{4})\b/g;
            const zipMatch = text.match(zipRegex);
            let zip = '';
            if (zipMatch) {
                zip = zipMatch[zipMatch.length - 1];
                text = text.replace(zip, '');
            }
            
            const provinceRegex = /(จ\.|จังหวัด|กรุงเทพมหานคร|กรุงเทพฯ?)\s*([ก-๙\s]+)/;
            const provinceMatch = text.match(provinceRegex);
            let province = '';
            if (provinceMatch) {
                province = provinceMatch[2].trim();
                text = text.replace(provinceMatch[0], '');
            }
            
            const districtRegex = /(อ\.|อำเภอ|เขต)\s*([ก-๙\s]+)/;
            const districtMatch = text.match(districtRegex);
            let district = '';
            if (districtMatch) {
                district = districtMatch[2].trim();
                text = text.replace(districtMatch[0], '');
            }
            
            const subdistrictRegex = /(ต\.|ตำบล|แขวง)\s*([ก-๙\s]+)/;
            const subdistrictMatch = text.match(subdistrictRegex);
            let subdistrict = '';
            if (subdistrictMatch) {
                subdistrict = subdistrictMatch[2].trim();
                text = text.replace(subdistrictMatch[0], '');
            }
            
            let lines = rawText.split(/\n/);
            let name = '';
            if (lines.length > 0) {
                let firstLine = lines[0].trim();
                if (phoneMatch) firstLine = firstLine.replace(phoneMatch[0], '');
                
                const nameRegex = /^(นาย|นาง|นางสาว|ด\.ญ\.|ด\.ช\.|คุณ)?\s*([ก-๙a-zA-Z\s]+?)(?=\s+(\d|บ้านเลขที่|ที่อยู่|หมู่|\b0[0-9]|$))/;
                const nameMatch = firstLine.match(nameRegex);
                if (nameMatch) {
                    name = nameMatch[0].trim();
                } else {
                    let words = firstLine.split(/\s+/).filter(w => w.length > 0);
                    if (words.length > 0) {
                        name = words[0] + (words[1] ? ' ' + words[1] : '');
                    }
                }
            }
            
            let addressHouse = rawText.replace(name, '')
                                      .replace(phoneRegex, '')
                                      .replace(zipRegex, '')
                                      .replace(/(จ\.|จังหวัด|กรุงเทพมหานคร|กรุงเทพฯ?)\s*[ก-๙\s]+/g, '')
                                      .replace(/(อ\.|อำเภอ|เขต)\s*[ก-๙\s]+/g, '')
                                      .replace(/(ต\.|ตำบล|แขวง)\s*[ก-๙\s]+/g, '')
                                      .replace(/\s+/g, ' ')
                                      .trim();
            
            addressHouse = addressHouse.replace(/^[\s,.-]+|[\s,.-]+$/g, '');
            
            return { name, phone, addressHouse, subdistrict, district, province, zip };
        }

        $('#btn-parse-address').on('click', function() {
            const rawText = $('#manual_address_parser').val();
            if (!rawText.trim()) {
                toastr.warning('กรุณาวางที่อยู่ดิบในช่องป้อนข้อมูลก่อนทำการแยก');
                return;
            }
            
            const parsed = parseRawAddress(rawText);
            if (parsed) {
                $('#manual_receiver_name').val(parsed.name);
                $('#manual_receiver_phone').val(parsed.phone);
                $('#manual_receiver_address_house').val(parsed.addressHouse);
                $('#manual_receiver_address_sub').val(parsed.subdistrict);
                $('#manual_receiver_address_dist').val(parsed.district);
                $('#manual_receiver_province').val(parsed.province);
                $('#manual_receiver_address_zip').val(parsed.zip);
                
                $('#manual_receiver_address_sub, #manual_receiver_address_dist, #manual_receiver_province, #manual_receiver_address_zip').trigger('change');
                toastr.success('แยกวิเคราะห์และป้อนที่อยู่ผู้รับสำเร็จแล้ว');
                $('#manual_address_parser').val('');
            } else {
                toastr.error('ไม่สามารถแยกวิเคราะห์ที่อยู่ได้ กรุณาตรวจสอบรูปแบบอีกครั้ง');
            }
        });

        // --- Global Address Autocomplete ---
        const $globalAddrSearch = $('#manual_global_address_search');
        const $globalAddrDropdown = $('#manual_global_address_dropdown');
        
        $globalAddrSearch.on('input focus', function() {
            const query = $(this).val().trim();
            if (query.length < 2) {
                $globalAddrDropdown.hide();
                return;
            }
            
            $.ajax({
                url: '<?php echo BASE_URL; ?>api/search_address.php',
                method: 'GET',
                data: { q: query },
                dataType: 'json',
                success: function(response) {
                    if (response.success && response.data && response.data.length > 0) {
                        $globalAddrDropdown.empty();
                        response.data.forEach(item => {
                            const label = `${item.subdistrict} > ${item.district} > ${item.province} (${item.postal_code})`;
                            const $el = $('<a class="dropdown-item" href="#"></a>')
                                .text(label)
                                .data('addr', item);
                            $globalAddrDropdown.append($el);
                        });
                        $globalAddrDropdown.show();
                    } else {
                        $globalAddrDropdown.empty().append('<a class="dropdown-item disabled text-muted">ไม่พบที่อยู่</a>').show();
                    }
                }
            });
        });

        $(document).on('click', function(e) {
            if (!$(e.target).closest('#manual_global_address_search, #manual_global_address_dropdown').length) {
                $globalAddrDropdown.hide();
            }
        });

        $globalAddrDropdown.on('click', '.dropdown-item', function(e) {
            e.preventDefault();
            const item = $(this).data('addr');
            if (!item) return;
            
            const target = $('input[name="address_target"]:checked').val() || 'receiver';
            
            if (target === 'receiver') {
                $('#manual_receiver_address_sub').val(item.subdistrict);
                $('#manual_receiver_address_dist').val(item.district);
                $('#manual_receiver_province').val(item.province);
                $('#manual_receiver_address_zip').val(item.postal_code);
                $('#manual_receiver_address_sub, #manual_receiver_address_dist, #manual_receiver_province, #manual_receiver_address_zip').trigger('change');
                toastr.success('เติมที่อยู่ผู้รับสำเร็จ');
            } else {
                $('#manual_sender_subdistrict').val(item.subdistrict);
                $('#manual_sender_district').val(item.district);
                $('#manual_sender_province').val(item.province);
                $('#manual_sender_zipcode').val(item.postal_code);
                $('#manual_sender_subdistrict, #manual_sender_district, #manual_sender_province, #manual_sender_zipcode').trigger('change');
                toastr.success('เติมที่อยู่ผู้ส่งสำเร็จ');
            }
            
            $globalAddrSearch.val('');
            $globalAddrDropdown.hide();
        });

        // --- Single / Multi Parcel Toggling ---
        let currentParcelMode = 'single';

        function syncSingleToFirstRow() {
            if (currentParcelMode !== 'single') return;
            
            const firstRow = $parcelsTbody.find('.parcel-row').first();
            if (firstRow.length === 0) return;
            
            const rowIdx = firstRow.attr('id').split('-').pop();
            const $detailRow = $(`#detail-row-${rowIdx}`);
            
            firstRow.find('input[name="ref_tracking[]"]').val($('#single_ref_tracking').val());
            firstRow.find('input[name="weight[]"]').val($('#single_weight').val());
            firstRow.find('input[name="width[]"]').val($('#single_width').val());
            firstRow.find('input[name="length[]"]').val($('#single_length').val());
            firstRow.find('input[name="height[]"]').val($('#single_height').val());
            firstRow.find('input[name="quantity[]"]').val($('#single_quantity').val());
            firstRow.find('input[name="cod_amount[]"]').val($('#single_cod_amount').val());
            firstRow.find('input[name="order_total[]"]').val($('#single_order_total').val());
            
            $detailRow.find('input[name="parcel_details[]"]').val($('#single_parcel_details').val());
            $detailRow.find('input[name="unit_price[]"]').val($('#single_unit_price').val());
            $detailRow.find('input[name="unit_name[]"]').val($('#single_unit_name').val());
            $detailRow.find('input[name="cod_actual[]"]').val($('#single_cod_actual').val());
            $detailRow.find('input[name="commission[]"]').val($('#single_commission').val());
            $detailRow.find('input[name="discount[]"]').val($('#single_discount').val());
            $detailRow.find('input[name="dest_collect_amount[]"]').val($('#single_dest_collect').val());
            
            const shipping = parseFloat($('#single_order_total').val()) || 0;
            const discount = parseFloat($('#single_discount').val()) || 0;
            const netProfit = shipping - discount;
            $detailRow.find('input[name="net_profit[]"]').val(netProfit.toFixed(2));
            
            updateManualOrderTotals();
        }

        function syncFirstRowToSingle() {
            const firstRow = $parcelsTbody.find('.parcel-row').first();
            if (firstRow.length === 0) return;
            
            const rowIdx = firstRow.attr('id').split('-').pop();
            const $detailRow = $(`#detail-row-${rowIdx}`);
            
            $('#single_tracking_no').val(firstRow.find('.trk-input').val() || '');
            $('#single_ref_tracking').val(firstRow.find('input[name="ref_tracking[]"]').val() || '');
            $('#single_weight').val(firstRow.find('input[name="weight[]"]').val() || '');
            $('#single_width').val(firstRow.find('input[name="width[]"]').val() || '');
            $('#single_length').val(firstRow.find('input[name="length[]"]').val() || '');
            $('#single_height').val(firstRow.find('input[name="height[]"]').val() || '');
            $('#single_quantity').val(firstRow.find('input[name="quantity[]"]').val() || 1);
            $('#single_cod_amount').val(firstRow.find('input[name="cod_amount[]"]').val() || '');
            $('#single_order_total').val(firstRow.find('input[name="order_total[]"]').val() || '');
            
            $('#single_parcel_details').val($detailRow.find('input[name="parcel_details[]"]').val() || '');
            $('#single_unit_price').val($detailRow.find('input[name="unit_price[]"]').val() || '');
            $('#single_unit_name').val($detailRow.find('input[name="unit_name[]"]').val() || 'ชิ้น');
            $('#single_cod_actual').val($detailRow.find('input[name="cod_actual[]"]').val() || '');
            $('#single_commission').val($detailRow.find('input[name="commission[]"]').val() || '');
            $('#single_discount').val($detailRow.find('input[name="discount[]"]').val() || '');
            $('#single_dest_collect').val($detailRow.find('input[name="dest_collect_amount[]"]').val() || '');
        }

        $(document).on('input change', '#single-parcel-form-container input', function() {
            syncSingleToFirstRow();
        });

        $('input[name="parcel_entry_mode"]').on('change', function() {
            const mode = $(this).val();
            currentParcelMode = mode;
            
            if (mode === 'single') {
                $('#single-parcel-form-container').removeClass('d-none');
                $('#multi-parcels-table-container').addClass('d-none');
                $('#btn-add-parcel-row').addClass('d-none');
                
                const rows = $parcelsTbody.find('.parcel-row');
                if (rows.length > 1) {
                    if (confirm('เปลี่ยนโหมดเป็นชิ้นเดียว จะทำการลบรายการพัสดุอื่นๆ ทั้งหมดนอกเหนือจากรายการแรก ยืนยันหรือไม่?')) {
                        rows.slice(1).each(function() {
                            const rowIdx = $(this).attr('id').split('-').pop();
                            $(`#detail-row-${rowIdx}`).remove();
                            $(this).remove();
                        });
                        recalculateRowNumbers();
                    } else {
                        $('#mode_multi').prop('checked', true);
                        currentParcelMode = 'multi';
                        return;
                    }
                }
                syncFirstRowToSingle();
            } else {
                $('#single-parcel-form-container').addClass('d-none');
                $('#multi-parcels-table-container').removeClass('d-none');
                $('#btn-add-parcel-row').removeClass('d-none');
            }
            updateManualOrderTotals();
        });

        // --- Dynamic Parcel Rows ---
        const $parcelsTbody = $('#manual-parcels-table tbody');
        let parcelRowIdx = 0;

        function autoGenerateTrackingNos() {
            const branchCode = selectedCustData ? (selectedCustData.branch_code || '').trim() : '';
            const orderDateVal = $('#manual_order_date').val();
            let yymm = '';
            if (orderDateVal) {
                const parts = orderDateVal.split('-');
                if (parts.length === 3) {
                    const year = parseInt(parts[0]);
                    const beYear = year + 543;
                    const yy = String(beYear).slice(-2);
                    const mm = parts[1];
                    yymm = yy + mm;
                }
            }
            if (!yymm) {
                const now = new Date();
                const beYear = now.getFullYear() + 543;
                const yy = String(beYear).slice(-2);
                const mm = String(now.getMonth() + 1).padStart(2, '0');
                yymm = yy + mm;
            }
            
            if (!branchCode) {
                const prefix = $('#manual_order_type').val() || '';
                const suffix = $('#manual_order_no_suffix').val().trim();
                $parcelsTbody.find('.parcel-row').each(function(index) {
                    if (prefix && suffix) {
                        $(this).find('.trk-input').val(`${prefix}${suffix}-${index + 1}`);
                    } else {
                        $(this).find('.trk-input').val('');
                    }
                });
                const firstRow = $parcelsTbody.find('.parcel-row').first();
                if (firstRow.length > 0) {
                    $('#single_tracking_no').val(firstRow.find('.trk-input').val() || '');
                }
                return;
            }

            $.ajax({
                url: window.location.pathname,
                method: 'GET',
                data: {
                    action: 'get_next_tracking',
                    branch_code: branchCode,
                    yymm: yymm
                },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        const startSeq = response.next_seq;
                        const prefix = response.prefix;
                        $parcelsTbody.find('.parcel-row').each(function(index) {
                            const currentSeq = startSeq + index;
                            const seqStr = String(currentSeq).padStart(4, '0');
                            $(this).find('.trk-input').val(prefix + seqStr);
                        });
                        const firstRow = $parcelsTbody.find('.parcel-row').first();
                        if (firstRow.length > 0) {
                            $('#single_tracking_no').val(firstRow.find('.trk-input').val() || '');
                        }
                    }
                }
            });
        }

        $('#manual_order_type, #manual_order_no_suffix, #manual_order_date').on('input change', function() {
            autoGenerateTrackingNos();
        });

        function updateManualOrderTotals() {
            let totalShipping = 0;
            let totalQty = 0;
            let totalUnitPrice = 0;
            let totalCod = 0;
            let totalCodActual = 0;
            let totalCommVal = 0;
            let totalDiscount = 0;
            let totalNetProfit = 0;
            let totalDestCollect = 0;
            let totalWeight = 0;
            
            $parcelsTbody.find('.parcel-row').each(function() {
                const rowIdx = $(this).attr('id').split('-').pop();
                const $detailRow = $(`#detail-row-${rowIdx}`);
                
                const shipping = parseFloat($(this).find('input[name="order_total[]"]').val()) || 0;
                const qty = parseInt($(this).find('input[name="quantity[]"]').val()) || 0;
                const weight = parseFloat($(this).find('input[name="weight[]"]').val()) || 0;
                const cod = parseFloat($(this).find('input[name="cod_amount[]"]').val()) || 0;
                
                const unitPrice = parseFloat($detailRow.find('input[name="unit_price[]"]').val()) || 0;
                const codActual = parseFloat($detailRow.find('input[name="cod_actual[]"]').val()) || 0;
                const commRate = parseFloat($detailRow.find('input[name="commission[]"]').val()) || 0;
                const discount = parseFloat($detailRow.find('input[name="discount[]"]').val()) || 0;
                const netProfit = parseFloat($detailRow.find('input[name="net_profit[]"]').val()) || 0;
                const destCollect = parseFloat($detailRow.find('input[name="dest_collect_amount[]"]').val()) || 0;
                
                totalShipping += shipping;
                totalQty += qty;
                totalWeight += weight;
                totalUnitPrice += unitPrice;
                totalCod += cod;
                totalCodActual += codActual;
                totalCommVal += shipping * (commRate / 100);
                totalDiscount += discount;
                totalNetProfit += netProfit;
                totalDestCollect += destCollect;
            });
            
            $('#tot_weight').text(totalWeight.toFixed(3) + ' กก.');
            $('#tot_qty').text(totalQty);
            $('#tot_cod_amount').text(totalCod.toFixed(2));
            $('#tot_shipping_cost').text(totalShipping.toFixed(2));
            $('#tot_unit_price').text(totalUnitPrice.toFixed(2));
            $('#tot_cod_actual').text(totalCodActual.toFixed(2));
            $('#tot_discount').text(totalDiscount.toFixed(2));
            $('#tot_net_profit').text(totalNetProfit.toFixed(2));
            $('#tot_dest_collect').text(totalDestCollect.toFixed(2));
            $('#tot_commission').text(totalCommVal.toFixed(2));
            
            $('#lbl_manual_shipping').text('฿' + totalShipping.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
            $('#lbl_manual_cod').text(totalCod.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' บาท');
            
            const avgCommRate = totalShipping > 0 ? (totalCommVal / totalShipping) * 100 : 0;
            $('#lbl_manual_commission').text(avgCommRate.toFixed(3) + '% (' + totalCommVal.toFixed(2) + ' บาท)');
            
            $('#lbl_manual_collect').text(totalCod.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' บาท');
            $('#lbl_manual_discount').text(totalDiscount.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' บาท');
            $('#lbl_manual_net_profit').text(totalNetProfit.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' บาท');
        }

        function addParcelRow(data = {}) {
            parcelRowIdx++;
            
            let tracking = data.tracking_no || '';
            const ref_tracking = data.ref_tracking || '';
            const details = data.parcel_details || '';
            const shipping_cost = data.order_total || '';
            const qty = data.quantity || 1;
            const weight = data.weight || '';
            const width = data.width || '';
            const length = data.length || '';
            const height = data.height || '';
            const unit_price = data.unit_price || '';
            const unit_name = data.unit_name || 'ชิ้น';
            const cod = data.cod_amount || '';
            const cod_actual = data.cod_actual || '';
            const commission = data.commission_rate || '';
            const discount = data.discount || '';
            const net_profit = data.net_profit || '';
            const dest_collect = data.dest_collect_amount || '';
            
            if (!tracking) {
                const prefix = $('#manual_order_type').val() || '';
                const suffix = $('#manual_order_no_suffix').val().trim();
                if (prefix && suffix) {
                    const rowNum = $parcelsTbody.children().length / 2 + 1;
                    tracking = `${prefix}${suffix}-${rowNum}`;
                }
            }

            const tr = `
                <tr class="parcel-row" id="parcel-row-${parcelRowIdx}">
                    <td class="text-center align-middle row-number">${$parcelsTbody.children().length / 2 + 1}</td>
                    <td>
                        <input type="text" name="tracking_no[]" class="form-control form-control-sm trk-input bg-light font-weight-bold text-primary" value="${tracking}" placeholder="รหัสพัสดุ (สร้างอัตโนมัติ)..." readonly required>
                    </td>
                    <td>
                        <input type="text" name="ref_tracking[]" class="form-control form-control-sm" value="${ref_tracking}" placeholder="Ref Tracking...">
                    </td>
                    <td>
                        <input type="number" step="0.001" min="0" name="weight[]" class="form-control form-control-sm text-center" value="${weight}" placeholder="0.000">
                    </td>
                    <td>
                        <div class="input-group input-group-sm">
                            <input type="number" step="0.1" name="width[]" class="form-control px-1 text-center" value="${width}" placeholder="ก">
                            <input type="number" step="0.1" name="length[]" class="form-control px-1 text-center" value="${length}" placeholder="ย">
                            <input type="number" step="0.1" name="height[]" class="form-control px-1 text-center" value="${height}" placeholder="ส">
                        </div>
                    </td>
                    <td>
                        <input type="number" min="1" name="quantity[]" class="form-control form-control-sm text-center" value="${qty}">
                    </td>
                    <td>
                        <input type="number" step="0.01" min="0" name="cod_amount[]" class="form-control form-control-sm text-end" value="${cod}" placeholder="0.00">
                    </td>
                    <td>
                        <input type="number" step="0.01" min="0" name="order_total[]" class="form-control form-control-sm text-end fw-bold text-danger" value="${shipping_cost}" placeholder="0.00">
                    </td>
                    <td class="text-center align-middle text-nowrap">
                        <button type="button" class="btn btn-xs btn-outline-info btn-toggle-detail" data-row="${parcelRowIdx}"><i class="fas fa-cog"></i></button>
                        <button type="button" class="btn btn-xs btn-outline-danger btn-delete-row"><i class="fas fa-trash-alt"></i></button>
                    </td>
                </tr>
                <tr class="parcel-detail-row table-light d-none" id="detail-row-${parcelRowIdx}">
                    <td></td>
                    <td colspan="8" class="p-3 bg-light border-start border-info border-3">
                        <div class="row g-2">
                            <div class="col-md-3">
                                <label class="form-label small mb-0 fw-bold text-muted">รายละเอียดพัสดุ</label>
                                <input type="text" name="parcel_details[]" class="form-control form-control-sm" value="${details}" placeholder="รายละเอียด...">
                            </div>
                            <div class="col-md-1">
                                <label class="form-label small mb-0 fw-bold text-muted">ราคา/ชิ้น</label>
                                <input type="number" step="0.01" min="0" name="unit_price[]" class="form-control form-control-sm text-end" value="${unit_price}" placeholder="0.00">
                            </div>
                            <div class="col-md-1">
                                <label class="form-label small mb-0 fw-bold text-muted">หน่วย</label>
                                <input type="text" name="unit_name[]" class="form-control form-control-sm text-center" value="${unit_name}">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small mb-0 fw-bold text-muted">COD รับจริง</label>
                                <input type="number" step="0.01" min="0" name="cod_actual[]" class="form-control form-control-sm text-end" value="${cod_actual}" placeholder="0.00">
                            </div>
                            <div class="col-md-1">
                                <label class="form-label small mb-0 fw-bold text-muted">Comm(%)</label>
                                <input type="number" step="0.01" min="0" name="commission[]" class="form-control form-control-sm text-end" value="${commission}" placeholder="0.00">
                            </div>
                            <div class="col-md-1.5">
                                <label class="form-label small mb-0 fw-bold text-muted">ส่วนลด (฿)</label>
                                <input type="number" step="0.01" min="0" name="discount[]" class="form-control form-control-sm text-end" value="${discount}" placeholder="0.00">
                            </div>
                            <div class="col-md-1.5">
                                <label class="form-label small mb-0 fw-bold text-muted">กำไรสุทธิ (฿)</label>
                                <input type="number" step="0.01" min="0" name="net_profit[]" class="form-control form-control-sm text-end" value="${net_profit}" placeholder="0.00">
                            </div>
                            <div class="col-md-1">
                                <label class="form-label small mb-0 fw-bold text-muted">เก็บปลายทาง</label>
                                <input type="number" step="0.01" min="0" name="dest_collect_amount[]" class="form-control form-control-sm text-end" value="${dest_collect}" placeholder="0.00">
                            </div>
                        </div>
                    </td>
                </tr>
            `;
            $parcelsTbody.append(tr);
            recalculateRowNumbers();
            updateManualOrderTotals();
        }

        $parcelsTbody.on('click', '.btn-toggle-detail', function() {
            const rowIdx = $(this).data('row');
            $(`#detail-row-${rowIdx}`).toggleClass('d-none');
            $(this).toggleClass('btn-info text-white btn-outline-info');
        });

        function recalculateRowNumbers() {
            $parcelsTbody.find('.parcel-row').each(function(index) {
                $(this).find('.row-number').text(index + 1);
            });
            autoGenerateTrackingNos();
        }

        $('#btn-add-parcel-row').on('click', function() {
            addParcelRow();
        });

        $parcelsTbody.on('click', '.btn-delete-row', function() {
            if ($parcelsTbody.find('.parcel-row').length <= 1) {
                toastr.warning('ต้องมีรายการพัสดุอย่างน้อย 1 รายการ');
                return;
            }
            const row = $(this).closest('tr');
            const rowIdx = row.attr('id').split('-').pop();
            $(`#detail-row-${rowIdx}`).remove();
            row.remove();
            recalculateRowNumbers();
            updateManualOrderTotals();
        });

        $parcelsTbody.on('input change', 'input', function() {
            updateManualOrderTotals();
        });

        // Initialize form fields
        const dateStr = new Date().toISOString().slice(2,10).replace(/-/g, "");
        const randSuffix = Math.floor(1000 + Math.random() * 9000);
        $('#manual_order_no_suffix').val(dateStr + randSuffix);
        
        addParcelRow();

        // Submit form via AJAX
        $('#createOrderForm').on('submit', function(e) {
            e.preventDefault();
            
            if (!this.checkValidity()) {
                const firstInvalid = this.querySelector(':invalid');
                if (firstInvalid) {
                    const tabPane = firstInvalid.closest('.tab-pane');
                    if (tabPane) {
                        const tabId = tabPane.id;
                        const tabButton = document.querySelector(`#createOrderTabs button[data-bs-target="#${tabId}"]`);
                        if (tabButton && !tabButton.classList.contains('active')) {
                            const tab = bootstrap.Tab.getOrCreateInstance(tabButton);
                            $(tabButton).one('shown.bs.tab', function() {
                                setTimeout(() => {
                                    firstInvalid.focus();
                                    firstInvalid.reportValidity();
                                }, 50);
                            });
                            tab.show();
                            return;
                        }
                    }
                    firstInvalid.focus();
                    firstInvalid.reportValidity();
                }
                return;
            }
            
            if (!$custHiddenId.val()) {
                toastr.error('กรุณาเลือกสาขา/ลูกค้าก่อนบันทึก');
                return;
            }

            let hasEmptyTracking = false;
            $('.trk-input').each(function() {
                if (!$(this).val().trim()) {
                    hasEmptyTracking = true;
                }
            });

            if (hasEmptyTracking) {
                toastr.error('กรุณากรอกรหัสพัสดุในทุกแถว');
                return;
            }

            const formData = $(this).serialize();
            
            $.ajax({
                url: window.location.pathname,
                method: 'POST',
                data: formData,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        isDirty = false; // reset dirty flag since saved
                        
                        if (response.inserted_ids && response.inserted_ids.length > 0) {
                            window.lastCreatedIds = response.inserted_ids;
                            $('#printAfterCreateMessage').html(
                                `คีย์ออเดอร์งานขนส่งสำเร็จ จำนวน <strong>${response.inserted_ids.length}</strong> รายการพัสดุเรียบร้อยแล้ว คุณต้องการพิมพ์ใบเสร็จหรือสติ๊กเกอร์แปะหน้าพัสดุเลยหรือไม่?`
                            );
                            $('#printAfterCreateModal').modal('show');
                        } else {
                            toastr.success(response.message || 'คีย์ออเดอร์สำเร็จ');
                            setTimeout(() => {
                                window.location.href = 'create_job.php';
                            }, 1500);
                        }
                    } else {
                        toastr.error(response.error || 'เกิดข้อผิดพลาดในการบันทึกข้อมูล');
                    }
                },
                error: function(xhr) {
                    let errMsg = 'เกิดข้อผิดพลาดในการส่งข้อมูล';
                    if (xhr.responseJSON && xhr.responseJSON.error) {
                        errMsg = xhr.responseJSON.error;
                    }
                    toastr.error(errMsg);
                }
            });
        });

        // --- Print Success Modal Actions ---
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
            window.location.href = 'create_job.php';
        });

        $('#printAfterCreateModal').on('hidden.bs.modal', function () {
            window.location.href = 'create_job.php';
        });

        // Warn before leaving page
        window.addEventListener('beforeunload', function (e) {
            if (isDirty) {
                e.preventDefault();
                e.returnValue = 'คุณมีข้อมูลที่ยังไม่ได้บันทึก ต้องการออกจากหน้านี้จริงหรือไม่?';
            }
        });
    });
    </script>
</body>
</html>
