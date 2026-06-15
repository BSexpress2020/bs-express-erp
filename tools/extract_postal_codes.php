<?php
/**
 * extract_postal_codes.php
 * ไฟล์สำหรับแยกและอัปเดตรหัสไปรษณีย์จากฟิลด์ address
 */

echo "<h1>แยกและอัปเดตรหัสไปรษณีย์</h1>";
echo "<pre>";

require_once __DIR__ . '/includes/db.php';

try {
    $pdo = getPDO();

    // เลือกข้อมูลที่ไม่มี postal_code แต่มี address
    $stmt = $pdo->query('SELECT id, address FROM customer_locations WHERE (postal_code IS NULL OR postal_code = "") AND address IS NOT NULL AND address != ""');
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "พบข้อมูลที่ต้องอัปเดต: " . count($records) . " รายการ\n\n";

    $updated = 0;
    $errors = 0;

    foreach ($records as $record) {
        $id = $record['id'];
        $address = $record['address'];

        // ค้นหาหมายเลข 5 หลักที่อยู่ท้ายสุด (รหัสไปรษณีย์ไทย)
        if (preg_match('/(\d{5})\s*$/', $address, $matches)) {
            $postal_code = $matches[1];

            try {
                // อัปเดตฐานข้อมูล
                $update_stmt = $pdo->prepare('UPDATE customer_locations SET postal_code = ? WHERE id = ?');
                $update_stmt->execute([$postal_code, $id]);

                echo "ID {$id}: อัปเดต postal_code เป็น {$postal_code}\n";
                $updated++;
            } catch (Exception $e) {
                echo "ID {$id}: อัปเดตไม่สำเร็จ - " . $e->getMessage() . "\n";
                $errors++;
            }
        } else {
            echo "ID {$id}: ไม่พบรหัสไปรษณีย์ในที่อยู่\n";
            $errors++;
        }
    }

    echo "\nสรุป:\n";
    echo "อัปเดตสำเร็จ: {$updated} รายการ\n";
    echo "ไม่พบรหัสไปรษณีย์: {$errors} รายการ\n";

} catch(Exception $e) {
    echo "เกิดข้อผิดพลาด: " . $e->getMessage() . "\n";
}

echo "</pre>";
?>