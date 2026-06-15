<?php
$page_title = "เกมหมากฮอส";

// 1. โหลด Functions และตรวจสอบ Login
require_once __DIR__ . '/../includes/functions.php';

if (!isLoggedIn()) {
    $_SESSION['global_alert_message'] = [
        'type' => 'warning',
        'text' => 'กรุณาเข้าสู่ระบบเพื่อเล่นเกมและบันทึกสถิติ'
    ];
    header('Location: ' . BASE_URL . 'pages/login.php');
    exit;
}

// [NEW] CSRF Token
$csrf_token = generateCsrfToken();

// 2. ดึงข้อมูลผู้ใช้ปัจจุบันและสถิติ (สำหรับแสดงผล)
$current_user = getCurrentUser();
$user_id = $current_user['id'];
$user_display_name = htmlspecialchars($current_user['full_name'] ?? $current_user['username']);
$db = Database::getInstance()->getConnection();

$stats = ['wins' => 0, 'losses' => 0, 'draws' => 0];
try {
    $stmt = $db->prepare("SELECT wins, losses, draws FROM user_game_stats WHERE user_id = :user_id AND game_type = 'checkers'");
    $stmt->execute(['user_id' => $user_id]);
    $existing_stats = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existing_stats) {
        $stats = $existing_stats;
    }
} catch (PDOException $e) {
    error_log("Error fetching user stats: " . $e->getMessage());
}

// [NEW] ดึงข้อมูล Top 3 Players
$top_players = [];
$leaderboard_error = null;
try {
    $sql = "SELECT 
                u.username, 
                u.full_name, 
                s.wins
            FROM 
                user_game_stats s
            JOIN 
                users u ON s.user_id = u.id
            WHERE 
                s.game_type = 'checkers'
            ORDER BY 
                s.wins DESC, 
                s.losses ASC, 
                s.draws DESC
            LIMIT 3";
    $stmt = $db->prepare($sql);
    $stmt->execute();
    $top_players = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Error fetching leaderboard: " . $e->getMessage());
    $leaderboard_error = "ไม่สามารถโหลดตารางคะแนน";
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - ระบบจัดการ</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>css/style.php">

<style>
/* --- General Page Layout --- */
.game-container {
    max-width: 100%;
    margin: 20px auto;
    padding: 24px;
    background-color: var(--bg-card);
    border-radius: 16px;
    box-shadow: var(--box-shadow);
    border: 1px solid var(--border-color);
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
    color: var(--text-main);
    transition: all 0.3s ease;
}

.game-board-area {
    flex: 1 1 auto;
    min-width: 320px;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* --- Game Controls Area --- */
.game-controls-area {
    flex: 0 0 320px;
    min-width: 280px;
    background-color: var(--bg-hover);
    padding: 24px;
    border-radius: 14px;
    border: 1px solid var(--border-color);
    display: flex;
    flex-direction: column;
    box-shadow: inset 0 2px 4px rgba(0,0,0,0.02);
}
.game-controls-area h3 {
    text-align: center;
    color: var(--text-main);
    border-bottom: 2px solid var(--border-color);
    padding-bottom: 12px;
    margin-top: 0;
    font-weight: 600;
}
.game-controls-area h5 {
    color: var(--text-main);
    font-weight: 500;
    margin-top: 10px;
}
/* ซ่อน UI ทั้งหมดไว้ก่อน */
.ui-screen { display: none; }
/* แสดง UI ที่ active */
.ui-screen.active { display: block; }

/* --- Lobby Styles --- */
#lobbyList {
    max-height: 220px;
    overflow-y: auto;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    margin-top: 10px;
    background: var(--bg-card);
}
.lobby-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 15px;
    border-bottom: 1px solid var(--border-color);
    color: var(--text-main);
    transition: background-color 0.2s;
}
.lobby-item:hover {
    background-color: var(--bg-hover);
}
.lobby-item:last-child { border-bottom: none; }
.lobby-item .btn {
    font-size: 0.85em;
    padding: 6px 12px;
    border-radius: 6px;
}

/* --- Room Styles --- */
.room-player-list {
    background: var(--bg-card);
    border-radius: 10px;
    padding: 18px;
    margin-bottom: 18px;
    border: 1px solid var(--border-color);
}
.room-player {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px solid var(--border-color);
}
.room-player:last-child {
    border-bottom: none;
}
.room-player .player-name {
    font-weight: 600;
    color: var(--text-main);
}
.room-player .player-status {
    font-style: italic;
    color: var(--text-muted);
}
.room-player .player-status.ready {
    color: var(--success-color);
    font-weight: bold;
}

/* --- Stats Box --- */
.stats-box {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    padding: 18px;
    margin-top: 20px;
    box-shadow: var(--box-shadow);
}
.stats-box h4 {
    margin-top: 0; 
    text-align: center; 
    color: var(--primary-color);
    font-weight: 600;
    font-size: 1.1rem;
}
.stats-grid {
    display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; text-align: center;
}
.stat-item {
    background: var(--bg-hover); 
    padding: 10px 5px; 
    border-radius: 8px;
    border: 1px solid var(--border-color);
    color: var(--text-muted);
    font-size: 0.9em;
}
.stat-item span {
    display: block; font-size: 1.4em; font-weight: bold;
}
#statWins { color: var(--success-color); }
#statLosses { color: var(--danger-color); }
#statDraws { color: var(--text-muted); }

/* --- Game Board (Improved aesthetics) --- */
#board {
    height: 75vh;
    max-height: calc(100vh - 180px);
    max-width: 100%;
    aspect-ratio: 1 / 1;
    display: grid;
    grid-template-columns: repeat(8, 1fr);
    grid-template-rows: repeat(8, 1fr);
    border: 8px solid #8B5A2B;
    border-radius: 14px;
    box-shadow: 0 12px 36px rgba(0, 0, 0, 0.25), inset 0 4px 12px rgba(0,0,0,0.15);
    overflow: hidden;
    margin: 0 auto;
    background-color: #8B5A2B;
}
.square {
    width: 100%; height: 100%; display: flex; align-items: center; justify-content: center;
    position: relative;
}
.square.light { background-color: #f0d9b5; }
.square.dark { background-color: #b58863; }
.piece {
    width: 76%; height: 76%; border-radius: 50%; cursor: pointer; display: flex;
    align-items: center; justify-content: center;
    box-shadow: inset 0 3px 6px rgba(255,255,255,0.4), inset 0 -4px 8px rgba(0,0,0,0.3), 0 6px 12px rgba(0,0,0,0.35);
    transition: transform 0.25s cubic-bezier(0.175, 0.885, 0.32, 1.275), box-shadow 0.25s ease;
    position: relative;
    z-index: 5;
}
.piece::before {
    content: '';
    position: absolute;
    width: 60%;
    height: 60%;
    border-radius: 50%;
    border: 2px dashed rgba(255, 255, 255, 0.12);
}
.piece.player1 {
    background: radial-gradient(circle at 35% 25%, #ffffff 0%, #eaeaea 40%, #b5b5b5 100%);
    color: #333;
}
.piece.player1::before {
    border-color: rgba(0, 0, 0, 0.08);
}
.piece.player2 {
    background: radial-gradient(circle at 35% 25%, #555555 0%, #252525 50%, #050505 100%);
    color: #fff;
}
.piece.king::after { 
    content: '👑'; 
    font-size: 1.15rem; 
    text-shadow: 0 1px 3px rgba(0,0,0,0.5); 
    display: block;
}
.piece:hover {
    transform: scale(1.08) translateY(-2px);
    box-shadow: inset 0 3px 6px rgba(255,255,255,0.5), inset 0 -4px 8px rgba(0,0,0,0.4), 0 8px 16px rgba(0,0,0,0.4);
}
.square.selected { background-color: #4f772d !important; }
.square.selected .piece {
    transform: scale(1.12) translateY(-3px);
    box-shadow: 0 0 15px var(--secondary-color), inset 0 3px 6px rgba(255,255,255,0.6), 0 10px 20px rgba(0,0,0,0.45);
}
.square.valid-move { background-color: #90a955; cursor: pointer; }
.square.valid-move::after {
    content: ''; width: 24%; height: 24%; background-color: rgba(255, 255, 255, 0.45); border-radius: 50%;
    box-shadow: 0 0 6px rgba(255,255,255,0.6);
}
#gameStatus {
    font-size: 1.05em; font-weight: 600; text-align: center; padding: 14px;
    border-radius: 10px; margin-bottom: 15px; color: #fff;
    background-color: var(--text-muted);
    box-shadow: var(--box-shadow);
    display: none;
}
#gameStatus.player1-turn { background-color: var(--info-color); }
#gameStatus.player2-turn { background-color: var(--danger-color); }
#gameStatus.winner { background-color: var(--success-color); }

/* --- Mini Leaderboard Styles --- */
.leaderboard-icon {
    font-size: 1.25em;
}
.text-warning { color: #ffc107 !important; }
.text-secondary { color: #adb5bd !important; }
.text-bronze { color: #cd7f32 !important; }

.leaderboard-mini-item {
    padding: 12px 15px;
    background-color: var(--bg-card);
    border-bottom: 1px solid var(--border-color);
    color: var(--text-main);
    transition: background-color 0.2s;
}
.leaderboard-mini-item:hover {
    background-color: var(--bg-hover);
}
.leaderboard-mini-item:last-child {
    border-bottom: none;
}
.leaderboard-mini-container {
    border: 1px solid var(--border-color);
    border-radius: 10px;
    background-color: var(--bg-card);
    overflow: hidden;
    box-shadow: var(--box-shadow);
}

#botDifficulty {
    margin-bottom: 0.5rem;
}

@media (max-width: 768px) {
    .game-container { flex-direction: column; }
    .game-board-area { 
        min-width: unset; 
        width: 100%; /* [EDIT] ให้ขยายเต็มความกว้างใน mobile */
    }
    #board {
        /* [EDIT] ใน mobile ให้ใช้ 90% ของความกว้างจอแทน vh */
        height: auto; 
        width: 90vw;
        max-height: 90vw; 
    }
    .game-controls-area { 
        min-width: unset; 
        margin-top: 20px; 
        flex-basis: auto; /* [EDIT] คืนค่า flex basis ใน mobile */
    }
    .stats-box { margin-top: 20px; }
}

/* --- Active Turn Piece Pulse Animation --- */
@keyframes activePulse {
    0% {
        box-shadow: inset 0 3px 6px rgba(255,255,255,0.4), 
                    inset 0 -4px 8px rgba(0,0,0,0.3), 
                    0 6px 12px rgba(0,0,0,0.35), 
                    0 0 0 0px var(--success-color);
    }
    50% {
        box-shadow: inset 0 3px 6px rgba(255,255,255,0.4), 
                    inset 0 -4px 8px rgba(0,0,0,0.3), 
                    0 6px 12px rgba(0,0,0,0.35), 
                    0 0 10px 4px var(--success-color);
    }
    100% {
        box-shadow: inset 0 3px 6px rgba(255,255,255,0.4), 
                    inset 0 -4px 8px rgba(0,0,0,0.3), 
                    0 6px 12px rgba(0,0,0,0.35), 
                    0 0 0 0px var(--success-color);
    }
}
.piece.active-turn {
    animation: activePulse 2s infinite ease-in-out;
}

/* --- 3D Viewport & Perspective Styles --- */
.board-3d-viewport {
    perspective: 1200px;
    perspective-origin: 50% 70%;
    width: 100%;
    display: flex;
    justify-content: center;
    align-items: center;
    transform-style: preserve-3d;
    transition: all 0.5s ease;
}

/* 3D mode: Tilt the board and add wooden board depth */
.board-3d-viewport.view-3d #board {
    transform: rotateX(42deg) rotateY(0deg) rotateZ(-12deg);
    box-shadow: 
        -4px 4px 0px #5c3b1c,
        -8px 8px 0px #5c3b1c,
        -12px 12px 0px #402812,
        -16px 16px 25px rgba(0, 0, 0, 0.45);
}

/* 3D mode for Guest player: rotate board 180 degrees */
.board-3d-viewport.view-3d.rotate-opponent #board {
    transform: rotateX(42deg) rotateY(0deg) rotateZ(168deg);
    box-shadow: 
        4px -4px 0px #5c3b1c,
        8px -8px 0px #5c3b1c,
        12px -12px 0px #402812,
        16px -16px 25px rgba(0, 0, 0, 0.45);
}

/* 2D mode: Flat view */
.board-3d-viewport.view-2d #board {
    transform: rotateX(0deg) rotateY(0deg) rotateZ(0deg);
    box-shadow: 0 12px 36px rgba(0, 0, 0, 0.25);
}

/* Enable smooth transitions for the board */
#board {
    transition: transform 0.8s cubic-bezier(0.2, 0.8, 0.2, 1), box-shadow 0.8s ease;
    transform-style: preserve-3d;
}

/* Render 3D cylindrical pieces in 3D mode */
.board-3d-viewport.view-3d .piece {
    transform-style: preserve-3d;
    transform: translateZ(14px);
}

.board-3d-viewport.view-3d .piece.player1 {
    box-shadow: 
        0 2px 0 #d9d9d9,
        0 4px 0 #cccccc,
        0 6px 0 #b3b3b3,
        0 8px 12px rgba(0, 0, 0, 0.4),
        inset 0 3px 6px rgba(255, 255, 255, 0.5),
        inset 0 -4px 8px rgba(0, 0, 0, 0.2);
}

.board-3d-viewport.view-3d .piece.player2 {
    box-shadow: 
        0 2px 0 #333,
        0 4px 0 #222,
        0 6px 0 #111,
        0 8px 12px rgba(0, 0, 0, 0.5),
        inset 0 3px 6px rgba(255, 255, 255, 0.2),
        inset 0 -4px 8px rgba(0, 0, 0, 0.4);
}

/* Elevate selected piece higher in 3D space */
.board-3d-viewport.view-3d .square.selected .piece {
    transform: translateZ(28px) scale(1.05);
}

.board-3d-viewport.view-3d .square.selected .piece.player1 {
    box-shadow: 
        0 4px 0 #d9d9d9,
        0 8px 0 #b3b3b3,
        0 12px 20px rgba(0, 0, 0, 0.4),
        0 0 15px var(--success-color);
}

.board-3d-viewport.view-3d .square.selected .piece.player2 {
    box-shadow: 
        0 4px 0 #333,
        0 8px 0 #111,
        0 12px 20px rgba(0, 0, 0, 0.5),
        0 0 15px var(--success-color);
}

/* Position valid move indicators in 3D mode */
.board-3d-viewport.view-3d .square.valid-move::after {
    transform: translateZ(4px);
}
</style>
</head>
<body>

<?php
require_once __DIR__ . '/../includes/_navbar.php';
?>

<div class="main-content-wrapper">
    <main class="container-fluid mt-4">

        <div class="game-container">
            
            <!-- Game Board Area (ซ่อนไว้ก่อน) -->
            <div id="ui-game-board" class="game-board-area ui-screen">
                <div id="board-viewport" class="board-3d-viewport view-3d">
                    <div id="board"></div>
                </div>
            </div>

            <!-- Controls Area (แสดงตลอด) -->
            <div class="game-controls-area">
                
                <!-- 1. Main Menu Screen -->
                <div id="ui-main-menu" class="ui-screen active">
                    <h3>เกมหมากฮอส</h3>
                    
                    <!-- [MODIFIED] Bot difficulty selection -->
                    <h5><i class="fas fa-robot"></i> เล่นกับ Bot</h5>
                    <div class="mb-2">
                        <label for="botDifficulty" class="form-label small">เลือกระดับความยาก:</label>
                        <select id="botDifficulty" class="form-select">
                            <option value="1">ง่าย (สุ่มมั่ว)</option>
                            <option value="2" selected>ปานกลาง (สุ่ม/เน้นกิน)</option>
                            <option value="3">ยาก (เน้นกิน/สร้าง King)</option>
                            <option value="4">ยากที่สุด (ป้องกันตัว)</option>
                        </select>
                    </div>
                    <button id="playBotBtn" class="btn btn-primary mb-2 w-100"><i class="fas fa-play"></i> เริ่มเกม (Bot)</button>
                    <!-- [END MODIFIED] -->
                    
                    <hr>
                    <h5><i class="fas fa-users"></i> เล่น Online (LAN)</h5>
                    <div class="mb-2">
                        <label for="roomNameInput" class="form-label">ชื่อห้อง:</label>
                        <input type="text" id="roomNameInput" class="form-control" placeholder="ห้องของ <?php echo $user_display_name; ?>">
                    </div>
                    <button id="createRoomBtn" class="btn btn-success w-100"><i class="fas fa-plus-circle"></i> สร้างห้อง</button>
                    
                    <hr>
                    <h5>ห้องที่กำลังรอ</h5>
                    <div id="lobbyList">
                        <div class="text-center p-3 text-muted">กำลังโหลด...</div>
                    </div>
                    
                    <!-- [NEW] Top 3 Leaderboard -->
                    <hr>
                    <h5><i class="fas fa-star text-warning"></i> 3 อันดับแรก</h5>
                    <div class="leaderboard-mini-container">
                        <?php if ($leaderboard_error): ?>
                            <div class="text-center p-3 text-danger small"><?php echo $leaderboard_error; ?></div>
                        <?php elseif (empty($top_players)): ?>
                            <div class="text-center p-3 text-muted small">ยังไม่มีสถิติ</div>
                        <?php else: ?>
                            <ul class="list-group list-group-flush">
                                <?php foreach ($top_players as $index => $player): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center leaderboard-mini-item">
                                        <div class="d-flex align-items-center" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0;">
                                            <?php if ($index == 0): ?>
                                                <i class="fas fa-medal leaderboard-icon text-warning me-2" title="อันดับ 1"></i>
                                            <?php elseif ($index == 1): ?>
                                                <i class="fas fa-medal leaderboard-icon text-secondary me-2" title="อันดับ 2"></i>
                                            <?php elseif ($index == 2): ?>
                                                <i class="fas fa-medal leaderboard-icon text-bronze me-2" title="อันดับ 3"></i>
                                            <?php endif; ?>
                                            <span class="fw-bold small" style="overflow: hidden; text-overflow: ellipsis;">
                                                <?php echo htmlspecialchars($player['full_name'] ?? $player['username']); ?>
                                            </span>
                                        </div>
                                        <span class="badge bg-success rounded-pill ms-2 flex-shrink-0">
                                            <?php echo $player['wins']; ?> ชนะ
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                    <!-- [END NEW] -->

                </div>

                <!-- 2. Game In Progress Screen -->
                <div id="ui-game-in-progress" class="ui-screen">
                    <h3 id="gameModeTitle">...</h3>
                    <div id="gameStatus">กำลังรอเริ่ม...</div>
                    
                    <button id="toggle3dBtn" class="btn btn-outline-info w-100 mb-3"><i class="fas fa-cubes"></i> มุมมอง 3 มิติ (เปิด)</button>
                    
                    <!-- ปุ่มระหว่างเล่น -->
                    <div id="game-active-controls">
                        <button id="surrenderBtn" class="btn btn-outline-danger w-100"><i class="fas fa-flag"></i> ยอมแพ้</button>
                    </div>
                    
                    <!-- ปุ่มจบเกม -->
                    <div id="game-over-controls" style="display: none;">
                        <button id="playAgainBtn" class="btn btn-primary w-100 mb-2"><i class="fas fa-redo"></i> เล่นอีกครั้ง</button>
                        <button id="returnToMenuBtn" class="btn btn-secondary w-100"><i class="fas fa-sign-out-alt"></i> กลับหน้าหลัก</button>
                    </div>
                </div>

                <!-- 3. Room Waiting Screen -->
                <div id="ui-room" class="ui-screen">
                    <h3 id="roomTitle">ห้องของคุณ</h3>
                    <div class="room-player-list">
                        <div class="room-player">
                            <span class="player-name" id="hostPlayerName">...</span>
                            <span class="player-status"><i class="fas fa-crown text-warning"></i> (เจ้าของห้อง)</span>
                        </div>
                        <div class="room-player">
                            <span class="player-name" id="guestPlayerName">...</span>
                            <span class="player-status" id="guestPlayerStatus">...</span>
                        </div>
                    </div>
                    <button id="readyBtn" class="btn btn-success w-100 mb-2" style="display: none;"><i class="fas fa-check-circle"></i> กดพร้อม</button>
                    <button id="startGameBtn" class="btn btn-primary w-100 mb-2" style="display: none;"><i class="fas fa-play"></i> เริ่มเกม</button>
                    <button id="leaveRoomBtn" class="btn btn-outline-secondary w-100"><i class="fas fa-sign-out-alt"></i> ออกจากห้อง</button>
                </div>

                <!-- 4. User Statistics (แสดงล่างสุดเสมอ) -->
                <div class="stats-box">
                    <h4>สถิติ (เล่นกับ Bot)</h4>
                    <div class="stats-grid">
                        <div class="stat-item">
                            <span id="statWins"><?php echo $stats['wins']; ?></span> ชนะ
                        </div>
                        <div class="stat-item">
                            <span id="statLosses"><?php echo $stats['losses']; ?></span> แพ้
                        </div>
                        <div class="stat-item">
                            <span id="statDraws"><?php echo $stats['draws']; ?></span> เสมอ
                        </div>
                    </div>
                </div>

            </div>
        </div>
    
    </main>
</div> <!-- /main-content-wrapper -->

<!-- (5) โหลด JS หลัก (jQuery, Bootstrap, Toastr) -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>

<!-- *** NEW: Polling and Game Logic Script *** -->
<script>
// --- Global Config (ดึงจาก PHP) ---
const API_URL = '<?php echo BASE_URL; ?>api/checkers_lobby_handler.php';
const SAVE_SCORE_URL = '<?php echo BASE_URL; ?>api/checkers_save_score.php';
const CSRF_TOKEN = '<?php echo $csrf_token; ?>'; // [NEW]

const USER_ID = <?php echo $user_id; ?>; // เป็น Number
const USER_DISPLAY_NAME = '<?php echo $user_display_name; ?>';

// --- Global Game State ---
let currentRoomId = null;
let i_am_host = false;
let localGameInstance = null; // สำหรับเก็บ instance ของเกม (Bot หรือ Online)

let lobbyPollInterval = null;
let roomPollInterval = null;
let lastRoomState = null; // สำหรับเช็คว่า state เปลี่ยนแปลงหรือไม่

// --- UI Elements ---
const ui = {
    mainMenu: document.getElementById('ui-main-menu'),
    gameBoard: document.getElementById('ui-game-board'),
    gameInProgress: document.getElementById('ui-game-in-progress'),
    room: document.getElementById('ui-room'),
    lobbyList: document.getElementById('lobbyList'),
    roomNameInput: document.getElementById('roomNameInput'),
    
    playBotBtn: document.getElementById('playBotBtn'),
    createRoomBtn: document.getElementById('createRoomBtn'),
    leaveRoomBtn: document.getElementById('leaveRoomBtn'),
    readyBtn: document.getElementById('readyBtn'),
    startGameBtn: document.getElementById('startGameBtn'),
    
    // MOD: แยกปุ่ม
    gameActiveControls: document.getElementById('game-active-controls'),
    gameOverControls: document.getElementById('game-over-controls'),
    surrenderBtn: document.getElementById('surrenderBtn'),
    playAgainBtn: document.getElementById('playAgainBtn'),
    returnToMenuBtn: document.getElementById('returnToMenuBtn'),
    toggle3dBtn: document.getElementById('toggle3dBtn'),
    boardViewport: document.getElementById('board-viewport'),
    // END MOD
    
    roomTitle: document.getElementById('roomTitle'),
    hostPlayerName: document.getElementById('hostPlayerName'),
    guestPlayerName: document.getElementById('guestPlayerName'),
    guestPlayerStatus: document.getElementById('guestPlayerStatus'),
    
    gameModeTitle: document.getElementById('gameModeTitle'),
    gameStatus: document.getElementById('gameStatus'),
    board: document.getElementById('board'),
    
    statWins: document.getElementById('statWins'),
    statLosses: document.getElementById('statLosses'),
    statDraws: document.getElementById('statDraws'),
    botDifficulty: document.getElementById('botDifficulty'), // [NEW]
};

/**
 * ========================================
 * 0. INITIALIZATION
 * ========================================
 */
let viewMode3D = true; // Default 3D view is ON

document.addEventListener('DOMContentLoaded', () => {
    // Setup main menu buttons
    // [MODIFIED] Read difficulty on click
    ui.playBotBtn.onclick = () => {
        const difficulty = parseInt(ui.botDifficulty.value, 10);
        startGame_Bot(difficulty);
    };
    ui.createRoomBtn.onclick = () => createRoom();
    ui.leaveRoomBtn.onclick = () => leaveRoom();
    ui.readyBtn.onclick = () => readyUp();
    ui.startGameBtn.onclick = () => hostStartGame();
    
    // MOD: เชื่อมปุ่มใหม่
    ui.surrenderBtn.onclick = () => {
        if (localGameInstance && confirm('คุณแน่ใจหรือไม่ที่จะยอมแพ้?')) {
            localGameInstance.endGame(
                localGameInstance.currentPlayer === PLAYER1 ? PLAYER2 : PLAYER1, // The other player wins
                "ยอมแพ้"
            );
        }
    };
    ui.playAgainBtn.onclick = () => {
        // จะทำงานเฉพาะโหมด Bot
        if (localGameInstance && localGameInstance.gameMode === 'bot') {
            startGame_Bot();
        }
    };
    ui.returnToMenuBtn.onclick = () => {
        if (localGameInstance && localGameInstance.gameMode === 'online') {
            leaveRoom(); // ถ้าเป็น online ให้ออกจากห้อง
        } else {
            // ถ้าเป็น Bot กลับเมนูเฉยๆ
            localGameInstance = null;
            showScreen('ui-main-menu');
        }
    };
    
    // Bind 3D Toggle button
    if (ui.toggle3dBtn && ui.boardViewport) {
        ui.toggle3dBtn.onclick = () => {
            viewMode3D = !viewMode3D;
            if (viewMode3D) {
                ui.boardViewport.classList.remove('view-2d');
                ui.boardViewport.classList.add('view-3d');
                ui.toggle3dBtn.innerHTML = '<i class="fas fa-cubes"></i> มุมมอง 3 มิติ (เปิด)';
                ui.toggle3dBtn.classList.remove('btn-outline-secondary');
                ui.toggle3dBtn.classList.add('btn-outline-info');
            } else {
                ui.boardViewport.classList.remove('view-3d');
                ui.boardViewport.classList.add('view-2d');
                ui.toggle3dBtn.innerHTML = '<i class="fas fa-square"></i> มุมมอง 2 มิติ (เปิด)';
                ui.toggle3dBtn.classList.remove('btn-outline-info');
                ui.toggle3dBtn.classList.add('btn-outline-secondary');
            }
        };
    }
    // END MOD

    // Start polling the lobby
    startLobbyPoller();
    
    // Set default room name
    ui.roomNameInput.placeholder = `ห้องของ ${USER_DISPLAY_NAME}`;
});

function showScreen(screenId) {
    document.querySelectorAll('.ui-screen').forEach(s => s.classList.remove('active'));
    document.getElementById(screenId)?.classList.add('active');

    // แยกการแสดงผลกระดานเกม
    if (screenId === 'ui-game-in-progress') {
        ui.gameBoard.classList.add('active');
    } else {
        ui.gameBoard.classList.remove('active');
    }
}

// --- API Helper Function ---
async function apiCall(action, body = {}, method = 'POST', queryParams = '') {
    let url = API_URL;
    if (method === 'GET') {
        url = `${API_URL}?action=${action}&${queryParams}`;
    } else {
        url = `${API_URL}?${queryParams}`;
    }
    
    const options = {
        method: method,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-Token': CSRF_TOKEN
        },
    };
    
    if (method !== 'GET') {
        options.body = JSON.stringify({ action, ...body });
    }

    try {
        const response = await fetch(url, options);
        if (!response.ok) {
            const errText = await response.text();
            let errJson = {};
            try { errJson = JSON.parse(errText); } catch(e) { /* ignore */ }
            throw new Error(errJson.message || errText || `HTTP error ${response.status}`);
        }
        const data = await response.json();
        if (!data.success) {
            throw new Error(data.message || 'API returned success=false');
        }
        return data;
    } catch (e) {
        console.error(`API Call Error (${action}):`, e.message);
        toastr.error(`Error (${action}): ${e.message}`);
        throw e; // re-throw
    }
}


/**
 * ========================================
 * 1. LOBBY LOGIC (Polling)
 * ========================================
 */
function startLobbyPoller() {
    stopRoomPoller(); // หยุด poll ห้อง
    if (lobbyPollInterval) return; // ไม่ต้องเริ่มซ้ำ
    
    const poll = async () => {
        try {
            const data = await apiCall('get_lobby', {}, 'GET');
            updateLobbyList(data.rooms);
        } catch (e) {
            console.warn("Lobby poll failed, will retry...");
            ui.lobbyList.innerHTML = `<div class="text-center p-3 text-danger">เชื่อมต่อ Lobby ล้มเหลว...</div>`;
        }
    };
    
    poll(); // เรียกครั้งแรกทันที
    lobbyPollInterval = setInterval(poll, 3000); // ถามทุก 3 วินาที
}

function stopLobbyPoller() {
    if (lobbyPollInterval) {
        clearInterval(lobbyPollInterval);
        lobbyPollInterval = null;
    }
}

function updateLobbyList(rooms) {
    if (!rooms || rooms.length === 0) {
        ui.lobbyList.innerHTML = `<div class="text-center p-3 text-muted">ไม่มีห้องว่าง</div>`;
        return;
    }
    
    ui.lobbyList.innerHTML = ''; // เคลียร์
    let hasOtherRooms = false;
    rooms.forEach(room => {
        // ไม่แสดงห้องของตัวเอง
        if (room.host_id == USER_ID) return; // ใช้ == เพราะ USER_ID เป็น number
        
        hasOtherRooms = true;
        const item = document.createElement('div');
        item.className = 'lobby-item';
        
        item.innerHTML = `
            <span>
                <i class="fas fa-user-circle"></i> 
                ${htmlspecialchars(room.room_name || room.host_name)}
            </span>
            <button class="btn btn-primary join-btn" data-room-id="${room.id}">
                <i class="fas fa-sign-in-alt"></i> เข้าร่วม
            </button>
        `;
        
        item.querySelector('.join-btn').onclick = () => {
            joinRoom(room.id);
        };
        ui.lobbyList.appendChild(item);
    });
    
    if (!hasOtherRooms) {
         ui.lobbyList.innerHTML = `<div class="text-center p-3 text-muted">ไม่มีห้องว่าง</div>`;
    }
}

/**
 * ========================================
 * 2. ROOM LOGIC (Polling)
 * ========================================
 */

async function createRoom() {
    ui.createRoomBtn.disabled = true;
    const roomName = ui.roomNameInput.value || `ห้องของ ${USER_DISPLAY_NAME}`;
    
    try {
        const data = await apiCall('create_room', { room_name: roomName });
        const newRoom = data.room;

        i_am_host = true;
        currentRoomId = newRoom.id;
        
        showScreen('ui-room');
        updateRoomUI(newRoom);
        startRoomPoller(newRoom.id); // เริ่ม poll ห้องนี้

    } catch (e) {
        // error ถูก handle ใน apiCall แล้ว
        ui.createRoomBtn.disabled = false;
    }
}

async function joinRoom(roomId) {
    try {
        await apiCall('join_room', { room_id: roomId });

        i_am_host = false;
        currentRoomId = roomId;
        
        showScreen('ui-room');
        startRoomPoller(roomId); // เริ่ม poll ห้องนี้

    } catch (e) {
        // Room full or error
        toastr.error("ไม่สามารถเข้าร่วมห้องได้ อาจจะเต็มแล้ว");
    }
}

// --- Room Polling ---
function startRoomPoller(roomId) {
    stopLobbyPoller(); // หยุด poll lobby
    if (roomPollInterval) return;
    
    const poll = async () => {
        if (!currentRoomId) { // ถ้าโดนเตะ หรือกดออก
            stopRoomPoller();
            return;
        }
        
        try {
            const data = await apiCall('get_game_state', {}, 'GET', `room_id=${roomId}`);
            const roomData = data.room;
            
            // เปรียบเทียบ JSON string เพื่อดูว่ามีการเปลี่ยนแปลงหรือไม่
            const newStateString = JSON.stringify(roomData);
            if (newStateString === lastRoomState) {
                return; // ไม่มีอะไรเปลี่ยน ไม่ต้องทำอะไร
            }
            lastRoomState = newStateString; // อัปเดต state ล่าสุด

            // --- State Machine ---
            if (roomData.status === 'waiting' || roomData.status === 'full') {
                showScreen('ui-room'); // ตรวจสอบว่าอยู่หน้า room
                updateRoomUI(roomData);
            }
            else if (roomData.status === 'playing') {
                if (!localGameInstance || localGameInstance.gameMode !== "online") {
                    startGame_Online(roomData); // เริ่มเกมครั้งแรก
                } else {
                    localGameInstance.syncGameState(roomData); // อัปเดตตาเดิน
                }
            }
            else if (roomData.status === 'finished') {
                if (localGameInstance) {
                    localGameInstance.syncGameState(roomData); // อัปเดตครั้งสุดท้าย (แสดงผลแพ้ชนะ)
                }
                stopRoomPoller(); // จบเกมแล้ว หยุด poll
            }
            
        } catch (e) {
            // อาจจะ 404 (ห้องโดนลบ) หรือ 403 (โดนเตะ)
            toastr.error("ขาดการเชื่อมต่อจากห้อง: " + e.message);
            leaveRoom(false); // ออกแบบเงียบๆ
        }
    };
    
    poll(); // เรียกครั้งแรก
    roomPollInterval = setInterval(poll, 2000); // ถามทุก 2 วินาที
}

function stopRoomPoller() {
    if (roomPollInterval) {
        clearInterval(roomPollInterval);
        roomPollInterval = null;
        lastRoomState = null;
    }
}

// อัปเดตหน้าจอห้อง (UI) ตามข้อมูลที่ได้จาก API
function updateRoomUI(roomData) {
    if (!roomData) return;
    
    ui.roomTitle.textContent = htmlspecialchars(roomData.room_name);
    ui.hostPlayerName.textContent = htmlspecialchars(roomData.host_name);
    ui.guestPlayerName.textContent = roomData.guest_name ? htmlspecialchars(roomData.guest_name) : "(กำลังรอ...)";

    // Host UI
    if (i_am_host) {
        ui.readyBtn.style.display = 'none';
        if (roomData.guest_id && roomData.guest_is_ready == 1) {
            ui.startGameBtn.style.display = 'block';
            ui.guestPlayerStatus.textContent = "พร้อมแล้ว!";
            ui.guestPlayerStatus.className = 'player-status ready';
        } else if (roomData.guest_id) {
            ui.startGameBtn.style.display = 'none';
            ui.guestPlayerStatus.textContent = "กำลังรอ...";
            ui.guestPlayerStatus.className = 'player-status';
        } else {
            ui.startGameBtn.style.display = 'none';
            ui.guestPlayerStatus.textContent = "(ว่าง)";
            ui.guestPlayerStatus.className = 'player-status';
        }
    } 
    // Guest UI
    else {
        ui.startGameBtn.style.display = 'none';
        if (roomData.guest_is_ready == 1) {
            ui.readyBtn.style.display = 'none';
            ui.guestPlayerStatus.textContent = "พร้อมแล้ว! (รอ Host เริ่ม)";
            ui.guestPlayerStatus.className = 'player-status ready';
        } else {
            ui.readyBtn.style.display = 'block';
            ui.guestPlayerStatus.textContent = "ยังไม่พร้อม";
            ui.guestPlayerStatus.className = 'player-status';
        }
    }
}

async function readyUp() {
    if (!currentRoomId || i_am_host) return;
    
    // สลับสถานะ
    const currentStatusElement = document.getElementById('guestPlayerStatus');
    const newReadyState = !currentStatusElement.classList.contains('ready');
    
    ui.readyBtn.disabled = true;
    try {
        await apiCall('ready_up', { room_id: currentRoomId, is_ready: newReadyState ? 1 : 0 });
        // Poller จะจัดการอัปเดต UI เอง
    } catch (e) {
        // error
    } finally {
        ui.readyBtn.disabled = false;
    }
}

async function hostStartGame() {
    if (!currentRoomId || !i_am_host) return;
    ui.startGameBtn.disabled = true;
    try {
        const initialBoard = CheckersGame.getInitialBoardState();
        
        await apiCall('start_game', {
            room_id: currentRoomId,
            board_state: JSON.stringify(initialBoard)
        });
        // Poller จะจับการเปลี่ยนแปลง status='playing' และเริ่มเกม
    } catch (e) {
        ui.startGameBtn.disabled = false;
    }
}

async function leaveRoom(doApiCall = true) {
    if (doApiCall && currentRoomId) {
        try {
            await apiCall('leave_room', { room_id: currentRoomId });
        } catch (e) {
            console.warn("Error trying to leave room (maybe it was deleted):", e.message);
        }
    }

    // Reset สถานะ
    stopRoomPoller();
    currentRoomId = null;
    i_am_host = false;
    localGameInstance = null;
    lastRoomState = null;
    
    // กลับไปหน้า Lobby
    startLobbyPoller(); 
    showScreen('ui-main-menu');
    ui.createRoomBtn.disabled = false;
    ui.startGameBtn.disabled = false;
    ui.readyBtn.disabled = false;
}

/**
 * ========================================
 * 3. GAME LOGIC (Bot vs Online)
 * ========================================
 */

// --- Wrapper Function ---
// [MODIFIED] Accept difficulty
function startGame_Bot(difficulty) {
    localGameInstance = new CheckersGame('bot', null, difficulty); // Pass difficulty to constructor
    localGameInstance.startGame();
    
    // [NEW] Show difficulty in title
    const diffText = ui.botDifficulty.options[ui.botDifficulty.selectedIndex].text;
    ui.gameModeTitle.textContent = `เล่นกับ Bot (${diffText})`;
    
    ui.gameActiveControls.style.display = 'block';
    ui.gameOverControls.style.display = 'none';
    showScreen('ui-game-in-progress');
}

function startGame_Online(roomData) {
    localGameInstance = new CheckersGame('online', roomData);
    localGameInstance.startGame(roomData);
    
    ui.gameModeTitle.textContent = "เล่น Online (LAN)";
    ui.gameActiveControls.style.display = 'block';
    ui.gameOverControls.style.display = 'none';
    showScreen('ui-game-in-progress');
}

// --- API Saving Function (MySQL/SQLite) ---
async function saveGameResult(resultData) {
    // resultData = { game_mode: 'bot', player1_id: '...', player1_result: 'win' }
    // OR
    // resultData = { game_mode: 'pvp', player1_id: '...', player1_result: 'win', player2_id: '...', player2_result: 'loss' }
    
    // อัปเดต UI สถิติเฉพาะเมื่อเล่นกับ Bot และเป็นผู้เล่นคนนี้
    try {
        if (resultData.game_mode === 'bot' && resultData.player1_id === USER_ID) {
            if (resultData.player1_result === 'win') {
                ui.statWins.textContent = parseInt(ui.statWins.textContent) + 1;
            } else if (resultData.player1_result === 'loss') {
                ui.statLosses.textContent = parseInt(ui.statLosses.textContent) + 1;
            } else if (resultData.player1_result === 'draw') {
                ui.statDraws.textContent = parseInt(ui.statDraws.textContent) + 1;
            }
        }
    } catch(e) { console.error("Failed to update stats UI", e); }

    const formData = new FormData();
    for (const key in resultData) {
        formData.append(key, resultData[key]);
    }
    formData.append('csrf_token', CSRF_TOKEN);

    try {
        const response = await fetch(SAVE_SCORE_URL, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin'
        });
        const data = await response.json();
        if (!data.success) {
            console.error('Failed to save game result:', data.message);
            toastr.error('ไม่สามารถบันทึกสถิติ: ' + data.message);
        } else {
            toastr.success('บันทึกสถิติเกมเรียบร้อย');
        }
    } catch (err) {
        console.error('Error connecting to save score API:', err);
        toastr.error('เชื่อมต่อ API บันทึกสถิติล้มเหลว');
    }
}


/**
 * ========================================
 * 4. CHECKERS GAME CLASS
 * (นี่คือตรรกะเกมทั้งหมดจากไฟล์เดิม ที่นำมาหุ้มด้วย Class)
 * ========================================
 */
const PLAYER1 = 'player1'; // White
const PLAYER2 = 'player2'; // Black (or Bot)
const EMPTY = null;

class CheckersGame {
    // [MODIFIED] Add difficulty to constructor
    constructor(gameMode, roomData = null, difficulty = 1) {
        this.gameMode = gameMode; // 'bot' or 'online'
        this.boardState = [];
        this.currentPlayer = PLAYER1;
        this.selectedPiece = null;
        this.validMoves = [];
        this.isGameOver = false;
        this.isBotThinking = false;
        this.botDifficulty = difficulty; // [NEW]
        
        // Online-specific state
        if (gameMode === 'online') {
            this.roomData = roomData;
            this.hostId = roomData.host_id;
            this.guestId = roomData.guest_id;
            this.myRole = (USER_ID == this.hostId) ? PLAYER1 : PLAYER2; // ใช้ == เพราะ USER_ID เป็น number
            this.myId = USER_ID;
            this.opponentId = (this.myRole === PLAYER1) ? this.guestId : this.hostId;
            
            // Auto-rotate board viewport for Player 2 (Guest) in 3D mode
            const viewport = document.getElementById('board-viewport');
            if (viewport) {
                if (this.myRole === PLAYER2) {
                    viewport.classList.add('rotate-opponent');
                } else {
                    viewport.classList.remove('rotate-opponent');
                }
            }
        } else {
            // Reset rotation in Bot / Offline mode
            const viewport = document.getElementById('board-viewport');
            if (viewport) viewport.classList.remove('rotate-opponent');
        }
    }

    // --- Static method for initial board (8 PIECES) ---
    static getInitialBoardState() {
        let board = [];
        for (let r = 0; r < 8; r++) {
            let row = [];
            for (let c = 0; c < 8; c++) {
                if ((r + c) % 2 !== 0) { // Dark squares
                    // MOD: Changed r < 3 to r < 2
                    if (r < 2) { // 2 แถวบน
                        row.push({ player: PLAYER2, isKing: false });
                    // MOD: Changed r > 4 to r > 5
                    } else if (r > 5) { // 2 แถวล่าง
                        row.push({ player: PLAYER1, isKing: false });
                    } else {
                        row.push(EMPTY);
                    }
                } else {
                    row.push(EMPTY); // Light squares are always empty
                }
            }
            board.push(row);
        }
        return board;
    }

    // --- 1. Initialization ---
    startGame(roomData = null) {
        if (this.gameMode === 'online') {
            this.boardState = JSON.parse(roomData.board_state);
            this.currentPlayer = (roomData.current_turn_id == this.hostId) ? PLAYER1 : PLAYER2; // ใช้ == เพราะอาจเป็น string
            this.roomData = roomData;
            
            // Auto-rotate viewport for Player 2 (Guest)
            const viewport = document.getElementById('board-viewport');
            if (viewport) {
                if (this.myRole === PLAYER2) {
                    viewport.classList.add('rotate-opponent');
                } else {
                    viewport.classList.remove('rotate-opponent');
                }
            }
        } else {
            this.boardState = CheckersGame.getInitialBoardState();
            this.currentPlayer = PLAYER1;
            
            // Reset viewport rotation
            const viewport = document.getElementById('board-viewport');
            if (viewport) viewport.classList.remove('rotate-opponent');
        }
        
        this.isGameOver = false;
        this.isBotThinking = false;
        this.selectedPiece = null;
        this.validMoves = [];
        
        this.drawBoard();
        this.updateGameStatus();
    }

    // --- 2. Game State Sync (Online Only) ---
    syncGameState(roomData) {
        if (this.isGameOver) return; 

        this.roomData = roomData;
        const newState = JSON.parse(roomData.board_state);
        
        // ตรวจสอบว่า state เปลี่ยนหรือไม่
        if (JSON.stringify(newState) !== JSON.stringify(this.boardState)) {
            this.boardState = newState;
            this.drawBoard();
        }

        this.currentPlayer = (roomData.current_turn_id == this.hostId) ? PLAYER1 : PLAYER2;
        
        if (roomData.status === 'finished') {
            this.isGameOver = true;
            this.handleGameEndUI(roomData.winner_id, roomData.win_reason); // 0=draw, null=error, or id
        } else {
            this.updateGameStatus();
        }
    }

    // --- 3. UI Drawing ---
    drawBoard() {
        ui.board.innerHTML = '';
        for (let r = 0; r < 8; r++) {
            for (let c = 0; c < 8; c++) {
                const square = document.createElement('div');
                square.classList.add('square');
                square.classList.add((r + c) % 2 === 0 ? 'light' : 'dark');
                square.dataset.row = r;
                square.dataset.col = c;

                const pieceData = this.boardState[r][c];
                if (pieceData !== EMPTY) {
                    const piece = document.createElement('div');
                    piece.classList.add('piece', pieceData.player);
                    if (pieceData.isKing) piece.classList.add('king');
                    
                    // Add active-turn pulse ring if it is my turn to play
                    const isMyTurn = (this.gameMode === 'bot' && this.currentPlayer === PLAYER1) || 
                                     (this.gameMode === 'online' && this.currentPlayer === this.myRole);
                    if (isMyTurn && pieceData.player === this.currentPlayer) {
                        piece.classList.add('active-turn');
                    }
                    
                    square.appendChild(piece);
                }
                
                if ((r + c) % 2 !== 0) { // Dark squares only
                     square.addEventListener('click', () => this.onSquareClick(r, c));
                }
                ui.board.appendChild(square);
            }
        }
    }

    updateGameStatus() {
        if (this.isGameOver) return;
        
        ui.gameStatus.style.display = 'block';
        ui.gameStatus.classList.remove('player1-turn', 'player2-turn', 'winner');

        let statusText = '';
        const isMyTurn = (this.gameMode === 'bot' && this.currentPlayer === PLAYER1) || 
                         (this.gameMode === 'online' && this.currentPlayer === this.myRole);

        if (this.currentPlayer === PLAYER1) {
            statusText = (this.gameMode === 'bot') ? "ตาของคุณ (ขาว)" : `ตา: ${htmlspecialchars(this.roomData.host_name)} (ขาว)`;
            ui.gameStatus.classList.add('player1-turn');
        } else {
            statusText = (this.gameMode === 'bot') ? "Bot กำลังคิด..." : `ตา: ${htmlspecialchars(this.roomData.guest_name)} (ดำ)`;
            ui.gameStatus.classList.add('player2-turn');
        }
        
        if(isMyTurn) {
             statusText = "ถึงตาคุณ! " + statusText;
        }

        ui.gameStatus.textContent = statusText;
    }

    // --- 4. Game Logic (Click) ---
    onSquareClick(row, col) {
        if (this.isGameOver || this.isBotThinking) return;

        // --- Online Play: Check if it's my turn ---
        if (this.gameMode === 'online') {
            if (this.currentPlayer !== this.myRole) {
                toastr.warning("กรุณารอตาของคุณ");
                return;
            }
        }
        // --- Bot Play: Check if it's my turn ---
        if (this.gameMode === 'bot' && this.currentPlayer !== PLAYER1) {
            toastr.warning("กรุณารอ Bot คิดสักครู่");
            return;
        }

        const move = this.validMoves.find(m => m.row === row && m.col === col);
        if (move) {
            this.makeMove(move);
            return;
        }

        this.clearHighlights();
        this.selectedPiece = null;

        const pieceData = this.boardState[row][col];
        if (pieceData && pieceData.player === this.currentPlayer) {
            this.selectedPiece = { row, col, isKing: pieceData.isKing };
            this.validMoves = this.findAllValidMovesForPiece(row, col);
            
            const allPlayerMoves = this.getAllValidMovesForPlayer(this.currentPlayer);
            const hasJump = allPlayerMoves.some(m => m.jumps.length > 0);
            
            if (hasJump) {
                this.validMoves = this.validMoves.filter(m => m.jumps.length > 0);
            }
            
            this.highlightValidMoves(this.validMoves);
            if (this.validMoves.length > 0) {
                this.getSquareElement(row, col).classList.add('selected');
            }
        }
    }

    // --- 5. Game Logic (Move) ---
    async makeMove(move) {
        if (!this.selectedPiece) return;

        const { row: startR, col: startC } = this.selectedPiece;
        const { row: endR, col: endC } = move;

        let newBoardState = this.boardState.map(r => r.map(p => p ? {...p} : null)); // Deep copy
        newBoardState[endR][endC] = newBoardState[startR][startC];
        newBoardState[startR][startC] = EMPTY;
        move.jumps.forEach(jumped => {
            newBoardState[jumped.row][jumped.col] = EMPTY;
        });

        if (newBoardState[endR][endC].player === PLAYER1 && endR === 0) {
            newBoardState[endR][endC].isKing = true;
        }
        if (newBoardState[endR][endC].player === PLAYER2 && endR === 7) {
            newBoardState[endR][endC].isKing = true;
        }

        this.boardState = newBoardState;
        this.selectedPiece = null;
        this.validMoves = [];
        this.clearHighlights();
        this.drawBoard(); 

        // ตรวจสอบว่ามีท่า Jump ต่อหรือไม่
        const canJumpAgain = move.jumps.length > 0 && 
                             this.findJumps(endR, endC, this.currentPlayer, newBoardState[endR][endC].isKing).length > 0 &&
                             this.getAllValidMovesForPlayer(this.currentPlayer).some(m => m.jumps.length > 0);

        if (canJumpAgain) {
            // บังคับเล่นต่อ
            this.currentPlayer = this.currentPlayer; // ตาเดิม
            // Auto-select piece
            this.onSquareClick(endR, endC); 
            return; // ยังไม่สลับตา
        }
        
        if (this.checkWinCondition()) return;

        // --- Switch Player ---
        this.currentPlayer = (this.currentPlayer === PLAYER1) ? PLAYER2 : PLAYER1;
        this.updateGameStatus();
        // [MODIFIED] Call new trigger function
        if (this.gameMode === 'bot' && this.currentPlayer === PLAYER2) {
            this.isBotThinking = true;
            setTimeout(() => this.triggerBotMove(), 800); // Changed from makeBotMove
        } 
        else if (this.gameMode === 'online') {
            // --- Send move to API ---
            const nextTurnId = (this.currentPlayer === PLAYER1) ? this.hostId : this.guestId;
            try {
                await apiCall('make_move', {
                    room_id: currentRoomId,
                    board_state: JSON.stringify(newBoardState),
                    next_turn_id: nextTurnId
                });
                // Poller ของอีกฝ่ายจะ pick up การเดินนี้
            } catch (e) {
                toastr.error("เกิดข้อผิดพลาดในการส่งตาเดิน!");
            }
        }
    }

    // --- 6. Move Calculation (Unchanged) ---
    // [MODIFIED] Add 'board' parameter for simulation
    findAllValidMovesForPiece(row, col, board = this.boardState) {
        const piece = board[row][col]; // Use board parameter
        if (!piece) return [];
        let moves = [];
        const directions = [];
        if (piece.isKing) {
            directions.push([-1, -1], [-1, 1], [1, -1], [1, 1]);
        } else if (piece.player === PLAYER1) {
            directions.push([-1, -1], [-1, 1]); // Player 1 moves "up"
        } else { // PLAYER2
            directions.push([1, -1], [1, 1]); // Player 2 moves "down"
        }
        for (const [dr, dc] of directions) {
            const newR = row + dr;
            const newC = col + dc;
            // [MODIFIED] Use board parameter
            if (this.isValidSquare(newR, newC) && board[newR][newC] === EMPTY) {
                moves.push({ row: newR, col: newC, jumps: [] });
            }
        }
        // [MODIFIED] Pass board parameter
        const jumpMoves = this.findJumps(row, col, piece.player, piece.isKing, [], board);
        return [...moves, ...jumpMoves];
    }
    
    // [MODIFIED] Add 'board' parameter for simulation
    findJumps(r, c, player, isKing, path = [], board = this.boardState) {
        let jumps = [];
        const directions = [];
        if (isKing) {
            directions.push([-1, -1], [-1, 1], [1, -1], [1, 1]);
        } else if (player === PLAYER1) {
            directions.push([-1, -1], [-1, 1]);
        } else {
            directions.push([1, -1], [1, 1]);
        }
        const opponent = player === PLAYER1 ? PLAYER2 : PLAYER1;
        for (const [dr, dc] of directions) {
            const midR = r + dr;
            const midC = c + dc;
            const endR = r + dr * 2;
            const endC = c + dc * 2;

            // Check if jumped piece is already in path
            const alreadyJumped = path.some(p => p.row === midR && p.col === midC);
            
            if (!alreadyJumped &&
                this.isValidSquare(endR, endC) &&
                // [MODIFIED] Use board parameter
                (board[endR][endC] === EMPTY || (endR === r && endC === c)) && // Can land on empty
                board[midR][midC] &&
                board[midR][midC].player === opponent) 
            {
                const jumpedPiece = { row: midR, col: midC };
                const newPath = [...path, jumpedPiece];
                
                // Recursively find multi-jumps
                // [MODIFIED] Pass board parameter
                const nextJumps = this.findJumps(endR, endC, player, isKing, newPath, board);
                
                if (nextJumps.length > 0) {
                    nextJumps.forEach(nextJump => {
                        jumps.push({
                            row: nextJump.row,
                            col: nextJump.col,
                            jumps: [jumpedPiece, ...nextJump.jumps]
                        });
                    });
                } else {
                    // This is the end of a jump sequence
                    jumps.push({
                        row: endR,
                        col: endC,
                        jumps: newPath
                    });
                }
            }
        }
        return jumps;
    }

    // [MODIFIED] Add 'board' parameter for simulation
    getAllValidMovesForPlayer(player, board = this.boardState) {
        let allMoves = [];
        let hasJump = false;
        for (let r = 0; r < 8; r++) {
            for (let c = 0; c < 8; c++) {
                // [MODIFIED] Use board parameter
                const piece = board[r][c];
                if (piece && piece.player === player) {
                    // [MODIFIED] Pass board parameter
                    const pieceMoves = this.findAllValidMovesForPiece(r, c, board);
                    if (pieceMoves.some(m => m.jumps.length > 0)) {
                        hasJump = true;
                    }
                    allMoves = allMoves.concat(pieceMoves.map(m => ({
                        ...m, fromRow: r, fromCol: c
                    })));
                }
            }
        }
        if (hasJump) {
            return allMoves.filter(m => m.jumps.length > 0);
        }
        return allMoves;
    }

    isValidSquare(r, c) { return r >= 0 && r < 8 && c >= 0 && c < 8; }

    // --- 7. Bot Logic (Minimax AI) ---
    triggerBotMove() {
        if (this.isGameOver) return;

        switch (this.botDifficulty) {
            case 1: // ง่าย (Random)
                this.makeBotMove_Random();
                break;
            case 2: // ปานกลาง (Minimax Depth 2)
                this.makeBotMove_Minimax(2);
                break;
            case 3: // ยาก (Minimax Depth 3)
                this.makeBotMove_Minimax(3);
                break;
            case 4: // ยากที่สุด / เซียน (Minimax Depth 5)
                this.makeBotMove_Minimax(5);
                break;
            default:
                this.makeBotMove_Random();
        }
    }

    evaluateBoard(board) {
        let score = 0;
        for (let r = 0; r < 8; r++) {
            for (let c = 0; c < 8; c++) {
                const piece = board[r][c];
                if (piece === EMPTY) continue;
                
                let pieceVal = piece.isKing ? 175 : 100;
                
                // Add positional bonuses
                let posBonus = 0;
                // Center control (rows 3, 4, columns 2, 3, 4, 5)
                if ((r === 3 || r === 4) && (c >= 2 && c <= 5)) {
                    posBonus += 10;
                }
                // Edge safety (cols 0, 7)
                if (c === 0 || c === 7) {
                    posBonus += 15;
                }
                // Defender bonus (row 0 for PLAYER2, row 7 for PLAYER1)
                if (piece.player === PLAYER2 && r === 0) {
                    posBonus += 15;
                }
                if (piece.player === PLAYER1 && r === 7) {
                    posBonus += 15;
                }
                
                // Promotion distance bonus for regular pieces
                if (!piece.isKing) {
                    if (piece.player === PLAYER2) {
                        posBonus += r * 8; // Closer to row 7
                    } else {
                        posBonus += (7 - r) * 8; // Closer to row 0
                    }
                }
                
                if (piece.player === PLAYER2) {
                    score += (pieceVal + posBonus);
                } else {
                    score -= (pieceVal + posBonus);
                }
            }
        }
        return score;
    }

    simulateMove(board, move, player) {
        let newBoard = board.map(row => row.map(p => p ? {...p} : null));
        const { fromRow, fromCol, row: toRow, col: toCol, jumps } = move;
        
        newBoard[toRow][toCol] = newBoard[fromRow][fromCol];
        newBoard[fromRow][fromCol] = EMPTY;
        
        jumps.forEach(jump => {
            newBoard[jump.row][jump.col] = EMPTY;
        });
        
        if (newBoard[toRow][toCol].player === PLAYER1 && toRow === 0) {
            newBoard[toRow][toCol].isKing = true;
        }
        if (newBoard[toRow][toCol].player === PLAYER2 && toRow === 7) {
            newBoard[toRow][toCol].isKing = true;
        }
        
        return newBoard;
    }

    minimax(board, depth, alpha, beta, isMaximizing) {
        const allP1Moves = this.getAllValidMovesForPlayer(PLAYER1, board);
        const allP2Moves = this.getAllValidMovesForPlayer(PLAYER2, board);
        
        if (allP2Moves.length === 0) {
            return -10000 + (5 - depth); // PLAYER1 wins
        }
        if (allP1Moves.length === 0) {
            return 10000 - (5 - depth); // PLAYER2 (Bot) wins
        }
        if (depth === 0) {
            return this.evaluateBoard(board);
        }
        
        if (isMaximizing) { // PLAYER2 (Bot)
            let maxEval = -Infinity;
            const moves = this.getAllValidMovesForPlayer(PLAYER2, board);
            
            // Sort jumps first for better Alpha-Beta pruning performance
            moves.sort((a, b) => b.jumps.length - a.jumps.length);
            
            for (const move of moves) {
                const newBoard = this.simulateMove(board, move, PLAYER2);
                const evaluation = this.minimax(newBoard, depth - 1, alpha, beta, false);
                maxEval = Math.max(maxEval, evaluation);
                alpha = Math.max(alpha, evaluation);
                if (beta <= alpha) {
                    break;
                }
            }
            return maxEval;
        } else { // PLAYER1 (Player)
            let minEval = Infinity;
            const moves = this.getAllValidMovesForPlayer(PLAYER1, board);
            
            moves.sort((a, b) => b.jumps.length - a.jumps.length);
            
            for (const move of moves) {
                const newBoard = this.simulateMove(board, move, PLAYER1);
                const evaluation = this.minimax(newBoard, depth - 1, alpha, beta, true);
                minEval = Math.min(minEval, evaluation);
                beta = Math.min(beta, evaluation);
                if (beta <= alpha) {
                    break;
                }
            }
            return minEval;
        }
    }

    makeBotMove_Minimax(depth) {
        if (this.isGameOver) return;
        
        const startTime = performance.now();
        const allBotMoves = this.getAllValidMovesForPlayer(PLAYER2);
        
        if (allBotMoves.length === 0) {
            this.checkWinCondition();
            return;
        }
        
        if (allBotMoves.length === 1) {
            const chosenMove = allBotMoves[0];
            this.selectedPiece = { 
                row: chosenMove.fromRow, 
                col: chosenMove.fromCol, 
                isKing: this.boardState[chosenMove.fromRow][chosenMove.fromCol].isKing
            };
            this.makeMove(chosenMove);
            this.isBotThinking = false;
            return;
        }
        
        let bestScore = -Infinity;
        let bestMoves = [];
        
        for (const move of allBotMoves) {
            const tempBoard = this.simulateMove(this.boardState, move, PLAYER2);
            const score = this.minimax(tempBoard, depth - 1, -Infinity, Infinity, false);
            
            if (score > bestScore) {
                bestScore = score;
                bestMoves = [move];
            } else if (score === bestScore) {
                bestMoves.push(move);
            }
        }
        
        const chosenMove = bestMoves[Math.floor(Math.random() * bestMoves.length)];
        const endTime = performance.now();
        console.log(`Bot thinking time: ${(endTime - startTime).toFixed(1)}ms (Depth: ${depth}), Chosen score: ${bestScore}`);
        
        this.selectedPiece = { 
            row: chosenMove.fromRow, 
            col: chosenMove.fromCol, 
            isKing: this.boardState[chosenMove.fromRow][chosenMove.fromCol].isKing
        };
        this.makeMove(chosenMove);
        this.isBotThinking = false;
    }

    makeBotMove_Random() {
        if (this.isGameOver) return;
        const allBotMoves = this.getAllValidMovesForPlayer(PLAYER2);
        if (allBotMoves.length === 0) {
            this.checkWinCondition();
            return;
        }
        const jumpMoves = allBotMoves.filter(m => m.jumps.length > 0);
        let chosenMove;
        if (jumpMoves.length > 0) {
            chosenMove = jumpMoves[Math.floor(Math.random() * jumpMoves.length)];
        } else {
            chosenMove = allBotMoves[Math.floor(Math.random() * allBotMoves.length)];
        }
        this.selectedPiece = { 
            row: chosenMove.fromRow, 
            col: chosenMove.fromCol, 
            isKing: this.boardState[chosenMove.fromRow][chosenMove.fromCol].isKing
        };
        this.makeMove(chosenMove);
        this.isBotThinking = false;
    }

    // --- 8. Game End Logic ---
    checkWinCondition() {
        const allPlayer1Moves = this.getAllValidMovesForPlayer(PLAYER1);
        const allPlayer2Moves = this.getAllValidMovesForPlayer(PLAYER2);

        if (allPlayer1Moves.length === 0) {
            this.endGame(PLAYER2, "ผู้เล่น 1 (ขาว) ไม่มีตาเดิน");
            return true;
        }
        if (allPlayer2Moves.length === 0) {
            this.endGame(PLAYER1, "ผู้เล่น 2 (ดำ) ไม่มีตาเดิน");
            return true;
        }
        return false;
    }

    async endGame(winner, reason) {
        if (this.isGameOver) return; 
        this.isGameOver = true;
        stopRoomPoller(); // MOD: หยุด Poller ทันทีที่เกมจบ

        let winnerId = null; // 'draw' หรือ user_id
        let p1Result = 'draw', p2Result = 'draw';
        
        if (winner === 'draw') {
             winnerId = 0; // 0 for draw
        } else if (winner === PLAYER1) {
            winnerId = (this.gameMode === 'bot') ? USER_ID : this.hostId;
            p1Result = 'win';
            p2Result = 'loss';
        } else { // winner === PLAYER2
            winnerId = (this.gameMode === 'bot') ? 'bot' : this.guestId;
            p1Result = 'loss';
            p2Result = 'win';
        }
        
        this.handleGameEndUI(winnerId, reason);

        let resultData = {};
        if (this.gameMode === 'bot') {
            resultData = {
                game_mode: 'bot',
                player1_id: USER_ID,
                player1_result: p1Result
            };
            // บันทึกสถิติ (เรียก API เดิม)
            await saveGameResult(resultData);
        
        } else { // 'online'
            resultData = {
                game_mode: 'pvp',
                player1_id: this.hostId,
                player1_result: p1Result,
                player2_id: this.guestId,
                player2_result: p2Result
            };
            
            // (เฉพาะ Online) อัปเดตสถานะห้อง
            // เฉพาะ Host เท่านั้นที่ส่งผลลัพธ์สุดท้าย
            if (i_am_host) {
                try {
                    await apiCall('end_game', { 
                        room_id: currentRoomId, 
                        winner_id: (winnerId === 'bot' ? 0 : winnerId), // 0 for draw
                        win_reason: reason
                    });
                } catch(e) { console.error("Error setting room to finished:", e); }
            
                // Host บันทึกสถิติ
                await saveGameResult(resultData);
            }
        }
    }

    // MOD: ปรับปรุง UI จบเกม
    handleGameEndUI(winnerId, reason = "") {
        ui.gameStatus.classList.remove('player1-turn', 'player2-turn');
        ui.gameStatus.classList.add('winner');

        let winnerText = '';
        if (winnerId == 0) winnerText = 'เกมเสมอ!'; // 0 = draw
        else if (this.gameMode === 'bot') {
            winnerText = (winnerId == USER_ID) ? "คุณชนะ!" : "Bot ชนะ!";
        } else { // online
            winnerText = (winnerId == this.hostId) ? `${htmlspecialchars(this.roomData.host_name)} ชนะ!` : `${htmlspecialchars(this.roomData.guest_name)} ชนะ!`;
        }
        ui.gameStatus.textContent = `${winnerText} (${reason})`;
        
        // สลับปุ่ม
        ui.gameActiveControls.style.display = 'none';
        ui.gameOverControls.style.display = 'block';

        if (this.gameMode === 'bot') {
            ui.playAgainBtn.style.display = 'block';
            ui.returnToMenuBtn.textContent = "กลับหน้าหลัก";
        } else { // online
            ui.playAgainBtn.style.display = 'none'; // ซ่อนปุ่มเล่นอีกครั้ง
            ui.returnToMenuBtn.textContent = "กลับไปที่ Lobby";
        }
    }
    // END MOD

    // --- 9. UI Helpers (Unchanged) ---
    clearHighlights() {
        ui.board.querySelectorAll('.square.selected').forEach(s => s.classList.remove('selected'));
        ui.board.querySelectorAll('.square.valid-move').forEach(s => s.classList.remove('valid-move'));
    }
    highlightValidMoves(moves) {
        moves.forEach(move => {
            this.getSquareElement(move.row, move.col).classList.add('valid-move');
        });
    }
    getSquareElement(row, col) {
        return ui.board.querySelector(`.square[data-row='${row}'][data-col='${col}']`);
    }
} // --- End of CheckersGame Class ---


// --- Helper Functions ---
function htmlspecialchars(str) {
    if (typeof str !== 'string' || !str) return '';
    return str.replace(/&/g, '&amp;')
             .replace(/</g, '&lt;')
             .replace(/>/g, '&gt;')
             .replace(/"/g, '&quot;')
             .replace(/'/g, '&#039;');
}

// ตรวจสอบ Toastr (จาก `_navbar.php`)
if (typeof toastr === 'undefined') {
    console.warn("Toastr not found. Using alert() as fallback.");
    window.toastr = {
        success: (msg) => console.log(`SUCCESS: ${msg}`),
        error: (msg) => alert(`ERROR: ${msg}`),
        info: (msg) => console.log(`INFO: ${msg}`),
        warning: (msg) => alert(`WARNING: ${msg}`)
    };
} else {
    toastr.options = { "closeButton": true, "progressBar": true, "positionClass": "toast-top-right", "timeOut": 3000 };
}
</script>


<?php
require_once __DIR__ . '/../includes/_footer.php';
?>

</body>
</html>



