<?php
// includes/api_guard.php
// ใส่บรรทัดแรกของทุก API endpoint เพื่อบังคับ login ก่อนเข้าถึงข้อมูล

require_once __DIR__ . '/functions.php';

if (!isLoggedIn()) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// บังคับตรวจ CSRF token สำหรับคำขอที่เปลี่ยนแปลงข้อมูล (POST/PUT/PATCH/DELETE)
// อ่าน token จาก header X-CSRF-Token หรือ field csrf_token (ดู requireCsrf())
requireCsrf();
