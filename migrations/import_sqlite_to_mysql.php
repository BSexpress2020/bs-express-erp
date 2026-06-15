<?php
// migrations/import_sqlite_to_mysql.php
// Data Migration Utility: Transports data table-by-table from SQLite to MySQL.
// Safely handles FK constraints, truncates destination tables, and uses transaction batching.

ini_set('display_errors', 1);
error_reporting(E_ALL);

// Increase memory limit and execution time for large data sets
ini_set('memory_limit', '512M');
set_time_limit(600); // 10 minutes

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Auth Guard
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
    die("Error: DB_TYPE in config is not set to 'mysql'. Please set it in config.local.php before running this migration.\n");
}

try {
    // 1. Connect to MySQL and SQLite
    $mysql = getPDO(); // Will connect to MySQL since DB_TYPE is mysql
    $sqlite = new PDO('sqlite:' . $sqlite_path);
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "==================================================\n";
    echo "SQLITE TO MYSQL DATA MIGRATION UTILITY\n";
    echo "==================================================\n";
    
    // Disable Foreign Key checks to allow out-of-order inserts and truncates
    $mysql->exec("SET FOREIGN_KEY_CHECKS = 0");
    
    // 2. Fetch all tables from SQLite
    $stmt = $sqlite->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo "Starting migration of " . count($tables) . " tables...\n\n";
    
    $totalMigratedRows = 0;
    
    foreach ($tables as $table) {
        echo "Migrating table `$table`...\n";
        
        // A. Read columns structure of table from SQLite
        $stmt_cols = $sqlite->query("PRAGMA table_info(`$table`)");
        $cols = $stmt_cols->fetchAll(PDO::FETCH_ASSOC);
        $colNames = array_column($cols, 'name');
        
        if (empty($colNames)) {
            echo "  ⚠ Warning: No columns found for table `$table`. Skipping.\n";
            continue;
        }
        
        // B. Fetch rows from SQLite
        $stmt_rows = $sqlite->query("SELECT * FROM `$table`");
        $rows = $stmt_rows->fetchAll(PDO::FETCH_ASSOC);
        $rowCount = count($rows);
        
        echo "  - Found $rowCount row(s) in SQLite.\n";
        
        // C. Clear table in MySQL (Truncate)
        $mysql->exec("TRUNCATE TABLE `$table`");
        
        if ($rowCount === 0) {
            echo "  ✓ Table `$table` is empty. Completed.\n\n";
            continue;
        }
        
        // D. Prepare Insert SQL statement for MySQL
        $escapedCols = array_map(function($c) { return "`$c`"; }, $colNames);
        $placeholders = array_fill(0, count($colNames), "?");
        
        $insertSql = "INSERT INTO `$table` (" . implode(', ', $escapedCols) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $insertStmt = $mysql->prepare($insertSql);
        
        // E. Insert in transaction batches (very fast)
        $batchSize = 500;
        $mysql->beginTransaction();
        
        $count = 0;
        foreach ($rows as $row) {
            // Re-order values to match column sequence
            $values = [];
            foreach ($colNames as $col) {
                $values[] = $row[$col];
            }
            
            $insertStmt->execute($values);
            $count++;
            
            // Commit and restart transaction every 500 rows
            if ($count % $batchSize === 0) {
                $mysql->commit();
                $mysql->beginTransaction();
            }
        }
        
        // Commit remaining rows
        if ($mysql->inTransaction()) {
            $mysql->commit();
        }
        
        $totalMigratedRows += $rowCount;
        echo "  ✓ Successfully migrated $rowCount row(s) to MySQL.\n\n";
    }
    
    // 3. Re-enable Foreign Key checks
    $mysql->exec("SET FOREIGN_KEY_CHECKS = 1");
    
    echo "==================================================\n";
    echo "Migration completed successfully!\n";
    echo "Total tables migrated: " . count($tables) . "\n";
    echo "Total rows migrated: " . number_format($totalMigratedRows) . "\n";
    echo "==================================================\n";
    
} catch (Exception $e) {
    if (isset($mysql) && $mysql->inTransaction()) {
        $mysql->rollBack();
    }
    // Make sure we re-enable foreign keys if we crash
    if (isset($mysql)) {
        $mysql->exec("SET FOREIGN_KEY_CHECKS = 1");
    }
    echo "Fatal error during migration: " . $e->getMessage() . "\n";
    exit(1);
}
?>
