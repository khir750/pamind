<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor'); exit;
}
$instructorId = $_SESSION['user_id'];
$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create_assignment') {
        $title   = trim($_POST['title'] ?? '');
        $desc    = trim($_POST['desc']  ?? '');
        $dueDate = $_POST['due_date'] ?: null;
        $filePath = null;
        if (isset($_FILES['file']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['file']['error'] === UPLOAD_ERR_OK) {
                $uploadDir = "../uploads/assignments/";
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
                $name = time() . '_' . basename($_FILES['file']['name']);
                if (move_uploaded_file($_FILES['file']['tmp_name'], $uploadDir . $name)) {
                    $filePath = "uploads/assignments/" . $name;
                } else {
                    $err = "Failed to move uploaded file. Check folder permissions.";
                }
            } else {
                $err = "File upload error code: " . $_FILES['file']['error'];
            }
        }
        $courseId = (int)($_POST['course_id'] ?? 0);
        if ($err) {
            // Do not proceed with insertion
        } elseif (!$title) { 
            $err = "Title is required."; 
        } elseif (!$courseId) {
            $err = "Course selection is required.";
        } else {
            $status = $_POST['status'] ?? 'Diterbitkan';
            $sendNotif = isset($_POST['send_notif']) ? 1 : 0;
            $showDash  = isset($_POST['show_dash']) ? 1 : 0;
            $allowResub = isset($_POST['allow_resub']) ? 1 : 0;

            $st = $conn->prepare("INSERT INTO assignment (Title, Description, FilePath, InstructorUserID, CourseID, DueDate, Status, SendNotification, ShowInDashboard, AllowResubmit) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $st->bind_param("sssiissiii", $title, $desc, $filePath, $instructorId, $courseId, $dueDate, $status, $sendNotif, $showDash, $allowResub);
            if ($st->execute()) {
                $msg = "Tugasan berjaya dicipta!";
                logActivity($conn, $instructorId, "Created new assignment: " . substr($title, 0, 50));
            } else {
                $err = "Error: " . $conn->error;
            }
        }
    } elseif ($action === 'update_assignment') {
        $assId   = (int)$_POST['assignment_id'];
        $title   = trim($_POST['title'] ?? '');
        $desc    = trim($_POST['desc']  ?? '');
        $dueDate = $_POST['due_date'] ?: null;
        $status  = $_POST['status'] ?? 'Diterbitkan';
        $sendNotif = isset($_POST['send_notif']) ? 1 : 0;
        $showDash  = isset($_POST['show_dash']) ? 1 : 0;
        $allowResub = isset($_POST['allow_resub']) ? 1 : 0;
        $filePath = null;

        if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = "../uploads/assignments/";
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
            $name = time() . '_' . basename($_FILES['file']['name']);
            if (move_uploaded_file($_FILES['file']['tmp_name'], $uploadDir . $name)) {
                $filePath = "uploads/assignments/" . $name;
            }
        }
        
        $courseId = (int)($_POST['course_id'] ?? 0);
        if (!$title) { 
            $err = "Tajuk diperlukan."; 
        } elseif (!$courseId) {
            $err = "Kelas/Kursus diperlukan.";
        } else {
            $st = $conn->prepare("UPDATE assignment SET Title=?, Description=?, CourseID=?, DueDate=?, Status=?, SendNotification=?, ShowInDashboard=?, AllowResubmit=? WHERE AssignmentID=? AND InstructorUserID=?");
            $st->bind_param("ssisssiiii", $title, $desc, $courseId, $dueDate, $status, $sendNotif, $showDash, $allowResub, $assId, $instructorId);
            if ($st->execute()) {
                if ($filePath) {
                    $stF = $conn->prepare("UPDATE assignment SET FilePath=? WHERE AssignmentID=? AND InstructorUserID=?");
                    $stF->bind_param("sii", $filePath, $assId, $instructorId);
                    $stF->execute();
                }
                $msg = "Tugasan berjaya dikemaskini!";
                logActivity($conn, $instructorId, "Updated assignment: " . substr($title, 0, 50));
            } else {
                $err = "Error: " . $conn->error;
            }
        }
    } elseif ($action === 'delete_assignment') {
        $id = (int)$_POST['id'];
        $st = $conn->prepare("SELECT FilePath FROM assignment WHERE AssignmentID=? AND InstructorUserID=?");
        $st->bind_param("ii", $id, $instructorId); $st->execute();
        $row = $st->get_result()->fetch_assoc();
        if ($row) {
            if ($row['FilePath'] && file_exists("../".$row['FilePath'])) {
                unlink("../".$row['FilePath']);
            }
            // Delete submissions first due to FK constraints
            $stSub = $conn->prepare("DELETE FROM assignment_submission WHERE AssignmentID=?");
            $stSub->bind_param("i", $id); 
            $stSub->execute();
            
            $st2 = $conn->prepare("DELETE FROM assignment WHERE AssignmentID=?");
            $st2->bind_param("i", $id); 
            if($st2->execute()) {
                $msg = "Assignment deleted.";
                logActivity($conn, $instructorId, "Deleted assignment #$id");
            } else {
                $err = "Failed to delete assignment: " . $conn->error;
            }
        }
    } elseif ($action === 'grade_submission') {
        $subId    = (int)$_POST['sub_id'];
        $grade    = trim($_POST['grade']    ?? '');
        $feedback = trim($_POST['feedback'] ?? '');
        $st = $conn->prepare("UPDATE assignment_submission SET Grade=?, Feedback=? WHERE SubmissionID=?");
        $st->bind_param("ssi", $grade, $feedback, $subId);
        if ($st->execute()) {
            $msg = "Grade saved.";
            logActivity($conn, $instructorId, "Graded submission #$subId");
        } else {
            $err = "Error saving grade.";
        }
    } elseif ($action === 'archive_assignment') {
        $id = (int)$_POST['id'];
        $newStatus = $_POST['status'] ?? 'Diarkibkan';
        $st = $conn->prepare("UPDATE assignment SET Status=? WHERE AssignmentID=? AND InstructorUserID=?");
        $st->bind_param("sii", $newStatus, $id, $instructorId);
        if ($st->execute()) {
            $msg = $newStatus === 'Diarkibkan' ? "Tugasan berjaya diarkibkan!" : "Tugasan berjaya dinyaharkibkan!";
            logActivity($conn, $instructorId, ($newStatus === 'Diarkibkan' ? "Archived" : "Unarchived") . " assignment #$id");
        } else {
            $err = "Gagal menukar status tugasan: " . $conn->error;
        }
    }
    $redir = isset($_POST['view_id']) ? "?id=".(int)$_POST['view_id'] : "";
    $separator = $redir ? "&" : "?";
    $query = $msg ? 'msg='.urlencode($msg) : ($err ? 'err='.urlencode($err) : '');
    header('Location: assignments.php' . $redir . ($query ? $separator . $query : ''));
    exit;
}

$msg    = htmlspecialchars($_GET['msg'] ?? '');
$err    = htmlspecialchars($_GET['err'] ?? '');
$viewId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$now    = time();

// Fetch courses taught by this instructor
$courses = [];
$res_c = $conn->query("SELECT CourseID, CourseTitle FROM course WHERE InstructorUserID = $instructorId AND IsActive = 1");
if ($res_c) while ($r = $res_c->fetch_assoc()) $courses[] = $r;

// All assignments for this instructor
$assignments = [];
$res = $conn->query("SELECT a.*, c.CourseTitle,
    (SELECT COUNT(*) FROM assignment_submission s 
     WHERE s.AssignmentID=a.AssignmentID) AS total_subs
    FROM assignment a 
    LEFT JOIN course c ON a.CourseID = c.CourseID
    WHERE a.InstructorUserID=$instructorId 
    ORDER BY a.DueDate ASC, a.CreatedDate DESC");
if ($res) while ($r = $res->fetch_assoc()) $assignments[] = $r;

// Viewed assignment detail + submissions
$viewAss = null; $submissions = [];
if ($viewId) {
    $st = $conn->prepare("SELECT * FROM assignment WHERE AssignmentID=? AND InstructorUserID=?");
    $st->bind_param("ii", $viewId, $instructorId); $st->execute();
    $viewAss = $st->get_result()->fetch_assoc();
    if ($viewAss) {
        $st2 = $conn->prepare("SELECT s.*, u.Name AS StudentName, u.Email AS StudentEmail
            FROM assignment_submission s
            JOIN users u ON s.UserID = u.UserID
            WHERE s.AssignmentID=? 
            ORDER BY s.SubmittedDate ASC");
        $st2->bind_param("i", $viewId); $st2->execute();
        $res2 = $st2->get_result();
        while ($r = $res2->fetch_assoc()) $submissions[] = $r;
    }
}

$role='instructor'; $pageName='Tugasan'; $pageTitle='Urus Tugasan';
$activeMenu='Tugasan'; $accentColor='#0f172a';
$accentGrad='linear-gradient(135deg,#1e293b,#0f172a)'; $accentRgb='15,23,42';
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
.layout-wrapper {
  display: flex;
  gap: 24px;
  align-items: flex-start;
}
/* ─── LEFT SIDEBAR (TABS) ──────────────── */
.left-nav {
  width: 240px;
  flex-shrink: 0;
}
.btn-new-ass {
  width: 100%;
  background: #7c3aed;
  color: #fff;
  border: none;
  padding: 12px;
  border-radius: 8px;
  font-family: inherit;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin-bottom: 24px;
  transition: .2s;
}
.btn-new-ass:hover { background: #6d28d9; }

.nav-tabs {
  display: flex;
  flex-direction: column;
  gap: 4px;
}
.nav-tab {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 14px;
  border-radius: 8px;
  color: #475569;
  font-size: 13.5px;
  font-weight: 600;
  text-decoration: none;
  transition: .15s;
}
.nav-tab:hover { background: #f1f5f9; color: #0f172a; }
.nav-tab.active { background: #f3e8ff; color: #7c3aed; }
.nav-tab i { font-size: 15px; width: 18px; text-align: center; }

/* ─── RIGHT PANEL (TABLE) ──────────────── */
.right-panel {
  flex: 1;
  min-width: 0;
  background: #fff;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  box-shadow: 0 4px 12px rgba(0,0,0,.02);
}
.ass-table {
  width: 100%;
  border-collapse: collapse;
}
.ass-table th {
  text-align: left;
  padding: 16px 20px;
  font-size: 11px;
  font-weight: 800;
  color: #64748b;
  text-transform: uppercase;
  letter-spacing: .5px;
  border-bottom: 1px solid #f1f5f9;
}
.ass-table td {
  padding: 16px 20px;
  border-bottom: 1px solid #f1f5f9;
  vertical-align: middle;
}
.ass-table tr:hover td { background: #fafbfc; }
.td-title { font-size: 13.5px; font-weight: 700; color: #1a202c; }
.td-course { font-size: 13px; color: #64748b; }
.td-date { font-size: 13px; color: #64748b; }
.td-date-time { font-size: 11px; color: #94a3b8; margin-top: 2px; }

.status-pill {
  display: inline-flex;
  align-items: center;
  padding: 4px 10px;
  border-radius: 99px;
  font-size: 11.5px;
  font-weight: 700;
}
.status-pub { background: #dcfce7; color: #166534; }
.status-draft { background: #f1f5f9; color: #475569; }
.status-arch { background: #fffbeb; color: #92400e; }

.td-submit { font-size: 13.5px; font-weight: 700; color: #1a202c; }

/* ─── MODAL ────────────────────────────── */
.modal-overlay {
  position: fixed;
  top: 0; left: 0; right: 0; bottom: 0;
  background: rgba(15, 23, 42, 0.4);
  backdrop-filter: blur(2px);
  z-index: 1000;
  display: none;
  align-items: center;
  justify-content: center;
  padding: 20px;
}
.modal-overlay.active { display: flex; }
.modal-box {
  background: #fff;
  width: 100%;
  max-width: 540px;
  border-radius: 16px;
  box-shadow: 0 10px 40px rgba(0,0,0,.15);
  overflow: hidden;
  display: flex;
  flex-direction: column;
  max-height: 90vh;
}
.modal-header {
  padding: 20px 24px;
  border-bottom: 1px solid #f1f5f9;
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.modal-title { font-size: 16px; font-weight: 800; color: #1a202c; }
.btn-close {
  background: none; border: none; font-size: 20px; color: #94a3b8; cursor: pointer; transition: .15s;
}
.btn-close:hover { color: #dc2626; }
.modal-body {
  padding: 24px;
  overflow-y: auto;
}
.modal-footer {
  padding: 16px 24px;
  border-top: 1px solid #f1f5f9;
  display: flex;
  justify-content: flex-end;
  gap: 12px;
  background: #fafbfc;
}

/* Modal Form Fields */
.f-field { margin-bottom: 16px; }
.f-field label { display: block; font-size: 11.5px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 6px; }
.f-field input, .f-field textarea, .f-field select {
  width: 100%; padding: 10px 14px; border: 1.5px solid #e2e8f0; border-radius: 8px;
  font-family: inherit; font-size: 14px; color: #1a202c; outline: none; transition: .15s; box-sizing: border-box;
}
.f-field input:focus, .f-field textarea:focus, .f-field select:focus { border-color: #7c3aed; box-shadow: 0 0 0 3px rgba(124, 58, 237, .1); }
.f-field textarea { min-height: 90px; resize: vertical; }

.btn-secondary { background: #fff; color: #475569; border: 1px solid #cbd5e1; padding: 10px 18px; border-radius: 8px; font-family: inherit; font-size: 13.5px; font-weight: 700; cursor: pointer; transition: .2s; }
.btn-secondary:hover { background: #f8fafc; color: #0f172a; }
.btn-primary { background: #7c3aed; color: #fff; border: none; padding: 10px 18px; border-radius: 8px; font-family: inherit; font-size: 13.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: .2s; }
.btn-primary:hover { opacity: .88; }

.checkbox-list { display: flex; flex-direction: column; gap: 10px; margin-bottom: 16px; }
.checkbox-item { display: flex; align-items: center; gap: 8px; font-size: 13.5px; font-weight: 600; color: #1a202c; cursor: pointer; }

/* ─── DROPDOWN MENU ────────────────────── */
.action-menu { position: relative; display: inline-block; }
.btn-dots { background: none; border: 1px solid #e2e8f0; border-radius: 6px; padding: 6px 10px; cursor: pointer; color: #64748b; transition: .15s; }
.btn-dots:hover { background: #f1f5f9; color: #0f172a; border-color: #cbd5e1; }
.dropdown-content {
  display: none; position: absolute; right: 0; top: 100%; margin-top: 4px;
  background: #fff; min-width: 160px; box-shadow: 0 4px 16px rgba(0,0,0,.12);
  border-radius: 8px; border: 1px solid #e2e8f0; z-index: 10;
}
.action-menu.active .dropdown-content { display: block; }
.dropdown-item {
  display: flex; align-items: center; gap: 8px; padding: 10px 14px;
  color: #334155; text-decoration: none; font-size: 13px; font-weight: 600; cursor: pointer;
  background: none; border: none; width: 100%; text-align: left;
}
.dropdown-item:hover { background: #f8fafc; color: #0f172a; }
.dropdown-item.danger { color: #dc2626; }
.dropdown-item.danger:hover { background: #fef2f2; }

.alert-ok  { background:#f0fdf4; border:1px solid #bbf7d0; color:#166534; padding:10px 14px; border-radius:8px; font-size:13px; margin-bottom:16px; }
.alert-err { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; padding:10px 14px; border-radius:8px; font-size:13px; margin-bottom:16px; }

/* ─── VIEW SUBMISSIONS PANEL ───────────── */
.detail-card { background:#fff; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden; }
.detail-header { padding:20px 24px; border-bottom:1px solid #f1f5f9; background:#fafbfc; }
.detail-title { font-size:18px; font-weight:800; color:#1a202c; margin-bottom:6px; }
.detail-meta  { font-size:12.5px; color:#64748b; display:flex; gap:14px; flex-wrap:wrap; }

.sub-tabs { display:flex; gap:0; padding:0 24px; border-bottom:1px solid #f1f5f9; }
.sub-tab { padding:10px 18px; font-size:12.5px; font-weight:600; color:#64748b; border:none; background:none; cursor:pointer; border-bottom:2px solid transparent; transition:.15s; text-decoration:none; }
.sub-tab.active { color:#7c3aed; border-bottom-color:#7c3aed; }

.sub-row { display:flex; align-items:flex-start; gap:14px; padding:16px 24px; border-bottom:1px solid #f8f9fa; transition:.15s; }
.sub-row:hover { background:#f8fafc; }
.sub-avatar { width:38px; height:38px; border-radius:50%; background:linear-gradient(135deg,#7c3aed,#6d28d9); color:#fff; display:flex; align-items:center; justify-content:center; font-size:14px; font-weight:800; flex-shrink:0; }
.sub-name  { font-weight:700; font-size:13.5px; color:#1a202c; }
.sub-time  { font-size:11.5px; color:#94a3b8; margin-top:2px; }
.late-chip { background:#fee2e2; color:#dc2626; font-size:10.5px; font-weight:800; padding:1px 7px; border-radius:99px; margin-left:6px; }
.done-chip { background:#dcfce7; color:#166534; font-size:10.5px; font-weight:800; padding:1px 7px; border-radius:99px; margin-left:6px; }
.grade-form { display:flex; flex-direction:column; gap:6px; min-width:200px; }
.grade-form input,.grade-form textarea { padding:6px 10px; border:1.5px solid #e2e8f0; border-radius:6px; font-family:inherit; font-size:12.5px; outline:none; transition:.15s; }
.grade-form input:focus,.grade-form textarea:focus { border-color:#7c3aed; }
.grade-form textarea { min-height:48px; resize:vertical; }
.btn-save { background:#7c3aed; color:#fff; border:none; border-radius:6px; padding:6px 14px; font-size:12px; font-weight:700; cursor:pointer; }
.grade-chip { background:#fef9c3; color:#b45309; font-size:11px; font-weight:800; padding:2px 8px; border-radius:99px; }
</style>

<?php
$filter = $_GET['filter'] ?? 'all';
$filteredAssignments = [];
$c_all = count($assignments);
$c_draft = 0; $c_pub = 0; $c_arch = 0;

foreach ($assignments as $a) {
    if ($a['Status'] === 'Draf') $c_draft++;
    elseif ($a['Status'] === 'Diterbitkan') $c_pub++;
    else $c_arch++;
    
    if ($filter === 'drafts' && $a['Status'] !== 'Draf') continue;
    if ($filter === 'published' && $a['Status'] !== 'Diterbitkan') continue;
    if ($filter === 'archived' && $a['Status'] !== 'Diarkibkan') continue;
    
    $filteredAssignments[] = $a;
}
?>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-exclamation-circle"></i> <?= $err ?></div><?php endif; ?>

<?php if ($viewId && $viewAss): ?>
<!-- ──── VIEW SUBMISSIONS MODE ────────────────────────── -->
<?php
  $dueTs = $viewAss['DueDate'] ? strtotime($viewAss['DueDate']) : null;
  $onTime = $late = $graded = [];
  foreach ($submissions as &$s) {
      $isLate = $dueTs && strtotime($s['SubmittedDate']) > $dueTs;
      $s['_late'] = $isLate;
      if (!empty($s['Grade'])) $graded[] = $s;
      if ($isLate) $late[] = $s;
      else $onTime[] = $s;
  }
  unset($s);
  $activeSubTab = $_GET['stab'] ?? 'all';
  $shown = match($activeSubTab) {
      'late'   => $late,
      'graded' => $graded,
      default  => $submissions,
  };
?>
<div style="margin-bottom: 20px;">
  <a href="assignments.php" style="color:#64748b; text-decoration:none; font-size:13.5px; font-weight:600;"><i class="fas fa-arrow-left"></i> Kembali ke Senarai Tugasan</a>
</div>
<div class="detail-card">
  <!-- Header -->
  <div class="detail-header">
    <div class="detail-title"><?= htmlspecialchars($viewAss['Title']) ?></div>
    <div class="detail-meta">
      <?php if ($viewAss['DueDate']): ?>
      <span style="color:<?= $dueTs&&$dueTs<$now?'#dc2626':'#64748b' ?>">
        <i class="fas fa-clock"></i> Tamat: <?= date('D, d M Y · g:i A', strtotime($viewAss['DueDate'])) ?>
      </span>
      <?php else: ?>
      <span><i class="fas fa-infinity"></i> Tiada tarikh akhir</span>
      <?php endif; ?>
      <span><i class="fas fa-users"></i> <?= count($submissions) ?> dihantar</span>
    </div>
    <?php if ($viewAss['Description']): ?>
    <p style="font-size:13px;color:#4a5568;margin:12px 0 0;line-height:1.6;"><?= nl2br(htmlspecialchars($viewAss['Description'])) ?></p>
    <?php endif; ?>
    <?php if ($viewAss['FilePath']): ?>
    <a href="../<?= htmlspecialchars($viewAss['FilePath']) ?>" target="_blank"
       style="display:inline-flex;align-items:center;gap:6px;margin-top:12px;font-size:12.5px;font-weight:700;color:#0f172a;text-decoration:none;padding:6px 14px;background:#f1f5f9;border:1px solid #cbd5e1;border-radius:7px;">
      <i class="fas fa-download"></i> Muat Turun Fail Tugasan
    </a>
    <?php endif; ?>
  </div>

  <!-- Submission filter tabs -->
  <div class="sub-tabs">
    <a href="?id=<?= $viewId ?>&stab=all"    class="sub-tab <?= $activeSubTab==='all'   ?'active':''?>">Semua (<?= count($submissions) ?>)</a>
    <a href="?id=<?= $viewId ?>&stab=late"   class="sub-tab <?= $activeSubTab==='late'  ?'active':''?>">Lewat (<?= count($late) ?>)</a>
    <a href="?id=<?= $viewId ?>&stab=graded" class="sub-tab <?= $activeSubTab==='graded'?'active':''?>">Telah Dinilai (<?= count($graded) ?>)</a>
  </div>

  <!-- Submissions list -->
  <?php if (empty($shown)): ?>
  <div style="text-align:center;padding:48px;color:#a0aec0;font-size:13px;">
    <i class="fas fa-inbox" style="font-size:32px;opacity:.2;display:block;margin-bottom:12px;"></i>
    Tiada penyerahan dalam kategori ini.
  </div>
  <?php else: ?>
  <?php foreach ($shown as $s):
    $isLateS = $s['_late'];
    $initials = strtoupper(substr($s['StudentName'],0,1).(strpos($s['StudentName'],' ')!==false?substr($s['StudentName'],strpos($s['StudentName'],' ')+1,1):''));
  ?>
  <div class="sub-row">
    <div class="sub-avatar"><?= $initials ?></div>
    <div style="flex:1;min-width:0;">
      <div style="display:flex;align-items:center;flex-wrap:wrap;">
        <span class="sub-name"><?= htmlspecialchars($s['StudentName']) ?></span>
        <?php if ($isLateS): ?><span class="late-chip">Lewat</span><?php else: ?><span class="done-chip">Tepat masa</span><?php endif; ?>
        <?php if (!empty($s['Grade'])): ?><span class="grade-chip" style="margin-left:6px;">Gred: <?= htmlspecialchars($s['Grade']) ?></span><?php endif; ?>
      </div>
      <div class="sub-time">
        Dihantar: <?= date('D, d M Y · g:i A', strtotime($s['SubmittedDate'])) ?>
        <?php if ($isLateS && $dueTs): ?>
          · <span style="color:#dc2626;">
            <?php
              $diff = strtotime($s['SubmittedDate']) - $dueTs;
              $hrs  = floor($diff/3600); $mins = floor(($diff%3600)/60);
              echo $hrs>0 ? "{$hrs}j {$mins}m lewat" : "{$mins}m lewat";
            ?>
          </span>
        <?php endif; ?>
      </div>
      <?php if ($s['FilePath']): ?>
      <a href="../<?= htmlspecialchars($s['FilePath']) ?>" target="_blank"
         style="display:inline-flex;align-items:center;gap:6px;margin-top:8px;font-size:12.5px;font-weight:700;color:#7c3aed;text-decoration:none;">
        <i class="fas fa-file-download"></i> Lihat Penyerahan
      </a>
      <?php endif; ?>
    </div>
    <!-- Grade form -->
    <form method="POST" class="grade-form">
      <input type="hidden" name="action"  value="grade_submission"/>
      <input type="hidden" name="sub_id"  value="<?= $s['SubmissionID'] ?>"/>
      <input type="hidden" name="view_id" value="<?= $viewId ?>"/>
      <input type="hidden" name="stab"    value="<?= $activeSubTab ?>"/>
      <input type="text" name="grade" placeholder="Gred (cth. 85/100 atau A)" value="<?= htmlspecialchars($s['Grade'] ?? '') ?>"/>
      <textarea name="feedback" placeholder="Maklum balas untuk pelajar..."><?= htmlspecialchars($s['Feedback'] ?? '') ?></textarea>
      <button type="submit" class="btn-save"><i class="fas fa-save"></i> Simpan</button>
    </form>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php else: ?>

<!-- ──── TABLE VIEW MODE ────────────────────────── -->
<div class="layout-wrapper">
  
  <!-- Left Nav -->
  <div class="left-nav">
    <button class="btn-new-ass" onclick="openModal()"><i class="fas fa-plus"></i> Tugasan Baru</button>
    <div class="nav-tabs">
      <a href="?filter=all" class="nav-tab <?= $filter==='all'?'active':'' ?>">
        <i class="fas fa-layer-group"></i> Semua Tugasan
      </a>
      <a href="?filter=drafts" class="nav-tab <?= $filter==='drafts'?'active':'' ?>">
        <i class="fas fa-file-signature"></i> Draf (<?= $c_draft ?>)
      </a>
      <a href="?filter=published" class="nav-tab <?= $filter==='published'?'active':'' ?>">
        <i class="fas fa-check-circle"></i> Diterbitkan (<?= $c_pub ?>)
      </a>
      <a href="?filter=archived" class="nav-tab <?= $filter==='archived'?'active':'' ?>">
        <i class="fas fa-archive"></i> Diarkibkan (<?= $c_arch ?>)
      </a>
    </div>
  </div>

  <!-- Right Table -->
  <div class="right-panel">
    <table class="ass-table">
      <thead>
        <tr>
          <th>Tajuk</th>
          <th>Tarikh Akhir</th>
          <th>Status</th>
          <th>Dihantar</th>
          <th style="width:50px;"></th>
        </tr>
      </thead>
      <tbody>
        <?php if(empty($filteredAssignments)): ?>
          <tr>
            <td colspan="5" style="text-align:center; padding: 40px; color:#94a3b8;">Tiada tugasan ditemui.</td>
          </tr>
        <?php else: ?>
          <?php foreach($filteredAssignments as $a): 
            $due = $a['DueDate'] ? strtotime($a['DueDate']) : null;
            $overdue = $due && $due < $now;
          ?>
          <tr>
            <td>
              <div class="td-title"><?= htmlspecialchars($a['Title']) ?></div>
              <div class="td-course"><i class="fas fa-graduation-cap"></i> <?= htmlspecialchars($a['CourseTitle'] ?? 'Tiada Kelas') ?></div>
            </td>
            <td>
              <?php if($due): ?>
                <div class="td-date"><?= date('d M Y', $due) ?></div>
                <div class="td-date-time"><?= date('g:i A', $due) ?></div>
              <?php else: ?>
                <div class="td-date">-</div>
              <?php endif; ?>
            </td>
            <td>
              <?php if($a['Status'] === 'Draf'): ?>
                <span class="status-pill status-draft">Draf</span>
              <?php elseif($a['Status'] === 'Diarkibkan'): ?>
                <span class="status-pill status-arch">Diarkibkan</span>
              <?php else: ?>
                <span class="status-pill status-pub">Diterbitkan</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="td-submit"><?= $a['total_subs'] ?></div>
            </td>
            <td>
              <div class="action-menu" onclick="toggleMenu(event, 'menu-<?= $a['AssignmentID'] ?>')">
                <button class="btn-dots"><i class="fas fa-ellipsis-v"></i></button>
                <div class="dropdown-content" id="menu-<?= $a['AssignmentID'] ?>">
                  <a href="?id=<?= $a['AssignmentID'] ?>" class="dropdown-item"><i class="fas fa-eye"></i> Lihat Penyerahan</a>
                  <button class="dropdown-item" onclick='editAssignment(<?= htmlspecialchars(json_encode([
                    "id" => $a["AssignmentID"],
                    "title" => $a["Title"],
                    "desc" => $a["Description"],
                    "due_date" => $a["DueDate"],
                    "status" => $a["Status"] ?? "Diterbitkan",
                    "send_notif" => $a["SendNotification"] ?? 0,
                    "show_dash" => $a["ShowInDashboard"] ?? 0,
                    "allow_resub" => $a["AllowResubmit"] ?? 0,
                    "course_id" => $a["CourseID"]
                  ])) ?>)'><i class="fas fa-edit"></i> Kemaskini</button>
                  <form method="POST" onsubmit="return confirm('Adakah anda mahu <?= $a['Status'] === 'Diarkibkan' ? 'menyaharkibkan' : 'mengarkibkan' ?> tugasan ini?')">
                    <input type="hidden" name="action" value="archive_assignment"/>
                    <input type="hidden" name="id" value="<?= $a['AssignmentID'] ?>"/>
                    <?php if ($a['Status'] === 'Diarkibkan'): ?>
                      <input type="hidden" name="status" value="Diterbitkan"/>
                      <button type="submit" class="dropdown-item"><i class="fas fa-box-open"></i> Nyaharkib</button>
                    <?php else: ?>
                      <input type="hidden" name="status" value="Diarkibkan"/>
                      <button type="submit" class="dropdown-item"><i class="fas fa-archive"></i> Arkibkan</button>
                    <?php endif; ?>
                  </form>
                  <form method="POST" onsubmit="return confirm('Padam tugasan ini?')">
                    <input type="hidden" name="action" value="delete_assignment"/>
                    <input type="hidden" name="id" value="<?= $a['AssignmentID'] ?>"/>
                    <button type="submit" class="dropdown-item danger"><i class="fas fa-trash"></i> Padam</button>
                  </form>
                </div>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
    <div style="padding: 16px 20px; font-size: 12.5px; color:#64748b; border-top: 1px solid #f1f5f9;">
      Menunjukkan <?= count($filteredAssignments) ?> daripada <?= $c_all ?> tugasan
    </div>
  </div>

</div>
<?php endif; ?>

<!-- ──── MODAL FORM ────────────────────────────── -->
<div class="modal-overlay" id="assModal" onclick="closeModal(event)">
  <div class="modal-box" onclick="event.stopPropagation()">
    <div class="modal-header">
      <div class="modal-title" id="modalTitle">Buat Tugasan / Kuiz Baru</div>
      <button class="btn-close" onclick="closeModal()"><i class="fas fa-times"></i></button>
    </div>
    <form method="POST" enctype="multipart/form-data" id="assignmentForm">
      <div class="modal-body">
          <input type="hidden" name="action" id="formAction" value="create_assignment"/>
          <input type="hidden" name="assignment_id" id="formAssId" value=""/>

          <div class="f-field">
            <label>Tajuk Tugasan *</label>
            <input type="text" name="title" id="formTitleField" placeholder="cth. Esei Bab 3" required/>
          </div>
          <div class="f-field">
            <label>Kelas / Kursus *</label>
            <select name="course_id" id="formCourseId" required>
              <option value="">-- Pilih Kelas --</option>
              <?php foreach ($courses as $c): ?>
                <option value="<?= $c['CourseID'] ?>"><?= htmlspecialchars($c['CourseTitle']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="f-field">
            <label>Arahan / Penerangan</label>
            <textarea name="desc" id="formDesc" placeholder="Huraikan tugasan, keperluan, rubrik..."></textarea>
          </div>
          <div class="f-field">
            <label>Tarikh &amp; Masa Akhir</label>
            <input type="datetime-local" name="due_date" id="formDueDate"/>
          </div>
          
          <div class="checkbox-list">
              <label class="checkbox-item"><input type="checkbox" name="send_notif" id="formSendNotif" value="1" checked> Hantar Pemberitahuan Pelajar</label>
              <label class="checkbox-item"><input type="checkbox" name="show_dash" id="formShowDash" value="1" checked> Paparkan di Dashboard Pelajar</label>
              <label class="checkbox-item"><input type="checkbox" name="allow_resub" id="formAllowResub" value="1"> Benarkan Hantar Semula</label>
          </div>

          <div class="f-field">
            <label>Status Tugasan</label>
            <select name="status" id="formStatus">
              <option value="Diterbitkan">Diterbitkan (Publish)</option>
              <option value="Draf">Draf (Draft)</option>
              <option value="Diarkibkan">Diarkibkan (Archive)</option>
            </select>
          </div>

          <div class="f-field">
            <label>Lampirkan Fail <span style="color:#94a3b8;font-weight:400;">(PDF, DOC)</span></label>
            <input type="file" name="file" style="padding:6px;"/>
          </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-secondary" onclick="closeModal()">Batal</button>
        <button type="submit" class="btn-primary" id="modalSubmitBtn">Terbitkan Tugasan</button>
      </div>
    </form>
  </div>
</div>

<script>
// Modal Logic
function openModal() {
  document.getElementById('assModal').classList.add('active');
  document.getElementById('modalTitle').innerText = 'Buat Tugasan / Kuiz Baru';
  document.getElementById('formAction').value = 'create_assignment';
  document.getElementById('formAssId').value = '';
  document.getElementById('assignmentForm').reset();
  document.getElementById('modalSubmitBtn').innerText = 'Terbitkan Tugasan';
}

function closeModal(e) {
  if (e && e.target !== e.currentTarget) return;
  document.getElementById('assModal').classList.remove('active');
}

function editAssignment(data) {
  openModal();
  document.getElementById('modalTitle').innerText = 'Kemaskini Tugasan';
  document.getElementById('formAction').value = 'update_assignment';
  document.getElementById('formAssId').value = data.id;
  
  document.getElementById('formTitleField').value = data.title;
  document.getElementById('formCourseId').value = data.course_id ?? '';
  document.getElementById('formDesc').value = data.desc;
  document.getElementById('formDueDate').value = data.due_date ? data.due_date.replace(' ', 'T').substring(0, 16) : '';
  document.getElementById('formStatus').value = data.status;
  document.getElementById('formSendNotif').checked = data.send_notif == 1;
  document.getElementById('formShowDash').checked = data.show_dash == 1;
  document.getElementById('formAllowResub').checked = data.allow_resub == 1;
  
  document.getElementById('modalSubmitBtn').innerText = 'Simpan Kemaskini';
}

// Dropdown Menus
function toggleMenu(e, id) {
  e.stopPropagation();
  document.querySelectorAll('.dropdown-content').forEach(el => {
    if(el.id !== id) el.parentNode.classList.remove('active');
  });
  document.getElementById(id).parentNode.classList.toggle('active');
}

document.addEventListener('click', () => {
  document.querySelectorAll('.action-menu').forEach(el => el.classList.remove('active'));
});
</script>

<?php include '../includes/layout_bottom.php'; ?>
