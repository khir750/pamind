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
        'files'              => [],
    ];
}
$stmt->close();

// -- Scan for actual videos in each topic folder ------------
$videoBase = __DIR__ . '/videos/sem' . $activeSem . '/';
foreach ($topics as $num => &$topic) {
    $folder = $videoBase . 'topik' . $num . '/';
    if (is_dir($folder)) {
        $videos = glob($folder . '*.{mp4,mkv,webm,avi}', GLOB_BRACE);
        if ($videos) {
            foreach ($videos as $vid) {
                $topic['files'][] = [
                    'name' => basename($vid),
                    'path' => 'videos/sem' . $activeSem . '/topik' . $num . '/' . basename($vid),
                    'size' => round(filesize($vid) / (1024*1024), 1) . ' MB',
                ];
            }
        }
    }
}
unset($topic);

// -- Layout config ----------------------------------------
$role       = 'student';
$pageName   = 'Video Rujukan';
$pageTitle  = 'Video Rujukan';
$activeMenu = 'Video';
$accentColor= '#0ea5e9';
$accentGrad = 'linear-gradient(135deg,#0369a1,#0ea5e9)';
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
    'Kemajuan' => [
        ['label'=>'Keputusan & Gred',       'icon'=>'fas fa-chart-bar',        'href'=>'grades.php'],
        ['label'=>'Ujian Pelajaran',  'icon'=>'fas fa-file-signature',   'href'=>'tests.php'],
        ['label'=>'Permainan',        'icon'=>'fas fa-gamepad',          'href'=>'games.php'],
    ],
];

include '../includes/layout_top.php';
?>

<style>
/* -- Video page styles ---------------------------------- */
.notes-hero {
  background: linear-gradient(135deg,#0369a1,#0ea5e9);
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
.sem-tab:hover { border-color: #0ea5e9; color: #0ea5e9; background: #f0f9ff; }
.sem-tab.active { background: linear-gradient(135deg,#0369a1,#0ea5e9); color: #fff; border-color: transparent; }
.sem-tab .soon-badge {
  font-size: 9px; font-weight: 800; text-transform: uppercase;
  background: #fed7aa; color: #c2410c;
  padding: 2px 7px; border-radius: 8px; letter-spacing: .4px;
}
.sem-tab.active .soon-badge { background: rgba(255,255,255,.25); color: #fff; }

/* Topic card */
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

/* Video item */
.pdf-item {
  display: flex; align-items: center; gap: 14px;
  padding: 14px 16px; border-radius: 10px;
  border: 1.5px solid #e2e8f0;
  margin-top: 12px;
  background: #fafafa;
  transition: .15s;
}
.pdf-item:hover { border-color: #38bdf8; background: #f0f9ff; }
.pdf-icon-wrap {
  width: 44px; height: 44px; border-radius: 9px;
  background: linear-gradient(135deg,#0284c7,#0ea5e9);
  display: flex; align-items: center; justify-content: center;
  font-size: 20px; color: #fff; flex-shrink: 0;
}
.pdf-name { font-size: 13.5px; font-weight: 700; color: #1a202c; margin-bottom: 2px; }
.pdf-size { font-size: 11px; color: #a0aec0; }
.pdf-dl-btn {
  margin-left: auto;
  display: inline-flex; align-items: center; gap: 6px;
  padding: 8px 16px; border-radius: 7px;
  background: linear-gradient(135deg,#0284c7,#0ea5e9);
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

@media (max-width: 700px) {
  .notes-hero { flex-direction: column; }
  .sem-tabs { flex-direction: column; }
}
</style>

<!-- Hero -->
<div class="notes-hero">
  <div>
    <h2>Video Rujukan</h2>
    <p>Video Pengajian Am STPM &mdash; tonton penerangan visual bagi setiap topik</p>
  </div>
  <div class="hero-icon-wrap"><i class="fas fa-video"></i></div>
</div>

<!-- Semester tabs -->
<div class="sem-tabs">
  <a href="video.php?sem=1" class="sem-tab <?= $activeSem===1 ? 'active' : '' ?>">
    <i class="fas fa-play-circle"></i> Semester 1
    <span style="font-size:10px;font-weight:600;opacity:.75;">(Kertas 1)</span>
  </a>
  <a href="video.php?sem=2" class="sem-tab <?= $activeSem===2 ? 'active' : '' ?>">
    <i class="fas fa-play-circle"></i> Semester 2
    <span style="font-size:10px;font-weight:600;opacity:.75;">(Kertas 2)</span>
  </a>
  <a href="video.php?sem=3" class="sem-tab <?= $activeSem===3 ? 'active' : '' ?>">
    <i class="fas fa-play-circle"></i> Semester 3
    <span style="font-size:10px;font-weight:600;opacity:.75;">(Kertas 3)</span>
  </a>
</div>

<?php if (empty($topics)): ?>
<div class="coming-panel">
  <div class="cp-icon">📹</div>
  <h3>Video Belum Tersedia</h3>
  <p>Tiada topik didaftarkan untuk Semester <?= $activeSem ?> lagi. Sila semak semula kemudian.</p>
</div>
<?php else: ?>
<div style="font-size:12.5px;color:#718096;margin-bottom:16px;display:flex;align-items:center;gap:8px;">
  <i class="fas fa-info-circle" style="color:#0ea5e9;"></i>
  Klik pada setiap topik untuk melihat video yang tersedia. Video baru akan ditambah dari semasa ke semasa.
</div>

<?php foreach ($topics as $num => $topic):
  $hasFiles = !empty($topic['files']);
  $fileCount = count($topic['files']);
?>
<div class="topic-card <?= $num === 1 ? 'open' : '' ?>" id="topic-card-<?= $num ?>">
  <div class="topic-header" onclick="toggleTopic(<?= $num ?>)">
    <div class="topic-icon" style="background:<?= $topic['color'] ?>;"><i class="<?= $topic['icon'] ?>"></i></div>
    <div class="topic-info">
      <div class="topic-num">Topik <?= $num ?> &nbsp;&bull;&nbsp;
        <?php if ($hasFiles): ?>
          <span style="color:#16a34a;font-weight:700;"><?= $fileCount ?> video</span>
        <?php else: ?>
          <span style="color:#f59e0b;font-weight:700;">Tiada video lagi</span>
        <?php endif; ?>
      </div>
      <div class="topic-name"><?= htmlspecialchars($topic['title']) ?></div>
      <div class="topic-desc"><?= htmlspecialchars($topic['desc']) ?></div>
    </div>
    <i class="fas fa-chevron-down topic-chevron"></i>
  </div>

  <div class="topic-body" style="padding-top:16px;">
    <?php if ($hasFiles): ?>
      <?php foreach ($topic['files'] as $f): ?>
      <div class="pdf-item">
        <div class="pdf-icon-wrap"><i class="fas fa-play"></i></div>
        <div>
          <div class="pdf-name"><?= htmlspecialchars(pathinfo($f['name'], PATHINFO_FILENAME)) ?></div>
          <div class="pdf-size"><?= $f['size'] ?> &nbsp;&bull;&nbsp; Video</div>
        </div>
        <a href="<?= htmlspecialchars($f['path']) ?>" target="_blank" class="pdf-dl-btn">
          <i class="fas fa-play-circle"></i> Tonton
        </a>
      </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="pdf-empty">
        <i class="fas fa-video-slash"></i>
        <div>
          <div class="pdf-empty-label">Tiada Video &mdash; <?= htmlspecialchars($topic['title']) ?></div>
          <div class="pdf-empty-sub">Video belum dimuat naik &mdash; akan tersedia tidak lama lagi</div>
        </div>
      </div>
    <?php endif; ?>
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
