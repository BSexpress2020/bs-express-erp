<?php
date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$currentUser = getCurrentUser();
$voucherManager = $currentUser['managers']['voucher'] ?? new VoucherManager();

// --- AJAX Endpoints ---
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    if ($_GET['action'] === 'get_details') {
        $no = sanitize($_GET['no'] ?? '');
        $details = $voucherManager->getVoucherDetails($no);
        if ($details) {
            echo json_encode(['success' => true, 'data' => $details]);
        } else {
            echo json_encode(['success' => false, 'error' => 'ไม่พบข้อมูลใบคุม']);
        }
        exit;
    }

    if ($_GET['action'] === 'update_status' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        requireCsrf();
        $input = json_decode(file_get_contents('php://input'), true);
        $no = sanitize($input['no'] ?? '');
        $status = sanitize($input['status'] ?? '');

        $result = $voucherManager->updateVoucherStatus($no, $status);
        if ($result) {
            echo json_encode(['success' => true, 'message' => 'อัปเดตสถานะทริปสำเร็จ']);
        } else {
            echo json_encode(['success' => false, 'error' => $voucherManager->getLastError() ?: 'เกิดข้อผิดพลาดในการอัปเดต']);
        }
        exit;
    }

    if ($_GET['action'] === 'dissolve' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        requireCsrf();
        $input = json_decode(file_get_contents('php://input'), true);
        $no = sanitize($input['no'] ?? '');

        $result = $voucherManager->dissolveVoucher($no);
        if ($result) {
            echo json_encode(['success' => true, 'message' => 'ยกเลิกใบคุมและคืนค่าข้อมูลสำเร็จ']);
        } else {
            echo json_encode(['success' => false, 'error' => $voucherManager->getLastError() ?: 'เกิดข้อผิดพลาดในการยกเลิก']);
        }
        exit;
    }
}

// --- Filter Handling ---
$filters = [
    'start_date' => sanitize($_GET['start_date'] ?? date('Y-m-d', strtotime('-14 days'))),
    'end_date' => sanitize($_GET['end_date'] ?? date('Y-m-d')),
    'driver_name' => sanitize($_GET['driver_name'] ?? 'all'),
    'control_sheet_status' => sanitize($_GET['control_sheet_status'] ?? 'all'),
    'voucher_type' => sanitize($_GET['voucher_type'] ?? 'all'),
    'search' => sanitize($_GET['search'] ?? '')
];

$vouchers = $voucherManager->getAllVouchers($filters);
$uniqueDrivers = $voucherManager->getUniqueDrivers();
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>สถานะใบคุม - ระบบจัดการ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&family=Kanit:wght@300;400;500;600;700&display=swap');
        
        .main-content-wrapper {
            font-family: 'Outfit', 'Kanit', sans-serif;
            background-color: var(--bg-main);
            color: var(--text-main);
        }

        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 20px var(--shadow-color);
            background-color: var(--modal-bg);
            border: 1px solid var(--border-color);
            transition: all 0.3s ease;
        }

        .table-responsive {
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid var(--border-color);
        }

        .table {
            margin-bottom: 0;
            vertical-align: middle;
            color: var(--text-main);
        }
        .table th {
            background-color: var(--hover-bg);
            color: var(--text-muted);
            font-weight: 600;
            border-bottom: 2px solid var(--border-color);
            font-size: 0.85rem;
            text-transform: uppercase;
            padding: 14px 16px;
        }
        .table td {
            font-size: 0.88rem;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border-color);
        }

        /* Status Badge custom overrides */
        .badge.bg-pending {
            background-color: rgba(108, 117, 125, 0.12);
            color: #6c757d !important;
            border: 1px solid rgba(108, 117, 125, 0.18);
        }
        .badge.bg-start {
            background-color: rgba(13, 110, 253, 0.12);
            color: #0d6efd !important;
            border: 1px solid rgba(13, 110, 253, 0.18);
        }
        .badge.bg-end {
            background-color: rgba(253, 126, 20, 0.12);
            color: #fd7e14 !important;
            border: 1px solid rgba(253, 126, 20, 0.18);
        }
        .badge.bg-finish {
            background-color: rgba(25, 135, 84, 0.12);
            color: #198754 !important;
            border: 1px solid rgba(25, 135, 84, 0.18);
        }

        .badge.bg-pk1 {
            background-color: rgba(23, 162, 184, 0.12);
            color: #17a2b8 !important;
            border: 1px solid rgba(23, 162, 184, 0.18);
        }

        .badge.bg-pk3 {
            background-color: rgba(10f, 23, 184, 0.12);
            background-color: rgba(111, 66, 193, 0.12);
            color: #6f42c1 !important;
            border: 1px solid rgba(111, 66, 193, 0.18);
        }

        .table-items td {
            font-size: 0.82rem;
            padding: 8px 12px;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-route text-primary"></i> แดชบอร์ดสถานะใบคุม</h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <a href="vouchers.php" class="btn btn-primary shadow-sm">
                        <i class="fas fa-plus"></i> สร้างใบคุมใหม่
                    </a>
                </div>
            </div>

            <!-- Filter Panel -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <div class="col-md-2">
                            <label for="start_date" class="form-label small fw-bold">วันที่เริ่มต้น</label>
                            <input type="date" name="start_date" id="start_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filters['start_date']); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="end_date" class="form-label small fw-bold">วันที่สิ้นสุด</label>
                            <input type="date" name="end_date" id="end_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($filters['end_date']); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="driver_name" class="form-label small fw-bold">พนักงานคนขับ</label>
                            <select name="driver_name" id="driver_name" class="form-select form-select-sm">
                                <option value="all">ทั้งหมด</option>
                                <?php foreach ($uniqueDrivers as $drv): ?>
                                    <option value="<?php echo htmlspecialchars($drv); ?>" <?php echo $filters['driver_name'] === $drv ? 'selected' : ''; ?>><?php echo htmlspecialchars($drv); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="control_sheet_status" class="form-label small fw-bold">สถานะทริป</label>
                            <select name="control_sheet_status" id="control_sheet_status" class="form-select form-select-sm">
                                <option value="all" <?php echo $filters['control_sheet_status'] === 'all' ? 'selected' : ''; ?>>ทั้งหมด</option>
                                <option value="Pending trip" <?php echo $filters['control_sheet_status'] === 'Pending trip' ? 'selected' : ''; ?>>รอเดินทริป</option>
                                <option value="Start trip" <?php echo $filters['control_sheet_status'] === 'Start trip' ? 'selected' : ''; ?>>เริ่มทริป</option>
                                <option value="End trip" <?php echo $filters['control_sheet_status'] === 'End trip' ? 'selected' : ''; ?>>จบทริป</option>
                                <option value="Finish trip" <?php echo $filters['control_sheet_status'] === 'Finish trip' ? 'selected' : ''; ?>>เสร็จสิ้นทริป</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="voucher_type" class="form-label small fw-bold">ประเภทใบคุม</label>
                            <select name="voucher_type" id="voucher_type" class="form-select form-select-sm">
                                <option value="all" <?php echo $filters['voucher_type'] === 'all' ? 'selected' : ''; ?>>ทั้งหมด</option>
                                <option value="PK1" <?php echo $filters['voucher_type'] === 'PK1' ? 'selected' : ''; ?>>ใบคุมสาขา (PK1)</option>
                                <option value="PK3" <?php echo $filters['voucher_type'] === 'PK3' ? 'selected' : ''; ?>>เตรียมส่งผู้รับ (PK3)</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-grid">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> กรองข้อมูล</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Vouchers Table -->
            <div class="card mb-4">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>เลขที่ใบคุม</th>
                                    <th>ประเภท</th>
                                    <th>วันที่ทริป</th>
                                    <th>พนักงานคนขับรถ</th>
                                    <th class="text-center">จำนวนงาน</th>
                                    <th class="text-end">ยอดเงินรวมค่าขนส่ง</th>
                                    <th>สถานะทริป</th>
                                    <th class="text-center">ดำเนินการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($vouchers)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center p-4 text-muted">
                                            <i class="fas fa-route fa-2x mb-2 d-block"></i>
                                            ไม่พบรายการใบคุมตามเงื่อนไขที่เลือก
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($vouchers as $v): ?>
                                        <tr data-no="<?php echo htmlspecialchars($v['control_number']); ?>">
                                            <td class="fw-bold font-monospace"><?php echo htmlspecialchars($v['control_number']); ?></td>
                                            <td>
                                                <?php if (strpos($v['control_number'], 'PK1-') === 0): ?>
                                                    <span class="badge bg-pk1"><i class="fas fa-warehouse me-1"></i>ใบคุมสาขา</span>
                                                <?php else: ?>
                                                    <span class="badge bg-pk3"><i class="fas fa-truck-ramp-box me-1"></i>เตรียมส่งผู้รับ</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo date('d/m/Y', strtotime($v['job_date'])); ?></td>
                                            <td>
                                                <div class="fw-bold"><?php echo htmlspecialchars($v['driver_name']); ?></div>
                                                <?php if (!empty($v['driver_nickname'])): ?>
                                                    <small class="text-muted">(<?php echo htmlspecialchars($v['driver_nickname']); ?>)</small>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center fw-bold"><?php echo $v['total_jobs']; ?> จุด</td>
                                            <td class="text-end fw-bold text-success">฿<?php echo number_format($v['total_cost'], 2); ?></td>
                                            <td>
                                                <select class="form-select form-select-sm select-trip-status" style="width: auto;" data-no="<?php echo htmlspecialchars($v['control_number']); ?>">
                                                    <option value="Pending trip" <?php echo $v['control_sheet_status'] === 'Pending trip' ? 'selected' : ''; ?>>รอเดินทริป</option>
                                                    <option value="Start trip" <?php echo $v['control_sheet_status'] === 'Start trip' ? 'selected' : ''; ?>>เริ่มทริป</option>
                                                    <option value="End trip" <?php echo $v['control_sheet_status'] === 'End trip' ? 'selected' : ''; ?>>จบทริป</option>
                                                    <option value="Finish trip" <?php echo $v['control_sheet_status'] === 'Finish trip' ? 'selected' : ''; ?>>เสร็จสิ้นทริป</option>
                                                </select>
                                            </td>
                                            <td class="text-center">
                                                <div class="btn-group">
                                                    <button class="btn btn-sm btn-outline-info btn-view-detail" title="ดูรายละเอียด"><i class="fas fa-eye"></i></button>
                                                    <a href="vouchers.php?edit_no=<?php echo urlencode($v['control_number']); ?>" class="btn btn-sm btn-outline-warning" title="แก้ไขใบคุม"><i class="fas fa-edit"></i></a>
                                                    <a href="print_voucher.php?no=<?php echo urlencode($v['control_number']); ?>" class="btn btn-sm btn-outline-primary" target="_blank" title="พิมพ์ใบคุม"><i class="fas fa-print"></i></a>
                                                    <button class="btn btn-sm btn-outline-danger btn-dissolve" title="ยกเลิก/สลายใบคุม"><i class="fas fa-trash-alt"></i></button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Voucher Details Modal -->
    <div class="modal fade" id="detailsModal" tabindex="-1" aria-labelledby="detailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content card">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold" id="detailsModalLabel"><i class="fas fa-file-invoice text-primary me-2"></i>รายละเอียดใบคุม: <span id="modalVoucherNo" class="font-monospace text-primary"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Voucher Meta -->
                    <div class="row g-3 mb-4 p-3 bg-light rounded border">
                        <div class="col-md-4">
                            <small class="text-muted d-block">พนักงานคนขับ:</small>
                            <span class="fw-bold" id="modalDriverName">-</span>
                        </div>
                        <div class="col-md-4">
                            <small class="text-muted d-block">เบอร์โทรคนขับ / ทะเบียน:</small>
                            <span class="fw-bold" id="modalDriverInfo">-</span>
                        </div>
                        <div class="col-md-4">
                            <small class="text-muted d-block">วันที่และสถานะทริป:</small>
                            <span class="fw-bold" id="modalTripMeta">-</span>
                        </div>
                    </div>

                    <!-- Items Table -->
                    <h6 class="fw-bold mb-2"><i class="fas fa-truck-loading me-1"></i>รายการสินค้าในใบคุม</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-striped table-items align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>ลำดับ</th>
                                    <th>รหัสพัสดุ / เลขขาย</th>
                                    <th>ประเภท</th>
                                    <th>ลูกค้า / ผู้รับ</th>
                                    <th>ที่อยู่ปลายทาง</th>
                                    <th class="text-end">COD</th>
                                    <th class="text-end">ค่าขนส่ง</th>
                                    <th class="text-center">สถานะการจัดส่ง</th>
                                </tr>
                            </thead>
                            <tbody id="modalItemsBody">
                                <!-- Loaded dynamically via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิดหน้าต่าง</button>
                    <a href="" id="modalPrintBtn" class="btn btn-primary" target="_blank"><i class="fas fa-print"></i> พิมพ์ใบคุม</a>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

    <script>
        function getOrderTypeBadgeJS(orderNo) {
            if (!orderNo) return '';
            orderNo = orderNo.trim();
            if (orderNo.toUpperCase().startsWith('SO1-')) {
                return '<span class="badge" style="background-color: rgba(46, 125, 50, 0.12); color: #2e7d32; border: 1px solid rgba(46, 125, 50, 0.2); font-size: 0.72rem; font-weight: 600; padding: 3px 8px; border-radius: 4px; display: inline-inline-flex; align-items: center;"><i class="fas fa-arrow-circle-up me-1"></i>ต้นทาง</span>';
            } else if (orderNo.toUpperCase().startsWith('SO2-')) {
                return '<span class="badge" style="background-color: rgba(21, 101, 192, 0.12); color: #1565c0; border: 1px solid rgba(21, 101, 192, 0.2); font-size: 0.72rem; font-weight: 600; padding: 3px 8px; border-radius: 4px; display: inline-inline-flex; align-items: center;"><i class="fas fa-arrow-circle-down me-1"></i>ปลายทาง</span>';
            } else if (orderNo.toUpperCase().startsWith('SO3-')) {
                return '<span class="badge" style="background-color: rgba(239, 108, 0, 0.12); color: #ef6c00; border: 1px solid rgba(239, 108, 0, 0.2); font-size: 0.72rem; font-weight: 600; padding: 3px 8px; border-radius: 4px; display: inline-inline-flex; align-items: center;"><i class="fas fa-credit-card me-1"></i>เครดิต</span>';
            }
            return '';
        }

        $(document).ready(function() {
            // Toastr Setup
            toastr.options = {
                "closeButton": true,
                "progressBar": true,
                "positionClass": "toast-top-right",
                "timeOut": "3000"
            };

            // Update Trip Status Handler
            $('.select-trip-status').on('change', function() {
                var no = $(this).data('no');
                var status = $(this).val();
                
                $.ajax({
                    url: 'voucher_status.php?action=update_status',
                    method: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify({ no: no, status: status }),
                    success: function(res) {
                        if (res.success) {
                            toastr.success(res.message);
                        } else {
                            toastr.error(res.error || 'เกิดข้อผิดพลาดในการอัปเดตสถานะ');
                        }
                    },
                    error: function() {
                        toastr.error('เกิดข้อผิดพลาดในการอัปเดตสถานะ');
                    }
                });
            });

            // Dissolve Voucher (Cancel Voucher) Handler
            $('.btn-dissolve').on('click', function() {
                var row = $(this).closest('tr');
                var no = row.data('no');
                
                if (confirm('คุณแน่ใจหรือไม่ที่จะยกเลิกและสลายใควบคุมนี้? ข้อมูลงานย่อยจะถูกคืนกลับไปเป็นงานรอมอบหมาย')) {
                    $.ajax({
                        url: 'voucher_status.php?action=dissolve',
                        method: 'POST',
                        contentType: 'application/json',
                        data: JSON.stringify({ no: no }),
                        success: function(res) {
                            if (res.success) {
                                toastr.success(res.message);
                                row.fadeOut(500, function() {
                                    row.remove();
                                    if ($('tbody tr').length === 0) {
                                        location.reload();
                                    }
                                });
                            } else {
                                toastr.error(res.error || 'เกิดข้อผิดพลาดในการยกเลิกใควบคุม');
                            }
                        },
                        error: function() {
                            toastr.error('เกิดข้อผิดพลาดในการเชื่อมต่อเซิร์ฟเวอร์');
                        }
                    });
                }
            });

            // View Details Modal Handler
            $('.btn-view-detail').on('click', function() {
                var no = $(this).closest('tr').data('no');

                $.ajax({
                    url: 'voucher_status.php',
                    method: 'GET',
                    data: { action: 'get_details', no: no },
                    success: function(res) {
                        if (res.success) {
                            var h = res.data.header;
                            var items = res.data.items;

                            // Fill Header
                            $('#modalVoucherNo').text(h.control_number);
                            $('#modalDriverName').text(h.driver_name + (h.driver_nickname ? ' (' + h.driver_nickname + ')' : ''));
                            $('#modalDriverInfo').text((h.driver_phone || 'ไม่มีเบอร์โทร') + ' / ' + (h.driver_license_plate || 'ไม่ระบุทะเบียน'));
                            
                            var statusText = '';
                            if (h.control_sheet_status === 'Pending trip') statusText = '<span class="badge bg-pending">รอเดินทริป</span>';
                            else if (h.control_sheet_status === 'Start trip') statusText = '<span class="badge bg-start">เริ่มทริป</span>';
                            else if (h.control_sheet_status === 'End trip') statusText = '<span class="badge bg-end">จบทริป</span>';
                            else if (h.control_sheet_status === 'Finish trip') statusText = '<span class="badge bg-finish">เสร็จสิ้นทริป</span>';
                            
                            var formattedDate = new Date(h.job_date).toLocaleDateString('th-TH');
                            $('#modalTripMeta').html(formattedDate + ' - ' + statusText);

                            // Set Print Button link
                            $('#modalPrintBtn').attr('href', 'print_voucher.php?no=' + encodeURIComponent(h.control_number));

                            // Fill Items Table
                            var tbody = $('#modalItemsBody');
                            tbody.empty();

                            if (items.length === 0) {
                                tbody.append('<tr><td colspan="8" class="text-center py-3 text-muted">ไม่มีรายการงานจัดส่งในใควบคุมนี้</td></tr>');
                            } else {
                                $.each(items, function(idx, item) {
                                    var orderNo = item.order_tracking_no || item.branch_code || '-';
                                    var typeText = item.job_type === 'pickup' ? '<span class="badge bg-pickup">รับ</span>' : '<span class="badge bg-delivery">ส่ง</span>';
                                    var custName = item.order_receiver || item.customer_branch_name || item.contact_name || '-';
                                    var custPhone = item.order_receiver_phone || item.phone || '-';
                                    var address = item.order_receiver_address || item.loc_address || item.address || '-';
                                    var cod = item.order_cod_amount ? '฿' + parseFloat(item.order_cod_amount).toFixed(2) : '-';
                                    var cost = item.total_shipping_cost ? '฿' + parseFloat(item.total_shipping_cost).toFixed(2) : '฿0.00';

                                    // Render status badge with color styles matching the driver app
                                    var statusBadge = '';
                                    var status = item.pickup_status || 'รอเช็ครถเข้ารับ';
                                    if (status === 'รถเข้ารับแล้ว' || status === 'ส่งสำเร็จ' || status === 'มาส่งเอง') {
                                        statusBadge = '<span class="badge bg-success text-white">สำเร็จ</span>';
                                    } else if (status === 'กำลังจัดส่ง' || status === 'กำลังเดินทาง') {
                                        statusBadge = '<span class="badge bg-info text-white">กำลังจัดส่ง</span>';
                                    } else if (status === 'รอเช็ครถเข้ารับ') {
                                        statusBadge = '<span class="badge bg-warning text-dark">รอดำเนินการ</span>';
                                    } else if (status === 'ลูกค้าเลื่อนรับ') {
                                        statusBadge = '<span class="badge bg-danger text-white">เลื่อนรับ</span>';
                                    } else if (status === 'รถไม่เข้ารับ') {
                                        statusBadge = '<span class="badge bg-danger text-white">ไม่เข้ารับ</span>';
                                    } else if (status === 'ยกเลิก') {
                                        statusBadge = '<span class="badge bg-secondary text-white">ยกเลิก</span>';
                                    } else {
                                        statusBadge = '<span class="badge bg-secondary text-white">' + status + '</span>';
                                    }

                                    // Render proof of delivery attachments (photo / signature)
                                    var attachments = '';
                                    if (item.photo_path) {
                                        attachments += '<a href="../' + item.photo_path + '" target="_blank" class="ms-2 text-primary" title="ดูรูปถ่ายหลักฐาน"><i class="fas fa-camera"></i></a>';
                                    }
                                    if (item.signature_path) {
                                        attachments += '<a href="../' + item.signature_path + '" target="_blank" class="ms-2 text-success" title="ดูลายเซ็นต์ผู้รับ"><i class="fas fa-signature"></i></a>';
                                    }
                                    if (attachments) {
                                        statusBadge += '<div class="mt-1 d-block">' + attachments + '</div>';
                                    }

                                    var orderNoHtml = '<td class="font-monospace">' +
                                        '<div class="fw-bold">' + orderNo + '</div>';
                                    if (item.order_no) {
                                        orderNoHtml += '<small class="text-muted d-block mt-1">ออเดอร์: ' + item.order_no + ' ' + getOrderTypeBadgeJS(item.order_no) + '</small>';
                                    }
                                    orderNoHtml += '</td>';

                                    var rowHtml = '<tr>' +
                                        '<td>' + (idx + 1) + '</td>' +
                                        orderNoHtml +
                                        '<td>' + typeText + '</td>' +
                                        '<td>' + custName + '<br><small class="text-muted">' + custPhone + '</small></td>' +
                                        '<td><div class="text-truncate" style="max-width:250px;" title="' + address + '">' + address + '</div></td>' +
                                        '<td class="text-end fw-bold text-danger">' + cod + '</td>' +
                                        '<td class="text-end fw-bold">' + cost + '</td>' +
                                        '<td class="text-center">' + statusBadge + '</td>' +
                                        '</tr>';
                                    tbody.append(rowHtml);
                                });
                            }

                            // Show Modal
                            $('#detailsModal').modal('show');
                        } else {
                            toastr.error(res.error || 'ไม่สามารถโหลดข้อมูลรายละเอียดได้');
                        }
                    },
                    error: function() {
                        toastr.error('เกิดข้อผิดพลาดในการดึงข้อมูลจากเซิร์ฟเวอร์');
                    }
                });
            });
        });
    </script>
</body>
</html>
