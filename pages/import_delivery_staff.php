<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

requireLogin();
$staffManager = new DeliveryStaffManager();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    $file = $_FILES['excel_file'];
    if ($file['error'] === UPLOAD_ERR_OK) {
        $tmpPath = $file['tmp_name'];
        try {
            $spreadsheet = IOFactory::load($tmpPath);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();
            // Assume first row is header
            for ($i = 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                if (empty($row[1])) continue; // skip if no name
                $data = [
                    'full_name' => sanitize($row[1]),
                    'nickname' => sanitize($row[2]),
                    'staff_type' => sanitize($row[3]),
                    'phone' => sanitize($row[4]),
                    'license_plate' => sanitize($row[5]),
                    'photo' => null
                ];
                $staffManager->saveStaff($data, null, getCurrentUser()['id']);
            }
            $_SESSION['form_message_delivery_staff'] = 'นำเข้าข้อมูลสำเร็จ';
        } catch (Exception $e) {
            $_SESSION['form_error_delivery_staff'] = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    } else {
        $_SESSION['form_error_delivery_staff'] = 'อัปโหลดไฟล์ไม่สำเร็จ';
    }
}
redirect(BASE_URL . 'pages/delivery_staff.php');
