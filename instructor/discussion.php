<?php
session_start();
require_once '../auth/db.php';

// Auth guard
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor');
    exit;
}

$instructorId   = (int)$_SESSION['user_id'];
$instructorName = $_SESSION['user_name'] ?? 'Instructor';

$success = $_GET['msg'] ?? '';
$error   = $_GET['err'] ?? '';

/* -- Chapter labels --------------------------------------- */
$chapterLabels = [
    0 => 'Umum',
    1 => 'Bab 1 – Konsep Asas Pengajian Am',
    2 => 'Bab 2 – Kerajaan & Pentadbiran',
    3 => 'Bab 3 – Perlembagaan Malaysia',
    4 => 'Bab 4 – Pembangunan Negara & Ekonomi',
    5 => 'Bab 5 – Isu-isu Sosial & Masyarakat',
    6 => 'Bab 6 – Hubungan Antarabangsa',
];

/* -- Helpers ---------------------------------------------- */
if (!function_exists('getInitials')) {
    function getInitials($name) {
        $words = explode(" ", preg_replace('/\s+/', ' ', trim($name)));
        $initials = "";
        foreach ($words as $w) {
            $initials .= strtoupper(substr($w, 0, 1));
        }
        return substr($initials, 0, 2);
    }
}

if (!function_exists('getAvatarBg')) {
    function getAvatarBg($role) {
        return match($role) {
            'admin' => 'linear-gradient(135deg, #fca5a5, #ef4444)',
            'instructor' => 'linear-gradient(135deg, #93c5fd, #3b82f6)',
            default => 'linear-gradient(135deg, #86efac, #22c55e)'
        };
    }
}

if (!function_exists('getRelativeTime')) {
    function getRelativeTime($datetime) {
        $time = strtotime($datetime);
        $diff = time() - $time;
        if ($diff < 60) return 'baru sahaja';
        if ($diff < 3600) {
            $m = round($diff / 60);
            return "$m minit lalu";
        }
        if ($diff < 86400) {
            $h = round($diff / 3600);
            return "$h jam lalu";
        }
        $d = round($diff / 86400);
        return "$d hari lalu";
    }
}

/* -- Handle: New Thread ----------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'new_thread') {
    $title     = trim($_POST['title'] ?? '');
    $body      = trim($_POST['body'] ?? '');
    $chapterId = (int)($_POST['chapter_id'] ?? 0);

    if ($title === '' || $body === '') {
        $error = 'Sila isikan tajuk dan isi kandungan.';
    } else {
        $stmt = $conn->prepare("INSERT INTO discussion_thread (UserID, ChapterID, Title, Body, CreatorName, Role) VALUES (?, ?, ?, ?, ?, 'instructor')");
        $stmt->bind_param("iisss", $instructorId, $chapterId, $title, $body, $instructorName);
        if ($stmt->execute()) {
            $success = 'Topik berjaya dihantar!';
            logActivity($conn, $instructorId, 'Created discussion thread: ' . substr($title, 0, 50));
            header("Location: discussion.php?msg=" . urlencode($success));
            exit;
        } else {
            $error = 'Gagal menghantar topik. Sila cuba lagi.';
        }
        $stmt->close();
    }
}

/* -- Handle: Reply ---------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reply') {
    $threadId = (int)($_POST['thread_id'] ?? 0);
    $body     = trim($_POST['body'] ?? '');

    if ($body === '' || $threadId < 1) {
        $error = 'Balasan tidak boleh kosong.';
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO discussion_reply (ThreadID, UserID, ReplierName, Role, Body) VALUES (?, ?, ?, 'instructor', ?)"
        );
        $stmt->bind_param("iiss", $threadId, $instructorId, $instructorName, $body);
        if ($stmt->execute()) {
            $success = 'Balasan dihantar!';
            logActivity($conn, $instructorId, 'Replied to discussion thread #' . $threadId);
            header("Location: discussion.php?thread=" . $threadId . "&msg=" . urlencode($success));
            exit;
        } else {
            $error = 'Gagal menghantar balasan.';
        }
        $stmt->close();
    }
}

/* -- Handle: Delete Thread (Instructor Only) ------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_thread') {
    $delThreadId = (int)($_POST['thread_id'] ?? 0);
    if ($delThreadId > 0) {
        $stmt = $conn->prepare("DELETE FROM discussion_thread WHERE ThreadID = ? AND UserID = ? AND Role = 'instructor'");
        $stmt->bind_param("ii", $delThreadId, $instructorId);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $success = 'Topik berjaya dipadam!';
            logActivity($conn, $instructorId, 'Deleted discussion thread #' . $delThreadId);
            header("Location: discussion.php?msg=" . urlencode($success));
            exit;
        } else {
            $error = 'Gagal memadam topik atau tiada kebenaran.';
        }
        $stmt->close();
    }
}

/* -- Filter & Search -------------------------------------- */
$categoryFilter = $_GET['category'] ?? 'all';
$searchQuery = trim($_GET['search'] ?? '');
$filterChapter = isset($_GET['chapter']) ? (int)$_GET['chapter'] : -1;
$viewThread    = isset($_GET['thread'])  ? (int)$_GET['thread']  : 0;

// Auto map chapter to category if accessed directly via chapter param
if (!isset($_GET['category']) && $filterChapter >= 0) {
    if ($filterChapter === 0) {
        $categoryFilter = 'general';
    } elseif ($filterChapter === 99) {
        $categoryFilter = 'announcement';
    } else {
        $categoryFilter = 'academic';
    }
}

$whereClauses = [];

if ($categoryFilter === 'announcement') {
    $whereClauses[] = "dt.ChapterID = 99";
} elseif ($categoryFilter === 'academic') {
    if ($filterChapter >= 1 && $filterChapter <= 6) {
        $whereClauses[] = "dt.ChapterID = $filterChapter";
    } else {
        $whereClauses[] = "dt.ChapterID BETWEEN 1 AND 6";
    }
} elseif ($categoryFilter === 'general') {
    $whereClauses[] = "dt.ChapterID = 0";
}

if ($searchQuery !== '') {
    $escaped = $conn->real_escape_string($searchQuery);
    $whereClauses[] = "(dt.Title LIKE '%$escaped%' OR dt.Body LIKE '%$escaped%' OR dt.CreatorName LIKE '%$escaped%')";
}

$whereClauseStr = "";
if (!empty($whereClauses)) {
    $whereClauseStr = "AND " . implode(" AND ", $whereClauses);
}

// Fetch main threads
$threads = [];
if ($viewThread === 0) {
    $res = $conn->query("
        SELECT dt.ThreadID, dt.UserID, dt.Title, dt.Body, dt.ChapterID, dt.CreatedAt,
               dt.CreatorName AS StudentName, dt.Role,
               (SELECT COUNT(*) FROM discussion_reply dr WHERE dr.ThreadID = dt.ThreadID) AS ReplyCount
        FROM discussion_thread dt
        WHERE 1 $whereClauseStr
        ORDER BY CASE WHEN dt.ChapterID = 99 THEN 0 ELSE 1 END, dt.CreatedAt DESC
    ");
    if ($res) while ($row = $res->fetch_assoc()) $threads[] = $row;
}

/* -- Load single thread + replies ------------------------- */
$thread  = null;
$replies = [];
if ($viewThread > 0) {
    $stmt = $conn->prepare("
        SELECT dt.ThreadID, dt.UserID, dt.Title, dt.Body, dt.ChapterID, dt.CreatedAt,
               dt.CreatorName AS StudentName, dt.Role
        FROM discussion_thread dt
        WHERE dt.ThreadID = ?
    ");
    $stmt->bind_param("i", $viewThread);
    $stmt->execute();
    $thread = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($thread) {
        $res = $conn->query("
            SELECT dr.ReplyID, dr.Body, dr.ReplierName, dr.Role, dr.CreatedAt
            FROM discussion_reply dr
            WHERE dr.ThreadID = $viewThread
            ORDER BY dr.CreatedAt ASC
        ");
        if ($res) while ($row = $res->fetch_assoc()) $replies[] = $row;
    }
}

/* -- Sidebar & Counts ------------------------------------- */
$counts = ['count_all' => 0, 'count_ann' => 0, 'count_acad' => 0, 'count_gen' => 0];
$resCounts = $conn->query("
    SELECT 
        SUM(CASE WHEN ChapterID = 99 THEN 1 ELSE 0 END) AS count_ann,
        SUM(CASE WHEN ChapterID BETWEEN 1 AND 6 THEN 1 ELSE 0 END) AS count_acad,
        SUM(CASE WHEN ChapterID = 0 THEN 1 ELSE 0 END) AS count_gen,
        COUNT(*) AS count_all
    FROM discussion_thread
");
if ($resCounts) {
    $counts = $resCounts->fetch_assoc();
}

$announcements = [];
$resAnn = $conn->query("
    SELECT dt.ThreadID, dt.Title, dt.CreatedAt, dt.CreatorName 
    FROM discussion_thread dt 
    WHERE dt.ChapterID = 99 
    ORDER BY dt.CreatedAt DESC 
    LIMIT 3
");
if ($resAnn) while ($r = $resAnn->fetch_assoc()) $announcements[] = $r;

$latestTopics = [];
$resLat = $conn->query("
    SELECT dt.ThreadID, dt.Title, dt.CreatedAt, dt.CreatorName 
    FROM discussion_thread dt 
    ORDER BY dt.CreatedAt DESC 
    LIMIT 5
");
if ($resLat) while ($r = $resLat->fetch_assoc()) $latestTopics[] = $r;

// Layout
$role       = 'instructor';
$pageName   = 'Discussion';
$pageTitle  = 'Forum Perbincangan';
$activeMenu = 'Discussion';
$accentColor = '#1e3a8a';
$accentGrad  = 'linear-gradient(135deg,#1e3a8a,#3b82f6)';
$accentRgb  = '30,58,138';

$menuItems  = [
    'Pembelajaran' => [
        ['label' => 'Papan Pemuka',    'icon' => 'fas fa-house',            'href' => 'dashboard.php'],
        [
            'label' => 'Aktiviti Pembelajaran', 'icon' => 'fas fa-chalkboard-teacher', 'href' => '#',
            'children' => [
                ['label' => 'Nota Rujukan', 'href' => 'notes.php'],
                ['label' => 'Video',        'href' => 'video.php'],
                ['label' => 'Latihan Soalan', 'href' => 'questions.php'],
                ['label' => 'Soalan Tahun Lepas', 'href' => 'pastyear.php'],
            ]
        ],
        ['label' => 'Tugasan',  'icon' => 'fas fa-tasks',            'href' => 'assignments.php'],
        ['label' => 'Forum Perbincangan',   'icon' => 'fas fa-comments',         'href' => 'discussion.php'],
    ],
    'Kelas' => [
        ['label' => 'Urus Ujian',  'icon' => 'fas fa-clipboard-question', 'href' => 'tests.php'],
        ['label' => 'Permainan',        'icon' => 'fas fa-gamepad',          'href' => 'games.php'],
        ['label' => 'Laporan Pelajar', 'icon' => 'fas fa-file-pdf',       'href' => 'reports.php'],
        ['label' => 'Pengumuman',       'icon' => 'fas fa-bell',             'href' => 'notifications.php'],
    ],
];

include '../includes/layout_top.php';
?>

<style>
body {
  background-color: #f8fafc;
}
.page-content {
  background-color: #f8fafc !important;
}
.lms-layout {
  display: grid;
  grid-template-columns: 1fr 320px;
  gap: 24px;
  align-items: start;
  font-family: 'Inter', sans-serif;
}
@media (max-width: 900px) {
  .lms-layout {
    grid-template-columns: 1fr;
  }
}
.filter-tab {
  padding: 8px 16px;
  border-radius: 20px;
  font-size: 13px;
  font-weight: 600;
  color: #64748b;
  text-decoration: none;
  background: #e2e8f0;
  white-space: nowrap;
  transition: all 0.2s;
  border: 1px solid transparent;
}
.filter-tab:hover {
  background: #cbd5e1;
  color: #0f172a;
}
.filter-tab.active {
  background: #1e3a8a;
  color: #ffffff;
  border-color: #1e3a8a;
}
.lms-card {
  transition: all 0.2s;
  border-radius: 12px;
  padding: 20px;
  margin-bottom: 12px;
  background: #ffffff;
  border: 1px solid #e2e8f0;
  box-shadow: 0 1px 3px rgba(0,0,0,0.05), 0 1px 2px rgba(0,0,0,0.02);
  display: flex;
  justify-content: space-between;
  align-items: center;
  text-decoration: none;
  color: inherit;
}
.lms-card:hover {
  border-color: #1e3a8a !important;
  box-shadow: 0 4px 12px rgba(30, 58, 138, 0.08) !important;
  transform: translateY(-1px);
}
.announcement-highlight {
  border-left: 4px solid #f59e0b !important;
  background-color: #fffbeb !important;
}
.modal-overlay {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.6);
  z-index: 9999;
  align-items: center;
  justify-content: center;
  padding: 16px;
}
.modal-overlay.open {
  display: flex;
}
</style>

<?php if ($success): ?>
<div style="background:#eff6ff;border:1.5px solid #bfdbfe;border-radius:10px;padding:12px 18px;margin-bottom:18px;color:#2563eb;font-weight:600;display:flex;align-items:center;gap:8px;">
  <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?>
</div>
<?php endif; ?>
<?php if ($error): ?>
<div style="background:#fff5f5;border:1.5px solid #fed7d7;border-radius:10px;padding:12px 18px;margin-bottom:18px;color:#c53030;font-weight:600;display:flex;align-items:center;gap:8px;">
  <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
</div>
<?php endif; ?>

<?php if ($viewThread > 0 && $thread): ?>
<!-- ================================================= -->
<!-- === DISCUSSION THREAD DETAIL PAGE === -->
<!-- ================================================= -->
<div style="margin-bottom:20px;">
  <a href="discussion.php?category=<?= htmlspecialchars($categoryFilter) ?>&search=<?= urlencode($searchQuery) ?>" style="text-decoration:none; color:#1e3a8a; font-weight:700; font-size:13.5px; display:inline-flex; align-items:center; gap:6px;">
    <i class="fas fa-arrow-left"></i> Kembali ke Forum
  </a>
</div>

<div class="lms-detail-layout" style="display:grid; grid-template-columns: 1fr; gap:20px;">
  <!-- Main Topic Card -->
  <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:24px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:16px; flex-wrap:wrap; gap:12px;">
      <div style="display:flex; gap:12px; align-items:center;">
        <div style="width:44px; height:44px; border-radius:50%; background:<?= getAvatarBg($thread['Role']) ?>; display:flex; align-items:center; justify-content:center; color:#ffffff; font-weight:700; font-size:16px;">
          <?= getInitials($thread['StudentName']) ?>
        </div>
        <div>
          <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <span style="font-size:14px; font-weight:700; color:#0f172a;"><?= htmlspecialchars($thread['StudentName']) ?></span>
            <?php
              $roleLabel = 'Pelajar';
              $badgeStyle = 'background:#dcfce7; color:#15803d; border: 1px solid #bbf7d0;';
              if ($thread['Role'] === 'instructor') {
                  $roleLabel = 'Pengajar';
                  $badgeStyle = 'background:#dbeafe; color:#1d4ed8; border: 1px solid #bfdbfe;';
              } elseif ($thread['Role'] === 'admin') {
                  $roleLabel = 'Admin';
                  $badgeStyle = 'background:#fee2e2; color:#b91c1c; border: 1px solid #fecaca;';
              }
            ?>
            <span class="badge" style="<?= $badgeStyle ?>; font-size:10px; font-weight:700; padding:2px 8px; border-radius:12px; text-transform:uppercase;"><?= $roleLabel ?></span>
          </div>
          <span style="font-size:11.5px; color:#64748b;"><?= date('j M Y, g:i A', strtotime($thread['CreatedAt'])) ?></span>
        </div>
      </div>
      
      <!-- Delete Thread -->
      <?php if ($thread['UserID'] == $instructorId && $thread['Role'] === 'instructor'): ?>
        <form method="POST" action="discussion.php" onsubmit="return confirm('Adakah anda pasti mahu memadam topik ini?');" style="margin:0;">
          <input type="hidden" name="action" value="delete_thread"/>
          <input type="hidden" name="thread_id" value="<?= $thread['ThreadID'] ?>"/>
          <button type="submit" style="background:#fee2e2; color:#ef4444; border:1px solid #fca5a5; padding:6px 12px; border-radius:8px; font-size:11.5px; font-weight:700; cursor:pointer; display:flex; align-items:center; gap:6px;">
            <i class="fas fa-trash"></i> Padam
          </button>
        </form>
      <?php endif; ?>
    </div>
    
    <h2 style="font-size:18px; font-weight:800; color:#0f172a; margin-bottom:12px;">
      <?php if ($thread['ChapterID'] == 99): ?>📌 <?php endif; ?><?= htmlspecialchars($thread['Title']) ?>
    </h2>
    <div style="font-size:14.5px; color:#334155; line-height:1.7; white-space:pre-wrap;"><?= nl2br(htmlspecialchars($thread['Body'])) ?></div>
  </div>

  <!-- Replies Section -->
  <div style="margin-top:12px;">
    <h3 style="font-size:15px; font-weight:700; color:#0f172a; margin-bottom:14px;"><?= count($replies) ?> Balasan</h3>
    
    <?php if (empty($replies)): ?>
      <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:12px; padding:24px; text-align:center; color:#64748b; font-size:13.5px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
        Belum ada balasan. Jadilah yang pertama untuk membalas!
      </div>
    <?php else: ?>
      <div style="display:flex; flex-direction:column; gap:12px;">
        <?php foreach ($replies as $reply): 
          $isInstructorReply = ($reply['Role'] === 'instructor' || $reply['Role'] === 'admin');
          $replyCardBg = $isInstructorReply ? '#eff6ff' : '#ffffff';
          $replyCardBorder = $isInstructorReply ? '1px solid #bfdbfe' : '1px solid #e2e8f0';
          
          $replyRoleLabel = 'Pelajar';
          $replyBadgeStyle = 'background:#dcfce7; color:#15803d; border: 1px solid #bbf7d0;';
          if ($reply['Role'] === 'instructor') {
              $replyRoleLabel = 'Pengajar';
              $replyBadgeStyle = 'background:#dbeafe; color:#1d4ed8; border: 1px solid #bfdbfe;';
          } elseif ($reply['Role'] === 'admin') {
              $replyRoleLabel = 'Admin';
              $replyBadgeStyle = 'background:#fee2e2; color:#b91c1c; border: 1px solid #fecaca;';
          }
        ?>
          <div style="background:<?= $replyCardBg ?>; border:<?= $replyCardBorder ?>; border-radius:12px; padding:18px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:10px;">
              <div style="display:flex; gap:10px; align-items:center;">
                <div style="width:34px; height:34px; border-radius:50%; background:<?= getAvatarBg($reply['Role']) ?>; display:flex; align-items:center; justify-content:center; color:#ffffff; font-weight:700; font-size:12.5px;">
                  <?= getInitials($reply['ReplierName']) ?>
                </div>
                <div>
                  <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <span style="font-size:13.5px; font-weight:700; color:#0f172a;"><?= htmlspecialchars($reply['ReplierName']) ?></span>
                    <span class="badge" style="<?= $replyBadgeStyle ?>; font-size:9.5px; font-weight:700; padding:1px 6px; border-radius:10px; text-transform:uppercase;"><?= $replyRoleLabel ?></span>
                    
                    <?php if ($isInstructorReply): ?>
                      <span style="background:#1e3a8a; color:#ffffff; font-size:9.5px; font-weight:700; padding:1px 6px; border-radius:10px; display:inline-flex; align-items:center; gap:4px;">
                        👨‍🏫 Jawapan Pengajar
                      </span>
                    <?php endif; ?>
                  </div>
                  <span style="font-size:11px; color:#64748b;"><?= date('j M Y, g:i A', strtotime($reply['CreatedAt'])) ?></span>
                </div>
              </div>
            </div>
            
            <div style="font-size:13.5px; color:#334155; line-height:1.6; white-space:pre-wrap; padding-left:44px;"><?= nl2br(htmlspecialchars($reply['Body'])) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- Reply Form -->
  <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:20px; box-shadow:0 1px 3px rgba(0,0,0,0.05); margin-top:12px;">
    <h4 style="font-size:14px; font-weight:700; color:#0f172a; margin-bottom:12px; display:flex; align-items:center; gap:8px;">
      <i class="fas fa-reply" style="color:#1e3a8a;"></i> Tulis Balasan
    </h4>
    <form method="POST" action="discussion.php?thread=<?= $viewThread ?>">
      <input type="hidden" name="action" value="reply"/>
      <input type="hidden" name="thread_id" value="<?= $viewThread ?>"/>
      <textarea name="body" required placeholder="Kongsi pendapat, soalan, atau jawapan anda..." style="width:100%; padding:12px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:13.5px; font-family:inherit; outline:none; min-height:100px; resize:vertical; margin-bottom:12px;" onfocus="this.style.borderColor='#1e3a8a';" onblur="this.style.borderColor='#e2e8f0';"></textarea>
      <button type="submit" style="background:#1e3a8a; color:#ffffff; border:none; padding:10px 18px; border-radius:8px; font-weight:700; font-size:13px; cursor:pointer; display:inline-flex; align-items:center; gap:8px;">
        <i class="fas fa-paper-plane"></i> Hantar Balasan
      </button>
    </form>
  </div>
</div>

<?php else: ?>
<!-- ================================================= -->
<!-- === MAIN FORUM LIST VIEW === -->
<!-- ================================================= -->
<div class="lms-layout">
  
  <!-- Main Discussion Side -->
  <div class="lms-main">
    
    <!-- Top Header -->
    <div class="lms-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-bottom:24px;">
      <div>
        <h1 style="font-size:24px; font-weight:800; color:#0f172a; margin-bottom:4px;">Forum Perbincangan</h1>
        <p style="font-size:14px; color:#64748b;">Bertanya, berkongsi dan belajar bersama komuniti.</p>
      </div>
      <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
        <!-- Search Bar -->
        <form method="GET" action="discussion.php" style="display:flex; align-items:center; position:relative; margin:0;">
          <input type="hidden" name="category" value="<?= htmlspecialchars($categoryFilter) ?>"/>
          <i class="fas fa-search" style="position:absolute; left:12px; color:#94a3b8;"></i>
          <input type="text" name="search" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Cari topik, isi, penulis..." style="padding:10px 12px 10px 36px; border:1px solid #e2e8f0; border-radius:10px; width:220px; font-size:13.5px; outline:none; transition:all 0.2s;" onfocus="this.style.borderColor='#1e3a8a';" onblur="this.style.borderColor='#e2e8f0';"/>
        </form>
        <button onclick="openNewThread()" class="lms-btn-primary" style="background:#1e3a8a; color:#fff; border:none; padding:10px 18px; border-radius:10px; font-weight:700; font-size:13.5px; cursor:pointer; display:flex; align-items:center; gap:8px;">
          <i class="fas fa-plus"></i> Topik Baharu
        </button>
      </div>
    </div>
    
    <!-- Category Filter Tabs -->
    <div class="lms-filter-tabs" style="display:flex; gap:8px; margin-bottom:20px; border-bottom:1px solid #e2e8f0; padding-bottom:12px; overflow-x:auto;">
      <a href="discussion.php?category=all&search=<?= urlencode($searchQuery) ?>" class="filter-tab <?= $categoryFilter === 'all' ? 'active' : '' ?>">Semua (<?= $counts['count_all'] ?? 0 ?>)</a>
      <a href="discussion.php?category=announcement&search=<?= urlencode($searchQuery) ?>" class="filter-tab <?= $categoryFilter === 'announcement' ? 'active' : '' ?>">Pengumuman (<?= $counts['count_ann'] ?? 0 ?>)</a>
      <a href="discussion.php?category=academic&search=<?= urlencode($searchQuery) ?>" class="filter-tab <?= $categoryFilter === 'academic' ? 'active' : '' ?>">Akademik (<?= $counts['count_acad'] ?? 0 ?>)</a>
      <a href="discussion.php?category=general&search=<?= urlencode($searchQuery) ?>" class="filter-tab <?= $categoryFilter === 'general' ? 'active' : '' ?>">Umum (<?= $counts['count_gen'] ?? 0 ?>)</a>
    </div>

    <!-- Discussions List -->
    <?php if (empty($threads)): ?>
      <!-- Empty State -->
      <div class="empty-state" style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:48px 24px; text-align:center; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
        <div style="font-size:48px; margin-bottom:16px; color:#cbd5e1;">💬</div>
        <h3 style="font-size:16px; font-weight:700; color:#0f172a; margin-bottom:4px;">Tiada Perbincangan</h3>
        <p style="font-size:13.5px; color:#64748b; margin-bottom:20px;">Belum ada topik dalam kategori ini.</p>
        <button onclick="openNewThread()" class="lms-btn-primary" style="background:#1e3a8a; color:#fff; border:none; padding:10px 18px; border-radius:10px; font-weight:700; font-size:13.5px; cursor:pointer;">
          + Cipta Topik Pertama
        </button>
      </div>
    <?php else: ?>
      <?php foreach ($threads as $th): 
        $roleLabel = 'Pelajar';
        $badgeStyle = 'background:#dcfce7; color:#15803d; border: 1px solid #bbf7d0;';
        if ($th['Role'] === 'instructor') {
            $roleLabel = 'Pengajar';
            $badgeStyle = 'background:#dbeafe; color:#1d4ed8; border: 1px solid #bfdbfe;';
        } elseif ($th['Role'] === 'admin') {
            $roleLabel = 'Admin';
            $badgeStyle = 'background:#fee2e2; color:#b91c1c; border: 1px solid #fecaca;';
        }
      ?>
        <a href="discussion.php?thread=<?= $th['ThreadID'] ?>&category=<?= htmlspecialchars($categoryFilter) ?>&search=<?= urlencode($searchQuery) ?>" class="lms-card <?= $th['ChapterID'] == 99 ? 'announcement-highlight' : '' ?>">
          <div style="display:flex; gap:16px; align-items:flex-start; flex:1; min-width:0;">
            <!-- Avatar -->
            <div style="width:40px; height:40px; border-radius:50%; background:<?= getAvatarBg($th['Role']) ?>; display:flex; align-items:center; justify-content:center; color:#ffffff; font-weight:700; font-size:14px; flex-shrink:0;">
              <?= getInitials($th['StudentName']) ?>
            </div>
            <!-- Content details -->
            <div style="flex:1; min-width:0;">
              <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                <span style="font-size:13px; font-weight:700; color:#0f172a;"><?= htmlspecialchars($th['StudentName']) ?></span>
                <span class="badge" style="<?= $badgeStyle ?>; font-size:10px; font-weight:700; padding:2px 8px; border-radius:12px; text-transform:uppercase;"><?= $roleLabel ?></span>
                
                <?php if ($th['ChapterID'] == 99): ?>
                  <span style="background:#fef3c7; color:#d97706; border:1px solid #fde68a; font-size:10px; font-weight:700; padding:2px 8px; border-radius:12px; display:inline-flex; align-items:center; gap:4px;">
                    📌 Pengumuman
                  </span>
                <?php endif; ?>
                
                <!-- Status Badge -->
                <?php if ($th['ReplyCount'] == 0): ?>
                  <span style="background:#fee2e2; color:#ef4444; border:1px solid #fca5a5; font-size:10px; font-weight:700; padding:2px 8px; border-radius:12px;">Belum Dijawab</span>
                <?php else: ?>
                  <span style="background:#dcfce7; color:#22c55e; border:1px solid #bbf7d0; font-size:10px; font-weight:700; padding:2px 8px; border-radius:12px;">Dijawab</span>
                <?php endif; ?>
              </div>
              
              <h3 style="font-size:15px; font-weight:700; color:#0f172a; margin-bottom:8px;"><?= htmlspecialchars($th['Title']) ?></h3>
              
              <!-- Bottom info row -->
              <div style="font-size:12px; color:#94a3b8; display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <span><?= $th['ReplyCount'] ?> Balasan</span>
                <span>•</span>
                <span><?= getRelativeTime($th['CreatedAt']) ?></span>
                <span>•</span>
                <span><?= date('j M Y g:i A', strtotime($th['CreatedAt'])) ?></span>
              </div>
            </div>
          </div>
          
          <!-- Right Section -->
          <div style="padding-left:12px; color:#94a3b8; font-size:16px;">
            <i class="fas fa-chevron-right"></i>
          </div>
        </a>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <!-- Sidebar Side -->
  <div class="lms-sidebar" style="display:flex; flex-direction:column; gap:20px;">
    <!-- Card 1: Pengumuman Terkini -->
    <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:20px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
      <h3 style="font-size:14px; font-weight:700; color:#0f172a; border-bottom:1px solid #e2e8f0; padding-bottom:10px; margin-bottom:12px; display:flex; align-items:center; gap:8px;">
        <i class="fas fa-bullhorn" style="color:#f59e0b;"></i> Pengumuman Terkini
      </h3>
      <?php if (empty($announcements)): ?>
        <p style="font-size:12.5px; color:#64748b; padding:8px 0;">Tiada pengumuman terkini.</p>
      <?php else: ?>
        <div style="display:flex; flex-direction:column; gap:12px;">
          <?php foreach ($announcements as $ann): ?>
            <a href="discussion.php?thread=<?= $ann['ThreadID'] ?>" style="text-decoration:none; display:block;">
              <div style="font-size:13px; font-weight:700; color:#1e3a8a; margin-bottom:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= htmlspecialchars($ann['Title']) ?></div>
              <div style="font-size:11px; color:#94a3b8;"><?= htmlspecialchars($ann['CreatorName']) ?> • <?= date('j M Y', strtotime($ann['CreatedAt'])) ?></div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Card 2: Topik Terkini -->
    <div style="background:#ffffff; border:1px solid #e2e8f0; border-radius:16px; padding:20px; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
      <h3 style="font-size:14px; font-weight:700; color:#0f172a; border-bottom:1px solid #e2e8f0; padding-bottom:10px; margin-bottom:12px; display:flex; align-items:center; gap:8px;">
        <i class="fas fa-history" style="color:#1e3a8a;"></i> Topik Terkini
      </h3>
      <?php if (empty($latestTopics)): ?>
        <p style="font-size:12.5px; color:#64748b; padding:8px 0;">Tiada topik perbincangan.</p>
      <?php else: ?>
        <div style="display:flex; flex-direction:column; gap:12px;">
          <?php foreach ($latestTopics as $topic): ?>
            <a href="discussion.php?thread=<?= $topic['ThreadID'] ?>" style="text-decoration:none; display:block;">
              <div style="font-size:13px; font-weight:700; color:#0f172a; margin-bottom:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= htmlspecialchars($topic['Title']) ?></div>
              <div style="font-size:11px; color:#94a3b8;"><?= htmlspecialchars($topic['CreatorName']) ?> • <?= date('j M Y', strtotime($topic['CreatedAt'])) ?></div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- ================================================= -->
<!-- === CREATE THREAD POPUP MODAL === -->
<!-- ================================================= -->
<div class="modal-overlay" id="newThreadModal" onclick="if(event.target===this)closeNewThread()">
  <div class="modal-box" style="background:#ffffff; border-radius:16px; width:100%; max-width:540px; padding:24px; box-shadow:0 20px 25px -5px rgba(0,0,0,0.1), 0 10px 10px -5px rgba(0,0,0,0.04); display:flex; flex-direction:column; gap:16px;">
    <div style="display:flex; justify-content:space-between; align-items:center;">
      <h3 style="font-size:18px; font-weight:700; color:#0f172a;">Cipta Topik Perbincangan</h3>
      <button onclick="closeNewThread()" style="background:none; border:none; font-size:18px; color:#64748b; cursor:pointer;"><i class="fas fa-times"></i></button>
    </div>
    
    <form method="POST" action="discussion.php" style="display:flex; flex-direction:column; gap:14px; margin:0;">
      <input type="hidden" name="action" value="new_thread"/>
      
      <div class="f-field" style="display:flex; flex-direction:column; gap:6px;">
        <label style="font-size:11.5px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px;">Tajuk Topik</label>
        <input type="text" name="title" required placeholder="Tulis tajuk topik perbincangan..." style="padding:10px 12px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:13.5px; outline:none;" onfocus="this.style.borderColor='#1e3a8a';" onblur="this.style.borderColor='#e2e8f0';"/>
      </div>
      
      <div class="f-field" style="display:flex; flex-direction:column; gap:6px;">
        <label style="font-size:11.5px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px;">Kategori</label>
        <select name="chapter_id" style="padding:10px 12px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:13.5px; outline:none; background:#ffffff;" onfocus="this.style.borderColor='#1e3a8a';" onblur="this.style.borderColor='#e2e8f0';">
          <option value="0">Umum</option>
          <option value="1">Bab 1 – Konsep Asas Pengajian Am</option>
          <option value="2">Bab 2 – Kerajaan & Pentadbiran</option>
          <option value="3">Bab 3 – Perlembagaan Malaysia</option>
          <option value="4">Bab 4 – Pembangunan Negara & Ekonomi</option>
          <option value="5">Bab 5 – Isu-isu Sosial & Masyarakat</option>
          <option value="6">Bab 6 – Hubungan Antarabangsa</option>
          <option value="99">Pengumuman</option>
        </select>
      </div>
      
      <div class="f-field" style="display:flex; flex-direction:column; gap:6px;">
        <label style="font-size:11.5px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px;">Isi Kandungan</label>
        <textarea name="body" required placeholder="Huraikan soalan atau topik anda secara terperinci..." style="padding:10px 12px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:13.5px; outline:none; min-height:120px; resize:vertical; font-family:inherit;" onfocus="this.style.borderColor='#1e3a8a';" onblur="this.style.borderColor='#e2e8f0';"></textarea>
      </div>
      
      <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:8px;">
        <button type="button" onclick="closeNewThread()" style="background:#e2e8f0; color:#475569; border:none; padding:10px 16px; border-radius:8px; font-weight:700; font-size:13px; cursor:pointer;">Batal</button>
        <button type="submit" style="background:#1e3a8a; color:#ffffff; border:none; padding:10px 16px; border-radius:8px; font-weight:700; font-size:13px; cursor:pointer;">Hantar Topik</button>
      </div>
    </form>
  </div>
</div>

<script>
function openNewThread() {
  document.getElementById('newThreadModal').classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeNewThread() {
  document.getElementById('newThreadModal').classList.remove('open');
  document.body.style.overflow = '';
}
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') closeNewThread();
});

<?php if ($error && isset($_POST['action']) && $_POST['action'] === 'new_thread'): ?>
openNewThread();
<?php endif; ?>
</script>

<?php include '../includes/layout_bottom.php'; ?>
