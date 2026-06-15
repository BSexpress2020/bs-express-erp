<?php
// index.php
require_once __DIR__ . '/includes/functions.php';

$user_is_logged_in = isLoggedIn();
$currentUser = $user_is_logged_in ? getCurrentUser() : null;

$stats_data = [
    'current_day' => date('d'), 'online_users_example' => 1,
    'last_login_diff' => 'N/A', 'membership_days' => 'N/A',
];
$news_feed_posts = [];

if ($user_is_logged_in && $currentUser) {
    // --- คำนวณสถิติ (โค้ดเดิม) ---
    if (!empty($currentUser['last_login'])) { try { $lastLogin = new DateTime($currentUser['last_login']); $now = new DateTime(); $diff = $now->diff($lastLogin); if ($diff->days > 0) { $stats_data['last_login_diff'] = $diff->days . ' วัน'; } elseif ($diff->h > 0) { $stats_data['last_login_diff'] = $diff->h . ' ชม.'; } else { $stats_data['last_login_diff'] = max(0, $diff->i) . ' นาที'; } } catch (Exception $e) { error_log('Invalid date format for last_login: ' . $e->getMessage()); $stats_data['last_login_diff'] = 'ข้อมูลผิดพลาด'; } }
    if (!empty($currentUser['created_at'])) { try { $created = new DateTime($currentUser['created_at']); $now = new DateTime(); $diff_membership = $now->diff($created); $stats_data['membership_days'] = $diff_membership->days; } catch (Exception $e) { error_log('Invalid date format for created_at: ' . $e->getMessage()); $stats_data['membership_days'] = 'ข้อมูลผิดพลาด'; } }

    // --- เพิ่ม: การตั้งค่าการแสดงผลจำนวนโพสต์ ---
    $allowed_limits = [10, 20, 50, 100];
    $limit = 20; // Default limit
    if (isset($_GET['limit']) && in_array((int)$_GET['limit'], $allowed_limits)) {
        $limit = (int)$_GET['limit'];
    }

    try {
        $pdo = Database::getInstance()->getConnection();
        
        // 1. ดึงโพสต์หลัก (ปรับปรุงให้เรียงตาม is_pinned ก่อน)
        $sql = "
            SELECT p.id, p.content, p.media_url, p.created_at, p.is_pinned, u.full_name, u.avatar_url 
            FROM posts p JOIN users u ON p.user_id = u.id
            ORDER BY p.is_pinned DESC, p.created_at DESC LIMIT :limit
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $posts_from_db = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($posts_from_db) {
            $post_ids = array_column($posts_from_db, 'id');
            $placeholders = implode(',', array_fill(0, count($post_ids), '?'));

            // 2. ดึงข้อมูลไลค์ของโพสต์
            $stmt_post_likes = $pdo->prepare("SELECT post_id, COUNT(*) as like_count FROM post_likes WHERE post_id IN ($placeholders) GROUP BY post_id");
            $stmt_post_likes->execute($post_ids);
            $post_likes = $stmt_post_likes->fetchAll(PDO::FETCH_KEY_PAIR);

            $stmt_user_post_likes = $pdo->prepare("SELECT post_id FROM post_likes WHERE user_id = ? AND post_id IN ($placeholders)");
            $stmt_user_post_likes->execute(array_merge([$currentUser['id']], $post_ids));
            $user_post_likes = $stmt_user_post_likes->fetchAll(PDO::FETCH_COLUMN);

            // 3. ดึงคอมเมนต์ทั้งหมด
            $stmt_comments = $pdo->prepare("
                SELECT c.id, c.post_id, c.content, c.created_at, c.parent_id, u.full_name, u.avatar_url
                FROM post_comments c JOIN users u ON c.user_id = u.id
                WHERE c.post_id IN ($placeholders) ORDER BY c.created_at ASC
            ");
            $stmt_comments->execute($post_ids);
            $comments_raw = $stmt_comments->fetchAll(PDO::FETCH_ASSOC);
            
            $total_comments_per_post = array_count_values(array_column($comments_raw, 'post_id'));

            // 4. ดึงข้อมูลไลค์ของคอมเมนต์
            $comment_ids = array_column($comments_raw, 'id');
            $comment_likes = [];
            $user_comment_likes = [];
            if (!empty($comment_ids)) {
                $comment_placeholders = implode(',', array_fill(0, count($comment_ids), '?'));
                $stmt_comment_likes = $pdo->prepare("SELECT comment_id, COUNT(*) as like_count FROM comment_likes WHERE comment_id IN ($comment_placeholders) GROUP BY comment_id");
                $stmt_comment_likes->execute($comment_ids);
                $comment_likes = $stmt_comment_likes->fetchAll(PDO::FETCH_KEY_PAIR);

                $stmt_user_comment_likes = $pdo->prepare("SELECT comment_id FROM comment_likes WHERE user_id = ? AND comment_id IN ($comment_placeholders)");
                $stmt_user_comment_likes->execute(array_merge([$currentUser['id']], $comment_ids));
                $user_comment_likes = $stmt_user_comment_likes->fetchAll(PDO::FETCH_COLUMN);
            }

            // 5. จัดโครงสร้างคอมเมนต์แบบ Nested
            $comments_by_post = [];
            foreach ($comments_raw as $comment) {
                $comment['like_count'] = $comment_likes[$comment['id']] ?? 0;
                $comment['user_liked'] = in_array($comment['id'], $user_comment_likes);
                $comments_by_post[$comment['post_id']][$comment['id']] = $comment;
            }

            foreach ($comments_by_post as $post_id => &$post_comments) {
                foreach ($post_comments as $comment_id => &$comment) {
                    if ($comment['parent_id'] !== null && isset($post_comments[$comment['parent_id']])) {
                        $post_comments[$comment['parent_id']]['replies'][] = &$comment;
                    }
                }
                $post_comments = array_filter($post_comments, function($comment) {
                    return $comment['parent_id'] === null;
                });
                $post_comments = array_reverse($post_comments);
            }


            // 6. ประกอบข้อมูลทั้งหมดเข้าด้วยกัน
            foreach ($posts_from_db as $post) {
                $post_date = new DateTime($post['created_at'], new DateTimeZone('UTC'));
                $now = new DateTime();
                $interval = $now->diff($post_date);
                $timestamp = 'เมื่อสักครู่';
                if ($interval->y > 0) $timestamp = $interval->y . ' ปีที่แล้ว'; elseif ($interval->m > 0) $timestamp = $interval->m . ' เดือนที่แล้ว'; elseif ($interval->d > 0) $timestamp = $interval->d . ' วันที่แล้ว'; elseif ($interval->h > 0) $timestamp = $interval->h . ' ชั่วโมงที่แล้ว'; elseif ($interval->i > 0) $timestamp = $interval->i . ' นาทีที่แล้ว';

                $news_feed_posts[] = [
                    'id' => $post['id'],
                    'author_name' => $post['full_name'],
                    'author_avatar' => (!empty($post['avatar_url']) ? get_upload_url($post['avatar_url']) : '') ?: 'https://placehold.co/40x40/cccccc/FFFFFF?text=?',
                    'content' => $post['content'],
                    'media_url' => !empty($post['media_url']) ? get_upload_url($post['media_url']) : '',
                    'timestamp' => $timestamp,
                    'is_pinned' => (bool)$post['is_pinned'],
                    'like_count' => $post_likes[$post['id']] ?? 0,
                    'user_liked' => in_array($post['id'], $user_post_likes),
                    'comments' => $comments_by_post[$post['id']] ?? [],
                    'total_comments' => $total_comments_per_post[$post['id']] ?? 0,
                ];
            }
        }
    } catch (PDOException $e) {
        error_log("Database Error: " . $e->getMessage());
        $news_feed_posts[] = ['id' => 0, 'author_name' => 'System', 'author_avatar' => 'https://placehold.co/40x40/E63946/FFFFFF?text=!', 'content' => 'เกิดข้อผิดพลาดในการเชื่อมต่อฐานข้อมูล: ' . $e->getMessage(), 'timestamp' => 'เมื่อสักครู่', 'like_count' => 0, 'user_liked' => false, 'comments' => []];
    }
}

// ฟังก์ชันสำหรับ Render คอมเมนต์แบบ Nested
function renderComments($comments, $user_avatar) {
    foreach ($comments as $comment) {
        $comment_date = new DateTime($comment['created_at'], new DateTimeZone('UTC'));
        $now = new DateTime();
        $comment_interval = $now->diff($comment_date);
        $comment_timestamp = 'เมื่อสักครู่';
        if ($comment_interval->d > 0) $comment_timestamp = $comment_interval->d . ' วัน'; elseif ($comment_interval->h > 0) $comment_timestamp = $comment_interval->h . ' ชม.'; elseif ($comment_interval->i > 0) $comment_timestamp = $comment_interval->i . ' นาที';
        
        echo '<div class="comment-item" id="comment-' . $comment['id'] . '">';
        $comment_avatar = !empty($comment['avatar_url']) ? get_upload_url($comment['avatar_url']) : '';
        echo '<img src="' . htmlspecialchars($comment_avatar ?: 'https://placehold.co/32x32/cccccc/FFFFFF?text=?') . '" alt="Commenter Avatar" class="comment-avatar">';
        echo '<div class="comment-body">';
        echo '<div class="comment-content-wrapper">';
        echo '<div class="comment-content">';
        echo '<div class="comment-author">' . htmlspecialchars($comment['full_name']) . '</div>';
        echo '<div class="comment-text">' . nl2br(htmlspecialchars($comment['content'])) . '</div>';
        echo '</div>';
        echo '<div class="comment-like-summary ' . ($comment['like_count'] > 0 ? 'visible' : '') . '">';
        echo '<i class="fas fa-thumbs-up"></i> <span class="comment-like-count">' . $comment['like_count'] . '</span>';
        echo '</div>';
        echo '</div>';
        echo '<div class="comment-actions">';
        echo '<button class="comment-like-btn ' . ($comment['user_liked'] ? 'liked' : '') . '" data-comment-id="' . $comment['id'] . '">ถูกใจ</button> &middot; ';
        echo '<button class="comment-reply-btn" data-post-id="' . $comment['post_id'] . '" data-parent-id="' . $comment['id'] . '">ตอบกลับ</button> &middot; ';
        echo '<span class="comment-timestamp">' . $comment_timestamp . '</span>';
        echo '</div>';
        
        echo '<div class="reply-form-container"></div>';

        if (!empty($comment['replies'])) {
            echo '<div class="comment-replies">';
            renderComments($comment['replies'], $user_avatar);
            echo '</div>';
        }
        
        echo '</div>';
        echo '</div>';
    }
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>หน้าหลัก - ระบบจัดการ</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/index.css">
</head>
<body>
    <?php include __DIR__ . '/includes/_navbar.php'; ?>

    <?php if ($user_is_logged_in && $currentUser): ?>
        <header class="hero-section">
            <div class="hero-content"><h1><i class="fas fa-rocket"></i> ยินดีต้อนรับสู่ระบบ ERP BSEXPRESS</h1><p class="lead">สวัสดี, <strong><?php echo htmlspecialchars($currentUser['full_name']); ?></strong> ได้เวลาทำงานของคุณแล้ว</p><div class="time-display"><i class="fas fa-clock"></i> <span id="current-time-display"></span></div><div class="hero-quick-actions"><a href="<?php echo BASE_URL; ?>pages/dashboard.php" class="btn btn-light"><i class="fas fa-chart-line"></i> ไปที่แดชบอร์ด</a><a href="<?php echo BASE_URL; ?>pages/customers.php" class="btn"><i class="fas fa-users"></i> ดูข้อมูลลูกค้า</a></div></div>
        </header>

        <main class="main-container main-container-logged-in">
            <section class="news-feed-section">
                <div class="main-header news-feed-header">
                    <h2 class="main-title"><i class="fas fa-newspaper"></i> ข่าวสารและอัปเดต</h2>
                    <div class="news-feed-controls">
                        <form method="GET" action="<?php echo BASE_URL; ?>index.php">
                            <label for="post-limit">แสดง:</label>
                            <select name="limit" id="post-limit" onchange="this.form.submit()">
                                <option value="10" <?php if ($limit == 10) echo 'selected'; ?>>10 โพสต์</option>
                                <option value="20" <?php if ($limit == 20) echo 'selected'; ?>>20 โพสต์</option>
                                <option value="50" <?php if ($limit == 50) echo 'selected'; ?>>50 โพสต์</option>
                                <option value="100" <?php if ($limit == 100) echo 'selected'; ?>>100 โพสต์</option>
                            </select>
                        </form>
                    </div>
                </div>

                <div class="post-form-card">
                    <div class="post-form-trigger" id="post-modal-trigger">
                        <?php $user_avatar = !empty($currentUser['avatar_url']) ? get_upload_url($currentUser['avatar_url']) : 'https://placehold.co/40x40/1D3557/FFFFFF?text=' . urlencode(mb_substr(explode(' ', $currentUser['full_name'])[0], 0, 1)); ?>
                        <img src="<?php echo htmlspecialchars($user_avatar); ?>" alt="Your Avatar" class="avatar">
                        <div class="post-trigger-input">คุณกำลังคิดอะไรอยู่, <?php echo htmlspecialchars(explode(' ', $currentUser['full_name'])[0]); ?>?</div>
                    </div>
                </div>
                <div id="news-feed-container">
                    <?php if (empty($news_feed_posts)): ?>
                        <div class="post-item" style="padding: 1.5rem; text-align: center; color: var(--muted-text);">ยังไม่มีโพสต์ใดๆ เริ่มโพสต์เป็นคนแรกได้เลย!</div>
                    <?php else: ?>
                        <?php foreach ($news_feed_posts as $post): ?>
                            <div class="post-item" id="post-<?php echo $post['id']; ?>">
                                <div class="post-content-padding">
                                    <div class="post-header">
                                        <img src="<?php echo htmlspecialchars($post['author_avatar']); ?>" alt="Author Avatar" class="avatar">
                                        <div class="post-author-info">
                                            <span class="post-author-name"><?php echo htmlspecialchars($post['author_name']); ?></span>
                                            <span class="post-timestamp"><?php echo htmlspecialchars($post['timestamp']); ?></span>
                                        </div>
                                        <?php if ($post['is_pinned']): ?>
                                            <div class="pinned-post-indicator" title="โพสต์ที่ปักหมุด">
                                                <i class="fas fa-thumbtack"></i>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($currentUser['role'] === 'admin'): ?>
                                            <button class="post-options-btn pin-btn <?php echo $post['is_pinned'] ? 'pinned' : ''; ?>" data-post-id="<?php echo $post['id']; ?>" title="<?php echo $post['is_pinned'] ? 'เลิกปักหมุด' : 'ปักหมุดโพสต์'; ?>">
                                                <i class="fas <?php echo $post['is_pinned'] ? 'fa-times' : 'fa-thumbtack'; ?>"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                    <div class="post-body">
                                        <p><?php echo nl2br(htmlspecialchars($post['content'])); ?></p>
                                    </div>
                                </div>
                                <?php if (!empty($post['media_url'])): ?>
                                    <div class="post-media">
                                        <img src="<?php echo htmlspecialchars($post['media_url']); ?>" alt="Post media">
                                    </div>
                                <?php endif; ?>
                                <div class="post-stats">
                                    <span class="like-count"><?php echo $post['like_count']; ?> ถูกใจ</span>
                                    <span class="comment-count"><?php echo $post['total_comments']; ?> ความคิดเห็น</span>
                                </div>
                                <div class="post-actions">
                                    <button class="post-action-btn like-btn <?php echo $post['user_liked'] ? 'liked' : ''; ?>" data-post-id="<?php echo $post['id']; ?>">
                                        <i class="fas fa-thumbs-up"></i> ถูกใจ
                                    </button>
                                    <button class="post-action-btn comment-btn">
                                        <i class="fas fa-comment-alt"></i> แสดงความคิดเห็น
                                    </button>
                                </div>
                                <div class="comments-wrapper">
                                    <div class="post-comments-section">
                                        <?php renderComments($post['comments'], $user_avatar); ?>
                                    </div>
                                    <div class="comment-form-container">
                                        <div class="comment-form-wrapper">
                                            <img src="<?php echo htmlspecialchars($user_avatar); ?>" alt="Your Avatar" class="comment-avatar">
                                            <form class="comment-form main-comment-form" data-post-id="<?php echo $post['id']; ?>">
                                                <textarea class="comment-input" placeholder="แสดงความคิดเห็น..." rows="1"></textarea>
                                                <button type="submit" class="comment-submit-btn"><i class="fas fa-paper-plane"></i></button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
            
            <div class="main-header"><h2 class="main-title"><i class="fas fa-th-large"></i> ภาพรวมและทางลัด</h2></div>
            <section class="stats-grid">
                <!-- Stat cards -->
                <div class="stat-card primary"><div class="stat-icon"><i class="fas fa-calendar-day"></i></div><div class="stat-number"><?php echo $stats_data['current_day']; ?></div><div class="stat-label">วันที่ปัจจุบัน</div></div><div class="stat-card success"><div class="stat-icon"><i class="fas fa-user-friends"></i></div><div class="stat-number"><?php echo $stats_data['online_users_example']; ?></div><div class="stat-label">ผู้ใช้ออนไลน์ (ตัวอย่าง)</div></div><div class="stat-card warning"><div class="stat-icon"><i class="fas fa-history"></i></div><div class="stat-number"><?php echo $stats_data['last_login_diff']; ?></div><div class="stat-label">เข้าใช้ล่าสุด</div></div><div class="stat-card info"><div class="stat-icon"><i class="fas fa-user-clock"></i></div><div class="stat-number"><?php echo $stats_data['membership_days']; ?></div><div class="stat-label">วันเป็นสมาชิก</div></div>
            </section>
            <section class="menu-grid">
                <!-- Menu cards -->
                <div class="menu-card"><div class="menu-icon"><i class="fas fa-chart-pie"></i></div><div class="menu-title">แดชบอร์ดสถิติ</div><div class="menu-description">ภาพรวมระบบ, สถิติการใช้งาน, และข้อมูลสำคัญต่างๆ แสดงผลในรูปแบบที่เข้าใจง่าย</div><a href="<?php echo BASE_URL; ?>pages/dashboard.php" class="btn"><i class="fas fa-arrow-right"></i> เข้าสู่แดชบอร์ด</a></div><div class="menu-card"><div class="menu-icon"><i class="fas fa-users-cog"></i></div><div class="menu-title">จัดการข้อมูลลูกค้า</div><div class="menu-description">เพิ่ม, แก้ไข, ค้นหา และดูรายละเอียดข้อมูลลูกค้าทั้งหมดในระบบของคุณ</div><a href="<?php echo BASE_URL; ?>pages/customers.php" class="btn"><i class="fas fa-users"></i> จัดการลูกค้า</a></div><div class="menu-card"><div class="menu-icon"><i class="fas fa-user-shield"></i></div><div class="menu-title">โปรไฟล์และความปลอดภัย</div><div class="menu-description">แก้ไขข้อมูลส่วนตัว, เปลี่ยนรหัสผ่าน, และตั้งค่าความปลอดภัยสำหรับบัญชีของคุณ</div><a href="<?php echo BASE_URL; ?>pages/profile.php" class="btn"><i class="fas fa-user-edit"></i> แก้ไขโปรไฟล์</a></div><div class="menu-card"><div class="menu-icon"><i class="fas fa-life-ring"></i></div><div class="menu-title">ศูนย์ช่วยเหลือและสนับสนุน</div><div class="menu-description">ค้นหาคู่มือการใช้งาน, คำถามที่พบบ่อย (กำลังพัฒนา)</div><a href="#" class="btn btn-outline-primary disabled" title="ฟังก์ชันนี้กำลังอยู่ในระหว่างการพัฒนา"><i class="fas fa-question-circle"></i> ขอความช่วยเหลือ</a></div>
            </section>
        </main>
    <?php else: ?>
        <main class="main-container main-container-guest">
            <div class="hero-section hero-section-guest"><div class="hero-content"><h1><i class="fas fa-lock"></i> ยินดีต้อนรับสู่ระบบจัดการ</h1><p class="lead">กรุณาเข้าสู่ระบบเพื่อเริ่มต้นใช้งานคุณสมบัติต่างๆ ของเรา</p><div class="hero-quick-actions"><a href="<?php echo BASE_URL; ?>pages/login.php" class="btn btn-light btn-login"><i class="fas fa-sign-in-alt"></i> เข้าสู่ระบบ</a></div></div></div><p class="guest-footer-note">หากคุณพบปัญหาในการเข้าสู่ระบบ, กรุณาติดต่อผู้ดูแลระบบ</p>
        </main>
    <?php endif; ?>

    <?php include __DIR__ . '/includes/_footer.php'; ?>

    <?php if ($user_is_logged_in && $currentUser): ?>
    <div class="modal" id="create-post-modal">
        <div class="modal-content">
            <div class="modal-header"><h3>สร้างโพสต์</h3><button class="modal-close-btn" id="modal-close-btn">&times;</button></div>
            <form id="modal-post-form">
                <div class="modal-body">
                    <div class="modal-user-info">
                        <img src="<?php echo htmlspecialchars($user_avatar); ?>" alt="Your Avatar" class="avatar">
                        <strong><?php echo htmlspecialchars($currentUser['full_name']); ?></strong>
                    </div>
                    <textarea name="post_content" id="modal-post-textarea" placeholder="คุณกำลังคิดอะไรอยู่, <?php echo htmlspecialchars(explode(' ', $currentUser['full_name'])[0]); ?>?" rows="5"></textarea>
                    <div id="media-preview-container"></div>
                    <div class="modal-options">
                        <span class="modal-options-label">เพิ่มในโพสต์ของคุณ</span>
                        <div class="modal-option-icons">
                            <button type="button" id="add-photo-btn" class="photo-video" title="รูปภาพ/วิดีโอ"><i class="fas fa-photo-video"></i></button>
                            <button type="button" class="tag-user" title="แท็กเพื่อน"><i class="fas fa-user-tag"></i></button>
                        </div>
                    </div>
                    <input type="file" id="post-media-input" name="post_media" accept="image/*,video/*" style="display: none;">
                    <div id="post-feedback" class="post-feedback" style="display: none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn" id="submit-post-btn"><i class="fas fa-paper-plane"></i> โพสต์</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
    
    <div class="image-lightbox" id="image-lightbox">
        <span class="lightbox-close-btn" id="lightbox-close-btn">&times;</span>
        <img class="lightbox-content" id="lightbox-image">
    </div>

    <script>
        const APP_CONFIG = {
            baseUrl: '<?php echo BASE_URL; ?>',
            userAvatar: '<?php echo $user_avatar ?? ''; ?>',
            csrfToken: '<?php echo generateCsrfToken(); ?>'
        };
    </script>
    <script src="<?php echo BASE_URL; ?>js/index.js"></script>
</body>
</html>
