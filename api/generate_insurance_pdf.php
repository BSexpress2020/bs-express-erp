<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die('Invalid Request: ID is missing or invalid.');
}

$id = (int)$_GET['id'];
try {
    $db = getPDO();
    $stmt = $db->prepare('SELECT * FROM insurance_purchases WHERE id = ?');
    $stmt->execute([$id]);
    $ins = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$ins) die('Insurance purchase not found.');

    $itemsStmt = $db->prepare('SELECT * FROM insurance_items WHERE purchase_id = ? ORDER BY id ASC');
    $itemsStmt->execute([$id]);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

    // Build items HTML
    $rowNum = 1;
    $itemsHtml = '';
    foreach ($items as $it) {
        $itemsHtml .= '<tr>
<td style="text-align:center; border-right:1px solid #ddd;">' . $rowNum++ . '</td>
<td style="padding-left:8px; border-right:1px solid #ddd;">
    <strong style="font-size:13px;">ค่าเบี้ยประกันความเสียหาย/สูญหาย</strong><br>
    <span style="font-size:11px; color:#666;">' . htmlspecialchars($it['description']) . '</span>
</td>
<td style="text-align:right; padding-right:8px; border-right:1px solid #ddd;">' . number_format($it['declared_value'], 2) . '</td>
<td style="text-align:center; border-right:1px solid #ddd;">' . number_format($it['rate'], 2) . '%</td>
<td style="text-align:right; padding-right:8px; font-weight:bold;">' . number_format($it['total'], 2) . '</td>
</tr>';
    }

    $html = '<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <style>
        body { 
            font-family: sarabun, serif; 
            margin: 0; 
            padding: 0; 
            color: #2d3748;
            font-size: 13px;
            line-height: 1.5;
        }
        table { border-collapse: collapse; width: 100%; }
        .header-table td { padding: 6px; vertical-align: middle; }
        .section-title {
            font-weight: bold;
            font-size: 12px;
            color: #1a202c;
            border-bottom: 2px solid #e2e8f0;
            padding-bottom: 4px;
            margin-bottom: 8px;
        }
        .info-row {
            margin-bottom: 4px;
            font-size: 12px;
        }
        .info-label {
            font-weight: 600;
            display: inline-block;
            width: 90px;
            color: #4a5568;
        }
        .items-table {
            border: 1px solid #cbd5e0;
            margin: 12px 0;
        }
        .items-table th {
            background: linear-gradient(to bottom, #f7fafc 0%, #edf2f7 100%);
            padding: 8px;
            font-size: 12px;
            font-weight: bold;
            border-bottom: 2px solid #cbd5e0;
            color: #2d3748;
        }
        .items-table td {
            padding: 8px 6px;
            font-size: 12px;
            border-bottom: 1px solid #e2e8f0;
        }
        .summary-table {
            border: 1px solid #cbd5e0;
            font-size: 12px;
        }
        .summary-table td {
            padding: 6px 10px;
            border: 1px solid #e2e8f0;
        }
        .warning-box {
            border: 1px solid #fc8181;
            border-left: 4px solid #e53e3e;
            background-color: #fff5f5;
            padding: 10px 12px;
            font-size: 11px;
            margin: 12px 0;
            border-radius: 4px;
        }
        .warning-box ul {
            margin: 5px 0 0 0;
            padding-left: 20px;
        }
        .warning-box li {
            margin-bottom: 4px;
            line-height: 1.5;
        }
    </style>
</head>
<body>
    <!-- Header Section -->
    <table class="header-table">
        <tr>
            <td style="width:14%; text-align:center; vertical-align:middle;">
                <img src="' . __DIR__ . '/../images/logo.png" style="max-width:120px; max-height:120px; display:block; margin:0 auto;">
            </td>
            <td style="width:46%; padding-left:10px; vertical-align:middle;">
                <div style="font-size:16px; font-weight:bold; color:#c53030; margin-bottom:2px;">BS EXPRESS 2020</div>
                <div style="font-size:13px; color:#4a5568; margin-bottom:4px;">บริษัท บีเอส เอ็กซ์เพรส 2020 จำกัด</div>
                <div style="font-size:11px; color:#718096; line-height:1.4;">
                    สำนักงานใหญ่: สถานีขนส่งสินค้าพุทธมณฑลสาย 5 ชานชาลาที่ 11 ห้องที่ 16-17 133 หมู่ที่ 1 ถนนบรมราชชนนี ตำบลบางเตย อำเภอสามพราน จังหวัดนครปฐม 73210<br>
                    เลขประจำตัวผู้เสียภาษี: 073-556-300-2997<br>
                    โทร: 02-114-8855 | Line: @bsexpress
                </div>
            </td>
            <td style="width:40%; text-align:right; padding-right:0; vertical-align:top;">
                <div style="font-size:18px; font-weight:bold; color:#1a202c; line-height: 1.6; padding-bottom: 5px;">ใบเสร็จรับเงิน</div>
                <div style="font-size:11px; color:#718096; padding-bottom: 8px;">RECEIPT / INSURANCE SERVICE</div>
                <div style="font-size:11px; color:#718096; margin-top:4px;">ต้นฉบับ (Original)</div>
            </td>
        </tr>
    </table>

    <div style="margin:12px 0; border-bottom:2px solid #c53030;"></div>

    <!-- Customer & Document Info -->
    <table style="margin-bottom:10px;">
        <tr>
            <td style="width:50%; vertical-align:top; padding-right:10px;">
                <div class="section-title">ข้อมูลลูกค้า (Customer)</div>
                <div class="info-row"><span class="info-label">ชื่อลูกค้า:</span>' . htmlspecialchars($ins['customer_name']) . '</div>
                <div class="info-row"><span class="info-label">ที่อยู่:</span>' . htmlspecialchars($ins['customer_address']) . '</div>
                <div class="info-row"><span class="info-label">โทรศัพท์:</span>' . htmlspecialchars($ins['customer_phone']) . '</div>
            </td>
            <td style="width:50%; vertical-align:top; padding-left:10px;">
                <div class="section-title">รายละเอียดเอกสาร (Reference)</div>
                <div class="info-row"><span class="info-label">เลขที่เอกสาร:</span>' . htmlspecialchars($ins['ins_code']) . '</div>
                <div class="info-row"><span class="info-label">วันที่:</span>' . htmlspecialchars(date_format(date_create($ins['date']), 'd M Y')) . '</div>
                <div class="info-row"><span class="info-label">เลขพัสดุ:</span>' . htmlspecialchars($ins['parcel_number']) . '</div>
                <div class="info-row"><span class="info-label">น้ำหนัก:</span>' . htmlspecialchars($ins['weight'] ?? 0) . ' กก.</div>
                <div class="info-row"><span class="info-label">ประเภทสินค้า:</span>' . htmlspecialchars($ins['product_category'] ?? 'ไม่ระบุ') . '</div>
            </td>
        </tr>
    </table>

    <!-- Items Table -->
    <table class="items-table">
        <thead>
            <tr>
                <th style="width:6%; text-align:center; border-right:1px solid #cbd5e0;">ลำดับ</th>
                <th style="width:42%; text-align:left; border-right:1px solid #cbd5e0;">รายการ (Description)</th>
                <th style="width:18%; text-align:right; border-right:1px solid #cbd5e0;">มูลค่าสินค้า (฿)</th>
                <th style="width:14%; text-align:center; border-right:1px solid #cbd5e0;">อัตราเบี้ย</th>
                <th style="width:20%; text-align:right;">จำนวนเงิน (฿)</th>
            </tr>
        </thead>
        <tbody>
            ' . $itemsHtml . '
        </tbody>
    </table>

    <!-- Payment & Summary Section -->
    <table style="margin-top:12px;">
        <tr>
            <td style="width:45%; vertical-align:top; padding-right:15px;">
                <div style="font-weight:bold; font-size:12px; margin-bottom:8px; color:#2d3748;">วิธีการชำระเงิน:</div>
                   <div style="font-size:12px; margin-bottom:4px;">[ ' . (((($ins['payment_method'] ?? 'cash') === 'cash') ? 'x' : '&nbsp;')) . ' ] เงินสด</div>
                   <div style="font-size:12px; margin-bottom:4px;">[ ' . (((($ins['payment_method'] ?? '') === 'bank') ? 'x' : '&nbsp;')) . ' ] โอนเงินธนาคาร</div>
                   <div style="margin-top:12px; font-style:italic; font-size:11px; color:#4a5568; text-align:right;">(' . htmlspecialchars($ins['total_text']) . ')</div>
            </td>
            <td style="width:55%; vertical-align:top;">
                <table class="summary-table">
                    <tr>
                        <td style="font-weight:600; background:#f7fafc;">รวมเงิน (Subtotal)</td>
                        <td style="text-align:right; font-weight:bold; width:35%;">' . number_format($ins['total'], 2) . '</td>
                    </tr>
                    <tr>
                        <td style="font-weight:600; background:#f7fafc;">ภาษีมูลค่าเพิ่ม 7% (VAT)</td>
                        <td style="text-align:right;">-</td>
                    </tr>
                    <tr style="background:#edf2f7;">
                        <td style="font-weight:bold; font-size:13px;">ยอดรวมสุทธิ (Grand Total)</td>
                        <td style="text-align:right; font-weight:bold; font-size:14px; color:#c53030;">' . number_format($ins['total'], 2) . '</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Warning Box -->
    <div class="warning-box">
        <div style="font-weight:bold; color:#c53030; margin-bottom:6px; font-size:12px;">⚠️ เงื่อนไขสำคัญและการแจ้งเคลม (Important Terms & Conditions)</div>
        <ul>
            <li><strong>ระยะเวลาการแจ้งเคลม:</strong> ต้องแจ้งเรื่องภายใน <span style="color:#e53e3e; font-weight:bold;">2 วันทำการ</span> หลังจากได้รับพัสดุแล้วเท่านั้น (หากเกินกำหนด บริษัทฯ ขอสงวนสิทธิ์ไม่รับผิดชอบทุกกรณี)</li>
            <li><strong>วงเงินคุ้มครอง:</strong> ชดเชยตามมูลค่าจริง แต่ไม่เกินมูลค่าสินค้าที่แจ้งไว้ในใบเสร็จนี้ และไม่ครอบคลุมค่าบริการจัดส่ง</li>
            <li><strong>หลักฐานประกอบการเคลม (บังคับ):</strong> หากไม่มีหลักฐานครบถ้วน บริษัทฯ อาจปฏิเสธการจ่ายค่าเคลมสินค้าทุกกรณี
                <ol>
                    <li>ภาพ/วิดีโอ สภาพสินค้าก่อนแพ็ค (ต้องเห็นว่าสินค้าสมบูรณ์ ไม่มีรอยแตกหัก)</li>
                    <li>ภาพ/วิดีโอ ระหว่างการแพ็ค (ต้องเห็นวัสดุกันกระแทกภายในที่หนาแน่นจริง)</li>
                    <li>ภาพ/วิดีโอ หลังแพ็คเสร็จ (ต้องเห็นสภาพกล่องภายนอก การซีลเทป และป้ายระวังแตก)</li>
                </ol>
            </li>
        </ul>
    </div>

    <!-- Signature Section -->
    <table style="width:100%; margin-top:25px; font-size:11px;">
        <tr>
            <td style="width:50%; text-align:center; vertical-align:top; padding-right:20px;">
                <div style="border-bottom:1px solid #000; height:45px; margin:0 15px 10px 15px;"></div>
                <div style="font-weight:600; margin-bottom:3px; font-size:12px;">( เจ้าหน้าที่ BS EXPRESS )</div>
                <div style="color:#718096; font-size:11px;">ผู้รับเงิน / Collector</div>
                <div style="margin-top:8px; font-size:10px; color:#a0aec0;">วันที่ ____/____/________</div>
            </td>
            <td style="width:50%; text-align:center; vertical-align:top; padding-left:20px;">
                <div style="border-bottom:1px solid #000; height:45px; margin:0 15px 10px 15px;"></div>
                <div style="font-weight:600; margin-bottom:3px; font-size:12px;">( ผู้เอาประกันภัย / ลูกค้า )</div>
                <div style="color:#718096; font-size:11px;">ผู้ชำระเงิน / Payer</div>
                <div style="margin-top:8px; font-size:10px; color:#a0aec0;">ข้าพเจ้าได้รับทราบเงื่อนไขข้างต้นแล้ว</div>
            </td>
        </tr>
    </table>

    <div style="margin-top:15px; padding-top:8px; border-top:1px solid #e2e8f0; text-align:center; font-size:10px; color:#a0aec0;">
        สำนักงานใหญ่ : สถานีขนส่งสินค้าพุทธมณฑลสาย 5 ชานชาลา 11 ช่องที่ 16-17 133 หมู่ 1 ต.บางเตย  อ.สามพราน จ.นครปฐม 73210 โทร.02-114-8855, 096-3039620, 061-0124888  LINE : @bsexpress
    </div>
</body>
</html>';

    $mode = isset($_GET['mode']) ? trim($_GET['mode']) : 'original';

    $defaultConfig = (new Mpdf\Config\ConfigVariables())->getDefaults();
    $fontDirs = $defaultConfig['fontDir'];
    $defaultFontConfig = (new Mpdf\Config\FontVariables())->getDefaults();
    $fontData = $defaultFontConfig['fontdata'];

    $mpdf = new \Mpdf\Mpdf([
        'fontDir' => array_merge($fontDirs, [__DIR__ . '/../assets/fonts']),
        'fontdata' => $fontData + [
            'sarabun' => [
                'R' => 'Sarabun-Regular.ttf',
                'B' => 'Sarabun-Bold.ttf',
                'I' => 'Sarabun-Italic.ttf'
            ]
        ],
        'default_font' => 'sarabun',
        'mode' => 'utf-8',
        'format' => 'A4',
        'margin_left' => 15,
        'margin_right' => 15,
        'margin_top' => 12,
        'margin_bottom' => 12,
        'useSubstitutions' => true,
        'useTextGlyphPos' => true,
        'autoScriptToLang' => true,
        'autoLangToFont' => true,
    ]);

    if ($mode === 'both') {
        // First: original
        $mpdf->WriteHTML($html);
        $mpdf->AddPage();
        // Second: copy (replace small badge text)
        $htmlCopy = str_replace('ต้นฉบับ (Original)', 'สำเนา (Copy)', $html);
        $mpdf->WriteHTML($htmlCopy);
    } else {
        $mpdf->WriteHTML($html);
    }

    $mpdf->Output('insurance-receipt-' . $ins['ins_code'] . '.pdf', 'I');
    exit;

} catch (Exception $e) {
    error_log('generate_insurance_pdf error: ' . $e->getMessage());
    die('An error occurred while generating the PDF.');
}