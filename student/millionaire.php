<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student'); exit;
}
$sid = (int)$_SESSION['user_id'];
$userRole = $_SESSION['role'];

// Save score via AJAX (only for students)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save') {
    if ($userRole === 'student') {
        $score = (int)($_POST['score'] ?? 0);
        $max = (int)($_POST['max_score'] ?? 1000);
        $gameId = 4; // GameID 4 is Millionaire
        
        $st = $conn->prepare("INSERT INTO game_session (UserID, GameID, Score, MaxScore) VALUES (?, ?, ?, ?)");
        $st->bind_param("iiii", $sid, $gameId, $score, $max);
        $st->execute();
        
        // Fetch game title for activity log
        $st2 = $conn->prepare("SELECT GameTitle FROM game WHERE GameID=?");
        $st2->bind_param("i", $gameId);
        $st2->execute();
        $gtitle = $st2->get_result()->fetch_assoc()['GameTitle'] ?? 'Who Wants to Be a Millionaire?';
        $st2->close();
        
        // Log Activity
        $act = "Student Played Game: $gtitle (Score: $score/$max)";
        $ls = $conn->prepare("INSERT INTO activity_log (UserID, ActivityType) VALUES (?, ?)");
        $ls->bind_param("is", $sid, $act);
        $ls->execute();
        
        echo json_encode(['ok' => true]);
        exit;
    }
    echo json_encode(['ok' => false, 'reason' => 'Not a student']);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Who Wants to Be a Millionaire — PAMind</title>
<style>
body { margin:0; background:#050010; }
.back-btn {
    position:fixed; top:12px; left:12px; z-index:9999;
    background:rgba(10,0,40,0.9); color:#ffc94a;
    border:1.5px solid #ffc94a; border-radius:4px;
    font-family:'Cinzel', serif; font-weight:700;
    font-size:13px; letter-spacing:2px; padding:6px 14px;
    cursor:pointer; text-decoration:none;
}
.back-btn:hover { background:#1a0a3e; }
iframe {
    display:block; width:100%; height:100vh;
    border:none;
}
</style>
<link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;700;900&display=swap" rel="stylesheet">
</head>
<body>
<a class="back-btn" href="games.php">← KEMBALI</a>
<iframe src="millionairetest.html" allowfullscreen></iframe>
</body>
</html>
