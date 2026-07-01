<?php
session_start();
require_once '../auth/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student');
    exit;
}

// -- Active semester tab ----------------------------------
$activeSem = intval($_GET['sem'] ?? 1);
if ($activeSem < 1 || $activeSem > 3) {
    $activeSem = 1;
}

// -- Fetch topics for active semester from database --------
$topics = [];
$stmt = $conn->prepare("SELECT * FROM topic_content WHERE semester = ? ORDER BY topic_num ASC");
$stmt->bind_param("i", $activeSem);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $num = $row['topic_num'];
    $icons = ['fas fa-shield-halved', 'fas fa-handshake', 'fas fa-scale-balanced', 'fas fa-landmark', 'fas fa-flag', 'fas fa-globe', 'fas fa-book-open', 'fas fa-users', 'fas fa-leaf', 'fas fa-microscope'];
    $colors = ['linear-gradient(135deg,#553c9a,#6b46c1)', 'linear-gradient(135deg,#92400e,#b7791f)', 'linear-gradient(135deg,#065666,#0987a0)', 'linear-gradient(135deg,#9b2c2c,#c53030)', 'linear-gradient(135deg,#14532d,#16a34a)', 'linear-gradient(135deg,#2563eb,#1d4ed8)', 'linear-gradient(135deg,#0ea5e9,#0284c7)'];
    $bg = ['#f5f3ff', '#fffbeb', '#f0f9ff', '#fff5f5', '#f0fdf4', '#eff6ff', '#f0f9ff'];
    $border = ['#e9d8fd', '#fde68a', '#bae6fd', '#fed7d7', '#bbf7d0', '#bfdbfe', '#bae6fd'];
    $accent = ['#6b46c1', '#b7791f', '#0987a0', '#c53030', '#16a34a', '#1d4ed8', '#0ea5e9'];
    
    $idx = ($num - 1) % count($colors);
    
    $topics[$num] = [
        'title'              => $row['title'],
        'desc'               => $row['short_desc'] ?: '',
        'icon'               => $icons[($num - 1) % count($icons)],
        'color'              => $colors[$idx],
        'bg'                 => $bg[$idx],
        'border'             => $border[$idx],
        'accent'             => $accent[$idx],
        'learning_objectives'=> json_decode($row['learning_objectives'], true) ?: [],
        'key_points'         => json_decode($row['key_points'], true) ?: [],
        'files'              => [],
    ];
}
$stmt->close();

// -- Scan for actual PDFs in each topic folder ------------
$notesBase = __DIR__ . '/notes/sem' . $activeSem . '/';
foreach ($topics as $num => &$topic) {
    $folder = $notesBase . 'topik' . $num . '/';
    if (is_dir($folder)) {
        $pdfs = glob($folder . '*.pdf');
        foreach ($pdfs as $pdf) {
            $topic['files'][] = [
                'name' => basename($pdf),
                'path' => 'notes/sem' . $activeSem . '/topik' . $num . '/' . basename($pdf),
                'size' => round(filesize($pdf) / 1024, 1) . ' KB',
            ];
        }
    }
}
unset($topic);

// -- Layout config ----------------------------------------
$role       = 'student';
$pageName   = 'Nota Rujukan';
$pageTitle  = 'Nota Rujukan';
$activeMenu = 'Nota Rujukan';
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
/* -- Notes page styles ---------------------------------- */
.notes-hero {
  background: linear-gradient(135deg,#1e3a8a,#2563eb);
  border-radius: 16px;
  padding: 28px 32px;
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 24px;
  gap: 16px;
  flex-wrap: wrap;
}
.notes-hero h2 { font-size: 22px; font-weight: 800; margin-bottom: 5px; }
.notes-hero p  { font-size: 13.5px; opacity: .85; }
.hero-icon-wrap {
  width: 60px; height: 60px; border-radius: 14px;
  background: rgba(255,255,255,.15);
  display: flex; align-items: center; justify-content: center;
  font-size: 26px;
}

/* Semester tabs */
.sem-tabs {
  display: flex; gap: 10px; margin-bottom: 24px; flex-wrap: wrap;
}
.sem-tab {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 10px 22px; border-radius: 10px;
  font-size: 13px; font-weight: 700;
  text-decoration: none; transition: .2s;
  border: 2px solid #e2e8f0;
  background: #fff; color: #718096;
  position: relative;
}
.sem-tab:hover { border-color: #2563eb; color: #2563eb; background: #eff6ff; }
.sem-tab.active { background: linear-gradient(135deg,#1e3a8a,#2563eb); color: #fff; border-color: transparent; }
.sem-tab .soon-badge {
  font-size: 9px; font-weight: 800; text-transform: uppercase;
  background: #fed7aa; color: #c2410c;
  padding: 2px 7px; border-radius: 8px; letter-spacing: .4px;
}
.sem-tab.active .soon-badge { background: rgba(255,255,255,.25); color: #fff; }

/* Topic PDF card */
.topic-card {
  background: #fff;
  border: 1.5px solid #e2e8f0;
  border-radius: 14px;
  margin-bottom: 18px;
  overflow: hidden;
  transition: box-shadow .2s;
}
.topic-card:hover { box-shadow: 0 4px 20px rgba(0,0,0,.08); }

.topic-header {
  display: flex; align-items: center; gap: 14px;
  padding: 18px 22px;
  cursor: pointer;
  user-select: none;
}
.topic-icon {
  width: 46px; height: 46px; border-radius: 11px;
  display: flex; align-items: center; justify-content: center;
  font-size: 19px; color: #fff; flex-shrink: 0;
  box-shadow: 0 2px 8px rgba(0,0,0,.18);
}
.topic-info { flex: 1; }
.topic-num  { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; color: #a0aec0; margin-bottom: 2px; }
.topic-name { font-size: 14.5px; font-weight: 800; color: #1a202c; }
.topic-desc { font-size: 12px; color: #718096; margin-top: 2px; }
.topic-chevron { font-size: 13px; color: #a0aec0; transition: transform .2s; }
.topic-card.open .topic-chevron { transform: rotate(180deg); }

.topic-body {
  display: none;
  padding: 0 22px 20px;
  border-top: 1px solid #f0f4f8;
}
.topic-card.open .topic-body { display: block; }

/* PDF item */
.pdf-item {
  display: flex; align-items: center; gap: 14px;
  padding: 14px 16px; border-radius: 10px;
  border: 1.5px solid #e2e8f0;
  margin-top: 12px;
  background: #fafafa;
  transition: .15s;
}
.pdf-item:hover { border-color: #e53e3e; background: #fff5f5; }
.pdf-icon-wrap {
  width: 44px; height: 44px; border-radius: 9px;
  background: linear-gradient(135deg,#e53e3e,#c53030);
  display: flex; align-items: center; justify-content: center;
  font-size: 20px; color: #fff; flex-shrink: 0;
}
.pdf-name { font-size: 13.5px; font-weight: 700; color: #1a202c; margin-bottom: 2px; }
.pdf-size { font-size: 11px; color: #a0aec0; }
.pdf-dl-btn {
  margin-left: auto;
  display: inline-flex; align-items: center; gap: 6px;
  padding: 8px 16px; border-radius: 7px;
  background: linear-gradient(135deg,#e53e3e,#c53030);
  color: #fff; font-size: 12px; font-weight: 700;
  text-decoration: none; transition: .15s; flex-shrink: 0;
}
.pdf-dl-btn:hover { opacity: .87; }

/* Empty / placeholder state */
.pdf-empty {
  display: flex; align-items: center; gap: 14px;
  padding: 20px 16px; border-radius: 10px;
  border: 2px dashed #e2e8f0; margin-top: 12px;
  background: #fafafa; color: #a0aec0;
}
.pdf-empty i { font-size: 28px; opacity: .4; flex-shrink: 0; }
.pdf-empty-label { font-size: 13px; font-weight: 600; color: #cbd5e0; }
.pdf-empty-sub   { font-size: 11.5px; color: #e2e8f0; margin-top: 2px; }

/* Coming soon semester panel */
.coming-panel {
  text-align: center; padding: 60px 24px;
  border-radius: 16px; border: 2px dashed #e2e8f0;
  background: #fafafa;
}
.coming-panel .cp-icon { font-size: 56px; margin-bottom: 16px; }
.coming-panel h3 { font-size: 18px; font-weight: 800; color: #1a202c; margin-bottom: 8px; }
.coming-panel p  { font-size: 13.5px; color: #718096; max-width: 420px; margin: 0 auto 20px; line-height: 1.65; }
.coming-tags { display: flex; justify-content: center; gap: 8px; flex-wrap: wrap; margin-bottom: 20px; }
.ctag {
  font-size: 11px; font-weight: 600; padding: 4px 13px;
  border-radius: 20px;
}

/* Modal Styles */
.modal-overlay {
  position: fixed; top: 0; left: 0; width: 100%; height: 100%;
  background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px);
  z-index: 9999; display: flex; align-items: center; justify-content: center;
  opacity: 0; pointer-events: none; transition: opacity 0.3s ease;
}
.modal-overlay.active { opacity: 1; pointer-events: auto; }

.topic-modal {
  background: #fff; width: 90%; max-width: 600px;
  border-radius: 20px; box-shadow: 0 20px 40px rgba(0,0,0,0.2);
  transform: translateY(40px); transition: transform 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
  max-height: 90vh; display: flex; flex-direction: column; overflow: hidden;
}
.modal-overlay.active .topic-modal { transform: translateY(0); }

.tm-header {
  padding: 24px 28px; border-bottom: 1px solid #edf2f7; position: relative;
  background: linear-gradient(to right, #f8fafc, #fff);
}
.tm-close {
  position: absolute; top: 20px; right: 24px;
  width: 32px; height: 32px; border-radius: 50%;
  background: #f1f5f9; color: #64748b;
  display: flex; align-items: center; justify-content: center;
  cursor: pointer; transition: 0.2s; font-size: 14px;
}
.tm-close:hover { background: #e2e8f0; color: #0f172a; }

.tm-title { font-size: 20px; font-weight: 800; color: #1e293b; margin-bottom: 6px; padding-right: 30px;}
.tm-desc { font-size: 13px; color: #64748b; line-height: 1.5; }

.tm-body { padding: 24px 28px; overflow-y: auto; flex: 1; }
.tm-section { margin-bottom: 24px; }
.tm-section h4 { font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: #94a3b8; margin-bottom: 12px; display: flex; align-items: center; gap: 8px;}

.tm-list { list-style: none; padding: 0; margin: 0; }
.tm-list li {
  position: relative; padding-left: 20px; font-size: 13.5px; color: #334155; margin-bottom: 8px; line-height: 1.5;
}
.tm-list li::before {
  content: ''; position: absolute; left: 0; top: 7px;
  width: 6px; height: 6px; border-radius: 50%; background: #3b82f6;
}

.tm-footer {
  padding: 20px 28px; border-top: 1px solid #edf2f7; background: #f8fafc;
  display: flex; justify-content: flex-end; gap: 12px;
}
.btn-outline {
  padding: 10px 20px; border-radius: 10px; font-size: 13.5px; font-weight: 700;
  color: #3b82f6; border: 2px solid #bfdbfe; background: #fff;
  cursor: pointer; transition: 0.2s; text-decoration: none; display: inline-flex; align-items: center; gap: 6px;
}
.btn-outline:hover { background: #eff6ff; }
.btn-primary {
  padding: 10px 24px; border-radius: 10px; font-size: 13.5px; font-weight: 700;
  color: #fff; background: linear-gradient(135deg, #2563eb, #1d4ed8); border: none;
  cursor: pointer; transition: 0.2s; box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3); text-decoration: none; display: inline-flex; align-items: center; gap: 6px;
}
.btn-primary:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(37, 99, 235, 0.4); }

@media (max-width: 700px) {
  .notes-hero { flex-direction: column; }
  .sem-tabs { flex-direction: column; }
  .topic-modal { width: 95%; max-height: 95vh; }
}
</style>

<!-- Hero -->
<div class="notes-hero">
  <div>
    <h2>Nota Rujukan</h2>
    <p>Nota Pengajian Am STPM &mdash; rujukan, nota ringkas &amp; bahan bacaan PDF</p>
  </div>
  <div class="hero-icon-wrap"><i class="fas fa-file-pdf"></i></div>
</div>

<!-- Semester tabs -->
<div class="sem-tabs">
  <a href="notes.php?sem=1" class="sem-tab <?= $activeSem===1 ? 'active' : '' ?>">
    <i class="fas fa-book-open"></i> Semester 1
    <span style="font-size:10px;font-weight:600;opacity:.75;">(Kertas 1)</span>
  </a>
  <a href="notes.php?sem=2" class="sem-tab <?= $activeSem===2 ? 'active' : '' ?>">
    <i class="fas fa-book"></i> Semester 2
    <span style="font-size:10px;font-weight:600;opacity:.75;">(Kertas 2)</span>
  </a>
  <a href="notes.php?sem=3" class="sem-tab <?= $activeSem===3 ? 'active' : '' ?>">
    <i class="fas fa-book"></i> Semester 3
    <span style="font-size:10px;font-weight:600;opacity:.75;">(Kertas 3)</span>
  </a>
</div>

<?php if (empty($topics)): ?>
<div class="coming-panel">
  <div class="cp-icon">📚</div>
  <h3>Bahan Belum Tersedia</h3>
  <p>Tiada topik didaftarkan untuk Semester <?= $activeSem ?> lagi. Sila semak semula kemudian.</p>
</div>
<?php else: ?>
<div style="font-size:12.5px;color:#718096;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
  <i class="fas fa-info-circle" style="color:#2563eb;"></i>
  Klik pada setiap topik untuk melihat nota PDF yang tersedia. Nota baru akan ditambah dari semasa ke semasa.
</div>

<?php foreach ($topics as $num => $topic):
  $hasFiles = !empty($topic['files']);
  $fileCount = count($topic['files']);
?>
<div class="topic-card" id="topic-card-<?= $num ?>">
  <div class="topic-header" onclick="toggleTopic(<?= $num ?>)">
    <div class="topic-icon" style="background:<?= $topic['color'] ?>;"><i class="<?= $topic['icon'] ?>"></i></div>
    <div class="topic-info">
      <div class="topic-num">Topik <?= $num ?> &nbsp;&bull;&nbsp;
        <?php if ($hasFiles): ?>
          <span style="color:#16a34a;font-weight:700;"><?= $fileCount ?> fail PDF</span>
        <?php else: ?>
          <span style="color:#f59e0b;font-weight:700;">Tiada nota PDF</span>
        <?php endif; ?>
      </div>
      <div class="topic-name"><?= htmlspecialchars($topic['title']) ?></div>
      <div class="topic-desc"><?= htmlspecialchars($topic['desc']) ?></div>
    </div>
    <i class="fas fa-chevron-down topic-chevron"></i>
  </div>

  <div class="topic-body" style="padding-top:16px;">
    <?php if (!empty($topic['learning_objectives'])): ?>
    <div class="tm-section" style="margin-bottom: 20px;">
      <h4 style="font-size: 11.5px; font-weight: 800; text-transform: uppercase; color: #64748b; margin-bottom: 10px; display: flex; align-items: center; gap: 8px;"><i class="fas fa-bullseye" style="color:#3b82f6;"></i> Objektif Pembelajaran</h4>
      <ul class="tm-list">
        <?php foreach ($topic['learning_objectives'] as $lo): ?>
        <li style="position: relative; padding-left: 20px; font-size: 13.5px; color: #334155; margin-bottom: 8px; line-height: 1.5;"><?= htmlspecialchars($lo) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <?php if (!empty($topic['key_points'])): ?>
    <div class="tm-section" style="margin-bottom: 20px;">
      <h4 style="font-size: 11.5px; font-weight: 800; text-transform: uppercase; color: #64748b; margin-bottom: 10px; display: flex; align-items: center; gap: 8px;"><i class="fas fa-key" style="color:#f59e0b;"></i> Poin Utama Yang Disentuh</h4>
      <ul class="tm-list">
        <?php foreach ($topic['key_points'] as $kp): ?>
        <li style="position: relative; padding-left: 20px; font-size: 13.5px; color: #334155; margin-bottom: 8px; line-height: 1.5;"><?= htmlspecialchars($kp) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <div class="tm-section" style="margin-bottom:16px;">
      <h4 style="font-size: 11.5px; font-weight: 800; text-transform: uppercase; color: #64748b; margin-bottom: 10px; display: flex; align-items: center; gap: 8px;"><i class="fas fa-file-pdf" style="color:#ef4444;"></i> Nota PDF</h4>
      <?php if ($hasFiles): ?>
        <?php foreach ($topic['files'] as $f): ?>
        <div class="pdf-item">
          <div class="pdf-icon-wrap"><i class="fas fa-file-pdf"></i></div>
          <div>
            <div class="pdf-name"><?= htmlspecialchars(pathinfo($f['name'], PATHINFO_FILENAME)) ?></div>
            <div class="pdf-size"><?= $f['size'] ?> &nbsp;&bull;&nbsp; PDF</div>
          </div>
          <a href="<?= htmlspecialchars($f['path']) ?>" target="_blank" class="pdf-dl-btn">
            <i class="fas fa-download"></i> Muat Turun
          </a>
        </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div style="font-size:13px; color:#94a3b8; font-style:italic; padding:10px 0;">Tiada nota PDF untuk topik ini.</div>
      <?php endif; ?>
    </div>

    <div style="display:flex; justify-content:flex-end; margin-top:14px; padding-top:12px; border-top:1px solid #edf2f7;">
      <a href="topic_detail.php?sem=<?= $activeSem ?>&topic=<?= $num ?>" class="btn-primary">
        Baca Topik <i class="fas fa-arrow-right"></i>
      </a>
    </div>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<script>
function toggleTopic(num) {
  const card = document.getElementById('topic-card-' + num);
  card.classList.toggle('open');
}
</script>

<?php include '../includes/layout_bottom.php'; ?>
