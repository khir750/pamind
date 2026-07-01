<?php
session_start();
require_once '../auth/db.php';

// Auth guard
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor');
    exit;
}

$instructorId = $_SESSION['user_id'];

// -- Stats ----------------------------------------------
$stats = [];

// 1. Total Students enrolled in this instructor's courses
$r = $conn->query("SELECT COUNT(DISTINCT e.UserID) AS c FROM enrollment e JOIN course c ON e.CourseID = c.CourseID WHERE c.InstructorUserID = $instructorId");
$stats['total_students'] = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// 2. Learning Materials (only from this instructor's lessons) + Bank Questions
$r = $conn->query("SELECT (SELECT COUNT(*) FROM lesson_material lm JOIN lesson l ON lm.LessonID = l.LessonID WHERE l.InstructorUserID = $instructorId) + (SELECT COUNT(*) FROM question) AS c");
$stats['learning_materials'] = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// 3. Pending Grading Assignment Submissions
$r = $conn->query("
    SELECT COUNT(s.SubmissionID) AS c 
    FROM assignment_submission s
    JOIN assignment a ON s.AssignmentID = a.AssignmentID
    WHERE a.InstructorUserID = $instructorId AND (s.Grade IS NULL OR s.Grade = '')
");
$stats['pending_grading'] = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// 4. Average Test Score (only for students enrolled in this instructor's courses)
$r = $conn->query("
    SELECT AVG(ts.Percentage) AS avg_score 
    FROM test_submission ts
    JOIN enrollment e ON ts.UserID = e.UserID
    JOIN course c ON e.CourseID = c.CourseID
    WHERE ts.Status = 'completed' AND c.InstructorUserID = $instructorId
");
$stats['average_progress'] = round($r ? ($r->fetch_assoc()['avg_score'] ?? 0) : 0, 1);

// 5. Active Tests
$r = $conn->query("SELECT COUNT(*) AS c FROM test WHERE IsActive = 1");
$stats['active_tests'] = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// 6. Discussion Topics
$r = $conn->query("SELECT COUNT(*) AS c FROM discussion_topic");
$stats['discussion_topics'] = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// Recent Student Activities (only students enrolled in this instructor's courses)
$recentActivities = [];
$r = $conn->query("
    SELECT al.ActivityType, al.ActivityDateTime, u.Name
    FROM activity_log al
    JOIN users u ON al.UserID = u.UserID
    JOIN enrollment e ON u.UserID = e.UserID
    JOIN course c ON e.CourseID = c.CourseID
    WHERE u.Role = 'student' AND c.InstructorUserID = $instructorId
    ORDER BY al.ActivityDateTime DESC
    LIMIT 5
");
if ($r) while ($row = $r->fetch_assoc()) $recentActivities[] = $row;



// -- Recent test results (only students enrolled in this instructor's courses) ----
$testResults = [];
$res = $conn->query("
    SELECT u.Name AS StudentName, t.Title AS TestTitle, ts.EarnedPoints AS FinalScore, ts.TotalPoints AS MaxScore, ts.FinishedAt AS AttemptDate
    FROM test_submission ts
    JOIN test t ON ts.TestID = t.TestID
    JOIN users u ON ts.UserID = u.UserID
    JOIN enrollment e ON u.UserID = e.UserID
    JOIN course c ON e.CourseID = c.CourseID
    WHERE ts.Status = 'completed' AND c.InstructorUserID = $instructorId
    ORDER BY ts.FinishedAt DESC LIMIT 5
");
if ($res) while ($row = $res->fetch_assoc()) $testResults[] = $row;

// -- Upcoming Task (Ungraded assignments) ------------------
$upcomingTask = null;
$ungradedQuery = $conn->query("
    SELECT a.AssignmentID, a.Title, 
           COUNT(s.SubmissionID) as TotalSubs,
           SUM(CASE WHEN s.Grade IS NULL OR s.Grade = '' THEN 1 ELSE 0 END) as UngradedSubs
    FROM assignment a
    LEFT JOIN assignment_submission s ON a.AssignmentID = s.AssignmentID
    WHERE a.InstructorUserID = $instructorId AND a.Status = 'Diterbitkan'
    GROUP BY a.AssignmentID
    HAVING TotalSubs > 0
    ORDER BY UngradedSubs DESC, a.DueDate ASC
    LIMIT 1
");
if ($ungradedQuery) $upcomingTask = $ungradedQuery->fetch_assoc();

// Layout config
$role       = 'instructor';
$pageName   = 'Papan Pemuka';
$pageTitle  = 'Hab Pengurusan Pengajar';
$activeMenu = 'Papan Pemuka';
$accentColor= '#1e293b';
$accentGrad = 'linear-gradient(135deg,#1e293b,#334155)';
$accentRgb  = '30,41,59';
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
    'Bilik Darjah' => [
        ['label'=>'Urus Ujian',  'icon'=>'fas fa-clipboard-question', 'href'=>'tests.php'],
        ['label'=>'Permainan',        'icon'=>'fas fa-gamepad',          'href'=>'games.php'],
        ['label'=>'Laporan Pelajar','icon'=>'fas fa-file-pdf',       'href'=>'reports.php'],
    ],
];

include '../includes/layout_top.php';
?>

<style>
/* ═══════════════════════════════════════════
   PREMIUM INSTRUCTOR DASHBOARD REDESIGN
   ═══════════════════════════════════════════ */
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap');



body {
    background-color: #f8fafc !important;
    background-image: 
        radial-gradient(circle at 10% 15%, rgba(15, 23, 42, 0.03) 0%, transparent 40%),
        radial-gradient(circle at 90% 85%, rgba(217, 119, 6, 0.02) 0%, transparent 40%) !important;
    font-family: 'Inter', sans-serif !important;
}

.uni-dash {
    display: flex;
    flex-direction: column;
    gap: 20px;
    color: #1e293b;
    padding-bottom: 40px;
}

/* 1. TOP STATUS BAR */
.top-status-bar {
    background: #ffffff;
    border-radius: 16px;
    padding: 10px 20px;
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
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(30, 41, 59, 0.08);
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
    font-weight: 550;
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
    padding: 6px 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 140px;
}
.stat-tag-icon {
    font-size: 18px;
    color: #d97706;
}
.stat-inner {
    display: flex;
    flex-direction: column;
}
.stat-value {
    font-size: 13.5px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}
.stat-label {
    font-size: 10px;
    color: #64748b;
    font-weight: 600;
}
.btn-announcement {
    background: linear-gradient(135deg, #d97706 0%, #1e293b 100%);
    color: #ffffff;
    border: none;
    border-radius: 14px;
    padding: 8px 16px;
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    box-shadow: 0 4px 10px rgba(217, 119, 6, 0.25);
    transition: transform 0.2s ease, opacity 0.2s ease;
}
.btn-announcement:hover {
    transform: translateY(-2px);
    opacity: 0.95;
}

/* 2. COMPACT HERO BANNER (Charcoal/Gold Theme) */
.uni-banner {
    background: linear-gradient(135deg, #f8fafc 0%, #fef3c7 100%);
    border: 1px solid #fde68a;
    border-radius: 16px;
    padding: 22px 28px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: relative;
    overflow: hidden;
    box-shadow: 0 4px 20px rgba(30, 41, 59, 0.03);
}
.uni-banner-content {
    position: relative;
    z-index: 2;
    flex: 1;
}
.uni-banner-date {
    font-size: 11px;
    font-weight: 750;
    color: #d97706;
    margin-bottom: 4px;
    text-transform: uppercase;
    letter-spacing: 0.8px;
}
.uni-banner-title {
    font-size: 24px;
    font-weight: 800;
    color: #1a202c;
    margin-bottom: 4px;
    letter-spacing: -0.5px;
}
.uni-banner-sub {
    font-size: 13.5px;
    color: #475569;
    font-weight: 500;
    line-height: 1.4;
}
.uni-banner-illustration {
    font-size: 80px;
    color: rgba(217, 119, 6, 0.08);
    position: absolute;
    right: 28px;
    bottom: -12px;
    z-index: 1;
}

/* 3. METRIC STAT CARDS ("Academic Authority" Charcoal/Gold Palette) */
.uni-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}
.uni-card {
    border-radius: 16px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 16px;
    transition: transform 0.25s ease, box-shadow 0.25s ease;
    text-decoration: none;
    border: none;
}
.uni-card:hover {
    transform: translateY(-4px);
}
.uni-card-charcoal {
    background: linear-gradient(135deg, #1e293b 0%, #475569 100%) !important;
    color: #ffffff !important;
    box-shadow: 0 10px 20px -6px rgba(30, 41, 59, 0.25);
}
.uni-card-gold {
    background: linear-gradient(135deg, #854d0e 0%, #eab308 100%) !important;
    color: #ffffff !important;
    box-shadow: 0 10px 20px -6px rgba(133, 77, 14, 0.25);
}
.uni-card-bronze {
    background: linear-gradient(135deg, #7c2d12 0%, #f97316 100%) !important;
    color: #ffffff !important;
    box-shadow: 0 10px 20px -6px rgba(124, 45, 18, 0.25);
}
.uni-card-brass {
    background: linear-gradient(135deg, #451a03 0%, #d97706 100%) !important;
    color: #ffffff !important;
    box-shadow: 0 10px 20px -6px rgba(69, 26, 3, 0.25);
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
.slate-inner-bg { background: #1e293b; }
.blue-inner-bg { background: #854d0e; }
.teal-inner-bg { background: #451a03; }

/* Override Calendar Active Date styling to match Charcoal theme */
.cal-date.active {
    background: #1e293b !important;
    color: #ffffff !important;
    box-shadow: 0 4px 10px rgba(30, 41, 59, 0.3) !important;
}

/* 4. TWO-COLUMN GRID */
.uni-grid {
    display: grid;
    grid-template-columns: 1.6fr 1fr;
    gap: 20px;
}
.uni-section-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02);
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
    color: #d97706;
}
.uni-section-link {
    font-size: 12.5px;
    font-weight: 700;
    color: #d97706;
    text-decoration: none;
    transition: color 0.15s;
}
.uni-section-link:hover {
    color: #b45309;
}

/* Feed lists */
.uni-leader-row {
    display: flex;
    align-items: center;
}
.uni-leader-avatar {
    margin-right: 12px;
}
.uni-leader-info {
    flex: 1;
    min-width: 0;
}
.uni-leader-name {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Notice items */
.notice-item {
    transition: background 0.15s ease;
}
.notice-item:hover {
    background: #f8fafc;
}

/* Responsive Layout */
@media (max-width: 1024px) {
    .uni-stats-grid { grid-template-columns: repeat(2, 1fr); }
    .uni-grid { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
    .uni-stats-grid { grid-template-columns: 1fr; }
    .top-status-bar { flex-direction: column; align-items: flex-start; gap: 14px; }
    .status-right { flex-wrap: wrap; width: 100%; }
    .uni-banner { flex-direction: column; align-items: flex-start; gap: 14px; }
    .uni-banner-illustration { display: none; }
}
</style>

<div class="uni-dash">

    <!-- 1. Top status bar -->
    <div class="top-status-bar">
        <div class="status-left">
            <div class="status-icon-badge">💼</div>
            <div class="status-left-info">
                <h3>Hab Pengurusan Pengajar</h3>
                <p>Urus bahan pembelajaran, semak tugasan, dan pantau prestasi akademik pelajar</p>
            </div>
        </div>
        <div class="status-right">
            <div class="status-stat-card">
                <i class="fas fa-file-signature stat-tag-icon"></i>
                <div class="stat-inner">
                    <span class="stat-value"><?= $stats['active_tests'] ?> Aktif</span>
                    <span class="stat-label">Ujian Peperiksaan</span>
                </div>
            </div>
            <div class="status-stat-card">
                <i class="fas fa-comments stat-tag-icon" style="color: #10b981;"></i>
                <div class="stat-inner">
                    <span class="stat-value"><?= $stats['discussion_topics'] ?> Topik</span>
                    <span class="stat-label">Sesi Forum</span>
                </div>
            </div>
            <button class="btn-announcement" onclick="window.location='notifications.php'">
                <i class="fas fa-bullhorn"></i>
                Siar Pengumuman
            </button>
        </div>
    </div>

    <!-- 2. Hero Welcome Banner (Lavender Theme) -->
    <div class="uni-banner">
        <div class="uni-banner-content">
            <div class="uni-banner-date"><?= date('l, j F Y') ?></div>
            <div class="uni-banner-title">Selamat pagi, <?= htmlspecialchars(explode(' ', $_SESSION['user_name'] ?? 'Pengajar')[0]) ?>! 👋</div>
            <div class="uni-banner-sub">Pusat kawalan akademik anda. Kekalkan kualiti pengajaran dan pantau penglibatan pelajar secara proaktif.</div>
        </div>
        <div class="uni-banner-illustration">
            <i class="fas fa-graduation-cap" style="color: #7c3aed; opacity: 0.15;"></i>
        </div>
    </div>

    <!-- 3. Metric Stat Cards -->
    <div class="uni-stats-grid">
        <!-- Card 1: Charcoal (Total Students) -->
        <a href="reports.php" class="uni-card uni-card-charcoal">
            <div class="uni-card-icon"><i class="fas fa-users"></i></div>
            <div class="uni-card-info">
                <div class="uni-card-val"><?= $stats['total_students'] ?></div>
                <div class="uni-card-lbl">Jumlah Pelajar</div>
            </div>
        </a>

        <!-- Card 2: Gold (Materials + Questions) -->
        <a href="notes.php" class="uni-card uni-card-gold">
            <div class="uni-card-icon"><i class="fas fa-book-open"></i></div>
            <div class="uni-card-info">
                <div class="uni-card-val"><?= $stats['learning_materials'] ?></div>
                <div class="uni-card-lbl">Bahan & Soalan</div>
            </div>
        </a>

        <!-- Card 3: Bronze (Ungraded Submissions) -->
        <a href="assignments.php" class="uni-card uni-card-bronze">
            <div class="uni-card-icon"><i class="fas fa-file-invoice"></i></div>
            <div class="uni-card-info">
                <div class="uni-card-val"><?= $stats['pending_grading'] ?></div>
                <div class="uni-card-lbl">Semakan Tertunda</div>
            </div>
        </a>

        <!-- Card 4: Brass (Average Test Score) -->
        <a href="reports.php" class="uni-card uni-card-brass">
            <div class="uni-card-icon"><i class="fas fa-chart-line"></i></div>
            <div class="uni-card-info">
                <div class="uni-card-val"><?= $stats['average_progress'] ?>%</div>
                <div class="uni-card-lbl">Purata Markah</div>
            </div>
            <!-- Progress Circle -->
            <div class="uni-card-progress" style="background: conic-gradient(rgba(255, 255, 255, 0.9) 0% <?= $stats['average_progress'] ?>%, rgba(255, 255, 255, 0.25) <?= $stats['average_progress'] ?>% 100%)">
                <div class="uni-card-progress-inner teal-inner-bg"><?= $stats['average_progress'] ?>%</div>
            </div>
        </a>
    </div>

    <!-- 4. Two-Column Dashboard Grid -->
    <div class="uni-grid">

        <!-- LEFT COLUMN: Tasks, Lessons, and Performance Table -->
        <div>
            <!-- Pending Grading / Urgent Task -->
            <div class="uni-section-card">
                <div class="uni-section-hdr">
                    <div class="uni-section-title">
                        <i class="fas fa-triangle-exclamation" style="color: #ef4444;"></i>
                        <span>Tugasan Menunggu Semakan</span>
                    </div>
                    <a href="assignments.php" class="uni-section-link">Semua Tugasan →</a>
                </div>
                <div style="padding: 20px; display: flex; gap: 20px; align-items: center;">
                    <div style="width: 72px; height: 72px; background: #fee2e2; border: 1.5px solid #fecaca; border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 32px; color: #ef4444; flex-shrink: 0;"><i class="fas fa-file-signature"></i></div>
                    <div style="flex: 1;">
                        <?php if ($upcomingTask): 
                            $total = (int)$upcomingTask['TotalSubs'];
                            $ungraded = (int)$upcomingTask['UngradedSubs'];
                            $graded = $total - $ungraded;
                            $progPercent = $total > 0 ? round(($graded / $total) * 100) : 0;
                        ?>
                            <div style="font-size: 15.5px; font-weight: 850; color: #1e293b; margin-bottom: 4px;"><?= htmlspecialchars($upcomingTask['Title']) ?></div>
                            <?php if ($ungraded > 0): ?>
                                <span style="font-size: 11px; font-weight: 700; color: #dc2626; background: #fee2e2; border: 1.5px solid #fecaca; padding: 3px 10px; border-radius: 20px; display: inline-block; margin-bottom: 12px;"><i class="fas fa-circle-exclamation"></i> Menunggu <?= $ungraded ?> Semakan</span>
                            <?php else: ?>
                                <span style="font-size: 11px; font-weight: 700; color: #15803d; background: #dcfce7; border: 1.5px solid #bbf7d0; padding: 3px 10px; border-radius: 20px; display: inline-block; margin-bottom: 12px;"><i class="fas fa-circle-check"></i> Selesai Disemak</span>
                            <?php endif; ?>
                            
                            <div style="display: flex; justify-content: space-between; font-size: 11.5px; font-weight: 700; color: #64748b; margin-bottom: 6px;">
                                <span>Kemajuan Semakan</span>
                                <span><?= $progPercent ?>% (<?= $graded ?>/<?= $total ?>)</span>
                            </div>
                            <div style="height: 6px; background: #f1f5f9; border-radius: 10px; overflow: hidden; margin-bottom: 14px;">
                                <div style="height: 100%; width: <?= $progPercent ?>%; background: linear-gradient(90deg, #1e293b, #d97706); border-radius: 10px; transition: width 0.5s ease;"></div>
                            </div>
                            <a href="assignments.php?id=<?= $upcomingTask['AssignmentID'] ?>" style="display: inline-flex; align-items: center; gap: 8px; background: linear-gradient(135deg, #1e293b 0%, #d97706 100%); color: #ffffff; font-weight: 800; font-size: 12.5px; padding: 8px 16px; border-radius: 10px; text-decoration: none; box-shadow: 0 4px 10px rgba(30, 41, 59, 0.15); transition: transform 0.2s;"><i class="fas fa-pen-to-square"></i> Mulakan Penilaian</a>
                        <?php else: ?>
                            <div style="font-size: 15px; font-weight: 800; color: #1e293b; margin-bottom: 4px;">Tiada Tugasan Menunggu</div>
                            <span style="font-size: 11px; font-weight: 700; color: #15803d; background: #dcfce7; border: 1.5px solid #bbf7d0; padding: 3px 10px; border-radius: 20px; display: inline-block; margin-bottom: 12px;"><i class="fas fa-circle-check"></i> Semua tugasan telah disemak</span>
                            <div style="display: flex; justify-content: space-between; font-size: 11.5px; font-weight: 700; color: #64748b; margin-bottom: 6px;">
                                <span>Kemajuan Semakan</span>
                                <span>100%</span>
                            </div>
                            <div style="height: 6px; background: #f1f5f9; border-radius: 10px; overflow: hidden; margin-bottom: 14px;">
                                <div style="height: 100%; width: 100%; background: #10b981; border-radius: 10px;"></div>
                            </div>
                            <a href="assignments.php" style="display: inline-flex; align-items: center; gap: 8px; background: #f1f5f9; color: #334155; font-weight: 800; font-size: 12.5px; padding: 8px 16px; border-radius: 10px; text-decoration: none; border: 1px solid #cbd5e1;"><i class="fas fa-tasks"></i> Urus Tugasan</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Recent Test Results Table -->
            <div class="uni-section-card">
                <div class="uni-section-hdr">
                    <div class="uni-section-title">
                        <i class="fas fa-square-poll-vertical"></i>
                        <span>Laporan Ringkas Prestasi Ujian Terkini</span>
                    </div>
                    <a href="reports.php" class="uni-section-link">Urus Laporan →</a>
                </div>
                <div style="overflow-x: auto; padding: 10px 0;">
                    <table style="width: 100%; border-collapse: collapse; text-align: left;">
                        <thead>
                            <tr style="background: #f8fafc; border-bottom: 1.5px solid #e2e8f0;">
                                <th style="padding: 10px 16px; font-size: 10.5px; font-weight: 700; color: #64748b; text-transform: uppercase;">Pelajar</th>
                                <th style="padding: 10px 16px; font-size: 10.5px; font-weight: 700; color: #64748b; text-transform: uppercase;">Ujian</th>
                                <th style="padding: 10px 16px; font-size: 10.5px; font-weight: 700; color: #64748b; text-transform: uppercase;">Keputusan</th>
                                <th style="padding: 10px 16px; font-size: 10.5px; font-weight: 700; color: #64748b; text-transform: uppercase; text-align: right;">Tarikh</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($testResults)): ?>
                                <?php foreach ($testResults as $res): 
                                    $pct = $res['MaxScore'] > 0 ? round(($res['FinalScore'] / $res['MaxScore']) * 100) : 0;
                                    $c = $pct >= 50 ? '#059669' : '#dc2626';
                                    $b = $pct >= 50 ? '#dcfce7' : '#fee2e2';
                                ?>
                                    <tr style="border-bottom: 1px solid #edf2f7;">
                                        <td style="padding: 12px 16px; font-size: 13px; font-weight: 700; color: #1e293b;"><?= htmlspecialchars($res['StudentName']) ?></td>
                                        <td style="padding: 12px 16px; font-size: 12.5px; color: #475569;"><?= htmlspecialchars($res['TestTitle']) ?></td>
                                        <td style="padding: 12px 16px; font-size: 12.5px; font-weight: 700;">
                                            <span style="color: <?= $c ?>; background: <?= $b ?>; padding: 3px 8px; border-radius: 6px;"><?= $res['FinalScore'] ?>/<?= $res['MaxScore'] ?> (<?= $pct ?>%)</span>
                                        </td>
                                        <td style="padding: 12px 16px; font-size: 12px; color: #94a3b8; text-align: right; white-space: nowrap;"><?= date('j M Y, g:i A', strtotime($res['AttemptDate'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" style="padding: 24px; text-align: center; color: #94a3b8; font-size: 13px;">Tiada keputusan ujian terbaharu direkodkan</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- RIGHT COLUMN: Calendar, Live Feed, and Notices -->
        <div>
            <!-- Calendar reminders -->
            <div class="uni-section-card">
                <div class="uni-section-hdr">
                    <div class="uni-section-title">
                        <i class="fas fa-calendar-days"></i>
                        <span>Kalendar & Peringatan Akademik</span>
                    </div>
                </div>
                <?php include '../includes/calendar.php'; ?>
            </div>

            <!-- Student Live Activity Log Feed -->
            <div class="uni-section-card">
                <div class="uni-section-hdr">
                    <div class="uni-section-title">
                        <i class="fas fa-wave-square"></i>
                        <span>Aktiviti Pelajar Terkini</span>
                    </div>
                </div>
                <div style="padding: 8px 0;">
                    <?php if (!empty($recentActivities)): ?>
                        <?php foreach ($recentActivities as $act): 
                            $init = strtoupper(substr($act['Name'], 0, 2));
                        ?>
                            <div class="uni-leader-row" style="border-bottom: 1px solid #f8fafc; padding: 10px 20px; display: flex; align-items: center;">
                                <div class="uni-leader-avatar" style="background: #e0f2fe; color: #0369a1; font-weight: 700; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 11px; margin-right: 12px; flex-shrink: 0;"><?= $init ?></div>
                                <div class="uni-leader-info" style="flex: 1; min-width: 0;">
                                    <div class="uni-leader-name" style="font-size: 13px; font-weight: 700; color: #1e293b;"><?= htmlspecialchars($act['Name']) ?></div>
                                    <div style="font-size: 11.5px; color: #64748b; margin-top: 1px; line-height: 1.4;"><?= htmlspecialchars($act['ActivityType']) ?></div>
                                </div>
                                <div style="font-size: 10.5px; color: #94a3b8; white-space: nowrap; margin-left: 8px;">
                                    <?= date('h:i A', strtotime($act['ActivityDateTime'])) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div style="padding: 24px; text-align: center; color: #94a3b8; font-size: 13px;">
                            Tiada log aktiviti dikesan
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Staff Notices -->
            <div class="uni-section-card">
                <div class="uni-section-hdr">
                    <div class="uni-section-title">
                        <i class="fas fa-bullhorn"></i>
                        <span>Notis Kakitangan & Pengumuman</span>
                    </div>
                </div>
                <div style="padding: 8px 0;">
                    <div class="notice-item" style="padding: 14px 20px; border-bottom: 1px solid #f8fafc; display: flex; gap: 12px;">
                        <div class="notice-icon" style="background:#f5f3ff; color:#7c3aed; width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0;"><i class="fas fa-bullhorn"></i></div>
                        <div class="notice-info">
                            <div class="notice-title" style="font-size: 13px; font-weight: 700; color: #1e293b; margin-bottom: 2px;">Mesyuarat Kakitangan</div>
                            <div class="notice-desc" style="font-size: 12px; color: #64748b; line-height: 1.5; margin-bottom: 4px;">Mesyuarat kakitangan akademik bulanan akan diadakan esok pada jam 10 pagi.</div>
                            <div class="notice-date" style="font-size: 10.5px; font-weight: 600; color: #7c3aed;">Hari ini: <?= date('j M Y', strtotime('+1 day')) ?></div>
                        </div>
                    </div>
                    <div class="notice-item" style="padding: 14px 20px; border-bottom: 1px solid #f8fafc; display: flex; gap: 12px;">
                        <div class="notice-icon" style="background:#eff6ff; color:#2563eb; width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0;"><i class="fas fa-calendar-alt"></i></div>
                        <div class="notice-info">
                            <div class="notice-title" style="font-size: 13px; font-weight: 700; color: #1e293b; margin-bottom: 2px;">Serah Markah</div>
                            <div class="notice-desc" style="font-size: 12px; color: #64748b; line-height: 1.5; margin-bottom: 4px;">Sila muktamadkan dan serah markah pertengahan semester menjelang akhir minggu.</div>
                            <div class="notice-date" style="font-size: 10.5px; font-weight: 600; color: #2563eb;">Tarikh: <?= date('j M Y', strtotime('+5 days')) ?></div>
                        </div>
                    </div>
                    <div class="notice-item" style="padding: 14px 20px; display: flex; gap: 12px;">
                        <div class="notice-icon" style="background:#f0fdf4; color:#166534; width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 14px; flex-shrink: 0;"><i class="fas fa-book"></i></div>
                        <div class="notice-info">
                            <div class="notice-title" style="font-size: 13px; font-weight: 700; color: #1e293b; margin-bottom: 2px;">Kemaskini Waktu Perpustakaan</div>
                            <div class="notice-desc" style="font-size: 12px; color: #64748b; line-height: 1.5; margin-bottom: 4px;">Perpustakaan utama akan dibuka 24/7 semasa minggu peperiksaan.</div>
                            <div class="notice-date" style="font-size: 10.5px; font-weight: 600; color: #166534;">Waktu baharu: 24/7</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>

<?php include '../includes/layout_bottom.php'; ?>