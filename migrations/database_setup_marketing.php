<?php
// File: database_setup_marketing.php
// **คำเตือน: กรุณาลบไฟล์นี้ทิ้งทันทีหลังจากใช้งานเสร็จสิ้น**

// --- การตั้งค่าพื้นฐาน ---
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// --- โค้ดสำหรับรันคำสั่ง SQL ---
function run_database_setup() {
    $results = [];
    try {
        // โหลดไฟล์ที่จำเป็นสำหรับการเชื่อมต่อฐานข้อมูล
        // ปรับ path ให้ตรงกับโครงสร้างโปรเจกต์ของคุณ
        if (file_exists(__DIR__ . '/includes/config.php')) require_once __DIR__ . '/includes/config.php';
        if (file_exists(__DIR__ . '/includes/db.php')) require_once __DIR__ . '/includes/db.php';
        if (file_exists(__DIR__ . '/includes/classes/Database.php')) require_once __DIR__ . '/includes/classes/Database.php';

        // ตรวจสอบการเชื่อมต่อ (รองรับทั้งแบบ Class Database หรือ PDO ตรงๆ)
        if (class_exists('Database')) {
            $pdo = Database::getInstance()->getConnection();
        } else if (isset($pdo) && $pdo instanceof PDO) {
            // ใช้ตัวแปร $pdo ที่ include มา
        } else {
            // Fallback: สร้าง Connection ใหม่ถ้าไม่เจอไฟล์ include (สำหรับการทดสอบ)
            // $pdo = new PDO('sqlite:database.sqlite'); // ตัวอย่าง
            throw new Exception("ไม่พบการเชื่อมต่อฐานข้อมูล (PDO)");
        }

        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $results[] = ['status' => 'info', 'message' => 'เชื่อมต่อฐานข้อมูลสำเร็จ...'];

        // --- รวมคำสั่ง SQL ทั้งหมด ---
        $sql_commands = [
            // 1. ตารางเก็บข้อมูลคอนเทนต์ (Content Plan)
            "CREATE TABLE IF NOT EXISTS marketing_contents (
                id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                publish_date DATE NOT NULL,
                content_type VARCHAR(50) NOT NULL, -- video, post, short
                content_category VARCHAR(100) NULL,
                topic VARCHAR(255) NOT NULL,
                content_detail TEXT NULL,
                content_link TEXT NULL, -- ลิงก์คอนเทนต์
                media_url TEXT NULL, -- path ไฟล์วิดีโอ/รูปภาพ
                responsible_person VARCHAR(100) NULL,
                platform VARCHAR(50) NULL, -- Facebook, TikTok, etc.
                status VARCHAR(50) DEFAULT 'not_started', -- done, not_started, todo
                
                -- Metrics (ผลลัพธ์)
                metric_views INTEGER DEFAULT 0,
                metric_followers INTEGER DEFAULT 0,
                metric_comments INTEGER DEFAULT 0,
                metric_saves INTEGER DEFAULT 0,
                metric_likes INTEGER DEFAULT 0,
                metric_shares INTEGER DEFAULT 0,
                
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            );",

            // 2. ตารางเก็บเป้าหมาย (Scorecard Targets)
            "CREATE TABLE IF NOT EXISTS marketing_targets (
                id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                metric_key VARCHAR(50) NOT NULL UNIQUE, -- views, followers, likes, etc.
                target_value DECIMAL(15, 2) DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            );",

            // 3. เพิ่มข้อมูลเป้าหมายเริ่มต้น (Default Targets)
            "INSERT OR IGNORE INTO marketing_targets (metric_key, target_value) VALUES 
                ('views', 50000),
                ('followers', 100),
                ('likes', 1500),
                ('engage', 2000),
                ('er', 2.0),
                ('comments', 50),
                ('saves', 30),
                ('shares', 20);",
            
            // 4. (Optional) ตัวอย่างข้อมูลคอนเทนต์ เพื่อให้หน้าเว็บไม่โล่ง
            "INSERT OR IGNORE INTO marketing_contents (publish_date, content_type, topic, content_category, responsible_person, platform, status, metric_views, metric_likes) 
             SELECT DATE('now'), 'video', 'รีวิวสินค้าใหม่ประจำเดือน', 'รีวิวสินค้า', 'Admin', 'Facebook', 'done', 1500, 100
             WHERE NOT EXISTS (SELECT 1 FROM marketing_contents LIMIT 1);"
        ];

        // --- ทำการรันแต่ละคำสั่ง ---
        foreach ($sql_commands as $command) {
            $command_short = substr(trim($command), 0, 50) . '...';
            try {
                $pdo->exec($command);
                $results[] = ['status' => 'success', 'message' => "สำเร็จ: <code>{$command_short}</code>"];
            } catch (PDOException $e) {
                // ตรวจสอบว่าเป็น error 'duplicate column' หรือ 'table exists' หรือไม่
                if (strpos($e->getMessage(), 'duplicate column') !== false || 
                    strpos($e->getMessage(), 'already exists') !== false ||
                    strpos($e->getMessage(), 'UNIQUE constraint failed') !== false) {
                     $results[] = ['status' => 'warning', 'message' => "ข้าม (มีอยู่แล้ว): <code>{$command_short}</code>"];
                } else {
                    $results[] = ['status' => 'error', 'message' => "ล้มเหลว: <code>{$command_short}</code> - " . $e->getMessage()];
                }
            }
        }

        $results[] = ['status' => 'info', 'message' => 'อัปเดตโครงสร้างฐานข้อมูล Marketing เสร็จสมบูรณ์!'];

    } catch (Exception $e) {
        $results[] = ['status' => 'error', 'message' => 'เกิดข้อผิดพลาดร้ายแรง: ' . $e->getMessage()];
    }
    return $results;
}

$setup_results = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['run_setup'])) {
    $setup_results = run_database_setup();
}
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Marketing Database Setup</title>
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Kanit', sans-serif; background-color: #f4f4f4; color: #333; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
        .container { background-color: #fff; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); max-width: 800px; width: 90%; }
        h1 { color: #0d6efd; border-bottom: 2px solid #0d6efd; padding-bottom: 0.5rem; }
        .warning { background-color: #fff3cd; color: #856404; border: 1px solid #ffeeba; padding: 1rem; border-radius: 4px; margin-bottom: 1.5rem; }
        .warning strong { font-weight: 600; }
        .btn { background-color: #0d6efd; color: #fff; border: none; padding: 0.8rem 1.5rem; border-radius: 4px; font-size: 1rem; cursor: pointer; transition: background-color 0.2s; font-family: 'Kanit', sans-serif; }
        .btn:hover { background-color: #0b5ed7; }
        .results { margin-top: 2rem; border-top: 1px solid #eee; padding-top: 1.5rem; }
        .result-item { padding: 0.75rem; border-radius: 4px; margin-bottom: 0.5rem; font-family: monospace; font-size: 0.9rem; border-left: 4px solid transparent; }
        .result-item.success { background-color: #d1e7dd; color: #0f5132; border-left-color: #198754; }
        .result-item.error { background-color: #f8d7da; color: #842029; border-left-color: #dc3545; }
        .result-item.info { background-color: #cff4fc; color: #055160; border-left-color: #0dcaf0; }
        .result-item.warning { background-color: #fff3cd; color: #664d03; border-left-color: #ffc107; }
        code { background-color: rgba(0,0,0,0.05); padding: 2px 4px; border-radius: 3px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="container">
        <h1><i class="fas fa-database"></i> ติดตั้งฐานข้อมูล Marketing</h1>
        <div class="warning">
            <strong>คำเตือน!</strong> สคริปต์นี้จะสร้างตาราง <code>marketing_contents</code> และ <code>marketing_targets</code><br>
            หากตารางมีอยู่แล้ว ข้อมูลจะไม่ถูกลบ แต่กรุณาสำรองข้อมูลก่อนดำเนินการเพื่อความปลอดภัย<br>
            <strong>ลบไฟล์นี้ทิ้งทันที</strong>หลังจากใช้งานเสร็จสิ้น
        </div>

        <?php if (empty($setup_results)): ?>
            <form method="POST">
                <button type="submit" name="run_setup" class="btn">เริ่มติดตั้งฐานข้อมูล (Run Setup)</button>
            </form>
        <?php else: ?>
            <div class="results">
                <h2>ผลลัพธ์การทำงาน:</h2>
                <?php foreach ($setup_results as $result): ?>
                    <div class="result-item <?php echo htmlspecialchars($result['status']); ?>">
                        <?php echo $result['message']; ?>
                    </div>
                <?php endforeach; ?>
                <div style="margin-top: 20px; text-align: center;">
                    <a href="pages/marketing_content.php" style="text-decoration: none; color: #0d6efd;">ไปยังหน้า Content Plan &rarr;</a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>