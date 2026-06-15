<?php
// Load Composer's autoloader for PhpSpreadsheet library
require_once __DIR__ . '/../vendor/autoload.php';
// Load project's core functions and database connection
require_once __DIR__ . '/../includes/functions.php';

// Import necessary classes from PhpSpreadsheet
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

// 1. Security Check: Ensure only admin users can access this script.
requireAdmin();

// 2. Data Fetching: Get all user data from the database.
$userManager = new UserManager();
// Corrected call: Pass an empty string '' instead of NULL for the search term
// to match the function's type hint (string).
// The -1 for the limit parameter tells the function to fetch all records.
$allUsersData = $userManager->getAllUsers('', 1, -1); 
$users = $allUsersData['users'];

// 3. Spreadsheet Creation: Initialize a new Spreadsheet object.
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Users');

// 4. Set Headers: Define the column headers for the Excel file.
$headers = ['ID', 'Username', 'ชื่อ-นามสกุล', 'อีเมล', 'บทบาท (Role)', 'สถานะ (Status)', 'วันที่สมัคร (Created At)'];
$sheet->fromArray($headers, NULL, 'A1');

// 5. Style Headers: Make the header row bold and centered.
$headerStyle = $sheet->getStyle('A1:G1');
$headerStyle->getFont()->setBold(true)->setSize(12);
$headerStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

// 6. Populate Data: Loop through the user data and add it to the sheet.
$rowIndex = 2; // Start from the second row, after the headers
foreach ($users as $user) {
    // Prepare data for the current row
    $status = $user['is_approved'] ? 'อนุมัติแล้ว' : 'รออนุมัติ';
    $userData = [
        $user['id'],
        $user['username'],
        $user['full_name'],
        $user['email'],
        ucfirst($user['role']),
        $status,
        date('Y-m-d H:i:s', strtotime($user['created_at'])) // Format date for consistency
    ];
    // Add the row data to the sheet
    $sheet->fromArray($userData, NULL, 'A' . $rowIndex);
    $rowIndex++;
}

// 7. Auto-size Columns: Adjust column widths for better readability.
foreach (range('A', 'G') as $columnID) {
    $sheet->getColumnDimension($columnID)->setAutoSize(true);
}

// 8. File Output: Create the Excel writer and send the file to the browser for download.
$writer = new Xlsx($spreadsheet);
$filename = 'users_export_' . date('Ymd_His') . '.xlsx';

// Set HTTP headers to prompt a file download
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment;filename="' . $filename . '"');
header('Cache-Control: max-age=0');

// Save the file to PHP's output stream
$writer->save('php://output');
exit();
