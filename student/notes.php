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

$icons  = ['fas fa-shield-halved','fas fa-handshake','fas fa-scale-balanced',
           'fas fa-landmark','fas fa-flag','fas fa-globe',
           'fas fa-book-open','fas fa-users','fas fa-leaf','fas fa-microscope'];
$grads  = [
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

    // ════════════════════════════════════════════════════
    //  IMAGE PATH — set to your image file when ready.
    //  e.g. "notes/images/sem1/topik{$num}.jpg"
    //  Leave '' to use the gradient + icon fallback.
    // ════════════════════════════════════════════════════
    $imagePath = ''; // ← replace with e.g. "notes/images/topik{$num}.jpg"

    $topics[$num] = [
        'title'    => $row['title'],
        'desc'     => $row['short_desc'] ?: '',
        'icon'     => $icons[($num - 1) % count($icons)],
        'grad'     => $g,
        'image'    => $imagePath,
        'objectives'=> json_decode($row['learning_objectives'], true) ?: [],
        'keypoints' => json_decode($row['key_points'],          true) ?: [],
        'files'    => [],
    ];
}
$stmt->close();

// -- Scan PDFs --------------------------------------------
$notesBase = __DIR__ . '/notes/sem' . $activeSem . '/';
foreach ($topics as $num => &$t) {
    $folder = $notesBase . 'topik' . $num . '/';
    if (is_dir($folder)) {
        foreach (glob($folder . '*.pdf') as $pdf) {
            $t['files'][] = [
                'name' => basename($pdf),
                'path' => 'notes/sem' . $activeSem . '/topik' . $num . '/' . basename($pdf),
                'size' => round(filesize($pdf) / 1024, 1) . ' KB',
            ];
        }
    }
}
unset($t);

// -- Layout -----------------------------------------------
$role       = 'student';
$pageName   = 'Nota Rujukan';
$pageTitle  = 'Nota Rujukan';
$activeMenu = 'Nota Rujukan';
$accentColor= '#2563eb';
$accentGrad = 'linear-gradient(135deg,#1e3a8a,#2563eb)';
$accentRgb  = '37,99,235';

include '../includes/layout_top.php';
?>
<style>
/* ── Page header ─────────────────────────────────── */
.notes-top {
    display: flex; align-items: center; justify-content: space-between;
    flex-wrap: wrap; gap: 12px; margin-bottom: 22px;
}
.notes-page-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 20px; font-weight: 800; color: #0f172a; letter-spacing: -.02em;
}
.notes-page-sub { font-size: 12.5px; color: #64748b; margin-top: 2px; }

/* ── Semester tabs ───────────────────────────────── */
.sem-tabs { display: flex; gap: 7px; flex-wrap: wrap; }
.sem-tab {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 8px 16px; border-radius: 9px; font-size: 12.5px; font-weight: 700;
    text-decoration: none; transition: .18s;
    border: 1.5px solid #e2e8f0; background: #fff; color: #64748b;
}
.sem-tab:hover { border-color: #2563eb; color: #2563eb; background: #eff6ff; }
.sem-tab.active {
    background: linear-gradient(135deg,#1e3a8a,#2563eb);
    color: #fff; border-color: transparent;
    box-shadow: 0 3px 12px rgba(37,99,235,.28);
}
.sem-tab small { font-size: 10px; opacity: .8; }

/* ── 4-column grid — fills width, no empty wasteland ── */
.notes-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    /* default align-items: stretch — all cards in a row share equal height */
}
@media (max-width: 1100px) { .notes-grid { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 780px)  { .notes-grid { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 500px)  { .notes-grid { grid-template-columns: 1fr; } }

/* ── Card ────────────────────────────────────────── */
.topic-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 14px;
    overflow: hidden;
    display: flex; flex-direction: column;
    transition: transform .2s, box-shadow .2s;
}
.topic-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 32px rgba(0,0,0,.09);
}

/* ── Card image / gradient banner ────────────────── */
.tc-banner {
    width: 100%; height: 150px;
    object-fit: cover; display: block;
    border-radius: 14px 14px 0 0;
    flex-shrink: 0;
}
.tc-banner-grad {
    width: 100%; height: 150px;
    border-radius: 14px 14px 0 0;
    display: flex; align-items: center; justify-content: center;
    font-size: 44px; color: rgba(255,255,255,.9);
    flex-shrink: 0;
}

/* ── Card body ───────────────────────────────────── */
.tc-body {
    padding: 16px 18px;
    flex: 1; display: flex; flex-direction: column; gap: 10px;
}

/* Provider chip row */
.tc-chip-row { display: flex; align-items: center; gap: 8px; }
.tc-chip {
    width: 28px; height: 28px; border-radius: 7px;
    display: flex; align-items: center; justify-content: center;
    font-size: 12px; color: #fff; flex-shrink: 0;
}
.tc-chip-label { font-size: 11.5px; color: #64748b; font-weight: 600; }
.tc-chip-label strong { color: #0f172a; }

/* Title */
.tc-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px; font-weight: 800; color: #0f172a; line-height: 1.35;
    margin: 0;
}

/* Description */
.tc-desc {
    font-size: 12.5px; color: #475569; line-height: 1.6; margin: 0;
}

/* ── Objectives section (Coursera "If you like:") ── */
.tc-obj-label {
    font-size: 11px; font-weight: 800; color: #0f172a;
    text-transform: uppercase; letter-spacing: .4px; margin-bottom: 6px;
}
.tc-obj-label span { color: #2563eb; }
.tc-obj-list {
    list-style: none; padding: 0; margin: 0;
    display: flex; flex-direction: column; gap: 5px;
}
.tc-obj-list li {
    font-size: 12.5px; color: #334155; line-height: 1.45;
    display: flex; gap: 7px; align-items: flex-start;
}
.tc-obj-list li::before {
    content: '✓'; color: #2563eb; font-weight: 800;
    font-size: 11px; margin-top: 2px; flex-shrink: 0;
}
.tc-obj-more { font-size: 11.5px; color: #2563eb; font-weight: 700; margin-top: 4px; cursor: pointer; }

/* ── Divider ─────────────────────────────────────── */
.tc-divider { border: none; border-top: 1px solid #f1f5f9; margin: 4px 0; }

/* ── Footer row ─────────────────────────────────── */
.tc-footer {
    display: flex; align-items: center; justify-content: space-between;
    flex-wrap: wrap; gap: 8px;
    margin-top: auto; padding-top: 4px;
}
.tc-badges { display: flex; gap: 6px; flex-wrap: wrap; }
.tc-badge {
    display: inline-flex; align-items: center; gap: 4px;
    padding: 3px 10px; border-radius: 20px;
    font-size: 11px; font-weight: 700; border: 1.5px solid;
}
.badge-pdf  { color: #dc2626; border-color: #fecaca; background: #fef2f2; }
.badge-no   { color: #d97706; border-color: #fde68a; background: #fffbeb; }
.badge-obj  { color: #2563eb; border-color: #bfdbfe; background: #eff6ff; }

.tc-btn {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 7px 15px; border-radius: 8px; font-size: 12px; font-weight: 700;
    color: #fff; text-decoration: none; transition: .15s;
    background: linear-gradient(135deg,#1e3a8a,#2563eb);
    box-shadow: 0 2px 8px rgba(37,99,235,.25); flex-shrink: 0;
}
.tc-btn:hover { opacity: .88; transform: translateY(-1px); }

/* ── PDF list (show on card directly) ─────────── */
.tc-pdf-list { display: flex; flex-direction: column; gap: 7px; }
.tc-pdf-row {
    display: flex; align-items: center; gap: 9px;
    padding: 8px 10px; border-radius: 8px;
    border: 1px solid #f1f5f9; background: #fafafa;
    text-decoration: none; transition: .15s;
}
.tc-pdf-row:hover { border-color: #fecaca; background: #fff5f5; }
.tc-pdf-icon {
    width: 32px; height: 32px; border-radius: 7px;
    background: linear-gradient(135deg,#ef4444,#dc2626);
    display: flex; align-items: center; justify-content: center;
    font-size: 14px; color: #fff; flex-shrink: 0;
}
.tc-pdf-name { flex: 1; font-size: 12px; font-weight: 700; color: #1a202c; }
.tc-pdf-size { font-size: 10.5px; color: #94a3b8; }
.tc-pdf-dl   { font-size: 11px; font-weight: 700; color: #2563eb; flex-shrink: 0; }

/* ── Empty state ─────────────────────────────────── */
.notes-empty {
    text-align: center; padding: 70px 24px;
    border-radius: 14px; border: 2px dashed #e2e8f0; background: #fafafa;
    grid-column: 1 / -1;
}
.notes-empty .emp-icon { font-size: 48px; margin-bottom: 14px; }
.notes-empty h3 { font-size: 18px; font-weight: 800; color: #1a202c; margin-bottom: 8px; }
.notes-empty p  { font-size: 13px; color: #718096; max-width: 360px; margin: 0 auto; line-height: 1.6; }
</style>

<!-- Page Header -->
<div class="notes-top">
    <div>
        <div class="notes-page-title"><i class="fas fa-book-open" style="color:#2563eb;margin-right:8px;font-size:18px;"></i>Nota Rujukan</div>
        <div class="notes-page-sub">Nota Pengajian Am STPM — objektif, poin utama &amp; fail PDF mengikut topik</div>
    </div>
    <div class="sem-tabs">
        <a href="notes.php?sem=1" class="sem-tab <?= $activeSem===1?'active':'' ?>">
            <i class="fas fa-book-open"></i> Semester 1 <small>(Kertas 1)</small>
        </a>
        <a href="notes.php?sem=2" class="sem-tab <?= $activeSem===2?'active':'' ?>">
            <i class="fas fa-book"></i> Semester 2 <small>(Kertas 2)</small>
        </a>
        <a href="notes.php?sem=3" class="sem-tab <?= $activeSem===3?'active':'' ?>">
            <i class="fas fa-book"></i> Semester 3 <small>(Kertas 3)</small>
        </a>
    </div>
</div>

<div class="notes-grid">
<?php if (empty($topics)): ?>
    <div class="notes-empty">
        <div class="emp-icon">📚</div>
        <h3>Bahan Belum Tersedia</h3>
        <p>Tiada topik didaftarkan untuk Semester <?= $activeSem ?> lagi.</p>
    </div>
<?php else: ?>
<?php foreach ($topics as $num => $t):
    $hasFiles  = !empty($t['files']);
    $fileCount = count($t['files']);
    $objCount  = count($t['objectives']);
    // Show first 3 objectives on card; remainder shown with "+ X lagi"
    $objShow   = array_slice($t['objectives'], 0, 3);
    $objExtra  = max(0, $objCount - 3);
?>
<div class="topic-card">

    <!-- ── Banner: image or gradient ─────────────── -->
    <?php if (!empty($t['image'])): ?>
        <img src="<?= htmlspecialchars($t['image']) ?>"
             alt="<?= htmlspecialchars($t['title']) ?>"
             class="tc-banner">
    <?php else: ?>
        <div class="tc-banner-grad" style="background:<?= $t['grad'] ?>;">
            <i class="<?= $t['icon'] ?>"></i>
        </div>
    <?php endif; ?>

    <!-- ── Card body ─────────────────────────────── -->
    <div class="tc-body">

        <!-- Icon chip + topic label -->
        <div class="tc-chip-row">
            <div class="tc-chip" style="background:<?= $t['grad'] ?>;">
                <i class="<?= $t['icon'] ?>"></i>
            </div>
            <div class="tc-chip-label">Semester <?= $activeSem ?> &nbsp;·&nbsp; <strong>Topik <?= $num ?></strong></div>
        </div>

        <!-- Title -->
        <div class="tc-title"><?= htmlspecialchars($t['title']) ?></div>

        <!-- Description -->
        <?php if ($t['desc']): ?>
        <p class="tc-desc"><?= htmlspecialchars($t['desc']) ?></p>
        <?php endif; ?>

        <!-- Objectives (like Coursera's "If you like:") -->
        <?php if (!empty($objShow)): ?>
        <div>
            <div class="tc-obj-label">Objektif <span>Pembelajaran:</span></div>
            <ul class="tc-obj-list">
                <?php foreach ($objShow as $obj): ?>
                <li><?= htmlspecialchars($obj) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($objExtra > 0): ?>
            <div class="tc-obj-more">+ <?= $objExtra ?> lagi</div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <hr class="tc-divider">

        <!-- PDF list (inline on card, no drawer needed) -->
        <?php if ($hasFiles): ?>
        <div class="tc-pdf-list">
            <?php foreach (array_slice($t['files'], 0, 2) as $f): ?>
            <a href="<?= htmlspecialchars($f['path']) ?>" target="_blank" class="tc-pdf-row">
                <div class="tc-pdf-icon"><i class="fas fa-file-pdf"></i></div>
                <div>
                    <div class="tc-pdf-name"><?= htmlspecialchars(pathinfo($f['name'], PATHINFO_FILENAME)) ?></div>
                    <div class="tc-pdf-size"><?= $f['size'] ?> &bull; PDF</div>
                </div>
                <div class="tc-pdf-dl"><i class="fas fa-download"></i></div>
            </a>
            <?php endforeach; ?>
            <?php if ($fileCount > 2): ?>
            <div style="font-size:11.5px;color:#2563eb;font-weight:700;padding:2px 4px;">
                + <?= $fileCount - 2 ?> fail lagi
            </div>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div style="font-size:12px;color:#94a3b8;font-style:italic;padding:4px 0;">
            Tiada nota PDF untuk topik ini lagi.
        </div>
        <?php endif; ?>

        <!-- Footer: badges + read button -->
        <div class="tc-footer">
            <div class="tc-badges">
                <?php if ($hasFiles): ?>
                    <span class="tc-badge badge-pdf"><i class="fas fa-file-pdf"></i> <?= $fileCount ?> PDF</span>
                <?php else: ?>
                    <span class="tc-badge badge-no"><i class="fas fa-clock"></i> Tiada PDF</span>
                <?php endif; ?>
                <?php if ($objCount > 0): ?>
                    <span class="tc-badge badge-obj"><?= $objCount ?> Objektif</span>
                <?php endif; ?>
            </div>
            <a href="topic_detail.php?sem=<?= $activeSem ?>&topic=<?= $num ?>" class="tc-btn">
                Baca <i class="fas fa-arrow-right"></i>
            </a>
        </div>

    </div><!-- /tc-body -->
</div><!-- /topic-card -->
<?php endforeach; ?>
<?php endif; ?>
</div><!-- /notes-grid -->

<?php include '../includes/layout_bottom.php'; ?>
