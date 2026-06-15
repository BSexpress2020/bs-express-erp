<?php
// migrations/shrink_database.php
// Utility to run VACUUM and optimize SQLite database size

ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$db_path = defined('DB_PATH') ? DB_PATH : (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die("Error: Database file not found at: $db_path\n");
}

function getFormattedSize($file) {
    clearstatcache();
    $size = filesize($file);
    return number_format($size) . " bytes (" . number_format($size / (1024 * 1024), 2) . " MB)";
}

try {
    echo "==================================================\n";
    echo "SQLITE DATABASE SHRINK & VACUUM UTILITY\n";
    echo "==================================================\n";
    echo "Database file: $db_path\n";
    
    $sizeBefore = getFormattedSize($db_path);
    echo "Size BEFORE VACUUM: $sizeBefore\n";
    echo "Running VACUUM... (This may take a moment)\n";
    
    $pdo = getPDO();
    
    // SQLite VACUUM cannot be run inside a transaction.
    // getPDO attributes should be fine.
    $pdo->exec("VACUUM");
    
    $sizeAfter = getFormattedSize($db_path);
    echo "Size AFTER VACUUM:  $sizeAfter\n";
    echo "==================================================\n";
    echo "Vacuum complete!\n";
    
} catch (Exception $e) {
    echo "Fatal error during VACUUM: " . $e->getMessage() . "\n";
    exit(1);
}
