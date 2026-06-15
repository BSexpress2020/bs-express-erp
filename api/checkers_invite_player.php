<?php
require_once '../includes/config.php';
require_once '../includes/functions.php';
requireApiLogin();

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$invited_user_id = $input['invited_user_id'] ?? null;

if (!$invited_user_id) {
    echo json_encode(['success' => false, 'error' => 'Invalid input']);
    exit;
}

try {
    $db = Database::getInstance()->getConnection();
    $current_user_id = $_SESSION['user_id'];
    
    // Get current user's name
    $stmt = $db->prepare("SELECT name FROM users WHERE id = ?");
    $stmt->execute([$current_user_id]);
    $inviter = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Create game invitation
    $gameData = [
        'player1_id' => $current_user_id,
        'player2_id' => $invited_user_id,
        'status' => 'invited',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s')
    ];
    
    $stmt = $db->prepare("INSERT INTO checkers_games (player1_id, player2_id, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute(array_values($gameData));
    $game_id = $db->lastInsertId();

    // Create notification
    $notif = new NotificationManager();
    $notification_data = [
        'user_id' => $invited_user_id,
        'type' => 'game_invite',
        'message' => "{$inviter['name']} เชิญคุณเล่นหมากฮ๊อต",
        'link' => "#",
        'game_id' => $game_id
    ];
    
    $notif->createNotification($notification_data);
    
    echo json_encode([
        'success' => true,
        'game_id' => $game_id
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Failed to send invitation'
    ]);
}