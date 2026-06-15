<?php
// includes/income_account_map.php
// Resolver: (center, direction, area, pay_type) → account_id สำหรับแถว "รับ" (income)
// อ่านจากตารางตั้งค่า income_account_map (สร้าง+seed โดย migrate_create_income_account_map.php
// และจะมี UI แก้ต่อสาขาในงานวันที่ 6 มิ.ย.)
//
// direction : 'ต้นทาง' | 'ปลายทาง'
// area      : '10' (9 จังหวัด BS) | '67'
// pay_type  : '' (ปกติ) | 'credit' (ลูกค้า Cr.) | 'return' (สินค้าคืน)
//
// คืน account_id (int) หรือ null ถ้าไม่มี mapping (พฤติกรรมเดิม = ไม่เติม account_id)

if (!function_exists('resolveIncomeAccountId')) {
    function resolveIncomeAccountId(PDO $pdo, string $centerCode, string $direction, string $area, string $payType = ''): ?int {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            try {
                $rows = $pdo->query(
                    "SELECT center_code, direction, area, pay_type, account_id FROM income_account_map"
                )->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $key = strtoupper(trim((string)$r['center_code']))."\x1f".$r['direction']."\x1f".$r['area']."\x1f".$r['pay_type'];
                    $cache[$key] = (int)$r['account_id'];
                }
            } catch (Throwable $e) {
                // ตารางยังไม่ถูกสร้าง (ยังไม่ได้รัน migration) → ไม่ map
                $cache = [];
            }
        }

        $c = strtoupper(trim($centerCode));
        // ลำดับความสำคัญ: เจาะจงสุด → กว้างสุด
        // ถ้าเป็น credit/return แต่สายนั้นไม่มีบัญชีเฉพาะ → fallback ลงบัญชีปกติ (ทิศทาง×พื้นที่)
        $candidates = [
            [$direction, $area, $payType],   // เป๊ะ
            [$direction, '',    $payType],   // ทุกพื้นที่ (เช่น credit/return ที่ตั้งแบบไม่ระบุพื้นที่)
        ];
        if ($payType !== '') {
            $candidates[] = [$direction, $area, ''];  // fallback → บัญชีปกติ
            $candidates[] = [$direction, '',    ''];
        }

        foreach ($candidates as [$d, $a, $pt]) {
            $key = $c."\x1f".$d."\x1f".$a."\x1f".$pt;
            if (isset($cache[$key])) return $cache[$key];
        }
        return null;
    }
}
