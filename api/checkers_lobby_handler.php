<?php
require_once __DIR__ . '/../includes/api_guard.php';
// /api/checkers_lobby_handler.php

// เปิด error reporting (สำหรับ debug)
ini_set('display_errors', 1);
error_reporting(E_ALL);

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

$db = Database::getInstance()->getConnection();
$currentUser = getCurrentUser();
$currentUserId = $currentUser['id'];
$currentUserName = $currentUser['full_name'] ?? $currentUser['username'];

// รับ action จาก (JSON Post > Form Post > Get)
$input = json_decode(file_get_contents('php://input'), true);
if (is_null($input)) {
    $input = $_POST; // ถ้าไม่ใช่ JSON, ลอง POST
}
$action = $input['action'] ?? $_GET['action'] ?? '';

try {
    switch ($action) {
        // --- LOBBY ACTIONS ---
        case 'get_lobby':
            $stmt = $db->prepare("SELECT id, room_name, host_id, host_name FROM game_rooms WHERE status = 'waiting' AND (guest_id IS NULL OR guest_id = 0)");
            $stmt->execute();
            $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);
            sendSuccess(['rooms' => $rooms]);
            break;

        case 'create_room':
            $roomName = $input['room_name'] ?? 'ห้องของ ' . $currentUserName;
            if (empty($roomName)) $roomName = 'ห้องของ ' . $currentUserName;

            // ลบห้องเก่าที่ค้างอยู่ (ถ้ามี)
            $db->prepare("DELETE FROM game_rooms WHERE host_id = ? AND status = 'waiting'")->execute([$currentUserId]);

            // สร้างห้องใหม่
            $stmt = $db->prepare("INSERT INTO game_rooms (room_name, host_id, host_name, status) VALUES (?, ?, ?, 'waiting')");
            $stmt->execute([$roomName, $currentUserId, $currentUserName]);
            $newRoomId = $db->lastInsertId();
            
            $stmt = $db->prepare("SELECT * FROM game_rooms WHERE id = ?");
            $stmt->execute([$newRoomId]);
            $newRoom = $stmt->fetch(PDO::FETCH_ASSOC);

            sendSuccess(['room' => $newRoom]);
            break;

        case 'join_room':
            $roomId = $input['room_id'] ?? null;
            if (!$roomId) sendError('Missing room_id');

            $stmt = $db->prepare("UPDATE game_rooms 
                                 SET guest_id = ?, guest_name = ?, status = 'full'
                                 WHERE id = ? AND (guest_id IS NULL OR guest_id = 0)");
            $stmt->execute([$currentUserId, $currentUserName, $roomId]);

            if ($stmt->rowCount() > 0) {
                sendSuccess(['message' => 'Joined room']);
            } else {
                sendError('Room is full or does not exist.');
            }
            break;

        // --- ROOM ACTIONS ---
        case 'get_game_state':
            $roomId = $_GET['room_id'] ?? null;
            if (!$roomId) sendError('Missing room_id');

            $stmt = $db->prepare("SELECT * FROM game_rooms WHERE id = ?");
            $stmt->execute([$roomId]);
            $room = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$room) sendError('Room not found', 404);
            
            // ตรวจสอบว่าผู้ใช้คนนี้อยู่ในห้องหรือไม่
            if ($room['host_id'] != $currentUserId && $room['guest_id'] != $currentUserId) {
                 sendError('Not part of this room', 403);
            }
            
            sendSuccess(['room' => $room]);
            break;

        case 'leave_room':
            $roomId = $input['room_id'] ?? null;
            if (!$roomId) sendError('Missing room_id');

            $stmt = $db->prepare("SELECT * FROM game_rooms WHERE id = ?");
            $stmt->execute([$roomId]);
            $room = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$room) sendSuccess(['message' => 'Room already gone']);

            if ($room['host_id'] == $currentUserId) {
                // Host ออก -> ลบห้อง
                $db->prepare("DELETE FROM game_rooms WHERE id = ?")->execute([$roomId]);
                // (ถ้าเกมกำลังเล่น ควรแจ้งอีกฝ่ายว่า host ออก)
            } else if ($room['guest_id'] == $currentUserId) {
                // Guest ออก -> รีเซ็ต guest
                $db->prepare("UPDATE game_rooms SET guest_id = NULL, guest_name = NULL, guest_is_ready = 0, status = 'waiting' WHERE id = ?")->execute([$roomId]);
            }
            sendSuccess(['message' => 'Left room']);
            break;

        case 'ready_up':
            $roomId = $input['room_id'] ?? null;
            $isReady = $input['is_ready'] ?? false;
            if (!$roomId) sendError('Missing room_id');

            $stmt = $db->prepare("UPDATE game_rooms SET guest_is_ready = ? WHERE id = ? AND guest_id = ?");
            $stmt->execute([$isReady ? 1 : 0, $roomId, $currentUserId]);
            sendSuccess(['message' => 'Ready status updated']);
            break;
            
        case 'start_game':
            $roomId = $input['room_id'] ?? null;
            $initialBoardState = $input['board_state'] ?? null; // JS จะส่งกระดานเริ่มต้นมา
            if (!$roomId || !$initialBoardState) sendError('Missing data');

            $stmt = $db->prepare("UPDATE game_rooms 
                                 SET status = 'playing', current_turn_id = ?, board_state = ?
                                 WHERE id = ? AND host_id = ? AND guest_is_ready = 1");
            $stmt->execute([$currentUserId, $initialBoardState, $roomId, $currentUserId]);

            if ($stmt->rowCount() > 0) {
                sendSuccess(['message' => 'Game started']);
            } else {
                sendError('Cannot start game. Guest not ready or you are not host.');
            }
            break;
            
        case 'make_move':
            $roomId = $input['room_id'] ?? null;
            $boardState = $input['board_state'] ?? null;
            $nextTurnId = $input['next_turn_id'] ?? null;
            if (!$roomId || !$boardState || !$nextTurnId) sendError('Missing move data');

            // ตรวจสอบว่าเป็นตาของคนนี้จริงๆ
            $stmt = $db->prepare("SELECT current_turn_id FROM game_rooms WHERE id = ?");
            $stmt->execute([$roomId]);
            $room = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$room) sendError('Room not found');
            if ($room['current_turn_id'] != $currentUserId) sendError('Not your turn');

            // อัปเดตเกม
            $stmt = $db->prepare("UPDATE game_rooms SET board_state = ?, current_turn_id = ? WHERE id = ?");
            $stmt->execute([$boardState, $nextTurnId, $roomId]);
            
            sendSuccess(['message' => 'Move recorded']);
            break;
            
        case 'end_game': // ถูกเรียกโดย Host เมื่อเกมจบ
             $roomId = $input['room_id'] ?? null;
             $winnerId = $input['winner_id'] ?? null; // 'draw' หรือ user_id
             $winReason = $input['win_reason'] ?? '';
             if (!$roomId) sendError('Missing room_id');
             
             $sqlWinnerId = null;
             if ($winnerId === 'draw') {
                $sqlWinnerId = 0; // 0 = เสมอ
             } else if (is_numeric($winnerId)) {
                $sqlWinnerId = (int)$winnerId;
             }

             $stmt = $db->prepare("UPDATE game_rooms SET status = 'finished', winner_id = ?, win_reason = ? WHERE id = ? AND host_id = ?");
             $stmt->execute([$sqlWinnerId, $winReason, $roomId, $currentUserId]);
             sendSuccess(['message' => 'Game finished']);
             break;

        default:
            sendError('Invalid action');
    }
} catch (PDOException $e) {
    sendError('Database error: ' . $e->getMessage(), 500);
} catch (Exception $e) {
    sendError('General error: ' . $e->getMessage(), 500);
}
