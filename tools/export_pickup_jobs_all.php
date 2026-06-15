<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// รับ filter จาก GET (หรือจะไม่ใช้ filter ก็ได้)
$filters = [
    'start_date' => $_GET['start_date'] ?? '',
    'end_date' => $_GET['end_date'] ?? '',
    'search' => sanitize($_GET['search'] ?? ''),
    'pickup_status' => sanitize($_GET['pickup_status'] ?? 'all'),
    'printed_status' => sanitize($_GET['printed_status'] ?? 'all'),
    'control_sheet_status' => sanitize($_GET['control_sheet_status'] ?? 'all'),
    'call_request_status' => sanitize($_GET['call_request_status'] ?? 'all'),
];

$jobManager = new PickupJobManager();
$data = $jobManager->getAllJobs($filters, 1, 10000); // ดึงสูงสุด 10,000 รายการ
$jobs = $data['jobs'];

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();

// Header
$headers = [
    'วันที่เข้ารับ', 'เลขที่ใบคุม', 'รหัสสาขา', 'ชื่อจุดเข้ารับพัสดุ', 'กลุ่มลูกค้า',
    'พนักงานขับรถ', 'สถานะเข้ารับ', 'สถานะพิมพ์', 'สถานะใบคุม', 'สถานะเรียกรถ',
    'พนักงานเรียกรถ', 'หมายเหตุ'
];
$sheet->fromArray($headers, null, 'A1');

// Data
$row = 2;
foreach ($jobs as $job) {
    $sheet->fromArray([
        (new DateTime($job['job_date']))->format('d/m/Y'),
        $job['control_number'],
        $job['branch_code'],
        $job['location_name'] ?: $job['branch_name'],
        $job['customer_group'],
        $job['driver_name'],
        $job['pickup_status'],
        $job['printed_status'],
        $job['control_sheet_status'],
        $job['call_request_status'] === 'No' ? 'ยังไม่เรียก' : 'เรียกแล้ว',
        $job['calling_staff_name'],
        $job['notes']
    ], null, 'A' . $row);
    $row++;
}

// Output
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="pickup_jobs_' . date('Ymd_His') . '.xlsx"');
header('Cache-Control: max-age=0');
$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
