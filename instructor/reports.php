<?php
session_start();
require_once '../auth/db.php';

// Auth guard
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor');
    exit;
}

$instructorId = $_SESSION['user_id'];

// Get instructor name
$instructorName = 'Instruktur';
$stmt = $conn->prepare("SELECT Name FROM users WHERE UserID = ?");
$stmt->bind_param("i", $instructorId);
$stmt->execute();
$res = $stmt->get_result()->fetch_assoc();
if ($res) {
    $instructorName = $res['Name'];
}
$stmt->close();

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

    echo json_encode(["status" => "success", "message" => "Ulasan disimpan!"]);
    exit;
}

// -------------------------------------------------------------------------
// DATA GATHERING (Optimized)
// -------------------------------------------------------------------------

// 1. Fetch all students enrolled in courses taught by this instructor
$students = [];
$res = $conn->query("SELECT DISTINCT u.UserID, u.Name, u.Email FROM users u JOIN enrollment e ON u.UserID = e.UserID JOIN course c ON e.CourseID = c.CourseID WHERE u.Role = 'student' AND c.InstructorUserID = $instructorId ORDER BY u.Name ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $students[$row['UserID']] = [
            'UserID' => $row['UserID'],
            'Name' => $row['Name'],
            'Email' => $row['Email'],
            'JoinedDate' => null,
            'CompletedLessons' => 0,
            'QuizAverage' => 0,
            'Quizzes' => [],
            'SubmittedAssignments' => 0,
            'Assignments' => [],
            'LastActivity' => null,
            'ActivityCount' => 0,
            'Activities' => [],
            'AttendanceDays' => 0,
            'AttendanceRate' => 0,
            'SavedComment' => '',
        ];
    }
}

$totalStudents = count($students);

// 2. Total Lessons count for this instructor
$totalLessons = 0;
$res = $conn->query("SELECT COUNT(*) AS c FROM lesson WHERE InstructorUserID = $instructorId");
if ($res) {
    $totalLessons = $res->fetch_assoc()['c'] ?? 0;
}

// 3. Get all published assignments for this instructor
$allAssignments = [];
$res = $conn->query("SELECT AssignmentID, Title, DueDate FROM assignment WHERE Status = 'Diterbitkan' AND InstructorUserID = $instructorId ORDER BY DueDate ASC");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $allAssignments[] = $row;
    }
}
$totalAssignments = count($allAssignments);

// 4. Completed lessons progress (only count lessons taught by this instructor)
$res = $conn->query("
    SELECT lp.UserID, COUNT(*) AS completed_count 
    FROM lesson_progress lp
    JOIN lesson l ON lp.LessonID = l.LessonID
    WHERE lp.CompletionStatus = 'Completed' AND l.InstructorUserID = $instructorId
    GROUP BY lp.UserID
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if (isset($students[$row['UserID']])) {
            $students[$row['UserID']]['CompletedLessons'] = $row['completed_count'];
        }
    }
}

// 5. Quiz scores averages
$res = $conn->query("
    SELECT UserID, AVG(Percentage) AS avg_score 
    FROM test_submission 
    WHERE Status = 'completed' 
    GROUP BY UserID
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if (isset($students[$row['UserID']])) {
            $students[$row['UserID']]['QuizAverage'] = round($row['avg_score'], 1);
        }
    }
}

// 6. Detailed Quiz attempts
$res = $conn->query("
    SELECT ts.UserID, t.Title, t.Semester, ts.EarnedPoints, ts.TotalPoints, ts.Percentage, ts.FinishedAt 
    FROM test_submission ts
    JOIN test t ON ts.TestID = t.TestID
    WHERE ts.Status = 'completed'
    ORDER BY ts.FinishedAt DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if (isset($students[$row['UserID']])) {
            $students[$row['UserID']]['Quizzes'][] = [
                'Title' => $row['Title'],
                'Semester' => $row['Semester'],
                'EarnedPoints' => $row['EarnedPoints'],
                'TotalPoints' => $row['TotalPoints'],
                'Percentage' => $row['Percentage'],
                'FinishedAt' => $row['FinishedAt']
            ];
        }
    }
}

// 7. Assignment submissions
$submissions = [];
$res = $conn->query("SELECT AssignmentID, UserID, SubmittedDate, Grade, Feedback FROM assignment_submission");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $submissions[$row['UserID']][$row['AssignmentID']] = $row;
    }
}

foreach ($students as $uid => &$s) {
    $subCount = 0;
    foreach ($allAssignments as $a) {
        $aid = $a['AssignmentID'];
        if (isset($submissions[$uid][$aid])) {
            $sub = $submissions[$uid][$aid];
            $subCount++;
            $status = ($sub['Grade'] !== null && $sub['Grade'] !== '') ? 'Graded' : 'Pending';
            $s['Assignments'][$aid] = [
                'Title' => $a['Title'],
                'Status' => $status,
                'SubmissionDate' => $sub['SubmittedDate'],
                'Grade' => $sub['Grade'],
                'Feedback' => $sub['Feedback']
            ];
        } else {
            $s['Assignments'][$aid] = [
                'Title' => $a['Title'],
                'Status' => 'Not Submitted',
                'SubmissionDate' => null,
                'Grade' => null,
                'Feedback' => null
            ];
        }
    }
    $s['SubmittedAssignments'] = $subCount;
}
unset($s);

// 8. Attendance in last 30 days (based on unique active days in activity_log)
$res = $conn->query("
    SELECT UserID, COUNT(DISTINCT DATE(ActivityDateTime)) AS unique_days 
    FROM activity_log 
    WHERE ActivityDateTime >= DATE_SUB(NOW(), INTERVAL 30 DAY) 
    GROUP BY UserID
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if (isset($students[$row['UserID']])) {
            $students[$row['UserID']]['AttendanceDays'] = $row['unique_days'];
            $students[$row['UserID']]['AttendanceRate'] = round(($row['unique_days'] / 30) * 100);
        }
    }
}

// 9. Activity frequency, latest activity, and join date
$res = $conn->query("
    SELECT UserID, COUNT(*) AS act_count, MAX(ActivityDateTime) AS last_act, MIN(ActivityDateTime) AS join_act 
    FROM activity_log 
    GROUP BY UserID
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if (isset($students[$row['UserID']])) {
            $students[$row['UserID']]['ActivityCount'] = $row['act_count'];
            $students[$row['UserID']]['LastActivity'] = $row['last_act'];
            $students[$row['UserID']]['JoinedDate'] = $row['join_act'];
        }
    }
}

// 10. Student detailed activity list (latest 10 per student)
$res = $conn->query("
    SELECT UserID, ActivityType, ActivityDateTime 
    FROM activity_log 
    ORDER BY ActivityDateTime DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $uid = $row['UserID'];
        if (isset($students[$uid]) && count($students[$uid]['Activities']) < 10) {
            $students[$uid]['Activities'][] = [
                'ActivityType' => $row['ActivityType'],
                'ActivityDateTime' => $row['ActivityDateTime']
            ];
        }
    }
}

// 11. Feedbacks loaded
$res = $conn->query("
    SELECT ToUserID, FeedbackText 
    FROM feedback 
    WHERE FromUserID = $instructorId 
    ORDER BY CreatedDate ASC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        if (isset($students[$row['ToUserID']])) {
            $students[$row['ToUserID']]['SavedComment'] = $row['FeedbackText'];
        }
    }
}

// 12. Class level stats calculations
$active7dCount = 0;
$sevenDaysAgo = date('Y-m-d H:i:s', strtotime('-7 days'));
$totalQuizScoreSum = 0;
$quizStudentsCount = 0;
$totalAttendanceRateSum = 0;
$attentionCount = 0;

foreach ($students as $s) {
    // 7d keaktifan
    if ($s['LastActivity'] && $s['LastActivity'] >= $sevenDaysAgo) {
        $active7dCount++;
    }
    // Quiz averages
    if (count($s['Quizzes']) > 0) {
        $totalQuizScoreSum += $s['QuizAverage'];
        $quizStudentsCount++;
    }
    // Attendance rates
    $totalAttendanceRateSum += $s['AttendanceRate'];

    // At risk students (attention count: average score < 50%)
    if (count($s['Quizzes']) > 0 && $s['QuizAverage'] < 50) {
        $attentionCount++;
    }
}

$classActiveRate = $totalStudents > 0 ? round(($active7dCount / $totalStudents) * 100) : 0;
$classQuizAverage = $quizStudentsCount > 0 ? round($totalQuizScoreSum / $quizStudentsCount, 1) : 0;
$classAttendanceAverage = $totalStudents > 0 ? round($totalAttendanceRateSum / $totalStudents) : 0;

// Layout config
$role       = 'instructor';
$pageName   = 'Laporan Pelajar';
$pageTitle  = 'Laporan Pelajar';
$activeMenu = 'Laporan Pelajar';
$accentColor= '#1e293b';
$accentGrad = 'linear-gradient(135deg,#1e293b,#d97706)';
$accentRgb  = '30,41,59';

include '../includes/layout_top.php';
?>

<!-- Dependencies -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>

<style>
/* PREMIUM MIDNIGHT CHARCOAL & RICH GOLD STYLE */
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800;900&display=swap');

.reports-container {
    font-family: 'Inter', sans-serif;
    color: #1e293b;
    padding-bottom: 40px;
}

/* Header */
.reports-header-card {
    background: linear-gradient(135deg, #1e293b 0%, #0f172a 100%);
    border-radius: 16px;
    padding: 30px;
    margin-bottom: 24px;
    color: #ffffff;
    border-left: 6px solid #d97706; /* Rich Gold Accent */
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
}
.reports-header-card h1 {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-weight: 800;
    font-size: 26px;
    margin: 0 0 6px 0;
    letter-spacing: -0.5px;
}
.reports-header-card p {
    font-size: 14px;
    color: #94a3b8;
    margin: 0;
    font-weight: 500;
}

/* KPI Row */
.kpi-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 24px;
}
.kpi-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 22px;
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.01);
    transition: transform 0.2s, box-shadow 0.2s;
    position: relative;
    overflow: hidden;
}
.kpi-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(0, 0, 0, 0.04);
}
.kpi-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0; height: 3px;
    background: #1e293b;
}
.kpi-card.kpi-gold::before {
    background: #d97706;
}
.kpi-icon {
    width: 46px; height: 46px;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; flex-shrink: 0;
}
.bg-charcoal-soft { background: #f1f5f9; color: #1e293b; }
.bg-gold-soft { background: #fffbeb; color: #d97706; }
.bg-red-soft { background: #fef2f2; color: #ef4444; }

.kpi-info { flex: 1; }
.kpi-val {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}
.kpi-label {
    font-size: 12.5px;
    font-weight: 700;
    color: #64748b;
    margin-top: 2px;
}

/* Tabs */
.reports-tabs-bar {
    background: #ffffff;
    border-radius: 12px;
    padding: 6px;
    border: 1px solid #e2e8f0;
    display: inline-flex;
    gap: 4px;
    margin-bottom: 24px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.01);
}
.tab-btn {
    padding: 10px 20px;
    border-radius: 8px;
    font-size: 13.5px;
    font-weight: 700;
    color: #64748b;
    background: transparent;
    border: none;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s ease;
}
.tab-btn:hover {
    color: #1e293b;
    background: #f8fafc;
}
.tab-btn.active {
    color: #d97706; /* Gold text */
    background: #1e293b; /* Charcoal BG */
    box-shadow: 0 4px 10px rgba(30, 41, 59, 0.15);
}

/* Filter Card */
.filter-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 20px;
    margin-bottom: 24px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.01);
}
.filter-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    align-items: flex-end;
}
.filter-group {
    flex: 1;
    min-width: 200px;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.filter-label {
    font-size: 11px;
    font-weight: 700;
    color: #475569;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.filter-input {
    height: 40px;
    border-radius: 8px;
    border: 1.5px solid #cbd5e1;
    padding: 0 12px;
    font-size: 13px;
    color: #1e293b;
    background: #f8fafc;
    outline: none;
    transition: all 0.2s;
}
.filter-input:focus {
    border-color: #d97706;
    background: #ffffff;
    box-shadow: 0 0 0 3px rgba(217, 119, 6, 0.12);
}
.filter-btn-group {
    display: flex;
    gap: 10px;
}
.btn-action {
    height: 40px;
    padding: 0 18px;
    border-radius: 8px;
    font-weight: 700;
    font-size: 13px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.2s;
    border: none;
}
.btn-gold {
    background: #d97706;
    color: #ffffff;
}
.btn-gold:hover {
    background: #b45309;
    transform: translateY(-1px);
}
.btn-charcoal {
    background: #1e293b;
    color: #ffffff;
}
.btn-charcoal:hover {
    background: #0f172a;
    transform: translateY(-1px);
}
.btn-outline {
    background: #ffffff;
    color: #475569;
    border: 1.5px solid #cbd5e1;
}
.btn-outline:hover {
    background: #f8fafc;
    color: #0f172a;
}

/* Tab Panels */
.tab-panel {
    display: none;
    animation: fadeIn 0.3s ease;
}
.tab-panel.active {
    display: block;
}

/* Tables styling */
.panel-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.01);
    overflow: hidden;
    margin-bottom: 24px;
}
.panel-card-header {
    padding: 18px 24px;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #f8fafc;
}
.panel-card-header h3 {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 700;
    color: #0f172a;
    margin: 0;
}
.table-count-badge {
    background: #fffbeb;
    color: #b45309;
    font-size: 11px;
    font-weight: 700;
    padding: 3px 8px;
    border-radius: 20px;
    border: 1px solid #fde68a;
}

.table-student-avatar {
    width: 36px; height: 36px;
    border-radius: 50%;
    background: #f1f5f9;
    color: #475569;
    font-weight: 700;
    font-size: 14px;
    display: flex; align-items: center; justify-content: center;
    border: 1.5px solid #e2e8f0;
}
.avatar-gold { background: #fffbeb; color: #b45309; border-color: #fde68a; }
.avatar-charcoal { background: #f1f5f9; color: #1e293b; border-color: #cbd5e1; }
.avatar-teal { background: #f0fdf4; color: #166534; border-color: #bbf7d0; }

.s-cell-info {
    display: flex;
    align-items: center;
    gap: 12px;
}
.s-cell-name {
    font-weight: 700;
    color: #0f172a;
    font-size: 14px;
    margin-bottom: 2px;
}
.s-cell-email {
    font-size: 12px;
    color: #64748b;
}

.progress-cell-wrap {
    width: 140px;
}
.progress-meta-text {
    display: flex;
    justify-content: space-between;
    font-size: 11.5px;
    font-weight: 600;
    color: #64748b;
    margin-bottom: 5px;
}
.progress-bar-wrap {
    height: 6px;
    background: #e2e8f0;
    border-radius: 10px;
    overflow: hidden;
}
.progress-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, #1e293b, #d97706);
    border-radius: 10px;
}

/* Badges */
.badge {
    display: inline-flex;
    align-items: center;
    padding: 4px 10px;
    border-radius: 20px;
    font-weight: 700;
    font-size: 11.5px;
    text-transform: capitalize;
}
.badge-green { background: #e6fcf5; color: #087f5b; border: 1px solid #c3fae8; }
.badge-blue { background: #e7f5ff; color: #1c7ed6; border: 1px solid #d0ebff; }
.badge-amber { background: #fff9db; color: #f59f00; border: 1px solid #fff3bf; }
.badge-red { background: #fff5f5; color: #fa5252; border: 1px solid #ffe3e3; }

.btn-table-action {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 700;
    color: #d97706;
    background: #fffbeb;
    border: 1px solid #fde68a;
    cursor: pointer;
    transition: all 0.2s;
}
.btn-table-action:hover {
    background: #d97706;
    color: #ffffff;
    border-color: #d97706;
    transform: translateY(-1px);
}

/* Matrix Table Specifics */
.matrix-cell {
    text-align: center;
    font-size: 12.5px;
    font-weight: 600;
}
.matrix-status-graded { color: #087f5b; }
.matrix-status-pending { color: #f59f00; }
.matrix-status-unsubmitted { color: #fa5252; }

/* Individual Tab Selector and Checklist Filters */
.individual-selector-wrap {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 24px;
    margin-bottom: 24px;
    display: flex;
    flex-direction: column;
    gap: 20px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.01);
}
.checkbox-filters-group {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 18px;
}
.checkbox-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 14px;
    margin-top: 10px;
}
@media (max-width: 768px) {
    .checkbox-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}
@media (max-width: 480px) {
    .checkbox-grid {
        grid-template-columns: 1fr;
    }
}
.checkbox-item {
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 700;
    color: #475569;
    user-select: none;
}
.checkbox-item input[type="checkbox"] {
    width: 16px;
    height: 16px;
    accent-color: #d97706;
    cursor: pointer;
}

/* Report Paper container */
.report-paper {
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.04);
    padding: 40px 50px;
    border: 1px solid #e2e8f0;
    margin-bottom: 24px;
    animation: fadeIn 0.4s ease;
}

.report-header {
    text-align: center;
    border-bottom: 3px double #cbd5e1;
    padding-bottom: 20px;
    margin-bottom: 28px;
    position: relative;
}
.report-header-logo {
    font-size: 30px;
    color: #d97706;
    margin-bottom: 8px;
}
.report-header-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 22px;
    font-weight: 900;
    color: #1e293b;
    letter-spacing: -0.5px;
    margin-bottom: 4px;
}
.report-header-subtitle {
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}

/* Section Header styling */
.r-sec-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 800;
    color: #1e293b;
    border-bottom: 2px solid #d97706;
    padding-bottom: 6px;
    margin-top: 32px;
    margin-bottom: 14px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.r-sec-title i {
    color: #d97706;
}

/* Section 1: Info Grid */
.info-block-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
    background: #f8fafc;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 24px;
}
.info-block-item {
    display: flex;
    flex-direction: column;
}
.info-block-label {
    font-size: 10px;
    font-weight: 700;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 2px;
}
.info-block-val {
    font-size: 14px;
    font-weight: 700;
    color: #1e293b;
}

/* Section 2: Ringkasan Prestasi Cards */
.summary-cards-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    margin-bottom: 24px;
}
.summary-card {
    background: #ffffff;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px 10px;
    text-align: center;
}
.summary-card-val {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 17px;
    font-weight: 800;
    color: #1e293b;
    margin-bottom: 2px;
}
.summary-card-label {
    font-size: 11px;
    font-weight: 700;
    color: #64748b;
}
.summary-card-desc {
    font-size: 9px;
    color: #94a3b8;
}

/* Section 3: Learning progress detail */
.progress-details-wrap {
    display: flex;
    gap: 20px;
    align-items: center;
}
.prog-metrics-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
}
.prog-metric-box {
    background: #f8fafc;
    border-radius: 8px;
    padding: 12px;
    border: 1px solid #e2e8f0;
}
.pmb-label {
    font-size: 11px;
    color: #64748b;
    font-weight: 600;
    margin-bottom: 2px;
}
.pmb-val {
    font-size: 16px;
    font-weight: 800;
    color: #1e293b;
}
.attendance-status-badge {
    flex-shrink: 0;
}

/* Tables styling */
.pdf-data-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12.5px;
    margin-bottom: 20px;
}
.pdf-data-table th {
    background: #f8fafc;
    color: #475569;
    font-weight: 700;
    padding: 8px 10px;
    text-align: left;
    border-bottom: 2px solid #cbd5e1;
    font-size: 10.5px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.pdf-data-table td {
    padding: 8px 10px;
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
    padding-left: 20px;
    list-style: none;
    margin: 0;
}
.timeline-list::before {
    content: '';
    position: absolute;
    top: 5px; left: 6px; bottom: 5px;
    width: 2px;
    background: #cbd5e1;
}
.timeline-row {
    position: relative;
    padding-bottom: 12px;
}
.timeline-row:last-child {
    padding-bottom: 0;
}
.timeline-dot {
    position: absolute;
    left: -18px; top: 4px;
    width: 10px; height: 10px;
    border-radius: 50%;
    background: #cbd5e1;
    border: 2px solid #ffffff;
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
    font-size: 12.5px;
    font-weight: 700;
    color: #1e293b;
}
.timeline-time {
    font-size: 11px;
    color: #64748b;
}

/* Section 7: Comment Textarea & print text */
.comment-editor-box {
    margin-bottom: 20px;
}
.comment-textarea {
    width: 100%;
    height: 100px;
    border-radius: 8px;
    border: 1.5px solid #cbd5e1;
    padding: 10px;
    font-family: 'Inter', sans-serif;
    font-size: 13px;
    color: #1e293b;
    outline: none;
    resize: vertical;
    transition: all 0.2s;
    background: #f8fafc;
}
.comment-textarea:focus {
    border-color: #d97706;
    background: #ffffff;
    box-shadow: 0 0 0 3px rgba(217, 119, 6, 0.12);
}
.btn-save-comment {
    background: #f1f5f9;
    color: #475569;
    border: 1.5px solid #cbd5e1;
    padding: 6px 14px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.btn-save-comment:hover {
    background: #e2e8f0;
    color: #0f172a;
}
.comment-status {
    font-size: 12px;
    font-weight: 600;
}

.print-comment-block {
    display: none; /* Only shown in PDF/print mode */
    padding: 16px;
    background: #f8fafc;
    border-left: 4px solid #d97706;
    border-radius: 4px;
    font-size: 13px;
    color: #1e293b;
    white-space: pre-wrap;
    font-style: italic;
    line-height: 1.5;
}

/* Section 8: Recommendations */
.rec-box {
    background: #f0fdf4;
    border: 1.5px solid #bbf7d0;
    border-radius: 10px;
    padding: 16px;
    font-size: 13px;
    color: #166534;
    line-height: 1.5;
}

/* Empty states */
.report-empty-state {
    background: #ffffff;
    border: 1.5px dashed #cbd5e1;
    border-radius: 16px;
    padding: 60px 40px;
    text-align: center;
    color: #94a3b8;
}
.report-empty-state i {
    font-size: 44px;
    margin-bottom: 12px;
    opacity: 0.4;
    color: #d97706;
}
.report-empty-state p {
    font-size: 14px;
    font-weight: 600;
}

.report-empty-inline {
    padding: 16px;
    text-align: center;
    color: #94a3b8;
    border: 1.5px dashed #e2e8f0;
    border-radius: 8px;
    font-size: 12.5px;
    font-style: italic;
}

/* PDF Print specific styles override */
@media print {
    .print-comment-block {
        display: block !important;
    }
}
.pdf-page-break {
    page-break-after: always;
}

/* Activity Feed Side Block */
.feed-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.01);
}
.feed-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 8px;
    border-bottom: 1px solid #f1f5f9;
    padding-bottom: 10px;
}
.feed-title i {
    color: #d97706;
}

.feed-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.feed-item {
    font-size: 12.5px;
    color: #334155;
    padding-bottom: 10px;
    border-bottom: 1px solid #f8fafc;
}
.feed-item:last-child {
    border-bottom: none;
    padding-bottom: 0;
}
.feed-item-time {
    display: block;
    font-size: 11px;
    color: #94a3b8;
    margin-top: 2px;
}

/* Search bar styling */
.search-indicator-badge {
    background: #f1f5f9;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: 700;
    color: #475569;
}

/* Custom Scrollbar and Scroll Tuning for Matrix Table */
.tab-panel div {
    scrollbar-width: thin;
    scrollbar-color: #cbd5e1 #f1f5f9;
}
.tab-panel div::-webkit-scrollbar {
    height: 8px;
    width: 8px;
}
.tab-panel div::-webkit-scrollbar-track {
    background: #f1f5f9;
    border-radius: 10px;
}
.tab-panel div::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 10px;
}
.tab-panel div::-webkit-scrollbar-thumb:hover {
    background: #d97706; /* Gold hover */
}
.matrix-cell {
    white-space: nowrap;
    min-width: 140px;
}
#matrixHeaderRow th {
    white-space: nowrap;
    min-width: 140px;
}
</style>

<div class="reports-container">

    <!-- Header Card -->
    <div class="reports-header-card">
        <h1>Analitik & Laporan Prestasi Pelajar</h1>
        <p>Lihat gred akademik, status matriks tugasan, kehadiran 30-hari dan log aktiviti pelajar secara menyeluruh atau individu.</p>
    </div>

    <!-- KPI Row -->
    <div class="kpi-row">
        <div class="kpi-card">
            <div class="kpi-icon bg-charcoal-soft"><i class="fas fa-user-graduate"></i></div>
            <div class="kpi-info">
                <div class="kpi-val"><?= $totalStudents ?></div>
                <div class="kpi-label">Jumlah Pelajar</div>
            </div>
        </div>
        <div class="kpi-card kpi-gold">
            <div class="kpi-icon bg-gold-soft"><i class="fas fa-bolt"></i></div>
            <div class="kpi-info">
                <div class="kpi-val"><?= $classActiveRate ?>%</div>
                <div class="kpi-label">Keaktifan (7 Hari)</div>
            </div>
        </div>
        <div class="kpi-card kpi-gold">
            <div class="kpi-icon bg-gold-soft"><i class="fas fa-clipboard-check"></i></div>
            <div class="kpi-info">
                <div class="kpi-val"><?= $classQuizAverage ?>%</div>
                <div class="kpi-label">Purata Ujian Kelas</div>
            </div>
        </div>
        <div class="kpi-card">
            <div class="kpi-icon bg-charcoal-soft"><i class="fas fa-calendar-check"></i></div>
            <div class="kpi-info">
                <div class="kpi-val"><?= $classAttendanceAverage ?>%</div>
                <div class="kpi-label">Purata Kehadiran</div>
            </div>
        </div>
    </div>

    <!-- Tabs Container -->
    <div class="reports-tabs-bar" data-html2pdf-ignore>
        <button id="btnTab-summary" class="tab-btn active" onclick="switchTab('summary')">
            <i class="fas fa-chart-bar"></i> Ringkasan Prestasi
        </button>
        <button id="btnTab-attendance" class="tab-btn" onclick="switchTab('attendance')">
            <i class="fas fa-calendar-check"></i> Kehadiran & Aktiviti
        </button>
        <button id="btnTab-matrix" class="tab-btn" onclick="switchTab('matrix')">
            <i class="fas fa-table"></i> Matriks Tugasan
        </button>
        <button id="btnTab-individual" class="tab-btn" onclick="switchTab('individual')">
            <i class="fas fa-user-graduate"></i> Laporan Individu
        </button>
    </div>

    <!-- Smart Filter controls (Only for class tabs) -->
    <div id="filterSection" class="filter-card" data-html2pdf-ignore>
        <div class="filter-grid">
            <div class="filter-group">
                <label class="filter-label">Cari Nama / E-mel</label>
                <input type="text" id="searchQuery" class="filter-input" placeholder="Taip nama pelajar..." oninput="applyFilters()">
            </div>
            <div class="filter-group">
                <label class="filter-label">Status Prestasi</label>
                <select id="statusFilter" class="filter-input" onchange="applyFilters()">
                    <option value="">Semua Status</option>
                    <option value="Excellent">Cemerlang (Excellent)</option>
                    <option value="Good">Baik (Good)</option>
                    <option value="Average">Sederhana (Average)</option>
                    <option value="At Risk">Berisiko (At Risk)</option>
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label">Susun Mengikut</label>
                <select id="sortFilter" class="filter-input" onchange="applyFilters()">
                    <option value="prestasi_tinggi">Ujian Tertinggi</option>
                    <option value="prestasi_rendah">Ujian Terendah</option>
                    <option value="paling_aktif">Kekerapan Akses Tertinggi</option>
                    <option value="kurang_aktif">Kekerapan Akses Terendah</option>
                    <option value="kemajuan_tinggi">Topik Selesai Tertinggi</option>
                    <option value="kemajuan_rendah">Topik Selesai Terendah</option>
                </select>
            </div>
            <div class="filter-btn-group">
                <button onclick="resetFilters()" class="btn-action btn-outline">
                    <i class="fas fa-sync-alt"></i> Reset
                </button>
            </div>
        </div>
    </div>

    <!-- ───────────────────────────────────────────────────────────── -->
    <!-- TAB 1: RINGKASAN PRESTASI -->
    <!-- ───────────────────────────────────────────────────────────── -->
    <div id="panel-summary" class="tab-panel active">
        <div class="panel-card">
            <div class="panel-card-header">
                <h3 id="summaryTableHeader">Jadual Ringkasan Prestasi Keseluruhan</h3>
                <div style="display: flex; gap: 8px; align-items: center;" data-html2pdf-ignore>
                    <span id="summaryCountBadge" class="table-count-badge">Loading...</span>
                    <button onclick="downloadClassReportPDF()" class="btn-action btn-charcoal" style="height: 30px; padding: 0 12px; font-size: 11.5px;">
                        <i class="fas fa-file-pdf"></i> PDF Kelas
                    </button>
                    <button onclick="exportToCSV()" class="btn-action btn-gold" style="height: 30px; padding: 0 12px; font-size: 11.5px;">
                        <i class="fas fa-file-csv"></i> Eksport CSV
                    </button>
                </div>
            </div>
            <div style="overflow-x: auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Pelajar</th>
                            <th>Kemajuan Topik</th>
                            <th>Purata Ujian</th>
                            <th>Tugasan Selesai</th>
                            <th>Status Prestasi</th>
                            <th style="text-align: center;">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody id="summaryTableBody">
                        <!-- Rendered dynamically via JS -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ───────────────────────────────────────────────────────────── -->
    <!-- TAB 2: KEHADIRAN & AKTIVITI -->
    <!-- ───────────────────────────────────────────────────────────── -->
    <div id="panel-attendance" class="tab-panel">
        <div style="display: grid; grid-template-columns: 2.5fr 1fr; gap: 20px;">
            <!-- Attendance List -->
            <div class="panel-card" style="margin-bottom: 0;">
                <div class="panel-card-header">
                    <h3>Status Kehadiran Pelajar (30 Hari Terakhir)</h3>
                    <span id="attendanceCountBadge" class="table-count-badge">Loading...</span>
                </div>
                <div style="overflow-x: auto;">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Pelajar</th>
                                <th>Hari Aktif</th>
                                <th>Kadar Kehadiran</th>
                                <th>Aktiviti Terakhir</th>
                                <th>Status Keaktifan</th>
                            </tr>
                        </thead>
                        <tbody id="attendanceTableBody">
                            <!-- Rendered dynamically via JS -->
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Side Live activity feed -->
            <div class="feed-card">
                <div class="feed-title">
                    <i class="fas fa-rss-square"></i> Log Aktiviti Kelas Terkini
                </div>
                <div class="feed-list">
                    <?php
                    $feedRes = $conn->query("
                        SELECT al.ActivityType, al.ActivityDateTime, u.Name
                        FROM activity_log al
                        JOIN users u ON al.UserID = u.UserID
                        WHERE u.Role = 'student'
                        ORDER BY al.ActivityDateTime DESC
                        LIMIT 8
                    ");
                    if ($feedRes && $feedRes->num_rows > 0):
                        while ($feed = $feedRes->fetch_assoc()):
                    ?>
                        <div class="feed-item">
                            <strong><?= htmlspecialchars($feed['Name']) ?></strong>: <?= htmlspecialchars($feed['ActivityType']) ?>
                            <span class="feed-item-time"><?= date('d/m/Y h:i A', strtotime($feed['ActivityDateTime'])) ?></span>
                        </div>
                    <?php 
                        endwhile;
                    else:
                    ?>
                        <div class="text-muted text-center py-4" style="font-size: 12.5px;">Tiada aktiviti dikesan.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ───────────────────────────────────────────────────────────── -->
    <!-- TAB 3: MATRIKS TUGASAN -->
    <!-- ───────────────────────────────────────────────────────────── -->
    <div id="panel-matrix" class="tab-panel">
        <div class="panel-card">
            <div class="panel-card-header">
                <h3>Matriks Hantaran Tugasan (Pelajar vs Modul)</h3>
                <span id="matrixCountBadge" class="table-count-badge">Loading...</span>
            </div>
            <div style="overflow-x: auto;">
                <table class="data-table">
                    <thead>
                        <tr id="matrixHeaderRow">
                            <th>Pelajar</th>
                            <!-- Columns loaded dynamically via JS -->
                        </tr>
                    </thead>
                    <tbody id="matrixTableBody">
                        <!-- Rendered dynamically via JS -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ───────────────────────────────────────────────────────────── -->
    <!-- TAB 4: LAPORAN INDIVIDU PELAJAR -->
    <!-- ───────────────────────────────────────────────────────────── -->
    <div id="panel-individual" class="tab-panel">
        <!-- Student Selection and Checklist Filter Card -->
        <div class="individual-selector-wrap" data-html2pdf-ignore>
            <div style="display: flex; gap: 20px; align-items: flex-end; flex-wrap: wrap;">
                <div style="flex: 1; min-width: 250px; display: flex; flex-direction: column; gap: 6px;">
                    <label class="filter-label" style="font-weight: 800; color: #1e293b;">Pilih Pelajar Untuk Laporan Individu</label>
                    <select id="studentSelect" class="filter-input" onchange="renderIndividualReport(this.value)" style="border: 2px solid #1e293b; background: #ffffff;">
                        <option value="">-- Pilih Pelajar --</option>
                        <?php foreach ($students as $s): ?>
                            <option value="<?= $s['UserID'] ?>"><?= htmlspecialchars($s['Name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <button onclick="downloadIndividualReportPDF()" class="btn-action btn-charcoal" style="height: 40px; font-size: 13.5px; box-shadow: 0 4px 10px rgba(30, 41, 59, 0.15);">
                        <i class="fas fa-file-pdf"></i> Muat Turun PDF Laporan
                    </button>
                </div>
            </div>

            <!-- Content Checklist Section Filters -->
            <div class="checkbox-filters-group">
                <label class="filter-label" style="color: #d97706; font-size: 11.5px;"><i class="fas fa-filter"></i> Penapis Bahagian Kandungan (Tapis Apa Yang Ingin Dipapar/Dicetak)</label>
                <div class="checkbox-grid">
                    <label class="checkbox-item">
                        <input type="checkbox" id="chkProfile" checked onchange="toggleReportSection('secProfile', this.checked)">
                        <span>1. Maklumat Pelajar & KPI</span>
                    </label>
                    <label class="checkbox-item">
                        <input type="checkbox" id="chkAttendance" checked onchange="toggleReportSection('secAttendance', this.checked)">
                        <span>2. Rekod Kehadiran Bulanan</span>
                    </label>
                    <label class="checkbox-item">
                        <input type="checkbox" id="chkQuizzes" checked onchange="toggleReportSection('secQuizzes', this.checked)">
                        <span>3. Keputusan Ujian & Kuiz</span>
                    </label>
                    <label class="checkbox-item">
                        <input type="checkbox" id="chkAssignments" checked onchange="toggleReportSection('secAssignments', this.checked)">
                        <span>4. Keputusan & Status Tugasan</span>
                    </label>
                    <label class="checkbox-item">
                        <input type="checkbox" id="chkActivities" checked onchange="toggleReportSection('secActivities', this.checked)">
                        <span>5. Log Aktiviti Terakhir</span>
                    </label>
                    <label class="checkbox-item">
                        <input type="checkbox" id="chkComment" checked onchange="toggleReportSection('secComment', this.checked)">
                        <span>6. Ulasan Instruktur & Cadangan</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Rendered Report Content -->
        <div id="individualReportCard" class="report-paper" style="display: none;">
            <!-- Loaded dynamically in JS -->
        </div>

        <!-- Empty state before selection -->
        <div id="individualReportEmpty" class="report-empty-state">
            <i class="fas fa-user-circle"></i>
            <p>Sila pilih seorang pelajar di atas untuk menjana Laporan Analitik Individu.</p>
        </div>
    </div>

</div>

<!-- ───────────────────────────────────────────────────────────── -->
<!-- JAVASCRIPT LOGIC -->
<!-- ───────────────────────────────────────────────────────────── -->
<script>
// JSON Encoded Data from PHP
const studentsData = <?= json_encode(array_values($students)) ?>;
const allAssignments = <?= json_encode($allAssignments) ?>;
const totalLessons = <?= $totalLessons ?>;
const instructorName = "<?= addslashes($instructorName) ?>";

// Initial load
document.addEventListener('DOMContentLoaded', () => {
    applyFilters();
});

// Switching Tab Logic
function switchTab(tabId) {
    // Buttons toggle
    document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
    const activeBtn = document.getElementById(`btnTab-${tabId}`);
    if (activeBtn) activeBtn.classList.add('active');

    // Panels toggle
    document.querySelectorAll('.tab-panel').forEach(panel => panel.classList.remove('active'));
    document.getElementById(`panel-${tabId}`).classList.add('active');

    // Hide/Show Filter Card depending on the Tab
    const filterSec = document.getElementById('filterSection');
    if (tabId === 'individual') {
        filterSec.style.display = 'none';
    } else {
        filterSec.style.display = 'block';
    }
}

// Helpers
function getPerformanceStatus(score) {
    if (score >= 80) return 'Excellent';
    if (score >= 60) return 'Good';
    if (score >= 40) return 'Average';
    return 'At Risk';
}

function getAvatarClass(name) {
    const char = name.charAt(0).toUpperCase();
    if ('ABCDEFG'.includes(char)) return 'avatar-gold';
    if ('HIJKLMN'.includes(char)) return 'avatar-charcoal';
    return 'avatar-teal';
}

function escapeHtml(text) {
    if (!text) return '';
    return text
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#039;");
}

function formatDate(dateStr, includeTime = false) {
    if (!dateStr) return '-';
    const d = new Date(dateStr.replace(/-/g, "/")); // replace dashes to work across browsers
    if (isNaN(d.getTime())) return dateStr;
    const day = String(d.getDate()).padStart(2, '0');
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const year = d.getFullYear();
    
    if (includeTime) {
        let hours = d.getHours();
        const minutes = String(d.getMinutes()).padStart(2, '0');
        const ampm = hours >= 12 ? 'PM' : 'AM';
        hours = hours % 12;
        hours = hours ? hours : 12;
        return `${day}/${month}/${year} ${hours}:${minutes} ${ampm}`;
    }
    return `${day}/${month}/${year}`;
}

// Filtering & Sorting function
function applyFilters() {
    const query = document.getElementById('searchQuery').value.toLowerCase().trim();
    const status = document.getElementById('statusFilter').value;
    const sortBy = document.getElementById('sortFilter').value;

    let list = [...studentsData];

    // Search filter
    if (query) {
        list = list.filter(s => s.Name.toLowerCase().includes(query) || s.Email.toLowerCase().includes(query));
    }

    // Status filter
    if (status) {
        list = list.filter(s => getPerformanceStatus(s.QuizAverage) === status);
    }

    // Sorting
    if (sortBy === 'prestasi_tinggi') {
        list.sort((a, b) => b.QuizAverage - a.QuizAverage || a.Name.localeCompare(b.Name));
    } else if (sortBy === 'prestasi_rendah') {
        list.sort((a, b) => a.QuizAverage - b.QuizAverage || a.Name.localeCompare(b.Name));
    } else if (sortBy === 'paling_aktif') {
        list.sort((a, b) => b.ActivityCount - a.ActivityCount || a.Name.localeCompare(b.Name));
    } else if (sortBy === 'kurang_aktif') {
        list.sort((a, b) => a.ActivityCount - b.ActivityCount || a.Name.localeCompare(b.Name));
    } else if (sortBy === 'kemajuan_tinggi') {
        list.sort((a, b) => b.CompletedLessons - a.CompletedLessons || a.Name.localeCompare(b.Name));
    } else if (sortBy === 'kemajuan_rendah') {
        list.sort((a, b) => a.CompletedLessons - b.CompletedLessons || a.Name.localeCompare(b.Name));
    }

    // Update count badges
    const totalCount = studentsData.length;
    const filteredCount = list.length;
    document.getElementById('summaryCountBadge').textContent = `Menunjukkan ${filteredCount} drpd ${totalCount} pelajar`;
    document.getElementById('attendanceCountBadge').textContent = `Menunjukkan ${filteredCount} drpd ${totalCount} pelajar`;
    document.getElementById('matrixCountBadge').textContent = `Menunjukkan ${filteredCount} drpd ${totalCount} pelajar`;

    // Render tables
    renderSummaryTable(list);
    renderAttendanceTable(list);
    renderMatrixTable(list);
}

function resetFilters() {
    document.getElementById('searchQuery').value = '';
    document.getElementById('statusFilter').value = '';
    document.getElementById('sortFilter').value = 'prestasi_tinggi';
    applyFilters();
}

// ─────────────────────────────────────────────────────────────
// RENDERERS FOR LISTS
// ─────────────────────────────────────────────────────────────

// Tab 1: Summary Table
function renderSummaryTable(list) {
    const tbody = document.getElementById('summaryTableBody');
    if (list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" style="padding: 40px; text-align: center; color: #94a3b8;"><i class="fas fa-users-slash" style="font-size: 32px; opacity: 0.3; margin-bottom: 8px; display: block;"></i>Tiada pelajar dijumpai.</td></tr>`;
        return;
    }
    
    tbody.innerHTML = list.map(s => {
        const progressPercent = totalLessons > 0 ? Math.round((s.CompletedLessons / totalLessons) * 100) : 0;
        const perf = getPerformanceStatus(s.QuizAverage);
        
        let badgeClass = 'badge-red';
        if (perf === 'Excellent') badgeClass = 'badge-green';
        else if (perf === 'Good') badgeClass = 'badge-blue';
        else if (perf === 'Average') badgeClass = 'badge-amber';

        return `
            <tr>
                <td>
                    <div class="s-cell-info">
                        <div class="table-student-avatar ${getAvatarClass(s.Name)}">${s.Name.charAt(0).toUpperCase()}</div>
                        <div>
                            <div class="s-cell-name">${escapeHtml(s.Name)}</div>
                            <div class="s-cell-email">${escapeHtml(s.Email)}</div>
                        </div>
                    </div>
                </td>
                <td>
                    <div class="progress-cell-wrap">
                        <div class="progress-meta-text">
                            <span>${s.CompletedLessons}/${totalLessons} Topik</span>
                            <span>${progressPercent}%</span>
                        </div>
                        <div class="progress-bar-wrap">
                            <div class="progress-bar-fill" style="width: ${progressPercent}%;"></div>
                        </div>
                    </div>
                </td>
                <td style="font-weight: 700; font-size: 14px;">${Number(s.QuizAverage).toFixed(1)}%</td>
                <td style="font-weight: 600; color: #475569;">${s.SubmittedAssignments} / ${allAssignments.length}</td>
                <td><span class="badge ${badgeClass}">${perf === 'Excellent' ? 'Cemerlang' : perf === 'Good' ? 'Baik' : perf === 'Average' ? 'Sederhana' : 'Berisiko'}</span></td>
                <td style="text-align: center;">
                    <button onclick="goToIndividualReport(${s.UserID})" class="btn-table-action">
                        <i class="fas fa-file-alt"></i> Lihat Laporan
                    </button>
                </td>
            </tr>
        `;
    }).join('');
}

// Tab 2: Attendance Table
function renderAttendanceTable(list) {
    const tbody = document.getElementById('attendanceTableBody');
    if (list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" style="padding: 40px; text-align: center; color: #94a3b8;"><i class="fas fa-users-slash" style="font-size: 32px; opacity: 0.3; margin-bottom: 8px; display: block;"></i>Tiada pelajar dijumpai.</td></tr>`;
        return;
    }

    tbody.innerHTML = list.map(s => {
        let attBadgeClass = 'badge-red';
        let attStatus = 'Perlu Perhatian';
        if (s.AttendanceRate >= 75) {
            attBadgeClass = 'badge-green';
            attStatus = 'Sangat Baik';
        } else if (s.AttendanceRate >= 50) {
            attBadgeClass = 'badge-amber';
            attStatus = 'Sederhana';
        }

        return `
            <tr>
                <td>
                    <div class="s-cell-info">
                        <div class="table-student-avatar ${getAvatarClass(s.Name)}">${s.Name.charAt(0).toUpperCase()}</div>
                        <div>
                            <div class="s-cell-name">${escapeHtml(s.Name)}</div>
                            <div class="s-cell-email">${escapeHtml(s.Email)}</div>
                        </div>
                    </div>
                </td>
                <td style="font-weight: 700;">${s.AttendanceDays} Hari</td>
                <td style="font-weight: 700; color: #0f172a;">${s.AttendanceRate}%</td>
                <td style="font-size: 12px; color: #475569;">${s.LastActivity ? formatDate(s.LastActivity, true) : '<span style="color:#94a3b8; font-style:italic;">Tiada Rekod</span>'}</td>
                <td><span class="badge ${attBadgeClass}">${attStatus}</span></td>
            </tr>
        `;
    }).join('');
}

// Tab 3: Matrix Table
function renderMatrixTable(list) {
    const headerRow = document.getElementById('matrixHeaderRow');
    const tbody = document.getElementById('matrixTableBody');

    // Build assignment header cells
    headerRow.innerHTML = `<th>Pelajar</th>` + allAssignments.map(a => `
        <th style="font-size: 10px; max-width: 120px; word-wrap: break-word;">${escapeHtml(a.Title)}</th>
    `).join('');

    if (list.length === 0) {
        tbody.innerHTML = `<tr><td colspan="${allAssignments.length + 1}" style="padding: 40px; text-align: center; color: #94a3b8;"><i class="fas fa-users-slash" style="font-size: 32px; opacity: 0.3; margin-bottom: 8px; display: block;"></i>Tiada data pelajar.</td></tr>`;
        return;
    }

    tbody.innerHTML = list.map(s => {
        const assignmentCells = allAssignments.map(a => {
            const statusData = s.Assignments[a.AssignmentID];
            let cellHtml = `<span class="matrix-status-unsubmitted"><i class="fas fa-times-circle"></i> Belum</span>`;
            if (statusData.Status === 'Graded') {
                cellHtml = `<span class="matrix-status-graded"><i class="fas fa-check-circle"></i> Gred: ${escapeHtml(statusData.Grade)}</span>`;
            } else if (statusData.Status === 'Pending') {
                cellHtml = `<span class="matrix-status-pending"><i class="fas fa-clock"></i> Semak</span>`;
            }
            return `<td class="matrix-cell">${cellHtml}</td>`;
        }).join('');

        return `
            <tr>
                <td>
                    <div class="s-cell-info">
                        <div class="table-student-avatar ${getAvatarClass(s.Name)}">${s.Name.charAt(0).toUpperCase()}</div>
                        <div>
                            <div class="s-cell-name" style="font-size: 13px;">${escapeHtml(s.Name)}</div>
                        </div>
                    </div>
                </td>
                ${assignmentCells}
            </tr>
        `;
    }).join('');
}

// Switching to individual report with click
function goToIndividualReport(userId) {
    switchTab('individual');
    const select = document.getElementById('studentSelect');
    select.value = userId;
    renderIndividualReport(userId);
}

// ─────────────────────────────────────────────────────────────
// RENDERERS FOR INDIVIDUAL STUDENT REPORT
// ─────────────────────────────────────────────────────────────
function renderIndividualReport(studentId) {
    const reportCard = document.getElementById('individualReportCard');
    const emptyState = document.getElementById('individualReportEmpty');
    
    if (!studentId) {
        reportCard.style.display = 'none';
        emptyState.style.display = 'block';
        return;
    }

    const student = studentsData.find(s => s.UserID == studentId);
    if (!student) return;

    emptyState.style.display = 'none';
    reportCard.style.display = 'block';

    const completionRate = totalLessons > 0 ? Math.round((student.CompletedLessons / totalLessons) * 100) : 0;
    
    // Auto Recommendation logic
    let systemRec = 'Pelajar menunjukkan prestasi yang memuaskan. Disarankan untuk memperbanyakkan latihan ujian dan menyemak kembali konsep yang kurang mantap untuk meningkatkan keputusan gred.';
    if (student.QuizAverage >= 80) {
        systemRec = 'Pelajar menunjukkan prestasi yang sangat cemerlang. Disarankan untuk meneruskan momentum pembelajaran ini dan bersedia menjadi pembimbing rakan sebaya (mentor) di dalam forum perbincangan.';
    } else if (student.QuizAverage < 50) {
        systemRec = 'Pelajar memerlukan sokongan tambahan segera. Pelajar perlu memberi lebih fokus kepada topik yang mempunyai markah rendah, mengulang kaji nota rujukan, dan berjumpa pengajar untuk bimbingan tambahan.';
    }

    reportCard.innerHTML = `
        <!-- Report Header -->
        <div class="report-header">
            <div class="report-header-logo"><i class="fas fa-graduation-cap"></i></div>
            <h1 class="report-header-title">Laporan Pembelajaran & Prestasi Pelajar</h1>
            <p class="report-header-subtitle">Sistem Pembelajaran Berasaskan Web PAMind &mdash; Pengajian Am</p>
        </div>

        <!-- Section 1: Profil & Ringkasan -->
        <div id="secProfile" class="report-section">
            <div class="r-sec-title"><i class="fas fa-user-tag"></i> 1. Maklumat Pelajar & Ringkasan KPI</div>
            <div class="info-block-grid">
                <div class="info-block-item">
                    <span class="info-block-label">Nama Pelajar</span>
                    <span class="info-block-val">${escapeHtml(student.Name)}</span>
                </div>
                <div class="info-block-item">
                    <span class="info-block-label">E-mel Pelajar</span>
                    <span class="info-block-val">${escapeHtml(student.Email)}</span>
                </div>
                <div class="info-block-item">
                    <span class="info-block-label">Kadar Kehadiran (30 Hari)</span>
                    <span class="info-block-val">${student.AttendanceRate}% (${student.AttendanceDays} Hari Aktif)</span>
                </div>
                <div class="info-block-item">
                    <span class="info-block-label">Instruktur Penyemak</span>
                    <span class="info-block-val">${escapeHtml(instructorName)}</span>
                </div>
            </div>

            <div class="summary-cards-grid">
                <div class="summary-card">
                    <div class="summary-card-val">${completionRate}%</div>
                    <div class="summary-card-label">Progress Belajar</div>
                    <div class="summary-card-desc">Topik Rujukan Selesai</div>
                </div>
                <div class="summary-card">
                    <div class="summary-card-val">${Number(student.QuizAverage).toFixed(1)}%</div>
                    <div class="summary-card-label">Purata Kuiz</div>
                    <div class="summary-card-desc">Ujian Portal</div>
                </div>
                <div class="summary-card">
                    <div class="summary-card-val">${student.SubmittedAssignments}/${allAssignments.length}</div>
                    <div class="summary-card-label">Tugasan Selesai</div>
                    <div class="summary-card-desc">Serahan Modul</div>
                </div>
                <div class="summary-card">
                    <div class="summary-card-val" style="font-size: 11px; padding-top: 4px; margin-bottom: 5px;">${student.LastActivity ? formatDate(student.LastActivity) : 'Tiada'}</div>
                    <div class="summary-card-label">Aktiviti Terakhir</div>
                    <div class="summary-card-desc">Tarikh Akses Portal</div>
                </div>
            </div>
        </div>

        <!-- Section 2: Kehadiran -->
        <div id="secAttendance" class="report-section">
            <div class="r-sec-title"><i class="fas fa-calendar-check"></i> 2. Rekod Kehadiran & Keaktifan Portal</div>
            <div class="progress-details-wrap">
                <div class="prog-metrics-grid" style="flex: 1;">
                    <div class="prog-metric-box">
                        <div class="pmb-label">Jumlah Hari Aktif (30 Hari)</div>
                        <div class="pmb-val">${student.AttendanceDays} / 30 Hari</div>
                    </div>
                    <div class="prog-metric-box">
                        <div class="pmb-label">Kadar Kehadiran Bulanan</div>
                        <div class="pmb-val" style="color: ${student.AttendanceRate >= 75 ? '#087f5b' : student.AttendanceRate >= 50 ? '#f59f00' : '#fa5252'};">${student.AttendanceRate}%</div>
                    </div>
                    <div class="prog-metric-box">
                        <div class="pmb-label">Jumlah Kekerapan Log Masuk</div>
                        <div class="pmb-val">${student.ActivityCount} Akses</div>
                    </div>
                </div>
                <div class="attendance-status-badge">
                    <span class="badge ${student.AttendanceRate >= 75 ? 'badge-green' : student.AttendanceRate >= 50 ? 'badge-amber' : 'badge-red'}">
                        ${student.AttendanceRate >= 75 ? 'Sangat Memuaskan' : student.AttendanceRate >= 50 ? 'Sederhana' : 'Perlu Perhatian'}
                    </span>
                </div>
            </div>
        </div>

        <!-- Section 3: Prestasi Ujian -->
        <div id="secQuizzes" class="report-section">
            <div class="r-sec-title"><i class="fas fa-clipboard-question"></i> 3. Prestasi Ujian & Kuiz</div>
            ${student.Quizzes.length === 0 ? `
                <div class="report-empty-inline">Belum ada rekod ujian diselesaikan di portal.</div>
            ` : `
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
                        ${student.Quizzes.map(q => `
                            <tr>
                                <td style="font-weight: 700;">${escapeHtml(q.Title)}</td>
                                <td>Semester ${escapeHtml(q.Semester)}</td>
                                <td>${Number(q.EarnedPoints).toFixed(1)} / ${Number(q.TotalPoints).toFixed(1)} mkh</td>
                                <td><span class="badge ${q.Percentage >= 50 ? 'badge-green' : 'badge-red'}">${Number(q.Percentage).toFixed(1)}%</span></td>
                                <td>${formatDate(q.FinishedAt)}</td>
                            </tr>
                        `).join('')}
                        <tr style="background: #f8fafc; font-weight: 800;">
                            <td colspan="3" style="text-align: right; font-size: 11px; text-transform: uppercase;">Purata Keseluruhan Ujian:</td>
                            <td colspan="2" style="color: #d97706; font-size: 13.5px;">${Number(student.QuizAverage).toFixed(1)}%</td>
                        </tr>
                    </tbody>
                </table>
            `}
        </div>

        <!-- Section 4: Prestasi Tugasan -->
        <div id="secAssignments" class="report-section">
            <div class="r-sec-title"><i class="fas fa-tasks"></i> 4. Keputusan & Status Tugasan Modul</div>
            ${allAssignments.length === 0 ? `
                <div class="report-empty-inline">Tiada tugasan diterbitkan buat masa ini.</div>
            ` : `
                <table class="pdf-data-table">
                    <thead>
                        <tr>
                            <th>Nama Tugasan</th>
                            <th>Status Serahan</th>
                            <th>Tarikh Serahan</th>
                            <th>Gred / Markah</th>
                            <th>Maklum Balas Guru</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${allAssignments.map(a => {
                            const sa = student.Assignments[a.AssignmentID];
                            let statusBadge = '<span class="badge badge-red">Belum Dihantar</span>';
                            if (sa.Status === 'Graded') {
                                statusBadge = `<span class="badge badge-green">Dinilai (Gred: ${escapeHtml(sa.Grade)})</span>`;
                            } else if (sa.Status === 'Pending') {
                                statusBadge = '<span class="badge badge-amber">Menunggu Semakan</span>';
                            }
                            return `
                                <tr>
                                    <td style="font-weight: 700;">${escapeHtml(a.Title)}</td>
                                    <td>${statusBadge}</td>
                                    <td>${sa.SubmissionDate ? formatDate(sa.SubmissionDate) : '-'}</td>
                                    <td style="font-weight: 700; color: #1e293b;">${sa.Grade ? escapeHtml(sa.Grade) : '-'}</td>
                                    <td style="font-size: 12px; font-style: italic; color: #64748b;">${sa.Feedback ? escapeHtml(sa.Feedback) : 'Tiada maklum balas bertulis.'}</td>
                                </tr>
                            `;
                        }).join('')}
                    </tbody>
                </table>
            `}
        </div>

        <!-- Section 5: Log Aktiviti -->
        <div id="secActivities" class="report-section">
            <div class="r-sec-title"><i class="fas fa-history"></i> 5. Log Aktiviti Terakhir Pelajar</div>
            ${student.Activities.length === 0 ? `
                <div class="report-empty-inline">Tiada aktiviti dikesan di portal.</div>
            ` : `
                <ul class="timeline-list">
                    ${student.Activities.map(act => {
                        let dotClass = 'dot-login';
                        if (act.ActivityType.toLowerCase().includes('tugasan') || act.ActivityType.toLowerCase().includes('assignment')) {
                            dotClass = 'dot-assignment';
                        } else if (act.ActivityType.toLowerCase().includes('ujian') || act.ActivityType.toLowerCase().includes('kuiz') || act.ActivityType.toLowerCase().includes('test')) {
                            dotClass = 'dot-test';
                        }
                        return `
                            <li class="timeline-row">
                                <div class="timeline-dot ${dotClass}"></div>
                                <div class="timeline-info">
                                    <span class="timeline-title">${escapeHtml(act.ActivityType)}</span>
                                    <span class="timeline-time">${formatDate(act.ActivityDateTime, true)}</span>
                                </div>
                            </li>
                        `;
                    }).join('')}
                </ul>
            `}
        </div>

        <!-- Section 6: Ulasan Guru -->
        <div id="secComment" class="report-section">
            <div class="r-sec-title"><i class="fas fa-comment-dots"></i> 6. Ulasan Instruktur & Cadangan Tindakan</div>
            
            <!-- Editor Box (Hidden during PDF print) -->
            <div class="comment-editor-box" data-html2pdf-ignore>
                <textarea id="instructorCommentTextarea" class="comment-textarea" placeholder="Tulis ulasan prestasi, motivasi, atau cadangan bimbingan khusus untuk pelajar ini...">${escapeHtml(student.SavedComment)}</textarea>
                <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 8px;">
                    <button onclick="saveInstructorComment(${student.UserID})" class="btn-save-comment">
                        <i class="fas fa-save"></i> Simpan Ulasan
                    </button>
                    <span id="commentSaveStatus" class="comment-status"></span>
                </div>
            </div>
            
            <!-- Print Comment Box (Shown in PDF/print mode) -->
            <div class="print-comment-block" id="pdfCommentBlock">
                <strong>Ulasan Instruktur:</strong><br>
                ${student.SavedComment ? escapeHtml(student.SavedComment).replace(/\n/g, '<br>') : 'Tiada ulasan bertulis disediakan.'}
            </div>

            <div class="rec-box" style="margin-top: 16px;">
                <strong>Cadangan Tindakan Berasaskan Sistem (Syor Automatik):</strong><br>
                ${systemRec}
            </div>
        </div>
    `;

    // Apply the active checkbox filters immediately to render current state
    applyReportSectionToggles();
}

// Save comments with AJAX
function saveInstructorComment(studentId) {
    const comment = document.getElementById('instructorCommentTextarea').value.trim();
    const statusSpan = document.getElementById('commentSaveStatus');
    
    statusSpan.innerHTML = '<span style="color: #64748b;"><i class="fas fa-spinner fa-spin"></i> Menyimpan...</span>';
    
    const formData = new FormData();
    formData.append('action', 'save_comment');
    formData.append('student_id', studentId);
    formData.append('comment', comment);
    
    fetch('reports.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            statusSpan.innerHTML = '<span style="color: #087f5b;"><i class="fas fa-check"></i> Disimpan!</span>';
            
            // Sync comment locally
            const student = studentsData.find(s => s.UserID == studentId);
            if (student) {
                student.SavedComment = comment;
                const pdfCommentBlock = document.getElementById('pdfCommentBlock');
                if (pdfCommentBlock) {
                    pdfCommentBlock.innerHTML = `<strong>Ulasan Instruktur:</strong><br>${escapeHtml(comment).replace(/\n/g, '<br>')}`;
                }
            }
            setTimeout(() => { statusSpan.innerHTML = ''; }, 2500);
        } else {
            statusSpan.innerHTML = `<span style="color: #fa5252;"><i class="fas fa-times"></i> ${escapeHtml(data.message)}</span>`;
        }
    })
    .catch(err => {
        statusSpan.innerHTML = '<span style="color: #fa5252;"><i class="fas fa-times"></i> Ralat sambungan.</span>';
    });
}

// Toggle section visibility based on checkbox status
function toggleReportSection(sectionId, isChecked) {
    const el = document.getElementById(sectionId);
    if (el) {
        if (isChecked) {
            el.style.display = 'block';
            el.removeAttribute('data-html2pdf-ignore');
        } else {
            el.style.display = 'none';
            el.setAttribute('data-html2pdf-ignore', ''); // Skip in PDF
        }
    }
}

// Apply checkboxes state to the currently rendered individual report
function applyReportSectionToggles() {
    toggleReportSection('secProfile', document.getElementById('chkProfile').checked);
    toggleReportSection('secAttendance', document.getElementById('chkAttendance').checked);
    toggleReportSection('secQuizzes', document.getElementById('chkQuizzes').checked);
    toggleReportSection('secAssignments', document.getElementById('chkAssignments').checked);
    toggleReportSection('secActivities', document.getElementById('chkActivities').checked);
    toggleReportSection('secComment', document.getElementById('chkComment').checked);
}

// ─────────────────────────────────────────────────────────────
// EXPORT & PDF GENERATORS
// ─────────────────────────────────────────────────────────────

// Tab 1: Export to CSV
function exportToCSV() {
    const searchQueryVal = document.getElementById('searchQuery').value.toLowerCase().trim();
    const statusFilterVal = document.getElementById('statusFilter').value;

    let filteredList = [...studentsData];
    if (searchQueryVal) {
        filteredList = filteredList.filter(s => s.Name.toLowerCase().includes(searchQueryVal) || s.Email.toLowerCase().includes(searchQueryVal));
    }
    if (statusFilterVal) {
        filteredList = filteredList.filter(s => getPerformanceStatus(s.QuizAverage) === statusFilterVal);
    }

    let csvContent = "data:text/csv;charset=utf-8,\uFEFF"; // UTF-8 BOM to open correctly in Excel
    csvContent += "Nama Pelajar,E-mel Pelajar,Jumlah Topik Selesai,Jumlah Topik,Purata Ujian (%),Tugasan Selesai,Jumlah Tugasan,Status Prestasi\r\n";
    
    filteredList.forEach(s => {
        const progressPercent = totalLessons > 0 ? Math.round((s.CompletedLessons / totalLessons) * 100) : 0;
        const perf = getPerformanceStatus(s.QuizAverage);
        const nameEscaped = s.Name.replace(/"/g, '""');
        const emailEscaped = s.Email.replace(/"/g, '""');
        
        csvContent += `"${nameEscaped}","${emailEscaped}",${s.CompletedLessons},${totalLessons},${Number(s.QuizAverage).toFixed(1)},${s.SubmittedAssignments},${allAssignments.length},"${perf}"\r\n`;
    });
    
    const encodedUri = encodeURI(csvContent);
    const link = document.createElement("a");
    link.setAttribute("href", encodedUri);
    link.setAttribute("download", "Laporan_Ringkasan_Prestasi_Kelas.csv");
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}

// Tab 1: Export Full Class List PDF
function downloadClassReportPDF() {
    const searchQueryVal = document.getElementById('searchQuery').value.toLowerCase().trim();
    const statusFilterVal = document.getElementById('statusFilter').value;

    let filteredList = [...studentsData];
    if (searchQueryVal) {
        filteredList = filteredList.filter(s => s.Name.toLowerCase().includes(searchQueryVal) || s.Email.toLowerCase().includes(searchQueryVal));
    }
    if (statusFilterVal) {
        filteredList = filteredList.filter(s => getPerformanceStatus(s.QuizAverage) === statusFilterVal);
    }

    const element = document.createElement('div');
    element.className = 'report-paper';
    element.style.padding = '30px 40px';
    element.innerHTML = `
        <div class="report-header">
            <div class="report-header-logo"><i class="fas fa-graduation-cap"></i></div>
            <h1 class="report-header-title" style="font-size: 20px;">Laporan Prestasi Keseluruhan Kelas</h1>
            <p class="report-header-subtitle">Portal PAMind &mdash; Pengajian Am &bull; Penilaian Pengajar</p>
        </div>
        <table class="pdf-data-table" style="font-size: 11.5px;">
            <thead>
                <tr>
                    <th>Nama Pelajar</th>
                    <th>E-mel</th>
                    <th>Kemajuan Topik</th>
                    <th>Purata Ujian</th>
                    <th>Tugasan Selesai</th>
                    <th>Aktiviti Terakhir</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                ${filteredList.map(s => {
                    const progressPercent = totalLessons > 0 ? Math.round((s.CompletedLessons / totalLessons) * 100) : 0;
                    const perf = getPerformanceStatus(s.QuizAverage);
                    return `
                        <tr>
                            <td style="font-weight: 700;">${escapeHtml(s.Name)}</td>
                            <td>${escapeHtml(s.Email)}</td>
                            <td>${s.CompletedLessons}/${totalLessons} (${progressPercent}%)</td>
                            <td style="font-weight: 700;">${Number(s.QuizAverage).toFixed(1)}%</td>
                            <td>${s.SubmittedAssignments}/${allAssignments.length}</td>
                            <td>${s.LastActivity ? formatDate(s.LastActivity) : '-'}</td>
                            <td><strong>${perf}</strong></td>
                        </tr>
                    `;
                }).join('')}
            </tbody>
        </table>
    `;

    const opt = {
        margin:       [0.4, 0.4],
        filename:     'Laporan_Prestasi_Keseluruhan_Kelas.pdf',
        image:        { type: 'jpeg', quality: 0.98 },
        html2canvas:  { scale: 2, useCORS: true },
        jsPDF:        { unit: 'in', format: 'letter', orientation: 'landscape' }
    };
    html2pdf().set(opt).from(element).save();
}

// Tab 4: Export Individual Student PDF
function downloadIndividualReportPDF() {
    const studentId = document.getElementById('studentSelect').value;
    if (!studentId) {
        alert("Sila pilih seorang pelajar daripada senarai terlebih dahulu.");
        return;
    }
    
    const student = studentsData.find(s => s.UserID == studentId);
    if (!student) return;

    // Apply toggles before capture
    applyReportSectionToggles();

    const element = document.getElementById('individualReportCard');
    const opt = {
        margin:       [0.5, 0.5],
        filename:     `Laporan_Prestasi_${student.Name.trim().replace(/\s+/g, '_')}.pdf`,
        image:        { type: 'jpeg', quality: 0.98 },
        html2canvas:  { scale: 2, useCORS: true },
        jsPDF:        { unit: 'in', format: 'letter', orientation: 'portrait' }
    };
    html2pdf().set(opt).from(element).save();
}
</script>

<?php include '../includes/layout_bottom.php'; ?>
