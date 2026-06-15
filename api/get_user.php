<?php
require_once __DIR__ . '/../includes/api_guard.php';
// api/get_user.php
require_once __DIR__ . '/../includes/functions.php';

// Security: Only admins can access this API endpoint
requireAdmin();

header('Content-Type: application/json');

if (!isset($_GET['id'])) {
    echo json_encode(['error' => 'User ID is required.']);
    exit;
}

$userId = (int)$_GET['id'];
$userManager = new UserManager();
$user = $userManager->getUserById($userId);

if ($user) {
    // Unset sensitive data before sending
    unset($user['password']); 
    echo json_encode($user);
} else {
    echo json_encode(['error' => 'User not found.']);
}