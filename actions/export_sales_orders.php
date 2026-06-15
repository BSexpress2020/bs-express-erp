<?php
/**
 * สคริปต์สำหรับส่งออกข้อมูลรายการยอดขาย (Sales Orders) เป็นไฟล์ Excel (.xlsx)
 * รองรับการกรองข้อมูลทั้งหมด
 */

ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/functions.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

requireLogin();

$currentUser = getCurrentUser();
$salesOrderManager = $currentUser['managers']['sales_order'] ?? null;

if (!$salesOrderManager) {
    die("Permission denied or SalesOrderManager not initialized.");
}

$filters = [
    'start_date' => sanitize($_GET['start_date'] ?? ''),
    'end_date' => sanitize($_GET['end_date'] ?? ''),
    'search' => sanitize($_GET['search'] ?? ''),
    'customer_group' => sanitize($_GET['customer_group'] ?? 'all'),
    'caretaker' => sanitize($_GET['caretaker'] ?? 'all'),
    'team_id' => sanitize($_GET['team_id'] ?? 'all'),
    'sort_by' => sanitize($_GET['sort_by'] ?? 'order_date'),
    'sort_order' => sanitize($_GET['sort_order'] ?? 'DESC'),
];

// ดึงข้อมูลทั้งหมดโดยไม่แบ่งหน้า (ใช้ limit สูงมาก)
$data = $salesOrderManager->getAllSalesOrders($filters, 1, 100000);
$orders = $data['orders'] ?? [];

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Sales Orders');

// หัวตาราง (Headers)
$headers = [
    'A1' => 'ID',
    'B1' => 'Tracking',
    'C1' => 'ผู้ให้บริการส่ง',
    'D1' => 'เลขออเดอร์',
    'E1' => 'ชนิดบริการ',
    'F1' => 'วันที่ออเดอร์',
    'G1' => 'วันที่ตัดรอบ',
    'H1' => 'กลุ่มสาขา',
    'I1' => 'ที่เก็บปัจจุบัน',
    'J1' => 'ประเภท',
    'K1' => 'เลขอ้าง',
    'L1' => 'Sales',
    'M1' => 'สาขา',
    'N1' => 'ผู้ส่ง',
    'O1' => 'เงื่อนไขชำระ',
    'P1' => 'วิธีชำระ',
    'Q1' => 'บัญชีธนาคาร BS',
    'R1' => 'ธนาคาร BS',
    'S1' => 'รายละเอียดพัสดุ',
    'T1' => 'นน.(กก.)',
    'U1' => 'กว้าง(ซม.)',
    'V1' => 'ยาว(ซม.)',
    'W1' => 'สูง(ซม.)',
    'X1' => 'จำนวน',
    'Y1' => 'ราคาต่อหน่วย',
    'Z1' => 'หน่วย',
    'AA1' => 'COD',
    'AB1' => 'COD (รับจริง)',
    'AC1' => 'อัตราค่าคอมมิชชั่น',
    'AD1' => 'ยอดออเดอร์',
    'AE1' => 'ยอดใบคุม',
    'AF1' => 'ยอดปลายทาง',
    'AG1' => 'กำไรสุทธิ',
    'AH1' => 'ส่วนลด',
    'AI1' => 'Loc ปัจจุบัน',
    'AJ1' => 'ผู้รับ',
    'AK1' => 'เบอร์ผู้ส่ง',
    'AL1' => 'เบอร์ผู้รับ',
    'AM1' => 'ที่อยู่ผู้รับ (ย่อ)',
    'AN1' => 'ที่อยู่ผู้รับ',
    'AO1' => 'ถูกล๊อคโดยใบคุม',
    'AP1' => 'วันส่งสำเร็จ',
    'AQ1' => 'ใบคุมล่าสุด',
    'AR1' => 'คนขับล่าสุด',
    'AS1' => 'เบอร์โทรคนขับล่าสุด',
    'AT1' => 'หมายเหตุเครือข่าย',
    'AU1' => 'จังหวัด',
    'AV1' => 'ภูมิภาค',
    'AW1' => 'Created by',
    'AX1' => 'Created date',
];

foreach ($headers as $cell => $value) {
    $sheet->setCellValue($cell, $value);
}

$sheet->getStyle('A1:AX1')->getFont()->setBold(true);

$rowNumber = 2;
foreach ($orders as $order) {
    $sheet->setCellValue('A' . $rowNumber, $order['id']);
    $sheet->setCellValue('B' . $rowNumber, $order['tracking_no']);
    $sheet->setCellValue('C' . $rowNumber, $order['shipper_provider']);
    $sheet->setCellValue('D' . $rowNumber, $order['order_no']);
    $sheet->setCellValue('E' . $rowNumber, $order['service_type']);
    $sheet->setCellValue('F' . $rowNumber, $order['order_date']);
    $sheet->setCellValue('G' . $rowNumber, $order['cutoff_date']);
    $sheet->setCellValue('H' . $rowNumber, $order['branch_group']);
    $sheet->setCellValue('I' . $rowNumber, $order['current_storage']);
    $sheet->setCellValue('J' . $rowNumber, $order['payment_type']);
    $sheet->setCellValue('K' . $rowNumber, $order['ref_no']);
    $sheet->setCellValue('L' . $rowNumber, $order['sales']);
    $sheet->setCellValue('M' . $rowNumber, $order['branch_name']);
    $sheet->setCellValue('N' . $rowNumber, $order['sender_name']);
    $sheet->setCellValue('O' . $rowNumber, $order['payment_term']);
    $sheet->setCellValue('P' . $rowNumber, $order['payment_method']);
    $sheet->setCellValue('Q' . $rowNumber, $order['bs_bank_account']);
    $sheet->setCellValue('R' . $rowNumber, $order['bs_bank']);
    $sheet->setCellValue('S' . $rowNumber, $order['parcel_details']);
    $sheet->setCellValue('T' . $rowNumber, $order['weight']);
    $sheet->setCellValue('U' . $rowNumber, $order['width']);
    $sheet->setCellValue('V' . $rowNumber, $order['length']);
    $sheet->setCellValue('W' . $rowNumber, $order['height']);
    $sheet->setCellValue('X' . $rowNumber, $order['quantity']);
    $sheet->setCellValue('Y' . $rowNumber, $order['unit_price']);
    $sheet->setCellValue('Z' . $rowNumber, $order['unit_name']);
    $sheet->setCellValue('AA' . $rowNumber, $order['cod_amount']);
    $sheet->setCellValue('AB' . $rowNumber, $order['cod_actual']);
    $sheet->setCellValue('AC' . $rowNumber, $order['commission_rate']);
    $sheet->setCellValue('AD' . $rowNumber, $order['order_total']);
    $sheet->setCellValue('AE' . $rowNumber, $order['voucher_total']);
    $sheet->setCellValue('AF' . $rowNumber, $order['dest_collect_amount']);
    $sheet->setCellValue('AG' . $rowNumber, $order['net_profit']);
    $sheet->setCellValue('AH' . $rowNumber, $order['discount']);
    $sheet->setCellValue('AI' . $rowNumber, $order['current_loc']);
    $sheet->setCellValue('AJ' . $rowNumber, $order['receiver_name']);
    $sheet->setCellValue('AK' . $rowNumber, $order['sender_phone']);
    $sheet->setCellValue('AL' . $rowNumber, $order['receiver_phone']);
    $sheet->setCellValue('AM' . $rowNumber, $order['receiver_address_abbr']);
    $sheet->setCellValue('AN' . $rowNumber, $order['receiver_address']);
    $sheet->setCellValue('AO' . $rowNumber, $order['locked_by_voucher']);
    $sheet->setCellValue('AP' . $rowNumber, $order['delivered_date']);
    $sheet->setCellValue('AQ' . $rowNumber, $order['latest_voucher']);
    $sheet->setCellValue('AR' . $rowNumber, $order['latest_driver']);
    $sheet->setCellValue('AS' . $rowNumber, $order['latest_driver_phone']);
    $sheet->setCellValue('AT' . $rowNumber, $order['network_notes']);
    $sheet->setCellValue('AU' . $rowNumber, $order['province']);
    $sheet->setCellValue('AV' . $rowNumber, $order['region']);
    $sheet->setCellValue('AW' . $rowNumber, $order['created_by']);
    $sheet->setCellValue('AX' . $rowNumber, $order['created_date']);
    $rowNumber++;
}

// ปรับความกว้างของคอลัมน์อัตโนมัติถึงคอลัมน์ AX
foreach (range('A', 'Z') as $columnID) {
    $sheet->getColumnDimension($columnID)->setAutoSize(true);
}
foreach (range('A', 'X') as $col) {
    $sheet->getColumnDimension('A' . $col)->setAutoSize(true);
}

$filename = 'sales_orders_export_' . date('Ymd_His') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('Cache-Control: cache, must-revalidate');
header('Pragma: public');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;
