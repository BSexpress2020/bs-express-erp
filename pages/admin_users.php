<?php
// Load Composer's autoloader for PhpSpreadsheet
require_once __DIR__ . '/../vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

// Load project functions and configurations
require_once __DIR__ . '/../includes/functions.php';

// 1. Security & Initialization
// -----------------------------------------------------------------------------
requireAdmin(); // Ensure only admins can access this page

$currentUser = getCurrentUser();
$userManager = new UserManager();
$page_title = "จัดการข้อมูลผู้ใช้ระบบ";
$csrf_token = generateCsrfToken(); // Generate a CSRF token for form security

// Retrieve and clear session messages to prevent them from showing again on refresh
$message = $_SESSION['form_message_user'] ?? '';
$error = $_SESSION['form_error_user'] ?? '';
unset($_SESSION['form_message_user'], $_SESSION['form_error_user']);

$form_values = [];
$showModalOnError = false;

// 2. POST Request Handling (Form Submissions)
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Security First: Always verify the CSRF token on POST requests
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['form_error_user'] = 'การส่งข้อมูลไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง (Invalid Token)';
        redirect(BASE_URL . 'pages/admin_users.php');
        exit;
    }

    // Preserve current page and search term for redirection
    $redirect_params = http_build_query([
        'search' => $_POST['search_term_hidden'] ?? '',
        'page'   => $_POST['current_page_hidden'] ?? 1
    ]);

    // --- A. Handle Excel Import ---
    if (isset($_POST['import_excel_action'])) {
        if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === UPLOAD_ERR_OK) {
            $fileTmpPath = $_FILES['excel_file']['tmp_name'];
            $fileName = $_FILES['excel_file']['name'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            $allowedExtensions = ['xlsx', 'xls'];
            if (in_array($fileExtension, $allowedExtensions)) {
                try {
                    $spreadsheet = IOFactory::load($fileTmpPath);
                    $sheetData = $spreadsheet->getActiveSheet()->toArray(null, true, true, true);

                    $importedCount = 0;
                    $updatedCount = 0;
                    $errorCount = 0;
                    $errorDetails = [];
                    
                    // Start loop from row 2 to skip the header row
                    for ($row = 2; $row <= count($sheetData); $row++) {
                        $rowData = $sheetData[$row];
                        // Basic validation: Check if required columns have data
                        if (empty($rowData['B']) || empty($rowData['C']) || empty($rowData['D'])) {
                           $errorCount++;
                           $errorDetails[] = "แถวที่ $row: ข้อมูลไม่ครบ (ต้องการ Username, ชื่อ-นามสกุล, และ อีเมล)";
                           continue;
                        }

                        $userData = [
                            'username'    => trim($rowData['B']),
                            'full_name'   => trim($rowData['C']),
                            'email'       => trim($rowData['D']),
                            'role'        => strtolower(trim($rowData['E'] ?? 'user')),
                            'is_approved' => 1, // Auto-approve users on import
                            'password'    => bin2hex(random_bytes(8)) // Generate a temporary secure password
                        ];
                        
                        // Check if user already exists to decide between update or create
                        $existingUser = $userManager->findUserByUsernameOrEmail($userData['username'], $userData['email']);
                        $userIdToSave = $existingUser ? $existingUser['id'] : null;

                        // Don't update password if user exists
                        if ($userIdToSave) {
                            unset($userData['password']);
                        }

                        $result = $userManager->saveUser($userData, $userIdToSave);
                        if ($result['success']) {
                            if ($userIdToSave) {
                                $updatedCount++;
                            } else {
                                $importedCount++;
                            }
                        } else {
                            $errorCount++;
                            $errorDetails[] = "แถวที่ $row ({$userData['username']}): " . $result['message'];
                        }
                    }

                    $successMsg = [];
                    if ($importedCount > 0) $successMsg[] = "เพิ่มใหม่ $importedCount รายการ";
                    if ($updatedCount > 0) $successMsg[] = "อัปเดต $updatedCount รายการ";
                    
                    if (!empty($successMsg)) {
                         $_SESSION['form_message_user'] = "นำเข้าข้อมูลสำเร็จ: " . implode(", ", $successMsg) . ".";
                    }

                    if ($errorCount > 0) {
                        $errorMsg = "เกิดข้อผิดพลาด: $errorCount รายการ<br>" . implode("<br>", array_slice($errorDetails, 0, 5));
                        if(count($errorDetails) > 5) $errorMsg .= "<br>...และอื่นๆ";
                        $_SESSION['form_error_user'] = $errorMsg;
                    }

                } catch (Exception $e) {
                    $_SESSION['form_error_user'] = 'เกิดข้อผิดพลาดในการอ่านไฟล์ Excel: ' . $e->getMessage();
                }
            } else {
                $_SESSION['form_error_user'] = 'ไฟล์ที่อัปโหลดต้องเป็น .xlsx หรือ .xls เท่านั้น';
            }
        } else {
             $_SESSION['form_error_user'] = 'ไม่สามารถอัปโหลดไฟล์ได้ กรุณาเลือกไฟล์และลองใหม่';
        }
    
    // --- B. Handle Add/Edit User Form ---
    } elseif (isset($_POST['submit_user_form'])) {
        $user_id = !empty($_POST['user_id']) ? (int)$_POST['user_id'] : null;
        $postData = $_POST;
        $postData['is_approved'] = isset($_POST['is_approved']) ? 1 : 0;
        $result = $userManager->saveUser($postData, $user_id);

        if ($result['success']) {
            $_SESSION['form_message_user'] = $user_id ? 'อัปเดตข้อมูลผู้ใช้สำเร็จ' : 'เพิ่มผู้ใช้ใหม่สำเร็จ';
        } else {
            $_SESSION['form_error_user'] = $result['message'];
            $_SESSION['form_values_user'] = $postData; // Save incorrect data to re-populate the form
        }

    // --- C. Handle Delete User Action ---
    } elseif (isset($_POST['delete_user_action'])) {
        $user_id_to_delete = (int)$_POST['user_id_to_delete'];
        $result = $userManager->deleteUser($user_id_to_delete, $currentUser['id']);
        if ($result === true) {
            $_SESSION['form_message_user'] = 'ลบข้อมูลผู้ใช้สำเร็จ';
        } else {
            $_SESSION['form_error_user'] = ($result === 'self_delete') ? 'ไม่สามารถลบบัญชีของตัวเองได้' : 'เกิดข้อผิดพลาดในการลบ';
        }

    // --- D. Handle Approve User Action ---
    } elseif (isset($_POST['approve_user_action'])) {
        $user_id_to_approve = (int)$_POST['user_id_to_approve'];
        if ($userManager->approveUser($user_id_to_approve)) {
            $_SESSION['form_message_user'] = 'อนุมัติผู้ใช้สำเร็จ';
        } else {
            $_SESSION['form_error_user'] = 'เกิดข้อผิดพลาดในการอนุมัติผู้ใช้';
        }
    }

    // Redirect back to the page with correct state (page, search)
    redirect(BASE_URL . 'pages/admin_users.php?' . $redirect_params);
}

// 3. GET Request Data Preparation (for Display)
// -----------------------------------------------------------------------------

// If redirected from a failed form submission, retrieve old values to show in the modal
if (isset($_SESSION['form_values_user'])) {
    $form_values = $_SESSION['form_values_user'];
    $showModalOnError = true;
    unset($_SESSION['form_values_user']);
}

// Fetch users for table display with pagination and search
$search_term = sanitize($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 15; // Users per page
$data = $userManager->getAllUsers($search_term, $page, $limit);
$all_system_users = $data['users'];
$totalSystemUsers = $data['total'];
$totalPages = ceil($totalSystemUsers / $limit);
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
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.css">
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <main class="container-fluid mt-4">
        <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
            <h1 class="h2"><i class="fas fa-users-cog"></i> <?php echo htmlspecialchars($page_title); ?></h1>
            <div class="btn-toolbar mb-2 mb-md-0 gap-2">
                 <!-- Import/Export Buttons -->
                <div class="btn-group">
                    <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#importExcelModal">
                        <i class="fas fa-file-import"></i> นำเข้า Excel
                    </button>
                    <a href="<?php echo BASE_URL; ?>pages/export_users_excel.php" class="btn btn-outline-success" target="_blank">
                        <i class="fas fa-file-export"></i> ส่งออก Excel
                    </a>
                </div>
                <!-- Add User Button -->
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal" id="addUserBtn">
                    <i class="fas fa-user-plus"></i> เพิ่มผู้ใช้ใหม่
                </button>
            </div>
        </div>
        
        <?php if (!empty($message)): echo showAlert($message, 'success'); endif; ?>
        <?php if (!empty($error)): echo showAlert($error, 'danger'); endif; ?>

        <div class="card">
            <div class="card-header">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="mb-0"><i class="fas fa-list-ul"></i> รายชื่อผู้ใช้ (<?php echo $totalSystemUsers; ?> คน)</h5>
                    <form method="GET" action="" class="d-flex gap-2">
                        <input type="search" name="search" class="form-control form-control-sm" placeholder="Username, ชื่อ, อีเมล..." value="<?php echo htmlspecialchars($search_term); ?>" style="width: 250px;">
                        <button type="submit" class="btn btn-sm btn-primary"><i class="fas fa-search"></i></button>
                        <?php if ($search_term): ?>
                            <a href="<?php echo BASE_URL; ?>pages/admin_users.php" class="btn btn-sm btn-outline-secondary" title="ล้างการค้นหา"><i class="fas fa-times"></i></a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>ID</th><th>Username</th><th>ชื่อ-นามสกุล</th><th>อีเมล</th><th>บทบาท</th><th>สถานะ</th><th>สมัครเมื่อ</th><th class="text-center">ดำเนินการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($all_system_users)): ?>
                                <tr><td colspan="8" class="text-center text-muted py-4">ไม่พบข้อมูลผู้ใช้</td></tr>
                            <?php else: ?>
                                <?php foreach ($all_system_users as $user_item): ?>
                                <tr>
                                    <td><?php echo $user_item['id']; ?></td>
                                    <td><?php echo htmlspecialchars($user_item['username']); ?></td>
                                    <td><?php echo htmlspecialchars($user_item['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($user_item['email']); ?></td>
                                    <td>
                                        <span class="badge <?php 
                                            if ($user_item['role'] === 'admin') echo 'bg-primary';
                                            elseif ($user_item['role'] === 'driver') echo 'bg-info text-dark';
                                            else echo 'bg-secondary';
                                        ?>">
                                            <?php echo htmlspecialchars(ucfirst($user_item['role'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $user_item['is_approved'] ? 'bg-success' : 'bg-warning text-dark'; ?>">
                                            <?php echo $user_item['is_approved'] ? 'อนุมัติแล้ว' : 'รออนุมัติ'; ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('d/m/y H:i', strtotime($user_item['created_at'])); ?></td>
                                    <td class="text-center">
                                        <?php if (!$user_item['is_approved'] && $currentUser['id'] != $user_item['id']): ?>
                                            <button class="btn btn-sm btn-success approve-btn-trigger" title="อนุมัติผู้ใช้" 
                                                data-bs-toggle="modal" data-bs-target="#approveUserModal"
                                                data-user-id="<?php echo $user_item['id']; ?>"
                                                data-user-name="<?php echo htmlspecialchars($user_item['username']); ?>">
                                                <i class="fas fa-check"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button class="btn btn-sm btn-warning edit-btn" title="แก้ไข" data-user-id="<?php echo $user_item['id']; ?>" data-bs-toggle="modal" data-bs-target="#userModal"><i class="fas fa-edit"></i></button>
                                        <?php if ($currentUser['id'] != $user_item['id']): ?>
                                            <button class="btn btn-sm btn-danger delete-btn-trigger" title="ลบ"
                                                data-bs-toggle="modal" data-bs-target="#deleteUserModal"
                                                data-user-id="<?php echo $user_item['id']; ?>"
                                                data-user-name="<?php echo htmlspecialchars($user_item['username']); ?>">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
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

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <nav class="mt-4">
            <ul class="pagination justify-content-center">
                <?php $queryString = $search_term ? http_build_query(['search' => $search_term]) : ''; ?>
                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>"><a class="page-link" href="?page=<?php echo $page - 1; ?>&<?php echo $queryString; ?>">ก่อนหน้า</a></li>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>"><a class="page-link" href="?page=<?php echo $i; ?>&<?php echo $queryString; ?>"><?php echo $i; ?></a></li>
                <?php endfor; ?>
                <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>"><a class="page-link" href="?page=<?php echo $page + 1; ?>&<?php echo $queryString; ?>">ถัดไป</a></li>
            </ul>
        </nav>
        <?php endif; ?>
    </main>

    <!-- MODALS SECTION -->
    <!-- =================================================================== -->

    <!-- Import Excel Modal -->
    <div class="modal fade" id="importExcelModal" tabindex="-1" aria-labelledby="importExcelModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="importForm" method="POST" action="" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <div class="modal-header">
                        <h5 class="modal-title" id="importExcelModalLabel"><i class="fas fa-file-import"></i> นำเข้าผู้ใช้จาก Excel</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="excel_file" class="form-label">เลือกไฟล์ Excel (.xlsx, .xls)</label>
                            <input class="form-control" type="file" id="excel_file" name="excel_file" accept=".xlsx, .xls, application/vnd.ms-excel, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                        </div>
                        <div class="alert alert-info small">
                            <strong><i class="fas fa-info-circle"></i> คำแนะนำ:</strong>
                            <ul class="mb-0 ps-3 mt-2">
                                <li>ไฟล์ต้องมีคอลัมน์ตามลำดับ: <strong>ID (เว้นว่างได้), Username, ชื่อ-นามสกุล, อีเมล, บทบาท (role)</strong></li>
                                <li>แถวแรกสุด (Row 1) ต้องเป็น Header และจะถูกข้ามไป</li>
                                <li>หาก Username หรือ Email มีอยู่แล้วในระบบ ข้อมูลจะถูกอัปเดต</li>
                                <li>หากไม่มี ระบบจะเพิ่มเป็นผู้ใช้ใหม่พร้อมรหัสผ่านชั่วคราว</li>
                            </ul>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" name="import_excel_action" class="btn btn-primary">
                            <i class="fas fa-upload"></i> เริ่มนำเข้าข้อมูล
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Add/Edit User Modal -->
    <div class="modal fade" id="userModal" tabindex="-1" aria-labelledby="userModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="userForm" method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="current_page_hidden" value="<?php echo $page; ?>">
                    <input type="hidden" name="search_term_hidden" value="<?php echo htmlspecialchars($search_term); ?>">
                    
                    <div class="modal-header">
                        <h5 class="modal-title" id="userModalLabel"></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div id="modal-error-placeholder"></div>
                        <input type="hidden" name="user_id" id="user_id">
                        <div class="row">
                            <div class="col-md-6 mb-3"><label for="username" class="form-label">Username*</label><input type="text" class="form-control" id="username" name="username" required></div>
                            <div class="col-md-6 mb-3"><label for="full_name" class="form-label">ชื่อ-นามสกุล*</label><input type="text" class="form-control" id="full_name" name="full_name" required></div>
                        </div>
                        <div class="mb-3"><label for="email" class="form-label">อีเมล*</label><input type="email" class="form-control" id="email" name="email" required></div>
                        <div class="row">
                            <div class="col-md-6 mb-3"><label for="password" class="form-label">รหัสผ่าน</label><input type="password" class="form-control" id="password" name="password" autocomplete="new-password"><div id="passwordHelp" class="form-text"></div></div>
                            <div class="col-md-6 mb-3"><label for="password_confirm" class="form-label">ยืนยันรหัสผ่าน</label><input type="password" class="form-control" id="password_confirm" name="password_confirm"></div>
                        </div><hr>
                        <div class="row">
                            <div class="col-md-6 mb-3"><label for="role" class="form-label">บทบาท</label><select class="form-select" id="role" name="role"><option value="user">User</option><option value="admin">Admin</option><option value="accounting">ทีมบัญชี</option><option value="branch">พนักงานสาขา</option><option value="driver">Driver</option><option value="viewer">ผู้ดูอย่างเดียว</option></select></div>
                            <div class="col-md-6 mb-3"><label class="form-label">สถานะการอนุมัติ</label><div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" id="is_approved" name="is_approved" value="1"><label class="form-check-label" for="is_approved">อนุมัติแล้ว</label></div></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" name="submit_user_form" id="submit_button" class="btn btn-primary"></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Approve Modal -->
    <div class="modal fade" id="approveUserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="approveUserForm" method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="current_page_hidden" value="<?php echo $page; ?>">
                    <input type="hidden" name="search_term_hidden" value="<?php echo htmlspecialchars($search_term); ?>">
                    <input type="hidden" name="user_id_to_approve" id="approve_user_id">
                    <div class="modal-header"><h5 class="modal-title">ยืนยันการอนุมัติ</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body" id="approveModalBody"></div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" name="approve_user_action" class="btn btn-success">ยืนยัน</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Delete Modal -->
    <div class="modal fade" id="deleteUserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="deleteUserForm" method="POST" action="">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="current_page_hidden" value="<?php echo $page; ?>">
                    <input type="hidden" name="search_term_hidden" value="<?php echo htmlspecialchars($search_term); ?>">
                    <input type="hidden" name="user_id_to_delete" id="delete_user_id">
                    <div class="modal-header"><h5 class="modal-title">ยืนยันการลบ</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                    <div class="modal-body" id="deleteModalBody"></div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                        <button type="submit" name="delete_user_action" class="btn btn-danger">ยืนยันการลบ</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const userModalEl = document.getElementById('userModal');
        const userModal = new bootstrap.Modal(userModalEl);
        const userForm = document.getElementById('userForm');
        
        // --- Handle Add/Edit User Modal ---
        userModalEl.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const modalTitle = userModalEl.querySelector('.modal-title');
            const modalSubmitBtn = userModalEl.querySelector('#submit_button');
            const passwordHelp = userModalEl.querySelector('#passwordHelp');
            const passwordField = userModalEl.querySelector('#password');
            const errorPlaceholder = userModalEl.querySelector('#modal-error-placeholder');

            // Reset form and clear previous errors
            userForm.reset();
            errorPlaceholder.innerHTML = '';
            modalSubmitBtn.style.display = 'inline-block';

            if (button && button.classList.contains('edit-btn')) {
                // --- EDIT MODE ---
                modalTitle.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังโหลดข้อมูล...';
                modalSubmitBtn.innerHTML = '<i class="fas fa-save"></i> อัปเดตข้อมูล';
                modalSubmitBtn.className = 'btn btn-warning';
                passwordHelp.textContent = 'เว้นว่างไว้หากไม่ต้องการเปลี่ยน';
                passwordField.removeAttribute('required');

                const userId = button.dataset.userId;
                fetch(`<?php echo BASE_URL; ?>api/get_user.php?id=${userId}`)
                    .then(response => response.ok ? response.json() : Promise.reject(response))
                    .then(data => {
                        if (data.error) {
                            modalTitle.innerHTML = '<i class="fas fa-exclamation-triangle text-danger"></i> เกิดข้อผิดพลาด';
                            errorPlaceholder.innerHTML = `<div class="alert alert-danger">${data.error}</div>`;
                            modalSubmitBtn.style.display = 'none';
                        } else {
                            modalTitle.innerHTML = `<i class="fas fa-edit"></i> แก้ไขผู้ใช้: ${data.username}`;
                            userForm.querySelector('#user_id').value = data.id;
                            userForm.querySelector('#username').value = data.username;
                            userForm.querySelector('#full_name').value = data.full_name;
                            userForm.querySelector('#email').value = data.email;
                            userForm.querySelector('#role').value = data.role;
                            userForm.querySelector('#is_approved').checked = (data.is_approved == 1);
                        }
                    }).catch(error => {
                        console.error('Error fetching user data:', error);
                        modalTitle.innerHTML = '<i class="fas fa-exclamation-triangle text-danger"></i> เกิดข้อผิดพลาด';
                        errorPlaceholder.innerHTML = `<div class="alert alert-danger">ไม่สามารถดึงข้อมูลผู้ใช้ได้</div>`;
                        modalSubmitBtn.style.display = 'none';
                    });

            } else {
                // --- ADD MODE ---
                modalTitle.innerHTML = '<i class="fas fa-user-plus"></i> เพิ่มผู้ใช้ใหม่';
                modalSubmitBtn.innerHTML = '<i class="fas fa-save"></i> บันทึกข้อมูล';
                modalSubmitBtn.className = 'btn btn-primary';
                passwordHelp.textContent = 'ต้องระบุรหัสผ่านสำหรับผู้ใช้ใหม่';
                passwordField.setAttribute('required', 'required');
                userForm.querySelector('#is_approved').checked = true; // Default approved
                userForm.querySelector('#user_id').value = '';
            }
        });

        // --- Handle Approve User Modal ---
        const approveModalEl = document.getElementById('approveUserModal');
        approveModalEl.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const userId = button.dataset.userId;
            const userName = button.dataset.userName;
            
            approveModalEl.querySelector('#approve_user_id').value = userId;
            approveModalEl.querySelector('#approveModalBody').innerHTML = `คุณต้องการอนุมัติผู้ใช้ <strong>"${userName}"</strong> ใช่หรือไม่?`;
        });

        // --- Handle Delete User Modal ---
        const deleteModalEl = document.getElementById('deleteUserModal');
        deleteModalEl.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            const userId = button.dataset.userId;
            const userName = button.dataset.userName;
            
            deleteModalEl.querySelector('#delete_user_id').value = userId;
            deleteModalEl.querySelector('#deleteModalBody').innerHTML = `คุณแน่ใจหรือไม่ที่จะลบผู้ใช้ <strong>"${userName}"</strong>? <br><span class="text-danger">การกระทำนี้ไม่สามารถย้อนกลับได้</span>`;
        });

        // --- Auto-open modal if there was a server-side validation error ---
        <?php if ($showModalOnError): ?>
            const formValues = <?php echo json_encode($form_values); ?>;
            for (const key in formValues) {
                const field = userForm.querySelector(`[name="${key}"]`);
                if (field) {
                    if (field.type === 'checkbox' || field.type === 'radio') {
                        field.checked = (formValues[key] == 1);
                    } else {
                        field.value = formValues[key];
                    }
                }
            }
            userModal.show();
        <?php endif; ?>
    });
    </script>
</body>
</html>
