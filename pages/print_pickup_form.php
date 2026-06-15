<?php
// 1. Include Composer's autoloader to use mPDF
require_once __DIR__ . '/../vendor/autoload.php'; 
require_once __DIR__ . '/../includes/functions.php';

// 2. Secure the page
requireLogin();

// --- Get Data from URL & Database ---
$job_id = (int)($_GET['id'] ?? 0);
if ($job_id === 0) die('ไม่พบ ID ของรายการ');

// Use the correct manager class name as defined in your system
$jobManager = new PickupJobManager(); 
$job = $jobManager->getJobById($job_id);
if (!$job) die('ไม่พบข้อมูลรายการเข้ารับ');

// --- Get data from the pre-print form via URL parameters ---
$product_type = sanitize($_GET['product_type'] ?? 'ไม่ได้ระบุ');
$quantity = sanitize($_GET['quantity'] ?? 'ไม่ได้ระบุ');
$shipping_cost = sanitize($_GET['shipping_cost'] ?? 'ไม่ได้ระบุ');
$driver_contact_phone = sanitize($_GET['driver_contact_phone'] ?? 'ไม่ได้ระบุ');

$company_name = "BSEXPRESS";
$company_address = "133 หมู่ที่ 1 ถนนบรมราชชนนี ตำบลบางเตย อำเภอสามพราน จังหวัดนครปฐม 73210"; // <-- กรุณาใส่ที่อยู่บริษัทของคุณที่นี่
$company_tax_id = "073-556-300-2997"; // <-- กรุณาใส่เลขผู้เสียภาษีที่นี่

// --- Reusable template parts ---
$logo_path = realpath(__DIR__ . '/../images/logo.png'); // Make sure this path is correct
$logo_html = $logo_path ? "<img src='{$logo_path}' style='height:40px; width:auto;'>" : '';

$headerHtml = "
    <table class='header-table'>
        <tr>
            <td class='logo-cell'>{$logo_html}</td>
            <td class='company-cell'>
                <div class='company-name'>" . htmlspecialchars($company_name) . "</div>
                <div>" . htmlspecialchars($company_address) . " เลขประจำตัวผู้เสียภาษี: " . htmlspecialchars($company_tax_id) . "</div>
            </td>
            <td class='doc-info-cell'>
                <div class='doc-title'>ใบเข้ารับพัสดุ</div>
                <div><b>เลขที่:</b> " . htmlspecialchars($job['control_number'] ?: $job_id) . "</div>
                <div><b>วันที่:</b> " . htmlspecialchars((new DateTime($job['job_date']))->format('d/m/Y')) . "</div>
            </td>
        </tr>
    </table>
";

// UPDATED: Changed signature table structure
$contentHtml = "
    <table class='document-table'>
        <tr>
            <th colspan='4' class='section-header'>ข้อมูลลูกค้า</th>
        </tr>
        <tr>
            <td class='field-label'>ชื่อสาขา/ลูกค้า:</td>
            <td colspan='3'>" . htmlspecialchars($job['branch_name'] ?? '') . "</td>
        </tr>
        <tr>
            <td class='field-label'>ผู้ติดต่อ / เบอร์โทร:</td>
            <td colspan='3'>" . htmlspecialchars($job['contact_name'] ?? '') . " / " . htmlspecialchars($job['phone'] ?? '') . "</td>
        </tr>
        <tr>
            <td class='field-label'>ที่อยู่เข้ารับ:</td>
            <td colspan='3' style='height: 40px;'>" . nl2br(htmlspecialchars($job['address'] ?? '')) . "</td>
        </tr>
        <tr>
            <th colspan='4' class='section-header'>ข้อมูลการเข้ารับ</th>
        </tr>
        <tr>
            <td class='field-label'>ประเภทสินค้า:</td>
            <td>" . htmlspecialchars($product_type) . "</td>
            <td class='field-label'>จำนวน:</td>
            <td>" . htmlspecialchars($quantity) . " กล่อง/ชิ้น</td>
        </tr>
         <tr>
            <td class='field-label'>ค่าขนส่ง:</td>
            <td colspan='3'>" . number_format((float)$shipping_cost, 2) . " บาท</td>
        </tr>
        <tr>
            <th colspan='4' class='section-header'>ข้อมูลพนักงาน</th>
        </tr>
        <tr>
            <td class='field-label'>พนักงานขับรถ:</td>
            <td>" . htmlspecialchars($job['driver_name'] ?? '-') . "</td>
            <td class='field-label'>เบอร์โทร (พขร.):</td>
            <td>" . htmlspecialchars($driver_contact_phone) . "</td>
        </tr>
        <tr>
            <td class='field-label'>ผู้แจ้งให้เข้ารับ:</td>
            <td colspan='3'>" . htmlspecialchars($job['creator_name'] ?? '-') . "</td>
        </tr>
         <tr>
            <td class='field-label'>หมายเหตุ:</td>
            <td colspan='3' style='height: 30px;'>" . nl2br(htmlspecialchars($job['notes'] ?? '-')) . "</td>
        </tr>
    </table>
    <table class='signature-area'>
        <tr>
            <td class='signature-line-cell'></td>
            <td class='spacer'></td>
            <td class='signature-line-cell'></td>
        </tr>
        <tr>
            <td class='signature-label-cell'>ผู้ส่งสินค้า</td>
            <td class='spacer'></td>
            <td class='signature-label-cell'>พนักงานเข้ารับ</td>
        </tr>
    </table>
";


// --- Start HTML content for PDF ---
$html = "
<!DOCTYPE html>
<html lang='th'>
<head>
    <meta charset='UTF-8'>
    <style>
        body { 
            font-family: 'sarabun', sans-serif;
            font-size: 10pt; 
            color: #000;
        }
        .copy {
            /* REMOVED fixed height to allow content to flow naturally */
            padding: 5mm;
            box-sizing: border-box;
            position: relative;
            border: 1px solid #000;
        }
        .copy.original { 
            margin-bottom: 5mm; 
        }
        .copy-title {
            position: absolute;
            top: -10px;
            left: 20px;
            background: #fff;
            padding: 0 10px;
            font-weight: bold;
            font-size: 14pt;
        }
        .header-table { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
        .header-table td { border: none; padding: 0; vertical-align: top; }
        .logo-cell { width: 20%; text-align: left; }
        .company-cell { width: 50%; text-align: center; font-size: 10pt; padding-top:5px;}
        .company-name { font-size: 16pt; font-weight: bold; margin-bottom: 2px; }
        .doc-info-cell { width: 30%; text-align: right; font-size: 10pt; }
        .doc-title { font-size: 16pt; font-weight: bold; margin-bottom: 5px; color: #000; }
        
        table.document-table { width: 100%; border-collapse: collapse; }
        .document-table th, .document-table td {
            border: 1px solid #555;
            padding: 4px 6px;
            font-size: 10pt;
            vertical-align: top;
        }
        .section-header { text-align: left; background-color: #f2f2f2; font-weight: bold; }
        .field-label { width: 25%; font-weight: bold; }
        
        /* UPDATED: Signature area with a two-row structure */
        .signature-area {
            width: 100%;
            border-collapse: collapse;
            margin-top: 5px; /* Space after the main table */
        }
        .signature-area .signature-line-cell {
            border-bottom: 1px dotted #000; /* Dotted line at the bottom of the cell */
            height: 50px; /* This creates the space for signing */
        }
        .signature-area .signature-label-cell {
            border: none;
            text-align: center;
            vertical-align: top;
            font-size: 10pt;
            padding-top: 5px; /* Space between line and text */
        }
        .signature-area .spacer {
            width: 20%; /* Adjust space between signatures */
            border: none;
        }

    </style>
</head>
<body>
    <div class='copy original'>
        <div class='copy-title'>ต้นฉบับ (สำหรับลูกค้า)</div>
        {$headerHtml}
        {$contentHtml}
    </div>
    <div class='copy duplicate'>
        <div class='copy-title'>สำเนา (สำหรับบริษัท)</div>
        {$headerHtml}
        {$contentHtml}
    </div>
</body>
</html>
";
// --- End HTML content ---

// --- mPDF Generation ---
try {
    $defaultConfig = (new Mpdf\Config\ConfigVariables())->getDefaults();
    $fontDirs = $defaultConfig['fontDir'];

    $defaultFontConfig = (new Mpdf\Config\FontVariables())->getDefaults();
    $fontData = $defaultFontConfig['fontdata'];

    $mpdf = new \Mpdf\Mpdf([
        'fontDir' => array_merge($fontDirs, [
            __DIR__ . '/../assets/fonts', // Ensure you have a fonts folder here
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
        'format' => 'A4', 
        'margin_left'   => 1,
        'margin_right'  => 1,
        'margin_top'    => 1,
        'margin_bottom' => 1,
        // Fix for Thai vowel rendering
        'useSubstitutions' => true,
        'useTextGlyphPos' => true,
        'autoScriptToLang' => true,
        'autoLangToFont' => true,
    ]);

    $mpdf->WriteHTML($html);
    
    $fileName = 'pickup-form-' . ($job['control_number'] ?: $job_id) . '.pdf';
    $mpdf->Output($fileName, 'I'); // 'I' for inline display in browser

    exit;

} catch (Exception $e) {
    error_log("PDF Generation Error: " . $e->getMessage());
    die("An error occurred while generating the PDF. Please contact support.");
}
