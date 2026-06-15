<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

requireLogin();
$staffManager = new DeliveryStaffManager();

// Get filter parameters from URL
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status = isset($_GET['status']) ? $_GET['status'] : '';

// Get filtered staff data
$data = $staffManager->getAllStaff($search, 1, 10000, $status); // get filtered staff
$all_staff = $data['staff'];

// Create filename based on filters
$filename = "delivery_staff";
if (!empty($search)) {
    $filename .= "_search_" . preg_replace('/[^a-zA-Z0-9]/', '_', $search);
}
if (!empty($status) && $status !== 'all') {
    $filename .= "_status_" . $status;
}
$filename .= ".xlsx";

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Delivery Staff');

// Header
$headers = ['ID', 'ชื่อ-สกุล', 'ชื่อเล่น', 'ประเภทพนักงาน', 'เบอร์โทร', 'ทะเบียนรถ'];
$sheet->fromArray($headers, null, 'A1');

// Data
$row = 2;
foreach ($all_staff as $staff) {
    $sheet->fromArray([
        $staff['id'],
        $staff['full_name'],
        $staff['nickname'],
        $staff['staff_type'],
        $staff['phone'],
        $staff['license_plate']
    ], null, 'A' . $row);
    $row++;
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');
$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
