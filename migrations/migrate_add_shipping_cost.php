<?php
// Migration Script: Add total_shipping_cost column to pickup_jobs table
// This script safely adds the new column without losing existing data

$db_path = getenv('DB_PATH') ?: (__DIR__ . '/../database/app_database.sqlite');

if (!file_exists($db_path)) {
    die('<div style="color: #e74c3c; padding: 20px; font-family: Arial;">ไม่พบไฟล์ฐานข้อมูล: ' . htmlspecialchars($db_path) . '</div>');
}

?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>อัพเดทฐานข้อมูล - เพิ่มคอลัมน์ยอดค่าขนส่ง</title>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;500;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Sarabun', sans-serif; line-height: 1.6; color: #333; background: #f4f7f6; margin: 0; padding: 20px; }
        .container { max-width: 800px; margin: 20px auto; background: #fff; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        h1 { color: #2c3e50; border-bottom: 2px solid #ecf0f1; padding-bottom: 10px; }
        .message { padding: 15px; margin-bottom: 15px; border-radius: 5px; border-left-width: 5px; border-left-style: solid; }
        .success { border-color: #2ecc71; background-color: #e8f8f0; color: #1a653a; }
        .error { border-color: #e74c3c; background-color: #fdedec; color: #a12c21; }
        .info { border-color: #3498db; background-color: #eaf5fb; color: #20628a; }
        .warning { border-color: #f39c12; background-color: #fef8e7; color: #9c650e; }
        .button { display: inline-block; padding: 10px 20px; background-color: #3498db; color: white; text-decoration: none; border-radius: 5px; font-weight: 500; border: none; cursor: pointer; }
        .button:hover { background-color: #2980b9; }
        code { background: #ecf0f1; padding: 2px 6px; border-radius: 3px; font-family: monospace; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #ecf0f1; }
        th { background-color: #ecf0f1; font-weight: 600; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔄 อัพเดทฐานข้อมูล - เพิ่มคอลัมน์ยอดค่าขนส่ง</h1>

        <?php
        try {
            $pdo = new PDO('sqlite:' . $db_path);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            echo '<div class="info message">✓ เชื่อมต่อกับฐานข้อมูลสำเร็จ</div>';
            
            // Check if column already exists
            $stmt = $pdo->query("PRAGMA table_info(pickup_jobs)");
            $columns = $stmt->fetchAll(PDO::FETCH_COLUMN, 1);
            
            if (in_array('total_shipping_cost', $columns)) {
                echo '<div class="warning message">⚠ คอลัมน์ <code>total_shipping_cost</code> มีอยู่แล้ว ไม่จำเป็นต้องเพิ่มอีก</div>';
            } else {
                // Add the column
                $pdo->exec("ALTER TABLE pickup_jobs ADD COLUMN total_shipping_cost REAL;");
                echo '<div class="success message">✓ เพิ่มคอลัมน์ <code>total_shipping_cost</code> สำเร็จ</div>';
                
                // Verify the column was added
                $stmt = $pdo->query("PRAGMA table_info(pickup_jobs)");
                $columns_after = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                echo '<div class="info message"><strong>รายละเอียดของคอลัมน์ใหม่:</strong><br>';
                $shipping_col = array_filter($columns_after, function($col) {
                    return $col['name'] === 'total_shipping_cost';
                });
                if (!empty($shipping_col)) {
                    $col = array_values($shipping_col)[0];
                    echo 'ชื่อ: <code>' . htmlspecialchars($col['name']) . '</code><br>';
                    echo 'ประเภท: <code>' . htmlspecialchars($col['type']) . '</code><br>';
                    echo 'ค่าเริ่มต้น: <code>' . htmlspecialchars($col['dflt_value'] ?? 'NULL') . '</code>';
                }
                echo '</div>';
            }
            
            // Display table structure
            echo '<h2>โครงสร้างตาราง pickup_jobs</h2>';
            $stmt = $pdo->query("PRAGMA table_info(pickup_jobs)");
            $all_columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo '<table>';
            echo '<thead><tr><th>ลำดับ</th><th>ชื่อคอลัมน์</th><th>ประเภท</th><th>ค่าเริ่มต้น</th><th>Nullable</th></tr></thead>';
            echo '<tbody>';
            foreach ($all_columns as $col) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars($col['cid']) . '</td>';
                echo '<td><code>' . htmlspecialchars($col['name']) . '</code></td>';
                echo '<td>' . htmlspecialchars($col['type']) . '</td>';
                echo '<td>' . htmlspecialchars($col['dflt_value'] ?? '-') . '</td>';
                echo '<td>' . ($col['notnull'] ? 'No' : 'Yes') . '</td>';
                echo '</tr>';
            }
            echo '</tbody>';
            echo '</table>';
            
            // Get record count
            $stmt = $pdo->query("SELECT COUNT(*) FROM pickup_jobs");
            $count = $stmt->fetchColumn();
            
            echo '<div class="info message" style="margin-top: 20px;">📊 จำนวนระเบียนในตาราง <code>pickup_jobs</code>: <strong>' . number_format($count) . '</strong> รายการ</div>';
            
            echo '<div class="success message" style="margin-top: 20px;">✓ อัพเดทฐานข้อมูลเสร็จสมบูรณ์! คุณสามารถลบไฟล์สคริปต์นี้ได้แล้ว</div>';
            
        } catch (PDOException $e) {
            echo '<div class="error message"><strong>❌ เกิดข้อผิดพลาด:</strong><br>' . htmlspecialchars($e->getMessage()) . '</div>';
        } catch (Exception $e) {
            echo '<div class="error message"><strong>❌ เกิดข้อผิดพลาด:</strong><br>' . htmlspecialchars($e->getMessage()) . '</div>';
        }
        ?>
    </div>
</body>
</html>
