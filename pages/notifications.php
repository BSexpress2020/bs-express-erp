<?php
require_once __DIR__ . '/../includes/functions.php';
requireLogin();

$currentUser = getCurrentUser();
$notificationManager = new NotificationManager(); 

$page_title = "การแจ้งเตือน";

// --- Pagination/Limit Handling ---
$allowed_limits = [20, 50, 100];
$limit = 50; // Default limit
if (isset($_GET['limit']) && in_array((int)$_GET['limit'], $allowed_limits)) {
    $limit = (int)$_GET['limit'];
}

// --- Handle Actions ---
$form_message = $_SESSION['form_message_notification'] ?? '';
$form_error = $_SESSION['form_error_notification'] ?? '';
unset($_SESSION['form_message_notification'], $_SESSION['form_error_notification']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['mark_all_read'])) {
        if ($notificationManager->markAllNotificationsAsRead($currentUser['id'])) {
            $_SESSION['form_message_notification'] = 'แจ้งเตือนทั้งหมดถูกทำเครื่องหมายว่าอ่านแล้ว';
        } else {
            $_SESSION['form_error_notification'] = 'ไม่สามารถอัปเดตสถานะการแจ้งเตือนได้';
        }
        redirect(BASE_URL . 'pages/notifications.php');
    }
} elseif (isset($_GET['action'])) {
    if ($_GET['action'] === 'mark_read' && isset($_GET['notif_id'])) {
        $notif_id_to_mark = (int)$_GET['notif_id'];
        $notificationManager->markNotificationAsRead($notif_id_to_mark, $currentUser['id']);
        
        $redirect_url = $_GET['redirect_to'] ?? BASE_URL . 'pages/notifications.php';
        // Security: Validate the redirect URL to prevent Open Redirect vulnerabilities.
        if (filter_var($redirect_url, FILTER_VALIDATE_URL) === false) {
             $redirect_url = BASE_URL . 'pages/notifications.php'; // Default to a safe URL
        }
        redirect($redirect_url);
    }
}

// --- Fetch Notifications ---
$show_only_unread = isset($_GET['filter']) && $_GET['filter'] === 'unread';
$notifications = $notificationManager->getNotifications($currentUser['id'], $limit, $show_only_unread);
$unreadCount = $notificationManager->getUnreadNotificationCount($currentUser['id']);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <style>
        .list-group-item.fw-bold { 
            background-color: #f8f9fa; 
        }
        .list-group-item:hover { 
            background-color: #e9ecef; 
        }
        .list-group-item .flex-grow-1 ul {
            padding-left: 20px;
            margin-top: 8px;
            margin-bottom: 0;
            border-left: 3px solid #eee;
            background-color: #fdfdfd;
        }
    </style>
</head>
<body>
    <?php include __DIR__ . '/../includes/_navbar.php'; ?>
    <main class="container mt-4">
        <div class="row justify-content-center">
            <!-- Notifications Column -->
            <div class="col-lg-10">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <h1 class="h2 mb-0"><i class="fas fa-bell"></i> <?php echo htmlspecialchars($page_title); ?>
                        <?php if ($unreadCount > 0): ?>
                            <span class="badge bg-danger rounded-pill align-middle fs-6"><?php echo $unreadCount; ?></span>
                        <?php endif; ?>
                    </h1>
                    <?php if ($unreadCount > 0): ?>
                        <form method="POST" onsubmit="return confirm('คุณต้องการทำเครื่องหมายว่าอ่านแล้วทั้งหมดใช่หรือไม่?');">
                            <button type="submit" name="mark_all_read" class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-check-double"></i> อ่านทั้งหมด
                            </button>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if (!empty($form_message)): echo showAlert($form_message, 'success'); endif; ?>
                <?php if (!empty($form_error)): echo showAlert($form_error, 'danger'); endif; ?>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <!-- Filter buttons on the left -->
                    <div class="btn-group btn-group-sm">
                        <a href="?filter=all&limit=<?php echo $limit; ?>" class="btn <?php echo !$show_only_unread ? 'btn-primary' : 'btn-outline-secondary'; ?>"><i class="fas fa-list"></i> ทั้งหมด</a>
                        <a href="?filter=unread&limit=<?php echo $limit; ?>" class="btn <?php echo $show_only_unread ? 'btn-primary' : 'btn-outline-secondary'; ?>"><i class="far fa-envelope"></i> ยังไม่อ่าน <?php if ($unreadCount > 0) echo "({$unreadCount})"; ?></a>
                    </div>

                    <!-- Limit buttons on the right -->
                    <div class="btn-group btn-group-sm">
                        <span class="btn btn-light disabled">แสดง:</span>
                        <?php foreach($allowed_limits as $lim): ?>
                            <?php
                                // Build the link while preserving the current filter
                                $queryParams = ['limit' => $lim];
                                if ($show_only_unread) {
                                    $queryParams['filter'] = 'unread';
                                }
                                $link = '?' . http_build_query($queryParams);
                                $active_class = ($limit == $lim) ? 'btn-primary' : 'btn-outline-secondary';
                            ?>
                            <a href="<?php echo $link; ?>" class="btn <?php echo $active_class; ?>"><?php echo $lim; ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="list-group">
                    <?php if (!empty($notifications)): foreach ($notifications as $notification): ?>
                        <?php
                            $icon_map = [
                                'warning' => 'fas fa-exclamation-triangle text-warning',
                                'success' => 'fas fa-check-circle text-success',
                                'danger' => 'fas fa-times-circle text-danger',
                                'info' => 'fas fa-info-circle text-info', 
                                'task_assigned' => 'fas fa-truck text-primary'
                            ];
                            $icon_class = $icon_map[$notification['type']] ?? $icon_map['info'];
                            $redirect_param = urlencode($notification['link'] ?: BASE_URL . 'pages/notifications.php');
                            $mark_read_link = "{$_SERVER['PHP_SELF']}?action=mark_read&notif_id={$notification['id']}&redirect_to={$redirect_param}";
                        ?>
                        <a href="<?php echo htmlspecialchars($mark_read_link); ?>" class="list-group-item list-group-item-action d-flex align-items-start <?php echo $notification['is_read'] ? '' : 'fw-bold'; ?>">
                            <div class="me-3 fs-4 pt-1"><i class="<?php echo $icon_class; ?>"></i></div>
                            <div class="flex-grow-1">
                                <?php 
                                    // SECURITY WARNING: Echoing message directly can lead to XSS if the content is not sanitized before being saved to the database.
                                    // For maximum security, always use htmlspecialchars() unless you are certain the content is safe or has been purified.
                                    // Example: echo htmlspecialchars($notification['message']);
                                    echo $notification['message']; 
                                ?>
                                <div class="text-muted small mt-1">
                                    <i class="far fa-clock"></i> 
                                    <?php
                                        // Create a DateTime object, assuming the timestamp from DB is in UTC.
                                        $date = new DateTime($notification['created_at'], new DateTimeZone('UTC'));
                                        // Set the timezone to Bangkok.
                                        $date->setTimezone(new DateTimeZone('Asia/Bangkok'));
                                        // Display the formatted date.
                                        echo htmlspecialchars($date->format('d M Y, H:i'));
                                    ?>
                                </div>
                            </div>
                            <?php if (!$notification['is_read']): ?><span class="badge bg-primary rounded-pill ms-2">ใหม่</span><?php endif; ?>
                        </a>
                    <?php endforeach; else: ?>
                        <div class="text-center p-5">
                            <i class="fas fa-bell-slash fa-3x text-muted"></i>
                            <p class="mt-3"><?php echo $show_only_unread ? 'ไม่มีการแจ้งเตือนที่ยังไม่อ่าน' : 'ยังไม่มีการแจ้งเตือน'; ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
    <?php include __DIR__ . '/../includes/_footer.php'; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
