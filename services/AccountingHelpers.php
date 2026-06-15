<?php
/**
 * Shared accounting utility functions.
 *
 * Include via:
 *   require_once __DIR__ . '/../../services/AccountingHelpers.php';
 *
 * Pages that previously had local duplicates of these functions:
 *   - dashboard.php        (pctChange / pctBadge / bahtFmt)
 *   - profit_loss.php      (plPctChange / plPctBadge)
 *   - bs_center_reports.php (bsPctChange / bsPctBadge / baht)
 *   - trial_balance.php    (now uses this from the start)
 *   - balance_sheet.php    (now uses this from the start)
 *   - cash_flow.php        (future)
 */

/**
 * Calculate percentage change between two values.
 * Returns null when $prev is 0 (division undefined).
 * Uses abs($prev) so that a negative baseline doesn't flip the sign.
 */
function acctPctChange(float $now, float $prev): ?float {
    if ($prev == 0) return null;
    return round(($now - $prev) / abs($prev) * 100, 1);
}

/**
 * Render a coloured ▲/▼ badge for a percentage change.
 *
 * @param ?float  $pct           Result of acctPctChange(); null → neutral dash
 * @param string  $cssClass      Base CSS class applied to the <span> (e.g. 'db-pct', 'pl-pct')
 * @param string  $suffix        Optional text appended after the % (e.g. 'vs เดือนก่อน')
 * @param bool    $reverseColors true = up is red (for expense metrics where growth is bad)
 */
function acctPctBadge(?float $pct, string $cssClass = 'acct-pct', string $suffix = '', bool $reverseColors = false): string {
    if ($pct === null) {
        return '<span class="' . htmlspecialchars($cssClass) . ' neutral">—</span>';
    }
    $arrow  = $pct >= 0 ? '▲' : '▼';
    $isGood = $reverseColors ? $pct < 0 : $pct >= 0;
    $cls    = $isGood ? 'up' : 'down';
    $label  = $arrow . ' ' . abs($pct) . '%' . ($suffix !== '' ? ' ' . $suffix : '');
    return '<span class="' . htmlspecialchars($cssClass) . ' ' . $cls . '">' . $label . '</span>';
}

/**
 * Format a float as Thai baht with 2 decimal places.
 */
function acctBaht(float $value): string {
    return number_format($value, 2);
}

function recalculateCustomerLedger(PDO $pdo, int $customerId, float $openingBalance): void {
    $rows = $pdo->prepare('SELECT * FROM customer_accounting_ledger WHERE customer_id = ? ORDER BY entry_date ASC, id ASC');
    $rows->execute([$customerId]);
    $rows = $rows->fetchAll(PDO::FETCH_ASSOC);
    $balance = $openingBalance;
    $update  = $pdo->prepare(
        'UPDATE customer_accounting_ledger
         SET deduction_amount = :da, net_after_deduction = :nad, payable_to_bs = :ptb, balance = :bal
         WHERE id = :id'
    );
    foreach ($rows as $row) {
        $shipping      = (float) $row['shipping_amount'];
        $rate          = (float) $row['deduction_rate'];
        $da            = round($shipping * ($rate / 100), 2);
        $nad           = round($shipping - $da, 2);
        $ptb           = $nad;
        $paidOut       = (float) ($row['paid_out'] ?? 0);
        $balance       = round($balance + (float)$row['credit_topup'] + (float)$row['promo_credit'] + $paidOut - $ptb, 2);
        $update->execute([':da' => $da, ':nad' => $nad, ':ptb' => $ptb, ':bal' => $balance, ':id' => (int)$row['id']]);
    }
}
