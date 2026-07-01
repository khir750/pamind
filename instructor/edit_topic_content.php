<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor'); exit;
}

$sem = isset($_GET['sem']) ? (int)$_GET['sem'] : 1;
$topik = isset($_GET['topik']) ? (int)$_GET['topik'] : 1;
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $short_desc = trim($_POST['short_desc'] ?? '');
    $introduction = trim($_POST['introduction'] ?? '');
    $summary = trim($_POST['summary'] ?? '');
    
    // Filter arrays to remove empty ones
    $raw_obj = $_POST['learning_objectives'] ?? [];
    $learning_objectives = array_values(array_filter($raw_obj, function($v) { return trim($v) !== ''; }));
    
    $raw_kp = $_POST['key_points'] ?? [];
    $key_points = array_values(array_filter($raw_kp, function($v) { return trim($v) !== ''; }));
    
    $example_questions = [];
    if (isset($_POST['q_question']) && is_array($_POST['q_question'])) {
        foreach ($_POST['q_question'] as $idx => $q) {
            $ans = $_POST['q_answer'][$idx] ?? '';
            if (trim($q) !== '') {
                $example_questions[] = ['question' => trim($q), 'answer' => trim($ans)];
            }
        }
    }
    
    $lo_json = json_encode($learning_objectives);
    $kp_json = json_encode($key_points);
    $eq_json = json_encode($example_questions);
    
    $stmt = $conn->prepare("INSERT INTO topic_content (semester, topic_num, title, short_desc, learning_objectives, key_points, introduction, example_questions, summary) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE title=VALUES(title), short_desc=VALUES(short_desc), learning_objectives=VALUES(learning_objectives), key_points=VALUES(key_points), introduction=VALUES(introduction), example_questions=VALUES(example_questions), summary=VALUES(summary)");
    $stmt->bind_param("iisssssss", $sem, $topik, $title, $short_desc, $lo_json, $kp_json, $introduction, $eq_json, $summary);
    if ($stmt->execute()) {
        $msg = "Kandungan topik berjaya disimpan.";
    } else {
        $err = "Ralat menyimpan kandungan topik: " . $conn->error;
    }
}

$stmt = $conn->prepare("SELECT * FROM topic_content WHERE semester = ? AND topic_num = ?");
$stmt->bind_param("ii", $sem, $topik);
$stmt->execute();
$res = $stmt->get_result();
$topic_data = $res->fetch_assoc();

$title = $topic_data['title'] ?? '';
$short_desc = $topic_data['short_desc'] ?? '';
$introduction = $topic_data['introduction'] ?? '';
$summary = $topic_data['summary'] ?? '';
$learning_objectives = isset($topic_data['learning_objectives']) ? json_decode($topic_data['learning_objectives'], true) : [];
$key_points = isset($topic_data['key_points']) ? json_decode($topic_data['key_points'], true) : [];
$example_questions = isset($topic_data['example_questions']) ? json_decode($topic_data['example_questions'], true) : [];

if (empty($learning_objectives)) $learning_objectives = [''];
if (empty($key_points)) $key_points = [''];
if (empty($example_questions)) $example_questions = [['question' => '', 'answer' => '']];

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
.form-card { background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:22px; margin-bottom:20px; }
.form-card h3 { font-size:14.5px; font-weight:800; color:#1a202c; margin-bottom:16px; padding-bottom:12px; border-bottom:1px solid #edf2f7; display:flex; align-items:center; gap:8px;}
.f-field { margin-bottom:16px; }
.f-field label { display:block; font-size:11.5px; font-weight:700; color:#4a5568; text-transform:uppercase; letter-spacing:.4px; margin-bottom:6px; }
.f-field input, .f-field textarea { width:100%; padding:10px 14px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; color:#1a202c; outline:none; transition:.15s; }
.f-field input:focus, .f-field textarea:focus { border-color:#2563eb; }
.f-field textarea { min-height: 120px; resize: vertical; }
.btn-blue { background:linear-gradient(135deg,#1e3a8a,#2563eb); color:#fff; border:none; padding:10px 20px; border-radius:7px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; text-decoration:none; display:inline-flex; align-items:center; gap:6px;}
.btn-gray { background:#edf2f7; color:#4a5568; border:none; padding:10px 20px; border-radius:7px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; text-decoration:none; display:inline-flex; align-items:center; gap:6px; transition:.15s;}
.btn-gray:hover { background:#e2e8f0; }
.btn-outline { background:#fff; color:#2563eb; border:1.5px solid #bfdbfe; padding:8px 16px; border-radius:7px; font-family:inherit; font-size:12.5px; font-weight:700; cursor:pointer; transition:.15s;}
.btn-outline:hover { background:#eff6ff; }
.btn-red-icon { background:#fff5f5; color:#c53030; border:1px solid #fed7d7; padding:8px; border-radius:7px; cursor:pointer; transition:.15s; }
.btn-red-icon:hover { background:#fed7d7; }
.dynamic-list { margin-bottom: 20px; border: 1px solid #edf2f7; padding: 16px; border-radius: 8px; background: #fafbfc;}
.dynamic-item { display:flex; gap:10px; margin-bottom:10px; align-items:flex-start; }
.dynamic-item .f-field { margin-bottom: 0; flex:1; }
.alert-ok  { background:#eff6ff; border:1px solid #bfdbfe; color:#2563eb; padding:12px 16px; border-radius:8px; font-size:13.5px; margin-bottom:16px; font-weight:600;}
.alert-err { background:#fff5f5; border:1px solid #fed7d7; color:#c53030; padding:12px 16px; border-radius:8px; font-size:13.5px; margin-bottom:16px; font-weight:600;}
.top-bar { display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; }
.pdf-link { font-size: 13px; color: #2563eb; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
.pdf-link:hover { text-decoration: underline; }
</style>

<div class="top-bar">
    <div>
        <h2 style="font-size:22px; font-weight:800; color:#1a202c;">Sunting Kandungan Topik</h2>
        <div style="font-size:13.5px; color:#718096; margin-top:4px;">Semester <?= $sem ?> &bull; Topik <?= $topik ?></div>
    </div>
    <div style="display:flex; gap:10px; align-items:center;">
        <a href="notes.php" class="pdf-link"><i class="fas fa-file-pdf"></i> Pergi ke Pengurus Nota untuk PDF</a>
        <a href="notes.php" class="btn-gray"><i class="fas fa-arrow-left"></i> Kembali</a>
    </div>
</div>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= $err ?></div><?php endif; ?>

<form method="POST">
    <!-- Basic Info -->
    <div class="form-card">
        <h3><i class="fas fa-info-circle" style="color:#2563eb;"></i> Maklumat Asas</h3>
        <div class="f-field">
            <label>Tajuk Topik</label>
            <input type="text" name="title" value="<?= htmlspecialchars($title) ?>" required placeholder="cth. Malaysia Negara Berdaulat">
        </div>
        <div class="f-field">
            <label>Penerangan Ringkas (Pratonton)</label>
            <input type="text" name="short_desc" value="<?= htmlspecialchars($short_desc) ?>" placeholder="Ringkasan ringkas untuk kad topik">
        </div>
    </div>

    <!-- Structured Lists -->
    <div class="form-card">
        <h3><i class="fas fa-list-check" style="color:#2563eb;"></i> Objektif Pembelajaran & Isi Penting</h3>
        
        <label style="font-size:11.5px; font-weight:700; color:#4a5568; text-transform:uppercase; letter-spacing:.4px; margin-bottom:6px; display:block;">Objektif Pembelajaran</label>
        <div class="dynamic-list" id="lo-list">
            <?php foreach($learning_objectives as $idx => $lo): ?>
            <div class="dynamic-item">
                <div class="f-field"><input type="text" name="learning_objectives[]" value="<?= htmlspecialchars($lo) ?>" placeholder="Item objektif"></div>
                <button type="button" class="btn-red-icon" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>
            </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="btn-outline" onclick="addListItem('lo-list', 'learning_objectives[]', 'Item objektif')" style="margin-bottom:20px;"><i class="fas fa-plus"></i> Tambah Objektif</button>

        <label style="font-size:11.5px; font-weight:700; color:#4a5568; text-transform:uppercase; letter-spacing:.4px; margin-bottom:6px; display:block;">Isi Penting / Konsep Utama</label>
        <div class="dynamic-list" id="kp-list">
            <?php foreach($key_points as $idx => $kp): ?>
            <div class="dynamic-item">
                <div class="f-field"><input type="text" name="key_points[]" value="<?= htmlspecialchars($kp) ?>" placeholder="Isi penting"></div>
                <button type="button" class="btn-red-icon" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>
            </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="btn-outline" onclick="addListItem('kp-list', 'key_points[]', 'Isi penting')"><i class="fas fa-plus"></i> Tambah Isi Penting</button>
    </div>

    <!-- Detailed Content -->
    <div class="form-card">
        <h3><i class="fas fa-align-left" style="color:#2563eb;"></i> Penerangan Terperinci</h3>
        <div class="f-field">
            <label>Kandungan Pengenalan / Penerangan</label>
            <textarea name="introduction" placeholder="Tulis penerangan pelajaran utama di sini..."><?= htmlspecialchars($introduction) ?></textarea>
        </div>
        <div class="f-field">
            <label>Ringkasan / Kesimpulan</label>
            <textarea name="summary" placeholder="Ringkasan topik..." style="min-height:80px;"><?= htmlspecialchars($summary) ?></textarea>
        </div>
    </div>

    <!-- Example Questions -->
    <div class="form-card">
        <h3><i class="fas fa-question-circle" style="color:#2563eb;"></i> Contoh Soalan</h3>
        <div class="dynamic-list" id="eq-list">
            <?php foreach($example_questions as $idx => $eq): ?>
            <div class="dynamic-item" style="flex-direction:column; gap:8px; border-bottom:1px dashed #e2e8f0; padding-bottom:12px; margin-bottom:12px;">
                <div style="display:flex; width:100%; gap:10px;">
                    <div class="f-field" style="flex:1;">
                        <input type="text" name="q_question[]" value="<?= htmlspecialchars($eq['question'] ?? '') ?>" placeholder="Soalan">
                    </div>
                    <button type="button" class="btn-red-icon" onclick="this.parentElement.parentElement.remove()"><i class="fas fa-trash"></i></button>
                </div>
                <div class="f-field" style="width:100%;">
                    <textarea name="q_answer[]" placeholder="Contoh Jawapan / Penerangan" style="min-height:60px;"><?= htmlspecialchars($eq['answer'] ?? '') ?></textarea>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <button type="button" class="btn-outline" onclick="addQuestionItem()"><i class="fas fa-plus"></i> Tambah Contoh Soalan</button>
    </div>

    <div style="display:flex; gap:12px; margin-bottom:40px;">
        <button type="submit" class="btn-blue"><i class="fas fa-save"></i> Simpan Perubahan</button>
        <a href="notes.php" class="btn-gray">Batal</a>
    </div>
</form>

<script>
function addListItem(containerId, inputName, placeholder) {
    const container = document.getElementById(containerId);
    const div = document.createElement('div');
    div.className = 'dynamic-item';
    div.innerHTML = `
        <div class="f-field"><input type="text" name="${inputName}" placeholder="${placeholder}"></div>
        <button type="button" class="btn-red-icon" onclick="this.parentElement.remove()"><i class="fas fa-trash"></i></button>
    `;
    container.appendChild(div);
}

function addQuestionItem() {
    const container = document.getElementById('eq-list');
    const div = document.createElement('div');
    div.className = 'dynamic-item';
    div.style.cssText = 'flex-direction:column; gap:8px; border-bottom:1px dashed #e2e8f0; padding-bottom:12px; margin-bottom:12px;';
    div.innerHTML = `
        <div style="display:flex; width:100%; gap:10px;">
            <div class="f-field" style="flex:1;">
                <input type="text" name="q_question[]" placeholder="Soalan">
            </div>
            <button type="button" class="btn-red-icon" onclick="this.parentElement.parentElement.remove()"><i class="fas fa-trash"></i></button>
        </div>
        <div class="f-field" style="width:100%;">
            <textarea name="q_answer[]" placeholder="Contoh Jawapan / Penerangan" style="min-height:60px;"></textarea>
        </div>
    `;
    container.appendChild(div);
}
</script>

<?php include '../includes/layout_bottom.php'; ?>
