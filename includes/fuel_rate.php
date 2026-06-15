<?php
// includes/fuel_rate.php
// อ่านเรทราคาน้ำมันต่อกิโลเมตร (บาท/กม.) จากตาราง fuel_rate
// ใช้แถวที่ effective_date ล่าสุดที่ <= วันที่ที่ขอ (default = วันนี้)
// คืน float (บาท/กม.) หรือ null ถ้ายังไม่ตั้งเรท

if (!function_exists('getCurrentFuelRate')) {
    function getCurrentFuelRate(PDO $pdo, ?string $date = null): ?float {
        $date = $date ?: date('Y-m-d');
        try {
            $stmt = $pdo->prepare(
                "SELECT rate_per_km FROM fuel_rate
                 WHERE effective_date <= ?
                 ORDER BY effective_date DESC, id DESC
                 LIMIT 1"
            );
            $stmt->execute([$date]);
            $val = $stmt->fetchColumn();
            return $val === false ? null : (float)$val;
        } catch (Throwable $e) {
            // ตารางยังไม่ถูกสร้าง (ยังไม่ได้รัน migration)
            return null;
        }
    }
}

// เรทเฉพาะของพนักงาน/คันนั้น (ตาราง fuel_rate_staff) — คืน null ถ้าคันนั้นไม่ได้ตั้งเรทเฉพาะ
if (!function_exists('getStaffFuelRate')) {
    function getStaffFuelRate(PDO $pdo, ?int $staffId, ?string $date = null): ?float {
        if ($staffId === null) return null;
        $date = $date ?: date('Y-m-d');
        try {
            $stmt = $pdo->prepare(
                "SELECT rate_per_km FROM fuel_rate_staff
                 WHERE delivery_staff_id = ? AND effective_date <= ?
                 ORDER BY effective_date DESC, id DESC
                 LIMIT 1"
            );
            $stmt->execute([$staffId, $date]);
            $val = $stmt->fetchColumn();
            return $val === false ? null : (float)$val;
        } catch (Throwable $e) {
            return null;
        }
    }
}

// เรทที่ใช้จริง: เรทเฉพาะคัน ถ้ามี ไม่งั้น fallback เรทรวม
if (!function_exists('getEffectiveFuelRate')) {
    function getEffectiveFuelRate(PDO $pdo, ?int $staffId, ?string $date = null): ?float {
        $r = getStaffFuelRate($pdo, $staffId, $date);
        return $r !== null ? $r : getCurrentFuelRate($pdo, $date);
    }
}
