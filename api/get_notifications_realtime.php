<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_notifications_realtime.php

// --- Headers to prevent caching ---
// การตั้งค่านี้สำคัญมากสำหรับ API เพื่อให้แน่ใจว่าเบราว์เซอร์จะดึงข้อมูลใหม่ทุกครั้ง
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// ตั้งค่า header ให้ตอบกลับเป็น JSON และใช้ charset UTF-8
header('Content-Type: application/json; charset=utf-8');

// เรียกใช้ไฟล์ที่จำเป็น (ปรับ path ให้ถูกต้องตามโครงสร้างโปรเจกต์ของคุณ)
require_once __DIR__ . '/../includes/functions.php';
// สันนิษฐานว่า functions.php ได้เรียกใช้คลาสที่จำเป็นอื่นๆ แล้ว
// require_once __DIR__ . '/../classes/Database.php';
// require_once __DIR__ . '/../classes/NotificationManager.php';


// 1. ตรวจสอบสถานะการ Login และเตรียมข้อมูล
if (!isLoggedIn()) {
    // ถ้าไม่ได้ login, ส่งค่าว่างกลับไป
    echo json_encode([
        'unread_count' => 0, 
        'html' => '<div class="notif-empty" style="padding: 32px 0; text-align: center; color: #aaa;">กรุณาเข้าสู่ระบบ</div>',
        'latest_notification' => null
    ]);
    exit();
}

try {
    // ดึงข้อมูลผู้ใช้ปัจจุบันและ Notification Manager
    $current_user = getCurrentUser();
    $user_id = $current_user['id'];
    $notificationManager = $current_user['managers']['notification'];

    // 2. ดึงข้อมูลการแจ้งเตือน
    $unread_count = $notificationManager->getUnreadNotificationCount($user_id);
    $notifList = $notificationManager->getNotifications($user_id, 10, false); // ดึง 10 รายการล่าสุด

    // 3. สร้าง HTML สำหรับแสดงผลในกล่อง Dropdown
    ob_start(); // เริ่มต้นเก็บ Output ทั้งหมดไว้ใน Buffer

    if (!empty($notifList)) {
        foreach ($notifList as $notif) {
            $is_unread = !$notif['is_read'];
            $icon_map = [
                'warning' => 'fas fa-exclamation-triangle text-warning',
                'success' => 'fas fa-check-circle text-success',
                'danger' => 'fas fa-times-circle text-danger',
                'info' => 'fas fa-info-circle text-info',
                'new_message' => 'fas fa-envelope text-primary',
                'new_customer' => 'fas fa-user-plus text-success',
                'task_assigned' => 'fas fa-tasks text-secondary',
            ];
            $icon = $icon_map[$notif['type']] ?? $icon_map['info'];
            $notif_link = !empty($notif['link']) && $notif['link'] !== '#' ? (strpos($notif['link'], 'http') === 0 ? $notif['link'] : BASE_URL . ltrim($notif['link'], '/')) : '#';
    ?>
            <div class="notif-item<?php echo $is_unread ? ' unread' : ''; ?>" data-notif-id="<?php echo $notif['id']; ?>"
                onclick="markNotificationReadAndGo(<?php echo $notif['id']; ?>, '<?php echo htmlspecialchars($notif_link, ENT_QUOTES, 'UTF-8'); ?>', this);"
                style="display: flex; align-items: flex-start; gap: 14px; padding: 14px 20px; cursor: pointer; border-bottom: 1px solid #f0f0f0; background: <?php echo $is_unread ? '#ffeaea' : '#fff'; ?>; transition: background 0.2s; position:relative;">
                
                <i class="<?php echo $icon; ?>" style="font-size:1.3em;margin-top:2px;min-width:22px;"></i>
                
                <div style="flex:1;">
                    <div style="font-size:1em;"><?php echo htmlspecialchars($notif['message']); ?></div>
                    <div class="notif-time" style="font-size:0.92em; color:#888; margin-top:2px;">
                        <i class="far fa-clock"></i> <?php echo htmlspecialchars(date('d M Y, H:i', strtotime($notif['created_at']))); ?>
                    </div>
                </div>
                
                <?php if ($is_unread): ?>
                    <span style="margin-left:6px;color:#d32f2f;font-size:1.2em;">•</span>
                <?php endif; ?>
            </div>
    <?php
require_once __DIR__ . '/../includes/api_guard.php';
        } // end foreach
    } else {
    ?>
        <div class="notif-empty" style="padding: 32px 0; text-align: center; color: #aaa; font-size: 1.05em;">
            ไม่มีการแจ้งเตือน
        </div>
    <?php
require_once __DIR__ . '/../includes/api_guard.php';
    }

    $html_output = ob_get_clean(); // ดึงข้อมูล HTML จาก Buffer และปิดการใช้งาน

    // 4. เตรียมข้อมูลของ "การแจ้งเตือนล่าสุด" สำหรับแสดงผลแบบ Toast
    $latest_notification = null;
    // เราจะดึงรายการที่ยังไม่อ่านล่าสุด 1 รายการ
    $latestUnreadList = $notificationManager->getNotifications($user_id, 1, true);
    if (!empty($latestUnreadList)) {
        $latest_notification = $latestUnreadList[0];
    }

    // 5. ส่งข้อมูลทั้งหมดกลับไปในรูปแบบ JSON
    $response = [
        'unread_count'        => $unread_count,
        'html'                => $html_output,
        'latest_notification' => $latest_notification
    ];

    echo json_encode($response);

} catch (Exception $e) {
    error_log("Realtime Notification API Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => true, 'message' => 'เกิดข้อผิดพลาดในระบบ']);
}

exit();
