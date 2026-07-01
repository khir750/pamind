<?php
session_start();
require_once '../auth/db.php';

// Auto-create feedback table if it doesn't exist to prevent SQL prepare failures
$conn->query("
    CREATE TABLE IF NOT EXISTS `feedback` (
        `FeedbackID` INT(11) NOT NULL AUTO_INCREMENT,
        `FromUserID` INT(11) NOT NULL,
        `ToUserID` INT(11) NOT NULL,
        `LessonID` INT(11) DEFAULT NULL,
        `FeedbackText` TEXT NOT NULL,
        `Rating` INT(11) DEFAULT NULL,
        `CreatedDate` DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`FeedbackID`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
");

// Auth guard
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor');
    exit;
}

$instructorId = $_SESSION['user_id'];
$instructorName = $_SESSION['user_name'];

// AJAX Comment Save Endpoint
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_comment') {
    header('Content-Type: application/json');
    $studentId = intval($_POST['student_id'] ?? 0);
    $comment = trim($_POST['comment'] ?? '');

    if ($studentId <= 0) {
        echo json_encode(["status" => "error", "message" => "ID Pelajar tidak sah."]);
        exit;
    }

    // Check if feedback already exists from this instructor to this student
    $stmt = $conn->prepare("SELECT FeedbackID FROM feedback WHERE FromUserID = ? AND ToUserID = ? ORDER BY CreatedDate DESC LIMIT 1");
    $stmt->bind_param("ii", $instructorId, $studentId);
    $stmt->execute();
    $fb = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($fb) {
        // Update the latest feedback comment
        $fbId = $fb['FeedbackID'];
        $stmt = $conn->prepare("UPDATE feedback SET FeedbackText = ?, CreatedDate = NOW() WHERE FeedbackID = ?");
        $stmt->bind_param("si", $comment, $fbId);
        $stmt->execute();
        $stmt->close();
    } else {
        // Insert new feedback
        $stmt = $conn->prepare("INSERT INTO feedback (FromUserID, ToUserID, FeedbackText, CreatedDate) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param("iis", $instructorId, $studentId, $comment);
        $stmt->execute();
        $stmt->close();
    }

    echo json_encode(["status" => "success", "message" => "Komen berjaya disimpan!"]);
    exit;
}

// Ensure student_id is set
if (!isset($_GET['student_id'])) {
    header('Location: reports.php');
    exit;
}

$studentId = intval($_GET['student_id']);

// Fetch Student Info
$stmt = $conn->prepare("SELECT Name, Email FROM users WHERE UserID = ? AND Role = 'student'");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$student = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$student) {
    echo "Pelajar tidak dijumpai.";
    exit;
}

// Section 1: Fetch Join Date (Fallback to first log date or default)
$joinDate = "Tidak Tersedia";
$stmt = $conn->prepare("SELECT MIN(ActivityDateTime) AS min_date FROM activity_log WHERE UserID = ?");
if ($stmt) {
    $stmt->bind_param("i", $studentId);
    $stmt->execute();
    $log = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($log && $log['min_date']) {
        $joinDate = date('d M Y', strtotime($log['min_date']));
    } else {
        $joinDate = date('d M Y', strtotime('-30 days'));
    }
} else {
    $joinDate = date('d M Y', strtotime('-30 days'));
}

// Section 3: Fetch Learning Progress Details
$progress = [];
$stmt = $conn->prepare("
    SELECT l.LessonTitle, lp.CompletionStatus, lp.LastAccessedDate 
    FROM lesson_progress lp 
    JOIN lesson l ON lp.LessonID = l.LessonID 
    WHERE lp.UserID = ?
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $progress[] = $row;
}
$stmt->close();

$totalLessons = 0;
$res = $conn->query("SELECT COUNT(*) AS c FROM lesson");
if ($res) {
    $totalLessons = $res->fetch_assoc()['c'] ?? 1;
}
$completedLessons = 0;
foreach ($progress as $p) {
    if ($p['CompletionStatus'] === 'Completed') {
        $completedLessons++;
    }
}
$completionRate = round(($completedLessons / max(1, $totalLessons)) * 100);

// Learning Time estimate and Notes Opened count
$notesOpened = 0;
$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM lesson_progress WHERE UserID = ? AND LastAccessedDate IS NOT NULL");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$notesOpened = $stmt->get_result()->fetch_assoc()['c'] ?? 0;
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(DISTINCT DATE(ActivityDateTime)) AS active_days FROM activity_log WHERE UserID = ?");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$activeDays = $stmt->get_result()->fetch_assoc()['active_days'] ?? 0;
$stmt->close();
$estimatedHours = max(1.5, $activeDays * 1.5);

// Section 4: Fetch Test Performance
$quizzes = [];
$stmt = $conn->prepare("
    SELECT t.Title, t.Semester, ts.EarnedPoints AS CorrectQ, ts.TotalPoints AS TotalQ, ts.Percentage AS Score, ts.FinishedAt 
    FROM test_submission ts
    JOIN test t ON ts.TestID = t.TestID
    WHERE ts.UserID = ? AND ts.Status = 'completed'
    ORDER BY ts.FinishedAt DESC
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $quizzes[] = $row;
}
$stmt->close();

$quizScoreSum = 0;
foreach ($quizzes as $q) {
    $quizScoreSum += $q['Score'];
}
$quizAvg = count($quizzes) > 0 ? round($quizScoreSum / count($quizzes), 1) : 0;

// Section 5: Fetch Assignments Completion (Show only assignments for the student's enrolled courses)
$assignments = [];
$stmt = $conn->prepare("
    SELECT 
        a.Title,
        asb.SubmittedDate AS SubmissionDate,
        asb.Grade,
        asb.Feedback,
        (CASE WHEN asb.SubmissionID IS NULL THEN 'Belum Dihantar' ELSE 'Dihantar' END) AS SubmissionStatus
    FROM assignment a
    LEFT JOIN assignment_submission asb ON a.AssignmentID = asb.AssignmentID AND asb.UserID = ?
    WHERE a.Status = 'Diterbitkan'
      AND a.CourseID IN (
          SELECT e.CourseID 
          FROM enrollment e 
          WHERE e.UserID = ? AND e.Status = 'active'
      )
    ORDER BY a.DueDate DESC
");
$stmt->bind_param("ii", $studentId, $studentId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $assignments[] = $row;
}
$stmt->close();

$completedAssignments = 0;
foreach ($assignments as $a) {
    if ($a['SubmissionStatus'] === 'Dihantar') {
        $completedAssignments++;
    }
}
$totalAssignments = count($assignments);

// Game Sessions
$gameScore = 0;
$stmt = $conn->prepare("SELECT SUM(Score) as total_score FROM game_session WHERE UserID = ?");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$gameScore = $stmt->get_result()->fetch_assoc()['total_score'] ?? 0;
$stmt->close();

// Section 6: Fetch Latest 10 Activities
$activities = [];
$stmt = $conn->prepare("
    SELECT ActivityType, ActivityDateTime 
    FROM activity_log 
    WHERE UserID = ? 
    ORDER BY ActivityDateTime DESC 
    LIMIT 10
");
$stmt->bind_param("i", $studentId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $activities[] = $row;
}
$stmt->close();

// Section 7: Fetch Instructor Comment
$stmt = $conn->prepare("SELECT FeedbackText FROM feedback WHERE FromUserID = ? AND ToUserID = ? ORDER BY CreatedDate DESC LIMIT 1");
$stmt->bind_param("ii", $instructorId, $studentId);
$stmt->execute();
$fb = $stmt->get_result()->fetch_assoc();
$stmt->close();
$savedComment = $fb ? $fb['FeedbackText'] : '';

// Section 8: Auto-Generated Recommendations
$recommendation = "";
if ($quizAvg >= 80) {
    $recommendation = "Pelajar menunjukkan prestasi yang sangat cemerlang. Disarankan untuk meneruskan momentum pembelajaran ini dan bersedia menjadi pembimbing rakan sebaya (mentor) di dalam forum perbincangan.";
} elseif ($quizAvg >= 60) {
    $recommendation = "Pelajar menunjukkan prestasi yang memuaskan. Disarankan untuk memperbanyakkan latihan ujian dan menyemak kembali konsep yang kurang mantap untuk meningkatkan keputusan gred.";
} else {
    $recommendation = "Pelajar memerlukan sokongan tambahan. Pelajar perlu memberi lebih fokus kepada topik yang mempunyai markah rendah, mengulang kaji nota rujukan, dan berjumpa pengajar untuk bimbingan tambahan.";
}

// Active Menu Overrides
$role       = 'instructor';
$pageName   = 'Analitik Prestasi Pelajar';
$pageTitle  = 'Laporan Analitik Pelajar';
$activeMenu = 'Analitik Prestasi Pelajar';
$accentColor= '#059669';
$accentGrad = 'linear-gradient(135deg,#065f46,#059669)';
$accentRgb  = '5,150,105';

include '../includes/layout_top.php';
?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

<style>
/* Dashboard Styles */
.report-view-container {
    font-family: 'Inter', sans-serif;
    color: #1e293b;
    max-width: 900px;
    margin: 0 auto;
    animation: fadeIn 0.4s ease;
}

.report-actions-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
}
.btn-back-dash {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: #e2e8f0;
    color: #475569;
    padding: 10px 18px;
    border-radius: 8px;
    font-weight: 600;
    font-size: 13.5px;
    text-decoration: none;
    transition: 0.2s;
}
.btn-back-dash:hover {
    background: #cbd5e1;
    color: #0f172a;
}
.btn-download-pdf {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: var(--accent-grad);
    color: #fff;
    padding: 10px 20px;
    border-radius: 8px;
    font-weight: 700;
    font-size: 13.5px;
    border: none;
    cursor: pointer;
    transition: 0.2s;
    box-shadow: 0 4px 12px rgba(5, 150, 105, 0.2);
}
.btn-download-pdf:hover {
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(5, 150, 105, 0.3);
}

/* Report Paper container */
.report-paper {
    background: #fff;
    border-radius: 16px;
    box-shadow: var(--shadow-md);
    padding: 50px 60px;
    border: 1px solid var(--border-soft);
}

.report-header {
    text-align: center;
    border-bottom: 3px double #e2e8f0;
    padding-bottom: 24px;
    margin-bottom: 30px;
    position: relative;
}
.report-header-logo {
    font-size: 32px;
    color: #059669;
    margin-bottom: 8px;
}
.report-header-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -0.5px;
    margin-bottom: 4px;
}
.report-header-subtitle {
    font-size: 13.5px;
    color: #64748b;
}

/* Section Header styling */
.r-sec-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 16px;
    font-weight: 800;
    color: #0f172a;
    border-bottom: 2px solid #059669;
    padding-bottom: 8px;
    margin-top: 36px;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.r-sec-title i {
    color: #059669;
}

/* Section 1: Info Grid */
.info-block-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 24px;
    margin-bottom: 30px;
}
.info-block-item {
    display: flex;
    flex-direction: column;
}
.info-block-label {
    font-size: 11px;
    font-weight: 700;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 4px;
}
.info-block-val {
    font-size: 14.5px;
    font-weight: 600;
    color: #1e293b;
}

/* Section 2: Ringkasan Prestasi Cards */
.summary-cards-grid {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 12px;
    margin-bottom: 30px;
}
.summary-card {
    background: #fff;
    border: 1.5px solid #edf2f7;
    border-radius: 12px;
    padding: 16px 12px;
    text-align: center;
    box-shadow: 0 2px 6px rgba(0,0,0,0.01);
}
.summary-card-val {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
    margin-bottom: 4px;
}
.summary-card-label {
    font-size: 11px;
    font-weight: 700;
    color: #64748b;
    margin-bottom: 2px;
}
.summary-card-desc {
    font-size: 9px;
    color: #94a3b8;
}

/* Section 3: Learning progress detail */
.progress-details-wrap {
    display: grid;
    grid-template-columns: 1fr 120px;
    gap: 30px;
    align-items: center;
}
.prog-metrics-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
}
.prog-metric-box {
    background: #f8fafc;
    border-radius: 8px;
    padding: 14px;
    border: 1px solid #edf2f7;
}
.pmb-label {
    font-size: 11.5px;
    color: #64748b;
    font-weight: 600;
    margin-bottom: 4px;
}
.pmb-val {
    font-size: 18px;
    font-weight: 800;
    color: #1e293b;
}

.progress-ring-wrap {
    display: flex;
    justify-content: center;
}

/* Tables styling */
.pdf-data-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
    margin-bottom: 20px;
}
.pdf-data-table th {
    background: #f1f5f9;
    color: #475569;
    font-weight: 700;
    padding: 10px 12px;
    text-align: left;
    border-bottom: 2px solid #cbd5e1;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.pdf-data-table td {
    padding: 10px 12px;
    border-bottom: 1px solid #e2e8f0;
    color: #334155;
    vertical-align: middle;
}
.pdf-data-table tr:last-child td {
    border-bottom: none;
}

/* Section 6: Timeline styling */
.timeline-list {
    position: relative;
    padding-left: 24px;
    list-style: none;
}
.timeline-list::before {
    content: '';
    position: absolute;
    top: 5px; left: 8px; bottom: 5px;
    width: 2px;
    background: #e2e8f0;
}
.timeline-row {
    position: relative;
    padding-bottom: 16px;
}
.timeline-row:last-child {
    padding-bottom: 0;
}
.timeline-dot {
    position: absolute;
    left: -20px; top: 4px;
    width: 10px; height: 10px;
    border-radius: 50%;
    background: #cbd5e1;
    border: 2px solid #fff;
    box-shadow: 0 0 0 2px #cbd5e1;
}
.dot-login { background: #3b82f6; box-shadow: 0 0 0 2px #3b82f6; }
.dot-assignment { background: #10b981; box-shadow: 0 0 0 2px #10b981; }
.dot-test { background: #8b5cf6; box-shadow: 0 0 0 2px #8b5cf6; }

.timeline-info {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
}
.timeline-title {
    font-size: 13px;
    font-weight: 700;
    color: #1e293b;
}
.timeline-time {
    font-size: 11.5px;
    color: #64748b;
}

/* Section 7: Comment Textarea & print text */
.comment-editor-box {
    margin-bottom: 24px;
}
.comment-textarea {
    width: 100%;
    height: 120px;
    border-radius: 8px;
    border: 1.5px solid #cbd5e1;
    padding: 12px;
    font-family: 'Inter', sans-serif;
    font-size: 13.5px;
    color: #1e293b;
    outline: none;
    resize: vertical;
    transition: all 0.2s;
    background: #f8fafc;
}
.comment-textarea:focus {
    border-color: var(--accent);
    background: #fff;
    box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.15);
}
.btn-save-comment {
    background: #f1f5f9;
    color: #475569;
    border: 1.5px solid #cbd5e1;
    padding: 8px 16px;
    border-radius: 6px;
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-top: 8px;
}
.btn-save-comment:hover {
    background: #e2e8f0;
    color: #0f172a;
}
.comment-status {
    font-size: 12.5px;
    margin-left: 12px;
    font-weight: 600;
}

.print-comment-block {
    display: none; /* Only shown in PDF/print mode */
    padding: 18px;
    background: #f8fafc;
    border-left: 4px solid var(--accent);
    border-radius: 4px;
    font-size: 13.5px;
    color: #1e293b;
    white-space: pre-wrap;
    font-style: italic;
    line-height: 1.6;
}

/* Section 8: Recommendations */
.rec-box {
    background: #f0fdf4;
    border: 1.5px solid #bbf7d0;
    border-radius: 10px;
    padding: 20px;
    font-size: 13.5px;
    color: #166534;
    line-height: 1.6;
}

/* PDF Print specific styles override */
@media print {
    body {
        background: #fff;
        padding: 0;
    }
    .report-actions-bar,
    .comment-editor-box {
        display: none !important;
    }
    .print-comment-block {
        display: block !important;
    }
    .report-paper {
        border: none;
        box-shadow: none;
        padding: 0;
    }
}

.pdf-page-break {
    page-break-after: always;
}
</style>

<div class="report-view-container">
    
    <!-- Actions Bar -->
    <div class="report-actions-bar">
        <a href="reports.php" class="btn-back-dash">
            <i class="fas fa-arrow-left"></i> Kembali ke Dashboard
        </a>
        <button onclick="downloadReportPDF()" class="btn-download-pdf">
            <i class="fas fa-download"></i> Muat Turun PDF
        </button>
    </div>

    <!-- Main Report Content -->
    <div class="report-paper" id="report-content">
        
        <!-- Header -->
        <div class="report-header">
            <div class="report-header-logo"><i class="fas fa-graduation-cap"></i></div>
            <h1 class="report-header-title">Laporan Pembelajaran & Prestasi Pelajar</h1>
            <p class="report-header-subtitle">Sistem Pembelajaran Berasaskan Web PAMind &mdash; Pengajian Am</p>
        </div>

        <!-- Section 1: Maklumat Pelajar -->
        <div class="r-sec-title">
            <i class="fas fa-user-tag"></i> 1. Maklumat Pelajar
        </div>
        <div class="info-block-grid">
            <div class="info-block-item">
                <span class="info-block-label">Nama Pelajar</span>
                <span class="info-block-val"><?= htmlspecialchars($student['Name']) ?></span>
            </div>
            <div class="info-block-item">
                <span class="info-block-label">E-mel Pelajar</span>
                <span class="info-block-val"><?= htmlspecialchars($student['Email']) ?></span>
            </div>
            <div class="info-block-item">
                <span class="info-block-label">Tarikh Mendaftar</span>
                <span class="info-block-val"><?= $joinDate ?></span>
            </div>
            <div class="info-block-item">
                <span class="info-block-label">Nama Instruktur</span>
                <span class="info-block-val"><?= htmlspecialchars($instructorName) ?></span>
            </div>
        </div>

        <!-- Section 2: Ringkasan Prestasi -->
        <div class="r-sec-title">
            <i class="fas fa-chart-line"></i> 2. Ringkasan Prestasi
        </div>
        <div class="summary-cards-grid">
            <!-- Card 1: Progress -->
            <div class="summary-card">
                <div class="summary-card-val"><?= $completionRate ?>%</div>
                <div class="summary-card-label">Progress</div>
                <div class="summary-card-desc">Pembelajaran</div>
            </div>
            <!-- Card 2: Quiz Average -->
            <div class="summary-card">
                <div class="summary-card-val"><?= $quizAvg ?>%</div>
                <div class="summary-card-label">Purata Kuiz</div>
                <div class="summary-card-desc">Ujian Kelas</div>
            </div>
            <!-- Card 3: Assignments -->
            <div class="summary-card">
                <div class="summary-card-val"><?= $completedAssignments ?>/<?= $totalAssignments ?></div>
                <div class="summary-card-label">Tugasan Selesai</div>
                <div class="summary-card-desc">Serahan Modul</div>
            </div>
            <!-- Card 4: Game Score -->
            <div class="summary-card">
                <div class="summary-card-val"><?= $gameScore ?></div>
                <div class="summary-card-label">Skor Game</div>
                <div class="summary-card-desc">Permainan</div>
            </div>
            <!-- Card 5: Last Activity -->
            <div class="summary-card">
                <div class="summary-card-val" style="font-size:12.5px; padding-top:4px; margin-bottom:6px;">
                    <?= !empty($activities) ? date('d M Y', strtotime($activities[0]['ActivityDateTime'])) : '-' ?>
                </div>
                <div class="summary-card-label">Aktiviti Akhir</div>
                <div class="summary-card-desc">Tarikh Akses</div>
            </div>
        </div>

        <!-- Section 3: Progress Pembelajaran Detail -->
        <div class="r-sec-title">
            <i class="fas fa-book-open"></i> 3. Kemajuan Pembelajaran
        </div>
        <div class="progress-details-wrap">
            <div class="prog-metrics-grid">
                <div class="prog-metric-box">
                    <div class="pmb-label">Nota Dibuka</div>
                    <div class="pmb-val"><?= $notesOpened ?> Kali</div>
                </div>
                <div class="prog-metric-box">
                    <div class="pmb-label">Topik Selesai</div>
                    <div class="pmb-val"><?= $completedLessons ?> Topik</div>
                </div>
                <div class="prog-metric-box">
                    <div class="pmb-label">Anggaran Masa Belajar</div>
                    <div class="pmb-val"><?= $estimatedHours ?> Jam</div>
                </div>
            </div>
            <div class="progress-ring-wrap">
                <svg class="progress-ring" width="100" height="100">
                    <circle class="progress-ring__background" stroke="#e2e8f0" stroke-width="7" fill="transparent" r="42" cx="50" cy="50" />
                    <circle class="progress-ring__circle" stroke="#059669" stroke-width="7" fill="transparent" r="42" cx="50" cy="50" 
                            stroke-dasharray="263.89" stroke-dashoffset="<?= 263.89 - (263.89 * $completionRate / 100) ?>" 
                            stroke-linecap="round" transform="rotate(-90 50 50)" />
                    <text x="50%" y="53%" dominant-baseline="middle" text-anchor="middle" font-weight="800" font-size="16" fill="#0f172a"><?= $completionRate ?>%</text>
                </svg>
            </div>
        </div>

        <!-- Page break for beautiful PDF layout formatting -->
        <div class="pdf-page-break"></div>

        <!-- Section 4: Prestasi Ujian -->
        <div class="r-sec-title">
            <i class="fas fa-clipboard-question"></i> 4. Prestasi Ujian
        </div>
        <?php if (empty($quizzes)): ?>
            <div style="padding: 20px; text-align: center; color: #94a3b8; border: 1.5px dashed #cbd5e1; border-radius: 8px; font-size: 13px; margin-bottom: 24px;">
                Belum ada ujian kelas yang diselesaikan oleh pelajar.
            </div>
        <?php else: ?>
            <table class="pdf-data-table">
                <thead>
                    <tr>
                        <th>Nama Ujian</th>
                        <th>Semester</th>
                        <th>Markah Ujian</th>
                        <th>Peratusan (Skor)</th>
                        <th>Tarikh Ujian</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($quizzes as $q): 
                        $statusBadgeClass = $q['Score'] >= 50 ? 'badge-green' : 'badge-red';
                    ?>
                        <tr>
                            <td style="font-weight:700;"><?= htmlspecialchars($q['Title']) ?></td>
                            <td>Semester <?= htmlspecialchars($q['Semester']) ?></td>
                            <td><?= number_format($q['CorrectQ'], 1) ?> / <?= number_format($q['TotalQ'], 1) ?> mkh</td>
                            <td><span class="badge <?= $statusBadgeClass ?>"><?= number_format($q['Score'], 1) ?>%</span></td>
                            <td><?= date('d M Y', strtotime($q['FinishedAt'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr style="background:#f8fafc; font-weight:800;">
                        <td colspan="3" style="text-align:right; font-size:12px; text-transform:uppercase;">Purata Keseluruhan:</td>
                        <td colspan="2" style="color:#059669; font-size:14px;"><?= $quizAvg ?>%</td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- Section 5: Prestasi Tugasan -->
        <div class="r-sec-title">
            <i class="fas fa-tasks"></i> 5. Prestasi Tugasan
        </div>
        <?php if (empty($assignments)): ?>
            <div style="padding: 20px; text-align: center; color: #94a3b8; border: 1.5px dashed #cbd5e1; border-radius: 8px; font-size: 13px; margin-bottom: 24px;">
                Tiada tugasan didaftarkan untuk kelas ini.
            </div>
        <?php else: ?>
            <table class="pdf-data-table">
                <thead>
                    <tr>
                        <th>Nama Tugasan</th>
                        <th>Status Serahan</th>
                        <th>Gred / Markah</th>
                        <th>Tarikh Hantar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($assignments as $a): 
                        $badgeClass = "badge-red";
                        if ($a['SubmissionStatus'] === 'Dihantar') {
                            $badgeClass = $a['Grade'] ? 'badge-green' : 'badge-blue';
                        }
                        $statusText = $a['SubmissionStatus'];
                        if ($a['SubmissionStatus'] === 'Dihantar' && !$a['Grade']) {
                            $statusText = "Menunggu Semakan";
                        } elseif ($a['SubmissionStatus'] === 'Dihantar' && $a['Grade']) {
                            $statusText = "Selesai Disemak";
                        }
                    ?>
                        <tr>
                            <td style="font-weight:700;"><?= htmlspecialchars($a['Title']) ?></td>
                            <td><span class="badge <?= $badgeClass ?>"><?= $statusText ?></span></td>
                            <td style="font-weight:600;"><?= $a['Grade'] ? htmlspecialchars($a['Grade']) : '-' ?></td>
                            <td><?= $a['SubmissionDate'] ? date('d M Y', strtotime($a['SubmissionDate'])) : '-' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- Page break for beautiful PDF layout formatting -->
        <div class="pdf-page-break"></div>

        <!-- Section 6: Aktiviti Pembelajaran Terkini -->
        <div class="r-sec-title">
            <i class="fas fa-history"></i> 6. Aktiviti Pembelajaran Terkini
        </div>
        <?php if (empty($activities)): ?>
            <div style="padding: 16px; text-align: center; color: #94a3b8; font-size: 12.5px; font-style: italic;">
                Tiada log rekod aktiviti dikesan.
            </div>
        <?php else: ?>
            <ul class="timeline-list">
                <?php foreach ($activities as $act): 
                    $dotClass = "dot-login";
                    if (strpos(strtolower($act['ActivityType']), 'login') !== false) {
                        $dotClass = "dot-login";
                    } elseif (strpos(strtolower($act['ActivityType']), 'assignment') !== false || strpos(strtolower($act['ActivityType']), 'hantar') !== false) {
                        $dotClass = "dot-assignment";
                    } elseif (strpos(strtolower($act['ActivityType']), 'ujian') !== false || strpos(strtolower($act['ActivityType']), 'test') !== false) {
                        $dotClass = "dot-test";
                    }
                ?>
                    <li class="timeline-row">
                        <div class="timeline-dot <?= $dotClass ?>"></div>
                        <div class="timeline-info">
                            <span class="timeline-title"><?= htmlspecialchars($act['ActivityType']) ?></span>
                            <span class="timeline-time"><?= date('d M Y - h:i A', strtotime($act['ActivityDateTime'])) ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <!-- Section 7: Komen Instruktur -->
        <div class="r-sec-title">
            <i class="fas fa-comment-medical"></i> 7. Komen Instruktur
        </div>
        
        <!-- Editable Comment Box for Screen View -->
        <div class="comment-editor-box">
            <textarea id="instructorComment" class="comment-textarea" placeholder="Tuliskan ulasan pencapaian pelajar dan maklum balas bagi membimbing peningkatan prestasi beliau..."><?= htmlspecialchars($savedComment) ?></textarea>
            <div>
                <button onclick="saveInstructorComment()" class="btn-save-comment">
                    <i class="fas fa-floppy-disk"></i> Simpan Komen
                </button>
                <span id="commentSaveStatus" class="comment-status"></span>
            </div>
        </div>

        <!-- Static Comment Block for PDF printing only -->
        <div id="printCommentArea" class="print-comment-block"><?= htmlspecialchars($savedComment) ?: 'Tiada ulasan bertulis daripada instruktur.' ?></div>

        <!-- Section 8: Cadangan & Rekomendasi -->
        <div class="r-sec-title">
            <i class="fas fa-lightbulb"></i> 8. Cadangan & Rekomendasi (Auto-Generated)
        </div>
        <div class="rec-box">
            <i class="fas fa-robot" style="margin-right: 6px;"></i>
            <span id="autoRecText"><?= htmlspecialchars($recommendation) ?></span>
        </div>

        <!-- Footer -->
        <div style="margin-top: 40px; border-top: 1px solid #e2e8f0; padding-top: 20px; display: flex; justify-content: space-between; align-items: center; font-size: 11px; color: #94a3b8;">
            <div>Enjin Analitik PAMind &copy; <?= date('Y') ?> &bull; Sulit Untuk Kegunaan Akademik Sahaja</div>
            <div style="text-align: right;">Tarikh Dijana: <?= date('d M Y') ?></div>
        </div>

    </div>

</div>

<script>
// AJAX Comment Save Function
function saveInstructorComment() {
    const comment = document.getElementById('instructorComment').value;
    const statusEl = document.getElementById('commentSaveStatus');
    
    statusEl.textContent = "Menyimpan...";
    statusEl.style.color = "#4b5563";

    const formData = new FormData();
    formData.append('action', 'save_comment');
    formData.append('student_id', '<?= $studentId ?>');
    formData.append('comment', comment);

    fetch('report_view.php?student_id=<?= $studentId ?>', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            statusEl.textContent = "Disimpan!";
            statusEl.style.color = "#10b981";
            document.getElementById('printCommentArea').textContent = comment || 'Tiada ulasan bertulis daripada instruktur.';
            setTimeout(() => {
                statusEl.textContent = "";
            }, 3000);
        } else {
            statusEl.textContent = "Ralat: " + data.message;
            statusEl.style.color = "#ef4444";
        }
    })
    .catch(error => {
        console.error('Error:', error);
        statusEl.textContent = "Ralat sambungan.";
        statusEl.style.color = "#ef4444";
    });
}

// PDF Download Trigger
function downloadReportPDF() {
    // Sync the textarea content to the print block before generating
    const comment = document.getElementById('instructorComment').value;
    document.getElementById('printCommentArea').textContent = comment || 'Tiada ulasan bertulis daripada instruktur.';

    const element = document.getElementById('report-content');
    
    // Configure PDF settings
    const opt = {
        margin:       [0.4, 0.4],
        filename:     'Laporan_Analitik_<?= preg_replace('/[^a-zA-Z0-9_-]/', '_', $student['Name']) ?>.pdf',
        image:        { type: 'jpeg', quality: 0.98 },
        html2canvas:  { scale: 2, useCORS: true },
        jsPDF:        { unit: 'in', format: 'a4', orientation: 'portrait' }
    };

    // Save instructor comment automatically before PDF download
    saveInstructorComment();

    // Trigger html2pdf export
    html2pdf().set(opt).from(element).save();
}
</script>

<?php include '../includes/layout_bottom.php'; ?>
