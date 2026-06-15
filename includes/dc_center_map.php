<?php
// includes/dc_center_map.php
// Resolver: รหัส DC (Quickwin Column M) → center_code
// อ่านจากตารางตั้งค่า dc_center_map (สร้าง+seed โดย migrate_create_dc_center_map.php)
//
// ลำดับการ resolve: exact (รหัสเต็ม) ก่อน → prefix (ขึ้นต้นด้วย)
// ถ้าตารางยังไม่ถูกสร้าง/ว่าง (ยังไม่ได้รัน migration) → fallback ใช้ DC_CENTER_DEFAULTS
// เพื่อให้ import ทำงานต่อได้ ไม่พังก่อน deploy migration
// คืน center_code (string) หรือ '' ถ้า map ไม่ได้ (caller ข้ามแถวนั้น)

if (!function_exists('loadDcCenterMap')) {

    // ค่าตั้งต้น (ต้องตรงกับ $SEED ใน migrate_create_dc_center_map.php)
    // ใช้เฉพาะตอนตารางยังไม่พร้อม — ตารางคือแหล่งข้อมูลจริง
    function dcCenterDefaults(): array {
        return [
            'exact' => [
                'DC0002' => 'BS-C5',  'DC0041' => 'BS-C5',
                'DC0003' => 'BS-SBE',
                'DC0007' => 'BS-NET', 'DC0008' => 'BS-NET', 'DC0010' => 'BS-NET',
                'DC0013' => 'BS-NET', 'DC0018' => 'BS-NET', 'DC0024' => 'BS-NET',
                'DC0034' => 'BS-NET',
                'DC0051' => 'BS-L3',
                'DC0043' => 'BS-CALL',
                'DC0044' => 'BS-SD',
                'DC0046' => 'BS-ONL',
            ],
            'prefix' => [
                'DP' => 'BS-DP',
                'RC' => 'BS-PU',
            ],
        ];
    }

    // คืน ['exact' => [DCCODE=>center,...], 'prefix' => [PREFIX=>center,...]]
    function loadDcCenterMap(PDO $pdo): array {
        static $cache = null;
        if ($cache !== null) return $cache;

        $exact = []; $prefix = [];
        try {
            $rows = $pdo->query(
                "SELECT match_type, dc_code, center_code FROM dc_center_map ORDER BY id"
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $code = strtoupper(trim((string)$r['dc_code']));
                if ($code === '') continue;
                if ($r['match_type'] === 'prefix') $prefix[$code] = $r['center_code'];
                else                               $exact[$code]  = $r['center_code'];
            }
        } catch (Throwable $e) {
            // ตารางยังไม่ถูกสร้าง → ใช้ default
        }

        // ตารางว่าง/ไม่พร้อม → fallback ใช้ค่าตั้งต้น
        if (empty($exact) && empty($prefix)) {
            $cache = dcCenterDefaults();
        } else {
            $cache = ['exact' => $exact, 'prefix' => $prefix];
        }
        return $cache;
    }

    function resolveDcCenterCode(PDO $pdo, string $dcCode): string {
        $upper = strtoupper(trim($dcCode));
        if ($upper === '') return '';
        $map = loadDcCenterMap($pdo);
        if (isset($map['exact'][$upper])) return $map['exact'][$upper];
        foreach ($map['prefix'] as $pfx => $center) {
            if (str_starts_with($upper, $pfx)) return $center;
        }
        return '';
    }
}
