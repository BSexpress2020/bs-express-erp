    <style>
        .table-sm th, .table-sm td { padding: 0.4rem; font-size: 0.85rem; vertical-align: middle; }
        .autocomplete-suggestions { border: 1px solid #ddd; background: #fff; max-height: 250px; overflow-y: auto; z-index: 1056; }
        .autocomplete-suggestion { padding: 8px 12px; cursor: pointer; border-bottom: 1px solid #eee; }
        .autocomplete-suggestion:hover { background: #f0f0f0; }
        .stat-card-title { font-size: 2rem; font-weight: bold; }
        #viewJobModalBody h5 { font-weight: 600; color: #0d6efd; margin-top: 1rem; border-bottom: 1px solid #eee; padding-bottom: 0.5rem; }
        #viewJobModalBody p { margin-bottom: 0.5rem; }
        #viewJobModalBody p strong { min-width: 120px; display: inline-block; }
        .card-header.collapsible-header { cursor: pointer; }
        .card-header.collapsible-header .collapse-icon { transition: transform 0.2s ease-in-out; }
        .card-header.collapsible-header[aria-expanded="false"] .collapse-icon { transform: rotate(-90deg); }
        th.sortable { cursor: pointer; }
        th.sortable a { text-decoration: none; color: inherit; display: block; }
        th.sortable a:hover { color: #0d6efd; }
        
        .quick-action-btn { font-size: 0.75rem; padding: 0.25rem 0.5rem; margin: 0 2px; }
        
        tr[data-pickup-status="รถไม่เข้ารับ"], tr[data-pickup-status="ยกเลิก"] { background-color: #fff5f5 !important; }
        tr[data-pickup-status="รถเข้ารับแล้ว"] { background-color: #f0fdf4 !important; }
        tr[data-pickup-status="ลูกค้าเลื่อนรับ"] { background-color: #fffbeb !important; }
        
        .quick-filter-pills .btn { margin: 2px; font-size: 0.85rem; }
        .alert-banner { position: sticky; top: 0; z-index: 1000; margin-bottom: 1rem; border-radius: 0; }
        .column-toggle-dropdown { max-height: 300px; overflow-y: auto; }
        
        .kbd {
            background-color: #f7f7f7; border: 1px solid #ccc; border-radius: 3px;
            box-shadow: 0 1px 0 rgba(0,0,0,0.2); display: inline-block;
            font-size: 0.7em; padding: 2px 5px; margin-left: 5px; color: #666;
        }

        /* --- NEW FEATURE: CSS สำหรับการสั่งพิมพ์ (Executive Summary Print Layout) แก้ไขหน้าขาว --- */
        @media print {
            @page { size: landscape; margin: 10mm; }
            body { font-family: 'Sarabun', 'Segoe UI', Tahoma, Arial, sans-serif; background-color: #fff !important; color: #000 !important; margin: 0; padding: 0; }
            
            /* 1. ซ่อนทุกอย่างที่ไม่ต้องการให้ออกกระดาษ เพิ่มคลาสครอบคลุม Navbar/Topbar */
            nav, header, aside, footer, .navbar, .sidebar, .topbar, #sidebar, #header, .modal, .toast-container, .print-hide,
            .top-header, .navbar-custom, .app-header { 
                display: none !important; 
            }
            
            /* 2. บังคับให้โครงสร้างหลักแสดงผลแบบเต็มกระดาษ */
            .main-content-wrapper, main, .container-fluid { 
                display: block !important; 
                padding: 0 !important; 
                margin: 0 !important; 
                width: 100% !important; 
                max-width: 100% !important; 
            }
            
            /* 3. แสดงเฉพาะส่วนตาราง และปลดกรอบ/เงา ของ Card ออก */
            .table-card { display: block !important; border: none !important; box-shadow: none !important; margin: 0 !important; width: 100% !important; }
            .table-card .card-body { padding: 0 !important; }
            .table-responsive { overflow: visible !important; width: 100% !important; }
            
            /* 4. ปรับแต่งส่วนหัวรายงาน (Executive Summary Dashboard) */
            .print-header { 
                display: block !important;
                margin-bottom: 20px; 
                border-bottom: 2px solid #000;
                padding-bottom: 15px !important;
            }
            .print-header h2 { font-size: 1.5rem; font-weight: bold; margin-bottom: 5px; }
            .print-summary-box {
                border: 1px solid #333;
                border-radius: 8px;
                padding: 10px;
                margin-top: 15px;
                background-color: #f8f9fa !important;
                -webkit-print-color-adjust: exact;
                display: flex;
                justify-content: space-around;
            }
            .print-summary-item { text-align: center; }
            .print-summary-item strong { display: block; font-size: 0.9rem; color: #555; }
            .print-summary-item span { font-size: 1.3rem; font-weight: bold; color: #000; }
            
            /* 5. ปรับแต่งตารางข้อมูล (Data Table) ให้สีชัดและเรียบหรู */
            #jobsTable { width: 100%; border-collapse: collapse; font-size: 10pt; }
            #jobsTable th, #jobsTable td { border: 1px solid #444 !important; padding: 6px !important; }
            #jobsTable th { background-color: #e9ecef !important; font-weight: bold; -webkit-print-color-adjust: exact; color: #000 !important; text-align: center;}
            #jobsTable th a { text-decoration: none; color: #000 !important; pointer-events: none; }
            #jobsTable th a i { display: none !important; } /* ซ่อนไอคอนลูกศรจัดเรียงในกระดาษ */
            
            /* ลายทางม้าลายสลับบรรทัด */
            #jobsTable tbody tr:nth-child(even) { background-color: #f8f9fa !important; -webkit-print-color-adjust: exact; }

            /* ปรับ Badge สถานะให้เป็นกรอบเส้นบางๆ เพื่อประหยัดหมึกแต่อ่านง่าย */
            .badge { border: 1px solid #666; background: transparent !important; color: #000 !important; font-weight: normal; padding: 2px 5px; -webkit-print-color-adjust: exact; text-shadow: none !important; }

            /* อนุญาตให้คอลัมน์หมายเหตุตัดบรรทัดได้ในกระดาษ */
            .print-truncate-reset { max-width: 250px !important; white-space: normal !important; word-wrap: break-word !important; }
        }
        /* ซ่อน Print Header ในโหมดหน้าจอปกติ */
        .print-header { display: none; }
    </style>
