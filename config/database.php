<?php
// config/database.php
// กำหนด path ของ SQLite database ให้ชี้ไปที่ app_database.sqlite ที่ root

define('DB_PATH', __DIR__ . '/../app_database.sqlite');

class Database {
    private $pdo;
    
    public function __construct() {
        try {
            $this->pdo = new PDO('sqlite:' . DB_PATH);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->createTables();
        } catch(PDOException $e) {
            die('Connection failed: ' . $e->getMessage());
        }
    }
    
    private function createTables() {
        $sql = "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            email TEXT UNIQUE NOT NULL,
            password TEXT NOT NULL,
            full_name TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            last_login DATETIME,
            is_active INTEGER DEFAULT 1
        )";
        
        $this->pdo->exec($sql);
        
        // สร้างผู้ใช้ admin เริ่มต้น
        $this->createDefaultAdmin();
    }
    
    private function createDefaultAdmin() {
        $check = $this->pdo->prepare("SELECT COUNT(*) FROM users WHERE username = 'admin'");
        $check->execute();
        
        if ($check->fetchColumn() == 0) {
            $stmt = $this->pdo->prepare("INSERT INTO users (username, email, password, full_name) VALUES (?, ?, ?, ?)");
            $stmt->execute(['admin', 'admin@example.com', password_hash('admin123', PASSWORD_DEFAULT), 'Administrator']);
        }
    }
    
    public function getConnection() {
        return $this->pdo;
    }
}
?>