<?php
// ที่อยู่ไฟล์: actions/download_error.php
date_default_timezone_set('Asia/Bangkok');

// *** START: แก้ไข Path ***
// เปลี่ยนจาก session_check.php เป็น functions.php (ตามไฟล์ create_job.php)
// ไฟล์ functions.php นี้ *ต้อง* มี session_start() และ requireLogin()
require_once __DIR__ . '/../includes/functions.php';
// *** END: แก้ไข Path ***

requireLogin(); // ตรวจสอบว่า Login หรือยัง

// ดึงชื่อไฟล์จาก Session ตาม filetype
$filetype = $_GET['filetype'] ?? 'default';
$sessionKey = null;
$prefix = null;

if ($filetype === 'sales_order') {
    $sessionKey = 'import_error_file'; // ต้องตรงกับที่ SalesOrderManager ตั้ง
    $prefix = 'sales_order_errors_'; // เพื่อความปลอดภัย
}

if (!$sessionKey || empty($_SESSION[$sessionKey]) || !$prefix) {
    error_log("Download Error: No session key or prefix for filetype '{$filetype}'.");
    die('ไม่พบไฟล์ หรือ Session หมดอายุ (Key Error)');
}

$filename = basename($_SESSION[$sessionKey]); // ป้องกัน Path Traversal

// ตรวจสอบว่าชื่อไฟล์ถูกต้องตาม Format
if (!str_starts_with($filename, $prefix)) {
    error_log("Download Error: Invalid filename format. Expected prefix '{$prefix}' but got '{$filename}'.");
    die('ชื่อไฟล์ไม่ถูกต้อง (Format Error)');
}

// ที่อยู่โฟลเดอร์ Temp (ต้องตรงกับที่ SalesOrderManager บันทึก)
$tempDir = __DIR__ . '/../uploads/temp/';
$fullPath = $tempDir . $filename;

if (file_exists($fullPath)) {
    // ส่งไฟล์ให้ดาวน์โหลด
    header('Content-Description: File Transfer');
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($fullPath));
    
    flush(); // Flush system output buffer
    readfile($fullPath);
    
    // ลบไฟล์หลังจากดาวน์โหลด
    unlink($fullPath);
    // เคลียร์ Session
    unset($_SESSION[$sessionKey]);
    
    exit;
} else {
    error_log("Download Error: File not found at path '{$fullPath}'.");
    unset($_SESSION[$sessionKey]);
    die('ไม่พบไฟล์บนเซิร์ฟเวอร์ (อาจถูกดาวน์โหลดไปแล้ว หรือ path ผิด)');
}
