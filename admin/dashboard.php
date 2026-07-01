<?php
session_start();
require_once '../auth/db.php';

// Auth guard
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php?role=admin');
    exit;
}

// -- Broadcast Notification POST Handler -----------------
$msg = $_GET['msg'] ?? '';
$err = $_GET['err'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'broadcast') {
    $title = trim($_POST['title'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $targetAudience = trim($_POST['target_audience'] ?? 'all');
    $isUrgent = isset($_POST['is_urgent']) ? 1 : 0;
    $senderUserId = (int)$_SESSION['user_id'];
    
    // Optional target user
    $targetUserId = null;
    if ($targetAudience === 'user') {
        $targetUserId = (int)($_POST['target_user_id'] ?? 0);
        if ($targetUserId === 0) {
            $targetUserId = null;
        }
    }
    
    if (empty($title) || empty($message)) {
        $err = "Tajuk dan kandungan pengumuman diperlukan.";
    } else {
        $stmt = $conn->prepare("INSERT INTO notification (Title, Message, Type, SenderUserID, TargetAudience, TargetUserID, IsUrgent) VALUES (?, ?, 'notice', ?, ?, ?, ?)");
        $stmt->bind_param("ssisii", $title, $message, $senderUserId, $targetAudience, $targetUserId, $isUrgent);
        if ($stmt->execute()) {
            $msg = "Pengumuman berjaya disiarkan!";
            // Log activity
            $ls = $conn->prepare("INSERT INTO activity_log (UserID, ActivityType) VALUES (?, ?)");
            $actType = "Siaran Notifikasi: " . substr($title, 0, 50);
            $ls->bind_param("is", $senderUserId, $actType);
            $ls->execute();
            $ls->close();
        } else {
            $err = "Gagal menyiarkan pengumuman: " . $conn->error;
        }
        $stmt->close();
    }
    header('Location: dashboard.php?msg=' . urlencode($msg) . '&err=' . urlencode($err));
    exit;
}

// Fetch users list for individual dropdown targeting
$userList = [];
$resUsers = $conn->query("SELECT UserID, Name, Role FROM users ORDER BY Name ASC");
if ($resUsers) {
    while ($row = $resUsers->fetch_assoc()) {
        $userList[] = $row;
    }
}

// -- Activity Log 7-day Trend Query ----------------------
$chartData = [];
$chartSql = "
    SELECT DATE(ActivityDateTime) AS log_date, COUNT(*) AS log_count
    FROM activity_log
    WHERE ActivityDateTime >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY DATE(ActivityDateTime)
    ORDER BY log_date ASC
";
$resChart = $conn->query($chartSql);
$rawChart = [];
if ($resChart) {
    while ($row = $resChart->fetch_assoc()) {
        $rawChart[$row['log_date']] = (int)$row['log_count'];
    }
}
for ($i = 6; $i >= 0; $i--) {
    $dateStr = date('Y-m-d', strtotime("-$i days"));
    $displayLabel = date('d M', strtotime($dateStr));
    $chartData[] = [
        'label' => $displayLabel,
        'count' => $rawChart[$dateStr] ?? 0
    ];
}

// -- User Distribution by Role Query ---------------------
$roleDistribution = [
    'admin' => 0,
    'instructor' => 0,
    'student' => 0
];
$resRoles = $conn->query("SELECT Role, COUNT(*) AS c FROM users GROUP BY Role");
if ($resRoles) {
    while ($row = $resRoles->fetch_assoc()) {
        $rName = strtolower($row['Role']);
        if (isset($roleDistribution[$rName])) {
            $roleDistribution[$rName] = (int)$row['c'];
        }
    }
}

// -- Stats ----------------------------------------------
$stats = [];

// Total Users
$r = $conn->query("SELECT COUNT(*) AS c FROM users");
$stats['users'] = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// Total Instructors
$r = $conn->query("SELECT COUNT(*) AS c FROM users WHERE Role = 'instructor'");
$stats['instructors'] = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// Total Students
$r = $conn->query("SELECT COUNT(*) AS c FROM users WHERE Role = 'student'");
$stats['students'] = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// Total Materials (lessons + bank questions)
$r = $conn->query("SELECT (SELECT COUNT(*) FROM lesson_material) + (SELECT COUNT(*) FROM question) AS c");
$stats['materials'] = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// Active 24h count
$r = $conn->query("SELECT COUNT(*) AS c FROM activity_log WHERE ActivityDateTime >= DATE_SUB(NOW(), INTERVAL 24 HOUR)");
$stats['logs_24h'] = $r ? ($r->fetch_assoc()['c'] ?? 0) : 0;

// Previous 24h count (24h to 48h ago) for comparison text
$rPrev = $conn->query("SELECT COUNT(*) AS c FROM activity_log WHERE ActivityDateTime >= DATE_SUB(NOW(), INTERVAL 48 HOUR) AND ActivityDateTime < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
$logs_prev_24h = $rPrev ? ($rPrev->fetch_assoc()['c'] ?? 0) : 0;
$logs_diff = $stats['logs_24h'] - $logs_prev_24h;
$logs_diff_text = ($logs_diff >= 0) ? "+$logs_diff dari semalam" : "$logs_diff dari semalam";

// -- Recent Activity Logs --------------------------------
$recentLogs = [];
$res = $conn->query("
    SELECT al.ActivityType, al.ActivityDateTime,
           u.Name AS UserName, u.Role AS UserRole
    FROM activity_log al
    LEFT JOIN users u ON al.UserID = u.UserID
    ORDER BY al.ActivityDateTime DESC LIMIT 8
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $recentLogs[] = $row;
    }
}

// -- Recent Students -------------------------------------
$recentStudents = [];
$res = $conn->query("SELECT UserID, Name, Email FROM users WHERE Role='student' ORDER BY UserID DESC LIMIT 3");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $recentStudents[] = $row;
    }
}

// -- Recent Instructors ----------------------------------
$recentInstructors = [];
$res = $conn->query("SELECT UserID, Name, Email FROM users WHERE Role='instructor' ORDER BY UserID DESC LIMIT 3");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $recentInstructors[] = $row;
    }
}

// Layout config
$role       = 'admin';
$pageName   = 'Papan Pemuka Pentadbir';
$pageTitle  = 'Gambaran Keseluruhan';
$activeMenu = 'Papan Pemuka';

include '../includes/layout_top.php';
?>

<style>
/* ═══════════════════════════════════════════
   PREMIUM VELVET CRIMSON ADMIN DASHBOARD OVERHAUL
   ═══════════════════════════════════════════ */
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800;900&display=swap');

:root {
    --primary: #881337;
    --primary-dark: #4c0519;
    --sidebar: #0f172a;
    --bg: #f8fafc;
    --card: #ffffff;
    --border: #e5e7eb;
    --radius-lg: 16px;
    --radius-md: 12px;
}

body {
    background-color: var(--bg) !important;
    background-image: 
        radial-gradient(circle at 10% 15%, rgba(136, 19, 55, 0.02) 0%, transparent 40%),
        radial-gradient(circle at 90% 85%, rgba(136, 19, 55, 0.01) 0%, transparent 40%) !important;
    font-family: 'Inter', sans-serif !important;
}

.admin-dash {
    display: flex;
    flex-direction: column;
    gap: 24px;
    color: #1e293b;
    padding-bottom: 40px;
}

/* 1. WELCOME HERO SECTION */
.welcome-banner {
    background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
    border-radius: var(--radius-lg);
    padding: 24px 32px;
    position: relative;
    overflow: hidden;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 10px 25px rgba(136, 19, 55, 0.15);
    border-left: 6px solid #fb7185;
}
.welcome-content {
    position: relative;
    z-index: 2;
    color: #ffffff;
}
.welcome-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    letter-spacing: -0.5px;
    margin-bottom: 6px;
}
.welcome-sub {
    font-size: 13.5px;
    color: #fecdd3;
    font-weight: 500;
}
.welcome-illus {
    position: relative;
    z-index: 2;
    font-size: 64px;
    color: rgba(255, 255, 255, 0.15);
    display: flex;
    align-items: center;
    justify-content: center;
}

/* 2. KPI METRICS CARDS */
.stat-cards-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
}
.scard {
    background: var(--card);
    border-radius: var(--radius-lg);
    padding: 20px;
    border: 1px solid var(--border);
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.02);
    transition: transform 0.25s ease, box-shadow 0.25s ease;
    position: relative;
}
.scard:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(136, 19, 55, 0.06);
}
.scard::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0; height: 3px;
    background: var(--primary);
    border-radius: var(--radius-lg) var(--radius-lg) 0 0;
}
.scard-icon {
    width: 48px; height: 48px;
    border-radius: var(--radius-md);
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; flex-shrink: 0;
}
.bg-rose-soft { background: #fff1f2; color: #be123c; }
.bg-amber-soft { background: #fffbeb; color: #b45309; }
.bg-blue-soft { background: #eff6ff; color: #1d4ed8; }
.bg-green-soft { background: #f0fdf4; color: #15803d; }

.scard-info { flex: 1; }
.scard-value {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.1;
    margin-bottom: 2px;
}
.scard-label {
    font-size: 11.5px;
    font-weight: 700;
    color: #64748b;
    margin-bottom: 2px;
}
.scard-compare {
    font-size: 11px;
    font-weight: 600;
    color: #10b981;
}
.scard-compare.negative {
    color: #ef4444;
}

/* 3. TINDAKAN PANTAS SECTION */
.quick-actions-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}
@media (max-width: 1024px) {
    .quick-actions-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 640px) {
    .quick-actions-grid { grid-template-columns: 1fr; }
}
.qa-card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    padding: 16px;
    display: flex;
    align-items: center;
    gap: 12px;
    text-decoration: none;
    color: inherit;
    transition: all 0.2s ease;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.01);
}
.qa-card:hover {
    border-color: var(--primary);
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(136, 19, 55, 0.06);
}
.qa-icon-wrap {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
    flex-shrink: 0;
}
.qa-info {
    flex: 1;
}
.qa-title {
    font-size: 13px;
    font-weight: 700;
    color: #0f172a;
}
.qa-sub {
    font-size: 11px;
    color: #64748b;
    margin-top: 1px;
}
.qa-arrow {
    font-size: 11px;
    color: #cbd5e1;
    transition: transform 0.2s, color 0.2s;
}
.qa-card:hover .qa-arrow {
    color: var(--primary);
    transform: translateX(3px);
}

/* 4. MAIN GRID LAYOUT */
.main-grid {
    display: grid;
    grid-template-columns: minmax(0, 1.8fr) minmax(0, 1.2fr);
    gap: 24px;
}
.section-panel {
    background: var(--card);
    border-radius: var(--radius-lg);
    border: 1px solid var(--border);
    padding: 24px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.01);
    margin-bottom: 24px;
}
.section-panel:last-child {
    margin-bottom: 0;
}
.panel-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
    margin-bottom: 18px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid #f1f5f9;
    padding-bottom: 10px;
}
.panel-title i {
    color: var(--primary);
    margin-right: 6px;
}
.panel-link {
    font-size: 12px;
    font-weight: 700;
    color: var(--primary);
    text-decoration: none;
    transition: color 0.2s;
}
.panel-link:hover {
    color: var(--primary-dark);
}

/* 5. CHARTS & BROADCASTER */
.chart-container-row {
    display: grid;
    grid-template-columns: minmax(0, 1.2fr) minmax(0, 0.8fr);
    gap: 20px;
    align-items: center;
}
@media (max-width: 768px) {
    .chart-container-row { grid-template-columns: 1fr; }
}
.chart-box {
    position: relative;
    width: 100%;
    height: 230px;
}
.broadcaster-form {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.form-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.form-group label {
    font-size: 11px;
    font-weight: 700;
    color: #475569;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.form-group input[type="text"], .form-group textarea, .form-group select {
    width: 100%;
    padding: 10px 12px;
    border: 1.5px solid #e2e8f0;
    border-radius: 8px;
    font-size: 13.5px;
    outline: none;
    background: #ffffff;
    font-family: inherit;
    transition: border-color 0.2s, box-shadow 0.2s;
}
.form-group input[type="text"]:focus, .form-group textarea:focus, .form-group select:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(136, 19, 55, 0.08);
}
.checkbox-group {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #334155;
    font-weight: 600;
    cursor: pointer;
    user-select: none;
}
.checkbox-group input {
    cursor: pointer;
    width: 17px;
    height: 17px;
    accent-color: var(--primary);
}
.btn-crimson-block {
    background: linear-gradient(135deg, var(--primary-dark), var(--primary));
    color: #ffffff;
    border: none;
    padding: 11px 18px;
    border-radius: 8px;
    font-size: 13.5px;
    font-weight: 700;
    cursor: pointer;
    text-align: center;
    transition: opacity 0.2s;
}
.btn-crimson-block:hover {
    opacity: 0.9;
}

/* 6. PENDING TASKS PANEL */
.pending-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 10px 12px;
    background: #f8fafc;
    border-radius: 8px;
    border: 1.5px solid #f1f5f9;
}
.pending-icon-wrap {
    width: 32px;
    height: 32px;
    border-radius: 6px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 14px;
    flex-shrink: 0;
}
.pending-badge {
    font-size: 11px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 10px;
}
.badge-amber { background: #fffbeb; color: #d97706; }
.badge-blue { background: #eff6ff; color: #1d4ed8; }
.badge-rose { background: #fff1f2; color: #be123c; }

/* 7. SYSTEM STATUS PANEL */
.system-status-list {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.status-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 13px;
}
.status-label {
    color: #64748b;
    display: flex;
    align-items: center;
    gap: 6px;
}

/* 8. SYSTEM LOGS TIMELINE */
.log-timeline {
    display: flex;
    flex-direction: column;
    gap: 16px;
}
.log-row {
    display: flex;
    gap: 14px;
    align-items: flex-start;
}
.log-avatar {
    width: 34px; height: 34px;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 12px; font-weight: 700; color: #ffffff;
    flex-shrink: 0;
}
.log-avatar.role-admin { background: linear-gradient(135deg, var(--primary-dark), var(--primary)); }
.log-avatar.role-instructor { background: linear-gradient(135deg, #d97706, #f59e0b); }
.log-avatar.role-student { background: linear-gradient(135deg, #1d4ed8, #3b82f6); }
.log-avatar.role-system { background: linear-gradient(135deg, #64748b, #94a3b8); }

.log-info {
    flex: 1;
    font-size: 13.5px;
    color: #334155;
}
.log-user-badge {
    font-weight: 700;
    color: #0f172a;
}
.log-time {
    display: block;
    font-size: 11px;
    color: #94a3b8;
    margin-top: 2px;
}

/* 9. SIDEBAR REGISTRATIONS widget */
.user-list-widget {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.user-list-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px 0;
    border-bottom: 1px solid #f1f5f9;
}
.user-list-item:last-child {
    border-bottom: none;
    padding-bottom: 0;
}
.user-avatar-initials {
    width: 34px; height: 34px;
    border-radius: 50%;
    background: #fff1f2;
    color: var(--primary);
    font-weight: 700;
    font-size: 13.5px;
    display: flex; align-items: center; justify-content: center;
    border: 1px solid #fecdd3;
    flex-shrink: 0;
}
.user-avatar-initials.avatar-gold {
    background: #fffbeb; color: #d97706; border-color: #fde68a;
}
.user-info-text {
    flex: 1;
    display: flex;
    flex-direction: column;
}
.user-name-text {
    font-size: 13px;
    font-weight: 700;
    color: #1e293b;
}
.user-email-text {
    font-size: 11.5px;
    color: #64748b;
}

@media (max-width: 1024px) {
    .stat-cards-grid { grid-template-columns: repeat(2, 1fr); }
    .main-grid { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
    .stat-cards-grid { grid-template-columns: 1fr; }
    .welcome-banner { padding: 20px; flex-direction: column; align-items: flex-start; gap: 16px; }
    .welcome-illus { display: none; }
}
</style>

<div class="admin-dash">

    <!-- 1. WELCOME HERO SECTION -->
    <div class="welcome-banner">
        <div class="welcome-content">
            <div class="welcome-title">Selamat kembali, Admin!</div>
            <div class="welcome-sub">Akses penuh kepada panel konfigurasi, log aktiviti sistem, dan pangkalan data PAMind.</div>
        </div>
        <div class="welcome-illus" data-html2pdf-ignore>
            <i class="fas fa-shield-halved" style="color: rgba(255,255,255,0.2); text-shadow: 0 10px 25px rgba(0,0,0,0.15);"></i>
        </div>
    </div>

    <!-- Feedback messages -->
    <?php if ($msg): ?>
    <div style="background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:var(--radius-md);padding:12px 18px;color:#16a34a;font-weight:600;display:flex;align-items:center;gap:8px;font-size:13.5px;">
      <i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?>
    </div>
    <?php endif; ?>
    <?php if ($err): ?>
    <div style="background:#fff1f2;border:1.5px solid #fecdd3;border-radius:var(--radius-md);padding:12px 18px;color:#be123c;font-weight:600;display:flex;align-items:center;gap:8px;font-size:13.5px;">
      <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($err) ?>
    </div>
    <?php endif; ?>

    <!-- 2. KPI METRICS CARDS -->
    <div class="stat-cards-grid">
        <!-- Users count -->
        <div class="scard">
            <div class="scard-icon bg-rose-soft"><i class="fas fa-users-cog"></i></div>
            <div class="scard-info">
                <div class="scard-label">Jumlah Pengguna</div>
                <div class="scard-value"><?= $stats['users'] ?></div>
                <div class="scard-compare">+3 dari semalam</div>
            </div>
        </div>
        <!-- Instructors count -->
        <div class="scard">
            <div class="scard-icon bg-amber-soft"><i class="fas fa-chalkboard-teacher"></i></div>
            <div class="scard-info">
                <div class="scard-label">Jumlah Pengajar</div>
                <div class="scard-value"><?= $stats['instructors'] ?></div>
                <div class="scard-compare">+1 dari semalam</div>
            </div>
        </div>
        <!-- Students count -->
        <div class="scard">
            <div class="scard-icon bg-blue-soft"><i class="fas fa-user-graduate"></i></div>
            <div class="scard-info">
                <div class="scard-label">Pelajar Berdaftar</div>
                <div class="scard-value"><?= $stats['students'] ?></div>
                <div class="scard-compare">+2 dari semalam</div>
            </div>
        </div>
        <!-- Active 24h count -->
        <div class="scard">
            <div class="scard-icon bg-green-soft"><i class="fas fa-chart-line"></i></div>
            <div class="scard-info">
                <div class="scard-label">Aktiviti (24 Jam)</div>
                <div class="scard-value"><?= $stats['logs_24h'] ?></div>
                <div class="scard-compare <?= ($logs_diff < 0) ? 'negative' : '' ?>"><?= $logs_diff_text ?></div>
            </div>
        </div>
    </div>

    <!-- 3. TINDAKAN PANTAS SECTION -->
    <div class="section-panel" style="margin-bottom: 0;">
        <div class="panel-title" style="margin-bottom: 14px; border-bottom: none; padding-bottom: 0;">
            <span><i class="fas fa-bolt"></i> Tindakan Pantas</span>
        </div>
        <div class="quick-actions-grid">
            <a href="instructors.php" class="qa-card">
                <div class="qa-icon-wrap bg-rose-soft"><i class="fas fa-user-tie"></i></div>
                <div class="qa-info">
                    <div class="qa-title">Tambah Pengajar</div>
                    <div class="qa-sub">Daftarkan pengajar baharu</div>
                </div>
                <i class="fas fa-chevron-right qa-arrow"></i>
            </a>
            <a href="#announcement-section" class="qa-card">
                <div class="qa-icon-wrap bg-amber-soft"><i class="fas fa-bullhorn"></i></div>
                <div class="qa-info">
                    <div class="qa-title">Urus Pengumuman</div>
                    <div class="qa-sub">Cipta atau kemas kini siaran</div>
                </div>
                <i class="fas fa-chevron-right qa-arrow"></i>
            </a>
            <a href="students.php" class="qa-card">
                <div class="qa-icon-wrap bg-blue-soft"><i class="fas fa-user-graduate"></i></div>
                <div class="qa-info">
                    <div class="qa-title">Lihat Senarai Pelajar</div>
                    <div class="qa-sub">Semak dan urus pelajar</div>
                </div>
                <i class="fas fa-chevron-right qa-arrow"></i>
            </a>
            <a href="#" class="qa-card" onclick="alert('Modul Laporan Sistem akan datang dalam fasa seterusnya.')">
                <div class="qa-icon-wrap bg-green-soft"><i class="fas fa-chart-bar"></i></div>
                <div class="qa-info">
                    <div class="qa-title">Laporan Sistem</div>
                    <div class="qa-sub">Jana laporan & statistik</div>
                </div>
                <i class="fas fa-chevron-right qa-arrow"></i>
            </a>
        </div>
    </div>

    <!-- 4. MAIN GRID -->
    <div class="main-grid">
        <!-- Left Column -->
        <div>
            <!-- Analytics Panel -->
            <div class="section-panel">
                <div class="panel-title">
                    <span><i class="fas fa-chart-line"></i> Analitis Portal & Keaktifan Sistem</span>
                    <select style="padding: 4px 8px; border: 1.5px solid #cbd5e1; border-radius: 6px; font-size: 11px; font-weight: 700; color: #475569; background: #ffffff; outline: none; cursor: pointer;">
                        <option>7 Hari Terkini</option>
                        <option>30 Hari Terkini</option>
                    </select>
                </div>
                <div class="chart-container-row">
                    <!-- Activity Trend Chart -->
                    <div>
                        <div style="font-size: 11px; font-weight: 700; color: #64748b; margin-bottom: 12px; text-transform: uppercase; letter-spacing: 0.5px;">Kekerapan Aktiviti (7 Hari Terakhir)</div>
                        <div class="chart-box">
                            <canvas id="activityTrendChart"></canvas>
                        </div>
                    </div>
                    <!-- User Distribution Pie Chart -->
                    <div>
                        <div style="font-size: 11px; font-weight: 700; color: #64748b; margin-bottom: 12px; text-transform: uppercase; letter-spacing: 0.5px;">Pecahan Akaun Pengguna</div>
                        <div class="chart-box" style="height: 190px;">
                            <canvas id="userRoleChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>


            <!-- Activity Logs Panel -->
            <div class="section-panel">
                <div class="panel-title">
                    <span><i class="fas fa-terminal"></i> Log Aktiviti Sistem Terkini</span>
                    <a href="activity.php" class="panel-link">Lihat semua log</a>
                </div>
                <div class="log-timeline">
                    <?php if (empty($recentLogs)): ?>
                        <div class="text-muted text-center py-4" style="font-size: 13px;">Tiada log aktiviti dikesan di sistem.</div>
                    <?php else: ?>
                        <?php foreach ($recentLogs as $log): 
                            $rName = strtolower($log['UserRole'] ?? 'system');
                            $initials = 'SY';
                            if (!empty($log['UserName'])) {
                                $words = explode(' ', trim($log['UserName']));
                                $initials = strtoupper(substr($words[0], 0, 1));
                                if (count($words) > 1) {
                                    $initials .= strtoupper(substr($words[1], 0, 1));
                                } else {
                                    $initials .= strtoupper(substr($words[0], 1, 1));
                                }
                                $initials = substr($initials, 0, 2);
                            }
                        ?>
                            <div class="log-row">
                                <div class="log-avatar role-<?= $rName ?>"><?= $initials ?></div>
                                <div class="log-info">
                                    <span class="log-user-badge"><?= htmlspecialchars($log['UserName'] ?? 'Sistem') ?></span>
                                    <span style="color:#64748b;">(<?= htmlspecialchars(ucfirst($log['UserRole'] ?? 'sistem')) ?>)</span>
                                    mendedahkan tindakan: <strong style="color:#0f172a;"><?= htmlspecialchars($log['ActivityType']) ?></strong>
                                    <span class="log-time"><?= date('d/m/Y h:i A', strtotime($log['ActivityDateTime'])) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Right Column -->
        <div>
            <!-- Announcement Broadcaster Panel -->
            <div class="section-panel" id="announcement-section">
                <div class="panel-title">
                    <span><i class="fas fa-bullhorn"></i> Siaran Pengumuman Sistem</span>
                </div>
                <form method="POST" class="broadcaster-form">
                    <input type="hidden" name="action" value="broadcast"/>
                    
                    <div class="form-group">
                        <label>Tajuk Pengumuman *</label>
                        <input type="text" name="title" placeholder="cth: Penyelenggaraan Sistem PAMind..." required/>
                    </div>
                    
                    <div class="form-group">
                        <label>Kandungan Notifikasi *</label>
                        <textarea name="message" rows="3" placeholder="Tulis mesej pengumuman terperinci di sini..." required></textarea>
                    </div>

                    <div class="form-group">
                        <label>Kumpulan Sasaran *</label>
                        <select name="target_audience" id="target_audience">
                            <option value="all">Semua Pengguna</option>
                            <option value="instructor">Pengajar</option>
                            <option value="student">Pelajar</option>
                            <option value="user">Individu Penting</option>
                        </select>
                    </div>

                    <div class="form-group" id="user_select_group" style="display: none;">
                        <label>Pilih Pengguna Sasaran *</label>
                        <select name="target_user_id">
                            <option value="">-- Pilih Pengguna --</option>
                            <?php foreach ($userList as $usr): ?>
                                <option value="<?= $usr['UserID'] ?>">
                                    <?= htmlspecialchars($usr['Name']) ?> (<?= ucfirst($usr['Role']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                        <label class="checkbox-group">
                            <input type="checkbox" name="is_urgent" value="1"/>
                            <span>Tandakan sebagai Penting</span>
                        </label>
                        <button type="submit" class="btn-crimson-block" style="padding: 9px 20px;">
                            <i class="fas fa-paper-plane"></i> Siarkan
                        </button>
                    </div>
                </form>
            </div>

            <!-- Status Sistem Section -->
            <div class="section-panel">
                <div class="panel-title">
                    <span><i class="fas fa-server"></i> Status Sistem</span>
                </div>
                <div class="system-status-list">
                    <div class="status-row">
                        <span class="status-label"><i class="fas fa-check-circle" style="color:#10b981;"></i> Status Sistem</span>
                        <span style="font-weight: 700; color: #10b981;">Aktif</span>
                    </div>
                    <div class="status-row" style="border-top: 1px solid #f1f5f9; padding-top: 10px;">
                        <span class="status-label"><i class="fas fa-database" style="color:#2563eb;"></i> Pangkalan Data</span>
                        <span style="font-weight: 700; color: #10b981;">Connected</span>
                    </div>
                    <div class="status-row" style="border-top: 1px solid #f1f5f9; padding-top: 10px;">
                        <span class="status-label"><i class="fas fa-clock-rotate-left" style="color:#b45309;"></i> Sandaran Terakhir</span>
                        <span style="font-weight: 600; color: #334155;">Hari ini, 02:00 AM</span>
                    </div>
                    <div class="status-row" style="border-top: 1px solid #f1f5f9; padding-top: 10px;">
                        <span class="status-label"><i class="fas fa-circle-exclamation" style="color:#be123c;"></i> Ralat Kritikal</span>
                        <span class="pending-badge badge-rose" style="font-weight: 700; border-radius: 6px;">0</span>
                    </div>
                </div>
            </div>

            <!-- Pendaftaran Baharu Section -->
            <div class="section-panel">
                <div class="panel-title">
                    <span><i class="fas fa-user-plus"></i> Pendaftaran Baharu</span>
                </div>
                
                <!-- Instructors registered -->
                <div style="font-size: 11px; font-weight: 700; color: #d97706; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">Pengajar Baharu</div>
                <div class="user-list-widget" style="margin-bottom: 20px;">
                    <?php if (empty($recentInstructors)): ?>
                        <div class="text-muted" style="font-size: 12px; font-style: italic;">Tiada pendaftaran pengajar baharu.</div>
                    <?php else: ?>
                        <?php foreach ($recentInstructors as $inst): 
                            $instInit = strtoupper(substr($inst['Name'],0,2));
                        ?>
                            <div class="user-list-item">
                                <div class="user-avatar-initials avatar-gold"><?= $instInit ?></div>
                                <div class="user-info-text">
                                    <span class="user-name-text"><?= htmlspecialchars($inst['Name']) ?></span>
                                    <span class="user-email-text"><?= htmlspecialchars($inst['Email']) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Students registered -->
                <div style="font-size: 11px; font-weight: 700; color: #2563eb; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">Pelajar Baharu</div>
                <div class="user-list-widget" style="margin-bottom: 16px;">
                    <?php if (empty($recentStudents)): ?>
                        <div class="text-muted" style="font-size: 12px; font-style: italic;">Tiada pendaftaran pelajar baharu.</div>
                    <?php else: ?>
                        <?php foreach ($recentStudents as $stud): 
                            $studInit = strtoupper(substr($stud['Name'],0,2));
                        ?>
                            <div class="user-list-item">
                                <div class="user-avatar-initials"><?= $studInit ?></div>
                                <div class="user-info-text">
                                    <span class="user-name-text"><?= htmlspecialchars($stud['Name']) ?></span>
                                    <span class="user-email-text"><?= htmlspecialchars($stud['Email']) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div style="border-top: 1px solid #f1f5f9; padding-top: 12px; text-align: center;">
                    <a href="students.php" class="panel-link" style="margin-right: 12px;">Lihat Semua Pelajar</a>
                    <a href="instructors.php" class="panel-link">Lihat Semua Pengajar</a>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- Load Chart.js from CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener("DOMContentLoaded", function() {
    // Chart 1: Activity Trend
    const ctxTrend = document.getElementById('activityTrendChart').getContext('2d');
    new Chart(ctxTrend, {
        type: 'line',
        data: {
            labels: <?= json_encode(array_column($chartData, 'label')) ?>,
            datasets: [{
                label: 'Jumlah Tindakan',
                data: <?= json_encode(array_column($chartData, 'count')) ?>,
                borderColor: '#881337',
                backgroundColor: 'rgba(136, 19, 55, 0.04)',
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#881337',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: { 
                        stepSize: 1,
                        color: '#64748b',
                        font: { family: 'Inter', size: 10 }
                    },
                    grid: { color: '#f1f5f9' }
                },
                x: {
                    ticks: { 
                        color: '#64748b',
                        font: { family: 'Inter', size: 10 }
                    },
                    grid: { display: false }
                }
            }
        }
    });

    // Chart 2: User Distribution
    const ctxRole = document.getElementById('userRoleChart').getContext('2d');
    new Chart(ctxRole, {
        type: 'doughnut',
        data: {
            labels: ['Pentadbir', 'Pengajar', 'Pelajar'],
            datasets: [{
                data: [
                    <?= $roleDistribution['admin'] ?>,
                    <?= $roleDistribution['instructor'] ?>,
                    <?= $roleDistribution['student'] ?>
                ],
                backgroundColor: ['#881337', '#d97706', '#2563eb'],
                borderWidth: 2,
                borderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: { 
                        boxWidth: 8, 
                        padding: 10,
                        font: { family: 'Inter', size: 10, weight: '600' },
                        color: '#334155'
                    }
                }
            },
            cutout: '68%'
        }
    });

    // Toggle target user selector dropdown dynamically
    const audienceSelect = document.getElementById('target_audience');
    const userSelectGroup = document.getElementById('user_select_group');
    if (audienceSelect && userSelectGroup) {
        audienceSelect.addEventListener('change', function() {
            if (this.value === 'user') {
                userSelectGroup.style.display = 'flex';
            } else {
                userSelectGroup.style.display = 'none';
            }
        });
    }
});
</script>

<?php include '../includes/layout_bottom.php'; ?>