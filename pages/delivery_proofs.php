<?php
require_once __DIR__ . '/../includes/functions.php';
requireLogin(); // บังคับการล็อกอินเข้าสู่ระบบก่อน

$pdo = Database::getInstance()->getConnection();

// โหลดข้อมูลคนขับขนส่งทั้งหมดเพื่อเป็นตัวกรอง
$drivers = [];
try {
    $drivers = $pdo->query("SELECT id, full_name, nickname FROM delivery_staff ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Load drivers error: " . $e->getMessage());
}

// --- การประมวลผลตัวกรอง (Filters) ---
$start_date = sanitize($_GET['start_date'] ?? date('Y-m-d', strtotime('-14 days')));
$end_date = sanitize($_GET['end_date'] ?? date('Y-m-d'));
$driver_id = sanitize($_GET['driver_id'] ?? 'all');
$status = sanitize($_GET['status'] ?? 'all');
$search = sanitize($_GET['search'] ?? '');

$proofs = [];
try {
    $query = "
        SELECT 
            pj.*, 
            ds.full_name AS driver_name,
            ds.nickname AS driver_nickname,
            ds.license_plate AS driver_license_plate,
            so.tracking_no AS order_tracking_no,
            so.order_no AS order_no,
            so.cod_amount AS order_cod_amount,
            so.receiver_name AS order_receiver,
            so.receiver_phone AS order_receiver_phone,
            so.receiver_address AS order_receiver_address
        FROM pickup_jobs pj
        LEFT JOIN delivery_staff ds ON pj.delivery_staff_id = ds.id
        LEFT JOIN sales_orders so ON pj.sales_order_id = so.id
        WHERE (pj.pickup_status NOT IN ('รอเช็ครถเข้ารับ', 'กำลังจัดส่ง') OR pj.photo_path IS NOT NULL OR pj.signature_path IS NOT NULL)
          AND pj.job_date BETWEEN :start_date AND :end_date
    ";

    $params = [
        ':start_date' => $start_date,
        ':end_date' => $end_date
    ];

    if ($driver_id !== 'all') {
        $query .= " AND pj.delivery_staff_id = :driver_id";
        $params[':driver_id'] = $driver_id;
    }

    if ($status !== 'all') {
        if ($status === 'success') {
            $query .= " AND pj.pickup_status IN ('รถเข้ารับแล้ว', 'ส่งสำเร็จ', 'มาส่งเอง')";
        } else if ($status === 'issue') {
            $query .= " AND pj.pickup_status IN ('ลูกค้าเลื่อนรับ', 'รถไม่เข้ารับ', 'ยกเลิก')";
        } else {
            $query .= " AND pj.pickup_status = :status";
            $params[':status'] = $status;
        }
    }

    if (!empty($search)) {
        $query .= " AND (pj.control_number LIKE :search OR so.tracking_no LIKE :search OR ds.full_name LIKE :search OR so.receiver_name LIKE :search)";
        $params[':search'] = '%' . $search . '%';
    }

    $query .= " ORDER BY pj.updated_at DESC, pj.id DESC";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $proofs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Load delivery proofs error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>หลักฐานการจัดส่ง (POD) - ระบบจัดการ</title>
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

        /* Thumbnails for Lightbox */
        .proof-thumb {
            width: 50px;
            height: 50px;
            object-fit: cover;
            border-radius: 6px;
            border: 1px solid var(--border-color);
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .proof-thumb:hover {
            transform: scale(1.08);
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }

        .signature-thumb {
            width: 70px;
            height: 35px;
            object-fit: contain;
            background-color: #fff;
            border-radius: 4px;
            border: 1px solid var(--border-color);
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .signature-thumb:hover {
            transform: scale(1.08);
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }

        /* Lightbox modal zoom */
        #lightboxImage {
            max-width: 100%;
            max-height: 75vh;
            display: block;
            margin: 0 auto;
            border-radius: 8px;
            border: 1px solid #ddd;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-camera-retro text-primary"></i> คลังหลักฐานการจัดส่ง (Proof of Delivery)</h1>
            </div>

            <!-- Filter Panel -->
            <div class="card mb-4">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <div class="col-md-2">
                            <label class="form-label small text-muted fw-bold">วันที่เริ่มต้น</label>
                            <input type="date" name="start_date" class="form-control" value="<?php echo htmlspecialchars($start_date); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-muted fw-bold">วันที่สิ้นสุด</label>
                            <input type="date" name="end_date" class="form-control" value="<?php echo htmlspecialchars($end_date); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-muted fw-bold">พนักงานสายส่ง</label>
                            <select name="driver_id" class="form-select">
                                <option value="all">ทั้งหมด</option>
                                <?php foreach ($drivers as $d): ?>
                                    <option value="<?php echo $d['id']; ?>" <?php echo $driver_id == $d['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($d['full_name'] . ($d['nickname'] ? ' (' . $d['nickname'] . ')' : '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-muted fw-bold">สถานะ</label>
                            <select name="status" class="form-select">
                                <option value="all" <?php echo $status === 'all' ? 'selected' : ''; ?>>ทั้งหมด</option>
                                <option value="success" <?php echo $status === 'success' ? 'selected' : ''; ?>>จัดส่งสำเร็จ</option>
                                <option value="issue" <?php echo $status === 'issue' ? 'selected' : ''; ?>>ส่งไม่สำเร็จ/มีปัญหา</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small text-muted fw-bold">ค้นหา</label>
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                <input type="text" name="search" class="form-control" placeholder="รหัสใควบคุม, tracking, ชื่อผู้รับ..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                        </div>
                        <div class="col-md-1">
                            <button type="submit" class="btn btn-primary w-100 shadow-sm"><i class="fas fa-filter"></i></button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Proofs Grid / Table -->
            <div class="card mb-4">
                <div class="card-header bg-white py-3 border-0">
                    <h5 class="m-0 fw-bold"><i class="fas fa-images me-1 text-primary"></i> รายการหลักฐานจัดส่งสะสม (พบ <?php echo count($proofs); ?> รายการ)</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-striped align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 5%">#</th>
                                    <th style="width: 10%">วันเวลาจัดส่ง</th>
                                    <th style="width: 13%">คนขับ / ทะเบียน</th>
                                    <th style="width: 14%">ใควบคุม / Tracking</th>
                                    <th style="width: 13%">ผู้รับสินค้า</th>
                                    <th style="width: 15%">ที่อยู่จัดส่ง</th>
                                    <th class="text-end" style="width: 8%">ยอด COD</th>
                                    <th class="text-center" style="width: 8%">สถานะ</th>
                                    <th class="text-center" style="width: 10%">หลักฐาน</th>
                                    <th class="text-center" style="width: 8%">ดำเนินการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($proofs)): ?>
                                    <tr>
                                        <td colspan="10" class="text-center py-5 text-muted">
                                            <i class="fas fa-image fa-3x mb-3 text-muted opacity-40"></i>
                                            <p class="mb-0 fw-bold">ไม่พบข้อมูลหลักฐานการจัดส่งตามตัวกรองที่กำหนด</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($proofs as $idx => $item): ?>
                                        <?php 
                                        $orderNo = $item['order_tracking_no'] ?: $item['branch_code'] ?: '-';
                                        $typeText = $item['job_type'] === 'pickup' ? '<span class="badge bg-info">รับ</span>' : '<span class="badge bg-primary">ส่ง</span>';
                                        $custName = $item['order_receiver'] ?: $item['customer_branch_name'] ?: $item['contact_name'] ?: '-';
                                        $custPhone = $item['order_receiver_phone'] ?: $item['phone'] ?: '-';
                                        $address = $item['order_receiver_address'] ?: $item['loc_address'] ?: $item['address'] ?: '-';
                                        $cod = $item['order_cod_amount'] ? '฿' : '';
                                        if ($item['order_cod_amount']) {
                                            $cod .= number_format($item['order_cod_amount'], 2);
                                        } else {
                                            $cod = '-';
                                        }

                                        // Badge Status styling
                                        $statusBadge = '';
                                        $st = $item['pickup_status'] ?: 'รอเช็ครถเข้ารับ';
                                        if ($st === 'รถเข้ารับแล้ว' || $st === 'ส่งสำเร็จ' || $st === 'มาส่งเอง') {
                                            $statusBadge = '<span class="badge bg-success">สำเร็จ</span>';
                                        } else if ($st === 'กำลังจัดส่ง' || $st === 'กำลังเดินทาง') {
                                            $statusBadge = '<span class="badge bg-info text-dark">กำลังจัดส่ง</span>';
                                        } else if ($st === 'รอเช็ครถเข้ารับ') {
                                            $statusBadge = '<span class="badge bg-warning text-dark">รอดำเนินการ</span>';
                                        } else if ($st === 'ลูกค้าเลื่อนรับ') {
                                            $statusBadge = '<span class="badge bg-danger">เลื่อนรับ</span>';
                                        } else if ($st === 'รถไม่เข้ารับ') {
                                            $statusBadge = '<span class="badge bg-danger">ไม่เข้ารับ</span>';
                                        } else if ($st === 'ยกเลิก') {
                                            $statusBadge = '<span class="badge bg-secondary">ยกเลิก</span>';
                                        } else {
                                            $statusBadge = '<span class="badge bg-secondary">' . htmlspecialchars($st) . '</span>';
                                        }
                                        ?>
                                        <tr>
                                            <td><?php echo $idx + 1; ?></td>
                                            <td>
                                                <small class="fw-bold d-block"><?php echo date('d/m/Y', strtotime($item['job_date'])); ?></small>
                                                <small class="text-muted"><?php echo !empty($item['updated_at']) ? date('H:i:s น.', strtotime($item['updated_at'])) : '-'; ?></small>
                                            </td>
                                            <td>
                                                <span class="fw-bold d-block"><?php echo htmlspecialchars($item['driver_name'] . ($item['driver_nickname'] ? ' (' . $item['driver_nickname'] . ')' : '')); ?></span>
                                                <small class="text-muted"><?php echo htmlspecialchars($item['driver_license_plate'] ?: '-'); ?></small>
                                            </td>
                                            <td>
                                                <small class="text-muted font-monospace d-block">ใควบคุม: #<?php echo htmlspecialchars($item['control_number']); ?></small>
                                                <div class="fw-bold font-monospace"><?php echo htmlspecialchars($orderNo); ?> <?php echo $typeText; ?></div>
                                                <?php if (!empty($item['order_no'])): ?>
                                                    <small class="text-muted d-block mt-1">
                                                        ออเดอร์: <?php echo htmlspecialchars($item['order_no']); ?>
                                                        <?php echo getOrderTypeBadge($item['order_no']); ?>
                                                    </small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="fw-bold d-block"><?php echo htmlspecialchars($custName); ?></span>
                                                <small class="text-muted"><i class="fas fa-phone-alt me-1" style="font-size: 10px;"></i><?php echo htmlspecialchars($custPhone); ?></small>
                                            </td>
                                            <td>
                                                <div class="text-truncate" style="max-width: 250px;" title="<?php echo htmlspecialchars($address); ?>">
                                                    <?php echo htmlspecialchars($address); ?>
                                                </div>
                                            </td>
                                            <td class="text-end fw-bold text-danger"><?php echo $cod; ?></td>
                                            <td class="text-center"><?php echo $statusBadge; ?></td>
                                            <td class="text-center">
                                                <div class="d-flex align-items-center justify-content-center gap-2">
                                                    <?php if (!empty($item['photo_path']) && file_exists(__DIR__ . '/../' . $item['photo_path'])): ?>
                                                        <img src="<?php echo BASE_URL . $item['photo_path']; ?>" 
                                                             class="proof-thumb" 
                                                             alt="หลักฐานจัดส่ง" 
                                                             data-url="<?php echo BASE_URL . $item['photo_path']; ?>"
                                                             title="คลิกเพื่อขยายรูปถ่าย">
                                                    <?php else: ?>
                                                        <span class="text-muted small"><i class="fas fa-camera text-muted opacity-30" title="ไม่มีภาพถ่าย"></i></span>
                                                    <?php endif; ?>

                                                    <?php if (!empty($item['signature_path']) && file_exists(__DIR__ . '/../' . $item['signature_path'])): ?>
                                                        <img src="<?php echo BASE_URL . $item['signature_path']; ?>" 
                                                             class="signature-thumb" 
                                                             alt="ลายเซ็นต์ลูกค้า" 
                                                             data-url="<?php echo BASE_URL . $item['signature_path']; ?>"
                                                             title="คลิกเพื่อขยายลายเซ็น">
                                                    <?php else: ?>
                                                        <span class="text-muted small"><i class="fas fa-pen-nib text-muted opacity-30" title="ไม่มีลายเซ็น"></i></span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <button class="btn btn-sm btn-outline-primary btn-view-proof" 
                                                        data-control="<?php echo htmlspecialchars($item['control_number']); ?>"
                                                        data-tracking="<?php echo htmlspecialchars($orderNo); ?>"
                                                        data-orderno="<?php echo htmlspecialchars($item['order_no'] ?: ''); ?>"
                                                        data-driver="<?php echo htmlspecialchars($item['driver_name'] . ($item['driver_nickname'] ? ' (' . $item['driver_nickname'] . ')' : '')); ?>"
                                                        data-license="<?php echo htmlspecialchars($item['driver_license_plate'] ?: '-'); ?>"
                                                        data-receiver="<?php echo htmlspecialchars($custName); ?>"
                                                        data-phone="<?php echo htmlspecialchars($custPhone); ?>"
                                                        data-address="<?php echo htmlspecialchars($address); ?>"
                                                        data-cod="<?php echo htmlspecialchars($cod); ?>"
                                                        data-status="<?php echo htmlspecialchars($st); ?>"
                                                        data-photo="<?php echo (!empty($item['photo_path']) && file_exists(__DIR__ . '/../' . $item['photo_path'])) ? BASE_URL . $item['photo_path'] : ''; ?>"
                                                        data-signature="<?php echo (!empty($item['signature_path']) && file_exists(__DIR__ . '/../' . $item['signature_path'])) ? BASE_URL . $item['signature_path'] : ''; ?>"
                                                        data-time="<?php echo date('d/m/Y', strtotime($item['job_date'])) . (!empty($item['updated_at']) ? ' ' . date('H:i:s', strtotime($item['updated_at'])) : ''); ?>"
                                                        data-notes="<?php echo htmlspecialchars($item['notes'] ?: '-'); ?>"
                                                        title="ดูรายละเอียดการจัดส่ง">
                                                    <i class="fas fa-eye"></i> ดูรายละเอียด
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
        </main>
    </div>

    <!-- Modal รายละเอียดหลักฐานการจัดส่ง -->
    <div class="modal fade" id="proofDetailsModal" tabindex="-1" aria-labelledby="proofDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content card">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold" id="proofDetailsModalLabel">
                        <i class="fas fa-info-circle text-primary me-2"></i>รายละเอียดการจัดส่งและหลักฐาน
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- ข้อมูลทั่วไป -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6 border-end">
                            <h6 class="fw-bold text-muted small uppercase mb-3"><i class="fas fa-truck-loading me-1"></i>ข้อมูลการจัดส่ง</h6>
                            <table class="table table-sm table-borderless align-middle mb-0">
                                <tr>
                                    <td class="text-muted py-1" style="width: 35%">รหัสใควบคุม:</td>
                                    <td class="fw-bold py-1" id="detailControlNo">-</td>
                                </tr>
                                <tr>
                                    <td class="text-muted py-1">รหัสพัสดุ / เลขขาย:</td>
                                    <td class="fw-bold font-monospace py-1" id="detailTrackingNo">-</td>
                                </tr>
                                <tr id="detailOrderNoRow">
                                    <td class="text-muted py-1">เลขออเดอร์:</td>
                                    <td class="fw-bold font-monospace py-1" id="detailOrderNo">-</td>
                                </tr>
                                <tr>
                                    <td class="text-muted py-1">พนักงานขับรถ:</td>
                                    <td class="fw-bold py-1" id="detailDriverName">-</td>
                                </tr>
                                <tr>
                                    <td class="text-muted py-1">ทะเบียนรถ:</td>
                                    <td class="fw-bold py-1" id="detailLicensePlate">-</td>
                                </tr>
                                <tr>
                                    <td class="text-muted py-1">วันเวลาทำรายการ:</td>
                                    <td class="fw-bold py-1" id="detailJobTime">-</td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6 ps-md-4">
                            <h6 class="fw-bold text-muted small uppercase mb-3"><i class="fas fa-user-friends me-1"></i>ข้อมูลลูกค้า & สถานะ</h6>
                            <table class="table table-sm table-borderless align-middle mb-0">
                                <tr>
                                    <td class="text-muted py-1" style="width: 35%">ชื่อลูกค้า / ผู้รับ:</td>
                                    <td class="fw-bold py-1" id="detailReceiverName">-</td>
                                </tr>
                                <tr>
                                    <td class="text-muted py-1">เบอร์ติดต่อ:</td>
                                    <td class="fw-bold py-1" id="detailPhone">-</td>
                                </tr>
                                <tr>
                                    <td class="text-muted py-1">ยอด COD:</td>
                                    <td class="fw-bold text-danger py-1" id="detailCOD">-</td>
                                </tr>
                                <tr>
                                    <td class="text-muted py-1">สถานะ:</td>
                                    <td class="py-1" id="detailStatus">-</td>
                                </tr>
                                <tr>
                                    <td class="text-muted py-1">หมายเหตุคนขับ:</td>
                                    <td class="fw-bold py-1 text-muted small" id="detailNotes">-</td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <!-- ที่อยู่จัดส่ง -->
                    <div class="mb-4 bg-light p-3 rounded-3 border">
                        <h6 class="fw-bold text-muted small uppercase mb-2"><i class="fas fa-map-marker-alt me-1"></i>ที่อยู่จัดส่งสินค้า</h6>
                        <p class="mb-0 fw-bold text-secondary text-sm" id="detailAddress">-</p>
                    </div>

                    <!-- รูปหลักฐาน -->
                    <h6 class="fw-bold text-muted small uppercase mb-3"><i class="fas fa-images me-1"></i>รูปภาพหลักฐานและลายเซ็นต์ลูกค้า</h6>
                    <div class="row g-3">
                        <div class="col-6">
                            <div class="card border p-2 text-center h-100 bg-light">
                                <span class="text-muted small fw-bold mb-2 d-block">รูปถ่ายพัสดุ / สถานที่จัดส่ง</span>
                                <div class="d-flex align-items-center justify-content-center border rounded-3 bg-white" style="height: 200px; overflow: hidden;">
                                    <img src="" id="detailPhotoImg" class="img-fluid" style="max-height: 100%; object-fit: contain; cursor: pointer;" alt="ไม่มีภาพถ่าย">
                                    <span class="text-muted small py-5" id="detailPhotoEmpty"><i class="fas fa-camera fa-2x mb-2 d-block opacity-40"></i>ไม่มีภาพถ่ายหลักฐาน</span>
                                </div>
                                <div class="mt-2" id="detailPhotoAction">
                                    <a href="" id="detailPhotoLink" target="_blank" class="btn btn-sm btn-outline-primary"><i class="fas fa-external-link-alt"></i> เปิดรูปเต็ม</a>
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="card border p-2 text-center h-100 bg-light">
                                <span class="text-muted small fw-bold mb-2 d-block">ลายเซ็นดิจิทัลของผู้รับ</span>
                                <div class="d-flex align-items-center justify-content-center border rounded-3 bg-white" style="height: 200px; overflow: hidden;">
                                    <img src="" id="detailSignatureImg" class="img-fluid" style="max-height: 100%; object-fit: contain; cursor: pointer;" alt="ไม่มีลายเซ็น">
                                    <span class="text-muted small py-5" id="detailSignatureEmpty"><i class="fas fa-pen-nib fa-2x mb-2 d-block opacity-40"></i>ไม่มีลายเซ็นต์ผู้รับ</span>
                                </div>
                                <div class="mt-2" id="detailSignatureAction">
                                    <a href="" id="detailSignatureLink" target="_blank" class="btn btn-sm btn-outline-success"><i class="fas fa-external-link-alt"></i> เปิดรูปเต็ม</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิดหน้าต่าง</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Lightbox Modal for Large Images -->
    <div class="modal fade" id="lightboxModal" tabindex="-1" aria-labelledby="lightboxModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold" id="lightboxModalLabel"><i class="fas fa-image text-primary me-2"></i>รายละเอียดภาพหลักฐาน</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body text-center p-3">
                    <img src="" id="lightboxImage" alt="รูปขยายใหญ่">
                </div>
                <div class="modal-footer border-0">
                    <a href="" id="lightboxDownloadBtn" class="btn btn-primary shadow-sm" download target="_blank">
                        <i class="fas fa-download"></i> ดาวน์โหลด / เปิดขนาดเต็ม
                    </a>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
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
            // Lightbox Modal trigger when clicking thumbnails
            $('.proof-thumb, .signature-thumb').on('click', function() {
                var imgUrl = $(this).attr('data-url');
                var type = $(this).hasClass('signature-thumb') ? 'ลายเซ็นดิจิทัล' : 'รูปถ่ายพัสดุ / หลักฐานการส่ง';
                
                $('#lightboxModalLabel').html('<i class="fas fa-camera-retro text-primary me-2"></i>' + type);
                $('#lightboxImage').attr('src', imgUrl);
                $('#lightboxDownloadBtn').attr('href', imgUrl);
                
                var myModal = new bootstrap.Modal(document.getElementById('lightboxModal'));
                myModal.show();
            });

            // View Delivery & Customer details in detailed modal
            $('.btn-view-proof').on('click', function() {
                var btn = $(this);
                var control = btn.attr('data-control');
                var tracking = btn.attr('data-tracking');
                var orderNo = btn.attr('data-orderno');
                var driver = btn.attr('data-driver');
                var license = btn.attr('data-license');
                var receiver = btn.attr('data-receiver');
                var phone = btn.attr('data-phone');
                var address = btn.attr('data-address');
                var cod = btn.attr('data-cod');
                var status = btn.attr('data-status');
                var photo = btn.attr('data-photo');
                var signature = btn.attr('data-signature');
                var time = btn.attr('data-time');
                var notes = btn.attr('data-notes');

                // Populate fields
                $('#detailControlNo').text('#' + control);
                $('#detailTrackingNo').text(tracking);

                if (orderNo) {
                    $('#detailOrderNo').html(orderNo + ' ' + getOrderTypeBadgeJS(orderNo));
                    $('#detailOrderNoRow').show();
                } else {
                    $('#detailOrderNoRow').hide();
                }
                $('#detailDriverName').text(driver);
                $('#detailLicensePlate').text(license);
                $('#detailJobTime').text(time);
                $('#detailReceiverName').text(receiver);
                $('#detailPhone').text(phone);
                $('#detailCOD').text(cod);
                $('#detailAddress').text(address);
                $('#detailNotes').text(notes);

                // Render status badge
                var statusBadge = '';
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
                $('#detailStatus').html(statusBadge);

                // Photo image handling
                if (photo) {
                    $('#detailPhotoImg').attr('src', photo).show();
                    $('#detailPhotoEmpty').hide();
                    $('#detailPhotoLink').attr('href', photo);
                    $('#detailPhotoAction').show();
                } else {
                    $('#detailPhotoImg').hide();
                    $('#detailPhotoEmpty').show();
                    $('#detailPhotoAction').hide();
                }

                // Signature image handling
                if (signature) {
                    $('#detailSignatureImg').attr('src', signature).show();
                    $('#detailSignatureEmpty').hide();
                    $('#detailSignatureLink').attr('href', signature);
                    $('#detailSignatureAction').show();
                } else {
                    $('#detailSignatureImg').hide();
                    $('#detailSignatureEmpty').show();
                    $('#detailSignatureAction').hide();
                }

                // Show modal
                var proofModal = new bootstrap.Modal(document.getElementById('proofDetailsModal'));
                proofModal.show();
            });

            // Click image in details modal to zoom
            $('#detailPhotoImg, #detailSignatureImg').on('click', function() {
                var imgUrl = $(this).attr('src');
                var type = $(this).attr('id') === 'detailSignatureImg' ? 'ลายเซ็นดิจิทัล' : 'รูปถ่ายพัสดุ / หลักฐานการส่ง';
                
                $('#lightboxModalLabel').html('<i class="fas fa-camera-retro text-primary me-2"></i>' + type);
                $('#lightboxImage').attr('src', imgUrl);
                $('#lightboxDownloadBtn').attr('href', imgUrl);
                
                // Hide details modal
                $('#proofDetailsModal').modal('hide');
                
                // Wait for backdrop of previous modal to clear, then show lightbox
                setTimeout(function() {
                    var myModal = new bootstrap.Modal(document.getElementById('lightboxModal'));
                    myModal.show();
                }, 150);
            });
        });
    </script>
</body>
</html>
