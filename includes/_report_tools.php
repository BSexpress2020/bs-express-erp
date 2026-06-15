<?php
// includes/_report_tools.php
// ชุดเครื่องมือร่วมสำหรับหน้ารายงานบัญชี: พิมพ์ + Export CSV + ปุ่มลัดช่วงวันที่
// วิธีใช้: include ไฟล์นี้ก่อน </body> ของหน้ารายงาน แล้วเรียกผ่านปุ่ม:
//   onclick="window.print()"                         → พิมพ์
//   onclick="reportExportCsv('.tb-table','งบทดลอง')"  → ดาวน์โหลด CSV จากตารางที่ระบุ
//   onclick="reportDateRange('thisMonth')"            → ตั้งช่วงวันที่ (thisMonth|lastMonth|thisYear) แล้ว submit ฟอร์ม
// หมายเหตุ: ใส่ class "no-print" ให้แถบกรอง/ปุ่ม ที่ไม่ต้องการให้ติดมาตอนพิมพ์
?>
<style>
@media print {
    /* ซ่อนเมนู/แถบนำทาง/ปุ่ม เหลือเฉพาะเนื้อรายงาน */
    #sidebarNav, #topNavbarHeaderMobile, .acct-subnav, .no-print,
    footer, .app-footer { display: none !important; }
    .main-content-pusher, .main-container, .main-container-fluid {
        margin: 0 !important; padding: 0 !important; width: 100% !important; max-width: 100% !important;
    }
    body { background: #fff !important; }
    /* ให้สีพื้น/สีตัวอักษรในรายงานพิมพ์ออกมาตามจริง */
    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    @page { margin: 1.2cm; }
}
.report-daterange { display: inline-flex; gap: .3rem; flex-wrap: wrap; }
.report-daterange .btn { font-size: .8rem; padding: .3rem .6rem; }
</style>
<script>
// ── Export ตาราง HTML เป็น CSV (รองรับภาษาไทยใน Excel ด้วย BOM) ──
function reportExportCsv(tableSelector, filename) {
    var tables = document.querySelectorAll(tableSelector);
    if (!tables.length) { alert('ไม่พบตารางสำหรับ Export'); return; }
    var lines = [];
    tables.forEach(function (table, idx) {
        if (idx > 0) lines.push(''); // เว้นบรรทัดคั่นระหว่างตาราง (เช่น สินทรัพย์/หนี้สิน/ทุน)
        table.querySelectorAll('tr').forEach(function (tr) {
            var cells = [];
            tr.querySelectorAll('th,td').forEach(function (cell) {
                var t = (cell.innerText || '').replace(/\s+/g, ' ').trim();
                if (t === '—') t = '';
                // ตัวเลขล้วน (มี , คั่นหลัก) → เอา , ออก ให้ Excel อ่านเป็นตัวเลข
                if (/^-?[\d,]+(\.\d+)?$/.test(t)) t = t.replace(/,/g, '');
                cells.push('"' + t.replace(/"/g, '""') + '"');
            });
            if (cells.length) lines.push(cells.join(','));
        });
    });
    var csv = '﻿' + lines.join('\r\n');
    var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = (filename || 'report') + '_' + new Date().toISOString().slice(0, 10) + '.csv';
    document.body.appendChild(a); a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 100);
}

// ── ตั้งช่วงวันที่ลัด แล้ว submit ฟอร์มกรอง ──
function reportDateRange(preset) {
    var from = document.querySelector('input[name="from"]');
    var to   = document.querySelector('input[name="to"]');
    if (!from || !to) return;
    var now = new Date(), f, t;
    var fmt = function (d) {
        return d.getFullYear() + '-' +
            String(d.getMonth() + 1).padStart(2, '0') + '-' +
            String(d.getDate()).padStart(2, '0');
    };
    if (preset === 'thisMonth')      { f = new Date(now.getFullYear(), now.getMonth(), 1);     t = new Date(now.getFullYear(), now.getMonth() + 1, 0); }
    else if (preset === 'lastMonth') { f = new Date(now.getFullYear(), now.getMonth() - 1, 1); t = new Date(now.getFullYear(), now.getMonth(), 0); }
    else if (preset === 'thisYear')  { f = new Date(now.getFullYear(), 0, 1);                  t = new Date(now.getFullYear(), 11, 31); }
    else return;
    from.value = fmt(f); to.value = fmt(t);
    var form = from.closest('form') || to.closest('form');
    if (form) form.submit();
}
</script>
