<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor'); exit;
}
$msg = ''; $err = '';

// Handle upload & delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'upload_video') {
        $sem = (int)$_POST['sem'];
        $topik = (int)$_POST['topik'];
        $uploadDir = "../student/videos/sem$sem/topik$topik/";
        
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        if (isset($_FILES['vid_file']) && $_FILES['vid_file']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['vid_file']['tmp_name'];
            $name = basename($_FILES['vid_file']['name']);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (in_array($ext, ['mp4','mkv','avi','webm'])) {
                if (move_uploaded_file($tmp, $uploadDir . $name)) {
                    $msg = 'Video uploaded successfully!';
                } else {
                    $err = 'Failed to move uploaded file.';
                }
            } else {
                $err = 'Only video files (mp4, mkv, avi, webm) are allowed.';
            }
        } else {
            $err = 'Error uploading file. Please ensure it is not too large.';
        }
    } elseif ($_POST['action'] === 'delete_video') {
        $file = $_POST['file_path'];
        // Security check to avoid path traversal
        if (strpos($file, '..') === false && file_exists("../student/" . $file)) {
            unlink("../student/" . $file);
            $msg = 'Video deleted.';
        } else {
            $err = 'Invalid file.';
        }
    }
    header('Location: video.php' . ($msg ? '?msg='.urlencode($msg) : '?err='.urlencode($err)));
    exit;
}

$msg = htmlspecialchars($_GET['msg'] ?? '');
$err = htmlspecialchars($_GET['err'] ?? '');

$existingVideos = [];
for ($s = 1; $s <= 3; $s++) {
    $semDir = "../student/videos/sem$s/";
    if (is_dir($semDir)) {
        $topikDirs = glob($semDir . "topik*", GLOB_ONLYDIR);
        if ($topikDirs) {
            foreach ($topikDirs as $tdir) {
                preg_match('/topik(\d+)/', basename($tdir), $matches);
                $t = isset($matches[1]) ? (int)$matches[1] : 0;
                if ($t > 0) {
                    $files = glob($tdir . "/*.{mp4,mkv,avi,webm,MP4,MKV,AVI,WEBM}", GLOB_BRACE);
                    if ($files) {
                        foreach ($files as $f) {
                            $existingVideos[] = [
                                'path' => "videos/sem$s/topik$t/" . basename($f),
                                'name' => basename($f),
                                'sem' => $s,
                                'topik' => $t,
                                'size' => round(filesize($f)/1024/1024, 2) . ' MB'
                            ];
                        }
                    }
                }
            }
        }
    }
}

// Fetch all topics to populate the upload form's dynamic selects
$allTopics = [1 => [], 2 => [], 3 => []];
$stmt = $conn->prepare("SELECT semester, topic_num, title FROM topic_content ORDER BY semester, topic_num");
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $allTopics[$row['semester']][] = [
        'num' => $row['topic_num'],
        'title' => $row['title']
    ];
}
$stmt->close();

$role='instructor'; $pageName='Urus Video'; $pageTitle='Pengurus Video';
$activeMenu='Video'; $accentColor='#0ea5e9';
$accentGrad='linear-gradient(135deg,#0369a1,#0ea5e9)';
$accentRgb  = '14,165,233';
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
.btn-blue { background:linear-gradient(135deg,#0369a1,#0ea5e9); color:#fff; border:none; padding:9px 16px; border-radius:7px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; }
.btn-red  { background:#e53e3e; color:#fff; border:none; padding:6px 10px; border-radius:6px; font-size:11.5px; font-weight:700; cursor:pointer; }
.card-row { display:flex; align-items:center; gap:10px; padding:10px 14px; border-bottom:1px solid #edf2f7; font-size:13px; }
.alert-ok  { background:#f0f9ff; border:1px solid #bae6fd; color:#0369a1; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
.alert-err { background:#fff5f5; border:1px solid #fed7d7; color:#c53030; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
@media(max-width:860px){.gm-layout{grid-template-columns:1fr}}
</style>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= $err ?></div><?php endif; ?>

<div class="gm-layout">
  <!-- LEFT: Upload Form -->
  <div>
    <div class="form-card">
      <h3><i class="fas fa-upload" style="color:#0ea5e9;"></i> Muat Naik Video Baharu</h3>
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="upload_video"/>
        <div class="f-field">
          <label>Semester</label>
          <select name="sem" id="upload-sem" onchange="updateUploadTopics()">
            <option value="1">Semester 1</option>
            <option value="2">Semester 2</option>
            <option value="3">Semester 3</option>
          </select>
        </div>
        <div class="f-field">
          <label>Topik</label>
          <select name="topik" id="upload-topik">
            <!-- Dynamically populated via JS -->
          </select>
        </div>
        <div class="f-field">
          <label>Fail Video (MP4, MKV, AVI)</label>
          <input type="file" name="vid_file" accept="video/*" required/>
        </div>
        <button type="submit" class="btn-blue"><i class="fas fa-arrow-up"></i> Muat Naik Video</button>
      </form>
    </div>
  </div>

  <!-- RIGHT: Existing Videos -->
  <div>
    <div class="form-card" style="padding:0;overflow:hidden;">
      <div style="padding:14px 16px;border-bottom:1px solid #edf2f7;display:flex;align-items:center;justify-content:space-between;background:#fafbfc;">
        <span style="font-size:13px;font-weight:700;color:#1a202c;"><i class="fas fa-video" style="color:#0ea5e9;"></i> Video Dimuat Naik (<?= count($existingVideos) ?>)</span>
      </div>
      <?php if (empty($existingVideos)): ?>
      <div style="text-align:center;padding:32px;color:#a0aec0;font-size:13px;">Tiada video dimuat naik lagi.</div>
      <?php else: ?>
      <?php foreach ($existingVideos as $n): ?>
      <div class="card-row">
        <div style="width:40px;height:40px;background:#f0f9ff;color:#0ea5e9;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:18px;">
            <i class="fas fa-play"></i>
        </div>
        <div style="flex:1;">
            <div style="font-weight:700;color:#1a202c;"><?= htmlspecialchars($n['name']) ?></div>
            <div style="font-size:11.5px;color:#718096;margin-top:2px;">Sem <?= $n['sem'] ?> &middot; Topik <?= $n['topik'] ?> &middot; <?= $n['size'] ?></div>
        </div>
        <form method="POST" style="display:inline;" onsubmit="return confirm('Padam video ini?')">
          <input type="hidden" name="action" value="delete_video"/>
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

<script>
const allTopics = <?= json_encode($allTopics) ?>;
function updateUploadTopics() {
    const sem = document.getElementById('upload-sem').value;
    const select = document.getElementById('upload-topik');
    select.innerHTML = '';
    
    const topics = allTopics[sem] || [];
    if (topics.length === 0) {
        const opt = document.createElement('option');
        opt.value = '';
        opt.textContent = 'Tiada topik dicipta lagi';
        select.appendChild(opt);
    } else {
        topics.forEach(t => {
            const opt = document.createElement('option');
            opt.value = t.num;
            opt.textContent = `Topik ${t.num}: ${t.title}`;
            select.appendChild(opt);
        });
    }
}
document.addEventListener('DOMContentLoaded', updateUploadTopics);
</script>
