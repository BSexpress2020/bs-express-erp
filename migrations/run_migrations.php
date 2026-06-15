<?php
// migrations/run_migrations.php
// Central migration runner script to execute migrations in a safe, ordered, and non-repeating manner.

// Force display errors for migration logs
ini_set('display_errors', 1);
error_reporting(E_ALL);

$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die("Error: Database file not found at $db_path. Please run migrations/setup_database.php first.\n");
}

try {
    $pdo = new PDO('sqlite:' . $db_path);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // 1. Create schema_migrations table if not exists
    $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
        version TEXT PRIMARY KEY,
        run_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    
    // 2. Scan migrations directory
    $migrationsDir = __DIR__;
    $files = scandir($migrationsDir);
    $migrationFiles = [];
    
    foreach ($files as $file) {
        // Find migrate_*.php and optimize_*.php
        if (preg_match('/^(migrate_|optimize_).*\.php$/', $file)) {
            $migrationFiles[] = $file;
        }
    }
    
    // Sort files to run them in a consistent order (alphabetical)
    sort($migrationFiles);
    
    // 3. Fetch already executed migrations
    $stmt = $pdo->query("SELECT version FROM schema_migrations");
    $executedMigrations = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo "==================================================\n";
    echo "BS-ADMIN CENTRAL DATABASE MIGRATION RUNNER\n";
    echo "==================================================\n";
    echo "Total migration files found: " . count($migrationFiles) . "\n";
    echo "Already executed migrations: " . count($executedMigrations) . "\n\n";
    
    $runCount = 0;
    foreach ($migrationFiles as $file) {
        if (in_array($file, $executedMigrations)) {
            continue; // Skip already executed
        }
        
        echo "Running migration: $file ...\n";
        
        // Execute the migration file in a separate PHP CLI process to prevent exit/die from stopping the runner
        $filePath = $migrationsDir . '/' . $file;
        $command = "php -d display_errors=1 -f " . escapeshellarg($filePath);
        
        $output = [];
        $returnVar = 0;
        exec($command, $output, $returnVar);
        
        // Print output of the migration
        foreach ($output as $line) {
            echo "  | " . $line . "\n";
        }
        
        if ($returnVar === 0) {
            // Record execution in database
            $insertStmt = $pdo->prepare("INSERT INTO schema_migrations (version) VALUES (?)");
            $insertStmt->execute([$file]);
            echo "✓ Migration $file completed and recorded.\n\n";
            $runCount++;
        } else {
            echo "❌ Migration $file failed with exit code $returnVar. Stopping runner.\n\n";
            exit(1);
        }
    }
    
    echo "==================================================\n";
    if ($runCount === 0) {
        echo "Database is already up to date. No migrations run.\n";
    } else {
        echo "Successfully executed $runCount migration(s).\n";
    }
    echo "==================================================\n";
    
} catch (Exception $e) {
    echo "Fatal error during migration run: " . $e->getMessage() . "\n";
    exit(1);
}
?>
