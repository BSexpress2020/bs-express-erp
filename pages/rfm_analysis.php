<?php

date_default_timezone_set('Asia/Bangkok');

require_once __DIR__ . '/../includes/functions.php';

requireLogin();

$currentUser = getCurrentUser();
$analyticsManager = $currentUser['managers']['analytics'];
$user_role = $currentUser['role'];
$page_title = "การวิเคราะห์กลุ่มลูกค้า (RFM Analysis)";

// --- Helper function for Score badges ---
function getScoreBadge($score, $segments = 5) {
    if ($score >= 5) return 'bg-success';
    if ($score == 4) return 'bg-primary';
    if ($score == 3) return 'bg-info';
    if ($score == 2) return 'bg-warning text-dark';
    if ($score <= 1) return 'bg-danger';
    return 'bg-secondary';
}

// --- Helper functions for links (Copied from pickup_jobs.php) ---
function getSortUrl($column, $currentSortBy, $currentSortDir, $filters) {
    $sortDir = ($currentSortBy == $column && $currentSortDir == 'asc') ? 'desc' : 'asc';
    $queryParams = array_merge($filters, ['sort_by' => $column, 'sort_dir' => $sortDir]);
    return '?' . http_build_query($queryParams);
}

function getSortIcon($column, $currentSortBy, $currentSortDir) {
    if ($currentSortBy == $column) {
        return $currentSortDir == 'asc' ? '<i class="fas fa-sort-up ms-1"></i>' : '<i class="fas fa-sort-down ms-1"></i>';
    }
    return '<i class="fas fa-sort text-muted opacity-50 ms-1"></i>';
}

// --- Initialization & Filter Handling ---
$default_start_date = date('Y-m-d', strtotime('-90 days'));
$filters = [
    'start_date' => $_GET['start_date'] ?? $default_start_date,
    'end_date' => $_GET['end_date'] ?? date('Y-m-d'), // Base date for Recency
    'segments' => sanitize($_GET['segments'] ?? 5), // 5 = Quintiles
    'search' => sanitize($_GET['search'] ?? ''),
    'segment_filter' => sanitize($_GET['segment_filter'] ?? 'all'),
    'customer_group' => sanitize($_GET['customer_group'] ?? 'all'), // <-- ADDED
    'sort_by' => sanitize($_GET['sort_by'] ?? 'rfm_score'),
    'sort_dir' => sanitize($_GET['sort_dir'] ?? 'desc'),
    'limit' => sanitize($_GET['limit'] ?? 25),
];

// --- Fetch available customer groups for the filter ---
// MODIFIED: Call the new method on $analyticsManager
// This manager object is already instantiated (line 11) and has the DB connection.
$customerGroups = $analyticsManager->getAvailableCustomerGroups();


// --- Data Fetching ---
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = (int)$filters['limit'];

try {
    $data = $analyticsManager->calculateRFM($filters, $page, $limit);
    $customerData = $data['customers'] ?? [];
    $segmentSummary = $data['segments'] ?? []; // Summary for top cards
    $totalCustomers = $data['total'] ?? 0;
    $totalPages = ($limit > 0 && $totalCustomers > 0) ? ceil($totalCustomers / $limit) : 1;
} catch (Exception $e) {
    $customerData = [];
    $segmentSummary = [];
    $totalCustomers = 0;
    $totalPages = 1;
    $_SESSION['form_error_rfm'] = "เกิดข้อผิดพลาดในการคำนวณ RFM: " . $e->getMessage();
}

$form_error = $_SESSION['form_error_rfm'] ?? '';
unset($_SESSION['form_error_rfm']);

// --- Check if any filter is active ---
$isFilterActive = (
    !empty($filters['search']) ||
    $filters['segment_filter'] !== 'all' ||
    $filters['customer_group'] !== 'all' || // <-- ADDED
    $filters['start_date'] !== $default_start_date ||
    $filters['end_date'] !== date('Y-m-d')
);

// Segment definitions for display cards with descriptions
// --- UPDATED COLORS FOR BETTER READABILITY ---
$display_segments_map = [
    'Cannot Lose Them' => ['icon' => 'fa-users-slash', 'color' => 'danger', 'description' => 'เคยส่งบ่อย แต่หายไปนาน ต้องรีบดึงกลับ!'],
    'Loyal' => ['icon' => 'fa-handshake', 'color' => 'dark', 'description' => 'ลูกค้าประจำที่ใช้บริการสม่ำเสมอ'], // Changed: secondary -> dark
    'Champions' => ['icon' => 'fa-medal', 'color' => 'primary', 'description' => 'ลูกค้าดีที่สุด ส่งล่าสุดและส่งบ่อย'],
    'At Risk' => ['icon' => 'fa-user-times', 'color' => 'warning', 'description' => 'เคยส่งปานกลาง แต่เริ่มห่างหายไป'],
    'Need Attention' => ['icon' => 'fa-exclamation', 'color' => 'info', 'description' => 'ลูกค้าที่ต้องดูแลเป็นพิเศษ เพื่อกระตุ้นให้ส่งเพิ่ม'],
    'Promising' => ['icon' => 'fa-seedling', 'color' => 'success', 'description' => 'เพิ่งเริ่มใช้บริการ และมีแนวโน้มจะส่งบ่อยขึ้น'],
    'Hibernating' => ['icon' => 'fa-bed', 'color' => 'secondary', 'description' => 'ลูกค้าที่หายไปนานมาก อาจจะเลิกใช้แล้ว'], // Changed: dark -> secondary
    'About To Sleep' => ['icon' => 'fa-hourglass-half', 'color' => 'secondary', 'description' => 'ไม่ได้ส่งมาสักพักแล้ว และเคยส่งน้อย'], // Changed: light text-dark -> secondary
    'New Customers' => ['icon' => 'fa-user-tag', 'color' => 'success', 'description' => 'ลูกค้าใหม่ที่เพิ่งเริ่มใช้บริการครั้งแรก'],
];


// Reorder for display in 3x3 grid (top-left to bottom-right)
$ordered_segments_for_display = [
    'Cannot Lose Them', 'Loyal', 'Champions',
    'At Risk', 'Need Attention', 'Promising',
    'Hibernating', 'About To Sleep', 'New Customers'
];

?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        .table-sm th, .table-sm td { padding: 0.5rem; font-size: 0.875rem; vertical-align: middle; }
        .stat-card-title { font-size: 2.25rem; font-weight: bold; }
        .score-badge {
            display: inline-block;
            width: 28px;
            height: 28px;
            font-size: 0.9rem;
            line-height: 28px;
            text-align: center;
            border-radius: 50%;
            color: #fff;
            font-weight: 600;
        }
        .segment-badge { font-size: 0.9rem; }
        .card-header.collapsible-header { cursor: pointer; }
        .card-header.collapsible-header .collapse-icon { transition: transform 0.2s ease-in-out; }
        .card-header.collapsible-header[aria-expanded="false"] .collapse-icon { transform: rotate(-90deg); }
        th.sortable { cursor: pointer; }
        th.sortable a { text-decoration: none; color: inherit; display: block; }
        th.sortable a:hover { color: #0d6efd; }
        .kbd {
            background-color: #f7f7f7; border: 1px solid #ccc; border-radius: 3px;
            box-shadow: 0 1px 0 rgba(0,0,0,0.2); display: inline-block;
            font-size: 0.7em; padding: 2px 5px; margin-left: 5px; color: #666;
        }

        .rfm-grid-container {
            display: grid;
            grid-template-columns: 80px repeat(3, 1fr);
            grid-template-rows: 80px repeat(3, 1fr);
            gap: 15px;
        }
        .rfm-grid-label {
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            text-align: center;
            color: #6c757d;
        }
        .rfm-grid-label-vertical {
            grid-column: 1 / 2;
            writing-mode: vertical-rl;
            text-orientation: mixed;
            transform: rotate(180deg);
            white-space: nowrap;
        }
        .rfm-grid-label-horizontal {
            grid-row: 1 / 2;
        }
        .rfm-grid-empty-corner {
            grid-column: 1 / 2;
            grid-row: 1 / 2;
        }
        .rfm-segment-cell {
            display: flex;
        }
        .rfm-segment-card {
            width: 100%;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .rfm-segment-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px rgba(0,0,0,0.15);
        }
        .rfm-segment-card .card-body {
            padding: 1rem;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <div class="main-content-wrapper">
        <main class="container-fluid mt-4">
            
            <div class="d-flex justify-content-between flex-wrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2"><i class="fas fa-chart-pie"></i> <?php echo htmlspecialchars($page_title); ?></h1>
                <div>
                    <a href="<?php echo BASE_URL; ?>actions/export_rfm.php?<?php echo http_build_query($filters); ?>" class="btn btn-outline-success">
                        <i class="fas fa-file-excel"></i> ส่งออก Excel
                    </a>
                </div>
            </div>

            <?php if (!empty($form_error)): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($form_error); ?>
                </div>
            <?php endif; ?>

            <div class="card mb-3">
                <div class="card-header collapsible-header" data-bs-toggle="collapse" href="#filterCollapse" role="button" aria-expanded="<?php echo $isFilterActive ? 'true' : 'false'; ?>" aria-controls="filterCollapse">
                    <div class="d-flex justify-content-between align-items-center">
                        <span><i class="fas fa-filter"></i> ตัวกรองข้อมูล <span class="kbd">Ctrl+F</span></span>
                        <i class="fas fa-chevron-down collapse-icon"></i>
                    </div>
                </div>
                <div class="collapse <?php echo $isFilterActive ? 'show' : ''; ?>" id="filterCollapse">
                    <div class="card-body">
                        <form method="GET" class="row g-3 align-items-end" id="filterForm">
                            <div class="col-md-3">
                                <label for="start_date" class="form-label">ข้อมูลตั้งแต่วันที่:</label>
                                <input type="date" name="start_date" id="start_date" class="form-control" value="<?php echo htmlspecialchars($filters['start_date']); ?>">
                            </div>
                            <div class="col-md-3">
                                <label for="end_date" class="form-label">คำนวณถึงวันที่ (Base Date):</label>
                                <input type="date" name="end_date" id="end_date" class="form-control" value="<?php echo htmlspecialchars($filters['end_date']); ?>">
                            </div>
                            <div class="col-md-2">
                                <label for="segments" class="form-label">แบ่งกลุ่ม (Segments):</label>
                                <select name="segments" id="segments" class="form-select">
                                    <option value="3" <?php if($filters['segments'] == 3) echo 'selected'; ?>>3 กลุ่ม (Terciles)</option>
                                    <option value="4" <?php if($filters['segments'] == 4) echo 'selected'; ?>>4 กลุ่ม (Quartiles)</option>
                                    <option value="5" <?php if($filters['segments'] == 5) echo 'selected'; ?>>5 กลุ่ม (Quintiles)</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="search" class="form-label">ค้นหาลูกค้า:</label>
                                <input type="search" name="search" id="search" class="form-control" placeholder="ชื่อสาขา, รหัสสาขา..." value="<?php echo htmlspecialchars($filters['search']); ?>">
                            </div>
                            
                            <div class="col-md-3">
                                <label for="segment_filter" class="form-label">กรองตามกลุ่ม (RFM):</label>
                                <select name="segment_filter" id="segment_filter" class="form-select">
                                    <option value="all">ทั้งหมด</option>
                                    <?php
                                    $all_segments = $segmentSummary['all_segments'] ?? [];
                                    foreach ($all_segments as $seg):
                                    ?>
                                        <option value="<?php echo htmlspecialchars($seg); ?>" <?php if($filters['segment_filter'] == $seg) echo 'selected'; ?>>
                                            <?php echo htmlspecialchars($seg); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label for="customer_group" class="form-label">กรองตามกลุ่มลูกค้า:</label>
                                <select name="customer_group" id="customer_group" class="form-select">
                                    <option value="all">ทั้งหมด</option>
                                    <?php foreach ($customerGroups as $group): ?>
                                        <option value="<?php echo htmlspecialchars($group); ?>" <?php if($filters['customer_group'] == $group) echo 'selected'; ?>>
                                            <?php echo htmlspecialchars($group); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <div class="d-grid w-100">
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> กรองข้อมูล</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <h3 class="mt-4 mb-3 text-center">โมเดล RFM (Recency, Frequency, Monetary)</h3>
            <div class="card mb-4 p-3 border-0 bg-light">
                <div class="rfm-grid-container">
                    
                    <div class="rfm-grid-empty-corner"></div>

                    <div class="rfm-grid-label rfm-grid-label-horizontal" style="grid-column: 2 / span 1;">Recency<br>(ต่ำ)</div>
                    <div class="rfm-grid-label rfm-grid-label-horizontal" style="grid-column: 3 / span 1;">Recency<br>(กลาง)</div>
                    <div class="rfm-grid-label rfm-grid-label-horizontal" style="grid-column: 4 / span 1;">Recency<br>(สูง)</div>

                    <div class="rfm-grid-label rfm-grid-label-vertical" style="grid-row: 2 / span 1;">Frequency<br>(สูง)</div>
                    <div class="rfm-grid-label rfm-grid-label-vertical" style="grid-row: 3 / span 1;">Frequency<br>(กลาง)</div>
                    <div class="rfm-grid-label rfm-grid-label-vertical" style="grid-row: 4 / span 1;">Frequency<br>(ต่ำ)</div>
                    
                    <?php
                    foreach ($ordered_segments_for_display as $segment_name):
                        $segment_key = strtolower(str_replace(' ', '_', $segment_name));
                        $data = $segmentSummary[$segment_key] ?? ['count' => 0];
                        $details = $display_segments_map[$segment_name];

                        // Generate the link for this card
                        $card_filter_params = $filters;
                        $card_filter_params['segment_filter'] = $segment_name;
                        $card_filter_params['page'] = 1; // Reset page on click
                        $card_link = '?' . http_build_query($card_filter_params);
                    ?>
                    <div class="rfm-segment-cell">
                        <a href="<?php echo htmlspecialchars($card_link); ?>" class="text-decoration-none d-flex w-100">
                            <div class="card rfm-segment-card h-100 bg-<?php echo $details['color']; ?>">
                                <div class="card-body text-white d-flex flex-column text-center">
                                    <div class="mb-2">
                                        <i class="fas <?php echo $details['icon']; ?> fa-lg me-2"></i>
                                        <span class="fw-bold"><?php echo htmlspecialchars($segment_name); ?></span>
                                    </div>
                                    <div class="display-5 fw-bold my-2"><?php echo number_format($data['count']); ?></div>
                                    <p class="card-text small mt-auto mb-0"><?php echo htmlspecialchars($details['description']); ?></p>
                                </div>
                            </div>
                        </a>
                    </div>
                    <?php endforeach; ?>

                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">ผลลัพธ์ (<?php echo number_format($totalCustomers); ?> รายการ)</h5>
                    <div class="d-flex align-items-center">
                        <label for="limitSelect" class="form-label mb-0 me-2">แสดง:</label>
                        <select id="limitSelect" class="form-select form-select-sm" style="width: auto;">
                            <option value="25" <?php if ($filters['limit'] == 25) echo 'selected'; ?>>25</option>
                            <option value="50" <?php if ($filters['limit'] == 50) echo 'selected'; ?>>50</option>
                            <option value="100" <?php if ($filters['limit'] == 100) echo 'selected'; ?>>100</option>
                        </select>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0" id="rfmTable">
                            <thead class="table-light">
                                <tr>
                                    <th class="sortable"><a href="<?php echo getSortUrl('branch_name', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">ลูกค้า <?php echo getSortIcon('branch_name', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="sortable"><a href="<?php echo getSortUrl('segment', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">กลุ่ม (Segment) <?php echo getSortIcon('segment', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="sortable"><a href="<?php echo getSortUrl('rfm_score', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">RFM Score <?php echo getSortIcon('rfm_score', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th>R</th>
                                    <th>F</th>
                                    <th>M</th>
                                    <th class="sortable"><a href="<?php echo getSortUrl('recency_days', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">Recency (Days) <?php echo getSortIcon('recency_days', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="sortable"><a href="<?php echo getSortUrl('frequency_count', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">Frequency (Jobs) <?php echo getSortIcon('frequency_count', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th class="sortable"><a href="<?php echo getSortUrl('monetary_value', $filters['sort_by'], $filters['sort_dir'], $filters); ?>">Monetary (THB) <?php echo getSortIcon('monetary_value', $filters['sort_by'], $filters['sort_dir']); ?></a></th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($customerData)): ?>
                                    <tr>
                                        <td colspan="10" class="text-center p-4">ไม่พบข้อมูลตามเงื่อนไขที่กำหนด</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($customerData as $cust): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($cust['branch_name'] ?? 'N/A'); ?></strong>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($cust['branch_code'] ?? 'N/A'); ?></small>
                                            </td>
                                            <td><span class="badge segment-badge bg-<?php echo $display_segments_map[$cust['segment']]['color'] ?? 'secondary'; ?>"><?php echo htmlspecialchars($cust['segment'] ?? 'N/A'); ?></span></td>
                                            <td><strong><?php echo htmlspecialchars($cust['rfm_score'] ?? 'N/A'); ?></strong></td>
                                            <td><span class="score-badge <?php echo getScoreBadge($cust['r_score'], $filters['segments']); ?>"><?php echo $cust['r_score']; ?></span></td>
                                            <td><span class="score-badge <?php echo getScoreBadge($cust['f_score'], $filters['segments']); ?>"><?php echo $cust['f_score']; ?></span></td>
                                            <td><span class="score-badge <?php echo getScoreBadge($cust['m_score'], $filters['segments']); ?>"><?php echo $cust['m_score']; ?></span></td>
                                            <td><?php echo number_format($cust['recency_days'] ?? 0); ?> วัน</td>
                                            <td><?php echo number_format($cust['frequency_count'] ?? 0); ?> ครั้ง</td>
                                            <td><?php echo number_format($cust['monetary_value'] ?? 0, 2); ?></td>
                                            <td>
                                                <a href="<?php echo BASE_URL; ?>pages/customer_details.php?id=<?php echo $cust['customer_id']; ?>" class="btn btn-sm btn-info" title="ดูรายละเอียดลูกค้า">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php
                            $queryParams = $filters;
                            $queryParams['page'] = $page - 1;
                            $queryStringPrev = http_build_query($queryParams);
                            $queryParams['page'] = $page + 1;
                            $queryStringNext = http_build_query($queryParams);
                        ?>
                        <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?<?php echo $queryStringPrev; ?>">ก่อนหน้า</a>
                        </li>
                        <?php
                            unset($ellipsis_shown);
                            for ($i = 1; $i <= $totalPages; $i++):
                                if ($totalPages > 10 && (abs($i - $page) > 2 && $i != 1 && $i != $totalPages && !($i > $page - 2 && $i < $page + 2))) {
                                    if (!isset($ellipsis_shown) || $ellipsis_shown != ($i > $page)) {
                                        echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                        $ellipsis_shown = ($i > $page);
                                    }
                                    continue;
                                }
                                $queryParams['page'] = $i;
                        ?>
                            <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                                <a class="page-link" href="?<?php echo http_build_query($queryParams); ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?<?php echo $queryStringNext; ?>">ถัดไป</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>

        </main>
    </div>

    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        toastr.options = {
            "closeButton": true, "progressBar": true, "positionClass": "toast-top-right",
            "timeOut": "3000",
        };

        document.getElementById('limitSelect')?.addEventListener('change', function() {
            const currentUrl = new URL(window.location.href);
            currentUrl.searchParams.set('limit', this.value);
            currentUrl.searchParams.set('page', '1');
            window.location.href = currentUrl.toString();
        });

        document.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
                e.preventDefault();
                const filterCollapse = document.getElementById('filterCollapse');
                if (filterCollapse) {
                    new bootstrap.Collapse(filterCollapse, {
                        toggle: true
                    });
                }
            }
        });
    });
</script>
</body>
</html>