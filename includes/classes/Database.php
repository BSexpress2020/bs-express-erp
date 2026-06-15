<?php
// A class to handle the database connection using the Singleton pattern.
class Database {
    private static $instance = null;
    private $pdo;

    private function __construct() {
        try {
            if (DB_TYPE === 'sqlite') {
                $db_path = DB_PATH;
                $db_dir = dirname($db_path);
                if (!is_dir($db_dir)) {
                    mkdir($db_dir, 0775, true);
                }
                $this->pdo = new PDO('sqlite:' . $db_path);
                $this->pdo->exec('PRAGMA foreign_keys = ON;');

                // --- PERFORMANCE TUNING START ---
                // Use Write-Ahead Logging for better concurrency and performance on network drives.
                $this->pdo->exec('PRAGMA journal_mode = WAL;'); 
                // Set synchronous mode to NORMAL for a good balance of speed and safety.
                $this->pdo->exec('PRAGMA synchronous = NORMAL;'); 
                // --- PERFORMANCE TUNING END ---

            } elseif (DB_TYPE === 'mysql') {
                $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
                $this->pdo = new PDO($dsn, DB_USER, DB_PASS);
                $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
            } else {
                throw new Exception("Unsupported DB_TYPE defined in config.");
            }
            
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            // In a real application, you'd want to log this error and show a user-friendly message.
            die("Database connection failed: " . $e->getMessage());
        }
    }

    public static function getInstance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection(): PDO {
        return $this->pdo;
    }

    // Prevent cloning and unserialization
    private function __clone() {}
    public function __wakeup() {}
}
