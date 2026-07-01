<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student'); exit;
}
$sid = (int)$_SESSION['user_id'];

// Save game score (legacy POST backup, just in case)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_score'])) {
    $gid   = (int)$_POST['game_id'];
    $score = (int)$_POST['score'];
    $max   = (int)$_POST['max_score'];
    $st = $conn->prepare("INSERT INTO game_session (UserID,GameID,Score,MaxScore) VALUES (?,?,?,?)");
    $st->bind_param("iiii", $sid, $gid, $score, $max);
    $st->execute();
    
    // Activity log
    $st2 = $conn->prepare("SELECT GameTitle FROM game WHERE GameID=?");
    $st2->bind_param("i",$gid); $st2->execute();
    $gtitle = $st2->get_result()->fetch_assoc()['GameTitle'] ?? 'Game';
    $st2->close();
    
    $act = "Pelajar Bermain Permainan: $gtitle (Markah: $score/$max)";
    $ls = $conn->prepare("INSERT INTO activity_log (UserID,ActivityType) VALUES (?,?)");
    $ls->bind_param("is",$sid,$act); $ls->execute();
    echo json_encode(['ok'=>true]); exit;
}

// Fetch total gaming score for XP system
$rScore = $conn->query("SELECT SUM(Score) AS total_score, COUNT(SessionID) AS plays FROM game_session WHERE UserID = $sid");
$scoreData = $rScore ? $rScore->fetch_assoc() : null;
$totalXP = $scoreData['total_score'] ?? 0;
$totalPlays = $scoreData['plays'] ?? 0;

// Dynamic Level Calculations
$tahap = floor($totalXP / 100) + 1;
$xpProgress = $totalXP % 100;

// Dynamic stats (Base count + DB sessions)
$totalAttempts = [];
$resT = $conn->query("SELECT GameID, COUNT(*) AS count FROM game_session GROUP BY GameID");
if ($resT) while ($r = $resT->fetch_assoc()) $totalAttempts[$r['GameID']] = (int)$r['count'];

$plays = [];
$resP = $conn->query("SELECT GameID, COUNT(*) AS count FROM game_session WHERE UserID=$sid GROUP BY GameID");
if ($resP) while ($r = $resP->fetch_assoc()) $plays[$r['GameID']] = (int)$r['count'];

// Fetch games dynamically from DB
$baseAttempts = [
    1 => 4210, // Bantah (GameID 1)
    4 => 2850, // Millionaire (GameID 4)
    2 => 1920, // Anagram (GameID 2)
    3 => 1560, // Memory (GameID 3)
];
$basePlays = [
    1 => 3,
    4 => 5,
    2 => 7,
    3 => 2,
];

$dbGames = [];
$resGames = $conn->query("SELECT * FROM game WHERE IsActive = 1 ORDER BY GameID ASC");
if ($resGames) {
    while ($row = $resGames->fetch_assoc()) {
        $dbGames[] = $row;
    }
}


// Fetch Leaderboard top players (REAL REGISTERED STUDENT USERS ONLY)
$leaderboard = [];
$resL = $conn->query("
    SELECT u.UserID, u.Name, COALESCE(SUM(gs.Score), 0) AS total_xp, COUNT(gs.SessionID) AS total_plays
    FROM users u
    LEFT JOIN game_session gs ON u.UserID = gs.UserID
    WHERE u.Role = 'student'
    GROUP BY u.UserID
    ORDER BY total_xp DESC, u.Name ASC
    LIMIT 10
");
if ($resL) {
    while ($r = $resL->fetch_assoc()) {
        $leaderboard[] = [
            'Name' => $r['Name'],
            'total_xp' => (int)$r['total_xp'],
            'total_plays' => (int)$r['total_plays'],
            'is_self' => ($r['UserID'] == $sid)
        ];
    }
}

// Layout settings
$role='student'; $pageName='Permainan'; $pageTitle='Permainan Minda';
$activeMenu='Permainan'; $accentColor='#6366f1';
$accentGrad='linear-gradient(135deg,#4f46e5,#3b82f6)';
$accentRgb  = '99,102,241';
$menuItems  = [
    'Pembelajaran' => [
        ['label'=>'Papan Pemuka',    'icon'=>'fas fa-house',            'href'=>'dashboard.php'],
        [
            'label'=>'Aktiviti Pembelajaran', 'icon'=>'fas fa-chalkboard-teacher', 'href'=>'#',
            'children' => [
                ['label'=>'Nota Rujukan',        'href'=>'notes.php'],
                ['label'=>'Video',        'href'=>'video.php'],
                ['label'=>'Latihan Soalan',    'href'=>'questions.php'],
                ['label'=>'Soalan Tahun Lepas',    'href'=>'pastyear.php'],
            ]
        ],
        ['label'=>'Tugasan',  'icon'=>'fas fa-tasks',            'href'=>'assignments.php'],
        ['label'=>'Forum Perbincangan',   'icon'=>'fas fa-comments',         'href'=>'discussion.php'],
    ],
    'Kemajuan' => [
        ['label'=>'Keputusan & Gred',       'icon'=>'fas fa-chart-bar',        'href'=>'grades.php'],
        ['label'=>'Ujian Pelajaran',  'icon'=>'fas fa-file-signature',   'href'=>'tests.php'],
        ['label'=>'Permainan',        'icon'=>'fas fa-gamepad',          'href'=>'games.php'],
    ],
];

include '../includes/layout_top.php';
?>

<style>
/* ═══════════════════════════════════════════
   PREMIUM GAME Hub REDESIGN (INTER THEME)
   ═══════════════════════════════════════════ */
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap');



body {
    background-color: #f4f7fa !important;
    font-family: 'Inter', sans-serif !important;
}

.games-container {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 20px; /* Reduced gap from 24px */
    color: #1e293b;
    padding: 0 0 45px 0; /* Removed top padding */
    margin-top: -12px; /* Shift the entire game hub up closer to the breadcrumbs */
}

/* 1. TOP STATUS BAR */
.top-status-bar {
    background: #ffffff;
    border-radius: 16px;
    padding: 10px 20px; /* Compact padding to reduce thickness */
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
    border: 1px solid #e2e8f0;
}
.status-left {
    display: flex;
    align-items: center;
    gap: 16px;
}
.status-icon-badge {
    width: 44px; /* Compact badge */
    height: 44px;
    border-radius: 12px;
    background: rgba(99, 102, 241, 0.1);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}
.status-left-info {
    display: flex;
    flex-direction: column;
}
.status-left h3 {
    font-size: 15.5px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 1px 0;
}
.status-left p {
    font-size: 12px;
    color: #64748b;
    margin: 0;
    font-weight: 500;
}
.status-right {
    display: flex;
    align-items: center;
    gap: 16px;
}
.status-stat-card {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 14px;
    padding: 6px 14px; /* Compact padding */
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 160px;
}
.stat-star-icon, .stat-trophy-icon {
    font-size: 22px;
    color: #fbbf24;
}
.stat-inner {
    display: flex;
    flex-direction: column;
    flex: 1;
}
.stat-value {
    font-size: 14px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}
.stat-label {
    font-size: 10.5px;
    color: #64748b;
    font-weight: 600;
    margin-top: 1px;
}
.xp-progress-bar-bg {
    width: 100%;
    height: 5px;
    background: #e2e8f0;
    border-radius: 10px;
    margin-top: 3px;
    overflow: hidden;
}
.xp-progress-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, #8b5cf6, #3b82f6);
    border-radius: 10px;
    transition: width 0.4s ease;
}
.btn-leaderboard {
    background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
    color: #ffffff;
    border: none;
    border-radius: 14px;
    padding: 8px 16px; /* Compact padding */
    display: flex;
    align-items: center;
    gap: 12px;
    cursor: pointer;
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    box-shadow: 0 4px 10px rgba(99, 102, 241, 0.25);
    transition: transform 0.2s ease, opacity 0.2s ease;
}
.btn-leaderboard:hover {
    transform: translateY(-2px);
    opacity: 0.95;
}
.btn-leaderboard i {
    font-size: 16px;
}
.btn-leaderboard div {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
}
.btn-leaderboard span {
    font-weight: 800;
    line-height: 1.2;
}
.btn-leaderboard small {
    font-size: 9.5px;
    opacity: 0.85;
}

/* 2. COMPACT HERO SECTION */
.hero-section {
    background: linear-gradient(135deg, #1e0b36 0%, #0d0b2e 50%, #09247c 100%);
    border-radius: 20px;
    height: 130px;
    padding: 0 35px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: relative;
    overflow: hidden;
    box-shadow: 0 10px 25px rgba(30, 11, 54, 0.25);
    border: 1px solid rgba(255, 255, 255, 0.08);
}
.hero-section::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0; bottom: 0;
    background: radial-gradient(circle at 70% 30%, rgba(255, 255, 255, 0.08) 0%, transparent 60%);
    pointer-events: none;
}
.hero-content {
    max-width: 70%;
    z-index: 2;
}
.hero-content h2 {
    font-size: 22px;
    font-weight: 900;
    color: #ffffff;
    margin: 0 0 4px 0;
    letter-spacing: -0.5px;
}
.hero-content p {
    font-size: 13px;
    color: rgba(255, 255, 255, 0.85);
    margin: 0;
    line-height: 1.4;
    font-weight: 550;
}
.hero-illustration {
    position: relative;
    width: 150px;
    height: 100px;
    z-index: 2;
}
.hero-float {
    position: absolute;
    filter: drop-shadow(0 0 8px rgba(255, 255, 255, 0.2));
    animation: floatAnimation 4s ease-in-out infinite;
}
@keyframes floatAnimation {
    0%, 100% { transform: translateY(0) rotate(0deg); }
    50% { transform: translateY(-6px) rotate(4deg); }
}
.brain-icon {
    font-size: 44px;
    color: #ff79c6;
    right: 15px;
    top: 10px;
    animation-delay: 0s;
    filter: drop-shadow(0 0 12px rgba(255, 121, 198, 0.6));
}
.puzzle-icon {
    font-size: 24px;
    color: #8be9fd;
    left: 10px;
    top: 12px;
    animation-delay: 0.7s;
    opacity: 0.8;
    filter: drop-shadow(0 0 8px rgba(139, 233, 253, 0.5));
}
.trophy-icon {
    font-size: 28px;
    color: #f1fa8c;
    right: 10px;
    bottom: 5px;
    animation-delay: 1.4s;
    filter: drop-shadow(0 0 10px rgba(241, 250, 140, 0.5));
}
.lightning-icon {
    font-size: 22px;
    color: #ffb86c;
    left: 28px;
    bottom: 8px;
    animation-delay: 2.1s;
    filter: drop-shadow(0 0 12px rgba(255, 184, 108, 0.6));
}

/* 3. TOOLBAR PENAPISAN */
.toolbar-section {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 2px solid #e2e8f0;
    padding-bottom: 12px;
    margin-top: 8px;
}
.toolbar-title {
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}
.select-wrapper {
    position: relative;
    min-width: 200px;
}
.modern-select {
    width: 100%;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    padding: 8px 36px 8px 14px;
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 700;
    color: #334155;
    cursor: pointer;
    appearance: none;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
    transition: border-color 0.2s, box-shadow 0.2s;
}
.modern-select:focus {
    outline: none;
    border-color: #6366f1;
    box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.15);
}
.select-arrow {
    position: absolute;
    right: 14px;
    top: 50%;
    transform: translateY(-50%);
    pointer-events: none;
    color: #64748b;
    font-size: 11px;
}

/* 4. RESPONSIVE GRID (4 COLUMNS - FULL WIDTH FILL) */
.games-hub {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
}
@media (max-width: 1200px) {
    .games-hub { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 640px) {
    .games-hub { grid-template-columns: 1fr; }
}
.game-card-wrapper {
    display: flex;
    flex-direction: column;
}
.game-hub-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02), 0 2px 4px -1px rgba(0, 0, 0, 0.01);
    transition: transform 0.25s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.25s cubic-bezier(0.4, 0, 0.2, 1), border-color 0.25s;
    height: 100%;
    display: flex;
    flex-direction: column;
    position: relative;
}
.game-hub-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 15px 30px -5px rgba(0, 0, 0, 0.08);
    border-color: #cbd5e1;
}

/* Banner Image area */
.game-hub-banner {
    height: 160px;
    background-size: cover;
    background-position: center;
    position: relative;
}
.game-hub-banner::after {
    content: '';
    position: absolute;
    bottom: 0; left: 0; right: 0; height: 50px;
    background: linear-gradient(to top, rgba(0,0,0,0.1), transparent);
}
.badge-difficulty {
    position: absolute;
    top: 12px;
    left: 12px;
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .05em;
    padding: 4px 10px;
    border-radius: 100px;
    color: #ffffff;
    z-index: 3;
}
.badge-mudah { background: #10b981; }
.badge-sederhana { background: #f97316; }
.badge-sukar { background: #ef4444; }

.badge-new {
    position: absolute;
    top: 12px;
    right: 12px;
    font-size: 10.5px;
    font-weight: 950;
    background: #6366f1;
    color: #ffffff;
    padding: 4px 10px;
    border-radius: 100px;
    box-shadow: 0 2px 6px rgba(99, 102, 241, 0.4);
    z-index: 3;
    animation: newPulse 1.5s ease-in-out infinite alternate;
}
@keyframes newPulse {
    from { transform: scale(1); }
    to { transform: scale(1.08); }
}

.game-hub-body {
    padding: 20px;
    display: flex;
    flex-direction: column;
    flex: 1;
}
.game-hub-title {
    font-size: 16.5px;
    font-weight: 850;
    color: #0f172a;
    margin-bottom: 6px;
    line-height: 1.35;
}
.game-hub-desc {
    font-size: 12.5px;
    color: #64748b;
    line-height: 1.5;
    margin-bottom: 16px;
    flex: 1;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    height: 38px;
}
.game-hub-tag {
    font-size: 11.5px;
    color: #64748b;
    margin-bottom: 12px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

/* Statistics row */
.game-hub-stats {
    display: flex;
    justify-content: space-between;
    background: #f8fafc;
    border: 1px solid #f1f5f9;
    border-radius: 12px;
    padding: 8px 12px;
    margin-bottom: 16px;
}
.stat-item {
    display: flex;
    flex-direction: column;
}
.stat-num {
    font-size: 13px;
    font-weight: 800;
    color: #334155;
}
.stat-lbl {
    font-size: 10px;
    color: #64748b;
    font-weight: 600;
    margin-top: 1px;
}

/* Play button */
.btn-play-gradient {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    padding: 12px;
    border-radius: 12px;
    color: #ffffff;
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 800;
    cursor: pointer;
    border: none;
    background: linear-gradient(135deg, #4f46e5 0%, #2563eb 100%);
    box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
    transition: transform 0.15s ease, opacity 0.15s ease, box-shadow 0.15s ease;
}
.btn-play-gradient:hover {
    transform: translateY(-2px);
    opacity: 0.95;
    box-shadow: 0 6px 16px rgba(37, 99, 235, 0.35);
}
.btn-play-gradient:active {
    transform: translateY(0);
}


/* 5. BAHAGIAN MOTIVASI (BOTTOM INFO CARDS) */
.motivation-section {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-top: 16px;
}
@media (max-width: 1024px) {
    .motivation-section { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 640px) {
    .motivation-section { grid-template-columns: 1fr; }
}
.motivation-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 14px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.015);
}
.motivation-icon {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
}
.motivation-info {
    display: flex;
    flex-direction: column;
}
.motivation-info h4 {
    font-size: 13px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 2px 0;
}
.motivation-info p {
    font-size: 11px;
    color: #64748b;
    margin: 0;
    line-height: 1.4;
    font-weight: 550;
}

/* 6. LEADERBOARD MODAL STYLING (COMPACT DESIGN) */
.leaderboard-modal {
    display: none;
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(15, 23, 42, 0.4);
    backdrop-filter: blur(4px);
    z-index: 9999;
    align-items: center;
    justify-content: center;
    animation: fadeInModal 0.25s ease;
}
@keyframes fadeInModal {
    from { opacity: 0; }
    to { opacity: 1; }
}
.modal-content {
    background: #ffffff;
    border-radius: 18px;
    width: 400px; /* Narrower size */
    max-width: 90%;
    overflow: hidden;
    box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1), 0 10px 10px -5px rgba(0,0,0,0.04);
    border: 1px solid #cbd5e1;
    animation: popModal 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
}
@keyframes popModal {
    from { transform: scale(0.95) translateY(8px); }
    to { transform: scale(1) translateY(0); }
}
.modal-header {
    background: linear-gradient(135deg, #4f46e5 0%, #3b82f6 100%);
    color: #ffffff;
    padding: 14px 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.modal-header h3 {
    font-size: 15px;
    font-weight: 800;
    margin: 0;
}
.btn-close-modal {
    background: rgba(255, 255, 255, 0.2);
    border: none;
    color: #ffffff;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    cursor: pointer;
    font-size: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.2s;
}
.btn-close-modal:hover {
    background: rgba(255, 255, 255, 0.3);
}
.modal-body {
    padding: 16px 20px;
}
.leaderboard-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.leaderboard-row {
    display: flex;
    align-items: center;
    padding: 8px 12px;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
}
.leaderboard-row.self {
    border-color: #a5b4fc;
    background: #f0f2ff;
}
.rank-badge {
    width: 24px;
    height: 24px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    font-weight: 800;
    margin-right: 10px;
}
.rank-1 { background: #fef3c7; color: #d97706; border: 1.5px solid #fbbf24; }
.rank-2 { background: #f1f5f9; color: #475569; border: 1.5px solid #cbd5e1; }
.rank-3 { background: #ffedd5; color: #c2410c; border: 1.5px solid #fdba74; }
.rank-other { background: #e2e8f0; color: #475569; }

.player-name {
    font-size: 13px;
    font-weight: 700;
    color: #0f172a;
    flex: 1;
}
.leaderboard-row.self .player-name {
    color: #4f46e5;
}
.player-xp {
    font-size: 12.5px;
    font-weight: 800;
    color: #3b82f6;
    margin-right: 12px;
}
.player-plays-lbl {
    font-size: 9.5px;
    color: #64748b;
    font-weight: 600;
}
</style>

<div class="games-container">

    <!-- 1. Top status bar -->
    <div class="top-status-bar">
        <div class="status-left">
            <div class="status-icon-badge">🎮</div>
            <div class="status-left-info">
                <h3>Permainan Minda</h3>
                <p><?= count($dbGames) ?> permainan tersedia untuk menguji kefahaman anda</p>
            </div>
        </div>
        <div class="status-right">
            <div class="status-stat-card">
                <span class="stat-star-icon">⭐</span>
                <div class="stat-inner">
                    <span class="stat-value">Tahap <?= $tahap ?></span>
                    <span class="stat-label">Progress: <?= $xpProgress ?> / 100 XP</span>
                    <div class="xp-progress-bar-bg">
                        <div class="xp-progress-bar-fill" style="width: <?= $xpProgress ?>%"></div>
                    </div>
                </div>
            </div>
            <div class="status-stat-card">
                <span class="stat-trophy-icon">🏆</span>
                <div class="stat-inner">
                    <span class="stat-value"><?= number_format($totalXP) ?> XP</span>
                    <span class="stat-label">Skor Terkumpul</span>
                </div>
            </div>
            <button class="btn-leaderboard" onclick="openLeaderboard()">
                <i class="fas fa-chart-bar"></i>
                <div>
                    <span>Papan Kedudukan</span>
                    <small>Lihat Ranking</small>
                </div>
            </button>
        </div>
    </div>

    <!-- 2. Hero Section (Compact height 130px & Floating Vector FontAwesome Icons) -->
    <div class="hero-section">
        <div class="hero-content">
            <h2>Permainan Minda</h2>
            <p>Asah kefahaman Pengajian Am melalui permainan interaktif dan cabaran minda yang menyeronokkan.</p>
        </div>
        <div class="hero-illustration">
            <i class="fas fa-brain hero-float brain-icon"></i>
            <i class="fas fa-puzzle-piece hero-float puzzle-icon"></i>
            <i class="fas fa-trophy hero-float trophy-icon"></i>
            <i class="fas fa-bolt hero-float lightning-icon"></i>
        </div>
    </div>

    <!-- 3. Toolbar Penapisan -->
    <div class="toolbar-section">
        <div class="toolbar-title">Semua Permainan</div>
        <div class="toolbar-controls">
            <div class="select-wrapper">
                <select id="filterDropdown" class="modern-select">
                    <option value="terkini">Terkini</option>
                    <option value="popular">Paling Popular</option>
                    <option value="dimainkan">Paling Banyak Dimainkan</option>
                    <option value="kesukaran">Kesukaran</option>
                </select>
                <i class="fas fa-chevron-down select-arrow"></i>
            </div>
        </div>
    </div>

    <!-- 4. Games Grid -->
    <div class="games-hub" id="gamesGrid">
        <?php foreach ($dbGames as $g): 
            $gid = (int)$g['GameID'];
            $type = $g['GameType'];
            $title = htmlspecialchars($g['GameTitle']);
            $desc = htmlspecialchars($g['Description'] ?: '');
            if (!$desc) {
                if ($type === 'anagram') $desc = 'Susun abjad berselerak menjadi istilah Pengajian Am yang tepat!';
                elseif ($type === 'memory') $desc = 'Cabar memori anda dengan memadankan istilah dengan huraiannya!';
            }
            
            $attempts = ($baseAttempts[$gid] ?? 0) + ($totalAttempts[$gid] ?? 0);
            $userPlays = ($basePlays[$gid] ?? 0) + ($plays[$gid] ?? 0);
            
            $difficulty = 1;
            if ($type === 'wordmatch' || $type === 'memory') {
                $difficulty = 2;
            }
            
            $difficultyBadge = '🟢 Mudah';
            $difficultyClass = 'badge-mudah';
            if ($difficulty === 2) {
                $difficultyBadge = '🟠 Sederhana';
                $difficultyClass = 'badge-sederhana';
            } elseif ($difficulty === 3) {
                $difficultyBadge = '🔴 Sukar';
                $difficultyClass = 'badge-sukar';
            }
            
            $banner = 'anagram_banner.png';
            $playUrl = "susun_huruf.php?gid=$gid";
            $btnText = 'Mulakan Susun';
            $btnIcon = 'fa-keyboard';
            $tagIcon = 'fa-keyboard';
            $tagColor = '#8b5cf6';
            $tagText = 'Pengajian Am &bull; Anagram';
            
            if ($type === 'speedquiz') {
                $banner = 'gavel_banner.png';
                $playUrl = 'bantah.php';
                $btnText = 'Mulakan Perdebatan';
                $btnIcon = 'fa-gavel';
                $tagIcon = 'fa-scroll';
                $tagColor = '#4f46e5';
                $tagText = 'Pengajian Am &bull; Perlembagaan';
            } elseif ($type === 'wordmatch') {
                $banner = 'coin_banner.png';
                $playUrl = 'millionaire.php';
                $btnText = 'Mulakan Permainan';
                $btnIcon = 'fa-trophy';
                $tagIcon = 'fa-star';
                $tagColor = '#f59e0b';
                $tagText = 'Pengajian Am &bull; STPM Edition';
            } elseif ($type === 'memory') {
                $banner = 'memory_banner.png';
                $playUrl = "padanan_memori.php?gid=$gid";
                $btnText = 'Mulakan Padanan';
                $btnIcon = 'fa-brain';
                $tagIcon = 'fa-brain';
                $tagColor = '#0d9488';
                $tagText = 'Pengajian Am &bull; Memori';
            }
        ?>
        <div class="game-card-wrapper" data-id="<?= $gid ?>" data-attempts="<?= $attempts ?>" data-plays="<?= $userPlays ?>" data-difficulty="<?= $difficulty ?>">
            <div class="game-hub-card">
                <div class="game-hub-banner" style="background-image: url('<?= $banner ?>');">
                    <span class="badge-difficulty <?= $difficultyClass ?>"><?= $difficultyBadge ?></span>
                    <?php if ($gid > 4 || $gid == 1 || $gid == 4): ?>
                        <span class="badge-new">NEW!</span>
                    <?php endif; ?>
                </div>
                <div class="game-hub-body">
                    <div class="game-hub-title"><?= $title ?></div>
                    <div class="game-hub-desc"><?= $desc ?></div>
                    <div class="game-hub-tag">
                        <i class="fas <?= $tagIcon ?>" style="color: <?= $tagColor ?>;"></i>
                        <span><?= $tagText ?></span>
                    </div>
                    <div class="game-hub-stats">
                        <div class="stat-item">
                            <span class="stat-num"><?= number_format($attempts) ?></span>
                            <span class="stat-lbl">👥 Percubaan</span>
                        </div>
                        <div class="stat-item" style="align-items: flex-end;">
                            <span class="stat-num"><?= $userPlays ?> Kali</span>
                            <span class="stat-lbl">🎮 Anda Bermain</span>
                        </div>
                    </div>
                    <button class="btn-play-gradient" onclick="window.location='<?= $playUrl ?>'">
                        <i class="fas <?= $btnIcon ?>"></i> <?= $btnText ?>
                    </button>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- 5. Motivation & Gamification Section -->
    <div class="motivation-section">
        <!-- Card 1 -->
        <div class="motivation-card">
            <div class="motivation-icon">🎮</div>
            <div class="motivation-info">
                <h4>Jom Asah Minda!</h4>
                <p>Main permainan minda secara konsisten untuk mengumpul XP dan menjadi pelajar PA cemerlang!</p>
            </div>
        </div>
        <!-- Card 2 -->
        <div class="motivation-card">
            <div class="motivation-icon">🎯</div>
            <div class="motivation-info">
                <h4>Tingkatkan Kefahaman</h4>
                <p>Uji dan kuatkan kefahaman Pengajian Am anda secara interaktif yang menyeronokkan.</p>
            </div>
        </div>
        <!-- Card 3 -->
        <div class="motivation-card">
            <div class="motivation-icon">⭐</div>
            <div class="motivation-info">
                <h4>Kumpul XP & Naik Tahap</h4>
                <p>Semakin banyak anda bermain, semakin tinggi tahap penguasaan subjek anda.</p>
            </div>
        </div>
        <!-- Card 4 -->
        <div class="motivation-card">
            <div class="motivation-icon">🏆</div>
            <div class="motivation-info">
                <h4>Bersaing Dengan Rakan</h4>
                <p>Lihat kedudukan tertinggi anda dalam papan ranking mingguan bersama rakan sekelas.</p>
            </div>
        </div>
    </div>

</div>

<!-- 6. Leaderboard Modal -->
<div id="leaderboardModal" class="leaderboard-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>🏆 Papan Kedudukan Permainan Minda</h3>
            <button class="btn-close-modal" onclick="closeLeaderboard()"><i class="fas fa-times"></i></button>
        </div>
        <div class="modal-body">
            <div class="leaderboard-list">
                <?php foreach ($leaderboard as $idx => $player): 
                    $rank = $idx + 1;
                    $rankClass = 'rank-other';
                    if ($rank === 1) $rankClass = 'rank-1';
                    elseif ($rank === 2) $rankClass = 'rank-2';
                    elseif ($rank === 3) $rankClass = 'rank-3';
                ?>
                    <div class="leaderboard-row <?= $player['is_self'] ? 'self' : '' ?>">
                        <div class="rank-badge <?= $rankClass ?>">
                            <?php if ($rank === 1): ?>👑
                            <?php else: echo $rank; endif; ?>
                        </div>
                        <div class="player-name"><?= htmlspecialchars($player['Name']) ?></div>
                        <div class="player-xp"><?= number_format($player['total_xp']) ?> XP</div>
                        <div class="player-plays-lbl"><?= $player['total_plays'] ?> Sesi</div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
// Filter / Sorting Logic
const filterDropdown = document.getElementById('filterDropdown');
const grid = document.getElementById('gamesGrid');
const cards = Array.from(grid.getElementsByClassName('game-card-wrapper'));

filterDropdown.addEventListener('change', function() {
    const value = this.value;
    let sorted = [...cards];
    
    if (value === 'terkini') {
        // Sort by data-id desc
        sorted.sort((a, b) => b.dataset.id - a.dataset.id);
    } else if (value === 'popular') {
        // Sort by data-attempts desc
        sorted.sort((a, b) => b.dataset.attempts - a.dataset.attempts);
    } else if (value === 'dimainkan') {
        // Sort by data-plays desc
        sorted.sort((a, b) => b.dataset.plays - a.dataset.plays);
    } else if (value === 'kesukaran') {
        // Sort by difficulty asc (Easy -> Medium -> Hard)
        sorted.sort((a, b) => a.dataset.difficulty - b.dataset.difficulty);
    }
    
    grid.innerHTML = '';
    sorted.forEach(card => grid.appendChild(card));
});

// Modal Logic
function openLeaderboard() {
    document.getElementById('leaderboardModal').style.display = 'flex';
}
function closeLeaderboard() {
    document.getElementById('leaderboardModal').style.display = 'none';
}
// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('leaderboardModal');
    if (event.target === modal) {
        modal.style.display = 'none';
    }
}
</script>

<?php include '../includes/layout_bottom.php'; ?>
