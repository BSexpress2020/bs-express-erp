<?php
require_once __DIR__ . '/../includes/api_guard.php';
// Ensure you have the mPDF library installed, e.g., via composer require mpdf/mpdf
require_once __DIR__ . '/../vendor/autoload.php'; 
require_once __DIR__ . '/../includes/functions.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die('Invalid Request: ID is missing or invalid.');
}

$voucher_id = (int)$_GET['id'];

try {
    $db = getPDO();
    
    // Fetch payment voucher details
    $stmt = $db->prepare("SELECT * FROM payment_vouchers WHERE id = ?");
    $stmt->execute([$voucher_id]);
    $pv = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$pv) {
        die('Payment Voucher not found.');
    }

    // Fetch payment voucher items
    $items_stmt = $db->prepare("SELECT * FROM payment_voucher_items WHERE voucher_id = ? ORDER BY id ASC");
    $items_stmt->execute([$voucher_id]);
    $items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

    // --- Start HTML content for PDF ---
    $html = "
    <style>
        body { 
            font-family: 'sarabun', sans-serif; /* Use the custom Sarabun font */
            font-size: 10pt; 
        }
        table { 
            width: 100%; 
            border-collapse: collapse; 
        }
        th, td { 
            border: 1px solid #333; 
            padding: 5px 6px; 
            vertical-align: top; 
        }
        th { 
            background-color: #f2f2f2; 
            text-align: center; 
            font-weight: bold;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .total-row td { font-weight: bold; }
        .signature-box { 
            text-align: center; 
            width: 80%;
            margin: 0 auto;
            padding-top: 30px;
            border-top: 1px dotted #555;
            margin-top: 5px;
        }
        .no-border { border: none; } /* Utility class for no border */
    </style>

    <body>
        <table class='no-border' style='margin-bottom: 15px;'>
            <tr class='no-border'>
                <td class='no-border' style='width:15%; text-align:center;'>
                    <!-- Make sure the path to the logo is correct -->
                    <img src='" . realpath(__DIR__ . '/../images/logo.png') . "' style='height:50px; width:auto;'>
                </td>
                <td class='no-border' style='width:70%; text-align:center;'>
                    <div style='font-size:1.4em; font-weight:bold;'>บริษัท บีเอส เอ็กซ์เพรส 2020 จำกัด</div>
                    <div style='font-size:1.1em; font-weight:bold;'>BS EXPRESS 2020 Co.,Ltd</div>
                    <div style='font-size:1.1em; font-weight:bold; margin-top: 10px;'>ใบสำคัญจ่าย</div>
                </td>
                <td class='no-border' style='width:15%;'></td>
            </tr>
        </table>

        <table class='no-border' style='margin-bottom: 10px;'>
             <tr class='no-border'>
                <td class='no-border' style='width:65%;'>
                    <b>จ่ายให้ :</b> " . htmlspecialchars($pv['payee_name']) . "<br>
                    <b>ที่อยู่ :</b> " . htmlspecialchars($pv['payee_address'] ?: '-') . "<br>
                    <b>เลขประจำตัวผู้เสียภาษี (Tax ID):</b> " . htmlspecialchars($pv['payee_idcard'] ?: '-') . "
                </td>
                <td class='no-border' style='width:35%; vertical-align:top;'>
                    <b>เลขที่ :</b> " . htmlspecialchars($pv['pv_code']) . "<br>
                    <b>วันที่ :</b> " . htmlspecialchars(date_format(date_create($pv['date']), 'd/m/Y')) . "
                </td>
            </tr>
        </table>
        
        <table>
            <thead>
                <tr>
                    <th style='width:10%;'>จำนวน<br></th>
                    <th style='width:55%;'>รายการ<br></th>
                    <th style='width:15%;'>หน่วยละ<br></th>
                    <th style='width:20%;'>จำนวนเงิน<br></th>
                </tr>
            </thead>
            <tbody>";
    
    foreach($items as $item) {
        $html .= "<tr>
            <td class='text-center'>" . htmlspecialchars($item['qty']) . "</td>
            <td>" . nl2br(htmlspecialchars($item['description'])) . "</td>
            <td class='text-right'>" . number_format($item['unit_price'], 2) . "</td>
            <td class='text-right'>" . number_format($item['total'], 2) . "</td>
        </tr>";
    }
    
    $html .= "
            <tr class='total-row'>
                <td colspan='2' style='text-align:center; font-weight:bold;'>" . htmlspecialchars($pv['total_text']) . "</td>
                <td style='text-align:right; font-weight:bold;'>ยอดรวม</td>
                <td style='text-align:right; font-weight:bold;'>" . number_format($pv['total'], 2) . "</td>
            </tr>
            </tbody>
        </table>

        <table class='no-border' style='margin-top: 40px; text-align:center;'>
            <tr class='no-border'>
                <td class='no-border'><div class='signature-box'>ผู้รับเงิน<br></div></td>
                <td class='no-border'><div class='signature-box'>ผู้ตรวจสอบ<br></div></td>
                <td class='no-border'><div class='signature-box'>ผู้อนุมัติ<br></div></td>
            </tr>
        </table>

    </body>";
    // --- End HTML content ---
    
    // --- mPDF Configuration ---
    $defaultConfig = (new Mpdf\Config\ConfigVariables())->getDefaults();
    $fontDirs = $defaultConfig['fontDir'];

    $defaultFontConfig = (new Mpdf\Config\FontVariables())->getDefaults();
    $fontData = $defaultFontConfig['fontdata'];

    $mpdf = new \Mpdf\Mpdf([
        'fontDir' => array_merge($fontDirs, [
            __DIR__ . '/../assets/fonts', // Path to your custom fonts
        ]),
        'fontdata' => $fontData + [
            // Add Sarabun font configuration
            'sarabun' => [
                'R' => 'Sarabun-Regular.ttf',
                'B' => 'Sarabun-Bold.ttf',
                'I' => 'Sarabun-Italic.ttf',
                'BI' => 'Sarabun-BoldItalic.ttf',
            ]
        ],
        'default_font' => 'sarabun',
        'mode' => 'utf-8',
        'format' => 'A5',
        'margin_left'   => 5,
        'margin_right'  => 5,
        'margin_top'    => 5,
        'margin_bottom' => 5,

        // --- [FIX] Added options to correctly render complex Thai characters ---
        'useSubstitutions' => true,
        'useTextGlyphPos' => true, // This is the key for correct vowel/tone mark positioning
        'autoScriptToLang' => true,
        'autoLangToFont' => true,
    ]);

    $mpdf->WriteHTML($html);
    $mpdf->Output('payment-voucher-' . $pv['pv_code'] . '.pdf', 'I'); // 'I' for inline display
    exit;

} catch (Exception $e) {
    // Log error instead of dying for production environments
    error_log("PDF Generation Error: " . $e->getMessage());
    die("An error occurred while generating the PDF. Please contact support.");
}
