<?php
date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$currentUser = getCurrentUser();
$voucherManager = $currentUser['managers']['voucher'] ?? new VoucherManager();

// --- AJAX Endpoints ---
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    if ($_GET['action'] === 'get_preview_no') {
        $type = sanitize($_GET['type'] ?? 'PK1');
        $date = sanitize($_GET['date'] ?? date('Y-m-d'));
        $previewNo = $voucherManager->generateVoucherNumber($type, $date);
        echo json_encode(['success' => true, 'voucher_no' => $previewNo]);
        exit;
    }

    if ($_GET['action'] === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        // CSRF Verification
        requireCsrf();

        $input = json_decode(file_get_contents('php://input'), true);
        $jobIds = $input['job_ids'] ?? [];
        $driverId = (int)($input['driver_id'] ?? 0);
        $type = sanitize($input['voucher_type'] ?? 'PK1');
        $tripDate = sanitize($input['trip_date'] ?? date('Y-m-d'));

        if (empty($jobIds)) {
            echo json_encode(['success' => false, 'error' => 'กรุณาเลือกรายการงานอย่างน้อย 1 รายการ']);
            exit;
        }
        if ($driverId <= 0) {
            echo json_encode(['success' => false, 'error' => 'กรุณาระบุพนักงานขับรถ']);
            exit;
        }

        // เช็คว่างานที่เลือกบางงานมีเลขใบคุมดั้งเดิมหรือไม่
        $voucherNo = '';
        $db = getPDO();
        $placeholders = implode(',', array_fill(0, count($jobIds), '?'));
        $stmt = $db->prepare("SELECT DISTINCT control_number FROM pickup_jobs WHERE id IN ($placeholders) AND control_number IS NOT NULL AND control_number != ''");
        $stmt->execute($jobIds);
        $existingNumbers = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($existingNumbers)) {
            // ใช้เลขใบคุมที่มีอยู่แล้วตัวแรก
            $voucherNo = $existingNumbers[0];
        } else {
            // ถ้าไม่มี ให้ระบบสุ่มรันเลขใหม่
            $voucherNo = $voucherManager->generateVoucherNumber($type, $tripDate);
        }

        $result = $voucherManager->createVoucher($voucherNo, $jobIds, $driverId, $tripDate);

        if ($result) {
            echo json_encode(['success' => true, 'message' => "สร้างใบคุมเลขที่ {$voucherNo} สำเร็จ", 'voucher_no' => $voucherNo]);
        } else {
            echo json_encode(['success' => false, 'error' => $voucherManager->getLastError() ?: 'เกิดข้อผิดพลาดในการบันทึกข้อมูล']);
        }
        exit;
    }

    if ($_GET['action'] === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        // CSRF Verification
        requireCsrf();

        $input = json_decode(file_get_contents('php://input'), true);
        $voucherNo = sanitize($input['voucher_no'] ?? '');
        $jobIds = $input['job_ids'] ?? [];
        $driverId = (int)($input['driver_id'] ?? 0);
        $tripDate = sanitize($input['trip_date'] ?? date('Y-m-d'));

        if (empty($voucherNo)) {
            echo json_encode(['success' => false, 'error' => 'ไม่ระบุเลขที่ใบคุม']);
            exit;
        }
        if (empty($jobIds)) {
            echo json_encode(['success' => false, 'error' => 'กรุณาเลือกรายการงานอย่างน้อย 1 รายการ']);
            exit;
        }
        if ($driverId <= 0) {
            echo json_encode(['success' => false, 'error' => 'กรุณาระบุพนักงานขับรถ']);
            exit;
        }

        $result = $voucherManager->updateVoucher($voucherNo, $jobIds, $driverId, $tripDate);

        if ($result) {
            echo json_encode(['success' => true, 'message' => "แก้ไขใบคุมเลขที่ {$voucherNo} สำเร็จ", 'voucher_no' => $voucherNo]);
        } else {
            echo json_encode(['success' => false, 'error' => $voucherManager->getLastError() ?: 'เกิดข้อผิดพลาดในการแก้ไขข้อมูล']);
        }
        exit;
    }
}

// --- Filters Handling ---
$filters = [
    'start_date' => sanitize($_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'))),
    'end_date' => sanitize($_GET['end_date'] ?? date('Y-m-d')),
    'job_type' => sanitize($_GET['job_type'] ?? 'all'),
    'customer_group' => sanitize($_GET['customer_group'] ?? 'all'),
    'search' => sanitize($_GET['search'] ?? '')
];

// --- Edit Mode Handling ---
$editNo = sanitize($_GET['edit_no'] ?? '');
$editVoucher = null;
$editVoucherJobIds = [];

if (!empty($editNo)) {
    $editVoucher = $voucherManager->getVoucherDetails($editNo);
    if ($editVoucher) {
        $editVoucherJobIds = array_map(function($item) {
            return (int)$item['id'];
        }, $editVoucher['items']);
    } else {
        $editNo = '';
    }
}

$filters['edit_no'] = $editNo;
$unassignedJobs = $voucherManager->getUnassignedJobs($filters);
$drivers = $voucherManager->getDrivers();

// ดึงกลุ่มลูกค้าที่มีสำหรับตัวกรอง
$customer_group_options = ['CALLIN', 'Drop Point', 'GOSHIP', 'ONLINE', 'RC งานเข้ารับ', 'Sale Driver', 'TELESALE', 'WAREHOUSE (WH)', 'สาขาใต้ทางด่วน'];
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>จัดการและสร้างใบคุม - ระบบจัดการ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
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
        .table tbody tr {
            transition: all 0.2s ease;
        }
        .table tbody tr:hover {
            background-color: var(--hover-bg) !important;
        }

        /* Glassmorphism sidebar panel */
        .sidebar-sticky-panel {
            position: sticky;
            top: 24px;
            z-index: 100;
        }

        .badge.bg-pickup {
            background-color: rgba(25, 135, 84, 0.12);
            color: #198754 !important;
            border: 1px solid rgba(25, 135, 84, 0.18);
        }

        .badge.bg-delivery {
            background-color: rgba(13, 110, 253, 0.12);
            color: #0d6efd !important;
            border: 1px solid rgba(13, 110, 253, 0.18);
        }

        .badge.bg-coordinate-ok {
            background-color: rgba(46, 125, 50, 0.12);
            color: #2e7d32 !important;
            border: 1px solid rgba(46, 125, 50, 0.18);
        }

        .badge.bg-coordinate-none {
            background-color: rgba(198, 40, 40, 0.12);
            color: #c62828 !important;
            border: 1px solid rgba(198, 40, 40, 0.18);
        }

        /* Selected row style */
        .row-selected {
            background-color: rgba(13, 110, 253, 0.05) !important;
        }

        .preview-voucher-no {
            font-family: 'Outfit', monospace;
            font-size: 1.25rem;
            font-weight: 700;
            color: #0d6efd;
            background-color: var(--hover-bg);
            padding: 8px 12px;
            border-radius: 8px;
            border: 1px dashed #0d6efd;
            text-align: center;
        }
        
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
        .badge.bg-secondary-light { background-color: rgba(100, 116, 139, 0.1); color: #475569 !important; border: 1px solid rgba(100, 116, 139, 0.15); }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-file-invoice-dollar text-primary"></i> จัดการและสร้างใบคุม</h1>
            </div>

            <!-- *** START: Feature Recommendation Panel *** -->
            <div class="card border-0 mb-4 overflow-hidden shadow-lg" style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); border-radius: 16px;">
                <div class="card-body p-4 text-white">
                    <div class="row align-items-center">
                        <div class="col-lg-8">
                            <div class="d-flex align-items-center mb-3">
                                <span class="badge bg-warning text-dark me-2 fw-bold" style="font-size: 0.72rem; padding: 4px 8px;">FUTURE ROADMAP</span>
                                <h4 class="mb-0 fw-bold"><i class="fas fa-route text-warning me-2"></i> โรดแมปและข้อเสนอแนะในการพัฒนาระบบจัดสายส่ง (Route Planning)</h4>
                            </div>
                            <p class="small mb-4" style="color: #cbd5e1; line-height: 1.6;">ระบบฐานข้อมูลและหลังบ้านได้รับการอัปเดตเพื่อรองรับข้อมูลพัสดุโครงสร้างละเอียด 50 คอลัมน์และการซิงค์งานจัดส่ง (Delivery Jobs) เรียบร้อยแล้ว ขอแนะนำฟังก์ชันอัจฉริยะสำหรับก้าวต่อไปเพื่ออำนวยความสะดวกในการจัดเตรียมคิวเดินรถและงานคนขับดังนี้:</p>
                            
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="d-flex align-items-start gap-2 bg-white bg-opacity-5 p-3 rounded" style="backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.08);">
                                        <div class="bg-success bg-opacity-10 p-2 rounded text-success"><i class="fas fa-map-location-dot"></i></div>
                                        <div>
                                            <h6 class="fw-bold mb-1 text-white" style="font-size: 0.85rem;">1. ตรวจสอบพิกัดอัตโนมัติ (Geocoding Status)</h6>
                                            <p class="mb-0 text-muted small" style="color: #94a3b8 !important; font-size: 0.76rem;">ระบบตรวจสอบที่อยู่และแปลงเป็นพิกัดละติจูด/ลองจิจูด เพื่อพล็อตแผนที่ สำหรับสาขาที่ไม่มีพิกัดจะแจ้งเตือนสีแดง เพื่อความแม่นยำสูง</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="d-flex align-items-start gap-2 bg-white bg-opacity-5 p-3 rounded" style="backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.08);">
                                        <div class="bg-primary bg-opacity-10 p-2 rounded text-primary"><i class="fas fa-wand-magic-sparkles"></i></div>
                                        <div>
                                            <h6 class="fw-bold mb-1 text-white" style="font-size: 0.85rem;">2. จัดลำดับจัดส่งอัตโนมัติ (TSP Optimization)</h6>
                                            <p class="mb-0 text-muted small" style="color: #94a3b8 !important; font-size: 0.76rem;">ใช้อัลกอริทึมจัดลำดับการวิ่งส่งพัสดุในสายตามลำดับระยะทางที่สั้นที่สุด ลดค่าน้ำมันและลดระยะเวลารวมในการกระจายสินค้า</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="d-flex align-items-start gap-2 bg-white bg-opacity-5 p-3 rounded" style="backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.08);">
                                        <div class="bg-warning bg-opacity-10 p-2 rounded text-warning"><i class="fas fa-hand-pointer"></i></div>
                                        <div>
                                            <h6 class="fw-bold mb-1 text-white" style="font-size: 0.85rem;">3. คอนโทรลบอร์ดแบบลากวาง (Drag & Drop Dispatch)</h6>
                                            <p class="mb-0 text-muted small" style="color: #94a3b8 !important; font-size: 0.76rem;">จัดงานออเดอร์จัดส่งให้คนขับแต่ละคนโดยใช้แผงควบคุมกลาง ลากกล่องงานไปใส่คนขับ และวางแผนหมุดแผนที่ในที่เดียว</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="d-flex align-items-start gap-2 bg-white bg-opacity-5 p-3 rounded" style="backdrop-filter: blur(10px); border: 1px solid rgba(255,255,255,0.08);">
                                        <div class="bg-info bg-opacity-10 p-2 rounded text-info"><i class="fas fa-mobile-screen-button"></i></div>
                                        <div>
                                            <h6 class="fw-bold mb-1 text-white" style="font-size: 0.85rem;">4. อัปเดตผ่าน Driver App (Real-Time Tracking)</h6>
                                            <p class="mb-0 text-muted small" style="color: #94a3b8 !important; font-size: 0.76rem;">คนขับรถรับคิว อัปโหลดรูปภาพใบเซ็นยืนยันพัสดุ ถ่ายรูป และแชร์ GPS กลับเข้ามาให้เจ้าหน้าที่หลังบ้านมองเห็นพิกัดล่าสุด</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="col-lg-4 mt-4 mt-lg-0 text-center">
                            <div class="p-3 mx-auto rounded border border-warning border-opacity-20 bg-warning bg-opacity-5" style="max-width: 320px; backdrop-filter: blur(5px);">
                                <div class="mb-2"><i class="fas fa-map-location-dot text-warning" style="font-size: 3rem;"></i></div>
                                <h5 class="fw-bold text-white mb-2">สัมผัสฟังก์ชันจัดคิวเดินรถ</h5>
                                <p class="small mb-3" style="color: #cbd5e1; font-size: 0.8rem;">เราจัดเตรียมระบบจำลองแผนที่จัดส่งพัสดุและจัดลำดับคิววิ่งแบบอัตโนมัติจากข้อมูลพัสดุที่ปรากฏอยู่ในตารางขณะนี้</p>
                                <button type="button" class="btn btn-warning w-100 fw-bold py-2 shadow-sm text-dark" id="btn-open-simulation">
                                    <i class="fas fa-route me-1"></i> จำลองระบบจัดคิวส่ง (Simulate)
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <!-- *** END: Feature Recommendation Panel *** -->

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
                            <label for="job_type" class="form-label small fw-bold">ประเภทงาน</label>
                            <select name="job_type" id="job_type" class="form-select form-select-sm">
                                <option value="all" <?php echo $filters['job_type'] === 'all' ? 'selected' : ''; ?>>ทั้งหมด</option>
                                <option value="pickup" <?php echo $filters['job_type'] === 'pickup' ? 'selected' : ''; ?>>รับพัสดุ (Pickup)</option>
                                <option value="delivery" <?php echo $filters['job_type'] === 'delivery' ? 'selected' : ''; ?>>ส่งพัสดุ (Delivery)</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="customer_group" class="form-label small fw-bold">กลุ่มลูกค้า</label>
                            <select name="customer_group" id="customer_group" class="form-select form-select-sm">
                                <option value="all">ทั้งหมด</option>
                                <?php foreach ($customer_group_options as $grp): ?>
                                    <option value="<?php echo htmlspecialchars($grp); ?>" <?php echo $filters['customer_group'] === $grp ? 'selected' : ''; ?>><?php echo htmlspecialchars($grp); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="search" class="form-label small fw-bold">ค้นหาคำสำคัญ</label>
                            <input type="search" name="search" id="search" class="form-control form-control-sm" placeholder="สาขา, ผู้ติดต่อ, เบอร์โทร..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                        </div>
                        <div class="col-md-1 d-grid">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> กรอง</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Content Area -->
            <div class="row g-4">
                <!-- Left: Unassigned Jobs Table -->
                <div class="col-lg-8">
                    <div class="card mb-4">
                        <div class="card-header bg-transparent border-0 pt-3 pb-0 d-flex justify-content-between align-items-center">
                            <h5 class="card-title fw-bold mb-0"><i class="fas fa-list-check me-2"></i>รายการงานที่รอจัดสายส่ง (<?php echo count($unassignedJobs); ?> รายการ)</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle" id="jobsTable">
                                    <thead>
                                        <tr>
                                            <th style="width: 40px;"><input type="checkbox" class="form-check-input" id="checkAll"></th>
                                            <th>วันที่</th>
                                            <th>ประเภท</th>
                                            <th>สาขา/ปลายทาง</th>
                                            <th>ผู้รับ / ที่อยู่</th>
                                            <th class="text-end">ค่าขนส่ง</th>
                                            <th>พิกัด</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($unassignedJobs)): ?>
                                            <tr>
                                                <td colspan="7" class="text-center p-4 text-muted">
                                                    <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                                    ไม่มีงานที่ยังไม่ได้จัดลงใบคุมในช่วงเวลานี้
                                                </td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($unassignedJobs as $job): ?>
                                                <?php 
                                                $isJobSelected = in_array((int)$job['id'], $editVoucherJobIds);
                                                ?>
                                                 <tr data-id="<?php echo $job['id']; ?>" 
                                                     data-control-number="<?php echo htmlspecialchars($job['control_number'] ?? ''); ?>" 
                                                     data-coordinates="<?php echo htmlspecialchars($job['coordinates'] ?? ''); ?>"
                                                     data-branch-name="<?php echo htmlspecialchars($job['customer_branch_name'] ?: $job['branch_name'] ?: ''); ?>"
                                                     data-contact-name="<?php echo htmlspecialchars($job['contact_name'] ?? ''); ?>"
                                                     data-job-type="<?php echo htmlspecialchars($job['job_type'] ?? ''); ?>"
                                                     data-shipping-cost="<?php echo (float)($job['total_shipping_cost'] ?? 0); ?>"
                                                     class="<?php echo $isJobSelected ? 'row-selected' : ''; ?>">
                                                    <td>
                                                        <input type="checkbox" class="form-check-input job-select" value="<?php echo $job['id']; ?>" <?php echo $isJobSelected ? 'checked' : ''; ?>>
                                                    </td>
                                                    <td><?php echo date('d/m/Y', strtotime($job['job_date'])); ?></td>
                                                    <td>
                                                        <?php if ($job['job_type'] === 'pickup'): ?>
                                                            <span class="badge bg-pickup"><i class="fas fa-arrow-down-left me-1"></i>รับสินค้า</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-delivery"><i class="fas fa-arrow-up-right me-1"></i>ส่งสินค้า</span>
                                                        <?php endif; ?>
                                                        <?php if (!empty($job['control_number'])): ?>
                                                            <div class="mt-1"><span class="badge bg-light text-dark border font-monospace" style="font-size: 0.7rem;" title="เลขใบคุมนำเข้า"><i class="fas fa-file-invoice me-1"></i><?php echo htmlspecialchars($job['control_number']); ?></span></div>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <div class="fw-bold"><?php echo htmlspecialchars($job['branch_code'] ?: '-'); ?></div>
                                                        <small class="text-muted"><?php echo htmlspecialchars($job['customer_branch_name'] ?: $job['branch_name']); ?></small>
                                                    </td>
                                                    <td>
                                                        <div><?php echo htmlspecialchars($job['contact_name'] ?: '-'); ?> <small class="text-muted">(<?php echo htmlspecialchars($job['phone'] ?: '-'); ?>)</small></div>
                                                        <div class="text-truncate small text-muted" style="max-width: 200px;" title="<?php echo htmlspecialchars($job['address'] ?? ''); ?>">
                                                            <?php echo htmlspecialchars($job['address'] ?? ''); ?>
                                                        </div>
                                                    </td>
                                                    <td class="text-end fw-bold">฿<?php echo number_format($job['total_shipping_cost'] ?? 0.0, 2); ?></td>
                                                    <td>
                                                        <?php if (!empty($job['coordinates'])): ?>
                                                            <span class="badge bg-coordinate-ok" title="<?php echo htmlspecialchars($job['coordinates']); ?>"><i class="fas fa-map-marker-alt"></i> มีพิกัด</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-coordinate-none"><i class="fas fa-map-marker-alt"></i> ไม่มี</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Create Voucher Panel -->
                <div class="col-lg-4">
                    <div class="sidebar-sticky-panel">
                        <div class="card">
                            <div class="card-body">
                                <h5 class="card-title fw-bold mb-4">
                                    <?php echo !empty($editNo) ? '<i class="fas fa-edit text-warning me-2"></i>แก้ไขข้อมูลใบคุม' : '<i class="fas fa-folder-plus text-primary me-2"></i>สร้างใบคุมใหม่'; ?>
                                </h5>
                                
                                <div class="mb-4">
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="text-muted">จำนวนงานที่เลือก:</span>
                                        <span class="fw-bold" id="selectedCount">0 รายการ</span>
                                    </div>
                                    <div class="d-flex justify-content-between">
                                        <span class="text-muted">รวมค่าขนส่ง:</span>
                                        <span class="fw-bold text-success" id="selectedTotalCost">฿0.00</span>
                                    </div>
                                </div>

                                <form id="createVoucherForm">
                                    <div class="mb-3">
                                        <label for="trip_date" class="form-label small fw-bold">วันที่วิ่งงาน (Trip Date)</label>
                                        <input type="date" name="trip_date" id="trip_date" class="form-control" value="<?php echo !empty($editNo) ? htmlspecialchars($editVoucher['header']['job_date']) : date('Y-m-d'); ?>" required>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-bold d-block">ประเภทใบคุม</label>
                                        <div class="btn-group w-100" role="group">
                                            <?php
                                            $isPK1 = empty($editNo) || strpos($editNo, 'PK1-') === 0;
                                            $isPK3 = !empty($editNo) && strpos($editNo, 'PK3-') === 0;
                                            ?>
                                            <input type="radio" class="btn-check" name="voucher_type" id="type_pk1" value="PK1" <?php echo $isPK1 ? 'checked' : ''; ?> <?php echo !empty($editNo) ? 'disabled' : ''; ?>>
                                            <label class="btn btn-outline-primary" for="type_pk1">ใบคุมสาขา (PK1)</label>

                                            <input type="radio" class="btn-check" name="voucher_type" id="type_pk3" value="PK3" <?php echo $isPK3 ? 'checked' : ''; ?> <?php echo !empty($editNo) ? 'disabled' : ''; ?>>
                                            <label class="btn btn-outline-primary" for="type_pk3">เตรียมส่งผู้รับ (PK3)</label>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">พนักงานขับรถ / ทะเบียน</label>
                                        <select name="driver_id" id="driver_id" class="form-select" required>
                                            <option value="">-- เลือกคนขับรถ --</option>
                                            <?php foreach ($drivers as $driver): ?>
                                                <?php
                                                $selected = (!empty($editVoucher) && $driver['id'] == $editVoucher['header']['delivery_staff_id']) ? 'selected' : '';
                                                ?>
                                                <option value="<?php echo $driver['id']; ?>" <?php echo $selected; ?>>
                                                    <?php echo htmlspecialchars($driver['full_name']); ?> 
                                                    <?php echo !empty($driver['nickname']) ? '(' . htmlspecialchars($driver['nickname']) . ')' : ''; ?>
                                                    <?php echo !empty($driver['license_plate']) ? ' - ' . htmlspecialchars($driver['license_plate']) : ''; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="mb-4">
                                        <label class="form-label small fw-bold text-muted"><?php echo !empty($editNo) ? 'เลขที่ใบคุมที่จะแก้ไข:' : 'ตัวอย่างเลขที่ใบคุมที่จะได้:'; ?></label>
                                        <div class="preview-voucher-no" id="previewVoucherNo"><?php echo !empty($editNo) ? htmlspecialchars($editNo) : '-'; ?></div>
                                    </div>

                                    <button type="button" class="btn <?php echo !empty($editNo) ? 'btn-warning text-dark' : 'btn-primary'; ?> w-100 py-2 fw-bold" id="btnSubmitCreate">
                                        <?php echo !empty($editNo) ? '<i class="fas fa-save me-1"></i> ยืนยันแก้ไขใบคุม' : '<i class="fas fa-check-circle me-1"></i> ยืนยันสร้างใบคุม'; ?>
                                    </button>

                                    <?php if (!empty($editNo)): ?>
                                        <a href="vouchers.php" class="btn btn-outline-danger w-100 mt-2 py-2 fw-bold">
                                            <i class="fas fa-times me-1"></i> ยกเลิกการแก้ไข
                                        </a>
                                    <?php endif; ?>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <!-- Map Simulation Modal -->
    <div class="modal fade" id="mapSimulationModal" tabindex="-1" aria-labelledby="mapSimulationModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold" id="mapSimulationModalLabel">
                        <i class="fas fa-route me-2 text-warning"></i>
                        จำลองระบบจัดสายส่งคิวเดินรถอัจฉริยะ (Route Planning Sequence Simulation)
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0">
                    <div class="row g-0">
                        <div class="col-lg-8 border-end position-relative">
                            <div id="simulation-map" style="height: 500px; z-index: 1;"></div>
                        </div>
                        <div class="col-lg-4 d-flex flex-column" style="max-height: 500px; overflow-y: auto;">
                            <div class="p-3 bg-light border-bottom">
                                <h6 class="fw-bold mb-1 text-dark"><i class="fas fa-list-ol text-primary me-1"></i> ลำดับคิวส่งของ (TSP Route Sequence)</h6>
                                <p class="text-muted small mb-0">แสดงการจัดคิวรอบเดินรถที่คำนวณประหยัดระยะทางที่สุด</p>
                            </div>
                            <div class="p-3 flex-grow-1">
                                <div class="mb-3 d-flex gap-2 justify-content-between align-items-center">
                                    <span class="small text-muted"><i class="fas fa-truck-loading me-1"></i> พนักงาน: <strong>สมชาย ดีใจ (คันเบอร์ 4)</strong></span>
                                    <button class="btn btn-sm btn-outline-primary py-1 px-2" style="font-size: 0.78rem;" id="btn-re-optimize">
                                        <i class="fas fa-magic me-1"></i>จัดคิวอัจฉริยะ
                                    </button>
                                </div>
                                <div class="timeline-wrapper pt-2" id="sim-route-timeline">
                                    <!-- Dynamic timeline -->
                                </div>
                            </div>
                            <div class="p-3 bg-light border-top mt-auto small">
                                <div class="d-flex justify-content-between mb-1">
                                    <span>ระยะทางวิ่งรถทั้งหมด:</span>
                                    <span class="fw-bold" id="sim-total-dist">0.0 กม.</span>
                                </div>
                                <div class="d-flex justify-content-between text-muted">
                                    <span>เวลาประเมินจัดส่ง:</span>
                                    <span class="fw-bold" id="sim-total-time">0 นาที</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    <script>
        $(document).ready(function() {
            // Toastr Settings
            toastr.options = {
                "closeButton": true,
                "progressBar": true,
                "positionClass": "toast-top-right",
                "timeOut": "3000"
            };

            // Check All checkbox
            $('#checkAll').on('change', function() {
                $('.job-select').prop('checked', this.checked).trigger('change');
            });

            // Job checkboxes change handler
            $('.job-select').on('change', function() {
                var row = $(this).closest('tr');
                if (this.checked) {
                    row.addClass('row-selected');
                } else {
                    row.removeClass('row-selected');
                }
                updateSelectedSummary();
            });

            var editNo = '<?php echo htmlspecialchars($editNo); ?>';

            // Calculate selected jobs summary
            function updateSelectedSummary() {
                var count = 0;
                var totalCost = 0.0;
                var existingVoucherNo = '';
                
                $('.job-select:checked').each(function() {
                    count++;
                    var row = $(this).closest('tr');
                    var costText = row.find('td:nth-child(6)').text();
                    var cleanCost = parseFloat(costText.replace(/[^\d\.]/g, '')) || 0.0;
                    totalCost += cleanCost;

                    var ctrlNo = row.data('control-number');
                    if (ctrlNo && !existingVoucherNo) {
                        existingVoucherNo = ctrlNo;
                    }
                });

                $('#selectedCount').text(count + ' รายการ');
                $('#selectedTotalCost').text('฿' + totalCost.toLocaleString('th-TH', {minimumFractionDigits: 2, maximumFractionDigits: 2}));

                if (editNo) {
                    $('#previewVoucherNo').text(editNo).css('border-color', '#ffc107').css('color', '#ffc107');
                    $('input[name="voucher_type"]').prop('disabled', true);
                } else if (existingVoucherNo) {
                    $('#previewVoucherNo').text(existingVoucherNo).css('border-color', '#198754').css('color', '#198754');
                    $('input[name="voucher_type"]').prop('disabled', true);
                } else {
                    $('#previewVoucherNo').css('border-color', '#0d6efd').css('color', '#0d6efd');
                    $('input[name="voucher_type"]').prop('disabled', false);
                    updateVoucherNoPreview();
                }
            }

            // Update Voucher Number Preview
            function updateVoucherNoPreview() {
                if (editNo) return;
                var type = $('input[name="voucher_type"]:checked').val();
                var date = $('#trip_date').val();

                if (!date) return;

                $.ajax({
                    url: 'vouchers.php',
                    method: 'GET',
                    data: {
                        action: 'get_preview_no',
                        type: type,
                        date: date
                    },
                    success: function(res) {
                        if (res.success) {
                            $('#previewVoucherNo').text(res.voucher_no);
                        }
                    }
                });
            }

            // Trigger preview on inputs change
            $('input[name="voucher_type"], #trip_date').on('change', updateVoucherNoPreview);
            updateVoucherNoPreview(); // Initial call
            updateSelectedSummary();  // Calculate sum of pre-checked items

            // Create/Edit Voucher Submission
            $('#btnSubmitCreate').on('click', function() {
                var selectedIds = [];
                $('.job-select:checked').each(function() {
                    selectedIds.push(parseInt($(this).val()));
                });

                if (selectedIds.length === 0) {
                    toastr.error('กรุณาเลือกรายการงานอย่างน้อย 1 รายการ');
                    return;
                }

                var driverId = $('#driver_id').val();
                if (!driverId) {
                    toastr.error('กรุณาระบุพนักงานขับรถ');
                    return;
                }

                var tripDate = $('#trip_date').val();

                var btn = $(this);
                if (editNo) {
                    var postData = {
                        voucher_no: editNo,
                        job_ids: selectedIds,
                        driver_id: parseInt(driverId),
                        trip_date: tripDate
                    };

                    btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> กำลังแก้ไข...');

                    $.ajax({
                        url: 'vouchers.php?action=update',
                        method: 'POST',
                        contentType: 'application/json',
                        data: JSON.stringify(postData),
                        success: function(res) {
                            if (res.success) {
                                toastr.success(res.message);
                                setTimeout(function() {
                                    window.location.href = 'voucher_status.php';
                                }, 1500);
                            } else {
                                toastr.error(res.error || 'เกิดข้อผิดพลาดในการบันทึกข้อมูล');
                                btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> ยืนยันแก้ไขใบคุม');
                            }
                        },
                        error: function(xhr) {
                            var errMsg = 'เกิดข้อผิดพลาดในการเชื่อมต่อเซิร์ฟเวอร์';
                            if (xhr.responseJSON && xhr.responseJSON.error) {
                                errMsg = xhr.responseJSON.error;
                            }
                            toastr.error(errMsg);
                            btn.prop('disabled', false).html('<i class="fas fa-save me-1"></i> ยืนยันแก้ไขใบคุม');
                        }
                    });
                } else {
                    var voucherType = $('input[name="voucher_type"]:checked').val();
                    var postData = {
                        job_ids: selectedIds,
                        driver_id: parseInt(driverId),
                        voucher_type: voucherType,
                        trip_date: tripDate
                    };

                    btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> กำลังสร้าง...');

                    $.ajax({
                        url: 'vouchers.php?action=create',
                        method: 'POST',
                        contentType: 'application/json',
                        data: JSON.stringify(postData),
                        success: function(res) {
                            if (res.success) {
                                toastr.success(res.message);
                                setTimeout(function() {
                                    window.location.href = 'voucher_status.php';
                                }, 1500);
                            } else {
                                toastr.error(res.error || 'เกิดข้อผิดพลาดในการบันทึกข้อมูล');
                                btn.prop('disabled', false).html('<i class="fas fa-check-circle me-1"></i> ยืนยันสร้างใบคุม');
                            }
                        },
                        error: function(xhr) {
                            var errMsg = 'เกิดข้อผิดพลาดในการเชื่อมต่อเซิร์ฟเวอร์';
                            if (xhr.responseJSON && xhr.responseJSON.error) {
                                errMsg = xhr.responseJSON.error;
                            }
                            toastr.error(errMsg);
                            btn.prop('disabled', false).html('<i class="fas fa-check-circle me-1"></i> ยืนยันสร้างใบคุม');
                        }
                    });
                }
            });

            // ==========================================
            // Interactive Route Planning Simulation JS
            // ==========================================
            let simMap = null;
            let simMarkers = [];
            let simPolyline = null;
            let originalRouteData = [];
            let optimizedRouteData = [];
            let isOptimized = false;

            const mockCoordinates = [
                {lat: 13.8824, lng: 100.5694, name: 'Central DC (คลังสินค้าหลัก)'},
                {lat: 13.7845, lng: 100.5458, name: 'DP0624 สาขาจตุจักร'},
                {lat: 13.7382, lng: 100.5312, name: 'DP0981 สาขาปทุมวัน'},
                {lat: 13.7242, lng: 100.4930, name: 'DP0341 สาขาธนบุรี'},
                {lat: 13.7022, lng: 100.5422, name: 'DP0452 สาขาสาทร'},
                {lat: 13.7650, lng: 100.6015, name: 'DP0112 สาขาบางกะปิ'},
                {lat: 13.8123, lng: 100.5612, name: 'DP0883 สาขาลาดพร้าว'},
                {lat: 13.7462, lng: 100.4890, name: 'DP0224 สาขาบางกอกน้อย'},
                {lat: 13.8055, lng: 100.6212, name: 'DP0712 สาขาบึงกุ่ม'},
                {lat: 13.6890, lng: 100.6120, name: 'DP0551 สาขาบางนา'}
            ];

            function initMap() {
                if (simMap !== null) {
                    simMap.remove();
                    simMap = null;
                }
                
                simMap = L.map('simulation-map').setView([13.7563, 100.5018], 10);
                
                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    attribution: '© OpenStreetMap contributors'
                }).addTo(simMap);
                
                simMarkers = [];
                simPolyline = null;
            }

            function calculateDistance(p1, p2) {
                const dx = p1.lat - p2.lat;
                const dy = p1.lng - p2.lng;
                return Math.sqrt(dx*dx + dy*dy) * 111.32; // Approx distance in km
            }

            function solveTSP(points) {
                if (points.length <= 1) return points;
                
                const start = points[0];
                const unvisited = [...points.slice(1)];
                const route = [start];
                
                let current = start;
                while (unvisited.length > 0) {
                    let nearestIdx = 0;
                    let minDist = calculateDistance(current, unvisited[0]);
                    
                    for (let i = 1; i < unvisited.length; i++) {
                        const dist = calculateDistance(current, unvisited[i]);
                        if (dist < minDist) {
                            minDist = dist;
                            nearestIdx = i;
                        }
                    }
                    
                    current = unvisited[nearestIdx];
                    route.push(current);
                    unvisited.splice(nearestIdx, 1);
                }
                
                route.push(start); // Return to Central DC
                return route;
            }

            function getTotalDistance(route) {
                let total = 0;
                for (let i = 0; i < route.length - 1; i++) {
                    total += calculateDistance(route[i], route[i+1]);
                }
                return total;
            }

            function loadSimulationData() {
                originalRouteData = [];
                
                // Start point is Central DC (Warehouse)
                originalRouteData.push({
                    lat: 13.8824,
                    lng: 100.5694,
                    title: 'คลังสินค้าหลัก (Central DC)',
                    type: 'warehouse',
                    tracking: 'START/END',
                    receiver: 'ศูนย์กระจายสินค้า BS',
                    total: 0
                });

                // Find rows to simulate: checked job-select checkboxes, or all data rows if none checked
                let selectedRows = $('#jobsTable tbody tr').filter(function() {
                    return $(this).find('.job-select').prop('checked');
                });

                if (selectedRows.length === 0) {
                    // Fallback to all data rows (exclude empty message row)
                    selectedRows = $('#jobsTable tbody tr[data-id]');
                }

                if (selectedRows.length > 0) {
                    selectedRows.each(function(idx) {
                        const row = $(this);
                        const coordinates = row.attr('data-coordinates') || '';
                        const branchName = row.attr('data-branch-name') || 'สาขาทั่วไป';
                        const contactName = row.attr('data-contact-name') || 'ไม่ระบุผู้รับ';
                        const jobType = row.attr('data-job-type') || 'delivery';
                        const cost = parseFloat(row.attr('data-shipping-cost')) || 0;
                        const tracking = row.attr('data-control-number') || 'N/A';
                        
                        let lat = null;
                        let lng = null;
                        
                        if (coordinates) {
                            const parts = coordinates.split(',');
                            if (parts.length === 2) {
                                lat = parseFloat(parts[0]);
                                lng = parseFloat(parts[1]);
                            }
                        }
                        
                        if (isNaN(lat) || isNaN(lng) || lat === null || lng === null) {
                            const mockIndex = (idx % (mockCoordinates.length - 1)) + 1;
                            lat = mockCoordinates[mockIndex].lat;
                            lng = mockCoordinates[mockIndex].lng;
                        }
                        
                        originalRouteData.push({
                            lat: lat,
                            lng: lng,
                            title: branchName,
                            type: jobType,
                            tracking: tracking,
                            receiver: contactName,
                            total: cost
                        });
                    });
                } else {
                    // Mock points if table is empty
                    for (let i = 1; i <= 6; i++) {
                        originalRouteData.push({
                            lat: mockCoordinates[i].lat,
                            lng: mockCoordinates[i].lng,
                            title: mockCoordinates[i].name,
                            type: 'delivery',
                            tracking: 'TRK-' + (100000 + i),
                            receiver: 'ลูกค้าทดลอง ' + i,
                            total: 800 * i
                        });
                    }
                }

                originalRouteData.push(originalRouteData[0]); // Return to DC

                isOptimized = false;
                $('#btn-re-optimize').html('<i class="fas fa-magic me-1"></i>จัดคิวอัจฉริยะ').prop('disabled', false);
                
                drawRoute(originalRouteData);
            }

            function drawRoute(routePoints) {
                simMarkers.forEach(m => simMap.removeLayer(m));
                simMarkers = [];
                if (simPolyline !== null) {
                    simMap.removeLayer(simPolyline);
                    simPolyline = null;
                }

                const latlngs = [];
                const uniquePoints = routePoints.slice(0, -1); // exclude final returning coordinate for markers
                
                uniquePoints.forEach((point, idx) => {
                    let color = '#0d6efd'; // blue
                    let radius = 9;
                    let titlePrefix = `คิวส่งที่ ${idx}`;
                    
                    if (point.type === 'warehouse') {
                        color = '#198754'; // green
                        radius = 12;
                        titlePrefix = 'จุดกระจายสินค้า';
                    }
                    
                    const marker = L.circleMarker([point.lat, point.lng], {
                        radius: radius,
                        fillColor: color,
                        color: '#ffffff',
                        weight: 2,
                        opacity: 1,
                        fillOpacity: 0.85
                    }).addTo(simMap);
                    
                    marker.bindPopup(`
                        <div style="font-family: sans-serif; font-size: 0.82rem;">
                            <h6 class="fw-bold mb-1 ${point.type === 'warehouse' ? 'text-success' : 'text-primary'}">${titlePrefix}</h6>
                            <strong>${point.title}</strong><br>
                            ${point.type !== 'warehouse' ? `
                                <span class="small text-muted">Tracking: ${point.tracking}</span><br>
                                <span class="small text-muted">ผู้รับ: ${point.receiver}</span><br>
                                <span class="small fw-bold">ยอด: ฿${point.total.toLocaleString()}</span>
                            ` : 'ศูนย์กระจายสินค้าหลัก'}
                        </div>
                    `);
                    
                    simMarkers.push(marker);
                });

                routePoints.forEach(point => {
                    latlngs.push([point.lat, point.lng]);
                });

                simPolyline = L.polyline(latlngs, {
                    color: isOptimized ? '#198754' : '#dc3545',
                    weight: 4,
                    opacity: 0.75,
                    dashArray: isOptimized ? 'none' : '5, 8'
                }).addTo(simMap);

                const bounds = L.latLngBounds(latlngs);
                simMap.fitBounds(bounds, {padding: [50, 50]});

                const totalDist = getTotalDistance(routePoints);
                const totalTime = Math.round(totalDist * 1.5 + routePoints.length * 5);

                $('#sim-total-dist').text(totalDist.toFixed(1) + ' กม.');
                $('#sim-total-time').text(totalTime + ' นาที');
                
                if (isOptimized) {
                    const origDist = getTotalDistance(originalRouteData);
                    const savedPercent = Math.round(((origDist - totalDist) / origDist) * 100);
                    if (savedPercent > 0) {
                        $('#sim-total-dist').html(`
                            <span class="text-success">${totalDist.toFixed(1)} กม.</span>
                            <small class="text-success d-block" style="font-size: 0.7rem;"><i class="fas fa-arrow-down"></i> ประหยัดค่าน้ำมันลง ${savedPercent}%</small>
                        `);
                    }
                }

                renderTimeline(routePoints);
            }

            function renderTimeline(data) {
                const container = $('#sim-route-timeline').empty();
                data.forEach((point, idx) => {
                    let iconClass = 'fa-truck-loading text-success';
                    let titleColor = 'text-success';
                    let stepLabel = `จุดเริ่ม: ${point.title}`;
                    let detailText = `คลังสินค้าหลัก - จัดเตรียมสินค้าขึ้นรถ`;
                    
                    if (point.type !== 'warehouse') {
                        iconClass = point.type === 'pickup' ? 'fa-arrow-down-left text-success' : 'fa-map-marker-alt text-primary';
                        titleColor = 'text-dark';
                        stepLabel = `คิวที่ ${idx}: ${point.title}`;
                        detailText = `ประเภท: ${point.type === 'pickup' ? 'รับพัสดุ' : 'ส่งพัสดุ'}<br>
                                      Tracking: <span class="badge bg-secondary-light text-secondary">${point.tracking}</span><br>
                                      ผู้รับ: ${point.receiver} | ค่าขนส่ง: ฿${point.total.toLocaleString()}`;
                    } else if (idx === data.length - 1) {
                        iconClass = 'fa-warehouse text-danger';
                        titleColor = 'text-danger';
                        stepLabel = `จุดกลับ: ${point.title}`;
                        detailText = `เสร็จภารกิจนำส่ง - เดินทางกลับคลังสินค้าเพื่อปิดงาน`;
                    }
                    
                    const itemHtml = `
                        <div class="d-flex mb-3 position-relative sim-timeline-item" style="font-size: 0.82rem;">
                            ${idx < data.length - 1 ? '<div class="timeline-line"></div>' : ''}
                            <div class="timeline-icon bg-white border d-flex align-items-center justify-content-center me-3" style="width: 32px; height: 32px; border-radius: 50%; z-index: 2;">
                                <i class="fas ${iconClass}"></i>
                            </div>
                            <div class="flex-grow-1">
                                <h6 class="mb-0 fw-bold ${titleColor}" style="font-size: 0.85rem;">${stepLabel}</h6>
                                <p class="mb-0 text-muted small mt-1" style="font-size: 0.76rem; line-height: 1.4;">${detailText}</p>
                            </div>
                        </div>
                    `;
                    container.append(itemHtml);
                });
            }

            $(document).on('click', '#btn-open-simulation', function() {
                $('#mapSimulationModal').modal('show');
            });

            $('#mapSimulationModal').on('shown.bs.modal', function () {
                initMap();
                loadSimulationData();
            });

            $(document).on('click', '#btn-re-optimize', function() {
                if (isOptimized) return;
                
                optimizedRouteData = solveTSP(originalRouteData.slice(0, -1));
                isOptimized = true;
                
                $(this).html('<i class="fas fa-check-circle"></i> จัดคิวอัจฉริยะแล้ว').prop('disabled', true);
                toastr.success('คำนวณเรียงเส้นทางแบบประหยัดระยะทางที่สุดสำเร็จ');
                drawRoute(optimizedRouteData);
            });
        });
    </script>
</body>
</html>
