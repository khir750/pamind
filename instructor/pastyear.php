<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor'); exit;
}
$msg = ''; $err = '';

// Handle upload & delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'upload_pastyear') {
        $sem = (int)$_POST['sem'];
        $uploadDir = "../student/pastyear/sem$sem/";
        
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['pdf_file']['tmp_name'];
            $name = basename($_FILES['pdf_file']['name']);
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf') {
                if (move_uploaded_file($tmp, $uploadDir . $name)) {
                    $msg = 'Paper uploaded successfully!';
                } else {
                    $err = 'Failed to move uploaded file.';
                }
            } else {
                $err = 'Only PDF files are allowed.';
            }
        } else {
            $err = 'Error uploading file. Please ensure it is not too large.';
        }
    } elseif ($_POST['action'] === 'delete_pastyear') {
        $file = $_POST['file_path'];
        // Security check to avoid path traversal
        if (strpos($file, '..') === false && file_exists("../student/" . $file)) {
            unlink("../student/" . $file);
            $msg = 'Paper deleted.';
        } else {
            $err = 'Invalid file.';
        }
    }
    header('Location: pastyear.php' . ($msg ? '?msg='.urlencode($msg) : '?err='.urlencode($err)));
    exit;
}

$msg = htmlspecialchars($_GET['msg'] ?? '');
$err = htmlspecialchars($_GET['err'] ?? '');

$existingPapers = [];
for ($s = 1; $s <= 3; $s++) {
    $dir = "../student/pastyear/sem$s/";
    if (is_dir($dir)) {
        $files = glob($dir . "*.pdf");
        if ($files) {
            foreach ($files as $f) {
                $existingPapers[] = [
                    'path' => "pastyear/sem$s/" . basename($f),
                    'name' => basename($f),
                    'sem' => $s,
                    'size' => round(filesize($f)/1024, 1) . ' KB'
                ];
            }
        }
    }
}

$role='instructor'; $pageName='Urus Soalan Tahun Lepas'; $pageTitle='Pengurus Soalan Tahun Lepas';
$activeMenu='Soalan Tahun Lepas'; $accentColor='#d97706';
$accentGrad='linear-gradient(135deg,#92400e,#d97706)';
$accentRgb  = '217,119,6';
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
.gm-layout { display:grid; grid-template-columns:320px 1fr; gap:20px; align-items:start; }
.form-card { background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:22px; margin-bottom:14px; }
.form-card h3 { font-size:13.5px; font-weight:700; color:#1a202c; margin-bottom:14px; padding-bottom:10px; border-bottom:1px solid #edf2f7; }
.f-field { margin-bottom:12px; }
.f-field label { display:block; font-size:11px; font-weight:700; color:#4a5568; text-transform:uppercase; letter-spacing:.4px; margin-bottom:5px; }
.f-field input,.f-field select { width:100%; padding:9px 12px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; color:#1a202c; outline:none; transition:.15s; }
.f-field input[type="file"] { padding: 6px; }
.btn-blue { background:linear-gradient(135deg,#92400e,#d97706); color:#fff; border:none; padding:9px 16px; border-radius:7px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; }
.btn-red  { background:#e53e3e; color:#fff; border:none; padding:6px 10px; border-radius:6px; font-size:11.5px; font-weight:700; cursor:pointer; }
.card-row { display:flex; align-items:center; gap:10px; padding:10px 14px; border-bottom:1px solid #edf2f7; font-size:13px; }
.alert-ok  { background:#fffbeb; border:1px solid #fde68a; color:#b45309; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
.alert-err { background:#fff5f5; border:1px solid #fed7d7; color:#c53030; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
@media(max-width:860px){.gm-layout{grid-template-columns:1fr}}
</style>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= $err ?></div><?php endif; ?>

<div class="gm-layout">
  <!-- LEFT: Upload Form -->
  <div>
    <div class="form-card">
      <h3><i class="fas fa-upload" style="color:#d97706;"></i> Muat Naik Soalan Tahun Lepas / Percubaan</h3>
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="upload_pastyear"/>
        <div class="f-field">
          <label>Semester</label>
          <select name="sem">
            <option value="1">Semester 1</option>
            <option value="2">Semester 2</option>
            <option value="3">Semester 3</option>
          </select>
        </div>
        <div class="f-field">
          <label>Fail PDF</label>
          <input type="file" name="pdf_file" accept=".pdf" required/>
        </div>
        <button type="submit" class="btn-blue"><i class="fas fa-arrow-up"></i> Muat Naik Soalan</button>
      </form>
    </div>
  </div>

  <!-- RIGHT: Existing Papers -->
  <div>
    <div class="form-card" style="padding:0;overflow:hidden;">
      <div style="padding:14px 16px;border-bottom:1px solid #edf2f7;display:flex;align-items:center;justify-content:space-between;background:#fafbfc;">
        <span style="font-size:13px;font-weight:700;color:#1a202c;"><i class="fas fa-file-alt" style="color:#d97706;"></i> Soalan Dimuat Naik (<?= count($existingPapers) ?>)</span>
      </div>
      <?php if (empty($existingPapers)): ?>
      <div style="text-align:center;padding:32px;color:#a0aec0;font-size:13px;">Tiada soalan dimuat naik lagi.</div>
      <?php else: ?>
      <?php foreach ($existingPapers as $n): ?>
      <div class="card-row">
        <div style="width:40px;height:40px;background:#fffbeb;color:#d97706;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:18px;">
            <i class="fas fa-file-pdf"></i>
        </div>
        <div style="flex:1;">
            <div style="font-weight:700;color:#1a202c;"><?= htmlspecialchars($n['name']) ?></div>
            <div style="font-size:11.5px;color:#718096;margin-top:2px;">Semester <?= $n['sem'] ?> &middot; <?= $n['size'] ?></div>
        </div>
        <form method="POST" style="display:inline;" onsubmit="return confirm('Padam soalan ini?')">
          <input type="hidden" name="action" value="delete_pastyear"/>
          <input type="hidden" name="file_path" value="<?= htmlspecialchars($n['path']) ?>"/>
          <button type="submit" class="btn-red"><i class="fas fa-trash"></i></button>
        </form>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php include '../includes/layout_bottom.php'; ?>
