<?php
session_start();
require_once '../auth/db.php';

// Student role guard
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student');
    exit;
}

$studentId = $_SESSION['user_id'];

// -- Overall summary stats from class tests (Based on best attempt per test) --
$r = $conn->query("SELECT COUNT(DISTINCT TestID) AS c FROM test_submission WHERE UserID = $studentId AND Status = 'completed'");
$totalTests = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// Best score of any attempt
$r = $conn->query("SELECT MAX(Percentage) AS m FROM test_submission WHERE UserID = $studentId AND Status = 'completed'");
$bestScore = $r ? round($r->fetch_assoc()['m'] ?? 0, 1) : 0;

// Number of unique tests passed
$r = $conn->query("
    SELECT COUNT(*) AS c FROM (
        SELECT TestID, MAX(Percentage) AS max_pct 
        FROM test_submission 
        WHERE UserID = $studentId AND Status = 'completed' 
        GROUP BY TestID 
        HAVING max_pct >= 50
    ) AS passed_tests
");
$passed = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// Calculate overall running weighted average based on best attempts of taken tests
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
$overallAvg = 0;
if ($takenCount > 0) {
    if ($totalWeight > 0) {
        $overallAvg = $weightedSum / $totalWeight;
    } else {
        $overallAvg = $simpleSum / $takenCount;
    }
}
$overallAvg = round($overallAvg, 1);

// -- Grade letter helper ------------------------------------
function gradeLetter(float $pct): array {
    return match(true) {
        $pct >= 90 => ['A+', '#15803d', '#f0fdf4'], // Green theme for high grades
        $pct >= 80 => ['A',  '#166534', '#f0fdf4'],
        $pct >= 70 => ['B',  '#1d4ed8', '#eff6ff'], // Blue
        $pct >= 60 => ['C',  '#b45309', '#fffbeb'], // Amber
        $pct >= 50 => ['D',  '#c2410c', '#fff7ed'], // Orange
        default    => ['F',  '#b91c1c', '#fef2f2'], // Red
    };
}

[$overallLetter, $overallLetterColor, $overallLetterBg] = gradeLetter($overallAvg);

// -- Fetch Semester-wise grades list --------------------------
$semesterGrades = [];
$semesters_list = [1, 2, 3];

foreach ($semesters_list as $sem) {
    // Fetch active tests in this semester
    $testsQuery = $conn->query("
        SELECT TestID, Title, Weight 
        FROM test 
        WHERE Semester = $sem AND IsActive = 1
    ");
    
    $activeTestCount = 0;
    $takenTestCount = 0;
    $totalWeight = 0;
    $takenWeight = 0;
    $weightedSum = 0;
    $takenSimpleSum = 0;
    $hasTakenAny = false;
    $testDetails = [];

    if ($testsQuery) {
        while ($tRow = $testsQuery->fetch_assoc()) {
            $tId = $tRow['TestID'];
            $w = $tRow['Weight'];
            $activeTestCount++;

            // Get student's best completed attempt percentage for this test
            $bestQuery = $conn->query("
                SELECT MAX(Percentage) AS max_pct, COUNT(*) as attempts 
                FROM test_submission 
                WHERE UserID = $studentId AND TestID = $tId AND Status = 'completed'
            ");
            
            $bestPct = 0;
            $attempts = 0;
            $isTaken = false;
            if ($bestQuery) {
                $bRow = $bestQuery->fetch_assoc();
                if ($bRow['max_pct'] !== null) {
                    $bestPct = (float)$bRow['max_pct'];
                    $attempts = (int)$bRow['attempts'];
                    $hasTakenAny = true;
                    $isTaken = true;
                    $takenTestCount++;
                }
            }

            if ($isTaken) {
                if ($w !== null && $w > 0) {
                    $weightedSum += ($bestPct * $w);
                    $takenWeight += $w;
                }
                $takenSimpleSum += $bestPct;
            }
            
            $testDetails[] = [
                'title' => $tRow['Title'],
                'best_pct' => $bestPct,
                'attempts' => $attempts,
                'weight' => $w,
                'is_taken' => $isTaken
            ];
        }
    }

    // Calculate final aggregated semester percentage based only on taken tests
    $finalPct = 0;
    if ($takenTestCount > 0) {
        if ($takenWeight > 0) {
            $finalPct = $weightedSum / $takenWeight;
        } else {
            $finalPct = $takenSimpleSum / $takenTestCount;
        }
    }

    if ($activeTestCount > 0) {
        $semesterGrades[] = [
            'Semester' => $sem,
            'active_tests' => $activeTestCount,
            'taken_tests' => $takenTestCount,
            'has_taken' => $hasTakenAny,
            'percentage' => $finalPct,
            'tests' => $testDetails
        ];
    }
}

// -- Fetch all detailed attempts ----------------------------
$allAttempts = [];
$resAttempts = $conn->query("
    SELECT ts.*, t.Title AS TestTitle, t.Semester
    FROM test_submission ts 
    JOIN test t ON ts.TestID = t.TestID 
    WHERE ts.UserID = $studentId AND ts.Status = 'completed' 
    ORDER BY ts.FinishedAt DESC
");
if ($resAttempts) {
    while ($row = $resAttempts->fetch_assoc()) {
        $allAttempts[] = $row;
    }
}

// Layout Config
$role       = 'student';
$pageName   = 'Ujian Pelajaran';
$pageTitle  = 'Gred Penilaian Saya';
$activeMenu = 'Keputusan & Gred';
$accentColor= '#2563eb';
$accentGrad = 'linear-gradient(135deg,#1e3a8a,#2563eb)';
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
   VIBRANT LIGHT UNIVERSITY STUDENT GRADES PAGE
   ═══════════════════════════════════════════ */



/* Page background styling overrides to match mockup */
body {
    background-color: #f4f7fa !important;
    background-image: 
        radial-gradient(circle at 10% 15%, rgba(37, 99, 235, 0.04) 0%, transparent 40%),
        radial-gradient(circle at 90% 85%, rgba(139, 92, 246, 0.04) 0%, transparent 40%) !important;
}

.grades-container {
    display: flex;
    flex-direction: column;
    gap: 20px;
    font-family: 'Inter', sans-serif;
    color: #1e293b;
    padding-bottom: 40px;
}

/* Hero Banner */
.grades-hero {
    background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
    border: 1px solid #bfdbfe;
    border-radius: 16px;
    padding: 24px 28px;
    color: #1e3a8a;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    flex-wrap: wrap;
    box-shadow: 0 4px 20px rgba(59, 130, 246, 0.04);
}
.grades-hero-content {
    flex: 1;
}
.grades-hero h2 { margin:0 0 4px; font-size:22px; font-weight:800; color: #1e3a8a; }
.grades-hero p  { margin:0; font-size:13.5px; color: #2563eb; font-weight: 500; }

.grades-hero-badge-wrap {
    display: flex;
    align-items: center;
    gap: 16px;
}
.grades-hero-label {
    text-align: right;
}
.grades-hero-lbl-txt {
    font-size: 12.5px;
    font-weight: 600;
    color: #2563eb;
    margin-bottom: 2px;
}
.grades-hero-val-txt {
    font-size: 28px;
    font-weight: 900;
    color: #1e3a8a;
    line-height: 1.2;
}

.grade-badge-big {
    width: 68px;
    height: 68px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
    font-weight: 900;
    color: #ffffff;
    box-shadow: 0 6px 16px rgba(37, 99, 235, 0.3);
    flex-shrink: 0;
}

/* Summary Strip Cards */
.summary-strip {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}
.sum-card {
    border-radius: 16px;
    padding: 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    transition: transform 0.25s ease, box-shadow 0.25s ease;
    border: none;
    color: #ffffff !important;
}
.sum-card:hover { 
    transform: translateY(-4px); 
}
.sum-card-slate {
    background: linear-gradient(135deg, #475569 0%, #64748b 100%) !important;
    box-shadow: 0 10px 20px -6px rgba(71, 85, 105, 0.3);
}
.sum-card-blue {
    background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%) !important;
    box-shadow: 0 10px 20px -6px rgba(59, 130, 246, 0.3);
}
.sum-card-indigo {
    background: linear-gradient(135deg, #4f46e5 0%, #6366f1 100%) !important;
    box-shadow: 0 10px 20px -6px rgba(79, 70, 229, 0.3);
}
.sum-card-emerald {
    background: linear-gradient(135deg, #059669 0%, #10b981 100%) !important;
    box-shadow: 0 10px 20px -6px rgba(16, 185, 129, 0.3);
}

.sum-card-info {
    flex: 1;
    text-align: left;
}
.sum-val { font-size: 26px; font-weight: 800; color: #ffffff !important; line-height: 1; margin-bottom: 5px; }
.sum-lbl { font-size: 11.5px; color: rgba(255, 255, 255, 0.85) !important; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; }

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

/* Two-column layout grid */
.grades-layout-grid {
    display: grid;
    grid-template-columns: 3fr 1fr;
    gap: 20px;
}

/* Semester Card layouts */
.semester-grades { display: flex; flex-direction: column; gap: 16px; margin-bottom: 20px; }
.lg-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 22px;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.03);
    transition: box-shadow 0.2s;
}
.lg-card:hover { box-shadow: 0 8px 16px rgba(0,0,0,.05); }
.lg-header { display: flex; align-items: center; gap: 16px; margin-bottom: 16px; }
.lg-letter {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    font-weight: 900;
    flex-shrink: 0;
}
.lg-info { flex: 1; min-width: 0; }
.lg-title { font-weight: 800; font-size: 15.5px; color: #1e293b; margin-bottom: 2px; }
.lg-meta  { font-size: 12.5px; color: #64748b; }
.lg-pct   { font-size: 22px; font-weight: 800; color: #1e293b; flex-shrink: 0; }

/* Score progress bar anim */
.score-bar-wrap { display: flex; align-items: center; gap: 10px; }
.score-bar-bg {
    flex: 1; height: 8px; background: #e2e8f0; border-radius: 99px; overflow: hidden;
}
.score-bar-fill {
    height: 100%; border-radius: 99px;
    background: linear-gradient(90deg, #2563eb, #6366f1);
    transition: width 1s cubic-bezier(.4,0,.2,1);
}
.score-bar-label { font-size: 12.5px; color: #64748b; font-weight: 700; white-space: nowrap; min-width: 50px; text-align: right; }

/* Pill design */
.pill {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 4px 10px; border-radius: 99px;
    font-size: 11px; font-weight: 700;
}

/* Tabs */
.tab-bar { display: flex; gap: 6px; margin-bottom: 18px; border-bottom: 2px solid #e2e8f0; padding-bottom: 8px; }
.tab-btn {
    padding: 10px 20px; border-radius: 8px; border: none;
    background: transparent; font-size: 13.5px; font-weight: 700; color: #64748b;
    cursor: pointer; transition: .15s; display: inline-flex; align-items: center; gap: 8px;
}
.tab-btn:hover { background: #f1f5f9; color: #2563eb; }
.tab-btn.active {
    background: #2563eb;
    color: #ffffff;
    box-shadow: 0 4px 6px rgba(37,99,235,0.15);
}

/* Detail Table */
.detail-table { width: 100%; border-collapse: collapse; text-align: left; }
.detail-table th {
    background: #f8fafc; padding: 12px 16px;
    font-size: 11px; font-weight: 700; color: #64748b;
    text-transform: uppercase; letter-spacing: .04em;
    border-bottom: 1.5px solid #e2e8f0;
}
.detail-table td {
    padding: 14px 16px; font-size: 13.5px; color: #1e293b;
    border-bottom: 1px solid #e2e8f0;
    vertical-align: middle;
}
.detail-table tr:hover td { background: #f8fafc; }

.section-card { 
    background: #ffffff; 
    border: 1px solid #e2e8f0; 
    border-radius: 16px; 
    padding: 22px; 
    margin-bottom: 20px; 
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.03); 
}
.section-card h3 { font-size: 15px; font-weight: 800; color: #1e293b; margin-bottom: 4px; }
.section-card .sub { font-size: 12.5px; color: #64748b; margin-bottom: 16px; }

/* Scale rows in sidebar */
.uni-scale-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 14px;
    border-radius: 12px;
    border: 1px solid rgba(0, 0, 0, 0.04);
    background: #f8fafc;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.01);
    margin-bottom: 10px;
    transition: transform 0.2s;
}
.uni-scale-row:hover {
    transform: translateX(4px);
    background: #ffffff;
}
.uni-scale-badge {
    width: 36px;
    height: 36px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    font-weight: 900;
}
.uni-scale-range {
    font-size: 13px;
    font-weight: 700;
}

@media(max-width:1024px){
    .grades-layout-grid { grid-template-columns: 1fr; }
}
@media(max-width:768px){
    .summary-strip { grid-template-columns: repeat(2, 1fr); }
    .grades-hero { flex-direction: column; text-align: center; }
    .grades-hero-badge-wrap { flex-direction: column; gap: 8px; margin-top: 10px; }
    .grades-hero-label { text-align: center; }
    .grade-badge-big { margin: 0 auto; }
}
@media(max-width:480px){
    .summary-strip { grid-template-columns: 1fr; }
}
</style>

<div class="grades-container">
    
    <!-- Hero banner -->
    <div class="grades-hero">
        <div class="grades-hero-content">
            <h2>Gred Penilaian Saya</h2>
            <p>Jejaki prestasi dan pencapaian akademik anda secara dinamik merentasi semua semester.</p>
        </div>
        <div class="grades-hero-badge-wrap">
            <div class="grades-hero-label">
                <div class="grades-hero-lbl-txt">Purata Keseluruhan</div>
                <div class="grades-hero-val-txt"><?= $overallAvg ?>%</div>
            </div>
            <div class="grade-badge-big" style="background: <?= $overallLetterBg ?>; border: 2.5px solid <?= $overallLetterColor ?>; color: <?= $overallLetterColor ?>;">
                <?= $overallLetter ?>
            </div>
        </div>
    </div>

    <!-- Summary strip -->
    <div class="summary-strip">
        <div class="sum-card sum-card-slate">
            <div class="sum-card-info">
                <div class="sum-val"><?= $totalTests ?></div>
                <div class="sum-lbl">Ujian Diambil</div>
            </div>
        </div>
        <div class="sum-card sum-card-blue">
            <div class="sum-card-info">
                <div class="sum-val"><?= $passed ?></div>
                <div class="sum-lbl">Lulus (≥ 50%)</div>
            </div>
        </div>
        <div class="sum-card sum-card-indigo">
            <div class="sum-card-info">
                <div class="sum-val"><?= $bestScore ?>%</div>
                <div class="sum-lbl">Markah Terbaik</div>
            </div>
            <div class="uni-card-progress" style="background: conic-gradient(rgba(255, 255, 255, 0.9) 0% <?= $bestScore ?>%, rgba(255, 255, 255, 0.25) <?= $bestScore ?>% 100%)">
                <div class="uni-card-progress-inner" style="background: #6366f1;"><?= $bestScore ?>%</div>
            </div>
        </div>
        <div class="sum-card sum-card-emerald">
            <div class="sum-card-info">
                <div class="sum-val"><?= $overallLetter ?></div>
                <div class="sum-lbl">Gred Purata</div>
            </div>
            <div class="uni-card-progress" style="background: conic-gradient(rgba(255, 255, 255, 0.9) 0% <?= $overallAvg ?>%, rgba(255, 255, 255, 0.25) <?= $overallAvg ?>% 100%)">
                <div class="uni-card-progress-inner" style="background: #10b981; font-size: 12px;"><?= $overallLetter ?></div>
            </div>
        </div>
    </div>

    <?php if (empty($semesterGrades) && empty($allAttempts)): ?>
        <!-- Empty state -->
        <div class="section-card" style="text-align:center;padding:48px 24px;">
            <i class="fas fa-chart-bar" style="font-size:48px;color:#bfdbfe;margin-bottom:16px;display:block;"></i>
            <div style="font-size:17px;font-weight:700;color:#1e293b;margin-bottom:8px;">Tiada gred direkodkan lagi</div>
            <div style="font-size:13.5px;color:#64748b;margin-bottom:20px;">
                Lengkapkan ujian semester yang ditetapkan oleh pengajar anda untuk melihat gred anda di sini.
            </div>
            <a href="tests.php" style="
                display:inline-flex;align-items:center;gap:8px;
                background:linear-gradient(135deg,#1e3a8a,#2563eb);
                color:#fff;text-decoration:none;font-weight:700;font-size:13.5px;
                padding:11px 22px;border-radius:8px;box-shadow: 0 4px 12px rgba(37,99,235,0.25);">
                <i class="fas fa-file-signature"></i> Pergi ke Ujian
            </a>
        </div>
    <?php else: ?>

        <!-- Two-column grid -->
        <div class="grades-layout-grid">
            
            <!-- Left column: Tabs & Content -->
            <div class="left-col">
                <!-- Tabs -->
                <div class="tab-bar">
                    <button class="tab-btn active" id="tab-by-lesson" onclick="showTab('lesson')">
                        <i class="fas fa-award"></i> Gred Mengikut Semester
                    </button>
                    <button class="tab-btn" id="tab-all" onclick="showTab('all')">
                        <i class="fas fa-history"></i> Semua Log Percubaan
                    </button>
                </div>

                <!-- BY LESSON (Semester) view -->
                <div id="view-lesson">
                    <div class="semester-grades">
                        <?php foreach ($semesterGrades as $lg):
                            if ($lg['has_taken']) {
                                $bp = round($lg['percentage'], 1);
                                [$letter, $lColor, $lBg] = gradeLetter($bp);
                            } else {
                                $bp = 0;
                                $letter = '-';
                                $lColor = '#64748b'; // Slate grey for untaken
                                $lBg = '#f1f5f9';
                            }
                        ?>
                        <div class="lg-card">
                            <div class="lg-header">
                                <div class="lg-letter" style="background:<?= $lBg ?>;color:<?= $lColor ?>;"><?= $letter ?></div>
                                <div class="lg-info">
                                    <div class="lg-title">Semester <?= htmlspecialchars($lg['Semester']) ?></div>
                                    <div class="lg-meta">
                                        Ujian Pengajian Am &nbsp;•&nbsp; <?= $lg['taken_tests'] ?> dari <?= $lg['active_tests'] ?> ujian diambil
                                    </div>
                                </div>
                                <div class="lg-pct" style="color:<?= $lColor ?>;"><?= $lg['has_taken'] ? $bp . '%' : 'Belum Diambil' ?></div>
                            </div>

                            <?php if ($lg['has_taken']): ?>
                                <!-- Aggregated Semester Score progress bar -->
                                <div style="margin-bottom:16px;">
                                    <div style="font-size:11px;font-weight:700;color:#64748b;margin-bottom:6px;text-transform:uppercase;letter-spacing:.02em;">Purata Markah Semester Semasa</div>
                                    <div class="score-bar-wrap">
                                        <div class="score-bar-bg">
                                            <div class="score-bar-fill" style="width:0; background:linear-gradient(90deg, <?= $lColor ?>, #2563eb);" data-pct="<?= $bp ?>"></div>
                                        </div>
                                        <div class="score-bar-label"><?= $bp ?>%</div>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <!-- Individual test details in this semester -->
                            <div style="display:flex; flex-direction:column; gap:8px; margin-top:12px; padding-top:12px; border-top:1px solid #edf2f7;">
                                <?php foreach ($lg['tests'] as $t): 
                                    [$tl, $tc, $tb] = gradeLetter($t['best_pct']);
                                ?>
                                    <div style="display:flex; justify-content:space-between; align-items:center; font-size:13.5px; background:#f8fafc; padding:10px 14px; border-radius:10px; border: 1px solid #edf2f7;">
                                        <div style="font-weight:600; color:#1e293b;">
                                            <?= htmlspecialchars($t['title']) ?> 
                                            <?php if ($t['weight'] !== null): ?>
                                                <span style="font-size:11px; font-weight:normal; color:#64748b;">(Wajaran: <?= $t['weight'] ?>%)</span>
                                            <?php endif; ?>
                                        </div>
                                        <div style="display:flex; align-items:center; gap:8px;">
                                            <?php if ($t['is_taken']): ?>
                                                <span style="font-size:11px; color:#64748b; font-weight:600;"><?= $t['attempts'] ?> percubaan</span>
                                                <span class="pill" style="background:<?= $tb ?>;color:<?= $tc ?>;"><?= $tl ?> (<?= round($t['best_pct'], 1) ?>%)</span>
                                            <?php else: ?>
                                                <span style="color:#94a3b8; font-style:italic; font-size:12.5px;">Belum diambil</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- ALL ATTEMPTS view -->
                <div id="view-all" style="display:none;">
                    <div class="section-card" style="padding:0; overflow:hidden;">
                        <div style="overflow-x:auto;">
                            <table class="detail-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Tajuk Ujian</th>
                                        <th>Semester</th>
                                        <th>Markah</th>
                                        <th>Peratusan</th>
                                        <th>Gred</th>
                                        <th>Tarikh Selesai</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($allAttempts as $i => $ar):
                                        [$gr, $gc, $gb] = gradeLetter($ar['Percentage']);
                                    ?>
                                    <tr>
                                        <td style="color:#a0aec0;font-size:12px;"><?= $i+1 ?></td>
                                        <td style="font-weight:700;"><?= htmlspecialchars($ar['TestTitle']) ?></td>
                                        <td style="color:#475569;font-weight:600;font-size:13px;">Semester <?= htmlspecialchars($ar['Semester']) ?></td>
                                        <td><?= number_format($ar['EarnedPoints'], 2) ?> / <?= number_format($ar['TotalPoints'], 2) ?> markah</td>
                                        <td>
                                            <div class="score-bar-wrap" style="min-width:120px;">
                                                <div class="score-bar-bg">
                                                    <div class="score-bar-fill" style="width:0; background:linear-gradient(90deg, #2563eb, #6366f1);" data-pct="<?= $ar['Percentage'] ?>"></div>
                                                </div>
                                                <div class="score-bar-label"><?= number_format($ar['Percentage'], 1) ?>%</div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="pill" style="background:<?= $gb ?>;color:<?= $gc ?>;"><?= $gr ?></span>
                                        </td>
                                        <td style="color:#64748b;font-size:12px;white-space:nowrap;">
                                            <?= date('d M Y, h:i A', strtotime($ar['FinishedAt'])) ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right column: Grade scale legend -->
            <div class="right-col">
                <div class="section-card">
                    <h3>Skala Gred Penilaian</h3>
                    <div class="sub" style="margin-bottom:16px;">Skala rasmi pemarkahan Pengajian Am.</div>
                    
                    <?php
                    $scale = [
                        ['A+', '90–100%', '#15803d', '#f0fdf4'],
                        ['A',  '80–89%',  '#166534', '#f0fdf4'],
                        ['B',  '70–79%',  '#1d4ed8', '#eff6ff'],
                        ['C',  '60–69%',  '#b45309', '#fffbeb'],
                        ['D',  '50–59%',  '#c2410c', '#fff7ed'],
                        ['F',  '0–49%',   '#b91c1c', '#fef2f2'],
                    ];
                    foreach ($scale as [$l,$r,$c,$b]):
                    ?>
                        <div class="uni-scale-row">
                            <span class="uni-scale-badge" style="background: <?= $b ?>; color: <?= $c ?>; border: 1.5px solid <?= $c ?>44;"><?= $l ?></span>
                            <span class="uni-scale-range" style="color: <?= $c ?>;"><?= $r ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

        </div>

    <?php endif; ?>
</div>

<script>
// Animate progress score bars on load
function animateBars() {
    document.querySelectorAll('.score-bar-fill[data-pct]').forEach(el => {
        const pct = parseFloat(el.dataset.pct);
        setTimeout(() => { el.style.width = Math.min(pct, 100) + '%'; }, 100);
    });
}
document.addEventListener('DOMContentLoaded', animateBars);

// Tab switching
function showTab(tab) {
    const lessonView = document.getElementById('view-lesson');
    const allView    = document.getElementById('view-all');
    const btnLesson  = document.getElementById('tab-by-lesson');
    const btnAll     = document.getElementById('tab-all');

    if (tab === 'lesson') {
        if(lessonView) lessonView.style.display = '';
        if(allView) allView.style.display = 'none';
        btnLesson.classList.add('active');
        btnAll.classList.remove('active');
    } else {
        if(lessonView) lessonView.style.display = 'none';
        if(allView) allView.style.display = '';
        btnLesson.classList.remove('active');
        btnAll.classList.add('active');
    }
    setTimeout(animateBars, 50);
}
</script>

<?php include '../includes/layout_bottom.php'; ?>
