<?php
// pages/_print_template.php - This file is included by print_pickup_form.php
?>
<table class="document-table">
    <thead>
        <tr><td colspan="3" class="header-title">ใบเข้ารับสินค้าประจำวัน</td></tr>
    </thead>
    <tbody>
        <tr>
            <td rowspan="3" class="category-header">ลูกค้าต้นทาง</td>
            <td class="field-label">ข้อมูลลูกค้า</td>
            <td><strong>**รบกวนโทรหาก่อนเข้ารับ**</strong></td>
        </tr>
        <tr>
            <td class="field-label">สถานที่รับสินค้า</td>
            <td><?php echo htmlspecialchars($job['address'] ?? ''); ?></td>
        </tr>
        <tr>
            <td class="field-label">ชื่อลูกค้า</td>
            <td>
                <div style="display: flex; justify-content: space-between;">
                    <span><?php echo htmlspecialchars($job['contact_name'] ?? ''); ?></span>
                    <span><strong>เบอร์โทร.</strong> <?php echo htmlspecialchars($job['phone'] ?? ''); ?></span>
                </div>
            </td>
        </tr>
        <tr>
            <td rowspan="4" class="category-header">รายละเอียดสินค้า</td>
            <td class="field-label">ประเภทสินค้า</td>
            <!-- vvvv CHANGE vvvv -->
            <td><?php echo htmlspecialchars($product_type ?? ''); ?></td>
        </tr>
        <tr>
            <td class="field-label">จำนวน</td>
            <!-- vvvv CHANGE vvvv -->
            <td><?php echo htmlspecialchars($quantity ?? ''); ?> กล่อง/ชิ้น</td>
        </tr>
         <tr>
            <td class="field-label">ราคาค่าขนส่ง</td>
            <!-- vvvv CHANGE vvvv -->
            <td><?php echo number_format((float)($shipping_cost ?? 0), 2); ?> บาท</td>
        </tr>
        <tr>
            <td class="field-label">หมายเหตุ</td>
            <td><?php echo nl2br(htmlspecialchars($job['notes'] ?? '')); ?></td>
        </tr>
         <tr>
            <td class="field-label">วันที่เข้ารับสินค้า</td>
            <td colspan="2">
                <div style="display: flex; justify-content: space-between;">
                   <span><?php echo date('d / m / Y', strtotime($job['job_date'])); ?></span>
                   <span><strong>ผู้แจ้งเข้ารับ:</strong> <?php echo htmlspecialchars($job['calling_staff_name'] ?? ''); ?></span>
                </div>
            </td>
        </tr>
        <tr>
            <td class="field-label">ผู้รับสินค้า</td>
            <td colspan="2">
                 <div style="display: flex; justify-content: space-between;">
                   <span>(พขร.) <?php echo htmlspecialchars($job['driver_name'] ?? ''); ?></span>
                   <span><strong>เบอร์โทรติดต่อ:</strong> <?php echo htmlspecialchars($driver_contact_phone ?? ''); ?></span>                </div>
            </td>
        </tr>
    </tbody>
</table>
<div class="signature-section">
    <div class="signature-box">(ลายเซ็นลูกค้า)</div>
    <div class="signature-box">(ลายเซ็นพนักงานขับรถ)</div>
</div>