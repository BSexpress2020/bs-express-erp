<?php
require_once __DIR__ . '/../includes/functions.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

requireLogin();

try {
    // --- ส่วนที่ 1: รับค่า Filter จาก URL ---
    $filters = [];
    if (!empty($_GET['search'])) {
        $filters['search'] = $_GET['search'];
    }
    if (!empty($_GET['customer_group'])) {
        $filters['customer_group'] = $_GET['customer_group'];
    }
    // เพิ่มเงื่อนไขอื่นๆ ตามฟอร์มของคุณ
    
    // (Optional) หากฟังก์ชัน getAllCustomers รับค่า sort แยก
    $sortBy = !empty($_GET['sort_by']) ? $_GET['sort_by'] : 'id';
    $sortOrder = !empty($_GET['sort_order']) ? $_GET['sort_order'] : 'desc';

    // --- ส่วนที่ 2: ใช้ $filters ในการดึงข้อมูล ---
    $customerManager = new CustomerManager();
    // เปลี่ยนจาก [] เป็น $filters ที่เราสร้างขึ้น
    $allData = $customerManager->getAllCustomers($filters, 1, 99999); // << แก้ไขตรงนี้
    $customers = $allData['customers'];

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Customers');

    // --- Create Header Row ---
    $headers = [
        'id', 'branch_code', 'branch_name', 'customer_group', 'contact_name', 'phone', 
        'franchise_package', 'referrer_channel', 'caretaker', 'details',
        'location_name', 'address', 'location_link', 'coordinates', 'is_primary'
    ];
    $sheet->fromArray($headers, NULL, 'A1');

    // --- Populate Data Rows ---
    $rowNumber = 2;
    $locationManager = new CustomerLocationManager();

    foreach ($customers as $customer) {
        $locations = $locationManager->getLocationsForCustomer($customer['id']);
        
        if (empty($locations)) {
            $rowData = [
                $customer['id'], $customer['branch_code'], $customer['branch_name'], $customer['customer_group'],
                $customer['contact_name'], $customer['phone'], $customer['franchise_package'], 
                $customer['referrer_channel'], $customer['caretaker'], $customer['details']
            ];
            $sheet->fromArray($rowData, NULL, 'A' . $rowNumber);
            $rowNumber++;
        } else {
            foreach ($locations as $location) {
                $rowData = [
                    $customer['id'], $customer['branch_code'], $customer['branch_name'], $customer['customer_group'],
                    $customer['contact_name'], $customer['phone'], $customer['franchise_package'], 
                    $customer['referrer_channel'], $customer['caretaker'], $customer['details'],
                    $location['location_name'], $location['address'], $location['location_link'], 
                    $location['coordinates'], $location['is_primary'] ? '1' : '0'
                ];
                $sheet->fromArray($rowData, NULL, 'A' . $rowNumber);
                $rowNumber++;
            }
        }
    }

    // --- Set Headers for Download ---
    ob_end_clean(); 
    
    $filename = 'customers_export_' . date('Y-m-d') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');

    exit;

} catch (Exception $e) {
    ob_end_clean();
    die('Error exporting data: ' . $e->getMessage());
}