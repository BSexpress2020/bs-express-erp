<?php
require_once __DIR__ . '/../includes/functions.php';
requireGuest();

$errors = [];
$success_message = '';
$input_username = '';
$input_email = '';
$input_full_name = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input_username = sanitize($_POST['username'] ?? '');
    $input_email = sanitize($_POST['email'] ?? '');
    $input_full_name = sanitize($_POST['full_name'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($input_username)) $errors['username'] = 'กรุณากรอกชื่อผู้ใช้';
    elseif (strlen($input_username) < 4) $errors['username'] = 'ชื่อผู้ใช้ต้องมีอย่างน้อย 4 ตัวอักษร';
    elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $input_username)) $errors['username'] = 'ชื่อผู้ใช้สามารถมีได้เฉพาะตัวอักษรภาษาอังกฤษ, ตัวเลข, และ _';
    if (empty($input_email)) $errors['email'] = 'กรุณากรอกอีเมล';
    elseif (!validateEmail($input_email)) $errors['email'] = 'รูปแบบอีเมลไม่ถูกต้อง';
    if (empty($input_full_name)) $errors['full_name'] = 'กรุณากรอกชื่อ-นามสกุล';
    if (empty($password)) $errors['password'] = 'กรุณากรอกรหัสผ่าน';
    elseif (strlen($password) < 6) $errors['password'] = 'รหัสผ่านต้องมีอย่างน้อย 6 ตัวอักษร';
    if (empty($confirm_password)) $errors['confirm_password'] = 'กรุณายืนยันรหัสผ่าน';
    elseif ($password !== $confirm_password) $errors['confirm_password'] = 'รหัสผ่านและการยืนยันรหัสผ่านไม่ตรงกัน';

    if (empty($errors)) {
        $userManager = new UserManager();
        $registration_result = $userManager->registerUser($input_username, $input_email, $password, $input_full_name);
        if ($registration_result === 'exists') {
            $errors['username'] = 'ชื่อผู้ใช้หรืออีเมลนี้มีอยู่ในระบบแล้ว';
        } elseif ($registration_result !== false && is_numeric($registration_result)) {
            $success_message = 'การลงทะเบียนสำเร็จ! บัญชีของคุณกำลังรอการอนุมัติจากผู้ดูแลระบบ';
            $input_username = '';
            $input_email = '';
            $input_full_name = '';
            // แจ้งเตือน admin ทุกคนเมื่อมีผู้สมัครสมาชิกใหม่
            require_once __DIR__ . '/../includes/functions.php';
            if (function_exists('getAdminUserIds')) {
                $adminIds = getAdminUserIds();
                $notificationManager = new NotificationManager();
                foreach ($adminIds as $adminId) {
                    $notificationManager->createNotification(
                        $adminId,
                        'มีผู้สมัครสมาชิกใหม่: ' . $input_full_name . ' (' . $input_username . ')',
                        BASE_URL . 'pages/admin_users.php',
                        'info'
                    );
                }
            }
        } else {
            $errors['general'] = 'เกิดข้อผิดพลาดในการลงทะเบียน โปรดลองอีกครั้ง';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>สมัครสมาชิก - ระบบจัดการ</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style> .form-error-message { display: block; color: var(--danger-color); font-size: 0.8rem; margin-top: 0.25rem; } </style>
</head>
<body class="register-page">
    <div class="register-container">
        <div class="register-header">
            <div class="logo"><i class="fas fa-user-plus"></i></div>
            <h1>สร้างบัญชีผู้ใช้ใหม่</h1>
            <p>กรอกข้อมูลเพื่อเริ่มใช้งานระบบ</p>
        </div>
        <?php if (!empty($success_message)): ?>
            <?php echo showAlert($success_message, 'success'); ?>
            <div class="login-link-container" style="margin-bottom: 1.5rem;">
                <a href="<?php echo BASE_URL; ?>pages/login.php" class="btn btn-outline-primary"><i class="fas fa-sign-in-alt"></i> ไปยังหน้าเข้าสู่ระบบ</a>
            </div>
        <?php endif; ?>
        <?php if (!empty($errors['general'])): echo showAlert($errors['general'], 'danger'); endif; ?>
        <?php if (empty($success_message)): ?>
        <form method="POST" action="<?php echo BASE_URL; ?>pages/register.php" novalidate>
            <div class="form-group">
                <label for="username"><i class="fas fa-user"></i> ชื่อผู้ใช้ (Username):</label>
                <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($input_username); ?>" required>
                <?php if (!empty($errors['username'])): ?><small class="form-error-message"><?php echo $errors['username']; ?></small><?php endif; ?>
            </div>
            <div class="form-group">
                <label for="email"><i class="fas fa-envelope"></i> อีเมล:</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($input_email); ?>" required>
                <?php if (!empty($errors['email'])): ?><small class="form-error-message"><?php echo $errors['email']; ?></small><?php endif; ?>
            </div>
            <div class="form-group">
                <label for="full_name"><i class="fas fa-id-card"></i> ชื่อ-นามสกุล:</label>
                <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($input_full_name); ?>" required>
                <?php if (!empty($errors['full_name'])): ?><small class="form-error-message"><?php echo $errors['full_name']; ?></small><?php endif; ?>
            </div>
            <div class="form-group">
                <label for="password"><i class="fas fa-lock"></i> รหัสผ่าน:</label>
                <input type="password" id="password" name="password" required>
                <?php if (!empty($errors['password'])): ?><small class="form-error-message"><?php echo $errors['password']; ?></small><?php endif; ?>
            </div>
            <div class="form-group">
                <label for="confirm_password"><i class="fas fa-check-double"></i> ยืนยันรหัสผ่าน:</label>
                <input type="password" id="confirm_password" name="confirm_password" required>
                <?php if (!empty($errors['confirm_password'])): ?><small class="form-error-message"><?php echo $errors['confirm_password']; ?></small><?php endif; ?>
            </div>
            <button type="submit" class="btn"><i class="fas fa-user-plus"></i> สมัครสมาชิก</button>
        </form>
        <?php endif; ?>
        <div class="login-link-container">
            มีบัญชีอยู่แล้ว? <a href="<?php echo BASE_URL; ?>pages/login.php">เข้าสู่ระบบที่นี่</a>
        </div>
    </div>
</body>
</html>