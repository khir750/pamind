<?php
session_start();
require_once '../auth/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student');
    exit;
}

// -- Active semester tab ----------------------------------
$activeSem = intval($_GET['sem'] ?? 1);

// -- Scan for past year papers in the active semester folder ------------
$papers = [];
$folder = __DIR__ . '/pastyear/sem' . $activeSem . '/';
if (is_dir($folder)) {
    $pdfs = glob($folder . '*.pdf');
    if ($pdfs) {
        foreach ($pdfs as $pdf) {
            $papers[] = [
                'name' => basename($pdf),
                'path' => 'pastyear/sem' . $activeSem . '/' . basename($pdf),
                'size' => round(filesize($pdf) / 1024, 1) . ' KB',
            ];
        }
    }
}

// -- Group papers by state/category --------------------------------------
function getFileCategory($filename) {
    $filenameUpper = strtoupper($filename);
    
    // Johor
    if (strpos($filenameUpper, 'JOHOR') !== false || 
        strpos($filenameUpper, 'BATU PAHAT') !== false || 
        strpos($filenameUpper, 'MUAR') !== false || 
        strpos($filenameUpper, 'KLUANG') !== false ||
        strpos($filenameUpper, 'SEGAMAT') !== false ||
        strpos($filenameUpper, 'PONTIAN') !== false ||
        strpos($filenameUpper, 'KULAI') !== false ||
        strpos($filenameUpper, 'TANGKAK') !== false) {
        return 'Johor';
    }
    
    // Kedah
    if (strpos($filenameUpper, 'KEDAH') !== false || 
        strpos($filenameUpper, 'ALOR SETAR') !== false || 
        strpos($filenameUpper, 'SUNGAI PETANI') !== false || 
        strpos($filenameUpper, 'KULIM') !== false) {
        return 'Kedah';
    }
    
    // Kelantan
    if (strpos($filenameUpper, 'KELANTAN') !== false || 
        strpos($filenameUpper, 'KOTA BHARU') !== false || 
        strpos($filenameUpper, 'PASIR MAS') !== false) {
        return 'Kelantan';
    }
    
    // Melaka
    if (strpos($filenameUpper, 'MELAKA') !== false || 
        strpos($filenameUpper, 'MALACCA') !== false || 
        strpos($filenameUpper, 'HAJI ZAINUL ABIDIN') !== false ||
        strpos($filenameUpper, 'JASIN') !== false) {
        return 'Melaka';
    }
    
    // Negeri Sembilan
    if (strpos($filenameUpper, 'NEGERI SEMBILAN') !== false || 
        strpos($filenameUpper, 'SEREMBAN') !== false || 
        strpos($filenameUpper, 'BAHAU') !== false || 
        strpos($filenameUpper, 'DATUK MANSOR') !== false) {
        return 'Negeri Sembilan';
    }
    
    // Pahang
    if (strpos($filenameUpper, 'PAHANG') !== false || 
        strpos($filenameUpper, 'KUANTAN') !== false || 
        strpos($filenameUpper, 'TEMERLOH') !== false) {
        return 'Pahang';
    }
    
    // Perak
    if (strpos($filenameUpper, 'PERAK') !== false || 
        strpos($filenameUpper, 'IPOH') !== false || 
        strpos($filenameUpper, 'TAIPING') !== false || 
        strpos($filenameUpper, 'TELUK INTAN') !== false) {
        return 'Perak';
    }
    
    // Perlis
    if (strpos($filenameUpper, 'PERLIS') !== false || 
        strpos($filenameUpper, 'KANGAR') !== false) {
        return 'Perlis';
    }
    
    // Pulau Pinang
    if (strpos($filenameUpper, 'PULAU PINANG') !== false || 
        strpos($filenameUpper, 'PENANG') !== false || 
        strpos($filenameUpper, 'AL-IRSHAD') !== false) {
        return 'Pulau Pinang';
    }
    
    // Selangor
    if (strpos($filenameUpper, 'SELANGOR') !== false || 
        strpos($filenameUpper, 'SHAH ALAM') !== false || 
        strpos($filenameUpper, 'KLANG') !== false || 
        strpos($filenameUpper, 'TELOK DATOK') !== false ||
        strpos($filenameUpper, 'BANTING') !== false) {
        return 'Selangor';
    }
    
    // Terengganu
    if (strpos($filenameUpper, 'TERENGGANU') !== false || 
        strpos($filenameUpper, 'KUALA TERENGGANU') !== false || 
        strpos($filenameUpper, 'KEMAMAN') !== false) {
        return 'Terengganu';
    }
    
    // Sabah
    if (strpos($filenameUpper, 'SABAH') !== false || 
        strpos($filenameUpper, 'KOTA KINABALU') !== false) {
        return 'Sabah';
    }
    
    // Sarawak
    if (strpos($filenameUpper, 'SARAWAK') !== false || 
        strpos($filenameUpper, 'KUCHING') !== false || 
        strpos($filenameUpper, 'MIRI') !== false) {
        return 'Sarawak';
    }
    
    // Wilayah Persekutuan
    if (strpos($filenameUpper, 'KUALA LUMPUR') !== false || 
        strpos($filenameUpper, 'PUTRAJAYA') !== false || 
        strpos($filenameUpper, 'LABUAN') !== false) {
        return 'Wilayah Persekutuan';
    }
    
    return 'Koleksi Umum / Lain-lain';
}

$groupedPapers = [];
foreach ($papers as $p) {
    $category = getFileCategory($p['name']);
    $groupedPapers[$category][] = $p;
}

uksort($groupedPapers, function($a, $b) {
    if ($a === 'Koleksi Umum / Lain-lain') return -1;
    if ($b === 'Koleksi Umum / Lain-lain') return 1;
    return strcmp($a, $b);
});

// -- Layout config ----------------------------------------
$role       = 'student';
$pageName   = 'Soalan Tahun Lepas & Percubaan';
$pageTitle  = 'Soalan Tahun Lepas';
$activeMenu = 'Soalan Tahun Lepas';
$accentColor= '#d97706';
$accentGrad = 'linear-gradient(135deg,#92400e,#d97706)';
$accentRgb  = '217,119,6';
include '../includes/layout_top.php';
?>

<style>
/* -- Past Year page styles ---------------------------------- */
.notes-hero {
  background: linear-gradient(135deg,#92400e,#d97706);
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
.sem-tab:hover { border-color: #d97706; color: #d97706; background: #fffbeb; }
.sem-tab.active { background: linear-gradient(135deg,#92400e,#d97706); color: #fff; border-color: transparent; }

/* PDF item */
.pdf-item {
  display: flex; align-items: center; gap: 14px;
  padding: 14px 16px; border-radius: 10px;
  border: 1.5px solid #e2e8f0;
  margin-bottom: 12px;
  background: #fff;
  transition: .15s;
}
.pdf-item:hover { border-color: #d97706; background: #fffbeb; box-shadow: 0 4px 12px rgba(0,0,0,.05); }
.pdf-icon-wrap {
  width: 44px; height: 44px; border-radius: 9px;
  background: linear-gradient(135deg,#b7791f,#d97706);
  display: flex; align-items: center; justify-content: center;
  font-size: 20px; color: #fff; flex-shrink: 0;
}
.pdf-name { font-size: 13.5px; font-weight: 700; color: #1a202c; margin-bottom: 2px; }
.pdf-size { font-size: 11px; color: #a0aec0; }
.pdf-dl-btn {
  margin-left: auto;
  display: inline-flex; align-items: center; gap: 6px;
  padding: 8px 16px; border-radius: 7px;
  background: linear-gradient(135deg,#b7791f,#d97706);
  color: #fff; font-size: 12px; font-weight: 700;
  text-decoration: none; transition: .15s; flex-shrink: 0;
}
.pdf-dl-btn:hover { opacity: .87; }

/* Empty state */
.pdf-empty {
  display: flex; align-items: center; gap: 14px;
  padding: 30px 16px; border-radius: 12px;
  border: 2px dashed #e2e8f0; margin-top: 12px;
  background: #fafafa; color: #a0aec0;
  justify-content: center; text-align: center; flex-direction: column;
}
.pdf-empty i { font-size: 40px; opacity: .4; margin-bottom: 10px; }
.pdf-empty-label { font-size: 15px; font-weight: 700; color: #718096; }
.pdf-empty-sub   { font-size: 13px; color: #a0aec0; margin-top: 4px; }

/* Folder Accordion Styles */
.state-folder {
  margin-bottom: 14px;
  border: 1.5px solid #e2e8f0;
  border-radius: 12px;
  background: #fff;
  overflow: hidden;
  box-shadow: 0 2px 4px rgba(0,0,0,0.02);
  transition: all 0.2s ease;
}
.state-folder.open {
  border-color: #d97706;
  box-shadow: 0 4px 12px rgba(217, 119, 6, 0.08);
}
.folder-header {
  display: flex;
  align-items: center;
  padding: 14px 18px;
  cursor: pointer;
  user-select: none;
  background: #fff;
  transition: background 0.15s;
}
.folder-header:hover {
  background: #fffbeb;
}
.folder-icon {
  font-size: 20px;
  color: #d97706;
  margin-right: 14px;
  transition: transform 0.2s ease;
}
.state-folder.open .folder-icon {
  color: #92400e;
  transform: scale(1.05);
}
.folder-info {
  display: flex;
  flex-direction: column;
  flex-grow: 1;
}
.folder-title {
  font-size: 14px;
  font-weight: 800;
  color: #1a202c;
}
.folder-count {
  font-size: 11px;
  color: #718096;
  margin-top: 1px;
  font-weight: 600;
}
.folder-arrow {
  font-size: 12px;
  color: #a0aec0;
  transition: transform 0.25s ease;
}
.state-folder.open .folder-arrow {
  transform: rotate(180deg);
  color: #d97706;
}
.folder-content {
  border-top: 1px solid #edf2f7;
  padding: 14px 18px 2px;
  background: #fcfdfe;
  display: none;
}

@media (max-width: 700px) {
  .notes-hero { flex-direction: column; }
  .sem-tabs { flex-direction: column; }
}
</style>

<!-- Hero -->
<div class="notes-hero">
  <div>
    <h2>Soalan Tahun Lepas &amp; Percubaan</h2>
    <p>Koleksi soalan peperiksaan lepas dan soalan percubaan mengikut semester</p>
  </div>
  <div class="hero-icon-wrap"><i class="fas fa-file-alt"></i></div>
</div>

<!-- Semester tabs -->
<div class="sem-tabs">
  <a href="pastyear.php?sem=1" class="sem-tab <?= $activeSem===1 ? 'active' : '' ?>">
    <i class="fas fa-folder-open"></i> Semester 1
  </a>
  <a href="pastyear.php?sem=2" class="sem-tab <?= $activeSem===2 ? 'active' : '' ?>">
    <i class="fas fa-folder-open"></i> Semester 2
  </a>
  <a href="pastyear.php?sem=3" class="sem-tab <?= $activeSem===3 ? 'active' : '' ?>">
    <i class="fas fa-folder-open"></i> Semester 3
  </a>
</div>

<div style="font-size:12.5px;color:#718096;margin-bottom:20px;display:flex;align-items:center;gap:8px;">
  <i class="fas fa-info-circle" style="color:#d97706;"></i>
  Koleksi kertas soalan untuk Semester <?= $activeSem ?>.
</div>

<?php if (count($groupedPapers) > 0): ?>
  <div style="display:flex; flex-direction:column; gap:2px;">
    <?php foreach ($groupedPapers as $category => $files): ?>
    <div class="state-folder">
      <div class="folder-header" onclick="toggleFolder(this)">
        <div class="folder-icon"><i class="fas fa-folder"></i></div>
        <div class="folder-info">
          <span class="folder-title"><?= htmlspecialchars($category) ?></span>
          <span class="folder-count"><?= count($files) ?> kertas</span>
        </div>
        <div class="folder-arrow"><i class="fas fa-chevron-down"></i></div>
      </div>
      <div class="folder-content">
        <?php foreach ($files as $p): ?>
        <div class="pdf-item">
          <div class="pdf-icon-wrap"><i class="fas fa-file-pdf"></i></div>
          <div style="flex-grow: 1;">
            <div class="pdf-name"><?= htmlspecialchars(pathinfo($p['name'], PATHINFO_FILENAME)) ?></div>
            <div class="pdf-size"><?= $p['size'] ?> &nbsp;&bull;&nbsp; PDF</div>
          </div>
          <a href="<?= htmlspecialchars($p['path']) ?>" target="_blank" class="pdf-dl-btn">
            <i class="fas fa-download"></i> Muat Turun
          </a>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
<?php else: ?>
  <div class="pdf-empty">
    <i class="fas fa-folder-open"></i>
    <div class="pdf-empty-label">Tiada Kertas Soalan Lagi</div>
    <div class="pdf-empty-sub">Kertas soalan untuk Semester <?= $activeSem ?> belum dimuat naik.</div>
  </div>
<?php endif; ?>

<script>
function toggleFolder(header) {
    const folder = header.parentElement;
    const content = folder.querySelector('.folder-content');
    const icon = folder.querySelector('.folder-icon i');
    
    if (folder.classList.contains('open')) {
        folder.classList.remove('open');
        content.style.display = 'none';
        icon.className = 'fas fa-folder';
    } else {
        folder.classList.add('open');
        content.style.display = 'block';
        icon.className = 'fas fa-folder-open';
    }
}
</script>

<?php include '../includes/layout_bottom.php'; ?>
