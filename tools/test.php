<?php
// File: database_setup.php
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
        require_once __DIR__ . '/includes/config.php';
        require_once __DIR__ . '/includes/db.php';
        require_once __DIR__ . '/includes/classes/Database.php';

        $pdo = Database::getInstance()->getConnection();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $results[] = ['status' => 'info', 'message' => 'เชื่อมต่อฐานข้อมูลสำเร็จ...'];

        // --- รวมคำสั่ง SQL ทั้งหมด ---
        $sql_commands = [
            "ALTER TABLE users ADD COLUMN avatar_url TEXT NULL;",
            
            "CREATE TABLE IF NOT EXISTS posts (
                id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                content TEXT NOT NULL,
                media_url TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
            );",

            "CREATE TABLE IF NOT EXISTS post_likes (
                post_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                PRIMARY KEY(post_id, user_id),
                FOREIGN KEY(post_id) REFERENCES posts(id) ON DELETE CASCADE,
                FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
            );",

            "CREATE TABLE IF NOT EXISTS post_comments (
                id INTEGER NOT NULL PRIMARY KEY AUTOINCREMENT,
                post_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                content TEXT NOT NULL,
                parent_id INTEGER NULL REFERENCES post_comments(id) ON DELETE CASCADE,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY(post_id) REFERENCES posts(id) ON DELETE CASCADE,
                FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
            );",

            "CREATE TABLE IF NOT EXISTS comment_likes (
                comment_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                PRIMARY KEY(comment_id, user_id),
                FOREIGN KEY(comment_id) REFERENCES post_comments(id) ON DELETE CASCADE,
                FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
            );"
        ];

        // --- ทำการรันแต่ละคำสั่ง ---
        foreach ($sql_commands as $command) {
            $command_short = substr(trim($command), 0, 40) . '...';
            try {
                $pdo->exec($command);
                $results[] = ['status' => 'success', 'message' => "สำเร็จ: <code>{$command_short}</code>"];
            } catch (PDOException $e) {
                // ตรวจสอบว่าเป็น error 'duplicate column' หรือไม่ ถ้าใช่ให้ถือว่าผ่าน
                if (strpos($e->getMessage(), 'duplicate column name') !== false || strpos($e->getMessage(), 'already exists') !== false) {
                     $results[] = ['status' => 'warning', 'message' => "ข้าม: <code>{$command_short}</code> (มีอยู่แล้ว)"];
                } else {
                    $results[] = ['status' => 'error', 'message' => "ล้มเหลว: <code>{$command_short}</code> - " . $e->getMessage()];
                }
            }
        }

        $results[] = ['status' => 'info', 'message' => 'อัปเดตฐานข้อมูลเสร็จสมบูรณ์!'];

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
    <title>Database Setup</title>
    <link href="https://fonts.googleapis.com/css2?family=Kanit:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Kanit', sans-serif; background-color: #f4f4f4; color: #333; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
        .container { background-color: #fff; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); max-width: 800px; width: 90%; }
        h1 { color: #dc3545; border-bottom: 2px solid #dc3545; padding-bottom: 0.5rem; }
        .warning { background-color: #fff3cd; color: #856404; border: 1px solid #ffeeba; padding: 1rem; border-radius: 4px; margin-bottom: 1.5rem; }
        .warning strong { font-weight: 600; }
        .btn { background-color: #007bff; color: #fff; border: none; padding: 0.8rem 1.5rem; border-radius: 4px; font-size: 1rem; cursor: pointer; transition: background-color 0.2s; font-family: 'Kanit', sans-serif; }
        .btn:hover { background-color: #0056b3; }
        .results { margin-top: 2rem; border-top: 1px solid #eee; padding-top: 1.5rem; }
        .result-item { padding: 0.5rem; border-radius: 4px; margin-bottom: 0.5rem; font-family: monospace; font-size: 0.9rem; }
        .result-item.success { background-color: #d4edda; color: #155724; }
        .result-item.error { background-color: #f8d7da; color: #721c24; }
        .result-item.info { background-color: #cce5ff; color: #004085; }
        .result-item.warning { background-color: #fff3cd; color: #856404; }
        code { background-color: rgba(0,0,0,0.05); padding: 2px 4px; border-radius: 3px; }
    </style>
</head>
<body>
    <div class="container">
        <h1><i class="fas fa-database"></i> ตั้งค่าฐานข้อมูล</h1>
        <div class="warning">
            <strong>คำเตือน!</strong> สคริปต์นี้จะทำการแก้ไขโครงสร้างฐานข้อมูลของคุณ<br>
            กรุณาสำรองข้อมูลก่อนดำเนินการ และ<strong>ลบไฟล์นี้ทิ้งทันที</strong>หลังจากใช้งานเสร็จสิ้น
        </div>

        <?php if (empty($setup_results)): ?>
            <form method="POST">
                <button type="submit" name="run_setup" class="btn">Run Database Setup</button>
            </form>
        <?php else: ?>
            <div class="results">
                <h2>ผลลัพธ์การทำงาน:</h2>
                <?php foreach ($setup_results as $result): ?>
                    <div class="result-item <?php echo htmlspecialchars($result['status']); ?>">
                        <?php echo $result['message']; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
