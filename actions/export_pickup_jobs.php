<?php
// actions/export_pickup_jobs.php
ob_start(); // << เพิ่มบรรทัดนี้เข้ามาเป็นบรรทัดแรกสุด

// 1. เรียกใช้ Autoloader ของ Composer และไฟล์ที่จำเป็น
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/functions.php';

// ใช้ PhpSpreadsheet classes
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

// 2. ตรวจสอบการ Login
requireLogin();

// 3. รวบรวม Filter จาก GET Parameters (เหมือนในหน้าหลัก)
$filters = [
    'start_date' => $_GET['start_date'] ?? date('Y-m-d'),
    'end_date' => $_GET['end_date'] ?? date('Y-m-d'),
    'search' => sanitize($_GET['search'] ?? ''),
    'pickup_status' => sanitize($_GET['pickup_status'] ?? 'all'),
    'printed_status' => sanitize($_GET['printed_status'] ?? 'all'),
    'control_sheet_status' => sanitize($_GET['control_sheet_status'] ?? 'all'),
    'call_request_status' => sanitize($_GET['call_request_status'] ?? 'all'),
];

// 4. ดึงข้อมูลทั้งหมดที่ตรงตามเงื่อนไข (ไม่แบ่งหน้า)
$jobManager = new PickupJobManager();
// *** สำคัญ: เราต้องมี Method ใหม่ใน Manager ที่ดึงข้อมูลทั้งหมด ไม่ใช่แค่หน้าเดียว ***
// ให้เพิ่ม Method นี้ใน PickupJobManager.php (โค้ดอยู่ด้านล่าง)
$allJobs = $jobManager->getAllJobsForExport($filters); 

// 5. สร้าง Spreadsheet object
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Pickup Jobs');

// 6. กำหนดหัวข้อคอลัมน์
$headers = [
    'วันที่เข้ารับ', 'เลขที่ใบคุม', 'รหัสสาขา', 'ชื่อจุดเข้ารับพัสดุ', 'กลุ่มลูกค้า',
    'พนักงานขับรถ', 'สถานะเข้ารับ', 'สถานะพิมพ์', 'สถานะใบคุม', 'สถานะเรียกรถ',
    'พนักงานเรียกรถ', 'หมายเหตุ'
];

$sheet->fromArray($headers, NULL, 'A1');

// 7. จัดสไตล์หัวข้อ
$headerStyle = [
    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '4F81BD']],
    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
];
$sheet->getStyle('A1:L1')->applyFromArray($headerStyle);

// 8. วนลูปเพื่อเติมข้อมูล
$row = 2; // เริ่มต้นที่แถวที่ 2
foreach ($allJobs as $job) {
    // จัดรูปแบบข้อมูลให้สวยงาม
    $jobDate = (new DateTime($job['job_date']))->format('d/m/Y');
    $locationName = $job['location_name'] ?: $job['branch_name'];
    $callStatus = $job['call_request_status'] === 'No' ? 'ยังไม่เรียก' : 'เรียกแล้ว';

    $dataRow = [
        $jobDate,
        $job['control_number'],
        $job['branch_code'],
        $locationName,
        $job['customer_group'],
        $job['driver_name'],
        $job['pickup_status'],
        $job['printed_status'],
        $job['control_sheet_status'],
        $callStatus,
        $job['calling_staff_name'],
        $job['notes']
    ];
    
    $sheet->fromArray($dataRow, NULL, 'A' . $row);
    // ตั้งค่าคอลัมน์รหัสสาขาเป็น Text เพื่อป้องกันการเปลี่ยนเป็นตัวเลขวิทยาศาสตร์
    $sheet->getCell('C' . $row)->setValueExplicit($job['branch_code'], DataType::TYPE_STRING);
    
    $row++;
}

// 9. ปรับขนาดคอลัมน์อัตโนมัติ
foreach (range('A', 'L') as $columnID) {
    $sheet->getColumnDimension($columnID)->setAutoSize(true);
}

// 10. สร้างไฟล์ Excel และส่งให้ผู้ใช้ดาวน์โหลด
$fileName = 'pickup_jobs_export_' . date('Y-m-d') . '.xlsx';

ob_end_clean(); // << เพิ่มบรรทัดนี้เข้ามาเพื่อล้าง buffer ที่อาจมีขยะปนอยู่

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $fileName . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;