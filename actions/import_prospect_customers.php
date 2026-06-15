<?php
// actions/import_prospect_customers.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/functions.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

requireLogin();

function redirect_with_message($message, $type = 'danger') {
    $_SESSION['toast_message'] = $message;
    $_SESSION['toast_type'] = $type;
    header('Location: ' . BASE_URL . 'index.php?page=prospect_customers');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['import_prospect_customers'])) {
    redirect_with_message('คำขอไม่ถูกต้อง');
}

if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
    redirect_with_message('ไม่พบไฟล์ที่อัปโหลด หรือเกิดข้อผิดพลาด');
}

$filePath = $_FILES['excel_file']['tmp_name'];

try {
    $pdo = getPDO();
    $spreadsheet = IOFactory::load($filePath);
    $sheet = $spreadsheet->getActiveSheet();
    $highestRow = $sheet->getHighestDataRow();

    if ($highestRow <= 1) {
        redirect_with_message('ไฟล์ที่อัปโหลดไม่มีข้อมูล', 'warning');
    }
    
    $pdo->beginTransaction();

    // --- START: อัปเดต SQL ---
    // เพิ่ม customer_type เข้าไปในรายการคอลัมน์และ VALUES
    $customerSql = "INSERT INTO prospect_customers 
                      (name, product_type, product_details, contact_name, customer_type, address, province, team_id, phone, line_id, website, note, created_at, updated_at, created_by) 
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    // --- END: อัปเดต SQL ---
    $customerStmt = $pdo->prepare($customerSql);

    // Prepare SQL for finding team ID (ส่วนนี้ยังคงเดิม)
    $teamSql = "SELECT id FROM prospect_teams WHERE name = ?";
    $teamStmt = $pdo->prepare($teamSql);

    $importedCount = 0;
    $errorCount = 0;
    $errorMessages = [];
    $userId = $_SESSION['user_id'];
    $currentDateTime = date('Y-m-d H:i:s');

    // เริ่มจากแถวที่ 2 เพื่อข้ามหัวตาราง
    for ($row = 2; $row <= $highestRow; $row++) {
        // *** อ่านข้อมูลจากคอลัมน์ A ถึง L ***
        $company_name    = trim($sheet->getCell('A' . $row)->getValue());
        $product_type    = trim($sheet->getCell('B' . $row)->getValue());
        $product_details = trim($sheet->getCell('C' . $row)->getValue());
        $contact_person  = trim($sheet->getCell('D' . $row)->getValue());
        $address         = trim($sheet->getCell('E' . $row)->getValue());
        $province        = trim($sheet->getCell('F' . $row)->getValue());
        $team_name       = trim($sheet->getCell('G' . $row)->getValue());
        $phone           = trim($sheet->getCell('H' . $row)->getValue());
        $line_id         = trim($sheet->getCell('I' . $row)->getValue());
        $website         = trim($sheet->getCell('J' . $row)->getValue());
        $note            = trim($sheet->getCell('K' . $row)->getValue());
        
        // --- START: เพิ่มเติม ---
        // อ่านข้อมูล 'ประเภทลูกค้า' จากคอลัมน์ L
        $customer_type   = trim($sheet->getCell('L' . $row)->getValue());

        // (แนะนำ) ตรวจสอบความถูกต้องของข้อมูล ถ้าไม่ใช่ 'New' หรือ 'Old' ให้กำหนดค่าเริ่มต้น
        if (!in_array($customer_type, ['New', 'Old'])) {
            $customer_type = 'Old'; // กำหนดให้เป็น 'ลูกค้าเก่า' เป็นค่าเริ่มต้น
        }
        // --- END: เพิ่มเติม ---

        // --- VALIDATION (ตรรกะการตรวจสอบข้อมูลบังคับยังคงเดิม) ---
        if (empty($company_name) || empty($province) || empty($team_name)) {
            $errorCount++;
            $errorMessages[] = "แถวที่ $row: ข้ามไปเนื่องจากข้อมูล 'ชื่อบริษัท', 'จังหวัด' หรือ 'ทีม' ว่างเปล่า";
            continue; // ข้ามแถวนี้ไป
        }

        // --- TEAM NAME TO ID LOOKUP (ส่วนนี้ยังคงเดิม) ---
        $teamStmt->execute([$team_name]);
        $team = $teamStmt->fetch(PDO::FETCH_ASSOC);

        if (!$team) {
            $errorCount++;
            $errorMessages[] = "แถวที่ $row: ไม่พบทีมชื่อ '$team_name' ในระบบ";
            continue; // ข้ามแถวนี้ไปหากไม่พบทีม
        }
        $team_id = $team['id'];

        // --- START: อัปเดต Execute ---
        // เพิ่ม $customer_type เข้าไปใน array ตามลำดับของ SQL
        $customerStmt->execute([
            $company_name,
            $product_type,
            $product_details,
            $contact_person,
            $customer_type,    // <-- เพิ่มข้อมูลใหม่ตรงนี้
            $address,
            $province,
            $team_id,
            $phone,
            $line_id,
            $website,
            $note,
            $currentDateTime, // created_at
            $currentDateTime, // updated_at
            $userId           // created_by
        ]);
        // --- END: อัปเดต Execute ---
        $importedCount++;
    }

    $pdo->commit();

    // --- FINAL MESSAGE (ส่วนนี้ยังคงเดิม) ---
    $message = "นำเข้าข้อมูลสำเร็จ {$importedCount} รายการ";
    $type = 'success';

    if ($errorCount > 0) {
        $message .= ", พบข้อผิดพลาด {$errorCount} รายการ (ถูกข้าม)";
        $type = ($importedCount > 0) ? 'warning' : 'danger';
        error_log("Import Errors: " . implode("\n", $errorMessages));
    }
    
    if ($importedCount === 0 && $errorCount === 0) {
        $message = 'ไม่พบข้อมูลที่สามารถนำเข้าได้ในไฟล์';
        $type = 'warning';
    }

    redirect_with_message($message, $type);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Import Error: ' . $e->getMessage());
    redirect_with_message('เกิดข้อผิดพลาดร้ายแรงระหว่างการนำเข้า: ' . $e->getMessage());
}
?>