<?php
session_start();
require_once '../auth/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student');
    exit;
}

$sem = isset($_GET['sem']) ? (int)$_GET['sem'] : 1;
$topik = isset($_GET['topic']) ? (int)$_GET['topic'] : 1;

// Fetch topic content
$stmt = $conn->prepare("SELECT * FROM topic_content WHERE semester = ? AND topic_num = ?");
$stmt->bind_param("ii", $sem, $topik);
$stmt->execute();
$res = $stmt->get_result();
$topicData = $res->fetch_assoc();

if (!$topicData) {
    // Fallback if no content exists yet
    $topicData = [
        'title' => "Topik $topik",
        'short_desc' => 'Kandungan belum tersedia.',
        'learning_objectives' => '[]',
        'key_points' => '[]',
        'introduction' => 'Pengajar belum menambah kandungan pembelajaran untuk topik ini.',
        'example_questions' => '[]',
        'summary' => ''
    ];
}

$title = $topicData['title'];
$shortDesc = $topicData['short_desc'];
$learningObjectives = json_decode($topicData['learning_objectives'], true) ?: [];
$keyPoints = json_decode($topicData['key_points'], true) ?: [];
$introduction = $topicData['introduction'];
$exampleQuestions = json_decode($topicData['example_questions'], true) ?: [];
$summary = $topicData['summary'];

// Check for PDFs
$pdfs = glob(__DIR__ . "/notes/sem$sem/topik$topik/*.pdf");
$hasPdf = !empty($pdfs);
$firstPdfPath = $hasPdf ? "notes/sem$sem/topik$topik/" . basename($pdfs[0]) : '';

// Check if next topic exists in the database
$stmt_next = $conn->prepare("SELECT topic_num FROM topic_content WHERE semester = ? AND topic_num > ? ORDER BY topic_num ASC LIMIT 1");
$stmt_next->bind_param("ii", $sem, $topik);
$stmt_next->execute();
$res_next = $stmt_next->get_result();
$nextTopic = $res_next->fetch_assoc();
$nextTopicNum = $nextTopic ? (int)$nextTopic['topic_num'] : null;
$stmt_next->close();

// Layout config
$role       = 'student';
$pageName   = 'Perincian Topik';
$pageTitle  = htmlspecialchars($title);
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
.td-layout {
    display: grid; grid-template-columns: 260px 1fr; gap: 24px; align-items: start;
}
@media (max-width: 900px) {
    .td-layout { grid-template-columns: 1fr; }
}

.td-sidebar {
    background: #fff; border: 1.5px solid #e2e8f0; border-radius: 16px; padding: 20px;
    position: sticky; top: 20px;
}
.td-nav-title { font-size: 11.5px; font-weight: 800; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 12px; }
.td-nav-list { list-style: none; padding: 0; margin: 0; }
.td-nav-list li a {
    display: block; padding: 10px 14px; border-radius: 8px; font-size: 13.5px; font-weight: 600; color: #475569;
    text-decoration: none; transition: 0.2s; margin-bottom: 4px; border-left: 3px solid transparent;
}
.td-nav-list li a:hover { background: #f8fafc; color: #2563eb; }
.td-nav-list li a.active { background: #eff6ff; color: #2563eb; border-left-color: #2563eb; }

.td-content-area {
    background: #fff; border: 1.5px solid #e2e8f0; border-radius: 16px; padding: 40px;
}
.td-header { margin-bottom: 30px; border-bottom: 2px solid #f1f5f9; padding-bottom: 24px; }
.td-header h1 { font-size: 28px; font-weight: 800; color: #0f172a; margin-bottom: 8px; }
.td-header p { font-size: 14.5px; color: #64748b; line-height: 1.6; }

.td-section { margin-bottom: 40px; scroll-margin-top: 40px; }
.td-section h2 { font-size: 20px; font-weight: 800; color: #1e293b; margin-bottom: 16px; display: flex; align-items: center; gap: 10px; }
.td-section h2 i { color: #3b82f6; }

.td-text-content { font-size: 15px; color: #334155; line-height: 1.7; }
.td-text-content p { margin-bottom: 16px; }

.td-list { list-style: none; padding: 0; margin: 0; }
.td-list li {
    position: relative; padding-left: 24px; font-size: 14.5px; color: #334155; margin-bottom: 12px; line-height: 1.6;
}
.td-list li::before {
    content: '\f00c'; font-family: 'Font Awesome 6 Free'; font-weight: 900;
    position: absolute; left: 0; top: 2px; color: #10b981; font-size: 12px;
}
.td-kp-list li::before {
    content: '\f084'; color: #f59e0b;
}

.td-qna {
    background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 16px;
}
.td-qna h4 { font-size: 14.5px; font-weight: 700; color: #0f172a; margin-bottom: 10px; }
.td-qna p { font-size: 14px; color: #475569; margin: 0; line-height: 1.6; }
.td-qna .q-ans { margin-top: 10px; padding-top: 10px; border-top: 1px dashed #cbd5e1; }

.td-summary-box {
    background: linear-gradient(135deg, #f0f9ff, #e0f2fe); border: 1px solid #bae6fd;
    border-radius: 12px; padding: 24px;
}

.td-actions {
    display: flex; justify-content: space-between; align-items: center;
    margin-top: 40px; padding-top: 24px; border-top: 2px solid #f1f5f9;
}
.btn {
    display: inline-flex; align-items: center; gap: 8px; padding: 10px 20px; border-radius: 10px;
    font-size: 13.5px; font-weight: 700; cursor: pointer; text-decoration: none; transition: 0.2s;
}
.btn-blue { background: linear-gradient(135deg, #2563eb, #1d4ed8); color: #fff; border: none; }
.btn-blue:hover { transform: translateY(-1px); box-shadow: 0 4px 12px rgba(37,99,235,0.3); }
.btn-gray { background: #f1f5f9; color: #475569; border: none; }
.btn-gray:hover { background: #e2e8f0; color: #0f172a; }
.btn-red { background: #fef2f2; color: #ef4444; border: 1.5px solid #fecaca; }
.btn-red:hover { background: #fee2e2; }

</style>

<div class="td-layout">
    <!-- Navigation Sidebar -->
    <div class="td-sidebar">
        <div class="td-nav-title">Navigasi Topik</div>
        <ul class="td-nav-list">
            <li><a href="#intro" class="active">Pengenalan</a></li>
            <?php if (!empty($learningObjectives)): ?><li><a href="#objectives">Objektif Pembelajaran</a></li><?php endif; ?>
            <?php if (!empty($keyPoints)): ?><li><a href="#keyconcepts">Konsep Utama</a></li><?php endif; ?>
            <?php if (!empty($exampleQuestions)): ?><li><a href="#questions">Contoh Soalan</a></li><?php endif; ?>
            <?php if (!empty($summary)): ?><li><a href="#summary">Rumusan</a></li><?php endif; ?>
        </ul>
        
        <?php if ($hasPdf): ?>
        <div style="margin-top: 24px; padding-top: 20px; border-top: 1px dashed #e2e8f0;">
            <a href="<?= htmlspecialchars($firstPdfPath) ?>" target="_blank" class="btn btn-red" style="width: 100%; justify-content: center;">
                <i class="fas fa-file-pdf"></i> Muat Turun PDF
            </a>
        </div>
        <?php endif; ?>
    </div>

    <!-- Main Content -->
    <div class="td-content-area">
        <div class="td-header">
            <div style="font-size:12px; font-weight:700; color:#3b82f6; text-transform:uppercase; letter-spacing:1px; margin-bottom:6px;">Semester <?= $sem ?> &bull; Topik <?= $topik ?></div>
            <h1><?= htmlspecialchars($title) ?></h1>
            <p><?= htmlspecialchars($shortDesc) ?></p>
        </div>

        <div id="intro" class="td-section">
            <h2><i class="fas fa-book-open"></i> Pengenalan & Penjelasan</h2>
            <div class="td-text-content">
                <?= nl2br(htmlspecialchars($introduction)) ?>
            </div>
        </div>

        <?php if (!empty($learningObjectives)): ?>
        <div id="objectives" class="td-section">
            <h2><i class="fas fa-bullseye"></i> Objektif Pembelajaran</h2>
            <ul class="td-list">
                <?php foreach ($learningObjectives as $lo): ?>
                <li><?= htmlspecialchars($lo) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if (!empty($keyPoints)): ?>
        <div id="keyconcepts" class="td-section">
            <h2><i class="fas fa-key"></i> Konsep Utama & Nota Penting</h2>
            <ul class="td-list td-kp-list">
                <?php foreach ($keyPoints as $kp): ?>
                <li><?= htmlspecialchars($kp) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if (!empty($exampleQuestions)): ?>
        <div id="questions" class="td-section">
            <h2><i class="fas fa-question-circle"></i> Contoh Soalan</h2>
            <?php foreach ($exampleQuestions as $idx => $eq): ?>
            <div class="td-qna">
                <h4><i class="fas fa-q" style="color:#64748b; margin-right:6px;"></i><?= htmlspecialchars($eq['question']) ?></h4>
                <div class="q-ans">
                    <p><strong><i class="fas fa-check" style="color:#10b981; margin-right:6px;"></i>Jawapan:</strong> <?= nl2br(htmlspecialchars($eq['answer'])) ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($summary)): ?>
        <div id="summary" class="td-section">
            <h2><i class="fas fa-lightbulb"></i> Rumusan & Kesimpulan</h2>
            <div class="td-summary-box td-text-content">
                <?= nl2br(htmlspecialchars($summary)) ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="td-actions">
            <a href="notes.php?sem=<?= $sem ?>" class="btn btn-gray"><i class="fas fa-arrow-left"></i> Kembali ke Nota Rujukan</a>
            <?php if ($nextTopicNum): ?>
            <a href="topic_detail.php?sem=<?= $sem ?>&topic=<?= $nextTopicNum ?>" class="btn btn-blue">Topik Seterusnya <i class="fas fa-arrow-right"></i></a>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Simple scroll spy for sidebar active state
const sections = document.querySelectorAll('.td-section');
const navLinks = document.querySelectorAll('.td-nav-list a');

window.addEventListener('scroll', () => {
    let current = '';
    sections.forEach(section => {
        const sectionTop = section.offsetTop;
        if (pageYOffset >= sectionTop - 100) {
            current = section.getAttribute('id');
        }
    });

    navLinks.forEach(link => {
        link.classList.remove('active');
        if (link.getAttribute('href') === '#' + current) {
            link.classList.add('active');
        }
    });
});
</script>

<?php include '../includes/layout_bottom.php'; ?>
