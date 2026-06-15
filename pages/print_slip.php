<?php
// pages/print_slip.php
require_once __DIR__ . '/../vendor/autoload.php'; 
require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$idInput = $_GET['ids'] ?? $_GET['id'] ?? '';
if (empty($idInput)) {
    die('ไม่ระบุ ID ออเดอร์');
}

$orderIds = array_filter(array_map('intval', explode(',', $idInput)));
if (empty($orderIds)) {
    die('ไม่พบ ID ออเดอร์ที่ถูกต้อง');
}

try {
    $db = getPDO();
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $stmt = $db->prepare("SELECT * FROM sales_orders WHERE id IN ($placeholders)");
    $stmt->execute($orderIds);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($orders)) {
        die('ไม่พบข้อมูลออเดอร์');
    }
} catch (Exception $e) {
    die('เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล: ' . $e->getMessage());
}

$company_name = "BSEXPRESS";
$company_address = "133 หมู่ที่ 1 ถนนบรมราชชนนี ตำบลบางเตย สามพราน นครปฐม 73210";
$company_tax_id = "073-556-300-2997";

function parseThaiAddress($address, $province = '') {
    $subdistrict = '-';
    $district = '-';
    $address = str_replace(["\r", "\n"], ' ', $address);
    if (preg_match('/(?:ตำบล|ต\.)\s*([^\s]+)/u', $address, $matches)) {
        $subdistrict = trim($matches[1]);
    }
    if (preg_match('/(?:อำเภอ|อ\.|เขต)\s*([^\s]+)/u', $address, $matches)) {
        $district = trim($matches[1]);
    }
    $prov = $province;
    if (empty($prov) && preg_match('/(?:จังหวัด|จ\.)\s*([^\s]+)/u', $address, $matches)) {
        $prov = trim($matches[1]);
    }
    $subdistrict = rtrim($subdistrict, ' ,.->');
    $district = rtrim($district, ' ,.->');
    $prov = rtrim($prov, ' ,.->');
    if ($subdistrict === '-' && $district === '-' && empty($prov)) {
        return '-';
    }
    $parts = [];
    if ($subdistrict !== '-') $parts[] = $subdistrict;
    if ($district !== '-') $parts[] = $district;
    if (!empty($prov)) $parts[] = $prov;
    return implode(' -> ', $parts);
}

function formatThaiDateBE($dateStr) {
    if (empty($dateStr)) {
        $timestamp = time();
    } else {
        $timestamp = strtotime($dateStr);
    }
    $months = [
        1 => 'ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.',
        'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'
    ];
    $day = date('d', $timestamp);
    $month = $months[(int)date('m', $timestamp)];
    $year = (int)date('Y', $timestamp) + 543;
    $time = date('H:i', $timestamp);
    return "$day $month $year $time";
}

// จัดกลุ่มออเดอร์ตามผู้ส่ง (ชื่อและเบอร์โทร)
$groupedOrders = [];
foreach ($orders as $order) {
    $senderName = trim($order['sender_name'] ?? '');
    $senderPhone = trim($order['sender_phone'] ?? '');
    $key = $senderPhone . '_' . $senderName;
    $groupedOrders[$key][] = $order;
}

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
        'format' => [80, 240], // ใช้หน้ากว้าง 80mm
        'margin_left'   => 4,
        'margin_right'  => 4,
        'margin_top'    => 4,
        'margin_bottom' => 4,
        'useSubstitutions' => true,
        'useTextGlyphPos' => true,
        'autoScriptToLang' => true,
        'autoLangToFont' => true,
    ]);

    $pageIndex = 0;
    foreach ($groupedOrders as $senderKey => $senderOrders) {
        if ($pageIndex > 0) {
            $mpdf->AddPage();
        }
        $pageIndex++;

        $isCombined = (count($senderOrders) > 1);
        $firstOrder = $senderOrders[0];

        $orderNoText = $isCombined ? 'SO-COMBINED-' . ($firstOrder['id']) : ($firstOrder['order_no'] ?: '-');
        $keyDateText = formatThaiDateBE($firstOrder['order_date'] ?? '');
        $serviceTypeText = $isCombined ? 'ส่งพัสดุทั่วไป (รวม)' : ($firstOrder['service_type'] ?: 'ส่งพัสดุทั่วไป');
        $cashierText = htmlspecialchars($firstOrder['sales'] ?: '-');

        $senderNameText = htmlspecialchars($firstOrder['sender_name'] ?? '-');
        $senderPhoneText = htmlspecialchars($firstOrder['sender_phone'] ?? '');

        $receiverNameText = $isCombined ? '(หลายรายชื่อ - ดูรายละเอียดในตาราง)' : htmlspecialchars($firstOrder['receiver_name'] ?? '-');
        $receiverPhoneText = $isCombined ? '-' : htmlspecialchars($firstOrder['receiver_phone'] ?? '');
        $receiverAddressText = $isCombined ? '-' : htmlspecialchars($firstOrder['receiver_address'] ?? '');

        // คำนวณยอดสะสม
        $totalWeight = 0;
        $totalQty = 0;
        $totalShipping = 0;
        $totalDiscount = 0;
        $totalCod = 0;
        $paymentMethods = [];

        foreach ($senderOrders as $o) {
            $totalWeight += (float)($o['weight'] ?? 0.0);
            $totalQty += (int)($o['quantity'] ?? 1);
            $totalShipping += (float)($o['order_total'] ?? 0.0);
            $totalDiscount += (float)($o['discount'] ?? 0.0);
            $totalCod += (float)($o['cod_amount'] ?? 0.0);
            if (!empty($o['payment_method'])) {
                $paymentMethods[] = $o['payment_method'];
            }
        }
        $paymentMethodText = empty($paymentMethods) ? 'เงินสด' : implode(', ', array_unique($paymentMethods));
        $netTotal = $totalShipping - $totalDiscount;

        // ประกอบตารางรายการ
        $tableRowsHtml = '';
        if (!$isCombined) {
            $o = $firstOrder;
            $parsedAddr = parseThaiAddress($o['receiver_address'] ?? '', $o['province'] ?? '');
            $desc = htmlspecialchars($o['tracking_no'] ?? '-');
            if ($parsedAddr !== '-') {
                $desc .= "<br><span style='font-size: 7.2pt; color: #444;'>ปลายทาง: " . htmlspecialchars($parsedAddr) . "</span>";
            }
            if (!empty($o['parcel_details'])) {
                $desc .= "<br><span style='font-size: 7.2pt; color: #555;'>(" . htmlspecialchars($o['parcel_details']) . ")</span>";
            }
            $tableRowsHtml .= "
            <tr>
                <td style='border-bottom: 0.3px solid #ccc; padding: 4px 0;'>1. {$desc}</td>
                <td class='text-center' style='border-bottom: 0.3px solid #ccc; padding: 4px 0;'>" . (int)($o['quantity'] ?? 1) . " " . htmlspecialchars($o['unit_name'] ?: 'ชิ้น') . "</td>
                <td class='text-right' style='border-bottom: 0.3px solid #ccc; padding: 4px 0;'>฿" . number_format($o['order_total'] ?? 0.0, 2) . "</td>
            </tr>";
        } else {
            foreach ($senderOrders as $idx => $o) {
                $parsedAddr = parseThaiAddress($o['receiver_address'] ?? '', $o['province'] ?? '');
                $desc = "<strong>ผู้รับ:</strong> " . htmlspecialchars($o['receiver_name'] ?? '-') . " (" . htmlspecialchars($o['receiver_phone'] ?? '') . ")<br>";
                $desc .= "Tracking: " . htmlspecialchars($o['tracking_no'] ?? '-');
                if ($parsedAddr !== '-') {
                    $desc .= "<br><span style='font-size: 7.2pt; color: #444;'>ปลายทาง: " . htmlspecialchars($parsedAddr) . "</span>";
                }
                if (!empty($o['parcel_details'])) {
                    $desc .= "<br><span style='font-size: 7.2pt; color: #555;'>(" . htmlspecialchars($o['parcel_details']) . ")</span>";
                }
                $tableRowsHtml .= "
                <tr>
                    <td style='border-bottom: 0.3px solid #ccc; padding: 5px 0; line-height: 1.25;'>" . ($idx + 1) . ". {$desc}</td>
                    <td class='text-center' style='border-bottom: 0.3px solid #ccc; padding: 5px 0;'>" . (int)($o['quantity'] ?? 1) . " " . htmlspecialchars($o['unit_name'] ?: 'ชิ้น') . "</td>
                    <td class='text-right' style='border-bottom: 0.3px solid #ccc; padding: 5px 0;'>฿" . number_format($o['order_total'] ?? 0.0, 2) . "</td>
                </tr>";
            }
        }

        $qrCodeData = $isCombined ? 'SO-COMBINED-' . $firstOrder['id'] : ($firstOrder['tracking_no'] ?? '');
        $currentDateText = formatThaiDateBE(null);

        $html = "
        <!DOCTYPE html>
        <html lang='th'>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { 
                    font-family: 'sarabun', sans-serif;
                    font-size: 8.5pt; 
                    color: #000;
                    margin: 0;
                    padding: 0;
                }
                .text-center { text-align: center; }
                .text-right { text-align: right; }
                .fw-bold { font-weight: bold; }
                .border-bottom-dashed {
                    border-bottom: 0.5px dashed #000;
                    padding-bottom: 5px;
                    margin-bottom: 5px;
                }
                .logo-container {
                    text-align: center;
                    margin-bottom: 4px;
                }
                .logo-img {
                    width: 45px;
                    height: auto;
                }
                .logo-text {
                    font-size: 14pt;
                    font-weight: bold;
                    letter-spacing: 0.5px;
                    margin-top: 2px;
                    margin-bottom: 2px;
                }
                .company-desc {
                    font-size: 7.5pt;
                    line-height: 1.2;
                    color: #333;
                }
                .info-table {
                    width: 100%;
                    border-collapse: collapse;
                    font-size: 8pt;
                    margin-top: 5px;
                }
                .info-table td {
                    padding: 2px 0;
                    vertical-align: top;
                }
                .items-table {
                    width: 100%;
                    border-collapse: collapse;
                    font-size: 8pt;
                    margin-top: 8px;
                }
                .items-table th {
                    border-bottom: 0.5px dashed #000;
                    border-top: 0.5px dashed #000;
                    padding: 4px 0;
                    font-weight: bold;
                }
                .items-table td {
                    padding: 4px 0;
                    vertical-align: top;
                }
                .summary-table {
                    width: 100%;
                    border-collapse: collapse;
                    font-size: 8pt;
                    margin-top: 5px;
                }
                .summary-table td {
                    padding: 2px 0;
                }
                .cod-box {
                    border: 1px solid #000;
                    padding: 6px;
                    text-align: center;
                    font-size: 10pt;
                    font-weight: bold;
                    margin-top: 8px;
                    margin-bottom: 8px;
                }
                .footer-table {
                    width: 100%;
                    margin-top: 10px;
                    border-collapse: collapse;
                }
                .footer-table td {
                    vertical-align: middle;
                }
                .signature-container {
                    text-align: center;
                    font-size: 7.5pt;
                    border-top: 0.5px dotted #666;
                    padding-top: 5px;
                    margin-top: 15px;
                }
            </style>
        </head>
        <body>
            <!-- Company Header with Logo -->
            <div class='text-center border-bottom-dashed'>
                <div class='logo-container'>
                    <img class='logo-img' src='" . __DIR__ . "/../images/logo.png'>
                </div>
                <div class='logo-text'>{$company_name}</div>
                <div class='company-desc'>
                    {$company_address}<br>
                    เลขประจำตัวผู้เสียภาษี: {$company_tax_id}
                </div>
            </div>

            <!-- Receipt Details -->
            <div class='border-bottom-dashed'>
                <table class='info-table'>
                    <tr>
                        <td class='fw-bold' style='width: 35%;'>เลขที่ใบเสร็จ:</td>
                        <td>" . htmlspecialchars($orderNoText) . "</td>
                    </tr>
                    <tr>
                        <td class='fw-bold'>วันที่คีย์:</td>
                        <td>" . htmlspecialchars($keyDateText) . "</td>
                    </tr>
                    <tr>
                        <td class='fw-bold'>ประเภทบริการ:</td>
                        <td>" . htmlspecialchars($serviceTypeText) . "</td>
                    </tr>
                    <tr>
                        <td class='fw-bold'>ผู้รับเงิน:</td>
                        <td>" . htmlspecialchars($cashierText) . "</td>
                    </tr>
                </table>
            </div>

            <!-- Sender & Receiver -->
            <div class='border-bottom-dashed' style='font-size: 8pt;'>
                <div style='margin-bottom: 3px;'><strong style='font-size: 8.5pt;'>ผู้ส่ง:</strong> " . $senderNameText . "</div>
                <div style='color: #444; margin-bottom: 5px;'>" . $senderPhoneText . "</div>
                <div style='margin-bottom: 3px;'><strong style='font-size: 8.5pt;'>ผู้รับ:</strong> " . $receiverNameText . "</div>
                " . (!$isCombined ? "
                <div style='color: #444; margin-bottom: 3px;'>" . $receiverPhoneText . "</div>
                <div style='color: #555; line-height: 1.2;'>" . $receiverAddressText . "</div>
                " : "") . "
            </div>

            <!-- Items Table -->
            <table class='items-table'>
                <thead>
                    <tr>
                        <th style='text-align: left; width: 50%;'>NO. รายละเอียด</th>
                        <th class='text-center' style='width: 20%;'>จำนวน</th>
                        <th class='text-right' style='width: 30%;'>ยอดเงิน</th>
                    </tr>
                </thead>
                <tbody>
                    {$tableRowsHtml}
                </tbody>
            </table>

            <!-- Summary Charges -->
            <div class='border-bottom-dashed' style='margin-top: 5px;'>
                <table class='summary-table'>
                    <tr>
                        <td>ค่าขนส่งพัสดุ:</td>
                        <td class='text-right fw-bold'>฿" . number_format($totalShipping, 2) . "</td>
                    </tr>
                    " . ($totalDiscount > 0 ? "
                    <tr>
                        <td>ส่วนลด:</td>
                        <td class='text-right fw-bold' style='color: red;'>-฿" . number_format($totalDiscount, 2) . "</td>
                    </tr>
                    " : '') . "
                    <tr style='font-size: 9.5pt;'>
                        <td class='fw-bold'>ยอดชำระสุทธิ:</td>
                        <td class='text-right fw-bold'>฿" . number_format($netTotal, 2) . "</td>
                    </tr>
                    <tr>
                        <td>ช่องทางชำระเงิน:</td>
                        <td class='text-right'>" . htmlspecialchars($paymentMethodText) . "</td>
                    </tr>
                </table>
            </div>

            <!-- COD Highlight (if COD exists) -->
            " . ($totalCod > 0 ? "
            <div class='cod-box'>
                ยอดเก็บเงินปลายทาง (COD) รวม<br>
                <span style='font-size: 13pt; font-weight: 800;'>฿" . number_format($totalCod, 2) . "</span>
            </div>
            " : '') . "

            <!-- Footer QR Code & Cashier Signature side-by-side -->
            <table class='footer-table'>
                <tr>
                    <td style='width: 45%; text-align: left;'>
                        <barcode code='" . htmlspecialchars($qrCodeData) . "' type='QR' size='0.85' error='M' />
                    </td>
                    <td style='width: 55%; text-align: center; padding-left: 5px;'>
                        <div class='signature-container'>
                            ลงชื่อผู้รับเงิน / Cashier<br>
                            วันที่: " . date('d/m/', time()) . (date('Y', time()) + 543) . "
                        </div>
                    </td>
                </tr>
            </table>

            <!-- Footer Notice -->
            <div class='text-center' style='font-size: 7.5pt; color: #444; line-height: 1.3; margin-top: 8px;'>
                ขอบคุณที่ใช้บริการ BSEXPRESS<br>
                * กรุณาเก็บใบเสร็จนี้ไว้เป็นหลักฐานอ้างอิง *
            </div>
        </body>
        </html>
        ";

        $mpdf->WriteHTML($html);
    }

    $fileName = 'slip-' . (count($orderIds) > 1 ? 'bulk' : ($orders[0]['tracking_no'] ?? $orderIds[0])) . '.pdf';
    $mpdf->Output($fileName, 'I');
    exit;

} catch (Exception $e) {
    error_log("Receipt Slip PDF Generation Error: " . $e->getMessage());
    die("เกิดข้อผิดพลาดในการสร้างใบเสร็จ: " . $e->getMessage());
}
