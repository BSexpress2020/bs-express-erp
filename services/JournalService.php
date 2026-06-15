<?php
/**
 * Shared journal-related helper functions and business logic.
 *
 * Include via:
 *   require_once __DIR__ . '/../../services/JournalService.php';
 */

/**
 * Generate the next sequential record number for a given center (RC prefix),
 * format: RC{YYYYMM}{0001}  e.g. RC2026050023
 */
function nextReconciliationNo(PDO $pdo, int $centerId): string {
    $prefix = 'RC' . date('Ym');
    $stmt   = $pdo->prepare(
        'SELECT record_no FROM journal_reconciliation
         WHERE record_no LIKE ? AND center_id = ?
         ORDER BY record_no DESC LIMIT 1'
    );
    $stmt->execute([$prefix . '%', $centerId]);
    $last = (string) $stmt->fetchColumn();
    $next = $last ? ((int) substr($last, -4)) + 1 : 1;
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

/**
 * Generate the next sequential record number for journal payments/receipts (RP prefix),
 * format: RP{YYYYMM}{0001}  e.g. RP2026060001
 */
function nextJournalPaymentNo(PDO $pdo): string {
    $prefix = 'RP' . date('Ym');
    $stmt = $pdo->prepare('SELECT record_no FROM journal_reconciliation WHERE record_no LIKE ? ORDER BY record_no DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = (string) $stmt->fetchColumn();
    $next = $last ? ((int) substr($last, -4)) + 1 : 1;
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

/**
 * Normalize input money string to float.
 */
function normalizeMoney($value): float {
    return round(max(0.0, (float) str_replace([',', ' '], ['', ''], trim((string) $value))), 2);
}

/**
 * Recalculate customer ledger balance from journal.
 */
function recalculateCustomerLedgerFromJournal(PDO $pdo, int $customerId): void {
    $profileStmt = $pdo->prepare('SELECT COALESCE(opening_balance, 0) FROM customer_accounting_profiles WHERE customer_id = ?');
    $profileStmt->execute([$customerId]);
    $balance = (float) $profileStmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT * FROM customer_accounting_ledger WHERE customer_id = ? ORDER BY entry_date ASC, id ASC');
    $stmt->execute([$customerId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $update = $pdo->prepare(
        'UPDATE customer_accounting_ledger
         SET deduction_amount = :deduction_amount,
             net_after_deduction = :net_after_deduction,
             payable_to_bs = :payable_to_bs,
             balance = :balance
         WHERE id = :id'
    );

    foreach ($rows as $row) {
        $deductionAmount = round((float) $row['shipping_amount'] * ((float) $row['deduction_rate'] / 100), 2);
        $netAfterDeduction = round((float) $row['shipping_amount'] - $deductionAmount, 2);
        $payableToBs = $netAfterDeduction;
        $balance = round($balance + (float) $row['credit_topup'] + (float) $row['promo_credit'] - $payableToBs, 2);
        $update->execute([
            ':deduction_amount' => $deductionAmount,
            ':net_after_deduction' => $netAfterDeduction,
            ':payable_to_bs' => $payableToBs,
            ':balance' => $balance,
            ':id' => (int) $row['id'],
        ]);
    }
}

/**
 * Handle file uploads for slip/proof of payments.
 */
function journalUploadFiles(array $filesArray, string $uploadDir, string $webDir, array &$errors = []): array {
    $result = [];
    $allowedMimeTypes = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
    ];
    $maxSize = 5 * 1024 * 1024;

    if (empty($filesArray) || !isset($filesArray['name']) || !is_array($filesArray['name'])) {
        return $result;
    }
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        $errors[] = 'ไม่สามารถสร้างโฟลเดอร์เก็บเอกสารได้';
        return $result;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    foreach ($filesArray['name'] as $index => $name) {
        $result[$index] = null;
        if (empty($name) || ($filesArray['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }

        $tmpName = $filesArray['tmp_name'][$index] ?? '';
        $size = $filesArray['size'][$index] ?? 0;
        if ($size <= 0 || $size > $maxSize) {
            $errors[] = "ไฟล์ \"{$name}\" มีขนาดไม่ถูกต้อง";
            continue;
        }
        if (!is_uploaded_file($tmpName)) {
            $errors[] = "ไฟล์ \"{$name}\" ไม่สามารถอัปโหลดได้";
            continue;
        }

        $mimeType = $finfo->file($tmpName);
        if ($mimeType === false || !array_key_exists($mimeType, $allowedMimeTypes)) {
            $errors[] = "ไฟล์ \"{$name}\" ไม่ใช่ประเภทที่รองรับ";
            continue;
        }

        $extension = $allowedMimeTypes[$mimeType];
        $basename = bin2hex(random_bytes(8));
        $filename = sprintf('%s_%s.%s', date('YmdHis'), $basename, $extension);
        $target = $uploadDir . DIRECTORY_SEPARATOR . $filename;

        if (move_uploaded_file($tmpName, $target)) {
            $result[$index] = $webDir . $filename;
        } else {
            $errors[] = "ไม่สามารถบันทึกไฟล์ \"{$name}\" ได้";
        }
    }
    return $result;
}

/**
 * Save journal reconciliation record (received & payments) and log activities.
 */
function saveJournalReconciliation(PDO $pdo, array $postData, array $filesData, ?int $userId, ?string &$error): ?int {
    $recordDate = trim($postData['record_date'] ?? date('Y-m-d'));
    $submittedDate = trim($postData['submitted_date'] ?? date('Y-m-d'));
    $centerIdForm = max(0, (int) ($postData['center_id'] ?? 0));
    $description = trim($postData['description'] ?? '');
    $status = 'draft';

    $receivedDates = $postData['received_date'] ?? [];
    $receivedCategories = $postData['received_category'] ?? [];
    $receivedDetails = $postData['received_description'] ?? [];
    $receivedAmounts = $postData['received_amount'] ?? [];
    $receivedCash = $postData['received_cash'] ?? [];
    $receivedOther = $postData['received_other'] ?? [];
    $receivedCod = $postData['received_cod'] ?? [];
    $receivedPromo = $postData['received_promo'] ?? [];
    $receivedCredit = $postData['received_credit'] ?? [];
    $receivedTransfer = $postData['received_transfer'] ?? [];
    $receivedOriginCollect  = $postData['received_origin_collect'] ?? [];
    $receivedDestCollect    = $postData['received_dest_collect'] ?? [];
    $receivedOtherProvince  = $postData['received_other_province'] ?? [];
    $receivedBs9Province    = $postData['received_bs9_province'] ?? [];
    $receivedNotes = $postData['received_notes'] ?? [];
    $receivedCustomerIds = $postData['received_customer_id'] ?? [];
    $receivedContactNameUpdates = $postData['received_contact_name_update'] ?? [];

    $paymentDescriptions = $postData['payment_description'] ?? [];
    $paymentDates = $postData['payment_date'] ?? [];
    $paymentPayees = $postData['payment_payee'] ?? [];
    $paymentTypes = $postData['payment_type'] ?? [];
    $paymentAmounts = $postData['payment_amount'] ?? [];
    $paymentWht = $postData['payment_wht'] ?? [];
    $paymentNotes = $postData['payment_notes'] ?? [];

    $uploadErrors = [];
    $uploadDir = dirname(__DIR__) . '/uploads/accounting/';
    $webDir = 'uploads/accounting/';
    
    $uploadedReceivedFiles = journalUploadFiles($filesData['received_slip'] ?? [], $uploadDir, $webDir, $uploadErrors);
    $uploadedPaymentFiles = journalUploadFiles($filesData['payment_proof'] ?? [], $uploadDir, $webDir, $uploadErrors);

    $receivedRows = [];
    foreach ($receivedDates as $index => $itemDate) {
        $row = [
            'item_date' => trim($itemDate),
            'category' => trim($receivedCategories[$index] ?? ''),
            'description' => trim($receivedDetails[$index] ?? ''),
            'amount' => normalizeMoney($receivedAmounts[$index] ?? 0),
            'cash_amount' => normalizeMoney($receivedCash[$index] ?? 0),
            'other_amount' => normalizeMoney($receivedOther[$index] ?? 0),
            'cod_amount' => normalizeMoney($receivedCod[$index] ?? 0),
            'promo_amount' => normalizeMoney($receivedPromo[$index] ?? 0),
            'credit_amount' => normalizeMoney($receivedCredit[$index] ?? 0),
            'transfer_2020'   => normalizeMoney($receivedTransfer[$index] ?? 0),
            'origin_collect'        => normalizeMoney($receivedOriginCollect[$index] ?? 0),
            'dest_collect'          => normalizeMoney($receivedDestCollect[$index] ?? 0),
            'other_province_amount' => normalizeMoney($receivedOtherProvince[$index] ?? 0),
            'bs9_province_amount'   => normalizeMoney($receivedBs9Province[$index] ?? 0),
            'notes' => trim($receivedNotes[$index] ?? ''),
            'slip_path' => $uploadedReceivedFiles[$index] ?? null,
            'customer_id' => max(0, (int) ($receivedCustomerIds[$index] ?? 0)),
            'contact_name_update' => trim($receivedContactNameUpdates[$index] ?? ''),
        ];
        if ($row['amount'] === 0.0 && $row['cash_amount'] === 0.0 && $row['other_amount'] === 0.0 && $row['cod_amount'] === 0.0 && $row['promo_amount'] === 0.0 && $row['credit_amount'] === 0.0 && $row['transfer_2020'] === 0.0 && $row['description'] === '' && $row['category'] === '' && $row['notes'] === '') {
            continue;
        }
        $receivedRows[] = $row;
    }

    $paymentRows = [];
    foreach ($paymentDescriptions as $index => $descriptionLine) {
        $row = [
            'item_description' => trim($descriptionLine),
            'item_date' => trim($paymentDates[$index] ?? ''),
            'payee' => trim($paymentPayees[$index] ?? ''),
            'payment_type' => trim($paymentTypes[$index] ?? ''),
            'amount' => normalizeMoney($paymentAmounts[$index] ?? 0),
            'withholding_tax' => normalizeMoney($paymentWht[$index] ?? 0),
            'notes' => trim($paymentNotes[$index] ?? ''),
            'proof_path' => $uploadedPaymentFiles[$index] ?? null,
        ];
        if ($row['amount'] === 0.0 && $row['withholding_tax'] === 0.0 && $row['item_description'] === '' && $row['payee'] === '' && $row['item_date'] === '' && $row['notes'] === '') {
            continue;
        }
        $paymentRows[] = $row;
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $recordDate)) {
        $error = 'กรุณาระบุวันที่ทำรายการให้ถูกต้อง';
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $submittedDate)) {
        $error = 'กรุณาระบุวันที่นำส่งยอดให้ถูกต้อง';
        return null;
    }
    if ($centerIdForm <= 0) {
        $error = 'กรุณาเลือกสาขา';
        return null;
    }
    if (!empty($uploadErrors)) {
        $error = implode(' ', $uploadErrors);
        return null;
    }
    if (empty($receivedRows) && empty($paymentRows)) {
        $error = 'กรุณาเพิ่มรายการรับหรือรายการจ่ายอย่างน้อยหนึ่งรายการ';
        return null;
    }

    $totalReceivedSum = 0.0;
    foreach ($receivedRows as $index => $row) {
        $rowTotal = $row['cash_amount'] + $row['other_amount'] + $row['promo_amount'] + $row['credit_amount'] + $row['transfer_2020'] + $row['dest_collect'];
        if ($rowTotal < 0) {
            $error = 'ยอดรับในบรรทัดที่ ' . ($index + 1) . ' ไม่สามารถเป็นค่าติดลบได้';
            return null;
        }
        $totalReceivedSum += $rowTotal;
    }

    $totalPaidSum = 0.0;
    foreach ($paymentRows as $index => $row) {
        if ($row['withholding_tax'] > $row['amount']) {
            $error = 'ยอดภาษีหัก ณ ที่จ่ายในบรรทัดที่ ' . ($index + 1) . ' มากกว่ายอดจ่าย';
            return null;
        }
        $totalPaidSum += $row['amount'] - $row['withholding_tax'];
    }

    try {
        $pdo->beginTransaction();
        $recordNo = nextJournalPaymentNo($pdo);
        $balanceDifference = round($totalReceivedSum - $totalPaidSum, 2);
        $isBalanced = abs($balanceDifference) < 0.01 ? 1 : 0;

        $stmt = $pdo->prepare('INSERT INTO journal_reconciliation (record_no, record_date, submitted_date, center_id, description, status, balance_difference, is_balanced, created_by, created_at) VALUES (:record_no, :record_date, :submitted_date, :center_id, :description, :status, :balance_difference, :is_balanced, :created_by, datetime("now"))');
        $stmt->execute([
            ':record_no' => $recordNo,
            ':record_date' => $recordDate,
            ':submitted_date' => $submittedDate,
            ':center_id' => $centerIdForm,
            ':description' => $description,
            ':status' => $status,
            ':balance_difference' => $balanceDifference,
            ':is_balanced' => $isBalanced,
            ':created_by' => $userId,
        ]);
        $reconciliationId = (int) $pdo->lastInsertId();
        
        if (function_exists('logActivity')) {
            logActivity('create', 'journal', $reconciliationId, "สร้างบันทึกบัญชี {$recordNo} ศูนย์ {$centerIdForm} วันที่ {$recordDate}");
        }

        $receivedStmt = $pdo->prepare('INSERT INTO journal_reconciliation_received (reconciliation_id, line_no, item_date, account_category, description, store_name, customer_id, amount, cash_amount, other_amount, cod_amount, promo_amount, credit_amount, transfer_2020, origin_collect, dest_collect, other_province_amount, bs9_province_amount, total_received, notes, slip_path) VALUES (:reconciliation_id, :line_no, :item_date, :account_category, :description, :store_name, :customer_id, :amount, :cash_amount, :other_amount, :cod_amount, :promo_amount, :credit_amount, :transfer_2020, :origin_collect, :dest_collect, :other_province_amount, :bs9_province_amount, :total_received, :notes, :slip_path)');
        $ledgerStmt = $pdo->prepare(
            'INSERT INTO customer_accounting_ledger
                (customer_id, entry_date, credit_topup, promo_credit, shipping_amount, other_province_amount, bs9_province_amount, deduction_rate, deduction_amount, net_after_deduction, payable_to_bs, balance, source, source_ref, notes, created_by, created_at)
             VALUES
                (:customer_id, :entry_date, :credit_topup, :promo_credit, :shipping_amount, :other_province_amount, :bs9_province_amount, :deduction_rate, :deduction_amount, :net_after_deduction, :payable_to_bs, 0, "journal", :source_ref, :notes, :created_by, datetime("now"))'
        );
        $profileRateStmt = $pdo->prepare('SELECT COALESCE(deduction_rate, 0) FROM customer_accounting_profiles WHERE customer_id = ?');
        $updateReceivedLedgerStmt = $pdo->prepare('UPDATE journal_reconciliation_received SET customer_ledger_id = ? WHERE id = ?');
        $ledgerCustomerIds = [];

        foreach ($receivedRows as $index => $row) {
            $totalReceived = $row['cash_amount'] + $row['other_amount'] + $row['promo_amount'] + $row['credit_amount'] + $row['transfer_2020'];
            $receivedStmt->execute([
                ':reconciliation_id' => $reconciliationId,
                ':line_no' => $index + 1,
                ':item_date' => $row['item_date'] ?: null,
                ':account_category' => $row['category'],
                ':description' => $row['description'],
                ':store_name' => $row['description'],
                ':customer_id' => $row['customer_id'] > 0 ? $row['customer_id'] : null,
                ':amount' => $row['amount'],
                ':cash_amount' => $row['cash_amount'],
                ':other_amount' => $row['other_amount'],
                ':cod_amount' => $row['cod_amount'],
                ':promo_amount' => $row['promo_amount'],
                ':credit_amount' => $row['credit_amount'],
                ':transfer_2020'  => $row['transfer_2020'],
                ':origin_collect'        => $row['origin_collect'],
                ':dest_collect'          => $row['dest_collect'],
                ':other_province_amount' => $row['other_province_amount'],
                ':bs9_province_amount'   => $row['bs9_province_amount'],
                ':total_received' => $totalReceived,
                ':notes' => $row['notes'],
                ':slip_path' => $row['slip_path'],
            ]);
            $receivedId = (int) $pdo->lastInsertId();

            if ($row['customer_id'] > 0 && ($row['amount'] > 0 || $row['transfer_2020'] > 0)) {
                $profileRateStmt->execute([$row['customer_id']]);
                $rateRaw = $profileRateStmt->fetchColumn();
                if ($rateRaw === false) { continue; }
                $deductionRate = (float) $rateRaw;
                $deductionAmount = round($row['amount'] * ($deductionRate / 100), 2);
                $netAfterDeduction = round($row['amount'] - $deductionAmount, 2);
                $sourceRef = $recordNo . '-' . ($index + 1);
                $ledgerStmt->execute([
                    ':customer_id' => $row['customer_id'],
                    ':entry_date' => $row['item_date'] ?: $submittedDate,
                    ':credit_topup'          => 0,
                    ':promo_credit'          => 0,
                    ':shipping_amount'       => $row['amount'],
                    ':other_province_amount' => $row['other_province_amount'],
                    ':bs9_province_amount'   => $row['bs9_province_amount'],
                    ':deduction_rate' => $deductionRate,
                    ':deduction_amount' => $deductionAmount,
                    ':net_after_deduction' => $netAfterDeduction,
                    ':payable_to_bs' => $netAfterDeduction,
                    ':source_ref' => $sourceRef,
                    ':notes' => trim($row['description'] . ' ' . $row['notes']),
                    ':created_by' => $userId,
                ]);
                $ledgerId = (int) $pdo->lastInsertId();
                $updateReceivedLedgerStmt->execute([$ledgerId, $receivedId]);
                $ledgerCustomerIds[$row['customer_id']] = true;
            }
        }

        foreach (array_keys($ledgerCustomerIds) as $ledgerCustomerId) {
            recalculateCustomerLedgerFromJournal($pdo, (int) $ledgerCustomerId);
        }

        $paymentStmt = $pdo->prepare('INSERT INTO journal_reconciliation_payments (reconciliation_id, line_no, item_description, item_date, payee, payment_type, amount, withholding_tax, total_paid, notes, proof_path) VALUES (:reconciliation_id, :line_no, :item_description, :item_date, :payee, :payment_type, :amount, :withholding_tax, :total_paid, :notes, :proof_path)');
        foreach ($paymentRows as $index => $row) {
            $totalPaid = $row['amount'] - $row['withholding_tax'];
            $paymentStmt->execute([
                ':reconciliation_id' => $reconciliationId,
                ':line_no' => $index + 1,
                ':item_description' => $row['item_description'],
                ':item_date' => $row['item_date'] ?: null,
                ':payee' => $row['payee'],
                ':payment_type' => $row['payment_type'],
                ':amount' => $row['amount'],
                ':withholding_tax' => $row['withholding_tax'],
                ':total_paid' => $totalPaid,
                ':notes' => $row['notes'],
                ':proof_path' => $row['proof_path'],
            ]);
        }

        $pdo->commit();

        // Update contact_name for Callin/SD customers (only if empty) — runs after commit
        $updateContactStmt = $pdo->prepare(
            "UPDATE customers SET contact_name = ? WHERE id = ? AND (contact_name IS NULL OR contact_name = '')"
        );
        foreach ($receivedRows as $row) {
            $nameToSet = $row['contact_name_update'] ?? '';
            if ($nameToSet !== '' && $row['customer_id'] > 0) {
                $updateContactStmt->execute([$nameToSet, $row['customer_id']]);
            }
        }

        return $reconciliationId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('journal save error: ' . $e->getMessage());
        $error = 'บันทึกรายงานไม่สำเร็จ: ' . $e->getMessage();
        return null;
    }
}

/**
 * Delete a journal reconciliation record and update related customer ledgers.
 */
function deleteJournalReconciliation(PDO $pdo, int $delId, string $wfRole, ?string &$error): bool {
    try {
        $pdo->beginTransaction();
        $recStmt = $pdo->prepare('SELECT record_no, status FROM journal_reconciliation WHERE id = ?');
        $recStmt->execute([$delId]);
        $delRecord = $recStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$delRecord) {
            $pdo->rollBack();
            $error = 'ไม่พบรายการที่ต้องการลบ';
            return false;
        }

        // Check workflow permissions using jwCanEdit helper
        if (function_exists('jwCanEdit') && !jwCanEdit($delRecord['status'] ?? 'draft', $wfRole)) {
            $pdo->rollBack();
            $error = 'ไม่มีสิทธิ์ลบรายการนี้ในสถานะปัจจุบัน';
            return false;
        }

        $recNo = $delRecord['record_no'];
        $affectedCustomers = $pdo->prepare(
            "SELECT DISTINCT customer_id FROM customer_accounting_ledger WHERE source = 'journal' AND source_ref LIKE ?"
        );
        $affectedCustomers->execute([$recNo . '%']);
        $customerIds = $affectedCustomers->fetchAll(PDO::FETCH_COLUMN);

        if (function_exists('logActivity')) {
            logActivity('delete', 'journal', $delId, "ลบบันทึกบัญชี {$recNo}", $delRecord);
        }

        $pdo->prepare("DELETE FROM customer_accounting_ledger WHERE source = 'journal' AND source_ref LIKE ?")->execute([$recNo . '%']);
        $pdo->prepare('DELETE FROM journal_reconciliation WHERE id = ?')->execute([$delId]);
        
        foreach ($customerIds as $cid) {
            recalculateCustomerLedgerFromJournal($pdo, (int) $cid);
        }

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('journal delete error: ' . $e->getMessage());
        $error = 'ลบรายการไม่สำเร็จ: ' . $e->getMessage();
        return false;
    }
}
