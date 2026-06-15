<?php
require_once __DIR__ . '/../includes/api_guard.php';
/**
 * api/import_shipping_costs.php
 * API สำหรับนำเข้ายอดค่าขนส่งจากไฟล์ Excel โดยจับคู่เลขที่ใบคุม
 */
ob_start();
header('Content-Type: application/json; charset=utf-8');

$response = ['success' => false, 'error' => 'Unknown error'];

try {
    require_once __DIR__ . '/../includes/functions.php';
    
    // ตรวจสอบ method
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }
    
    // ตรวจสอบ login
    requireLogin();
    $currentUser = getCurrentUser();
    
    // ตรวจสอบสิทธิ์ (ถ้าต้องการ)
    // if ($currentUser['role'] !== 'admin') {
    //     throw new Exception('เฉพาะผู้ดูแลระบบเท่านั้น');
    // }
    
    // ตรวจสอบไฟล์
    if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('No file uploaded or upload error: ' . ($_FILES['excel_file']['error'] ?? 'unknown'));
    }

    $file = $_FILES['excel_file'];
    $allowedMimes = ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'application/vnd.ms-excel'];
    
    // อนุญาต CSV ก่อน
    if ($file['type'] !== 'text/csv' && !in_array($file['type'], $allowedMimes)) {
        throw new Exception('Invalid file type: ' . $file['type']);
    }

    // อ่านข้อมูลจากไฟล์
    $data = parseExcelFile($file['tmp_name'], $file['type']);
    
    if (empty($data)) {
        throw new Exception('File is empty or could not be read');
    }

    // นำเข้าข้อมูลเข้าฐานข้อมูล
    $result = importShippingCosts($data, $currentUser['id']);

    $response['success'] = true;
    $response['total_rows'] = $result['total_rows'];
    $response['matched'] = $result['matched'];
    $response['updated'] = $result['updated'];
    $response['skipped'] = $result['skipped'];
    $response['errors'] = $result['errors'];
    $response['message'] = sprintf(
        'นำเข้าสำเร็จ %d รายการ (พบตรง %d, ข้อผิดพลาด %d)',
        $result['updated'],
        $result['matched'],
        count($result['errors'])
    );

} catch (Throwable $e) {
    http_response_code(400);
    $response['error'] = $e->getMessage();
}

ob_end_clean();
echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit;

/**
 * อ่านข้อมูลจากไฟล์ Excel หรือ CSV
 */
function parseExcelFile(string $filePath, string $mimeType): array {
    $data = [];

    if ($mimeType === 'text/csv' || strpos($mimeType, 'csv') !== false) {
        // อ่านไฟล์ CSV - วิธีที่ง่ายที่สุด
        try {
            // ใช้ stream context เพื่อให้ NAS ทำงานได้ดี
            $content = file_get_contents($filePath);
            if ($content === false) {
                throw new Exception('Cannot read CSV file from ' . $filePath);
            }
            
            // แยกตามบรรทัด - ไม่ต้องแปลง encoding
            $lines = explode("\n", $content);
            
            if (count($lines) > 1) {
                array_shift($lines); // ข้ามหัวตาราง
            }
            
            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line)) continue;
                
                // แยกคอลัมน์ด้วย str_getcsv
                $cols = str_getcsv($line);
                if (count($cols) >= 2) {
                    $controlNumber = !empty($cols[0]) ? trim((string)$cols[0]) : '';
                    $shippingCost = !empty($cols[1]) ? trim((string)$cols[1]) : '';
                    
                    if (!empty($controlNumber)) {
                        $data[] = [
                            'control_number' => $controlNumber,
                            'total_shipping_cost' => !empty($shippingCost) ? (float)$shippingCost : null
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
            throw new Exception('CSV parsing error: ' . $e->getMessage());
        }
    } else {
        // อ่านไฟล์ XLSX โดยใช้ PhpSpreadsheet (ถ้าติดตั้ง) หรือใช้ CSV fallback
        try {
            if (class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
                $spreadsheet = PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
                $worksheet = $spreadsheet->getActiveSheet();
                
                $rows = $worksheet->toArray();
                // ข้ามหัวตาราง
                array_shift($rows);
                
                foreach ($rows as $row) {
                    $controlNumber = trim($row[0] ?? '');
                    $shippingCost = trim($row[1] ?? '');
                    
                    if (!empty($controlNumber)) {
                        $data[] = [
                            'control_number' => $controlNumber,
                            'total_shipping_cost' => !empty($shippingCost) ? (float)$shippingCost : null
                        ];
                    }
                }
            } else {
                // Fallback: แจ้งให้ผู้ใช้อัพโหลด CSV แทน
                throw new Exception('ไม่รองรับ .xlsx โปรดแปลงเป็น CSV ก่อน');
            }
        } catch (Exception $e) {
            // Fallback ให้ลองอ่านเป็น CSV
            if (strpos($e->getMessage(), 'ไม่รองรับ') === false) {
                return parseExcelFile($filePath, 'text/csv');
            }
            throw $e;
        }
    }

    return $data;
}

/**
 * นำเข้ายอดค่าขนส่งเข้าฐานข้อมูล
 */
function importShippingCosts(array $data, int $userId): array {
    try {
        $db = Database::getInstance()->getConnection();
    } catch (Exception $e) {
        return [
            'total_rows' => count($data),
            'matched' => 0,
            'updated' => 0,
            'skipped' => count($data),
            'errors' => [['reason' => 'Database connection error: ' . $e->getMessage()]]
        ];
    }
    
    $result = [
        'total_rows' => count($data),
        'matched' => 0,
        'updated' => 0,
        'skipped' => 0,
        'errors' => []
    ];

    foreach ($data as $row) {
        $controlNumber = $row['control_number'] ?? '';
        $shippingCost = $row['total_shipping_cost'] ?? null;

        // ค้นหา control_number ในฐานข้อมูล
        try {
            $stmt = $db->prepare("SELECT id, total_shipping_cost FROM pickup_jobs WHERE control_number = ?");
            $stmt->execute([$controlNumber]);
            $job = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $dbErr) {
            $result['errors'][] = [
                'control_number' => $controlNumber,
                'reason' => 'Database query error: ' . $dbErr->getMessage()
            ];
            $result['skipped']++;
            continue;
        }

        if (!$job) {
            $result['errors'][] = [
                'control_number' => $controlNumber,
                'reason' => 'ไม่พบเลขที่ใบคุมในระบบ'
            ];
            $result['skipped']++;
            continue;
        }

        $result['matched']++;

        // ตรวจสอบว่าจะอัพเดทหรือไม่
        // หลักการ: ถ้าค่าเดิมว่างหรือ 0 ให้อัพเดท ถ้ามีค่าแล้วให้ skip
        if ($job['total_shipping_cost'] !== null && (float)$job['total_shipping_cost'] > 0) {
            $result['errors'][] = [
                'control_number' => $controlNumber,
                'reason' => 'มีค่าขนส่งแล้ว (ข้าม)'
            ];
            $result['skipped']++;
            continue;
        }

        // อัพเดทค่าขนส่ง
        try {
            $updateStmt = $db->prepare(
                "UPDATE pickup_jobs SET total_shipping_cost = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?"
            );
            $updateStmt->execute([$shippingCost, $job['id']]);
            $result['updated']++;
        } catch (Exception $e) {
            $result['errors'][] = [
                'control_number' => $controlNumber,
                'reason' => 'เกิดข้อผิดพลาดในการอัพเดท: ' . $e->getMessage()
            ];
            $result['skipped']++;
        }
    }

    return $result;
}
?>
