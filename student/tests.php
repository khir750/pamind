<?php
session_start();
require_once '../auth/db.php';

// ── Kawalan Akses ──────────────────────────────────────────
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student');
    exit;
}

$studentId = $_SESSION['user_id'];

// ── Auto-expire: Tandakan percubaan tamat tempoh sebagai 'incomplete' ──
$conn->query("
    UPDATE test_submission ts
    JOIN test t ON ts.TestID = t.TestID
    SET ts.Status = 'incomplete',
        ts.FinishedAt = DATE_ADD(ts.StartedAt, INTERVAL t.Duration MINUTE)
    WHERE ts.UserID = $studentId
    AND ts.Status = 'in_progress'
    AND TIMESTAMPDIFF(SECOND, ts.StartedAt, NOW()) > (t.Duration * 60)
");

// ── AJAX: Auto-save jawapan ────────────────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'autosave') {
    header('Content-Type: application/json');

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        echo json_encode(['success' => false, 'error' => 'Kaedah tidak dibenarkan']);
        exit;
    }

    $subId  = (int)($_POST['submission_id'] ?? 0);
    $qId    = (int)($_POST['question_id'] ?? 0);
    $answer = trim($_POST['answer'] ?? '');

    if (!$subId || !$qId) {
        echo json_encode(['success' => false, 'error' => 'Parameter tidak lengkap']);
        exit;
    }

    // Sahkan percubaan milik pelajar dan masih in_progress
    $st = $conn->prepare("SELECT SubmissionID FROM test_submission WHERE SubmissionID = ? AND UserID = ? AND Status = 'in_progress'");
    $st->bind_param("ii", $subId, $studentId);
    $st->execute();
    $valid = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$valid) {
        echo json_encode(['success' => false, 'error' => 'Percubaan tidak sah atau telah tamat']);
        exit;
    }

    // Semak jika jawapan sudah wujud
    $st = $conn->prepare("SELECT AnswerID FROM test_answer WHERE SubmissionID = ? AND QuestionID = ?");
    $st->bind_param("ii", $subId, $qId);
    $st->execute();
    $existing = $st->get_result()->fetch_assoc();
    $st->close();

    if ($existing) {
        $st = $conn->prepare("UPDATE test_answer SET AnswerGiven = ? WHERE AnswerID = ?");
        $st->bind_param("si", $answer, $existing['AnswerID']);
    } else {
        $st = $conn->prepare("INSERT INTO test_answer (SubmissionID, QuestionID, AnswerGiven) VALUES (?, ?, ?)");
        $st->bind_param("iis", $subId, $qId, $answer);
    }
    $st->execute();
    $st->close();

    echo json_encode(['success' => true]);
    exit;
}

// ── Fungsi Gred ────────────────────────────────────────────
function getGradeLetter($pct) {
    if ($pct >= 90) return 'A+';
    if ($pct >= 80) return 'A';
    if ($pct >= 70) return 'B';
    if ($pct >= 60) return 'C';
    if ($pct >= 50) return 'D';
    return 'F';
}

// ── Parameter URL ──────────────────────────────────────────
$tab    = $_GET['tab'] ?? 'available';
$testId = isset($_GET['test_id']) ? (int)$_GET['test_id'] : 0;
$subId  = isset($_GET['submission_id']) ? (int)$_GET['submission_id'] : 0;

// ── Penghantaran Ujian (POST) ──────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_test'])) {
    $subId       = (int)$_POST['submission_id'];
    $testId      = (int)$_POST['test_id'];
    $postAnswers = $_POST['answers'] ?? [];

    // Sahkan percubaan
    $st = $conn->prepare("SELECT * FROM test_submission WHERE SubmissionID = ? AND UserID = ? AND Status = 'in_progress'");
    $st->bind_param("ii", $subId, $studentId);
    $st->execute();
    $sub = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$sub) {
        header("Location: tests.php?tab=available&err=" . urlencode("Percubaan ujian tidak sah atau sudah selesai."));
        exit;
    }

    // Ambil semua soalan
    $questions = [];
    $st = $conn->prepare("SELECT * FROM test_question WHERE TestID = ? ORDER BY OrderNum ASC, QuestionID ASC");
    $st->bind_param("i", $testId);
    $st->execute();
    $resQ = $st->get_result();
    while ($row = $resQ->fetch_assoc()) $questions[$row['QuestionID']] = $row;
    $st->close();

    // Padam jawapan auto-save (akan dimasukkan semula dengan gred)
    $st = $conn->prepare("DELETE FROM test_answer WHERE SubmissionID = ?");
    $st->bind_param("i", $subId);
    $st->execute();
    $st->close();

    $totalPoints  = 0;
    $earnedPoints = 0;

    $stmtAns = $conn->prepare("INSERT INTO test_answer (SubmissionID, QuestionID, AnswerGiven, IsCorrect, PointsAwarded) VALUES (?, ?, ?, ?, ?)");

    foreach ($questions as $qid => $q) {
        $ansGiven  = isset($postAnswers[$qid]) ? trim($postAnswers[$qid]) : null;
        $isCorrect = 0;
        $awarded   = 0.00;
        $maxPoints = (float)$q['Points'];
        $totalPoints += $maxPoints;

        if ($ansGiven !== null && $ansGiven !== '') {
            if ($q['QuestionType'] === 'MCQ' || $q['QuestionType'] === 'TrueFalse') {
                if ($ansGiven === $q['CorrectAnswer']) {
                    $isCorrect = 1;
                    $awarded   = $maxPoints;
                }
            }
        }

        $earnedPoints += $awarded;
        $stmtAns->bind_param("iisid", $subId, $qid, $ansGiven, $isCorrect, $awarded);
        $stmtAns->execute();
    }
    $stmtAns->close();

    $percentage  = $totalPoints > 0 ? ($earnedPoints / $totalPoints) * 100 : 0;
    $gradeLetter = getGradeLetter($percentage);

    $st = $conn->prepare("UPDATE test_submission SET FinishedAt = NOW(), TotalPoints = ?, EarnedPoints = ?, Percentage = ?, GradeLetter = ?, Status = 'completed' WHERE SubmissionID = ?");
    $st->bind_param("ddssi", $totalPoints, $earnedPoints, $percentage, $gradeLetter, $subId);
    $st->execute();
    $st->close();

    // Log aktiviti
    $resT = $conn->query("SELECT Title, Semester FROM test WHERE TestID = $testId");
    if ($resT && $tRow = $resT->fetch_assoc()) {
        logActivity($conn, $studentId, "Selesai ujian: {$tRow['Title']} (Sem {$tRow['Semester']})", null, $testId);
    }

    header("Location: tests.php?tab=results&submission_id=$subId&msg=" . urlencode("Ujian berjaya dihantar! Berikut adalah keputusan anda."));
    exit;
}

// ── Layout ─────────────────────────────────────────────────
$role        = 'student';
$pageName    = 'Ujian Pelajaran';
$pageTitle   = 'Ujian Pelajaran Saya';
$activeMenu  = 'Ujian Pelajaran';
$accentColor = '#2563eb';
$accentGrad  = 'linear-gradient(135deg,#1e3a8a,#2563eb)';
$accentRgb   = '37,99,235';
$menuItems   = [
    'Pembelajaran' => [
        ['label'=>'Papan Pemuka',    'icon'=>'fas fa-house',              'href'=>'dashboard.php'],
        [
            'label'=>'Aktiviti Pembelajaran', 'icon'=>'fas fa-chalkboard-teacher', 'href'=>'#',
            'children' => [
                ['label'=>'Nota Rujukan',     'href'=>'notes.php'],
                ['label'=>'Video',     'href'=>'video.php'],
                ['label'=>'Latihan Soalan', 'href'=>'questions.php'],
                ['label'=>'Soalan Tahun Lepas', 'href'=>'pastyear.php'],
            ]
        ],
        ['label'=>'Tugasan',  'icon'=>'fas fa-tasks',             'href'=>'assignments.php'],
        ['label'=>'Forum Perbincangan',   'icon'=>'fas fa-comments',          'href'=>'discussion.php'],
    ],
    'Kemajuan' => [
        ['label'=>'Keputusan & Gred',       'icon'=>'fas fa-chart-bar',         'href'=>'grades.php'],
        ['label'=>'Ujian Pelajaran', 'icon'=>'fas fa-file-signature',    'href'=>'tests.php'],
        ['label'=>'Permainan',        'icon'=>'fas fa-gamepad',           'href'=>'games.php'],
    ],
];

include '../includes/layout_top.php';
?>

<style>
/* ═══════════════════════════════════════════════════════════
   UJIAN PELAJARAN — STYLES
   ═══════════════════════════════════════════════════════════ */

/* — Page Header — */
.tests-page-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:24px; }
.tests-page-header h1 { font-family:'Plus Jakarta Sans',sans-serif; font-size:26px; font-weight:800; color:#0f172a; margin:0; }
.tests-page-header .subtitle { font-size:14px; color:#64748b; margin-top:4px; font-weight:500; }
.tests-header-illus { width:90px; height:90px; background:linear-gradient(135deg,#dbeafe,#eff6ff); border-radius:20px; display:flex; align-items:center; justify-content:center; position:relative; }
.tests-header-illus i { font-size:38px; color:#2563eb; }
.tests-header-illus::after { content:'✓'; position:absolute; top:8px; right:8px; width:22px; height:22px; background:#22c55e; color:#fff; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:12px; font-weight:800; }

/* — Section Card — */
.tests-section { background:#fff; border:1px solid #e2e8f0; border-radius:14px; overflow:hidden; box-shadow:0 4px 6px -1px rgba(0,0,0,.03),0 2px 4px -1px rgba(0,0,0,.02); }
.tests-section-header { padding:18px 24px; border-bottom:1px solid #edf2f7; display:flex; justify-content:space-between; align-items:center; background:#fafbfc; }
.tests-section-header .section-title { display:flex; align-items:center; gap:12px; }
.tests-section-header .section-icon { width:40px; height:40px; background:linear-gradient(135deg,#1e3a8a,#2563eb); border-radius:10px; display:flex; align-items:center; justify-content:center; color:#fff; font-size:16px; }
.tests-section-header h2 { font-size:16px; font-weight:800; color:#0f172a; margin:0; }
.tests-section-header .section-desc { font-size:12px; color:#64748b; margin-top:2px; }
.tests-count-badge { background:linear-gradient(135deg,#1e3a8a,#2563eb); color:#fff; padding:6px 14px; border-radius:8px; font-size:12px; font-weight:700; white-space:nowrap; }

/* — Toolbar — */
.tests-toolbar { display:flex; align-items:center; gap:12px; padding:14px 24px; border-bottom:1px solid #f1f5f9; flex-wrap:wrap; }
.search-box { flex:1; min-width:200px; position:relative; }
.search-box input { width:100%; padding:9px 14px 9px 38px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:13px; font-family:inherit; background:#fff; transition:border-color .15s; }
.search-box input:focus { border-color:#2563eb; outline:none; box-shadow:0 0 0 3px rgba(37,99,235,.08); }
.search-box i { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#94a3b8; font-size:13px; }
.filter-select { padding:9px 32px 9px 12px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:13px; font-family:inherit; background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E") no-repeat right 10px center; appearance:none; cursor:pointer; font-weight:600; color:#334155; }
.filter-select:focus { border-color:#2563eb; outline:none; }
.sort-box { display:flex; align-items:center; gap:6px; margin-left:auto; font-size:12px; color:#64748b; }

/* — Data Table — */
.tests-table { width:100%; border-collapse:collapse; }
.tests-table thead th { padding:12px 16px; font-size:11px; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:.5px; text-align:left; border-bottom:1px solid #edf2f7; background:#fafbfc; white-space:nowrap; }
.tests-table tbody tr { border-bottom:1px solid #f1f5f9; transition:background .12s; }
.tests-table tbody tr:hover { background:#f8fafc; }
.tests-table tbody tr:last-child { border-bottom:none; }
.tests-table tbody td { padding:16px; vertical-align:middle; font-size:13.5px; }

/* — Test Name Cell — */
.test-name-cell { display:flex; align-items:center; gap:14px; min-width:220px; }
.test-icon { width:42px; height:42px; background:linear-gradient(135deg,#dbeafe,#eff6ff); border-radius:10px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
.test-icon i { font-size:18px; color:#2563eb; }
.test-name-cell .test-title { font-weight:700; color:#0f172a; font-size:14px; line-height:1.3; }
.test-name-cell .test-desc { font-size:12px; color:#64748b; margin-top:2px; line-height:1.3; }

/* — Badges — */
.badge { display:inline-flex; align-items:center; gap:4px; padding:4px 10px; border-radius:6px; font-size:11px; font-weight:800; text-transform:uppercase; white-space:nowrap; }
.badge-blue   { background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; }
.badge-green  { background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; }
.badge-amber  { background:#fffbeb; color:#b45309; border:1px solid #fef3c7; }
.badge-red    { background:#fef2f2; color:#b91c1c; border:1px solid #fee2e2; }
.badge-gray   { background:#f8fafc; color:#475569; border:1px solid #e2e8f0; }
.badge-purple { background:#faf5ff; color:#7c3aed; border:1px solid #e9d5ff; }
.badge-teal   { background:#f0fdfa; color:#0f766e; border:1px solid #99f6e4; }

/* — Status Badges — */
.status-badge { display:inline-flex; align-items:center; gap:5px; padding:5px 12px; border-radius:20px; font-size:11px; font-weight:700; }
.status-not-started  { background:#f1f5f9; color:#64748b; }
.status-not-started::before  { content:''; width:7px; height:7px; border-radius:50%; background:#94a3b8; }
.status-in-progress  { background:#fff7ed; color:#c2410c; }
.status-in-progress::before  { content:''; width:7px; height:7px; border-radius:50%; background:#f97316; animation:pulse-dot 1.5s infinite; }
.status-completed    { background:#f0fdf4; color:#15803d; }
.status-completed::before    { content:''; width:7px; height:7px; border-radius:50%; background:#22c55e; }
.status-incomplete   { background:#fef2f2; color:#b91c1c; }
.status-incomplete::before   { content:''; width:7px; height:7px; border-radius:50%; background:#ef4444; }

@keyframes pulse-dot {
    0%,100% { opacity:1; transform:scale(1); }
    50% { opacity:.5; transform:scale(1.3); }
}

/* — Details Cell — */
.detail-items { display:flex; flex-direction:column; gap:3px; }
.detail-item { display:flex; align-items:center; gap:6px; font-size:12px; color:#475569; }
.detail-item i { color:#94a3b8; font-size:11px; width:14px; text-align:center; }
.detail-item strong { color:#1e293b; }

/* — Score Cell — */
.score-display { text-align:center; }
.score-display .score-val { font-size:16px; font-weight:800; color:#0f172a; }
.score-display .score-pct { font-size:11px; color:#64748b; margin-top:1px; }
.score-na { color:#cbd5e1; font-size:22px; font-weight:300; }
.score-na-text { font-size:11px; color:#94a3b8; margin-top:2px; }

/* — Action Buttons — */
.btn-start { background:linear-gradient(135deg,#1e3a8a,#2563eb); color:#fff; border:none; padding:9px 18px; border-radius:8px; font-size:12.5px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:7px; transition:all .15s; text-decoration:none; font-family:inherit; white-space:nowrap; }
.btn-start:hover { opacity:.92; transform:translateY(-1px); box-shadow:0 4px 12px rgba(37,99,235,.25); }
.btn-continue { background:#fff; color:#2563eb; border:1.5px solid #bfdbfe; padding:9px 18px; border-radius:8px; font-size:12.5px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:7px; transition:all .15s; text-decoration:none; font-family:inherit; white-space:nowrap; }
.btn-continue:hover { background:#eff6ff; border-color:#2563eb; }
.btn-score { background:#f0fdf4; color:#15803d; border:1.5px solid #bbf7d0; padding:9px 14px; border-radius:8px; font-size:12.5px; font-weight:700; display:inline-flex; align-items:center; gap:6px; text-decoration:none; cursor:pointer; font-family:inherit; white-space:nowrap; }
.btn-score:hover { background:#dcfce7; }

/* — Three Dot Menu — */
.dot-menu { position:relative; display:inline-block; }
.dot-menu-btn { background:none; border:1px solid transparent; padding:6px 8px; border-radius:6px; cursor:pointer; color:#94a3b8; font-size:16px; transition:all .12s; }
.dot-menu-btn:hover { background:#f1f5f9; color:#475569; border-color:#e2e8f0; }
.dot-menu-dropdown { display:none; position:absolute; right:0; top:100%; margin-top:4px; background:#fff; border:1px solid #e2e8f0; border-radius:10px; box-shadow:0 10px 25px rgba(0,0,0,.1); min-width:180px; z-index:50; overflow:hidden; }
.dot-menu-dropdown.show { display:block; animation:menuFadeIn .15s ease; }
.dot-menu-dropdown a { display:flex; align-items:center; gap:10px; padding:10px 16px; font-size:13px; font-weight:600; color:#334155; text-decoration:none; transition:background .1s; }
.dot-menu-dropdown a:hover { background:#f8fafc; }
.dot-menu-dropdown a i { width:16px; text-align:center; color:#64748b; }
@keyframes menuFadeIn { from { opacity:0; transform:translateY(-4px); } to { opacity:1; transform:translateY(0); } }

/* — Pagination — */
.tests-footer { padding:14px 24px; border-top:1px solid #f1f5f9; display:flex; justify-content:space-between; align-items:center; background:#fafbfc; }
.tests-footer .showing-text { font-size:12.5px; color:#64748b; font-weight:500; }
.pagination { display:flex; align-items:center; gap:4px; }
.pagination button { width:34px; height:34px; border:1px solid #e2e8f0; background:#fff; border-radius:8px; cursor:pointer; font-size:12px; font-weight:700; color:#475569; display:flex; align-items:center; justify-content:center; transition:all .12s; }
.pagination button:hover { background:#f1f5f9; border-color:#cbd5e1; }
.pagination button.active { background:linear-gradient(135deg,#1e3a8a,#2563eb); color:#fff; border-color:transparent; }
.pagination button:disabled { opacity:.4; cursor:not-allowed; }

/* — Modals — */
.modal-overlay { display:none; position:fixed; inset:0; background:rgba(15,23,42,.55); backdrop-filter:blur(4px); z-index:9999; justify-content:center; align-items:center; }
.modal-overlay.show { display:flex; animation:overlayIn .2s ease; }
@keyframes overlayIn { from { opacity:0; } to { opacity:1; } }
.modal-box { background:#fff; border-radius:16px; padding:32px; max-width:440px; width:90%; box-shadow:0 25px 50px rgba(0,0,0,.15); animation:modalSlideIn .25s ease; }
@keyframes modalSlideIn { from { opacity:0; transform:translateY(16px) scale(.97); } to { opacity:1; transform:translateY(0) scale(1); } }
.modal-box .modal-icon { width:56px; height:56px; background:linear-gradient(135deg,#dbeafe,#eff6ff); border-radius:14px; display:flex; align-items:center; justify-content:center; margin-bottom:18px; }
.modal-box .modal-icon i { font-size:24px; color:#2563eb; }
.modal-box .modal-icon.warning { background:linear-gradient(135deg,#fef3c7,#fffbeb); }
.modal-box .modal-icon.warning i { color:#f59e0b; }
.modal-box h3 { font-family:'Plus Jakarta Sans',sans-serif; font-size:18px; font-weight:800; color:#0f172a; margin:0 0 8px 0; }
.modal-box p { font-size:13.5px; color:#64748b; line-height:1.6; margin:0 0 20px 0; }
.modal-info-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:24px; }
.modal-info-item { background:#f8fafc; border:1px solid #edf2f7; border-radius:10px; padding:12px 14px; display:flex; align-items:center; gap:10px; }
.modal-info-item i { font-size:18px; color:#2563eb; }
.modal-info-item .info-label { font-size:11px; color:#64748b; font-weight:600; text-transform:uppercase; }
.modal-info-item .info-value { font-size:14px; font-weight:700; color:#0f172a; }
.modal-actions { display:flex; gap:10px; justify-content:flex-end; }
.modal-actions .btn-cancel { background:#f1f5f9; color:#475569; border:none; padding:10px 20px; border-radius:8px; font-size:13.5px; font-weight:700; cursor:pointer; font-family:inherit; transition:background .12s; }
.modal-actions .btn-cancel:hover { background:#e2e8f0; }
.modal-actions .btn-confirm { background:linear-gradient(135deg,#1e3a8a,#2563eb); color:#fff; border:none; padding:10px 24px; border-radius:8px; font-size:13.5px; font-weight:700; cursor:pointer; font-family:inherit; display:flex; align-items:center; gap:6px; transition:all .15s; text-decoration:none; }
.modal-actions .btn-confirm:hover { opacity:.92; }

/* — Alerts — */
.alert-ok  { background:#eff6ff; border:1px solid #bfdbfe; color:#2563eb; padding:12px 16px; border-radius:10px; font-size:13.5px; margin-bottom:20px; font-weight:600; display:flex; align-items:center; gap:8px; }
.alert-err { background:#fef2f2; border:1px solid #fee2e2; color:#dc2626; padding:12px 16px; border-radius:10px; font-size:13.5px; margin-bottom:20px; font-weight:600; display:flex; align-items:center; gap:8px; }

/* — Grade Badge — */
.grade-badge { width:34px; height:34px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:12px; }
.grade-aplus { background:#f0fdf4; color:#15803d; border:2px solid #22c55e; }
.grade-a     { background:#f0fdf4; color:#166534; border:1.5px solid #4ade80; }
.grade-b     { background:#eff6ff; color:#1d4ed8; border:1.5px solid #60a5fa; }
.grade-c     { background:#fffbeb; color:#b45309; border:1.5px solid #fbbf24; }
.grade-d     { background:#fff7ed; color:#c2410c; border:1.5px solid #fb923c; }
.grade-f     { background:#fef2f2; color:#b91c1c; border:2.5px solid #ef4444; }

/* — Take Test — */
.form-card { background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:22px; margin-bottom:16px; box-shadow:0 4px 6px -1px rgba(0,0,0,.02); }
.form-card h3 { font-size:15px; font-weight:800; color:#1e293b; margin-bottom:16px; padding-bottom:12px; border-bottom:1px solid #f1f5f9; display:flex; align-items:center; justify-content:space-between; }
.timer-container { position:sticky; top:0; z-index:99; background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:14px 22px; display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; box-shadow:0 4px 12px rgba(0,0,0,.06); }
.question-option-label { display:flex; align-items:center; gap:12px; padding:13px 16px; border:1.5px solid #e2e8f0; border-radius:10px; margin-bottom:10px; cursor:pointer; transition:all .15s; font-size:13.5px; font-weight:500; }
.question-option-label:hover { border-color:#3b82f6; background-color:#eff6ff; }
.question-option-label input[type="radio"] { width:18px; height:18px; cursor:pointer; accent-color:#2563eb; }
.question-option-label.selected { border-color:#2563eb; background-color:#eff6ff; font-weight:600; }
.question-option-label .save-check { margin-left:auto; color:#22c55e; font-size:13px; opacity:0; transition:opacity .3s; }
.question-option-label .save-check.visible { opacity:1; }
.test-grid { display:grid; grid-template-columns:1fr; gap:20px; }
@media (min-width:900px) { .test-grid { grid-template-columns:1fr 280px; } }

/* — Question Navigation Grid — */
.q-nav-grid { display:grid; grid-template-columns:repeat(5, 1fr); gap:6px; margin-bottom:14px; }
.q-nav-btn { width:100%; aspect-ratio:1; border:1.5px solid #e2e8f0; background:#fff; border-radius:8px; font-size:12px; font-weight:700; color:#475569; cursor:pointer; display:flex; align-items:center; justify-content:center; transition:all .12s; }
.q-nav-btn:hover { border-color:#2563eb; background:#eff6ff; }
.q-nav-btn.answered { border-color:#22c55e; background:#f0fdf4; color:#15803d; }
.q-nav-btn.current { border-color:#2563eb; background:#2563eb; color:#fff; }

/* — Responsive — */
@media (max-width:900px) {
    .tests-page-header { flex-direction:column; align-items:flex-start; gap:16px; }
    .tests-header-illus { display:none; }
    .tests-toolbar { flex-direction:column; }
    .search-box { width:100%; }
    .tests-table { font-size:12px; }
    .test-name-cell { min-width:auto; }
    .modal-info-grid { grid-template-columns:1fr; }
}
@media (max-width:600px) {
    .tests-table thead { display:none; }
    .tests-table tbody tr { display:block; padding:16px; border-bottom:1px solid #edf2f7; }
    .tests-table tbody td { display:block; padding:4px 0; border:none; }
    .tests-table tbody td::before { content:attr(data-label); font-size:10px; font-weight:700; color:#94a3b8; text-transform:uppercase; display:block; margin-bottom:2px; }
}

/* — btn-blue & btn-gray for test-taking — */
.btn-blue { background:linear-gradient(135deg,#1e3a8a,#2563eb); color:#fff; border:none; padding:10px 18px; border-radius:8px; font-family:inherit; font-size:13.5px; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:8px; transition:opacity .15s; text-decoration:none; }
.btn-blue:hover { opacity:.92; }
.btn-gray { background:#f1f5f9; color:#475569; border:none; padding:10px 18px; border-radius:8px; font-family:inherit; font-size:13.5px; font-weight:700; cursor:pointer; text-decoration:none; display:inline-flex; align-items:center; gap:6px; }
.btn-gray:hover { background:#e2e8f0; }
.btn-outline { background:#fff; color:#2563eb; border:1.5px solid #bfdbfe; padding:8px 12px; border-radius:6px; font-size:12.5px; font-weight:700; text-decoration:none; display:inline-flex; align-items:center; gap:6px; cursor:pointer; }
.btn-outline:hover { background:#eff6ff; }

/* — Expired Banner — */
.expired-banner { background:linear-gradient(135deg,#fef2f2,#fff5f5); border:1.5px solid #fecaca; border-radius:12px; padding:24px; text-align:center; margin-bottom:20px; }
.expired-banner i { font-size:40px; color:#ef4444; margin-bottom:12px; }
.expired-banner h3 { font-size:17px; font-weight:800; color:#991b1b; margin:0 0 6px 0; }
.expired-banner p { font-size:13.5px; color:#b91c1c; margin:0; }
</style>

<!-- ═══════════════════════════════════════════════════════════
     MESEJ AMARAN
     ═══════════════════════════════════════════════════════════ -->
<?php if (!empty($_GET['msg'])): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($_GET['msg']) ?></div><?php endif; ?>
<?php if (!empty($_GET['err'])): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($_GET['err']) ?></div><?php endif; ?>


<!-- ═══════════════════════════════════════════════════════════
     TAB 1: SENARAI UJIAN
     ═══════════════════════════════════════════════════════════ -->
<?php if ($tab === 'available'):
    // Ambil semua ujian aktif
    $tests = [];
    $res = $conn->query("SELECT t.* FROM test t WHERE t.IsActive = 1 ORDER BY t.Semester ASC, t.TestID ASC");
    if ($res) while ($row = $res->fetch_assoc()) $tests[] = $row;

    // Untuk setiap ujian, dapatkan status pelajar
    foreach ($tests as &$t) {
        $tId = $t['TestID'];
        $st = $conn->prepare("
            SELECT
                SUM(Status = 'in_progress') AS ip_count,
                SUM(Status IN ('completed','graded')) AS comp_count,
                SUM(Status = 'incomplete') AS inc_count,
                MAX(CASE WHEN Status IN ('completed','graded') THEN Percentage END) AS best_pct,
                MAX(CASE WHEN Status IN ('completed','graded') THEN SubmissionID END) AS last_comp_sub,
                SUM(CASE WHEN Status IN ('completed','graded') THEN 1 ELSE 0 END) AS attempt_count
            FROM test_submission
            WHERE UserID = ? AND TestID = ?
        ");
        $st->bind_param("ii", $studentId, $tId);
        $st->execute();
        $info = $st->get_result()->fetch_assoc();
        $st->close();

        $t['_ip_count']      = (int)($info['ip_count'] ?? 0);
        $t['_comp_count']    = (int)($info['comp_count'] ?? 0);
        $t['_inc_count']     = (int)($info['inc_count'] ?? 0);
        $t['_best_pct']      = $info['best_pct'];
        $t['_last_comp_sub'] = $info['last_comp_sub'];
        $t['_attempt_count'] = (int)($info['attempt_count'] ?? 0);

        // Tentukan status
        if ($t['_ip_count'] > 0)        $t['_status'] = 'in_progress';
        elseif ($t['_comp_count'] > 0)   $t['_status'] = 'completed';
        elseif ($t['_inc_count'] > 0)    $t['_status'] = 'incomplete';
        else                             $t['_status'] = 'not_started';

        // Semak kunci tarikh
        $t['_locked'] = false;
        if ($t['DateAvailable'] !== null && time() < strtotime($t['DateAvailable'])) {
            $t['_locked'] = true;
            $t['_lock_msg'] = date('d M Y, h:i A', strtotime($t['DateAvailable']));
        }
    }
    unset($t);
?>

<!-- Page Header -->
<div class="tests-page-header">
    <div>
        <h1>Ujian Pelajaran Saya</h1>
        <div class="subtitle">Ambil ujian, jejak kemajuan anda, dan tingkatkan kefahaman.</div>
    </div>
    <div class="tests-header-illus">
        <i class="fas fa-clipboard-list"></i>
    </div>
</div>

<!-- Section Card -->
<div class="tests-section">
    <div class="tests-section-header">
        <div class="section-title">
            <div class="section-icon"><i class="fas fa-file-alt"></i></div>
            <div>
                <h2>Ujian Semester</h2>
                <div class="section-desc">Ujian latihan dan kuiz untuk persediaan semester anda.</div>
            </div>
        </div>
        <div class="tests-count-badge"><?= count($tests) ?> Ujian Tersedia</div>
    </div>

    <!-- Toolbar -->
    <div class="tests-toolbar">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <input type="text" id="searchInput" placeholder="Cari ujian..." oninput="filterTests()">
        </div>
        <select class="filter-select" id="filterType" onchange="filterTests()">
            <option value="">Semua Jenis</option>
            <option value="MCQ">MCQ</option>
            <option value="TrueFalse">Betul/Salah</option>
        </select>
        <select class="filter-select" id="filterSemester" onchange="filterTests()">
            <option value="">Semua Semester</option>
            <option value="1">Semester 1</option>
            <option value="2">Semester 2</option>
            <option value="3">Semester 3</option>
        </select>
        <div class="sort-box">
            <i class="fas fa-sort-amount-down"></i>
            <select class="filter-select" id="sortOrder" onchange="filterTests()">
                <option value="newest">Terbaru Dahulu</option>
                <option value="oldest">Terlama Dahulu</option>
            </select>
        </div>
    </div>

    <?php if (empty($tests)): ?>
        <div style="text-align:center; padding:60px 20px; color:#94a3b8;">
            <i class="fas fa-inbox" style="font-size:40px; margin-bottom:12px; display:block;"></i>
            <div style="font-size:14px; font-weight:600;">Tiada ujian aktif buat masa ini.</div>
            <div style="font-size:12px; margin-top:4px;">Sila semak semula kemudian!</div>
        </div>
    <?php else: ?>
        <div style="overflow-x:auto;">
            <table class="tests-table" id="testsTable">
                <thead>
                    <tr>
                        <th>Ujian</th>
                        <th>Semester</th>
                        <th>Jenis</th>
                        <th>Butiran</th>
                        <th>Markah Terbaik</th>
                        <th>Status</th>
                        <th style="text-align:right;">Tindakan</th>
                    </tr>
                </thead>
                <tbody id="testsBody">
                    <?php foreach ($tests as $t):
                        $tId = $t['TestID'];
                        $typeLabel = $t['TestType'] === 'TrueFalse' ? 'Betul/Salah' : $t['TestType'];
                        $typeBadge = $t['TestType'] === 'MCQ' ? 'badge-blue' : ($t['TestType'] === 'TrueFalse' ? 'badge-teal' : 'badge-purple');
                    ?>
                        <tr class="test-row"
                            data-title="<?= htmlspecialchars(strtolower($t['Title'])) ?>"
                            data-type="<?= $t['TestType'] ?>"
                            data-semester="<?= $t['Semester'] ?? 1 ?>"
                            data-id="<?= $tId ?>">

                            <!-- Ujian -->
                            <td data-label="Ujian">
                                <div class="test-name-cell">
                                    <div class="test-icon"><i class="fas fa-file-alt"></i></div>
                                    <div>
                                        <div class="test-title"><?= htmlspecialchars($t['Title']) ?></div>
                                        <div class="test-desc"><?= htmlspecialchars(mb_substr($t['Description'] ?? '', 0, 60)) ?><?= mb_strlen($t['Description'] ?? '') > 60 ? '...' : '' ?></div>
                                    </div>
                                </div>
                            </td>

                            <!-- Semester -->
                            <td data-label="Semester">
                                <span class="badge <?= ($t['Semester'] ?? 1) == 1 ? 'badge-blue' : (($t['Semester'] ?? 1) == 2 ? 'badge-green' : 'badge-purple') ?>">
                                    Semester <?= $t['Semester'] ?? 1 ?>
                                </span>
                            </td>

                            <!-- Jenis -->
                            <td data-label="Jenis">
                                <span class="badge <?= $typeBadge ?>"><?= $typeLabel ?></span>
                            </td>

                            <!-- Butiran -->
                            <td data-label="Butiran">
                                <div class="detail-items">
                                    <div class="detail-item"><i class="fas fa-question-circle"></i> <strong><?= $t['NumQuestions'] ?></strong> Soalan</div>
                                    <div class="detail-item"><i class="fas fa-clock"></i> <strong><?= $t['Duration'] ?></strong> minit</div>
                                    <div class="detail-item"><i class="fas fa-redo"></i> <strong><?= $t['_attempt_count'] ?></strong> Percubaan</div>
                                </div>
                            </td>

                            <!-- Markah Terbaik -->
                            <td data-label="Markah Terbaik">
                                <?php if ($t['_best_pct'] !== null):
                                    $gl = getGradeLetter($t['_best_pct']);
                                    $glClass = 'grade-' . strtolower(str_replace('+','plus',$gl));
                                ?>
                                    <div class="score-display">
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <div class="grade-badge <?= $glClass ?>" style="width:30px; height:30px; font-size:11px;"><?= $gl ?></div>
                                            <div>
                                                <div class="score-val"><?= number_format($t['_best_pct'],1) ?>%</div>
                                            </div>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div style="text-align:center;">
                                        <div class="score-na">—</div>
                                        <div class="score-na-text">Belum dicuba</div>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Status -->
                            <td data-label="Status">
                                <?php if ($t['_locked']): ?>
                                    <span class="badge badge-amber"><i class="fas fa-lock"></i> Dikunci</span>
                                <?php elseif ($t['_status'] === 'not_started'): ?>
                                    <span class="status-badge status-not-started">Belum Mula</span>
                                <?php elseif ($t['_status'] === 'in_progress'): ?>
                                    <span class="status-badge status-in-progress">Sedang Menjawab</span>
                                <?php elseif ($t['_status'] === 'completed'): ?>
                                    <span class="status-badge status-completed">Selesai</span>
                                <?php elseif ($t['_status'] === 'incomplete'): ?>
                                    <span class="status-badge status-incomplete">Tidak Lengkap</span>
                                <?php endif; ?>
                            </td>

                            <!-- Tindakan -->
                            <td data-label="Tindakan" style="text-align:right; white-space:nowrap;">
                                <?php if ($t['_locked']): ?>
                                    <span style="font-size:11px; color:#b45309; font-weight:600;">
                                        <i class="fas fa-lock"></i> <?= $t['_lock_msg'] ?>
                                    </span>
                                <?php elseif ($t['_status'] === 'not_started'): ?>
                                    <button class="btn-start" onclick="showStartModal(<?= $tId ?>, '<?= addslashes($t['Title']) ?>', <?= $t['Duration'] ?>, <?= $t['NumQuestions'] ?>, 'start')">
                                        <i class="fas fa-play"></i> Mula Ujian
                                    </button>
                                <?php elseif ($t['_status'] === 'in_progress'): ?>
                                    <button class="btn-continue" onclick="showStartModal(<?= $tId ?>, '<?= addslashes($t['Title']) ?>', <?= $t['Duration'] ?>, <?= $t['NumQuestions'] ?>, 'continue')">
                                        <i class="fas fa-play"></i> Sambung
                                    </button>
                                <?php elseif ($t['_status'] === 'completed'): ?>
                                    <a href="tests.php?tab=results&submission_id=<?= $t['_last_comp_sub'] ?>" class="btn-score">
                                        <i class="fas fa-chart-bar"></i> <?= number_format($t['_best_pct'],1) ?>%
                                    </a>
                                <?php elseif ($t['_status'] === 'incomplete'): ?>
                                    <span class="badge badge-red"><i class="fas fa-times-circle"></i> Tidak Lengkap</span>
                                <?php endif; ?>

                                <!-- Three-dot menu -->
                                <?php if (!$t['_locked']): ?>
                                <div class="dot-menu" style="display:inline-block; vertical-align:middle; margin-left:4px;">
                                    <button class="dot-menu-btn" onclick="toggleDotMenu(this, event)"><i class="fas fa-ellipsis-v"></i></button>
                                    <div class="dot-menu-dropdown">
                                        <?php if ($t['_status'] === 'completed' || $t['_status'] === 'incomplete'): ?>
                                            <a href="#" onclick="showStartModal(<?= $tId ?>, '<?= addslashes($t['Title']) ?>', <?= $t['Duration'] ?>, <?= $t['NumQuestions'] ?>, 'start'); return false;">
                                                <i class="fas fa-redo"></i> Cuba Semula
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($t['_comp_count'] > 0): ?>
                                            <a href="tests.php?tab=results&submission_id=<?= $t['_last_comp_sub'] ?>">
                                                <i class="fas fa-poll"></i> Lihat Keputusan
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($t['_status'] === 'not_started'): ?>
                                            <a href="#" onclick="showStartModal(<?= $tId ?>, '<?= addslashes($t['Title']) ?>', <?= $t['Duration'] ?>, <?= $t['NumQuestions'] ?>, 'start'); return false;">
                                                <i class="fas fa-play-circle"></i> Mula Ujian
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Footer / Pagination -->
        <div class="tests-footer">
            <div class="showing-text" id="showingText">Menunjukkan 1 hingga <?= count($tests) ?> daripada <?= count($tests) ?> ujian</div>
            <div class="pagination" id="paginationControls"></div>
        </div>
    <?php endif; ?>
</div>

<!-- Start / Continue Test Modal -->
<div class="modal-overlay" id="startModal">
    <div class="modal-box">
        <div class="modal-icon" id="startModalIcon">
            <i class="fas fa-clipboard-check"></i>
        </div>
        <h3 id="startModalTitle">Bersedia untuk Mula Ujian?</h3>
        <p id="startModalMsg">Sebaik sahaja anda mula, pemasa akan bermula. Anda boleh keluar dan kembali, tetapi ujian mesti diselesaikan dalam masa yang ditetapkan.</p>
        <div class="modal-info-grid">
            <div class="modal-info-item">
                <i class="fas fa-clock"></i>
                <div>
                    <div class="info-label">Tempoh</div>
                    <div class="info-value" id="modalDuration">30 minit</div>
                </div>
            </div>
            <div class="modal-info-item">
                <i class="fas fa-question-circle"></i>
                <div>
                    <div class="info-label">Soalan</div>
                    <div class="info-value" id="modalQuestions">10 soalan</div>
                </div>
            </div>
        </div>
        <div class="modal-actions">
            <button class="btn-cancel" onclick="closeStartModal()">Batal</button>
            <a class="btn-confirm" id="modalStartBtn" href="#">
                <i class="fas fa-play"></i> <span id="modalBtnText">Mula Ujian</span>
            </a>
        </div>
    </div>
</div>


<!-- ═══════════════════════════════════════════════════════════
     TAB 2: MENJAWAB UJIAN
     ═══════════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'take' && $testId > 0):
    // Ambil butiran ujian
    $st = $conn->prepare("SELECT t.* FROM test t WHERE t.TestID = ? AND t.IsActive = 1");
    $st->bind_param("i", $testId);
    $st->execute();
    $test = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$test) {
        echo "<script>window.location.href='tests.php?tab=available&err=" . urlencode("Ujian tidak dijumpai atau tidak aktif.") . "';</script>";
        exit;
    }

    // Semak kunci tarikh
    if ($test['DateAvailable'] !== null && time() < strtotime($test['DateAvailable'])) {
        echo "<script>window.location.href='tests.php?tab=available&err=" . urlencode("Ujian ini dikunci sehingga " . $test['DateAvailable']) . "';</script>";
        exit;
    }

    // Semak percubaan in_progress sedia ada
    $sub = null;
    $st = $conn->prepare("SELECT *, TIMESTAMPDIFF(SECOND, StartedAt, NOW()) as ElapsedSec FROM test_submission WHERE UserID = ? AND TestID = ? AND Status = 'in_progress' ORDER BY SubmissionID DESC LIMIT 1");
    $st->bind_param("ii", $studentId, $testId);
    $st->execute();
    $sub = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$sub) {
        // Cipta percubaan baru
        $st = $conn->prepare("INSERT INTO test_submission (TestID, UserID, StartedAt, Status) VALUES (?, ?, NOW(), 'in_progress')");
        $st->bind_param("ii", $testId, $studentId);
        $st->execute();
        $newSubId = $conn->insert_id;
        $st->close();

        $st = $conn->prepare("SELECT *, TIMESTAMPDIFF(SECOND, StartedAt, NOW()) as ElapsedSec FROM test_submission WHERE SubmissionID = ?");
        $st->bind_param("i", $newSubId);
        $st->execute();
        $sub = $st->get_result()->fetch_assoc();
        $st->close();
    }

    // Kira masa berbaki
    $elapsed      = (int)($sub['ElapsedSec'] ?? 0);
    $totalAllowed = $test['Duration'] * 60;
    $remaining    = $totalAllowed - $elapsed;

    if ($remaining <= 0) {
        // Auto-hantar ujian tamat tempoh
        ?>
        <div class="expired-banner">
            <i class="fas fa-hourglass-end"></i>
            <h3>Masa Ujian Telah Tamat</h3>
            <p>Jawapan anda sedang dihantar secara automatik...</p>
        </div>
        <form id="expiredForm" method="POST" action="tests.php">
            <input type="hidden" name="submit_test" value="1" />
            <input type="hidden" name="submission_id" value="<?= $sub['SubmissionID'] ?>" />
            <input type="hidden" name="test_id" value="<?= $test['TestID'] ?>" />
            <?php
            // Masukkan jawapan auto-save sebagai input tersembunyi
            $savedAns = [];
            $stSaved = $conn->prepare("SELECT QuestionID, AnswerGiven FROM test_answer WHERE SubmissionID = ?");
            $stSaved->bind_param("i", $sub['SubmissionID']);
            $stSaved->execute();
            $resSaved = $stSaved->get_result();
            while ($sa = $resSaved->fetch_assoc()) {
                if ($sa['AnswerGiven'] !== null && $sa['AnswerGiven'] !== '') {
                    echo '<input type="hidden" name="answers[' . (int)$sa['QuestionID'] . ']" value="' . htmlspecialchars($sa['AnswerGiven']) . '" />';
                }
            }
            $stSaved->close();
            ?>
        </form>
        <script>document.getElementById('expiredForm').submit();</script>
        <?php
        exit;
    }

    // Ambil soalan ujian
    $questions = [];
    $st = $conn->prepare("SELECT * FROM test_question WHERE TestID = ? ORDER BY OrderNum ASC, QuestionID ASC");
    $st->bind_param("i", $testId);
    $st->execute();
    $resQ = $st->get_result();
    while ($r = $resQ->fetch_assoc()) $questions[] = $r;
    $st->close();

    // Ambil jawapan auto-save sedia ada
    $savedAnswers = [];
    $st = $conn->prepare("SELECT QuestionID, AnswerGiven FROM test_answer WHERE SubmissionID = ?");
    $st->bind_param("i", $sub['SubmissionID']);
    $st->execute();
    $resSaved = $st->get_result();
    while ($sa = $resSaved->fetch_assoc()) {
        $savedAnswers[$sa['QuestionID']] = $sa['AnswerGiven'];
    }
    $st->close();
?>

    <!-- Sticky Countdown Timer -->
    <div class="timer-container">
        <div>
            <span style="font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase;">Masa Berbaki</span>
            <div id="countdown" style="font-size:24px; font-weight:800; color:#2563eb; font-family:monospace; margin-top:2px;">
                00:00:00
            </div>
        </div>
        <div style="text-align:right;">
            <div style="font-size:14px; font-weight:700; color:#1e293b;"><?= htmlspecialchars($test['Title']) ?></div>
            <div style="font-size:12px; color:#64748b; margin-top:2px;">
                Semester <?= htmlspecialchars($test['Semester'] ?? 1) ?> &middot; <strong><?= count($questions) ?></strong> Soalan
            </div>
        </div>
    </div>

    <form id="testForm" method="POST" action="tests.php" onsubmit="return confirmSubmission()">
        <input type="hidden" name="submit_test" value="1" />
        <input type="hidden" name="submission_id" value="<?= $sub['SubmissionID'] ?>" />
        <input type="hidden" name="test_id" value="<?= $test['TestID'] ?>" />

        <div class="test-grid">
            <!-- Soalan -->
            <div>
                <?php if (empty($questions)): ?>
                    <div class="form-card" style="text-align:center; padding:40px; color:#94a3b8;">
                        <i class="fas fa-inbox" style="font-size:32px; margin-bottom:10px; display:block;"></i>
                        Ujian ini tiada soalan. Sila hantar untuk menyelesaikan.
                    </div>
                <?php else: ?>
                    <?php foreach ($questions as $idx => $q):
                        $savedAns = $savedAnswers[$q['QuestionID']] ?? null;
                    ?>
                        <div class="form-card question-card" id="q_card_<?= $idx ?>">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:14px; border-bottom:1px solid #edf2f7; padding-bottom:10px;">
                                <span style="font-weight:800; font-size:14.5px; color:#1e293b;">
                                    Soalan <?= $idx + 1 ?> daripada <?= count($questions) ?>
                                </span>
                                <span class="badge badge-gray"><?= number_format($q['Points'], 1) ?> Markah</span>
                            </div>

                            <p style="font-size:14.5px; font-weight:700; color:#1e293b; margin-bottom:16px; line-height:1.6;">
                                <?= htmlspecialchars($q['QuestionText']) ?>
                            </p>

                            <?php if ($q['QuestionType'] === 'MCQ'): ?>
                                <div style="display:grid; grid-template-columns:1fr; gap:8px;">
                                    <?php foreach (['A','B','C','D'] as $opt):
                                        $optVal = $q["Option$opt"];
                                        $isSelected = ($savedAns === $opt);
                                    ?>
                                        <label class="question-option-label <?= $isSelected ? 'selected' : '' ?>" id="lbl_<?= $q['QuestionID'] ?>_<?= $opt ?>">
                                            <input type="radio" name="answers[<?= $q['QuestionID'] ?>]" value="<?= $opt ?>"
                                                <?= $isSelected ? 'checked' : '' ?>
                                                onclick="selectAndSave(<?= $q['QuestionID'] ?>, '<?= $opt ?>', <?= $sub['SubmissionID'] ?>)" />
                                            <span><strong><?= $opt ?>:</strong> <?= htmlspecialchars($optVal) ?></span>
                                            <i class="fas fa-check-circle save-check" id="save_<?= $q['QuestionID'] ?>_<?= $opt ?>"></i>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: // Betul/Salah ?>
                                <div style="display:flex; gap:16px;">
                                    <?php foreach (['True','False'] as $opt):
                                        $optLabel = $opt === 'True' ? 'Betul' : 'Salah';
                                        $isSelected = ($savedAns === $opt);
                                    ?>
                                        <label class="question-option-label <?= $isSelected ? 'selected' : '' ?>" style="flex:1; justify-content:center;" id="lbl_<?= $q['QuestionID'] ?>_<?= $opt ?>">
                                            <input type="radio" name="answers[<?= $q['QuestionID'] ?>]" value="<?= $opt ?>"
                                                <?= $isSelected ? 'checked' : '' ?>
                                                onclick="selectAndSave(<?= $q['QuestionID'] ?>, '<?= $opt ?>', <?= $sub['SubmissionID'] ?>)" />
                                            <span><strong><?= $optLabel ?></strong></span>
                                            <i class="fas fa-check-circle save-check" id="save_<?= $q['QuestionID'] ?>_<?= $opt ?>"></i>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Sidebar -->
            <div>
                <div class="form-card" style="position:sticky; top:84px;">
                    <h3 style="border:none; margin-bottom:12px;"><i class="fas fa-th-large" style="color:#2563eb; margin-right:6px;"></i> Navigasi Soalan</h3>

                    <!-- Question Navigation Grid -->
                    <div class="q-nav-grid">
                        <?php foreach ($questions as $idx => $q):
                            $isAnswered = isset($savedAnswers[$q['QuestionID']]) && $savedAnswers[$q['QuestionID']] !== '';
                        ?>
                            <button type="button" class="q-nav-btn <?= $isAnswered ? 'answered' : '' ?>" id="nav_btn_<?= $idx ?>"
                                onclick="scrollToQuestion(<?= $idx ?>)">
                                <?= $idx + 1 ?>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <div style="font-size:11px; color:#64748b; margin-bottom:16px; display:flex; gap:12px;">
                        <span><span style="display:inline-block; width:10px; height:10px; background:#f0fdf4; border:1.5px solid #22c55e; border-radius:3px; margin-right:3px;"></span> Dijawab</span>
                        <span><span style="display:inline-block; width:10px; height:10px; background:#fff; border:1.5px solid #e2e8f0; border-radius:3px; margin-right:3px;"></span> Belum</span>
                    </div>

                    <button type="submit" class="btn-blue" style="width:100%; justify-content:center; padding:12px; font-size:14.5px; margin-bottom:8px;">
                        <i class="fas fa-check-double"></i> Hantar Ujian
                    </button>

                    <button type="button" class="btn-gray" style="width:100%; justify-content:center; font-size:12.5px;" onclick="showLeaveModal()">
                        <i class="fas fa-sign-out-alt"></i> Keluar Ujian
                    </button>

                    <div style="margin-top:14px; padding:10px 12px; background:#eff6ff; border:1px solid #bfdbfe; border-radius:8px; font-size:11.5px; color:#1d4ed8; display:flex; align-items:flex-start; gap:8px;">
                        <i class="fas fa-info-circle" style="margin-top:1px;"></i>
                        <span>Jawapan anda disimpan secara automatik setiap kali anda memilih jawapan.</span>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <!-- Leave Warning Modal -->
    <div class="modal-overlay" id="leaveModal">
        <div class="modal-box">
            <div class="modal-icon warning">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h3>Ujian Masih Sedang Berlangsung</h3>
            <p>Meninggalkan halaman sekarang tidak akan menghentikan pemasa. Jawapan anda telah disimpan secara automatik.</p>
            <div class="modal-actions">
                <button class="btn-cancel" onclick="closeLeaveModal()">Kekal di Ujian</button>
                <a class="btn-confirm" href="tests.php?tab=available" style="background:linear-gradient(135deg,#dc2626,#ef4444);">
                    <i class="fas fa-sign-out-alt"></i> Keluar
                </a>
            </div>
        </div>
    </div>

    <!-- Timer & Auto-save Scripts -->
    <script>
    // ── Pemasa ──────────────────────────────────────────────
    let remainingTime = <?= $remaining ?>;
    const countdownEl = document.getElementById('countdown');
    let testSubmitted = false;

    function formatTime(sec) {
        const h = Math.floor(sec / 3600);
        const m = Math.floor((sec % 3600) / 60);
        const s = sec % 60;
        return [h,m,s].map(v => v.toString().padStart(2,'0')).join(':');
    }

    countdownEl.textContent = formatTime(remainingTime);

    const timerInterval = setInterval(() => {
        remainingTime--;
        if (remainingTime <= 0) {
            clearInterval(timerInterval);
            countdownEl.textContent = "00:00:00";
            countdownEl.style.color = '#ef4444';
            testSubmitted = true;
            alert("Masa tamat! Ujian anda sedang dihantar secara automatik.");
            const form = document.getElementById('testForm');
            form.onsubmit = null;
            form.submit();
        } else {
            countdownEl.textContent = formatTime(remainingTime);
            if (remainingTime < 120) {
                countdownEl.style.color = '#ef4444';
            } else if (remainingTime < 300) {
                countdownEl.style.color = '#f59e0b';
            }
        }
    }, 1000);

    // ── Pilih & Auto-save ───────────────────────────────────
    function selectAndSave(qid, choice, submissionId) {
        // Update UI
        const labels = document.querySelectorAll(`[id^="lbl_${qid}_"]`);
        labels.forEach(l => {
            l.classList.remove('selected');
            l.querySelector('.save-check')?.classList.remove('visible');
        });
        const selectedLabel = document.getElementById(`lbl_${qid}_${choice}`);
        if (selectedLabel) {
            selectedLabel.classList.add('selected');
        }

        // Update navigation button
        const allCards = document.querySelectorAll('.question-card');
        allCards.forEach((card, idx) => {
            if (card.querySelector(`[name="answers[${qid}]"]`)) {
                const navBtn = document.getElementById(`nav_btn_${idx}`);
                if (navBtn) navBtn.classList.add('answered');
            }
        });

        // AJAX auto-save
        const formData = new FormData();
        formData.append('submission_id', submissionId);
        formData.append('question_id', qid);
        formData.append('answer', choice);

        fetch('tests.php?action=autosave', { method: 'POST', body: formData })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    const saveIcon = document.getElementById(`save_${qid}_${choice}`);
                    if (saveIcon) {
                        saveIcon.classList.add('visible');
                        setTimeout(() => saveIcon.classList.remove('visible'), 2000);
                    }
                }
            })
            .catch(() => {});
    }

    function scrollToQuestion(idx) {
        const card = document.getElementById(`q_card_${idx}`);
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function confirmSubmission() {
        const questionsCount = <?= count($questions) ?>;
        const answeredCount = document.querySelectorAll('input[type="radio"]:checked').length;

        let msg = "Adakah anda pasti ingin menghantar ujian?";
        if (answeredCount < questionsCount) {
            msg = `AMARAN: Anda hanya menjawab ${answeredCount} daripada ${questionsCount} soalan.\n\nAdakah anda pasti ingin menghantar? Soalan yang tidak dijawab akan menerima 0 markah.`;
        }
        testSubmitted = true;
        return confirm(msg);
    }

    // ── Leave Warning (beforeunload) ────────────────────────
    window.addEventListener('beforeunload', function(e) {
        if (!testSubmitted) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // ── Leave Modal ─────────────────────────────────────────
    function showLeaveModal() {
        document.getElementById('leaveModal').classList.add('show');
    }
    function closeLeaveModal() {
        document.getElementById('leaveModal').classList.remove('show');
    }
    </script>


<!-- ═══════════════════════════════════════════════════════════
     TAB 3: KEPUTUSAN UJIAN
     ═══════════════════════════════════════════════════════════ -->
<?php elseif ($tab === 'results' && $subId > 0):
    $st = $conn->prepare("
        SELECT ts.*, t.Title AS TestTitle, t.MaxScore, t.Semester
        FROM test_submission ts
        JOIN test t ON ts.TestID = t.TestID
        WHERE ts.SubmissionID = ? AND ts.UserID = ?
    ");
    $st->bind_param("ii", $subId, $studentId);
    $st->execute();
    $sub = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$sub) {
        echo "<script>window.location.href='tests.php?tab=available&err=" . urlencode("Laporan keputusan tidak dijumpai.") . "';</script>";
        exit;
    }

    $answers = [];
    $st = $conn->prepare("
        SELECT ta.*, tq.QuestionText, tq.QuestionType, tq.OptionA, tq.OptionB, tq.OptionC, tq.OptionD, tq.CorrectAnswer, tq.Explanation, tq.Points AS MaxPoints
        FROM test_answer ta
        JOIN test_question tq ON ta.QuestionID = tq.QuestionID
        WHERE ta.SubmissionID = ?
        ORDER BY tq.OrderNum ASC, tq.QuestionID ASC
    ");
    $st->bind_param("i", $subId);
    $st->execute();
    $resAns = $st->get_result();
    while ($r = $resAns->fetch_assoc()) $answers[] = $r;
    $st->close();
?>
    <div class="form-card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; border-bottom:1.5px solid #edf2f7; padding-bottom:16px;">
            <div>
                <a href="tests.php?tab=available" class="btn-outline" style="margin-bottom:10px;"><i class="fas fa-arrow-left"></i> Kembali ke Senarai Ujian</a>
                <h3 style="border:none; margin:0; padding:0; font-size:18px; font-weight:800;">
                    Laporan Prestasi Ujian
                </h3>
                <span style="font-size:13px; color:#64748b;">
                    Semester <?= htmlspecialchars($sub['Semester']) ?> &middot; <strong><?= htmlspecialchars($sub['TestTitle']) ?></strong>
                </span>
            </div>
            <div style="text-align:right; display:flex; align-items:center; gap:16px;">
                <div>
                    <div style="font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase;">Markah Saya</div>
                    <div style="font-size:24px; font-weight:800; color:#2563eb;"><?= number_format($sub['Percentage'], 1) ?>%</div>
                    <div style="font-size:12px; color:#64748b;"><?= number_format($sub['EarnedPoints'], 2) ?> / <?= number_format($sub['TotalPoints'], 2) ?> markah</div>
                </div>
                <?php
                    $gl = getGradeLetter($sub['Percentage']);
                    $glClass = 'grade-' . strtolower(str_replace('+','plus',$gl));
                ?>
                <div class="grade-badge <?= $glClass ?>" style="width:56px; height:56px; font-size:18px;"><?= $gl ?></div>
            </div>
        </div>

        <!-- Maklumat Ujian -->
        <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:16px; margin-bottom:24px; padding:16px; background:#f8fafc; border-radius:10px; border:1px solid #e2e8f0;">
            <div>
                <div style="font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase;">Mula Pada</div>
                <div style="font-size:14px; font-weight:600; color:#1e293b; margin-top:2px;"><?= date('d M Y, h:i A', strtotime($sub['StartedAt'])) ?></div>
            </div>
            <div>
                <div style="font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase;">Selesai Pada</div>
                <div style="font-size:14px; font-weight:600; color:#1e293b; margin-top:2px;">
                    <?= $sub['FinishedAt'] ? date('d M Y, h:i A', strtotime($sub['FinishedAt'])) : 'N/A' ?>
                </div>
            </div>
            <div>
                <div style="font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase;">Masa Digunakan</div>
                <div style="font-size:14px; font-weight:600; color:#1e293b; margin-top:2px;">
                    <?php
                    if ($sub['FinishedAt']) {
                        $diff = strtotime($sub['FinishedAt']) - strtotime($sub['StartedAt']);
                        $m = floor($diff / 60);
                        $s = $diff % 60;
                        echo "{$m}m {$s}s";
                    } else {
                        echo "Tamat Tempoh";
                    }
                    ?>
                </div>
            </div>
            <div>
                <div style="font-size:11px; color:#64748b; font-weight:700; text-transform:uppercase;">Jenis Ujian</div>
                <div style="margin-top:4px;">
                    <span class="badge badge-blue">Ujian Pelajaran</span>
                </div>
            </div>
        </div>

        <h4 style="font-size:14px; font-weight:800; color:#1e293b; margin-bottom:16px;">Semakan Soalan & Penerangan</h4>

        <?php if (empty($answers)): ?>
            <div style="text-align:center; padding:32px; color:#94a3b8;">Tiada jawapan percubaan yang direkodkan.</div>
        <?php else: ?>
            <?php foreach ($answers as $idx => $a):
                $isCorrect = (int)$a['IsCorrect'] === 1;
                $bgClr = $isCorrect ? '#f0fdf4' : '#fef2f2';
                $bdClr = $isCorrect ? '#bbf7d0' : '#fee2e2';
                $icon  = $isCorrect ? '<i class="fas fa-check-circle" style="color:#22c55e;"></i>' : '<i class="fas fa-times-circle" style="color:#ef4444;"></i>';
            ?>
            <div style="background:<?= $bgClr ?>; border:1px solid <?= $bdClr ?>; border-radius:10px; padding:18px; margin-bottom:16px;">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; margin-bottom:10px;">
                    <div style="font-weight:700; color:#1e293b; font-size:14.5px;">
                        <?= $idx + 1 ?>. <?= htmlspecialchars($a['QuestionText']) ?>
                    </div>
                    <div style="font-size:12px; font-weight:700; color:#475569; white-space:nowrap;">
                        Markah: <?= number_format($a['PointsAwarded'], 2) ?> / <?= number_format($a['MaxPoints'], 2) ?>
                    </div>
                </div>

                <?php if ($a['QuestionType'] === 'MCQ'): ?>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin:12px 0;">
                    <?php foreach (['A','B','C','D'] as $opt):
                        $optText = $a["Option$opt"];
                        $isStudentChoice = $a['AnswerGiven'] === $opt;
                        $isCorrectChoice = $a['CorrectAnswer'] === $opt;
                        $optStyle = "padding:10px; border-radius:6px; border:1px solid #e2e8f0; background:#fff; font-size:13px;";
                        if ($isStudentChoice) {
                            $optStyle = "padding:10px; border-radius:6px; border:1.5px solid " . ($isCorrect ? '#22c55e' : '#ef4444') . "; background:" . ($isCorrect ? '#f0fdf4' : '#fff5f5') . "; font-weight:600; font-size:13px;";
                        } elseif ($isCorrectChoice) {
                            $optStyle = "padding:10px; border-radius:6px; border:1.5px solid #22c55e; background:#f0fdf4; font-weight:600; font-size:13px;";
                        }
                    ?>
                        <div style="<?= $optStyle ?>">
                            <strong><?= $opt ?>:</strong> <?= htmlspecialchars($optText) ?>
                            <?php if ($isStudentChoice): ?> <span style="font-size:10px; font-weight:800; opacity:.8;">(Jawapan Anda)</span><?php endif; ?>
                            <?php if ($isCorrectChoice): ?> <span style="font-size:10px; font-weight:800; color:#15803d; opacity:.8;">(Jawapan Betul)</span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php else: // Betul/Salah ?>
                <div style="display:flex; gap:16px; margin:12px 0;">
                    <?php foreach (['True','False'] as $opt):
                        $optLabel = $opt === 'True' ? 'Betul' : 'Salah';
                        $isStudentChoice = $a['AnswerGiven'] === $opt;
                        $isCorrectChoice = $a['CorrectAnswer'] === $opt;
                        $optStyle = "padding:10px 20px; border-radius:6px; border:1px solid #e2e8f0; background:#fff; font-size:13px;";
                        if ($isStudentChoice) {
                            $optStyle = "padding:10px 20px; border-radius:6px; border:1.5px solid " . ($isCorrect ? '#22c55e' : '#ef4444') . "; background:" . ($isCorrect ? '#f0fdf4' : '#fff5f5') . "; font-weight:600; font-size:13px;";
                        } elseif ($isCorrectChoice) {
                            $optStyle = "padding:10px 20px; border-radius:6px; border:1.5px solid #22c55e; background:#f0fdf4; font-weight:600; font-size:13px;";
                        }
                    ?>
                        <div style="<?= $optStyle ?>">
                            <strong><?= $optLabel ?></strong>
                            <?php if ($isStudentChoice): ?> <span style="font-size:10px; font-weight:800; opacity:.8;">(Jawapan Anda)</span><?php endif; ?>
                            <?php if ($isCorrectChoice): ?> <span style="font-size:10px; font-weight:800; color:#15803d; opacity:.8;">(Jawapan Betul)</span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Keputusan -->
                <div style="font-size:13px; color:#475569; margin-top:8px; display:flex; align-items:center; gap:8px;">
                    <?= $icon ?>
                    <span>
                        Pilihan Anda: <strong><?= htmlspecialchars($a['AnswerGiven'] ?? 'Tidak dijawab') ?></strong>
                        &middot; Jawapan Betul: <strong style="color:#15803d;"><?= htmlspecialchars($a['CorrectAnswer']) ?></strong>
                    </span>
                </div>
                <?php if (!empty($a['Explanation'])): ?>
                <div style="margin-top:10px; padding:10px; border-radius:6px; background:#fff; border-left:3px solid #2563eb; font-size:12.5px; color:#475569;">
                    <strong>Penerangan:</strong> <?= htmlspecialchars($a['Explanation']) ?>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

<?php endif; ?>


<!-- ═══════════════════════════════════════════════════════════
     JAVASCRIPT GLOBAL (Tab 1 — Carian / Tapis / Modal)
     ═══════════════════════════════════════════════════════════ -->
<script>
// ── Carian & Tapis ──────────────────────────────────────────
function filterTests() {
    const search   = (document.getElementById('searchInput')?.value || '').toLowerCase();
    const type     = document.getElementById('filterType')?.value || '';
    const semester = document.getElementById('filterSemester')?.value || '';
    const sort     = document.getElementById('sortOrder')?.value || 'newest';
    const rows     = document.querySelectorAll('.test-row');

    let visibleRows = [];

    rows.forEach(row => {
        const title = row.dataset.title || '';
        const rType = row.dataset.type || '';
        const rSem  = row.dataset.semester || '';

        let show = true;
        if (search && !title.includes(search)) show = false;
        if (type && rType !== type) show = false;
        if (semester && rSem !== semester) show = false;

        row.style.display = show ? '' : 'none';
        if (show) visibleRows.push(row);
    });

    // Sort
    const tbody = document.getElementById('testsBody');
    if (tbody && visibleRows.length > 0) {
        visibleRows.sort((a, b) => {
            const aId = parseInt(a.dataset.id);
            const bId = parseInt(b.dataset.id);
            return sort === 'newest' ? bId - aId : aId - bId;
        });
        visibleRows.forEach(row => tbody.appendChild(row));
    }

    // Update showing text
    const total = rows.length;
    const showing = visibleRows.length;
    const showingText = document.getElementById('showingText');
    if (showingText) {
        showingText.textContent = `Menunjukkan ${showing} daripada ${total} ujian`;
    }
}

// ── Start / Continue Modal ──────────────────────────────────
function showStartModal(testId, title, duration, questions, mode) {
    const modal = document.getElementById('startModal');
    document.getElementById('modalDuration').textContent = duration + ' minit';
    document.getElementById('modalQuestions').textContent = questions + ' soalan';
    document.getElementById('modalStartBtn').href = `tests.php?tab=take&test_id=${testId}`;

    if (mode === 'continue') {
        document.getElementById('startModalTitle').textContent = 'Sambung Ujian Anda?';
        document.getElementById('startModalMsg').textContent = 'Pemasa masih berjalan. Jawapan anda yang terdahulu telah disimpan dan akan dipulihkan.';
        document.getElementById('modalBtnText').textContent = 'Sambung Ujian';
        document.getElementById('startModalIcon').innerHTML = '<i class="fas fa-play-circle"></i>';
    } else {
        document.getElementById('startModalTitle').textContent = 'Bersedia untuk Mula Ujian?';
        document.getElementById('startModalMsg').textContent = 'Sebaik sahaja anda mula, pemasa akan bermula. Anda boleh keluar dan kembali, tetapi ujian mesti diselesaikan dalam masa yang ditetapkan.';
        document.getElementById('modalBtnText').textContent = 'Mula Ujian';
        document.getElementById('startModalIcon').innerHTML = '<i class="fas fa-clipboard-check"></i>';
    }

    modal.classList.add('show');

    // Close on overlay click
    modal.onclick = function(e) {
        if (e.target === modal) closeStartModal();
    };
}

function closeStartModal() {
    document.getElementById('startModal').classList.remove('show');
}

// ── Three-dot Menu ──────────────────────────────────────────
function toggleDotMenu(btn, e) {
    e.stopPropagation();
    // Close all other menus
    document.querySelectorAll('.dot-menu-dropdown.show').forEach(m => {
        if (m !== btn.nextElementSibling) m.classList.remove('show');
    });
    const menu = btn.nextElementSibling;
    menu.classList.toggle('show');
}

// Close menus on outside click
document.addEventListener('click', () => {
    document.querySelectorAll('.dot-menu-dropdown.show').forEach(m => m.classList.remove('show'));
});

// Close modals on Escape
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeStartModal();
        if (typeof closeLeaveModal === 'function') closeLeaveModal();
    }
});
</script>

<?php include '../includes/layout_bottom.php'; ?>
