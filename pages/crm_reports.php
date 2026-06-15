<?php
// pages/crm_reports.php
require_once __DIR__ . '/../includes/functions.php';

requireLogin();
$page_title = "รายงานสรุป (CRM Dashboard)";
?>
<html lang="th">
<head>
    <meta charset="utf-8">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0"></script>
    <style>
        body { background-color: #f4f6f9; }
        .kpi-card { display: flex; align-items: center; padding: 1.25rem; border-radius: 0.5rem; color: white; transition: transform 0.2s; }
        .kpi-card:hover { transform: translateY(-5px); }
        .kpi-card-icon { font-size: 3rem; opacity: 0.3; margin-right: 1.5rem; }
        .kpi-card-content .kpi-value { font-size: 2.25rem; font-weight: bold; }
        .kpi-card-content .kpi-label { font-size: 0.9rem; }
        .chart-container { position: relative; height: 380px; width: 100%; }
        .loading-overlay { position: absolute; top: 0; left: 0; right: 0; bottom: 0; background: rgba(255,255,255,0.8); display: flex; align-items: center; justify-content: center; z-index: 10; border-radius: 0.5rem; }
        .nav-tabs .nav-link { color: #495057; }
        .nav-tabs .nav-link.active { color: #0d6efd; font-weight: bold; border-color: #dee2e6 #dee2e6 #fff; }
        .toast-container { z-index: 2100; }
        .score-display { font-size: 1.1rem; font-weight: bold; }
        .feedback-text { white-space: pre-wrap; font-size: 0.9em; max-width: 300px; }
        .standard-box { font-size: 0.8rem; line-height: 1.4; }
        .standard-box strong { display: inline-block; width: 70px; }
        .pagination-controls { display: flex; justify-content: space-between; align-items: center; padding: 1rem 0; }
        .skeleton { animation: skeleton-loading 1s linear infinite alternate; }
        @keyframes skeleton-loading {
            0% { background-color: hsl(200, 20%, 80%); }
            100% { background-color: hsl(200, 20%, 95%); }
        }
        .skeleton-text { height: 1rem; margin-bottom: 0.5rem; border-radius: 0.25rem; }
        .skeleton-card { height: 100px; border-radius: 0.5rem; }
        .filter-display-box {
            font-size: 0.8rem;
            color: #6c757d;
            background-color: #f8f9fa;
            border: 1px solid #dee2e6;
            border-radius: 0.25rem;
            padding: 0.375rem 0.75rem;
        }
        /* Fix for preset buttons being red */
        .btn-group-sm > .btn.btn-outline-secondary {
            color: #6c757d !important;
            background-color: transparent !important;
            border-color: #6c757d !important;
        }
        .btn-group-sm > .btn.btn-outline-secondary:hover {
            color: #fff !important;
            background-color: #6c757d !important;
            border-color: #6c757d !important;
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/_navbar.php'; ?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between flex-wrap align-items: center pt-3 pb-2 mb-3 border-bottom">
        <h1 class="h2"><i class="fas fa-chart-pie"></i> <?php echo htmlspecialchars($page_title); ?></h1>
    </div>
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white">
        <i class="fas fa-filter me-2"></i>ตัวกรองรายงาน
    </div>
    <div class="card-body">
        <form id="reportFilterForm">
            <div class="row g-3 align-items-end">
                <div class="col-12">
                    <small class="text-muted me-2">เลือกช่วงวันที่สร้างลูกค้าด่วน:</small>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary date-preset-btn" data-range="7days" data-target-from="dateFrom" data-target-to="dateTo">7 วันล่าสุด</button>
                        <button type="button" class="btn btn-outline-secondary date-preset-btn" data-range="this_month" data-target-from="dateFrom" data-target-to="dateTo">เดือนนี้</button>
                        <button type="button" class="btn btn-outline-secondary date-preset-btn" data-range="last_month" data-target-from="dateFrom" data-target-to="dateTo">เดือนที่แล้ว</button>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <label for="dateFrom" class="form-label">ช่วงวันที่สร้างลูกค้า</label>
                    <div class="input-group">
                        <input type="date" id="dateFrom" name="date_from" class="form-control">
                        <span class="input-group-text">ถึง</span>
                        <input type="date" id="dateTo" name="date_to" class="form-control">
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label for="activityDateFrom" class="form-label">ช่วงวันที่ติดต่อ (กิจกรรม)</label>
                    <div class="input-group">
                        <input type="date" id="activityDateFrom" name="activity_date_from" class="form-control">
                        <span class="input-group-text">ถึง</span>
                        <input type="date" id="activityDateTo" name="activity_date_to" class="form-control">
                    </div>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label for="evalDateFrom" class="form-label">ช่วงวันที่ประเมิน</label>
                    <div class="input-group">
                        <input type="date" id="evalDateFrom" name="eval_date_from" class="form-control">
                        <span class="input-group-text">ถึง</span>
                        <input type="date" id="evalDateTo" name="eval_date_to" class="form-control">
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="row">
                        <div class="col-6">
                            <label for="teamFilter" class="form-label">ทีม</label>
                            <select class="form-select" id="teamFilter" name="team_id"><option value="">-- กรุณาเลือกทีม --</option></select>
                        </div>
                        <div class="col-6">
                            <label for="contactFilter" class="form-label">ผู้รับผิดชอบ</label>
                            <select class="form-select" id="contactFilter" name="contact_person"><option value="">ทุกคนในทีม</option></select>
                        </div>
                    </div>
                </div>
            </div>

            <hr class="my-4">
            <div class="d-flex justify-content-end">
                <button type="button" id="resetFilterBtn" class="btn btn-outline-secondary me-2">
                    <i class="fas fa-eraser"></i> ล้างตัวกรอง
                </button>
                <button type="button" id="applyFilterBtn" class="btn btn-primary">
                    <i class="fas fa-sync-alt"></i> แสดงรายงาน
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Filter Display Box - Moved outside tabs -->
<div class="d-flex justify-content-end mb-3">
    <div class="filter-display-box text-end">
        <div class="filter-display-content">กำลังโหลด...</div>
    </div>
</div>

    <ul class="nav nav-tabs mb-3" id="reportTabs" role="tablist">
        <li class="nav-item" role="presentation"><button class="nav-link active" id="overview-tab" data-bs-toggle="tab" data-bs-target="#overview-pane" type="button" role="tab" aria-controls="overview-pane" aria-selected="true"><i class="fas fa-tachometer-alt me-2"></i>ภาพรวม</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" id="contact-summary-tab" data-bs-toggle="tab" data-bs-target="#contact-summary-pane" type="button" role="tab" aria-controls="contact-summary-pane" aria-selected="false"><i class="fas fa-address-book me-2"></i>สรุปการติดต่อ</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" id="customer-tab" data-bs-toggle="tab" data-bs-target="#customer-pane" type="button" role="tab" aria-controls="customer-pane" aria-selected="false"><i class="fas fa-users me-2"></i>วิเคราะห์ลูกค้า</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" id="service-tab" data-bs-toggle="tab" data-bs-target="#service-pane" type="button" role="tab" aria-controls="service-pane" aria-selected="false"><i class="fas fa-star me-2"></i>คุณภาพบริการ</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" id="scorecard-tab" data-bs-toggle="tab" data-bs-target="#scorecard-pane" type="button" role="tab" aria-controls="scorecard-pane" aria-selected="false"><i class="fas fa-clipboard-check me-2"></i>Score Card</button></li>
    </ul>

    <div class="tab-content" id="reportTabsContent">
        <div class="tab-pane fade show active" id="overview-pane" role="tabpanel" aria-labelledby="overview-tab">
            <!-- Filter box removed from here -->
            <div class="row mb-4">
                <div class="col-lg-3 col-md-6 mb-3"><div class="kpi-card shadow-sm bg-primary"><i class="kpi-card-icon fas fa-user-plus"></i><div class="kpi-card-content"><div class="kpi-value" id="kpiNewCustomers">0</div><div class="kpi-label">ลูกค้าใหม่</div></div></div></div>
                <div class="col-lg-3 col-md-6 mb-3"><div class="kpi-card shadow-sm bg-info"><i class="kpi-card-icon fas fa-tasks"></i><div class="kpi-card-content"><div class="kpi-value" id="kpiTotalActivities">0</div><div class="kpi-label">กิจกรรมทั้งหมด</div></div></div></div>
                <div class="col-lg-3 col-md-6 mb-3"><div class="kpi-card shadow-sm bg-success"><i class="kpi-card-icon fas fa-trophy"></i><div class="kpi-card-content"><div class="kpi-value" id="kpiConversionRate">0%</div><div class="kpi-label">อัตราปิดการขาย</div></div></div></div>
                <div class="col-lg-3 col-md-6 mb-3"><div class="kpi-card shadow-sm bg-warning text-dark"><i class="kpi-card-icon fas fa-star-half-alt"></i><div class="kpi-card-content"><div class="kpi-value" id="kpiAvgEvaluation">N/A</div><div class="kpi-label">คะแนนบริการเฉลี่ย</div></div></div></div>
            </div>
            <div class="row">
                <div class="col-lg-8 mb-4"><div class="card h-100 shadow-sm"><div class="card-header bg-white"><i class="fas fa-user-tie me-2"></i>ประสิทธิภาพพนักงาน (ด้านการติดต่อลูกค้า)</div><div class="card-body"><div class="chart-container"><canvas id="staffPerformanceChart"></canvas><div class="loading-overlay"><div class="spinner-border"></div></div></div></div></div></div>
                <div class="col-lg-4 mb-4"><div class="card h-100 shadow-sm"><div class="card-header bg-white"><i class="fas fa-funnel-dollar me-2"></i>Sales Funnel (ลูกค้าที่มีกิจกรรม)</div><div class="card-body"><div class="chart-container"><canvas id="salesFunnelChart"></canvas><div class="loading-overlay"><div class="spinner-border"></div></div></div></div></div></div>
            </div>
        </div>

        <div class="tab-pane fade" id="contact-summary-pane" role="tabpanel" aria-labelledby="contact-summary-tab">
             <!-- Filter box removed from here -->
            <div class="row">
                <div class="col-12">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white d-flex justify-content-between align-items-center">
                            <span><i class="fas fa-headset me-2"></i>สรุปการติดต่อลูกค้าโดยผู้รับผิดชอบ</span>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-primary contact-summary-preset-btn" data-range="today">วันนี้</button>
                                <button type="button" class="btn btn-outline-primary contact-summary-preset-btn" data-range="this_week">สัปดาห์นี้</button>
                                <button type="button" class="btn btn-outline-primary contact-summary-preset-btn" data-range="this_month">เดือนนี้</button>
                            </div>
                        </div>
                        <div class="card-body" id="contactSummaryContainer">
                            <!-- Skeleton loader will be inserted here by JS -->
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab-pane fade" id="customer-pane" role="tabpanel" aria-labelledby="customer-tab">
            <!-- Filter box removed from here -->
            <div class="row">
                <div class="col-lg-7 mb-4"><div class="card h-100 shadow-sm"><div class="card-header bg-white"><i class="fas fa-map-marked-alt me-2"></i>กลุ่มลูกค้าตามจังหวัด (Top 10)</div><div class="card-body"><div class="chart-container"><canvas id="topProvincesChart"></canvas><div class="loading-overlay"><div class="spinner-border"></div></div></div></div></div></div>
                <div class="col-lg-5 mb-4"><div class="card h-100 shadow-sm"><div class="card-header bg-white"><i class="fas fa-tags me-2"></i>โปรโมชั่น/หัวข้อที่สนใจ (Top 5)</div><div class="card-body"><div class="chart-container"><canvas id="topPromotionsChart"></canvas><div class="loading-overlay"><div class="spinner-border"></div></div></div></div></div></div>
            </div>
            <div class="row"><div class="col-12 mb-4"><div class="card shadow-sm"><div class="card-header bg-white"><i class="fas fa-user-clock me-2"></i>ลูกค้าที่ต้องติดตาม (ไม่มีกิจกรรมใน 30 วันล่าสุด)</div><div class="card-body" id="staleCustomersContainer"><!-- Skeleton loader will be inserted here by JS --></div></div></div></div>
        </div>

        <div class="tab-pane fade" id="service-pane" role="tabpanel" aria-labelledby="service-tab">
             <!-- Filter box removed from here -->
            <div class="row"><div class="col-lg-12 mb-4"><div class="card h-100 shadow-sm"><div class="card-header bg-white"><i class="fas fa-poll me-2"></i>คะแนนประเมินการบริการเฉลี่ยตามหัวข้อ</div><div class="card-body"><div class="chart-container" style="height:400px;"><canvas id="evaluationScoresChart"></canvas><div class="loading-overlay"><div class="spinner-border"></div></div></div></div></div></div></div>

            <div class="row">
                <div class="col-12 mb-4">
                    <div class="card shadow-sm">
                        <div class="card-header bg-white"><i class="fas fa-users-cog me-2"></i>สรุปผลการประเมินรายบุคคล (ผู้รับผิดชอบ)</div>
                        <div class="card-body">
                            <div class="p-3 mb-3 bg-light rounded border small">
                                <h6 class="mb-2"><i class="fas fa-info-circle text-primary me-2"></i>เกณฑ์ระดับความพึงพอใจ</h6>
                                <ul class="list-unstyled mb-0">
                                    <li><span class="badge bg-success" style="width: 80px;">มากที่สุด</span> : คะแนนเฉลี่ย 4.51 - 5.00</li>
                                    <li class="mt-1"><span class="badge bg-primary" style="width: 80px;">มาก</span> : คะแนนเฉลี่ย 3.51 - 4.50</li>
                                    <li class="mt-1"><span class="badge bg-warning text-dark" style="width: 80px;">ปานกลาง</span> : คะแนนเฉลี่ย 2.51 - 3.50</li>
                                    <li class="mt-1"><span class="badge bg-danger" style="width: 80px;">น้อย</span> : คะแนนเฉลี่ย 1.51 - 2.50</li>
                                    <li class="mt-1"><span class="badge bg-dark" style="width: 80px;">น้อยที่สุด</span> : คะแนนเฉลี่ย 1.00 - 1.50</li>
                                </ul>
                            </div>

                            <div id="staffEvaluationContainer">
                                <!-- Skeleton loader will be inserted here by JS -->
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row"><div class="col-12 mb-4"><div class="card shadow-sm"><div class="card-header bg-white"><i class="fas fa-user-check me-2"></i>สรุปผลการประเมินรายบุคคล (ลูกค้า)</div><div class="card-body"><div class="input-group mb-3"><span class="input-group-text"><i class="fas fa-search"></i></span><input type="text" id="evaluationSearchInput" class="form-control" placeholder="ค้นหาชื่อลูกค้า..."></div><div id="individualEvaluationsContainer"><!-- Skeleton loader will be inserted here by JS --></div></div></div></div></div>
            <div class="row"><div class="col-12 mb-4"><div class="card shadow-sm"><div class="card-header bg-white"><i class="fas fa-comments me-2"></i>รวมข้อคิดเห็นและข้อเสนอแนะทั้งหมด</div><div class="card-body" id="allFeedbackContainer"><!-- Skeleton loader will be inserted here by JS --></div></div></div></div>
        </div>

        <div class="tab-pane fade" id="scorecard-pane" role="tabpanel" aria-labelledby="scorecard-tab">
             <!-- Filter box removed from here -->
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-calculator me-2"></i>ตารางสรุปผลงาน (Score Card)</span>
                    <div class="d-flex align-items-center">
                        <small class="text-muted me-3">เลือกมุมมอง:</small>
                        <div class="btn-group btn-group-sm" role="group" id="scorecardPeriodFilter">
                            <button type="button" class="btn btn-outline-primary" data-period="daily">วันนี้</button>
                            <button type="button" class="btn btn-outline-primary" data-period="weekly">7 วันล่าสุด</button>
                            <button type="button" class="btn btn-outline-primary active" data-period="monthly">30 วันล่าสุด</button>
                        </div>
                    </div>
                </div>
                <div class="card-body" id="scorecardContainer">
                        <div class="alert alert-info text-center">
                            <i class="fas fa-info-circle me-2"></i>กรุณาเลือก **"ทีม"** ในตัวกรองหลัก และกด **"แสดงรายงาน"** เพื่อดู Score Card
                        </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="evaluationDetailModal" tabindex="-1" aria-labelledby="evaluationDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white"><h5 class="modal-title" id="evaluationDetailModalLabel"><i class="fas fa-file-alt me-2"></i>รายละเอียดการประเมิน</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body bg-light p-4">
                <h6 class="mb-3">ลูกค้า: <strong id="modalEvalCustomerName" class="text-primary"></strong></h6>
                <div class="card shadow-sm mb-3">
                    <div class="card-header">คะแนนการให้บริการ</div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6 mb-2">การออกบิล: <span id="modalEvalScoreBilling" class="score-display float-end"></span></div>
                            <div class="col-md-6 mb-2">การติดตามสินค้า: <span id="modalEvalScoreTracking" class="score-display float-end"></span></div>
                            <div class="col-md-6 mb-2">การเช็คราคาค่าขนส่ง: <span id="modalEvalScoreShipping" class="score-display float-end"></span></div>
                            <div class="col-md-6 mb-2">การเช็คเส้นทาง: <span id="modalEvalScoreRouting" class="score-display float-end"></span></div>
                            <div class="col-md-6 mb-2">การเรียกรถเข้ารับ: <span id="modalEvalScorePickup" class="score-display float-end"></span></div>
                            <div class="col-md-6 mb-2">การร้องเรียนเคลม: <span id="modalEvalScoreClaims" class="score-display float-end"></span></div>
                            <div class="col-md-6 mb-2">แก้ไขปัญหาส่งช้า: <span id="modalEvalScoreDeliveryIssue" class="score-display float-end"></span></div>
                        </div>
                    </div>
                </div>
                <div class="card shadow-sm mb-3"><div class="card-header">ข้อเสนอแนะเพิ่มเติมจากลูกค้า</div><div class="card-body"><p id="modalEvalCustomerSuggestion" class="text-muted mb-0 feedback-text">-</p></div></div>
                <div class="card shadow-sm mb-3"><div class="card-header">ปัญหาที่ลูกค้าเจอและต้องการให้ปรับปรุง</div><div class="card-body"><p id="modalEvalStaffIssues" class="text-muted mb-0 feedback-text">-</p></div></div>
                <div class="card shadow-sm mb-3"><div class="card-header">โอกาสในการต่อยอดธุรกิจ / เพิ่มรายได้</div><div class="card-body"><p id="modalEvalBizOpps" class="text-muted mb-0 feedback-text">-</p></div></div>
                <div class="card shadow-sm"><div class="card-header">ข้อเสนอแนะเพิ่มเติม (เจ้าหน้าที่)</div><div class="card-body"><p id="modalEvalInternalNotes" class="text-muted mb-0 feedback-text">-</p></div></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ปิด</button></div>
        </div>
    </div>
</div>

<div class="toast-container position-fixed top-0 end-0 p-3"></div>
<?php include __DIR__ . '/../includes/_footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- CONFIGURATION & CONSTANTS ---
    const API_URL = '../api/crm_reports_data.php';
    const SCORECARD_API_URL = '../api/crm_scorecard_data.php';
    const TEAMS_LIST_URL = '../api/prospect_teams_list.php';
    const CONTACTS_BY_TEAM_URL = '../api/prospect_contacts_by_team.php';
    const DEBOUNCE_DELAY = 300;
    const PAGINATION_SIZE = 50;

    Chart.register(ChartDataLabels);
    Chart.defaults.plugins.datalabels.color = '#fff';
    Chart.defaults.plugins.datalabels.font = { weight: 'bold' };
    const STATUS_COLORS = { 'นำเสนอ': '#3498db', 'ส่งเอกสาร': '#f1c40f', 'ส่งสัญญา': '#e67e22', 'เปิดใช้งาน': '#2ecc71', 'ส่งจริง': '#27ae60', 'ไม่สนใจ': '#e74c3c', 'รอดำเนินการ': '#95a5a6', 'default': '#bdc3c7' };

    // --- DOM ELEMENTS ---
    const elements = {
        form: document.getElementById('reportFilterForm'),
        dateFrom: document.getElementById('dateFrom'),
        dateTo: document.getElementById('dateTo'),
        activityDateFrom: document.getElementById('activityDateFrom'),
        activityDateTo: document.getElementById('activityDateTo'),
        evalDateFrom: document.getElementById('evalDateFrom'),
        evalDateTo: document.getElementById('evalDateTo'),
        teamFilter: document.getElementById('teamFilter'),
        contactFilter: document.getElementById('contactFilter'),
        applyBtn: document.getElementById('applyFilterBtn'),
        kpi: {
            newCustomers: document.getElementById('kpiNewCustomers'),
            totalActivities: document.getElementById('kpiTotalActivities'),
            conversionRate: document.getElementById('kpiConversionRate'),
            avgEvaluation: document.getElementById('kpiAvgEvaluation'),
        },
        staleCustomersContainer: document.getElementById('staleCustomersContainer'),
        individualEvaluationsContainer: document.getElementById('individualEvaluationsContainer'),
        evaluationDetailModal: new bootstrap.Modal(document.getElementById('evaluationDetailModal')),
        evaluationSearchInput: document.getElementById('evaluationSearchInput'),
        allFeedbackContainer: document.getElementById('allFeedbackContainer'),
        staffEvaluationContainer: document.getElementById('staffEvaluationContainer'),
        contactSummaryContainer: document.getElementById('contactSummaryContainer'),
        scorecardContainer: document.getElementById('scorecardContainer'),
        scorecardPeriodFilter: document.getElementById('scorecardPeriodFilter')
    };

    let charts = {};
    let currentData = {};
    let dataCache = {};
    let isScorecardStale = true;
    let debounceTimers = {};
    let abortControllers = {};
    let tabLoadState = {
        overview: false,
        contactSummary: false,
        customer: false,
        service: false,
        scorecard: false
    };

    // --- API Call Helper (Moved Up) ---
    const fetchAPI = async (url, options = {}) => {
        // console.log(`Calling API: ${url}`); // Added log
        try {
            const response = await fetch(url, options);
            if (!response.ok) {
                let errorMsg = `HTTP error! status: ${response.status}`;
                try {
                    const errData = await response.json();
                    errorMsg = errData.error || errorMsg;
                } catch (e) {
                    const errorText = await response.text();
                    console.error("Server returned non-JSON:", errorText);
                    const match = errorText.match(/<b>Fatal error<\/b>:(.*?) in/i);
                    if (match && match[1]) {
                        errorMsg = match[1].trim();
                    } else {
                        errorMsg = `Server Error (${response.status}, non-JSON response)`;
                    }
                }
                throw new Error(errorMsg);
            }
            const result = await response.json();
            if (result.success === false) {
                throw new Error(result.error || 'API returned success: false');
            }
            return result.data; // Return data payload only
        } catch (error) {
            console.error(`Error fetching ${url}:`, error);
            showToast(`เกิดข้อผิดพลาด: ${error.message}`, 'danger');
            throw error; // Re-throw error for caller to handle
        }
    };


    // --- UTILITY FUNCTIONS ---
    const debounce = (func, delay, key) => {
        return (...args) => {
            if (debounceTimers[key]) clearTimeout(debounceTimers[key]);
            debounceTimers[key] = setTimeout(() => func(...args), delay);
        };
    };

    const getCacheKey = (params) => {
        // Convert URLSearchParams to a stable string representation for caching
        const sortedParams = Array.from(params.entries()).sort();
        return JSON.stringify(sortedParams);
    };


    const showToast = (message, type = 'success') => {
        const c = document.querySelector('.toast-container');
        if (!c) return; // Add check for container existence
        const id = 'toast-' + Date.now();
        const t = `<div id="${id}" class="toast align-items-center text-white bg-${type} border-0" role="alert"><div class="d-flex"><div class="toast-body">${message}</div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button></div></div>`;
        c.insertAdjacentHTML('beforeend', t);
        const e = document.getElementById(id);
        if (e) { // Check if element exists before creating Toast
            const bsToast = new bootstrap.Toast(e, {delay: 5000});
             bsToast.show();
            e.addEventListener('hidden.bs.toast', () => e.remove());
        }
    };

    const showSkeletonLoader = (container, type = 'table') => {
        let skeletonHtml = '';
        if (type === 'table') {
            skeletonHtml = `
                <div class="skeleton skeleton-text" style="width: 100%;"></div>
                <div class="skeleton skeleton-text" style="width: 95%;"></div>
                <div class="skeleton skeleton-text" style="width: 90%;"></div>
                <div class="skeleton skeleton-text" style="width: 98%;"></div>
                <div class="skeleton skeleton-text" style="width: 93%;"></div>
            `;
        } else if (type === 'card') {
            skeletonHtml = `<div class="skeleton skeleton-card"></div>`;
        }
        if(container) {
            container.innerHTML = skeletonHtml;
        } else {
            console.warn('showSkeletonLoader: container not found for type', type);
        }
    };

    const showLoading = (show = true) => {
        document.querySelectorAll('.loading-overlay').forEach(el => {
            el.style.display = show ? 'flex' : 'none';
        });
    };

    const updateDateRangeDisplay = () => {
        const formatDate = (dateVal) => {
            if (!dateVal) return '-';
            try {
                // Ensure correct date parsing, assuming input is YYYY-MM-DD
                const date = new Date(dateVal + 'T00:00:00Z'); // Use UTC to avoid timezone shifts
                 if (isNaN(date)) return dateVal; // Handle invalid date input
                 // Format to DD/MM/YYYY using Thai locale
                 return date.toLocaleDateString('th-TH', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' });
            } catch (e) {
                console.error("Error formatting date:", e);
                return dateVal; // Fallback to original value on error
            }
        };


        const createDateText = (from, to, defaultText) => {
            const fromDate = formatDate(from);
            const toDate = formatDate(to);
            if (fromDate === '-' && toDate === '-') return defaultText;
            if (fromDate === toDate) return fromDate;
            return `${fromDate} ถึง ${toDate}`;
        };

        const customerDate = createDateText(elements.dateFrom.value, elements.dateTo.value, 'ไม่จำกัด');
        const activityDate = createDateText(elements.activityDateFrom.value, elements.activityDateTo.value, 'ไม่จำกัด');
        const evalDate = createDateText(elements.evalDateFrom.value, elements.evalDateTo.value, 'ไม่จำกัด');

        const dateHtml = `
            <strong>วันที่สร้าง:</strong> ${customerDate} |
            <strong>วันที่ติดต่อ:</strong> ${activityDate} |
            <strong>วันที่ประเมิน:</strong> ${evalDate}
        `;
        document.querySelectorAll('.filter-display-content').forEach(el => {
            el.innerHTML = dateHtml;
        });
    };

    // --- API FUNCTIONS (Lazy Loading) ---
     const fetchSectionData = async (section, useCache = true) => {
        const formData = new FormData(elements.form);
        const params = new URLSearchParams(formData);
        params.append('section', section);
        const cacheKey = getCacheKey(params); // Use updated getCacheKey

        if (useCache && dataCache[cacheKey]) {
            // console.log(`Using cache for: ${section}, Key: ${cacheKey}`);
            updateDashboard(dataCache[cacheKey], section);
            return;
        }

        // console.log(`Fetching data for: ${section}, Key: ${cacheKey}`);
        if (abortControllers[section]) {
            // console.log(`Aborting previous fetch for ${section}`);
            abortControllers[section].abort();
        }
        abortControllers[section] = new AbortController();

        // Show loading indicators
        showLoading(true); // Always show general loading for charts
        if (section === 'customer') showSkeletonLoader(elements.staleCustomersContainer, 'table');
        else if (section === 'service') {
            showSkeletonLoader(elements.staffEvaluationContainer, 'table');
            showSkeletonLoader(elements.individualEvaluationsContainer, 'table');
            showSkeletonLoader(elements.allFeedbackContainer, 'table');
        } else if (section === 'contactSummary') showSkeletonLoader(elements.contactSummaryContainer, 'table');


        try {
            const response = await fetch(`${API_URL}?${params.toString()}`, {
                signal: abortControllers[section].signal
            });
            if (!response.ok) {
                 const errorText = await response.text();
                 console.error(`HTTP error! status: ${response.status}, response: ${errorText}`);
                 throw new Error(`เกิดข้อผิดพลาดในการโหลดข้อมูล ${section} (HTTP ${response.status})`);
             }
            const result = await response.json();

            if (result.success === true) { // Explicitly check for true
                // console.log(`Data received for ${section}`);
                currentData = { ...currentData, ...result.data };
                dataCache[cacheKey] = result.data; // Cache the data payload
                updateDashboard(result.data, section);
                tabLoadState[section] = true;
            } else {
                 console.error(`API Error (${section}):`, result.error);
                throw new Error(result.error || `Failed to load ${section} data.`);
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                console.error(`Fetch error (${section}):`, error);
                showToast(error.message, 'danger');
                // Optionally clear the loading state for the specific section on error
                if (section === 'customer') elements.staleCustomersContainer.innerHTML = `<p class="text-danger text-center">เกิดข้อผิดพลาด: ${error.message}</p>`;
                // Add similar error handling for other sections if needed
            } else {
                console.log(`Fetch aborted for ${section}`);
            }
        } finally {
            // Check if this was the last active fetch for this section before hiding loading
            if (!abortControllers[section] || abortControllers[section].signal.aborted === false) {
                 showLoading(false);
             }
        }
    };

    const updateDashboard = (data, section) => {
        // Use requestAnimationFrame to ensure rendering happens smoothly
        requestAnimationFrame(() => {
            try { // Add try-catch for safety during rendering
                switch(section) {
                    case 'overview':
                        // Use nullish coalescing (??) for safer defaults
                        elements.kpi.newCustomers.textContent = (data?.keyMetrics?.newCustomers ?? 0).toLocaleString();
                        elements.kpi.totalActivities.textContent = (data?.keyMetrics?.totalActivities ?? 0).toLocaleString();
                        elements.kpi.conversionRate.textContent = `${data?.keyMetrics?.conversionRate ?? 0}%`;
                        elements.kpi.avgEvaluation.textContent = data?.keyMetrics?.avgEvaluationScore ? parseFloat(data.keyMetrics.avgEvaluationScore).toFixed(2) : 'N/A';
                        renderStaffPerformanceChart(data?.staffPerformance);
                        renderSalesFunnelChart(data?.salesFunnel);
                        break;
                    case 'contactSummary':
                        renderContactSummaryTable(data?.contactSummary);
                        break;
                    case 'customer':
                        renderTopProvincesChart(data?.topProvinces);
                        renderTopPromotionsChart(data?.topPromotions);
                        renderStaleCustomersTable(data?.staleCustomers);
                        break;
                    case 'service':
                        renderEvaluationScoresChart(data?.evaluationScores);
                        renderIndividualEvaluationsTable(data?.individualEvaluations);
                        renderAllFeedbackTable(data?.individualEvaluations);
                        renderStaffEvaluationTable(data?.staffEvaluationSummary);
                        break;
                    default:
                         console.warn("Unknown section in updateDashboard:", section);
                }
             } catch (renderError) {
                 console.error(`Error rendering section ${section}:`, renderError);
                 showToast(`เกิดข้อผิดพลาดในการแสดงผลข้อมูล ${section}`, 'danger');
             }
        });
    };

    // --- RENDER FUNCTIONS ---
    const renderChart = (id, type, chartData, options = {}) => {
        // Ensure data is valid before rendering
        if (!chartData || !chartData.labels || !chartData.datasets) {
             console.warn(`Invalid or missing data for chart: ${id}`);
              // Optionally display a message in the chart container
             const canvas = document.getElementById(id);
             if(canvas && canvas.parentElement) {
                 // Clear previous content and add message
                 canvas.parentElement.innerHTML = `<p class="text-center text-muted small mt-3">ไม่มีข้อมูลสำหรับแสดงกราฟ</p>`;
                 // Ensure loading overlay is hidden if it exists
                 const loadingOverlay = canvas.parentElement.querySelector('.loading-overlay');
                 if (loadingOverlay) loadingOverlay.style.display = 'none';
             }
            return;
         }

        // If data is valid, ensure the canvas exists before trying to destroy/create
        const canvas = document.getElementById(id);
        if (!canvas) {
            console.warn(`Chart canvas with id ${id} not found.`);
            return;
        }
        // Ensure the parent container is visible and ready
        if (!canvas.parentElement || canvas.parentElement.offsetParent === null) {
            console.warn(`Chart container for ${id} is not visible or ready.`);
            // Optionally, add a placeholder or retry mechanism
            return;
        }

        if (charts[id]) {
            try {
                charts[id].destroy();
                // console.log(`Chart ${id} destroyed`);
            } catch (destroyError) {
                console.error(`Error destroying chart ${id}:`, destroyError);
            }
            charts[id] = null; // Clear reference
        }

        requestAnimationFrame(() => { // Ensure DOM is ready for drawing
            const ctx = canvas.getContext('2d');
            if (ctx) {
                 // console.log(`Rendering chart: ${id}`);
                try {
                    // Make sure loading overlay is hidden *before* rendering
                    const loadingOverlay = canvas.parentElement.querySelector('.loading-overlay');
                    if (loadingOverlay) loadingOverlay.style.display = 'none';

                    charts[id] = new Chart(ctx, { type, data: chartData, options });
                 } catch (chartError) {
                     console.error(`Error creating chart ${id}:`, chartError);
                     showToast(`เกิดข้อผิดพลาดในการสร้างกราฟ ${id}`, 'danger');
                     // Optionally show error in chart area
                     canvas.parentElement.innerHTML = `<p class="text-center text-danger small mt-3">เกิดข้อผิดพลาดในการสร้างกราฟ</p>`;
                 }
            } else {
                 console.error(`Could not get 2D context for chart canvas ${id}.`);
            }
        });
    };

    const renderStaffPerformanceChart = (d = []) => {
         const data = {
             labels: d?.map(i => i.contact_name || 'N/A') ?? [],
             datasets: [
                 { label: 'ลูกค้าที่ติดต่อ (ไม่ซ้ำ)', data: d?.map(i => i.unique_customer_contacts || 0) ?? [], backgroundColor: '#0d6efd' },
                 { label: 'กิจกรรมทั้งหมด', data: d?.map(i => i.activity_count || 0) ?? [], backgroundColor: '#6c757d' }
             ]
         };
         renderChart('staffPerformanceChart', 'bar', data, { responsive: true, maintainAspectRatio: false, indexAxis: 'y', scales: { x: { beginAtZero: true } } });
     };

    const renderSalesFunnelChart = (d = []) => {
        const data = {
             labels: d?.map(i => i.status || 'N/A') ?? [],
             datasets: [{
                 label: 'จำนวนลูกค้า',
                 data: d?.map(i => i.count || 0) ?? [],
                 backgroundColor: d?.map(i => STATUS_COLORS[i.status] || STATUS_COLORS['default']) ?? []
             }]
         };
         renderChart('salesFunnelChart', 'bar', data, { responsive: true, maintainAspectRatio: false, indexAxis: 'y', plugins: { legend: { display: false } } });
    };


    const renderTopProvincesChart = (d = []) => {
         const data = {
             labels: d?.map(i => i.province || 'N/A') ?? [],
             datasets: [{ label: 'จำนวนลูกค้า', data: d?.map(i => i.count || 0) ?? [], backgroundColor: '#198754' }]
         };
         renderChart('topProvincesChart', 'bar', data, { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true } } });
     };

    const renderTopPromotionsChart = (d = []) => {
         const data = {
             labels: d?.map(i => i.topic || 'N/A') ?? [],
             datasets: [{ data: d?.map(i => i.interested_customers || 0) ?? [], backgroundColor: ['#ffc107', '#fd7e14', '#dc3545', '#d63384', '#6f42c1'] }] // Ensure enough colors or generate dynamically
         };
         renderChart('topPromotionsChart', 'doughnut', data, { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } });
     };


    const renderEvaluationScoresChart = (d = []) => {
        const data = {
             labels: d?.map(i => i.topic_label || 'N/A') ?? [],
             datasets: [{ label: 'คะแนนเฉลี่ย', data: d?.map(i => parseFloat(i.avg_score || 0).toFixed(2)) ?? [], backgroundColor: '#0dcaf0' }]
         };
         renderChart('evaluationScoresChart', 'bar', data, { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, max: 5 } }, plugins: { legend: { display: false } } });
     };


    const renderStaleCustomersTable = (d=[]) => {
        if (!Array.isArray(d) || d.length === 0) { // Check if it's an array
            elements.staleCustomersContainer.innerHTML = '<p class="text-center text-muted">ไม่พบข้อมูลลูกค้าที่ต้องติดตาม</p>';
            return;
        }
        const fragment = document.createDocumentFragment();
        const table = document.createElement('div');
        table.className = 'table-responsive';

        const displayData = d.slice(0, PAGINATION_SIZE);
        let tableHTML = `<table class="table table-sm table-hover align-middle">
            <thead class="table-light"><tr><th>ชื่อบริษัท/สาขา</th><th>ผู้รับผิดชอบ</th><th>กิจกรรมล่าสุด</th><th class="text-center">จัดการ</th></tr></thead>
            <tbody>${displayData.map(c=>`<tr>
                <td>${c.name || '-'}</td>
                <td>${c.contact_name || '-'}</td>
                <td class="text-danger fw-bold">${c.latest_activity_date ? new Date(c.latest_activity_date).toLocaleDateString('th-TH', { timeZone: 'UTC' }) : 'ไม่มี'}</td>
                <td class="text-center"><a href="prospect_customers.php?action=followup&customerId=${c.id}" class="btn btn-sm btn-outline-primary" title="เปิดหน้ากิจกรรม"><i class="fas fa-arrow-right"></i></a></td>
                </tr>`).join('')}</tbody>
        </table>`;
        table.innerHTML = tableHTML;

        if (d.length > PAGINATION_SIZE) {
            const loadMore = document.createElement('div');
            loadMore.className = 'text-center mt-3';
            loadMore.innerHTML = `<button class="btn btn-sm btn-outline-primary" id="loadMoreStaleCustomers">โหลดเพิ่มเติม (${d.length - PAGINATION_SIZE} รายการ)</button>`;
            table.appendChild(loadMore);
        }

        fragment.appendChild(table);
        elements.staleCustomersContainer.innerHTML = '';
        elements.staleCustomersContainer.appendChild(fragment);
    };

    const renderIndividualEvaluationsTable = (data = []) => {
         if (!Array.isArray(data) || data.length === 0) {
            elements.individualEvaluationsContainer.innerHTML = '<p class="text-center text-muted mt-3">ไม่พบข้อมูลการประเมินในช่วงเวลานี้</p>';
            return;
        }

        const fragment = document.createDocumentFragment();
        const tableDiv = document.createElement('div');
        tableDiv.className = 'table-responsive';

        const displayData = data.slice(0, PAGINATION_SIZE);
        const tableHTML = `<table class="table table-sm table-hover align-middle">
            <thead class="table-light"><tr><th>ชื่อลูกค้า</th><th class="text-center">คะแนนเฉลี่ย</th><th>วันที่ประเมิน</th><th class="text-center">จัดการ</th></tr></thead>
            <tbody>${displayData.map((eval) => {
                // Calculate average score safely
                const scores = [
                    eval.score_billing, eval.score_tracking, eval.score_shipping_cost,
                    eval.score_routing, eval.score_pickup, eval.score_claims, eval.score_delivery_issue
                ].map(s => parseFloat(s)).filter(s => !isNaN(s) && s > 0);
                const avgScore = scores.length > 0 ? scores.reduce((a, b) => a + b, 0) / scores.length : 0;
                const evalDate = eval.evaluation_date ? new Date(eval.evaluation_date).toLocaleDateString('th-TH', { timeZone: 'UTC' }) : '-';

                return `<tr data-eval-id="${eval.id}">
                    <td>${eval.prospect_name || '-'}</td>
                    <td class="text-center fw-bold">${avgScore.toFixed(2)}</td>
                    <td>${evalDate}</td>
                    <td class="text-center"><button class="btn btn-sm btn-outline-info btn-view-eval" title="ดูรายละเอียด"><i class="fas fa-search"></i></button></td>
                </tr>`;
            }).join('')}</tbody></table>`;

        tableDiv.innerHTML = tableHTML;
        fragment.appendChild(tableDiv);

        if (data.length > PAGINATION_SIZE) {
            const loadMore = document.createElement('div');
            loadMore.className = 'text-center mt-3';
            loadMore.innerHTML = `<button class="btn btn-sm btn-outline-primary" id="loadMoreEvaluations">โหลดเพิ่มเติม (${data.length - PAGINATION_SIZE} รายการ)</button>`;
            fragment.appendChild(loadMore);
        }

        elements.individualEvaluationsContainer.innerHTML = '';
        elements.individualEvaluationsContainer.appendChild(fragment);
    };


    const renderAllFeedbackTable = (data = []) => {
         if (!Array.isArray(data) || data.length === 0) {
            elements.allFeedbackContainer.innerHTML = '<p class="text-center text-muted">ไม่พบข้อมูลข้อคิดเห็นในช่วงเวลานี้</p>';
            return;
        }

        const displayData = data.slice(0, PAGINATION_SIZE);
        // Use textContent for safety against XSS if feedback can contain HTML
        const safeText = (text) => {
             if (!text) return '-';
             const div = document.createElement('div');
             div.textContent = text;
             return div.innerHTML.replace(/\n/g, '<br>'); // Keep line breaks visually
         };

        const tableHTML = `<div class="table-responsive"><table class="table table-sm table-bordered">
            <thead class="table-light"><tr><th>ลูกค้า</th><th>ข้อเสนอแนะ (ลูกค้า)</th><th>ปัญหาที่พบ (ลูกค้า)</th><th>โอกาสธุรกิจ</th><th>บันทึกภายใน</th></tr></thead>
            <tbody>${displayData.map(eval => `<tr>
                <td class="text-nowrap"><strong>${safeText(eval.prospect_name)}</strong><br><small class="text-muted">${eval.evaluation_date ? new Date(eval.evaluation_date).toLocaleDateString('th-TH', { timeZone: 'UTC' }) : '-'}</small></td>
                <td class="feedback-text">${safeText(eval.customer_suggestion)}</td>
                <td class="feedback-text">${safeText(eval.staff_customer_issues)}</td>
                <td class="feedback-text">${safeText(eval.staff_business_opportunities)}</td>
                <td class="feedback-text">${safeText(eval.staff_internal_notes)}</td>
            </tr>`).join('')}</tbody></table></div>`;

        elements.allFeedbackContainer.innerHTML = tableHTML;

        if (data.length > PAGINATION_SIZE) {
            const loadMore = document.createElement('div');
            loadMore.className = 'text-center mt-3';
            loadMore.innerHTML = `<button class="btn btn-sm btn-outline-primary" id="loadMoreFeedback">โหลดเพิ่มเติม (${data.length - PAGINATION_SIZE} รายการ)</button>`;
             // Use appendChild for the button element
            elements.allFeedbackContainer.appendChild(loadMore);
        }
    };


    const renderStaffEvaluationTable = (data = []) => {
        const container = elements.staffEvaluationContainer;
         if (!Array.isArray(data) || data.length === 0) {
            container.innerHTML = '<p class="text-center text-muted">ไม่พบข้อมูลการประเมินสำหรับพนักงาน</p>';
            return;
        }

        const getSatisfactionLevel = (score) => {
             score = parseFloat(score); // Ensure score is a number
            if (isNaN(score)) return { text: 'ไม่มีข้อมูล', class: 'bg-light text-dark'};
            if (score >= 4.51) return { text: 'มากที่สุด', class: 'bg-success' };
            if (score >= 3.51) return { text: 'มาก', class: 'bg-primary' };
            if (score >= 2.51) return { text: 'ปานกลาง', class: 'bg-warning text-dark' };
            if (score >= 1.51) return { text: 'น้อย', class: 'bg-danger' };
            if (score >= 1.00) return { text: 'น้อยที่สุด', class: 'bg-dark' };
            return { text: 'ไม่มีข้อมูล', class: 'bg-light text-dark'}; // Fallback for scores below 1.00?
        };

        const formatScore = (score) => {
             score = parseFloat(score);
             return (!isNaN(score) && score > 0) ? score.toFixed(2) : '-';
         };

        const tableHTML = `<div class="table-responsive"><table class="table table-sm table-bordered table-striped text-center align-middle">
            <thead class="table-light"><tr><th class="text-start">ผู้รับผิดชอบ</th><th>การออกบิล</th><th>ติดตามสินค้า</th><th>เช็คราคาขนส่ง</th><th>เช็คเส้นทาง</th><th>เรียกรถเข้ารับ</th><th>ร้องเรียนเคลม</th><th>แก้ไขปัญหาส่งช้า</th><th>คะแนนเฉลี่ยรวม</th><th>ระดับความพึงพอใจ</th></tr></thead>
            <tbody>${data.map(staff => {
                // Calculate overall average safely
                 const scores = [
                     staff.avg_billing, staff.avg_tracking, staff.avg_shipping_cost,
                     staff.avg_routing, staff.avg_pickup, staff.avg_claims, staff.avg_delivery_issue
                 ].map(s => parseFloat(s)).filter(s => !isNaN(s) && s > 0);
                const overallAvg = scores.length > 0 ? scores.reduce((a, b) => a + b, 0) / scores.length : 0;
                const satisfaction = getSatisfactionLevel(overallAvg);

                return `<tr>
                    <td class="text-start fw-bold">${staff.contact_name || 'N/A'}</td>
                    <td>${formatScore(staff.avg_billing)}</td><td>${formatScore(staff.avg_tracking)}</td><td>${formatScore(staff.avg_shipping_cost)}</td>
                    <td>${formatScore(staff.avg_routing)}</td><td>${formatScore(staff.avg_pickup)}</td><td>${formatScore(staff.avg_claims)}</td>
                    <td>${formatScore(staff.avg_delivery_issue)}</td>
                    <td class="fw-bold">${overallAvg > 0 ? overallAvg.toFixed(2) : '-'}</td>
                    <td><span class="badge ${satisfaction.class}">${satisfaction.text}</span></td>
                </tr>`;
            }).join('')}</tbody></table></div>`;
        container.innerHTML = tableHTML;
    };


    const renderContactSummaryTable = (data = []) => {
        const container = elements.contactSummaryContainer;
         if (!Array.isArray(data) || data.length === 0) {
            container.innerHTML = '<p class="text-center text-muted p-4">ไม่พบข้อมูลการติดต่อในช่วงเวลาที่เลือก</p>';
            return;
        }

        let tableBodyHTML = '';
        data.forEach(team => {
            tableBodyHTML += `
                <tr class="table-light fw-bold">
                    <td><i class="fas fa-users me-2"></i> ${team.team_name || 'N/A'}</td>
                    <td class="text-center fs-5">${(team.team_total ?? 0).toLocaleString()}</td>
                </tr>
            `;
             // Ensure members is an array before iterating
            (team.members || []).forEach(member => {
                tableBodyHTML += `
                    <tr>
                        <td class="ps-4">${member.staff_name || 'N/A'}</td>
                        <td class="text-center">${(member.unique_customer_contacts ?? 0).toLocaleString()}</td>
                    </tr>
                `;
            });
        });

        const tableHTML = `<div class="table-responsive"><table class="table table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th>ทีม / ผู้รับผิดชอบ</th>
                    <th class="text-center">จำนวนลูกค้าที่ติดต่อ (ไม่ซ้ำ)</th>
                </tr>
            </thead>
            <tbody>
                ${tableBodyHTML}
            </tbody>
        </table></div>`;
        container.innerHTML = tableHTML;
    };


    // --- Score Card Functions ---
    // Updated formatHoursToHM to always show "X ชั่วโมง Y นาที"
    const formatHoursToHM = (hours) => {
        hours = parseFloat(hours);
        // Handle NaN, null, undefined, negative values by returning "0 ชั่วโมง 0 นาที"
        if (isNaN(hours) || hours == null || hours < 0) return '0 ชั่วโมง 0 นาที';
        const totalMinutes = Math.round(hours * 60);
        const h = Math.floor(totalMinutes / 60);
        const m = totalMinutes % 60;
        return `${h} ชั่วโมง ${m} นาที`; // Always show both parts
    };

    // Removed formatHoursToMinutesString function

    const formatHoursToHMS = (hours) => {
        hours = parseFloat(hours);
        if (isNaN(hours) || hours <= 0) return '0 วินาที';
        const totalSeconds = Math.round(hours * 3600); // Round total seconds
        if (totalSeconds === 0) return '0 วินาที';

        const h = Math.floor(totalSeconds / 3600);
        const m = Math.floor((totalSeconds % 3600) / 60);
        const s = totalSeconds % 60;
        const parts = [];
        if (h > 0) parts.push(`${h} ชั่วโมง`);
        if (m > 0) parts.push(`${m} นาที`);
        if (s > 0) parts.push(`${s} วินาที`);
        return parts.join(' ');
    };


     const renderScorecardTable = (data = {}) => {
    const container = elements.scorecardContainer;
    let finalHtml = '';

    // Safely get filter info
    const dateFrom = elements.activityDateFrom.value;
    const dateTo = elements.activityDateTo.value;
    const teamName = elements.teamFilter.options[elements.teamFilter.selectedIndex]?.text || 'N/A';
    const contactPersonValue = elements.contactFilter.value;
    const contactPersonText = contactPersonValue
        ? (elements.contactFilter.options[elements.contactFilter.selectedIndex]?.text || contactPersonValue)
        : 'ทุกคนในทีม';
    const filterInfo = { dateFrom, dateTo, teamName, contactPerson: contactPersonText };
    const isTeamView = !contactPersonValue;

    // ========================================
    // *** เพิ่มฟังก์ชันจัดรูปแบบยอดขาย ***
    // ========================================
    const formatSales = (value) => {
        const num = parseFloat(value);
        if (isNaN(num) || num <= 0) return '0.00 บาท';
        return num.toLocaleString('th-TH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' บาท';
    };

    // Helper function to get the base unit for non-time metrics
    const getUnitForMetric = (scoreCardName) => {
        switch(scoreCardName) {
            case 'ยอดขาย': return 'บาท';
            case 'จำนวนการติดต่อ':
            case 'ผลลัพธ์':
            case 'จำนวนลูกค้าตอบรับโปรโมชั่น':
            case 'จำนวนผู้ตอบแบบประเมิน': return 'ราย';
            default: return '';
        }
    };

    const buildSingleScorecardTable = (tableData, title, titleClass, filterInfo) => {
        if (!tableData || !Array.isArray(tableData.rows) || tableData.rows.length === 0) {
            return `<div class="card mb-3"><div class="card-header ${titleClass} text-white">${title}</div><div class="card-body"><p class="text-center text-muted p-4">ไม่มีข้อมูลสำหรับ ${title}</p></div></div>`;
        }

        const formatNumber = (num, digits = 2) => {
            num = parseFloat(num);
            return isNaN(num) ? (0).toLocaleString('th-TH', { 
                minimumFractionDigits: digits, 
                maximumFractionDigits: digits
            }) : num.toLocaleString('th-TH', { 
                minimumFractionDigits: digits,
                maximumFractionDigits: digits
            });
        };

        const tableBodyHTML = tableData.rows.map(row => {
            const score = parseFloat(row.score) || 0;
            let scoreClass = 'text-danger';
            if (score >= 90) scoreClass = 'text-success';
            else if (score >= 70) scoreClass = 'text-primary';
            else if (score >= 50) scoreClass = 'text-warning';

            let standardHtml = '<div class="standard-box text-nowrap">ข้อมูลไม่สมบูรณ์</div>';
            const details = row.calculation_details;
            const standards = row.standards;

            try {
                if (row.score_card === 'คะแนนประเมิน' && standards) {
                    standardHtml = `<div class="standard-box text-nowrap">
                        <strong>รายวัน:</strong> ${formatNumber(standards.daily, 2)} คะแนนเต็ม<br>
                        <strong>รายสัปดาห์:</strong> ${formatNumber(standards.weekly, 2)} คะแนนเต็ม<br>
                        <strong>รายเดือน:</strong> ${formatNumber(standards.monthly, 2)} คะแนนเต็ม
                    </div>`;
                } else if (details && details.base_standards && standards) {
                    const buildRow = (period, baseValue, finalValue) => {
                        const { operator = '/', member_count = 1, mode = 'team' } = details || {};
                        const finalUnit = isTeamView ? '/ทีม' : '/คน';
                        let baseFormatted, finalFormatted;
                        let baseUnit = '';
                        let calculationString = '';

                        if (row.score_card === 'เวลาที่ใช้') {
                            baseFormatted = formatHoursToHM(baseValue);
                            finalFormatted = formatHoursToHM(finalValue);
                            baseUnit = '';
                            if (isTeamView && mode === 'team' && member_count > 1) {
                                calculationString = ` * ${member_count} คน`;
                            }
                        } else {
                            baseUnit = getUnitForMetric(row.score_card);
                            baseFormatted = formatNumber(baseValue, (baseValue % 1 !== 0 || baseUnit === 'บาท') ? 2 : 0);
                            finalFormatted = formatNumber(finalValue, (finalValue % 1 !== 0 || baseUnit === 'บาท') ? 2 : 0);
                            if (!isTeamView || (operator === '/' && member_count <= 1)) {
                                baseFormatted = finalFormatted;
                            }
                        }

                        let resultString = `<strong>${period}:</strong> ${baseFormatted}`;
                        if(baseUnit && (isTeamView && operator === '/' && member_count > 1 || row.score_card !== 'เวลาที่ใช้')) {
                            resultString += ` ${baseUnit}`;
                        }
                        resultString += calculationString;
                        resultString += ` = ${finalFormatted}`;
                        if (row.score_card !== 'เวลาที่ใช้') {
                            resultString += ` ${baseUnit}`;
                        }
                        resultString += `${finalUnit}`;

                        return resultString;
                    };

                    standardHtml = `<div class="standard-box text-nowrap">
                        ${buildRow('รายวัน', details.base_standards.daily, standards.daily)}<br>
                        ${buildRow('รายสัปดาห์', details.base_standards.weekly, standards.weekly)}<br>
                        ${buildRow('รายเดือน', details.base_standards.monthly, standards.monthly)}
                    </div>`;
                } else if (standards) {
                    const value = row.score_card === 'เวลาที่ใช้' ? formatHoursToHM(standards.monthly) : formatNumber(standards.monthly);
                    standardHtml = `<div class="standard-box text-nowrap"><strong>รายเดือน:</strong> ${value}</div>`;
                }
            } catch (rowRenderError) {
                console.error(`Error rendering standardHtml for row:`, row, rowRenderError);
            }

            const actualTotal = row.actual_values?.total ?? 0;
            
            // ========================================
            // *** ปรับการแสดงผล Actual Values ***
            // ========================================
            let totalActualFormatted;
            if (row.score_card === 'ยอดขาย') {
                // แสดงยอดขายในรูปแบบเงิน (2 ทศนิยม + บาท)
                totalActualFormatted = formatSales(actualTotal);
            } else if (row.score_card === 'เวลาที่ใช้') {
                // แสดงเวลาในรูปแบบ ชม:นาที:วินาที
                totalActualFormatted = formatHoursToHMS(actualTotal);
            } else if (row.score_card === 'คะแนนประเมิน') {
                // แสดงคะแนน 2 ทศนิยม
                totalActualFormatted = formatNumber(actualTotal, 2);
            } else {
                // แสดงจำนวนอื่นๆ (ไม่มีทศนิยม)
                totalActualFormatted = formatNumber(actualTotal, 0);
            }

            return `
                <tr>
                    <td>${row.score_card || 'N/A'}</td>
                    <td>${standardHtml}</td>
                    <td class="text-center text-success fw-bold">${totalActualFormatted}</td>
                    <td class="text-center fw-bold ${scoreClass}">${score.toFixed(2)}</td>
                </tr>
            `;
        }).join('');

        const formatDate = (dateString) => {
            if (!dateString) return '-';
            try {
                const date = new Date(dateString + 'T00:00:00Z');
                if (isNaN(date)) return dateString;
                return date.toLocaleDateString('th-TH', { 
                    day: '2-digit', 
                    month: '2-digit', 
                    year: 'numeric', 
                    timeZone: 'UTC' 
                });
            } catch { return dateString;}
        };

        const filterDisplay = `
            <div class="text-end small">
                <span class="d-block d-md-inline"><strong>ทีม:</strong> ${filterInfo.teamName || '-'} |</span>
                <span class="d-block d-md-inline"><strong>ผู้รับผิดชอบ:</strong> ${filterInfo.contactPerson || '-'} |</span>
                <span class="d-block d-md-inline">${formatDate(filterInfo.dateFrom)} - ${formatDate(filterInfo.dateTo)}</span>
            </div>
        `;

        return `
            <div class="card mb-3">
                <div class="card-header ${titleClass} text-white d-flex justify-content-between align-items-center flex-wrap">
                    <span class="me-3">${title}</span>
                    ${filterDisplay}
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="table-light text-center">
                            <tr>
                                <th class="text-start" style="width: 30%;">Score card</th>
                                <th style="width: 40%;">มาตรฐาน</th>
                                <th>ผลงานจริง</th>
                                <th>คะแนน</th>
                            </tr>
                        </thead>
                        <tbody>${tableBodyHTML}</tbody>
                    </table>
                </div>
            </div>`;
    };

    finalHtml += buildSingleScorecardTable(data?.new_customer_scorecard, 'Score Card (ลูกค้าใหม่)', 'bg-primary', filterInfo);
    finalHtml += buildSingleScorecardTable(data?.existing_customer_scorecard, 'ดูแลลูกค้าเก่า (CRM)', 'bg-success', filterInfo);
    finalHtml += buildSingleScorecardTable(data?.satisfaction_scorecard, 'ประเมินความพึงพอใจ', 'bg-info', filterInfo);

    container.innerHTML = finalHtml || '<p class="text-center text-muted">ไม่สามารถแสดงผล Score Card ได้</p>';
};


     const fetchScorecardData = async () => {
        const container = elements.scorecardContainer;
        showSkeletonLoader(container, 'table');

        const period = document.querySelector('#scorecardPeriodFilter .btn.active')?.dataset.period || 'monthly'; // Safer access
        const teamId = elements.teamFilter.value;
        const contactPerson = elements.contactFilter.value;
        const dateFrom = elements.activityDateFrom.value;
        const dateTo = elements.activityDateTo.value;
        const evalDateFrom = elements.evalDateFrom.value; // Use correct ID
        const evalDateTo = elements.evalDateTo.value;     // Use correct ID

        if (!teamId) {
            container.innerHTML = '<div class="alert alert-info text-center"><i class="fas fa-info-circle me-2"></i>กรุณาเลือก **"ทีม"** ในตัวกรองหลัก และกด **"แสดงรายงาน"** เพื่อดู Score Card</div>';
            return;
        }

        const params = new URLSearchParams({
            period,
            team_id: teamId,
            date_from: dateFrom,
            date_to: dateTo,
            eval_date_from: evalDateFrom,
            eval_date_to: evalDateTo
        });
        if (contactPerson) {
            params.append('contact_person', contactPerson);
        }
        params.append('_', Date.now()); // Use timestamp to prevent browser caching

        const cacheKey = getCacheKey(params);

        // Don't use cache if isScorecardStale is true
        if (!isScorecardStale && dataCache[cacheKey]) {
            // console.log(`Using cache for Scorecard, Key: ${cacheKey}`);
            renderScorecardTable(dataCache[cacheKey]);
            return; // Exit if using cache
        }

         // console.log(`Fetching Scorecard data, Stale: ${isScorecardStale}, Key: ${cacheKey}`);
        if (abortControllers['scorecard']) {
            // console.log("Aborting previous Scorecard fetch");
            abortControllers['scorecard'].abort();
        }
        abortControllers['scorecard'] = new AbortController();

        try {
            const response = await fetch(`${SCORECARD_API_URL}?${params.toString()}`, {
                signal: abortControllers['scorecard'].signal
            });
            if (!response.ok) {
                 const errorText = await response.text();
                 console.error(`Scorecard HTTP error! status: ${response.status}, response: ${errorText}`);
                 // Try to parse JSON error from text
                 let specificError = `ไม่สามารถเชื่อมต่อกับเซิร์ฟเวอร์ Scorecard (HTTP ${response.status})`;
                 try {
                     const errJson = JSON.parse(errorText);
                     specificError = errJson.error || specificError;
                 } catch (e) { /* Ignore parsing error */ }
                 throw new Error(specificError);
            }
            const result = await response.json();
            if (result.success === true) {
                 // console.log("Scorecard data received");
                dataCache[cacheKey] = result.data;
                renderScorecardTable(result.data);
                isScorecardStale = false; // Reset stale flag
                tabLoadState.scorecard = true; // Mark as loaded
            } else {
                 console.error("Scorecard API Error:", result.error);
                throw new Error(result.error || 'ไม่สามารถโหลดข้อมูล Score Card ได้');
            }
        } catch (error) {
            if (error.name !== 'AbortError') {
                console.error('Fetch Scorecard Error:', error);
                container.innerHTML = `<div class="alert alert-danger text-center">${error.message}</div>`;
                 // Keep skeleton loader or show error? Showing error is better.
            } else {
                 console.log("Scorecard fetch aborted");
            }
        }
        // No finally block needed here as skeleton loader is replaced by content or error
    };


    // --- INITIALIZATION & EVENT LISTENERS ---
     const updateContactFilter = async () => {
        const teamId = elements.teamFilter.value;
        const previousValue = elements.contactFilter.value; // Store previous value
        elements.contactFilter.innerHTML = '<option value="">ทุกคนในทีม</option>'; // Reset dropdown
        elements.contactFilter.disabled = true; // Disable while loading

        if (!teamId) {
            elements.contactFilter.disabled = false;
            return;
        }

        const cacheKey = `contacts_${teamId}`;
        // Check cache first
        if (dataCache[cacheKey]) {
            // console.log(`Using cache for contacts, Team: ${teamId}`);
            dataCache[cacheKey].forEach(contact => {
                if (contact.contact_name && contact.contact_name.trim()) {
                    elements.contactFilter.add(new Option(contact.contact_name, contact.contact_name));
                }
            });
            elements.contactFilter.value = previousValue; // Try to restore previous value
            elements.contactFilter.disabled = false;
            return;
        }

        // console.log(`Fetching contacts for Team: ${teamId}`);
        try {
            // Use fetchAPI helper for consistency and error handling
            const contacts = await fetchAPI(`${CONTACTS_BY_TEAM_URL}?team_id=${teamId}`);
             dataCache[cacheKey] = contacts; // Cache the result (which is the data array)
            contacts.forEach(contact => {
                // Ensure contact_name exists and is not empty before adding
                if (contact && contact.contact_name && String(contact.contact_name).trim() !== '') {
                    elements.contactFilter.add(new Option(contact.contact_name, contact.contact_name));
                }
            });
            elements.contactFilter.value = previousValue; // Try to restore previous value
        } catch (error) {
            // Error handled by fetchAPI, maybe add specific message here?
            console.error('Failed specifically loading contacts for team:', error);
             // Optionally add a disabled "Error" option
             // elements.contactFilter.innerHTML = '<option value="">Error loading</option>';
        } finally {
            elements.contactFilter.disabled = false; // Re-enable dropdown
        }
    };


     const loadFilters = async () => {
        const cacheKey = 'teams_list';
        if (dataCache[cacheKey]) {
            // console.log("Using cache for teams list");
            dataCache[cacheKey].forEach(t => elements.teamFilter.add(new Option(t.name, t.id)));
            return;
        }

        // console.log("Fetching teams list"); // Debug log added
        try {
            // Use fetchAPI helper
            const teams = await fetchAPI(TEAMS_LIST_URL);
            // console.log("Teams data received:", teams); // Debug log added
            if (Array.isArray(teams)) { // Make sure teams is an array
                dataCache[cacheKey] = teams; // Cache the data array
                teams.forEach(t => {
                    // console.log("Adding team:", t.name, t.id); // Debug log added
                    elements.teamFilter.add(new Option(t.name, t.id))
                });
                // console.log("Finished adding teams to dropdown."); // Debug log added
            } else {
                 console.error("Invalid data format for teams:", teams);
                 throw new Error("Invalid data format received for teams list.");
             }
        } catch (error) {
            // console.error("Error loading teams:", error); // Debug log added
            // Error handled by fetchAPI, but set UI state here
             elements.teamFilter.innerHTML = '<option value="">-- ไม่สามารถโหลดทีม --</option>';
             elements.teamFilter.disabled = true;
        }
    };


    const setDateFilterByPreset = (range, fromEl, toEl) => {
        if (!fromEl || !toEl) {
             console.warn("setDateFilterByPreset: Missing date input elements.");
             return;
         }

        const today = new Date();
        // Set time to start of day UTC to avoid timezone issues when converting back to YYYY-MM-DD
        today.setUTCHours(0, 0, 0, 0);
        let startDate = new Date(today);
        let endDate = new Date(today);

        switch(range) {
            case 'today':
                // Start and end are today
                break;
            case '7days':
                 startDate.setUTCDate(today.getUTCDate() - 6);
                break;
            case '30days':
                startDate.setUTCDate(today.getUTCDate() - 29);
                break;
            case 'this_month':
                 startDate = new Date(Date.UTC(today.getUTCFullYear(), today.getUTCMonth(), 1));
                break;
            case 'last_month':
                // Go to the first day of the current month, then back one day to get the last day of the previous month
                 endDate = new Date(Date.UTC(today.getUTCFullYear(), today.getUTCMonth(), 1));
                 endDate.setUTCDate(endDate.getUTCDate() - 1);
                 // Start date is the first day of that previous month
                 startDate = new Date(Date.UTC(endDate.getUTCFullYear(), endDate.getUTCMonth(), 1));
                break;
            case 'this_week':
                 // Sunday as 0, Saturday as 6. We want Monday to Sunday (or Mon-Today). Let's do Monday to Today.
                 const dayOfWeek = today.getUTCDay(); // 0 for Sunday, 1 for Monday, etc.
                 const diff = today.getUTCDate() - dayOfWeek + (dayOfWeek === 0 ? -6 : 1); // Adjust when Sunday to get previous Monday
                 startDate = new Date(Date.UTC(today.getUTCFullYear(), today.getUTCMonth(), diff));
                 // End date remains today
                break;
             default:
                 console.warn("Unknown date range preset:", range);
                 return; // Do nothing if range is unknown
        }

        // Format dates as YYYY-MM-DD
         fromEl.value = startDate.toISOString().split('T')[0];
         toEl.value = endDate.toISOString().split('T')[0];
    };


     const applyFilters = () => {
        const activeTabButton = document.querySelector('#reportTabs .nav-link.active');
        const activeTabId = activeTabButton ? activeTabButton.id.replace('-tab', '') : 'overview';

        // console.log("Applying filters, clearing cache and states.");
        currentData = {}; // Clear current data
        dataCache = {};   // Clear ALL cache
        isScorecardStale = true; // Mark scorecard as needing refresh

        // Reset loaded state for all tabs, forcing reload on next view
        Object.keys(tabLoadState).forEach(key => tabLoadState[key] = false);

        // Update displayed date range immediately
        updateDateRangeDisplay();

        // Force reload the currently active tab
        loadTabData(activeTabId, true); // forceReload = true
    };


     const loadTabData = async (tabId, forceReload = false) => {
         const sectionNameMap = {
             'overview': 'overview',
             'contact-summary': 'contactSummary',
             'customer': 'customer',
             'service': 'service',
             'scorecard': 'scorecard' // Include scorecard here
         };
        const sectionName = sectionNameMap[tabId];

        if (!sectionName) {
            console.warn("Unknown tabId in loadTabData:", tabId);
            return;
        }

        // Determine if data needs fetching
         let shouldFetch = forceReload || !tabLoadState[sectionName];
         if (sectionName === 'scorecard') {
             shouldFetch = forceReload || isScorecardStale;
         }

        // console.log(`Tab changed to: ${tabId}, Section: ${sectionName}, ForceReload: ${forceReload}, ShouldFetch: ${shouldFetch}`);

        if (shouldFetch) {
            if (sectionName === 'scorecard') {
                // Fetch Scorecard data (handles its own loading state)
                 await fetchScorecardData(); // Make it await so tabLoadState updates correctly after fetch
            } else {
                // Fetch data for other sections (useCache = !forceReload)
                 await fetchSectionData(sectionName, !forceReload);
            }
        } else {
            // console.log(`Tab ${tabId} already loaded and not forced/stale.`);
             // If not fetching, ensure loading overlays are hidden (might be needed if switching tabs quickly)
             showLoading(false);
        }
    };


    // --- INITIALIZATION & EVENT LISTENERS ---
    const initialize = () => {
        // console.log("Initializing Dashboard..."); // Debug log added
        // Set default date ranges
        setDateFilterByPreset('7days', elements.activityDateFrom, elements.activityDateTo);
        setDateFilterByPreset('7days', elements.dateFrom, elements.dateTo);
        setDateFilterByPreset('7days', elements.evalDateFrom, elements.evalDateTo);
        updateDateRangeDisplay(); // Display initial dates

        // Load team filter, then load initial overview data
        loadFilters().then(() => {
            // console.log("Filters loaded."); // Debug log added
             // Initial load for the active tab (overview)
            loadTabData('overview', false); // Don't force reload on initial load
        });

        // Event Listeners
        elements.teamFilter.addEventListener('change', updateContactFilter);
        elements.applyBtn.addEventListener('click', applyFilters); // applyFilters handles force reload

        // Date Preset Buttons
        document.querySelectorAll('.date-preset-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const range = e.target.dataset.range;
                const fromTargetId = e.target.dataset.targetFrom;
                const toTargetId = e.target.dataset.targetTo;
                const fromEl = document.getElementById(fromTargetId);
                const toEl = document.getElementById(toTargetId);
                setDateFilterByPreset(range, fromEl, toEl);
                // No need to set isScorecardStale here, applyFilters does it
                applyFilters(); // Apply filters triggers reload
            });
        });

        // Contact Summary Preset Buttons
        document.querySelectorAll('.contact-summary-preset-btn').forEach(btn => {
            btn.addEventListener('click', (e) => {
                setDateFilterByPreset(e.target.dataset.range, elements.activityDateFrom, elements.activityDateTo);
                 // Set eval dates too? Maybe not for contact summary presets.
                // setDateFilterByPreset(e.target.dataset.range, elements.evalDateFrom, elements.evalDateTo);
                applyFilters();
            });
        });

        // Tab Navigation
        document.querySelectorAll('#reportTabs [data-bs-toggle="tab"]').forEach(tab => {
            tab.addEventListener('shown.bs.tab', (e) => {
                const tabId = e.target.id.replace('-tab', '');
                loadTabData(tabId, false); // Load tab data (use cache if available and not stale)
            });
        });

        // Scorecard Period Filter Buttons
        elements.scorecardPeriodFilter.addEventListener('click', (e) => {
            const button = e.target.closest('button'); // Handle clicks inside button icon/text
             if (button && !button.classList.contains('active')) {
                // console.log("Scorecard period changed.");
                elements.scorecardPeriodFilter.querySelector('.btn.active')?.classList.remove('active'); // Safer removal
                button.classList.add('active');
                const period = button.dataset.period;

                let range = '30days'; // Default
                if (period === 'daily') range = 'today';
                else if (period === 'weekly') range = '7days';

                // Update BOTH activity and evaluation dates
                setDateFilterByPreset(range, elements.activityDateFrom, elements.activityDateTo);
                setDateFilterByPreset(range, elements.evalDateFrom, elements.evalDateTo);
                updateDateRangeDisplay(); // Update display immediately

                isScorecardStale = true; // Mark scorecard as needing fresh data
                // No need to clear full cache, just fetch scorecard
                fetchScorecardData();
            }
        });

        // Reset Button
        const resetFilterBtn = document.getElementById('resetFilterBtn');
        if (resetFilterBtn) {
            resetFilterBtn.addEventListener('click', () => {
                // console.log("Resetting filters.");
                elements.form.reset();
                // Reset dates to default (e.g., 7 days)
                setDateFilterByPreset('7days', elements.activityDateFrom, elements.activityDateTo);
                setDateFilterByPreset('7days', elements.dateFrom, elements.dateTo);
                setDateFilterByPreset('7days', elements.evalDateFrom, elements.evalDateTo);
                updateContactFilter(); // Reload contacts for potentially reset team
                applyFilters(); // Apply filters triggers reload
            });
        }

        // Evaluation Modal Trigger (using event delegation)
        elements.individualEvaluationsContainer.addEventListener('click', (event) => {
            const button = event.target.closest('.btn-view-eval');
            if (!button) return;

            const evalId = button.closest('tr')?.dataset.evalId; // Safer access
            if (!evalId) return;

            // console.log(`Viewing evaluation details for ID: ${evalId}`);
            const evalData = currentData.individualEvaluations?.find(e => String(e.id) === evalId); // Use string comparison
            if (!evalData) {
                 console.warn("Evaluation data not found for ID:", evalId);
                 showToast('ไม่พบข้อมูลรายละเอียดการประเมิน', 'warning');
                 return;
             }

            // Populate Modal safely
            document.getElementById('modalEvalCustomerName').textContent = evalData.prospect_name || '-';
             const scoreOrNA = (score) => {
                 score = parseFloat(score);
                 return (!isNaN(score) && score > 0) ? score.toFixed(1) : 'N/A';
             };
            document.getElementById('modalEvalScoreBilling').textContent = scoreOrNA(evalData.score_billing);
            document.getElementById('modalEvalScoreTracking').textContent = scoreOrNA(evalData.score_tracking);
            document.getElementById('modalEvalScoreShipping').textContent = scoreOrNA(evalData.score_shipping_cost);
            document.getElementById('modalEvalScoreRouting').textContent = scoreOrNA(evalData.score_routing);
            document.getElementById('modalEvalScorePickup').textContent = scoreOrNA(evalData.score_pickup);
            document.getElementById('modalEvalScoreClaims').textContent = scoreOrNA(evalData.score_claims);
            document.getElementById('modalEvalScoreDeliveryIssue').textContent = scoreOrNA(evalData.score_delivery_issue);
             // Use safe text function for feedback
             const safeText = (text) => text || '-'; // Simplified for modal
             document.getElementById('modalEvalCustomerSuggestion').textContent = safeText(evalData.customer_suggestion);
             document.getElementById('modalEvalStaffIssues').textContent = safeText(evalData.staff_customer_issues);
             document.getElementById('modalEvalBizOpps').textContent = safeText(evalData.staff_business_opportunities);
             document.getElementById('modalEvalInternalNotes').textContent = safeText(evalData.staff_internal_notes);

            elements.evaluationDetailModal.show();
        });

        // Evaluation Search Input
        const debouncedSearch = debounce((searchTerm) => {
            // console.log(`Searching evaluations for: ${searchTerm}`);
            const allEvaluations = currentData.individualEvaluations || [];
            const filteredData = allEvaluations.filter(eval =>
                eval.prospect_name && eval.prospect_name.toLowerCase().includes(searchTerm)
            );
            renderIndividualEvaluationsTable(filteredData);
        }, DEBOUNCE_DELAY, 'search'); // Use constant

        elements.evaluationSearchInput.addEventListener('input', (e) => { // Use 'input' for better responsiveness
            debouncedSearch(e.target.value.toLowerCase().trim());
        });

        // "Load More" Buttons (using event delegation on document)
        document.addEventListener('click', (e) => {
            const button = e.target.closest('button'); // Get the button element
            if (!button) return; // Exit if the click wasn't on or inside a button

            const buttonId = button.id; // Use the button's ID

            try { // Add try-catch for safety
                if (buttonId === 'loadMoreStaleCustomers') {
                    // console.log("Loading more stale customers...");
                    const allCustomers = currentData.staleCustomers ?? [];
                    renderStaleCustomersTable(allCustomers); // Render all
                    button.remove(); // Remove the button
                } else if (buttonId === 'loadMoreEvaluations') {
                    // console.log("Loading more evaluations...");
                    const allEvals = currentData.individualEvaluations ?? [];
                    renderIndividualEvaluationsTable(allEvals);
                    button.remove();
                } else if (buttonId === 'loadMoreFeedback') {
                    // console.log("Loading more feedback...");
                    const allFeedback = currentData.individualEvaluations ?? []; // Feedback comes from evaluations data
                    renderAllFeedbackTable(allFeedback);
                    button.remove();
                }
             } catch (loadMoreError) {
                 console.error(`Error handling Load More button (${buttonId}):`, loadMoreError);
                 showToast('เกิดข้อผิดพลาดในการโหลดข้อมูลเพิ่มเติม', 'danger');
             }
        });
        // console.log("Dashboard Initialized."); // Debug log added
    };

    // --- Start Execution ---
    initialize();
});
</script>
</body>
</html>

