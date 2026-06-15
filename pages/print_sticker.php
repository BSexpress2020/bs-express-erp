<?php
// pages/print_sticker.php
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
        'format' => [100, 80], // 100mm width, 80mm height (10x8 cm)
        'margin_left'   => 3,
        'margin_right'  => 3,
        'margin_top'    => 3,
        'margin_bottom' => 3,
        'useSubstitutions' => true,
        'useTextGlyphPos' => true,
        'autoScriptToLang' => true,
        'autoLangToFont' => true,
    ]);

    function maskPhoneNumber($phone) {
        $phone = trim($phone);
        if (strlen($phone) >= 9) {
            return substr($phone, 0, 3) . '****' . substr($phone, -3);
        }
        return $phone;
    }

    foreach ($orders as $orderIndex => $order) {
        $qty = (int)($order['quantity'] ?? 1);
        if ($qty < 1) {
            $qty = 1;
        }

        $service_type = $order['service_type'] ?: 'Normal';
        $routing_region = $order['region'] ?: '-';
        $routing_province = $order['province'] ?: '-';
        $dimensions = ($order['width'] || $order['length'] || $order['height']) ? (float)$order['width'] . 'x' . (float)$order['length'] . 'x' . (float)$order['height'] . ' cm' : '-';
        
        $sender_phone_masked = maskPhoneNumber($order['sender_phone'] ?? '');

        for ($i = 1; $i <= $qty; $i++) {
            if ($orderIndex > 0 || $i > 1) {
                $mpdf->AddPage();
            }

            // จัดเตรียมกล่อง COD หรือ การชำระเงิน
            $codHtml = "";
            if ((float)($order['cod_amount'] ?? 0.0) > 0) {
                $codHtml = "
                <div style='border: 1px solid #000; padding: 2px; text-align: center; margin-bottom: 2px; background-color: #ffeef0;'>
                    <span style='font-size: 6.5pt; font-weight: bold; color: red;'>COD (เก็บปลายทาง)</span><br>
                    <span style='font-size: 9.5pt; font-weight: 800; color: red;'>฿" . number_format($order['cod_amount'], 2) . "</span>
                </div>";
            } else {
                $payment_method_display = (strtoupper($order['payment_method']) === 'COD' ? 'ชำระปลายทาง' : 'จ่ายล่วงหน้า (' . htmlspecialchars($order['payment_method'] ?: 'เงินสด') . ')');
                $codHtml = "
                <div style='border: 1px solid #000; padding: 2px; text-align: center; margin-bottom: 2px;'>
                    <span style='font-size: 6pt; color: #555;'>การชำระเงิน</span><br>
                    <span style='font-size: 8pt; font-weight: bold;'>" . htmlspecialchars($payment_method_display) . "</span>
                </div>";
            }

            $html = "
            <!DOCTYPE html>
            <html lang='th'>
            <head>
                <meta charset='UTF-8'>
                <style>
                    body { 
                        font-family: 'sarabun', sans-serif;
                        font-size: 8pt; 
                        color: #000;
                        margin: 0;
                        padding: 0;
                    }
                    .sticker-table {
                        width: 100%;
                        border-collapse: collapse;
                        border: 1.5px solid #000;
                    }
                    .sticker-table td {
                        padding: 3px;
                    }
                    .text-center { text-align: center; }
                    .text-right { text-align: right; }
                    .fw-bold { font-weight: bold; }
                    .font-mono { font-family: monospace; }
                </style>
            </head>
            <body>
                <table class='sticker-table'>
                    <!-- ส่วนหัว: โลโก้, บาร์โค้ด, ชิ้นงาน -->
                    <tr>
                        <td style='width: 32%; border-right: 1px solid #000; border-bottom: 1px solid #000; text-align: center; vertical-align: middle;'>
                            <img src='" . __DIR__ . "/../images/logo.png' style='width: 32px; height: auto; margin-bottom: 2px;'><br>
                            <span style='font-size: 6pt; font-weight: bold; display: block;'>เลขพัสดุ (Tracking)</span>
                            <div style='margin-top: 1px;'>
                                <barcode code='" . htmlspecialchars($order['tracking_no'] ?? '') . "' type='QR' size='0.62' error='M' />
                            </div>
                        </td>
                        <td style='width: 48%; border-right: 1px solid #000; border-bottom: 1px solid #000; vertical-align: top;'>
                            <div style='font-size: 11.5pt; font-weight: bold; font-family: monospace; letter-spacing: -0.2px;'>" . htmlspecialchars($order['tracking_no'] ?? '') . "</div>
                            <div style='font-size: 6.8pt; line-height: 1.2; margin-top: 2px;'>
                                <strong>วันที่:</strong> " . date('d/m/Y', strtotime($order['order_date'] ?: 'now')) . " &nbsp; <strong>กลุ่ม:</strong> " . htmlspecialchars($order['branch_group'] ?: 'ONLINE') . "<br>
                                <strong>น้ำหนัก:</strong> " . number_format($order['weight'] ?? 0.0, 3) . " kg &nbsp; <strong>ขนาด:</strong> {$dimensions}<br>
                                <strong>อ้างอิง:</strong> " . htmlspecialchars($order['order_no'] ?? '-') . "
                            </div>
                            " . (!empty($order['parcel_details']) ? "
                            <div style='font-size: 6.5pt; color: #444; border-top: 0.5px dotted #aaa; margin-top: 2px; padding-top: 1px;'>
                                <strong>รายละเอียด:</strong> " . htmlspecialchars($order['parcel_details']) . "
                            </div>
                            " : "") . "
                        </td>
                        <td style='width: 20%; border-bottom: 1px solid #000; text-align: center; vertical-align: top;'>
                            <div style='font-size: 13pt; font-weight: bold; margin-bottom: 2px;'>" . $i . " / " . $qty . "</div>
                            <barcode code='https://line.me/ti/p/@bsexpress' type='QR' size='0.52' error='M' />
                            <div style='font-size: 5.5pt; color: #444; margin-top: 1px; line-height: 1;'>ประเมินความพึงพอใจ</div>
                        </td>
                    </tr>

                    <!-- ส่วนกลาง: ข้อมูลผู้รับ (Receiver) -->
                    <tr>
                        <td colspan='3' style='border-bottom: 1px solid #000; padding: 5px; vertical-align: top; background-color: #fafafa;'>
                            <div style='font-size: 7.5pt; font-weight: bold; text-decoration: underline;'>ผู้รับ (RECEIVER)</div>
                            <div style='margin-top: 1px; margin-bottom: 1px;'>
                                <span style='font-size: 10.5pt; font-weight: bold;'>" . htmlspecialchars($order['receiver_name'] ?? '-') . "</span>
                                &nbsp;&nbsp;&nbsp;
                                <span style='font-size: 11pt; font-weight: bold; font-family: monospace;'>Tel: " . htmlspecialchars($order['receiver_phone'] ?? '') . "</span>
                            </div>
                            <div style='font-size: 8.8pt; line-height: 1.35; font-weight: 500;'>" . htmlspecialchars($order['receiver_address'] ?? '') . "</div>
                        </td>
                    </tr>

                    <!-- ส่วนล่าง: ข้อมูลผู้ส่ง, COD/เงินสด และช่องปลายทาง -->
                    <tr>
                        <td colspan='2' style='border-right: 1px solid #000; padding: 4px; vertical-align: top; font-size: 7pt; line-height: 1.15;'>
                            <div style='font-size: 6.5pt; font-weight: bold; text-decoration: underline;'>ผู้ส่ง (SENDER)</div>
                            <strong>" . htmlspecialchars($order['sender_name'] ?? '-') . "</strong> &nbsp; Tel: {$sender_phone_masked}<br>
                            " . htmlspecialchars($order['sender_address'] ?? '') . "
                        </td>
                        <td style='padding: 2px; vertical-align: middle; text-align: center;'>
                            {$codHtml}
                            <div style='background-color: #000; color: #fff; font-size: 11.5pt; font-weight: bold; padding: 5px 2px; text-align: center; border-radius: 2px;'>
                                " . htmlspecialchars($routing_region) . "
                            </div>
                        </td>
                    </tr>
                </table>
            </body>
            </html>
            ";

            $mpdf->WriteHTML($html);
        }
    }

    $fileName = 'label-' . (count($orderIds) > 1 ? 'bulk' : ($orders[0]['tracking_no'] ?? $orderIds[0])) . '.pdf';
    $mpdf->Output($fileName, 'I');
    exit;

} catch (Exception $e) {
    error_log("Shipping Sticker PDF Generation Error: " . $e->getMessage());
    die("เกิดข้อผิดพลาดในการสร้างสติ๊กเกอร์: " . $e->getMessage());
}
