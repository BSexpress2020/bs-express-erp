<?php
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/audit.php';

// จำกัดสิทธิ์เฉพาะผู้ดูแลระบบและฝ่ายบัญชีเท่านั้น
requireRole('admin', 'accounting');

$page_title = 'ตั้งค่ารหัส DC';
$pdo = getPDO();
$csrf_token = generateCsrfToken();

$search = trim($_GET['search'] ?? '');
$filter_match_type = trim($_GET['filter_match_type'] ?? '');
$pageSize = trim($_GET['page_size'] ?? '10');
if (!in_array($pageSize, ['10', '20', '50', '100', 'all'], true)) {
    $pageSize = '10';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$edit_id = (int) ($_GET['edit_id'] ?? 0);

$message = $_SESSION['dc_map_message'] ?? '';
$error = $_SESSION['dc_map_error'] ?? '';
unset($_SESSION['dc_map_message'], $_SESSION['dc_map_error']);

// โหลดข้อมูลศูนย์บัญชีทั้งหมดที่พร้อมใช้งานเพื่อทำ Dropdown ตัวเลือก
$accountingCenters = [];
try {
    $stmtC = $pdo->query(
        "SELECT id, center_code, center_name 
         FROM accounting_centers 
         WHERE status='active' AND deleted_at IS NULL 
         ORDER BY center_code COLLATE NOCASE ASC"
    );
    $accountingCenters = $stmtC->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error loading accounting centers: " . $e->getMessage());
}

$mapData = [
    'id' => 0,
    'match_type' => 'exact',
    'dc_code' => '',
    'center_code' => '',
    'note' => '',
];

// --- 1. บันทึกข้อมูล (Create/Update) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_map'])) {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['dc_map_error'] = 'การส่งข้อมูลไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
        header('Location: ' . BASE_URL . 'pages/accounting/dc_center_map.php');
        exit;
    }

    $mapData['id'] = (int) ($_POST['map_id'] ?? 0);
    $mapData['match_type'] = in_array($_POST['match_type'] ?? 'exact', ['exact', 'prefix'], true) ? $_POST['match_type'] : 'exact';
    $mapData['dc_code'] = strtoupper(trim($_POST['dc_code'] ?? ''));
    $mapData['center_code'] = trim($_POST['center_code'] ?? '');
    $mapData['note'] = trim($_POST['note'] ?? '');

    if ($mapData['dc_code'] === '' || $mapData['center_code'] === '') {
        $error = 'กรุณากรอกรหัส DC และเลือกศูนย์รายงานการเงิน';
    }

    if ($error === '') {
        try {
            if ($mapData['id'] > 0) {
                // ดึงข้อมูลเก่าเก็บเป็น Snapshot สำหรับ Audit Log
                $beforeStmt = $pdo->prepare('SELECT * FROM dc_center_map WHERE id = ?');
                $beforeStmt->execute([$mapData['id']]);
                $before = $beforeStmt->fetch(PDO::FETCH_ASSOC);
                if (!$before) {
                    throw new RuntimeException('ไม่พบรายการจับคู่ที่ต้องการแก้ไข');
                }

                $stmt = $pdo->prepare(
                    'UPDATE dc_center_map 
                        SET match_type = :match_type, 
                            dc_code = :dc_code, 
                            center_code = :center_code, 
                            note = :note 
                      WHERE id = :id'
                );
                $stmt->execute([
                    ':match_type' => $mapData['match_type'],
                    ':dc_code' => $mapData['dc_code'],
                    ':center_code' => $mapData['center_code'],
                    ':note' => $mapData['note'],
                    ':id' => $mapData['id'],
                ]);

                logActivity('update', 'dc_center_map', $mapData['id'], "แก้ไขการแมปปิ้ง DC: " . $mapData['dc_code'] . " -> " . $mapData['center_code'], [
                    'before' => $before,
                    'after' => $mapData
                ]);
                $_SESSION['dc_map_message'] = 'บันทึกการปรับปรุงข้อมูลการแมปปิ้ง DC สำเร็จ';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO dc_center_map (match_type, dc_code, center_code, note) 
                     VALUES (:match_type, :dc_code, :center_code, :note)'
                );
                $stmt->execute([
                    ':match_type' => $mapData['match_type'],
                    ':dc_code' => $mapData['dc_code'],
                    ':center_code' => $mapData['center_code'],
                    ':note' => $mapData['note'],
                ]);
                $newId = (int) $pdo->lastInsertId();

                logActivity('create', 'dc_center_map', $newId, "เพิ่มการแมปปิ้ง DC: " . $mapData['dc_code'] . " -> " . $mapData['center_code'], [
                    'after' => $mapData
                ]);
                $_SESSION['dc_map_message'] = 'เพิ่มการจับคู่รหัส DC สำเร็จ';
            }
            header('Location: ' . BASE_URL . 'pages/accounting/dc_center_map.php');
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'UNIQUE')) {
                $error = 'รหัส DC และประเภทการแมปนี้ถูกตั้งค่าไว้แล้วในระบบ';
            } else {
                $error = 'บันทึกข้อมูลไม่สำเร็จ: ' . $e->getMessage();
            }
            error_log('dc_center_map save error: ' . $e->getMessage());
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

// --- 2. ลบข้อมูล (Delete) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_map'])) {
    if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
        $_SESSION['dc_map_error'] = 'การส่งข้อมูลไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง';
        header('Location: ' . BASE_URL . 'pages/accounting/dc_center_map.php');
        exit;
    }

    $delete_id = (int) ($_POST['delete_id'] ?? 0);
    try {
        $beforeStmt = $pdo->prepare('SELECT * FROM dc_center_map WHERE id = ?');
        $beforeStmt->execute([$delete_id]);
        $before = $beforeStmt->fetch(PDO::FETCH_ASSOC);
        if ($before) {
            $stmt = $pdo->prepare('DELETE FROM dc_center_map WHERE id = ?');
            $stmt->execute([$delete_id]);

            logActivity('delete', 'dc_center_map', $delete_id, "ลบการแมปปิ้ง DC: " . $before['dc_code'] . " -> " . $before['center_code'], $before);
            $_SESSION['dc_map_message'] = 'ลบรายการตั้งค่านั้นสำเร็จ';
        } else {
            $_SESSION['dc_map_error'] = 'ไม่พบรายการที่ต้องการลบในระบบ';
        }
    } catch (PDOException $e) {
        error_log('dc_center_map delete error: ' . $e->getMessage());
        $_SESSION['dc_map_error'] = 'ไม่สามารถลบข้อมูลได้เนื่องจากระบบฐานข้อมูลขัดข้อง';
    }
    header('Location: ' . BASE_URL . 'pages/accounting/dc_center_map.php');
    exit;
}

// --- 3. โหลดข้อมูลแถวที่จะแก้ไข ---
if ($edit_id > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $stmt = $pdo->prepare('SELECT * FROM dc_center_map WHERE id = ?');
    $stmt->execute([$edit_id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        $mapData = array_merge($mapData, $existing);
    } else {
        $_SESSION['dc_map_error'] = 'ไม่พบรายการที่ต้องการแก้ไข';
        header('Location: ' . BASE_URL . 'pages/accounting/dc_center_map.php');
        exit;
    }
}

// --- 4. ดึงข้อมูลรายการทั้งหมดแบบฟิลเตอร์และค้นหา ---
$sql = 'SELECT * FROM dc_center_map WHERE 1=1';
$params = [];

if ($search !== '') {
    $sql .= ' AND (dc_code LIKE :search OR center_code LIKE :search OR note LIKE :search)';
    $params[':search'] = '%' . $search . '%';
}
if ($filter_match_type !== '') {
    $sql .= ' AND match_type = :match_type';
    $params[':match_type'] = $filter_match_type;
}

$sql .= ' ORDER BY match_type ASC, dc_code ASC';

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $allMaps = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error loading dc maps: " . $e->getMessage());
    $allMaps = [];
}

// การแบ่งหน้าข้อมูล (Pagination)
$totalRows = count($allMaps);
if ($pageSize === 'all') {
    $maps = $allMaps;
    $totalPages = 1;
    $page = 1;
} else {
    $perPage = (int) $pageSize;
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = max(1, min($page, $totalPages));
    $maps = array_slice($allMaps, ($page - 1) * $perPage, $perPage);
}

// ดึง Log กิจกรรมล่าสุดของการจัดการตารางนี้เพื่อแสดงที่ท้ายหน้าจอ
$auditLogs = [];
try {
    $auditStmt = $pdo->prepare(
        "SELECT l.*, u.username
         FROM activity_log l
         LEFT JOIN users u ON l.user_id = u.id
         WHERE l.entity = 'dc_center_map'
         ORDER BY l.created_at DESC
         LIMIT 10"
    );
    $auditStmt->execute();
    $auditLogs = $auditStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error loading audit logs: " . $e->getMessage());
}

// คำนวณสถิติ
$exactCount = 0;
$prefixCount = 0;
foreach ($allMaps as $row) {
    (($row['match_type'] ?? '') === 'exact') ? $exactCount++ : $prefixCount++;
}

$hasFilters = $search !== '' || $filter_match_type !== '';
$shouldOpenModal = isset($_GET['add']) || $mapData['id'] > 0 || ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_map']) && $error !== '');
$shouldRedirectOnClose = isset($_GET['add']) || ($mapData['id'] > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST');

function dcCenterMapUrl(array $overrides = []): string {
    $params = array_merge($_GET, $overrides);
    foreach ($params as $key => $value) {
        if ($value === '' || $value === null) {
            unset($params[$key]);
        }
    }
    unset($params['add'], $params['edit_id']);
    return BASE_URL . 'pages/accounting/dc_center_map.php' . ($params ? '?' . http_build_query($params) : '');
}

$pageSizeBaseUrl = dcCenterMapUrl(['page' => 1, 'page_size' => null]);
$pageSizeSeparator = str_contains($pageSizeBaseUrl, '?') ? '&' : '?';
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบบัญชี</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        .bs-dc-map-page { --surface: var(--bg-card); --soft: var(--bg-hover); --line: var(--border-color); --muted: var(--text-muted); }
        .bs-dc-map-page .d-flex, .bs-dc-map-modal .d-flex { display: flex; }
        .bs-dc-map-page .align-items-center { align-items: center; }
        .bs-dc-map-page .justify-content-between { justify-content: space-between; }
        .bs-dc-map-page .gap-2 { gap: .5rem; }
        .bs-dc-map-page .mb-3, .bs-dc-map-modal .mb-3 { margin-bottom: 1rem; }
        .bs-dc-map-page .mb-4 { margin-bottom: 1.5rem; }
        .bs-dc-map-page .mb-0 { margin-bottom: 0; }
        .bs-dc-map-page .p-0 { padding: 0; }
        .bs-dc-map-page .text-muted { color: var(--text-muted); }
        .bs-dc-map-page .text-center { text-align: center; }
        
        .bs-dc-map-page .form-label, .bs-dc-map-modal .form-label { 
            display: block; margin-bottom: .45rem; color: var(--text-muted); font-weight: 600; font-size: .9rem; 
        }
        .bs-dc-map-page .form-control, .bs-dc-map-page .form-select, .bs-dc-map-modal .form-control, .bs-dc-map-modal .form-select {
            width: 100%; min-height: 2.75rem; padding: .72rem .95rem; border: 1px solid var(--border-color); border-radius: var(--border-radius-md);
            background: var(--bg-input); color: var(--text-main); font-family: inherit; font-size: .95rem; box-sizing: border-box;
        }
        .bs-dc-map-page textarea.form-control, .bs-dc-map-modal textarea.form-control { min-height: 5rem; resize: vertical; }
        .bs-dc-map-page .btn-secondary, .bs-dc-map-modal .btn-secondary { background: var(--text-muted); color: #fff; }
        .bs-dc-map-page .btn-info { background: var(--info-color); color: #fff; }
        
        .bs-hero {
            display: flex; justify-content: space-between; gap: 1rem; align-items: center; padding: 1.25rem; margin-bottom: 1.25rem;
            border: 1px solid var(--line); border-radius: var(--border-radius-md); background: linear-gradient(135deg, rgba(25,118,210,.09), rgba(76,175,80,.08)), var(--surface); box-shadow: var(--box-shadow);
        }
        .bs-title { display: flex; align-items: center; gap: .85rem; margin: 0; }
        .bs-title-icon { display: inline-flex; align-items: center; justify-content: center; width: 2.75rem; height: 2.75rem; border-radius: var(--border-radius-md); background: var(--primary-color); color: #fff; }
        
        .bs-summary { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .75rem; min-width: min(100%, 500px); }
        .bs-summary-item { display: flex; align-items: center; gap: .75rem; border: 1px solid var(--line); border-radius: var(--border-radius-md); background: var(--surface); padding: .9rem 1rem; }
        .bs-summary-icon { display: inline-flex; align-items: center; justify-content: center; width: 2.35rem; height: 2.35rem; border-radius: var(--border-radius-md); background: var(--soft); color: var(--primary-color); }
        .bs-summary-label { color: var(--muted); font-size: .82rem; }
        .bs-summary-value { font-size: 1.35rem; font-weight: 700; line-height: 1.2; }
        
        .bs-actions { display: flex; gap: .75rem; flex-wrap: wrap; margin-top: 1rem; }
        .bs-filter-grid { display: grid; grid-template-columns: minmax(240px, 1fr) minmax(160px, .5fr) auto; gap: 1rem; align-items: end; }
        .bs-card-title { display: flex; justify-content: space-between; align-items: center; gap: 1rem; font-weight: 600; }
        .bs-table { min-width: 980px; }
        .bs-table th { background: var(--soft); white-space: nowrap; }
        .bs-code { color: var(--primary-color); font-weight: 700; white-space: nowrap; }
        
        .bs-match-badge { display: inline-flex; gap: .35rem; align-items: center; padding: .42rem .65rem; border-radius: 999px; font-size: .78rem; font-weight: 700; }
        .bs-match-badge::before { content: ""; width: .45rem; height: .45rem; border-radius: 999px; background: currentColor; }
        .bs-match-badge.exact { background: rgba(76,175,80,.14); color: var(--success-color); }
        .bs-match-badge.prefix { background: rgba(25,118,210,.14); color: var(--info-color); }
        
        .bs-actions-cell { display: inline-flex; gap: .4rem; white-space: nowrap; }
        .bs-actions-cell .btn { width: 2.25rem; height: 2.25rem; padding: 0; }
        .bs-actions-cell .btn i { margin-right: 0; }
        .bs-actions-cell form { margin: 0; }
        
        .bs-page-size { display: inline-flex; align-items: center; gap: .45rem; }
        .bs-page-size select { min-height: 2.25rem; padding: .35rem .65rem; min-width: 5.25rem; }
        .bs-pagination { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; padding: 1rem; border-top: 1px solid var(--line); color: var(--muted); }
        .bs-pagination-links { display: inline-flex; gap: .5rem; }
        .bs-pagination-links .btn[aria-disabled="true"] { opacity: .55; pointer-events: none; }
        
        .bs-modal { position: fixed; inset: 0; z-index: 1050; display: none; align-items: center; justify-content: center; padding: 1.5rem; }
        .bs-modal.is-open { display: flex; }
        .bs-modal-backdrop { position: absolute; inset: 0; background: rgba(20,24,31,.55); backdrop-filter: blur(3px); }
        .bs-modal-dialog { position: relative; z-index: 1; width: min(100%, 680px); max-height: calc(100vh - 3rem); overflow: hidden; background: var(--bg-card); border: 1px solid var(--border-color); border-radius: var(--border-radius-md); box-shadow: 0 24px 72px rgba(0,0,0,.28); }
        .bs-modal-header, .bs-modal-footer { display: flex; justify-content: space-between; align-items: center; gap: 1rem; padding: 1rem 1.25rem; border-color: var(--border-color); }
        .bs-modal-header { border-bottom: 1px solid var(--border-color); background: linear-gradient(135deg, rgba(25,118,210,.08), rgba(76,175,80,.07)), var(--bg-card); }
        .bs-modal-footer { border-top: 1px solid var(--border-color); justify-content: flex-end; }
        .bs-modal-body { max-height: calc(100vh - 12rem); overflow-y: auto; padding: 1.25rem; }
        .bs-modal-title { margin: 0; font-size: 1.1rem; font-weight: 700; }
        .bs-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 1rem; }
        
        .bs-empty { padding: 2.5rem 1rem; text-align: center; color: var(--muted); }
        .bs-toast { position: fixed; right: 1.25rem; top: 1.25rem; z-index: 1100; display: none; gap: .85rem; width: min(92vw, 420px); padding: 1rem; border: 1px solid var(--border-color); border-left: 5px solid var(--success-color); border-radius: var(--border-radius-md); background: var(--bg-card); box-shadow: 0 18px 48px rgba(0,0,0,.22); }
        .bs-toast.is-visible { display: flex; }
        
        @media (max-width: 991.98px) { 
            .bs-hero { align-items: stretch; flex-direction: column; } 
            .bs-summary, .bs-filter-grid { min-width: 0; grid-template-columns: repeat(2, minmax(0, 1fr)); } 
        }
        @media (max-width: 575.98px) { 
            .bs-summary, .bs-filter-grid, .bs-form-grid { grid-template-columns: 1fr; } 
            .bs-card-title { align-items: flex-start; flex-direction: column; } 
            .bs-modal { align-items: stretch; padding: .75rem; } 
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../../includes/_navbar.php'; ?>
    <?php include __DIR__ . '/../../includes/_accounting_nav.php'; ?>
    <div class="main-content-pusher" id="mainContentPusher">
        <div class="main-content-wrapper">
            <main class="container-fluid mt-4 bs-dc-map-page">
                <div class="bs-hero">
                    <div>
                        <h1 class="h3 bs-title">
                            <span class="bs-title-icon"><i class="fas fa-map-location-dot"></i></span>
                            <span><?php echo htmlspecialchars($page_title); ?></span>
                        </h1>
                        <p class="text-muted mb-0">ระบบแมปข้อมูลรหัส DC / เคาน์เตอร์ (จากไฟล์เครือข่าย) ไปยังศูนย์รายงานบัญชีแยกมิติ</p>
                        <div class="bs-actions">
                            <button type="button" class="btn btn-success" data-open-dc-modal><i class="fas fa-plus"></i> เพิ่มการแมป DC</button>
                            <a href="<?php echo BASE_URL; ?>pages/accounting/accounting_centers.php" class="btn btn-info"><i class="fas fa-building-columns"></i> ไปศูนย์รายงาน</a>
                        </div>
                    </div>
                    <div class="bs-summary">
                        <div class="bs-summary-item">
                            <span class="bs-summary-icon"><i class="fas fa-list-ol"></i></span>
                            <div>
                                <div class="bs-summary-label">ทั้งหมด</div>
                                <div class="bs-summary-value"><?php echo number_format($totalRows); ?></div>
                            </div>
                        </div>
                        <div class="bs-summary-item">
                            <span class="bs-summary-icon"><i class="fas fa-check-double"></i></span>
                            <div>
                                <div class="bs-summary-label">ตรงตัว (exact)</div>
                                <div class="bs-summary-value"><?php echo number_format($exactCount); ?></div>
                            </div>
                        </div>
                        <div class="bs-summary-item">
                            <span class="bs-summary-icon"><i class="fas fa-asterisk"></i></span>
                            <div>
                                <div class="bs-summary-label">ขึ้นต้นด้วย (prefix)</div>
                                <div class="bs-summary-value"><?php echo number_format($prefixCount); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>

                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="bs-filter-grid">
                            <input type="hidden" name="page_size" value="<?php echo htmlspecialchars($pageSize); ?>">
                            <div>
                                <label for="search" class="form-label">ค้นหาข้อมูล</label>
                                <input type="search" name="search" id="search" class="form-control" placeholder="ค้นหาจาก รหัส DC, รหัสศูนย์, บันทึก" value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div>
                                <label for="filter_match_type" class="form-label">ประเภทการแมป</label>
                                <select name="filter_match_type" id="filter_match_type" class="form-select">
                                    <option value="">ทั้งหมด</option>
                                    <option value="exact" <?php echo $filter_match_type === 'exact' ? 'selected' : ''; ?>>ตรงตัว (exact)</option>
                                    <option value="prefix" <?php echo $filter_match_type === 'prefix' ? 'selected' : ''; ?>>ขึ้นต้นด้วย (prefix)</option>
                                </select>
                            </div>
                            <div>
                                <button type="submit" class="btn btn-primary" style="min-height: 2.75rem;"><i class="fas fa-search me-1"></i> ค้นหา</button>
                                <?php if ($hasFilters): ?>
                                    <a href="<?php echo BASE_URL; ?>pages/accounting/dc_center_map.php" class="btn btn-secondary" style="min-height: 2.75rem; display: inline-flex; align-items: center; justify-content: center; margin-left: 0.25rem;"><i class="fas fa-rotate-left"></i> ล้างตัวกรอง</a>
                                <?php endif; ?>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header bg-transparent py-3">
                        <div class="bs-card-title">
                            <div>
                                <i class="fas fa-table me-2 text-muted"></i>รายการแผนผังการจับคู่รหัส DC (dc_center_map)
                            </div>
                            <div class="bs-page-size text-muted" style="font-size: 0.9rem;">
                                <span>แสดงแถว:</span>
                                <select class="form-select" onchange="window.location.href = '<?php echo $pageSizeBaseUrl . $pageSizeSeparator; ?>page_size=' + this.value">
                                    <?php foreach (['10', '20', '50', '100', 'all'] as $val): ?>
                                        <option value="<?php echo $val; ?>" <?php echo $pageSize === $val ? 'selected' : ''; ?>><?php echo $val === 'all' ? 'ทั้งหมด' : $val; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle bs-table mb-0">
                                <thead>
                                    <tr>
                                        <th style="width: 180px;">ประเภทการจับคู่</th>
                                        <th style="width: 220px;">รหัส DC (Quickwin Column M)</th>
                                        <th style="width: 300px;">ส่งยอดไปศูนย์รายงานบัญชี</th>
                                        <th>บันทึกช่วยจำ</th>
                                        <th style="width: 140px;" class="text-center">จัดการ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($maps)): ?>
                                        <tr>
                                            <td colspan="5">
                                                <div class="bs-empty">
                                                    <i class="fas fa-box-open fa-3x mb-3 text-muted"></i>
                                                    <p class="mb-0">ไม่พบข้อมูลความสัมพันธ์การจับคู่รหัส DC ในระบบ</p>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($maps as $row): ?>
                                            <tr>
                                                <td>
                                                    <span class="bs-match-badge <?php echo htmlspecialchars($row['match_type']); ?>">
                                                        <?php echo $row['match_type'] === 'exact' ? 'ตรงตัว' : 'ขึ้นต้นด้วย'; ?>
                                                    </span>
                                                </td>
                                                <td><code class="bs-code"><?php echo htmlspecialchars($row['dc_code']); ?></code></td>
                                                <td>
                                                    <span class="fw-semibold text-main"><?php echo htmlspecialchars($row['center_code']); ?></span>
                                                    <?php
                                                    // หาชื่อของศูนย์รายงานถ้าเชื่อมความสัมพันธ์ไว้
                                                    $cName = '';
                                                    foreach ($accountingCenters as $ac) {
                                                        if ($ac['center_code'] === $row['center_code']) {
                                                            $cName = $ac['center_name'];
                                                            break;
                                                        }
                                                    }
                                                    if ($cName) {
                                                        echo ' <span class="text-muted" style="font-size: 0.85rem;">(' . htmlspecialchars($cName) . ')</span>';
                                                    }
                                                    ?>
                                                </td>
                                                <td><span class="text-muted"><?php echo htmlspecialchars($row['note'] ?: '-'); ?></span></td>
                                                <td class="text-center">
                                                    <div class="bs-actions-cell">
                                                        <a href="<?php echo dcCenterMapUrl(['edit_id' => $row['id']]); ?>" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center justify-content-center" title="แก้ไขการแมปปิ้ง"><i class="fas fa-edit"></i></a>
                                                        
                                                        <form method="POST" onsubmit="return confirm('คุณแน่ใจหรือไม่ที่จะลบการจับคู่รหัส DC: <?php echo htmlspecialchars($row['dc_code']); ?> รายการนี้?');" style="display:inline-block;">
                                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                                            <input type="hidden" name="delete_id" value="<?php echo htmlspecialchars($row['id']); ?>">
                                                            <button type="submit" name="delete_map" class="btn btn-outline-danger btn-sm d-inline-flex align-items-center justify-content-center" title="ลบ"><i class="fas fa-trash-can"></i></button>
                                                        </form>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php if ($pageSize !== 'all' && $totalPages > 1): ?>
                        <div class="bs-pagination">
                            <div>แสดงแถวที่ <?php echo number_format((($page - 1) * (int)$pageSize) + 1); ?> ถึง <?php echo number_format(min($page * (int)$pageSize, $totalRows)); ?> จากทั้งหมด <?php echo number_format($totalRows); ?> แถว</div>
                            <div class="bs-pagination-links">
                                <a href="<?php echo dcCenterMapUrl(['page' => 1]); ?>" class="btn btn-outline-secondary btn-sm" aria-disabled="<?php echo $page === 1 ? 'true' : 'false'; ?>"><i class="fas fa-angles-left"></i></a>
                                <a href="<?php echo dcCenterMapUrl(['page' => $page - 1]); ?>" class="btn btn-outline-secondary btn-sm" aria-disabled="<?php echo $page === 1 ? 'true' : 'false'; ?>"><i class="fas fa-angle-left"></i></a>
                                <span class="btn btn-secondary btn-sm active" style="pointer-events: none;">หน้า <?php echo $page; ?>/<?php echo $totalPages; ?></span>
                                <a href="<?php echo dcCenterMapUrl(['page' => $page + 1]); ?>" class="btn btn-outline-secondary btn-sm" aria-disabled="<?php echo $page === $totalPages ? 'true' : 'false'; ?>"><i class="fas fa-angle-right"></i></a>
                                <a href="<?php echo dcCenterMapUrl(['page' => $totalPages]); ?>" class="btn btn-outline-secondary btn-sm" aria-disabled="<?php echo $page === $totalPages ? 'true' : 'false'; ?>"><i class="fas fa-angles-right"></i></a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- แสดงประวัติการทำกิจกรรมของตารางนี้ล่าสุด (Audit Logs) -->
                <div class="card mb-4">
                    <div class="card-header bg-transparent py-3">
                        <div class="fw-semibold"><i class="fas fa-clock-rotate-left me-2 text-muted"></i>ประวัติการบันทึกกิจกรรมล่าสุด (10 รายการล่าสุด)</div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0" style="font-size: 0.9rem;">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 200px;">วันเวลา</th>
                                        <th style="width: 140px;">กิจกรรม</th>
                                        <th>รายละเอียดการกระทำและผลกระทบ</th>
                                        <th style="width: 180px;">ผู้ทำรายการ</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($auditLogs)): ?>
                                        <tr><td colspan="4"><div class="bs-empty">ยังไม่มีบันทึกประวัติการเปลี่ยนแปลงสำหรับส่วนนี้</div></td></tr>
                                    <?php else: ?>
                                        <?php foreach ($auditLogs as $log): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($log['created_at']); ?></td>
                                                <td>
                                                    <?php
                                                    $act = $log['action'];
                                                    $badge = 'bg-secondary';
                                                    if ($act === 'create') $badge = 'bg-success';
                                                    elseif ($act === 'update') $badge = 'bg-info';
                                                    elseif ($act === 'delete') $badge = 'bg-danger';
                                                    ?>
                                                    <span class="badge <?php echo $badge; ?>"><?php echo htmlspecialchars($act); ?></span>
                                                </td>
                                                <td><?php echo htmlspecialchars($log['description'] ?: '-'); ?></td>
                                                <td><?php echo htmlspecialchars($log['username'] ?: 'System'); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>

            <!-- Popup Modal สำหรับการ เพิ่ม/แก้ไขความสัมพันธ์ (CRUD Form Dialog) -->
            <div id="dcMapModal" class="bs-modal<?php echo $shouldOpenModal ? ' is-open' : ''; ?>" role="dialog" aria-modal="true" aria-labelledby="dcMapModalTitle">
                <div class="bs-modal-backdrop" data-close-dc-modal></div>
                <div class="bs-modal-dialog">
                    <form method="POST">
                        <div class="bs-modal-header">
                            <div>
                                <h2 class="bs-modal-title" id="dcMapModalTitle"><?php echo $mapData['id'] > 0 ? 'แก้ไขการจับคู่รหัส DC' : 'เพิ่มการจับคู่รหัส DC ใหม่'; ?></h2>
                                <div class="text-muted" style="font-size: 0.85rem;">ระบุกฎความสัมพันธ์สำหรับแปลงค่าปลายทางขณะนำเข้าไฟล์</div>
                            </div>
                            <button type="button" class="btn btn-secondary" data-close-dc-modal style="width:2.25rem; height:2.25rem; padding:0; display:inline-flex; align-items:center; justify-content:center;"><i class="fas fa-times"></i></button>
                        </div>
                        <div class="bs-modal-body">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                            <input type="hidden" name="map_id" value="<?php echo htmlspecialchars($mapData['id']); ?>">
                            
                            <div class="bs-form-grid">
                                <div class="mb-3">
                                    <label for="match_type" class="form-label">ประเภทการจับคู่ <span class="text-danger">*</span></label>
                                    <select name="match_type" id="match_type" class="form-select" required>
                                        <option value="exact" <?php echo $mapData['match_type'] === 'exact' ? 'selected' : ''; ?>>ตรงตัว (exact เช่น DC0041)</option>
                                        <option value="prefix" <?php echo $mapData['match_type'] === 'prefix' ? 'selected' : ''; ?>>ขึ้นต้นด้วย (prefix เช่น DP)</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="dc_code" class="form-label">รหัส DC / พรีฟิกซ์ <span class="text-danger">*</span></label>
                                    <input type="text" name="dc_code" id="dc_code" class="form-control" placeholder="เช่น DC0002 หรือ DP" value="<?php echo htmlspecialchars($mapData['dc_code']); ?>" required style="text-transform: uppercase;">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="center_code" class="form-label">ส่งยอดไปศูนย์รายงานบัญชีหลัก <span class="text-danger">*</span></label>
                                <select name="center_code" id="center_code" class="form-select" required>
                                    <option value="">-- กรุณาเลือกศูนย์รายงานการเงิน --</option>
                                    <?php foreach ($accountingCenters as $ac): ?>
                                        <option value="<?php echo htmlspecialchars($ac['center_code']); ?>" <?php echo $mapData['center_code'] === $ac['center_code'] ? 'selected' : ''; ?>>
                                            [<?php echo htmlspecialchars($ac['center_code']); ?>] <?php echo htmlspecialchars($ac['center_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="note" class="form-label">บันทึกเพิ่มเติม (ช่วยจำ)</label>
                                <textarea name="note" id="note" class="form-control" placeholder="เขียนรายละเอียดเกี่ยวกับรหัส DC หรือสาขานี้..." rows="3"><?php echo htmlspecialchars($mapData['note']); ?></textarea>
                            </div>
                        </div>
                        <div class="bs-modal-footer">
                            <button type="button" class="btn btn-secondary" data-close-dc-modal><i class="fas fa-times me-1"></i> ยกเลิก</button>
                            <button type="submit" name="save_map" class="btn btn-success" style="margin-left:0.5rem;"><i class="fas fa-save me-1"></i> บันทึกข้อมูล</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- แสดงข้อความเตือน Alert Toast สำหรับข้อความความสำเร็จ -->
            <?php if ($message): ?>
                <div id="dcMapToast" class="bs-toast" role="status" aria-live="polite">
                    <span style="font-size:1.5rem; color:var(--success-color);"><i class="fas fa-check-circle"></i></span>
                    <div>
                        <strong>สำเร็จ</strong>
                        <div class="text-muted" style="font-size:0.85rem;"><?php echo htmlspecialchars($message); ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <?php include __DIR__ . '/../../includes/_footer.php'; ?>
        </div>
    </div>

    <script>
        (function () {
            const modal = document.getElementById('dcMapModal');
            const shouldRedirectOnClose = <?php echo $shouldRedirectOnClose ? 'true' : 'false'; ?>;
            const openButtons = document.querySelectorAll('[data-open-dc-modal]');
            const closeButtons = document.querySelectorAll('[data-close-dc-modal]');

            function openModal(event) {
                if (event) event.preventDefault();
                modal.classList.add('is-open');
                setTimeout(function () {
                    const input = document.getElementById('dc_code');
                    if (input) input.focus();
                }, 50);
            }

            function closeModal() {
                modal.classList.remove('is-open');
                if (shouldRedirectOnClose) {
                    window.location.href = '<?php echo BASE_URL; ?>pages/accounting/dc_center_map.php';
                }
            }

            openButtons.forEach(function (button) { button.addEventListener('click', openModal); });
            closeButtons.forEach(function (button) { button.addEventListener('click', closeModal); });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
            });

            <?php if ($shouldOpenModal): ?>
                openModal();
            <?php endif; ?>

            const toast = document.getElementById('dcMapToast');
            if (toast) {
                requestAnimationFrame(function () { toast.classList.add('is-visible'); });
                setTimeout(function () { toast.classList.remove('is-visible'); }, 3500);
            }
        })();
    </script>
</body>
</html>
