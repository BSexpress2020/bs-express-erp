<?php
// pages/marketing_scorecard.php
require_once __DIR__ . '/../includes/functions.php';

// *** START: TOAST NOTIFICATION ***
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$toast_notification = null;
if (isset($_SESSION['toast_message'])) {
    $toast_notification = [
        'message' => $_SESSION['toast_message'],
        'type' => $_SESSION['toast_type'] ?? 'info'
    ];
    unset($_SESSION['toast_message']);
    unset($_SESSION['toast_type']);
}
// *** END: TOAST NOTIFICATION ***

requireLogin();
$page_title = "Marketing Content Scorecard (สรุปผลลัพธ์)";
$currentUser = getCurrentUser();

// --- FETCH DISTINCT OWNERS FOR FILTER ---
$distinct_owners = [];
try {
    // พยายามดึงตัวแปร connection จาก global scope (รองรับทั้ง $pdo และ $conn)
    global $pdo, $conn;
    $db = isset($pdo) ? $pdo : (isset($conn) ? $conn : null);

    if ($db) {
        // ตรวจสอบว่าเป็น PDO หรือ MySQLi
        if ($db instanceof PDO) {
            $stmt_owner = $db->prepare("SELECT DISTINCT responsible_person FROM marketing_contents WHERE responsible_person IS NOT NULL AND responsible_person != '' ORDER BY responsible_person ASC");
            $stmt_owner->execute();
            $distinct_owners = $stmt_owner->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($db instanceof mysqli) {
            $result = $db->query("SELECT DISTINCT responsible_person FROM marketing_contents WHERE responsible_person IS NOT NULL AND responsible_person != '' ORDER BY responsible_person ASC");
            if ($result) {
                while ($row = $result->fetch_row()) {
                    $distinct_owners[] = $row[0];
                }
            }
        }
    }
} catch (Exception $e) {
    // Fail silently usually, or log error
}
?>
<html lang="th">
<head>
    <meta charset="utf-8">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
    <style>
        body { background-color: #f8f9fa; } 
        
        /* KPI Cards */
        .kpi-card { transition: transform 0.2s; border: none; box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.075); }
        .kpi-card:hover { transform: translateY(-3px); box-shadow: 0 0.5rem 1rem rgba(0,0,0,0.15); }
        .kpi-icon-box { width: 48px; height: 48px; display: flex; align-items: center; justify-content: center; border-radius: 12px; font-size: 1.5rem; }
        
        /* --- NEW TABLE STYLING --- */
        .target-table th { 
            vertical-align: middle; 
            font-size: 0.85rem; 
            font-weight: 600;
            text-transform: uppercase; 
            background-color: #f1f3f5; 
            color: #495057;
            border-bottom: 2px solid #dee2e6;
            padding: 12px 16px;
        }
        
        .target-table td { 
            vertical-align: middle; 
            font-size: 0.95rem; 
            padding: 12px 16px;
            border-bottom: 1px solid #f1f3f5;
        }

        .target-table tr.platform-group-separator td {
            border-bottom: 3px solid #ced4da !important; 
        }

        .platform-group-cell {
            background-color: #fff;
            border-right: 1px solid #f1f3f5;
            vertical-align: top !important; 
            padding-top: 20px !important;
        }

        .platform-icon-wrapper { 
            width: 42px; height: 42px; 
            border-radius: 12px; 
            display: inline-flex; 
            align-items: center; justify-content: center; 
            margin-right: 12px; 
            background-color: #f8f9fa;
            font-size: 1.25rem;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        
        /* Values */
        .metric-label { font-weight: 500; color: #555; }
        .val-target { color: #adb5bd; font-family: 'Segoe UI', sans-serif; cursor: help; } 
        .val-actual { color: #212529; font-weight: 700; font-family: 'Segoe UI', sans-serif; font-size: 1.05rem; }
        
        /* Progress Bars */
        .progress-wrapper {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .progress-custom { 
            height: 8px; 
            flex-grow: 1;
            background: #e9ecef; 
            border-radius: 4px; 
            overflow: hidden;
        }
        .progress-bar-custom { height: 100%; border-radius: 4px; transition: width 1s ease; }
        .pct-label { font-size: 0.85rem; font-weight: 700; min-width: 45px; text-align: right; }

        .filter-box { background: white; border-radius: 0.75rem; padding: 1.25rem; box-shadow: 0 0.125rem 0.25rem rgba(0,0,0,0.05); }

        /* Colors */
        .color-fb { color: #1877F2; } .bg-fb-light { background-color: rgba(24, 119, 242, 0.1); color: #1877F2; }
        .color-tk { color: #000000; } .bg-tk-light { background-color: rgba(0, 0, 0, 0.1); color: #000; }
        .color-ig { color: #C13584; } .bg-ig-light { background-color: rgba(193, 53, 132, 0.1); color: #C13584; }
        .color-reels { color: #E1306C; } .bg-reels-light { background-color: rgba(225, 48, 108, 0.1); color: #E1306C; }
        .color-yt { color: #FF0000; } .bg-yt-light { background-color: rgba(255, 0, 0, 0.1); color: #FF0000; }
        .color-line { color: #00B900; } .bg-line-light { background-color: rgba(0, 185, 0, 0.1); color: #00B900; }

        .pct-high { color: #198754; } .bar-high { background-color: #198754; }
        .pct-med { color: #ffc107; } .bar-med { background-color: #ffc107; }
        .pct-low { color: #dc3545; } .bar-low { background-color: #dc3545; }

        .skeleton { animation: skeleton-loading 1s linear infinite alternate; }
        @keyframes skeleton-loading { 0% { background-color: #e9ecef; } 100% { background-color: #f8f9fa; } }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/_navbar.php'; ?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-4 border-bottom">
        <div>
            <h1 class="h2 mb-1"><i class="fas fa-chart-line text-primary me-2"></i>Marketing Scorecard</h1>
            <p class="text-muted small mb-0">ติดตามผลลัพธ์และประสิทธิภาพคอนเทนต์เทียบกับเป้าหมาย</p>
        </div>
        <div class="btn-toolbar mb-2 mb-md-0">
            <button type="button" class="btn btn-outline-primary btn-sm me-2" id="btnOpenTargetModal">
                <i class="fas fa-bullseye"></i> ตั้งเป้าหมาย
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm me-2" id="exportBtn">
                <i class="fas fa-file-excel"></i> Export CSV
            </button>
            <a href="marketing_content.php" class="btn btn-primary btn-sm shadow-sm">
                <i class="fas fa-edit"></i> จัดการข้อมูล
            </a>
        </div>
    </div>

    <div class="filter-box mb-4">
        <form id="scorecardFilterForm">
            <div class="row g-2 align-items-end">
                <div class="col-lg-3 col-md-12">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label fw-bold mb-0 text-secondary small">ช่วงเวลา (Data Date Range)</label>
                        <div class="btn-group" role="group">
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 date-preset" data-range="today" style="font-size: 0.75rem;">วันนี้</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 date-preset" data-range="week" style="font-size: 0.75rem;">7 วัน</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2 date-preset" data-range="month" style="font-size: 0.75rem;">30 วัน</button>
                        </div>
                    </div>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="far fa-calendar-alt text-muted"></i></span>
                        <input type="text" id="dateFrom" name="date_from" class="form-control" placeholder="วว/ดด/ปปปป">
                        <span class="input-group-text bg-light border-start-0 border-end-0">ถึง</span>
                        <input type="text" id="dateTo" name="date_to" class="form-control" placeholder="วว/ดด/ปปปป">
                    </div>
                </div>
                
                <div class="col-lg-2 col-md-3">
                    <label class="form-label fw-bold mb-1 text-secondary small">ใช้เป้าหมายเดือน</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="fas fa-bullseye text-danger"></i></span>
                        <input type="month" id="filterTargetMonth" name="filter_target_month" class="form-control bg-white text-dark fw-bold">
                    </div>
                </div>

                <div class="col-lg-2 col-md-3">
                    <label class="form-label fw-bold mb-1 text-secondary small">แพลตฟอร์ม</label>
                    <select class="form-select form-select-sm" id="platformFilter" name="platform">
                        <option value="">ทุกแพลตฟอร์ม (All)</option>
                        <option value="Facebook">Facebook</option>
                        <option value="TikTok">TikTok</option>
                        <option value="Reels">Reels</option>
                        <option value="Instagram">Instagram</option>
                        <option value="YouTube">YouTube</option>
                        <option value="Line">Line OA</option>
                    </select>
                </div>

                <div class="col-lg-3 col-md-3">
                    <label class="form-label fw-bold mb-1 text-secondary small">ผู้รับผิดชอบ (Owner)</label>
                    <select class="form-select form-select-sm" id="ownerFilter" name="responsible_person">
                        <option value="">ทุกคน (All Owners)</option>
                        <?php foreach($distinct_owners as $owner): ?>
                            <option value="<?php echo htmlspecialchars($owner); ?>"><?php echo htmlspecialchars($owner); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-lg-2 col-md-3">
                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fas fa-search me-1"></i> อัปเดตข้อมูล</button>
                </div>
            </div>
        </form>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-3 col-md-6">
            <div class="card kpi-card h-100 border-start border-4 border-primary">
                <div class="card-body d-flex align-items-center">
                    <div class="kpi-icon-box bg-primary bg-opacity-10 text-primary me-3"><i class="fas fa-eye"></i></div>
                    <div>
                        <div class="text-uppercase fw-bold text-muted small ls-1">Total Views</div>
                        <h3 class="mb-0 fw-bold text-dark" id="sumViews">-</h3>
                        <small class="text-muted">ยอดวิวรวมทั้งหมด</small>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card kpi-card h-100 border-start border-4 border-success">
                <div class="card-body d-flex align-items-center">
                    <div class="kpi-icon-box bg-success bg-opacity-10 text-success me-3"><i class="fas fa-heart"></i></div>
                    <div>
                        <div class="text-uppercase fw-bold text-muted small ls-1">Engagement</div>
                        <h3 class="mb-0 fw-bold text-dark" id="sumEngage">-</h3>
                        <small class="text-muted">Like+Comment+Share</small>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card kpi-card h-100 border-start border-4 border-info">
                <div class="card-body d-flex align-items-center">
                    <div class="kpi-icon-box bg-info bg-opacity-10 text-info me-3"><i class="fas fa-percent"></i></div>
                    <div>
                        <div class="text-uppercase fw-bold text-muted small ls-1">Avg. ER Rate</div>
                        <h3 class="mb-0 fw-bold text-dark" id="avgER">-</h3>
                        <small class="text-muted">อัตราส่วน Engagement/View</small>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card kpi-card h-100 border-start border-4 border-warning">
                <div class="card-body d-flex align-items-center">
                    <div class="kpi-icon-box bg-warning bg-opacity-10 text-warning me-3"><i class="fas fa-trophy"></i></div>
                    <div>
                        <div class="text-uppercase fw-bold text-muted small ls-1">Overall Target</div>
                        <h3 class="mb-0 fw-bold text-dark" id="overallTarget">-</h3>
                        <small class="text-muted">ความสำเร็จภาพรวม</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-12">
            <div class="card shadow-sm h-100 border-0">
                <div class="card-header bg-white py-3 border-bottom-0 d-flex align-items-center">
                    <h5 class="mb-0 fw-bold text-secondary"><i class="fas fa-tasks me-2"></i> ผลการดำเนินงานเทียบเป้าหมาย (Target vs Actual)</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 target-table align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 20%; text-align: left;">Platform</th>
                                    <th style="width: 25%; text-align: left;">Metric</th>
                                    <th style="width: 15%; text-align: right;">Target <span id="targetHeaderMonth" class="text-primary small fw-normal"></span></th>
                                    <th style="width: 15%; text-align: right;">Actual (ทำได้)</th>
                                    <th style="width: 25%; text-align: left; padding-left: 1.5rem;">Achievement (%)</th>
                                </tr>
                            </thead>
                            <tbody id="targetAchievementBody">
                                </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold text-secondary"><i class="fas fa-chart-bar me-2"></i>แนวโน้มผลลัพธ์รายวัน (Daily Trend)</h6>
                </div>
                <div class="card-body">
                    <div style="height: 320px; position: relative;">
                        <canvas id="performanceChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0 fw-bold text-secondary"><i class="fas fa-chart-pie me-2"></i>สัดส่วนยอดวิว (Views Share)</h6>
                </div>
                <div class="card-body d-flex align-items-center justify-content-center">
                    <div style="height: 280px; width: 100%; position: relative;">
                        <canvas id="shareChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-5">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fw-bold text-secondary"><i class="fas fa-list me-2"></i>รายละเอียดรายโพสต์ (Detailed Data)</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-striped mb-0" id="detailTable" style="font-size: 0.9rem;">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Platform / Content</th>
                            <th>Owner</th>
                            <th class="text-end">Views</th>
                            <th class="text-end">Engage</th>
                            <th class="text-end">Likes</th>
                            <th class="text-end">Comments</th>
                            <th class="text-end">Saves</th>
                            <th class="text-end">Shares</th>
                            <th class="text-end">% ER</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="targetModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <form id="targetForm">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-bullseye me-2"></i>ตั้งค่าเป้าหมายรายเดือน (Target Settings)</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body bg-light">
                    <div class="sticky-top bg-white p-3 rounded shadow-sm mb-3 border" style="top: -16px; z-index: 1020;">
                        <div class="d-flex flex-column flex-sm-row align-items-center justify-content-between gap-2">
                            <div class="d-flex align-items-center bg-light rounded p-1">
                                <button type="button" class="btn btn-sm btn-outline-secondary border-0" id="btnPrevMonth" title="เดือนก่อนหน้า"><i class="fas fa-chevron-left"></i></button>
                                <input type="month" id="targetMonthPicker" name="target_month" class="form-control form-control-sm border-0 bg-light text-center fw-bold mx-1" style="width: 140px;" required>
                                <button type="button" class="btn btn-sm btn-outline-secondary border-0" id="btnNextMonth" title="เดือนถัดไป"><i class="fas fa-chevron-right"></i></button>
                            </div>
                            <button type="button" class="btn btn-sm btn-outline-info" id="btnCopyPrevTargets"><i class="fas fa-copy me-1"></i> คัดลอกเป้าจากเดือนที่แล้ว</button>
                        </div>
                        <div class="text-center mt-2">
                            <span class="badge bg-warning text-dark fw-normal"><i class="fas fa-info-circle"></i> กำลังตั้งค่าของเดือน: <span id="displayMonthName" class="fw-bold">...</span></span>
                        </div>
                    </div>
                    
                    <ul class="nav nav-pills mb-3 nav-fill bg-white p-1 rounded shadow-sm border" id="targetTabs" role="tablist">
                        <li class="nav-item"><button class="nav-link active btn-sm" data-bs-toggle="tab" data-bs-target="#target-all" type="button">รวม (Summary)</button></li>
                        <li class="nav-item"><button class="nav-link btn-sm text-primary" data-bs-toggle="tab" data-bs-target="#target-fb" type="button"><i class="fab fa-facebook"></i> FB</button></li>
                        <li class="nav-item"><button class="nav-link btn-sm text-dark" data-bs-toggle="tab" data-bs-target="#target-tk" type="button"><i class="fab fa-tiktok"></i> TikTok</button></li>
                        <li class="nav-item"><button class="nav-link btn-sm text-danger" style="color: #E1306C !important;" data-bs-toggle="tab" data-bs-target="#target-reels" type="button"><i class="fas fa-film"></i> Reels</button></li>
                        <li class="nav-item"><button class="nav-link btn-sm text-danger" data-bs-toggle="tab" data-bs-target="#target-ig" type="button"><i class="fab fa-instagram"></i> IG</button></li>
                        <li class="nav-item"><button class="nav-link btn-sm text-danger" data-bs-toggle="tab" data-bs-target="#target-yt" type="button"><i class="fab fa-youtube"></i> YT</button></li>
                        <li class="nav-item"><button class="nav-link btn-sm text-success" data-bs-toggle="tab" data-bs-target="#target-line" type="button"><i class="fab fa-line"></i> Line</button></li>
                    </ul>

                    <div class="tab-content p-3 bg-white rounded shadow-sm border" id="targetTabContent">
                        <div class="tab-pane fade show active" id="target-all">
                            <div class="text-center text-muted small mb-3">ผลรวมเป้าหมายจากทุกแพลตฟอร์ม (Auto-calculated)</div>
                            <?php renderTargetInputs('', true); ?>
                        </div>
                        <div class="tab-pane fade" id="target-fb"><?php renderTargetInputs('facebook_'); ?></div>
                        <div class="tab-pane fade" id="target-tk"><?php renderTargetInputs('tiktok_'); ?></div>
                        <div class="tab-pane fade" id="target-reels"><?php renderTargetInputs('reels_'); ?></div>
                        <div class="tab-pane fade" id="target-ig"><?php renderTargetInputs('instagram_'); ?></div>
                        <div class="tab-pane fade" id="target-yt"><?php renderTargetInputs('youtube_'); ?></div>
                        <div class="tab-pane fade" id="target-line"><?php renderTargetInputs('line_'); ?></div>
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-1"></i> บันทึกเป้าหมาย</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
function renderTargetInputs($prefix, $readonly = false) {
    $attr = $readonly ? 'readonly class="form-control bg-light target-input-summary fw-bold text-end"' : 'class="form-control target-input text-end"';
    $dataAttr = $readonly ? '' : 'data-platform="' . str_replace('_', '', $prefix) . '"';
    ?>
    <div class="row g-3">
        <div class="col-md-4">
            <label class="form-label small fw-bold text-secondary mb-1">ยอดคนดู (Views)</label>
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light"><i class="fas fa-eye text-muted"></i></span>
                <input type="number" <?php echo $attr; ?> name="<?php echo $prefix; ?>views" data-key="<?php echo $prefix; ?>views" <?php echo $dataAttr; ?> data-metric="views" value="">
            </div>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-bold text-secondary mb-1">ผู้ติดตาม (Followers)</label>
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light"><i class="fas fa-user-plus text-muted"></i></span>
                <input type="number" <?php echo $attr; ?> name="<?php echo $prefix; ?>followers" data-key="<?php echo $prefix; ?>followers" <?php echo $dataAttr; ?> data-metric="followers" value="">
            </div>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-bold text-secondary mb-1">กดไลค์ (Likes)</label>
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light"><i class="fas fa-thumbs-up text-muted"></i></span>
                <input type="number" <?php echo $attr; ?> name="<?php echo $prefix; ?>likes" data-key="<?php echo $prefix; ?>likes" <?php echo $dataAttr; ?> data-metric="likes" value="">
            </div>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-bold text-secondary mb-1">คอมเมนต์ (Comments)</label>
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light"><i class="fas fa-comment text-muted"></i></span>
                <input type="number" <?php echo $attr; ?> name="<?php echo $prefix; ?>comments" data-key="<?php echo $prefix; ?>comments" <?php echo $dataAttr; ?> data-metric="comments" value="">
            </div>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-bold text-secondary mb-1">กดบันทึก (Saves)</label>
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light"><i class="fas fa-bookmark text-muted"></i></span>
                <input type="number" <?php echo $attr; ?> name="<?php echo $prefix; ?>saves" data-key="<?php echo $prefix; ?>saves" <?php echo $dataAttr; ?> data-metric="saves" value="">
            </div>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-bold text-secondary mb-1">แชร์ (Shares)</label>
            <div class="input-group input-group-sm">
                <span class="input-group-text bg-light"><i class="fas fa-share text-muted"></i></span>
                <input type="number" <?php echo $attr; ?> name="<?php echo $prefix; ?>shares" data-key="<?php echo $prefix; ?>shares" <?php echo $dataAttr; ?> data-metric="shares" value="">
            </div>
        </div>
    </div>
    <?php
}
?>

<?php include __DIR__ . '/../includes/_footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script src="https://npmcdn.com/flatpickr/dist/l10n/th.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const API_URLS = {
        DATA: '../api/marketing_scorecard_data.php',
        TARGETS_SAVE: '../api/marketing_targets_save.php',
        TARGETS_GET: '../api/marketing_targets_get.php'
    };

    const elements = {
        dateFrom: document.getElementById('dateFrom'),
        dateTo: document.getElementById('dateTo'),
        platformFilter: document.getElementById('platformFilter'),
        ownerFilter: document.getElementById('ownerFilter'),
        filterTargetMonth: document.getElementById('filterTargetMonth'), 
        form: document.getElementById('scorecardFilterForm'),
        targetBody: document.getElementById('targetAchievementBody'),
        tableBody: document.getElementById('tableBody'),
        chartCanvas: document.getElementById('performanceChart'),
        shareCanvas: document.getElementById('shareChart'),
        targetModal: new bootstrap.Modal(document.getElementById('targetModal')),
        targetForm: document.getElementById('targetForm'),
        targetMonthPicker: document.getElementById('targetMonthPicker'),
        btnOpenTargetModal: document.getElementById('btnOpenTargetModal'),
        btnPrevMonth: document.getElementById('btnPrevMonth'),
        btnNextMonth: document.getElementById('btnNextMonth'),
        btnCopyPrevTargets: document.getElementById('btnCopyPrevTargets'),
        displayMonthName: document.getElementById('displayMonthName'),
        targetHeaderMonth: document.getElementById('targetHeaderMonth'), 
        targetInputs: document.querySelectorAll('.target-input'),
        exportBtn: document.getElementById('exportBtn'),
        kpiViews: document.getElementById('sumViews'),
        kpiEngage: document.getElementById('sumEngage'),
        kpiER: document.getElementById('avgER'),
        kpiTarget: document.getElementById('overallTarget')
    };
    
    // Global data storage for export
    let currentData = [];

    const fpConfig = { locale: "th", dateFormat: "Y-m-d", altInput: true, altFormat: "d/m/Y", allowInput: true };
    const dateFromPicker = flatpickr("#dateFrom", fpConfig);
    const dateToPicker = flatpickr("#dateTo", fpConfig);

    let performanceChart = null;
    let shareChart = null;
    let allTargets = {}; 

    const formatNumber = (num) => new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(num);
    const formatDate = (dateStr) => {
        if(!dateStr) return '-';
        const d = new Date(dateStr);
        return d.toLocaleDateString('th-TH', { day: '2-digit', month: '2-digit', year: '2-digit' });
    };
    
    const formatThaiMonth = (yyyy_mm) => {
        if(!yyyy_mm) return '';
        const [y, m] = yyyy_mm.split('-');
        const date = new Date(y, m - 1);
        return date.toLocaleDateString('th-TH', { month: 'long', year: 'numeric' });
    };

    const getPlatformConfig = (platform) => {
        const config = {
            'Facebook': { icon: 'fab fa-facebook-f', color: '#1877F2', bg: 'rgba(24, 119, 242, 0.1)' },
            'TikTok': { icon: 'fab fa-tiktok', color: '#000000', bg: 'rgba(0,0,0,0.1)' },
            'Reels': { icon: 'fas fa-film', color: '#E1306C', bg: 'rgba(225, 48, 108, 0.1)' },
            'Instagram': { icon: 'fab fa-instagram', color: '#C13584', bg: 'rgba(193, 53, 132, 0.1)' },
            'YouTube': { icon: 'fab fa-youtube', color: '#FF0000', bg: 'rgba(255, 0, 0, 0.1)' },
            'Line': { icon: 'fab fa-line', color: '#00B900', bg: 'rgba(0, 185, 0, 0.1)' }
        };
        return config[platform] || { icon: 'fas fa-globe', color: '#6c757d', bg: '#f8f9fa' };
    };

    const showSkeletonLoading = () => {
        let targetSkel = '';
        for(let i=0; i<4; i++) {
            targetSkel += `
            <tr class="placeholder-glow">
                <td><div class="d-flex align-items-center"><span class="placeholder rounded-circle me-2" style="width:30px; height:30px;"></span><span class="placeholder col-6"></span></div></td>
                <td><span class="placeholder col-8"></span></td>
                <td><span class="placeholder col-12"></span></td>
                <td><span class="placeholder col-12"></span></td>
                <td><span class="placeholder col-10"></span></td>
            </tr>`;
        }
        elements.targetBody.innerHTML = targetSkel;

        let detailSkel = '';
        for(let i=0; i<5; i++) {
            detailSkel += `
            <tr class="placeholder-glow">
                <td><span class="placeholder col-8"></span></td>
                <td><span class="placeholder col-10"></span></td>
                <td><span class="placeholder col-6"></span></td>
                <td><span class="placeholder col-12"></span></td>
                <td><span class="placeholder col-12"></span></td>
                <td><span class="placeholder col-12"></span></td>
                <td><span class="placeholder col-12"></span></td>
                <td><span class="placeholder col-12"></span></td>
                <td><span class="placeholder col-12"></span></td>
                <td><span class="placeholder col-12"></span></td>
            </tr>`;
        }
        elements.tableBody.innerHTML = detailSkel;
    };

    const apiCall = async (url, options = {}) => {
        const res = await fetch(url, options);
        if(!res.ok) throw new Error(`HTTP ${res.status}`);
        return await res.json();
    };

    // --- TARGETS ---
    const calculateModalTotals = () => {
        ['views', 'followers', 'likes', 'comments', 'saves', 'shares'].forEach(metric => {
            let sum = 0;
            let hasValue = false;
            ['facebook', 'tiktok', 'reels', 'instagram', 'youtube', 'line'].forEach(pf => {
                const input = document.querySelector(`input[name="${pf}_${metric}"]`);
                if (input && input.value !== '') {
                    sum += (parseFloat(input.value) || 0);
                    hasValue = true;
                }
            });
            const summaryInput = document.querySelector(`input[name="${metric}"]`);
            if (summaryInput) summaryInput.value = hasValue ? sum : ''; 
        });
    };

    const resetTargetInputs = () => {
        elements.targetInputs.forEach(input => input.value = '');
        calculateModalTotals();
    };

    const loadTargets = async (specificMonth = null) => {
        try {
            let targetMonthStr = '';

            if (specificMonth) {
                targetMonthStr = specificMonth;
            } else if (elements.filterTargetMonth && elements.filterTargetMonth.value) {
                targetMonthStr = elements.filterTargetMonth.value;
            } else {
                const now = new Date();
                targetMonthStr = now.toISOString().slice(0, 7);
                if(elements.filterTargetMonth) elements.filterTargetMonth.value = targetMonthStr;
            }

            console.log(`Loading targets for: ${targetMonthStr}`);
            const monthQuery = `?month=${targetMonthStr}&t=${Date.now()}`;

            if(elements.targetHeaderMonth) elements.targetHeaderMonth.textContent = `(เป้า ${formatThaiMonth(targetMonthStr)})`;

            if(specificMonth || (elements.targetModal._isShown && elements.targetMonthPicker.value)) {
                resetTargetInputs();
                if(elements.displayMonthName) elements.displayMonthName.textContent = formatThaiMonth(targetMonthStr);
            }

            if(!specificMonth) {
                allTargets = {}; 
            }

            const res = await apiCall(`${API_URLS.TARGETS_GET}${monthQuery}`);
            if(res.success) {
                const fetchedTargets = res.data || {};
                
                if(!specificMonth) {
                    allTargets = fetchedTargets;
                } 
                
                if(elements.targetMonthPicker && elements.targetMonthPicker.value === targetMonthStr) {
                    elements.targetInputs.forEach(input => {
                        const key = input.dataset.key;
                        input.value = (fetchedTargets[key] !== undefined && fetchedTargets[key] !== null) ? fetchedTargets[key] : '';
                    });
                    calculateModalTotals();
                }
            }
        } catch(e) { console.error("Failed to load targets", e); }
    };

    const getTargetForPlatform = (metric, platform) => {
        let key = (platform === 'Line' || platform === 'Line OA') ? 'line' : platform.toLowerCase();
        key += '_' + metric;
        return parseFloat(allTargets[key]) || 0;
    };

    // --- MODAL & MONTH NAV LOGIC ---
    const changeTargetMonth = (offset) => {
        const currentVal = elements.targetMonthPicker.value;
        if(!currentVal) return;
        
        const [y, m] = currentVal.split('-').map(Number);
        const date = new Date(y, m - 1 + offset, 1); 
        
        const newY = date.getFullYear();
        const newM = String(date.getMonth() + 1).padStart(2, '0');
        const newStr = `${newY}-${newM}`;
        
        elements.targetMonthPicker.value = newStr;
        loadTargets(newStr);
    };

    const copyPrevMonthTargets = async () => {
        const currentVal = elements.targetMonthPicker.value;
        if(!currentVal) return;
        
        const [y, m] = currentVal.split('-').map(Number);
        const prevDate = new Date(y, m - 2, 1);
        const prevY = prevDate.getFullYear();
        const prevM = String(prevDate.getMonth() + 1).padStart(2, '0');
        const prevMonthStr = `${prevY}-${prevM}`;

        if(!confirm(`ต้องการคัดลอกเป้าหมายจากเดือน ${formatThaiMonth(prevMonthStr)} มาใส่เดือนนี้ใช่ไหม?`)) return;

        try {
            const res = await apiCall(`${API_URLS.TARGETS_GET}?month=${prevMonthStr}&t=${Date.now()}`);
            if(res.success && res.data && Object.keys(res.data).length > 0) {
                let copiedCount = 0;
                elements.targetInputs.forEach(input => {
                    const key = input.dataset.key;
                    if(res.data[key] !== undefined) {
                        input.value = res.data[key];
                        copiedCount++;
                    } else {
                        input.value = ''; 
                    }
                });
                calculateModalTotals();
                alert(`คัดลอกข้อมูลเรียบร้อย (${copiedCount} รายการ)`);
            } else {
                alert('ไม่พบข้อมูลเป้าหมายของเดือนที่แล้ว');
            }
        } catch(e) {
            console.error(e);
            alert('เกิดข้อผิดพลาดในการดึงข้อมูล');
        }
    };

    // --- LOAD DATA ---
    const loadData = async () => {
        showSkeletonLoading();
        await loadTargets(); 

        const params = new URLSearchParams(new FormData(elements.form));
        try {
            const res = await apiCall(`${API_URLS.DATA}?${params.toString()}`);
            if(res.success) {
                let data = res.data || [];
                
                // *** Client-side filtering for Owner (Fallback) ***
                // กรองข้อมูลที่ฝั่ง Client ซ้ำอีกครั้ง
                const selectedOwner = elements.ownerFilter.value;
                if(selectedOwner) {
                    data = data.filter(row => {
                        // ตรวจสอบว่ามี field นี้หรือไม่ และเปรียบเทียบแบบ Trim spaces
                        const rowOwner = row.responsible_person ? String(row.responsible_person).trim() : '';
                        const filterOwner = selectedOwner.trim();
                        return rowOwner === filterOwner;
                    });
                }

                currentData = data; // Store for export
                
                const dateFromStr = elements.dateFrom.value;
                const dateToStr = elements.dateTo.value;
                let daysDiff = 30;
                if (dateFromStr && dateToStr) {
                    const d1 = new Date(dateFromStr);
                    const d2 = new Date(dateToStr);
                    daysDiff = Math.ceil(Math.abs(d2 - d1) / (1000 * 60 * 60 * 24)) + 1; 
                }
                
                updateKPIs(data, daysDiff);
                renderTargetTable(data, daysDiff);
                renderDetailTable(data);
                renderCharts(data);
            }
        } catch(e) { 
            console.error(e); 
            elements.targetBody.innerHTML = '<tr><td colspan="5" class="text-center text-danger">เกิดข้อผิดพลาดในการโหลดข้อมูล</td></tr>';
        }
    };

    const updateKPIs = (data, daysDiff) => {
        let sumViews = 0;
        let sumEngage = 0;
        
        let totalTargetViews = 0;
        const ratio = daysDiff / 30;

        data.forEach(r => {
            sumViews += parseInt(r.views) || 0;
            sumEngage += (parseInt(r.likes)||0) + (parseInt(r.comments)||0) + (parseInt(r.shares)||0) + (parseInt(r.saves)||0);
        });

        // Filter target by platform if selected, otherwise sum all
        const selectedPlatform = elements.platformFilter.value;
        if(selectedPlatform) {
            totalTargetViews = getTargetForPlatform('views', selectedPlatform) * ratio;
        } else {
             let allViewsTarget = 0;
             ['facebook_views', 'tiktok_views', 'reels_views', 'instagram_views', 'youtube_views', 'line_views'].forEach(k => {
                 allViewsTarget += (parseFloat(allTargets[k]) || 0);
             });
             totalTargetViews = allViewsTarget * ratio;
        }

        // Note: Owner filter doesn't affect target because targets are platform-based, not owner-based. 
        // We compare filtered actuals vs full platform targets (or ratio'd). 
        // This is standard unless targets are also assigned by owner (which isn't in the schema currently).

        const avgER = sumViews > 0 ? (sumEngage / sumViews) * 100 : 0;
        const targetPct = totalTargetViews > 0 ? (sumViews / totalTargetViews) * 100 : 0;

        animateValue(elements.kpiViews, sumViews);
        animateValue(elements.kpiEngage, sumEngage);
        elements.kpiER.innerHTML = avgER.toFixed(2) + '%';
        elements.kpiTarget.innerHTML = targetPct.toFixed(1) + '%';
        elements.kpiTarget.className = `mb-0 fw-bold ${targetPct >= 100 ? 'text-success' : (targetPct >= 80 ? 'text-warning' : 'text-danger')}`;
    };

    const animateValue = (obj, end, duration = 1000) => {
        let startTimestamp = null;
        const step = (timestamp) => {
            if (!startTimestamp) startTimestamp = timestamp;
            const progress = Math.min((timestamp - startTimestamp) / duration, 1);
            const value = Math.floor(progress * end);
            obj.innerHTML = formatNumber(value);
            if (progress < 1) window.requestAnimationFrame(step);
        };
        window.requestAnimationFrame(step);
    };

    const renderTargetTable = (data, daysDiff) => {
        const platforms = {};
        const displayList = ['Facebook', 'TikTok', 'Reels', 'Instagram', 'YouTube', 'Line'];
        const metrics = [
            { key: 'views', label: 'Views (ยอดวิว)' },
            { key: 'followers', label: 'Followers (ติดตาม)' },
            { key: 'likes', label: 'Likes (ถูกใจ)' },
            { key: 'comments', label: 'Comments (ความคิดเห็น)' },
            { key: 'saves', label: 'Saves (บันทึก)' },
            { key: 'shares', label: 'Shares (แชร์)' }
        ];

        displayList.forEach(p => { platforms[p] = { views:0, followers:0, likes:0, comments:0, saves:0, shares:0 }; });

        data.forEach(r => {
            let p = r.platform;
            if(p.includes('Line')) p = 'Line';
            if (!platforms[p]) platforms[p] = { views:0, followers:0, likes:0, comments:0, saves:0, shares:0 };
            
            platforms[p].views += parseInt(r.views)||0;
            platforms[p].followers += parseInt(r.followers)||0;
            platforms[p].likes += parseInt(r.likes)||0;
            platforms[p].comments += parseInt(r.comments)||0;
            platforms[p].shares += parseInt(r.shares)||0;
            platforms[p].saves += parseInt(r.saves)||0;
        });

        const ratio = daysDiff / 30;
        const selectedPlatform = elements.platformFilter.value;
        let html = '';

        displayList.forEach(p => {
            if (selectedPlatform && selectedPlatform !== p && !(selectedPlatform === 'Line OA' && p === 'Line')) return;

            const stats = platforms[p];
            const pConfig = getPlatformConfig(p);
            
            metrics.forEach((m, index) => {
                const rawTarget = getTargetForPlatform(m.key, p); 
                const target = Math.ceil(rawTarget * ratio);
                const actual = stats[m.key];
                const pct = target > 0 ? (actual / target) * 100 : 0;
                
                let pctClass = 'pct-low';
                let barColor = '#dc3545';
                if (pct >= 100) { pctClass = 'pct-high'; barColor = '#198754'; }
                else if (pct >= 80) { pctClass = 'pct-med'; barColor = '#ffc107'; }
                
                const separatorClass = (index === metrics.length - 1) ? 'platform-group-separator' : '';

                html += `<tr class="${separatorClass}">`;
                if (index === 0) {
                    html += `<td rowspan="${metrics.length}" class="platform-group-cell">
                                     <div class="d-flex align-items-center">
                                         <div class="platform-icon-wrapper" style="color: ${pConfig.color}; background-color: ${pConfig.bg}">
                                             <i class="${pConfig.icon} platform-icon"></i>
                                         </div>
                                         <span class="fw-bold fs-5 text-dark">${p}</span>
                                     </div>
                                  </td>`;
                }
                html += `<td class="metric-label">${m.label}</td>
                         <td class="text-end val-target pe-3" title="เป้าเต็มทั้งเดือน: ${formatNumber(rawTarget)}">${formatNumber(target)}</td>
                         <td class="text-end val-actual pe-3">${formatNumber(actual)}</td>
                         <td class="ps-4">
                            <div class="progress-wrapper">
                                <div class="progress-custom">
                                    <div class="progress-bar-custom" style="width:${Math.min(pct, 100)}%; background:${barColor}"></div>
                                </div>
                                <span class="pct-label ${pctClass}">${pct.toFixed(0)}%</span>
                            </div>
                         </td>
                         </tr>`;
            });
        });

        if (html === '') html = '<tr><td colspan="5" class="text-center p-5 text-muted">ไม่พบข้อมูลตามตัวกรอง</td></tr>';
        elements.targetBody.innerHTML = html;
    };

    const renderDetailTable = (data) => {
        let html = '';
        data.forEach(row => {
            const engage = (parseInt(row.likes)||0) + (parseInt(row.comments)||0) + (parseInt(row.saves)||0) + (parseInt(row.shares)||0); 
            const er = parseInt(row.views) > 0 ? (engage / row.views) * 100 : 0;
            const pConfig = getPlatformConfig(row.platform);
            
            html += `<tr>
                <td class="text-muted">${formatDate(row.date)}</td>
                <td>
                    <i class="${pConfig.icon} me-1" style="color: ${pConfig.color}"></i> 
                    ${row.content_title || '<span class="text-muted fst-italic">ไม่ระบุชื่อ</span>'}
                </td>
                <td class="small text-muted">${row.responsible_person || '-'}</td>
                <td class="text-end fw-bold">${formatNumber(row.views)}</td>
                <td class="text-end text-success">${formatNumber(engage)}</td>
                <td class="text-end text-muted small">${formatNumber(row.likes)}</td>
                <td class="text-end text-muted small">${formatNumber(row.comments)}</td>
                <td class="text-end text-muted small">${formatNumber(row.saves)}</td>
                <td class="text-end text-muted small">${formatNumber(row.shares)}</td>
                <td class="text-end fw-bold text-primary">${er.toFixed(2)}%</td>
            </tr>`;
        });
        if(data.length === 0) html = '<tr><td colspan="10" class="text-center p-4 text-muted">ไม่มีข้อมูลในช่วงเวลานี้</td></tr>';
        elements.tableBody.innerHTML = html;
    };

    const renderCharts = (data) => {
        if(performanceChart) performanceChart.destroy();
        const ctx = elements.chartCanvas.getContext('2d');
        const grouped = {};
        
        data.forEach(r => {
            const d = r.date.split(' ')[0];
            if(!grouped[d]) grouped[d] = {v:0, l:0};
            grouped[d].v += parseInt(r.views)||0;
            grouped[d].l += parseInt(r.likes)||0;
        });
        
        const labels = Object.keys(grouped).sort();
        performanceChart = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: labels.map(l=>formatDate(l)),
                datasets: [
                    { label: 'Views', data: labels.map(l=>grouped[l].v), backgroundColor: '#0d6efd', borderRadius: 4, barPercentage: 0.6 },
                    { label: 'Likes', data: labels.map(l=>grouped[l].l), backgroundColor: '#198754', borderRadius: 4, barPercentage: 0.6, yAxisID:'y1' }
                ]
            },
            options: { 
                responsive:true, maintainAspectRatio:false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { position: 'top' } },
                scales:{ 
                    y:{ position:'left', beginAtZero: true, grid: { borderDash: [2, 4] } }, 
                    y1:{ position:'right', grid:{ drawOnChartArea:false }, beginAtZero: true } 
                } 
            }
        });

        if(shareChart) shareChart.destroy();
        const ctxShare = elements.shareCanvas.getContext('2d');
        const pfShare = { 'Facebook':0, 'TikTok':0, 'Reels':0, 'Instagram':0, 'YouTube':0, 'Line':0 };
        
        data.forEach(r => {
            let p = r.platform;
            if(p.includes('Line')) p = 'Line';
            if(pfShare[p] !== undefined) pfShare[p] += parseInt(r.views)||0;
        });

        shareChart = new Chart(ctxShare, {
            type: 'doughnut',
            data: {
                labels: Object.keys(pfShare),
                datasets: [{
                    data: Object.values(pfShare),
                    backgroundColor: ['#1877F2', '#000000', '#E1306C', '#C13584', '#FF0000', '#00B900'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                cutout: '70%',
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, padding: 20 } }
                }
            }
        });
    };

    // --- EXPORT TO CSV ---
    const exportToCSV = (data) => {
        if (!data || data.length === 0) {
            alert('ไม่มีข้อมูลสำหรับ Export');
            return;
        }

        const headers = ['Date', 'Platform', 'Content Title', 'Owner', 'Views', 'Likes', 'Comments', 'Saves', 'Shares', '% ER'];
        const csvRows = data.map(row => {
            const engage = (parseInt(row.likes)||0) + (parseInt(row.comments)||0) + (parseInt(row.saves)||0) + (parseInt(row.shares)||0);
            const er = parseInt(row.views) > 0 ? ((engage / row.views) * 100).toFixed(2) : '0.00';
            const cleanTitle = row.content_title ? `"${row.content_title.replace(/"/g, '""')}"` : '""';
            const cleanOwner = row.responsible_person ? `"${row.responsible_person.replace(/"/g, '""')}"` : '""';

            return [
                row.date,
                row.platform,
                cleanTitle,
                cleanOwner,
                row.views,
                row.likes,
                row.comments,
                row.saves,
                row.shares,
                er + '%'
            ].join(',');
        });

        const csvString = [headers.join(','), ...csvRows].join('\n');
        const blob = new Blob(['\uFEFF' + csvString], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.setAttribute('href', url);
        link.setAttribute('download', `marketing_scorecard_${new Date().toISOString().slice(0,10)}.csv`);
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    };

    // --- EVENTS ---
    elements.targetInputs.forEach(input => input.addEventListener('input', calculateModalTotals));

    if(elements.targetMonthPicker) {
        elements.targetMonthPicker.addEventListener('change', function() {
            loadTargets(this.value);
        });
    }
    if(elements.btnPrevMonth) elements.btnPrevMonth.addEventListener('click', () => changeTargetMonth(-1));
    if(elements.btnNextMonth) elements.btnNextMonth.addEventListener('click', () => changeTargetMonth(1));
    if(elements.btnCopyPrevTargets) elements.btnCopyPrevTargets.addEventListener('click', copyPrevMonthTargets);

    if(elements.btnOpenTargetModal) {
        elements.btnOpenTargetModal.addEventListener('click', () => {
             const now = new Date();
             const currentMonth = now.toISOString().slice(0, 7); 
             if(!elements.targetMonthPicker.value) {
                 elements.targetMonthPicker.value = currentMonth;
             }
             loadTargets(elements.targetMonthPicker.value);
             elements.targetModal.show();
        });
    }

    elements.targetForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            const formData = new FormData(elements.targetForm);
            const res = await fetch(API_URLS.TARGETS_SAVE, { method: 'POST', body: formData });
            if((await res.json()).success) {
                elements.targetModal.hide();
                loadData();
            }
        } catch(err) { console.error(err); }
    });

    document.querySelectorAll('.date-preset').forEach(btn => {
        btn.addEventListener('click', (e) => {
            const range = e.target.dataset.range;
            const today = new Date();
            const end = new Date(); 
            let start = new Date();
            
            if (range === 'week') start.setDate(today.getDate() - 6);
            else if (range === 'month') start.setDate(today.getDate() - 29);
            else if (range === 'year') start.setMonth(0, 1);
            
            dateFromPicker.setDate(start);
            dateToPicker.setDate(end);
            loadData();
        });
    });
    
    if(elements.filterTargetMonth) {
        elements.filterTargetMonth.addEventListener('change', loadData);
    }
    
    elements.platformFilter.addEventListener('change', loadData);
    elements.ownerFilter.addEventListener('change', loadData); // Trigger load on owner change
    
    elements.form.addEventListener('submit', (e) => { e.preventDefault(); loadData(); });
    if(elements.exportBtn) elements.exportBtn.addEventListener('click', () => exportToCSV(currentData));

    const today = new Date();
    const start = new Date(); start.setDate(today.getDate() - 29);
    dateFromPicker.setDate(start);
    dateToPicker.setDate(today);
    
    if(elements.filterTargetMonth) {
        elements.filterTargetMonth.value = today.toISOString().slice(0, 7);
    }
    
    loadData();
});
</script>
</body>
</html>