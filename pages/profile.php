<?php
// pages/profile.php
require_once __DIR__ . '/../includes/functions.php';
requireLogin();
$currentUser = getCurrentUser();

$form_message = $_SESSION['form_message_profile'] ?? '';
$form_error = $_SESSION['form_error_profile'] ?? '';
unset($_SESSION['form_message_profile'], $_SESSION['form_error_profile']);

$userManager = new UserManager();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // --- Handle Profile Picture Upload ---
    if (isset($_FILES['avatar_file'])) {
        if ($_FILES['avatar_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['avatar_file'];
            $upload_dir = realpath(__DIR__ . '/../uploads/avatars');
            if (!$upload_dir) {
                $upload_dir = __DIR__ . '/../uploads/avatars';
                mkdir($upload_dir, 0775, true);
            }

            $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
            $max_file_size = 2 * 1024 * 1024; // 2 MB

            if (!in_array($file['type'], $allowed_types)) {
                $_SESSION['form_error_profile'] = 'ชนิดไฟล์ไม่ถูกต้อง อนุญาตเฉพาะ JPG, PNG, GIF เท่านั้น';
            } elseif ($file['size'] > $max_file_size) {
                $_SESSION['form_error_profile'] = 'ไฟล์มีขนาดใหญ่เกินไป ขนาดสูงสุดคือ 2 MB';
            } else {
                $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                $new_filename = 'user_' . $_SESSION['user_id'] . '_' . time() . '.' . $file_extension;
                $destination = $upload_dir . '/' . $new_filename;

                if (move_uploaded_file($file['tmp_name'], $destination)) {
                    $avatar_url = BASE_URL . 'uploads/avatars/' . $new_filename;
                    if ($userManager->updateAvatar($_SESSION['user_id'], $avatar_url)) {
                        $_SESSION['form_message_profile'] = 'อัปเดตรูปโปรไฟล์สำเร็จ';
                    } else {
                        $_SESSION['form_error_profile'] = 'เกิดข้อผิดพลาดในการบันทึก URL รูปภาพ';
                    }
                } else {
                    $_SESSION['form_error_profile'] = 'ไม่สามารถย้ายไฟล์ที่อัปโหลดได้';
                }
            }
        } else {
            $_SESSION['form_error_profile'] = 'กรุณาเลือกไฟล์รูปภาพ หรือเกิดข้อผิดพลาดในการอัปโหลด';
        }
    }
    // --- Handle Profile Info Update ---
    elseif (isset($_POST['update_profile'])) {
        $full_name = sanitize($_POST['full_name'] ?? '');
        $email = sanitize($_POST['email'] ?? '');

        if (empty($full_name) || empty($email)) {
            $_SESSION['form_error_profile'] = 'กรุณากรอกชื่อ-นามสกุล และอีเมลให้ครบถ้วน';
        } elseif (!validateEmail($email)) {
            $_SESSION['form_error_profile'] = 'รูปแบบอีเมลไม่ถูกต้อง';
        } else {
            $update_result = $userManager->updateProfile($_SESSION['user_id'], $full_name, $email);
            if ($update_result === true) {
                $_SESSION['form_message_profile'] = 'อัปเดตโปรไฟล์สำเร็จ';
            } elseif ($update_result === 'email_exists'){
                $_SESSION['form_error_profile'] = 'อีเมลนี้ถูกใช้งานโดยบัญชีอื่นแล้ว';
            } else {
                $_SESSION['form_error_profile'] = 'เกิดข้อผิดพลาดในการอัปเดตโปรไฟล์ โปรดลองอีกครั้ง';
            }
        }
    } 
    // --- Handle Password Change ---
    elseif (isset($_POST['change_password'])) {
        $old_password = $_POST['old_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (empty($old_password) || empty($new_password) || empty($confirm_password)) {
            $_SESSION['form_error_profile'] = 'กรุณากรอกข้อมูลรหัสผ่านให้ครบถ้วน';
        } elseif (strlen($new_password) < 6) {
            $_SESSION['form_error_profile'] = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 6 ตัวอักษร';
        } elseif ($new_password !== $confirm_password) {
            $_SESSION['form_error_profile'] = 'รหัสผ่านใหม่และการยืนยันรหัสผ่านไม่ตรงกัน';
        } else {
            if ($userManager->changePassword($_SESSION['user_id'], $old_password, $new_password)) {
                $_SESSION['form_message_profile'] = 'เปลี่ยนรหัสผ่านสำเร็จ';
            } else {
                $_SESSION['form_error_profile'] = 'รหัสผ่านเดิมไม่ถูกต้อง หรือเกิดข้อผิดพลาด';
            }
        }
    }
    redirect(BASE_URL . 'pages/profile.php');
}

$currentUser = getCurrentUser();
$page_title = "โปรไฟล์และการตั้งค่า";
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        .profile-layout {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1.75rem;
        }
        @media (min-width: 992px) {
            .profile-layout {
                grid-template-columns: 300px 1fr;
            }
        }
        .password-wrapper { position: relative; }
        .toggle-password { position: absolute; top: 50%; right: 12px; transform: translateY(-50%); cursor: pointer; color: #6c757d; font-size: 0.9rem; }
        .toggle-password:hover { color: var(--primary-color); }
        .strength-meter { height: 5px; background-color: #e9ecef; border-radius: 5px; margin-top: 8px; overflow: hidden; }
        .strength-meter-fill { height: 100%; width: 0; transition: width 0.3s, background-color 0.3s; }
        .strength-text { font-size: 0.8rem; margin-top: 4px; color: #6c757d; }
        .btn:disabled { opacity: 0.7; cursor: not-allowed; }
        .btn .spinner { display: none; width: 1rem; height: 1rem; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: spinner-border .75s linear infinite; margin-right: 0.5rem; }
        .btn.loading .spinner { display: inline-block; }
        .btn.loading .btn-text { vertical-align: middle; }

        /* --- Styles for Avatar Upload --- */
        .avatar-card .card-body { text-align: center; }
        .profile-avatar-wrapper { position: relative; width: 150px; height: 150px; margin: 0 auto 1rem; }
        .profile-avatar { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; border: 4px solid var(--card-bg); box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .avatar-upload-label {
            position: absolute;
            bottom: 5px;
            right: 5px;
            width: 40px;
            height: 40px;
            background-color: var(--primary-color);
            color: white;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            cursor: pointer;
            border: 2px solid var(--card-bg);
            transition: background-color 0.2s;
        }
        .avatar-upload-label:hover { background-color: var(--primary-hover); }
        #avatar_file { display: none; }
        #avatar-preview { display: none; margin-bottom: 1rem; }
        #avatar-preview img { max-width: 100px; max-height: 100px; border-radius: 50%; }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>

    <main class="main-container" style="max-width: 1320px; margin-top: 80px;"> 
        <div class="page-header" style="margin-bottom: 1.5rem;"> 
            <h1 style="font-size:1.8rem; margin-bottom:0.25rem;">
                <i class="fas fa-user-cog" style="color:var(--primary-color);"></i> <?php echo htmlspecialchars($page_title); ?>
            </h1>
            <p class="breadcrumb-or-subtitle">
                จัดการข้อมูลส่วนตัวและเปลี่ยนรหัสผ่านของคุณที่นี่
            </p>
        </div>

        <?php if (!empty($form_message)): echo showAlert($form_message, 'success'); endif; ?>
        <?php if (!empty($form_error)): echo showAlert($form_error, 'danger'); endif; ?>

        <div class="profile-layout">
            <!-- Avatar Card -->
            <div class="card avatar-card">
                <div class="card-body">
                    <form id="avatarForm" method="POST" action="<?php echo BASE_URL; ?>pages/profile.php" enctype="multipart/form-data">
                        <div class="profile-avatar-wrapper">
                            <img src="<?php echo htmlspecialchars(!empty($currentUser['avatar_url']) ? get_upload_url($currentUser['avatar_url']) : 'https://placehold.co/150x150/cccccc/FFFFFF?text=User'); ?>" alt="Profile Avatar" class="profile-avatar" id="current-avatar-img">
                            <label for="avatar_file" class="avatar-upload-label" title="เปลี่ยนรูปโปรไฟล์">
                                <i class="fas fa-camera"></i>
                            </label>
                            <input type="file" id="avatar_file" name="avatar_file" accept="image/*">
                        </div>
                        <h4><?php echo htmlspecialchars($currentUser['full_name']); ?></h4>
                        <p class="text-muted"><?php echo htmlspecialchars($currentUser['email']); ?></p>
                        
                        <div id="avatar-preview"></div>

                        <button type="submit" name="update_avatar" id="update-avatar-btn" class="btn btn-sm" style="display: none;">
                            <span class="spinner"></span>
                            <i class="fas fa-check btn-icon"></i> 
                            <span class="btn-text">บันทึกรูปภาพ</span>
                        </button>
                    </form>
                </div>
            </div>

            <!-- Forms Card -->
            <div class="card">
                <div class="card-body">
                    <!-- Edit Profile Form -->
                    <h2 class="card-title-sub"><i class="fas fa-id-card"></i> แก้ไขข้อมูลส่วนตัว</h2>
                    <form id="profileForm" method="POST" action="<?php echo BASE_URL; ?>pages/profile.php">
                        <input type="hidden" name="update_profile" value="1">
                        <div class="form-group">
                            <label for="full_name">ชื่อ-นามสกุล:<span class="text-danger">*</span></label>
                            <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($currentUser['full_name'] ?? ''); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="email">อีเมล:<span class="text-danger">*</span></label>
                            <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($currentUser['email'] ?? ''); ?>" required>
                        </div>
                        <button type="submit" class="btn">
                            <span class="spinner"></span><i class="fas fa-save btn-icon"></i> <span class="btn-text">อัปเดตข้อมูล</span>
                        </button>
                    </form>

                    <hr class="my-4">

                    <!-- Change Password Form -->
                    <h2 class="card-title-sub"><i class="fas fa-key"></i> เปลี่ยนรหัสผ่าน</h2>
                    <form id="passwordForm" method="POST" action="<?php echo BASE_URL; ?>pages/profile.php">
                        <input type="hidden" name="change_password" value="1">
                        <div class="form-group">
                            <label for="old_password">รหัสผ่านเดิม:<span class="text-danger">*</span></label>
                            <div class="password-wrapper">
                                <input type="password" id="old_password" name="old_password" required>
                                <i class="fas fa-eye toggle-password"></i>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="new_password">รหัสผ่านใหม่:<span class="text-danger">*</span></label>
                            <div class="password-wrapper">
                                <input type="password" id="new_password" name="new_password" minlength="6" required>
                                <i class="fas fa-eye toggle-password"></i>
                            </div>
                            <div class="strength-meter"><div id="strength-meter-fill" class="strength-meter-fill"></div></div>
                            <div id="strength-text" class="strength-text"></div>
                        </div>
                        <div class="form-group">
                            <label for="confirm_password">ยืนยันรหัสผ่านใหม่:<span class="text-danger">*</span></label>
                            <div class="password-wrapper">
                                <input type="password" id="confirm_password" name="confirm_password" minlength="6" required>
                                <i class="fas fa-eye toggle-password"></i>
                            </div>
                        </div>
                        <button type="submit" class="btn" style="background-color: var(--secondary-color); color: var(--dark-text);">
                            <span class="spinner"></span><i class="fas fa-exchange-alt btn-icon"></i> <span class="btn-text">เปลี่ยนรหัสผ่าน</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </main>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        
        // --- Toggle Password Visibility ---
        document.querySelectorAll('.toggle-password').forEach(function(toggle) {
            toggle.addEventListener('click', function() {
                const passwordInput = this.previousElementSibling;
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                this.classList.toggle('fa-eye');
                this.classList.toggle('fa-eye-slash');
            });
        });

        // --- Password Strength Meter ---
        const newPasswordInput = document.getElementById('new_password');
        if (newPasswordInput) {
            newPasswordInput.addEventListener('input', function() {
                const password = this.value;
                const strengthMeterFill = document.getElementById('strength-meter-fill');
                const strengthText = document.getElementById('strength-text');
                let strength = 0; let text = ''; let color = '';
                if (password.length === 0) { strength = 0; text = ''; } 
                else if (password.length < 8) { strength = 25; text = 'อ่อนมาก'; color = '#dc3545'; } 
                else {
                    strength = 25;
                    if (password.match(/[a-z]/)) strength += 15;
                    if (password.match(/[A-Z]/)) strength += 20;
                    if (password.match(/[0-9]/)) strength += 20;
                    if (password.match(/[^a-zA-Z0-9]/)) strength += 20;
                    if (strength < 50) { text = 'อ่อน'; color = '#ffc107'; } 
                    else if (strength < 85) { text = 'ปานกลาง'; color = '#0d6efd'; } 
                    else { text = 'แข็งแกร่ง'; color = '#198754'; }
                }
                strengthMeterFill.style.width = strength + '%';
                strengthMeterFill.style.backgroundColor = color;
                strengthText.textContent = text;
                strengthText.style.color = color;
            });
        }
        
        // --- Form Submission Loading State ---
        function handleFormSubmit(form) {
            if (form) {
                const button = form.querySelector('button[type="submit"]');
                if (button) {
                    button.disabled = true;
                    button.classList.add('loading');
                    const btnText = button.querySelector('.btn-text');
                    if(btnText) btnText.textContent = 'กำลังบันทึก...';
                }
            }
        }

        document.getElementById('profileForm').addEventListener('submit', function(e) { handleFormSubmit(this); });
        document.getElementById('passwordForm').addEventListener('submit', function(e) { handleFormSubmit(this); });
        document.getElementById('avatarForm').addEventListener('submit', function(e) { handleFormSubmit(this); });
        

        // --- Avatar Upload Preview ---
        const avatarInput = document.getElementById('avatar_file');
        const avatarPreviewContainer = document.getElementById('avatar-preview');
        const updateAvatarBtn = document.getElementById('update-avatar-btn');
        const currentAvatarImg = document.getElementById('current-avatar-img');

        if (avatarInput) {
            avatarInput.addEventListener('change', function(event) {
                const file = event.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        // Show preview
                        avatarPreviewContainer.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
                        avatarPreviewContainer.style.display = 'block';
                        // Hide current avatar, show save button
                        currentAvatarImg.style.display = 'none';
                        updateAvatarBtn.style.display = 'inline-flex';
                    }
                    reader.readAsDataURL(file);
                }
            });
        }
    });
    </script>
</body>
</html>
