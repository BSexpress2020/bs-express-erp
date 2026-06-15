<?php
/**
 * Shared input sanitisation and normalisation helpers.
 *
 * Include via:
 *   require_once __DIR__ . '/../../services/InputHelpers.php';
 *
 * Pages that previously had local duplicates:
 *   - pages/accounting/journal.php            (normalizeDateInput)
 *   - pages/accounting/chart_of_accounts.php  (normalizeDateInput)
 */

/**
 * Validate and return a YYYY-MM-DD date string, or null if invalid/empty.
 * Accepts a nullable $value so it can be used directly with $_POST fields.
 */
function normalizeDateInput(?string $value): ?string {
    $value = trim((string) $value);
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : null;
}

/**
 * Cast a possibly-null value (e.g. SQL aggregate that may return NULL) to float.
 * Used by pages/accounting/journal.php in the history summary section.
 */
function asFloat($value): float {
    return (float) ($value ?? 0);
}
