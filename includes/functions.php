<?php
// includes/functions.php

// --- ส่วนที่ 1: การโหลดไฟล์และค่าตั้งค่าพื้นฐาน ---
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

// --- ส่วนที่ 2: โหลดคลาส Manager ทั้งหมด ---
require_once __DIR__ . '/classes/Database.php';
require_once __DIR__ . '/classes/UserManager.php';
require_once __DIR__ . '/classes/DeliveryStaffManager.php';
require_once __DIR__ . '/classes/AnalyticsManager.php';
require_once __DIR__ . '/classes/PickupJobManager.php';
require_once __DIR__ . '/classes/CustomerManager.php';
require_once __DIR__ . '/classes/CustomerLocationManager.php';
require_once __DIR__ . '/classes/NotificationManager.php';
// --- START: เพิ่มการโหลด SalesOrderManager ---
require_once __DIR__ . '/classes/SalesOrderManager.php'; // เพิ่มบรรทัดนี้
require_once __DIR__ . '/classes/VoucherManager.php';
// --- END: เพิ่มการโหลด SalesOrderManager ---

// เริ่ม Session ถ้ายังไม่ได้เริ่ม (สำคัญมาก)
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/permissions.php';

// --- ส่วนที่ 3: ฟังก์ชันหลัก (Authentication & Authorization) ---

/**
 * ดึงข้อมูลผู้ใช้ปัจจุบันพร้อมกับ instance ของ Manager ที่จำเป็น
 * ใช้ static variable เพื่อให้ทำงานหนัก (query DB, สร้าง object) แค่ครั้งเดียวต่อ request
 * @return array|null ข้อมูลผู้ใช้ หรือ null ถ้าไม่ได้ login
 */
function getCurrentUser(): ?array {
    static $currentUserData = null; // ใช้ null เพื่อแยกแยะระหว่าง "ยังไม่เคยเรียก" กับ "เรียกแล้วแต่ไม่เจอ user (null)"

    // ถ้าเคยเรียกแล้ว ให้คืนค่าที่เก็บไว้ทันที
    if ($currentUserData !== null) {
        return $currentUserData;
    }

    // ถ้าไม่มี user_id ใน session ก็ไม่ต้องทำอะไรต่อ
    if (!isset($_SESSION['user_id'])) {
        $currentUserData = null; // ตั้งค่าเป็น null แล้วคืนค่า
        return $currentUserData;
    }

    // --- จากนี้ไปคือการทำงานหนักที่ทำแค่ครั้งแรก ---
    try {
        // ใช้ UserManager ในการดึงข้อมูลล่าสุดจาก DB
        $userManager = new UserManager();
        $user = $userManager->getUserById($_SESSION['user_id']);

        if (!$user) {
            // ถ้าหา user ไม่เจอใน DB (อาจจะถูกลบไปแล้ว) ให้ทำลาย session
            session_destroy();
            $currentUserData = null;
            return $currentUserData;
        }

        // เพิ่ม instance ของ Manager ที่จำเป็นเข้าไปใน array ของ user
        $user['managers'] = [
            'user'         => $userManager,
            'notification' => new NotificationManager(),
            'job'          => new PickupJobManager(),
            'customer'     => new CustomerManager(),
            'customer_location' => new CustomerLocationManager(),
            // **จุดที่แก้ไข**
            // ส่ง database connection และข้อมูล user ไปให้ AnalyticsManager
            'analytics'    => new AnalyticsManager(Database::getInstance()->getConnection(), $user),
            // --- START: เพิ่มการลงทะเบียน SalesOrderManager ---
            'sales_order'  => new SalesOrderManager(), // เพิ่มบรรทัดนี้
            'voucher'      => new VoucherManager()
            // --- END: เพิ่มการลงทะเบียน SalesOrderManager ---
        ];

        // เก็บข้อมูลที่สมบูรณ์แล้วไว้ใน static variable
        $currentUserData = $user;
        return $currentUserData;

    } catch (Exception $e) {
        // กรณีเกิดข้อผิดพลาดในการเชื่อมต่อ DB หรืออื่นๆ
        error_log("Error in getCurrentUser(): " . $e->getMessage());
        $currentUserData = null; // คืนค่า null เพื่อความปลอดภัย
        return $currentUserData;
    }
}

/**
 * ตรวจสอบสถานะการ Login
 * @return bool
 */
function isLoggedIn(): bool {
    // getCurrentUser() จะจัดการเรื่อง session และการมีอยู่ของ user ให้เอง
    return getCurrentUser() !== null;
}

/**
 * บังคับให้ต้อง Login ก่อนเข้าหน้านั้นๆ
 */
function requireLogin() {
    if (!isLoggedIn()) {
        redirect(BASE_URL . 'pages/login.php');
    }
}

/**
 * ดึง Role ของผู้ใช้ปัจจุบัน
 * @return string|null
 */
function getCurrentUserRole(): ?string {
    $user = getCurrentUser();
    return $user['role'] ?? null;
}

/**
 * บังคับให้ต้องเป็น Admin
 */
function requireAdmin() {
    requireLogin(); // ตรวจสอบว่า login หรือยังก่อน
    if (getCurrentUserRole() !== 'admin') {
        $_SESSION['global_alert_message'] = [
            'type' => 'danger',
            'text' => 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้'
        ];
        redirect(BASE_URL . 'pages/dashboard.php');
    }
}

// --- ส่วนที่ 4: ฟังก์ชันความปลอดภัย (Security Functions) ---

/**
 * [CSRF] สร้างและคืนค่า CSRF token
 * จะสร้าง token ใหม่ถ้ายังไม่มีใน session
 * @return string The CSRF token
 */
function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * [CSRF] ตรวจสอบ CSRF token ที่ส่งมากับค่าใน session
 * @param string $token The token from the form
 * @return bool True if the token is valid, false otherwise
 */
function verifyCsrfToken(string $token): bool {
    // ใช้ hash_equals เพื่อป้องกัน timing attacks
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * [CSRF] อ่าน CSRF token จากคำขอปัจจุบัน
 * ลำดับ: HTTP header (X-CSRF-Token) → ฟิลด์ POST (csrf_token)
 * หมายเหตุ: ตั้งใจไม่อ่าน php://input เพื่อไม่ให้ไปกิน request body
 *           ที่ endpoint ต้องอ่าน JSON เองทีหลัง (interceptor ฝั่ง JS ส่ง header เสมอ)
 * @return string token ที่พบ หรือ '' ถ้าไม่พบ
 */
function getRequestCsrfToken(): string {
    if (!empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        return (string) $_SERVER['HTTP_X_CSRF_TOKEN'];
    }
    if (!empty($_POST['csrf_token'])) {
        return (string) $_POST['csrf_token'];
    }
    return '';
}

/**
 * [CSRF] บังคับตรวจ CSRF token เฉพาะ method ที่เปลี่ยนแปลงข้อมูล
 * (POST/PUT/PATCH/DELETE) — ถ้าไม่ผ่าน ตอบ 403 JSON แล้วหยุดทำงานทันที
 * เรียกใช้จาก api_guard.php เพื่อคุ้มทุก endpoint ที่ include guard
 */
function requireCsrf(): void {
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    // GET/HEAD/OPTIONS เป็น safe method ตามมาตรฐาน — ไม่ต้องตรวจ
    if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
        return;
    }
    if (!verifyCsrfToken(getRequestCsrfToken())) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error'   => 'CSRF token ไม่ถูกต้องหรือหมดอายุ กรุณารีเฟรชหน้าแล้วลองใหม่',
            'code'    => 'CSRF_FAILED'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}


// --- ส่วนที่ 5: ฟังก์ชันเสริมอื่นๆ (Helper Functions) ---

function requireGuest() {
    if (isLoggedIn()) {
        redirect(BASE_URL . 'index.php');
    }
}

function redirect($url) {
    if (!headers_sent()) {
        header("Location: " . $url);
        exit();
    }
    echo "<script type='text/javascript'>window.location.href='$url';</script>";
    echo "<noscript><meta http-equiv='refresh' content='0;url=$url'></noscript>";
    exit();
}

function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    return htmlspecialchars(trim((string) $data), ENT_QUOTES, 'UTF-8');
}

function validateEmail($email): bool {
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

function showAlert($message, $type = 'info'): string {
    $icon_map = [
        'success' => 'fas fa-check-circle',
        'danger' => 'fas fa-exclamation-triangle',
        'warning' => 'fas fa-exclamation-circle',
        'info' => 'fas fa-info-circle'
    ];
    $icon = $icon_map[$type] ?? $icon_map['info'];
    return "<div class='alert alert-{$type} alert-dismissible fade show' role='alert'>
                <i class='{$icon} me-2'></i>" . htmlspecialchars($message) . "
                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
            </div>";
}


function getAdminUserIds() {
    try {
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->query("SELECT id FROM users WHERE role = 'admin'");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        error_log('getAdminUserIds error: ' . $e->getMessage());
        return [];
    }
}

/**
 * Converts a number to its Thai text representation (BahtText).
 * @param float|int $number The number to convert.
 * @return string The Thai text representation of the number.
 */
function numberToThaiText($number)
{
    // Clean and format the number to ensure it has two decimal places
    $number = str_replace(',', '', $number);
    if (!is_numeric($number)) {
        return ''; // Return empty string if input is not numeric
    }
    $number = number_format((float)$number, 2, '.', '');

    [$integer_part, $fractional_part] = explode('.', $number);

    $thai_number_text = [
        '0' => 'ศูนย์', '1' => 'หนึ่ง', '2' => 'สอง', '3' => 'สาม', '4' => 'สี่',
        '5' => 'ห้า', '6' => 'หก', '7' => 'เจ็ด', '8' => 'แปด', '9' => 'เก้า'
    ];
    $thai_unit_text = ['', 'สิบ', 'ร้อย', 'พัน', 'หมื่น', 'แสน', 'ล้าน'];

    $convert_integer = function ($num_str) use (&$thai_number_text, &$thai_unit_text, &$convert_integer) {
        $result = '';
        $num_len = strlen($num_str);

        for ($i = 0; $i < $num_len; $i++) {
            $digit = $num_str[$i];
            $position = $num_len - $i - 1;

            if ($digit === '0') {
                if ($position === 0 && $num_len > 1) {
                    $result .= '';
                }
                continue;
            }

            if ($position > 6) { // Handle numbers larger than a million recursively
                $millions = substr($num_str, 0, $num_len - 6);
                $remaining = substr($num_str, $num_len - 6);
                return $convert_integer($millions) . 'ล้าน' . $convert_integer($remaining);
            }

            $unit = $thai_unit_text[$position];
            $digit_text = $thai_number_text[$digit];

            if ($position === 1 && $digit === '2') { // ยี่สิบ
                $digit_text = 'ยี่';
            } elseif ($position === 1 && $digit === '1') { // สิบ
                $digit_text = '';
            } elseif ($position === 0 && $digit === '1' && $num_len > 1) { // ...เอ็ด
                $digit_text = 'เอ็ด';
            }

            $result .= $digit_text . $unit;
        }
        return $result;
    };

    if ($integer_part == '0') {
        $integer_text = 'ศูนย์';
    } else {
        $integer_text = $convert_integer($integer_part);
    }

    $result_text = $integer_text . 'บาท';

    if ($fractional_part > 0) {
        $fractional_text = $convert_integer($fractional_part);
        // Handle case like .05 -> ห้าสตางค์ not ศูนย์ห้าสตางค์
        if (substr($fractional_part, 0, 1) == '0') {
            $fractional_text = $thai_number_text[substr($fractional_part, 1, 1)];
        }
         // Ensure we don't say "ศูนย์สตางค์" if the fractional part is '00'
        if ($fractional_text !== 'ศูนย์') {
           $result_text .= $fractional_text . 'สตางค์';
        } else {
             $result_text .= 'ถ้วน'; // If fractional part is 00, use 'ถ้วน'
        }
    } else {
        $result_text .= 'ถ้วน';
    }

    return $result_text;
}


function requireApiLogin() {
    // เริ่ม Session หากยังไม่เริ่ม
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // ตรวจสอบว่ามี user_id ใน session หรือไม่
    if (!isset($_SESSION['user_id'])) {
        // ตั้งค่า HTTP Status Code เป็น 401 Unauthorized
        http_response_code(401);
        // ตั้งค่า Content-Type เป็น JSON
        header('Content-Type: application/json');
        // ส่งข้อความ error ในรูปแบบ JSON
        echo json_encode(['success' => false, 'error' => 'Authentication required. Please login.']);
        // จบการทำงานทันที
        exit();
    }
}


// ==========================================================
// ========== ฟังก์ชันที่เพิ่มเข้ามาสำหรับระบบเปรียบเทียบขนส่ง ==========
// ==========================================================

/**
 * ฟังก์ชันสำหรับจัดการ URL ของโลโก้ให้ถูกต้อง
 * @param string|null $path เส้นทางของไฟล์โลโก้ที่เก็บในฐานข้อมูล
 * @return string URL ที่สมบูรณ์ของโลโก้
 */
function get_logo_url($path) {
    if (empty($path)) {
        // ถ้าไม่มีโลโก้ ให้ใช้รูปภาพสำรอง
        // ตรวจสอบให้แน่ใจว่าคุณมีไฟล์ placeholder.png ในโฟลเดอร์ public
        return BASE_URL . 'public/placeholder.png';
    }

    // ตรวจสอบว่าเป็น URL ที่สมบูรณ์ (http:// or https://) หรือไม่
    if (filter_var($path, FILTER_VALIDATE_URL)) {
        return $path; // ถ้าใช่, ใช้ URL นั้นโดยตรง
    }

    // ถ้าไม่ใช่, ให้ต่อ BASE_URL ข้างหน้า (และตัด / ที่อาจซ้ำซ้อนออก)
    return BASE_URL . ltrim($path, '/');
}

/**
 * ฟังก์ชันสำหรับจัดการ URL ของไฟล์อัปโหลด (เช่น Avatars, Post Media) ให้ถูกต้องและใช้ Localhost/BASE_URL แทนโดเมนเดิมได้
 * @param string|null $path เส้นทางที่ได้จากฐานข้อมูล
 * @return string URL ที่พร้อมใช้งาน
 */
function get_upload_url($path) {
    if (empty($path)) {
        return '';
    }

    // หากมีโดเมนเดิม เช่น bsexpress-erp:8002 ให้ตัดออกเหลือเพียงพาธสัมพัทธ์
    // ตัวอย่าง: https://bsexpress-erp:8002/uploads/posts/abc.png -> uploads/posts/abc.png
    if (preg_match('/https?:\/\/[^\/]+\/(uploads\/.*)/i', $path, $matches)) {
        $path = $matches[1];
    }

    // หากเป็น URL เต็มรูปแบบอื่นๆ ที่ไม่ใช่ uploads ให้ใช้ตัวเดิม
    if (filter_var($path, FILTER_VALIDATE_URL)) {
        return $path;
    }

    // ต่อ BASE_URL ข้างหน้า (ตัด / ซ้ำซ้อนออก)
    return BASE_URL . ltrim($path, '/');
}

/**
 * ดึงป้ายประเภทออเดอร์ตามพรีฟิกซ์ SO1 (ต้นทาง), SO2 (ปลายทาง), SO3 (เครดิต)
 * @param string|null $orderNo
 * @return string
 */
function getOrderTypeBadge(?string $orderNo): string {
    if (empty($orderNo)) return '';
    $orderNo = trim($orderNo);
    if (stripos($orderNo, 'SO1-') === 0) {
        return '<span class="badge" style="background-color: rgba(46, 125, 50, 0.12); color: #2e7d32; border: 1px solid rgba(46, 125, 50, 0.2); font-size: 0.72rem; font-weight: 600; padding: 3px 8px; border-radius: 4px; display: inline-inline-flex; align-items: center;"><i class="fas fa-arrow-circle-up me-1"></i>ต้นทาง</span>';
    } elseif (stripos($orderNo, 'SO2-') === 0) {
        return '<span class="badge" style="background-color: rgba(21, 101, 192, 0.12); color: #1565c0; border: 1px solid rgba(21, 101, 192, 0.2); font-size: 0.72rem; font-weight: 600; padding: 3px 8px; border-radius: 4px; display: inline-inline-flex; align-items: center;"><i class="fas fa-arrow-circle-down me-1"></i>ปลายทาง</span>';
    } elseif (stripos($orderNo, 'SO3-') === 0) {
        return '<span class="badge" style="background-color: rgba(239, 108, 0, 0.12); color: #ef6c00; border: 1px solid rgba(239, 108, 0, 0.2); font-size: 0.72rem; font-weight: 600; padding: 3px 8px; border-radius: 4px; display: inline-inline-flex; align-items: center;"><i class="fas fa-credit-card me-1"></i>เครดิต</span>';
    }
    return '';
}

