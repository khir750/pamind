<?php
session_start();
require_once '../auth/db.php';

// Auth guard
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student');
    exit;
}

$studentId = $_SESSION['user_id'];

// -- Stats & Data Queries ----------------------------------------------
$studentId = $_SESSION['user_id'];

// 1. Enrolled Courses Count
$r = $conn->query("SELECT COUNT(*) AS c FROM enrollment WHERE UserID = $studentId AND Status = 'active'");
$enrolledCount = $r ? ($r->fetch_assoc()['c'] ?? 1) : 1;
if ($enrolledCount == 0) $enrolledCount = 1;

// 2. Pending Assignments (Tugasan Menunggu)
$r = $conn->query("
    SELECT COUNT(*) AS c 
    FROM assignment a
    LEFT JOIN assignment_submission s ON a.AssignmentID = s.AssignmentID AND s.UserID = $studentId
    WHERE a.Status = 'Diterbitkan' AND s.SubmissionID IS NULL
      AND a.CourseID IN (
          SELECT e.CourseID 
          FROM enrollment e 
          WHERE e.UserID = $studentId AND e.Status = 'active'
      )
");
$pendingAssignmentsCount = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// 3. Upcoming Tests (Ujian Pelajaran)
$r = $conn->query("
    SELECT COUNT(*) AS c 
    FROM test t
    WHERE t.IsActive = 1
    AND t.TestID NOT IN (SELECT TestID FROM test_submission WHERE UserID = $studentId AND Status = 'completed')
");
$upcomingTestsCount = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// 4. Average Test Score (Purata Markah based on best attempt per test)
$avgScore = 0;
$bestQuery = $conn->query("
    SELECT ts.TestID, MAX(ts.Percentage) AS max_pct, t.Weight
    FROM test_submission ts
    JOIN test t ON ts.TestID = t.TestID
    WHERE ts.UserID = $studentId AND ts.Status = 'completed'
    GROUP BY ts.TestID
");
$weightedSum = 0;
$totalWeight = 0;
$simpleSum = 0;
$takenCount = 0;
if ($bestQuery) {
    while ($row = $bestQuery->fetch_assoc()) {
        $pct = (float)$row['max_pct'];
        $w = $row['Weight'] ? (float)$row['Weight'] : 0;
        if ($w > 0) {
            $weightedSum += ($pct * $w);
            $totalWeight += $w;
        }
        $simpleSum += $pct;
        $takenCount++;
    }
}
if ($takenCount > 0) {
    if ($totalWeight > 0) {
        $avgScore = round($weightedSum / $totalWeight);
    } else {
        $avgScore = round($simpleSum / $takenCount);
    }
}

// 5. Course Completion Progress
$r = $conn->query("SELECT COUNT(*) AS c FROM lesson_progress WHERE UserID = $studentId AND CompletionStatus = 'Completed'");
$completedCount = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;
$r = $conn->query("SELECT COUNT(*) AS c FROM lesson");
$totalLessons = $r ? ($r->fetch_assoc()['c'] ?? 1) : 1;
$progressPct = round(($completedCount / max(1, $totalLessons)) * 100);

// 6. Consolidate Upcoming Tasks & Ujian
$upcomingDeadlines = [];
$now = time();

// Fetch pending assignments
$res = $conn->query("
    SELECT a.AssignmentID, a.Title, a.DueDate
    FROM assignment a
    LEFT JOIN assignment_submission s ON a.AssignmentID = s.AssignmentID AND s.UserID = $studentId
    WHERE a.Status = 'Diterbitkan' AND s.SubmissionID IS NULL
      AND a.CourseID IN (
          SELECT e.CourseID 
          FROM enrollment e 
          WHERE e.UserID = $studentId AND e.Status = 'active'
      )
    ORDER BY ISNULL(a.DueDate), a.DueDate ASC, a.CreatedDate DESC
    LIMIT 4
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $dueTs = $row['DueDate'] ? strtotime($row['DueDate']) : null;
        $bText = '';
        $bStyle = '';
        if ($dueTs) {
            $diff = $dueTs - $now;
            $days = floor($diff / 86400);
            if ($days < 0) {
                $bText = "Lewat " . abs($days) . " hari";
                $bStyle = "color:#ef4444; background:#fef2f2; border:1px solid #fee2e2;";
            } elseif ($days == 0) {
                $bText = "Hari ini";
                $bStyle = "color:#ea580c; background:#fff7ed; border:1px solid #ffedd5;";
            } else {
                $bText = "Dalam {$days} hari";
                $bStyle = "color:#2563eb; background:#eff6ff; border:1px solid #dbeafe;";
            }
        } else {
            $bText = "Tiada had";
            $bStyle = "color:#475569; background:#f8fafc; border:1px solid #e2e8f0;";
        }
        $upcomingDeadlines[] = [
            'Type' => 'assignment',
            'Title' => $row['Title'],
            'Detail' => $row['DueDate'] ? date('j M Y, h:i A', strtotime($row['DueDate'])) : 'Tiada tarikh akhir',
            'BadgeText' => $bText,
            'BadgeStyle' => $bStyle,
            'Link' => 'assignments.php',
            'Icon' => 'fa-file-signature',
            'Color' => '#f97316'
        ];
    }
}

// Fetch pending active tests
$resTests = $conn->query("
    SELECT t.TestID, t.Title, t.Duration
    FROM test t
    WHERE t.IsActive = 1
    AND t.TestID NOT IN (SELECT TestID FROM test_submission WHERE UserID = $studentId AND Status = 'completed')
    LIMIT 2
");
if ($resTests) {
    while ($row = $resTests->fetch_assoc()) {
        $upcomingDeadlines[] = [
            'Type' => 'test',
            'Title' => '[Ujian] ' . $row['Title'],
            'Detail' => 'Durasi: ' . $row['Duration'] . ' minit',
            'BadgeText' => 'Ujian Aktif',
            'BadgeStyle' => "color:#6366f1; background:#f5f3ff; border:1px solid #e0e7ff;",
            'Link' => 'tests.php',
            'Icon' => 'fa-file-lines',
            'Color' => '#6366f1'
        ];
    }
}

// 7. Fetch active Anagram and Memory games from DB
$dbGames = [];
$resGames = $conn->query("SELECT * FROM game WHERE IsActive=1 ORDER BY GameID");
if ($resGames) {
    while ($row = $resGames->fetch_assoc()) {
        $gid = $row['GameID'];
        // Fetch best score for this student
        $sRes = $conn->query("SELECT MAX(Score) AS best, MAX(MaxScore) AS maxs FROM game_session WHERE UserID=$studentId AND GameID=$gid");
        $sRow = $sRes ? $sRes->fetch_assoc() : null;
        $row['best_score'] = $sRow['best'] ?? null;
        $row['max_score'] = $sRow['maxs'] ?? null;
        $dbGames[] = $row;
    }
}

// 8. Fetch Leaderboard from DB
$leaderboard = [];
$leaderboardQuery = $conn->query("
    SELECT u.Name, SUM(gs.Score) AS TotalScore, COUNT(gs.SessionID) AS GamesPlayed
    FROM game_session gs
    JOIN users u ON gs.UserID = u.UserID
    WHERE u.Role = 'student'
    GROUP BY gs.UserID, u.Name
    ORDER BY TotalScore DESC, GamesPlayed DESC
    LIMIT 5
");
if ($leaderboardQuery && $leaderboardQuery->num_rows > 0) {
    while ($row = $leaderboardQuery->fetch_assoc()) {
        $leaderboard[] = $row;
    }
}
if (empty($leaderboard)) {
    // Fallback if no game sessions are recorded yet
    $fallbackQuery = $conn->query("
        SELECT Name, 0 AS TotalScore, 0 AS GamesPlayed 
        FROM users 
        WHERE Role = 'student' 
        LIMIT 5
    ");
    if ($fallbackQuery) {
        while ($row = $fallbackQuery->fetch_assoc()) {
            $leaderboard[] = $row;
        }
    }
}

// 9. Fetch Official Announcements
$notifications = [];
$notifQuery = $conn->query("
    SELECT n.*, u.Name AS SenderName
    FROM notification n
    LEFT JOIN users u ON n.SenderUserID = u.UserID
    WHERE n.TargetAudience = 'all'
       OR n.TargetAudience = 'student'
       OR (n.TargetAudience = 'user' AND n.TargetUserID = $studentId)
    ORDER BY n.CreatedDate DESC, n.NotificationID DESC
    LIMIT 3
");
if ($notifQuery) {
    while ($notif = $notifQuery->fetch_assoc()) {
        $notifications[] = $notif;
    }
}

// Layout Config for layout_top.php
$role       = 'student';
$pageName   = 'Papan Pemuka Pelajar';
$pageTitle  = 'Hab Pembelajaran Akademik';
$activeMenu = 'Papan Pemuka';
$accentColor= '#2563eb';
$accentGrad = 'linear-gradient(135deg,#1d4ed8,#2563eb)';
$accentRgb  = '37,99,235';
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
   VIBRANT LIGHT UNIVERSITY STUDENT DASHBOARD
   ═══════════════════════════════════════════ */



/* Page background styling overrides to match mockup */
body {
    background-color: #f4f7fa !important;
    background-image: 
        radial-gradient(circle at 10% 15%, rgba(37, 99, 235, 0.04) 0%, transparent 40%),
        radial-gradient(circle at 90% 85%, rgba(139, 92, 246, 0.04) 0%, transparent 40%) !important;
}

.uni-dash {
    display: flex;
    flex-direction: column;
    gap: 20px;
    font-family: 'Inter', sans-serif;
    color: #1e293b;
    padding-bottom: 40px;
}

/* ─── Welcome Banner ───────────────────── */
.uni-banner {
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
    border: 1px solid #bfdbfe;
    border-radius: 16px;
    padding: 24px 28px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: relative;
    overflow: hidden;
    box-shadow: 0 4px 20px rgba(59, 130, 246, 0.04);
}
.uni-banner-content {
    position: relative;
    z-index: 2;
    flex: 1;
}
.uni-banner-title {
    font-size: 24px;
    font-weight: 800;
    color: #1e3a8a;
    margin-bottom: 4px;
    letter-spacing: -0.5px;
}
.uni-banner-sub {
    font-size: 14px;
    color: #2563eb;
    font-weight: 600;
    margin-bottom: 18px;
}
.uni-progress-wrap {
    max-width: 380px;
}
.uni-progress-label {
    display: flex;
    justify-content: space-between;
    font-size: 12px;
    font-weight: 700;
    color: #1e3a8a;
    margin-bottom: 6px;
}
.uni-progress-bar {
    height: 8px;
    background: #dbeafe;
    border-radius: 4px;
    overflow: hidden;
}
.uni-progress-fill {
    height: 100%;
    background: linear-gradient(90deg, #2563eb, #6366f1);
    border-radius: 4px;
    width: <?= $progressPct ?>%;
    transition: width 0.8s ease;
}
.uni-banner-illustration {
    font-size: 84px;
    color: rgba(37, 99, 235, 0.08);
    position: absolute;
    right: 28px;
    bottom: -10px;
    z-index: 1;
}

/* ─── Metric Stat Cards ─────────────────── */
.uni-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}
.uni-card {
    border-radius: 16px;
    padding: 22px 20px;
    display: flex;
    align-items: center;
    gap: 16px;
    transition: transform 0.25s ease, box-shadow 0.25s ease;
    text-decoration: none;
    cursor: pointer;
    border: none;
}
.uni-card:hover {
    transform: translateY(-4px);
}
.uni-card-slate {
    background: linear-gradient(135deg, #475569 0%, #64748b 100%) !important;
    color: #ffffff !important;
    box-shadow: 0 10px 20px -6px rgba(71, 85, 105, 0.3);
}
.uni-card-blue {
    background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%) !important;
    color: #ffffff !important;
    box-shadow: 0 10px 20px -6px rgba(59, 130, 246, 0.3);
}
.uni-card-indigo {
    background: linear-gradient(135deg, #4f46e5 0%, #6366f1 100%) !important;
    color: #ffffff !important;
    box-shadow: 0 10px 20px -6px rgba(79, 70, 229, 0.3);
}
.uni-card-emerald {
    background: linear-gradient(135deg, #059669 0%, #10b981 100%) !important;
    color: #ffffff !important;
    box-shadow: 0 10px 20px -6px rgba(16, 185, 129, 0.3);
}

.uni-card-icon {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
    background: rgba(255, 255, 255, 0.2) !important;
    color: #ffffff !important;
}

.uni-card-info {
    flex: 1;
}
.uni-card-val {
    font-size: 24px;
    font-weight: 800;
    color: #ffffff !important;
    line-height: 1.2;
    margin-bottom: 2px;
}
.uni-card-lbl {
    font-size: 13.5px;
    font-weight: 600;
    color: rgba(255, 255, 255, 0.85) !important;
}

/* ─── Two Column Grid Layout ─────────────── */
.uni-grid {
    display: grid;
    grid-template-columns: 1.6fr 1fr;
    gap: 20px;
}
.uni-section-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.03);
    overflow: hidden;
    margin-bottom: 20px;
}
.uni-section-hdr {
    padding: 16px 20px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #f8fafc;
}
.uni-section-title {
    font-size: 15px;
    font-weight: 800;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 8px;
}
.uni-section-title i {
    color: #2563eb;
}
.uni-section-link {
    font-size: 12.5px;
    font-weight: 700;
    color: #2563eb;
    text-decoration: none;
    transition: color 0.15s;
}
.uni-section-link:hover {
    color: #1d4ed8;
}

/* Deadlines & Deliverables styles */
.uni-deadline-row {
    display: flex;
    align-items: center;
    padding: 14px 20px;
    border-bottom: 1px solid #f8fafc;
    transition: background 0.15s ease;
    text-decoration: none;
    color: inherit;
}
.uni-deadline-row:last-child {
    border-bottom: none;
}
.uni-deadline-row:hover {
    background: #f8fafc;
}
.uni-deadline-icon {
    width: 36px;
    height: 36px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    margin-right: 14px;
    flex-shrink: 0;
}
.uni-deadline-meta {
    flex: 1;
    min-width: 0;
}
.uni-deadline-title {
    font-size: 13.5px;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 3px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.uni-deadline-date {
    font-size: 12px;
    color: #64748b;
    font-weight: 500;
}
.uni-deadline-date i {
    margin-right: 5px;
    opacity: 0.7;
}
.uni-deadline-badge {
    font-size: 11px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 20px;
    margin-left: 12px;
    white-space: nowrap;
}

/* Empty states */
.uni-empty-state {
    text-align: center;
    padding: 32px 20px;
    color: #94a3b8;
}
.uni-empty-state i {
    font-size: 32px;
    margin-bottom: 10px;
    display: block;
    color: #cbd5e1;
}
.uni-empty-title {
    font-size: 13.5px;
    font-weight: 700;
    color: #475569;
    margin-bottom: 2px;
}
.uni-empty-sub {
    font-size: 12px;
    color: #94a3b8;
}

/* Simulation Section Tiles */
.uni-sim-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 14px;
    padding: 20px;
}
.uni-sim-card {
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    background: #ffffff;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    transition: transform 0.2s, box-shadow 0.2s, border-color 0.2s;
    text-decoration: none;
    color: inherit;
    cursor: pointer;
}
.uni-sim-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.04);
    border-color: #cbd5e1;
}
.uni-sim-banner {
    height: 76px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
    position: relative;
}
.uni-sim-body {
    padding: 14px;
    display: flex;
    flex-direction: column;
    flex: 1;
}
.uni-sim-title {
    font-size: 13.5px;
    font-weight: 800;
    color: #0f172a;
    margin-bottom: 4px;
}
.uni-sim-desc {
    font-size: 12px;
    color: #64748b;
    line-height: 1.55;
    margin-bottom: 12px;
    flex: 1;
}
.uni-sim-score {
    font-size: 11px;
    font-weight: 700;
    color: #0d9488;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
    padding: 3px 8px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    align-self: flex-start;
}
.uni-sim-no-score {
    font-size: 11px;
    font-weight: 700;
    color: #64748b;
    background: #f1f5f9;
    border: 1px solid #e2e8f0;
    padding: 3px 8px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    align-self: flex-start;
}
.uni-sim-btn {
    margin-top: 10px;
    text-align: center;
    background: linear-gradient(135deg, #4f46e5 0%, #2563eb 100%);
    color: #ffffff;
    font-size: 12px;
    font-weight: 700;
    padding: 8px;
    border-radius: 6px;
    transition: opacity 0.15s, transform 0.15s;
}
.uni-sim-card:hover .uni-sim-btn {
    opacity: 0.95;
    transform: translateY(-1px);
}

/* Leaderboard rows */
.uni-leader-row {
    display: flex;
    align-items: center;
    padding: 12px 20px;
    border-bottom: 1px solid #f8fafc;
}
.uni-leader-row:last-child {
    border-bottom: none;
}
.uni-leader-rank {
    width: 24px;
    font-size: 14px;
    font-weight: 800;
    color: #94a3b8;
}
.rank-1 { color: #eab308; }
.rank-2 { color: #94a3b8; }
.rank-3 { color: #ca8a04; }
.uni-leader-avatar {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    background: #e0f2fe;
    color: #0369a1;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 700;
    margin-right: 12px;
}
.uni-leader-info {
    flex: 1;
    min-width: 0;
}
.uni-leader-name {
    font-size: 13px;
    font-weight: 700;
    color: #1e293b;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.uni-leader-score {
    font-size: 13px;
    font-weight: 800;
    color: #10b981;
}

/* Mini Calendar */
.uni-cal-month {
    font-size: 13.5px;
    font-weight: 800;
    color: #1e1b4b;
    padding: 14px 20px 0;
}
.uni-cal-grid {
    display: grid;
    grid-template-columns: repeat(7, 1fr);
    gap: 4px;
    text-align: center;
    padding: 10px 16px 14px;
}
.uni-cal-day-name {
    font-size: 10px;
    font-weight: 700;
    color: #94a3b8;
    margin-bottom: 4px;
}
.uni-cal-date {
    width: 28px;
    height: 28px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 600;
    color: #475569;
    border-radius: 50%;
    cursor: default;
    transition: background 0.15s;
    position: relative;
}
.uni-cal-date:hover {
    background: #f1f5f9;
}
.uni-cal-date.today {
    background: #2563eb;
    color: #ffffff;
    font-weight: 700;
    box-shadow: 0 2px 8px rgba(37, 99, 235, 0.3);
}
.uni-cal-date.empty {
    color: #cbd5e1;
}
.uni-cal-date.empty:hover {
    background: transparent;
}

/* Announcements Row */
.uni-notice-row {
    display: flex;
    gap: 12px;
    padding: 14px 20px;
    border-bottom: 1px solid #f8fafc;
    text-decoration: none;
    color: inherit;
}
.uni-notice-row:last-child {
    border-bottom: none;
}
.uni-notice-icon {
    width: 36px;
    height: 36px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    flex-shrink: 0;
}
.uni-notice-info {
    flex: 1;
    min-width: 0;
}
.uni-notice-title {
    font-size: 13px;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 2px;
}
.uni-notice-desc {
    font-size: 12px;
    color: #64748b;
    line-height: 1.5;
    margin-bottom: 4px;
}
.uni-notice-date {
    font-size: 11px;
    font-weight: 600;
    color: #2563eb;
    display: flex;
    justify-content: space-between;
}

/* Progress Circle on Cards */
.uni-card-progress {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.uni-card-progress-inner {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    font-weight: 800;
    color: #ffffff;
}
.slate-inner-bg { background: #64748b; }
.blue-inner-bg { background: #3b82f6; }
.teal-inner-bg { background: #10b981; }

/* Responsive */
@media (max-width: 1024px) {
    .uni-stats-grid { grid-template-columns: repeat(2, 1fr); }
    .uni-grid { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
    .uni-stats-grid { grid-template-columns: 1fr; }
    .uni-sim-grid { grid-template-columns: 1fr; }
    .uni-banner { flex-direction: column; align-items: flex-start; gap: 14px; }
    .uni-banner-illustration { display: none; }
}
</style>

<div class="uni-dash">
    
    <!-- ═══ WELCOME BANNER ═══ -->
    <div class="uni-banner">
        <div class="uni-banner-content">
            <div class="uni-banner-title">Selamat Datang Kembali, <?= htmlspecialchars(explode(' ', $_SESSION['user_name'] ?? 'Pelajar')[0]) ?>! 👋</div>
            <div class="uni-banner-sub">Hab Pembelajaran Pengajian Am Tinggi</div>
            
            <div class="uni-progress-wrap">
                <div class="uni-progress-label">
                    <span>Kemajuan Sukatan Pelajaran</span>
                    <span><?= $progressPct ?>% Selesai</span>
                </div>
                <div class="uni-progress-bar">
                    <div class="uni-progress-fill"></div>
                </div>
            </div>
        </div>
        <div class="uni-banner-illustration">
            <i class="fas fa-graduation-cap"></i>
        </div>
    </div>

    <!-- ═══ STAT CARDS ═══ -->
    <div class="uni-stats-grid">
        <!-- Card 1: Enrolled Courses -->
        <a href="notes.php" class="uni-card uni-card-slate">
            <div class="uni-card-icon icon-blue"><i class="fas fa-book-bookmark"></i></div>
            <div class="uni-card-info">
                <div class="uni-card-val"><?= $enrolledCount ?></div>
                <div class="uni-card-lbl">Kursus Berdaftar</div>
            </div>
            <!-- Progress Circle -->
            <div class="uni-card-progress" style="background: conic-gradient(rgba(255, 255, 255, 0.9) 0% <?= $progressPct ?>%, rgba(255, 255, 255, 0.25) <?= $progressPct ?>% 100%)">
                <div class="uni-card-progress-inner slate-inner-bg"><?= $progressPct ?>%</div>
            </div>
        </a>

        <!-- Card 2: Pending Assignments -->
        <a href="assignments.php" class="uni-card uni-card-blue">
            <div class="uni-card-icon icon-orange"><i class="fas fa-hourglass-half"></i></div>
            <div class="uni-card-info">
                <div class="uni-card-val"><?= $pendingAssignmentsCount ?></div>
                <div class="uni-card-lbl">Tugasan Menunggu</div>
            </div>
        </a>

        <!-- Card 3: Upcoming Tests -->
        <a href="tests.php" class="uni-card uni-card-indigo">
            <div class="uni-card-icon icon-indigo"><i class="fas fa-file-pen"></i></div>
            <div class="uni-card-info">
                <div class="uni-card-val"><?= $upcomingTestsCount ?></div>
                <div class="uni-card-lbl">Penilaian & Ujian</div>
            </div>
        </a>

        <!-- Card 4: Average Score -->
        <a href="grades.php" class="uni-card uni-card-emerald">
            <div class="uni-card-icon icon-teal"><i class="fas fa-award"></i></div>
            <div class="uni-card-info">
                <div class="uni-card-val"><?= $avgScore ?>%</div>
                <div class="uni-card-lbl">Purata Markah</div>
            </div>
            <!-- Progress Circle -->
            <div class="uni-card-progress" style="background: conic-gradient(rgba(255, 255, 255, 0.9) 0% <?= $avgScore ?>%, rgba(255, 255, 255, 0.25) <?= $avgScore ?>% 100%)">
                <div class="uni-card-progress-inner teal-inner-bg"><?= $avgScore ?>%</div>
            </div>
        </a>
    </div>

    <!-- ═══ TWO COLUMN GRID ═══ -->
    <div class="uni-grid">
        
        <!-- LEFT PANEL: Deadlines & Interactive Activities -->
        <div>
            <!-- Deadlines & Tasks -->
            <div class="uni-section-card">
                <div class="uni-section-hdr">
                    <div class="uni-section-title">
                        <i class="fas fa-calendar-check"></i>
                        <span>Jadual & Tarikh Akhir Akademik</span>
                    </div>
                    <a href="assignments.php" class="uni-section-link">Semua Tugasan →</a>
                </div>
                
                <?php if (!empty($upcomingDeadlines)): ?>
                    <?php foreach ($upcomingDeadlines as $task): 
                        $ic = $task['Type'] === 'assignment' ? 'icon-orange' : 'icon-indigo';
                    ?>
                        <a href="<?= $task['Link'] ?>" class="uni-deadline-row">
                            <div class="uni-deadline-icon <?= $ic ?>">
                                <i class="fas <?= $task['Icon'] ?>"></i>
                            </div>
                            <div class="uni-deadline-meta">
                                <div class="uni-deadline-title"><?= htmlspecialchars($task['Title']) ?></div>
                                <div class="uni-deadline-date"><i class="far fa-clock"></i><?= $task['Detail'] ?></div>
                            </div>
                            <span class="uni-deadline-badge" style="<?= $task['BadgeStyle'] ?>"><?= $task['BadgeText'] ?></span>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="uni-empty-state">
                        <i class="fas fa-check-circle"></i>
                        <div class="uni-empty-title">Tiada Tugasan Tertangguh</div>
                        <div class="uni-empty-sub">Semua tugasan dan ujian telah diselesaikan. Kekalkan prestasi! 🎉</div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Interactive Simulations & Reinforcement Section -->
            <div class="uni-section-card">
                <div class="uni-section-hdr">
                    <div class="uni-section-title">
                        <i class="fas fa-gamepad"></i>
                        <span>Simulasi Interaktif & Pengukuhan</span>
                    </div>
                    <a href="games.php" class="uni-section-link">Semua Aktiviti →</a>
                </div>
                <div class="uni-sim-grid">
                    <!-- Dynamic games list from DB -->
                    <?php foreach ($dbGames as $g): 
                        $gLink = 'games.php';
                        $bannerImg = '';
                        $btnText = 'Mula Aktiviti';
                        $badgeText = 'Belum Cuba';
                        
                        if ($g['GameID'] == 997) {
                            $gLink = 'detective_evidence.php';
                            $bannerImg = 'coin_banner.png';
                            $btnText = 'Mula Siasatan';
                            $badgeText = 'Sejarah';
                        } elseif ($g['GameID'] == 998) {
                            $gLink = 'constitution_defender.php';
                            $bannerImg = 'gavel_banner.png';
                            $btnText = 'Pertahankan';
                            $badgeText = 'Perlembagaan';
                        } elseif ($g['GameID'] == 999) {
                            $gLink = 'bill_architect.php';
                            $bannerImg = 'memory_banner.png';
                            $btnText = 'Mula Menggubal';
                            $badgeText = 'Undang-Undang';
                        } elseif ($g['GameType'] === 'speedquiz' || $g['GameID'] == 1) {
                            $gLink = 'bantah.php';
                            $bannerImg = 'gavel_banner.png';
                            $btnText = 'Sertai Perdebatan';
                            $badgeText = 'Aktiviti Simulasi';
                        } elseif ($g['GameType'] === 'wordmatch' || $g['GameID'] == 4) {
                            $gLink = 'millionaire.php';
                            $bannerImg = 'coin_banner.png';
                            $btnText = 'Mula Simulasi';
                            $badgeText = 'Modul Pengukuhan';
                        } elseif ($g['GameType'] === 'anagram' || $g['GameID'] == 2) {
                            $gLink = 'susun_huruf.php?gid=' . $g['GameID'];
                            $bannerImg = 'anagram_banner.png';
                            $btnText = 'Mulakan Susun';
                            $badgeText = 'Penyusun Kata';
                        } elseif ($g['GameType'] === 'memory' || $g['GameID'] == 3) {
                            $gLink = 'padanan_memori.php?gid=' . $g['GameID'];
                            $bannerImg = 'memory_banner.png';
                            $btnText = 'Mulakan Padanan';
                            $badgeText = 'Padanan Memori';
                        }
                    ?>
                        <a href="<?= $gLink ?>" class="uni-sim-card">
                            <div class="uni-sim-banner" style="background-image: url('<?= $bannerImg ?>'); background-size: cover; background-position: center;">
                            </div>
                            <div class="uni-sim-body">
                                <div class="uni-sim-title"><?= htmlspecialchars($g['GameTitle']) ?></div>
                                <div class="uni-sim-desc"><?= htmlspecialchars($g['Description']) ?></div>
                                <?php if ($g['best_score'] !== null): ?>
                                    <div class="uni-sim-score">
                                        <i class="fas fa-circle-check"></i> Terbaik: <?= $g['best_score'] ?>/<?= $g['max_score'] ?>
                                    </div>
                                <?php else: ?>
                                    <div class="uni-sim-no-score">
                                        <i class="far fa-circle"></i> <?= $badgeText ?>
                                    </div>
                                <?php endif; ?>
                                <div class="uni-sim-btn"><?= $btnText ?></div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- RIGHT PANEL: Calendar, Leaderboard, & Notices -->
        <div>
            <!-- Calendar Widget -->
            <div class="uni-section-card">
                <div class="uni-section-hdr">
                    <div class="uni-section-title">
                        <i class="fas fa-calendar-days"></i>
                        <span>Kalendar Akademik</span>
                    </div>
                </div>
                <?php
                $c_month = date('m'); $c_year = date('Y');
                $firstDay = mktime(0,0,0,$c_month,1,$c_year);
                $numDays = date('t',$firstDay);
                $dow = date('w',$firstDay);
                $dow = ($dow == 0) ? 6 : $dow - 1;
                $today = (int)date('j');
                $malayMonths = ['January'=>'Januari','February'=>'Februari','March'=>'Mac','April'=>'April','May'=>'Mei','June'=>'Jun','July'=>'Julai','August'=>'Ogos','September'=>'September','October'=>'Oktober','November'=>'November','December'=>'Disember'];
                $mName = $malayMonths[date('F',$firstDay)] ?? date('F',$firstDay);
                ?>
                <div class="uni-cal-month"><?= $mName ?> <?= $c_year ?></div>
                <div class="uni-cal-grid">
                    <div class="uni-cal-day-name">Isn</div><div class="uni-cal-day-name">Sel</div><div class="uni-cal-day-name">Rab</div>
                    <div class="uni-cal-day-name">Kha</div><div class="uni-cal-day-name">Jum</div><div class="uni-cal-day-name">Sab</div><div class="uni-cal-day-name">Aha</div>
                    <?php
                    if ($dow > 0) {
                        $prev = date('t', mktime(0,0,0,$c_month-1,1,$c_year));
                        for($x = $dow-1; $x >= 0; $x--) echo '<div class="uni-cal-date empty">'.($prev-$x).'</div>';
                    }
                    for($d = 1; $d <= $numDays; $d++) {
                        $cls = ($d == $today) ? 'uni-cal-date today' : 'uni-cal-date';
                        echo '<div class="'.$cls.'">'.$d.'</div>';
                    }
                    $totalSlots = $dow + $numDays;
                    $rows = ceil($totalSlots / 7) * 7;
                    for($x = 1; $x <= $rows - $totalSlots; $x++) echo '<div class="uni-cal-date empty">'.$x.'</div>';
                    ?>
                </div>
            </div>

            <!-- Leaderboard Widget -->
            <div class="uni-section-card">
                <div class="uni-section-hdr">
                    <div class="uni-section-title">
                        <i class="fas fa-ranking-star"></i>
                        <span>Papan Pendahulu Akademik</span>
                    </div>
                </div>
                <div style="padding: 8px 0;">
                    <?php foreach ($leaderboard as $idx => $student): 
                        $rank = $idx + 1;
                        $rankClass = 'rank-' . $rank;
                        $init = strtoupper(substr($student['Name'], 0, 2));
                    ?>
                        <div class="uni-leader-row">
                            <div class="uni-leader-rank <?= $rankClass ?>"><?= $rank ?></div>
                            <div class="uni-leader-avatar"><?= $init ?></div>
                            <div class="uni-leader-info">
                                <div class="uni-leader-name"><?= htmlspecialchars($student['Name']) ?></div>
                            </div>
                            <div class="uni-leader-score"><?= number_format($student['TotalScore']) ?> Pts</div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Announcements Widget -->
            <div class="uni-section-card">
                <div class="uni-section-hdr">
                    <div class="uni-section-title">
                        <i class="fas fa-bullhorn"></i>
                        <span>Pengumuman Terkini</span>
                    </div>
                </div>
                
                <?php if (!empty($notifications)): ?>
                    <?php foreach ($notifications as $notif): 
                        $iconClass = 'fa-bullhorn';
                        $iconStyle = 'background:#eff6ff; color:#3b82f6;';
                        $redirection = '';
                        if ($notif['Type'] === 'assignment') {
                            $iconClass = 'fa-tasks';
                            $iconStyle = 'background:#fff7ed; color:#f97316;';
                            $redirection = 'assignments.php';
                        } elseif ($notif['Type'] === 'exam') {
                            $iconClass = 'fa-file-signature';
                            $iconStyle = 'background:#fef2f2; color:#ef4444;';
                            $redirection = 'tests.php';
                        }
                    ?>
                        <div class="uni-notice-row" style="cursor: pointer;" onclick="markNotifAsRead(<?= $notif['NotificationID'] ?>, null, '<?= $redirection ?>')">
                            <div class="uni-notice-icon" style="<?= $iconStyle ?>">
                                <i class="fas <?= $iconClass ?>"></i>
                            </div>
                            <div class="uni-notice-info">
                                <div class="uni-notice-title"><?= htmlspecialchars($notif['Title']) ?></div>
                                <div class="uni-notice-desc"><?= htmlspecialchars($notif['Message']) ?></div>
                                <div class="uni-notice-date">
                                    <span><?= htmlspecialchars($notif['SenderName'] ?? 'Sistem') ?></span>
                                    <span><?= date('j M Y, H:i', strtotime($notif['CreatedDate'])) ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="padding: 24px; text-align: center; color: #94a3b8; font-size: 13px;">
                        <i class="far fa-bell-slash" style="font-size: 24px; margin-bottom: 8px; display: block; color: #cbd5e1;"></i>
                        Tiada pengumuman rasmi terkini
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<?php include '../includes/layout_bottom.php'; ?>