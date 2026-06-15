<?php
/**
 * preview_postal_codes.php
 * ไฟล์สำหรับแสดงตัวอย่างการแยก postal_code จาก address
 */

echo "<h1>แสดงตัวอย่างการแยก postal_code</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // เลือกข้อมูลตัวอย่าง
    $stmt = $pdo->query('SELECT id, address FROM customer_locations WHERE address IS NOT NULL AND address != "" LIMIT 20');
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "ตัวอย่างการแยก postal_code:\n\n";

    foreach ($records as $record) {
        $id = $record['id'];
        $address = $record['address'];

        echo "ID {$id}: {$address}\n";

        // ค้นหาหมายเลข 5 หลักที่อยู่ท้ายสุด
        if (preg_match('/(\d{5})\s*$/', $address, $matches)) {
            $postal_code = $matches[1];
            echo "  → พบ postal_code: {$postal_code}\n";
        } else {
            echo "  → ไม่พบ postal_code\n";
        }
        echo "\n";
    }

} catch(Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
?>