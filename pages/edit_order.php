<?php
date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$currentUser = getCurrentUser();
$salesOrderManager = $currentUser['managers']['sales_order'] ?? null;
$customerManager = $currentUser['managers']['customer'] ?? null;
$page_title = "แก้ไขข้อมูลออเดอร์งานส่ง";

$orderId = (int)($_GET['id'] ?? 0);
if ($orderId <= 0) {
    $_SESSION['form_error_sales_order'] = "รหัสออเดอร์ไม่ถูกต้อง";
    redirect(BASE_URL . 'pages/create_job.php');
}

// --- Handle Edit Request ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit' && $salesOrderManager) {
    $edit_id = (int)($_POST['edit_order_id'] ?? 0);
    $edit_data = [
        'order_date' => sanitize($_POST['edit_order_date'] ?? ''),
        'tracking_no' => sanitize($_POST['edit_tracking_no'] ?? ''),
        'order_no' => sanitize($_POST['edit_order_no'] ?? ''),
        'branch_name' => sanitize($_POST['edit_branch_name'] ?? ''),
        'sender_name' => sanitize($_POST['edit_sender_name'] ?? ''),
        'receiver_name' => sanitize($_POST['edit_receiver_name'] ?? ''),
        'receiver_phone' => sanitize($_POST['edit_receiver_phone'] ?? ''),
        'receiver_address' => sanitize($_POST['edit_receiver_address'] ?? ''),
        'weight' => (float)($_POST['edit_weight'] ?? 0.0),
        'width' => (float)($_POST['edit_width'] ?? 0.0),
        'length' => (float)($_POST['edit_length'] ?? 0.0),
        'height' => (float)($_POST['edit_height'] ?? 0.0),
        'quantity' => (int)($_POST['edit_quantity'] ?? 1),
        'unit_price' => (float)($_POST['edit_unit_price'] ?? 0.0),
        'unit_name' => sanitize($_POST['edit_unit_name'] ?? 'ชิ้น'),
        'order_total' => (float)($_POST['edit_order_total'] ?? 0.0),
        'cod_amount' => (float)($_POST['edit_cod_amount'] ?? 0.0),
        'cod_actual' => (float)($_POST['edit_cod_actual'] ?? 0.0),
        'commission_rate' => (float)($_POST['edit_commission_rate'] ?? 0.0),
        'discount' => (float)($_POST['edit_discount'] ?? 0.0),
        'net_profit' => (float)($_POST['edit_net_profit'] ?? 0.0),
        'dest_collect_amount' => (float)($_POST['edit_dest_collect_amount'] ?? 0.0),
        'voucher_total' => (float)($_POST['edit_voucher_total'] ?? 0.0),
        'latest_driver' => sanitize($_POST['edit_latest_driver'] ?? ''),
        'latest_driver_phone' => sanitize($_POST['edit_latest_driver_phone'] ?? ''),
        'sales' => sanitize($_POST['edit_sales'] ?? ''),
        'payment_type' => sanitize($_POST['edit_payment_type'] ?? ''),
        'payment_term' => sanitize($_POST['edit_payment_term'] ?? ''),
        'payment_method' => sanitize($_POST['edit_payment_method'] ?? ''),
        'latest_voucher' => sanitize($_POST['edit_latest_voucher'] ?? ''),
        'bs_bank' => sanitize($_POST['edit_bs_bank'] ?? ''),
        'bs_bank_account' => sanitize($_POST['edit_bs_bank_account'] ?? ''),
        'cod_bank' => sanitize($_POST['edit_cod_bank'] ?? ''),
        'cod_bank_account' => sanitize($_POST['edit_cod_bank_account'] ?? ''),
        'network_notes' => sanitize($_POST['edit_network_notes'] ?? ''),
        'province' => sanitize($_POST['edit_province'] ?? ''),
        'receiver_address_abbr' => sanitize($_POST['edit_receiver_address_abbr'] ?? ''),
    ];

    try {
        if ($salesOrderManager->updateSalesOrder($edit_id, $edit_data)) {
            $_SESSION['form_message_sales_order'] = "แก้ไขข้อมูลออเดอร์ ID: {$edit_id} สำเร็จ";
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                exit(json_encode(['success' => true, 'message' => "แก้ไขข้อมูลสำเร็จ"]));
            }
        } else {
            $_SESSION['form_error_sales_order'] = "ไม่สามารถแก้ไขข้อมูลออเดอร์ ID: {$edit_id} ได้";
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                http_response_code(400);
                exit(json_encode(['error' => "ไม่สามารถแก้ไขข้อมูลได้"]));
            }
        }
    } catch (Exception $e) {
        error_log("Edit Sales Order Error: " . $e->getMessage());
        $_SESSION['form_error_sales_order'] = 'เกิดข้อผิดพลาดในการแก้ไข: ' . $e->getMessage();
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            http_response_code(500);
            exit(json_encode(['error' => $e->getMessage()]));
        }
    }

    if (!isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
        redirect(BASE_URL . 'pages/create_job.php');
    }
}

// Fetch Order Details
$order = null;
if ($salesOrderManager) {
    try {
        $db = getPDO();
        $stmt = $db->prepare("
            SELECT so.*, c.id AS customer_real_id, c.branch_code, c.branch_name AS cust_branch_name, c.contact_name AS cust_contact_name, c.phone AS cust_phone,
                   cl.address AS primary_address, cl.location_contact_name AS primary_contact, 
                   cl.location_phone AS primary_phone, cl.coordinates AS primary_coords, cl.location_link AS primary_link,
                   cl.subdistrict AS primary_subdistrict, cl.district AS primary_district,
                   cl.province AS primary_province, cl.postal_code AS primary_postal_code
            FROM sales_orders so
            LEFT JOIN customers c ON so.customer_id = c.id
            LEFT JOIN customer_locations cl ON c.id = cl.customer_id AND cl.is_primary = 1
            WHERE so.id = ?
        ");
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching order detail: " . $e->getMessage());
    }
}

if (!$order) {
    $_SESSION['form_error_sales_order'] = "ไม่พบออเดอร์ ID: {$orderId} ในระบบ";
    redirect(BASE_URL . 'pages/create_job.php');
}

$customersList = [];
if ($salesOrderManager && $customerManager) {
    try {
        $db = getPDO();
        $stmtCust = $db->query("
            SELECT c.id, c.branch_code, c.branch_name, c.contact_name, c.phone, c.caretaker, c.tax_id,
                   cl.address AS primary_address, cl.location_contact_name AS primary_contact, 
                   cl.location_phone AS primary_phone, cl.coordinates AS primary_coords, cl.location_link AS primary_link,
                   cl.subdistrict AS primary_subdistrict, cl.district AS primary_district,
                   cl.province AS primary_province, cl.postal_code AS primary_postal_code
            FROM customers c
            LEFT JOIN customer_locations cl ON c.id = cl.customer_id AND cl.is_primary = 1
            ORDER BY c.branch_code ASC
        ");
        $customersList = $stmtCust->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching customers for autocomplete: " . $e->getMessage());
        $customersList = [];
    }
}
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
        }
        .btn {
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.2s ease;
        }
        .btn-primary {
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            border: none;
            color: #fff;
        }
        .btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.2);
            color: #fff;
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
    <div class="main-content-wrapper">
        <main class="container mt-4 pb-5">
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-4 border-bottom">
                <h1 class="h2"><i class="fas fa-edit text-warning me-2"></i><?php echo $page_title; ?> <span class="text-muted">(ID: <?php echo $orderId; ?>)</span></h1>
                <div>
                    <a href="create_job.php" class="btn btn-outline-secondary shadow-sm">
                        <i class="fas fa-arrow-left me-1"></i> ย้อนกลับไปหน้าจัดการ
                    </a>
                </div>
            </div>

            <div class="card shadow-lg p-0">
                <form id="editOrderForm" method="POST">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="edit_order_id" value="<?php echo $orderId; ?>">
                    
                    <div class="card-body p-4">
                        <!-- Navigation Tabs -->
                        <ul class="nav nav-pills nav-fill mb-4" id="editOrderTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="edit-general-tab" data-bs-toggle="pill" data-bs-target="#edit-general" type="button" role="tab" aria-selected="true">
                                    <i class="fas fa-info-circle me-2"></i>1. ข้อมูลทั่วไป & ลูกค้า
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="edit-contacts-tab" data-bs-toggle="pill" data-bs-target="#edit-contacts" type="button" role="tab" aria-selected="false">
                                    <i class="fas fa-users me-2"></i>2. ข้อมูลผู้ส่ง & ผู้รับ
                                </button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="edit-finance-tab" data-bs-toggle="pill" data-bs-target="#edit-finance" type="button" role="tab" aria-selected="false">
                                    <i class="fas fa-boxes me-2"></i>3. รายการพัสดุ & การเงิน
                                </button>
                            </li>
                        </ul>

                        <div class="tab-content" id="editOrderTabsContent">
                            <!-- Edit Tab 1: General Info -->
                            <div class="tab-pane fade show active" id="edit-general" role="tabpanel">
                                <div class="card border shadow-sm">
                                    <div class="card-body p-4">
                                        <div class="row g-3">
                                            <div class="col-md-3">
                                                <label for="edit_order_date" class="form-label small fw-bold">วันที่ออเดอร์ <span class="text-danger">*</span></label>
                                                <input type="date" name="edit_order_date" id="edit_order_date" class="form-control" value="<?php echo htmlspecialchars($order['order_date'] ?? ''); ?>" required>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_cutoff_date" class="form-label small fw-bold">วันตัดรอบ</label>
                                                <input type="date" name="edit_cutoff_date" id="edit_cutoff_date" class="form-control" value="<?php echo htmlspecialchars($order['cutoff_date'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_shipper_provider" class="form-label small fw-bold">ผู้บริการขนส่ง</label>
                                                <input type="text" name="edit_shipper_provider" id="edit_shipper_provider" class="form-control" value="<?php echo htmlspecialchars($order['shipper_provider'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_service_type" class="form-label small fw-bold">ประเภทบริการ</label>
                                                <input type="text" name="edit_service_type" id="edit_service_type" class="form-control" value="<?php echo htmlspecialchars($order['service_type'] ?? ''); ?>">
                                            </div>

                                            <div class="col-md-4">
                                                <label for="edit_order_no" class="form-label small fw-bold">เลข SO/ออเดอร์ <span class="text-danger">*</span></label>
                                                <input type="text" name="edit_order_no" id="edit_order_no" class="form-control" value="<?php echo htmlspecialchars($order['order_no'] ?? ''); ?>" required>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="position-relative">
                                                    <label for="manual_customer_search" class="form-label small fw-bold">ค้นหาลูกค้า/สาขา <span class="text-danger">*</span></label>
                                                    <div class="input-group">
                                                        <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                                        <input type="text" id="manual_customer_search" class="form-control border-start-0" placeholder="พิมพ์ชื่อ, รหัสสาขา DP..." value="<?php echo htmlspecialchars($order['branch_name'] ?? ''); ?>" autocomplete="off" required>
                                                    </div>
                                                    <input type="hidden" name="edit_branch_name" id="edit_branch_name" value="<?php echo htmlspecialchars($order['branch_name'] ?? ''); ?>">
                                                    <input type="hidden" name="customer_id" id="manual_customer_id" value="<?php echo htmlspecialchars($order['customer_real_id'] ?? ''); ?>">
                                                    <div id="manual_customer_dropdown" class="dropdown-menu w-100 shadow-sm" style="max-height: 250px; overflow-y: auto; display: none; z-index: 1055;">
                                                        <!-- Dynamic Items -->
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <label for="edit_sales" class="form-label small fw-bold">Sales (ผู้ขาย)</label>
                                                <input type="text" name="edit_sales" id="edit_sales" class="form-control" value="<?php echo htmlspecialchars($order['sales'] ?? ''); ?>">
                                            </div>

                                            <div class="col-md-4">
                                                <label for="edit_branch_group" class="form-label small fw-bold">กลุ่มสาขา</label>
                                                <input type="text" name="edit_branch_group" id="edit_branch_group" class="form-control" value="<?php echo htmlspecialchars($order['branch_group'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-4">
                                                <label for="edit_current_storage" class="form-label small fw-bold">คลังจัดเก็บปัจจุบัน</label>
                                                <input type="text" name="edit_current_storage" id="edit_current_storage" class="form-control" value="<?php echo htmlspecialchars($order['current_storage'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-4">
                                                <label for="edit_ref_no" class="form-label small fw-bold">เลขอ้างอิงนำเข้า</label>
                                                <input type="text" name="edit_ref_no" id="edit_ref_no" class="form-control" value="<?php echo htmlspecialchars($order['ref_no'] ?? ''); ?>">
                                            </div>
                                        </div>

                                        <!-- Customer Info Preview Box (Prefilled if customer exists) -->
                                        <div id="manual_customer_info_box" class="mt-4 p-3 bg-light border rounded <?php echo !empty($order['branch_code']) ? '' : 'd-none'; ?>" style="font-size: 0.85rem;">
                                            <h6 class="fw-bold border-bottom pb-2 mb-2"><i class="fas fa-id-card text-primary me-1"></i> ข้อมูลลูกค้าที่เลือก</h6>
                                            <div class="row g-2">
                                                <div class="col-md-3"><strong>รหัสสาขา:</strong> <span id="info_cust_code"><?php echo htmlspecialchars($order['branch_code'] ?? '-'); ?></span></div>
                                                <div class="col-md-4"><strong>ผู้ดูแล:</strong> <span id="info_cust_caretaker"><?php echo htmlspecialchars($order['caretaker'] ?? '-'); ?></span></div>
                                                <div class="col-md-5"><strong>ที่อยู่หลัก:</strong> <span id="info_cust_address"><?php echo htmlspecialchars($order['primary_address'] ?? '-'); ?></span></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Edit Tab 2: Contacts -->
                            <div class="tab-pane fade" id="edit-contacts" role="tabpanel">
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
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <div class="card border shadow-sm p-4 h-100">
                                            <div class="card-header py-2 text-white d-flex justify-content-between align-items-center rounded-top" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); margin: -24px -24px 20px -24px;">
                                                <span class="fw-bold"><i class="fas fa-paper-plane me-2"></i>ข้อมูลผู้ส่ง (Sender)</span>
                                                <button type="button" class="btn btn-light btn-sm fw-bold" id="btn-set-sender-as-customer" style="font-size: 0.75rem;">
                                                    <i class="fas fa-user-check me-1"></i> ตั้งผู้ส่งเป็นลูกค้า
                                                </button>
                                            </div>
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <label for="edit_sender_name" class="form-label small fw-bold">ผู้ส่ง <span class="text-danger">*</span></label>
                                                    <input type="text" name="edit_sender_name" id="edit_sender_name" class="form-control" value="<?php echo htmlspecialchars($order['sender_name'] ?? ''); ?>" required>
                                                </div>
                                                <div class="col-12">
                                                    <label for="edit_sender_phone" class="form-label small fw-bold">เบอร์ผู้ส่ง</label>
                                                    <input type="text" name="edit_sender_phone" id="edit_sender_phone" class="form-control" value="<?php echo htmlspecialchars($order['sender_phone'] ?? ''); ?>">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-6">
                                        <div class="card border shadow-sm p-4 h-100">
                                            <div class="card-header py-2 text-white d-flex justify-content-between align-items-center rounded-top" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); margin: -24px -24px 20px -24px;">
                                                <span class="fw-bold"><i class="fas fa-user-tag me-2"></i>ข้อมูลผู้รับ (Receiver)</span>
                                                <button type="button" class="btn btn-light btn-sm fw-bold" id="btn-copy-branch-info" style="font-size: 0.75rem;">
                                                    <i class="fas fa-copy me-1"></i> คัดลอกจากข้อมูลสาขา
                                                </button>
                                            </div>
                                            <div class="row g-3">
                                                <div class="col-12">
                                                    <label for="edit_receiver_name" class="form-label small fw-bold">ผู้รับ <span class="text-danger">*</span></label>
                                                    <input type="text" name="edit_receiver_name" id="edit_receiver_name" class="form-control" value="<?php echo htmlspecialchars($order['receiver_name'] ?? ''); ?>" required>
                                                </div>
                                                <div class="col-12">
                                                    <label for="edit_receiver_phone" class="form-label small fw-bold">เบอร์ผู้รับ <span class="text-danger">*</span></label>
                                                    <input type="text" name="edit_receiver_phone" id="edit_receiver_phone" class="form-control" value="<?php echo htmlspecialchars($order['receiver_phone'] ?? ''); ?>" required>
                                                </div>
                                                <div class="col-12">
                                                    <label for="edit_receiver_address_abbr" class="form-label small fw-bold">ที่อยู่ผู้รับแบบย่อ</label>
                                                    <input type="text" name="edit_receiver_address_abbr" id="edit_receiver_address_abbr" class="form-control" value="<?php echo htmlspecialchars($order['receiver_address_abbr'] ?? ''); ?>">
                                                </div>
                                                <div class="col-12">
                                                    <label for="edit_receiver_address" class="form-label small fw-bold">ที่อยู่ผู้รับเต็ม <span class="text-danger">*</span></label>
                                                    <textarea name="edit_receiver_address" id="edit_receiver_address" class="form-control" rows="3" required><?php echo htmlspecialchars($order['receiver_address'] ?? ''); ?></textarea>
                                                </div>
                                                <div class="col-md-6">
                                                    <label for="edit_province" class="form-label small fw-bold">จังหวัด</label>
                                                    <input type="text" name="edit_province" id="edit_province" class="form-control" value="<?php echo htmlspecialchars($order['province'] ?? ''); ?>">
                                                </div>
                                                <div class="col-md-6">
                                                    <label for="edit_region" class="form-label small fw-bold">ภูมิภาค</label>
                                                    <input type="text" name="edit_region" id="edit_region" class="form-control" value="<?php echo htmlspecialchars($order['region'] ?? ''); ?>">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Edit Tab 3: Finance & Parcel details -->
                            <div class="tab-pane fade" id="edit-finance" role="tabpanel">
                                <div class="card border shadow-sm p-4 mb-4">
                                    <h6 class="fw-bold border-bottom pb-2 mb-3 text-info"><i class="fas fa-boxes me-2"></i>รายละเอียดพัสดุ & ขนาด</h6>
                                    <div class="row g-3">
                                        <div class="col-md-3">
                                            <label for="edit_tracking_no" class="form-label small fw-bold">รหัสพัสดุ (Tracking No) <span class="text-danger">*</span></label>
                                            <input type="text" name="edit_tracking_no" id="edit_tracking_no" class="form-control bg-light font-weight-bold text-primary" value="<?php echo htmlspecialchars($order['tracking_no'] ?? ''); ?>" required readonly>
                                        </div>
                                        <div class="col-md-3">
                                            <label for="edit_weight" class="form-label small fw-bold">น้ำหนัก (กก.)</label>
                                            <input type="number" step="0.001" name="edit_weight" id="edit_weight" class="form-control text-center" min="0" value="<?php echo htmlspecialchars($order['weight'] ?? 0.0); ?>">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">ขนาดพัสดุ (กว้าง x ยาว x สูง) ซม.</label>
                                            <div class="input-group">
                                                <input type="number" step="0.1" name="edit_width" id="edit_width" class="form-control text-center" placeholder="กว้าง" value="<?php echo htmlspecialchars($order['width'] ?? 0.0); ?>">
                                                <input type="number" step="0.1" name="edit_length" id="edit_length" class="form-control text-center" placeholder="ยาว" value="<?php echo htmlspecialchars($order['length'] ?? 0.0); ?>">
                                                <input type="number" step="0.1" name="edit_height" id="edit_height" class="form-control text-center" placeholder="สูง" value="<?php echo htmlspecialchars($order['height'] ?? 0.0); ?>">
                                            </div>
                                        </div>
                                        <div class="col-md-2">
                                            <label for="edit_quantity" class="form-label small fw-bold">จำนวนชิ้น</label>
                                            <input type="number" name="edit_quantity" id="edit_quantity" class="form-control text-center" min="1" value="<?php echo htmlspecialchars($order['quantity'] ?? 1); ?>">
                                        </div>

                                        <div class="col-md-4">
                                            <label for="edit_parcel_details" class="form-label small fw-bold">รายละเอียดสินค้า</label>
                                            <input type="text" name="edit_parcel_details" id="edit_parcel_details" class="form-control" placeholder="รายละเอียดพัสดุ..." value="<?php echo htmlspecialchars($order['parcel_details'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-4">
                                            <label for="edit_unit_price" class="form-label small fw-bold">ราคาต่อหน่วย</label>
                                            <input type="number" step="0.01" name="edit_unit_price" id="edit_unit_price" class="form-control text-end" min="0" value="<?php echo htmlspecialchars($order['unit_price'] ?? 0.0); ?>">
                                        </div>
                                        <div class="col-md-4">
                                            <label for="edit_unit_name" class="form-label small fw-bold">หน่วยนับ</label>
                                            <input type="text" name="edit_unit_name" id="edit_unit_name" class="form-control text-center" value="<?php echo htmlspecialchars($order['unit_name'] ?? 'ชิ้น'); ?>">
                                        </div>
                                    </div>
                                </div>

                                <div class="card border shadow-sm mb-4">
                                    <div class="card-header bg-dark text-white py-3">
                                        <h6 class="fw-bold mb-0 text-white"><i class="fas fa-wallet me-2 text-warning"></i>การชำระเงิน, บัญชี และข้อมูลเดินรถ</h6>
                                    </div>
                                    <div class="card-body p-4">
                                        <div class="row g-3">
                                            <div class="col-md-3">
                                                <label for="edit_order_total" class="form-label small fw-bold text-primary">ยอดออเดอร์/ค่าส่ง <span class="text-danger">*</span></label>
                                                <input type="number" step="0.01" name="edit_order_total" id="edit_order_total" class="form-control text-end fw-bold text-danger" min="0" value="<?php echo htmlspecialchars($order['order_total'] ?? 0.0); ?>" required>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_cod_amount" class="form-label small fw-bold text-danger">ยอด COD</label>
                                                <input type="number" step="0.01" name="edit_cod_amount" id="edit_cod_amount" class="form-control text-end" min="0" value="<?php echo htmlspecialchars($order['cod_amount'] ?? 0.0); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_cod_actual" class="form-label small fw-bold text-success">COD รับจริง</label>
                                                <input type="number" step="0.01" name="edit_cod_actual" id="edit_cod_actual" class="form-control text-end" min="0" value="<?php echo htmlspecialchars($order['cod_actual'] ?? 0.0); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_commission_rate" class="form-label small fw-bold">คอมมิชชัน (%)</label>
                                                <input type="number" step="0.01" name="edit_commission_rate" id="edit_commission_rate" class="form-control text-end" min="0" value="<?php echo htmlspecialchars($order['commission_rate'] ?? 0.0); ?>">
                                            </div>

                                            <div class="col-md-3">
                                                <label for="edit_discount" class="form-label small fw-bold text-secondary">ส่วนลด (฿)</label>
                                                <input type="number" step="0.01" name="edit_discount" id="edit_discount" class="form-control text-end" min="0" value="<?php echo htmlspecialchars($order['discount'] ?? 0.0); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_net_profit" class="form-label small fw-bold text-success">กำไรสุทธิ (฿)</label>
                                                <input type="number" step="0.01" name="edit_net_profit" id="edit_net_profit" class="form-control text-end" value="<?php echo htmlspecialchars($order['net_profit'] ?? 0.0); ?>" readonly>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_dest_collect_amount" class="form-label small fw-bold">ยอดเก็บปลายทาง (Dest)</label>
                                                <input type="number" step="0.01" name="edit_dest_collect_amount" id="edit_dest_collect_amount" class="form-control text-end" value="<?php echo htmlspecialchars($order['dest_collect_amount'] ?? 0.0); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_voucher_total" class="form-label small fw-bold">ค่าขนส่งใบคุม (Voucher Total)</label>
                                                <input type="number" step="0.01" name="edit_voucher_total" id="edit_voucher_total" class="form-control text-end" value="<?php echo htmlspecialchars($order['voucher_total'] ?? 0.0); ?>">
                                            </div>

                                            <!-- Payment Options -->
                                            <div class="col-md-3">
                                                <label for="edit_payment_type" class="form-label small fw-bold">ประเภทชำระเงิน</label>
                                                <input type="text" name="edit_payment_type" id="edit_payment_type" class="form-control form-control-sm" value="<?php echo htmlspecialchars($order['payment_type'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_payment_term" class="form-label small fw-bold">เงื่อนไขชำระเงิน</label>
                                                <input type="text" name="edit_payment_term" id="edit_payment_term" class="form-control form-control-sm" value="<?php echo htmlspecialchars($order['payment_term'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_payment_method" class="form-label small fw-bold">วิธีชำระเงิน</label>
                                                <select name="edit_payment_method" id="edit_payment_method" class="form-select form-select-sm">
                                                    <option value="เงินสด" <?php echo ($order['payment_method'] === 'เงินสด') ? 'selected' : ''; ?>>เงินสด</option>
                                                    <option value="โอนเงิน" <?php echo ($order['payment_method'] === 'โอนเงิน') ? 'selected' : ''; ?>>โอนเงิน</option>
                                                    <option value="เครดิต" <?php echo ($order['payment_method'] === 'เครดิต') ? 'selected' : ''; ?>>เครดิต</option>
                                                </select>
                                            </div>
                                            <div class="col-md-3">
                                                <label for="edit_latest_voucher" class="form-label small fw-bold">บิลชำระเงิน/ใบคุมล่าสุด</label>
                                                <input type="text" name="edit_latest_voucher" id="edit_latest_voucher" class="form-control form-control-sm" value="<?php echo htmlspecialchars($order['latest_voucher'] ?? ''); ?>">
                                            </div>

                                            <div class="col-md-3">
                                                 <label for="edit_bs_bank" class="form-label small fw-bold">ธนาคาร BS</label>
                                                 <input type="text" name="edit_bs_bank" id="edit_bs_bank" class="form-control form-control-sm" value="<?php echo htmlspecialchars($order['bs_bank'] ?? ''); ?>">
                                             </div>
                                             <div class="col-md-3">
                                                 <label for="edit_bs_bank_account" class="form-label small fw-bold">เลขบัญชี BS</label>
                                                 <input type="text" name="edit_bs_bank_account" id="edit_bs_bank_account" class="form-control form-control-sm" value="<?php echo htmlspecialchars($order['bs_bank_account'] ?? ''); ?>">
                                             </div>
                                             <div class="col-md-3">
                                                 <label for="edit_cod_bank" class="form-label small fw-bold text-success">ธนาคาร COD</label>
                                                 <input type="text" name="edit_cod_bank" id="edit_cod_bank" class="form-control form-control-sm" value="<?php echo htmlspecialchars($order['cod_bank'] ?? ''); ?>">
                                             </div>
                                             <div class="col-md-3">
                                                 <label for="edit_cod_bank_account" class="form-label small fw-bold text-success">เลขบัญชี COD</label>
                                                 <input type="text" name="edit_cod_bank_account" id="edit_cod_bank_account" class="form-control form-control-sm" value="<?php echo htmlspecialchars($order['cod_bank_account'] ?? ''); ?>">
                                             </div>
      
                                             <input type="hidden" name="edit_latest_driver" id="edit_latest_driver" value="<?php echo htmlspecialchars($order['latest_driver'] ?? ''); ?>">
                                             <input type="hidden" name="edit_latest_driver_phone" id="edit_latest_driver_phone" value="<?php echo htmlspecialchars($order['latest_driver_phone'] ?? ''); ?>">

                                            <div class="col-12">
                                                <label for="edit_network_notes" class="form-label small fw-bold">หมายเหตุเครือข่าย</label>
                                                <input type="text" name="edit_network_notes" id="edit_network_notes" class="form-control form-control-sm" value="<?php echo htmlspecialchars($order['network_notes'] ?? ''); ?>">
                                            </div>
                                        </div>

                                        <!-- Summary Box -->
                                        <div class="row border-top pt-3 mt-4" id="manual_summary_container" style="font-size: 0.85rem; line-height: 1.8;">
                                            <div class="col-md-4 border-end">
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">ค่าขนส่ง:</span>
                                                    <span class="fw-bold text-danger" id="lbl_edit_shipping">฿0.00</span>
                                                </div>
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">คอมมิชชัน:</span>
                                                    <span class="fw-bold" id="lbl_edit_commission">0.00% (0.00 บาท)</span>
                                                </div>
                                            </div>
                                            <div class="col-md-4 border-end">
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">ยอด COD:</span>
                                                    <span class="fw-bold text-primary" id="lbl_edit_cod">0.00 บาท</span>
                                                </div>
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">ยอดเก็บได้จริง:</span>
                                                    <span class="fw-bold text-success" id="lbl_edit_collect">0.00 บาท</span>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">ส่วนลด:</span>
                                                    <span class="fw-bold text-secondary" id="lbl_edit_discount">0.00 บาท</span>
                                                </div>
                                                <div class="d-flex justify-content-between px-2">
                                                    <span class="text-muted">กำไรสุทธิ:</span>
                                                    <span class="fw-bold text-success" id="lbl_edit_net_profit">0.00 บาท</span>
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
                        <button type="submit" class="btn btn-primary fw-bold"><i class="fas fa-save me-1"></i>บันทึกการแก้ไข</button>
                    </div>
                </form>
            </div>
        </main>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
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

        const customersList = <?php echo json_encode($customersList); ?>;
        let isDirty = false;
        let selectedCustData = null;

        // Monitor changes to show beforeunload warning
        $(document).on('change input', '#editOrderForm input, #editOrderForm select, #editOrderForm textarea', function() {
            isDirty = true;
        });

        // Initialize selected customer data if prefilled
        const initialCustId = $('#manual_customer_id').val();
        if (initialCustId) {
            selectedCustData = customersList.find(c => c.id == initialCustId) || null;
        }

        // --- Customer Autocomplete ---
        const $custSearch = $('#manual_customer_search');
        const $custDropdown = $('#manual_customer_dropdown');
        const $custHiddenId = $('#manual_customer_id');
        const $infoBox = $('#manual_customer_info_box');

        function filterCustomers(query) {
            $custDropdown.empty();
            if (!query) {
                renderDropdownItems(customersList.slice(0, 20));
                return;
            }
            
            query = query.toLowerCase().trim();
            const filtered = customersList.filter(c => {
                const code = (c.branch_code || '').toLowerCase();
                const name = (c.branch_name || '').toLowerCase();
                const contact = (c.contact_name || '').toLowerCase();
                return code.includes(query) || name.includes(query) || contact.includes(query);
            });
            
            renderDropdownItems(filtered.slice(0, 50));
        }

        function renderDropdownItems(items) {
            if (items.length === 0) {
                $custDropdown.append('<a class="dropdown-item disabled text-muted">ไม่พบข้อมูลลูกค้า</a>');
                $custDropdown.show();
                return;
            }

            items.forEach(c => {
                const label = `${c.branch_code} - ${c.branch_name} (${c.contact_name || 'N/A'})`;
                const $item = $('<a class="dropdown-item" href="#"></a>')
                    .text(label)
                    .data('customer', c);
                $custDropdown.append($item);
            });
            $custDropdown.show();
        }

        $custSearch.on('focus input', function() {
            filterCustomers($(this).val());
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
            $('#edit_branch_name').val(c.branch_name);
            $custSearch.val(`${c.branch_code} - ${c.branch_name}`);
            $custDropdown.hide();

            $('#info_cust_code').text(c.branch_code);
            $('#info_cust_caretaker').text(c.caretaker || '-');
            $('#info_cust_address').text(c.primary_address || 'ไม่มีที่อยู่หลัก');
            $infoBox.removeClass('d-none');

            $('#edit_sales').val(c.caretaker || '');
            $('#edit_sender_name').val(c.branch_name || '');
        });

        $('#btn-copy-branch-info').on('click', function() {
            if (!selectedCustData) {
                toastr.warning('กรุณาเลือกสาขา/ลูกค้าก่อนคัดลอกข้อมูล');
                return;
            }
            $('#edit_receiver_name').val(selectedCustData.primary_contact || selectedCustData.contact_name || '');
            $('#edit_receiver_phone').val(selectedCustData.primary_phone || selectedCustData.phone || '');
            $('#edit_receiver_address').val(selectedCustData.primary_address || '');
            $('#edit_receiver_address_abbr').val(selectedCustData.primary_subdistrict + ' ' + selectedCustData.primary_district);
            $('#edit_province').val(selectedCustData.primary_province || '');
            toastr.success('คัดลอกข้อมูลสาขาไปยังข้อมูลผู้รับเรียบร้อยแล้ว');
        });

        $('#btn-set-sender-as-customer').on('click', function() {
            if (!selectedCustData) {
                toastr.warning('กรุณาเลือกสาขา/ลูกค้าก่อนตั้งผู้ส่ง');
                return;
            }
            $('#edit_sender_name').val(selectedCustData.branch_name || '');
            $('#edit_sender_phone').val(selectedCustData.phone || selectedCustData.primary_phone || '');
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
                $('#edit_receiver_name').val(parsed.name);
                $('#edit_receiver_phone').val(parsed.phone);
                
                let fullAddr = parsed.addressHouse;
                if (parsed.subdistrict) fullAddr += ` ต.${parsed.subdistrict}`;
                if (parsed.district) fullAddr += ` อ.${parsed.district}`;
                if (parsed.province) fullAddr += ` จ.${parsed.province}`;
                if (parsed.zip) fullAddr += ` ${parsed.zip}`;
                
                $('#edit_receiver_address').val(fullAddr);
                $('#edit_province').val(parsed.province);
                $('#edit_receiver_address_abbr').val((parsed.subdistrict || '') + ' ' + (parsed.district || ''));
                
                toastr.success('แยกวิเคราะห์และแก้ไขที่อยู่ผู้รับสำเร็จ');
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
            
            const prov = item.province || '';
            const sub = item.subdistrict || '';
            const dist = item.district || '';
            const zip = item.postal_code || '';
            
            let currentVal = $('#edit_receiver_address').val().trim();
            let suffix = `ต.${sub} อ.${dist} จ.${prov} ${zip}`;
            
            $('#edit_receiver_address').val(currentVal + (currentVal ? ' ' : '') + suffix);
            $('#edit_province').val(prov);
            $('#edit_receiver_address_abbr').val(sub + ' ' + dist);
            
            toastr.success('เติมที่อยู่ผู้รับสำเร็จ');
            
            $globalAddrSearch.val('');
            $globalAddrDropdown.hide();
        });

        // --- Real-Time Net Profit Calculation ---
        function calculateEditNetProfit() {
            const shipping = parseFloat($('#edit_order_total').val()) || 0;
            const discount = parseFloat($('#edit_discount').val()) || 0;
            const netProfit = shipping - discount;
            $('#edit_net_profit').val(netProfit.toFixed(2));
            
            // Update summary box
            $('#lbl_edit_shipping').text('฿' + shipping.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
            $('#lbl_edit_discount').text(discount.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' บาท');
            $('#lbl_edit_net_profit').text(netProfit.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' บาท');
            
            const cod = parseFloat($('#edit_cod_amount').val()) || 0;
            $('#lbl_edit_cod').text(cod.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' บาท');
            
            const commRate = parseFloat($('#edit_commission_rate').val()) || 0;
            const commVal = shipping * (commRate / 100);
            $('#lbl_edit_commission').text(commRate.toFixed(3) + '% (' + commVal.toFixed(2) + ' บาท)');
            
            const codActual = parseFloat($('#edit_cod_actual').val()) || 0;
            $('#lbl_edit_collect').text(codActual.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' บาท');
        }

        $(document).on('input change', '#edit_order_total, #edit_discount, #edit_cod_amount, #edit_commission_rate, #edit_cod_actual', function() {
            calculateEditNetProfit();
        });

        // Initialize calculations
        calculateEditNetProfit();

        // Submit form via AJAX
        $('#editOrderForm').on('submit', function(e) {
            e.preventDefault();
            
            if (!this.checkValidity()) {
                const firstInvalid = this.querySelector(':invalid');
                if (firstInvalid) {
                    const tabPane = firstInvalid.closest('.tab-pane');
                    if (tabPane) {
                        const tabId = tabPane.id;
                        const tabButton = document.querySelector(`#editOrderTabs button[data-bs-target="#${tabId}"]`);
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

            const formData = $(this).serialize();
            
            $.ajax({
                url: window.location.pathname + '?id=' + <?php echo $orderId; ?>,
                method: 'POST',
                data: formData,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        isDirty = false;
                        toastr.success(response.message || 'แก้ไขข้อมูลสำเร็จ');
                        setTimeout(() => {
                            window.location.href = 'create_job.php';
                        }, 1500);
                    } else {
                        toastr.error(response.error || 'เกิดข้อผิดพลาดในการแก้ไขข้อมูล');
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
