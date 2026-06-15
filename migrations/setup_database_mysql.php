<?php
// migrations/setup_database_mysql.php
// Central MySQL Database setup and schema generation script.
// Automatically reads schema from SQLite, translates it to MySQL, and creates the tables on MySQL.

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// This script should only be run by admin or via CLI
if (PHP_SAPI !== 'cli') {
    requireApiLogin();
    $currentUser = getCurrentUser();
    if (($currentUser['role'] ?? '') !== 'admin') {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Forbidden: Admin access required.']);
        exit;
    }
}

$sqlite_path = __DIR__ . '/../database/app_database.sqlite';

if (!file_exists($sqlite_path)) {
    die("Error: SQLite source database not found at: $sqlite_path\n");
}

if (DB_TYPE !== 'mysql') {
    die("Error: DB_TYPE in config is not set to 'mysql'. Current DB_TYPE: " . DB_TYPE . "\n");
}

try {
    // 1. Connect to MySQL and SQLite
    $mysql = getPDO(); // Will connect to MySQL since DB_TYPE is mysql
    $sqlite = new PDO('sqlite:' . $sqlite_path);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "==================================================\n";
    echo "MYSQL SCHEMA CREATION AND CONFIGURATION TOOL\n";
    echo "==================================================\n";
    
    // Disable Foreign Key checks during setup to prevent creation order issues
    $mysql->exec("SET FOREIGN_KEY_CHECKS = 0");
    
    // 2. Fetch all tables from SQLite
    $stmt = $sqlite->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
    $tables = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "Converting and creating " . count($tables) . " tables on MySQL...\n\n";
    
    foreach ($tables as $t) {
        $name = $t['name'];
        $sql = $t['sql'];
        
        // Translate SQLite SQL to MySQL
        
        // A. AUTOINCREMENT -> AUTO_INCREMENT
        $sql = preg_replace('/AUTOINCREMENT/i', 'AUTO_INCREMENT', $sql);
        
        // B. INTEGER PRIMARY KEY -> INT AUTO_INCREMENT PRIMARY KEY
        $sql = preg_replace('/INTEGER PRIMARY KEY AUTO_INCREMENT/i', 'INT AUTO_INCREMENT PRIMARY KEY', $sql);
        $sql = preg_replace('/INTEGER PRIMARY KEY/i', 'INT AUTO_INCREMENT PRIMARY KEY', $sql);
        $sql = preg_replace('/INTEGER/i', 'INT', $sql);
        
        // C. DATETIME DEFAULT CURRENT_TIMESTAMP / (datetime('now'))
        $sql = preg_replace('/DEFAULT\s+\(datetime\(\'now\'\)\)/i', 'DEFAULT CURRENT_TIMESTAMP', $sql);
        $sql = preg_replace('/DEFAULT\s+\(datetime\(\'now\'\s*,\s*\'localtime\'\)\)/i', 'DEFAULT CURRENT_TIMESTAMP', $sql);
        
        // D. Double quotes to backticks for identifiers
        $sql = preg_replace('/"([a-zA-Z0-9_]+)"/', '`$1`', $sql);
        
        // E. Replace SQLite specific collation or dynamic definitions
        $sql = preg_replace('/COLLATE NOCASE/i', '', $sql);
        
        // F. Columns with TEXT that are key columns or indexed must be VARCHAR in MySQL
        $key_cols = [
            'username', 'email', 'branch_code', 'control_number', 'pv_code', 'ins_code', 
            'metric_key', 'keyword', 'name', 'contact_name', 'status', 'province', 
            'district', 'subdistrict', 'postal_code', 'tracking_no', 'target_month', 'row_type'
        ];
        foreach ($key_cols as $col) {
            $sql = preg_replace("/\b$col\b\s+TEXT/i", "$col VARCHAR(191)", $sql);
        }
        
        // G. Map TEXT to VARCHAR(255) for standard text columns to avoid BLOB indexing issues
        $text_to_varchar = [
            'phone', 'address', 'location_link', 'coordinates', 'driver_name', 'driver_nickname',
            'pickup_status', 'payment_status', 'printed_status', 'control_sheet_sheet_status', 
            'call_request_status', 'calling_staff_name', 'notes', 'license_plate', 'staff_type', 'photo',
            'linked_status', 'type', 'category', 'account_group', 'rc_code', 'channel', 'tax_id',
            'bank_name', 'bank_account_name', 'bank_account_no', 'source', 'source_ref', 'payment_method',
            'description', 'slip_path', 'proof_path', 'payment_channel', 'action', 'role'
        ];
        foreach ($text_to_varchar as $col) {
            $sql = preg_replace("/\b$col\b\s+TEXT/i", "$col VARCHAR(255)", $sql);
        }
        
        // H. REAL/NUMERIC -> DOUBLE
        $sql = preg_replace('/REAL/i', 'DOUBLE', $sql);
        $sql = preg_replace('/NUMERIC/i', 'DECIMAL(15,2)', $sql);
        
        // I. Fix PRIMARY KEY(column AUTO_INCREMENT) in MySQL
        if (preg_match('/PRIMARY KEY\s*\(\s*`?([a-zA-Z0-9_]+)`?\s+AUTO_INCREMENT\s*\)/i', $sql, $matches)) {
            $pk_col = $matches[1];
            $sql = preg_replace('/PRIMARY KEY\s*\(\s*`?([a-zA-Z0-9_]+)`?\s+AUTO_INCREMENT\s*\)/i', "PRIMARY KEY (`$1`)", $sql);
            $sql = preg_replace('/`?\b' . $pk_col . '\b`?\s+INT\b/i', '`' . $pk_col . '` INT AUTO_INCREMENT', $sql);
        }
        
        // J. Add DROP TABLE IF EXISTS for idempotency
        echo "Creating table `$name`...\n";
        $mysql->exec("DROP TABLE IF EXISTS `$name`");
        $mysql->exec($sql);
        echo "✓ Table `$name` created successfully.\n";
    }
    
    echo "\nCreating indexes on MySQL...\n";
    
    // 3. Fetch all indexes from SQLite
    $stmt = $sqlite->query("SELECT name, sql FROM sqlite_master WHERE type='index' AND sql IS NOT NULL AND name NOT LIKE 'sqlite_%'");
    $indexes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($indexes as $idx) {
        $idx_name = $idx['name'];
        $idx_sql = $idx['sql'];
        
        // Convert double quotes to backticks
        $idx_sql = preg_replace('/"([a-zA-Z0-9_]+)"/', '`$1`', $idx_sql);
        
        echo "Creating index `$idx_name`...\n";
        try {
            $mysql->exec($idx_sql);
            echo "✓ Index `$idx_name` created successfully.\n";
        } catch (Exception $e) {
            echo "⚠ Warning: Could not create index `$idx_name`: " . $e->getMessage() . " (Skipping)\n";
        }
    }
    
    // 4. Create schema_migrations table on MySQL
    $mysql->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(255) PRIMARY KEY,
        run_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    echo "\n✓ Table `schema_migrations` created successfully.\n";
    
    // Re-enable Foreign Key checks
    $mysql->exec("SET FOREIGN_KEY_CHECKS = 1");
    
    echo "\n==================================================\n";
    echo "MySQL database schema created successfully!\n";
    echo "==================================================\n";
    
} catch (Exception $e) {
    echo "Fatal error during MySQL schema setup: " . $e->getMessage() . "\n";
    exit(1);
}
?>
