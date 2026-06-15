<?php
require_once __DIR__ . '/../includes/api_guard.php';
// /api/checkers_save_score.php

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

// --- Helper Functions ---
function sendError($message, $code = 400) {
    http_response_code($code);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

function sendSuccess($data = []) {
    echo json_encode(array_merge(['success' => true], $data));
    exit;
}
// ------------------------

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendError('Invalid request method');
}

$db = Database::getInstance()->getConnection();
$currentUser = getCurrentUser();

$game_mode = $_POST['game_mode'] ?? 'bot';
$player1_id = $_POST['player1_id'] ?? null;
$player1_result = $_POST['player1_result'] ?? null;

/**
 * ฟังก์ชันสำหรับอัปเดตสถิติ (UPSERT)
 * @return bool|string True ถ้าสำเร็จ, หรือ Error Message ถ้าล้มเหลว
 */
function update_stats($db, $user_id, $result) {
    if (!$user_id || !$result || $user_id == 'bot') {
        return true; // ไม่ต้องทำอะไรถ้าเป็น bot
    }
    
    $sql_win = ($result == 'win') ? 1 : 0;
    $sql_loss = ($result == 'loss') ? 1 : 0;
    $sql_draw = ($result == 'draw') ? 1 : 0;

    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT id FROM user_game_stats WHERE user_id = :user_id AND game_type = 'checkers'");
        $stmt->execute(['user_id' => $user_id]);
        
        if ($stmt->fetch()) {
            $sql = "UPDATE user_game_stats SET 
                        wins = wins + :win, 
                        losses = losses + :loss, 
                        draws = draws + :draw,
                        last_played = CURRENT_TIMESTAMP 
                    WHERE user_id = :user_id AND game_type = 'checkers'";
        } else {
            $sql = "INSERT INTO user_game_stats (user_id, game_type, wins, losses, draws, last_played) 
                    VALUES (:user_id, 'checkers', :win, :loss, :draw, CURRENT_TIMESTAMP)";
        }
        $stmt = $db->prepare($sql);
        $stmt->execute([
            'user_id' => $user_id,
            'win' => $sql_win,
            'loss' => $sql_loss,
            'draw' => $sql_draw
        ]);
        $db->commit();
        return true;
    } catch (Exception $e) {
        $db->rollBack();
        return $e->getMessage(); // คืนค่า Error Message กลับไป
    }
}

// --- Main Logic ---
try {
    if ($game_mode === 'bot') {
        if ($player1_id != $currentUser['id']) {
            sendError('Invalid player ID for bot game', 403);
        }
        
        $update_result = update_stats($db, $player1_id, $player1_result);
        if ($update_result === true) {
            sendSuccess(['message' => 'Stats updated for bot game']);
        } else {
            sendError('Failed to update stats for player 1: ' . $update_result); 
        }

    } 
    elseif ($game_mode === 'pvp') {
        $player2_id = $_POST['player2_id'] ?? null;
        $player2_result = $_POST['player2_result'] ?? null;
        
        if (!$player1_id || !$player1_result || !$player2_id || !$player2_result) {
            sendError('Missing data for pvp game');
        }

        $ok1 = update_stats($db, $player1_id, $player1_result);
        $ok2 = update_stats($db, $player2_id, $player2_result);

        if ($ok1 === true && $ok2 === true) {
            sendSuccess(['message' => 'Stats updated for pvp game']);
        } else {
            $err_msg = '';
            if ($ok1 !== true) $err_msg .= 'P1 Error: ' . $ok1 . ' ';
            if ($ok2 !== true) $err_msg .= 'P2 Error: ' . $ok2;
            sendError('Failed to update pvp stats: ' . $err_msg);
        }

    } 
    else {
        sendError('Invalid game mode');
    }
} catch (Exception $e) {
    sendError('An unexpected error occurred: ' . $e->getMessage(), 500);
}

