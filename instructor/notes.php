<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor'); exit;
}
$msg = ''; $err = '';

// Handle upload, delete, add_topic, delete_topic
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $manageSem = isset($_POST['manage_sem']) ? (int)$_POST['manage_sem'] : 1;
    if ($manageSem < 1 || $manageSem > 3) $manageSem = 1;

    if ($_POST['action'] === 'upload_note') {
        $sem = (int)$_POST['sem'];
        $topik = (int)$_POST['topik'];
        $uploadDir = "../student/notes/sem$sem/topik$topik/";
        
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['pdf_file']['tmp_name'];
            $name = basename($_FILES['pdf_file']['name']);
            if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'pdf') {
                if (move_uploaded_file($tmp, $uploadDir . $name)) {
                    $msg = 'Note uploaded successfully!';
                } else {
                    $err = 'Failed to move uploaded file.';
                }
            } else {
                $err = 'Only PDF files are allowed.';
            }
        } else {
            $err = 'Error uploading file. Please ensure it is not too large.';
        }
    } elseif ($_POST['action'] === 'delete_note') {
        $file = $_POST['file_path'];
        // Security check to avoid path traversal
        if (strpos($file, '..') === false && file_exists("../student/" . $file)) {
            unlink("../student/" . $file);
            $msg = 'Note deleted.';
        } else {
            $err = 'Invalid file.';
        }
    } elseif ($_POST['action'] === 'add_topic') {
        $topik = (int)$_POST['topik'];
        $title = trim($_POST['title'] ?? '');
        $short_desc = trim($_POST['short_desc'] ?? '');
        
        if ($topik <= 0) {
            $err = 'Invalid topic number.';
        } elseif ($title === '') {
            $err = 'Topic title is required.';
        } else {
            // Check if topic_num already exists for this semester
            $stmt = $conn->prepare("SELECT COUNT(*) FROM topic_content WHERE semester = ? AND topic_num = ?");
            $stmt->bind_param("ii", $manageSem, $topik);
            $stmt->execute();
            $stmt->bind_result($count);
            $stmt->fetch();
            $stmt->close();
            
            if ($count > 0) {
                $err = "Topic $topik already exists for Semester $manageSem.";
            } else {
                $stmt = $conn->prepare("INSERT INTO topic_content (semester, topic_num, title, short_desc, learning_objectives, key_points, introduction, example_questions, summary) VALUES (?, ?, ?, ?, '[]', '[]', '', '[]', '')");
                $stmt->bind_param("iiss", $manageSem, $topik, $title, $short_desc);
                if ($stmt->execute()) {
                    $msg = "Topic added successfully!";
                } else {
                    $err = "Failed to add topic: " . $conn->error;
                }
                $stmt->close();
            }
        }
    } elseif ($_POST['action'] === 'delete_topic') {
        $topik = (int)$_POST['topik'];
        $stmt = $conn->prepare("DELETE FROM topic_content WHERE semester = ? AND topic_num = ?");
        $stmt->bind_param("ii", $manageSem, $topik);
        if ($stmt->execute()) {
            $msg = "Topic deleted successfully!";
        } else {
            $err = "Failed to delete topic: " . $conn->error;
        }
        $stmt->close();
    }
    
    header('Location: notes.php?manage_sem=' . $manageSem . ($msg ? '&msg='.urlencode($msg) : '&err='.urlencode($err)));
    exit;
}

$manageSem = isset($_GET['manage_sem']) ? (int)$_GET['manage_sem'] : 1;
if ($manageSem < 1 || $manageSem > 3) $manageSem = 1;

$msg = htmlspecialchars($_GET['msg'] ?? '');
$err = htmlspecialchars($_GET['err'] ?? '');

$existingNotes = [];
for ($s = 1; $s <= 3; $s++) {
    $semDir = "../student/notes/sem$s/";
    if (is_dir($semDir)) {
        $topikDirs = glob($semDir . "topik*", GLOB_ONLYDIR);
        if ($topikDirs) {
            foreach ($topikDirs as $tdir) {
                preg_match('/topik(\d+)/', basename($tdir), $matches);
                $t = isset($matches[1]) ? (int)$matches[1] : 0;
                if ($t > 0) {
                    $files = glob($tdir . "/*.pdf");
                    if ($files) {
                        foreach ($files as $f) {
                            $existingNotes[] = [
                                'path' => "notes/sem$s/topik$t/" . basename($f),
                                'name' => basename($f),
                                'sem' => $s,
                                'topik' => $t,
                                'size' => round(filesize($f)/1024, 1) . ' KB'
                            ];
                        }
                    }
                }
            }
        }
    }
}

// Fetch all topics for the selected semester to display in Topic Content Manager
$manageTopics = [];
$stmt = $conn->prepare("SELECT * FROM topic_content WHERE semester = ? ORDER BY topic_num ASC");
$stmt->bind_param("i", $manageSem);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $manageTopics[] = $row;
}
$stmt->close();

$nextTopicNum = 1;
if (!empty($manageTopics)) {
    $nums = array_column($manageTopics, 'topic_num');
    $nextTopicNum = max($nums) + 1;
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

$role='instructor'; $pageName='Urus Nota'; $pageTitle='Pengurus Nota';
$activeMenu='Nota Rujukan'; $accentColor='#2563eb';
$accentGrad='linear-gradient(135deg,#1e3a8a,#2563eb)';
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
.btn-blue { background:linear-gradient(135deg,#1e3a8a,#2563eb); color:#fff; border:none; padding:9px 16px; border-radius:7px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; }
.btn-red  { background:#e53e3e; color:#fff; border:none; padding:6px 10px; border-radius:6px; font-size:11.5px; font-weight:700; cursor:pointer; }
.card-row { display:flex; align-items:center; gap:10px; padding:10px 14px; border-bottom:1px solid #edf2f7; font-size:13px; }
.alert-ok  { background:#eff6ff; border:1px solid #bfdbfe; color:#2563eb; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
.alert-err { background:#fff5f5; border:1px solid #fed7d7; color:#c53030; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
@media(max-width:860px){.gm-layout{grid-template-columns:1fr}}
</style>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= $err ?></div><?php endif; ?>

<div class="gm-layout">
  <!-- LEFT: Upload Form -->
  <div>
    <div class="form-card">
      <h3><i class="fas fa-upload" style="color:#2563eb;"></i> Muat Naik Nota Baharu</h3>
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="upload_note"/>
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
          <label>Fail PDF</label>
          <input type="file" name="pdf_file" accept=".pdf" required/>
        </div>
        <button type="submit" class="btn-blue"><i class="fas fa-arrow-up"></i> Muat Naik Nota</button>
      </form>
    </div>
  </div>

  <!-- RIGHT: Existing Notes & Topic Manager -->
  <div style="display:flex; flex-direction:column; gap:20px;">
    
    <!-- Topic Content Manager -->
    <div class="form-card" style="padding:0;overflow:hidden;">
      <div style="padding:14px 16px;border-bottom:1px solid #edf2f7;display:flex;align-items:center;justify-content:space-between;background:#fafbfc;flex-wrap:wrap;gap:10px;">
        <span style="font-size:13px;font-weight:700;color:#1a202c;"><i class="fas fa-book-open" style="color:#2563eb;"></i> Urus Kandungan Topik</span>
        
        <!-- Semester switcher tabs -->
        <div style="display:flex; gap:5px;">
          <a href="notes.php?manage_sem=1" class="btn-gray" style="padding:4px 10px; font-size:11.5px; text-decoration:none; <?= $manageSem===1?'background:#2563eb; color:#fff;':'' ?>">Sem 1</a>
          <a href="notes.php?manage_sem=2" class="btn-gray" style="padding:4px 10px; font-size:11.5px; text-decoration:none; <?= $manageSem===2?'background:#2563eb; color:#fff;':'' ?>">Sem 2</a>
          <a href="notes.php?manage_sem=3" class="btn-gray" style="padding:4px 10px; font-size:11.5px; text-decoration:none; <?= $manageSem===3?'background:#2563eb; color:#fff;':'' ?>">Sem 3</a>
        </div>
      </div>
      
      <?php if (empty($manageTopics)): ?>
      <div style="text-align:center;padding:32px;color:#a0aec0;font-size:13px;">Tiada topik didaftarkan untuk Semester <?= $manageSem ?> lagi.</div>
      <?php else: ?>
      <?php foreach ($manageTopics as $topic): ?>
      <div class="card-row">
        <div style="width:40px;height:40px;background:#eff6ff;color:#2563eb;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;">
            <i class="fas fa-layer-group"></i>
        </div>
        <div style="flex:1; min-width:0; padding-right:10px;">
            <div style="font-weight:700;color:#1a202c;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">Topik <?= $topic['topic_num'] ?>: <?= htmlspecialchars($topic['title']) ?></div>
            <div style="font-size:11.5px;color:#718096;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= htmlspecialchars($topic['short_desc'] ?: 'Tiada penerangan.') ?></div>
        </div>
        <div style="display:flex; gap:6px; flex-shrink:0;">
          <a href="edit_topic_content.php?sem=<?= $manageSem ?>&topik=<?= $topic['topic_num'] ?>" class="btn-blue" style="text-decoration:none; padding:7px 12px; font-size:11.5px; display:inline-flex; align-items:center; gap:4px;">
            <i class="fas fa-edit"></i> Sunting
          </a>
          <form method="POST" style="display:inline;" onsubmit="return confirm('Padam topik ini? Ini hanya memadam metadata pangkalan data.')">
            <input type="hidden" name="action" value="delete_topic"/>
            <input type="hidden" name="manage_sem" value="<?= $manageSem ?>"/>
            <input type="hidden" name="topik" value="<?= $topic['topic_num'] ?>"/>
            <button type="submit" class="btn-red" style="padding:7px 12px; font-size:11.5px; cursor:pointer;"><i class="fas fa-trash"></i></button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- Add New Topic Form -->
    <div class="form-card">
      <h3 style="font-size:13.5px;font-weight:700;color:#1a202c;margin-bottom:14px;padding-bottom:10px;border-bottom:1px solid #edf2f7;"><i class="fas fa-plus-circle" style="color:#2563eb;"></i> Tambah Topik untuk Semester <?= $manageSem ?></h3>
      <form method="POST">
        <input type="hidden" name="action" value="add_topic"/>
        <input type="hidden" name="manage_sem" value="<?= $manageSem ?>"/>
        
        <div style="display:grid; grid-template-columns:100px 1fr; gap:12px; margin-bottom:12px;">
          <div class="f-field">
            <label>No. Topik</label>
            <input type="number" name="topik" value="<?= $nextTopicNum ?>" required min="1" style="width:100%; padding:9px 12px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; color:#1a202c; outline:none;"/>
          </div>
          <div class="f-field">
            <label>Tajuk Topik</label>
            <input type="text" name="title" required placeholder="cth. Isu Alam Sekitar" style="width:100%; padding:9px 12px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; color:#1a202c; outline:none;"/>
          </div>
        </div>
        <div class="f-field" style="margin-bottom:14px;">
          <label>Penerangan Ringkas</label>
          <input type="text" name="short_desc" placeholder="Ringkasan ringkas tentang apa yang diliputi oleh topik ini" style="width:100%; padding:9px 12px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; color:#1a202c; outline:none;"/>
        </div>
        <button type="submit" class="btn-blue"><i class="fas fa-plus"></i> Cipta Topik</button>
      </form>
    </div>

    <!-- Uploaded Notes -->
    <div class="form-card" style="padding:0;overflow:hidden;">
      <div style="padding:14px 16px;border-bottom:1px solid #edf2f7;display:flex;align-items:center;justify-content:space-between;background:#fafbfc;">
        <span style="font-size:13px;font-weight:700;color:#1a202c;"><i class="fas fa-file-pdf" style="color:#2563eb;"></i> Nota Dimuat Naik (<?= count($existingNotes) ?>)</span>
      </div>
      <?php if (empty($existingNotes)): ?>
      <div style="text-align:center;padding:32px;color:#a0aec0;font-size:13px;">Tiada nota dimuat naik lagi.</div>
      <?php else: ?>
      <?php foreach ($existingNotes as $n): ?>
      <div class="card-row">
        <div style="width:40px;height:40px;background:#eff6ff;color:#2563eb;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:18px;">
            <i class="fas fa-file-pdf"></i>
        </div>
        <div style="flex:1;">
            <div style="font-weight:700;color:#1a202c;"><?= htmlspecialchars($n['name']) ?></div>
            <div style="font-size:11.5px;color:#718096;margin-top:2px;">Sem <?= $n['sem'] ?> &middot; Topik <?= $n['topik'] ?> &middot; <?= $n['size'] ?></div>
        </div>
        <form method="POST" style="display:inline;" onsubmit="return confirm('Padam nota ini?')">
          <input type="hidden" name="action" value="delete_note"/>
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
