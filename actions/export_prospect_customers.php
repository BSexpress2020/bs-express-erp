<?php
/**
 * สคริปต์สำหรับส่งออกข้อมูลลูกค้าเป็นไฟล์ Excel (.xlsx)
 * [ปรับปรุงล่าสุด] เพิ่มคอลัมน์จังหวัด และรวมข้อมูลหลักของลูกค้ากับข้อมูลกิจกรรมล่าสุด
 * [อัปเดต] เพิ่มคอลัมน์ "ประเภทลูกค้า" และเพิ่มเงื่อนไขการกรอง
 * ใช้ไลบรารี PhpSpreadsheet และรองรับการกรองข้อมูลทั้งหมด
 */

// --- 1. การตั้งค่าพื้นฐานและเรียกใช้ไฟล์ที่จำเป็น ---

// เปิดการแสดงผล Error เพื่อ Debug (ควรปิดใน Production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

// เรียกใช้ Autoloader ของ Composer เพื่อใช้งาน PhpSpreadsheet
require_once __DIR__ . '/../vendor/autoload.php';

// เรียกใช้ไฟล์เชื่อมต่อฐานข้อมูล
require_once __DIR__ . '/../includes/db.php'; 

// เรียกใช้ PhpSpreadsheet classes
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Font;

// --- 2. การดึงข้อมูลจากฐานข้อมูลตามตัวกรอง ---

try {
    $pdo = getPDO();

    // --- START: อัปเดต SQL ---
    // เพิ่ม pc.customer_type ใน SELECT statement
    $sql = "
        WITH RankedFollowups AS (
            SELECT
                pf.prospect_id,
                pf.followup_date,
                pf.followup_status,
                pf.note,
                ROW_NUMBER() OVER(PARTITION BY pf.prospect_id ORDER BY pf.followup_date DESC, pf.id DESC) as rn
            FROM
                prospect_followups pf
        )
        SELECT
            pc.name AS company_name,
            pc.contact_name,
            pc.phone,
            pc.address,
            pc.province,
            pc.customer_type, -- <-- เพิ่มคอลัมน์นี้
            pc.status,
            pc.product_type,
            pc.product_details,
            pc.created_at,
            pc.team_id,
            rf.followup_date AS latest_activity_date,
            rf.followup_status AS latest_status,
            rf.note AS latest_note
        FROM
            prospect_customers pc
        LEFT JOIN
            RankedFollowups rf ON pc.id = rf.prospect_id AND rf.rn = 1
        WHERE 1=1
    ";
    // --- END: อัปเดต SQL ---
            
    $params = [];

    // เพิ่มเงื่อนไขการค้นหา (Search)
    if (!empty($_GET['search'])) {
        $sql .= " AND (pc.name LIKE ? OR pc.address LIKE ? OR pc.contact_name LIKE ?)";
        $searchTerm = '%' . $_GET['search'] . '%';
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }

    // เพิ่มเงื่อนไขทีม (Team)
    if (!empty($_GET['team_id']) && is_numeric($_GET['team_id'])) {
        $sql .= " AND pc.team_id = ?";
        $params[] = (int)$_GET['team_id'];
    }

    // เพิ่มเงื่อนไขผู้รับผิดชอบ (Contact Person)
    if (!empty($_GET['contact_person'])) {
        $sql .= " AND pc.contact_name = ?";
        $params[] = $_GET['contact_person'];
    }
    
    // --- START: เพิ่มเติม ---
    // เพิ่มเงื่อนไขประเภทลูกค้า (Customer Type)
    if (!empty($_GET['customer_type'])) {
        $sql .= " AND pc.customer_type = ?";
        $params[] = $_GET['customer_type'];
    }
    // --- END: เพิ่มเติม ---

    // เพิ่มเงื่อนไขสถานะล่าสุด (Status from Followups)
    if (!empty($_GET['status'])) {
        $sql .= " AND rf.followup_status = ?";
        $params[] = $_GET['status'];
    }

    // เพิ่มเงื่อนไขวันที่สร้าง (Date From)
    if (!empty($_GET['date_from'])) {
        $sql .= " AND DATE(pc.created_at) >= ?";
        $params[] = $_GET['date_from'];
    }

    // เพิ่มเงื่อนไขวันที่สร้าง (Date To)
    if (!empty($_GET['date_to'])) {
        $sql .= " AND DATE(pc.created_at) <= ?";
        $params[] = $_GET['date_to'];
    }

    // เพิ่มเงื่อนไขวันที่กิจกรรมล่าสุด (Activity Date From)
    if (!empty($_GET['activity_date_from'])) {
        $sql .= " AND DATE(rf.followup_date) >= ?";
        $params[] = $_GET['activity_date_from'];
    }

    // เพิ่มเงื่อนไขวันที่กิจกรรมล่าสุด (Activity Date To)
    if (!empty($_GET['activity_date_to'])) {
        $sql .= " AND DATE(rf.followup_date) <= ?";
        $params[] = $_GET['activity_date_to'];
    }

    $sql .= " ORDER BY pc.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Exception $e) {
    // หากเกิดข้อผิดพลาดในการดึงข้อมูล ให้หยุดทำงานและแสดงข้อความ
    die("Database Error: " . $e->getMessage());
}


// --- 3. การสร้างไฟล์ Excel ด้วย PhpSpreadsheet ---

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Prospect Customers Report');

// --- START: อัปเดต Headers ---
// เพิ่มหัวข้อ "ประเภทลูกค้า" และขยับคอลัมน์อื่นๆ
$headers = [
    'A1' => 'ชื่อบริษัท/สาขา',
    'B1' => 'ผู้ติดต่อ',
    'C1' => 'เบอร์โทร',
    'D1' => 'ที่อยู่',
    'E1' => 'จังหวัด',
    'F1' => 'ประเภทลูกค้า', // <-- เพิ่ม
    'G1' => 'สถานะลูกค้า',
    'H1' => 'ประเภทสินค้า',
    'I1' => 'รายละเอียดสินค้า',
    'J1' => 'วันที่เพิ่ม',
    'K1' => 'วันที่กิจกรรมล่าสุด',
    'L1' => 'สถานะล่าสุด',
    'M1' => 'หมายเหตุล่าสุด'
];
// --- END: อัปเดต Headers ---

foreach ($headers as $cell => $value) {
    $sheet->setCellValue($cell, $value);
}

// กำหนดให้ตัวหนาครอบคลุมถึงคอลัมน์ M
$sheet->getStyle('A1:M1')->getFont()->setBold(true);

// วนลูปเพื่อใส่ข้อมูลลูกค้าลงในแต่ละแถว
$rowNumber = 2;
if (!empty($customers)) {
    foreach ($customers as $customer) {
        // --- START: อัปเดตการใส่ข้อมูล ---
        // เพิ่มข้อมูล "ประเภทลูกค้า" และขยับคอลัมน์
        $sheet->setCellValue('A' . $rowNumber, $customer['company_name']);
        $sheet->setCellValue('B' . $rowNumber, $customer['contact_name']);
        $sheet->setCellValue('C' . $rowNumber, $customer['phone']);
        $sheet->setCellValue('D' . $rowNumber, $customer['address']);
        $sheet->setCellValue('E' . $rowNumber, $customer['province']);
        $sheet->setCellValue('F' . $rowNumber, $customer['customer_type']); // <-- เพิ่ม
        $sheet->setCellValue('G' . $rowNumber, $customer['status']);
        $sheet->setCellValue('H' . $rowNumber, $customer['product_type']);
        $sheet->setCellValue('I' . $rowNumber, $customer['product_details']);
        $sheet->setCellValue('J' . $rowNumber, $customer['created_at']);
        $sheet->setCellValue('K' . $rowNumber, $customer['latest_activity_date']);
        $sheet->setCellValue('L' . $rowNumber, $customer['latest_status']);
        $sheet->setCellValue('M' . $rowNumber, $customer['latest_note']);
        // --- END: อัปเดตการใส่ข้อมูล ---
        $rowNumber++;
    }
}

// ปรับความกว้างของคอลัมน์อัตโนมัติถึงคอลัมน์ M
foreach (range('A', 'M') as $columnID) {
    $sheet->getColumnDimension($columnID)->setAutoSize(true);
}


// --- 4. การส่งไฟล์ให้เบราว์เซอร์ดาวน์โหลด ---

$filename = 'prospect_customers_report_' . date('Ymd_His') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');
header ('Expires: Mon, 26 Jul 1997 05:00:00 GMT'); 
header ('Last-Modified: '.gmdate('D, d M Y H:i:s').' GMT');
header ('Cache-Control: cache, must-revalidate');
header ('Pragma: public');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');

exit;