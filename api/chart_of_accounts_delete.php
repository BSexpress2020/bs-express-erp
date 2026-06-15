<?php
require_once __DIR__ . '/../includes/api_guard.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/audit.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$id = intval($input['id'] ?? 0);

if ($id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid ID']);
    exit;
}

try {
    $pdo = getPDO();

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM chart_of_accounts WHERE parent_account_id = ?');
    $stmt->execute([$id]);
    if ((int) $stmt->fetchColumn() > 0) {
        echo json_encode(['success' => false, 'error' => 'ไม่สามารถลบบัญชีที่ยังมีบัญชีย่อยอยู่ได้']);
        exit;
    }

    $snap = $pdo->prepare('SELECT id, account_code, account_name, category FROM chart_of_accounts WHERE id = ?');
    $snap->execute([$id]);
    $snapshot = $snap->fetch(PDO::FETCH_ASSOC) ?: [];

    $stmt = $pdo->prepare('DELETE FROM chart_of_accounts WHERE id = ?');
    $stmt->execute([$id]);

    if ($stmt->rowCount() > 0) {
        logActivity('delete', 'chart_of_accounts', $id,
            "ลบบัญชี {$snapshot['account_code']} - {$snapshot['account_name']}", $snapshot);
        echo json_encode(['success' => true, 'message' => 'ลบบัญชีเรียบร้อยแล้ว']);
    } else {
        echo json_encode(['success' => false, 'error' => 'ไม่พบข้อมูลบัญชีที่ต้องการลบ']);
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
}
?>