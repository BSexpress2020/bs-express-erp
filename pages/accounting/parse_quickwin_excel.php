<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../vendor/autoload.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['error' => 'กรุณาอัปโหลดไฟล์ Excel']);
    exit;
}

$itemDate = trim($_POST['item_date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $itemDate)) {
    $itemDate = date('Y-m-d');
}

$mode = trim($_POST['mode'] ?? 'normal');

// Modes that group by column M (DC branch): network = all types, callin = Callin only, dcwork = DP+Online+เข้ารับ+SD
$TYPE_MODE_MAP = [
    'dcwork' => ['Callin', 'DropPoint', 'Online', 'งานเข้ารับ', 'SD'],
];
$MODE_LABELS = [
    'network' => 'เครือข่าย',
    'dcwork'  => 'Callin/DP/Online/เข้ารับ/SD',
];
$isNetworkMode = $mode !== 'normal';
$typeFilter    = $TYPE_MODE_MAP[$mode] ?? null; // null = ไม่กรอง (เครือข่าย ดูทุก type) | array = กรองเฉพาะ type

function detectParcelType(string $val): string {
    $lower = mb_strtolower($val, 'UTF-8');
    if (mb_strpos($lower, 'callin') !== false)       return 'Callin';
    if (mb_strpos($lower, 'droppoint') !== false)    return 'DropPoint';
    if (mb_strpos($lower, 'drop point') !== false)   return 'DropPoint';
    if (mb_strpos($lower, 'online') !== false)       return 'Online';
    if (mb_strpos($lower, 'เข้ารับ') !== false)     return 'งานเข้ารับ';
    if (mb_strpos($lower, 'เขารับ') !== false)       return 'งานเข้ารับ';
    if (mb_strpos($lower, 'saledriver') !== false)   return 'SD';
    if (mb_strpos($lower, 'sale driver') !== false)  return 'SD';
    if (preg_match('/\bsd\b/i', $val))               return 'SD';
    // DP / DPN prefix = DropPoint (column M ไม่มีคำว่า DropPoint แต่ขึ้นต้นด้วย DP)
    if (preg_match('/^DPN?\d+/i', $val))             return 'DropPoint';
    return '';
}

$allowedMime = ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/octet-stream'];
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($_FILES['excel_file']['tmp_name']);

try {
    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($_FILES['excel_file']['tmp_name']);
    $sheet = $spreadsheet->getActiveSheet();
    $totalRows = $sheet->getHighestRow();

    // Column mapping (Excel letters):
    // J  = ประเภท (เก็บเงินต้นทาง / เก็บเงินปลายทาง) — WHERE money is collected
    // N  = ผู้ส่ง (sender/customer code+name)
    // P  = วิธีชำระ (CASH / TRANSFER / POSTPAID / CREDIT) — HOW money is paid
    // AA = COD amount (0 for most rows; non-zero only when parcel has actual COD)
    // AD = ยอดออเดอร์ (order amount)
    // AU = จังหวัดปลายทาง
    // ?  = ค่าคอมมิชชั่น — ตรวจหาจาก header row อัตโนมัติ

    // ตรวจหาคอลัมน์ "ค่าคอมมิชชั่น" จาก header rows (เฉพาะ network mode)
    // scan rows 1–2 ก่อน ถ้าไม่พบ ใช้ column letter AC เป็น fallback
    $commissionColLetter = null;
    if ($mode === 'network') {
        $highestCol = $sheet->getHighestColumn();
        $highestColIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($highestCol);
        foreach ([1, 2] as $headerRow) {
            for ($ci = 1; $ci <= $highestColIndex; $ci++) {
                $headerVal = trim((string) $sheet->getCellByColumnAndRow($ci, $headerRow)->getValue());
                if (mb_strpos($headerVal, 'คอมมิชชั่น') !== false
                    || mb_strpos($headerVal, 'commission') !== false
                    || strtoupper($headerVal) === 'AC') {
                    $commissionColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci);
                    break 2;
                }
            }
        }
        // fallback: ถ้ายังหาไม่พบ ใช้ column AC ตรงๆ (Quickwin standard format)
        if ($commissionColLetter === null) {
            $commissionColLetter = 'AC';
        }
    }

    $bs9Provinces = [
        'กรุงเทพมหานคร', 'นนทบุรี', 'นครปฐม', 'ปทุมธานี',
        'ชลบุรี', 'ราชบุรี', 'สมุทรสาคร', 'สมุทรปราการ', 'สมุทรสงคราม',
    ];

    $grouped    = [];
    $isDcwork   = ($mode === 'dcwork');

    for ($row = 2; $row <= $totalRows; $row++) {
        $branchForDesc  = ''; // column M value → used as description in dcwork mode
        $rowParcelType  = ''; // parcel type detected from column M

        if ($mode === 'network') {
            // เครือข่าย: group by column M, show all types
            $branchCol = trim((string) $sheet->getCell('M' . $row)->getValue());
            if ($branchCol === '') continue;
            if (preg_match('/^([A-Z]+\d+)/i', $branchCol, $bm)) {
                $code = strtoupper($bm[1]);
            } else {
                $code = $branchCol;
            }
            $sender        = $branchCol;
            $branchForDesc = $branchCol;
            $rowParcelType = detectParcelType($branchCol);

        } else if ($isDcwork) {
            // งานเข้ารับ (dcwork): filter by column M type, GROUP BY column N (customer)
            $branchCol = trim((string) $sheet->getCell('M' . $row)->getValue());
            if ($branchCol === '') continue;

            $rowParcelType = detectParcelType($branchCol);
            if ($typeFilter !== null && !in_array($rowParcelType, $typeFilter, true)) continue;

            // Group key = column N (ผู้ส่ง / customer)
            $sender = trim((string) $sheet->getCell('N' . $row)->getValue());
            if ($sender === '') continue;
            if (preg_match('/^([A-Z]+\d+)/i', $sender, $m)) {
                $code = strtoupper($m[1]);
            } else {
                $code = $sender;
            }
            $branchForDesc = $branchCol; // column M for description

        } else {
            // ปกติ: group by column N (ผู้ส่ง)
            $sender = trim((string) $sheet->getCell('N' . $row)->getValue());
            if ($sender === '') continue;
            if (preg_match('/^([A-Z]+\d+)/i', $sender, $m)) {
                $code = strtoupper($m[1]);
            } else {
                $code = $sender;
            }
        }

        $typeCol      = trim((string) $sheet->getCell('J' . $row)->getValue());
        $payMethod    = strtoupper(trim((string) $sheet->getCell('P' . $row)->getValue()));
        $orderAmt     = (float) $sheet->getCell('AD' . $row)->getValue();
        $codAmt       = (float) $sheet->getCell('AA' . $row)->getValue();
        $destProvince = trim((string) $sheet->getCell('AU' . $row)->getValue());

        $commissionAmt = ($mode === 'network' && $commissionColLetter !== null)
            ? (float) $sheet->getCell($commissionColLetter . $row)->getValue()
            : 0.0;

        if (!isset($grouped[$code])) {
            $grouped[$code] = [
                'code'                  => $code,
                'first_sender'          => $sender,
                'first_branch'          => $branchForDesc, // column M branch info (dcwork)
                'first_parcel_type'     => $rowParcelType, // parcel type from column M
                'origin_collect'        => 0.0,
                'dest_collect'          => 0.0,
                'cash_amount'           => 0.0,
                'cod_amount'            => 0.0,
                'promo_amount'          => 0.0,
                'credit_amount'         => 0.0,
                'transfer_2020'         => 0.0,
                'order_total'           => 0.0,
                'bs9_province_amount'   => 0.0,
                'other_province_amount' => 0.0,
                'commission_amount'     => 0.0,
            ];
        }

        $grouped[$code]['order_total']       += $orderAmt;
        $grouped[$code]['commission_amount'] += $commissionAmt;

        if ($destProvince !== '') {
            if (in_array($destProvince, $bs9Provinces, true)) {
                $grouped[$code]['bs9_province_amount'] += $orderAmt;
            } else {
                $grouped[$code]['other_province_amount'] += $orderAmt;
            }
        }

        // Column J → origin_collect / dest_collect
        $hasDirection = mb_strpos($typeCol, 'ต้นทาง') !== false || mb_strpos($typeCol, 'ปลายทาง') !== false;
        if (mb_strpos($typeCol, 'ต้นทาง') !== false) {
            $grouped[$code]['origin_collect'] += $orderAmt;
        } elseif (mb_strpos($typeCol, 'ปลายทาง') !== false) {
            $grouped[$code]['dest_collect'] += $orderAmt;
        }

        // Column P → payment method bucket
        // When column J is blank, use payMethod to infer collect direction as fallback
        switch ($payMethod) {
            case 'CASH':
            case 'PREPAID':
                $grouped[$code]['cash_amount'] += $orderAmt;
                if (!$hasDirection) {
                    $grouped[$code]['origin_collect'] += $orderAmt;
                }
                break;
            case 'TRANSFER':
                $grouped[$code]['transfer_2020'] += $orderAmt;
                break;
            case 'POSTPAID':
                $grouped[$code]['cod_amount'] += $codAmt;
                if (!$hasDirection) {
                    $grouped[$code]['dest_collect'] += $orderAmt;
                }
                break;
            case 'CREDIT':
                $grouped[$code]['credit_amount'] += $orderAmt;
                break;
        }
    }

    if (empty($grouped)) {
        echo json_encode(['error' => 'ไม่พบข้อมูลในไฟล์ หรือรูปแบบไฟล์ไม่ถูกต้อง']);
        exit;
    }

    // Match codes with customers.branch_code OR customer_accounting_profiles.rc_code
    $pdo = getPDO();
    $codes = array_keys($grouped);
    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $stmt = $pdo->prepare("
        SELECT c.id, c.branch_code, cap.rc_code
        FROM customers c
        LEFT JOIN customer_accounting_profiles cap ON cap.customer_id = c.id
        WHERE c.branch_code IN ($placeholders) OR cap.rc_code IN ($placeholders)
    ");
    $stmt->execute(array_merge($codes, $codes));
    $codeToId = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
        if (!empty($c['branch_code'])) $codeToId[$c['branch_code']] = (int) $c['id'];
        if (!empty($c['rc_code']))     $codeToId[$c['rc_code']]     = (int) $c['id'];
    }

    // dcwork: auto-create customer records for unmatched Callin/SD/Online/งานเข้ารับ codes
    if ($isDcwork) {
        $insertCustStmt = $pdo->prepare(
            "INSERT INTO customers (branch_code, branch_name, customer_group, entry_date, created_at)
             VALUES (?, ?, 'DC', ?, datetime('now'))"
        );
        foreach ($grouped as $code => $data) {
            if (isset($codeToId[$code])) continue;
            $pt = $data['first_parcel_type'];
            if ($pt === '') continue; // skip unknown type
            $branchNameForNew = $data['first_branch'] !== '' ? $data['first_branch'] : $code;
            $insertCustStmt->execute([$code, $branchNameForNew, $itemDate]);
            $codeToId[$code] = (int) $pdo->lastInsertId();
        }
    }

    $rows = [];
    foreach ($grouped as $code => $data) {
        $customerId = $codeToId[$code] ?? 0;
        $parcelType = $data['first_parcel_type'] ?: detectParcelType($data['first_sender']);

        // Build description:
        // - DropPoint: fixed label "สาขา DropPoint" (branch name goes to notes)
        // - other dcwork modes: column M branch info e.g. "DC0043 (CALLIN)"
        // - normal/network: from sender name
        if ($isDcwork && $parcelType === 'DropPoint') {
            $desc = 'สาขา DropPoint';
        } else {
            $rawForDesc = ($isDcwork && $data['first_branch'] !== '') ? $data['first_branch'] : $data['first_sender'];
            $descCode   = '';
            $stripped   = '';
            if (preg_match('/^([A-Z]+\d+)/i', $rawForDesc, $dm)) {
                $descCode = strtoupper($dm[1]);
            }
            if (preg_match('/^[A-Z]+\d+[-\s]+(.+)/i', $rawForDesc, $m)) {
                $stripped = trim(trim($m[1], ' -'), '()');
            }
            $desc = $stripped !== '' ? ($descCode ?: $code) . ' (' . $stripped . ')' : ($descCode ?: $code);
        }

        // For dcwork Callin/SD: prepare contact_name to save on ปิดยอด (not immediately)
        $contactNameUpdate = '';
        if ($isDcwork && in_array($parcelType, ['Callin', 'SD'], true)) {
            if (preg_match('/^[A-Z]+\d+[-\s]+(.+)/i', $data['first_sender'], $nm)) {
                $contactNameUpdate = trim($nm[1]);
            }
        }

        // customer_label: raw column N value used to inject option into dropdown
        $customerLabel = $data['first_sender'];

        $rows[] = [
            'customer_id'           => $customerId,
            'customer_label'        => $customerLabel,
            'description'           => $desc,
            'parcel_type'           => $parcelType,
            'item_date'             => $itemDate,
            'amount'                => round($data['order_total'], 2),
            'origin_collect'        => round($data['origin_collect'], 2),
            'dest_collect'          => round($data['dest_collect'], 2),
            'cash_amount'           => round($data['cash_amount'], 2),
            'other_amount'          => 0.0,
            'cod_amount'            => round($data['cod_amount'], 2),
            'promo_amount'          => round($data['promo_amount'], 2),
            'credit_amount'         => round($data['credit_amount'], 2),
            'transfer_2020'         => round($data['transfer_2020'], 2),
            'bs9_province_amount'   => round($data['bs9_province_amount'], 2),
            'other_province_amount' => round($data['other_province_amount'], 2),
            'commission_amount'     => round($data['commission_amount'], 2),
            'notes'                 => $code,
            'contact_name_update'   => $contactNameUpdate,
            'matched'               => $customerId > 0,
        ];
    }

    // Matched customers first
    usort($rows, fn($a, $b) => (int) $b['matched'] <=> (int) $a['matched']);

    echo json_encode([
        'success'        => true,
        'mode'           => $mode,
        'mode_label'     => $MODE_LABELS[$mode] ?? $mode,
        'rows'           => $rows,
        'count'          => count($rows),
        'matched_count'  => count(array_filter($rows, fn($r) => $r['matched'])),
        'commission_col' => $commissionColLetter,
    ]);

} catch (\Exception $e) {
    echo json_encode(['error' => 'ไม่สามารถอ่านไฟล์ได้: ' . $e->getMessage()]);
}
