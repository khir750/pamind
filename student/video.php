<?php
session_start();
require_once '../auth/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student');
    exit;
}

$activeSem = intval($_GET['sem'] ?? 1);
if ($activeSem < 1 || $activeSem > 3) $activeSem = 1;

// -- Fetch topics -----------------------------------------
$topics = [];
$stmt = $conn->prepare("SELECT * FROM topic_content WHERE semester = ? ORDER BY topic_num ASC");
$stmt->bind_param("i", $activeSem);
$stmt->execute();
$res = $stmt->get_result();

$icons = ['fas fa-shield-halved','fas fa-handshake','fas fa-scale-balanced',
          'fas fa-landmark','fas fa-flag','fas fa-globe',
          'fas fa-book-open','fas fa-users','fas fa-leaf','fas fa-microscope'];
$grads = [
    'linear-gradient(135deg,#1e3a8a,#2563eb)',
    'linear-gradient(135deg,#0369a1,#0ea5e9)',
    'linear-gradient(135deg,#065666,#0987a0)',
    'linear-gradient(135deg,#312e81,#4f46e5)',
    'linear-gradient(135deg,#064e3b,#059669)',
    'linear-gradient(135deg,#7c3aed,#6d28d9)',
    'linear-gradient(135deg,#92400e,#d97706)',
];

while ($row = $res->fetch_assoc()) {
    $num = $row['topic_num'];
    $g   = $grads[($num - 1) % count($grads)];
    $topics[$num] = [
        'title'     => $row['title'],
        'desc'      => $row['short_desc'] ?: '',
        'icon'      => $icons[($num - 1) % count($icons)],
        'grad'      => $g,
        'keypoints' => json_decode($row['key_points'], true) ?: [],
        'files'     => [],
    ];
}
$stmt->close();

// -- Scan for video files ---------------------------------
$videoBase = __DIR__ . '/videos/sem' . $activeSem . '/';
foreach ($topics as $num => &$t) {
    $folder = $videoBase . 'topik' . $num . '/';
    if (is_dir($folder)) {
        foreach (glob($folder . '*.{mp4,mkv,webm,avi}', GLOB_BRACE) as $vid) {
            $t['files'][] = [
                'name' => basename($vid),
                'path' => 'videos/sem' . $activeSem . '/topik' . $num . '/' . basename($vid),
                'size' => round(filesize($vid) / (1024 * 1024), 1) . ' MB',
                'ext'  => strtolower(pathinfo($vid, PATHINFO_EXTENSION)),
            ];
        }
    }
}
unset($t);

// -- Layout -----------------------------------------------
$role       = 'student';
$pageName   = 'Video Rujukan';
$pageTitle  = 'Video Rujukan';
$activeMenu = 'Video';
$accentColor= '#0ea5e9';
$accentGrad = 'linear-gradient(135deg,#0369a1,#0ea5e9)';
$accentRgb  = '14,165,233';

include '../includes/layout_top.php';
?>
<style>
/* ── Page top bar ────────────────────────────────────── */
.vid-top {
    display: flex; align-items: center; justify-content: space-between;
    flex-wrap: wrap; gap: 12px; margin-bottom: 22px;
}
.vid-page-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 20px; font-weight: 800; color: #0f172a; letter-spacing: -.02em;
}
.vid-page-sub { font-size: 12.5px; color: #64748b; margin-top: 2px; }

/* ── Semester tabs ───────────────────────────────────── */
.sem-tabs { display: flex; gap: 7px; flex-wrap: wrap; }
.sem-tab {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 8px 16px; border-radius: 9px; font-size: 12.5px; font-weight: 700;
    text-decoration: none; transition: .18s;
    border: 1.5px solid #e2e8f0; background: #fff; color: #64748b;
}
.sem-tab:hover { border-color: #0ea5e9; color: #0ea5e9; background: #f0f9ff; }
.sem-tab.active {
    background: linear-gradient(135deg,#0369a1,#0ea5e9);
    color: #fff; border-color: transparent;
    box-shadow: 0 3px 12px rgba(14,165,233,.28);
}
.sem-tab small { font-size: 10px; opacity: .8; }

/* ── 4-column grid ───────────────────────────────────── */
.vid-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
}
@media (max-width: 1100px) { .vid-grid { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 780px)  { .vid-grid { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 500px)  { .vid-grid { grid-template-columns: 1fr; } }

/* ── Video card ──────────────────────────────────────── */
.vid-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 14px;
    overflow: hidden;
    display: flex; flex-direction: column;
    transition: transform .2s, box-shadow .2s;
}
.vid-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 14px 36px rgba(0,0,0,.10);
}

/* ── Thumbnail / cinema banner ───────────────────────── */
.vid-thumb {
    position: relative; width: 100%; height: 155px;
    overflow: hidden; border-radius: 14px 14px 0 0; flex-shrink: 0;
    cursor: pointer;
}
/* Gradient banner (fallback) */
.vid-thumb-bg {
    width: 100%; height: 100%;
    display: flex; align-items: center; justify-content: center;
}
/* Dark overlay on hover for play effect */
.vid-thumb::after {
    content: '';
    position: absolute; inset: 0;
    background: rgba(0,0,0,.18);
    transition: background .2s;
}
.vid-card:hover .vid-thumb::after { background: rgba(0,0,0,.38); }

/* Play button overlay */
.vid-play-btn {
    position: absolute; top: 50%; left: 50%;
    transform: translate(-50%,-50%);
    z-index: 2;
    width: 52px; height: 52px; border-radius: 50%;
    background: rgba(255,255,255,.92);
    display: flex; align-items: center; justify-content: center;
    font-size: 20px; color: #0369a1;
    box-shadow: 0 4px 16px rgba(0,0,0,.25);
    transition: transform .2s, box-shadow .2s;
    pointer-events: none; /* click handled by parent <a> */
}
/* Only scale play btn when thumbnail IS clickable */
a.vid-thumb:hover .vid-play-btn {
    transform: translate(-50%,-50%) scale(1.12);
    box-shadow: 0 6px 22px rgba(0,0,0,.32);
}
/* No-video: remove pointer, dim play button */
div.vid-thumb { cursor: default; }
div.vid-thumb .vid-play-btn { color: #94a3b8; background: rgba(255,255,255,.65); }
div.vid-thumb::after { background: rgba(0,0,0,.08) !important; }

/* Topic number pill on thumbnail */
.vid-thumb-pill {
    position: absolute; top: 10px; left: 12px; z-index: 2;
    background: rgba(0,0,0,.45); backdrop-filter: blur(4px);
    color: #fff; font-size: 10.5px; font-weight: 700;
    padding: 3px 10px; border-radius: 20px; letter-spacing: .4px;
}
/* Video count badge */
.vid-count-badge {
    position: absolute; top: 10px; right: 12px; z-index: 2;
    font-size: 10.5px; font-weight: 800;
    padding: 3px 10px; border-radius: 20px;
}
.vcb-has  { background: #dcfce7; color: #16a34a; }
.vcb-none { background: #fef9c3; color: #a16207; }

/* ── Card body ───────────────────────────────────────── */
.vid-body {
    padding: 16px 18px;
    flex: 1; display: flex; flex-direction: column; gap: 9px;
}

.vid-chip-row { display: flex; align-items: center; gap: 8px; }
.vid-chip {
    width: 28px; height: 28px; border-radius: 7px;
    display: flex; align-items: center; justify-content: center;
    font-size: 12px; color: #fff; flex-shrink: 0;
}
.vid-chip-label { font-size: 11.5px; color: #64748b; font-weight: 600; }
.vid-chip-label strong { color: #0f172a; }

.vid-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px; font-weight: 800; color: #0f172a; line-height: 1.35;
}
.vid-desc {
    font-size: 12.5px; color: #475569; line-height: 1.6; margin: 0;
}

/* (keypoints section removed) */

/* Divider */
.vid-divider { border: none; border-top: 1px solid #f1f5f9; margin: 4px 0; }

/* Inline video list on card */
.vid-file-list { display: flex; flex-direction: column; gap: 7px; }
.vid-file-row {
    display: flex; align-items: center; gap: 10px;
    padding: 9px 11px; border-radius: 9px;
    border: 1px solid #f1f5f9; background: #f8fafc;
    text-decoration: none; transition: .15s;
}
.vid-file-row:hover { border-color: #7dd3fc; background: #f0f9ff; }
.vid-file-icon {
    width: 34px; height: 34px; border-radius: 8px;
    background: linear-gradient(135deg,#0369a1,#0ea5e9);
    display: flex; align-items: center; justify-content: center;
    font-size: 14px; color: #fff; flex-shrink: 0;
}
.vid-file-info { flex: 1; min-width: 0; } /* NEW: wraps name + size so Tonton stays right */
.vid-file-name { font-size: 12px; font-weight: 700; color: #1a202c;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.vid-file-size { font-size: 10.5px; color: #94a3b8; }
.vid-file-play {
    width: 28px; height: 28px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 11px; color: #94a3b8; flex-shrink: 0;
    transition: color .15s;
}
.vid-file-row:hover .vid-file-play { color: #0369a1; }

.vid-no-files {
    font-size: 12px; color: #94a3b8; font-style: italic; padding: 4px 0;
}

/* Footer */
.vid-footer {
    display: flex; align-items: center; justify-content: space-between;
    flex-wrap: wrap; gap: 8px; margin-top: auto; padding-top: 4px;
}
.vid-badge {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 3px 10px; border-radius: 20px;
    font-size: 11px; font-weight: 700; border: 1.5px solid;
}
.vb-has  { color: #0369a1; border-color: #bae6fd; background: #f0f9ff; }
.vb-none { color: #d97706; border-color: #fde68a; background: #fffbeb; }

.vid-btn {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 7px 15px; border-radius: 8px; font-size: 12px; font-weight: 700;
    color: #fff; text-decoration: none; transition: .15s;
    background: linear-gradient(135deg,#0369a1,#0ea5e9);
    box-shadow: 0 2px 8px rgba(14,165,233,.28); flex-shrink: 0;
}
.vid-btn:hover { opacity: .88; transform: translateY(-1px); }

/* ── Empty state ─────────────────────────────────────── */
.vid-empty {
    text-align: center; padding: 70px 24px;
    border-radius: 14px; border: 2px dashed #e2e8f0; background: #fafafa;
    grid-column: 1 / -1;
}
.vid-empty .emp-icon { font-size: 48px; margin-bottom: 14px; }
.vid-empty h3 { font-size: 18px; font-weight: 800; color: #1a202c; margin-bottom: 8px; }
.vid-empty p  { font-size: 13px; color: #718096; max-width: 360px; margin: 0 auto; line-height: 1.6; }
</style>

<!-- Page Header -->
<div class="vid-top">
    <div>
        <div class="vid-page-title">
            <i class="fas fa-play-circle" style="color:#0ea5e9;margin-right:8px;font-size:18px;"></i>Video Rujukan
        </div>
        <div class="vid-page-sub">Video penerangan Pengajian Am STPM — tonton mengikut topik &amp; semester</div>
    </div>
    <div class="sem-tabs">
        <a href="video.php?sem=1" class="sem-tab <?= $activeSem===1?'active':'' ?>">
            <i class="fas fa-play-circle"></i> Semester 1 <small>(Kertas 1)</small>
        </a>
        <a href="video.php?sem=2" class="sem-tab <?= $activeSem===2?'active':'' ?>">
            <i class="fas fa-play-circle"></i> Semester 2 <small>(Kertas 2)</small>
        </a>
        <a href="video.php?sem=3" class="sem-tab <?= $activeSem===3?'active':'' ?>">
            <i class="fas fa-play-circle"></i> Semester 3 <small>(Kertas 3)</small>
        </a>
    </div>
</div>

<div class="vid-grid">
<?php if (empty($topics)): ?>
    <div class="vid-empty">
        <div class="emp-icon">📹</div>
        <h3>Video Belum Tersedia</h3>
        <p>Tiada topik didaftarkan untuk Semester <?= $activeSem ?> lagi. Sila semak semula kemudian.</p>
    </div>
<?php else: ?>
<?php foreach ($topics as $num => $t):
    $hasFiles  = !empty($t['files']);
    $fileCount = count($t['files']);
    $kpSlice   = array_slice($t['keypoints'], 0, 3);
    $kpExtra   = max(0, count($t['keypoints']) - 3);
    // Link for first video (play directly) or topic detail
    $firstVid  = $hasFiles ? htmlspecialchars($t['files'][0]['path']) : null;
?>
<div class="vid-card">

    <!-- ── Cinema thumbnail ────────────────────────────── -->
    <?php if ($hasFiles): ?>
    <a href="<?= $firstVid ?>" target="_blank" class="vid-thumb">
    <?php else: ?>
    <div class="vid-thumb">
    <?php endif; ?>
        <!-- Gradient background (always shown; swap for a real thumbnail image when ready) -->
        <div class="vid-thumb-bg" style="background:<?= $t['grad'] ?>;">
            <!-- 
                TO ADD A THUMBNAIL IMAGE:
                Replace the div above with:
                <img src="videos/thumbnails/topik<?= $num ?>.jpg" style="width:100%;height:100%;object-fit:cover;">
            -->
        </div>

        <!-- Topic number pill -->
        <div class="vid-thumb-pill">Topik <?= $num ?></div>

        <!-- Video count badge -->
        <div class="vid-count-badge <?= $hasFiles ? 'vcb-has' : 'vcb-none' ?>">
            <?= $hasFiles ? "$fileCount Video" : 'Tiada Video' ?>
        </div>

        <!-- Play button -->
        <div class="vid-play-btn">
            <i class="fas fa-play" style="margin-left:3px;"></i>
        </div>
    <?php if ($hasFiles): ?></a><?php else: ?></div><?php endif; ?>

    <!-- ── Card body ──────────────────────────────────── -->
    <div class="vid-body">

        <!-- Icon chip + label -->
        <div class="vid-chip-row">
            <div class="vid-chip" style="background:<?= $t['grad'] ?>;">
                <i class="<?= $t['icon'] ?>"></i>
            </div>
            <div class="vid-chip-label">Semester <?= $activeSem ?> &nbsp;·&nbsp; <strong>Topik <?= $num ?></strong></div>
        </div>

        <!-- Title -->
        <div class="vid-title"><?= htmlspecialchars($t['title']) ?></div>

        <!-- Description -->
        <?php if ($t['desc']): ?>
        <p class="vid-desc"><?= htmlspecialchars($t['desc']) ?></p>
        <?php endif; ?>



        <hr class="vid-divider">

        <!-- Inline video file list (max 2 shown) -->
        <?php if ($hasFiles): ?>
        <div class="vid-file-list">
            <?php foreach (array_slice($t['files'], 0, 2) as $f): ?>
            <a href="<?= htmlspecialchars($f['path']) ?>" target="_blank" class="vid-file-row">
                <div class="vid-file-icon"><i class="fas fa-play"></i></div>
                <div class="vid-file-info">
                    <div class="vid-file-name"><?= htmlspecialchars(pathinfo($f['name'], PATHINFO_FILENAME)) ?></div>
                    <div class="vid-file-size"><?= $f['size'] ?> &bull; <?= strtoupper($f['ext']) ?></div>
                </div>
                <div class="vid-file-play"><i class="fas fa-chevron-right"></i></div>
            </a>
            <?php endforeach; ?>
            <?php if ($fileCount > 2): ?>
            <div style="font-size:11.5px;color:#0369a1;font-weight:700;padding:2px 4px;">
                + <?= $fileCount - 2 ?> video lagi
            </div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="vid-no-files">Tiada video untuk topik ini lagi — akan ditambah tidak lama lagi.</div>
        <?php endif; ?>

        <!-- Footer -->
        <div class="vid-footer">
            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                <?php if ($hasFiles): ?>
                    <span class="vid-badge vb-has"><i class="fas fa-play-circle"></i> <?= $fileCount ?> Video</span>
                <?php else: ?>
                    <span class="vid-badge vb-none"><i class="fas fa-clock"></i> Tiada Video</span>
                <?php endif; ?>
            </div>
            <a href="topic_detail.php?sem=<?= $activeSem ?>&topic=<?= $num ?>" class="vid-btn">
                Baca <i class="fas fa-arrow-right"></i>
            </a>
        </div>

    </div><!-- /vid-body -->
</div><!-- /vid-card -->
<?php endforeach; ?>
<?php endif; ?>
</div><!-- /vid-grid -->

<?php include '../includes/layout_bottom.php'; ?>
