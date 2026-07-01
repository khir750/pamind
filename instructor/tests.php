<?php
session_start();
require_once '../auth/db.php';

// Auth guard
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor');
    exit;
}

$instructorId = $_SESSION['user_id'];
$msg = '';
$err = '';

// Helper to update test stats (MaxScore and NumQuestions)
function syncTestStats($conn, $testId) {
    $stmt = $conn->prepare("SELECT COUNT(*) as qcount, SUM(Points) as pts FROM test_question WHERE TestID = ?");
    $stmt->bind_param("i", $testId);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    $qcount = $res['qcount'] ?? 0;
    $pts = $res['pts'] ?? 0.00;
    $stmt->close();

    $stmt2 = $conn->prepare("UPDATE test SET NumQuestions = ?, MaxScore = ? WHERE TestID = ?");
    $stmt2->bind_param("idi", $qcount, $pts, $testId);
    $stmt2->execute();
    $stmt2->close();
}

// Helper for letter grades mapping
function getGradeLetter($pct) {
    if ($pct >= 90) return 'A+';
    if ($pct >= 80) return 'A';
    if ($pct >= 70) return 'B';
    if ($pct >= 60) return 'C';
    if ($pct >= 50) return 'D';
    return 'F';
}

// -- Handle POST actions ------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Create / Edit Test
    if ($action === 'save_test') {
        $testId        = isset($_POST['test_id']) ? (int)$_POST['test_id'] : 0;
        $title         = trim($_POST['title'] ?? '');
        $semester      = (int)($_POST['semester'] ?? 1);
        $testType      = trim($_POST['test_type'] ?? 'MCQ');
        $dateAvailable = !empty($_POST['date_available']) ? $_POST['date_available'] : null;
        $weight        = strlen($_POST['weight'] ?? '') ? (float)$_POST['weight'] : null;
        $duration      = (int)($_POST['duration'] ?? 30);
        $description   = trim($_POST['description'] ?? '');
        $isActive      = isset($_POST['is_active']) ? 1 : 0;

        if (!$title || !$semester) {
            $err = 'Test title and semester are required.';
        } else {
            if ($testId > 0) {
                // Edit existing test
                $stmt = $conn->prepare("UPDATE test SET Title = ?, Semester = ?, TestType = ?, DateAvailable = ?, Weight = ?, Duration = ?, Description = ?, IsActive = ? WHERE TestID = ?");
                $stmt->bind_param("sisssdiii", $title, $semester, $testType, $dateAvailable, $weight, $duration, $description, $isActive, $testId);
                if ($stmt->execute()) {
                    $msg = 'Test updated successfully!';
                    logActivity($conn, $instructorId, "Updated class test: $title (Sem $semester)", null, $testId);
                } else {
                    $err = 'Error updating test: ' . $conn->error;
                }
                $stmt->close();
            } else {
                // Create new test
                $stmt = $conn->prepare("INSERT INTO test (Title, Semester, TestType, DateAvailable, Weight, Duration, Description, IsActive, MaxScore, NumQuestions) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0.00, 0)");
                $stmt->bind_param("sisssdii", $title, $semester, $testType, $dateAvailable, $weight, $duration, $description, $isActive);
                if ($stmt->execute()) {
                    $newTestId = $conn->insert_id;
                    $msg = 'Test created successfully! You can now add questions.';
                    logActivity($conn, $instructorId, "Created class test: $title (Sem $semester)", null, $newTestId);
                    header("Location: tests.php?tab=questions&test_id=$newTestId&msg=" . urlencode($msg));
                    exit;
                } else {
                    $err = 'Error creating test: ' . $conn->error;
                }
                $stmt->close();
            }
        }
    }
    // Delete Test
    elseif ($action === 'delete_test') {
        $testId = (int)$_POST['test_id'];
        $stmt = $conn->prepare("DELETE FROM test WHERE TestID = ?");
        $stmt->bind_param("i", $testId);
        if ($stmt->execute()) {
            $msg = 'Test deleted successfully.';
            logActivity($conn, $instructorId, "Deleted class test ID: $testId");
        } else {
            $err = 'Error deleting test: ' . $conn->error;
        }
        $stmt->close();
        header("Location: tests.php?tab=tests&msg=" . urlencode($msg) . "&err=" . urlencode($err));
        exit;
    }
    // Save Question (Create / Update)
    elseif ($action === 'save_question') {
        $testId       = (int)($_POST['test_id'] ?? 0);
        $questionId   = isset($_POST['question_id']) ? (int)$_POST['question_id'] : 0;
        $questionText = trim($_POST['question_text'] ?? '');
        $questionType = trim($_POST['question_type'] ?? 'MCQ');
        $points       = (float)($_POST['points'] ?? 1.00);
        $orderNum     = (int)($_POST['order_num'] ?? 1);
        $explanation  = trim($_POST['explanation'] ?? '');

        // Determine options and correct answer
        $optionA = null;
        $optionB = null;
        $optionC = null;
        $optionD = null;
        $correctAnswer = '';

        if ($questionType === 'MCQ') {
            $optionA = trim($_POST['option_a'] ?? '');
            $optionB = trim($_POST['option_b'] ?? '');
            $optionC = trim($_POST['option_c'] ?? '');
            $optionD = trim($_POST['option_d'] ?? '');
            $correctAnswer = trim($_POST['correct_mcq'] ?? 'A');
        } elseif ($questionType === 'TrueFalse') {
            $optionA = 'True';
            $optionB = 'False';
            $correctAnswer = trim($_POST['correct_tf'] ?? 'True');
        }

        if (!$questionText) {
            $err = 'Question text is required.';
        } else {
            if ($questionId > 0) {
                // Edit question
                $stmt = $conn->prepare("UPDATE test_question SET QuestionText = ?, QuestionType = ?, OptionA = ?, OptionB = ?, OptionC = ?, OptionD = ?, CorrectAnswer = ?, Explanation = ?, Points = ?, OrderNum = ? WHERE QuestionID = ?");
                $stmt->bind_param("ssssssssdii", $questionText, $questionType, $optionA, $optionB, $optionC, $optionD, $correctAnswer, $explanation, $points, $orderNum, $questionId);
                if ($stmt->execute()) {
                    $msg = 'Question updated successfully!';
                    syncTestStats($conn, $testId);
                } else {
                    $err = 'Error updating question: ' . $conn->error;
                }
                $stmt->close();
            } else {
                // Create question
                $stmt = $conn->prepare("INSERT INTO test_question (TestID, QuestionText, QuestionType, OptionA, OptionB, OptionC, OptionD, CorrectAnswer, Explanation, Points, OrderNum) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("issssssssdi", $testId, $questionText, $questionType, $optionA, $optionB, $optionC, $optionD, $correctAnswer, $explanation, $points, $orderNum);
                if ($stmt->execute()) {
                    $msg = 'Question added successfully!';
                    syncTestStats($conn, $testId);
                } else {
                    $err = 'Error adding question: ' . $conn->error;
                }
                $stmt->close();
            }
        }
        header("Location: tests.php?tab=questions&test_id=$testId&msg=" . urlencode($msg) . "&err=" . urlencode($err));
        exit;
    }
    // Delete Question
    elseif ($action === 'delete_question') {
        $questionId = (int)$_POST['question_id'];
        $testId     = (int)$_POST['test_id'];
        $stmt = $conn->prepare("DELETE FROM test_question WHERE QuestionID = ?");
        $stmt->bind_param("i", $questionId);
        if ($stmt->execute()) {
            $msg = 'Question removed successfully.';
            syncTestStats($conn, $testId);
        } else {
            $err = 'Error removing question: ' . $conn->error;
        }
        $stmt->close();
        header("Location: tests.php?tab=questions&test_id=$testId&msg=" . urlencode($msg) . "&err=" . urlencode($err));
        exit;
    }
    // Delete Submission Attempt
    elseif ($action === 'delete_submission') {
        $subId = (int)$_POST['submission_id'];
        $stmt = $conn->prepare("DELETE FROM test_submission WHERE SubmissionID = ?");
        $stmt->bind_param("i", $subId);
        if ($stmt->execute()) {
            $msg = 'Attempt deleted successfully.';
        } else {
            $err = 'Error deleting attempt: ' . $conn->error;
        }
        $stmt->close();
        header("Location: tests.php?tab=submissions&msg=" . urlencode($msg) . "&err=" . urlencode($err));
        exit;
    }
}

// -- Fetch URL params ---------------------------
$tab = $_GET['tab'] ?? 'tests';
$selectedTestId = isset($_GET['test_id']) ? (int)$_GET['test_id'] : 0;
$editTestId = isset($_GET['edit_test']) ? (int)$_GET['edit_test'] : 0;
$editQuestionId = isset($_GET['edit_question']) ? (int)$_GET['edit_question'] : 0;
$viewSubId = isset($_GET['view_submission']) ? (int)$_GET['view_submission'] : 0;

$msg = htmlspecialchars($_GET['msg'] ?? $msg);
$err = htmlspecialchars($_GET['err'] ?? $err);

// -- Fetch all tests -------------------
$tests = [];
$res = $conn->query("SELECT * FROM test ORDER BY TestID DESC");
if ($res) while ($row = $res->fetch_assoc()) $tests[] = $row;

// Select test & question details if needed
$selectedTest = null;
if ($selectedTestId > 0) {
    $st = $conn->prepare("SELECT * FROM test WHERE TestID = ?");
    $st->bind_param("i", $selectedTestId);
    $st->execute();
    $selectedTest = $st->get_result()->fetch_assoc();
    $st->close();
}

$editTest = null;
if ($editTestId > 0) {
    $st = $conn->prepare("SELECT * FROM test WHERE TestID = ?");
    $st->bind_param("i", $editTestId);
    $st->execute();
    $editTest = $st->get_result()->fetch_assoc();
    $st->close();
}

$editQuestion = null;
if ($editQuestionId > 0) {
    $st = $conn->prepare("SELECT * FROM test_question WHERE QuestionID = ?");
    $st->bind_param("i", $editQuestionId);
    $st->execute();
    $editQuestion = $st->get_result()->fetch_assoc();
    $st->close();
}

// Layout parameters
$role       = 'instructor';
$pageName   = 'Urus Ujian';
$pageTitle  = 'Pusat Ujian & Penggredan';
$activeMenu = 'Urus Ujian';
$accentColor= '#2b6cb0';
$accentGrad = 'linear-gradient(135deg,#2c5282,#2b6cb0)';
$accentRgb  = '43,108,176';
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
.tests-layout { display: grid; grid-template-columns: 1fr; gap: 20px; }
@media (min-width: 1024px) {
    .tests-layout.split { grid-template-columns: 360px 1fr; }
    .tests-layout.split-rev { grid-template-columns: 1fr 380px; }
}
.form-card { background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:22px; margin-bottom:16px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -1px rgba(0,0,0,0.02); }
.form-card h3 { font-size:15px; font-weight:800; color:#1e293b; margin-bottom:16px; padding-bottom:12px; border-bottom:1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between; }
.f-field { margin-bottom:16px; }
.f-field label { display:block; font-size:11.5px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:.4px; margin-bottom:6px; }
.f-field input, .f-field textarea, .f-field select { width:100%; padding:10px 14px; border:1.5px solid #cbd5e1; border-radius:8px; font-family:inherit; font-size:13.5px; color:#1e293b; outline:none; transition: border-color .15s; background-color: #fff; }
.f-field input:focus, .f-field textarea:focus, .f-field select:focus { border-color:#2b6cb0; box-shadow: 0 0 0 3px rgba(43,108,176,0.15); }
.f-field textarea { min-height:80px; resize:vertical; }

.btn-blue { background:linear-gradient(135deg,#2c5282,#2b6cb0); color:#fff; border:none; padding:10px 18px; border-radius:8px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:8px; transition: opacity .15s; text-decoration:none; }
.btn-blue:hover { opacity: 0.95; }
.btn-red  { background:#ef4444; color:#fff; border:none; padding:8px 12px; border-radius:6px; font-size:11.5px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:6px; }
.btn-red:hover { background: #dc2626; }
.btn-outline { background:#fff; color:#2b6cb0; border:1.5px solid #bee3f8; padding:8px 12px; border-radius:6px; font-size:12px; font-weight:700; text-decoration:none; display:inline-flex; align-items:center; gap:6px; cursor:pointer; }
.btn-outline:hover { background:#ebf8ff; }
.btn-gray { background:#edf2f7; color:#4a5568; border:none; padding:10px 18px; border-radius:8px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; text-decoration:none; display:inline-flex; align-items:center; gap:6px; }
.btn-gray:hover { background:#e2e8f0; }

.alert-ok  { background:#eff6ff; border:1px solid #bfdbfe; color:#2563eb; padding:12px 16px; border-radius:8px; font-size:13.5px; margin-bottom:20px; font-weight:600; }
.alert-err { background:#fff5f5; border:1px solid #fed7d7; color:#c53030; padding:12px 16px; border-radius:8px; font-size:13.5px; margin-bottom:20px; font-weight:600; }

/* Tabs system */
.tabs-container { display: flex; gap: 8px; margin-bottom: 20px; border-bottom: 2px solid #e2e8f0; padding-bottom: 8px; flex-wrap: wrap; }
.tab-btn { padding: 10px 20px; font-size: 13.5px; font-weight: 700; color: #64748b; text-decoration: none; border-radius: 8px; transition: all 0.2s; display: inline-flex; align-items: center; gap: 8px; }
.tab-btn:hover { background: #f1f5f9; color: #2b6cb0; }
.tab-btn.active { background: #2b6cb0; color: #fff; box-shadow: 0 4px 6px rgba(43,108,176,0.2); }

/* Table styling */
.custom-table { width: 100%; border-collapse: collapse; text-align: left; }
.custom-table th { background: #f8fafc; padding: 12px 16px; font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; border-bottom: 1.5px solid #e2e8f0; }
.custom-table td { padding: 14px 16px; font-size: 13.5px; border-bottom: 1px solid #e2e8f0; color: #1e293b; vertical-align: middle; }
.custom-table tr:hover { background: #f8fafc; }

/* Badges */
.badge { display: inline-flex; align-items: center; gap: 4px; padding: 4px 8px; border-radius: 6px; font-size: 11px; font-weight: 800; text-transform: uppercase; }
.badge-blue { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
.badge-green { background: #f0fdf4; color: #15803d; border: 1px solid #bbf7d0; }
.badge-amber { background: #fffbeb; color: #b45309; border: 1px solid #fef3c7; }
.badge-red { background: #fef2f2; color: #b91c1c; border: 1px solid #fee2e2; }
.badge-gray { background: #f8fafc; color: #475569; border: 1px solid #e2e8f0; }

.grade-badge { width: 34px; height: 34px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 12px; }
.grade-aplus { background: #f0fdf4; color: #15803d; border: 2px solid #22c55e; }
.grade-a { background: #f0fdf4; color: #166534; border: 1.5px solid #4ade80; }
.grade-b { background: #eff6ff; color: #1d4ed8; border: 1.5px solid #60a5fa; }
.grade-c { background: #fffbeb; color: #b45309; border: 1.5px solid #fbbf24; }
.grade-d { background: #fff7ed; color: #c2410c; border: 1.5px solid #fb923c; }
.grade-f { background: #fef2f2; color: #b91c1c; border: 2.5px solid #ef4444; }
</style>

<!-- HEADER/TOP BAR -->
<div style="margin-bottom: 24px; border-bottom: 2px solid #e2e8f0; padding-bottom: 20px; display: flex; align-items: flex-end; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
    <div>
        <h1 style="font-size: 24px; font-weight: 800; color: #1e293b; margin-bottom: 4px;">Pusat Ujian & Penggredan</h1>
        <p style="font-size: 14px; color: #64748b;">Konfigurasi ujian berasaskan semester, urus bank soalan, dan semak gred pelajar.</p>
    </div>
</div>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= $err ?></div><?php endif; ?>

<!-- DETAILED SUBMISSION VIEW PANEL -->
<?php if ($viewSubId > 0): 
    // Fetch submission details
    $st = $conn->prepare("
        SELECT ts.*, t.Title AS TestTitle, t.MaxScore, u.Name AS StudentName, t.Semester
        FROM test_submission ts 
        JOIN test t ON ts.TestID = t.TestID 
        JOIN users u ON ts.UserID = u.UserID 
        WHERE ts.SubmissionID = ?
    ");
    $st->bind_param("i", $viewSubId);
    $st->execute();
    $sub = $st->get_result()->fetch_assoc();
    $st->close();

    if ($sub):
        // Fetch answers
        $answers = [];
        $st = $conn->prepare("
            SELECT ta.*, tq.QuestionText, tq.QuestionType, tq.OptionA, tq.OptionB, tq.OptionC, tq.OptionD, tq.CorrectAnswer, tq.Explanation, tq.Points AS MaxPoints 
            FROM test_answer ta 
            JOIN test_question tq ON ta.QuestionID = tq.QuestionID 
            WHERE ta.SubmissionID = ? 
            ORDER BY tq.OrderNum ASC, tq.QuestionID ASC
        ");
        $st->bind_param("i", $viewSubId);
        $st->execute();
        $resAns = $st->get_result();
        while ($r = $resAns->fetch_assoc()) $answers[] = $r;
        $st->close();
    ?>
    <div class="form-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; border-bottom:1.5px solid #edf2f7; padding-bottom:16px;">
            <div>
                <a href="tests.php?tab=submissions" class="btn-outline" style="margin-bottom:10px;"><i class="fas fa-arrow-left"></i> Kembali ke Penyerahan</a>
                <h3 style="border:none; margin:0; padding:0; font-size:18px; font-weight:800;">
                    Butiran Percubaan &middot; <?= htmlspecialchars($sub['StudentName']) ?>
                </h3>
                <span style="font-size:13px; color:#64748b;">
                    Semester <?= htmlspecialchars($sub['Semester']) ?> &middot; <strong><?= htmlspecialchars($sub['TestTitle']) ?></strong>
                </span>
            </div>
            <div style="text-align:right; display:flex; align-items:center; gap:16px;">
                <div>
                    <div style="font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase;">Peratusan Markah</div>
                    <div style="font-size:24px; font-weight:800; color:#2b6cb0;"><?= number_format($sub['Percentage'], 1) ?>%</div>
                    <div style="font-size:12px; color:#64748b;"><?= number_format($sub['EarnedPoints'], 2) ?> / <?= number_format($sub['TotalPoints'], 2) ?> mkh</div>
                </div>
                <?php 
                    $gl = getGradeLetter($sub['Percentage']);
                    $glClass = 'grade-' . strtolower(str_replace('+', 'plus', $gl));
                ?>
                <div class="grade-badge <?= $glClass ?>" style="width:56px; height:56px; font-size:18px;"><?= $gl ?></div>
            </div>
        </div>

        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap:16px; margin-bottom:24px; padding:16px; background:#f8fafc; border-radius:10px; border:1px solid #e2e8f0;">
            <div>
                <div style="font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase;">Masa Mula</div>
                <div style="font-size:14px; font-weight:600; color:#1e293b; margin-top:2px;"><?= date('d M Y, h:i A', strtotime($sub['StartedAt'])) ?></div>
            </div>
            <div>
                <div style="font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase;">Masa Selesai</div>
                <div style="font-size:14px; font-weight:600; color:#1e293b; margin-top:2px;">
                    <?= $sub['FinishedAt'] ? date('d M Y, h:i A', strtotime($sub['FinishedAt'])) : 'N/A' ?>
                </div>
            </div>
            <div>
                <div style="font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase;">Tempoh Diambil</div>
                <div style="font-size:14px; font-weight:600; color:#1e293b; margin-top:2px;">
                    <?php 
                    if ($sub['FinishedAt']) {
                        $diff = strtotime($sub['FinishedAt']) - strtotime($sub['StartedAt']);
                        $m = floor($diff / 60);
                        $s = $diff % 60;
                        echo "{$m}m {$s}s";
                    } else {
                        echo "Belum Selesai";
                    }
                    ?>
                </div>
            </div>
            <div>
                <div style="font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase;">Status</div>
                <div style="margin-top:4px;">
                    <span class="badge badge-<?= $sub['Status'] === 'completed' || $sub['Status'] === 'graded' ? 'green' : 'amber' ?>">
                        <?= $sub['Status'] ?>
                    </span>
                </div>
            </div>
        </div>

        <h4 style="font-size:14px; font-weight:800; color:#1e293b; margin-bottom:16px;">Maklum Balas Soalan & Jawapan</h4>
        
        <?php if (empty($answers)): ?>
            <div style="text-align:center; padding:32px; color:#94a3b8;">Tiada percubaan soalan ditemui.</div>
        <?php else: ?>
            <?php foreach ($answers as $idx => $a): 
                $isCorrect = (int)$a['IsCorrect'] === 1;
                $bgClr = $isCorrect ? '#f0fdf4' : '#fef2f2';
                $bdClr = $isCorrect ? '#bbf7d0' : '#fee2e2';
                $icon = $isCorrect ? '<i class="fas fa-check-circle" style="color:#22c55e;"></i>' : '<i class="fas fa-times-circle" style="color:#ef4444;"></i>';
            ?>
            <div style="background: <?= $bgClr ?>; border:1px solid <?= $bdClr ?>; border-radius:10px; padding:18px; margin-bottom:16px;">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; margin-bottom:10px;">
                    <div style="font-weight:700; color:#1e293b; font-size:14.5px;">
                        <?= $idx + 1 ?>. <?= htmlspecialchars($a['QuestionText']) ?>
                    </div>
                    <div style="font-size:12px; font-weight:700; color:#475569; white-space:nowrap;">
                        Markah: <?= number_format($a['PointsAwarded'], 2) ?> / <?= number_format($a['MaxPoints'], 2) ?> mkh
                    </div>
                </div>

                <!-- MCQ Options display if applicable -->
                <?php if ($a['QuestionType'] === 'MCQ'): ?>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin:12px 0;">
                    <?php foreach (['A', 'B', 'C', 'D'] as $opt): 
                        $optText = $a["Option$opt"];
                        $isStudentSelection = $a['AnswerGiven'] === $opt;
                        $isCorrectChoice = $a['CorrectAnswer'] === $opt;
                        $optStyle = "padding:10px; border-radius:6px; border:1px solid #e2e8f0; background:#fff; font-size:13px;";
                        if ($isStudentSelection) {
                            $optStyle = "padding:10px; border-radius:6px; border:1.5px solid " . ($isCorrect ? '#22c55e' : '#ef4444') . "; background:" . ($isCorrect ? '#f0fdf4' : '#fff5f5') . "; font-weight:600; font-size:13px;";
                        } elseif ($isCorrectChoice) {
                            $optStyle = "padding:10px; border-radius:6px; border:1.5px solid #22c55e; background:#f0fdf4; font-weight:600; font-size:13px;";
                        }
                    ?>
                        <div style="<?= $optStyle ?>">
                            <strong><?= $opt ?>:</strong> <?= htmlspecialchars($optText) ?>
                            <?php if ($isStudentSelection): ?> <span style="font-size:10px; font-weight:800; opacity:0.8;">(Jawapan Pelajar)</span><?php endif; ?>
                            <?php if ($isCorrectChoice): ?> <span style="font-size:10px; font-weight:800; color:#15803d; opacity:0.8;">(Jawapan Betul)</span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php else: // True/False display ?>
                <div style="display:flex; gap:16px; margin:12px 0;">
                    <?php foreach (['True', 'False'] as $opt): 
                        $isStudentSelection = $a['AnswerGiven'] === $opt;
                        $isCorrectChoice = $a['CorrectAnswer'] === $opt;
                        $optStyle = "padding:10px 20px; border-radius:6px; border:1px solid #e2e8f0; background:#fff; font-size:13px;";
                        if ($isStudentSelection) {
                            $optStyle = "padding:10px 20px; border-radius:6px; border:1.5px solid " . ($isCorrect ? '#22c55e' : '#ef4444') . "; background:" . ($isCorrect ? '#f0fdf4' : '#fff5f5') . "; font-weight:600; font-size:13px;";
                        } elseif ($isCorrectChoice) {
                            $optStyle = "padding:10px 20px; border-radius:6px; border:1.5px solid #22c55e; background:#f0fdf4; font-weight:600; font-size:13px;";
                        }
                    ?>
                        <div style="<?= $optStyle ?>">
                            <strong><?= $opt ?></strong>
                            <?php if ($isStudentSelection): ?> <span style="font-size:10px; font-weight:800; opacity:0.8;">(Jawapan Pelajar)</span><?php endif; ?>
                            <?php if ($isCorrectChoice): ?> <span style="font-size:10px; font-weight:800; color:#15803d; opacity:0.8;">(Betul)</span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Review / explanation text -->
                <div style="font-size:13px; color:#475569; margin-top:8px; display:flex; align-items:center; gap:8px;">
                    <?= $icon ?> 
                    <span>
                        Dihantar: <strong><?= htmlspecialchars($a['AnswerGiven'] ?? 'N/A') ?></strong> 
                        &middot; Jawapan Betul: <strong style="color:#15803d;"><?= htmlspecialchars($a['CorrectAnswer']) ?></strong>
                    </span>
                </div>
                <?php if (!empty($a['Explanation'])): ?>
                <div style="margin-top:10px; padding:10px; border-radius:6px; background:#fff; border-left:3px solid #2b6cb0; font-size:12.5px; color:#475569;">
                    <strong>Penerangan:</strong> <?= htmlspecialchars($a['Explanation']) ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>

<?php else: // Standard tabbed navigation screens ?>

    <!-- Navigation Tabs -->
    <div class="tabs-container">
        <a href="tests.php?tab=tests" class="tab-btn <?= $tab === 'tests' ? 'active' : '' ?>">
            <i class="fas fa-clipboard-list"></i> Urus Ujian
        </a>
        <?php if ($selectedTestId > 0 && $selectedTest): ?>
        <a href="tests.php?tab=questions&test_id=<?= $selectedTestId ?>" class="tab-btn <?= $tab === 'questions' ? 'active' : '' ?>">
            <i class="fas fa-question-circle"></i> Sunting Soalan: <?= htmlspecialchars(substr($selectedTest['Title'], 0, 20)) ?>...
        </a>
        <?php endif; ?>
        <a href="tests.php?tab=submissions" class="tab-btn <?= $tab === 'submissions' ? 'active' : '' ?>">
            <i class="fas fa-chart-line"></i> Penyerahan & Gred
        </a>
    </div>

    <!-- TAB 1: TESTS LIST & CRUD -->
    <?php if ($tab === 'tests'): ?>
    <div class="tests-layout split">
        <!-- Edit/Create Form Column -->
        <div>
            <div class="form-card">
                <h3>
                    <span><i class="fas fa-<?= $editTest?'pen':'plus' ?>" style="color:#2b6cb0;"></i> <?= $editTest ? 'Sunting Ujian' : 'Cipta Ujian Baharu' ?></span>
                    <?php if ($editTest): ?>
                        <a href="tests.php?tab=tests" style="font-size:12px; color:#64748b; font-weight:normal; text-decoration:none;"><i class="fas fa-times"></i> Batal</a>
                    <?php endif; ?>
                </h3>
                <form method="POST">
                    <input type="hidden" name="action" value="save_test"/>
                    <?php if ($editTest): ?>
                        <input type="hidden" name="test_id" value="<?= $editTest['TestID'] ?>"/>
                    <?php endif; ?>

                    <div class="f-field">
                        <label>Tajuk Ujian *</label>
                        <input type="text" name="title" value="<?= htmlspecialchars($editTest['Title'] ?? '') ?>" placeholder="cth. Ujian Pertengahan Semester 1" required />
                    </div>

                    <div class="f-field">
                        <label>Semester *</label>
                        <select name="semester" required>
                            <option value="1" <?= ($editTest && (int)$editTest['Semester'] === 1) ? 'selected' : '' ?>>Semester 1</option>
                            <option value="2" <?= ($editTest && (int)$editTest['Semester'] === 2) ? 'selected' : '' ?>>Semester 2</option>
                            <option value="3" <?= ($editTest && (int)$editTest['Semester'] === 3) ? 'selected' : '' ?>>Semester 3</option>
                        </select>
                    </div>

                    <div class="f-field">
                        <label>Jenis Ujian</label>
                        <select name="test_type">
                            <option value="MCQ" <?= ($editTest && $editTest['TestType'] === 'MCQ') ? 'selected' : '' ?>>Soalan Aneka Pilihan (MCQ)</option>
                            <option value="TrueFalse" <?= ($editTest && $editTest['TestType'] === 'TrueFalse') ? 'selected' : '' ?>>Betul / Salah</option>
                        </select>
                    </div>

                    <div class="f-field">
                        <label>Tarikh Tersedia Daripada</label>
                        <input type="datetime-local" name="date_available" value="<?= $editTest && $editTest['DateAvailable'] ? date('Y-m-d\TH:i', strtotime($editTest['DateAvailable'])) : '' ?>" />
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                        <div class="f-field">
                            <label>Tempoh (minit)</label>
                            <input type="number" name="duration" value="<?= $editTest['Duration'] ?? 30 ?>" min="5" max="300" required />
                        </div>
                        <div class="f-field">
                            <label>Pemberat Gred (%)</label>
                            <input type="number" name="weight" value="<?= $editTest ? $editTest['Weight'] : '' ?>" step="0.1" min="0" max="100" placeholder="cth. 10.0 (pilihan)" />
                        </div>
                    </div>

                    <div class="f-field">
                        <label>Penerangan</label>
                        <textarea name="description" placeholder="Sediakan arahan ujian untuk pelajar..."><?= htmlspecialchars($editTest['Description'] ?? '') ?></textarea>
                    </div>

                    <label style="display:flex; align-items:center; gap:8px; font-size:13.5px; font-weight:600; cursor:pointer; margin-bottom:16px; color:#1e293b;">
                        <input type="checkbox" name="is_active" value="1" <?= (!$editTest || $editTest['IsActive']) ? 'checked' : '' ?> style="width:auto;" /> 
                        Aktif (Pelajar boleh lihat/ambil)
                    </label>

                    <button type="submit" class="btn-blue" style="width:100%; justify-content:center;">
                        <i class="fas fa-<?= $editTest?'save':'plus-circle' ?>"></i> <?= $editTest ? 'Kemaskini Ujian' : 'Cipta Ujian' ?>
                    </button>
                </form>
            </div>
        </div>

        <!-- Tests List Column -->
        <div class="form-card" style="padding:0; overflow:hidden;">
            <div style="padding:16px 20px; border-bottom:1px solid #edf2f7; font-weight:800; font-size:14.5px; color:#1e293b; background:#fafbfc; display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-clipboard" style="color:#2b6cb0;"></i> Ujian Semester Sedia Ada</span>
                <span class="badge badge-blue"><?= count($tests) ?> Ujian</span>
            </div>
            
            <?php if (empty($tests)): ?>
                <div style="text-align:center; padding:48px; color:#94a3b8; font-size:13.5px;">
                    Tiada ujian kelas dicipta lagi. Gunakan borang di sebelah kiri untuk menambah satu!
                </div>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="custom-table">
                        <thead>
                            <tr>
                                <th>Tajuk Ujian</th>
                                <th>Semester</th>
                                <th>Butiran</th>
                                <th>Status</th>
                                <th style="text-align:right;">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tests as $t): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight:700; color:#1e293b;"><?= htmlspecialchars($t['Title']) ?></div>
                                        <div style="font-size:11.5px; color:#64748b; margin-top:2px;">
                                            Created: <?= date('d M Y', strtotime($t['CreatedAt'])) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge badge-blue">Semester <?= htmlspecialchars($t['Semester']) ?></span>
                                    </td>
                                    <td>
                                        <div style="font-size:12.5px; color:#334155;">
                                            <span class="badge badge-gray"><?= $t['TestType'] ?></span> &middot;
                                            <strong><?= $t['NumQuestions'] ?></strong> Qs &middot;
                                            <strong><?= number_format($t['MaxScore'], 1) ?></strong> Pts
                                        </div>
                                        <div style="font-size:11px; color:#64748b; margin-top:2px;">
                                            Dur: <?= $t['Duration'] ?> mins &middot; 
                                            Weight: <?= $t['Weight'] !== null ? $t['Weight'] . '%' : 'N/A' ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= $t['IsActive'] ? 'green' : 'red' ?>">
                                            <?= $t['IsActive'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td style="text-align:right; white-space:nowrap;">
                                        <a href="tests.php?tab=questions&test_id=<?= $t['TestID'] ?>" class="btn-outline" title="Manage Questions">
                                            <i class="fas fa-question-circle"></i> Questions (<?= $t['NumQuestions'] ?>)
                                        </a>
                                        <a href="tests.php?tab=tests&edit_test=<?= $t['TestID'] ?>" class="btn-outline" style="border-color:#cbd5e1; color:#475569;" title="Edit Test Details">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('WARNING: Deleting this test will also remove ALL student submissions and answers for it. Are you sure you want to proceed?')">
                                            <input type="hidden" name="action" value="delete_test"/>
                                            <input type="hidden" name="test_id" value="<?= $t['TestID'] ?>"/>
                                            <button type="submit" class="btn-red" style="padding: 8px 10px;" title="Delete Test">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- TAB 2: QUESTION EDITOR -->
    <?php elseif ($tab === 'questions' && $selectedTestId > 0 && $selectedTest): 
        // Fetch all questions for selected test
        $questions = [];
        $st = $conn->prepare("SELECT * FROM test_question WHERE TestID = ? ORDER BY OrderNum ASC, QuestionID ASC");
        $st->bind_param("i", $selectedTestId);
        $st->execute();
        $resQ = $st->get_result();
        while ($r = $resQ->fetch_assoc()) $questions[] = $r;
        $st->close();
    ?>
    <div class="tests-layout split-rev">
        <!-- Questions List Area -->
        <div>
            <div class="form-card" style="padding:0; overflow:hidden;">
                <div style="padding:16px 20px; border-bottom:1px solid #edf2f7; background:#fafbfc; display:flex; justify-content:space-between; align-items:center;">
                    <div>
                        <h3 style="border:none; margin:0; padding:0; font-size:15px; font-weight:800;">
                            Soalan dalam: <?= htmlspecialchars($selectedTest['Title']) ?>
                        </h3>
                        <span style="font-size:12px; color:#64748b;">
                            Semester <?= htmlspecialchars($selectedTest['Semester']) ?> &middot; Jenis: <strong><?= $selectedTest['TestType'] ?></strong>
                        </span>
                    </div>
                    <div>
                        <span class="badge badge-blue"><?= count($questions) ?> Soalan</span>
                        <span class="badge badge-green"><?= number_format($selectedTest['MaxScore'], 1) ?> Jumlah Markah</span>
                    </div>
                </div>

                <?php if (empty($questions)): ?>
                    <div style="text-align:center; padding:48px; color:#94a3b8; font-size:13.5px;">
                        Ujian ini belum mempunyai soalan. Gunakan borang di sebelah kanan untuk menambah soalan pertama anda!
                    </div>
                    <div style="padding:0 20px 20px 20px; display:flex; gap:12px; justify-content:flex-end;">
                        <a href="tests.php?tab=tests" class="btn-gray"><i class="fas fa-arrow-left"></i> Kembali ke Urus Ujian</a>
                    </div>
                <?php else: ?>
                    <div style="padding:20px;">
                        <?php foreach ($questions as $i => $q): ?>
                            <div style="border:1.5px solid #e2e8f0; border-radius:10px; padding:16px; margin-bottom:16px; background:#fff; position:relative;">
                                <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:10px; gap:12px;">
                                    <div style="font-weight:700; color:#1e293b; font-size:14.5px; line-height:1.4;">
                                        Q<?= $i + 1 ?> &middot; <?= htmlspecialchars($q['QuestionText']) ?>
                                    </div>
                                    <div style="white-space:nowrap; display:flex; gap:6px; align-items:center;">
                                        <span class="badge badge-gray" style="text-transform:none; font-weight:bold;">Pts: <?= number_format($q['Points'], 1) ?></span>
                                        <a href="tests.php?tab=questions&test_id=<?= $selectedTestId ?>&edit_question=<?= $q['QuestionID'] ?>" class="btn-outline" style="padding:4px 8px; border-color:#cbd5e1; color:#475569;" title="Edit Question">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <form method="POST" style="display:inline;" onsubmit="return confirm('Remove this question from the test?')">
                                            <input type="hidden" name="action" value="delete_question"/>
                                            <input type="hidden" name="question_id" value="<?= $q['QuestionID'] ?>"/>
                                            <input type="hidden" name="test_id" value="<?= $selectedTestId ?>"/>
                                            <button type="submit" class="btn-red" style="padding: 4px 8px;" title="Delete Question">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                <!-- MCQ choices -->
                                <?php if ($q['QuestionType'] === 'MCQ'): ?>
                                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin:10px 0;">
                                        <?php foreach (['A', 'B', 'C', 'D'] as $opt): 
                                            $isCorrect = $q['CorrectAnswer'] === $opt;
                                        ?>
                                            <div style="padding:8px 12px; border-radius:6px; border:1px solid <?= $isCorrect ? '#86efac' : '#e2e8f0' ?>; background: <?= $isCorrect ? '#f0fdf4' : '#f8fafc' ?>; font-size:13px;">
                                                <strong><?= $opt ?>:</strong> <?= htmlspecialchars($q["Option$opt"]) ?>
                                                <?php if ($isCorrect): ?>
                                                    <i class="fas fa-check-circle" style="color:#22c55e; margin-left:4px;"></i>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: // True/False ?>
                                    <div style="display:flex; gap:12px; margin:10px 0;">
                                        <?php foreach (['True', 'False'] as $opt): 
                                            $isCorrect = $q['CorrectAnswer'] === $opt;
                                        ?>
                                            <div style="padding:8px 16px; border-radius:6px; border:1px solid <?= $isCorrect ? '#86efac' : '#e2e8f0' ?>; background: <?= $isCorrect ? '#f0fdf4' : '#f8fafc' ?>; font-size:13px; font-weight:600;">
                                                <?= $opt ?>
                                                <?php if ($isCorrect): ?>
                                                    <i class="fas fa-check-circle" style="color:#22c55e; margin-left:4px;"></i>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($q['Explanation'])): ?>
                                    <div style="margin-top:10px; padding:10px; border-radius:6px; background:#eff6ff; border-left:3px solid #3b82f6; font-size:12px; color:#475569;">
                                        <strong>Explanation:</strong> <?= htmlspecialchars($q['Explanation']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        
                        <!-- Action Buttons -->
                        <div style="margin-top:24px; padding-top:20px; border-top:1.5px solid #edf2f7; display:flex; gap:12px; justify-content:flex-end; align-items:center;">
                            <a href="tests.php?tab=tests" class="btn-gray"><i class="fas fa-arrow-left"></i> Kembali ke Urus Ujian</a>
                            <a href="tests.php?tab=tests" class="btn-blue" style="background:linear-gradient(135deg,#166534,#22c55e);"><i class="fas fa-check-circle"></i> Selesai &amp; Simpan Ujian</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Add/Edit Question Form Column -->
        <div>
            <div class="form-card">
                <h3>
                    <span><i class="fas fa-<?= $editQuestion?'pen':'plus' ?>" style="color:#2b6cb0;"></i> <?= $editQuestion ? 'Sunting Soalan' : 'Tambah Soalan Baharu' ?></span>
                    <?php if ($editQuestion): ?>
                        <a href="tests.php?tab=questions&test_id=<?= $selectedTestId ?>" style="font-size:12px; color:#64748b; font-weight:normal; text-decoration:none;"><i class="fas fa-times"></i> Batal</a>
                    <?php endif; ?>
                </h3>
                <form method="POST">
                    <input type="hidden" name="action" value="save_question"/>
                    <input type="hidden" name="test_id" value="<?= $selectedTestId ?>"/>
                    <?php if ($editQuestion): ?>
                        <input type="hidden" name="question_id" value="<?= $editQuestion['QuestionID'] ?>"/>
                    <?php endif; ?>
                    <input type="hidden" name="question_type" id="q_type" value="<?= $selectedTest['TestType'] ?>"/>

                    <div class="f-field">
                        <label>Teks Soalan *</label>
                        <textarea name="question_text" placeholder="Taip teks soalan..." required><?= htmlspecialchars($editQuestion['QuestionText'] ?? '') ?></textarea>
                    </div>

                    <!-- MCQ Choices Options Container -->
                    <div id="mcq_options_container" style="margin-bottom:16px;">
                        <div class="f-field">
                            <label>Pilihan A *</label>
                            <input type="text" name="option_a" value="<?= htmlspecialchars($editQuestion['OptionA'] ?? '') ?>" id="opt_a" placeholder="Teks Pilihan A" />
                        </div>
                        <div class="f-field">
                            <label>Pilihan B *</label>
                            <input type="text" name="option_b" value="<?= htmlspecialchars($editQuestion['OptionB'] ?? '') ?>" id="opt_b" placeholder="Teks Pilihan B" />
                        </div>
                        <div class="f-field">
                            <label>Pilihan C *</label>
                            <input type="text" name="option_c" value="<?= htmlspecialchars($editQuestion['OptionC'] ?? '') ?>" id="opt_c" placeholder="Teks Pilihan C" />
                        </div>
                        <div class="f-field">
                            <label>Pilihan D *</label>
                            <input type="text" name="option_d" value="<?= htmlspecialchars($editQuestion['OptionD'] ?? '') ?>" id="opt_d" placeholder="Teks Pilihan D" />
                        </div>
                        <div class="f-field">
                            <label>Pilihan Betul</label>
                            <select name="correct_mcq">
                                <option value="A" <?= ($editQuestion && $editQuestion['CorrectAnswer'] === 'A') ? 'selected' : '' ?>>Pilihan A</option>
                                <option value="B" <?= ($editQuestion && $editQuestion['CorrectAnswer'] === 'B') ? 'selected' : '' ?>>Pilihan B</option>
                                <option value="C" <?= ($editQuestion && $editQuestion['CorrectAnswer'] === 'C') ? 'selected' : '' ?>>Pilihan C</option>
                                <option value="D" <?= ($editQuestion && $editQuestion['CorrectAnswer'] === 'D') ? 'selected' : '' ?>>Pilihan D</option>
                            </select>
                        </div>
                    </div>

                    <!-- True/False Options Container -->
                    <div id="tf_options_container" style="display:none; margin-bottom:16px;">
                        <div class="f-field">
                            <label>Pernyataan Betul</label>
                            <select name="correct_tf">
                                <option value="True" <?= ($editQuestion && $editQuestion['CorrectAnswer'] === 'True') ? 'selected' : '' ?>>True (Benar)</option>
                                <option value="False" <?= ($editQuestion && $editQuestion['CorrectAnswer'] === 'False') ? 'selected' : '' ?>>False (Salah)</option>
                            </select>
                        </div>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                        <div class="f-field">
                            <label>Markah Soalan</label>
                            <input type="number" name="points" value="<?= $editQuestion['Points'] ?? 1.00 ?>" step="0.5" min="0.5" max="20" required />
                        </div>
                        <div class="f-field">
                            <label>Nombor Susunan</label>
                            <input type="number" name="order_num" value="<?= $editQuestion['OrderNum'] ?? 1 ?>" min="1" required />
                        </div>
                    </div>

                    <div class="f-field">
                        <label>Penerangan Tambahan / Maklum Balas (Pilihan)</label>
                        <textarea name="explanation" placeholder="Berikan alasan yang ditunjukkan kepada pelajar selepas menghantar..."><?= htmlspecialchars($editQuestion['Explanation'] ?? '') ?></textarea>
                    </div>

                    <button type="submit" class="btn-blue" style="width:100%; justify-content:center;">
                        <i class="fas fa-<?= $editQuestion?'save':'plus-circle' ?>"></i> <?= $editQuestion ? 'Kemaskini Soalan' : 'Tambah Soalan' ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <script>
    function toggleQuestionOptions() {
        const type = document.getElementById('q_type').value;
        const mcqBox = document.getElementById('mcq_options_container');
        const tfBox = document.getElementById('tf_options_container');
        
        if (type === 'MCQ') {
            mcqBox.style.display = 'block';
            tfBox.style.display = 'none';
            document.getElementById('opt_a').required = true;
            document.getElementById('opt_b').required = true;
            document.getElementById('opt_c').required = true;
            document.getElementById('opt_d').required = true;
        } else {
            mcqBox.style.display = 'none';
            tfBox.style.display = 'block';
            document.getElementById('opt_a').required = false;
            document.getElementById('opt_b').required = false;
            document.getElementById('opt_c').required = false;
            document.getElementById('opt_d').required = false;
        }
    }
    document.addEventListener('DOMContentLoaded', toggleQuestionOptions);
    </script>

    <!-- TAB 3: SUBMISSIONS & GRADES -->
    <?php elseif ($tab === 'submissions'): 
        // 1. Fetch student list
        $students = [];
        $resSt = $conn->query("SELECT UserID, Name, Email FROM users WHERE Role = 'student' ORDER BY Name ASC");
        if ($resSt) while ($row = $resSt->fetch_assoc()) $students[] = $row;

        // 2. Fetch all test submissions
        $submissions = [];
        $resSub = $conn->query("
            SELECT ts.*, t.Title AS TestTitle, u.Name AS StudentName, t.Semester
            FROM test_submission ts
            JOIN test t ON ts.TestID = t.TestID
            JOIN users u ON ts.UserID = u.UserID
            ORDER BY ts.FinishedAt DESC, ts.SubmissionID DESC
        ");
        if ($resSub) while ($row = $resSub->fetch_assoc()) $submissions[] = $row;

        // 3. Semester list
        $semesters_list = [1, 2, 3];
    ?>
    
    <!-- Student Semester Grade Matrix Dashboard -->
    <div class="form-card" style="padding:0; overflow:hidden; margin-bottom:24px;">
        <div style="padding:16px 20px; border-bottom:1px solid #edf2f7; font-weight:800; font-size:14.5px; color:#1e293b; background:#fafbfc;">
            <i class="fas fa-award" style="color:#2b6cb0;"></i> Matriks Gred Bilik Darjah Mengikut Semester &middot; Ringkasan
        </div>
        <div style="padding:20px;">
            <p style="font-size:13px; color:#64748b; margin-bottom:16px;">
                Menunjukkan gred keseluruhan setiap pelajar mengikut semester. Gred keseluruhan dikira menggunakan purata berwajaran (atau purata mudah jika pemberat tidak ditetapkan) daripada <strong>percubaan terbaik</strong> pelajar pada ujian aktif.
            </p>
            
            <?php if (empty($students)): ?>
                <div style="text-align:center; padding:32px; color:#94a3b8; font-size:13.5px;">Tiada pelajar ditemui dalam sistem.</div>
            <?php else: ?>
                <div style="overflow-x:auto;">
                    <table class="custom-table" style="font-size:12.5px;">
                        <thead>
                            <tr>
                                <th>Nama Pelajar</th>
                                <?php foreach ($semesters_list as $sem): 
                                    // Count active tests in this semester
                                    $cntRes = $conn->query("SELECT COUNT(*) as c FROM test WHERE Semester = $sem AND IsActive = 1");
                                    $activeCount = $cntRes ? $cntRes->fetch_assoc()['c'] : 0;
                                ?>
                                    <th style="text-align:center;">
                                        Semester <?= $sem ?>
                                        <div style="font-size:9.5px; font-weight:normal; text-transform:none; color:#64748b; margin-top:2px;">
                                            (<?= $activeCount ?> ujian)
                                        </div>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $s): ?>
                                <tr>
                                    <td>
                                        <div style="font-weight:700; color:#1e293b;"><?= htmlspecialchars($s['Name']) ?></div>
                                        <div style="font-size:11px; color:#64748b;"><?= htmlspecialchars($s['Email']) ?></div>
                                    </td>
                                    
                                    <?php foreach ($semesters_list as $sem): 
                                        // Fetch tests in this semester
                                        $testsQuery = $conn->query("
                                            SELECT TestID, Weight 
                                            FROM test 
                                            WHERE Semester = $sem AND IsActive = 1
                                        ");
                                        
                                        $totalWeight = 0;
                                        $weightedSum = 0;
                                        $simpleSum = 0;
                                        $testsFetched = 0;
                                        $hasTakenAny = false;

                                        if ($testsQuery) {
                                            while ($tRow = $testsQuery->fetch_assoc()) {
                                                $tId = $tRow['TestID'];
                                                $w = $tRow['Weight'];

                                                // Get student's best completed attempt percentage
                                                $bestQuery = $conn->query("
                                                    SELECT MAX(Percentage) AS max_pct 
                                                    FROM test_submission 
                                                    WHERE UserID = {$s['UserID']} AND TestID = $tId AND Status = 'completed'
                                                ");
                                                $bestPct = 0;
                                                if ($bestQuery) {
                                                    $bRow = $bestQuery->fetch_assoc();
                                                    if ($bRow['max_pct'] !== null) {
                                                        $bestPct = (float)$bRow['max_pct'];
                                                        $hasTakenAny = true;
                                                    }
                                                }

                                                if ($w !== null && $w > 0) {
                                                    $weightedSum += ($bestPct * $w);
                                                    $totalWeight += $w;
                                                }
                                                $simpleSum += $bestPct;
                                                $testsFetched++;
                                            }
                                        }

                                        // Calculate final semester percentage
                                        $finalPct = 0;
                                        if ($testsFetched > 0) {
                                            if ($totalWeight > 0) {
                                                $finalPct = $weightedSum / $totalWeight;
                                            } else {
                                                $finalPct = $simpleSum / $testsFetched;
                                            }
                                        }
                                        
                                        $finalGrade = getGradeLetter($finalPct);
                                        $gradeClass = 'grade-' . strtolower(str_replace('+', 'plus', $finalGrade));
                                    ?>
                                        <td style="text-align:center;">
                                            <?php if ($hasTakenAny): ?>
                                                <div style="display:flex; flex-direction:column; align-items:center; gap:2px;">
                                                    <div class="grade-badge <?= $gradeClass ?>" style="width:28px; height:28px; font-size:11px;"><?= $finalGrade ?></div>
                                                    <span style="font-weight:700; color:#2b6cb0; font-size:12px;"><?= number_format($finalPct, 1) ?>%</span>
                                                </div>
                                            <?php else: ?>
                                                <span style="color:#94a3b8; font-size:12px;">Belum Diambil</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Attempt logs table -->
    <div class="form-card" style="padding:0; overflow:hidden;">
        <div style="padding:16px 20px; border-bottom:1px solid #edf2f7; font-weight:800; font-size:14.5px; color:#1e293b; background:#fafbfc; display:flex; justify-content:space-between; align-items:center;">
            <span><i class="fas fa-history" style="color:#2b6cb0;"></i> Semua Penyerahan Ujian</span>
            <span class="badge badge-blue"><?= count($submissions) ?> Percubaan</span>
        </div>
        
        <?php if (empty($submissions)): ?>
            <div style="text-align:center; padding:48px; color:#94a3b8; font-size:13.5px;">
                Tiada percubaan ujian dihantar oleh pelajar lagi.
            </div>
        <?php else: ?>
            <div style="overflow-x:auto;">
                <table class="custom-table">
                    <thead>
                        <tr>
                            <th>Pelajar</th>
                            <th>Tajuk Ujian</th>
                            <th>Tarikh / Tempoh</th>
                            <th>Markah</th>
                            <th>Gred</th>
                            <th>Status</th>
                            <th style="text-align:right;">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($submissions as $sub): 
                            $grade = getGradeLetter($sub['Percentage']);
                            $gClass = 'grade-' . strtolower(str_replace('+', 'plus', $grade));
                        ?>
                            <tr>
                                <td>
                                    <div style="font-weight:700; color:#1e293b;"><?= htmlspecialchars($sub['StudentName']) ?></div>
                                </td>
                                <td>
                                    <div style="font-weight:700; color:#1e293b;"><?= htmlspecialchars($sub['TestTitle']) ?></div>
                                    <div style="font-size:11.5px; color:#64748b; margin-top:2px;">
                                        Semester <?= htmlspecialchars($sub['Semester']) ?>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-size:13px; font-weight:600; color:#334155;">
                                        <?= date('d M Y, H:i', strtotime($sub['FinishedAt'] ?? $sub['StartedAt'])) ?>
                                    </div>
                                    <div style="font-size:11px; color:#64748b; margin-top:2px;">
                                        Tempoh: 
                                        <?php 
                                        if ($sub['FinishedAt']) {
                                            $diff = strtotime($sub['FinishedAt']) - strtotime($sub['StartedAt']);
                                            echo floor($diff / 60) . "m " . ($diff % 60) . "s";
                                        } else {
                                            echo "Tiada";
                                        }
                                        ?>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-size:14px; font-weight:800; color:#2b6cb0;">
                                        <?= number_format($sub['Percentage'], 1) ?>%
                                    </div>
                                    <div style="font-size:11px; color:#64748b; margin-top:2px;">
                                        <?= number_format($sub['EarnedPoints'], 2) ?> / <?= number_format($sub['TotalPoints'], 2) ?> mkh
                                    </div>
                                </td>
                                <td>
                                    <div class="grade-badge <?= $gClass ?>"><?= $grade ?></div>
                                </td>
                                <td>
                                    <span class="badge badge-<?= $sub['Status'] === 'completed' || $sub['Status'] === 'graded' ? 'green' : 'amber' ?>">
                                        <?= $sub['Status'] ?>
                                    </span>
                                </td>
                                <td style="text-align:right; white-space:nowrap;">
                                    <a href="tests.php?view_submission=<?= $sub['SubmissionID'] ?>" class="btn-outline" title="Semak Butiran Penyerahan Pelajar">
                                        <i class="fas fa-search"></i> Lihat Percubaan
                                    </a>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Adakah anda pasti mahu memadam percubaan penyerahan pelajar ini secara kekal?')">
                                        <input type="hidden" name="action" value="delete_submission"/>
                                        <input type="hidden" name="submission_id" value="<?= $sub['SubmissionID'] ?>"/>
                                        <button type="submit" class="btn-red" style="padding:8px 10px;" title="Padam Percubaan">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?php endif; ?>

<?php endif; ?>

<?php include '../includes/layout_bottom.php'; ?>
