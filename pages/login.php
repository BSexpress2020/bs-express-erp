<?php
require_once __DIR__ . '/../includes/functions.php';

// --- ส่วน API สำหรับจัดการการ Login ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $username = sanitize($_POST['username'] ?? $_POST['employee_id'] ?? '');
    $password = $_POST['password'] ?? '';
    $response = ['success' => false, 'message' => ''];

    if (empty($username) || empty($password)) {
        $response['message'] = 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน';
    } else {
        $userManager = new UserManager();
        $loginResult = $userManager->login($username, $password);
        
        if ($loginResult['success']) {
            $response['success'] = true;
            if (isset($_SESSION['role']) && $_SESSION['role'] === 'driver') {
                $response['redirectUrl'] = BASE_URL . 'pages/driver_app.php';
            } else {
                $response['redirectUrl'] = BASE_URL . 'index.php'; 
            }
        } else {
            $response['message'] = $loginResult['message'] ?? 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
        }
    }
    
    echo json_encode($response);
    exit();
}

// --- ส่วน HTML สำหรับแสดงผลหน้าเว็บ ---
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0" name="viewport"/>
    <title>เข้าสู่ระบบ - งานขนส่ง</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <style>
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
        body {
            font-family: 'Inter', 'Kanit', sans-serif;
            background-color: #f9f9ff;
        }
        .login-card {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            border: 1px solid #c1c6d5;
        }
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        body {
            min-height: max(884px, 100dvh);
        }
    </style>
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    "colors": {
                        "background": "#f9f9ff",
                        "inverse-primary": "#ffb4a8",
                        "on-secondary": "#ffffff",
                        "secondary-fixed-dim": "#ddc808",
                        "on-surface-variant": "#414753",
                        "primary-fixed": "#ffdad4",
                        "on-tertiary-fixed": "#1a1c1c",
                        "on-tertiary": "#ffffff",
                        "surface-tint": "#bb180d",
                        "tertiary-fixed": "#e2e2e2",
                        "tertiary": "#5a5c5c",
                        "surface-dim": "#d8dae3",
                        "on-background": "#181c22",
                        "on-tertiary-fixed-variant": "#454747",
                        "on-secondary-container": "#6f6300",
                        "on-error": "#ffffff",
                        "on-tertiary-container": "#fcfcfc",
                        "on-secondary-fixed": "#201c00",
                        "on-secondary-fixed-variant": "#504700",
                        "inverse-on-surface": "#eff0fa",
                        "outline": "#717785",
                        "primary": "#b8140a",
                        "surface-bright": "#f9f9ff",
                        "primary-container": "#dc3222",
                        "secondary-fixed": "#fbe434",
                        "on-primary-container": "#fffbff",
                        "tertiary-container": "#737575",
                        "surface-container": "#ecedf7",
                        "secondary-container": "#f8e131",
                        "surface": "#f9f9ff",
                        "surface-container-highest": "#e0e2ec",
                        "on-error-container": "#93000a",
                        "tertiary-fixed-dim": "#c6c6c7",
                        "error": "#ba1a1a",
                        "inverse-surface": "#2d3038",
                        "surface-container-lowest": "#ffffff",
                        "on-primary-fixed-variant": "#930000",
                        "outline-variant": "#c1c6d5",
                        "on-surface": "#181c22",
                        "on-primary": "#ffffff",
                        "surface-variant": "#e0e2ec",
                        "primary-fixed-dim": "#ffb4a8",
                        "surface-container-low": "#f2f3fd",
                        "surface-container-high": "#e6e8f1",
                        "on-primary-fixed": "#410000",
                        "error-container": "#ffdad6",
                        "secondary": "#6a5f00"
                    },
                    "borderRadius": {
                        "DEFAULT": "0.25rem",
                        "lg": "0.5rem",
                        "xl": "0.75rem",
                        "full": "9999px"
                    },
                    "spacing": {
                        "sm": "8px",
                        "lg": "24px",
                        "base": "8px",
                        "margin": "24px",
                        "gutter": "16px",
                        "xl": "32px",
                        "md": "16px",
                        "xs": "4px"
                    },
                    "fontFamily": {
                        "headline-lg": ["Inter", "Kanit"],
                        "body-md": ["Inter", "Kanit"],
                        "label-md": ["Inter", "Kanit"],
                        "headline-md": ["Inter", "Kanit"]
                    },
                    "fontSize": {
                        "headline-lg": ["32px", {"lineHeight": "40px", "fontWeight": "700"}],
                        "body-md": ["16px", {"lineHeight": "24px", "fontWeight": "400"}],
                        "label-md": ["14px", {"lineHeight": "20px", "fontWeight": "500"}],
                        "headline-md": ["24px", {"lineHeight": "32px", "fontWeight": "600"}]
                    }
                },
            },
        }
    </script>
</head>
<body class="bg-background text-on-background min-h-screen flex flex-col items-center justify-center p-md">

    <!-- Top Branding Section -->
    <div class="w-full max-w-md mb-xl flex flex-col items-center text-center">
        <div class="w-24 h-24 mb-lg rounded-lg bg-primary flex items-center justify-center shadow-lg transform rotate-3">
            <span class="material-symbols-outlined text-[48px] text-on-primary" data-icon="local_shipping">local_shipping</span>
        </div>
        <h1 class="font-headline-lg text-headline-lg text-primary tracking-tight mb-xs">
            งานขนส่ง
        </h1>
        <p class="font-body-md text-body-md text-on-surface-variant px-md">
            ระบบจัดการงานขนส่งสำหรับพนักงานขับรถมืออาชีพ
        </p>
    </div>

    <!-- Login Main Content -->
    <div class="w-full max-w-md bg-surface-container-lowest rounded-lg p-lg login-card">
        
        <!-- Error Message Alert Banner -->
        <div id="error-message" class="hidden bg-error-container text-on-error-container border border-error/20 p-md rounded-lg text-label-md mb-lg font-bold flex items-center gap-2">
            <span class="material-symbols-outlined text-[20px]">error</span>
            <span id="error-text">ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง</span>
        </div>

        <form class="flex flex-col gap-lg" id="loginForm" autocomplete="off">
            <!-- Employee ID / Username Field -->
            <div class="flex flex-col gap-xs">
                <label class="font-label-md text-label-md text-on-surface-variant px-xs" for="employee_id">
                    ชื่อผู้ใช้ / รหัสพนักงาน
                </label>
                <div class="relative flex items-center">
                    <span class="material-symbols-outlined absolute left-md text-outline" data-icon="person">person</span>
                    <input class="w-full h-[56px] pl-[48px] pr-md bg-surface border border-outline-variant rounded-lg focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all font-body-md text-body-md" id="employee_id" name="employee_id" placeholder="ระบุรหัสพนักงานของคุณ" required type="text" autofocus autocomplete="username"/>
                </div>
            </div>
            
            <!-- Password Field -->
            <div class="flex flex-col gap-xs">
                <label class="font-label-md text-label-md text-on-surface-variant px-xs" for="password">
                    รหัสผ่าน
                </label>
                <div class="relative flex items-center">
                    <span class="material-symbols-outlined absolute left-md text-outline" data-icon="lock">lock</span>
                    <input class="w-full h-[56px] pl-[48px] pr-md bg-surface border border-outline-variant rounded-lg focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all font-body-md text-body-md" id="password" name="password" placeholder="••••••••" required type="password" autocomplete="current-password"/>
                    <button class="absolute right-md text-outline hover:text-primary transition-colors flex items-center" onclick="togglePasswordVisibility()" type="button">
                        <span class="material-symbols-outlined" data-icon="visibility" id="password_toggle_icon">visibility</span>
                    </button>
                </div>
            </div>

            <!-- Remember Me & Forgot Password Row -->
            <div class="flex items-center justify-between px-xs">
                <label class="flex items-center gap-sm cursor-pointer group">
                    <div class="relative flex items-center justify-center">
                        <input class="peer appearance-none w-6 h-6 border-2 border-outline-variant rounded-md checked:bg-primary checked:border-primary transition-all cursor-pointer" type="checkbox" name="remember"/>
                        <span class="material-symbols-outlined absolute text-on-primary scale-0 peer-checked:scale-100 transition-transform text-[18px]" data-icon="check" style="font-variation-settings: 'FILL' 0, 'wght' 700;">check</span>
                    </div>
                    <span class="font-label-md text-label-md text-on-surface-variant group-hover:text-on-surface transition-colors">
                        จำฉันไว้ในระบบ
                    </span>
                </label>
                <a class="font-label-md text-label-md text-primary font-bold hover:underline" href="#">
                    ลืมรหัสผ่าน?
                </a>
            </div>

            <!-- Login Button -->
            <button class="w-full h-[56px] bg-primary text-on-primary font-headline-md text-headline-md rounded-lg shadow-md hover:bg-primary-container active:scale-95 transition-all flex items-center justify-center gap-sm mt-md" type="submit" id="submitBtn">
                เข้าสู่ระบบ
                <span class="material-symbols-outlined" data-icon="arrow_forward">arrow_forward</span>
            </button>
        </form>

        <!-- Register Link -->
        <div class="text-center mt-lg pt-md border-t border-outline-variant/30">
            <span class="font-label-md text-label-md text-on-surface-variant">ยังไม่มีบัญชี? </span>
            <a class="font-label-md text-label-md text-primary font-bold hover:underline" href="<?php echo BASE_URL; ?>pages/register.php">
                สมัครสมาชิกที่นี่
            </a>
        </div>
    </div>

    <!-- Security/Support Footer -->
    <div class="w-full max-w-md mt-xl px-md">
        <div class="flex items-center justify-center gap-md py-md border-t border-outline-variant opacity-60">
            <div class="flex items-center gap-xs">
                <span class="material-symbols-outlined text-[16px]" data-icon="security">security</span>
                <span class="font-label-md text-label-md">ความปลอดภัยระดับสูง</span>
            </div>
            <div class="w-1 h-1 bg-outline rounded-full"></div>
            <div class="flex items-center gap-xs">
                <span class="material-symbols-outlined text-[16px]" data-icon="support_agent">support_agent</span>
                <span class="font-label-md text-label-md">ติดต่อศูนย์ช่วยเหลือ</span>
            </div>
        </div>

        <!-- App Background Graphic Placeholder -->
        <div class="mt-lg rounded-lg overflow-hidden relative h-32 w-full opacity-40 grayscale pointer-events-none">
            <img alt="Logistics background" class="w-full h-full object-cover" src="https://lh3.googleusercontent.com/aida-public/AB6AXuBGz3OhBK3F3GNRuwoAtdj68w8GfHgzds57hFGs5uk2MmV9nb08k2shW2LpZ9CghAXFgop-G5dQLWhAJUjvZPU9DvbL09cFjBEDgsb6gvH60AQJ6I4TTZ4217Z8y3QwSsjoADyzXdmctQan4StlxdvHS8ZJtkGCYUo3z-lARR7dToX2sivO-G5mRNM5v9YaQPF4d8s9k6kBB0EHivtoDC1kJNn9buv97kTKns1koUPX7nMLkOI43vmGqTlQEM5JlR3jpPzIlld6_Lc"/>
            <div class="absolute inset-0 bg-gradient-to-t from-background via-transparent to-transparent"></div>
        </div>
    </div>

    <script>
        function togglePasswordVisibility() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.getElementById('password_toggle_icon');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleIcon.innerText = 'visibility_off';
            } else {
                passwordInput.type = 'password';
                toggleIcon.innerText = 'visibility';
            }
        }

        document.getElementById('loginForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const btn = document.getElementById('submitBtn');
            const originalContent = btn.innerHTML;
            const errorDiv = document.getElementById('error-message');
            const errorText = document.getElementById('error-text');
            
            errorDiv.classList.add('hidden');
            btn.innerHTML = '<span class="animate-spin material-symbols-outlined" data-icon="progress_activity">progress_activity</span> กำลังตรวจสอบ...';
            btn.disabled = true;
            btn.classList.add('opacity-80');
            
            const formData = new FormData(this);
            // เพื่อรองรับชื่อฟิลด์ฝั่ง API
            formData.append('username', document.getElementById('employee_id').value);
            
            fetch('login.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    btn.innerHTML = '<span class="material-symbols-outlined text-[24px]">check_circle</span> สำเร็จ!';
                    btn.classList.replace('bg-primary', 'bg-green-600');
                    setTimeout(() => {
                        window.location.href = data.redirectUrl;
                    }, 800);
                } else {
                    errorText.textContent = data.message || 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
                    errorDiv.classList.remove('hidden');
                    btn.innerHTML = originalContent;
                    btn.disabled = false;
                    btn.classList.remove('opacity-80');
                }
            })
            .catch(error => {
                console.error('Login error:', error);
                errorText.textContent = 'เกิดข้อผิดพลาดในการเชื่อมต่อ กรุณาลองใหม่อีกครั้ง';
                errorDiv.classList.remove('hidden');
                btn.innerHTML = originalContent;
                btn.disabled = false;
                btn.classList.remove('opacity-80');
            });
        });
    </script>
</body>
</html>