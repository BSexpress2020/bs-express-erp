<?php
// api/import_preview.php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/income_account_map.php';
require_once __DIR__ . '/../includes/dc_center_map.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

ini_set('display_errors', 0);
error_reporting(E_ALL);

// Increase limits
@ini_set('max_execution_time', '300');
@ini_set('memory_limit', '512M');

while (ob_get_level()) { ob_end_clean(); }
ob_start();

header('Content-Type: application/json; charset=utf-8');

$BS9_PROVINCES = [
    'กรุงเทพมหานคร','นนทบุรี','นครปฐม','ปทุมธานี',
    'ชลบุรี','ราชบุรี','สมุทรสาคร','สมุทรปราการ','สมุทรสงคราม',
];

function qw_buildLookup(PDO $pdo): array {
    $byCode = [];
    
    // 1. โหลดข้อมูลลูกค้าจากตารางหลักและโปรไฟล์บัญชีเดิม
    $rows = $pdo->query(
        'SELECT c.id, c.branch_code, c.branch_name, cap.rc_code
         FROM customers c
         LEFT JOIN customer_accounting_profiles cap ON cap.customer_id = c.id
         ORDER BY c.id DESC'
    )->fetchAll(PDO::FETCH_ASSOC);
    
    $custDetails = [];
    foreach ($rows as $r) {
        $custDetails[$r['id']] = $r;
        if (!empty($r['branch_code'])) $byCode[strtoupper(trim($r['branch_code']))] = $r;
        if (!empty($r['rc_code']))     $byCode[strtoupper(trim($r['rc_code']))]     = $r;
    }
    
    // 2. โหลดแผนผังการจับคู่รหัส DC -> บัญชีลูกค้า จาก dc_customer_map
    try {
        $dcMaps = $pdo->query('SELECT dc_code, customer_id FROM dc_customer_map')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($dcMaps as $dm) {
            $code = strtoupper(trim($dm['dc_code']));
            $cid = (int)$dm['customer_id'];
            if (isset($custDetails[$cid])) {
                $byCode[$code] = $custDetails[$cid];
            }
        }
    } catch (Exception $e) {
        // Fallback หากตารางหรือข้อมูลขัดข้อง
        error_log("Error loading dc_customer_map in qw_buildLookup: " . $e->getMessage());
    }
    
    return $byCode;
}

try {
    $pdo = getPDO();
    
    $importMode = $_POST['import_mode'] ?? 'normal';
    $itemDate   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['item_date'] ?? '') ? $_POST['item_date'] : date('Y-m-d');
    
    $fileField = ($importMode === 'forward') ? 'forward_file' : 'parcel_file';
    if (!isset($_FILES[$fileField]) || $_FILES[$fileField]['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('กรุณาเลือกไฟล์ Excel');
    }
    
    $file = $_FILES[$fileField];
    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['xls', 'xlsx'], true)) {
        throw new Exception('รองรับเฉพาะ .xls / .xlsx');
    }
    if ($file['size'] > 12 * 1024 * 1024) {
        throw new Exception('ไฟล์ใหญ่เกิน 12 MB');
    }
    
    // Load center lookup (center_code -> id)
    $centerLookup = [];
    foreach ($pdo->query(
        'SELECT id, center_code FROM accounting_centers WHERE status="active" AND deleted_at IS NULL'
    )->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $centerLookup[strtoupper(trim($c['center_code']))] = (int)$c['id'];
    }
    
    if ($importMode === 'forward') {
        // --- Parse Network Forward File ---
        $sheet  = IOFactory::load($file['tmp_name'])->getActiveSheet();
        $rowsN  = $sheet->getHighestRow();
        $hiN    = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());

        // Detect columns
        $colAmt = $colPartner = null;
        for ($c = 1; $c <= $hiN; $c++) {
            $L = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($c);
            $h = trim((string)$sheet->getCell($L . '1')->getValue());
            if ($colAmt === null && mb_strpos($h, 'ราคาส่งต่อ') !== false) $colAmt = $L;
            if ($colPartner === null && (mb_strpos($h, 'ส่งต่อโดย') !== false || mb_strpos($h, 'ส่งต่อให้') !== false)) $colPartner = $L;
        }
        if ($colAmt === null || $colPartner === null) {
            throw new Exception('ไม่พบคอลัมน์ "ราคาส่งต่อเครือข่าย" หรือ "ส่งต่อโดย" ในไฟล์ (ต้องเป็นไฟล์ใบคุมเครือข่ายจาก Quickwin)');
        }

        $group = [];
        for ($r = 2; $r <= $rowsN; $r++) {
            $partner = trim((string)$sheet->getCell($colPartner . $r)->getValue());
            $amt     = (float)$sheet->getCell($colAmt . $r)->getValue();
            if ($partner === '' || $amt <= 0) continue;
            if (!isset($group[$partner])) $group[$partner] = ['total' => 0.0, 'count' => 0];
            $group[$partner]['total'] += $amt;
            $group[$partner]['count']++;
        }
        if (empty($group)) {
            throw new Exception('ไม่พบงานส่งต่อเครือข่ายในไฟล์ (ไม่มีแถวที่มีค่าส่งต่อ > 0)');
        }

        $bsNetId = $centerLookup['BS-NET'] ?? null;
        if (!$bsNetId) {
            throw new Exception('ไม่พบศูนย์บัญชีเครือข่าย (BS-NET) ในระบบ');
        }
        
        // Sort by total amount descending
        arsort($group);
        
        // Save in session
        $_SESSION['pending_import_data'] = [
            'import_mode' => 'forward',
            'item_date' => $itemDate,
            'file_name' => $file['name'],
            'group' => $group
        ];
        
        // Format response summary
        $summary = [];
        $grandTotal = 0.0;
        $totalCount = 0;
        foreach ($group as $partner => $d) {
            $total = round($d['total'], 2);
            $summary[] = [
                'partner' => $partner,
                'total_amount' => $total,
                'count' => $d['count']
            ];
            $grandTotal += $total;
            $totalCount += $d['count'];
        }
        
        echo json_encode([
            'success' => true,
            'import_mode' => 'forward',
            'item_date' => $itemDate,
            'file_name' => $file['name'],
            'summary' => $summary,
            'grand_total' => $grandTotal,
            'total_count' => $totalCount
        ], JSON_UNESCAPED_UNICODE);
        
    } else {
        // --- Parse Quickwin Parcel File ---
        $sheet     = IOFactory::load($file['tmp_name'])->getActiveSheet();
        $totalRows = $sheet->getHighestRow();
        $byCode    = qw_buildLookup($pdo);
        $parcelsByCenter = [];
        $unmappedDc = [];

        // Detect Tracking column
        $trackingCol = 'B';
        $highestColIdx = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());
        for ($ci = 1; $ci <= $highestColIdx; $ci++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci);
            $h = mb_strtolower(trim((string)$sheet->getCell($colLetter . '1')->getValue()), 'UTF-8');
            if ($h !== '' && (str_contains($h, 'track') || str_contains($h, 'แทร็ก') || str_contains($h, 'เลขพัสดุ'))) {
                $trackingCol = $colLetter;
                break;
            }
        }

        for ($row = 2; $row <= $totalRows; $row++) {
            $sender = trim((string)$sheet->getCell('N'.$row)->getValue());
            if ($sender === '') continue;

            $code = preg_match('/^([A-Z]+\d+)/i', $sender, $m) ? strtoupper($m[1]) : $sender;

            // Column M -> DC code -> center_code mapping
            $colM       = trim((string)$sheet->getCell('M'.$row)->getValue());
            $dcCode     = preg_match('/^([A-Z]+\d+)/i', $colM, $cm) ? strtoupper($cm[1]) : '';
            $centerCode = $dcCode !== '' ? resolveDcCenterCode($pdo, $dcCode) : '';

            if ($centerCode === '') {
                $unmappedDc[$dcCode ?: '(ว่าง)'] = ($unmappedDc[$dcCode ?: '(ว่าง)'] ?? 0) + 1;
                continue; 
            }

            $tracking  = trim((string)$sheet->getCell($trackingCol.$row)->getValue());
            $typeCol   = trim((string)$sheet->getCell('J'.$row)->getValue());
            $payMethod = strtoupper(trim((string)$sheet->getCell('P'.$row)->getValue()));
            $orderAmt  = (float)$sheet->getCell('AD'.$row)->getValue();
            $codAmt    = (float)$sheet->getCell('AA'.$row)->getValue();
            $province  = trim((string)$sheet->getCell('AU'.$row)->getValue());
            $commAmt   = (float)$sheet->getCell('AC'.$row)->getValue();

            $isOrigin = str_contains($typeCol, 'ต้นทาง');
            $isDest   = str_contains($typeCol, 'ปลายทาง');
            if (!$isOrigin && !$isDest) {
                if ($payMethod === 'POSTPAID')                       $isDest = true;
                elseif (in_array($payMethod, ['CASH','PREPAID'], true)) $isOrigin = true;
                else                                                  $isOrigin = true;
            }
            $direction = $isDest ? 'ปลายทาง' : 'ต้นทาง';
            $inBs9     = ($province !== '' && in_array($province, $BS9_PROVINCES, true));
            $provLabel = $inBs9 ? '9 จังหวัด BS' : '67 จังหวัด';

            $cash = $transfer = $cod = $credit = 0.0;
            switch ($payMethod) {
                case 'CASH': case 'PREPAID': $cash     = $orderAmt; break;
                case 'TRANSFER':             $transfer = $orderAmt; break;
                case 'POSTPAID':             $cod      = $codAmt;   break;
                case 'CREDIT':               $credit   = $orderAmt; break;
            }

            $area       = ($provLabel === '67 จังหวัด') ? '67' : '10';
            $payType    = ($payMethod === 'CREDIT') ? 'credit' : '';
            $accountId  = resolveIncomeAccountId($pdo, $centerCode, $direction, $area, $payType);

            $parcelsByCenter[$centerCode][] = [
                'tracking'   => $tracking,
                'code'       => $code,
                'sender'     => $sender,
                'col_m'      => $colM,
                'category'   => 'เงินสด'.$direction.' '.$provLabel,
                'account_id' => $accountId,
                'order'      => $orderAmt,
                'cash'       => $cash,
                'transfer'   => $transfer,
                'cod'        => $cod,
                'credit'     => $credit,
                'origin'     => $isOrigin ? $orderAmt : 0.0,
                'dest'       => $isDest   ? $orderAmt : 0.0,
                'bs9'        => $inBs9 ? $orderAmt : 0.0,
                'other'      => (!$inBs9 && $province !== '') ? $orderAmt : 0.0,
                'commission' => $commAmt,
            ];
        }

        if (empty($parcelsByCenter)) {
            $msg = 'ไม่พบข้อมูลในไฟล์ หรือ column ไม่ตรง (ต้องเป็น Excel จาก Quickwin)';
            if (!empty($unmappedDc)) {
                $msg .= ' — DC code ที่ไม่รู้จัก: ' . implode(', ', array_keys($unmappedDc));
            }
            throw new Exception($msg);
        }

        // Validate center existence
        $missingCenters = [];
        foreach (array_keys($parcelsByCenter) as $cc) {
            if (!isset($centerLookup[strtoupper($cc)])) {
                $missingCenters[] = $cc;
            }
        }
        if (!empty($missingCenters)) {
            throw new Exception('ไม่พบศูนย์รายงานในระบบ: ' . implode(', ', $missingCenters));
        }

        // Save in session
        $_SESSION['pending_import_data'] = [
            'import_mode' => 'normal',
            'item_date' => $itemDate,
            'file_name' => $file['name'],
            'data' => $parcelsByCenter
        ];

        // Format response summary
        $summary = [];
        $grandTotalRows = 0;
        $grandTotalAmount = 0.0;
        foreach ($parcelsByCenter as $centerCode => $parcels) {
            $cnt = count($parcels);
            $totalAmt = 0.0;
            $cashAmt = 0.0;
            $transferAmt = 0.0;
            $codAmt = 0.0;
            $creditAmt = 0.0;
            
            foreach ($parcels as $p) {
                $totalAmt += ($p['cash'] + $p['credit'] + $p['transfer']);
                $cashAmt += $p['cash'];
                $transferAmt += $p['transfer'];
                $codAmt += $p['cod'];
                $creditAmt += $p['credit'];
            }
            
            $summary[] = [
                'center_code' => $centerCode,
                'count' => $cnt,
                'total_amount' => round($totalAmt, 2),
                'cash' => round($cashAmt, 2),
                'transfer' => round($transferAmt, 2),
                'cod' => round($codAmt, 2),
                'credit' => round($creditAmt, 2)
            ];
            
            $grandTotalRows += $cnt;
            $grandTotalAmount += $totalAmt;
        }

        // Format unmapped dcs list
        $unmappedList = [];
        foreach ($unmappedDc as $dc => $count) {
            $unmappedList[] = ['dc_code' => $dc, 'count' => $count];
        }

        echo json_encode([
            'success' => true,
            'import_mode' => 'normal',
            'item_date' => $itemDate,
            'file_name' => $file['name'],
            'summary' => $summary,
            'grand_total_rows' => $grandTotalRows,
            'grand_total_amount' => round($grandTotalAmount, 2),
            'unmapped_dcs' => $unmappedList
        ], JSON_UNESCAPED_UNICODE);
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
ob_end_flush();
