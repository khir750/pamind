<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor'); exit;
}
$iid = (int)$_SESSION['user_id'];
$msg = ''; $err = '';

// -- CREATE / UPDATE / DELETE question ------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create' || $action === 'edit') {
        $qid     = (int)($_POST['qid'] ?? 0);
        $sem     = (int)($_POST['semester']    ?? 1);
        $sectype = $_POST['section_type']       ?? 'A';
        $qnum    = (int)($_POST['qnum']        ?? 1);
        $qtext   = trim($_POST['qtext']        ?? '');
        $optA    = trim($_POST['optA']         ?? '');
        $optB    = trim($_POST['optB']         ?? '');
        $optC    = trim($_POST['optC']         ?? '');
        $optD    = trim($_POST['optD']         ?? '');
        $correct = strtoupper($_POST['correct']?? '');
        $sample  = trim($_POST['sample']       ?? '');

        if ($qtext === '') { $err = 'Question text is required.'; }
        elseif ($sectype === 'A' && ($optA === '' || $correct === '')) {
            $err = 'Section A requires all options and a correct answer.';
        } else {
            if ($action === 'create') {
                $st = $conn->prepare("INSERT INTO question (Semester,SectionType,QuestionNum,QuestionText,OptionA,OptionB,OptionC,OptionD,CorrectAnswer,SampleAnswer) VALUES (?,?,?,?,?,?,?,?,?,?)");
                $st->bind_param("isisssssss", $sem, $sectype, $qnum, $qtext, $optA, $optB, $optC, $optD, $correct, $sample);
            } else {
                $st = $conn->prepare("UPDATE question SET Semester=?,SectionType=?,QuestionNum=?,QuestionText=?,OptionA=?,OptionB=?,OptionC=?,OptionD=?,CorrectAnswer=?,SampleAnswer=? WHERE QuestionID=?");
                $st->bind_param("isisssssss i", $sem, $sectype, $qnum, $qtext, $optA, $optB, $optC, $optD, $correct, $sample, $qid);
            }
            $st->execute() ? $msg = ($action==='create' ? 'Question added!' : 'Question updated!') : $err = $conn->error;
        }
    }

    elseif ($action === 'delete') {
        $qid = (int)$_POST['qid'];
        $st  = $conn->prepare("DELETE FROM question WHERE QuestionID=?");
        $st->bind_param("i", $qid);
        $st->execute() ? $msg = 'Question deleted.' : $err = $conn->error;
    }

    header('Location: questions.php?' . ($msg ? 'msg='.urlencode($msg) : 'err='.urlencode($err)));
    exit;
}

$msg = htmlspecialchars($_GET['msg'] ?? '');
$err = htmlspecialchars($_GET['err'] ?? '');

// -- Filters ---------------------------------------------
$filterSec = strtoupper($_GET['sec'] ?? '');
$editId    = (int)($_GET['edit'] ?? 0);
$editQ     = null;

if ($editId) {
    $st = $conn->prepare("SELECT * FROM question WHERE QuestionID=?");
    $st->bind_param("i", $editId);
    $st->execute();
    $editQ = $st->get_result()->fetch_assoc();
}

// -- Load questions ---------------------------------------
$questions = [];
$where = "1=1";
$params = []; $types = "";
if ($filterSec) { $where .= " AND SectionType=?"; $params[] = $filterSec; $types .= "s"; }

$sql = "SELECT * FROM question WHERE $where ORDER BY Semester, SectionType, QuestionNum";
if ($types) {
    $st = $conn->prepare($sql);
    $st->bind_param($types, ...$params);
    $st->execute();
    $res = $st->get_result();
} else {
    $res = $conn->query($sql);
}
if ($res) while ($r = $res->fetch_assoc()) $questions[] = $r;

// Layout
$role='instructor'; $pageName='Soalan'; $pageTitle='Urus Soalan Kuiz';
$activeMenu='Latihan Soalan'; $accentColor='#2b6cb0';
$accentGrad='linear-gradient(135deg,#2c5282,#2b6cb0)';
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
.q-form-card { background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:22px; margin-bottom:18px; }
.q-form-card h3 { font-size:14px; font-weight:700; color:#1a202c; margin-bottom:16px; padding-bottom:10px; border-bottom:1px solid #edf2f7; }
.f-field { margin-bottom:13px; }
.f-field label { display:block; font-size:11.5px; font-weight:700; color:#4a5568; text-transform:uppercase; letter-spacing:.4px; margin-bottom:6px; }
.f-field input, .f-field textarea, .f-field select { width:100%; padding:9px 12px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; color:#1a202c; outline:none; transition:.15s; }
.f-field input:focus, .f-field textarea:focus, .f-field select:focus { border-color:#2b6cb0; box-shadow:0 0 0 3px rgba(43,108,176,.08); }
.f-field textarea { resize:vertical; min-height:90px; }
.btn-blue { background:linear-gradient(135deg,#2c5282,#2b6cb0); color:#fff; border:none; padding:10px 18px; border-radius:7px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; }
.btn-red  { background:#e53e3e; color:#fff; border:none; padding:6px 11px; border-radius:6px; font-size:12px; font-weight:700; cursor:pointer; }
.btn-outline { background:#fff; color:#2b6cb0; border:1.5px solid #bee3f8; padding:6px 11px; border-radius:6px; font-size:12px; font-weight:700; text-decoration:none; }
.sec-tab { display:inline-flex; align-items:center; gap:6px; padding:7px 14px; border-radius:7px; font-size:12.5px; font-weight:700; text-decoration:none; border:1.5px solid #e2e8f0; color:#718096; margin-right:6px; }
.sec-tab.active-a { border-color:#2b6cb0; background:#ebf8ff; color:#2b6cb0; }
.sec-tab.active-b { border-color:#b7791f; background:#fffbeb; color:#b7791f; }
.sec-tab.active-c { border-color:#6b46c1; background:#faf5ff; color:#6b46c1; }
.q-row { padding:12px 16px; border-bottom:1px solid #edf2f7; display:flex; align-items:flex-start; gap:12px; }
.q-row:hover { background:#f7fafc; }
.sec-badge { font-size:10px; font-weight:800; padding:2px 7px; border-radius:4px; text-transform:uppercase; flex-shrink:0; }
.sec-a { background:#ebf8ff; color:#2b6cb0; border:1px solid #bee3f8; }
.sec-b { background:#fffbeb; color:#b7791f; border:1px solid #fde68a; }
.sec-c { background:#faf5ff; color:#6b46c1; border:1px solid #e9d8fd; }
.alert-ok  { background:#eff6ff; border:1px solid #bfdbfe; color:#2563eb; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
.alert-err { background:#fff5f5; border:1px solid #fed7d7; color:#c53030; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
#section-fields-b, #section-fields-c { display:none; }
.opts-grid { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
</style>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= $err ?></div><?php endif; ?>

<!-- -- ADD / EDIT FORM -- -->
<div class="q-form-card">
  <h3><i class="fas fa-<?= $editQ ? 'pen':'plus' ?>" style="color:#2b6cb0;"></i>
    <?= $editQ ? 'Sunting Soalan #'.$editQ['QuestionID'] : 'Tambah Soalan Baharu' ?>
    <?php if ($editQ): ?><a href="questions.php" style="float:right;font-size:12px;color:#718096;font-weight:400;"><i class="fas fa-times"></i> Batal</a><?php endif; ?>
  </h3>

  <form method="POST" id="q-form">
    <input type="hidden" name="action" value="<?= $editQ ? 'edit' : 'create' ?>"/>
    <?php if ($editQ): ?><input type="hidden" name="qid" value="<?= $editQ['QuestionID'] ?>"/><?php endif; ?>

    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;">
      <div class="f-field">
        <label>Semester</label>
        <select name="semester">
          <option value="1" <?= ($editQ['Semester']??1)==1?'selected':'' ?>>Semester 1</option>
        </select>
      </div>
      <div class="f-field">
        <label>Jenis Bahagian *</label>
        <select name="section_type" id="sec-select" onchange="toggleSection(this.value)">
          <option value="A" <?= ($editQ['SectionType']??'A')==='A'?'selected':'' ?>>A - Aneka Pilihan</option>
          <option value="B" <?= ($editQ['SectionType']??'')==='B'?'selected':'' ?>>B - Jawapan Ringkas</option>
          <option value="C" <?= ($editQ['SectionType']??'')==='C'?'selected':'' ?>>C - Esei</option>
        </select>
      </div>
      <div class="f-field">
        <label>No. Soalan</label>
        <input type="number" name="qnum" value="<?= $editQ['QuestionNum'] ?? '' ?>" placeholder="cth. 1" min="1"/>
      </div>
    </div>

    <div class="f-field">
      <label>Teks Soalan *</label>
      <textarea name="qtext" required><?= htmlspecialchars($editQ['QuestionText'] ?? '') ?></textarea>
    </div>

    <!-- Section A fields -->
    <div id="section-fields-a">
      <div class="opts-grid">
        <div class="f-field">
          <label>Pilihan A *</label>
          <input type="text" name="optA" value="<?= htmlspecialchars($editQ['OptionA'] ?? '') ?>"/>
        </div>
        <div class="f-field">
          <label>Pilihan B *</label>
          <input type="text" name="optB" value="<?= htmlspecialchars($editQ['OptionB'] ?? '') ?>"/>
        </div>
        <div class="f-field">
          <label>Pilihan C *</label>
          <input type="text" name="optC" value="<?= htmlspecialchars($editQ['OptionC'] ?? '') ?>"/>
        </div>
        <div class="f-field">
          <label>Pilihan D *</label>
          <input type="text" name="optD" value="<?= htmlspecialchars($editQ['OptionD'] ?? '') ?>"/>
        </div>
      </div>
      <div class="f-field">
        <label>Jawapan Betul *</label>
        <select name="correct">
          <?php foreach (['A','B','C','D'] as $o): ?>
          <option value="<?= $o ?>" <?= ($editQ['CorrectAnswer']??'A')===$o?'selected':'' ?>><?= $o ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <!-- Section B / C -->
    <div id="section-fields-b">
      <div class="f-field">
        <label>Model / Contoh Jawapan</label>
        <textarea name="sample" style="min-height:120px;"><?= htmlspecialchars($editQ['SampleAnswer'] ?? '') ?></textarea>
      </div>
    </div>
    <div id="section-fields-c" style="display:none;">
      <!-- shares same textarea name - handled by show/hide -->
    </div>

    <button type="submit" class="btn-blue">
      <i class="fas fa-<?= $editQ ? 'save':'plus' ?>"></i>
      <?= $editQ ? 'Kemaskini Soalan' : 'Tambah Soalan' ?>
    </button>
  </form>
</div>

<!-- -- FILTER TABS -- -->
<div style="margin-bottom:14px;">
  <a href="questions.php" class="sec-tab <?= $filterSec===''?'active-a':'' ?>">Semua (<?= count($questions) ?>)</a>
  <a href="questions.php?sec=A" class="sec-tab <?= $filterSec==='A'?'active-a':'' ?>">Bahagian A - MCQ</a>
  <a href="questions.php?sec=B" class="sec-tab <?= $filterSec==='B'?'active-b':'' ?>">Bahagian B - Jawapan Ringkas</a>
  <a href="questions.php?sec=C" class="sec-tab <?= $filterSec==='C'?'active-c':'' ?>">Bahagian C - Esei</a>
</div>

<!-- -- QUESTION LIST -- -->
<div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
  <?php if (empty($questions)): ?>
  <div style="text-align:center;padding:40px;color:#a0aec0;">
    <i class="fas fa-inbox" style="font-size:32px;opacity:.3;display:block;margin-bottom:10px;"></i>
    Belum ada soalan. Tambah soalan di atas!
  </div>
  <?php else: ?>
  <?php foreach ($questions as $i => $q): ?>
  <div class="q-row">
    <span class="sec-badge sec-<?= strtolower($q['SectionType']) ?>"><?= $q['SectionType'] ?></span>
    <div style="flex:1;">
      <div style="font-size:13.5px;font-weight:600;color:#1a202c;margin-bottom:3px;">
        S<?= $q['QuestionNum'] ?>. <?= htmlspecialchars(substr($q['QuestionText'],0,100)) ?><?= strlen($q['QuestionText'])>100?'â€¦':'' ?>
      </div>
      <?php if ($q['SectionType']==='A'): ?>
      <div style="font-size:11.5px;color:#a0aec0;">
        A: <?= htmlspecialchars(substr($q['OptionA']??'',0,30)) ?> &nbsp;|&nbsp;
        Betul: <strong style="color:#2563eb;"><?= $q['CorrectAnswer'] ?></strong>
      </div>
      <?php endif; ?>
    </div>
    <a href="questions.php?edit=<?= $q['QuestionID'] ?>&sec=<?= $filterSec ?>" class="btn-outline" style="margin-right:6px;">
      <i class="fas fa-pen"></i> Sunting
    </a>
    <form method="POST" style="display:inline;" onsubmit="return confirm('Padam soalan ini?')">
      <input type="hidden" name="action" value="delete"/>
      <input type="hidden" name="qid" value="<?= $q['QuestionID'] ?>"/>
      <button type="submit" class="btn-red"><i class="fas fa-trash"></i></button>
    </form>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<script>
function toggleSection(val) {
  document.getElementById('section-fields-a').style.display = (val==='A') ? 'block' : 'none';
  document.getElementById('section-fields-b').style.display = (val==='B'||val==='C') ? 'block' : 'none';
}
// Init on load
toggleSection(document.getElementById('sec-select').value);
</script>
<?php include '../includes/layout_bottom.php'; ?>



