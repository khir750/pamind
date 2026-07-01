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
    $groups = ['Minggu ini' => [], 'Minggu depan' => [], 'Akan datang' => [], 'Tiada tarikh akhir' => []];
    foreach ($list as $a) {
        if (!$a['DueDate']) { $groups['Tiada tarikh akhir'][] = $a; continue; }
        $due = strtotime($a['DueDate']);
        if ($due <= $endWeek) $groups['Minggu ini'][] = $a;
        elseif ($due <= $endNextWeek) $groups['Minggu depan'][] = $a;
        else $groups['Akan datang'][] = $a;
    }
    return $groups;
}

$groups = groupByPeriod($assigned, $now, $endOfWeek, $endNextWeek);

$role='student'; $pageName='Tugasan'; $pageTitle='Tugasan';
$activeMenu='Tugasan'; $accentColor='#0f172a';
$accentGrad='linear-gradient(135deg,#1e293b,#0f172a)';
$accentRgb='15,23,42';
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
/* ─── Tab bar ─────────────────────────────────── */
.asgn-tabs { display:flex; gap:0; border-bottom:2px solid #e2e8f0; margin-bottom:24px; }
.asgn-tab {
  padding:11px 22px; font-size:13.5px; font-weight:600; color:#718096;
  border:none; background:none; cursor:pointer; position:relative;
  border-bottom:3px solid transparent; margin-bottom:-2px; transition:.15s;
  text-decoration:none; display:flex; align-items:center; gap:8px;
}
.asgn-tab:hover { color:#0f172a; }
.asgn-tab.active { color:#0f172a; border-bottom-color:#0f172a; font-weight:700; }
.tab-count {
  background:#e2e8f0; color:#334155;
  font-size:11px; font-weight:800; padding:1px 7px; border-radius:99px;
}
.tab-count.red { background:#fee2e2; color:#dc2626; }
.tab-count.green { background:#d1fae5; color:#059669; }

/* ─── Period header ───────────────────────────── */
.period-header {
  display:flex; align-items:center; justify-content:space-between;
  padding:10px 0; margin-bottom:4px; cursor:pointer; user-select:none;
}
.period-label { font-size:14px; font-weight:700; color:#1a202c; }
.period-count { font-size:12.5px; color:#a0aec0; font-weight:600; }
.period-chevron { font-size:12px; color:#a0aec0; transition:.2s; }
.period-chevron.open { transform:rotate(180deg); }
.period-divider { height:1px; background:#f1f5f9; margin-bottom:8px; }

/* ─── Assignment row ──────────────────────────── */
.asgn-row {
  display:flex; align-items:center; gap:16px;
  padding:14px 16px; border:1px solid #e2e8f0;
  border-radius:10px; margin-bottom:8px; background:#fff;
  cursor:pointer; transition:.18s;
  box-shadow:0 1px 3px rgba(0,0,0,.04);
}
.asgn-row:hover { border-color:#cbd5e1; box-shadow:0 3px 12px rgba(15,23,42,.1); transform:translateY(-1px); }
.asgn-icon {
  width:40px; height:40px; border-radius:9px; flex-shrink:0;
  display:flex; align-items:center; justify-content:center; font-size:17px;
  background:linear-gradient(135deg,#1e293b,#0f172a); color:#fff;
}
.asgn-info { flex:1; min-width:0; }
.asgn-title { font-size:14px; font-weight:700; color:#1a202c; margin-bottom:2px; }
.asgn-sub   { font-size:12px; color:#718096; }
.asgn-due   { font-size:12px; font-weight:600; white-space:nowrap; }
.due-ok   { color:#0f172a; }
.due-soon { color:#d97706; }
.due-late { color:#dc2626; }
.due-none { color:#a0aec0; }

/* ─── Modal overlay ───────────────────────────── */
.modal-overlay {
  position:fixed; inset:0; background:rgba(0,0,0,.45);
  display:none; align-items:center; justify-content:center; z-index:1000;
  backdrop-filter:blur(3px);
}
.modal-overlay.open { display:flex; }
.modal-box {
  background:#fff; border-radius:14px; width:100%; max-width:560px;
  padding:28px; box-shadow:0 20px 60px rgba(0,0,0,.2);
  animation:slideUp .22s ease;
}
@keyframes slideUp { from{opacity:0;transform:translateY(20px)} to{opacity:1;transform:translateY(0)} }
.modal-title { font-size:18px; font-weight:800; color:#1a202c; margin-bottom:6px; }
.modal-meta  { font-size:12.5px; color:#718096; margin-bottom:16px; display:flex; gap:14px; flex-wrap:wrap; }
.modal-desc  { font-size:13.5px; color:#4a5568; line-height:1.65; margin-bottom:18px; }
.modal-divider { height:1px; background:#f1f5f9; margin:18px 0; }
.upload-zone {
  border:2px dashed #cbd5e1; border-radius:10px; padding:22px;
  text-align:center; background:#f8fafc; transition:.15s; cursor:pointer;
}
.upload-zone:hover { border-color:#0f172a; background:#f1f5f9; }
.upload-zone input[type=file] { display:none; }
.upload-label { display:inline-flex; align-items:center; gap:8px; font-size:13.5px; font-weight:600; color:#0f172a; cursor:pointer; }
.upload-chosen { font-size:12.5px; color:#4a5568; margin-top:8px; }
.btn-submit {
  width:100%; padding:13px; background:linear-gradient(135deg,#1e293b,#0f172a);
  color:#fff; border:none; border-radius:9px; font-family:inherit;
  font-size:14px; font-weight:700; cursor:pointer; margin-top:14px; transition:.2s;
}
.btn-submit:hover { opacity:.88; }
.btn-close {
  background:none; border:none; font-size:20px; color:#a0aec0;
  cursor:pointer; float:right; line-height:1; margin-top:-4px;
}
.sub-box {
  background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px;
  padding:14px 16px; margin-bottom:14px;
}
.grade-box {
  background:#fffbeb; border:1px solid #fde68a; border-radius:8px; padding:14px 16px;
}

/* ─── Empty state ─────────────────────────────── */
.empty-state { text-align:center; padding:60px 20px; color:#a0aec0; }
.empty-state i { font-size:48px; opacity:.25; display:block; margin-bottom:16px; }
.empty-state p { font-size:14px; font-weight:600; color:#718096; margin:0; }
.empty-state span { font-size:13px; }

/* ─── Done / Missing row variants ────────────── */
.asgn-row.done-row  { border-left:4px solid #059669; }
.asgn-row.miss-row  { border-left:4px solid #dc2626; }
.status-chip {
  font-size:11px; font-weight:800; padding:3px 10px; border-radius:99px; white-space:nowrap;
}
.chip-done    { background:#d1fae5; color:#059669; }
.chip-missing { background:#fee2e2; color:#dc2626; }
.chip-graded  { background:#fef9c3; color:#b45309; }

.alert-ok  { background:#f0fdf4; border:1px solid #bbf7d0; color:#166534; padding:10px 14px; border-radius:8px; font-size:13px; margin-bottom:18px; }
.alert-err { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; padding:10px 14px; border-radius:8px; font-size:13px; margin-bottom:18px; }
</style>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-exclamation-circle"></i> <?= $err ?></div><?php endif; ?>

<!-- Tab bar -->
<div class="asgn-tabs">
  <a href="assignments.php?tab=assigned" class="asgn-tab <?= $activeTab==='assigned'?'active':'' ?>">
    Tugasan Akan Datang
    <?php if (count($assigned)>0): ?><span class="tab-count"><?= count($assigned) ?></span><?php endif; ?>
  </a>
  <a href="assignments.php?tab=missing" class="asgn-tab <?= $activeTab==='missing'?'active':'' ?>">
    Ketinggalan
    <?php if (count($missing)>0): ?><span class="tab-count red"><?= count($missing) ?></span><?php endif; ?>
  </a>
  <a href="assignments.php?tab=done" class="asgn-tab <?= $activeTab==='done'?'active':'' ?>">
    Selesai
    <?php if (count($done)>0): ?><span class="tab-count green"><?= count($done) ?></span><?php endif; ?>
  </a>
</div>

<?php if ($activeTab === 'assigned'): ?>
  <?php if (empty($assigned)): ?>
    <div class="empty-state">
      <i class="fas fa-clipboard-check"></i>
      <p>Bagus, anda telah siap semuanya!</p>
      <span>Tiada tugasan tertangguh buat masa ini.</span>
    </div>
  <?php else: ?>
    <?php foreach ($groups as $label => $items):
      if (empty($items)) continue;
      $gid = strtolower(str_replace(' ','_',$label));
    ?>
    <div class="period-header" onclick="toggleGroup('<?= $gid ?>')">
      <span class="period-label"><?= $label ?></span>
      <div style="display:flex;align-items:center;gap:10px;">
        <span class="period-count"><?= count($items) ?></span>
        <i class="fas fa-chevron-up period-chevron open" id="chev_<?= $gid ?>"></i>
      </div>
    </div>
    <div class="period-divider"></div>
    <div id="grp_<?= $gid ?>">
      <?php foreach ($items as $a):
        $due = $a['DueDate'] ? strtotime($a['DueDate']) : null;
        $daysLeft = $due ? ceil(($due - $now) / 86400) : null;
        if ($daysLeft === null)       { $dueCls='due-none'; $dueStr='Tiada tarikh akhir'; }
        elseif ($daysLeft <= 1)       { $dueCls='due-soon'; $dueStr='Esok, '.date('g:i A',$due); }
        elseif ($daysLeft <= 3)       { $dueCls='due-soon'; $dueStr=date('D, j M',$due).' · '.date('g:i A',$due); }
        else                           { $dueCls='due-ok';   $dueStr=date('j M, Y',$due); }
      ?>
      <div class="asgn-row" onclick="openModal(<?= $a['AssignmentID'] ?>)">
        <div class="asgn-icon"><i class="fas fa-file-alt"></i></div>
        <div class="asgn-info">
          <div class="asgn-title"><?= htmlspecialchars($a['Title']) ?></div>
          <div class="asgn-sub"><?= htmlspecialchars($a['InstructorName'] ?? 'Pengajar') ?></div>
        </div>
        <div class="asgn-due <?= $dueCls ?>"><?= $dueStr ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <div style="margin-bottom:20px;"></div>
    <?php endforeach; ?>
  <?php endif; ?>

<?php elseif ($activeTab === 'missing'): ?>
  <?php if (empty($missing)): ?>
    <div class="empty-state">
      <i class="fas fa-check-double"></i>
      <p>Tiada tugasan yang ketinggalan!</p>
      <span>Teruskan usaha baik anda menyiapkan tugasan.</span>
    </div>
  <?php else: ?>
    <?php foreach ($missing as $a): ?>
    <div class="asgn-row miss-row" onclick="openModal(<?= $a['AssignmentID'] ?>)">
      <div class="asgn-icon" style="background:linear-gradient(135deg,#b91c1c,#dc2626);">
        <i class="fas fa-exclamation"></i>
      </div>
      <div class="asgn-info">
        <div class="asgn-title"><?= htmlspecialchars($a['Title']) ?></div>
        <div class="asgn-sub"><?= htmlspecialchars($a['InstructorName'] ?? 'Instructor') ?></div>
      </div>
      <div style="display:flex;align-items:center;gap:10px;">
        <span class="due-late asgn-due">Ketinggalan: <?= $a['DueDate'] ? date('j M',strtotime($a['DueDate'])) : '' ?></span>
        <span class="status-chip chip-missing">Ketinggalan</span>
      </div>
    </div>
    <?php endforeach; ?>
  <?php endif; ?>

<?php elseif ($activeTab === 'done'): ?>
  <?php if (empty($done)): ?>
    <div class="empty-state">
      <i class="fas fa-inbox"></i>
      <p>Belum ada tugasan yang diselesaikan.</p>
      <span>Hantar kerja anda untuk melihatnya di sini.</span>
    </div>
  <?php else: ?>
    <?php foreach ($done as $a): $hasGrade = !empty($a['Grade']); ?>
    <div class="asgn-row done-row" onclick="openModal(<?= $a['AssignmentID'] ?>)">
      <div class="asgn-icon" style="background:linear-gradient(135deg,#047857,#059669);">
        <i class="fas fa-check"></i>
      </div>
      <div class="asgn-info">
        <div class="asgn-title"><?= htmlspecialchars($a['Title']) ?></div>
        <div class="asgn-sub">Dihantar <?= date('j M, Y', strtotime($a['SubmittedDate'])) ?></div>
      </div>
      <div style="display:flex;align-items:center;gap:8px;">
        <?php if ($hasGrade): ?>
        <span class="status-chip chip-graded"><i class="fas fa-star"></i> <?= htmlspecialchars($a['Grade']) ?></span>
        <?php endif; ?>
        <span class="status-chip chip-done">Dihantar</span>
      </div>
    </div>
    <?php endforeach; ?>
  <?php endif; ?>
<?php endif; ?>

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
      <span><i class="fas fa-user-tie" style="color:#0f172a;"></i> <?= htmlspecialchars($a['InstructorName'] ?? 'Pengajar') ?></span>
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
    <a href="../<?= htmlspecialchars($a['FilePath']) ?>" target="_blank"
       style="display:inline-flex;align-items:center;gap:8px;padding:8px 16px;background:#f1f5f9;border:1px solid #cbd5e1;border-radius:7px;color:#0f172a;font-weight:700;font-size:13px;text-decoration:none;margin-bottom:16px;">
      <i class="fas fa-download"></i> Muat Turun Fail Tugasan
    </a>
    <?php endif; ?>

    <div class="modal-divider"></div>

    <?php if ($submitted): ?>
      <div class="sub-box">
        <div style="font-weight:700;color:#166534;font-size:13px;margin-bottom:6px;"><i class="fas fa-check-circle"></i> Dihantar</div>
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
        <div class="upload-zone" onclick="document.getElementById('f<?= $a['AssignmentID'] ?>').click()" style="border-color:#cbd5e1; background:#f8fafc;">
          <input type="file" id="f<?= $a['AssignmentID'] ?>" name="file"
                 onchange="showFile(this,'lbl<?= $a['AssignmentID'] ?>')"/>
          <label class="upload-label" style="color:#0f172a;"><i class="fas fa-cloud-upload-alt"></i> Pilih fail untuk dihantar semula</label>
          <div class="upload-chosen" id="lbl<?= $a['AssignmentID'] ?>">PDF, DOC, atau imej</div>
        </div>
        <button type="submit" class="btn-submit" style="background:linear-gradient(135deg,#1e293b,#0f172a);"><i class="fas fa-rotate-right"></i> Hantar Semula</button>
      </form>
      <?php endif; ?>

    <?php else: ?>
      <form method="POST" enctype="multipart/form-data" id="form_<?= $a['AssignmentID'] ?>">
        <input type="hidden" name="action" value="submit_assignment"/>
        <input type="hidden" name="assignment_id" value="<?= $a['AssignmentID'] ?>"/>
        <div style="font-size:13px;font-weight:700;color:#1a202c;margin-bottom:10px;">Muat Naik Kerja Anda</div>
        <div class="upload-zone" onclick="document.getElementById('f<?= $a['AssignmentID'] ?>').click()" style="border-color:#cbd5e1; background:#f8fafc;">
          <input type="file" id="f<?= $a['AssignmentID'] ?>" name="file" required
                 onchange="showFile(this,'lbl<?= $a['AssignmentID'] ?>')"/>
          <label class="upload-label" style="color:#0f172a;"><i class="fas fa-cloud-upload-alt"></i> Pilih fail untuk dihantar</label>
          <div class="upload-chosen" id="lbl<?= $a['AssignmentID'] ?>">PDF, DOC, imej — max 10MB</div>
        </div>
        <button type="submit" class="btn-submit" style="background:linear-gradient(135deg,#1e293b,#0f172a);"><i class="fas fa-paper-plane"></i> Hantar Tugasan</button>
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
