<?php
// includes/delivery_expense_map.php
// Resolver: ประเภทค่าใช้จ่ายสายส่ง (expense_type) → account_id
// อ่านจากตารางตั้งค่า delivery_expense_account_map (สร้าง+seed โดย
// migrate_create_delivery_expense_account_map.php; แก้ได้ผ่าน UI ภายหลัง)
// คืน account_id (int) หรือ null ถ้าไม่มี mapping (พฤติกรรมเดิม = ไม่เติม account_id)

if (!function_exists('resolveDeliveryExpenseAccountId')) {
    function resolveDeliveryExpenseAccountId(PDO $pdo, string $expenseType): ?int {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            try {
                $rows = $pdo->query(
                    "SELECT expense_type, account_id FROM delivery_expense_account_map"
                )->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $cache[trim((string)$r['expense_type'])] = (int)$r['account_id'];
                }
            } catch (Throwable $e) {
                // ตารางยังไม่ถูกสร้าง → ไม่ map
                $cache = [];
            }
        }
        $key = trim($expenseType);
        return $cache[$key] ?? null;
    }
}
