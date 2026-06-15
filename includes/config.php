<?php
// includes/config.php

// --- Environment (ตั้งค่านี้ก่อนอื่น เพราะ error reporting ขึ้นกับค่านี้) ---
define('ENVIRONMENT', 'development'); // เปลี่ยนเป็น 'production' บน server จริง

// --- Error Reporting (ปิดอัตโนมัติเมื่อเป็น production) ---
if (ENVIRONMENT === 'production') {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(0);
} else {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
}

// --- Session ---
if (session_status() == PHP_SESSION_NONE) {
    // ป้องกัน CSRF ระดับคุกกี้: ไม่ส่งคุกกี้ login ไปกับคำขอข้ามเว็บ (SameSite=Lax)
    // + HttpOnly กัน JS อ่านคุกกี้ ; secure อัตโนมัติเมื่อใช้ HTTPS (LAN/HTTP ยังใช้งานได้)
    $cookieSecure = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $cookieSecure,
    ]);
    session_start();
}

// --- API Keys (โหลดจาก config.local.php ซึ่งไม่ commit ขึ้น git) ---
$local_config = __DIR__ . '/config.local.php';
if (file_exists($local_config)) {
    require_once $local_config;
} else {
    // fallback: อ่านจาก environment variable แทน
    if (!defined('GEMINI_API_KEY')) {
        define('GEMINI_API_KEY', getenv('GEMINI_API_KEY') ?: '');
    }
}

// --- Base URL ---
$project_subdirectory = '/'; 
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || $_SERVER['SERVER_PORT'] == 443) ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'];
if (!empty($project_subdirectory) && $project_subdirectory !== '/' && strpos($project_subdirectory, '/') !== 0) {
    $project_subdirectory = '/' . $project_subdirectory;
}
$project_subdirectory = rtrim($project_subdirectory, '/') . '/';
define('BASE_URL', $protocol . $host . $project_subdirectory);

// --- Database Configuration (SQLite / MySQL) ---
if (!defined('DB_TYPE')) {
    define('DB_TYPE', 'sqlite');
}

if (DB_TYPE === 'sqlite') {
    // ลำดับการกำหนด DB_PATH:
    //   1) config.local.php กำหนด DB_PATH เอง (production: ชี้ออกนอก web root)
    //   2) environment variable DB_PATH
    //   3) ค่า default ในโปรเจกต์ (สำหรับ dev เท่านั้น — อยู่ใต้ web root)
    // หมายเหตุความปลอดภัย: บน production (Synology/nginx) ต้องตั้ง DB_PATH ให้ชี้
    // ไปยังโฟลเดอร์ "นอก web root" เพราะ .htaccess ใช้ไม่ได้กับ nginx
    if (!defined('DB_PATH')) {
        $env_db_path = getenv('DB_PATH');
        if ($env_db_path !== false && $env_db_path !== '') {
            define('DB_PATH', $env_db_path);
        } else {
            define('DB_PATH', __DIR__ . '/../database/app_database.sqlite');
        }
    }

    // --- START: ตรวจสอบเส้นทางและสิทธิ์ของไฟล์ SQLite (สำคัญ) ---
    $db_file = DB_PATH;
    $db_dir = dirname($db_file);

    if (!is_dir($db_dir)) {
        http_response_code(500);
        header('Content-Type: application/json');
        exit(json_encode([
            'success' => false,
            'error' => 'FATAL CONFIG ERROR: ไม่พบโฟลเดอร์สำหรับเก็บฐานข้อมูล',
            'path_checked' => $db_dir,
            'suggestion' => 'กรุณาตรวจสอบว่ามีโฟลเดอร์ชื่อ "database" อยู่ในระดับเดียวกับโฟลเดอร์ "includes" และ "pages"'
        ]));
    }

    if (!file_exists($db_file)) {
        http_response_code(500);
        header('Content-Type: application/json');
        exit(json_encode([
            'success' => false,
            'error' => 'FATAL CONFIG ERROR: ไม่พบไฟล์ฐานข้อมูล SQLite',
            'path_checked' => $db_file,
            'suggestion' => 'กรุณาตรวจสอบว่ามีไฟล์ "app_database.sqlite" อยู่ในโฟลเดอร์ "database"'
        ]));
    }

    if (!is_writable($db_dir) || !is_writable($db_file)) {
        http_response_code(500);
        header('Content-Type: application/json');
        exit(json_encode([
            'success' => false,
            'error' => 'FATAL CONFIG ERROR: เว็บเซิร์ฟเวอร์ไม่มีสิทธิ์เขียนข้อมูลลงในไฟล์ฐานข้อมูลหรือโฟลเดอร์',
            'suggestion' => 'กรุณาตั้งค่า Permission (CHMOD) ของโฟลเดอร์ "database" และไฟล์ "app_database.sqlite" ให้เว็บเซิร์ฟเวอร์สามารถเขียนได้ (เช่น 775 หรือ 777 สำหรับการทดสอบ)',
            'file_path' => $db_file,
            'directory_path' => $db_dir,
            'file_is_writable' => is_writable($db_file),
            'dir_is_writable' => is_writable($db_dir)
        ]));
    }
    // --- END: ตรวจสอบเส้นทางและสิทธิ์ของไฟล์ SQLite ---
} else {
    // MySQL Config Fallbacks
    if (!defined('DB_HOST')) define('DB_HOST', '127.0.0.1');
    if (!defined('DB_NAME')) define('DB_NAME', 'bs_admin');
    if (!defined('DB_USER')) define('DB_USER', 'root');
    if (!defined('DB_PASS')) define('DB_PASS', '');
    if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');
}

// --- Error Reporting ---
// (ย้ายการตรวจสอบไปไว้ด้านบนแล้ว ส่วนนี้จึงไม่จำเป็นต้องทำงานอีก)

// --- Timezone ---
date_default_timezone_set('Asia/Bangkok');

