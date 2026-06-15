<?php
// api/import_confirm.php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/audit.php';

ini_set('display_errors', 0);
error_reporting(E_ALL);

while (ob_get_level()) { ob_end_clean(); }
ob_start();

header('Content-Type: application/json; charset=utf-8');

function qw_nextRecordNo(PDO $pdo): string {
    $prefix = 'RP' . date('Ym');
    $stmt = $pdo->prepare('SELECT record_no FROM journal_reconciliation WHERE record_no LIKE ? ORDER BY record_no DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = (string) $stmt->fetchColumn();
    $next = $last ? ((int) substr($last, -4)) + 1 : 1;
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

try {
    if (!isset($_SESSION['pending_import_data'])) {
        throw new Exception('ไม่มีข้อมูลนำเข้าที่รอกดบันทึก กรุณาอัปโหลดไฟล์ใหม่อีกครั้ง');
    }
    
    $pdo = getPDO();
    $pending = $_SESSION['pending_import_data'];
    $importMode = $pending['import_mode'];
    $itemDate = $pending['item_date'];
    $fileName = $pending['file_name'];
    
    // Load center lookup
    $centerLookup = [];
    foreach ($pdo->query(
        'SELECT id, center_code FROM accounting_centers WHERE status="active" AND deleted_at IS NULL'
    )->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $centerLookup[strtoupper(trim($c['center_code']))] = (int)$c['id'];
    }
    
    $pdo->beginTransaction();
    
    if ($importMode === 'forward') {
        $group = $pending['group'];
        $bsNetId = $centerLookup['BS-NET'] ?? null;
        if (!$bsNetId) {
            throw new Exception('ไม่พบศูนย์บัญชีเครือข่าย (BS-NET) ในระบบ');
        }
        
        // Find existing record
        $find = $pdo->prepare("SELECT id FROM journal_reconciliation WHERE center_id=? AND record_date=? AND COALESCE(status,'')<>'deleted' ORDER BY id DESC LIMIT 1");
        $find->execute([$bsNetId, $itemDate]);
        $reconId = (int)$find->fetchColumn();
        
        if ($reconId <= 0) {
            $recordNo = qw_nextRecordNo($pdo);
            $pdo->prepare('INSERT INTO journal_reconciliation (record_no, record_date, submitted_date, center_id, description, status, balance_difference, is_balanced, created_by, created_at) VALUES (?,?,?,?,?,?,0,0,?,datetime("now"))')
                ->execute([$recordNo, $itemDate, $itemDate, $bsNetId, 'งานส่งต่อเครือข่าย (' . $fileName . ')', 'draft', $_SESSION['user_id'] ?? null]);
            $reconId = (int)$pdo->lastInsertId();
        }
        
        // Delete previous forward payments for this day (overwrite behavior)
        $pdo->prepare("DELETE FROM journal_reconciliation_payments WHERE reconciliation_id=? AND payment_type=?")
            ->execute([$reconId, 'ค่าใช้จ่ายส่งต่อขนส่งเครือข่าย']);
            
        $payStmt = $pdo->prepare(
            'INSERT INTO journal_reconciliation_payments
             (reconciliation_id, line_no, item_description, item_date, payee, payment_type,
              account_id, customer_id, amount, withholding_tax, total_paid, notes, payment_channel)
             VALUES (?,?,?,?,?,?,?,?,?,0,?,?,?)'
        );
        
        $lineNo = 1;
        $grandTotal = 0.0;
        $parts = [];
        foreach ($group as $partner => $d) {
            $total = round($d['total'], 2);
            $payStmt->execute([
                $reconId, $lineNo,
                'ส่งต่อ ' . $partner, $itemDate, $partner,
                'ค่าใช้จ่ายส่งต่อขนส่งเครือข่าย',
                null, null,
                $total, $total, $d['count'] . ' ชิ้น', 'cash',
            ]);
            $lineNo++;
            $grandTotal += $total;
            $parts[] = $partner . ' ' . number_format($total, 2);
        }
        
        logActivity('create', 'journal', $reconId, "นำเข้างานส่งต่อเครือข่าย " . count($group) . " พันธมิตร รวม " . number_format($grandTotal, 2) . " บาท วันที่ $itemDate จากไฟล์ $fileName");
        
        $_SESSION['flash_success'] = "นำเข้างานส่งต่อเครือข่ายสำเร็จ! " . count($group) . " พันธมิตร / รวม " . number_format($grandTotal, 2) . " บาท — " . implode(', ', array_slice($parts, 0, 5)) . (count($parts) > 5 ? ', ...' : '');
        
    } else {
        $parcelsByCenter = $pending['data'];
        
        // Build customer lookup to reduce queries
        $byCode = [];
        $rows = $pdo->query(
            'SELECT c.id, c.branch_code, c.branch_name, cap.rc_code
             FROM customers c
             LEFT JOIN customer_accounting_profiles cap ON cap.customer_id = c.id
             ORDER BY c.id DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
        
        $custDetails = [];
        foreach ($rows as $r) {
            $custDetails[$r['id']] = $r;
            if (!empty($r['branch_code'])) $byCode[strtoupper(trim($r['branch_code']))] = $r;
            if (!empty($r['rc_code']))     $byCode[strtoupper(trim($r['rc_code']))]     = $r;
        }
        
        // โหลดแผนผังการจับคู่รหัส DC -> บัญชีลูกค้า จาก dc_customer_map
        try {
            $dcMaps = $pdo->query('SELECT dc_code, customer_id FROM dc_customer_map')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($dcMaps as $dm) {
                $code = strtoupper(trim($dm['dc_code']));
                $cid = (int)$dm['customer_id'];
                if (isset($custDetails[$cid])) {
                    $byCode[$code] = $custDetails[$cid];
                }
            }
        } catch (Exception $e) {
            error_log("Error loading dc_customer_map in confirm import: " . $e->getMessage());
        }
        
        $recStmt = $pdo->prepare(
            'INSERT INTO journal_reconciliation_received
             (reconciliation_id, line_no, item_date, account_category, account_id, description, store_name,
              customer_id, amount, cash_amount, other_amount, cod_amount, promo_amount,
              credit_amount, transfer_2020, origin_collect, dest_collect,
              other_province_amount, bs9_province_amount, total_received, notes, tracking_no)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        
        $payStmt = $pdo->prepare(
            'INSERT INTO journal_reconciliation_payments
             (reconciliation_id, line_no, item_description, item_date, payee, payment_type,
              account_id, customer_id, amount, withholding_tax, total_paid, notes, payment_channel)
             VALUES (?,?,?,?,?,?,?,?,?,0,?,?,?)'
        );
        
        $insCust = $pdo->prepare(
            "INSERT INTO customers (branch_code, branch_name, customer_group, entry_date, created_at)
             VALUES (?, ?, 'QW', ?, datetime('now'))"
        );
        
        $createdRecords = [];
        $totalRows = 0;
        
        foreach ($parcelsByCenter as $centerCode => $parcels) {
            $centerId = $centerLookup[strtoupper($centerCode)];
            $recordNo = qw_nextRecordNo($pdo);
            
            $pdo->prepare(
                'INSERT INTO journal_reconciliation (record_no, record_date, submitted_date, center_id, description, status, balance_difference, is_balanced, created_by, created_at)
                 VALUES (?,?,?,?,?,?,0,0,?,datetime("now"))'
            )->execute([$recordNo, $itemDate, $itemDate, $centerId,
                        'นำเข้าจาก Quickwin ('.$fileName.') สาขา '.$centerCode, 'draft',
                        $_SESSION['user_id'] ?? null]);
            $reconciliationId = (int) $pdo->lastInsertId();
            
            $lineNo = 1;
            foreach ($parcels as $p) {
                $code   = $p['code'];
                $ucCode = strtoupper($code);
                $cust   = $byCode[$ucCode] ?? null;
                $custId = $cust ? (int)$cust['id'] : 0;
                
                if ($custId <= 0) {
                    $rawName = $p['sender'];
                    $name    = preg_match('/^[A-Z]+\d+[-\s]+(.+)/i', $rawName, $nm) ? trim($nm[1]) : $rawName;
                    $insCust->execute([$code, $name, $itemDate]);
                    $custId = (int) $pdo->lastInsertId();
                    $byCode[$ucCode] = ['id' => $custId, 'branch_name' => $name];
                }
                
                $rawDesc  = $p['sender'];
                $descCode = preg_match('/^([A-Z]+\d+)/i', $rawDesc, $dc) ? strtoupper($dc[1]) : '';
                $stripped = preg_match('/^[A-Z]+\d+[-\s]+(.+)/i', $rawDesc, $ds) ? trim(trim($ds[1],' -'),'()') : '';
                $desc     = $stripped !== '' ? ($descCode ?: $code).' ('.$stripped.')' : ($descCode ?: $code);
                
                $accountCategory = ($centerCode === 'BS-NET' && $p['col_m'] !== '')
                    ? $p['col_m']
                    : $p['category'];
                    
                $totalReceived = round($p['cash'] + $p['credit'] + $p['transfer'], 2);
                
                $recStmt->execute([
                    $reconciliationId, $lineNo, $itemDate,
                    $accountCategory, $p['account_id'], $desc, $desc, $custId,
                    round($p['order'],    2),
                    round($p['cash'],     2), 0,
                    round($p['cod'],      2),
                    0,
                    round($p['credit'],   2),
                    round($p['transfer'], 2),
                    round($p['origin'],   2),
                    round($p['dest'],     2),
                    round($p['other'],    2),
                    round($p['bs9'],      2),
                    $totalReceived, $code, ($p['tracking'] !== '' ? $p['tracking'] : null),
                ]);
                $lineNo++;
            }
            
            // BS-NET Commission payments
            $payLineNo = 1;
            if ($centerCode === 'BS-NET') {
                $commByDc = [];
                foreach ($parcels as $p) {
                    $colMDesc = $p['col_m'] !== '' ? $p['col_m'] : $p['code'];
                    $dcKey    = preg_match('/^([A-Z]+\d+)/i', $colMDesc, $mc) ? strtoupper($mc[1]) : $colMDesc;
                    if (!isset($commByDc[$dcKey])) {
                        $commByDc[$dcKey] = ['desc' => $colMDesc, 'total' => 0.0];
                    }
                    $commByDc[$dcKey]['total'] += $p['commission'];
                }
                foreach ($commByDc as $dcKey => $commData) {
                    $total = round($commData['total'], 2);
                    if ($total <= 0) continue;
                    $payStmt->execute([
                        $reconciliationId, $payLineNo,
                        $commData['desc'],
                        $itemDate, '',
                        '2.3ค่าชิ้นเครือข่าย รับ 9 จังหวัด BS',
                        null, null,
                        $total, $total, '', 'cash',
                    ]);
                    $payLineNo++;
                }
            }
            
            $count = $lineNo - 1;
            $createdRecords[] = ['record_no' => $recordNo, 'center_code' => $centerCode, 'count' => $count];
            $totalRows += $count;
            
            logActivity('create', 'journal', $reconciliationId,
                "นำเข้า Quickwin {$recordNo} สาขา {$centerCode} จำนวน {$count} รายการ จากไฟล์ $fileName");
        }
        
        $parts = array_map(fn($r) => "{$r['center_code']} ({$r['record_no']}: {$r['count']} รายการ)", $createdRecords);
        $_SESSION['flash_success'] = "นำเข้าสำเร็จ! " . count($createdRecords) . " สาขา / {$totalRows} รายการ — " . implode(', ', $parts);
    }
    
    $pdo->commit();
    
    // Clear session data
    unset($_SESSION['pending_import_data']);
    
    echo json_encode([
        'success' => true,
        'message' => 'บันทึกข้อมูลเรียบร้อยแล้ว'
    ]);
    
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
ob_end_flush();
