<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/marketing_content_template.php
// ปิดการแสดง Error เพื่อป้องกันข้อความ HTML หลุดเข้าไปในไฟล์ CSV
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(0); // ปิด Error Reporting ทั้งหมดสำหรับไฟล์ดาวน์โหลดนี้

// ล้าง Buffer ที่อาจมีข้อความก่อนหน้าตกค้าง
while (ob_get_level()) {
    ob_end_clean();
}
ob_start();

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=marketing_content_template.csv');

// สร้าง output stream
$output = fopen('php://output', 'w');

// ใส่ BOM เพื่อให้ Excel อ่านภาษาไทยออก (ป้องกันภาษาต่างดาว)
fputs($output, "\xEF\xBB\xBF");

// หัวตาราง (Header)
$header = [
    'วันที่เผยแพร่ (YYYY-MM-DD)',   // col 0
    'ประเภท (video/post/short)',  // col 1
    'หัวข้อ (Topic)',             // col 2
    'หมวดหมู่ (Category)',        // col 3
    'รายละเอียด (Detail)',        // col 4
    'ลิงก์ (Link URL)',           // col 5
    'ผู้รับผิดชอบ (Responsible)', // col 6
    'แพลตฟอร์ม (Platform)',       // col 7
    'สถานะ (done/todo/draft)',    // col 8
    'ยอดคนดู (Views)',            // col 9
    'ผู้ติดตาม (Followers)',      // col 10
    'ยอดไลค์ (Likes)',            // col 11
    'ยอดคอมเมนต์ (Comments)',     // col 12
    'ยอดบันทึก (Saves)',          // col 13
    'ยอดแชร์ (Shares)'            // col 14
];

// ใช้ fputcsv พร้อมระบุ escape parameter (ตัวที่ 5) เป็น backslash เพื่อแก้ปัญหา Deprecated ใน PHP 8+
fputcsv($output, $header, ",", "\"", "\\");

// ตัวอย่างข้อมูลแถวที่ 1 (Post)
$row1 = [
    date('Y-m-d'), 
    'post', 
    'ตัวอย่าง: โปรโมชั่นประจำเดือน', 
    'Promotion', 
    'รายละเอียดโปรโมชั่นลด 50% สำหรับสมาชิกใหม่', 
    'https://facebook.com/page/posts/123456', 
    'Admin', 
    'Facebook', 
    'todo', 
    0, 0, 0, 0, 0, 0
];
fputcsv($output, $row1, ",", "\"", "\\");

// ตัวอย่างข้อมูลแถวที่ 2 (Video)
$row2 = [
    date('Y-m-d'), 
    'video', 
    'ตัวอย่าง: รีวิวสินค้าใหม่แกะกล่อง', 
    'Review', 
    'คลิปแกะกล่องสินค้า Model X ความยาว 3 นาที', 
    'https://tiktok.com/@user/video/987654', 
    'Editor A', 
    'TikTok', 
    'done', 
    1500, 10, 50, 5, 2, 1
];
fputcsv($output, $row2, ",", "\"", "\\");

fclose($output);
exit;