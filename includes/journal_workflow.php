<?php
// includes/journal_workflow.php
// State machine + สิทธิ์ (role) ของ workflow ส่งบัญชี — journal_reconciliation
// ออกแบบวันที่ 9 มิ.ย. 2569 (แผนสัปดาห์ 2). เป็น "แหล่งความจริงเดียว" ของกฎ workflow
// ใช้ร่วมทุกหน้า (daily_cashflow, journal, หน้าบัญชีตรวจ) แทน dropdown สถานะมือ
//
// สถานะ (flow):  draft ──ส่งให้บัญชี──▶ submitted ──ปิดยอด──▶ closed
//                  ▲                        │   │                 │
//                  └──ส่งใหม่── returned ◀──ดึงกลับ──┘   └──เปิดแก้(ดึงกลับ)──┘
//
// บทบาท workflow: 'branch' (ผู้ใช้สาขา) / 'accounting' (บัญชี)

if (!function_exists('jwStatuses')) {

    // ── นิยามสถานะ + ป้ายสี (ตามแผน: ร่าง·เทา / ส่งแล้ว·เขียว / ดึงกลับ·ส้ม / ปิดยอด·น้ำเงิน) ──
    function jwStatuses(): array {
        return [
            'draft'     => ['label' => 'ร่าง',     'color' => '#374151', 'bg' => '#f3f4f6', 'icon' => 'fa-pen-to-square'],
            'submitted' => ['label' => 'ส่งแล้ว',  'color' => '#166534', 'bg' => '#dcfce7', 'icon' => 'fa-paper-plane'],
            'returned'  => ['label' => 'ดึงกลับ',  'color' => '#9a3412', 'bg' => '#ffedd5', 'icon' => 'fa-rotate-left'],
            'closed'    => ['label' => 'ปิดยอด',   'color' => '#1e40af', 'bg' => '#dbeafe', 'icon' => 'fa-lock'],
        ];
    }

    // ข้อมูลสถานะ (fallback = draft ถ้าค่าแปลก/ว่าง)
    function jwStatusMeta(?string $status): array {
        $all = jwStatuses();
        return $all[$status] ?? $all['draft'];
    }

    // HTML badge สำหรับแสดงสถานะ
    function jwStatusBadge(?string $status): string {
        $m = jwStatusMeta($status);
        return '<span style="display:inline-flex;align-items:center;gap:.3rem;padding:.15rem .55rem;'
             . 'border-radius:999px;font-size:.78rem;font-weight:700;'
             . 'color:' . $m['color'] . ';background:' . $m['bg'] . ';">'
             . '<i class="fas ' . $m['icon'] . '"></i>' . htmlspecialchars($m['label']) . '</span>';
    }

    // ── ตาราง transition: ใครทำอะไรได้ ───────────────────────────────────────
    // แต่ละ transition: from, to, role(ใครกดได้), action(ป้ายปุ่ม), icon, btn, reason(ต้องใส่เหตุผลไหม)
    function jwTransitions(): array {
        return [
            ['from' => 'draft',     'to' => 'submitted', 'role' => 'branch',     'action' => 'ส่งให้บัญชี',      'icon' => 'fa-paper-plane',  'btn' => 'btn-success', 'reason' => false],
            ['from' => 'returned',  'to' => 'submitted', 'role' => 'branch',     'action' => 'ส่งใหม่',          'icon' => 'fa-paper-plane',  'btn' => 'btn-success', 'reason' => false],
            ['from' => 'submitted', 'to' => 'returned',  'role' => 'accounting', 'action' => 'ดึงกลับ',          'icon' => 'fa-rotate-left',  'btn' => 'btn-warning', 'reason' => true],
            ['from' => 'submitted', 'to' => 'closed',    'role' => 'accounting', 'action' => 'ปิดยอด',           'icon' => 'fa-lock',         'btn' => 'btn-primary', 'reason' => false],
            ['from' => 'closed',    'to' => 'returned',  'role' => 'accounting', 'action' => 'เปิดแก้ (ดึงกลับ)', 'icon' => 'fa-lock-open',    'btn' => 'btn-warning', 'reason' => true],
        ];
    }

    // transition ที่ทำได้จากสถานะปัจจุบัน สำหรับ workflow role ที่กำหนด
    // หมายเหตุ: wfRole = 'admin' = ผู้ดูแล ทำได้ทุก transition (ทั้งของสาขาและบัญชี)
    function jwAllowedTransitions(string $status, string $wfRole): array {
        $out = [];
        foreach (jwTransitions() as $t) {
            if ($t['from'] === $status && ($wfRole === 'admin' || $t['role'] === $wfRole)) $out[] = $t;
        }
        return $out;
    }

    // ตรวจว่า transition from→to ทำได้โดย role นี้ไหม (กันทุจริตฝั่ง server)
    function jwCanTransition(string $from, string $to, string $wfRole): bool {
        foreach (jwTransitions() as $t) {
            if ($t['from'] === $from && $t['to'] === $to && ($wfRole === 'admin' || $t['role'] === $wfRole)) return true;
        }
        return false;
    }

    // หา transition ที่ตรง (คืน null ถ้าไม่มี) — ใช้ดูว่าต้องใส่เหตุผลไหม ฯลฯ
    function jwFindTransition(string $from, string $to): ?array {
        foreach (jwTransitions() as $t) {
            if ($t['from'] === $from && $t['to'] === $to) return $t;
        }
        return null;
    }

    // ── สิทธิ์แก้ไข/ลบ รายการ ตามสถานะ × role ─────────────────────────────────
    // สาขา: แก้ได้เฉพาะ draft/returned (ก่อนส่ง หรือถูกดึงกลับ)
    // บัญชี: แก้ได้ draft/returned/submitted (ระหว่างตรวจ) — closed ต้อง "เปิดแก้" ก่อน
    function jwCanEdit(?string $status, string $wfRole): bool {
        $status = $status ?: 'draft';
        if ($wfRole === 'accounting' || $wfRole === 'admin') return in_array($status, ['draft', 'returned', 'submitted'], true);
        return in_array($status, ['draft', 'returned'], true); // branch
    }

    // ปิดยอดแล้ว = ล็อก (ทุก role แก้ไม่ได้จนกว่าจะเปิดแก้)
    function jwIsLocked(?string $status): bool {
        return ($status ?: 'draft') === 'closed';
    }

    // ── แปลง role ของระบบ (users.role) → บทบาท workflow ───────────────────────
    // ระบบมี role ครบใน ROLE_LABELS (includes/permissions.php): admin/accounting/branch/user/viewer/driver
    //   บทบาทบัญชี = admin + accounting (ตรงกับ canAccessCenter ที่ถือ admin+accounting = ดูทุกศูนย์)
    //   บทบาทสาขา  = ที่เหลือ (branch/user/viewer/driver)
    // รวมศูนย์ไว้ที่นี่ที่เดียว — ปรับ mapping ได้จุดเดียว
    function jwWorkflowRole(?string $appRole): string {
        if ($appRole === 'admin') return 'admin'; // ผู้ดูแล = ทำได้ทุกขั้น (ส่งให้บัญชี + ตรวจ/ปิดยอด)
        return $appRole === 'accounting' ? 'accounting' : 'branch';
    }

    // บทบาท workflow ของผู้ใช้ปัจจุบัน
    function jwCurrentRole(): string {
        return jwWorkflowRole(function_exists('getCurrentUserRole') ? getCurrentUserRole() : null);
    }

    function jwIsAccountant(): bool {
        return in_array(jwCurrentRole(), ['accounting', 'admin'], true);
    }

    // ── self-heal: เพิ่มคอลัมน์ audit ถ้ายังไม่มี (เผื่อ migration ยังไม่ deploy) ──
    // idempotent — เรียกได้ทุกหน้าที่อ่าน/เขียนคอลัมน์ workflow (review, detail, api transition)
    function jwEnsureColumns(PDO $pdo): void {
        static $done = false;
        if ($done) return;
        try {
            $cols = array_column($pdo->query('PRAGMA table_info(journal_reconciliation)')->fetchAll(PDO::FETCH_ASSOC), 'name');
            foreach ([
                'submitted_by' => 'INTEGER', 'submitted_at' => 'DATETIME',
                'returned_by'  => 'INTEGER', 'returned_at'  => 'DATETIME', 'return_reason' => 'TEXT',
                'closed_by'    => 'INTEGER', 'closed_at'    => 'DATETIME',
            ] as $c => $def) {
                if (!in_array($c, $cols, true)) $pdo->exec("ALTER TABLE journal_reconciliation ADD COLUMN {$c} {$def}");
            }
            $done = true;
        } catch (Throwable $e) { /* ตารางยังไม่พร้อม — ปล่อยให้หน้าจัดการเอง */ }
    }

    // ── ทำ transition จริง (อัปเดต status + คอลัมน์ audit) ─────────────────────
    // ฟังก์ชันบริสุทธิ์: ตรวจสิทธิ์ + เขียน DB เท่านั้น (ไม่ยุ่ง session/logActivity — ให้ผู้เรียกทำ)
    // คืน ['ok'=>bool, 'msg'=>string, 'from'=>?, 'to'=>?, 'record_no'=>?]
    function jwApplyTransition(PDO $pdo, int $reconId, string $toStatus, int $userId, string $wfRole, ?string $reason = null): array {
        jwEnsureColumns($pdo); // กันคอลัมน์ audit หาย (migration ยังไม่ deploy)
        $stmt = $pdo->prepare("SELECT id, status, record_no FROM journal_reconciliation WHERE id = ?");
        $stmt->execute([$reconId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return ['ok' => false, 'msg' => 'ไม่พบรายการ'];

        $from = $row['status'] ?: 'draft';
        if ($from === $toStatus) return ['ok' => false, 'msg' => 'สถานะไม่เปลี่ยน'];
        if (!jwCanTransition($from, $toStatus, $wfRole)) {
            return ['ok' => false, 'msg' => 'ไม่มีสิทธิ์เปลี่ยนสถานะนี้'];
        }
        $t = jwFindTransition($from, $toStatus);
        if ($t && $t['reason'] && trim((string)$reason) === '') {
            return ['ok' => false, 'msg' => 'กรุณาระบุเหตุผล'];
        }

        $now  = date('Y-m-d H:i:s');
        $sets = ['status = :status', 'updated_at = :now'];
        $p    = [':status' => $toStatus, ':now' => $now, ':id' => $reconId];

        switch ($toStatus) {
            case 'submitted':
                $sets[] = 'submitted_by = :by';   $p[':by'] = $userId;
                $sets[] = 'submitted_at = :at';   $p[':at'] = $now;
                $sets[] = 'submitted_date = :sd'; $p[':sd'] = date('Y-m-d');
                break;
            case 'returned':
                $sets[] = 'returned_by = :by';      $p[':by'] = $userId;
                $sets[] = 'returned_at = :at';      $p[':at'] = $now;
                $sets[] = 'return_reason = :rsn';   $p[':rsn'] = trim((string)$reason);
                break;
            case 'closed':
                $sets[] = 'closed_by = :by'; $p[':by'] = $userId;
                $sets[] = 'closed_at = :at'; $p[':at'] = $now;
                break;
        }

        $sql = "UPDATE journal_reconciliation SET " . implode(', ', $sets) . " WHERE id = :id";
        $pdo->prepare($sql)->execute($p);

        // ── เส้น Post (สัปดาห์ 3): ปิดยอด → โพสต์ลง G/L items ; เปิดแก้ (closed→returned) → ถอนโพสต์ ──
        // guard ด้วย function_exists เพื่อไม่ผูก journal_workflow.php (pure) กับ posting engine
        // ห่อ try/catch: การโพสต์ล้มเหลวต้องไม่ทำให้ "ปิดยอด" ล้มเหลว (guard เข้มทำวันที่ 16)
        if ($toStatus === 'closed' && function_exists('jpPostReconciliation')) {
            try { jpPostReconciliation($pdo, $reconId, $userId); } catch (\Throwable $e) { error_log('jpPost on close failed: ' . $e->getMessage()); }
        } elseif ($toStatus === 'returned' && $from === 'closed' && function_exists('jpUnpost')) {
            try { jpUnpost($pdo, $reconId); } catch (\Throwable $e) { error_log('jpUnpost on reopen failed: ' . $e->getMessage()); }
        }

        // ── แจ้งเตือน: ตีกลับ → ส่ง notification ไปหาสาขาที่สร้างรายการ ──────────
        if ($toStatus === 'returned') {
            try {
                $owner = $pdo->prepare("SELECT created_by, record_date FROM journal_reconciliation WHERE id = ?");
                $owner->execute([$reconId]);
                $ownerRow = $owner->fetch(\PDO::FETCH_ASSOC);
                $ownerId  = (int)($ownerRow['created_by'] ?? 0);
                if ($ownerId > 0) {
                    $reasonText = trim((string)$reason);
                    $msg  = "รายการ {$row['record_no']} ถูกตีกลับ" . ($reasonText !== '' ? ": {$reasonText}" : '');
                    $link = 'pages/accounting/daily_cashflow.php?from=' . ($ownerRow['record_date'] ?? '') . '&to=' . ($ownerRow['record_date'] ?? '');
                    $nm = new \NotificationManager($pdo);
                    $nm->createNotification($ownerId, $msg, $link, 'warning');
                }
            } catch (\Throwable $e) {
                error_log('[jwTransition] notify returned failed: ' . $e->getMessage());
            }
        }

        return ['ok' => true, 'msg' => 'สำเร็จ', 'from' => $from, 'to' => $toStatus, 'record_no' => $row['record_no']];
    }
}
