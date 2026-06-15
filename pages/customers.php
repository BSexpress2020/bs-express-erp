<?php
// It's crucial to include the Composer autoloader to use PhpSpreadsheet
require_once __DIR__ . '/../vendor/autoload.php'; 
require_once __DIR__ . '/../includes/functions.php';

requireLogin();
$currentUser = getCurrentUser();
$customerManager = new CustomerManager();

// --- Flash Message Handling ---
$form_message = $_SESSION['form_message_customer'] ?? '';
$form_error = $_SESSION['form_error_customer'] ?? '';
unset($_SESSION['form_message_customer'], $_SESSION['form_error_customer']);


// Handle customer deletion
if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id']) && isset($_POST['confirm_delete'])) {
    if ($customerManager->deleteCustomer((int)$_GET['id'])) {
        $_SESSION['form_message_customer'] = 'ลบข้อมูลลูกค้าสำเร็จ';
    } else {
        $_SESSION['form_error_customer'] = 'เกิดข้อผิดพลาดในการลบข้อมูลลูกค้า';
    }
    redirect(BASE_URL . 'pages/customers.php');
}

/* --- Handle Excel Import --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_customers'])) {
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] == UPLOAD_ERR_OK) {
        $file_tmp_path = $_FILES['excel_file']['tmp_name'];
        $pdo = Database::getInstance()->getConnection(); // Get PDO instance
        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file_tmp_path);
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestRow();
            
            $pdo->beginTransaction();
            $importedCount = 0;
            for ($row = 2; $row <= $highestRow; $row++) {
                $branch_name = $sheet->getCell('C' . $row)->getValue();
                if (empty($branch_name)) continue;

                $branch_code = $sheet->getCell('B' . $row)->getValue();
                $existingCustomer = $branch_code ? $customerManager->getCustomerByBranchCode($branch_code) : null;
                $customerId = $existingCustomer['id'] ?? null;
                
                $customerData = [
                    'branch_code' => $branch_code,
                    'branch_name' => $branch_name,
                    'customer_group' => $sheet->getCell('D' . $row)->getValue(),
                    'contact_name' => $sheet->getCell('E' . $row)->getValue(),
                    'phone' => $sheet->getCell('F' . $row)->getValue(),
                    'franchise_package' => $sheet->getCell('G' . $row)->getValue(),
                    'referrer_channel' => $sheet->getCell('H' . $row)->getValue(),
                    'caretaker' => $sheet->getCell('I' . $row)->getValue(),
                    'details' => $sheet->getCell('J' . $row)->getValue(),
                ];
                
                $customerId = $customerManager->saveCustomer($customerData, $customerId, $currentUser['id']);
                
                $locationData = [
                    'customer_id' => $customerId,
                    'location_name' => $sheet->getCell('K' . $row)->getValue(),
                    'address' => $sheet->getCell('L' . $row)->getValue(),
                    'location_link' => $sheet->getCell('M' . $row)->getValue(),
                    'coordinates' => $sheet->getCell('N' . $row)->getValue(),
                    'is_primary' => (int)$sheet->getCell('O' . $row)->getValue(),
                ];

                if(!empty($locationData['address'])) {
                    // Use the manager for consistency and better error handling
                    $customerManager->saveLocation($locationData);
                }
                $importedCount++;
            }
            $pdo->commit();
            $_SESSION['form_message_customer'] = "นำเข้าข้อมูลสำเร็จ: {$importedCount} แถว";
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['form_error_customer'] = 'เกิดข้อผิดพลาดในการนำเข้า: ' . $e->getMessage();
        }
    } else { $_SESSION['form_error_customer'] = 'ไม่พบไฟล์หรือเกิดข้อผิดพลาดในการอัปโหลด'; }
    redirect(BASE_URL . 'pages/customers.php');
}

// --- Filter Handling ---
$filters = [
    'search' => sanitize($_GET['search'] ?? ''),
    'customer_group' => sanitize($_GET['customer_group'] ?? 'all'), // Added customer group filter
    'sort_by' => sanitize($_GET['sort_by'] ?? 'id'),
    'sort_order' => sanitize($_GET['sort_order'] ?? 'DESC'),
];

// --- Data Fetching with Filters ---
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 15;
// Assuming getAllCustomers is updated to accept the whole filters array
$data = $customerManager->getAllCustomers($filters, $page, $limit);

$customers = $data['customers'];
$totalCustomers = $data['total'];
$totalPages = ceil($totalCustomers / $limit);
$page_title = "ข้อมูลลูกค้า";

// --- Pagination Renderer Function ---
function renderPagination($currentPage, $totalPages, $filters) {
    if ($totalPages <= 1) {
        return;
    }

    echo '<nav><ul class="pagination justify-content-center">';

    // Previous button
    $queryParams = $filters;
    $queryParams['page'] = $currentPage - 1;
    $prevLink = '?' . http_build_query($queryParams);
    $prevDisabled = ($currentPage <= 1) ? 'disabled' : '';
    echo "<li class=\"page-item {$prevDisabled}\"><a class=\"page-link\" href=\"{$prevLink}\">ก่อนหน้า</a></li>";

    // Page numbers logic
    $window = 2; // Number of links to show around the current page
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
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        .actions .btn { margin-right: 5px; }
        #viewCustomerModalBody h5 { font-weight: 600; color: #0d6efd; margin-top: 1rem; border-bottom: 1px solid #eee; padding-bottom: 0.5rem;}
        #viewCustomerModalBody p, #viewCustomerModalBody .list-group-item { margin-bottom: 0.5rem; }
        #viewCustomerModalBody p strong { min-width: 120px; display: inline-block;}
        .location-form-group .btn-close { transform: scale(0.7); }
        .modal-body {max-height: calc(100vh - 200px); overflow-y: auto;}
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-id-card-alt"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <div class="btn-toolbar mb-2 mb-md-0">
                    <div class="btn-group me-2">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#importModal">
                            <i class="fas fa-file-import"></i> นำเข้า
                        </button>
                        <!-- เพิ่ม id="export-button" ที่ปุ่มส่งออก -->
                        <a href="<?php echo BASE_URL; ?>actions/export_customers.php" id="export-button" class="btn btn-info">
                            <i class="fas fa-file-export"></i> ส่งออก
                        </a>
                    </div>
                    <button type="button" class="btn btn-success" id="addCustomerBtn" data-bs-toggle="modal" data-bs-target="#customerModal">
                        <i class="fas fa-user-plus"></i> เพิ่มลูกค้า
                    </button>
                </div>
            </div>

            <!-- NEW: Improved Filter Form Card -->
            <div class="card mb-3">
                <div class="card-body">
                    <form method="GET" class="row g-3 align-items-end">
                        <div class="col-md-5">
                            <label for="search" class="form-label">ค้นหา</label>
                            <input type="search" name="search" id="search" class="form-control" 
                                   placeholder="ค้นหาจากรหัสสาขา, ชื่อสาขา/ลูกค้า, ผู้ติดต่อ..." 
                                   value="<?php echo htmlspecialchars($filters['search']); ?>">
                        </div>
                        <div class="col-md-2">
                            <label for="customer_group" class="form-label">กลุ่มลูกค้า</label>
                            <select name="customer_group" id="customer_group" class="form-select">
                                <option value="all">ทั้งหมด</option>
                                <?php
                                $groups = ['CALLIN', 'Drop Point', 'GOSHIP', 'ONLINE', 'RC งานเข้ารับ', 'Sale Driver', 'TELESALE', 'WAREHOUSE (WH)', 'สาขาใต้ทางด่วน'];
                                foreach ($groups as $group) {
                                    $selected = ($filters['customer_group'] == $group) ? 'selected' : '';
                                    echo "<option value='" . htmlspecialchars($group) . "' {$selected}>" . htmlspecialchars($group) . "</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="sort_by" class="form-label">จัดเรียงตาม</label>
                            <select name="sort_by" id="sort_by" class="form-select">
                                <option value="id" <?php if ($filters['sort_by'] == 'id') echo 'selected'; ?>>ID</option>
                                <option value="branch_code" <?php if ($filters['sort_by'] == 'branch_code') echo 'selected'; ?>>รหัสสาขา</option>
                                <option value="branch_name" <?php if ($filters['sort_by'] == 'branch_name') echo 'selected'; ?>>ชื่อสาขา/ลูกค้า</option>
                                <option value="contact_name" <?php if ($filters['sort_by'] == 'contact_name') echo 'selected'; ?>>ผู้ติดต่อ</option>
                                <!-- เพิ่ม option วันที่สร้าง ถ้าต้องการให้ sort ได้ -->
                                <option value="created_at" <?php if ($filters['sort_by'] == 'created_at') echo 'selected'; ?>>วันที่สร้าง</option>
                            </select>
                        </div>
                        <div class="col-md-1">
                            <label for="sort_order" class="form-label">ลำดับ</label>
                            <select name="sort_order" id="sort_order" class="form-select">
                                <option value="DESC" <?php if ($filters['sort_order'] == 'DESC') echo 'selected'; ?>>มากไปน้อย</option>
                                <option value="ASC" <?php if ($filters['sort_order'] == 'ASC') echo 'selected'; ?>>น้อยไปมาก</option>
                            </select>
                        </div>
                        <div class="col-md-2 d-grid">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> กรองข้อมูล</button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-body p-0">
                    <div class="table-responsive" id="customerTable">
                        <table class="table table-striped table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>ID</th>
                                    <th>รหัสสาขา</th>
                                    <th>ชื่อสาขา/ลูกค้า</th>
                                    <th>ผู้ติดต่อหลัก</th>
                                    <th>เบอร์โทรหลัก</th>
                                    <th>กลุ่ม</th>
                                    <th>ที่อยู่</th>
                                    <th></th>วันที่สร้าง</th> <!-- MOD: ADDED HEADER -->
                                    <th>ดำเนินการ</th>
                                </tr>
                            </thead>
<tbody>
    <?php if (empty($customers)): ?>
        <!-- MOD: UPDATED COLSPAN -->
        <tr><td colspan="9" class="text-center p-4">ไม่มีข้อมูลลูกค้า</td></tr>
    <?php else: ?>
        <?php foreach ($customers as $customer): ?>
            <tr>
                <td><?php echo htmlspecialchars($customer['id'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($customer['branch_code'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($customer['branch_name'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($customer['contact_name'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($customer['phone'] ?? ''); ?></td>
                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($customer['customer_group'] ?? ''); ?></span></td>
                <td>
                    <?php
                    // แสดงข้อมูลที่อยู่แบบสรุป
                    $locationCount = $customer['location_count'] ?? 0;
                    $primaryProvince = $customer['primary_province'] ?? '';
                    
                    if ($locationCount > 0) {
                        $locationText = $locationCount . ' จุด';
                        if ($primaryProvince) {
                            $locationText .= ' (' . $primaryProvince . ')';
                        }
                        echo "<small class=\"text-muted\">{$locationText}</small>";
                    } else {
                        echo "<small class=\"text-muted\">-</small>";
                    }
                    ?>
                </td>
                <!-- MOD: ADDED DATE CELL -->
                <td class="text-nowrap">
                    <?php 
                    if (!empty($customer['created_at'])) {
                        try {
                            $date = new DateTime($customer['created_at']);
                            echo $date->format('d/m/Y'); // Format: DD/MM/YYYY
                        } catch (Exception $e) {
                            // Fallback for invalid date format
                            echo htmlspecialchars(substr($customer['created_at'], 0, 10)); 
                        }
                    } else {
                        echo '-'; // Show dash if no date
                    }
                    ?>
                </td>
                <td class="actions text-nowrap">
                    <!-- === MODIFICATION START === -->
                    <!-- 1. New Button to Full Details Page -->
                    <a href="<?php echo BASE_URL; ?>pages/customer_details.php?id=<?php echo $customer['id']; ?>" class="btn btn-sm btn-success" title="ดูโปรไฟล์ลูกค้า (CRM)">
                        <i class="fas fa-user-circle"></i>
                    </a>
                    
                    <!-- 2. Edit Button changed to a link (assumes 'edit_customer.php' exists) -->
                    <a href="<?php echo BASE_URL; ?>pages/edit_customer.php?id=<?php echo $customer['id']; ?>" class="btn btn-sm btn-warning" title="แก้ไข (หน้าเต็ม)">
                        <i class="fas fa-edit"></i>
                    </a>

                    <!-- 3. Quick View Modal Button (Kept as is) -->
                    <button type="button" class="btn btn-sm btn-info view-btn" title="ดูรายละเอียด (ด่วน)" data-customer-id="<?php echo $customer['id']; ?>" data-bs-toggle="modal" data-bs-target="#viewCustomerModal">
                        <i class="fas fa-eye"></i>
                    </button>
                    
                    <!-- 4. Delete Button (Kept as is) -->
                    <button type="button" class="btn btn-sm btn-danger" title="ลบ" data-bs-toggle="modal" data-bs-target="#deleteModal<?php echo $customer['id']; ?>">
                        <i class="fas fa-trash-alt"></i>
                    </button>
                    <!-- === MODIFICATION END === -->
                </td>
            </tr>
            <div class="modal fade" id="deleteModal<?php echo $customer['id']; ?>" tabindex="-1" aria-labelledby="deleteModalLabel<?php echo $customer['id']; ?>" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="deleteModalLabel<?php echo $customer['id']; ?>">ยืนยันการลบ</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            คุณแน่ใจหรือไม่ที่จะลบข้อมูลลูกค้า "<?php echo htmlspecialchars($customer['branch_name']); ?>"?
                        </div>
                        <div class="modal-footer">
                            <form method="POST" action="?action=delete&id=<?php echo $customer['id']; ?>">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                                <button type="submit" name="confirm_delete" class="btn btn-danger">ยืนยันลบ</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="mt-4">
                <?php renderPagination($page, $totalPages, $filters); ?>
            </div>
            
        </main>
    </div>

    <!-- Modals etc. remain the same -->
    <!-- Import Modal -->
    <div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" method="POST" enctype="multipart/form-data">
                    <div class="modal-header">
                        <h5 class="modal-title" id="importModalLabel">นำเข้าข้อมูลลูกค้าจาก Excel</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>อัปโหลดไฟล์ <code>.xlsx</code> ตามรูปแบบที่ได้จากการส่งออก</p>
                        <small class="text-muted">คอลัมน์ที่จำเป็น: <code>branch_name</code></small>
                        <hr>
                        <div class="mb-3">
                            <label for="excel_file" class="form-label">เลือกไฟล์ Excel (.xlsx)</label>
                            <input class="form-control" type="file" name="excel_file" id="excel_file" accept=".xlsx" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" name="import_customers" class="btn btn-primary">นำเข้าข้อมูล</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add/Edit Customer Modal (for Add new) -->
    <div class="modal fade" id="customerModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <form id="customerForm">
                    <div class="modal-header">
                        <h5 class="modal-title" id="customerModalLabel"></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="id" id="customer_id">
                        <h6><i class="fas fa-user-circle"></i> ข้อมูลหลักลูกค้า</h6>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">ชื่อสาขา/ลูกค้า*</label>
                                <input type="text" name="branch_name" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">รหัสสาขา</label>
                                <input type="text" name="branch_code" class="form-control">
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">ผู้ติดต่อหลัก</label>
                                <input type="text" name="contact_name" class="form-control">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">เบอร์โทรหลัก</label>
                                <input type="text" name="phone" class="form-control">
                            </div>
                        </div>
                        <!-- MODIFICATION START: Added Email and Tax ID fields -->
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">อีเมล</label>
                                <input type="email" name="email" class="form-control" placeholder="example@email.com">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">เลขประจำตัวผู้เสียภาษี</label>
                                <input type="text" name="tax_id" class="form-control">
                            </div>
                        </div>
                        <!-- MODIFICATION END -->
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">แพ็กเกจ</label>
                                <input type="text" name="franchise_package" class="form-control">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">ช่องทางที่รู้จัก</label>
                                <input type="text" name="referrer_channel" class="form-control">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">กลุ่มลูกค้า</label>
                                <select name="customer_group" class="form-select">
                                    <option value="">-- กรุณาเลือก --</option>
                                    <?php
                                    // $groups is already defined above
                                    foreach ($groups as $group) {
                                        echo "<option value='{$group}'>" . htmlspecialchars($group) . "</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">ผู้ดูแล</label>
                                <input type="text" name="caretaker" class="form-control">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">รายละเอียด</label>
                            <textarea name="details" class="form-control" rows="2"></textarea>
                        </div>
                        <hr>
                        <h6><i class="fas fa-map-marker-alt"></i> จุดเข้ารับ (สามารถเพิ่มได้หลายจุด)</h6>
                        <div id="locationsContainer"></div>
                        <button type="button" class="btn btn-outline-success btn-sm mt-2" id="addLocationBtn"><i class="fas fa-plus"></i> เพิ่มจุดเข้ารับ</button>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" class="btn btn-primary" id="saveCustomerBtn">
                            <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true" style="display: none;"></span>
                            บันทึกข้อมูลทั้งหมด
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- View Customer Modal -->
    <div class="modal fade" id="viewCustomerModal" tabindex="-1" aria-labelledby="viewCustomerModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="viewCustomerModalLabel"><i class="fas fa-user-tag"></i> รายละเอียดลูกค้า</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="viewCustomerModalBody">
                    <div class="text-center p-4">
                        <div class="spinner-border" role="status"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    <!-- 1. jQuery must be included first -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    
    <!-- 2. Then Bootstrap and Toastr -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        toastr.options = { "closeButton": true, "progressBar": true, "positionClass": "toast-top-right" };

        <?php if (!empty($form_message)): ?>
            toastr.success('<?php echo addslashes($form_message); ?>');
        <?php endif; ?>
        <?php if (!empty($form_error)): ?>
            toastr.error('<?php echo addslashes($form_error); ?>');
        <?php endif; ?>

        const customerModal = new bootstrap.Modal(document.getElementById('customerModal'), { backdrop: 'static' });
        const viewModal = new bootstrap.Modal(document.getElementById('viewCustomerModal'));

        const modalForm = document.getElementById('customerForm');
        const locationsContainer = document.getElementById('locationsContainer');
        const addLocationBtn = document.getElementById('addLocationBtn');
        let locationCounter = 0;

        // --- START: MODIFIED CODE FOR BRANCH CODE GENERATION ---
        const groupSelectInModal = modalForm.querySelector('select[name="customer_group"]');
        
        groupSelectInModal.addEventListener('change', function() {
            const customerIdInput = modalForm.querySelector('#customer_id');
            const branchCodeInput = modalForm.querySelector('input[name="branch_code"]');
            const selectedGroup = this.value;

            if (!customerIdInput.value) {
                if (selectedGroup === 'RC งานเข้ารับ') {
                    branchCodeInput.value = 'กำลังค้นหารหัส...';
                    branchCodeInput.disabled = true;

                    fetch('<?php echo BASE_URL; ?>api/get_next_rc_code.php')
                        .then(response => {
                            if (!response.ok) throw new Error('Network response was not ok');
                            return response.json();
                        })
                        .then(data => {
                            if (data.success) branchCodeInput.value = data.next_code;
                            else {
                                branchCodeInput.value = 'เกิดข้อผิดพลาด';
                                toastr.error(data.error || 'ไม่สามารถสร้างรหัสสาขาได้');
                            }
                        })
                        .catch(error => {
                            console.error('Error fetching next RC code:', error);
                            branchCodeInput.value = 'เกิดข้อผิดพลาด';
                            toastr.error('ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์เพื่อสร้างรหัสได้');
                        })
                        .finally(() => {
                            branchCodeInput.disabled = false;
                        });
                } else {
                    branchCodeInput.value = '';
                }
            }
        });
        // --- END: MODIFIED CODE ---

        function createLocationForm(location = {}) {
            const locationId = location.id || `new_${locationCounter++}`;
            const isChecked = location.is_primary == 1 ? 'checked' : '';
            const radioGroupName = `is_primary_radio`;

            const formHtml = `
                <div class="location-form-group card bg-light mb-3" data-location-id="${locationId}">
                    <div class="card-body pb-2">
                        <button type="button" class="btn-close float-end remove-location-btn" title="ลบจุดนี้"></button>
                        <div class="row align-items-center">
                            <div class="col-md-7 mb-2">
                                <label class="form-label">ชื่อเรียกจุด</label>
                                <input type="text" class="form-control form-control-sm location-field" data-field="location_name" value="${location.location_name || ''}">
                            </div>
                            <div class="col-md-5 mb-2">
                                <div class="form-check form-switch pt-4">
                                    <input class="form-check-input location-field" type="radio" name="${radioGroupName}" data-field="is_primary" value="${locationId}" ${isChecked}>
                                    <label class="form-check-label">ตั้งเป็นที่อยู่หลัก</label>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-7 mb-2">
                                <label class="form-label">ผู้ติดต่อ ณ จุดนี้</label>
                                <input type="text" class="form-control form-control-sm location-field" data-field="location_contact_name" value="${location.location_contact_name || ''}">
                            </div>
                            <div class="col-md-5 mb-2">
                                <label class="form-label">เบอร์โทร</label>
                                <input type="text" class="form-control form-control-sm location-field" data-field="location_phone" value="${location.location_phone || ''}">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label">ที่อยู่*</label>
                            <textarea class="form-control form-control-sm location-field" data-field="address" rows="2" required>${location.address || ''}</textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-3 mb-2">
                                <label class="form-label">ตำบล</label>
                                <select class="form-select form-select-sm location-field" data-field="subdistrict">
                                    <option value="">เลือกตำบล</option>
                                </select>
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="form-label">อำเภอ</label>
                                <select class="form-select form-select-sm location-field" data-field="district">
                                    <option value="">เลือกอำเภอ</option>
                                </select>
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="form-label">จังหวัด</label>
                                <select class="form-select form-select-sm location-field" data-field="province">
                                    <option value="">เลือกจังหวัด</option>
                                </select>
                            </div>
                            <div class="col-md-3 mb-2">
                                <label class="form-label">รหัสไปรษณีย์</label>
                                <input type="text" class="form-control form-control-sm location-field" data-field="postal_code" value="${location.postal_code || ''}" readonly>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-2">
                                <label class="form-label">พิกัด (Lat,Lng)</label>
                                <input type="text" class="form-control form-control-sm location-field" data-field="coordinates" value="${location.coordinates || ''}">
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label">ลิงก์ Location</label>
                                <input type="url" class="form-control form-control-sm location-field" data-field="location_link" value="${location.location_link || ''}">
                            </div>
                        </div>
                    </div>
                </div>`;
            locationsContainer.insertAdjacentHTML('beforeend', formHtml);
            const newForm = locationsContainer.lastElementChild;
            loadProvinces(newForm);
        }

        addLocationBtn.addEventListener('click', () => createLocationForm());

        locationsContainer.addEventListener('click', e => {
            if (e.target.classList.contains('remove-location-btn')) {
                const formGroup = e.target.closest('.location-form-group');
                const locationId = formGroup.dataset.locationId;
                if (confirm('คุณต้องการลบจุดเข้ารับนี้ใช่หรือไม่?')) {
                    if (String(locationId).startsWith('new_') || !locationId) {
                        formGroup.remove();
                    } else {
                        fetch(`<?php echo BASE_URL; ?>api/customer_locations.php?id=${locationId}`, {
                            method: 'DELETE',
                            headers: { 'Content-Type': 'application/json' }
                        })
                        .then(res => res.json())
                        .then(result => {
                            if (result.success) {
                                toastr.success('ลบจุดเข้ารับสำเร็จ');
                                formGroup.remove();
                            } else {
                                toastr.error('ไม่สามารถลบข้อมูลได้: ' + (result.error || ''));
                            }
                        });
                    }
                }
            }
        });

        // This function now only sets up the "Add" modal
        function setupAddModal(data = {}) {
            modalForm.reset();
            locationsContainer.innerHTML = '';
            locationCounter = 0;
            document.getElementById('customerModalLabel').textContent = 'เพิ่มลูกค้าใหม่';
            
            createLocationForm({ is_primary: 1 });
            customerModal.show();
        }

        document.getElementById('addCustomerBtn').addEventListener('click', () => setupAddModal());

        document.getElementById('customerTable').addEventListener('click', e => {
            // === MODIFICATION START ===
            // The 'edit-btn' listener is REMOVED
            // because the edit button is now a direct link.
            // === MODIFICATION END ===

            // This 'view-btn' listener for the modal remains unchanged
            const viewBtn = e.target.closest('.view-btn');
            if (viewBtn) {
                const customerId = viewBtn.dataset.customerId;
                const viewModalBody = document.getElementById('viewCustomerModalBody');
                viewModalBody.innerHTML = `<div class="text-center p-5"><div class="spinner-border text-primary" role="status"></div></div>`;
                viewModal.show();

                fetch(`<?php echo BASE_URL; ?>api/get_customer.php?id=${customerId}`)
                    .then(res => res.ok ? res.json() : Promise.reject(new Error('ไม่สามารถดึงข้อมูลได้')))
                    .then(data => {
                        if (!data) {
                            viewModalBody.innerHTML = '<p class="text-danger text-center">ไม่พบข้อมูลลูกค้า</p>';
                            return;
                        }

                        let locationsHtml = '<p><em>ยังไม่มีการเพิ่มจุดเข้ารับ</em></p>';
                        if (data.locations && data.locations.length > 0) {
                            locationsHtml = '<ul class="list-group">';
                            data.locations.forEach(loc => {
                                const primaryBadge = loc.is_primary == 1 ? '<span class="badge bg-success ms-2">ที่อยู่หลัก</span>' : '';
                                let contactInfo = '';
                                if (loc.location_contact_name || loc.location_phone) {
                                    contactInfo = `<p class="mb-1 text-muted small"><i class="fas fa-user fa-fw"></i> ${loc.location_contact_name || ''} <i class="fas fa-phone fa-fw ms-2"></i> ${loc.location_phone || ''}</p>`;
                                }
                                locationsHtml += `
                                    <li class="list-group-item">
                                        <div class="d-flex w-100 justify-content-between">
                                            <h6 class="mb-1">${loc.location_name || '<i>(ไม่มีชื่อเรียก)</i>'}</h6>
                                            ${primaryBadge}
                                        </div>
                                        <p class="mb-1">${loc.address ? loc.address.replace(/<br\s*\/?>/g, ', ') : '-'}</p>
                                        <p class="mb-1 small text-muted">${loc.subdistrict ? 'ตำบล ' + loc.subdistrict + ' ' : ''}${loc.district ? 'อำเภอ ' + loc.district + ' ' : ''}${loc.province ? 'จังหวัด ' + loc.province + ' ' : ''}${loc.postal_code ? 'รหัสไปรษณีย์ ' + loc.postal_code : ''}</p>
                                        ${contactInfo}
                                        <small class="text-muted">
                                            <strong>พิกัด:</strong> ${loc.coordinates || '-'} |
                                            <strong>ลิงก์:</strong> ${loc.location_link ? `<a href="${loc.location_link}" target="_blank">เปิดแผนที่</a>` : '-'}
                                        </small>
                                    </li>`;
                            });
                            locationsHtml += '</ul>';
                        }

                        // --- MOD: Format created_at date for modal ---
                        let formattedCreatedAt = '-';
                        if (data.created_at) {
                            try {
                                const date = new Date(data.created_at);
                                const d = date.getDate().toString().padStart(2, '0');
                                const m = (date.getMonth() + 1).toString().padStart(2, '0'); // Month is 0-indexed
                                const y = date.getFullYear();
                                formattedCreatedAt = `${d}/${m}/${y}`;
                            } catch (e) {
                                formattedCreatedAt = data.created_at.substring(0, 10); // Fallback
                            }
                        }

                        const detailsHtml = `
                            <div class="row">
                                <div class="col-md-6">
                                    <h5><i class="fas fa-user-tie text-primary"></i> ข้อมูลลูกค้า</h5>
                                    <p><strong>ชื่อสาขา/ลูกค้า:</strong> ${data.branch_name || '-'}</p>
                                    <p><strong>รหัสสาขา:</strong> ${data.branch_code || '-'}</p>
                                    <p><strong>กลุ่ม:</strong> ${data.customer_group || '-'}</p>
                                    <p><strong>ผู้ติดต่อหลัก:</strong> ${data.contact_name || '-'}</p>
                                    <p><strong>เบอร์โทรหลัก:</strong> ${data.phone || '-'}</p>
                                    <p><strong>อีเมล:</strong> ${data.email || '-'}</p>
                                    <p><strong>เลขผู้เสียภาษี:</strong> ${data.tax_id || '-'}</p>
                                    <!-- MOD: ADDED DATE -->
                                    <p><strong>วันที่สร้าง:</strong> ${formattedCreatedAt}</p> 
                                </div>
                                <div class="col-md-6">
                                    <h5><i class="fas fa-info-circle text-info"></i> ข้อมูลเพิ่มเติม</h5>
                                    <p><strong>ผู้ดูแล:</strong> ${data.caretaker || '-'}</p>
                                    <p><strong>แพ็กเกจ:</strong> ${data.franchise_package || '-'}</p>
                                    <p><strong>ช่องทางที่รู้จัก:</strong> ${data.referrer_channel || '-'}</p>
                                </div>
                            </div>
                            <hr>
                            <h5><i class="fas fa-comment-alt text-muted"></i> รายละเอียด/หมายเหตุ</h5>
                            <div class="bg-light p-2 rounded text-break">${data.details ? data.details.replace(/\n/g, '<br>') : '<em>ไม่มี</em>'}</div>
                            <hr>
                            <h5><i class="fas fa-map-marker-alt text-success"></i> รายการจุดเข้ารับ (${data.locations ? data.locations.length : 0})</h5>
                            ${locationsHtml}
                        `;
                        viewModalBody.innerHTML = detailsHtml;
                    })
                    .catch(err => {
                        console.error('View Customer Error:', err);
                        viewModalBody.innerHTML = `<p class="text-danger text-center p-4">${err.message}</p>`;
                    });
            }
        });

        modalForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const saveBtn = document.getElementById('saveCustomerBtn');
            const spinner = saveBtn.querySelector('.spinner-border');
            saveBtn.disabled = true;
            spinner.style.display = 'inline-block';

            try {
                const formData = new FormData(modalForm);
                const customerData = {};
                formData.forEach((value, key) => {
                    customerData[key] = value;
                });
                
                const locations = [];
                const locationForms = locationsContainer.querySelectorAll('.location-form-group');
                let primaryLocationId = locationsContainer.querySelector('input[name="is_primary_radio"]:checked')?.value || null;

                locationForms.forEach(formGroup => {
                    const locationId = formGroup.dataset.locationId;
                    const locationData = {
                        id: locationId.startsWith('new_') ? null : locationId,
                        is_primary: (primaryLocationId && locationId === primaryLocationId) ? 1 : 0
                    };
                    formGroup.querySelectorAll('.location-field').forEach(field => {
                        if (field.type !== 'radio') {
                            locationData[field.dataset.field] = field.value;
                        }
                    });
                    if (locationData.address && locationData.address.trim()) {
                        locations.push(locationData);
                    }
                });
                
                if (!primaryLocationId && locations.length > 0) {
                    locations[0].is_primary = 1;
                }

                const payload = {
                    customer: customerData,
                    locations: locations
                };

                const response = await fetch('<?php echo BASE_URL; ?>api/save_customer_with_locations.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify(payload)
                });

                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.error || 'เกิดข้อผิดพลาดในการบันทึกข้อมูล');
                }
                
                toastr.success('บันทึกข้อมูลทั้งหมดสำเร็จ!');
                setTimeout(() => window.location.reload(), 1500);

            } catch (error) {
                console.error('Save Error:', error);
                toastr.error('เกิดข้อผิดพลาดในการบันทึก: ' + error.message);
            } finally {
                saveBtn.disabled = false;
                spinner.style.display = 'none';
            }
        });

        // --- START: Export with Filters ---
        // ใช้ jQuery เนื่องจากมีอยู่ในโปรเจคแล้ว
        $('#export-button').on('click', function(e) {
            e.preventDefault(); // หยุดการทำงานของลิงก์ปกติ

            // ดึงค่าจากฟอร์มกรองข้อมูลทั้งหมด
            var searchValue = $('#search').val();
            var groupValue = $('#customer_group').val();
            var sortByValue = $('#sort_by').val();
            var sortOrderValue = $('#sort_order').val();

            // สร้าง URL สำหรับดาวน์โหลดพร้อมกับพารามิเตอร์
            var baseUrl = $(this).attr('href');
            var params = {
                search: searchValue,
                customer_group: groupValue,
                sort_by: sortByValue,
                sort_order: sortOrderValue
            };
            var queryParams = $.param(params);

            // สั่งให้เบราว์เซอร์ไปที่ URL ใหม่เพื่อเริ่มดาวน์โหลด
            window.location.href = baseUrl + '?' + queryParams;
        });
        // --- END: Export with Filters ---

        // Address dropdown functions
        function loadProvinces(container) {
            const select = container.querySelector('[data-field="province"]');
            if (!select) return;
            fetch('<?php echo BASE_URL; ?>api/get_provinces.php')
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        select.innerHTML = '<option value="">เลือกจังหวัด</option>';
                        data.data.forEach(prov => {
                            const option = document.createElement('option');
                            option.value = prov.name;
                            option.textContent = prov.name;
                            select.appendChild(option);
                        });
                    }
                });
        }

        function loadDistricts(container, province) {
            if (!province) return;
            const select = container.querySelector('[data-field="district"]');
            fetch(`<?php echo BASE_URL; ?>api/get_districts.php?province=${encodeURIComponent(province)}`)
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        select.innerHTML = '<option value="">เลือกอำเภอ</option>';
                        data.data.forEach(dist => {
                            const option = document.createElement('option');
                            option.value = dist.name;
                            option.textContent = dist.name;
                            select.appendChild(option);
                        });
                    }
                });
        }

        function loadSubdistricts(container, district) {
            if (!district) return;
            const select = container.querySelector('[data-field="subdistrict"]');
            fetch(`<?php echo BASE_URL; ?>api/get_subdistricts.php?district=${encodeURIComponent(district)}`)
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        select.innerHTML = '<option value="">เลือกตำบล</option>';
                        data.data.forEach(sub => {
                            const option = document.createElement('option');
                            option.value = sub.name;
                            option.textContent = sub.name;
                            option.dataset.postal = sub.postal_code || '';
                            select.appendChild(option);
                        });
                    }
                });
        }

        // Event listeners for cascading dropdowns
        locationsContainer.addEventListener('change', e => {
            const container = e.target.closest('.location-form-group');
            if (e.target.matches('[data-field="province"]')) {
                const province = e.target.value;
                loadDistricts(container, province);
                // Reset subdistrict and postal
                container.querySelector('[data-field="subdistrict"]').innerHTML = '<option value="">เลือกตำบล</option>';
                container.querySelector('[data-field="postal_code"]').value = '';
            } else if (e.target.matches('[data-field="district"]')) {
                const district = e.target.value;
                loadSubdistricts(container, district);
                // Reset postal
                container.querySelector('[data-field="postal_code"]').value = '';
            } else if (e.target.matches('[data-field="subdistrict"]')) {
                const selectedOption = e.target.selectedOptions[0];
                const postal = selectedOption ? selectedOption.dataset.postal : '';
                container.querySelector('[data-field="postal_code"]').value = postal;
            }
        });

    });
    </script>
</body>
</html>
