<?php
// 1. Include Composer's autoloader to use mPDF
require_once __DIR__ . '/../vendor/autoload.php'; 
require_once __DIR__ . '/../includes/functions.php';

// 2. Secure the page
requireLogin();

// --- Get Data from URL & Database ---
$voucher_no = sanitize($_GET['no'] ?? '');
if (empty($voucher_no)) {
    die('ไม่ระบุเลขที่ใบคุม');
}

$currentUser = getCurrentUser();
$voucherManager = $currentUser['managers']['voucher'] ?? new VoucherManager(); 
$voucherDetails = $voucherManager->getVoucherDetails($voucher_no);

if (!$voucherDetails || empty($voucherDetails['header'])) {
    die('ไม่พบข้อมูลใบคุมที่ระบุ');
}

$header = $voucherDetails['header'];
$items = $voucherDetails['items'];

$company_name = "BSEXPRESS";
$company_address = "133 หมู่ที่ 1 ถนนบรมราชชนนี ตำบลบางเตย อำเภอสามพราน จังหวัดนครปฐม 73210";
$company_tax_id = "073-556-300-2997";

// --- Calculations ---
$totalJobs = count($items);
$totalPickup = 0;
$totalDelivery = 0;
$totalShippingCost = 0.0;
$totalCOD = 0.0;

foreach ($items as $item) {
    if ($item['job_type'] === 'pickup') {
        $totalPickup++;
    } else {
        $totalDelivery++;
    }
    $totalShippingCost += (float)($item['total_shipping_cost'] ?? 0.0);
    $totalCOD += (float)($item['order_cod_amount'] ?? 0.0);
}

// Logo image check
$logo_path = realpath(__DIR__ . '/../images/logo.png');
$logo_html = $logo_path ? "<img src='{$logo_path}' style='height:35px; width:auto;'>" : '';

// --- HTML Content for PDF (A4 Landscape) ---
$html = "
<!DOCTYPE html>
<html lang='th'>
<head>
    <meta charset='UTF-8'>
    <style>
        body { 
            font-family: 'sarabun', sans-serif;
            font-size: 9pt; 
            color: #000;
            margin: 0;
            padding: 0;
        }
        .header-table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-bottom: 10px; 
        }
        .header-table td { 
            border: none; 
            padding: 0; 
            vertical-align: top; 
        }
        .logo-cell { 
            width: 15%; 
            text-align: left; 
        }
        .company-cell { 
            width: 55%; 
            text-align: left; 
            font-size: 8pt; 
            padding-left: 10px;
        }
        .company-name { 
            font-size: 14pt; 
            font-weight: bold; 
            margin-bottom: 2px; 
        }
        .doc-info-cell { 
            width: 30%; 
            text-align: right; 
            font-size: 9pt; 
        }
        .doc-title { 
            font-size: 14pt; 
            font-weight: bold; 
            margin-bottom: 2px; 
        }
        
        .meta-box {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 15px;
            background-color: #f8f9fa;
        }
        .meta-box td {
            border: 1px solid #ddd;
            padding: 6px 10px;
            font-size: 9pt;
        }
        .meta-title {
            font-weight: bold;
            background-color: #f1f3f5;
            width: 15%;
        }
        .meta-value {
            width: 35%;
        }

        table.items-table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-bottom: 15px;
        }
        table.items-table th {
            background-color: #e9ecef;
            font-weight: bold;
            text-align: center;
            border: 1px solid #495057;
            padding: 6px;
            font-size: 8.5pt;
        }
        table.items-table td {
            border: 1px solid #495057;
            padding: 6px;
            font-size: 8pt;
            vertical-align: middle;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .fw-bold { font-weight: bold; }
        .font-monospace { font-family: monospace; }

        .summary-box {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .summary-box td {
            border: none;
            padding: 4px;
        }
        .summary-card {
            border: 1px solid #495057;
            padding: 8px;
            background-color: #f8f9fa;
            width: 40%;
            font-size: 9.5pt;
        }

        .signature-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 30px;
        }
        .signature-table td {
            border: none;
            text-align: center;
            vertical-align: top;
            width: 33%;
        }
        .signature-line {
            width: 80%;
            margin: 0 auto;
            border-bottom: 1px dotted #000;
            height: 35px;
        }
        .signature-label {
            margin-top: 5px;
            font-size: 9pt;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <table class='header-table'>
        <tr>
            <td class='logo-cell'>{$logo_html}</td>
            <td class='company-cell'>
                <div class='company-name'>{$company_name}</div>
                <div>{$company_address}</div>
                <div>เลขประจำตัวผู้เสียภาษี: {$company_tax_id}</div>
            </td>
            <td class='doc-info-cell'>
                <div class='doc-title'>ใบคุมการจัดส่งและเข้ารับสินค้า</div>
                <div class='fw-bold' style='font-size: 11pt;'>เลขที่: {$header['control_number']}</div>
                <div>วันที่วิ่งงาน: " . date('d/m/Y', strtotime($header['job_date'])) . "</div>
            </td>
        </tr>
    </table>

    <!-- Meta Details -->
    <table class='meta-box'>
        <tr>
            <td class='meta-title'>พนักงานขับรถ:</td>
            <td class='meta-value'>" . htmlspecialchars($header['driver_name']) . " " . (!empty($header['driver_nickname']) ? '(' . htmlspecialchars($header['driver_nickname']) . ')' : '') . "</td>
            <td class='meta-title'>เบอร์โทรศัพท์ พขร.:</td>
            <td class='meta-value'>" . htmlspecialchars($header['driver_phone'] ?: 'ไม่ได้ระบุ') . "</td>
        </tr>
        <tr>
            <td class='meta-title'>ทะเบียนรถยนต์:</td>
            <td class='meta-value'>" . htmlspecialchars($header['driver_license_plate'] ?: 'ไม่ได้ระบุ') . "</td>
            <td class='meta-title'>สถานะทริปเดินรถ:</td>
            <td class='meta-value fw-bold'>" . ($header['control_sheet_status'] === 'Pending trip' ? 'รอเดินทริป' : ($header['control_sheet_status'] === 'Start trip' ? 'เริ่มทริป' : 'จบทริป')) . "</td>
        </tr>
    </table>

    <!-- Items Table -->
    <table class='items-table'>
        <thead>
            <tr>
                <th style='width: 3%;'>ลำดับ</th>
                <th style='width: 14%;'>รหัสพัสดุ / เลขที่ออเดอร์</th>
                <th style='width: 5%;'>ประเภท</th>
                <th style='width: 15%;'>ลูกค้า / ผู้ส่ง-รับ</th>
                <th style='width: 10%;'>เบอร์โทรศัพท์</th>
                <th style='width: 25%;'>ที่อยู่ปลายทาง</th>
                <th style='width: 8%;'>ค่าขนส่ง</th>
                <th style='width: 10%;'>COD ปลายทาง</th>
                <th style='width: 10%;'>ลายเซ็นลูกค้า / ผลงาน</th>
            </tr>
        </thead>
        <tbody>
";

$idx = 1;
foreach ($items as $item) {
    $orderNo = $item['order_tracking_no'] ?: $item['branch_code'] ?: '-';
    
    $typeBadge = '';
    if ($item['job_type'] === 'pickup') {
        $typeBadge = "เข้ารับ";
    } else {
        $typeBadge = "จัดส่ง";
    }

    $custName = $item['order_receiver'] ?: $item['customer_branch_name'] ?: $item['contact_name'] ?: '-';
    $custPhone = $item['order_receiver_phone'] ?: $item['phone'] ?: '-';
    $address = $item['order_receiver_address'] ?: $item['loc_address'] ?: $item['address'] ?: '-';

    $cod = (float)($item['order_cod_amount'] ?? 0.0);
    $codText = $cod > 0 ? "฿" . number_format($cod, 2) : "-";
    
    $cost = (float)($item['total_shipping_cost'] ?? 0.0);
    $costText = "฿" . number_format($cost, 2);

    $html .= "
            <tr>
                <td class='text-center'>{$idx}</td>
                <td class='font-monospace fw-bold'>{$orderNo}</td>
                <td class='text-center'>{$typeBadge}</td>
                <td>" . htmlspecialchars($custName) . "</td>
                <td class='text-center font-monospace'>{$custPhone}</td>
                <td>" . htmlspecialchars($address) . "</td>
                <td class='text-right fw-bold'>{$costText}</td>
                <td class='text-right fw-bold' style='color: #c62828;'>{$codText}</td>
                <td></td>
            </tr>
    ";
    $idx++;
}

$html .= "
        </tbody>
    </table>

    <!-- Summary & Signatures -->
    <table style='width: 100%;'>
        <tr>
            <!-- Summary Left -->
            <td style='width: 50%; vertical-align: top; border: none;'>
                <table class='summary-box'>
                    <tr>
                        <td class='summary-card'>
                            <div class='fw-bold' style='font-size: 10pt; border-bottom: 1px solid #ccc; padding-bottom: 4px; margin-bottom: 6px;'>
                                สรุปรายการใบคุม ({$totalJobs} งาน)
                            </div>
                            <table style='width: 100%; font-size: 8.5pt;'>
                                <tr>
                                    <td>• งานเข้ารับพัสดุ (Pickup):</td>
                                    <td class='text-right fw-bold'>{$totalPickup} รายการ</td>
                                </tr>
                                <tr>
                                    <td>• งานส่งพัสดุ (Delivery):</td>
                                    <td class='text-right fw-bold'>{$totalDelivery} รายการ</td>
                                </tr>
                                <tr>
                                    <td>• รวมค่าขนส่งทั้งหมด:</td>
                                    <td class='text-right fw-bold text-success'>฿" . number_format($totalShippingCost, 2) . "</td>
                                </tr>
                                <tr>
                                    <td>• รวมยอดเงิน COD ทั้งหมด:</td>
                                    <td class='text-right fw-bold' style='color: #c62828;'>฿" . number_format($totalCOD, 2) . "</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
            <!-- Space -->
            <td style='width: 50%; vertical-align: top; border: none;'>
                <!-- Signatures -->
                <table class='signature-table'>
                    <tr>
                        <td>
                            <div class='signature-line'></div>
                            <div class='signature-label'>เจ้าหน้าที่คลังสินค้า (ผู้ออกใบคุม)</div>
                            <div style='font-size: 8pt; color: #666; margin-top: 2px;'>วันที่: ....../……/…… เวลา: ……:……</div>
                        </td>
                        <td>
                            <div class='signature-line'></div>
                            <div class='signature-label'>พนักงานขับรถ (ผู้รับมอบทริป)</div>
                            <div style='font-size: 8pt; color: #666; margin-top: 2px;'>วันที่: ....../……/…… เวลา: ……:……</div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
";

// --- mPDF Generation ---
try {
    $defaultConfig = (new Mpdf\Config\ConfigVariables())->getDefaults();
    $fontDirs = $defaultConfig['fontDir'];

    $defaultFontConfig = (new Mpdf\Config\FontVariables())->getDefaults();
    $fontData = $defaultFontConfig['fontdata'];

    $mpdf = new \Mpdf\Mpdf([
        'fontDir' => array_merge($fontDirs, [
            __DIR__ . '/../assets/fonts', 
        ]),
        'fontdata' => $fontData + [
            'sarabun' => [
                'R' => 'Sarabun-Regular.ttf',
                'B' => 'Sarabun-Bold.ttf',
                'I' => 'Sarabun-Italic.ttf',
                'BI' => 'Sarabun-BoldItalic.ttf',
            ]
        ],
        'default_font' => 'sarabun',
        'mode' => 'utf-8',
        'format' => 'A4-L', // Landscape orientation
        'margin_left'   => 8,
        'margin_right'  => 8,
        'margin_top'    => 8,
        'margin_bottom' => 8,
        'useSubstitutions' => true,
        'useTextGlyphPos' => true,
        'autoScriptToLang' => true,
        'autoLangToFont' => true,
    ]);

    $mpdf->WriteHTML($html);
    
    $fileName = 'voucher-' . $header['control_number'] . '.pdf';
    $mpdf->Output($fileName, 'I'); // 'I' for inline display in browser

    exit;

} catch (Exception $e) {
    error_log("Voucher PDF Generation Error: " . $e->getMessage());
    die("เกิดข้อผิดพลาดในการสร้างไฟล์ PDF: " . $e->getMessage());
}
