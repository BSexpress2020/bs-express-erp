<?php
require_once __DIR__ . '/../includes/functions.php';
requireLogin();
$currentUser = getCurrentUser();
$staffManager = new DeliveryStaffManager();

// --- Initialization ---
$form_error = $_SESSION['form_error_delivery_staff'] ?? '';
$form_message = $_SESSION['form_message_delivery_staff'] ?? '';
unset($_SESSION['form_error_delivery_staff'], $_SESSION['form_message_delivery_staff']);

$form_values = $_SESSION['form_values_delivery_staff'] ?? [];
unset($_SESSION['form_values_delivery_staff']);
$showModalOnError = !empty($form_error);

define('UPLOAD_DIR_DELIVERY_STAFF', __DIR__ . '/../uploads/delivery_staff/');
if (!is_dir(UPLOAD_DIR_DELIVERY_STAFF)) {
    mkdir(UPLOAD_DIR_DELIVERY_STAFF, 0775, true);
}

// --- Handle Delete Action ---
if (isset($_POST['confirm_delete']) && isset($_POST['id'])) {
    if ($staffManager->deleteStaff((int)$_POST['id'])) {
        $_SESSION['form_message_delivery_staff'] = 'ลบข้อมูลพนักงานสำเร็จ';
    } else {
        $_SESSION['form_error_delivery_staff'] = 'เกิดข้อผิดพลาดในการลบข้อมูล';
    }
    redirect(BASE_URL . 'pages/delivery_staff.php');
}

// --- Handle Add/Edit Form Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_staff_form'])) {
    $staff_id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
    $data = [
        'full_name' => sanitize($_POST['full_name'] ?? ''),
        'nickname' => sanitize($_POST['nickname'] ?? ''),
        'staff_type' => sanitize($_POST['staff_type'] ?? ''),
        'phone' => sanitize($_POST['phone'] ?? ''),
        'license_plate' => sanitize($_POST['license_plate'] ?? ''),
        'photo' => $_POST['current_photo'] ?? null,
        'user_id' => isset($_POST['user_id']) && $_POST['user_id'] !== '' ? (int)$_POST['user_id'] : null
    ];

    if (empty($data['full_name'])) {
        $_SESSION['form_error_delivery_staff'] = 'กรุณากรอกชื่อ-สกุล';
    } else {
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['photo']['tmp_name'];
            $fileInfo = pathinfo(basename($_FILES['photo']['name']));
            $fileName = md5(time() . $fileInfo['basename']) . '.' . strtolower($fileInfo['extension']);
            $dest_path = UPLOAD_DIR_DELIVERY_STAFF . $fileName;

            $allowedTypes = ['image/jpeg', 'image/png', 'image/gif'];
            if(in_array($_FILES['photo']['type'], $allowedTypes) && $_FILES['photo']['size'] < 5000000) { // 5MB limit
                if (move_uploaded_file($fileTmpPath, $dest_path)) {
                    if ($staff_id && !empty($_POST['current_photo'])) {
                        @unlink(UPLOAD_DIR_DELIVERY_STAFF . $_POST['current_photo']);
                    }
                    $data['photo'] = $fileName;
                } else {
                    $_SESSION['form_error_delivery_staff'] = 'ไม่สามารถอัปโหลดรูปได้';
                }
            } else {
                $_SESSION['form_error_delivery_staff'] = 'ไฟล์รูปไม่ถูกต้องหรือมีขนาดใหญ่เกินไป (สูงสุด 5MB)';
            }
        }
        
        if(empty($_SESSION['form_error_delivery_staff'])) {
            if ($staffManager->saveStaff($data, $staff_id, $currentUser['id'])) {
                $_SESSION['form_message_delivery_staff'] = $staff_id ? 'แก้ไขข้อมูลสำเร็จ' : 'เพิ่มข้อมูลสำเร็จ';
                if (!$staff_id && function_exists('getAdminUserIds')) {
                    $adminIds = getAdminUserIds();
                    $notificationManager = new NotificationManager();
                    foreach ($adminIds as $adminId) {
                        $notificationManager->createNotification(
                            $adminId,
                            'มีการเพิ่มพนักงานสายส่งใหม่: ' . $data['full_name'],
                            BASE_URL . 'pages/delivery_staff.php',
                            'info'
                        );
                    }
                }
            } else {
                $_SESSION['form_error_delivery_staff'] = 'เกิดข้อผิดพลาดในการบันทึกข้อมูล';
            }
        }
    }
    
    if(!empty($_SESSION['form_error_delivery_staff'])) {
        $_SESSION['form_values_delivery_staff'] = $_POST;
    }
    redirect(BASE_URL . 'pages/delivery_staff.php');
}

// --- Fetch Data for Display ---
$searchTerm = sanitize($_GET['search'] ?? '');
$linkedStatus = sanitize($_GET['linked_status'] ?? '');
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;

// --- CHANGE: Reverted to the original method call to prevent fatal error ---
$data = $staffManager->getAllStaff($searchTerm, $page, $limit, $linkedStatus);
$all_staff = $data['staff'];
$totalStaff = $data['total'];
$totalPages = ceil($totalStaff / $limit);

// --- CHANGE: Reverted to counting from the current page's data. ---
// Note: This count may not reflect the total numbers if there are multiple pages.
// To fix this, the getStaffStatusCounts() method needs to be added to the DeliveryStaffManager class.
$linkedCount = 0;
$pendingCount = 0;
$unlinkedCount = 0;
foreach ($all_staff as $staff) {
    $status = $staff['linked_status'] ?? 'unlinked';
    if ($status === 'linked') $linkedCount++;
    else if ($status === 'pending') $pendingCount++;
    else $unlinkedCount++;
}


$userManager = new UserManager();
$availableDrivers = $userManager->getAvailableDriversForStaff();

$page_title = "จัดการพนักงานสายส่ง";
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
<style>
    .staff-card-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 2rem; transition: all .2s; }
    .staff-card { border: none; border-radius: 1rem; box-shadow: 0 2px 16px rgba(0,0,0,0.08); transition: box-shadow .3s, transform .2s; background: #fff; overflow: hidden; position: relative; min-width: 0; }
    .staff-card:hover { box-shadow: 0 8px 32px rgba(0,0,0,0.18); transform: translateY(-4px) scale(1.02); }
    .staff-card .card-img-top { width: 100%; height: 220px; object-fit: cover; object-position: center; background-color: #f8f9fa; border-top-left-radius: 1rem; border-top-right-radius: 1rem; transition: all 0.3s ease; }
    .staff-card:hover .card-img-top { transform: scale(1.05); }
    .staff-card .card-img-placeholder { width: 100%; height: 220px; display: flex; align-items: center; justify-content: center; background-color: #f8f9fa; color: #adb5bd; font-size: 3rem; border-top-left-radius: 1rem; border-top-right-radius: 1rem; }
    .staff-card .card-body { padding: 1.5rem 1.25rem 1rem 1.25rem; text-align: center; }
    .staff-card .card-title { font-size: 1.25rem; font-weight: 600; margin-bottom: 0.25rem; }
    .staff-card .card-subtitle { font-size: 1rem; color: #6c757d; margin-bottom: 0.5rem; }
    .staff-card .badge-staff-type { font-size: 0.95em; padding: 0.4em 0.9em; border-radius: 1em; background: linear-gradient(90deg, #4e73df 60%, #1cc88a 100%); color: #fff; margin-bottom: 0.7em; display: inline-block; }
    .staff-card .list-group-item { border: none; background: none; padding: 0.5rem 1rem; font-size: 1.05em; display: flex; justify-content: space-between; align-items: center; }
    .staff-card .card-footer { background: #f8f9fa; border-top: 1px solid #e9ecef; padding: 1rem 1.25rem; display: flex; justify-content: center; gap: 0.75rem; }
    .staff-card .btn { min-width: 90px; font-size: 0.98em; border-radius: 2em; transition: background .2s, color .2s; }
    .view-small .staff-card-grid { grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 1rem; }
    .view-small .staff-card .card-img-top, .view-small .staff-card .card-img-placeholder { height: 90px; }
    .view-list .staff-card-grid { display: flex; flex-direction: column; gap: 1rem; }
    .view-list .staff-card { display: flex; flex-direction: row; align-items: center; min-height: 110px; padding: 0.5rem 1.2rem; }
    .view-list .staff-card .card-img-top, .view-list .staff-card .card-img-placeholder { width: 90px; height: 90px; border-radius: 0.7rem; margin-right: 1.2rem; object-fit: cover; }
    .view-list .staff-card .card-body { flex: 1 1 0%; text-align: left; padding: 0.5rem 0; }
@media (max-width: 576px) {
  .staff-card-grid { grid-template-columns: 1fr !important; }
  .card-header { flex-direction: column; align-items: stretch !important; }
}
</style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>

    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-truck"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <div class="d-flex gap-2">
                    <a href="<?php echo BASE_URL; ?>pages/export_delivery_staff.php" id="export-btn" class="btn btn-outline-success"><i class="fas fa-file-excel"></i> ส่งออก</a>
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importExcelModal"><i class="fas fa-file-import"></i> นำเข้า</a>
                    <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#staffModal" id="addStaffBtn"><i class="fas fa-user-plus"></i> เพิ่มพนักงาน</button>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="mb-0">รายชื่อพนักงานทั้งหมด (<?php echo $totalStaff; ?>)</h5>
                    <form method="GET" class="d-flex flex-wrap gap-2">
                        <div class="d-flex gap-2">
                            <input type="search" name="search" class="form-control form-control-sm" placeholder="ค้นหา..." value="<?php echo htmlspecialchars($searchTerm); ?>">
                            <select name="linked_status" class="form-select form-select-sm">
                                <option value="">สถานะเชื่อมโยง (ทั้งหมด)</option>
                                <option value="linked" <?php echo ($linkedStatus === 'linked') ? 'selected' : ''; ?>>เชื่อมโยงแล้ว</option>
                                <option value="pending" <?php echo ($linkedStatus === 'pending') ? 'selected' : ''; ?>>รอดำเนินการ</option>
                                <option value="unlinked" <?php echo ($linkedStatus === 'unlinked') ? 'selected' : ''; ?>>ยังไม่เชื่อม</option>
                            </select>
                        </div>
                        <div>
                            <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-search"></i> ค้นหา</button>
                            <?php if ($searchTerm || $linkedStatus): ?>
                                <a href="<?php echo BASE_URL; ?>pages/delivery_staff.php" class="btn btn-sm btn-outline-secondary" title="ล้างการค้นหา"><i class="fas fa-times"></i> ล้าง</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
                <div class="card-body">
                    <div class="row mb-4">
                        <div class="col-md-3 col-sm-6 mb-3"><div class="card border-left-primary shadow h-100 py-2" style="border-left: 4px solid #4e73df;"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-primary text-uppercase mb-1">พนักงานทั้งหมด</div><div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $totalStaff; ?></div></div><div class="col-auto"><i class="fas fa-users fa-2x text-gray-300"></i></div></div></div></div></div>
                        <div class="col-md-3 col-sm-6 mb-3"><div class="card border-left-success shadow h-100 py-2" style="border-left: 4px solid #1cc88a;"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-success text-uppercase mb-1">เชื่อมโยงแล้ว</div><div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $linkedCount; ?></div></div><div class="col-auto"><i class="fas fa-link fa-2x text-gray-300"></i></div></div></div></div></div>
                        <div class="col-md-3 col-sm-6 mb-3"><div class="card border-left-warning shadow h-100 py-2" style="border-left: 4px solid #f6c23e;"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-warning text-uppercase mb-1">รอดำเนินการ</div><div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $pendingCount; ?></div></div><div class="col-auto"><i class="fas fa-clock fa-2x text-gray-300"></i></div></div></div></div></div>
                        <div class="col-md-3 col-sm-6 mb-3"><div class="card border-left-danger shadow h-100 py-2" style="border-left: 4px solid #e74a3b;"><div class="card-body"><div class="row no-gutters align-items-center"><div class="col mr-2"><div class="text-xs font-weight-bold text-danger text-uppercase mb-1">ยังไม่เชื่อมโยง</div><div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $unlinkedCount; ?></div></div><div class="col-auto"><i class="fas fa-unlink fa-2x text-gray-300"></i></div></div></div></div></div>
                    </div>
                    <div class="d-flex justify-content-end align-items-center mb-3 gap-2">
                        <span class="me-2">มุมมอง:</span>
                        <button type="button" class="btn btn-outline-secondary btn-sm view-toggle" data-view="small" title="เล็ก"><i class="fas fa-th"></i></button>
                        <button type="button" class="btn btn-outline-secondary btn-sm view-toggle" data-view="medium" title="กลาง"><i class="fas fa-th-large"></i></button>
                        <button type="button" class="btn btn-outline-secondary btn-sm view-toggle" data-view="large" title="ใหญ่"><i class="fas fa-square"></i></button>
                        <button type="button" class="btn btn-outline-secondary btn-sm view-toggle" data-view="list" title="รายการ"><i class="fas fa-list"></i></button>
                    </div>
                    <?php if (empty($all_staff)): ?>
                        <div class="text-center p-5"><div class="mb-4"><i class="fas fa-users-slash fa-4x text-muted"></i></div><h4>ไม่พบข้อมูลพนักงาน</h4></div>
                    <?php else: ?>
                        <div class="staff-card-grid">
                            <?php foreach ($all_staff as $staff): ?>
                            <div class="staff-card">
                                <?php if (!empty($staff['photo'])): ?>
                                    <img src="<?php echo BASE_URL . 'uploads/delivery_staff/' . $staff['photo']; ?>" class="card-img-top" alt="<?php echo htmlspecialchars($staff['full_name']); ?>">
                                <?php else: ?>
                                    <div class="card-img-placeholder"><i class="fas fa-user"></i></div>
                                <?php endif; ?>
                                <div class="card-body">
                                    <h5 class="card-title mb-1"><?php echo htmlspecialchars($staff['full_name']); ?></h5>
                                    <?php if(!empty($staff['nickname'])): ?><div class="card-subtitle mb-2">"<?php echo htmlspecialchars($staff['nickname']); ?>"</div><?php endif; ?>
                                    <?php if(!empty($staff['staff_type'])): ?><span class="badge-staff-type"><?php echo htmlspecialchars($staff['staff_type']); ?></span><?php endif; ?>
                                    <?php
                                        $status = $staff['linked_status'] ?? 'unlinked';
                                        $statusMap = [
                                            'linked' => ['text' => 'เชื่อมโยงแล้ว', 'class' => 'bg-success'],
                                            'pending' => ['text' => 'รอดำเนินการ', 'class' => 'bg-warning text-dark'],
                                            'unlinked' => ['text' => 'ยังไม่เชื่อม', 'class' => 'bg-secondary']
                                        ];
                                        $badge = $statusMap[$status] ?? $statusMap['unlinked'];
                                    ?>
                                    <div class="mt-2"><span class="badge <?php echo $badge['class']; ?>" style="font-size:0.95em;"><i class="fas fa-link"></i> <?php echo $badge['text']; ?></span></div>
                                </div>
                                <ul class="list-group list-group-flush">
                                    <li class="list-group-item"><i class="fas fa-phone text-primary me-2"></i> <strong>เบอร์โทร:</strong> <span><?php echo htmlspecialchars($staff['phone'] ?: '-'); ?></span></li>
                                    <li class="list-group-item"><i class="fas fa-car text-success me-2"></i> <strong>ทะเบียนรถ:</strong> <span><?php echo htmlspecialchars($staff['license_plate'] ?: '-'); ?></span></li>
                                </ul>
                                <div class="card-footer">
                                    <button type="button" class="btn btn-warning edit-btn" data-id="<?php echo $staff['id']; ?>"><i class="fas fa-edit"></i> แก้ไข</button>
                                    <button type="button" class="btn btn-danger delete-btn" data-id="<?php echo $staff['id']; ?>" data-name="<?php echo htmlspecialchars($staff['full_name']); ?>"><i class="fas fa-trash-alt"></i> ลบ</button>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($totalPages > 1): ?>
            <nav class="mt-4">
                <ul class="pagination justify-content-center">
                    <?php
                    $queryParams = [];
                    if ($searchTerm) $queryParams['search'] = $searchTerm;
                    if ($linkedStatus) $queryParams['linked_status'] = $linkedStatus;
                    $queryString = !empty($queryParams) ? http_build_query($queryParams) : '';
                    $queryPrefix = !empty($queryString) ? '&' : '';
                    ?>
                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>"><a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo $queryPrefix . $queryString; ?>">ก่อนหน้า</a></li>
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>"><a class="page-link" href="?page=<?php echo $i; ?><?php echo $queryPrefix . $queryString; ?>"><?php echo $i; ?></a></li>
                    <?php endfor; ?>
                    <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>"><a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo $queryPrefix . $queryString; ?>">ถัดไป</a></li>
                </ul>
            </nav>
            <?php endif; ?>
        </main>
    </div>
    
    <!-- Add/Edit Modal -->
    <div class="modal fade" id="staffModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="staffForm" method="POST" enctype="multipart/form-data">
                    <div class="modal-header"><h5 class="modal-title" id="modalTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body">
                        <input type="hidden" name="id" id="id">
                        <div class="row">
                            <div class="col-md-6 mb-3"><label class="form-label">ชื่อ-สกุล*</label><input type="text" name="full_name" id="full_name" class="form-control" required></div>
                            <div class="col-md-6 mb-3"><label class="form-label">ชื่อเล่น</label><input type="text" name="nickname" id="nickname" class="form-control"></div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3"><label class="form-label">ประเภทพนักงาน</label><input type="text" name="staff_type" id="staff_type" class="form-control"></div>
                            <div class="col-md-6 mb-3"><label class="form-label">เบอร์โทร</label><input type="text" name="phone" id="phone" class="form-control"></div>
                        </div>
                        <div class="mb-3"><label class="form-label">ทะเบียนรถ</label><input type="text" name="license_plate" id="license_plate" class="form-control"></div>
                        <div class="mb-3"><label class="form-label">สถานะการเชื่อมโยงบัญชี (Driver)</label><input type="text" name="linked_status" id="linked_status" class="form-control" readonly tabindex="-1"></div>
                        <div class="mb-3">
                            <label class="form-label">เชื่อมโยงบัญชีผู้ใช้ (Driver)</label>
                            <select name="user_id" id="user_id" class="form-select">
                                <option value="">-- ไม่เชื่อมโยง --</option>
                                <?php foreach($availableDrivers as $driver): ?>
                                    <option value="<?php echo $driver['id']; ?>"><?php echo htmlspecialchars($driver['full_name'] . ' (' . $driver['username'] . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">รูปสายส่ง (ไฟล์รูปภาพไม่เกิน 5MB)</label>
                            <input type="file" name="photo" class="form-control" accept="image/*">
                            <input type="hidden" name="current_photo" id="current_photo">
                            <div id="photo_preview" class="mt-2"></div>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="submit" name="submit_staff_form" class="btn btn-primary" id="submitBtn">บันทึก</button></div>
                </form>
            </div>
        </div>
    </div>

    <!-- Import Excel Modal -->
    <div class="modal fade" id="importExcelModal" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="POST" action="<?php echo BASE_URL; ?>pages/import_delivery_staff.php" enctype="multipart/form-data"><div class="modal-header"><h5 class="modal-title">นำเข้าข้อมูลพนักงานจาก Excel</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="mb-3"><label class="form-label">เลือกไฟล์ Excel (.xlsx, .xls)</label><input type="file" name="excel_file" class="form-control" accept=".xlsx,.xls" required></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button><button type="submit" class="btn btn-primary">นำเข้า</button></div></form></div></div></div>
    
    <!-- Global Delete Modal (Fixed Structure) -->
    <div class="modal fade" id="deleteModalGlobal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="deleteForm" method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title">ยืนยันการลบ</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body text-start">
                        <span id="deleteModalStaffName">คุณแน่ใจหรือไม่ที่จะลบ?</span>
                    </div>
                    <div class="modal-footer">
                        <input type="hidden" name="id" id="deleteModalStaffId" value="">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" name="confirm_delete" class="btn btn-danger">ยืนยัน</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    
    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const staffModalEl = document.getElementById('staffModal');
        const staffModal = new bootstrap.Modal(staffModalEl);
        const form = document.getElementById('staffForm');
        
        const setupModal = (mode, data = {}) => {
            form.reset();
            const title = form.querySelector('#modalTitle');
            const submitBtn = form.querySelector('#submitBtn');
            const preview = form.querySelector('#photo_preview');
            preview.innerHTML = '';
            
            if(mode === 'add') {
                title.textContent = 'เพิ่มพนักงาน';
                submitBtn.textContent = 'บันทึก';
                form.elements.id.value = '';
                form.elements.user_id.value = '';
                form.elements.linked_status.value = 'unlinked';
            } else { // edit mode
                title.textContent = 'แก้ไขข้อมูลพนักงาน';
                submitBtn.textContent = 'อัปเดต';
                for (const key in data) {
                    if (key === 'photo') continue; // Skip file input
                    if (form.elements[key]) {
                        form.elements[key].value = data[key];
                    }
                }
                form.elements.current_photo.value = data.photo || '';
                if(data.photo) {
                    preview.innerHTML = `<img src="<?php echo BASE_URL; ?>uploads/delivery_staff/${data.photo}" style="max-height: 150px;" class="img-thumbnail">`;
                }
                form.elements.user_id.value = data.user_id || '';
                form.elements.linked_status.value = data.linked_status || 'unlinked';
            }
        };

        document.getElementById('addStaffBtn').addEventListener('click', () => {
            setupModal('add');
        });

        document.querySelectorAll('.edit-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const staffId = btn.dataset.id;
                fetch(`<?php echo BASE_URL; ?>api/get_delivery_staff.php?id=${staffId}`)
                    .then(res => res.ok ? res.json() : Promise.reject(res))
                    .then(data => {
                        setupModal('edit', data);
                        staffModal.show();
                    }).catch(err => console.error('Fetch Error:', err));
            });
        });
        
        <?php if($showModalOnError): ?>
            const oldData = <?php echo json_encode($form_values); ?>;
            setupModal(oldData.id ? 'edit' : 'add', oldData);
            staffModal.show();
        <?php endif; ?>

        // Delete modal logic
        const deleteModalEl = document.getElementById('deleteModalGlobal');
        const deleteForm = document.getElementById('deleteForm');
        
        document.querySelectorAll('.delete-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                deleteForm.elements.id.value = this.dataset.id;
                document.getElementById('deleteModalStaffName').textContent = `คุณแน่ใจหรือไม่ที่จะลบ "${this.dataset.name}"?`;
                const deleteModal = new bootstrap.Modal(deleteModalEl);
                deleteModal.show();
            });
        });
    });

    // View toggle logic
    const viewBtns = document.querySelectorAll('.view-toggle');
    const mainContent = document.querySelector('.main-content-wrapper');
    let currentView = localStorage.getItem('staffViewMode') || 'medium';
    function setViewMode(mode) {
        mainContent.classList.remove('view-small', 'view-medium', 'view-large', 'view-list');
        mainContent.classList.add('view-' + mode);
        viewBtns.forEach(btn => btn.classList.remove('active'));
        document.querySelector(`.view-toggle[data-view="${mode}"]`).classList.add('active');
        localStorage.setItem('staffViewMode', mode);
    }
    viewBtns.forEach(btn => {
        btn.addEventListener('click', () => setViewMode(btn.dataset.view));
    });
    setViewMode(currentView);
    </script>
</body>
</html>
