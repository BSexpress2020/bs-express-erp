<?php
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die('Invalid ID');
}

$id = (int)$_GET['id'];
try {
    $db = getPDO();
    $stmt = $db->prepare('SELECT * FROM insurance_purchases WHERE id = ?');
    $stmt->execute([$id]);
    $ins = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$ins) die('ไม่พบเอกสาร');

    $itemsStmt = $db->prepare('SELECT * FROM insurance_items WHERE purchase_id = ? ORDER BY id ASC');
    $itemsStmt->execute([$id]);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    die('เกิดข้อผิดพลาด: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ใบเสร็จรับเงินค่าประกันภัย - BS Express</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@300;400;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 0; }
        body {
            font-family: 'Noto Sans Thai', sans-serif;
            background-color: #f0f0f0;
            margin: 0;
            padding: 20px;
            color: #333;
            -webkit-print-color-adjust: exact;
        }
        .a4-container {
            width: 210mm;
            min-height: 297mm;
            background: white;
            margin: 0 auto;
            padding: 25mm 20mm;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            position: relative;
            box-sizing: border-box;
        }
        .header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 20px;
            border-bottom: 2px solid #b91c1c;
            padding-bottom: 15px;
            align-items: center;
            gap: 12px;
        }
        .logo-section {
            width: 60%;
            min-width: 220px;
        }
        .logo-section div {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .logo-section img {
            max-width: 70px;
            max-height: 70px;
            flex-shrink: 0;
        }
        .logo-section h1 {
            color: #b91c1c;
            margin: 0;
            font-size: 24px;
            font-weight: 700;
        }
        .logo-section h2 {
            margin: 5px 0;
            font-size: 16px;
            color: #555;
        }
        .company-details {
            font-size: 14px;
            line-height: 1.4;
        }
        .doc-title {
            width: 38%;
            text-align: right;
            min-width: 160px;
        }
        .doc-title h2 {
            margin: 0;
            font-size: 22px;
            text-transform: uppercase;
        }
        .doc-title span {
            font-size: 14px;
            color: #666;
            display: block;
            margin-top: 5px;
        }
        .info-section {
            display: flex;
            justify-content: space-between;
            margin-bottom: 20px;
        }
        .customer-info, .doc-info {
            width: 48%;
            font-size: 14px;
        }
        .info-row {
            margin-bottom: 5px;
            display: flex;
        }
        .label {
            font-weight: bold;
            width: 100px;
            flex-shrink: 0;
        }
        .value {
            border-bottom: 1px dotted #ccc;
            flex-grow: 1;
            padding-left: 5px;
            min-height: 1.2em;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            font-size: 14px;
        }
        th {
            background-color: #f3f3f3;
            border: 1px solid #ccc;
            padding: 10px;
            text-align: center;
            font-weight: bold;
        }
        td {
            border: 1px solid #ccc;
            padding: 10px;
            vertical-align: top;
        }
        .col-no { width: 5%; text-align: center; }
        .col-desc { width: 45%; }
        .col-val { width: 15%; text-align: right; }
        .col-rate { width: 15%; text-align: center; }
        .col-amount { width: 20%; text-align: right; }
        .total-section {
            display: flex;
            justify-content: flex-end;
            margin-bottom: 20px;
        }
        .total-table {
            width: 50%;
            border-collapse: collapse;
        }
        .total-table td {
            padding: 8px;
            border: 1px solid #ccc;
        }
        .total-label {
            text-align: right;
            font-weight: bold;
            background-color: #f9f9f9;
        }
        .total-amount {
            text-align: right;
            font-weight: bold;
        }
        .baht-text {
            margin-top: 10px;
            font-style: italic;
            text-align: right;
            font-size: 14px;
        }
        .conditions {
            border: 1px solid #b91c1c;
            border-radius: 5px;
            padding: 15px;
            font-size: 12px;
            margin-bottom: 30px;
            background-color: #fff5f5;
        }
        .conditions h3 {
            margin: 0 0 10px 0;
            color: #b91c1c;
            font-size: 14px;
        }
        .conditions ul {
            margin: 0;
            padding-left: 20px;
        }
        .conditions li {
            margin-bottom: 5px;
        }
        .highlight-red {
            color: #b91c1c;
            font-weight: bold;
        }
        .signatures {
            display: flex;
            justify-content: space-between;
            margin-top: 50px;
            font-size: 14px;
        }
        .sig-box {
            text-align: center;
            width: 40%;
        }
        .sig-line {
            border-bottom: 1px solid #000;
            height: 30px;
            margin-bottom: 10px;
        }
        .no-print {
            text-align: center;
            margin-bottom: 20px;
        }
        .btn-print {
            background-color: #b91c1c;
            color: white;
            border: none;
            padding: 12px 25px;
            font-size: 16px;
            cursor: pointer;
            border-radius: 5px;
            font-family: 'Noto Sans Thai', sans-serif;
            box-shadow: 0 2px 5px rgba(0,0,0,0.2);
            margin-right: 10px;
        }
        .btn-print:hover {
            background-color: #991b1b;
        }
        .btn-back {
            background-color: #6c757d;
            color: white;
            border: none;
            padding: 12px 25px;
            font-size: 16px;
            cursor: pointer;
            border-radius: 5px;
            text-decoration: none;
            display: inline-block;
        }
        .btn-back:hover {
            background-color: #5a6268;
        }
        [contenteditable] { outline: 2px dashed #ddd; outline-offset: 2px; padding: 2px; }
        [contenteditable]:focus { outline: 2px dashed #b91c1c; }
        @media print {
            body {
                background-color: white;
                padding: 0;
            }
            .a4-container {
                box-shadow: none;
                margin: 0;
                width: 100%;
                height: auto;
                padding: 20mm;
            }
            .no-print {
                display: none;
            }
            [contenteditable] { outline: none; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn-print" onclick="window.print()">🖨️ พิมพ์ใบเสร็จ / Save as PDF</button>
        <a href="<?php echo BASE_URL; ?>pages/insurance_purchases.php" class="btn-back">← กลับ</a>
        <p style="font-size: 12px; color: #666; margin-top: 10px;">💡 คลิกที่ข้อความใดก็ได้เพื่อแก้ไข (ข้อความจะมีเส้นประใหญ่) ก่อนพิมพ์</p>
    </div>

    <div class="a4-container">
        <!-- Header -->
        <div class="header">
            <div class="logo-section">
                <div style="display: flex; align-items: center; gap: 15px;">
                    <img src="<?php echo BASE_URL; ?>images/logo.png" style="max-width: 80px; max-height: 80px;">
                    <div>
                        <h1>BS EXPRESS 2020</h1>
                        <h2>บริษัท บีเอส เอ็กซ์เพรส 2020 จำกัด</h2>
                        <div class="company-details">
                            สำนักงานใหญ่: [ระบุที่อยู่บริษัท]<br>
                            เลขประจำตัวผู้เสียภาษี: [ระบุเลข 13 หลัก]<br>
                            โทรศัพท์: 02-114-8855 Line: @bsexpress
                        </div>
                    </div>
                </div>
            </div>
            <div class="doc-title">
                <h2>ใบเสร็จรับเงิน</h2>
                <span>RECEIPT / INSURANCE SERVICE</span>
                <div style="margin-top: 10px; font-size: 14px; text-align: right;">
                    <strong>ต้นฉบับ (Original)</strong>
                </div>
            </div>
        </div>

        <!-- Info -->
        <div class="info-section">
            <div class="customer-info">
                <div style="font-weight: bold; margin-bottom: 5px; border-bottom: 1px solid #ddd;">ข้อมูลลูกค้า (Customer):</div>
                <div class="info-row">
                    <span class="label">ชื่อลูกค้า:</span>
                    <span class="value" contenteditable="true"><?php echo htmlspecialchars($ins['customer_name']); ?></span>
                </div>
                <div class="info-row">
                    <span class="label">ที่อยู่:</span>
                    <span class="value" contenteditable="true"><?php echo htmlspecialchars($ins['customer_address']); ?></span>
                </div>
                <div class="info-row">
                    <span class="label">โทรศัพท์:</span>
                    <span class="value" contenteditable="true"><?php echo htmlspecialchars($ins['customer_phone']); ?></span>
                </div>
            </div>
            <div class="doc-info">
                <div style="font-weight: bold; margin-bottom: 5px; border-bottom: 1px solid #ddd;">รายละเอียดเอกสาร (Reference):</div>
                <div class="info-row">
                    <span class="label">เลขที่เอกสาร:</span>
                    <span class="value"><?php echo htmlspecialchars($ins['ins_code']); ?></span>
                </div>
                <div class="info-row">
                    <span class="label">วันที่:</span>
                    <span class="value"><?php echo htmlspecialchars(date_format(date_create($ins['date']), 'd M Y')); ?></span>
                </div>
                <div class="info-row">
                    <span class="label">เลขพัสดุ:</span>
                    <span class="value" contenteditable="true"><?php echo htmlspecialchars($ins['parcel_number']); ?></span>
                </div>
                <div class="info-row">
                    <span class="label">น้ำหนัก:</span>
                    <span class="value"><?php echo htmlspecialchars($ins['weight'] ?? 0); ?> กก.</span>
                </div>
                <div class="info-row">
                    <span class="label">ประเภท:</span>
                    <span class="value"><?php echo htmlspecialchars($ins['product_category'] ?? 'ไม่ระบุ'); ?></span>
                </div>
            </div>
        </div>

        <!-- Table -->
        <table>
            <thead>
                <tr>
                    <th class="col-no">ลำดับ</th>
                    <th class="col-desc">รายการ (Description)</th>
                    <th class="col-val">มูลค่าสินค้า<br>(Declared Value)</th>
                    <th class="col-rate">อัตราเบี้ย<br>(Rate)</th>
                    <th class="col-amount">จำนวนเงิน<br>(Amount)</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $rowNum = 1;
                foreach ($items as $it): 
                ?>
                <tr>
                    <td class="col-no"><?php echo $rowNum++; ?></td>
                    <td class="col-desc">
                        <strong>ค่าเบี้ยประกันความเสียหาย/สูญหาย</strong><br>
                        <span style="font-size: 12px; color: #555;" contenteditable="true"><?php echo nl2br(htmlspecialchars($it['description'])); ?></span>
                    </td>
                    <td class="col-val" style="text-align: right;"><?php echo number_format($it['declared_value'], 2); ?></td>
                    <td class="col-rate"><?php echo number_format($it['rate'], 2); ?>%</td>
                    <td class="col-amount" style="text-align: right;"><?php echo number_format($it['total'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Totals -->
        <div class="total-section">
            <div style="width: 45%; margin-right: 5%;">
                    <div style="font-weight: bold; margin-bottom: 5px;">การชำระเงิน:</div>
                    <div>[<?php echo ($ins['payment_method'] ?? 'cash') === 'cash' ? 'x' : '&nbsp;'; ?>] เงินสด</div>
                    <div>[<?php echo ($ins['payment_method'] ?? '') === 'bank' ? 'x' : '&nbsp;'; ?>] โอนเงินธนาคาร</div>
                    <div class="baht-text">(<?php echo htmlspecialchars($ins['total_text']); ?>)</div>
            </div>
            <table class="total-table">
                <tr>
                    <td class="total-label">รวมเงิน (Subtotal)</td>
                    <td class="total-amount"><?php echo number_format($ins['total'], 2); ?></td>
                </tr>
                <tr>
                    <td class="total-label">ภาษีมูลค่าเพิ่ม 7% (VAT)</td>
                    <td class="total-amount">-</td>
                </tr>
                <tr>
                    <td class="total-label" style="background-color: #eaeaea;">ยอดรวมสุทธิ (Grand Total)</td>
                    <td class="total-amount" style="background-color: #eaeaea;"><?php echo number_format($ins['total'], 2); ?></td>
                </tr>
            </table>
        </div>

        <!-- Conditions -->
        <div class="conditions">
            <h3>⚠️ เงื่อนไขสำคัญและการแจ้งเคลม (Important Conditions):</h3>
            <ul>
                <li><strong>ระยะเวลาการแจ้งเคลม:</strong> ต้องแจ้งเรื่องภายใน <span class="highlight-red">2 วันทำการ</span> หลังจากได้รับพัสดุแล้วเท่านั้น (หากเกินกำหนด บริษัทฯ ขอสงวนสิทธิ์ไม่รับผิดชอบทุกกรณี)</li>
                <li><strong>วงเงินคุ้มครอง:</strong> ชดเชยตามมูลค่าจริง แต่ไม่เกินมูลค่าสินค้าที่แจ้งไว้ในใบเสร็จนี้ และไม่ครอบคลุมค่าบริการจัดส่ง</li>
                <li><strong>หลักฐานประกอบการเคลม (บังคับ):</strong> หากไม่มีหลักฐานครบถ้วน บริษัทฯ อาจปฏิเสธการจ่ายค่าสินไหม
                    <ol>
                        <li>ภาพ/วิดีโอ สภาพสินค้าก่อนแพ็ค (ต้องเห็นว่าสินค้าสมบูรณ์ ไม่มีรอยแตกหัก)</li>
                        <li>ภาพ/วิดีโอ ระหว่างการแพ็ค (ต้องเห็นวัสดุกันกระแทกภายในที่หนาแน่นจริง)</li>
                        <li>ภาพ/วิดีโอ หลังแพ็คเสร็จ (ต้องเห็นสภาพกล่องภายนอก การซีลเทป และป้ายระวังแตก)</li>
                    </ol>
                </li>
            </ul>
        </div>

        <!-- Signatures -->
        <div class="signatures">
            <div class="sig-box">
                <div class="sig-line"></div>
                <div>( เจ้าหน้าที่ BS EXPRESS )</div>
                <div style="margin-top: 5px;">ผู้รับเงิน / Collector</div>
                <div style="margin-top: 5px;">วันที่ ____/____/____</div>
            </div>
            <div class="sig-box">
                <div class="sig-line"></div>
                <div>( ผู้เอาประกันภัย / ลูกค้า )</div>
                <div style="margin-top: 5px;">ผู้ชำระเงิน / Payer</div>
                <div style="margin-top: 5px;">ข้าพเจ้าได้รับทราบเงื่อนไขข้างต้นแล้ว</div>
            </div>
        </div>
    </div>
</body>
</html>
