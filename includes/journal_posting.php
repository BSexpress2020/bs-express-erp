<?php
// includes/journal_posting.php
// "เส้น Post" — โพสต์รายการรับ/จ่ายของใบกระทบยอด (journal_reconciliation) ที่ "ปิดยอด (closed)"
// ลงเป็นรายการบัญชีแยกประเภท (G/L) แบบ double-entry ในตาราง journal_reconciliation_items
// แผนสัปดาห์ 3 วันที่ 15 มิ.ย. 2569 — แหล่งความจริงเดียวของกฎ DR/CR + การบรรจุเงินสด
//
// โมเดล (เคาะ 15 มิ.ย.):
//   • แต่ละแถว "รับ" (received)  → ลงบัญชีรายรับ (account_id) ด้าน "ตามธรรมชาติของหมวด"
//   • แต่ละแถว "จ่าย" (payment)  → ลงบัญชีค่าใช้จ่าย (account_id) ด้าน "ตามธรรมชาติของหมวด"
//   • เงินสด/ธนาคาร = "บรรทัดถ่วงดุล" (balancing) บัญชี 1010 — รับสุทธิ−จ่ายสุทธิ ทำให้ DR=CR เสมอ
//   • แถวที่ยังไม่มี account_id (ยังไม่ map หมวด) → ข้าม + นับไว้รายงาน (กันยอดเพี้ยน, ให้ guard วันที่ 16 จับ)
//   • ทีม (P&L แยกทีม): customer → accounting_team_id, ถ้าไม่มีใช้ทีมของศูนย์
//
// idempotent: โพสต์ซ้ำ = ลบ items เดิมของใบนั้นแล้วสร้างใหม่ (กัน post ซ้ำ)

if (!function_exists('jpNaturalSide')) {

    // ── ด้านปกติของบัญชีตามรหัส (มาตรฐานสัปดาห์ 1: 1=สินทรัพย์ 2=หนี้สิน 3=ทุน 4=รายได้ 5=ค่าใช้จ่าย) ──
    // 1,5 → debit ; 2,3,4 → credit. fallback ใช้ category ไทยถ้ารหัสแปลก
    function jpNaturalSide(?string $code, ?string $category = null): string {
        $c = substr(ltrim((string)$code), 0, 1);
        if ($c === '1' || $c === '5') return 'debit';
        if ($c === '2' || $c === '3' || $c === '4') return 'credit';
        if ($category === 'สินทรัพย์' || $category === 'รายจ่าย') return 'debit';
        return 'credit';
    }

    // ── หา account_id ของบัญชีเงินสด 1010 (cache) ──
    function jpCashAccountId(PDO $pdo): ?int {
        static $cache = false;
        if ($cache !== false) return $cache;
        $st = $pdo->prepare("SELECT id FROM chart_of_accounts WHERE account_code = '1010' AND deleted_at IS NULL LIMIT 1");
        $st->execute();
        $id = $st->fetchColumn();
        return $cache = ($id !== false ? (int)$id : null);
    }

    // ── ข้อมูลบัญชี (code, category) ตาม id (cache รวม) ──
    function jpAccountInfo(PDO $pdo, ?int $accountId): ?array {
        static $cache = [];
        if ($accountId === null) return null;
        if (array_key_exists($accountId, $cache)) return $cache[$accountId];
        $st = $pdo->prepare("SELECT account_code, category FROM chart_of_accounts WHERE id = ? LIMIT 1");
        $st->execute([$accountId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        return $cache[$accountId] = $row;
    }

    // ── ทีมของลูกค้า (P&L แยกทีม): customer ก่อน, ไม่มี → ทีมของศูนย์ ──
    function jpResolveTeam(PDO $pdo, ?int $customerId, ?int $centerTeamId): ?int {
        if ($customerId) {
            $st = $pdo->prepare("SELECT accounting_team_id FROM customer_accounting_profiles WHERE customer_id = ? AND accounting_team_id IS NOT NULL LIMIT 1");
            $st->execute([$customerId]);
            $t = $st->fetchColumn();
            if ($t !== false && $t !== null) return (int)$t;
        }
        return $centerTeamId;
    }

    // ── ensure คอลัมน์ posting (เผื่อ migration ยังไม่ deploy) idempotent ──
    function jpEnsureItemsColumns(PDO $pdo): void {
        static $done = false;
        if ($done) return;
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS journal_reconciliation_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT, reconciliation_id INTEGER NOT NULL,
                line_no INTEGER, item_description TEXT NOT NULL, item_date DATE,
                amount REAL NOT NULL DEFAULT 0, account_id INTEGER, notes TEXT)");
            $cols = array_column($pdo->query("PRAGMA table_info(journal_reconciliation_items)")->fetchAll(PDO::FETCH_ASSOC), 'name');
            $need = [
                'debit' => 'REAL NOT NULL DEFAULT 0', 'credit' => 'REAL NOT NULL DEFAULT 0',
                'center_id' => 'INTEGER', 'accounting_team_id' => 'INTEGER', 'account_category' => 'TEXT',
                'source_type' => 'TEXT', 'source_id' => 'INTEGER', 'posted_at' => 'DATETIME', 'posted_by' => 'INTEGER',
            ];
            foreach ($need as $c => $def) {
                if (!in_array($c, $cols, true)) $pdo->exec("ALTER TABLE journal_reconciliation_items ADD COLUMN {$c} {$def}");
            }
            $done = true;
        } catch (Throwable $e) { /* ปล่อยให้ผู้เรียกจัดการ */ }
    }

    // ── มี items โพสต์ไว้แล้วไหม ──
    function jpIsPosted(PDO $pdo, int $reconId): bool {
        $st = $pdo->prepare("SELECT COUNT(*) FROM journal_reconciliation_items WHERE reconciliation_id = ?");
        $st->execute([$reconId]);
        return (int)$st->fetchColumn() > 0;
    }

    // ── ถอนการโพสต์ (เปิดแก้/ดึงกลับ) — ลบ items + ลบ customer ledger entries ──
    function jpUnpost(PDO $pdo, int $reconId): int {
        jpEnsureItemsColumns($pdo);
        $st = $pdo->prepare("DELETE FROM journal_reconciliation_items WHERE reconciliation_id = ?");
        $st->execute([$reconId]);
        try { jpUnpostFromCustomerLedger($pdo, $reconId); } catch (\Throwable $e) { error_log('[jpUnpost] ledger unpost failed: ' . $e->getMessage()); }
        return $st->rowCount();
    }

    // ── โพสต์ใบกระทบยอด 1 ใบ → items (double-entry) ──
    // คืน ['ok','msg','posted_lines','revenue','expense','cash_net','unmapped_count','unmapped_amount','balanced']
    function jpPostReconciliation(PDO $pdo, int $reconId, ?int $userId = null): array {
        jpEnsureItemsColumns($pdo);

        $js = $pdo->prepare("SELECT id, center_id, record_date, status FROM journal_reconciliation WHERE id = ?");
        $js->execute([$reconId]);
        $j = $js->fetch(PDO::FETCH_ASSOC);
        if (!$j) return ['ok' => false, 'msg' => 'ไม่พบใบกระทบยอด'];

        $centerId = $j['center_id'] !== null ? (int)$j['center_id'] : null;
        $itemDate = $j['record_date'] ?: date('Y-m-d');

        // ทีมของศูนย์ (default)
        $centerTeamId = null;
        if ($centerId) {
            $cs = $pdo->prepare("SELECT accounting_team_id FROM accounting_centers WHERE id = ?");
            $cs->execute([$centerId]);
            $ct = $cs->fetchColumn();
            $centerTeamId = ($ct !== false && $ct !== null) ? (int)$ct : null;
        }

        $cashId = jpCashAccountId($pdo);

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) $pdo->beginTransaction();
        try {
            // idempotent: ลบ items เดิมของใบนี้ก่อน
            $pdo->prepare("DELETE FROM journal_reconciliation_items WHERE reconciliation_id = ?")->execute([$reconId]);

            $now = date('Y-m-d H:i:s');
            $ins = $pdo->prepare(
                "INSERT INTO journal_reconciliation_items
                 (reconciliation_id, line_no, item_description, item_date, amount, account_id,
                  debit, credit, center_id, accounting_team_id, account_category, source_type, source_id, posted_at, posted_by, notes)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
            );

            $lineNo = 0; $legDebit = 0.0; $legCredit = 0.0;
            $revenue = 0.0; $expense = 0.0;
            $unmappedCount = 0; $unmappedAmount = 0.0;

            // helper insert 1 leg
            $postLeg = function (string $desc, float $amount, ?int $accountId, string $side, ?int $teamId, ?string $category, string $srcType, ?int $srcId)
                use ($ins, &$lineNo, &$legDebit, &$legCredit, $reconId, $itemDate, $centerId, $now, $userId) {
                $lineNo++;
                $debit  = $side === 'debit'  ? round($amount, 2) : 0.0;
                $credit = $side === 'credit' ? round($amount, 2) : 0.0;
                $ins->execute([
                    $reconId, $lineNo, $desc, $itemDate, round($amount, 2), $accountId,
                    $debit, $credit, $centerId, $teamId, $category, $srcType, $srcId, $now, $userId, null,
                ]);
                $legDebit  += $debit;
                $legCredit += $credit;
            };

            // ── รับ (received) → บัญชีรายรับ ──
            $rs = $pdo->prepare("SELECT id, account_id, customer_id, amount, account_category, description, store_name
                                 FROM journal_reconciliation_received
                                 WHERE reconciliation_id = ? AND deleted_at IS NULL AND COALESCE(amount,0) <> 0");
            $rs->execute([$reconId]);
            foreach ($rs as $r) {
                $amt = (float)$r['amount'];
                if ($r['account_id'] === null) { $unmappedCount++; $unmappedAmount += $amt; continue; }
                $info = jpAccountInfo($pdo, (int)$r['account_id']);
                $side = jpNaturalSide($info['account_code'] ?? null, $info['category'] ?? null);
                $teamId = jpResolveTeam($pdo, $r['customer_id'] !== null ? (int)$r['customer_id'] : null, $centerTeamId);
                $desc = 'รับ: ' . ($r['description'] ?: $r['store_name'] ?: $r['account_category'] ?: '-');
                $postLeg($desc, $amt, (int)$r['account_id'], $side, $teamId, $info['category'] ?? null, 'received', (int)$r['id']);
                if (($info['category'] ?? '') === 'รายรับ') $revenue += $amt;
            }

            // ── จ่าย (payment) → บัญชีค่าใช้จ่าย ──
            $ps = $pdo->prepare("SELECT id, account_id, customer_id, amount, payment_type, item_description, payee
                                 FROM journal_reconciliation_payments
                                 WHERE reconciliation_id = ? AND deleted_at IS NULL AND COALESCE(amount,0) <> 0");
            $ps->execute([$reconId]);
            foreach ($ps as $p) {
                $amt = (float)$p['amount'];
                if ($p['account_id'] === null) { $unmappedCount++; $unmappedAmount += $amt; continue; }
                $info = jpAccountInfo($pdo, (int)$p['account_id']);
                $side = jpNaturalSide($info['account_code'] ?? null, $info['category'] ?? null);
                $teamId = jpResolveTeam($pdo, $p['customer_id'] !== null ? (int)$p['customer_id'] : null, $centerTeamId);
                $desc = 'จ่าย: ' . ($p['item_description'] ?: $p['payment_type'] ?: $p['payee'] ?: '-');
                $postLeg($desc, $amt, (int)$p['account_id'], $side, $teamId, $info['category'] ?? null, 'payment', (int)$p['id']);
                if (($info['category'] ?? '') === 'รายจ่าย') $expense += $amt;
            }

            // ── บรรทัดถ่วงดุลเงินสด 1010 (ทำให้ DR = CR) ──
            // legCredit (รายรับ) มักมากกว่า legDebit (ค่าใช้จ่าย) → เงินสดเข้า = debit
            $net = round($legCredit - $legDebit, 2); // + = เงินเข้า
            $cashDebit = $net > 0 ? $net : 0.0;
            $cashCredit = $net < 0 ? -$net : 0.0;
            if ($cashId !== null && abs($net) > 0.005) {
                $lineNo++;
                $ins->execute([
                    $reconId, $lineNo, 'เงินสด/รับสุทธิประจำวัน', $itemDate, abs($net), $cashId,
                    $cashDebit, $cashCredit, $centerId, $centerTeamId, 'สินทรัพย์', 'cash', null, $now, $userId, null,
                ]);
                $legDebit  += $cashDebit;
                $legCredit += $cashCredit;
            }

            if ($ownTx) $pdo->commit();

            // ── โพสต์เข้า customer_accounting_ledger (สัปดาห์ 4 วันที่ 22) ──
            try { jpPostToCustomerLedger($pdo, $reconId, $userId); } catch (\Throwable $e) { error_log('[jpPost] ledger post failed: ' . $e->getMessage()); }

            $balanced = abs(round($legDebit - $legCredit, 2)) < 0.01;
            return [
                'ok' => true, 'msg' => 'โพสต์สำเร็จ',
                'posted_lines'    => $lineNo,
                'revenue'         => round($revenue, 2),
                'expense'         => round($expense, 2),
                'cash_net'        => $net,
                'total_debit'     => round($legDebit, 2),
                'total_credit'    => round($legCredit, 2),
                'unmapped_count'  => $unmappedCount,
                'unmapped_amount' => round($unmappedAmount, 2),
                'balanced'        => $balanced,
            ];
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) $pdo->rollBack();
            return ['ok' => false, 'msg' => 'โพสต์ผิดพลาด: ' . $e->getMessage()];
        }
    }

    // ── Guard (วันที่ 16): ตรวจว่าเส้น Post ของใบ 1 ใบ "ตรงทุกบาท" + สมดุล ──
    // เทียบ: ยอดรับ(mapped) = เครดิตรายรับใน items ; ยอดจ่าย(mapped) = เดบิตค่าใช้จ่ายใน items ; DR=CR
    // คืน ['posted','balanced','recv_match','pay_match','issues'(array), 'unmapped_*' ...]
    function jpVerifyReconciliation(PDO $pdo, int $reconId): array {
        jpEnsureItemsColumns($pdo);
        $issues = [];

        // ต้นทาง: รับ/จ่าย แยก mapped vs unmapped
        $src = $pdo->prepare("SELECT
                COALESCE(SUM(CASE WHEN account_id IS NOT NULL THEN amount ELSE 0 END),0) mapped,
                COALESCE(SUM(CASE WHEN account_id IS NULL     THEN amount ELSE 0 END),0) unmapped,
                COALESCE(SUM(CASE WHEN account_id IS NULL AND COALESCE(amount,0)<>0 THEN 1 ELSE 0 END),0) unmapped_n
            FROM journal_reconciliation_received WHERE reconciliation_id=? AND deleted_at IS NULL AND COALESCE(amount,0)<>0");
        $src->execute([$reconId]); $recv = $src->fetch(PDO::FETCH_ASSOC);
        $src2 = $pdo->prepare("SELECT
                COALESCE(SUM(CASE WHEN account_id IS NOT NULL THEN amount ELSE 0 END),0) mapped,
                COALESCE(SUM(CASE WHEN account_id IS NULL     THEN amount ELSE 0 END),0) unmapped,
                COALESCE(SUM(CASE WHEN account_id IS NULL AND COALESCE(amount,0)<>0 THEN 1 ELSE 0 END),0) unmapped_n
            FROM journal_reconciliation_payments WHERE reconciliation_id=? AND deleted_at IS NULL AND COALESCE(amount,0)<>0");
        $src2->execute([$reconId]); $pay = $src2->fetch(PDO::FETCH_ASSOC);

        // ปลายทาง: items ที่โพสต์แล้ว
        $it = $pdo->prepare("SELECT
                COALESCE(SUM(CASE WHEN source_type='received' THEN credit ELSE 0 END),0) posted_recv,
                COALESCE(SUM(CASE WHEN source_type='payment'  THEN debit  ELSE 0 END),0) posted_pay,
                COALESCE(SUM(debit),0)  td, COALESCE(SUM(credit),0) tc, COUNT(*) n
            FROM journal_reconciliation_items WHERE reconciliation_id=?");
        $it->execute([$reconId]); $items = $it->fetch(PDO::FETCH_ASSOC);

        $posted   = (int)$items['n'] > 0;
        $balanced = abs((float)$items['td'] - (float)$items['tc']) < 0.01;
        $recvMatch = abs((float)$recv['mapped'] - (float)$items['posted_recv']) < 0.01;
        $payMatch  = abs((float)$pay['mapped']  - (float)$items['posted_pay'])  < 0.01;

        if ($posted && !$balanced) $issues[] = 'เส้น Post ไม่สมดุล (DR≠CR)';
        if ($posted && !$recvMatch) $issues[] = 'ยอดรับใน items ไม่ตรงต้นทาง';
        if ($posted && !$payMatch)  $issues[] = 'ยอดจ่ายใน items ไม่ตรงต้นทาง';
        $unmappedN = (int)$recv['unmapped_n'] + (int)$pay['unmapped_n'];
        $unmappedAmt = (float)$recv['unmapped'] + (float)$pay['unmapped'];
        if ($unmappedN > 0) $issues[] = "ยังไม่ map หมวด {$unmappedN} รายการ (ยอด " . number_format($unmappedAmt, 2) . ")";

        return [
            'posted' => $posted, 'balanced' => $balanced,
            'recv_match' => $recvMatch, 'pay_match' => $payMatch,
            'src_recv' => (float)$recv['mapped'], 'posted_recv' => (float)$items['posted_recv'],
            'src_pay'  => (float)$pay['mapped'],  'posted_pay'  => (float)$items['posted_pay'],
            'total_debit' => (float)$items['td'], 'total_credit' => (float)$items['tc'],
            'unmapped_count' => $unmappedN, 'unmapped_amount' => $unmappedAmt,
            'issues' => $issues, 'ok' => empty($issues),
        ];
    }

    // ── Self-heal: สร้าง customer_accounting_ledger + เพิ่มคอลัมน์ที่อาจหาย ──
    function jpEnsureLedgerSchema(PDO $pdo): void {
        static $done = false;
        if ($done) return;
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS customer_accounting_ledger (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER NOT NULL,
                entry_date DATE NOT NULL,
                credit_topup REAL NOT NULL DEFAULT 0,
                promo_credit REAL NOT NULL DEFAULT 0,
                shipping_amount REAL NOT NULL DEFAULT 0,
                deduction_rate REAL NOT NULL DEFAULT 0,
                deduction_amount REAL NOT NULL DEFAULT 0,
                net_after_deduction REAL NOT NULL DEFAULT 0,
                payable_to_bs REAL NOT NULL DEFAULT 0,
                balance REAL NOT NULL DEFAULT 0,
                source TEXT NOT NULL DEFAULT 'manual',
                source_ref TEXT,
                notes TEXT,
                created_by INTEGER,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME
            )");
            $cols = array_column($pdo->query('PRAGMA table_info(customer_accounting_ledger)')->fetchAll(\PDO::FETCH_ASSOC), 'name');
            foreach (['source_ref' => 'TEXT', 'other_province_amount' => 'REAL NOT NULL DEFAULT 0', 'bs9_province_amount' => 'REAL NOT NULL DEFAULT 0'] as $c => $def) {
                if (!in_array($c, $cols, true)) $pdo->exec("ALTER TABLE customer_accounting_ledger ADD COLUMN {$c} {$def}");
            }
            // customer_accounting_profiles: ensure opening_balance + deduction_rate
            try {
                $pcols = array_column($pdo->query('PRAGMA table_info(customer_accounting_profiles)')->fetchAll(\PDO::FETCH_ASSOC), 'name');
                foreach (['opening_balance' => 'REAL NOT NULL DEFAULT 0', 'deduction_rate' => 'REAL NOT NULL DEFAULT 0'] as $c => $def) {
                    if (!in_array($c, $pcols, true)) $pdo->exec("ALTER TABLE customer_accounting_profiles ADD COLUMN {$c} {$def}");
                }
            } catch (\Throwable $e) { /* ตาราง profiles อาจยังไม่มี */ }
            $done = true;
        } catch (\Throwable $e) { /* ปล่อย */ }
    }

    // ── Recalculate running balance ของลูกค้า 1 คน (fallback เมื่อ AccountingHelpers ไม่ถูก include) ──
    function jpRecalcCustomerLedger(PDO $pdo, int $customerId, float $openingBalance): void {
        $rows = $pdo->prepare('SELECT * FROM customer_accounting_ledger WHERE customer_id=? ORDER BY entry_date ASC, id ASC');
        $rows->execute([$customerId]);
        $rows = $rows->fetchAll(\PDO::FETCH_ASSOC);
        $bal = $openingBalance;
        $upd = $pdo->prepare('UPDATE customer_accounting_ledger SET deduction_amount=:da,net_after_deduction=:nad,payable_to_bs=:ptb,balance=:bal WHERE id=:id');
        foreach ($rows as $r) {
            $s    = (float) $r['shipping_amount'];
            $rate = (float) $r['deduction_rate'];
            $da   = round($s * ($rate / 100), 2);
            $nad  = round($s - $da, 2);
            $ptb  = $nad;
            $paidOut = (float) ($r['paid_out'] ?? 0);
            $bal  = round($bal + (float)$r['credit_topup'] + (float)$r['promo_credit'] + $paidOut - $ptb, 2);
            $upd->execute([':da' => $da, ':nad' => $nad, ':ptb' => $ptb, ':bal' => $bal, ':id' => (int)$r['id']]);
        }
    }

    // ── helper: recalculate โดยเรียก AccountingHelpers ถ้ามี ไม่งั้น fallback ──
    function jpDoRecalcCustomerLedger(PDO $pdo, int $customerId): void {
        $op = $pdo->prepare("SELECT COALESCE(opening_balance,0) FROM customer_accounting_profiles WHERE customer_id=? LIMIT 1");
        $op->execute([$customerId]);
        $openBal = (float) ($op->fetchColumn() ?: 0);
        if (function_exists('recalculateCustomerLedger')) {
            recalculateCustomerLedger($pdo, $customerId, $openBal);
        } else {
            jpRecalcCustomerLedger($pdo, $customerId, $openBal);
        }
    }

    // ── โพสต์ใบปิดยอด → customer_accounting_ledger (idempotent) ──
    // เรียกอัตโนมัติจาก jpPostReconciliation หลัง G/L posting สำเร็จ
    // คืน ['ok', 'customers_posted', 'skipped']
    function jpPostToCustomerLedger(PDO $pdo, int $reconId, ?int $userId = null): array {
        jpEnsureLedgerSchema($pdo);

        $js = $pdo->prepare("SELECT record_date FROM journal_reconciliation WHERE id=?");
        $js->execute([$reconId]);
        $j = $js->fetch(\PDO::FETCH_ASSOC);
        if (!$j) return ['ok' => false, 'customers_posted' => 0, 'skipped' => 0];

        $entryDate = $j['record_date'] ?: date('Y-m-d');
        $srcRef    = 'recon:' . $reconId;

        // เก็บ customers เดิม (เพื่อ recalculate แม้จะไม่มีแถวใหม่)
        $prev = $pdo->prepare("SELECT DISTINCT customer_id FROM customer_accounting_ledger WHERE source_ref=?");
        $prev->execute([$srcRef]);
        $prevCustomers = $prev->fetchAll(\PDO::FETCH_COLUMN);

        // idempotent: ลบ entries เดิมของใบนี้
        $pdo->prepare("DELETE FROM customer_accounting_ledger WHERE source_ref=?")->execute([$srcRef]);

        // รวมยอดรับต่อ customer_id
        $rs = $pdo->prepare("
            SELECT customer_id, SUM(COALESCE(amount,0)) AS shipping_amount
            FROM journal_reconciliation_received
            WHERE reconciliation_id=? AND customer_id IS NOT NULL AND customer_id>0
              AND COALESCE(amount,0)>0 AND (deleted_at IS NULL OR deleted_at='')
            GROUP BY customer_id
        ");
        $rs->execute([$reconId]);
        $rows = $rs->fetchAll(\PDO::FETCH_ASSOC);

        $posted = 0; $skipped = 0; $newCustomers = [];
        $ins = $pdo->prepare("
            INSERT INTO customer_accounting_ledger
              (customer_id, entry_date, shipping_amount, deduction_rate,
               deduction_amount, net_after_deduction, payable_to_bs, balance,
               source, source_ref, created_by)
            VALUES (?,?,?,?,0,0,0,0,'journal_close',?,?)
        ");

        foreach ($rows as $row) {
            $custId  = (int) $row['customer_id'];
            $shipping = round((float) $row['shipping_amount'], 2);
            if ($shipping <= 0) { $skipped++; continue; }

            $p = $pdo->prepare("SELECT COALESCE(deduction_rate,0) FROM customer_accounting_profiles WHERE customer_id=? AND status='active' LIMIT 1");
            $p->execute([$custId]);
            $rate = (float) ($p->fetchColumn() ?: 0);

            $ins->execute([$custId, $entryDate, $shipping, $rate, $srcRef, $userId]);
            $newCustomers[] = $custId;
            $posted++;
        }

        // recalculate ทุก customer ที่เกี่ยวข้อง
        foreach (array_unique(array_merge($prevCustomers, $newCustomers)) as $cid) {
            try { jpDoRecalcCustomerLedger($pdo, (int)$cid); } catch (\Throwable $e) { error_log('[jpPostToCustomerLedger] recalc failed cid=' . $cid . ': ' . $e->getMessage()); }
        }

        return ['ok' => true, 'customers_posted' => $posted, 'skipped' => $skipped];
    }

    // ── ถอน customer_accounting_ledger entries เมื่อเปิดแก้/ดึงกลับ ──
    function jpUnpostFromCustomerLedger(PDO $pdo, int $reconId): int {
        jpEnsureLedgerSchema($pdo);
        $srcRef = 'recon:' . $reconId;

        $st = $pdo->prepare("SELECT DISTINCT customer_id FROM customer_accounting_ledger WHERE source_ref=?");
        $st->execute([$srcRef]);
        $customers = $st->fetchAll(\PDO::FETCH_COLUMN);

        $del = $pdo->prepare("DELETE FROM customer_accounting_ledger WHERE source_ref=?");
        $del->execute([$srcRef]);
        $deleted = $del->rowCount();

        foreach ($customers as $cid) {
            try { jpDoRecalcCustomerLedger($pdo, (int)$cid); } catch (\Throwable $e) { error_log('[jpUnpostFromCustomerLedger] recalc failed cid=' . $cid . ': ' . $e->getMessage()); }
        }

        return $deleted;
    }

    // ── ตรวจช่วงวัน: คืนรายการใบปิดยอดที่มีปัญหา (สำหรับหน้า guard) ──
    function jpVerifyRange(PDO $pdo, string $from, string $to, int $centerId = 0): array {
        jpEnsureItemsColumns($pdo);
        $sql = "SELECT id, record_no, record_date, center_id FROM journal_reconciliation
                WHERE status='closed' AND record_date BETWEEN ? AND ?";
        $p = [$from, $to];
        if ($centerId > 0) { $sql .= " AND center_id=?"; $p[] = $centerId; }
        $sql .= " ORDER BY record_date DESC, id DESC";
        $st = $pdo->prepare($sql); $st->execute($p);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $v = jpVerifyReconciliation($pdo, (int)$r['id']);
            $out[] = $r + $v;
        }
        return $out;
    }
}
