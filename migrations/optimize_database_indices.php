<?php
// migrations/optimize_database_indices.php
// Migration Script: Add indexes to notifications & journal tables, prune old notifications, and VACUUM the DB.

$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die("Database not found at: $db_path\n");
}

try {
    $pdo = new PDO('sqlite:' . $db_path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "1. Creating index on notifications table...\n";
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_notifications_user_is_read ON notifications (user_id, is_read)");
    echo "✓ Index idx_notifications_user_is_read created successfully.\n\n";
    
    echo "2. Creating indexes on journal_reconciliation_received table...\n";
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_jrr_item_date ON journal_reconciliation_received (item_date)");
    echo "✓ Index idx_jrr_item_date created successfully.\n";
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_jrr_tracking_no ON journal_reconciliation_received (tracking_no)");
    echo "✓ Index idx_jrr_tracking_no created successfully.\n\n";
    
    echo "3. Pruning old notifications (older than 30 days)...\n";
    // Check count first
    $stmt = $pdo->query("SELECT COUNT(*) FROM notifications");
    $before_count = $stmt->fetchColumn();
    $stmt->closeCursor();
    $stmt = null;
    echo "Total notifications before pruning: " . number_format($before_count) . "\n";
    
    $prune_stmt = $pdo->exec("DELETE FROM notifications WHERE created_at < date('now', '-30 days')");
    
    $stmt = $pdo->query("SELECT COUNT(*) FROM notifications");
    $after_count = $stmt->fetchColumn();
    $stmt->closeCursor();
    $stmt = null;
    echo "✓ Pruned " . number_format($before_count - $after_count) . " notifications.\n";
    echo "Total notifications after pruning: " . number_format($after_count) . "\n\n";
    
    echo "4. Shrinking database file size (VACUUM). This may take a moment...\n";
    $start_size = filesize($db_path);
    echo "Original database size: " . number_format($start_size / (1024 * 1024), 2) . " MB\n";
    
    $pdo->exec("VACUUM");
    
    // Clear PHP stat cache to get updated size
    clearstatcache();
    $end_size = filesize($db_path);
    echo "✓ Database vacuumed successfully.\n";
    echo "Optimized database size: " . number_format($end_size / (1024 * 1024), 2) . " MB\n";
    echo "Saved: " . number_format(($start_size - $end_size) / (1024 * 1024), 2) . " MB\n\n";
    
    echo "Database optimization completed successfully!\n";
    
} catch (Exception $e) {
    echo "Error during optimization: " . $e->getMessage() . "\n";
    exit(1);
}
?>
