<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student'); exit;
}
$studentId = $_SESSION['user_id'];
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'submit_assignment') {
        $assId = (int)$_POST['assignment_id'];
        $filePath = null;
        if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = "../uploads/submissions/";
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
            $name = time() . '_' . $studentId . '_' . basename($_FILES['file']['name']);
            if (move_uploaded_file($_FILES['file']['tmp_name'], $uploadDir . $name))
                $filePath = "uploads/submissions/" . $name;
        }
        if (!$filePath) { $err = "Anda mesti memuat naik fail sebelum menghantar tugasan."; }
        else {
            $stCheck = $conn->prepare("SELECT SubmissionID FROM assignment_submission WHERE AssignmentID=? AND UserID=?");
            $stCheck->bind_param("ii", $assId, $studentId); $stCheck->execute();
            $existing = $stCheck->get_result()->fetch_assoc();
            if ($existing) {
                $st = $conn->prepare("UPDATE assignment_submission SET FilePath=?, SubmittedDate=CURRENT_TIMESTAMP WHERE SubmissionID=?");
                $st->bind_param("si", $filePath, $existing['SubmissionID']);
            } else {
                $st = $conn->prepare("INSERT INTO assignment_submission (AssignmentID, UserID, FilePath) VALUES (?, ?, ?)");
                $st->bind_param("iis", $assId, $studentId, $filePath);
            }
            if ($st->execute()) {
                $msg = "Tugasan berjaya dihantar!";
                logActivity($conn, $studentId, "Submitted assignment #$assId");
            } else {
                $err = "Error saving submission.";
            }
        }
    }
    header('Location: assignments.php' . ($msg ? '?msg='.urlencode($msg) : '?err='.urlencode($err)));
    exit;
}

$msg = htmlspecialchars($_GET['msg'] ?? '');
$err = htmlspecialchars($_GET['err'] ?? '');
$activeTab = $_GET['tab'] ?? 'assigned';

// Fetch all assignments with student submission
$all = [];
$res = $conn->query("
    SELECT a.*, u.Name as InstructorName,
           s.SubmissionID, s.FilePath as SubFilePath, s.SubmittedDate, s.Grade, s.Feedback
    FROM assignment a
    LEFT JOIN users u ON a.InstructorUserID = u.UserID
    LEFT JOIN assignment_submission s ON a.AssignmentID = s.AssignmentID AND s.UserID = $studentId
    WHERE a.Status = 'Diterbitkan' AND a.ShowInDashboard = 1
      AND a.CourseID IN (
          SELECT e.CourseID 
          FROM enrollment e 
          WHERE e.UserID = $studentId AND e.Status = 'active'
      )
    ORDER BY a.DueDate ASC, a.CreatedDate DESC
");
if ($res) while ($r = $res->fetch_assoc()) $all[] = $r;

$now = time();
$startOfWeek = strtotime('monday this week');
$endOfWeek   = strtotime('sunday this week 23:59:59');
$endNextWeek = strtotime('sunday next week 23:59:59');

// Tab buckets
$assigned = $missing = $done = [];
foreach ($all as $a) {
    $submitted  = !empty($a['SubmissionID']);
    $due        = $a['DueDate'] ? strtotime($a['DueDate']) : null;
    $duePassed  = $due && $due < $now;
    if ($submitted) { $done[] = $a; }
    elseif ($duePassed) { $missing[] = $a; }
    else { $assigned[] = $a; }
}

// Group assigned by period
function groupByPeriod(array $list, int $now, int $endWeek, int $endNextWeek): array {
    $groups = ['Minggu Ini' => [], 'Minggu Depan' => [], 'Akan Datang' => [], 'Tiada Tarikh Akhir' => []];
    foreach ($list as $a) {
        if (!$a['DueDate']) { $groups['Tiada Tarikh Akhir'][] = $a; continue; }
        $due = strtotime($a['DueDate']);
        if ($due <= $endWeek) $groups['Minggu Ini'][] = $a;
        elseif ($due <= $endNextWeek) $groups['Minggu Depan'][] = $a;
        else $groups['Akan Datang'][] = $a;
    }
    return $groups;
}

$groups = groupByPeriod($assigned, $now, $endOfWeek, $endNextWeek);

// Calculation for stats
$totalCount = count($all);
$doneCount = count($done);
$completionRate = $totalCount > 0 ? round(($doneCount / $totalCount) * 100) : 0;

$role='student'; $pageName='Tugasan'; $pageTitle='Tugasan';
$activeMenu='Tugasan'; $accentColor='#2563eb';
$accentGrad='linear-gradient(135deg,#1e3a8a,#2563eb)';
$accentRgb='37,99,235';

include '../includes/layout_top.php';
?>
<style>
/* ─── Page Layout ────────────────────────────────────── */
.asgn-layout {
    display: grid;
    grid-template-columns: 2.2fr 1fr;
    gap: 24px;
    align-items: start;
}
@media (max-width: 1024px) {
    .asgn-layout {
        grid-template-columns: 1fr;
    }
}

/* ─── Tabs styling ───────────────────────────────────── */
.asgn-tabs-container {
    background: #fff;
    padding: 6px;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    display: inline-flex;
    gap: 4px;
    margin-bottom: 24px;
}
.asgn-tab {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 16px;
    font-size: 13px;
    font-weight: 700;
    color: #64748b;
    border-radius: 8px;
    text-decoration: none;
    transition: all .2s ease;
}
.asgn-tab:hover {
    color: #0f172a;
    background: #f8fafc;
}
.asgn-tab.active {
    color: #fff;
    background: linear-gradient(135deg, #1e3a8a, #2563eb);
    box-shadow: 0 4px 12px rgba(37,99,235,.2);
}
.asgn-tab .tab-badge {
    font-size: 11px;
    padding: 2px 7px;
    border-radius: 99px;
    font-weight: 800;
    background: #f1f5f9;
    color: #475569;
    transition: all .2s;
}
.asgn-tab.active .tab-badge {
    background: rgba(255,255,255,.2);
    color: #fff;
}
.tab-badge.red-badge { color: #ef4444; background: #fef2f2; }
.asgn-tab.active .tab-badge.red-badge { background: rgba(255,255,255,.2); color: #fff; }
.tab-badge.green-badge { color: #10b981; background: #ecfdf5; }
.asgn-tab.active .tab-badge.green-badge { background: rgba(255,255,255,.2); color: #fff; }

/* ─── Period Headers ────────────────────────────────── */
.period-section {
    margin-bottom: 28px;
}
.period-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 4px 0 12px;
    cursor: pointer;
    user-select: none;
}
.period-label {
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -0.01em;
    display: flex;
    align-items: center;
    gap: 8px;
}
.period-label::before {
    content: '';
    width: 6px;
    height: 6px;
    background: #2563eb;
    border-radius: 50%;
}
.period-count {
    font-size: 12px;
    color: #64748b;
    font-weight: 700;
    background: #f1f5f9;
    padding: 2px 8px;
    border-radius: 99px;
}
.period-chevron {
    font-size: 11px;
    color: #94a3b8;
    transition: transform .2s ease;
}
.period-chevron.open {
    transform: rotate(180deg);
}
.period-divider {
    height: 1px;
    background: #e2e8f0;
    margin-bottom: 16px;
}

/* ─── Grid layout inside periods ─────────────────────── */
.asgn-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 16px;
}

/* ─── Coursera-style Assignment Card ─────────────────── */
.asgn-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 14px;
    overflow: hidden;
    cursor: pointer;
    transition: all .2s ease;
    display: flex;
    flex-direction: column;
    position: relative;
}
.asgn-card:hover {
    border-color: #cbd5e1;
    transform: translateY(-3px);
    box-shadow: 0 12px 30px rgba(0, 0, 0, .08);
}

/* Card Header banner representation */
.asgn-card-header {
    height: 100px;
    padding: 16px;
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    position: relative;
}
.asgn-card-header.header-red    { background: linear-gradient(135deg, #fee2e2, #fca5a5); }
.asgn-card-header.header-amber  { background: linear-gradient(135deg, #fffbeb, #fde68a); }
.asgn-card-header.header-green  { background: linear-gradient(135deg, #ecfdf5, #a7f3d0); }
.asgn-card-header.header-grey   { background: linear-gradient(135deg, #f8fafc, #e2e8f0); }

.asgn-card-badge {
    font-size: 10px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 4px 10px;
    border-radius: 20px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.05);
}
.badge-red    { background: #ef4444; color: #fff; }
.badge-amber  { background: #d97706; color: #fff; }
.badge-green  { background: #10b981; color: #fff; }
.badge-grey   { background: #64748b; color: #fff; }

.asgn-card-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    background: #fff;
    box-shadow: 0 4px 10px rgba(0,0,0,0.08);
}
.icon-red   { color: #ef4444; }
.icon-amber { color: #d97706; }
.icon-green { color: #10b981; }
.icon-grey  { color: #64748b; }

/* Card Body */
.asgn-card-body {
    padding: 16px;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.asgn-card-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 14.5px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.4;
    margin: 0;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    height: 40px; /* keep title height aligned */
}
.asgn-card-info-row {
    font-size: 12px;
    color: #64748b;
    display: flex;
    flex-direction: column;
    gap: 6px;
    border-top: 1px solid #f1f5f9;
    padding-top: 10px;
}
.asgn-card-info-item {
    display: flex;
    align-items: center;
    gap: 8px;
}
.asgn-card-info-item i {
    width: 14px;
    text-align: center;
}

/* Footer / Action row */
.asgn-card-footer {
    padding: 12px 16px;
    border-top: 1px solid #f1f5f9;
    background: #fafafa;
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.asgn-footer-date {
    font-size: 11px;
    color: #64748b;
    font-weight: 600;
}
.asgn-action-btn {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    font-weight: 700;
    color: #2563eb;
}

/* ─── Right Sidebar ──────────────────────────────────── */
.asgn-sidebar-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,.02);
}
.asgn-sidebar-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.asgn-progress-container {
    margin-bottom: 24px;
}
.asgn-progress-text {
    display: flex;
    justify-content: space-between;
    font-size: 12.5px;
    font-weight: 700;
    color: #475569;
    margin-bottom: 8px;
}
.asgn-progress-bar {
    height: 8px;
    background: #e2e8f0;
    border-radius: 4px;
    overflow: hidden;
}
.asgn-progress-fill {
    height: 100%;
    background: linear-gradient(135deg, #1e3a8a, #2563eb);
    border-radius: 4px;
    transition: width 0.3s ease;
}

.asgn-stat-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.asgn-stat-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 12px;
    background: #f8fafc;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 700;
    color: #475569;
}
.asgn-stat-label {
    display: flex;
    align-items: center;
    gap: 8px;
}
.asgn-stat-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
}
.dot-assigned { background: #3b82f6; }
.dot-missing  { background: #ef4444; }
.dot-done     { background: #10b981; }

.asgn-stat-value {
    color: #0f172a;
    font-weight: 800;
}

/* ─── Empty state ────────────────────────────────────── */
.empty-box {
    text-align: center;
    padding: 50px 24px;
    background: #fff;
    border: 2px dashed #e2e8f0;
    border-radius: 16px;
    grid-column: 1 / -1;
}
.empty-icon {
    font-size: 40px;
    color: #94a3b8;
    margin-bottom: 12px;
}
.empty-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
    margin-bottom: 4px;
}
.empty-desc {
    font-size: 12.5px;
    color: #64748b;
    max-width: 280px;
    margin: 0 auto;
    line-height: 1.5;
}

/* ─── Modal styling ──────────────────────────────────── */
.modal-overlay {
    position: fixed; inset: 0;
    background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px);
    display: none; align-items: center; justify-content: center; z-index: 10000;
}
.modal-overlay.open { display: flex; }
.modal-box {
    background: #fff; border-radius: 16px; width: 95%; max-width: 520px;
    padding: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.15);
    position: relative;
    max-height: 90vh; overflow-y: auto;
}
.btn-close {
    position: absolute; top: 16px; right: 16px;
    width: 32px; height: 32px; border-radius: 50%;
    background: #f1f5f9; color: #64748b; border: none;
    display: flex; align-items: center; justify-content: center;
    cursor: pointer; font-size: 14px; transition: .2s;
}
.btn-close:hover { background: #e2e8f0; color: #0f172a; }

.modal-title { font-family: 'Plus Jakarta Sans', sans-serif; font-size: 18px; font-weight: 800; color: #0f172a; margin-bottom: 8px; padding-right: 32px; }
.modal-meta { display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 16px; font-size: 12.5px; color: #64748b; }
.modal-meta span { display: inline-flex; align-items: center; gap: 5px; }

.modal-desc {
    font-size: 13.5px; color: #334155; line-height: 1.6;
    background: #f8fafc; padding: 14px; border-radius: 10px; margin-bottom: 18px;
}
.modal-dl-link {
    display: inline-flex; align-items: center; gap: 8px; padding: 9px 16px;
    background: #edf2f7; border-radius: 8px; color: #2d3748;
    font-weight: 700; font-size: 12.5px; text-decoration: none; margin-bottom: 18px;
    transition: background 0.15s;
}
.modal-dl-link:hover { background: #e2e8f0; }

.upload-zone {
    border: 2px dashed #cbd5e1; border-radius: 10px; padding: 20px;
    text-align: center; background: #f8fafc; transition: .15s; cursor: pointer;
}
.upload-zone:hover { border-color: #2563eb; background: #f1f5f9; }
.upload-zone input[type=file] { display: none; }
.upload-label { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 700; color: #0f172a; cursor: pointer; }
.upload-chosen { font-size: 12px; color: #64748b; margin-top: 6px; }

.btn-submit {
    width: 100%; padding: 12px; background: linear-gradient(135deg, #1e3a8a, #2563eb);
    color: #fff; border: none; border-radius: 10px; font-family: inherit;
    font-size: 13px; font-weight: 700; cursor: pointer; margin-top: 14px;
    transition: .2s; box-shadow: 0 4px 12px rgba(37,99,235,.2);
}
.btn-submit:hover { transform: translateY(-1px); }

.sub-box {
    background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 10px;
    padding: 14px; margin-bottom: 14px;
}
.grade-box {
    background: #fffbeb; border: 1px solid #fef3c7; border-radius: 10px;
    padding: 14px; margin-bottom: 14px;
}

/* ─── Alerts ────────────────────────────────────────── */
.alert-ok  { background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; padding:12px 16px; border-radius:10px; font-size:13px; margin-bottom:20px; display:flex; align-items:center; gap:8px; font-weight: 700;}
.alert-err { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; padding:12px 16px; border-radius:10px; font-size:13px; margin-bottom:20px; display:flex; align-items:center; gap:8px; font-weight: 700;}
</style>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-exclamation-circle"></i> <?= $err ?></div><?php endif; ?>

<div class="asgn-layout">
    
    <!-- Left Column: Assignment Content -->
    <div class="asgn-main">
        
        <!-- Tab bar -->
        <div class="asgn-tabs-container">
            <a href="assignments.php?tab=assigned" class="asgn-tab <?= $activeTab==='assigned'?'active':'' ?>">
                Akan Datang
                <span class="tab-badge"><?= count($assigned) ?></span>
            </a>
            <a href="assignments.php?tab=missing" class="asgn-tab <?= $activeTab==='missing'?'active':'' ?>">
                Ketinggalan
                <span class="tab-badge red-badge"><?= count($missing) ?></span>
            </a>
            <a href="assignments.php?tab=done" class="asgn-tab <?= $activeTab==='done'?'active':'' ?>">
                Selesai
                <span class="tab-badge green-badge"><?= count($done) ?></span>
            </a>
        </div>

        <?php if ($activeTab === 'assigned'): ?>
            <?php if (empty($assigned)): ?>
                <div class="empty-box">
                    <div class="empty-icon"><i class="fas fa-clipboard-check"></i></div>
                    <div class="empty-title">Tiada Tugasan Akan Datang</div>
                    <div class="empty-desc">Hebat! Anda telah menyelesaikan semua tugasan yang diberikan.</div>
                </div>
            <?php else: ?>
                <?php foreach ($groups as $label => $items):
                    if (empty($items)) continue;
                    $gid = strtolower(str_replace(' ','_',$label));
                ?>
                <div class="period-section">
                    <div class="period-header" onclick="toggleGroup('<?= $gid ?>')">
                        <span class="period-label"><?= $label ?></span>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <span class="period-count"><?= count($items) ?></span>
                            <i class="fas fa-chevron-up period-chevron open" id="chev_<?= $gid ?>"></i>
                        </div>
                    </div>
                    <div class="period-divider"></div>
                    <div class="asgn-grid" id="grp_<?= $gid ?>">
                        <?php foreach ($items as $a):
                            $due = $a['DueDate'] ? strtotime($a['DueDate']) : null;
                            $daysLeft = $due ? ceil(($due - $now) / 86400) : null;
                            
                            if ($daysLeft === null) { 
                                $dueStr='Tiada tarikh akhir'; 
                                $headerCls='header-grey'; 
                                $iconCls='icon-grey';
                                $pillText='Sedia';
                                $pillCls='badge-grey';
                            }
                            elseif ($daysLeft <= 1) { 
                                $dueStr='Esok, '.date('g:i A',$due); 
                                $headerCls='header-red'; 
                                $iconCls='icon-red';
                                $pillText='Segera';
                                $pillCls='badge-red';
                            }
                            elseif ($daysLeft <= 3) { 
                                $dueStr=date('D, j M',$due).' · '.date('g:i A',$due); 
                                $headerCls='header-amber'; 
                                $iconCls='icon-amber';
                                $pillText='Dekat';
                                $pillCls='badge-amber';
                            }
                            else { 
                                $dueStr=date('j M, Y',$due); 
                                $headerCls='header-grey'; 
                                $iconCls='icon-grey';
                                $pillText='Baru';
                                $pillCls='badge-grey';
                            }
                        ?>
                        <div class="asgn-card" onclick="openModal(<?= $a['AssignmentID'] ?>)">
                            <div class="asgn-card-header <?= $headerCls ?>">
                                <div class="asgn-card-icon <?= $iconCls ?>"><i class="fas fa-file-invoice"></i></div>
                                <span class="asgn-card-badge <?= $pillCls ?>"><?= $pillText ?></span>
                            </div>
                            <div class="asgn-card-body">
                                <div class="asgn-card-title"><?= htmlspecialchars($a['Title']) ?></div>
                                <div class="asgn-card-info-row">
                                    <div class="asgn-card-info-item">
                                        <i class="fas fa-user-tie"></i>
                                        <span><?= htmlspecialchars($a['InstructorName'] ?? 'Pengajar') ?></span>
                                    </div>
                                    <div class="asgn-card-info-item">
                                        <i class="far fa-clock"></i>
                                        <span><?= $dueStr ?></span>
                                    </div>
                                </div>
                            </div>
                            <div class="asgn-card-footer">
                                <span class="asgn-footer-date">Tarikh Akhir</span>
                                <span class="asgn-action-btn">Hantar <i class="fas fa-arrow-right"></i></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>

        <?php elseif ($activeTab === 'missing'): ?>
            <?php if (empty($missing)): ?>
                <div class="empty-box">
                    <div class="empty-icon"><i class="fas fa-check-double"></i></div>
                    <div class="empty-title">Tiada Tugasan Ketinggalan</div>
                    <div class="empty-desc">Terbaik! Anda tidak mempunyai sebarang tugasan yang terlepas.</div>
                </div>
            <?php else: ?>
                <div class="asgn-grid">
                    <?php foreach ($missing as $a): ?>
                    <div class="asgn-card" onclick="openModal(<?= $a['AssignmentID'] ?>)">
                        <div class="asgn-card-header header-red">
                            <div class="asgn-card-icon icon-red"><i class="fas fa-exclamation-triangle"></i></div>
                            <span class="asgn-card-badge badge-red">Lewat</span>
                        </div>
                        <div class="asgn-card-body">
                            <div class="asgn-card-title"><?= htmlspecialchars($a['Title']) ?></div>
                            <div class="asgn-card-info-row">
                                <div class="asgn-card-info-item">
                                    <i class="fas fa-user-tie"></i>
                                    <span><?= htmlspecialchars($a['InstructorName'] ?? 'Pengajar') ?></span>
                                </div>
                                <div class="asgn-card-info-item">
                                    <i class="far fa-clock"></i>
                                    <span style="color: #ef4444;">Tamat <?= $a['DueDate'] ? date('j M',strtotime($a['DueDate'])) : '' ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="asgn-card-footer">
                            <span class="asgn-footer-date" style="color: #ef4444;">Terlepas</span>
                            <span class="asgn-action-btn" style="color: #ef4444;">Hantar Lewat <i class="fas fa-arrow-right"></i></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        <?php elseif ($activeTab === 'done'): ?>
            <?php if (empty($done)): ?>
                <div class="empty-box">
                    <div class="empty-icon"><i class="fas fa-inbox"></i></div>
                    <div class="empty-title">Tiada Tugasan Selesai</div>
                    <div class="empty-desc">Hantar kerja anda untuk melihatnya di sini.</div>
                </div>
            <?php else: ?>
                <div class="asgn-grid">
                    <?php foreach ($done as $a): $hasGrade = !empty($a['Grade']); ?>
                    <div class="asgn-card" onclick="openModal(<?= $a['AssignmentID'] ?>)">
                        <div class="asgn-card-header header-green">
                            <div class="asgn-card-icon icon-green"><i class="fas fa-check-circle"></i></div>
                            <?php if ($hasGrade): ?>
                                <span class="asgn-card-badge badge-green"><?= htmlspecialchars($a['Grade']) ?></span>
                            <?php else: ?>
                                <span class="asgn-card-badge badge-green">Hantar</span>
                            <?php endif; ?>
                        </div>
                        <div class="asgn-card-body">
                            <div class="asgn-card-title"><?= htmlspecialchars($a['Title']) ?></div>
                            <div class="asgn-card-info-row">
                                <div class="asgn-card-info-item">
                                    <i class="fas fa-user-tie"></i>
                                    <span><?= htmlspecialchars($a['InstructorName'] ?? 'Pengajar') ?></span>
                                </div>
                                <div class="asgn-card-info-item">
                                    <i class="fas fa-calendar-check"></i>
                                    <span style="color: #10b981;">Dihantar: <?= date('j M', strtotime($a['SubmittedDate'])) ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="asgn-card-footer">
                            <span class="asgn-footer-date" style="color: #10b981;">Selesai</span>
                            <span class="asgn-action-btn" style="color: #10b981;">Lihat Kerja <i class="fas fa-arrow-right"></i></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
    </div>

    <!-- Right Column: Summary Panel -->
    <div class="asgn-sidebar">
        <div class="asgn-sidebar-card">
            <div class="asgn-sidebar-title">
                <i class="fas fa-chart-pie" style="color: #2563eb;"></i> Ringkasan Tugasan
            </div>
            
            <div class="asgn-progress-container">
                <div class="asgn-progress-text">
                    <span>Kadar Penyelesaian</span>
                    <span><?= $completionRate ?>%</span>
                </div>
                <div class="asgn-progress-bar">
                    <div class="asgn-progress-fill" style="width: <?= $completionRate ?>%;"></div>
                </div>
            </div>

            <div class="asgn-stat-list">
                <div class="asgn-stat-item">
                    <span class="asgn-stat-label">
                        <span class="asgn-stat-dot dot-assigned"></span>
                        Akan Datang
                    </span>
                    <span class="asgn-stat-value"><?= count($assigned) ?></span>
                </div>
                <div class="asgn-stat-item">
                    <span class="asgn-stat-label">
                        <span class="asgn-stat-dot dot-missing"></span>
                        Ketinggalan
                    </span>
                    <span class="asgn-stat-value" style="color: #ef4444;"><?= count($missing) ?></span>
                </div>
                <div class="asgn-stat-item">
                    <span class="asgn-stat-label">
                        <span class="asgn-stat-dot dot-done"></span>
                        Selesai
                    </span>
                    <span class="asgn-stat-value" style="color: #10b981;"><?= count($done) ?></span>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- ─── Assignment Detail Modal ─────────────────────── -->
<?php foreach ($all as $a):
  $submitted = !empty($a['SubmissionID']);
  $due = $a['DueDate'] ? strtotime($a['DueDate']) : null;
  $duePassed = $due && $due < $now;
  $isLate = $submitted && $due && strtotime($a['SubmittedDate']) > $due;
?>
<div class="modal-overlay" id="modal_<?= $a['AssignmentID'] ?>" onclick="if(event.target===this)closeModal(<?= $a['AssignmentID'] ?>)">
  <div class="modal-box">
    <button class="btn-close" onclick="closeModal(<?= $a['AssignmentID'] ?>)">&times;</button>
    <div class="modal-title"><?= htmlspecialchars($a['Title']) ?></div>
    <div class="modal-meta">
      <span><i class="fas fa-user-tie" style="color:#2563eb;"></i> <?= htmlspecialchars($a['InstructorName'] ?? 'Pengajar') ?></span>
      <?php if ($a['DueDate']): ?>
      <span style="color:<?= $duePassed&&!$submitted?'#dc2626':'#718096' ?>">
        <i class="fas fa-clock"></i> <?= date('D, j M, Y · g:i A', strtotime($a['DueDate'])) ?>
        <?php if ($isLate): ?><span style="color:#dc2626;font-weight:700;"> (Lewat)</span><?php endif; ?>
      </span>
      <?php endif; ?>
    </div>

    <?php if ($a['Description']): ?>
    <div class="modal-desc"><?= nl2br(htmlspecialchars($a['Description'])) ?></div>
    <?php endif; ?>

    <?php if ($a['FilePath']): ?>
    <a href="../<?= htmlspecialchars($a['FilePath']) ?>" target="_blank" class="modal-dl-link">
      <i class="fas fa-download"></i> Muat Turun Fail Tugasan
    </a>
    <?php endif; ?>

    <?php if ($submitted): ?>
      <div class="sub-box">
        <div style="font-weight:700;color:#065f46;font-size:13px;margin-bottom:6px;"><i class="fas fa-check-circle"></i> Dihantar</div>
        <div style="font-size:12.5px;color:#4a5568;">
          <?= date('j M, Y · g:i A', strtotime($a['SubmittedDate'])) ?>
          <?php if ($isLate): ?> <span style="color:#dc2626;font-weight:700;">— Lewat</span><?php endif; ?>
        </div>
        <a href="../<?= htmlspecialchars($a['SubFilePath']) ?>" target="_blank"
           style="display:inline-flex;align-items:center;gap:6px;font-size:12.5px;color:#059669;font-weight:700;text-decoration:none;margin-top:8px;">
          <i class="fas fa-file-invoice"></i> Lihat Fail Saya
        </a>
      </div>

      <?php if ($a['Grade'] || $a['Feedback']): ?>
      <div class="grade-box" style="margin-bottom:14px;">
        <div style="font-weight:800;color:#b45309;font-size:13.5px;margin-bottom:8px;"><i class="fas fa-star"></i> Maklum Balas Pengajar</div>
        <?php if ($a['Grade']): ?><div style="font-size:14px;font-weight:700;color:#1a202c;margin-bottom:4px;">Gred: <?= htmlspecialchars($a['Grade']) ?></div><?php endif; ?>
        <?php if ($a['Feedback']): ?><div style="font-size:13px;color:#4a5568;"><?= nl2br(htmlspecialchars($a['Feedback'])) ?></div><?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if (!$a['Grade']): ?>
      <div style="font-size:12.5px;color:#718096;margin-bottom:10px;">Anda boleh menghantar semula kerja anda di bawah.</div>
      <form method="POST" enctype="multipart/form-data" id="form_<?= $a['AssignmentID'] ?>">
        <input type="hidden" name="action" value="submit_assignment"/>
        <input type="hidden" name="assignment_id" value="<?= $a['AssignmentID'] ?>"/>
        <div class="upload-zone" onclick="document.getElementById('f<?= $a['AssignmentID'] ?>').click()">
          <input type="file" id="f<?= $a['AssignmentID'] ?>" name="file"
                 onchange="showFile(this,'lbl<?= $a['AssignmentID'] ?>')"/>
          <label class="upload-label"><i class="fas fa-cloud-upload-alt" style="color: #2563eb;"></i> Pilih fail untuk dihantar semula</label>
          <div class="upload-chosen" id="lbl<?= $a['AssignmentID'] ?>">PDF, DOC, atau imej</div>
        </div>
        <button type="submit" class="btn-submit"><i class="fas fa-rotate-right"></i> Hantar Semula</button>
      </form>
      <?php endif; ?>

    <?php else: ?>
      <form method="POST" enctype="multipart/form-data" id="form_<?= $a['AssignmentID'] ?>">
        <input type="hidden" name="action" value="submit_assignment"/>
        <input type="hidden" name="assignment_id" value="<?= $a['AssignmentID'] ?>"/>
        <div style="font-size:13px;font-weight:700;color:#0f172a;margin-bottom:10px;">Muat Naik Kerja Anda</div>
        <div class="upload-zone" onclick="document.getElementById('f<?= $a['AssignmentID'] ?>').click()">
          <input type="file" id="f<?= $a['AssignmentID'] ?>" name="file" required
                 onchange="showFile(this,'lbl<?= $a['AssignmentID'] ?>')"/>
          <label class="upload-label"><i class="fas fa-cloud-upload-alt" style="color: #2563eb;"></i> Pilih fail untuk dihantar</label>
          <div class="upload-chosen" id="lbl<?= $a['AssignmentID'] ?>">PDF, DOC, imej — max 10MB</div>
        </div>
        <button type="submit" class="btn-submit"><i class="fas fa-paper-plane"></i> Hantar Tugasan</button>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php endforeach; ?>

<script>
function openModal(id) {
  document.getElementById('modal_'+id).classList.add('open');
  document.body.style.overflow='hidden';
}
function closeModal(id) {
  document.getElementById('modal_'+id).classList.remove('open');
  document.body.style.overflow='';
}
function toggleGroup(id) {
  const g = document.getElementById('grp_'+id);
  const c = document.getElementById('chev_'+id);
  const hidden = g.style.display==='none';
  g.style.display = hidden ? '' : 'none';
  c.classList.toggle('open', hidden);
}
function showFile(input, lblId) {
  const lbl = document.getElementById(lblId);
  if (input.files && input.files[0]) lbl.textContent = '📎 ' + input.files[0].name;
}
</script>
<?php include '../includes/layout_bottom.php'; ?>
