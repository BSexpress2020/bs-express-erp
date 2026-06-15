<?php
require_once __DIR__ . '/../../includes/functions.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (!isset($_POST['csrf_token']) || !verifyCsrfToken($_POST['csrf_token'])) {
    echo json_encode(['error' => 'CSRF token ไม่ถูกต้อง']);
    exit;
}

$branchCode = trim($_POST['branch_code'] ?? '');
$branchName = trim($_POST['branch_name'] ?? '');

if ($branchName === '') {
    echo json_encode(['error' => 'กรุณาระบุชื่อสาขา/ลูกค้า']);
    exit;
}

$pdo = getPDO();

// Check if branch_code already exists (might have been added by another call)
if ($branchCode !== '') {
    $check = $pdo->prepare('SELECT id FROM customers WHERE branch_code = ? LIMIT 1');
    $check->execute([$branchCode]);
    if ($existing = $check->fetchColumn()) {
        echo json_encode(['success' => true, 'customer_id' => (int) $existing, 'created' => false]);
        exit;
    }
}

$stmt = $pdo->prepare(
    'INSERT INTO customers (branch_code, branch_name, customer_group, entry_date, created_at, created_by_user_id)
     VALUES (:branch_code, :branch_name, :customer_group, :entry_date, CURRENT_TIMESTAMP, :created_by)'
);
$stmt->execute([
    ':branch_code'    => $branchCode ?: null,
    ':branch_name'    => $branchName,
    ':customer_group' => 'DC',
    ':entry_date'     => date('Y-m-d'),
    ':created_by'     => $_SESSION['user_id'] ?? null,
]);

echo json_encode(['success' => true, 'customer_id' => (int) $pdo->lastInsertId(), 'created' => true]);
