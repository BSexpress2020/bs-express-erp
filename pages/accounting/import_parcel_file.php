<?php
// pages/accounting/import_parcel_file.php
require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

$page_title = 'นำเข้าข้อมูลจาก Quickwin';
$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($page_title) ?> - ระบบบัญชี</title>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= BASE_URL ?>css/style.php">
<style>
    :root {
        --primary: #4f46e5;
        --primary-hover: #4338ca;
        --secondary: #64748b;
        --bg-main: #f8fafc;
        --card-bg: #ffffff;
        --border-color: #e2e8f0;
        --text-main: #0f172a;
        --text-muted: #64748b;
        --success: #16a34a;
        --warning: #ea580c;
        --danger: #dc2626;
        --shadow-sm: 0 1px 2px 0 rgb(0 0 0 / 0.05);
        --shadow-md: 0 4px 6px -1px rgb(0 0 0 / 0.1), 0 2px 4px -2px rgb(0 0 0 / 0.1);
        --shadow-lg: 0 10px 15px -3px rgb(0 0 0 / 0.1), 0 4px 6px -4px rgb(0 0 0 / 0.1);
    }
    
    body {
        font-family: 'Kanit', sans-serif;
        background-color: var(--bg-main);
        color: var(--text-main);
    }

    .qw-container {
        padding: 2rem 1.5rem;
        max-width: 960px;
        margin: 0 auto;
    }

    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 2rem;
        border-bottom: 1.5px solid var(--border-color);
        padding-bottom: 1rem;
    }

    .page-title {
        margin: 0;
        font-size: 1.75rem;
        font-weight: 700;
        color: var(--text-main);
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .page-title i {
        color: var(--primary);
    }

    /* Tabs Layout */
    .import-tabs {
        display: flex;
        gap: 0.5rem;
        margin-bottom: 1.5rem;
        background: #e2e8f0;
        padding: 0.35rem;
        border-radius: 0.75rem;
        width: fit-content;
    }

    .tab-btn {
        background: none;
        border: none;
        padding: 0.5rem 1.25rem;
        font-family: inherit;
        font-size: 0.9rem;
        font-weight: 600;
        color: var(--text-muted);
        cursor: pointer;
        border-radius: 0.5rem;
        transition: all 0.15s ease;
    }

    .tab-btn.active {
        background: var(--card-bg);
        color: var(--primary);
        box-shadow: var(--shadow-sm);
    }

    /* Card Styling */
    .import-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 1rem;
        box-shadow: var(--shadow-md);
        overflow: hidden;
        transition: transform 0.2s, box-shadow 0.2s;
        margin-bottom: 1.5rem;
    }

    .import-card-head {
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--border-color);
        background: #f8fafc;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        font-weight: 600;
        font-size: 1.05rem;
    }

    .import-card-body {
        padding: 1.5rem;
    }

    /* Form Fields */
    .form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 1.25rem;
        margin-bottom: 1.5rem;
    }

    @media (max-width: 640px) {
        .form-grid {
            grid-template-columns: 1fr;
        }
    }

    .form-group {
        display: flex;
        flex-direction: column;
        gap: 0.4rem;
    }

    .form-group label {
        font-size: 0.82rem;
        font-weight: 600;
        color: var(--text-muted);
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }

    .form-control-input {
        border: 1.5px solid var(--border-color);
        border-radius: 0.5rem;
        padding: 0.6rem 0.85rem;
        font-size: 0.95rem;
        font-family: inherit;
        background: var(--card-bg);
        color: var(--text-main);
        outline: none;
        transition: border-color 0.15s;
        box-sizing: border-box;
        width: 100%;
        height: 44px;
    }

    .form-control-input:focus {
        border-color: var(--primary);
    }

    /* Custom File Dropzone */
    .dropzone-area {
        border: 2px dashed #cbd5e1;
        border-radius: 0.75rem;
        padding: 2.25rem 1.5rem;
        text-align: center;
        background: #f8fafc;
        cursor: pointer;
        transition: all 0.2s ease;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 0.75rem;
    }

    .dropzone-area:hover, .dropzone-area.dragover {
        border-color: var(--primary);
        background: #f5f3ff;
    }

    .dropzone-icon {
        font-size: 2.25rem;
        color: #94a3b8;
        transition: transform 0.2s;
    }

    .dropzone-area:hover .dropzone-icon {
        transform: translateY(-3px);
        color: var(--primary);
    }

    .dropzone-text {
        font-size: 0.9rem;
        color: var(--text-muted);
    }

    .dropzone-text strong {
        color: var(--primary);
    }

    .file-input-hidden {
        display: none;
    }

    .file-selected-name {
        font-size: 0.85rem;
        color: var(--success);
        font-weight: 500;
        display: none;
        align-items: center;
        gap: 0.4rem;
        background: #f0fdf4;
        padding: 0.35rem 0.75rem;
        border-radius: 9999px;
        border: 1px solid #bbf7d0;
        margin-top: 0.25rem;
    }

    /* Buttons */
    .btn-action {
        width: 100%;
        padding: 0.75rem;
        font-size: 0.95rem;
        font-weight: 600;
        border-radius: 0.5rem;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        cursor: pointer;
        border: none;
        font-family: inherit;
        transition: all 0.15s ease;
    }

    .btn-action-primary {
        background: var(--primary);
        color: #ffffff;
    }

    .btn-action-primary:hover {
        background: var(--primary-hover);
    }

    .btn-action-orange {
        background: var(--warning);
        color: #ffffff;
    }

    .btn-action-orange:hover {
        opacity: 0.9;
    }

    .btn-action:disabled {
        background: var(--border-color);
        color: var(--text-muted);
        cursor: not-allowed;
    }

    /* Hints */
    .import-hint {
        font-size: 0.8rem;
        color: var(--text-muted);
        background: #f1f5f9;
        border-radius: 0.5rem;
        padding: 0.75rem 1rem;
        display: flex;
        gap: 0.5rem;
        align-items: flex-start;
        line-height: 1.45;
        margin-bottom: 1.5rem;
    }

    .import-hint i {
        color: var(--primary);
        margin-top: 0.15rem;
    }

    /* Loading Spinner Overlay */
    .loading-overlay {
        display: none;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 1rem;
        padding: 3rem 1.5rem;
    }

    .spinner {
        width: 48px;
        height: 48px;
        border: 4.5px solid #e2e8f0;
        border-top-color: var(--primary);
        border-radius: 50%;
        animation: spin 1s linear infinite;
    }

    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }

    /* Preview Section */
    .preview-section {
        display: none;
        margin-top: 0.5rem;
        animation: fadeIn 0.2s ease-out;
    }

    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(5px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .preview-alert {
        background: #f0fdf4;
        border: 1px solid #bbf7d0;
        border-radius: 0.75rem;
        padding: 0.85rem 1.25rem;
        color: #166534;
        margin-bottom: 1.25rem;
        font-size: 0.9rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .preview-warn-card {
        background: #fff7ed;
        border: 1.5px solid #fed7aa;
        border-radius: 0.75rem;
        padding: 1rem 1.25rem;
        color: #9a3412;
        margin-bottom: 1.25rem;
        font-size: 0.88rem;
    }

    .preview-warn-card h4 {
        margin: 0 0 0.5rem 0;
        font-weight: 700;
        display: flex;
        align-items: center;
        gap: 0.4rem;
    }

    .preview-warn-badge-list {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        margin-top: 0.4rem;
    }

    .warn-badge {
        background: #ffedd5;
        border: 1px solid #fdba74;
        padding: 0.2rem 0.5rem;
        border-radius: 0.35rem;
        font-size: 0.75rem;
        font-weight: 600;
    }

    .preview-table-wrapper {
        overflow-x: auto;
        border: 1px solid var(--border-color);
        border-radius: 0.75rem;
        box-shadow: var(--shadow-sm);
        margin-bottom: 1.5rem;
    }

    .preview-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.88rem;
        text-align: left;
    }

    .preview-table th, .preview-table td {
        padding: 0.75rem 1rem;
        border-bottom: 1px solid var(--border-color);
    }

    .preview-table th {
        background: #f8fafc;
        font-weight: 600;
        color: var(--text-muted);
    }

    .preview-table tr:last-child td {
        border-bottom: none;
    }

    .preview-table-footer {
        background: #f1f5f9;
        font-weight: 700;
    }

    .preview-actions {
        display: flex;
        gap: 0.75rem;
        justify-content: flex-end;
    }

    .btn-action-cancel {
        background: #f1f5f9;
        color: var(--text-muted);
        width: fit-content;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
    }

    .btn-action-cancel:hover {
        background: #e2e8f0;
        color: var(--text-main);
    }

    .btn-action-confirm {
        width: fit-content;
        padding-left: 2rem;
        padding-right: 2rem;
    }
</style>
</head>
<body>
<?php include __DIR__ . '/../../includes/_navbar.php'; ?>
<?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>

<div class="main-content-pusher" id="mainContentPusher">
<main class="qw-container">

    <div class="page-header">
        <div>
            <div style="font-size: .8rem; color: var(--text-muted); margin-bottom: 0.25rem;">
                <i class="fas fa-file-excel" style="color: var(--success);"></i> ระบบบัญชี
            </div>
            <h1 class="page-title"><i class="fas fa-file-excel"></i> นำเข้าข้อมูลรายรับ-จ่าย (Quickwin)</h1>
        </div>
        <a href="<?= BASE_URL ?>pages/accounting/daily_cashflow.php" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-arrow-left"></i> กลับไปหน้าปิดยอด
        </a>
    </div>

    <!-- Tab Selector -->
    <div class="import-tabs">
        <button type="button" class="tab-btn active" onclick="switchTab('normal')">
            <i class="fas fa-file-import"></i> นำเข้ารายรับ (สาขา/พัสดุ)
        </button>
        <button type="button" class="tab-btn" onclick="switchTab('forward')">
            <i class="fas fa-truck-arrow-right"></i> นำเข้าค่าส่งต่อเครือข่าย
        </button>
    </div>

    <!-- Alert Box for Error Message -->
    <div id="errorAlertBox" style="display: none;" class="qw-alert-err">
        <i class="fas fa-exclamation-circle"></i> <span id="errorAlertMsg"></span>
    </div>

    <!-- ================= Normal Mode Card ================= -->
    <div id="normalModeCard" class="import-card">
        <div class="import-card-head">
            <i class="fas fa-file-excel" style="color: var(--success);"></i> นำเข้ารายการรายรับจาก Quickwin Excel (สาขา/พัสดุ)
        </div>
        <div class="import-card-body">
            <form id="normalImportForm" onsubmit="handlePreview(event, 'normal')">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="import_mode" value="normal">

                <div class="form-grid">
                    <div class="form-group">
                        <label>วันที่ทำรายการบัญชี</label>
                        <input type="date" name="item_date" value="<?= date('Y-m-d') ?>" class="form-control-input" required>
                    </div>
                    
                    <div class="form-group">
                        <label>อัปโหลดไฟล์ Excel (.xls, .xlsx)</label>
                        <div class="dropzone-area" onclick="document.getElementById('normalFileInput').click()" id="normalDropzone">
                            <i class="fas fa-cloud-upload-alt dropzone-icon"></i>
                            <span class="dropzone-text">ลากไฟล์มาวางที่นี่ หรือ <strong>คลิกเพื่อเลือกไฟล์</strong></span>
                            <input type="file" id="normalFileInput" name="parcel_file" accept=".xls,.xlsx" class="file-input-hidden" required onchange="handleFileSelect(this, 'normal')">
                            <div class="file-selected-name" id="normalSelectedName"></div>
                        </div>
                    </div>
                </div>

                <div class="import-hint">
                    <i class="fas fa-info-circle"></i>
                    <div>
                        ระบบจะวิเคราะห์สาขาปลายทางจาก **Column M** และจัดกลุ่มตามผู้ส่ง (**Column N**) 
                        แยกหมวดประเภทรายรับ (เงินสด/โอน/COD/เครดิต) โดยอัตโนมัติ 
                        หากพบชื่อลูกค้ามุ่งหวังรายใหม่ ระบบจะสร้างรายชื่อลูกค้าในบัญชีให้อัตโนมัติ
                    </div>
                </div>

                <button type="submit" class="btn-action btn-action-primary" id="normalSubmitBtn">
                    <i class="fas fa-magnifying-glass-chart"></i> วิเคราะห์และตรวจสอบไฟล์ Excel
                </button>
            </form>
        </div>
    </div>

    <!-- ================= Forward Mode Card ================= -->
    <div id="forwardModeCard" class="import-card" style="display: none; border-color: #fed7aa;">
        <div class="import-card-head" style="background: #fff7ed; color: #9a3412;">
            <i class="fas fa-truck-arrow-right" style="color: var(--warning);"></i> นำเข้าค่าใช้จ่ายส่งต่อเครือข่ายพันธมิตร (รายจ่าย)
        </div>
        <div class="import-card-body">
            <form id="forwardImportForm" onsubmit="handlePreview(event, 'forward')">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <input type="hidden" name="import_mode" value="forward">

                <div class="form-grid">
                    <div class="form-group">
                        <label>วันที่ทำรายการบัญชี</label>
                        <input type="date" name="item_date" value="<?= date('Y-m-d') ?>" class="form-control-input" required>
                    </div>
                    
                    <div class="form-group">
                        <label>อัปโหลดไฟล์ใบคุมเครือข่าย (.xls, .xlsx)</label>
                        <div class="dropzone-area" onclick="document.getElementById('forwardFileInput').click()" id="forwardDropzone">
                            <i class="fas fa-cloud-upload-alt dropzone-icon" style="color: #ea580c;"></i>
                            <span class="dropzone-text">ลากไฟล์มาวางที่นี่ หรือ <strong>คลิกเพื่อเลือกไฟล์</strong></span>
                            <input type="file" id="forwardFileInput" name="forward_file" accept=".xls,.xlsx" class="file-input-hidden" required onchange="handleFileSelect(this, 'forward')">
                            <div class="file-selected-name" id="forwardSelectedName" style="color: #ea580c; background: #fff7ed; border-color: #ffedd5;"></div>
                        </div>
                    </div>
                </div>

                <div class="import-hint" style="background: #fff7ed; color: #9a3412;">
                    <i class="fas fa-info-circle" style="color: var(--warning);"></i>
                    <div>
                        ระบบจะวิเคราะห์คอลัมน์ **"ราคาส่งต่อเครือข่าย"** และ **"ส่งต่อโดย/ให้"** 
                        แล้วจัดกลุ่มผลลัพธ์เป็นยอดรวมรายจ่ายต่อพันธมิตร (เช่น KSD, Lanna) 
                        เพื่อบันทึกลงใบปิดยอดของศูนย์ **บัญชีเครือข่าย (BS-NET)** ของวันนั้นโดยอัตโนมัติ
                    </div>
                </div>

                <button type="submit" class="btn-action btn-action-orange" id="forwardSubmitBtn">
                    <i class="fas fa-magnifying-glass-chart"></i> วิเคราะห์และตรวจสอบใบคุมเครือข่าย
                </button>
            </form>
        </div>
    </div>

    <!-- ================= Loading State ================= -->
    <div class="import-card loading-overlay" id="loadingOverlay">
        <div class="spinner"></div>
        <div style="font-weight: 500; font-size: 1rem; color: var(--text-main);">กำลังวิเคราะห์และจัดกลุ่มข้อมูลจากไฟล์ Excel...</div>
        <div style="font-size: 0.82rem; color: var(--text-muted);">กรุณารอสักครู่ (ห้ามปิดหน้าต่างนี้)</div>
    </div>

    <!-- ================= Preview Section ================= -->
    <div class="preview-section" id="previewSection">
        <div class="import-card">
            <div class="import-card-head" id="previewHeadTitle">
                <i class="fas fa-table-list" style="color: var(--primary);"></i> ผลลัพธ์การวิเคราะห์ข้อมูล Excel
            </div>
            <div class="import-card-body">
                
                <!-- Success Preview Header Info -->
                <div class="preview-alert">
                    <i class="fas fa-circle-check"></i>
                    <span id="previewAlertMsgText">วิเคราะห์ข้อมูลสำเร็จแล้ว! กรุณาตรวจสอบยอดรวมก่อนกดยืนยันบันทึก</span>
                </div>

                <!-- Unmapped DCs Warning -->
                <div class="preview-warn-card" id="unmappedDcsWarnCard" style="display: none;">
                    <h4><i class="fas fa-circle-exclamation"></i> ตรวจพบ DC Code ที่ไม่ได้เชื่อมโยงรหัสศูนย์บัญชี (ข้ามการนำเข้าอัตโนมัติ)</h4>
                    <span>รายการพัสดุของ DC ต่อไปนี้จะไม่ถูกนำเข้าเนื่องจากยังไม่มีการผูกรหัสศูนย์ (ผูกรหัสได้ที่ตาราง DC Center Map):</span>
                    <div class="preview-warn-badge-list" id="unmappedDcsBadges"></div>
                </div>

                <!-- Preview Table -->
                <div class="preview-table-wrapper">
                    <table class="preview-table" id="previewDataTable">
                        <thead>
                            <tr id="previewTableHeaders">
                                <!-- Headers injected dynamically -->
                            </tr>
                        </thead>
                        <tbody id="previewTableBody">
                            <!-- Rows injected dynamically -->
                        </tbody>
                    </table>
                </div>

                <!-- Action buttons -->
                <div class="preview-actions">
                    <button type="button" class="btn-action btn-action-cancel" onclick="cancelPreview()">
                        ยกเลิก
                    </button>
                    <button type="button" class="btn-action btn-action-primary btn-action-confirm" id="confirmImportBtn" onclick="submitConfirm()">
                        <i class="fas fa-file-circle-check"></i> ยืนยันการนำเข้าและบันทึกข้อมูล
                    </button>
                </div>

            </div>
        </div>
    </div>

</main>
<?php include __DIR__ . '/../../includes/_footer.php'; ?>
</div>

<script>
    const CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
    const API_PREVIEW = '<?= BASE_URL ?>api/import_preview.php';
    const API_CONFIRM = '<?= BASE_URL ?>api/import_confirm.php';
    const REDIRECT_URL = '<?= BASE_URL ?>pages/accounting/daily_cashflow.php';

    let currentTab = 'normal';

    function switchTab(mode) {
        currentTab = mode;
        
        // Update tab buttons
        document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
        const activeBtn = document.querySelector(`.tab-btn:nth-child(${mode === 'normal' ? 1 : 2})`);
        if (activeBtn) activeBtn.classList.add('active');

        // Hide/Show cards
        document.getElementById('normalModeCard').style.display = (mode === 'normal') ? 'block' : 'none';
        document.getElementById('forwardModeCard').style.display = (mode === 'forward') ? 'block' : 'none';
        
        // Hide error and preview if switching tab
        hideError();
        cancelPreview();
    }

    function handleFileSelect(input, mode) {
        const file = input.files[0];
        const displayLabel = document.getElementById(`${mode}SelectedName`);
        
        if (file) {
            displayLabel.innerHTML = `<i class="fas fa-file-excel"></i> ${file.name} (${formatBytes(file.size)})`;
            displayLabel.style.display = 'inline-flex';
        } else {
            displayLabel.style.display = 'none';
        }
    }

    function formatBytes(bytes, decimals = 2) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const dm = decimals < 0 ? 0 : decimals;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
    }

    // Drag and Drop integration for dropzones
    ['normal', 'forward'].forEach(mode => {
        const dropzone = document.getElementById(`${mode}Dropzone`);
        const fileInput = document.getElementById(`${mode}FileInput`);

        if (dropzone) {
            ['dragenter', 'dragover'].forEach(eventName => {
                dropzone.addEventListener(eventName, (e) => {
                    e.preventDefault();
                    dropzone.classList.add('dragover');
                }, false);
            });

            ['dragleave', 'drop'].forEach(eventName => {
                dropzone.addEventListener(eventName, (e) => {
                    e.preventDefault();
                    dropzone.classList.remove('dragover');
                }, false);
            });

            dropzone.addEventListener('drop', (e) => {
                const dt = e.dataTransfer;
                const files = dt.files;
                if (files.length) {
                    fileInput.files = files;
                    handleFileSelect(fileInput, mode);
                }
            }, false);
        }
    });

    function showError(msg) {
        document.getElementById('errorAlertMsg').textContent = msg;
        document.getElementById('errorAlertBox').style.display = 'block';
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function hideError() {
        document.getElementById('errorAlertBox').style.display = 'none';
    }

    async function handlePreview(e, mode) {
        e.preventDefault();
        hideError();
        cancelPreview();

        const form = document.getElementById(`${mode}ImportForm`);
        const submitBtn = document.getElementById(`${mode}SubmitBtn`);
        const fileInput = document.getElementById(`${mode}FileInput`);
        
        if (!fileInput.files.length) {
            showError('กรุณาเลือกไฟล์ก่อน');
            return;
        }

        const formData = new FormData(form);

        // Show loading state
        document.getElementById('normalModeCard').style.display = 'none';
        document.getElementById('forwardModeCard').style.display = 'none';
        document.querySelector('.import-tabs').style.display = 'none';
        document.getElementById('loadingOverlay').style.display = 'flex';

        try {
            const response = await fetch(API_PREVIEW, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': CSRF_TOKEN
                },
                body: formData
            });

            const result = await response.json();
            
            // Hide loading state
            document.getElementById('loadingOverlay').style.display = 'none';
            document.querySelector('.import-tabs').style.display = 'flex';
            switchTab(mode); // restore form card visibility

            if (result.success) {
                renderPreview(result);
            } else {
                showError(result.error || 'เกิดข้อผิดพลาดในการวิเคราะห์ไฟล์');
            }
        } catch (error) {
            document.getElementById('loadingOverlay').style.display = 'none';
            document.querySelector('.import-tabs').style.display = 'flex';
            switchTab(mode);
            showError('ไม่สามารถวิเคราะห์ไฟล์ได้ (ข้อผิดพลาดของระบบ)');
        }
    }

    function renderPreview(res) {
        const previewSection = document.getElementById('previewSection');
        const alertMsgText = document.getElementById('previewAlertMsgText');
        const warnCard = document.getElementById('unmappedDcsWarnCard');
        const warnBadges = document.getElementById('unmappedDcsBadges');
        const headersTr = document.getElementById('previewTableHeaders');
        const tableBody = document.getElementById('previewTableBody');
        const headTitle = document.getElementById('previewHeadTitle');

        warnCard.style.display = 'none';
        warnBadges.innerHTML = '';
        tableBody.innerHTML = '';

        if (res.import_mode === 'forward') {
            headTitle.innerHTML = `<i class="fas fa-truck-arrow-right" style="color: var(--warning);"></i> สรุปพรีวิวงานส่งต่อเครือข่าย (ยอดจ่ายรายพันธมิตร)`;
            alertMsgText.textContent = `วิเคราะห์สำเร็จ! พบพันธมิตรทั้งหมด ${res.summary.length} รายการ รวมยอดจ่ายทั้งสิ้น ${numberFormat(res.grand_total)} บาท (${res.total_count} ชิ้น)`;

            // Inject Headers
            headersTr.innerHTML = `
                <th>ลำดับ</th>
                <th>พันธมิตร (Payee)</th>
                <th style="text-align: right;">จำนวนชิ้น (ชิ้น)</th>
                <th style="text-align: right;">ยอดจ่ายรวม (บาท)</th>
            `;

            // Inject Rows
            res.summary.forEach((row, index) => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>${index + 1}</td>
                    <td style="font-weight: 500;">${row.partner}</td>
                    <td style="text-align: right;">${numberFormat(row.count, 0)}</td>
                    <td style="text-align: right; font-weight: 600; color: var(--danger);">${numberFormat(row.total_amount)}</td>
                `;
                tableBody.appendChild(tr);
            });

            // Inject Footer Total
            const footerTr = document.createElement('tr');
            footerTr.className = 'preview-table-footer';
            footerTr.innerHTML = `
                <td colspan="2">ยอดรวมทั้งหมด (Grand Total)</td>
                <td style="text-align: right;">${numberFormat(res.total_count, 0)}</td>
                <td style="text-align: right; color: var(--danger);">${numberFormat(res.grand_total)}</td>
            `;
            tableBody.appendChild(footerTr);

        } else {
            headTitle.innerHTML = `<i class="fas fa-file-excel" style="color: var(--success);"></i> สรุปพรีวิวการจัดกลุ่มใบนำเข้า (รายรับแต่ละสาขา)`;
            alertMsgText.textContent = `วิเคราะห์สำเร็จ! ตรวจพบข้อมูลสาขาบัญชี ${res.summary.length} สาขา รวมพัสดุทั้งสิ้น ${numberFormat(res.grand_total_rows, 0)} ชิ้น ยอดรวมรายรับ ${numberFormat(res.grand_total_amount)} บาท`;

            // Show Unmapped DCs if any
            if (res.unmapped_dcs && res.unmapped_dcs.length > 0) {
                warnCard.style.display = 'block';
                res.unmapped_dcs.forEach(dc => {
                    const span = document.createElement('span');
                    span.className = 'warn-badge';
                    span.textContent = `${dc.dc_code} (${dc.count} ชิ้น)`;
                    warnBadges.appendChild(span);
                });
            }

            // Inject Headers
            headersTr.innerHTML = `
                <th>รหัสศูนย์ (Center)</th>
                <th style="text-align: right;">พัสดุ (ชิ้น)</th>
                <th style="text-align: right;">ยอดเงินสด (Cash)</th>
                <th style="text-align: right;">ยอดโอน (Transfer)</th>
                <th style="text-align: right;">หัก COD (COD)</th>
                <th style="text-align: right;">เครดิต (Credit)</th>
                <th style="text-align: right;">ยอดรวมนำเข้า (รวม)</th>
            `;

            // Inject Rows
            let totalCash = 0, totalTransfer = 0, totalCod = 0, totalCredit = 0;
            res.summary.forEach(row => {
                totalCash += row.cash;
                totalTransfer += row.transfer;
                totalCod += row.cod;
                totalCredit += row.credit;

                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td style="font-weight: 500; color: var(--primary);">${row.center_code}</td>
                    <td style="text-align: right;">${numberFormat(row.count, 0)}</td>
                    <td style="text-align: right;">${numberFormat(row.cash)}</td>
                    <td style="text-align: right;">${numberFormat(row.transfer)}</td>
                    <td style="text-align: right;">${numberFormat(row.cod)}</td>
                    <td style="text-align: right;">${numberFormat(row.credit)}</td>
                    <td style="text-align: right; font-weight: 600; color: var(--success);">${numberFormat(row.total_amount)}</td>
                `;
                tableBody.appendChild(tr);
            });

            // Inject Footer Total
            const footerTr = document.createElement('tr');
            footerTr.className = 'preview-table-footer';
            footerTr.innerHTML = `
                <td>ยอดรวมทั้งหมด (Grand Total)</td>
                <td style="text-align: right;">${numberFormat(res.grand_total_rows, 0)}</td>
                <td style="text-align: right;">${numberFormat(totalCash)}</td>
                <td style="text-align: right;">${numberFormat(totalTransfer)}</td>
                <td style="text-align: right;">${numberFormat(totalCod)}</td>
                <td style="text-align: right;">${numberFormat(totalCredit)}</td>
                <td style="text-align: right; color: var(--success);">${numberFormat(res.grand_total_amount)}</td>
            `;
            tableBody.appendChild(footerTr);
        }

        // Show Preview Section
        previewSection.style.display = 'block';
        
        // Disable submit buttons on the forms
        document.getElementById('normalSubmitBtn').disabled = true;
        document.getElementById('forwardSubmitBtn').disabled = true;
    }

    function cancelPreview() {
        document.getElementById('previewSection').style.display = 'none';
        document.getElementById('normalSubmitBtn').disabled = false;
        document.getElementById('forwardSubmitBtn').disabled = false;
    }

    async function submitConfirm() {
        const confirmBtn = document.getElementById('confirmImportBtn');
        confirmBtn.disabled = true;
        confirmBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> กำลังบันทึกข้อมูล...';

        try {
            const response = await fetch(API_CONFIRM, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': CSRF_TOKEN
                },
                body: JSON.stringify({
                    csrf_token: CSRF_TOKEN
                })
            });

            const result = await response.json();
            if (result.success) {
                // Success redirect to daily cashflow page
                window.location.href = REDIRECT_URL;
            } else {
                showError(result.error || 'เกิดข้อผิดพลาดในการบันทึกข้อมูล');
                confirmBtn.disabled = false;
                confirmBtn.innerHTML = '<i class="fas fa-file-circle-check"></i> ยืนยันการนำเข้าและบันทึกข้อมูล';
            }
        } catch (error) {
            showError('ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์เพื่อบันทึกข้อมูลได้');
            confirmBtn.disabled = false;
            confirmBtn.innerHTML = '<i class="fas fa-file-circle-check"></i> ยืนยันการนำเข้าและบันทึกข้อมูล';
        }
    }

    function numberFormat(val, decimals = 2) {
        return parseFloat(val).toLocaleString('th-TH', {
            minimumFractionDigits: decimals,
            maximumFractionDigits: decimals
        });
    }
</script>
</body>
</html>
