<?php
require_once __DIR__ . '/../includes/functions.php';
requireLogin(); // พนักงานสายส่งต้อง login เข้าระบบก่อน
$currentUser = getCurrentUser(); // ดึงข้อมูล user ที่ login อยู่

// === AJAX Endpoints (Trip Status Update) ===
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    if ($_GET['action'] === 'update_trip_status' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $voucherNo = sanitize($input['voucher_no'] ?? '');
        $status = sanitize($input['status'] ?? '');

        if (empty($voucherNo) || empty($status)) {
            echo json_encode(['success' => false, 'error' => 'ข้อมูลไม่ครบถ้วน']);
            exit;
        }

        $voucherManager = new VoucherManager();
        $ok = $voucherManager->updateVoucherStatus($voucherNo, $status);

        if ($ok) {
            echo json_encode(['success' => true, 'message' => 'อัปเดตสถานะทริปสำเร็จ']);
        } else {
            echo json_encode(['success' => false, 'error' => $voucherManager->getLastError() ?: 'เกิดข้อผิดพลาดในการอัปเดต']);
        }
        exit;
    }
}

// === Logic การดึงข้อมูลคนขับและใควบคุม ===
$selectedDate = sanitize($_GET['job_date'] ?? date('Y-m-d'));
$deliveryStaffId = null;
$deliveryStaffName = $currentUser['full_name'];
$licensePlate = '';

try {
    $pdo = Database::getInstance()->getConnection();
    $stmt = $pdo->prepare("SELECT id, full_name, nickname, license_plate FROM delivery_staff WHERE user_id = ? LIMIT 1");
    $stmt->execute([$currentUser['id']]);
    $row = $stmt->fetch();
    if ($row) {
        $deliveryStaffId = $row['id'];
        $deliveryStaffName = $row['full_name'] ?: ($currentUser['full_name'] . ($row['nickname'] ? ' (' . $row['nickname'] . ')' : ''));
        $licensePlate = $row['license_plate'] ?? '';
    }
} catch (Exception $e) {
    error_log("Driver App Error (map user to staff): " . $e->getMessage());
}

$allJobs = [];
$stats = [
    'total' => 0,
    'completed' => 0,
    'pending' => 0,
    'issues' => 0
];
$completedCount = 0;
$locked_statuses = ['รถเข้ารับแล้ว', 'ลูกค้าเลื่อนรับ', 'รถไม่เข้ารับ', 'ยกเลิก', 'ตัดรอบ', 'มาส่งเอง'];
$issue_statuses = ['ลูกค้าเลื่อนรับ', 'รถไม่เข้ารับ', 'ยกเลิก'];
$completed_statuses = ['รถเข้ารับแล้ว', 'มาส่งเอง'];

if ($deliveryStaffId) {
    try {
        // ดึงรายการงานจัดสรรของคนขับสำหรับวันนี้ หรือ งานค้างส่ง
        $stmt = $pdo->prepare("
            SELECT 
                pj.*, 
                cl.location_name,
                cl.address AS loc_address,
                cl.location_contact_name AS loc_contact,
                cl.location_phone AS loc_phone,
                cl.location_link AS loc_link,
                cl.coordinates AS loc_coordinates,
                so.tracking_no AS order_tracking_no,
                so.order_no AS order_no,
                so.cod_amount AS order_cod_amount,
                so.receiver_name AS order_receiver,
                so.receiver_phone AS order_receiver_phone,
                so.receiver_address AS order_receiver_address,
                so.weight AS order_weight,
                so.quantity AS order_quantity,
                CASE WHEN INSTR(pj.control_number, '_') > 0 THEN SUBSTR(pj.control_number, 1, INSTR(pj.control_number, '_') - 1) ELSE pj.control_number END AS main_control_number
            FROM pickup_jobs pj
            LEFT JOIN customer_locations cl ON pj.pickup_location_id = cl.id
            LEFT JOIN sales_orders so ON pj.sales_order_id = so.id
            WHERE pj.delivery_staff_id = ? 
              AND pj.job_date = ?
            ORDER BY main_control_number DESC, pj.sequence_point ASC, pj.id ASC
        ");
        $stmt->execute([$deliveryStaffId, $selectedDate]);
        $allJobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // คำนวณสถิติของวันนี้
        $stats['total'] = count($allJobs);
        foreach ($allJobs as $job) {
            $status = $job['pickup_status'];
            if (in_array($status, $completed_statuses)) {
                $stats['completed']++;
            } elseif (in_array($status, ['รอเช็ครถเข้ารับ', 'กำลังจัดส่ง'])) {
                $stats['pending']++;
            } else {
                $stats['issues']++;
            }
        }

        // ดึงจำนวนงานจัดส่งที่ส่งสำเร็จสะสมทั้งหมด
        $stmt_count = $pdo->prepare("SELECT COUNT(id) FROM pickup_jobs WHERE delivery_staff_id = ? AND pickup_status IN ('รถเข้ารับแล้ว', 'มาส่งเอง')");
        $stmt_count->execute([$deliveryStaffId]);
        $completedCount = (int) $stmt_count->fetchColumn();

    } catch (Exception $e) {
        error_log("Driver App Error: " . $e->getMessage());
    }
}

// จัดกลุ่มงานวันนี้ (Active Vouchers) ใน PHP
$activeVouchers = [];
$activeJobsByVoucher = [];
foreach ($allJobs as $job) {
    $vNo = $job['main_control_number'];
    if (empty($vNo)) {
        $vNo = ($job['job_type'] === 'delivery') ? 'PK3_UNASSIGNED' : 'PK1_UNASSIGNED';
    }
    if (!isset($activeJobsByVoucher[$vNo])) {
        $activeJobsByVoucher[$vNo] = [];
    }
    $activeJobsByVoucher[$vNo][] = $job;
}

foreach ($activeJobsByVoucher as $vNo => $vJobs) {
    $totalJobs = count($vJobs);
    $completedJobs = 0;
    $totalCost = 0.0;
    $totalCod = 0.0;
    $tripStatus = 'Pending trip';
    if ($vNo === 'PK1_UNASSIGNED' || $vNo === 'PK3_UNASSIGNED') {
        $tripStatus = 'Start trip';
    }
    $jobDate = '';

    foreach ($vJobs as $j) {
        if (in_array($j['pickup_status'], $locked_statuses)) {
            $completedJobs++;
        }
        $totalCost += (float)($j['total_shipping_cost'] ?? 0.0);
        $totalCod += (float)($j['order_cod_amount'] ?? 0.0);
        if ($vNo !== 'PK1_UNASSIGNED' && $vNo !== 'PK3_UNASSIGNED' && !empty($j['control_sheet_status'])) {
            $tripStatus = $j['control_sheet_status'];
        }
        $jobDate = $j['job_date'];
    }

    $activeVouchers[] = [
        'control_number' => $vNo,
        'job_date' => $jobDate,
        'control_sheet_status' => $tripStatus,
        'total_jobs' => $totalJobs,
        'completed_jobs' => $completedJobs,
        'total_cost' => $totalCost,
        'total_cod' => $totalCod,
        'items' => $vJobs
    ];
}

// โหลดประวัติงานส่ง
$historyJobs = [];
if ($deliveryStaffId) {
    try {
        $stmt_hist = $pdo->prepare("
            SELECT 
                pj.*, 
                cl.location_name,
                cl.address AS loc_address,
                cl.location_contact_name AS loc_contact,
                cl.location_phone AS loc_phone,
                cl.location_link AS loc_link,
                cl.coordinates AS loc_coordinates,
                so.tracking_no AS order_tracking_no,
                so.order_no AS order_no,
                so.cod_amount AS order_cod_amount,
                so.receiver_name AS order_receiver,
                so.receiver_phone AS order_receiver_phone,
                so.receiver_address AS order_receiver_address,
                so.quantity AS order_quantity,
                so.weight AS order_weight,
                CASE WHEN INSTR(pj.control_number, '_') > 0 THEN SUBSTR(pj.control_number, 1, INSTR(pj.control_number, '_') - 1) ELSE pj.control_number END AS main_control_number
            FROM pickup_jobs pj
            LEFT JOIN customer_locations cl ON pj.pickup_location_id = cl.id
            LEFT JOIN sales_orders so ON pj.sales_order_id = so.id
            WHERE pj.delivery_staff_id = ? 
              AND pj.pickup_status IN ('รถเข้ารับแล้ว', 'ลูกค้าเลื่อนรับ', 'รถไม่เข้ารับ', 'ยกเลิก', 'ตัดรอบ', 'มาส่งเอง')
            ORDER BY pj.updated_at DESC, pj.id DESC
            LIMIT 150
        ");
        $stmt_hist->execute([$deliveryStaffId]);
        $historyJobs = $stmt_hist->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Driver App History Fetch Error: " . $e->getMessage());
    }
}

// จัดกลุ่มประวัติงาน (History Vouchers) ใน PHP
$historyVouchers = [];
$historyJobsByVoucher = [];
foreach ($historyJobs as $job) {
    $vNo = $job['main_control_number'];
    if (empty($vNo)) {
        $vNo = ($job['job_type'] === 'delivery') ? 'PK3_UNASSIGNED' : 'PK1_UNASSIGNED';
    }
    if (!isset($historyJobsByVoucher[$vNo])) {
        $historyJobsByVoucher[$vNo] = [];
    }
    $historyJobsByVoucher[$vNo][] = $job;
}

foreach ($historyJobsByVoucher as $vNo => $vJobs) {
    $totalJobs = count($vJobs);
    $completedJobs = 0;
    $totalCost = 0.0;
    $totalCod = 0.0;
    $tripStatus = 'Pending trip';
    if ($vNo === 'PK1_UNASSIGNED' || $vNo === 'PK3_UNASSIGNED') {
        $tripStatus = 'Start trip';
    }
    $jobDate = '';

    foreach ($vJobs as $j) {
        if (in_array($j['pickup_status'], $locked_statuses)) {
            $completedJobs++;
        }
        $totalCost += (float)($j['total_shipping_cost'] ?? 0.0);
        $totalCod += (float)($j['order_cod_amount'] ?? 0.0);
        if ($vNo !== 'PK1_UNASSIGNED' && $vNo !== 'PK3_UNASSIGNED' && !empty($j['control_sheet_status'])) {
            $tripStatus = $j['control_sheet_status'];
        }
        $jobDate = $j['job_date'];
    }

    $historyVouchers[] = [
        'control_number' => $vNo,
        'job_date' => $jobDate,
        'control_sheet_status' => $tripStatus,
        'total_jobs' => $totalJobs,
        'completed_jobs' => $completedJobs,
        'total_cost' => $totalCost,
        'total_cod' => $totalCod,
        'items' => $vJobs
    ];
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8"/>
    <meta content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no" name="viewport"/>
    <title>งานขนส่ง - แอปคนขับ (Web App)</title>
    
    <!-- PWA -->
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="theme-color" content="#b8140a">
    <link rel="manifest" href="<?php echo BASE_URL; ?>manifest.json">
    
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Kanit:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    
    <style>
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
            display: inline-block;
            line-height: 1;
        }
        body {
            font-family: 'Inter', 'Kanit', sans-serif;
            background-color: #f4f6f9;
            -webkit-tap-highlight-color: transparent;
        }
        .no-scrollbar::-webkit-scrollbar {
            display: none;
        }
        .no-scrollbar {
            -ms-overflow-style: none;
            scrollbar-width: none;
        }
        .signature-container {
            position: relative;
            background-color: #ffffff;
            border: 2px dashed #c1c6d5;
            border-radius: 12px;
            overflow: hidden;
            width: 100%;
            height: 160px;
        }
        #signature-pad {
            width: 100%;
            height: 100%;
            cursor: crosshair;
        }
        .photo-upload-dashed {
            background-image: url("data:image/svg+xml,%3csvg width='100%25' height='100%25' xmlns='http://www.w3.org/2000/svg'%3e%3crect width='100%25' height='100%25' fill='none' rx='12' ry='12' stroke='%23717785' stroke-width='2' stroke-dasharray='8%2c 8' stroke-dashoffset='0' stroke-linecap='square'/%3e%3c/svg%3e");
        }
    </style>
    
    <script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    "colors": {
                        "background": "#f9f9ff",
                        "inverse-primary": "#ffb4a8",
                        "on-secondary": "#ffffff",
                        "secondary-fixed-dim": "#ddc808",
                        "on-surface-variant": "#414753",
                        "primary-fixed": "#ffdad4",
                        "on-tertiary-fixed": "#1a1c1c",
                        "on-tertiary": "#ffffff",
                        "surface-tint": "#bb180d",
                        "tertiary-fixed": "#e2e2e2",
                        "tertiary": "#5a5c5c",
                        "surface-dim": "#d8dae3",
                        "on-background": "#181c22",
                        "on-tertiary-fixed-variant": "#454747",
                        "on-secondary-container": "#6f6300",
                        "on-error": "#ffffff",
                        "on-tertiary-container": "#fcfcfc",
                        "on-secondary-fixed": "#201c00",
                        "on-secondary-fixed-variant": "#504700",
                        "inverse-on-surface": "#eff0fa",
                        "outline": "#717785",
                        "primary": "#b8140a",
                        "surface-bright": "#f9f9ff",
                        "primary-container": "#dc3222",
                        "secondary-fixed": "#fbe434",
                        "on-primary-container": "#fffbff",
                        "tertiary-container": "#737575",
                        "surface-container": "#ecedf7",
                        "secondary-container": "#f8e131",
                        "surface": "#f9f9ff",
                        "surface-container-highest": "#e0e2ec",
                        "on-error-container": "#93000a",
                        "tertiary-fixed-dim": "#c6c6c7",
                        "error": "#ba1a1a",
                        "inverse-surface": "#2d3038",
                        "surface-container-lowest": "#ffffff",
                        "on-primary-fixed-variant": "#930000",
                        "outline-variant": "#c1c6d5",
                        "on-surface": "#181c22",
                        "on-primary": "#ffffff",
                        "surface-variant": "#e0e2ec",
                        "primary-fixed-dim": "#ffb4a8",
                        "surface-container-low": "#f2f3fd",
                        "surface-container-high": "#e6e8f1",
                        "on-primary-fixed": "#410000",
                        "error-container": "#ffdad6",
                        "secondary": "#6a5f00"
                    },
                    "borderRadius": {
                        "DEFAULT": "0.25rem",
                        "lg": "0.5rem",
                        "xl": "0.75rem",
                        "full": "9999px"
                    },
                    "spacing": {
                        "sm": "8px",
                        "lg": "24px",
                        "base": "8px",
                        "margin": "24px",
                        "gutter": "16px",
                        "xl": "32px",
                        "md": "16px",
                        "xs": "4px"
                    }
                },
            },
        }
    </script>
</head>
<body class="bg-slate-100 min-h-screen flex flex-col">

    <!-- Responsive Web App Container -->
    <div class="w-full max-w-7xl mx-auto bg-background min-h-screen flex flex-col relative shadow-lg">

        <!-- Top AppBar -->
        <nav id="app-bar" class="sticky top-0 w-full z-40 bg-primary flex items-center justify-between px-md h-[64px] shadow-md text-on-primary">
            <div class="flex items-center gap-4">
                <button id="back-button" class="active:scale-95 transition-transform duration-150 p-2 text-on-primary md:hidden hidden" onclick="goBack()">
                    <span class="material-symbols-outlined">arrow_back</span>
                </button>
                <h1 id="app-bar-title" class="text-lg font-bold text-on-primary">แอปคนขับ</h1>
            </div>

            <!-- Desktop Top Tabs (Visible on screens >= 768px) -->
            <div class="hidden md:flex items-center gap-md">
                <button onclick="switchTab('active')" id="deck-btn-active" class="px-4 py-2 rounded-lg font-bold text-sm bg-white/20 text-white shadow-sm transition-all">ใควบคุมวันนี้</button>
                <button onclick="switchTab('history')" id="deck-btn-history" class="px-4 py-2 rounded-lg font-bold text-sm text-white/80 hover:bg-white/10 hover:text-white transition-all">ประวัติใควบคุม</button>
                <button onclick="switchView('profile')" id="deck-btn-profile" class="px-4 py-2 rounded-lg font-bold text-sm text-white/80 hover:bg-white/10 hover:text-white transition-all">โปรไฟล์</button>
            </div>

            <div class="flex items-center gap-2">
                <span id="sync-indicator" class="text-xs text-white/70 flex items-center gap-xs hidden">
                    <span class="animate-spin material-symbols-outlined text-xs">progress_activity</span> ซิงก์...
                </span>
                <a href="<?php echo BASE_URL; ?>index.php" class="p-2 text-on-primary hidden md:inline-flex" title="กลับหน้าแรกระบบ">
                    <span class="material-symbols-outlined">dashboard</span>
                </a>
            </div>
        </nav>

        <!-- Responsive Split-Pane Workspace -->
        <div class="flex-grow flex flex-col md:flex-row w-full gap-md p-md md:p-lg overflow-hidden">
            
            <!-- LEFT PANE: Today's active job checklist, Stats, and Scanner -->
            <div id="left-pane" class="w-full md:w-[400px] flex-shrink-0 flex flex-col gap-md">
                <!-- Driver Info (Visible on Desktop only) -->
                <div class="hidden md:flex items-center justify-between bg-surface-container-low p-md rounded-2xl border border-outline-variant/30 shadow-sm">
                    <div class="flex items-center gap-md">
                        <div class="relative">
                            <img class="w-12 h-12 rounded-full border border-primary object-cover" src="<?php echo htmlspecialchars(!empty($currentUser['avatar_url']) ? get_upload_url($currentUser['avatar_url']) : BASE_URL . 'images/avatar_placeholder.png'); ?>" alt="Driver Avatar"/>
                            <span class="material-symbols-outlined text-[16px] text-yellow-500 absolute -bottom-1 -right-1 bg-white rounded-full p-0.5" style="font-variation-settings: 'FILL' 1;">check_circle</span>
                        </div>
                        <div>
                            <h2 class="font-bold text-on-surface text-base">คุณ<?php echo htmlspecialchars($deliveryStaffName); ?></h2>
                            <p class="text-xs text-on-surface-variant font-bold">ทะเบียน: <?php echo htmlspecialchars($licensePlate ?: 'ไม่ระบุ'); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Stats Grid (4 boxes representing today's jobs) -->
                <div class="grid grid-cols-4 gap-sm">
                    <div class="bg-surface-container-low p-sm rounded-xl border border-outline-variant/30 text-center">
                        <p class="text-[10px] text-on-surface-variant font-medium">งานทั้งหมด</p>
                        <span class="text-base font-bold text-on-background"><?php echo $stats['total']; ?></span>
                    </div>
                    <div class="bg-surface-container-low p-sm rounded-xl border border-outline-variant/30 text-center">
                        <p class="text-[10px] text-on-surface-variant font-medium">เสร็จสิ้น</p>
                        <span class="text-base font-bold text-green-600"><?php echo $stats['completed']; ?></span>
                    </div>
                    <div class="bg-surface-container-low p-sm rounded-xl border border-outline-variant/30 text-center">
                        <p class="text-[10px] text-on-surface-variant font-medium">กำลังส่ง</p>
                        <span class="text-base font-bold text-primary"><?php echo $stats['pending']; ?></span>
                    </div>
                    <div class="bg-surface-container-low p-sm rounded-xl border border-outline-variant/30 text-center">
                        <p class="text-[10px] text-on-surface-variant font-medium">มีปัญหา</p>
                        <span class="text-base font-bold text-red-500"><?php echo $stats['issues']; ?></span>
                    </div>
                </div>

                <!-- Barcode Scanner Trigger Button -->
                <button onclick="simulateBarcodeScan()" class="w-full flex items-center justify-center bg-primary text-on-primary h-[52px] rounded-xl shadow-md active:scale-95 transition-all gap-sm">
                    <span class="material-symbols-outlined text-[20px]">qr_code_scanner</span>
                    <span class="font-bold text-sm">สแกนบาร์โค้ดเพื่อค้นหางาน</span>
                </button>

                <!-- Left pane header dynamic -->
                <div class="flex items-center justify-between px-xs py-sm">
                    <h3 id="left-pane-header" class="font-bold text-on-surface text-base">รายการใบควบคุม</h3>
                    <input type="date" id="job-date-filter" value="<?php echo htmlspecialchars($selectedDate); ?>" class="h-9 px-sm rounded-lg border border-outline-variant text-xs bg-surface font-bold text-on-surface focus:border-primary outline-none active:scale-[0.98] transition-all" onchange="filterByDate(this.value)">
                </div>

                <!-- Sub-tab switcher for Active Vouchers -->
                <div id="sub-tabs-container" class="flex gap-sm px-xs mb-xs">
                    <button onclick="switchSubTab('PK1')" id="sub-tab-PK1" class="flex-1 h-9 rounded-lg font-bold text-xs border border-green-200 text-green-700 bg-green-50 flex items-center justify-center gap-1 active:scale-95 transition-all">
                        <span class="material-symbols-outlined text-[16px]">hail</span>
                        งานรับ (PK1) <span id="pk1-count-badge" class="ml-1 px-1.5 py-0.5 rounded-full bg-green-200 text-green-800 text-[10px]">0</span>
                    </button>
                    <button onclick="switchSubTab('PK3')" id="sub-tab-PK3" class="flex-1 h-9 rounded-lg font-bold text-xs border border-outline-variant text-on-surface bg-surface flex items-center justify-center gap-1 active:scale-95 transition-all">
                        <span class="material-symbols-outlined text-[16px]">local_shipping</span>
                        งานส่ง (PK3) <span id="pk3-count-badge" class="ml-1 px-1.5 py-0.5 rounded-full bg-slate-200 text-slate-700 text-[10px]">0</span>
                    </button>
                </div>

                <!-- Active/History Vouchers Checklist container -->
                <div id="vouchers-list-container" class="space-y-md flex-1 md:max-h-[600px] md:overflow-y-auto no-scrollbar pb-lg">
                    <!-- Dynamic vouchers list will be rendered here by JS -->
                </div>
            </div>

            <!-- RIGHT PANE: Details view, Timeline route details, Confirmation forms, Profile and History -->
            <div id="right-pane" class="flex-grow flex flex-col bg-surface-container-lowest md:rounded-2xl border border-outline-variant/20 shadow-sm p-4 md:p-lg min-h-[600px] overflow-y-auto">
                
                <!-- VIEW 1: Welcome Placeholder state (Desktop only, shown when right pane is empty) -->
                <div id="view-placeholder" class="hidden md:flex flex-col items-center justify-center text-center p-xl flex-1">
                    <span class="material-symbols-outlined text-[64px] text-outline opacity-40 mb-md">local_shipping</span>
                    <h4 class="font-bold text-on-surface text-base">ยินดีต้อนรับสู่ระบบจัดการงานขนส่ง</h4>
                    <p class="text-xs text-on-surface-variant mt-2 max-w-xs leading-relaxed">กรุณาเลือกใควบคุมจากเมนูด้านซ้ายเพื่อแสดงแผนที่การเดินรถ ลำดับคิว และอัปเดตสถานะจัดส่งของคุณ</p>
                </div>

                <!-- VIEW 2: Voucher Detail & Step Timeline -->
                <div id="view-voucher-detail" class="flex flex-col w-full flex-1 hidden">
                    <!-- Rendered dynamically by JS -->
                </div>

                <!-- VIEW 3: Job Detail under Voucher -->
                <div id="view-detail" class="flex flex-col w-full flex-1 hidden">
                    <div class="space-y-md">
                        <!-- Status & Order ID -->
                        <div class="bg-surface-container-lowest border border-outline-variant rounded-xl p-lg shadow-sm">
                            <div class="flex justify-between items-start mb-3">
                                <span id="detail-job-status-badge" class="bg-secondary-container text-on-secondary-fixed-variant px-3 py-1 rounded-lg text-label-md font-bold">รอดำเนินการ</span>
                                <span id="detail-job-id" class="text-on-surface-variant text-label-md font-medium">JOB #98421034</span>
                            </div>
                            <h2 id="detail-job-title" class="text-headline-md text-primary mb-1 font-bold">จัดส่งพัสดุ Express</h2>
                            <p id="detail-job-reg-time" class="text-on-surface-variant text-xs">ลงทะเบียนเมื่อ 10:30 น.</p>
                            <div id="detail-job-order-no-container" class="mt-2 text-xs"></div>
                        </div>
                        <!-- Locations Section -->
                        <div class="bg-surface-container-lowest border border-outline-variant rounded-xl p-lg shadow-sm">
                            <div class="flex gap-4">
                                <div class="flex flex-col items-center pt-1">
                                    <span class="material-symbols-outlined text-primary text-[24px]">trip_origin</span>
                                    <div class="w-px h-16 bg-outline-variant my-1 border-l-2 border-dashed border-outline-variant"></div>
                                    <span class="material-symbols-outlined text-error text-[24px]">location_on</span>
                                </div>
                                <div class="flex-1 space-y-8">
                                    <div>
                                        <p class="text-on-surface-variant text-xs font-bold uppercase tracking-wider mb-1">จุดรับสินค้า (Pickup)</p>
                                        <p id="detail-job-origin-name" class="text-sm font-bold text-on-surface">คลังสินค้าลาดกระบัง DC-04</p>
                                        <p id="detail-job-origin-address" class="text-xs text-on-surface-variant leading-relaxed">123/45 ถนนฉลองกรุง แขวงลำปลาทิว เขตลาดกระบัง กทม. 10520</p>
                                    </div>
                                    <div>
                                        <p class="text-on-surface-variant text-xs font-bold uppercase tracking-wider mb-1">จุดส่งสินค้า (Delivery)</p>
                                        <p id="detail-job-destination-name" class="text-sm font-bold text-on-surface">คุณสุรชัย วงศ์สุวรรณ</p>
                                        <p id="detail-job-destination-address" class="text-xs text-on-surface-variant leading-relaxed">58 หมู่ 2 ซอยสุขุมวิท 101/1 แขวงบางจาก เขตพระโขนง กทม. 10260</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Parcel Details & COD -->
                        <div class="grid grid-cols-2 gap-md">
                            <div class="bg-surface-container-lowest border border-outline-variant rounded-xl p-lg shadow-sm">
                                <p class="text-on-surface-variant text-xs font-bold mb-3">ข้อมูลพัสดุ</p>
                                <div class="flex items-center gap-3">
                                    <span class="material-symbols-outlined text-secondary text-[28px]">inventory_2</span>
                                    <div>
                                        <span id="detail-job-parcel-qty" class="text-xl font-bold text-on-surface">3</span>
                                        <span class="text-xs text-on-surface-variant">ชิ้น</span>
                                    </div>
                                </div>
                                <p id="detail-job-weight" class="text-[10px] text-on-surface-variant mt-2 font-medium">น้ำหนัก 5.2 กก.</p>
                            </div>
                            <div id="detail-job-cod-card" class="bg-secondary-container/30 border border-secondary-container rounded-xl p-lg shadow-sm">
                                <p class="text-on-secondary-fixed-variant text-xs font-bold mb-3">ยอดเงิน COD</p>
                                <div class="flex items-center gap-2">
                                    <span class="material-symbols-outlined text-primary text-[28px]">payments</span>
                                    <div>
                                        <span id="detail-job-cod-amount" class="text-xl font-bold text-primary">1,250</span>
                                        <span class="text-xs text-primary/70 font-bold">บาท</span>
                                    </div>
                                </div>
                                <p class="text-[10px] text-primary/80 mt-2 font-bold uppercase tracking-tight">เก็บเงินปลายทาง</p>
                            </div>
                        </div>
                        <!-- Customer Note -->
                        <div class="bg-surface-container-low border border-outline-variant rounded-xl p-lg">
                            <div class="flex items-center gap-2 mb-3">
                                <span class="material-symbols-outlined text-on-surface-variant">notes</span>
                                <p class="text-on-surface-variant text-xs font-bold">หมายเหตุจากลูกค้า</p>
                            </div>
                            <p id="detail-job-notes" class="text-xs text-on-surface leading-relaxed italic">"ไม่มีหมายเหตุสำหรับงานนี้"</p>
                        </div>
                    </div>
                    <!-- Bottom Actions Container -->
                    <div class="mt-xl flex flex-col gap-3 pb-8">
                        <div class="flex gap-md">
                            <a id="detail-call-btn" href="tel:" class="flex-grow flex-1 h-[50px] bg-white border-2 border-primary text-primary font-bold rounded-xl flex items-center justify-center gap-2 active:scale-95 transition-all shadow-sm text-sm text-decoration-none">
                                <span class="material-symbols-outlined">call</span> โทรหาลูกค้า
                            </a>
                            <button onclick="openNavView()" class="flex-grow flex-1 h-[50px] bg-white border-2 border-primary text-primary font-bold rounded-xl flex items-center justify-center gap-2 active:scale-95 transition-all shadow-sm text-sm">
                                <span class="material-symbols-outlined">near_me</span> นำทาง (Maps)
                            </button>
                        </div>
                        <button id="detail-confirm-btn" class="w-full h-[56px] bg-primary text-on-primary font-bold text-sm rounded-xl flex items-center justify-center gap-3 active:scale-[0.98] transition-all shadow-lg shadow-primary/20">
                            <span class="material-symbols-outlined">local_shipping</span> เริ่มจัดส่งพัสดุ
                        </button>
                    </div>
                </div>

                <!-- VIEW 4: Status Update Outcome -->
                <div id="view-status-update" class="flex flex-col w-full flex-1 hidden">
                    <div class="bg-surface-container-lowest border border-outline-variant rounded-xl p-md shadow-sm mb-lg">
                        <div class="flex justify-between items-center border-b border-outline-variant/30 pb-sm mb-sm">
                            <span id="status-update-tracking" class="font-mono text-sm font-bold text-primary">ORDER #TH-90201</span>
                            <span id="status-update-badge" class="bg-blue-100 text-blue-700 px-2 py-0.5 rounded text-[11px] font-bold">กำลังจัดส่ง</span>
                        </div>
                        <h4 id="status-update-cust-name" class="font-bold text-on-surface text-base">-</h4>
                        <p id="status-update-cust-address" class="text-xs text-on-surface-variant mt-1">-</p>
                    </div>

                    <h3 class="font-bold text-on-surface text-sm px-xs mb-md">เลือกความคืบหน้าของงาน</h3>

                    <div class="flex flex-col gap-md">
                        <!-- Pickup Job Options -->
                        <div id="status-options-pickup" class="flex flex-col gap-md hidden">
                            <button onclick="routeToConfirmation('รถเข้ารับแล้ว')" class="flex items-center justify-between p-lg bg-surface border border-outline-variant rounded-xl hover:border-primary transition-all active:scale-[0.98]">
                                <div class="flex items-center gap-md">
                                    <span class="material-symbols-outlined text-primary text-[28px]">check_box</span>
                                    <span class="font-bold text-sm">รับสินค้าแล้ว (สำเร็จ)</span>
                                </div>
                                <span class="material-symbols-outlined text-outline">chevron_right</span>
                            </button>
                            <button onclick="routeToConfirmation('รถไม่เข้ารับ')" class="flex items-center justify-between p-lg bg-surface border border-outline-variant rounded-xl hover:border-primary transition-all active:scale-[0.98]">
                                <div class="flex items-center gap-md">
                                    <span class="material-symbols-outlined text-red-500 text-[28px]">cancel</span>
                                    <span class="font-bold text-sm">รับไม่สำเร็จ / มีปัญหา</span>
                                </div>
                                <span class="material-symbols-outlined text-outline">chevron_right</span>
                            </button>
                        </div>

                        <!-- Delivery Job Options -->
                        <div id="status-options-delivery" class="flex flex-col gap-md hidden">
                            <button onclick="saveImmediateStatus('กำลังจัดส่ง')" id="status-opt-delivering" class="flex items-center justify-between p-lg bg-surface border border-outline-variant rounded-xl hover:border-primary transition-all active:scale-[0.98]">
                                <div class="flex items-center gap-md">
                                    <span class="material-symbols-outlined text-primary text-[28px]">local_shipping</span>
                                    <span class="font-bold text-sm">กำลังจัดส่ง</span>
                                </div>
                                <span id="status-check-delivering" class="material-symbols-outlined text-green-500 hidden">check_circle</span>
                            </button>
                            <button onclick="saveImmediateStatus('ถึงจุดหมาย')" id="status-opt-destination" class="flex items-center justify-between p-lg bg-surface border border-outline-variant rounded-xl hover:border-primary transition-all active:scale-[0.98]">
                                <div class="flex items-center gap-md">
                                    <span class="material-symbols-outlined text-primary text-[28px]">location_on</span>
                                    <span class="font-bold text-sm">ถึงจุดหมาย</span>
                                </div>
                                <span id="status-check-destination" class="material-symbols-outlined text-green-500 hidden">check_circle</span>
                            </button>
                            <button onclick="routeToConfirmation('รถเข้ารับแล้ว')" class="flex items-center justify-between p-lg bg-surface border border-outline-variant rounded-xl hover:border-primary transition-all active:scale-[0.98]">
                                <div class="flex items-center gap-md">
                                    <span class="material-symbols-outlined text-green-500 text-[28px]">check_circle</span>
                                    <span class="font-bold text-sm">ส่งสำเร็จ</span>
                                </div>
                                <span class="material-symbols-outlined text-outline">chevron_right</span>
                            </button>
                            <button onclick="routeToConfirmation('ลูกค้าเลื่อนรับ')" class="flex items-center justify-between p-lg bg-surface border border-outline-variant rounded-xl hover:border-primary transition-all active:scale-[0.98]">
                                <div class="flex items-center gap-md">
                                    <span class="material-symbols-outlined text-red-500 text-[28px]">cancel</span>
                                    <span class="font-bold text-sm">ส่งไม่สำเร็จ (มีปัญหา)</span>
                                </div>
                                <span class="material-symbols-outlined text-outline">chevron_right</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- VIEW 5: Proof of Delivery (Success POD Form) -->
                <div id="view-confirm-success" class="flex flex-col w-full flex-1 hidden">
                    <form id="deliverySuccessForm" class="flex flex-col gap-lg" onsubmit="submitDeliverySuccess(event)">
                        <div class="bg-surface-container-lowest border border-outline-variant p-md rounded-xl shadow-xs flex justify-between items-center">
                            <div>
                                <p class="text-[10px] text-on-surface-variant font-bold">รหัสใบสั่งซื้อ/พัสดุ</p>
                                <h4 id="success-confirm-tracking" class="font-mono text-sm font-bold text-on-surface">-</h4>
                            </div>
                            <span class="bg-green-100 text-green-700 px-2.5 py-0.5 rounded text-[11px] font-bold">ส่งสำเร็จ</span>
                        </div>

                        <div class="flex flex-col gap-xs">
                            <label class="font-label-md text-xs text-on-surface-variant px-xs" for="success-receiver-name">ชื่อผู้รับพัสดุ</label>
                            <div class="relative flex items-center">
                                <span class="material-symbols-outlined absolute left-md text-outline">person</span>
                                <input class="w-full h-[52px] pl-[44px] pr-md bg-surface border border-outline-variant rounded-lg focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all text-sm font-bold" id="success-receiver-name" name="receiver_name" placeholder="ชื่อบุคคลที่เซ็นรับของ" required type="text"/>
                            </div>
                        </div>

                        <div class="flex flex-col gap-xs">
                            <label class="font-label-md text-xs text-on-surface-variant px-xs" for="success-receiver-phone">เบอร์โทรศัพท์ผู้รับ</label>
                            <div class="relative flex items-center">
                                <span class="material-symbols-outlined absolute left-md text-outline">call</span>
                                <input class="w-full h-[52px] pl-[44px] pr-md bg-surface border border-outline-variant rounded-lg focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all text-sm font-bold" id="success-receiver-phone" name="receiver_phone" placeholder="ระบุเบอร์ติดต่อ" required type="tel"/>
                            </div>
                        </div>

                        <!-- Signature Pad -->
                        <div class="flex flex-col gap-sm">
                            <h3 class="text-on-surface text-xs font-bold px-xs">ลายมือชื่อผู้รับพัสดุ</h3>
                            <div class="signature-container">
                                <canvas id="signature-pad"></canvas>
                                <div class="absolute inset-0 flex items-center justify-center pointer-events-none opacity-20" id="signature-pad-placeholder">
                                    <span class="text-sm font-medium">วาดลายเซ็นที่นี่</span>
                                </div>
                            </div>
                            <button type="button" class="w-full h-10 border border-outline text-on-surface-variant font-bold rounded-lg flex items-center justify-center gap-sm active:scale-95 transition-all text-xs" id="clear-signature">
                                <span class="material-symbols-outlined text-[16px]">eraser</span> ล้างลายเซ็นต์
                            </button>
                        </div>

                        <!-- Camera Upload Proof of Delivery -->
                        <div class="flex flex-col gap-sm">
                            <h3 class="text-on-surface text-xs font-bold px-xs">รูปภาพถ่ายหลักฐานส่งของ</h3>
                            <div class="photo-upload-dashed bg-white aspect-video rounded-xl flex flex-col items-center justify-center gap-md border-2 border-transparent active:scale-[0.98] transition-all cursor-pointer overflow-hidden relative group" id="photoUploadContainerSuccess">
                                <div class="flex flex-col items-center justify-center gap-sm transition-transform group-hover:scale-105" id="uploadPlaceholderSuccess">
                                    <div class="w-14 h-14 rounded-full bg-surface-container flex items-center justify-center text-primary shadow-sm">
                                        <span class="material-symbols-outlined text-[32px]">photo_camera</span>
                                    </div>
                                    <div class="text-center">
                                        <p class="text-on-surface text-xs font-bold">แตะเพื่อเปิดกล้องถ่ายภาพคู่กับผู้รับ/จุดวาง</p>
                                        <p class="text-outline text-[10px] mt-1">รูปถ่ายพร้อมพัสดุ (สูงสุด 5MB)</p>
                                    </div>
                                </div>
                                <img alt="Preview" class="hidden absolute inset-0 w-full h-full object-cover" id="previewImageSuccess"/>
                                <input accept="image/*" capture="environment" class="hidden" id="cameraInputSuccess" name="photo" type="file"/>
                            </div>
                        </div>

                        <!-- GPS Metrics inside Form -->
                        <div class="grid grid-cols-2 gap-md py-xs text-[11px] text-on-surface-variant">
                            <div class="flex items-center gap-sm">
                                <span class="material-symbols-outlined text-[16px] text-primary">location_on</span>
                                <div>
                                    <p class="font-bold text-[9px] uppercase tracking-wider">พิกัด GPS</p>
                                    <span id="success-gps" class="font-mono">กำลังค้นหา...</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-sm">
                                <span class="material-symbols-outlined text-[16px] text-primary">schedule</span>
                                <div>
                                    <p class="font-bold text-[9px] uppercase tracking-wider">เวลาบันทึก</p>
                                    <span id="success-time" class="font-mono">--:--:--</span>
                                </div>
                            </div>
                        </div>

                        <button type="submit" id="successSubmitBtn" class="w-full h-[56px] bg-primary text-on-primary font-bold rounded-xl flex items-center justify-center gap-2 active:scale-95 transition-all shadow-md mt-md">
                            <span class="material-symbols-outlined">check_circle</span> ยืนยันการจัดส่งสำเร็จ
                        </button>
                    </form>
                </div>

                <!-- VIEW 6: Failed Delivery Form -->
                <div id="view-confirm-fail" class="flex flex-col w-full flex-1 hidden">
                    <form id="deliveryFailForm" class="flex flex-col gap-lg" onsubmit="submitDeliveryFail(event)">
                        <div class="bg-surface-container-lowest border border-outline-variant p-md rounded-xl shadow-xs flex justify-between items-center">
                            <div>
                                <p class="text-[10px] text-on-surface-variant font-bold">รหัสใบสั่งซื้อ/พัสดุ</p>
                                <h4 id="fail-confirm-tracking" class="font-mono text-sm font-bold text-on-surface">-</h4>
                            </div>
                            <span class="bg-red-100 text-red-700 px-2.5 py-0.5 rounded text-[11px] font-bold">ส่งไม่สำเร็จ</span>
                        </div>

                        <div class="flex flex-col gap-xs">
                            <label class="font-label-md text-xs text-on-surface-variant px-xs" for="fail-reason-dropdown">ระบุเหตุผลที่ส่งไม่สำเร็จ</label>
                            <select name="failure_reason" id="fail-reason-dropdown" class="w-full h-[52px] px-md bg-surface border border-outline-variant rounded-lg focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all text-sm font-bold" required>
                                <option value="ติดต่อผู้รับไม่ได้">ติดต่อผู้รับไม่ได้</option>
                                <option value="ลูกค้าปฏิเสธรับสินค้า">ลูกค้าปฏิเสธรับสินค้า</option>
                                <option value="ที่อยู่ไม่ชัดเจน / ไม่มีผู้รับ">ที่อยู่ไม่ชัดเจน / ไม่มีผู้รับ</option>
                                <option value="สินค้าชำรุดเสียหาย">สินค้าชำรุดเสียหาย</option>
                                <option value="ลูกค้าเลื่อนวันจัดส่ง">ลูกค้าเลื่อนวันจัดส่ง</option>
                            </select>
                        </div>

                        <div class="flex flex-col gap-xs">
                            <label class="font-label-md text-xs text-on-surface-variant px-xs" for="fail-notes">ระบุรายละเอียดเพิ่มเติม</label>
                            <textarea class="w-full p-md bg-surface border border-outline-variant rounded-lg focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all text-sm" id="fail-notes" name="notes" rows="3" placeholder="ระบุรายละเอียดการติดต่อ หรือหมายเหตุ..."></textarea>
                        </div>

                        <!-- Camera Upload Proof of failure -->
                        <div class="flex flex-col gap-sm">
                            <h3 class="text-on-surface text-xs font-bold px-xs">รูปภาพบ้านผู้รับ / หลักฐานที่ไม่สำเร็จ</h3>
                            <div class="photo-upload-dashed bg-white aspect-video rounded-xl flex flex-col items-center justify-center gap-md border-2 border-transparent active:scale-[0.98] transition-all cursor-pointer overflow-hidden relative group" id="photoUploadContainerFail">
                                <div class="flex flex-col items-center justify-center gap-sm transition-transform group-hover:scale-105" id="uploadPlaceholderFail">
                                    <div class="w-14 h-14 rounded-full bg-surface-container flex items-center justify-center text-primary shadow-sm">
                                        <span class="material-symbols-outlined text-[32px]">photo_camera</span>
                                    </div>
                                    <div class="text-center">
                                        <p class="text-on-surface text-xs font-bold">แตะเพื่อถ่ายรูปป้ายบ้าน / สภาพแวดล้อม</p>
                                        <p class="text-outline text-[10px] mt-1">หลักฐานเพิ่มเติม (สูงสุด 5MB)</p>
                                    </div>
                                </div>
                                <img alt="Preview" class="hidden absolute inset-0 w-full h-full object-cover" id="previewImageFail"/>
                                <input accept="image/*" capture="environment" class="hidden" id="cameraInputFail" name="photo" type="file"/>
                            </div>
                        </div>

                        <button type="submit" id="failSubmitBtn" class="w-full h-[56px] bg-primary text-on-primary font-bold rounded-xl flex items-center justify-center gap-2 active:scale-95 transition-all shadow-md mt-md">
                            <span class="material-symbols-outlined">check_circle</span> ยืนยันบันทึกมีปัญหา
                        </button>
                    </form>
                </div>

                <!-- VIEW 7: COD Payment Collection -->
                <div id="view-confirm-cod" class="flex flex-col w-full flex-1 hidden">
                    <form id="codCollectionForm" class="flex flex-col gap-lg" onsubmit="submitCODCollection(event)">
                        <div class="bg-surface-container-lowest border border-outline-variant p-md rounded-xl shadow-xs flex justify-between items-center">
                            <div>
                                <p class="text-[10px] text-on-surface-variant font-bold">รหัสใบสั่งซื้อ/พัสดุ</p>
                                <h4 id="cod-confirm-tracking" class="font-mono text-sm font-bold text-on-surface">-</h4>
                            </div>
                            <span class="bg-yellow-100 text-yellow-800 px-2.5 py-0.5 rounded text-[11px] font-bold">รอชำระเงิน</span>
                        </div>

                        <!-- COD Amount Banner -->
                        <div class="bg-primary text-on-primary p-lg rounded-xl shadow-md text-center">
                            <p class="text-xs opacity-90 mb-xs">ยอดเก็บเงินปลายทางที่กำหนด</p>
                            <h2 class="text-2xl font-bold font-monospace"><span id="cod-amount-banner">0.00</span> บาท</h2>
                        </div>

                        <div class="flex flex-col gap-xs">
                            <label class="font-label-md text-xs text-on-surface-variant px-xs" for="cod-collected-actual">ระบุยอดเงินที่เก็บได้จริง (บาท)</label>
                            <div class="relative flex items-center">
                                <span class="material-symbols-outlined absolute left-md text-outline">payments</span>
                                <input class="w-full h-[52px] pl-[44px] pr-md bg-surface border border-outline-variant rounded-lg focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all text-sm font-bold font-monospace text-primary" id="cod-collected-actual" name="total" placeholder="0.00" required type="number" step="0.01" min="0"/>
                            </div>
                        </div>

                        <div class="flex flex-col gap-xs">
                            <label class="font-label-md text-xs text-on-surface-variant px-xs">วิธีการชำระเงิน</label>
                            <div class="flex flex-col gap-sm">
                                <label class="flex items-center justify-between p-md bg-surface border border-outline-variant rounded-xl cursor-pointer hover:border-primary transition-all">
                                    <div class="flex items-center gap-md">
                                        <span class="material-symbols-outlined text-outline">payments</span>
                                        <span class="font-bold text-sm">เงินสด</span>
                                    </div>
                                    <input type="radio" name="payment_method" value="เงินสด" checked class="text-primary focus:ring-primary h-5 w-5"/>
                                </label>
                                <label class="flex items-center justify-between p-md bg-surface border border-outline-variant rounded-xl cursor-pointer hover:border-primary transition-all">
                                    <div class="flex items-center gap-md">
                                        <span class="material-symbols-outlined text-outline">account_balance</span>
                                        <span class="font-bold text-sm">โอนเงิน</span>
                                    </div>
                                    <input type="radio" name="payment_method" value="โอนเงิน" class="text-primary focus:ring-primary h-5 w-5"/>
                                </label>
                                <label class="flex items-center justify-between p-md bg-surface border border-outline-variant rounded-xl cursor-pointer hover:border-primary transition-all">
                                    <div class="flex items-center gap-md">
                                        <span class="material-symbols-outlined text-outline">qr_code</span>
                                        <span class="font-bold text-sm">สแกน QR</span>
                                    </div>
                                    <input type="radio" name="payment_method" value="แสกน QR" class="text-primary focus:ring-primary h-5 w-5"/>
                                </label>
                            </div>
                        </div>

                        <!-- Camera Upload Proof of Payment (slip) -->
                        <div class="flex flex-col gap-sm">
                            <h3 class="text-on-surface text-xs font-bold px-xs">รูปภาพสลิป / หลักฐานชำระเงิน</h3>
                            <div class="photo-upload-dashed bg-white aspect-video rounded-xl flex flex-col items-center justify-center gap-md border-2 border-transparent active:scale-[0.98] transition-all cursor-pointer overflow-hidden relative group" id="photoUploadContainerCOD">
                                <div class="flex flex-col items-center justify-center gap-sm transition-transform group-hover:scale-105" id="uploadPlaceholderCOD">
                                    <div class="w-14 h-14 rounded-full bg-surface-container flex items-center justify-center text-primary shadow-sm">
                                        <span class="material-symbols-outlined text-[32px]">photo_camera</span>
                                    </div>
                                    <div class="text-center">
                                        <p class="text-on-surface text-xs font-bold">แตะเพื่อถ่ายรูปสลิปโอนเงิน</p>
                                        <p class="text-outline text-[10px] mt-1">ไฟล์รูปสลิป (สูงสุด 5MB)</p>
                                    </div>
                                </div>
                                <img alt="Preview" class="hidden absolute inset-0 w-full h-full object-cover" id="previewImageCOD"/>
                                <input accept="image/*" class="hidden" id="cameraInputCOD" name="photo_slip" type="file"/>
                            </div>
                        </div>

                        <button type="submit" class="w-full h-[56px] bg-primary text-on-primary font-bold rounded-xl flex items-center justify-center gap-2 active:scale-95 transition-all shadow-md mt-md">
                            <span class="material-symbols-outlined">arrow_forward</span> บันทึกแล้วกรอกชื่อผู้รับพัสดุ
                        </button>
                    </form>
                </div>

                <!-- VIEW 8: Pickup Confirmation Form -->
                <div id="view-confirm-pickup" class="flex flex-col w-full flex-1 hidden">
                    <form id="pickupSuccessForm" class="flex flex-col gap-lg" onsubmit="submitPickupConfirm(event)">
                        <div class="bg-surface-container-lowest border border-outline-variant p-md rounded-xl shadow-xs flex justify-between items-center">
                            <div>
                                <p class="text-[10px] text-on-surface-variant font-bold">รหัสผู้ว่าจ้าง / สาขา</p>
                                <h4 id="pickup-confirm-tracking" class="font-mono text-sm font-bold text-on-surface">-</h4>
                            </div>
                            <span class="bg-green-100 text-green-700 px-2.5 py-0.5 rounded text-[11px] font-bold">เข้ารับสำเร็จ</span>
                        </div>

                        <!-- Actual Pickup Quantity Input -->
                        <div class="flex flex-col gap-xs">
                            <label class="font-label-md text-xs text-on-surface-variant px-xs" for="pickup-amount">ระบุจำนวนพัสดุที่เข้ารับจริง (ชิ้น)</label>
                            <div class="relative flex items-center">
                                <span class="material-symbols-outlined absolute left-md text-outline">inventory_2</span>
                                <input class="w-full h-[52px] pl-[44px] pr-md bg-surface border border-outline-variant rounded-lg focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-all text-sm font-bold font-monospace text-primary" 
                                       id="pickup-amount" 
                                       name="amount" 
                                       placeholder="1" 
                                       required 
                                       type="number" 
                                       min="1"/>
                            </div>
                        </div>

                        <!-- Camera Upload Proof of Pickup -->
                        <div class="flex flex-col gap-sm">
                            <h3 class="text-on-surface text-xs font-bold px-xs">รูปภาพสินค้า / จุดเข้ารับพัสดุ</h3>
                            <div class="photo-upload-dashed bg-white aspect-video rounded-xl flex flex-col items-center justify-center gap-md border-2 border-transparent active:scale-[0.98] transition-all cursor-pointer overflow-hidden relative group" id="photoUploadContainerPickup">
                                <div class="flex flex-col items-center justify-center gap-sm transition-transform group-hover:scale-105" id="uploadPlaceholderPickup">
                                    <div class="w-14 h-14 rounded-full bg-surface-container flex items-center justify-center text-primary shadow-sm">
                                        <span class="material-symbols-outlined text-[32px]">photo_camera</span>
                                    </div>
                                    <div class="text-center">
                                        <p class="text-on-surface text-xs font-bold">แตะเพื่อเปิดกล้องถ่ายสินค้า / หน้าร้านค้า</p>
                                        <p class="text-outline text-[10px] mt-1">รูปถ่ายพัสดุ (สูงสุด 5MB)</p>
                                    </div>
                                </div>
                                <img alt="Preview" class="hidden absolute inset-0 w-full h-full object-cover" id="previewImagePickup"/>
                                <input accept="image/*" capture="environment" class="hidden" id="cameraInputPickup" name="photo" type="file"/>
                            </div>
                        </div>

                        <!-- GPS Metrics inside Form -->
                        <div class="grid grid-cols-2 gap-md py-xs text-[11px] text-on-surface-variant">
                            <div class="flex items-center gap-sm">
                                <span class="material-symbols-outlined text-[16px] text-primary">location_on</span>
                                <div>
                                    <p class="font-bold text-[9px] uppercase tracking-wider">พิกัด GPS</p>
                                    <span id="pickup-gps" class="font-mono">กำลังค้นหา...</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-sm">
                                <span class="material-symbols-outlined text-[16px] text-primary">schedule</span>
                                <div>
                                    <p class="font-bold text-[9px] uppercase tracking-wider">เวลาเข้ารับ</p>
                                    <span id="pickup-time" class="font-mono">--:--:--</span>
                                </div>
                            </div>
                        </div>

                        <button type="submit" id="pickupSubmitBtn" class="w-full h-[56px] bg-primary text-on-primary font-bold rounded-xl flex items-center justify-center gap-2 active:scale-95 transition-all shadow-md mt-md">
                            <span class="material-symbols-outlined">check_circle</span> ยืนยันเข้ารับสินค้าเรียบร้อย
                        </button>
                    </form>
                </div>

                <!-- VIEW 9: Simulated Map View -->
                <div id="view-map" class="flex flex-col w-full flex-1 hidden">
                    <div class="relative w-full h-80 rounded-2xl overflow-hidden border border-outline-variant bg-slate-200 mb-lg">
                        <!-- Simulated Map Elements -->
                        <div class="absolute inset-0 flex items-center justify-center">
                            <span class="material-symbols-outlined text-[128px] text-slate-400 opacity-20">navigation</span>
                        </div>
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-900/60 to-transparent"></div>
                        
                        <div class="absolute bottom-md left-md right-md flex items-center justify-between text-white">
                            <div>
                                <h4 id="map-customer-name" class="font-bold text-sm">คุณสุรชัย วงศ์สุวรรณ</h4>
                                <p id="map-tracking-no" class="text-xs opacity-80">พัสดุ: #TH-9020148</p>
                            </div>
                            <span class="bg-secondary-container text-on-secondary-container px-2 py-0.5 rounded font-bold text-[10px]">กำลังนำทาง</span>
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-2 gap-md mb-lg">
                        <div class="bg-surface-container-low p-md rounded-lg border border-outline-variant/30 text-xs">
                            <p class="text-on-surface-variant mb-0.5">เวลาถึงโดยประมาณ (ETA)</p>
                            <div class="flex items-baseline gap-xs">
                                <span class="text-lg font-bold text-primary">14:45</span>
                                <span class="text-[10px] text-primary font-medium">(12 นาที)</span>
                            </div>
                        </div>
                        <div class="bg-surface-container-low p-md rounded-lg border border-outline-variant/30 text-xs">
                            <p class="text-on-surface-variant mb-0.5">ระยะทางที่เหลือ</p>
                            <div class="flex items-baseline gap-xs">
                                <span class="text-lg font-bold text-on-surface">4.2</span>
                                <span class="text-xs text-on-surface-variant">กม.</span>
                            </div>
                        </div>
                    </div>

                    <div class="flex gap-md">
                        <a id="map-call-btn" href="tel:" class="flex-1 bg-white border border-primary text-primary h-[50px] rounded-lg flex items-center justify-center gap-sm font-bold active:scale-95 transition-all text-decoration-none text-sm shadow-sm">
                            <span class="material-symbols-outlined text-[18px]">call</span> โทรหาลูกค้า
                        </a>
                        <a id="map-external-link" href="#" target="_blank" class="flex-[1.5] bg-primary text-on-primary h-[50px] rounded-lg flex items-center justify-center gap-sm font-bold shadow-lg active:scale-95 transition-all text-decoration-none text-sm">
                            <span class="material-symbols-outlined text-[18px]">navigation</span> นำทางจริง (Google Maps)
                        </a>
                    </div>
                </div>

                <!-- VIEW 10: Profile Settings Screen -->
                <div id="view-profile" class="flex flex-col w-full flex-1 hidden">
                    <div class="bg-primary text-on-primary pt-xl pb-lg px-md text-center flex flex-col items-center gap-sm shadow-md rounded-xl">
                        <div class="relative">
                            <img class="w-24 h-24 rounded-full border-4 border-white object-cover shadow-lg" src="<?php echo htmlspecialchars(!empty($currentUser['avatar_url']) ? get_upload_url($currentUser['avatar_url']) : BASE_URL . 'images/avatar_placeholder.png'); ?>" alt="Driver Avatar"/>
                            <span class="material-symbols-outlined text-[24px] text-yellow-400 absolute bottom-0 right-0 bg-white rounded-full p-1 border border-primary shadow-md" style="font-variation-settings: 'FILL' 1;">check_circle</span>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold leading-tight"><?php echo htmlspecialchars($deliveryStaffName); ?></h2>
                            <p class="text-xs opacity-80 mt-1 font-bold">รหัสพนักงาน: TH-<?php echo str_pad($currentUser['id'], 6, '0', STR_PAD_LEFT); ?></p>
                        </div>
                    </div>

                    <div class="flex flex-col gap-lg mt-lg">
                        <div class="grid grid-cols-2 gap-md">
                            <div class="bg-surface-container-lowest border border-outline-variant p-md rounded-xl shadow-xs text-center flex flex-col items-center justify-center gap-xs">
                                <p class="text-xs text-on-surface-variant font-medium">งานจัดส่งสำเร็จ</p>
                                <div class="flex items-center gap-xs mt-0.5">
                                    <span class="material-symbols-outlined text-primary text-[20px]">local_shipping</span>
                                    <strong class="text-lg text-on-surface"><?php echo number_format(1280 + $completedCount); ?></strong>
                                </div>
                            </div>
                            <div class="bg-surface-container-lowest border border-outline-variant p-md rounded-xl shadow-xs text-center flex flex-col items-center justify-center gap-xs">
                                <p class="text-xs text-on-surface-variant font-medium">คะแนนความพึงพอใจ</p>
                                <div class="flex items-center gap-xs mt-0.5">
                                    <span class="material-symbols-outlined text-yellow-500 text-[20px]" style="font-variation-settings: 'FILL' 1;">star</span>
                                    <strong class="text-lg text-on-surface">4.95</strong>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-col bg-surface-container-lowest border border-outline-variant rounded-xl shadow-xs divide-y divide-outline-variant/30">
                            <div class="flex items-center justify-between p-md cursor-pointer hover:bg-surface-container-low transition-colors">
                                <div class="flex items-center gap-md">
                                    <span class="material-symbols-outlined text-primary text-[20px]">language</span>
                                    <span class="text-sm font-bold text-on-surface">ภาษาของแอป / Language</span>
                                </div>
                                <div class="flex items-center gap-xs text-outline text-xs">
                                    <span>ภาษาไทย</span>
                                    <span class="material-symbols-outlined text-sm">chevron_right</span>
                                </div>
                            </div>
                            <div class="flex items-center justify-between p-md cursor-pointer hover:bg-surface-container-low transition-colors">
                                <div class="flex items-center gap-md">
                                    <span class="material-symbols-outlined text-primary text-[20px]">notifications_active</span>
                                    <span class="text-sm font-bold text-on-surface">การแจ้งเตือนเสียงเปิด/ปิด</span>
                                </div>
                                <span class="material-symbols-outlined text-outline text-sm">chevron_right</span>
                            </div>
                        </div>

                        <a href="<?php echo BASE_URL; ?>logout.php" class="w-full bg-primary text-on-primary h-[52px] rounded-xl flex items-center justify-center gap-2 font-bold shadow-md hover:bg-primary-container active:scale-95 transition-all text-sm text-decoration-none mt-lg">
                            <span class="material-symbols-outlined">logout</span> ออกจากระบบ
                        </a>

                        <p class="text-center text-[10px] text-outline font-medium">เวอร์ชันแอป 2.5.0 (Build 2026)</p>
                    </div>
                </div>

            </div>

        </div>

        <!-- PWA Bottom Navigation Menu (Visible on Mobile only) -->
        <nav id="bottom-nav" class="sticky bottom-0 w-full z-40 rounded-t-xl bg-surface border-t border-outline-variant shadow-[0_-4px_12px_rgba(0,0,0,0.08)] flex justify-around items-center h-[72px] px-sm pb-safe md:hidden">
            <button onclick="switchTab('active')" id="nav-btn-active" class="flex flex-col items-center justify-center bg-primary/10 text-primary rounded-xl px-5 py-1.5 active:scale-90 transition-all">
                <span class="material-symbols-outlined" style="font-variation-settings: 'FILL' 1;">local_shipping</span>
                <span class="text-[11px] font-bold">ใควบคุม</span>
            </button>
            <button onclick="switchTab('history')" id="nav-btn-history" class="flex flex-col items-center justify-center text-on-surface-variant p-2 hover:bg-surface-container-high rounded-lg transition-colors active:scale-90">
                <span class="material-symbols-outlined">history</span>
                <span class="text-[11px] font-bold">ประวัติ</span>
            </button>
            <button onclick="switchView('profile')" id="nav-btn-profile" class="flex flex-col items-center justify-center text-on-surface-variant p-2 hover:bg-surface-container-high rounded-lg transition-colors active:scale-90">
                <span class="material-symbols-outlined">person</span>
                <span class="text-[11px] font-bold">โปรไฟล์</span>
            </button>
        </nav>

    </div>

    <!-- Client-side Scripts -->
    <script>
        // Data injected from database
        const activeVouchers = <?php echo json_encode($activeVouchers); ?>;
        const historyVouchers = <?php echo json_encode($historyVouchers); ?>;
        const deliveryStaffId = <?php echo json_encode($deliveryStaffId); ?>;
        
        const lockedStatuses = <?php echo json_encode($locked_statuses); ?>;
        const completedStatuses = <?php echo json_encode($completed_statuses); ?>;
        const issueStatuses = <?php echo json_encode($issue_statuses); ?>;

        // States
        let currentTab = 'active'; // 'active' or 'history'
        let currentSubTab = 'PK1'; // 'PK1' for pickup, 'PK3' for delivery
        let currentView = 'dashboard';
        let viewHistoryStack = [];
        let selectedVoucher = null;
        let selectedJob = null;
        let activeConfirmStatus = '';

        function switchSubTab(subTabName) {
            currentSubTab = subTabName;
            
            const btnPK1 = document.getElementById('sub-tab-PK1');
            const btnPK3 = document.getElementById('sub-tab-PK3');
            
            if (subTabName === 'PK1') {
                btnPK1.className = "flex-1 h-9 rounded-lg font-bold text-xs border border-green-200 text-green-700 bg-green-50 flex items-center justify-center gap-1 active:scale-95 transition-all";
                btnPK3.className = "flex-1 h-9 rounded-lg font-bold text-xs border border-outline-variant text-on-surface bg-surface flex items-center justify-center gap-1 active:scale-95 transition-all";
            } else {
                btnPK1.className = "flex-1 h-9 rounded-lg font-bold text-xs border border-outline-variant text-on-surface bg-surface flex items-center justify-center gap-1 active:scale-95 transition-all";
                btnPK3.className = "flex-1 h-9 rounded-lg font-bold text-xs border border-blue-200 text-blue-700 bg-blue-50 flex items-center justify-center gap-1 active:scale-95 transition-all";
            }
            
            // If the selected voucher is not matching the sub-tab, clear selection and go to dashboard
            if (selectedVoucher) {
                const isPK3 = selectedVoucher.control_number.startsWith('PK3');
                const isPK1 = !isPK3;
                if ((subTabName === 'PK1' && !isPK1) || (subTabName === 'PK3' && !isPK3)) {
                    selectedVoucher = null;
                    switchView('dashboard');
                }
            }
            
            renderVouchersList();
        }

        // Signature states
        let signaturePad, signaturePadCanvas;
        let drawing = false;
        let lastX = 0, lastY = 0;

        document.addEventListener('DOMContentLoaded', function() {
            setupPhotoUpload('photoUploadContainerSuccess', 'cameraInputSuccess', 'previewImageSuccess', 'uploadPlaceholderSuccess');
            setupPhotoUpload('photoUploadContainerPickup', 'cameraInputPickup', 'previewImagePickup', 'uploadPlaceholderPickup');
            setupPhotoUpload('photoUploadContainerFail', 'cameraInputFail', 'previewImageFail', 'uploadPlaceholderFail');
            setupPhotoUpload('photoUploadContainerCOD', 'cameraInputCOD', 'previewImageCOD', 'uploadPlaceholderCOD');

            initSignaturePad();
            initGPS();
            initTimeTickers();
            
            // Initial render
            switchTab('active');
        });

        // Setup image previews helper
        function setupPhotoUpload(containerId, inputId, previewId, placeholderId) {
            const container = document.getElementById(containerId);
            const fileInput = document.getElementById(inputId);
            const preview = document.getElementById(previewId);
            const placeholder = document.getElementById(placeholderId);

            if (container && fileInput) {
                container.addEventListener('click', () => fileInput.click());
                fileInput.addEventListener('change', function(e) {
                    if (this.files && this.files[0]) {
                        const reader = new FileReader();
                        reader.onload = function(evt) {
                            preview.src = evt.target.result;
                            preview.classList.remove('hidden');
                            placeholder.classList.add('hidden');
                        };
                        reader.readAsDataURL(this.files[0]);
                    }
                });
            }
        }

        // Live Clock Ticker
        function initTimeTickers() {
            function updateClock() {
                const now = new Date();
                const timeStr = now.toLocaleTimeString('th-TH', { 
                    hour: '2-digit', 
                    minute: '2-digit', 
                    second: '2-digit',
                    hour12: false 
                });
                
                const timeSuccess = document.getElementById('success-time');
                if (timeSuccess) timeSuccess.textContent = timeStr;
                
                const timePickup = document.getElementById('pickup-time');
                if (timePickup) timePickup.textContent = timeStr;
            }
            setInterval(updateClock, 1000);
            updateClock();
        }

        // GPS Coordinates detection
        function initGPS() {
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(position => {
                    const lat = position.coords.latitude.toFixed(5);
                    const lng = position.coords.longitude.toFixed(5);
                    const coords = `${lat}, ${lng}`;
                    
                    const gpsSuccess = document.getElementById('success-gps');
                    if (gpsSuccess) gpsSuccess.textContent = coords;
                    
                    const gpsPickup = document.getElementById('pickup-gps');
                    if (gpsPickup) gpsPickup.textContent = coords;
                }, err => {
                    console.log('GPS coordinate capture failed or blocked.', err);
                });
            }
        }

        // Signature Canvas Pad
        function resizeSignatureCanvas() {
            if (!signaturePadCanvas) return;
            const container = signaturePadCanvas.parentElement;
            if (container && container.clientWidth > 0 && container.clientHeight > 0) {
                signaturePadCanvas.width = container.clientWidth;
                signaturePadCanvas.height = container.clientHeight;
                
                const placeholder = document.getElementById('signature-pad-placeholder');
                if (placeholder && checkCanvasEmpty()) {
                    placeholder.classList.remove('hidden');
                }
            }
        }

        function initSignaturePad() {
            signaturePadCanvas = document.getElementById('signature-pad');
            if (!signaturePadCanvas) return;
            
            signaturePad = signaturePadCanvas.getContext('2d');
            resizeSignatureCanvas();

            const placeholder = document.getElementById('signature-pad-placeholder');

            function startDraw(x, y) {
                drawing = true;
                [lastX, lastY] = [x, y];
                if (placeholder) placeholder.classList.add('hidden');
            }

            // Mouse
            signaturePadCanvas.addEventListener('mousedown', e => startDraw(e.offsetX, e.offsetY));
            signaturePadCanvas.addEventListener('mouseup', () => drawing = false);
            signaturePadCanvas.addEventListener('mouseout', () => drawing = false);
            signaturePadCanvas.addEventListener('mousemove', e => {
                if (!drawing) return;
                draw(e.offsetX, e.offsetY);
            });
            
            // Touch screen support
            signaturePadCanvas.addEventListener('touchstart', e => {
                const touch = e.touches[0];
                const rect = signaturePadCanvas.getBoundingClientRect();
                startDraw(touch.clientX - rect.left, touch.clientY - rect.top);
                e.preventDefault();
            });
            signaturePadCanvas.addEventListener('touchend', () => drawing = false);
            signaturePadCanvas.addEventListener('touchmove', e => {
                if (!drawing) return;
                const touch = e.touches[0];
                const rect = signaturePadCanvas.getBoundingClientRect();
                draw(touch.clientX - rect.left, touch.clientY - rect.top);
                e.preventDefault();
            });

            // Clear button
            document.getElementById('clear-signature').addEventListener('click', () => {
                signaturePad.clearRect(0, 0, signaturePadCanvas.width, signaturePadCanvas.height);
                if (placeholder) placeholder.classList.remove('hidden');
            });
        }

        function draw(x, y) {
            signaturePad.lineWidth = 3;
            signaturePad.lineCap = 'round';
            signaturePad.strokeStyle = '#181c22';
            signaturePad.beginPath();
            signaturePad.moveTo(lastX, lastY);
            signaturePad.lineTo(x, y);
            signaturePad.stroke();
            [lastX, lastY] = [x, y];
        }

        function checkCanvasEmpty() {
            if (!signaturePadCanvas) return true;
            const blank = document.createElement('canvas');
            blank.width = signaturePadCanvas.width;
            blank.height = signaturePadCanvas.height;
            return signaturePadCanvas.toDataURL() === blank.toDataURL();
        }

        function getOrderTypeBadgeJS(orderNo) {
            if (!orderNo) return '';
            orderNo = orderNo.trim();
            if (orderNo.toUpperCase().startsWith('SO1-')) {
                return '<span class="inline-flex items-center gap-1 bg-green-50 text-green-700 border border-green-200 text-[10px] px-2 py-0.5 rounded-full font-medium"><span class="w-1.5 h-1.5 rounded-full bg-green-600"></span>ต้นทาง</span>';
            } else if (orderNo.toUpperCase().startsWith('SO2-')) {
                return '<span class="inline-flex items-center gap-1 bg-blue-50 text-blue-700 border border-blue-200 text-[10px] px-2 py-0.5 rounded-full font-medium"><span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>ปลายทาง</span>';
            } else if (orderNo.toUpperCase().startsWith('SO3-')) {
                return '<span class="inline-flex items-center gap-1 bg-amber-50 text-amber-700 border border-amber-200 text-[10px] px-2 py-0.5 rounded-full font-medium"><span class="w-1.5 h-1.5 rounded-full bg-amber-600"></span>เครดิต</span>';
            }
            return '';
        }

        // Date filter redirection
        function filterByDate(dateVal) {
            window.location.href = 'driver_app.php?job_date=' + dateVal;
        }

        // Switch between Active/History Vouchers Tabs
        function switchTab(tabName) {
            currentTab = tabName;
            
            // Update left panel header text
            const leftHeader = document.getElementById('left-pane-header');
            if (leftHeader) {
                leftHeader.textContent = (tabName === 'active') ? 'รายการใบควบคุม' : 'ประวัติใบควบคุมที่สำเร็จ';
            }

            const dateFilter = document.getElementById('job-date-filter');
            if (dateFilter) {
                if (tabName === 'active') {
                    dateFilter.classList.remove('hidden');
                } else {
                    dateFilter.classList.add('hidden');
                }
            }

            const subTabs = document.getElementById('sub-tabs-container');
            if (subTabs) {
                if (tabName === 'active') {
                    subTabs.classList.remove('hidden');
                } else {
                    subTabs.classList.add('hidden');
                }
            }

            renderVouchersList();
            switchView('dashboard');
        }

        // Render Vouchers List on the left pane
        function getVoucherCardHtml(v) {
            const percent = v.total_jobs > 0 ? Math.round((v.completed_jobs / v.total_jobs) * 100) : 0;
            let badgeClass = "bg-yellow-100 text-yellow-850 border border-yellow-250";
            let statusText = "รอเดินทริป";
            if (v.control_sheet_status === 'Start trip') {
                badgeClass = "bg-blue-100 text-blue-800 border border-blue-200 animate-pulse";
                statusText = "กำลังเดินทาง";
            } else if (v.control_sheet_status === 'Finish trip' || v.control_sheet_status === 'End trip') {
                badgeClass = "bg-green-100 text-green-800 border border-green-200";
                statusText = "เสร็จสิ้นทริป";
            }

            const isSelected = selectedVoucher && selectedVoucher.control_number === v.control_number;
            const selectedClass = isSelected ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'border-outline-variant hover:border-primary/40';

            // Custom display for unassigned vouchers
            let displayVoucherNo = v.control_number;
            if (v.control_number === 'PK1_UNASSIGNED') {
                displayVoucherNo = 'งานไม่มีใบควบคุม (รับ)';
            } else if (v.control_number === 'PK3_UNASSIGNED') {
                displayVoucherNo = 'งานไม่มีใบควบคุม (ส่ง)';
            }
            const voucherLabel = (displayVoucherNo.indexOf('งานไม่มี') !== -1) ? displayVoucherNo : '#' + displayVoucherNo;

            // เฉพาะงานเข้ารับให้แสดง ชื่อจุดเข้ารับ เบอร์โทร ที่อยู่
            let extraInfoHtml = '';
            const isPK1Voucher = v.control_number.startsWith('PK1') || v.control_number === 'PK1_UNASSIGNED';
            if (isPK1Voucher && v.items && v.items.length > 0) {
                const jobsInfo = v.items.map(item => {
                    const branchCode = item.branch_code ? `[${item.branch_code}] ` : '';
                    const locName = item.location_name || item.branch_name || '-';
                    const contactInfo = (item.contact_name && item.contact_name !== '-') ? ` (${item.contact_name})` : '';
                    const displayName = `${branchCode}${locName}${contactInfo}`;
                    const phone = item.phone || item.loc_phone || '-';
                    const address = item.loc_address || item.address || '-';
                    return `
                        <div class="mt-xs text-xs bg-surface-container-low p-sm rounded-lg border border-outline-variant/20 flex flex-col gap-xs select-text" onclick="event.stopPropagation()">
                            <div class="flex items-center gap-xs font-bold text-on-surface">
                                <span class="material-symbols-outlined text-[16px] text-green-600">store</span>
                                <span class="line-clamp-1">${displayName}</span>
                            </div>
                            <div class="flex items-center gap-xs text-on-surface-variant font-medium">
                                <span class="material-symbols-outlined text-[16px] text-primary">call</span>
                                <a href="tel:${phone}" class="text-primary hover:underline font-mono">${phone}</a>
                            </div>
                            <div class="flex items-start gap-xs text-on-surface-variant text-[11px]">
                                <span class="material-symbols-outlined text-[16px] text-error flex-shrink-0">location_on</span>
                                <div class="flex flex-col">
                                    <span class="line-clamp-2">${address}</span>
                                    ${(function() {
                                        const mapLink = String(item.location_link || item.loc_link || '').trim();
                                        if (mapLink) {
                                            const mapUrl = mapLink.startsWith('http') ? mapLink : 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(mapLink);
                                            return `
                                                <a href="${mapUrl}" target="_blank" class="flex items-center gap-xs text-primary hover:underline font-bold text-[10px] mt-xs" onclick="event.stopPropagation()">
                                                    <span class="material-symbols-outlined text-[12px]">navigation</span> นำทางแผนที่
                                                </a>
                                            `;
                                        }
                                        return '';
                                    })()}
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
                extraInfoHtml = `<div class="flex flex-col gap-xs mt-xs">${jobsInfo}</div>`;
            }

            return `
                <div onclick="selectVoucher('${v.control_number}')" class="bg-surface-container-lowest border rounded-xl p-md shadow-sm flex flex-col gap-sm cursor-pointer transition-all select-none ${selectedClass}">
                    <div class="flex justify-between items-start">
                        <span class="font-mono text-xs font-bold text-outline">${voucherLabel}</span>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold ${badgeClass}">${statusText}</span>
                    </div>
                    <h4 class="font-bold text-on-surface text-sm">รอบวิ่งวันที่: ${new Date(v.job_date).toLocaleDateString('th-TH')}</h4>
                    ${extraInfoHtml}
                    
                    <div class="w-full bg-slate-200 h-2 rounded-full overflow-hidden mt-1">
                        <div class="bg-primary h-full transition-all duration-300" style="width: ${percent}%"></div>
                    </div>
                    <div class="flex justify-between items-center text-[10px] text-on-surface-variant mt-1 font-bold">
                        <span>ความคืบหน้า: ${v.completed_jobs}/${v.total_jobs} จุดงาน (${percent}%)</span>
                    </div>

                    <div class="flex justify-between items-center text-xs border-t border-outline-variant/30 pt-sm mt-xs">
                        <span class="text-outline flex items-center gap-1">
                            <span class="material-symbols-outlined text-[14px]">payments</span>
                            COD: <span class="text-error font-bold">฿${v.total_cod.toLocaleString('th-TH', {minimumFractionDigits: 2})}</span>
                        </span>
                        <span class="text-outline font-bold">ค่าเที่ยว: ฿${v.total_cost.toLocaleString('th-TH', {minimumFractionDigits: 2})}</span>
                    </div>
                </div>
            `;
        }

        function renderVouchersList() {
            const container = document.getElementById('vouchers-list-container');
            if (!container) return;
            container.innerHTML = '';

            const vouchers = (currentTab === 'active') ? activeVouchers : historyVouchers;

            // Update badge counts for active tab
            const pk1All = activeVouchers.filter(v => v.control_number.startsWith('PK1'));
            const pk3All = activeVouchers.filter(v => v.control_number.startsWith('PK3'));
            const otherAll = activeVouchers.filter(v => !v.control_number.startsWith('PK1') && !v.control_number.startsWith('PK3'));

            const badgePK1 = document.getElementById('pk1-count-badge');
            const badgePK3 = document.getElementById('pk3-count-badge');
            if (badgePK1) badgePK1.textContent = pk1All.length + otherAll.length;
            if (badgePK3) badgePK3.textContent = pk3All.length;

            if (vouchers.length === 0) {
                container.innerHTML = `
                    <div class="text-center p-xl bg-surface-container-lowest border border-outline-variant rounded-xl shadow-sm">
                        <span class="material-symbols-outlined text-[48px] text-primary mb-2">local_shipping</span>
                        <h4 class="font-bold text-on-surface text-sm">ไม่มีใควบคุมในขณะนี้</h4>
                        <p class="text-xs text-on-surface-variant mt-1">รายการใควบคุมจะแสดงผลที่นี่เมื่อได้รับมอบหมาย</p>
                    </div>
                `;
                return;
            }

            if (currentTab === 'active') {
                if (currentSubTab === 'PK1') {
                    const displayVouchers = [...pk1All, ...otherAll];
                    if (displayVouchers.length === 0) {
                        container.innerHTML = `
                            <div class="text-center p-xl bg-surface-container-lowest border border-outline-variant rounded-xl shadow-sm">
                                <span class="material-symbols-outlined text-[48px] text-green-600 mb-2">hail</span>
                                <h4 class="font-bold text-on-surface text-sm">ไม่มีงานรับในขณะนี้</h4>
                                <p class="text-xs text-on-surface-variant mt-1">รายการใควบคุมงานรับ (PK1) จะแสดงผลที่นี่เมื่อได้รับมอบหมาย</p>
                            </div>
                        `;
                    } else {
                        container.innerHTML = `
                            <div class="space-y-sm">
                                ${displayVouchers.map(v => getVoucherCardHtml(v)).join('')}
                            </div>
                        `;
                    }
                } else if (currentSubTab === 'PK3') {
                    if (pk3All.length === 0) {
                        container.innerHTML = `
                            <div class="text-center p-xl bg-surface-container-lowest border border-outline-variant rounded-xl shadow-sm">
                                <span class="material-symbols-outlined text-[48px] text-blue-600 mb-2">local_shipping</span>
                                <h4 class="font-bold text-on-surface text-sm">ไม่มีงานส่งในขณะนี้</h4>
                                <p class="text-xs text-on-surface-variant mt-1">รายการใควบคุมงานส่ง (PK3) จะแสดงผลที่นี่เมื่อได้รับมอบหมาย</p>
                            </div>
                        `;
                    } else {
                        container.innerHTML = `
                            <div class="space-y-sm">
                                ${pk3All.map(v => getVoucherCardHtml(v)).join('')}
                            </div>
                        `;
                    }
                }
            } else {
                container.innerHTML = `
                    <div class="space-y-sm">
                        ${vouchers.map(v => getVoucherCardHtml(v)).join('')}
                    </div>
                `;
            }
        }

        // Select a Voucher
        function selectVoucher(voucherNo) {
            const list = (currentTab === 'active') ? activeVouchers : historyVouchers;
            selectedVoucher = list.find(v => v.control_number === voucherNo);
            
            // Re-render vouchers list to update selected styles
            renderVouchersList();
            
            // Render details on right pane
            renderVoucherDetail();
            switchView('voucher-detail');
        }

        // Render selected Voucher Details and Timeline
        function renderVoucherDetail() {
            const detailContainer = document.getElementById('view-voucher-detail');
            if (!detailContainer || !selectedVoucher) return;

            const v = selectedVoucher;
            const percent = v.total_jobs > 0 ? Math.round((v.completed_jobs / v.total_jobs) * 100) : 0;
            
            let badgeClass = "bg-yellow-100 text-yellow-800 border border-yellow-200";
            let statusText = "รอเดินทริป (Pending trip)";
            if (v.control_sheet_status === 'Start trip') {
                badgeClass = "bg-blue-100 text-blue-800 border border-blue-200";
                statusText = "กำลังเดินทาง (Start trip)";
            } else if (v.control_sheet_status === 'Finish trip' || v.control_sheet_status === 'End trip') {
                badgeClass = "bg-green-100 text-green-800 border border-green-200";
                statusText = "เสร็จสิ้นทริป (Finish trip)";
            }

            // Trip controls buttons HTML
            let controlButtonsHtml = '';
            if (v.control_sheet_status === 'Pending trip') {
                controlButtonsHtml = `
                    <button onclick="updateVoucherTripStatus('${v.control_number}', 'Start trip')" class="w-full h-[56px] bg-primary text-on-primary font-bold text-sm rounded-xl flex items-center justify-center gap-3 active:scale-[0.98] transition-all shadow-lg shadow-primary/20">
                        <span class="material-symbols-outlined">play_arrow</span> เริ่มต้นการเดินทาง (Start Trip)
                    </button>
                `;
            } else if (v.control_sheet_status === 'Start trip') {
                controlButtonsHtml = `
                    <button onclick="updateVoucherTripStatus('${v.control_number}', 'Finish trip')" class="w-full h-[56px] bg-green-600 text-white font-bold text-sm rounded-xl flex items-center justify-center gap-3 active:scale-[0.98] transition-all shadow-lg shadow-green-600/20">
                        <span class="material-symbols-outlined">check_circle</span> ปิดทริปการจัดส่งสำเร็จ (Finish Trip)
                    </button>
                `;
            } else {
                controlButtonsHtml = `
                    <div class="w-full p-md bg-green-50 border border-green-200 text-green-800 rounded-xl text-center font-bold text-sm flex items-center justify-center gap-2">
                        <span class="material-symbols-outlined text-[20px]">check_circle</span> ทริปการเดินรถเสร็จสมบูรณ์แล้ว
                    </div>
                `;
            }

            // Timeline items HTML
            let timelineHtml = '';
            v.items.forEach((item, idx) => {
                const isDelivery = (item.job_type === 'delivery');
                const status = item.pickup_status;
                const isCompleted = completedStatuses.includes(status);
                const isIssue = issueStatuses.includes(status);
                
                let markerClass = "border-2 border-outline-variant bg-white";
                let statusBadgeClass = "bg-gray-100 text-gray-700 border border-gray-200";
                let statusTextBadge = "รอดำเนินการ";
                let markerIcon = `<span class="w-2.5 h-2.5 rounded-full bg-outline"></span>`;

                if (isCompleted) {
                    markerClass = "bg-green-600 border-2 border-green-600 text-white flex items-center justify-center";
                    statusBadgeClass = "bg-green-100 text-green-700 border border-green-200";
                    statusTextBadge = "สำเร็จ";
                    markerIcon = `<span class="material-symbols-outlined text-[14px]">check</span>`;
                } else if (isIssue) {
                    markerClass = "bg-red-500 border-2 border-red-500 text-white flex items-center justify-center";
                    statusBadgeClass = "bg-red-100 text-red-700 border border-red-200";
                    statusTextBadge = "มีปัญหา";
                    markerIcon = `<span class="material-symbols-outlined text-[14px]">close</span>`;
                } else if (status === 'กำลังจัดส่ง') {
                    markerClass = "bg-blue-500 border-2 border-blue-500 text-white flex items-center justify-center animate-pulse";
                    statusBadgeClass = "bg-blue-100 text-blue-700 border border-blue-200";
                    statusTextBadge = "กำลังจัดส่ง";
                    markerIcon = `<span class="material-symbols-outlined text-[14px]">local_shipping</span>`;
                }

                let custName = '-';
                let contactLabel = '';
                if (isDelivery) {
                    custName = item.order_receiver || '-';
                } else {
                    const branchCode = item.branch_code ? `[${item.branch_code}] ` : '';
                    const locName = item.location_name || item.branch_name || '-';
                    custName = `${branchCode}${locName}`;
                    if (item.contact_name && item.contact_name !== '-') {
                        contactLabel = `<div class="text-[11px] text-on-surface-variant mt-1 font-bold">ผู้ติดต่อ: <span class="text-on-surface font-semibold">${item.contact_name}</span></div>`;
                    }
                }
                const custAddress = isDelivery ? item.order_receiver_address : (item.loc_address || item.address);
                const custPhone = isDelivery ? item.order_receiver_phone : item.phone;
                
                // Show update button only if trip status is 'Start trip'
                const isTripStarted = (v.control_sheet_status === 'Start trip');
                const showUpdateBtn = isTripStarted && !isCompleted && !isIssue;
                
                timelineHtml += `
                    <div class="relative flex gap-md pl-6 pb-8">
                        <!-- Vertical line -->
                        ${idx < v.items.length - 1 ? '<div class="absolute left-[35px] top-[24px] bottom-0 w-px border-l-2 border-dashed border-outline-variant"></div>' : ''}
                        
                        <!-- Marker Icon -->
                        <div class="absolute left-[24px] top-1 w-6 h-6 rounded-full ${markerClass} flex items-center justify-center shadow-sm z-10">
                            ${markerIcon}
                        </div>

                        <div class="flex-1 bg-surface-container-low border border-outline-variant/30 p-md rounded-xl shadow-xs flex flex-col gap-sm">
                            <div class="flex justify-between items-start">
                                <div>
                                    <span class="text-[10px] font-bold uppercase tracking-wider ${isDelivery ? 'text-blue-600' : 'text-green-600'}">จุดที่ ${idx + 1}: ${isDelivery ? 'จัดส่งพัสดุ (Delivery)' : 'เข้ารับพัสดุ (Pickup)'}</span>
                                    <h4 class="font-bold text-on-surface text-sm mt-0.5">${custName}</h4>
                                    ${contactLabel}
                                    ${item.order_no ? `<div class="text-[11px] text-on-surface-variant mt-1 font-bold">ออเดอร์: <span class="font-mono">${item.order_no}</span> ${getOrderTypeBadgeJS(item.order_no)}</div>` : ''}
                                </div>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold ${statusBadgeClass}">${statusTextBadge}</span>
                            </div>

                            <p class="text-xs text-on-surface-variant flex items-start gap-1">
                                <span class="material-symbols-outlined text-[16px] text-error flex-shrink-0">location_on</span>
                                <span class="line-clamp-2">${custAddress || '-'}</span>
                            </p>

                            ${!isDelivery && custPhone ? `
                            <p class="text-xs text-on-surface-variant flex items-center gap-1 font-semibold select-text" onclick="event.stopPropagation()">
                                <span class="material-symbols-outlined text-[16px] text-primary flex-shrink-0">call</span>
                                <a href="tel:${custPhone}" class="text-primary hover:underline font-mono">${custPhone}</a>
                            </p>
                            ` : ''}

                            <div class="flex justify-between items-center text-xs border-t border-outline-variant/30 pt-sm mt-xs">
                                <span class="font-bold text-on-surface">
                                    ${isDelivery && parseFloat(item.order_cod_amount) > 0 ? `COD: <span class="text-error">฿${parseFloat(item.order_cod_amount).toLocaleString('th-TH')}</span>` : (isDelivery ? '<span class="text-green-600">ชำระแล้ว</span>' : '<span class="text-blue-600">เข้ารับพัสดุ</span>')}
                                </span>
                                <div class="flex gap-2">
                                    <button onclick="openJobDetailsInVoucher(${item.id})" class="px-3 py-1.5 border border-primary text-primary font-bold rounded-lg text-xs active:scale-95 transition-all">ดูรายละเอียด</button>
                                    ${showUpdateBtn ? `<button onclick="openStatusUpdate(${item.id})" class="px-3 py-1.5 bg-primary text-on-primary font-bold rounded-lg text-xs active:scale-95 transition-all shadow-sm">อัปเดตสถานะ</button>` : ''}
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            });

            // Custom display for unassigned vouchers
            let displayVoucherNo = v.control_number;
            if (v.control_number === 'PK1_UNASSIGNED') {
                displayVoucherNo = 'งานไม่มีใบควบคุม (รับ)';
            } else if (v.control_number === 'PK3_UNASSIGNED') {
                displayVoucherNo = 'งานไม่มีใบควบคุม (ส่ง)';
            }
            const voucherLabel = (displayVoucherNo.indexOf('งานไม่มี') !== -1) ? displayVoucherNo : 'ใควบคุม: #' + displayVoucherNo;

            detailContainer.innerHTML = `
                <div class="space-y-md">
                    <!-- Voucher Info Header Card -->
                    <div class="bg-surface-container-lowest border border-outline-variant rounded-xl p-lg shadow-sm">
                        <div class="flex justify-between items-start mb-3">
                            <span class="px-3 py-1 rounded-lg text-label-md font-bold ${badgeClass}">${statusText}</span>
                            <span class="text-on-surface-variant text-label-md font-bold font-mono">${voucherLabel}</span>
                        </div>
                        <h2 class="text-headline-md text-primary mb-1 font-bold">แผนการเดินรถสำหรับวันนี้</h2>
                        <p class="text-on-surface-variant text-xs font-bold">กำหนดเดินทาง: ${new Date(v.job_date).toLocaleDateString('th-TH')}</p>
                        
                        <div class="w-full bg-slate-200 h-2.5 rounded-full overflow-hidden mt-md">
                            <div class="bg-primary h-full transition-all duration-300" style="width: ${percent}%"></div>
                        </div>
                        <p class="text-xs text-on-surface-variant mt-sm font-bold">ความคืบหน้าของทริป: เสร็จแล้ว ${v.completed_jobs} จากทั้งหมด ${v.total_jobs} จุดงาน (${percent}%)</p>
                    </div>

                    <!-- Stats Mini Widgets -->
                    <div class="grid grid-cols-2 gap-md">
                        <div class="bg-surface-container-lowest border border-outline-variant p-md rounded-xl shadow-xs text-center flex flex-col items-center justify-center gap-xs">
                            <p class="text-[11px] text-on-surface-variant font-bold">ยอดเงิน COD ทั้งหมด</p>
                            <div class="flex items-center gap-xs mt-0.5">
                                <span class="material-symbols-outlined text-primary text-[20px]">payments</span>
                                <strong class="text-base text-on-surface">฿${v.total_cod.toLocaleString('th-TH', {minimumFractionDigits: 2})}</strong>
                            </div>
                        </div>
                        <div class="bg-surface-container-lowest border border-outline-variant p-md rounded-xl shadow-xs text-center flex flex-col items-center justify-center gap-xs">
                            <p class="text-[11px] text-on-surface-variant font-bold">รายรับ/ค่าเที่ยวใควบคุม</p>
                            <div class="flex items-center gap-xs mt-0.5">
                                <span class="material-symbols-outlined text-green-600 text-[20px]">local_shipping</span>
                                <strong class="text-base text-on-surface">฿${v.total_cost.toLocaleString('th-TH', {minimumFractionDigits: 2})}</strong>
                            </div>
                        </div>
                    </div>

                    <!-- Trip Control Buttons -->
                    <div class="py-sm">
                        ${controlButtonsHtml}
                    </div>

                    <!-- Timeline Header -->
                    <h3 class="font-bold text-on-surface text-base px-xs pt-xs"><i class="fas fa-route text-primary me-2"></i>เส้นทางเดินรถและลำดับคิวงาน</h3>

                    <!-- Timeline Container -->
                    <div class="timeline-container pt-md">
                        ${v.items.length === 0 ? `
                            <div class="text-center p-xl bg-surface-container-lowest border border-outline-variant rounded-xl shadow-xs">
                                <p class="text-xs text-on-surface-variant">ไม่มีจุดงานในใควบคุมนี้</p>
                            </div>
                        ` : timelineHtml}
                    </div>
                </div>
            `;
        }

        // Open Job Detail inside Voucher context
        function openJobDetailsInVoucher(jobId) {
            if (!selectedVoucher) return;
            const job = selectedVoucher.items.find(j => j.id === jobId);
            if (!job) return;
            selectedJob = job;
            openJobDetails(jobId);
        }

        // Update Trip Status AJAX Call
        async function updateVoucherTripStatus(voucherNo, newStatus) {
            if (!confirm(`ต้องการที่จะอัปเดตสถานะทริปใควบคุมเป็น "${newStatus}" หรือไม่?`)) return;

            const syncInd = document.getElementById('sync-indicator');
            if (syncInd) syncInd.classList.remove('hidden');

            try {
                const response = await fetch('driver_app.php?action=update_trip_status', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        voucher_no: voucherNo,
                        status: newStatus
                    })
                });

                const result = await response.json();
                if (result.success) {
                    alert('อัปเดตทริปการเดินรถเรียบร้อย!');
                    window.location.reload();
                } else {
                    throw new Error(result.error || 'เกิดข้อผิดพลาดในการอัปเดตทริป');
                }
            } catch (error) {
                alert('ข้อผิดพลาด: ' + error.message);
            } finally {
                if (syncInd) syncInd.classList.add('hidden');
            }
        }

        // Responsive View Switcher logic (SPA)
        function switchView(viewName) {
            if (viewName === 'dashboard') {
                viewHistoryStack = [];
            } else {
                if (viewHistoryStack[viewHistoryStack.length - 1] !== currentView) {
                    viewHistoryStack.push(currentView);
                }
            }

            const leftPane = document.getElementById('left-pane');
            const rightPane = document.getElementById('right-pane');
            const placeholder = document.getElementById('view-placeholder');
            
            const views = ['placeholder', 'voucher-detail', 'detail', 'status-update', 'confirm-success', 'confirm-fail', 'confirm-cod', 'confirm-pickup', 'map', 'profile'];
            
            // Hide all views in right pane
            views.forEach(v => {
                const el = document.getElementById('view-' + v);
                if (el) {
                    el.classList.add('hidden');
                    if (v === 'placeholder') {
                        el.classList.remove('md:flex');
                    }
                }
            });

            // Handle pane visibility dynamically based on viewport width
            if (window.innerWidth < 768) {
                // MOBILE MODE: Show either Left list or Right details, never both
                if (viewName === 'dashboard') {
                    leftPane.classList.remove('hidden');
                    rightPane.classList.add('hidden');
                } else {
                    leftPane.classList.add('hidden');
                    rightPane.classList.remove('hidden');
                    
                    const target = document.getElementById('view-' + viewName);
                    if (target) target.classList.remove('hidden');
                }
            } else {
                // DESKTOP MODE: Always keep list on left, and show content on right
                leftPane.classList.remove('hidden');
                rightPane.classList.remove('hidden');
                
                if (viewName === 'dashboard') {
                    if (placeholder) {
                        placeholder.classList.remove('hidden');
                        placeholder.classList.add('md:flex');
                    }
                } else {
                    const target = document.getElementById('view-' + viewName);
                    if (target) target.classList.remove('hidden');
                }
            }

            currentView = viewName;
            updateNavHighlights(viewName);

            // Configure app bars
            const appBar = document.getElementById('app-bar');
            const bottomNav = document.getElementById('bottom-nav');
            const backBtn = document.getElementById('back-button');
            const title = document.getElementById('app-bar-title');

            if (window.innerWidth < 768) {
                // Mobile toolbar configurations
                if (viewName === 'map') {
                    if (appBar) appBar.classList.add('hidden');
                    if (bottomNav) bottomNav.classList.add('hidden');
                } else if (['voucher-detail', 'detail', 'status-update', 'confirm-success', 'confirm-fail', 'confirm-cod', 'confirm-pickup'].includes(viewName)) {
                    if (appBar) appBar.classList.remove('hidden');
                    if (bottomNav) bottomNav.classList.add('hidden');
                    if (backBtn) backBtn.classList.remove('hidden');
                } else {
                    if (appBar) appBar.classList.remove('hidden');
                    if (bottomNav) bottomNav.classList.remove('hidden');
                    if (backBtn) backBtn.classList.add('hidden');
                }
            } else {
                // Desktop Web App Toolbar
                if (appBar) appBar.classList.remove('hidden');
                if (bottomNav) bottomNav.classList.add('hidden');
                if (backBtn) backBtn.classList.add('hidden');
            }

            // Set app bar titles
            if (title) {
                if (viewName === 'dashboard') title.textContent = 'แอปคนขับ - ใควบคุม';
                else if (viewName === 'voucher-detail') title.textContent = 'เส้นทางเดินรถและไทม์ไลน์';
                else if (viewName === 'detail') title.textContent = 'รายละเอียดงานย่อย';
                else if (viewName === 'status-update') title.textContent = 'อัปเดตความคืบหน้า';
                else if (viewName === 'confirm-success') title.textContent = 'ยืนยันจัดส่งสำเร็จ';
                else if (viewName === 'confirm-fail') title.textContent = 'บันทึกปัญหาจัดส่ง';
                else if (viewName === 'confirm-cod') title.textContent = 'เก็บเงินปลายทาง';
                else if (viewName === 'confirm-pickup') title.textContent = 'บันทึกเข้ารับสินค้า';
                else if (viewName === 'profile') title.textContent = 'โปรไฟล์คนขับ';
            }

            window.scrollTo(0, 0);

            if (viewName === 'confirm-success') {
                setTimeout(resizeSignatureCanvas, 100);
            }
        }

        // Navigation highlights tabs sync
        function updateNavHighlights(viewName) {
            const navTabs = ['active', 'history', 'profile'];
            
            navTabs.forEach(tab => {
                const mobBtn = document.getElementById('nav-btn-' + tab);
                const deckBtn = document.getElementById('deck-btn-' + tab);
                
                if (mobBtn) {
                    mobBtn.className = "flex flex-col items-center justify-center text-on-surface-variant p-2 hover:bg-surface-container-high rounded-lg transition-colors active:scale-90";
                    const icon = mobBtn.querySelector('.material-symbols-outlined');
                    if (icon) icon.style.fontVariationSettings = "'FILL' 0";
                }
                
                if (deckBtn) {
                    deckBtn.className = "px-4 py-2 rounded-lg font-bold text-sm text-white/80 hover:bg-white/10 hover:text-white transition-all";
                }
            });

            let activeTab = null;
            if (viewName === 'dashboard' || viewName === 'voucher-detail' || viewName === 'detail') {
                activeTab = currentTab;
            } else if (viewName === 'profile') {
                activeTab = 'profile';
            }

            if (activeTab) {
                const mobBtn = document.getElementById('nav-btn-' + activeTab);
                if (mobBtn) {
                    mobBtn.className = "flex flex-col items-center justify-center bg-primary/10 text-primary rounded-xl px-5 py-1.5 active:scale-90 transition-all";
                    const icon = mobBtn.querySelector('.material-symbols-outlined');
                    if (icon) icon.style.fontVariationSettings = "'FILL' 1";
                }
                
                const deckBtn = document.getElementById('deck-btn-' + activeTab);
                if (deckBtn) {
                    deckBtn.className = "px-4 py-2 rounded-lg font-bold text-sm bg-white/20 text-white shadow-sm transition-all";
                }
            }
        }

        // Live resize listener
        window.addEventListener('resize', () => {
            switchView(currentView);
        });

        function goBack() {
            if (viewHistoryStack.length > 0) {
                const prev = viewHistoryStack.pop();
                switchView(prev);
            } else {
                switchView('dashboard');
            }
        }

        // View Job Detail Screen
        function openJobDetails(jobId) {
            const job = (selectedVoucher && selectedVoucher.items.find(j => j.id === jobId)) || activeVouchers.flatMap(v => v.items).find(j => j.id === jobId) || historyVouchers.flatMap(v => v.items).find(j => j.id === jobId);
            if (!job) return;
            selectedJob = job;

            const isDelivery = (job.job_type === 'delivery');
            let custName = '-';
            if (isDelivery) {
                custName = job.order_receiver || '-';
            } else {
                const branchCode = job.branch_code ? `[${job.branch_code}] ` : '';
                const locName = job.location_name || job.branch_name || '-';
                const contactInfo = (job.contact_name && job.contact_name !== '-') ? ` (${job.contact_name})` : '';
                custName = `${branchCode}${locName}${contactInfo}`;
            }
            const custPhone = isDelivery ? job.order_receiver_phone : job.phone;
            const custAddress = isDelivery ? job.order_receiver_address : (job.loc_address || job.address);
            
            const isCompleted = completedStatuses.includes(job.pickup_status);
            const isIssue = issueStatuses.includes(job.pickup_status);
            const isLocked = lockedStatuses.includes(job.pickup_status);

            // Populate View Detail fields
            document.getElementById('detail-job-id').textContent = 'JOB #' + (job.order_tracking_no || job.branch_code || job.id);
            document.getElementById('detail-job-title').textContent = isDelivery ? 'จัดส่งพัสดุ Express' : 'รับพัสดุเข้ารับ';
            document.getElementById('detail-job-reg-time').textContent = 'วันที่กำหนดจัดส่ง: ' + new Date(job.job_date).toLocaleDateString('th-TH');

            const orderContainer = document.getElementById('detail-job-order-no-container');
            if (orderContainer) {
                if (job.order_no) {
                    orderContainer.innerHTML = `<span class="text-on-surface-variant font-bold">เลขออเดอร์: </span><span class="font-mono font-bold text-primary">${job.order_no}</span> ${getOrderTypeBadgeJS(job.order_no)}`;
                    orderContainer.style.display = 'block';
                } else {
                    orderContainer.style.display = 'none';
                }
            }

            const statusBadge = document.getElementById('detail-job-status-badge');
            statusBadge.textContent = job.pickup_status;
            if (isCompleted) {
                statusBadge.className = 'bg-green-100 text-green-700 px-3 py-1 rounded-lg text-label-md font-bold';
            } else if (isIssue) {
                statusBadge.className = 'bg-red-100 text-red-700 px-3 py-1 rounded-lg text-label-md font-bold';
            } else {
                statusBadge.className = 'bg-secondary-container text-on-secondary-fixed-variant px-3 py-1 rounded-lg text-label-md font-bold';
            }

            const mapLink = String(job.location_link || job.loc_link || '').trim();
            let mapUrl = '';
            if (mapLink) {
                mapUrl = mapLink.startsWith('http') ? mapLink : 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(mapLink);
            }

            if (isDelivery) {
                document.getElementById('detail-job-origin-name').textContent = job.branch_name || 'สาขาจัดส่ง';
                document.getElementById('detail-job-origin-address').textContent = job.loc_address || job.address || '-';
                
                if (mapUrl) {
                    document.getElementById('detail-job-destination-name').innerHTML = `${custName || '-'} <a href="${mapUrl}" target="_blank" class="inline-flex items-center gap-xs text-primary hover:underline ml-xs text-xs font-normal"><span class="material-symbols-outlined text-[14px]">navigation</span>นำทาง</a>`;
                } else {
                    document.getElementById('detail-job-destination-name').textContent = custName || '-';
                }
                document.getElementById('detail-job-destination-address').textContent = custAddress || '-';
            } else {
                // สำหรับงานรับ (Pickup): ต้นทางคือร้านค้า/ผู้ส่ง ปลายทางคือ คลังสินค้ากลาง (DC)
                if (mapUrl) {
                    document.getElementById('detail-job-origin-name').innerHTML = `${custName || 'จุดเข้ารับพัสดุ'} <a href="${mapUrl}" target="_blank" class="inline-flex items-center gap-xs text-primary hover:underline ml-xs text-xs font-normal"><span class="material-symbols-outlined text-[14px]">navigation</span>นำทาง</a>`;
                } else {
                    document.getElementById('detail-job-origin-name').textContent = custName || 'จุดเข้ารับพัสดุ';
                }
                document.getElementById('detail-job-origin-address').textContent = custAddress || '-';
                
                document.getElementById('detail-job-destination-name').textContent = 'คลังสินค้ากลาง (DC)';
                document.getElementById('detail-job-destination-address').textContent = 'นำส่งพัสดุทั้งหมดกลับเข้าคลังสินค้า / ศูนย์กระจายสินค้า (DC)';
            }

            // Parcel specs
            document.getElementById('detail-job-parcel-qty').textContent = job.order_quantity || job.amount || '1';
            document.getElementById('detail-job-weight').textContent = 'น้ำหนัก ' + (job.order_weight || job.weight || '0.0') + ' กก.';

            const codCard = document.getElementById('detail-job-cod-card');
            if (isDelivery && parseFloat(job.order_cod_amount) > 0) {
                codCard.style.display = 'block';
                document.getElementById('detail-job-cod-amount').textContent = parseFloat(job.order_cod_amount).toLocaleString('th-TH');
            } else {
                codCard.style.display = 'none';
            }

            document.getElementById('detail-job-notes').textContent = job.notes ? `"${job.notes}"` : '"ไม่มีหมายเหตุสำหรับงานนี้"';
            document.getElementById('detail-call-btn').href = 'tel:' + custPhone;

            // Confirm buttons config
            const confirmBtn = document.getElementById('detail-confirm-btn');
            
            // Check if voucher trip status is started
            const parentVoucher = activeVouchers.find(v => v.items.some(j => j.id === job.id));
            const isTripStarted = parentVoucher && parentVoucher.control_sheet_status === 'Start trip';

            if (isLocked) {
                confirmBtn.disabled = true;
                confirmBtn.className = "w-full h-[56px] bg-green-600/30 text-green-700 font-bold rounded-xl flex items-center justify-center gap-3 cursor-not-allowed text-sm";
                confirmBtn.innerHTML = '<span class="material-symbols-outlined">check_circle</span> งานเสร็จสิ้นแล้ว';
                confirmBtn.onclick = null;
            } else if (!isTripStarted) {
                confirmBtn.disabled = true;
                confirmBtn.className = "w-full h-[56px] bg-gray-200 text-gray-500 font-bold rounded-xl flex items-center justify-center gap-3 cursor-not-allowed text-sm";
                confirmBtn.innerHTML = '<span class="material-symbols-outlined">warning</span> กรุณากดเริ่มเดินทางในใควบคุมก่อน';
                confirmBtn.onclick = null;
            } else {
                confirmBtn.disabled = false;
                confirmBtn.className = "w-full h-[56px] bg-primary text-on-primary font-bold rounded-xl flex items-center justify-center gap-3 active:scale-[0.98] transition-all shadow-lg shadow-primary/20 cursor-pointer text-sm";
                confirmBtn.innerHTML = `<span class="material-symbols-outlined">local_shipping</span> ดำเนินงานต่อ / อัปเดตสถานะ`;
                confirmBtn.onclick = () => openStatusUpdate(job.id);
            }

            switchView('detail');
        }

        // View Status Selection Screen
        function openStatusUpdate(jobId) {
            const job = activeVouchers.flatMap(v => v.items).find(j => j.id === jobId);
            if (!job) return;
            selectedJob = job;

            document.getElementById('status-update-tracking').textContent = 'ORDER #' + (job.order_tracking_no || job.branch_code || job.id);
            document.getElementById('status-update-badge').textContent = job.pickup_status;
            
            const isDelivery = (job.job_type === 'delivery');
            const custName = isDelivery ? job.order_receiver : (job.contact_name || job.branch_name);
            const custAddress = isDelivery ? job.order_receiver_address : (job.loc_address || job.address);

            document.getElementById('status-update-cust-name').textContent = custName || '-';
            document.getElementById('status-update-cust-address').textContent = custAddress || '-';

            const pickupOps = document.getElementById('status-options-pickup');
            const deliveryOps = document.getElementById('status-options-delivery');

            if (isDelivery) {
                pickupOps.classList.add('hidden');
                deliveryOps.classList.remove('hidden');

                const isDelivering = (job.pickup_status === 'กำลังจัดส่ง');
                const isDestination = (job.pickup_status === 'ถึงจุดหมาย');

                document.getElementById('status-check-delivering').className = isDelivering ? "material-symbols-outlined text-green-500" : "hidden";
                document.getElementById('status-check-destination').className = isDestination ? "material-symbols-outlined text-green-500" : "hidden";
            } else {
                deliveryOps.classList.add('hidden');
                pickupOps.classList.remove('hidden');
            }

            switchView('status-update');
        }

        // AJAX Action: immediate status save
        async function saveImmediateStatus(status) {
            if (!selectedJob) return;
            
            const syncInd = document.getElementById('sync-indicator');
            if (syncInd) syncInd.classList.remove('hidden');

            try {
                const response = await fetch('<?php echo BASE_URL; ?>api/update_job_status.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `job_id=${selectedJob.id}&new_status=${status}`
                });
                
                const result = await response.json();
                if (result.success) {
                    selectedJob.pickup_status = status;
                    window.location.reload();
                } else {
                    throw new Error(result.error || 'เกิดข้อผิดพลาดในการบันทึกสถานะ');
                }
            } catch (error) {
                alert('ข้อผิดพลาด: ' + error.message);
            } finally {
                if (syncInd) syncInd.classList.add('hidden');
            }
        }

        // Route status selection to wizards
        function routeToConfirmation(status) {
            if (!selectedJob) return;
            activeConfirmStatus = status;

            const isDelivery = (selectedJob.job_type === 'delivery');
            
            if (status === 'รถเข้ารับแล้ว') {
                if (isDelivery) {
                    const codAmt = parseFloat(selectedJob.order_cod_amount);
                    if (codAmt > 0) {
                        document.getElementById('cod-confirm-tracking').textContent = selectedJob.order_tracking_no || selectedJob.id;
                        document.getElementById('cod-amount-banner').textContent = codAmt.toLocaleString('th-TH', { minimumFractionDigits: 2 });
                        document.getElementById('cod-collected-actual').value = codAmt;
                        
                        document.getElementById('cameraInputCOD').value = '';
                        document.getElementById('previewImageCOD').classList.add('hidden');
                        document.getElementById('uploadPlaceholderCOD').classList.remove('hidden');

                        switchView('confirm-cod');
                    } else {
                        openDeliverySuccessConfirm();
                    }
                } else {
                    document.getElementById('pickup-confirm-tracking').textContent = selectedJob.branch_code || selectedJob.id;
                    
                    const qtyVal = selectedJob.order_quantity || selectedJob.amount || 1;
                    document.getElementById('pickup-amount').value = qtyVal;

                    document.getElementById('cameraInputPickup').value = '';
                    document.getElementById('previewImagePickup').classList.add('hidden');
                    document.getElementById('uploadPlaceholderPickup').classList.remove('hidden');

                    switchView('confirm-pickup');
                }
            } else if (status === 'ลูกค้าเลื่อนรับ' || status === 'รถไม่เข้ารับ') {
                document.getElementById('fail-confirm-tracking').textContent = selectedJob.order_tracking_no || selectedJob.id;
                document.getElementById('fail-notes').value = '';
                
                document.getElementById('cameraInputFail').value = '';
                document.getElementById('previewImageFail').classList.add('hidden');
                document.getElementById('uploadPlaceholderFail').classList.remove('hidden');

                switchView('confirm-fail');
            }
        }

        function openDeliverySuccessConfirm() {
            document.getElementById('success-confirm-tracking').textContent = selectedJob.order_tracking_no || selectedJob.id;
            document.getElementById('success-receiver-name').value = selectedJob.order_receiver || '';
            document.getElementById('success-receiver-phone').value = selectedJob.order_receiver_phone || '';

            document.getElementById('cameraInputSuccess').value = '';
            document.getElementById('previewImageSuccess').classList.add('hidden');
            document.getElementById('uploadPlaceholderSuccess').classList.remove('hidden');

            const clearBtn = document.getElementById('clear-signature');
            if (clearBtn) clearBtn.click();

            switchView('confirm-success');
        }

        function submitCODCollection(e) {
            e.preventDefault();
            openDeliverySuccessConfirm();
        }

        // Submit delivery success confirmation via AJAX
        async function submitDeliverySuccess(e) {
            e.preventDefault();
            if (!selectedJob) return;

            const submitBtn = document.getElementById('successSubmitBtn');
            const originalHtml = submitBtn.innerHTML;
            
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="animate-spin material-symbols-outlined text-[20px]">progress_activity</span> กำลังบันทึกข้อมูล...';

            const formData = new FormData();
            formData.append('job_id', selectedJob.id);
            formData.append('new_status', 'รถเข้ารับแล้ว');
            
            formData.append('receiver_name', document.getElementById('success-receiver-name').value);
            formData.append('receiver_phone', document.getElementById('success-receiver-phone').value);

            const codAmtInput = document.getElementById('cod-collected-actual');
            if (codAmtInput && codAmtInput.value) {
                formData.append('total', codAmtInput.value);
                const selectedMethod = document.querySelector('input[name="payment_method"]:checked');
                if (selectedMethod) {
                    formData.append('payment_method', selectedMethod.value);
                }
            }

            const imgInput = document.getElementById('cameraInputSuccess');
            if (imgInput.files && imgInput.files[0]) {
                formData.append('photo', imgInput.files[0]);
            }
            
            const codSlipInput = document.getElementById('cameraInputCOD');
            if (codSlipInput && codSlipInput.files && codSlipInput.files[0]) {
                formData.append('photo_slip', codSlipInput.files[0]);
            }

            if (!checkCanvasEmpty()) {
                formData.append('signature', signaturePadCanvas.toDataURL());
            }

            try {
                const response = await fetch('<?php echo BASE_URL; ?>api/update_job_status.php', {
                    method: 'POST',
                    body: formData
                });
                const res = await response.json();
                if (res.success) {
                    alert('บันทึกผลการจัดส่งพัสดุสำเร็จ!');
                    window.location.href = 'driver_app.php';
                } else {
                    throw new Error(res.error || 'เกิดข้อผิดพลาด');
                }
            } catch (err) {
                alert('ข้อผิดพลาด: ' + err.message);
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalHtml;
            }
        }

        // Submit failed delivery confirmation via AJAX
        async function submitDeliveryFail(e) {
            e.preventDefault();
            if (!selectedJob) return;

            const submitBtn = document.getElementById('failSubmitBtn');
            const originalHtml = submitBtn.innerHTML;
            
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="animate-spin material-symbols-outlined text-[20px]">progress_activity</span> กำลังบันทึก...';

            const formData = new FormData();
            formData.append('job_id', selectedJob.id);
            
            const dropdown = document.getElementById('fail-reason-dropdown');
            formData.append('new_status', activeConfirmStatus);
            formData.append('failure_reason', dropdown.value);
            formData.append('notes', document.getElementById('fail-notes').value);

            const imgInput = document.getElementById('cameraInputFail');
            if (imgInput.files && imgInput.files[0]) {
                formData.append('photo', imgInput.files[0]);
            }

            try {
                const response = await fetch('<?php echo BASE_URL; ?>api/update_job_status.php', {
                    method: 'POST',
                    body: formData
                });
                const res = await response.json();
                if (res.success) {
                    alert('บันทึกปัญหาจัดส่งเรียบร้อย');
                    window.location.href = 'driver_app.php';
                } else {
                    throw new Error(res.error || 'ไม่สามารถบันทึกข้อมูลได้');
                }
            } catch (err) {
                alert('ข้อผิดพลาด: ' + err.message);
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalHtml;
            }
        }

        // Submit pickup confirmation via AJAX
        async function submitPickupConfirm(e) {
            e.preventDefault();
            if (!selectedJob) return;

            const submitBtn = document.getElementById('pickupSubmitBtn');
            const originalHtml = submitBtn.innerHTML;
            
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="animate-spin material-symbols-outlined text-[20px]">progress_activity</span> กำลังบันทึก...';

            const formData = new FormData();
            formData.append('job_id', selectedJob.id);
            formData.append('new_status', 'รถเข้ารับแล้ว');
            
            const amountVal = document.getElementById('pickup-amount').value;
            formData.append('amount', amountVal);

            const imgInput = document.getElementById('cameraInputPickup');
            if (imgInput.files && imgInput.files[0]) {
                formData.append('photo', imgInput.files[0]);
            }

            try {
                const response = await fetch('<?php echo BASE_URL; ?>api/update_job_status.php', {
                    method: 'POST',
                    body: formData
                });
                const res = await response.json();
                if (res.success) {
                    alert('ยืนยันเข้ารับพัสดุเรียบร้อย!');
                    window.location.href = 'driver_app.php';
                } else {
                    throw new Error(res.error || 'ไม่สามารถบันทึกข้อมูลได้');
                }
            } catch (err) {
                alert('ข้อผิดพลาด: ' + err.message);
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalHtml;
            }
        }

        // Simulated Map View launch
        function openNavView() {
            if (!selectedJob) return;
            const job = selectedJob;
            
            const isDelivery = (job.job_type === 'delivery');
            const custName = isDelivery ? job.order_receiver : (job.contact_name || job.branch_name);
            const custPhone = isDelivery ? job.order_receiver_phone : job.phone;
            
            document.getElementById('map-customer-name').textContent = custName || '-';
            document.getElementById('map-tracking-no').textContent = 'พัสดุ: #' + (job.order_tracking_no || job.branch_code || job.id);
            document.getElementById('map-call-btn').href = 'tel:' + custPhone;
            
            const rawLink = String(job.location_link || job.loc_link || '').trim();
            let mapUrl = 'https://www.google.com/maps';
            if (rawLink) {
                mapUrl = rawLink.startsWith('http') ? rawLink : 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(rawLink);
            }
            document.getElementById('map-external-link').href = mapUrl;

            switchView('map');
        }

        // Barcode scan simulation
        function simulateBarcodeScan() {
            const barcode = prompt("พิมพ์/สแกนเลขบาร์โค้ด หรือหมายเลขพัสดุ (เช่น TH-902148):");
            if (barcode) {
                const cleaned = barcode.trim();
                let foundJob = null;
                let foundVoucher = null;

                // Search through active vouchers
                for (const v of activeVouchers) {
                    const match = v.items.find(j => (j.order_tracking_no === cleaned || j.branch_code === cleaned || String(j.id) === cleaned));
                    if (match) {
                        foundJob = match;
                        foundVoucher = v;
                        break;
                    }
                }

                if (foundJob && foundVoucher) {
                    selectVoucher(foundVoucher.control_number);
                    openJobDetailsInVoucher(foundJob.id);
                } else {
                    alert("ไม่พบเลขพัสดุ หรือบาร์โค้ด: " + cleaned + " ในแผนการเดินรถของคุณวันนี้");
                }
            }
        }
    </script>
</body>
</html>