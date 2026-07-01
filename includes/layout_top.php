<?php
/**
 * Shared sidebar layout component --- Premium Dark Theme v2
 * Usage: include with $role, $pageName, $menuItems, $accentColor, $accentGrad set
 */

// Standardized menus per role to ensure consistency and fix translation / broken link bugs
if (isset($role)) {
    if ($role === 'student') {
        $menuItems = [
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
            'Kemajuan' => [
                ['label' => 'Keputusan & Gred', 'icon' => 'fas fa-chart-bar',        'href' => 'grades.php'],
                ['label' => 'Ujian Pelajaran',  'icon' => 'fas fa-file-signature',   'href' => 'tests.php'],
                ['label' => 'Permainan',        'icon' => 'fas fa-gamepad',          'href' => 'games.php'],
            ],
        ];
    } elseif ($role === 'instructor') {
        $menuItems = [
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
                ['label' => 'Analitik Prestasi Pelajar', 'icon' => 'fas fa-chart-line', 'href' => 'reports.php'],
                ['label' => 'Pengumuman',       'icon' => 'fas fa-bell',             'href' => 'notifications.php'],
            ],
        ];
    } elseif ($role === 'admin') {
        $menuItems = [
            'Utama' => [
                ['label' => 'Papan Pemuka',   'icon' => 'fas fa-chart-pie',         'href' => 'dashboard.php'],
                ['label' => 'Senarai Pelajar',    'icon' => 'fas fa-user-graduate',     'href' => 'students.php'],
                ['label' => 'Senarai Pengajar', 'icon' => 'fas fa-chalkboard-teacher', 'href' => 'instructors.php'],
            ],
            'Sistem' => [
                ['label' => 'Log Aktiviti', 'icon' => 'fas fa-clock-rotate-left', 'href' => 'activity.php'],
                ['label' => 'Forum Perbincangan',  'icon' => 'fas fa-comments',          'href' => 'discussion.php'],
            ],
        ];
    }
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ensure db connection is active
if (!isset($conn)) {
    $dbPath = str_repeat('../', substr_count($_SERVER['PHP_SELF'], '/') - 2) . 'auth/db.php';
    if (file_exists($dbPath)) {
        require_once $dbPath;
    }
}

$unreadCount = 0;
$notifications = [];

if (isset($_SESSION['user_id']) && isset($conn)) {
    $userId = (int)$_SESSION['user_id'];
    $userRole = $_SESSION['role'] ?? 'student';
    
    // Fetch unread count
    $stmtCount = $conn->prepare("
        SELECT COUNT(*) AS unread_count
        FROM notification n
        LEFT JOIN notification_read r ON n.NotificationID = r.NotificationID AND r.UserID = ?
        WHERE r.NotificationID IS NULL
          AND (
              n.TargetAudience = 'all'
              OR (n.TargetAudience = 'student' AND ? = 'student')
              OR (n.TargetAudience = 'instructor' AND ? = 'instructor')
              OR (n.TargetAudience = 'user' AND n.TargetUserID = ?)
          )
    ");
    if ($stmtCount) {
        $stmtCount->bind_param("issi", $userId, $userRole, $userRole, $userId);
        $stmtCount->execute();
        $resCount = $stmtCount->get_result();
        if ($resCount) {
            $row = $resCount->fetch_assoc();
            $unreadCount = (int)($row['unread_count'] ?? 0);
        }
        $stmtCount->close();
    }
    
    // Fetch latest 5 notifications
    $stmtNotif = $conn->prepare("
        SELECT n.*, 
               r.NotificationID AS ReadStatusID,
               u.Name AS SenderName
        FROM notification n
        LEFT JOIN notification_read r ON n.NotificationID = r.NotificationID AND r.UserID = ?
        LEFT JOIN users u ON n.SenderUserID = u.UserID
        WHERE (
              n.TargetAudience = 'all'
              OR (n.TargetAudience = 'student' AND ? = 'student')
              OR (n.TargetAudience = 'instructor' AND ? = 'instructor')
              OR (n.TargetAudience = 'user' AND n.TargetUserID = ?)
        )
        ORDER BY n.CreatedDate DESC, n.NotificationID DESC
        LIMIT 5
    ");
    if ($stmtNotif) {
        $stmtNotif->bind_param("issi", $userId, $userRole, $userRole, $userId);
        $stmtNotif->execute();
        $resNotif = $stmtNotif->get_result();
        if ($resNotif) {
            while ($row = $resNotif->fetch_assoc()) {
                $notifications[] = $row;
            }
        }
        $stmtNotif->close();
    }
}

if (!function_exists('getFormattedTime')) {
    function getFormattedTime($datetime) {
        $time = strtotime($datetime);
        $diff = time() - $time;
        if ($diff < 60) {
            return 'Baru sahaja';
        } elseif ($diff < 3600) {
            $mins = round($diff / 60);
            return $mins . ' minit lepas';
        } elseif ($diff < 86400) {
            $hours = round($diff / 3600);
            return $hours . ' jam lepas';
        } else {
            return date('d/m/Y H:i', $time);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title><?= htmlspecialchars($pageName) ?> --- PAMind</title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
  /* Role accent --- overridden per-role via PHP */
  --accent:        <?= $accentColor ?>;
  --accent-grad:   <?= $accentGrad ?>;
  --accent-rgb:    <?= $accentRgb ?? '37,99,235' ?>;

  /* Sidebar dark palette */
  --sidebar-bg:    #0f172a;
  --sidebar-bg2:   #1e293b;
  --sidebar-border:#1e293b;
  --sidebar-hover: rgba(255,255,255,.06);
  --sidebar-active:rgba(255,255,255,.10);

  /* Page background */
  --bg:            #f0f4f8;
  --bg-2:          #e8edf4;
  --card-bg:       #ffffff;
  --card-bg2:      #f8fafc;

  /* Borders */
  --border:        #e2e8f0;
  --border-soft:   #edf2f7;

  /* Text */
  --text-1:        #0f172a;
  --text-2:        #64748b;
  --text-3:        #94a3b8;
  --text-sidebar:  #94a3b8;
  --text-sidebar-active: #f1f5f9;

  /* Sizing */
  --sidebar-w:     256px;
  --topbar-h:      64px;
  --radius:        12px;
  --radius-sm:     8px;
  --trans:         .2s ease;

  /* Shadows */
  --shadow-sm:     0 1px 3px rgba(0,0,0,.08), 0 1px 2px rgba(0,0,0,.05);
  --shadow-md:     0 4px 16px rgba(0,0,0,.10);
  --shadow-lg:     0 10px 32px rgba(0,0,0,.14);
  --shadow-accent: 0 4px 20px rgba(var(--accent-rgb), .35);
}

html, body {
  height: 100%;
  font-family: 'Inter', sans-serif;
  background: var(--bg);
  color: var(--text-1);
  -webkit-font-smoothing: antialiased;
}

/* Scrollbar */
::-webkit-scrollbar { width: 5px; }
::-webkit-scrollbar-track { background: #f0f4f8; }
::-webkit-scrollbar-thumb { background: #cbd5e0; border-radius: 3px; }
::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

/* -- Layout -- */
.layout { display: flex; height: 100vh; overflow: hidden; }

/* ═══════════════════════════════
   SIDEBAR --- dark premium
   ═══════════════════════════════ */
.sidebar {
  width: var(--sidebar-w);
  background: var(--sidebar-bg);
  display: flex;
  flex-direction: column;
  transition: width var(--trans);
  flex-shrink: 0;
  overflow: hidden;
  z-index: 100;
  box-shadow: 4px 0 24px rgba(0,0,0,.18);
  position: relative;
}
.sidebar::after {
  content: '';
  position: absolute;
  top: 0; right: 0; bottom: 0;
  width: 1px;
  background: linear-gradient(180deg, rgba(255,255,255,.08) 0%, rgba(255,255,255,.02) 100%);
}
.sidebar.collapsed { width: 64px; }

/* Brand */
.sidebar-brand {
  padding: 0 16px;
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: var(--topbar-h);
  flex-shrink: 0;
  border-bottom: 1px solid rgba(255,255,255,.06);
}
.brand-logo {
  width: 36px; height: 36px;
  background: var(--accent-grad);
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 16px;
  color: #fff;
  flex-shrink: 0;
  box-shadow: 0 3px 12px rgba(var(--accent-rgb),.45);
  transition: box-shadow var(--trans);
}
.brand-text { overflow: hidden; transition: opacity var(--trans), width var(--trans); white-space: nowrap; }
.brand-text h2 {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: 15px; font-weight: 800;
  color: #f1f5f9;
  letter-spacing: -.02em;
}
.brand-text span { font-size: 11px; color: #475569; font-weight: 500; }
.sidebar.collapsed .brand-text { opacity: 0; width: 0; }

/* Nav */
.sidebar-nav {
  flex: 1;
  overflow-y: auto;
  padding: 12px 10px;
  scrollbar-width: thin;
  scrollbar-color: rgba(255,255,255,.08) transparent;
}
.sidebar-nav::-webkit-scrollbar { width: 3px; }
.sidebar-nav::-webkit-scrollbar-thumb { background: rgba(255,255,255,.08); border-radius: 2px; }

.nav-label {
  font-size: 9.5px;
  font-weight: 700;
  color: #334155;
  text-transform: uppercase;
  letter-spacing: 1px;
  padding: 14px 10px 5px;
  white-space: nowrap;
  overflow: hidden;
  transition: opacity var(--trans);
}
.sidebar.collapsed .nav-label { opacity: 0; }

.nav-item {
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 9px 10px;
  border-radius: 8px;
  color: var(--text-sidebar);
  text-decoration: none;
  font-size: 13.5px;
  font-weight: 500;
  transition: all var(--trans);
  white-space: nowrap;
  margin-bottom: 1px;
  position: relative;
  cursor: pointer;
}
.nav-item:hover {
  background: var(--sidebar-hover);
  color: #e2e8f0;
}
.nav-item.active {
  background: var(--accent-grad);
  color: #fff;
  font-weight: 600;
  box-shadow: 0 2px 10px rgba(var(--accent-rgb),.35);
}
.nav-item.active i { color: #fff; }
.nav-item i.nav-icon {
  font-size: 14px;
  flex-shrink: 0;
  width: 18px;
  text-align: center;
  color: #475569;
  transition: color var(--trans);
}
.nav-item:hover i.nav-icon { color: #94a3b8; }
.nav-item .lbl { flex: 1; overflow: hidden; transition: opacity var(--trans); }
.nav-item .chevron { font-size: 10px; transition: transform var(--trans); }
.nav-item.open .chevron { transform: rotate(180deg); }

.sidebar.collapsed .nav-item .lbl,
.sidebar.collapsed .nav-item .chevron { opacity: 0; width: 0; overflow: hidden; }

/* Submenu */
.submenu {
  display: none;
  flex-direction: column;
  padding-left: 32px;
  margin-bottom: 4px;
}
.submenu.open { display: flex; }
.submenu-item {
  display: flex;
  align-items: center;
  padding: 8px 10px;
  color: var(--text-sidebar);
  text-decoration: none;
  font-size: 12.5px;
  font-weight: 500;
  border-radius: 6px;
  transition: all var(--trans);
  margin-bottom: 1px;
  white-space: nowrap;
}
.submenu-item:hover { color: #fff; background: rgba(255,255,255,0.04); }
.submenu-item.active { color: #fff; font-weight: 600; }
.sidebar.collapsed .submenu { display: none !important; }

/* Sidebar footer / user card */
.sidebar-footer {
  padding: 12px;
  border-top: 1px solid rgba(255,255,255,.06);
  flex-shrink: 0;
}
.user-card {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px;
  border-radius: 10px;
  background: rgba(255,255,255,.05);
  cursor: pointer;
  transition: background var(--trans);
}
.user-card:hover { background: rgba(255,255,255,.09); }
.user-card-link {
  display: flex; align-items: center; gap: 10px;
  flex: 1; text-decoration: none; color: inherit; overflow: hidden;
}
.user-avatar {
  width: 34px; height: 34px;
  border-radius: 50%;
  background: var(--accent-grad);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  font-weight: 800;
  color: #fff;
  flex-shrink: 0;
  box-shadow: 0 2px 8px rgba(var(--accent-rgb),.4);
}
.user-info { overflow: hidden; flex: 1; }
.user-info strong {
  display: block; font-size: 12.5px;
  color: #e2e8f0; white-space: nowrap;
  overflow: hidden; text-overflow: ellipsis;
}
.user-info small { font-size: 10.5px; color: #475569; }
.sidebar.collapsed .user-info { display: none; }
.logout-btn {
  color: #475569;
  font-size: 14px;
  cursor: pointer;
  transition: all var(--trans);
  padding: 5px;
  border-radius: 6px;
  flex-shrink: 0;
  text-decoration: none;
}
.logout-btn:hover { color: #f87171; background: rgba(248,113,113,.12); }
.sidebar.collapsed .logout-btn { display: none; }

/* ═══════════════════════════════
   MAIN AREA
   ═══════════════════════════════ */
.main { flex: 1; display: flex; flex-direction: column; overflow: hidden; }

/* Topbar */
.topbar {
  height: var(--topbar-h);
  background: #ffffff;
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  padding: 0 22px;
  gap: 14px;
  flex-shrink: 0;
  box-shadow: 0 1px 4px rgba(0,0,0,.06);
  position: relative;
  z-index: 10;
}
.toggle-btn {
  width: 34px; height: 34px;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 8px;
  color: var(--text-2);
  font-size: 14px;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  transition: all var(--trans);
}
.toggle-btn:hover { background: var(--border); color: var(--text-1); }
.topbar-title {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: 17px; font-weight: 700;
  color: var(--text-1); flex: 1;
  letter-spacing: -.02em;
}
.topbar-search {
  display: flex; align-items: center; background: #f1f5f9; border-radius: 30px; padding: 8px 16px; flex: 1; max-width: 400px;
}
.topbar-search input {
  border: none; background: transparent; outline: none; font-size: 13.5px; color: #1a202c; width: 100%; margin-left: 10px; font-family: 'Inter', sans-serif;
}
.topbar-right { display: flex; align-items: center; gap: 10px; flex: 1; justify-content: flex-end; }

/* Role pill */
.role-pill {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 6px 14px 6px 8px;
  border-radius: 100px;
  background: var(--bg);
  border: 1.5px solid var(--border);
  text-decoration: none;
  transition: all var(--trans);
}
.role-pill:hover { border-color: var(--accent); background: rgba(var(--accent-rgb),.05); }
.role-pill-avatar {
  width: 26px; height: 26px;
  border-radius: 50%;
  background: var(--accent-grad);
  display: flex; align-items: center; justify-content: center;
  font-size: 10px; font-weight: 800; color: #fff;
  box-shadow: 0 1px 6px rgba(var(--accent-rgb),.4);
}
.role-pill-name {
  font-size: 12.5px; font-weight: 700;
  color: var(--text-2);
  max-width: 120px; overflow: hidden;
  text-overflow: ellipsis; white-space: nowrap;
}
.role-pill-badge {
  font-size: 10px; font-weight: 700;
  text-transform: uppercase; letter-spacing: .4px;
  color: var(--accent);
  background: rgba(var(--accent-rgb), .1);
  padding: 2px 8px;
  border-radius: 20px;
  border: 1px solid rgba(var(--accent-rgb), .2);
}

.notif-btn {
  width: 34px; height: 34px;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 8px;
  color: var(--text-2);
  font-size: 14px;
  cursor: pointer;
  display: flex; align-items: center; justify-content: center;
  transition: all var(--trans);
  position: relative;
  text-decoration: none;
}
.notif-btn:hover { background: var(--border); color: var(--text-1); }
.notif-dot {
  position: absolute;
  top: 7px; right: 7px;
  width: 6px; height: 6px;
  background: #ef4444;
  border-radius: 50%;
  border: 1.5px solid #fff;
}

/* ═══════════════════════════════
   PAGE CONTENT --- textured bg
   ═══════════════════════════════ */
.page-content {
  flex: 1;
  overflow-y: auto;
  padding: 24px;
  background: var(--bg);
  background-image:
    radial-gradient(circle at 20% 0%, rgba(var(--accent-rgb),.05) 0%, transparent 45%),
    radial-gradient(circle at 85% 90%, rgba(var(--accent-rgb),.04) 0%, transparent 40%);
}

/* ═══════════════════════════════
   STAT CARDS --- elevated glass
   ═══════════════════════════════ */
.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 16px;
  margin-bottom: 24px;
}
.stat-card {
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 20px;
  position: relative;
  overflow: hidden;
  transition: transform var(--trans), box-shadow var(--trans);
  box-shadow: var(--shadow-sm);
}
.stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); }
.stat-card::after {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 3px;
  background: var(--card-accent, var(--accent-grad));
  border-radius: var(--radius) var(--radius) 0 0;
}
/* Subtle shimmer bg */
.stat-card::before {
  content: '';
  position: absolute;
  top: -40px; right: -40px;
  width: 100px; height: 100px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(var(--accent-rgb),.06) 0%, transparent 65%);
  pointer-events: none;
}
.stat-icon {
  width: 44px; height: 44px;
  border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  font-size: 18px;
  margin-bottom: 14px;
}
.stat-value {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: 30px; font-weight: 800;
  color: var(--text-1); line-height: 1;
  margin-bottom: 5px;
  letter-spacing: -.03em;
}
.stat-label { font-size: 12.5px; color: var(--text-2); font-weight: 500; }
.stat-change {
  position: absolute;
  top: 18px; right: 18px;
  font-size: 11px; font-weight: 600;
  display: flex; align-items: center; gap: 3px;
}
.stat-change.up   { color: #16a34a; }
.stat-change.down { color: #dc2626; }

/* ═══════════════════════════════
   SECTION CARDS
   ═══════════════════════════════ */
.section-card {
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  overflow: hidden;
  margin-bottom: 18px;
  box-shadow: var(--shadow-sm);
  transition: box-shadow var(--trans);
}
.section-card:hover { box-shadow: var(--shadow-md); }

.section-header {
  padding: 16px 20px;
  border-bottom: 1px solid var(--border-soft);
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: linear-gradient(135deg, #fafbfc 0%, #f4f7f9 100%);
}
.section-header h3 {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: 14.5px; font-weight: 700;
  color: var(--text-1);
  letter-spacing: -.01em;
}
.section-header .sub { font-size: 12px; color: var(--text-2); margin-top: 2px; }
.section-body { padding: 18px 20px; }

/* -- Table -- */
.data-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.data-table th {
  text-align: left;
  color: var(--text-2);
  font-size: 10.5px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .7px;
  padding: 10px 14px;
  border-bottom: 1px solid var(--border);
  background: #f8fafc;
}
.data-table td {
  padding: 12px 14px;
  border-bottom: 1px solid var(--border-soft);
  color: var(--text-1);
  vertical-align: middle;
}
.data-table tr:last-child td { border-bottom: none; }
.data-table tr:hover td { background: rgba(var(--accent-rgb), .03); }

/* -- Badges -- */
.badge {
  display: inline-block;
  font-size: 11px; font-weight: 600;
  padding: 3px 9px; border-radius: 12px;
  letter-spacing: .2px;
}
.badge-green  { background: #f0fdf4; color: #16a34a; border: 1px solid #bbf7d0; }
.badge-blue   { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; }
.badge-violet { background: #faf5ff; color: #7c3aed; border: 1px solid #ddd6fe; }
.badge-amber  { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
.badge-red    { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }

/* -- Avatars -- */
.avatar-sm {
  width: 30px; height: 30px;
  border-radius: 50%;
  display: inline-flex; align-items: center; justify-content: center;
  font-size: 11px; font-weight: 700;
  color: #fff; flex-shrink: 0;
}

/* -- Progress bar -- */
.progress-bar-wrap { height: 6px; background: #e2e8f0; border-radius: 3px; overflow: hidden; }
.progress-bar-fill { height: 100%; border-radius: 3px; background: var(--accent-grad); transition: width .6s ease; }

/* -- 2-col grid -- */
.grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }

/* ═══════════════════════════════
   RESPONSIVE
   ═══════════════════════════════ */
@media (max-width: 768px) {
  .sidebar {
    position: fixed; top: 0; left: -260px; height: 100%;
    transition: left var(--trans);
    box-shadow: var(--shadow-lg);
  }
  .sidebar.mobile-open { left: 0; }
  .sidebar.collapsed { width: 256px; }
  .grid-2 { grid-template-columns: 1fr; }
  .stats-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 480px) {
  .stats-grid { grid-template-columns: 1fr; }
  .page-content { padding: 14px; }
  .role-pill-name { display: none; }
}

/* --- Notifications Dropdown Styles --- */
.notif-dropdown {
  position: absolute;
  top: 45px;
  right: 0;
  width: 350px;
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: 12px;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
  z-index: 1000;
  display: none;
  flex-direction: column;
  overflow: hidden;
  font-family: 'Inter', sans-serif;
  text-align: left;
}
.notif-dropdown.show {
  display: flex;
}
.notif-header {
  padding: 12px 16px;
  border-bottom: 1px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: space-between;
}
.notif-title {
  font-size: 14px;
  font-weight: 600;
  color: var(--text-1);
}
.notif-clear-all {
  font-size: 12px;
  color: var(--accent);
  text-decoration: none;
  font-weight: 500;
  cursor: pointer;
}
.notif-clear-all:hover {
  text-decoration: underline;
}
.notif-list {
  max-height: 320px;
  overflow-y: auto;
}
.notif-item {
  padding: 12px 16px;
  border-bottom: 1px solid var(--border);
  display: flex;
  gap: 12px;
  text-decoration: none;
  color: inherit;
  transition: background 0.2s;
  cursor: pointer;
  position: relative;
}
.notif-item:last-child {
  border-bottom: none;
}
.notif-item:hover {
  background: var(--bg);
}
.notif-item.unread {
  background: rgba(var(--accent-rgb), 0.03);
}
.notif-item.unread::before {
  content: '';
  position: absolute;
  left: 6px;
  top: 50%;
  transform: translateY(-50%);
  width: 6px;
  height: 6px;
  background: #ef4444;
  border-radius: 50%;
}
.notif-icon-wrapper {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.notif-icon-assignment {
  background: rgba(245, 158, 11, 0.1);
  color: #d97706;
}
.notif-icon-exam {
  background: rgba(239, 68, 68, 0.1);
  color: #dc2626;
}
.notif-icon-notice {
  background: rgba(16, 185, 129, 0.1);
  color: #059669;
}
.notif-content {
  flex: 1;
  min-width: 0;
}
.notif-item-title {
  font-size: 13px;
  font-weight: 600;
  color: var(--text-1);
  margin-bottom: 2px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.notif-item-msg {
  font-size: 12px;
  color: var(--text-2);
  line-height: 1.4;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  margin-bottom: 4px;
}
.notif-item-meta {
  font-size: 11px;
  color: var(--text-3);
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.notif-urgent-badge {
  background: rgba(239, 68, 68, 0.1);
  color: #ef4444;
  padding: 1px 4px;
  border-radius: 4px;
  font-size: 9px;
  font-weight: bold;
}
.notif-empty {
  padding: 30px 16px;
  text-align: center;
  color: var(--text-3);
  font-size: 13px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
}
.notif-empty i {
  font-size: 24px;
  color: var(--text-3);
}
</style>
</head>
<body>
<div class="layout" id="app-layout">

  <!-- Sidebar -->
  <aside class="sidebar" id="sidebar">
    <!-- Sidebar Top Profile (Replacing Brand) -->
    <div class="sidebar-top-profile" style="padding: 32px 16px 24px; display: flex; flex-direction: column; align-items: center; text-align: center; border-bottom: 1px solid rgba(255,255,255,.06); gap: 16px; margin-bottom: 8px;">
      <?php if (!empty($_SESSION['profile_picture'])): ?>
        <img src="<?= str_repeat('../', substr_count($_SERVER['PHP_SELF'],'/') - 2) ?><?= htmlspecialchars($_SESSION['profile_picture']) ?>" style="width: 84px; height: 84px; border-radius: 50%; object-fit: cover; background: #e2e8f0;" />
      <?php else: ?>
        <div style="width: 84px; height: 84px; border-radius: 50%; background: #cbd5e1; color: #64748b; display: flex; align-items: center; justify-content: center; font-size: 32px; font-weight: bold;">
          <?= strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)) ?>
        </div>
      <?php endif; ?>
      <div class="brand-text">
        <div style="font-size: 11px; font-weight: 600; color: #64748b; letter-spacing: 1px; margin-bottom: 4px; text-transform: uppercase;">Selamat Datang</div>
        <div style="font-size: 14px; font-weight: 800; color: #f8fafc; text-transform: uppercase; line-height: 1.4;"><?= htmlspecialchars($_SESSION['user_name'] ?? 'PELAJAR') ?></div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <?php foreach ($menuItems as $section => $items): ?>
      <div class="nav-label"><?= htmlspecialchars($section) ?></div>
      <?php foreach ($items as $index => $item): 
          $hasChildren = isset($item['children']) && is_array($item['children']);
          // Check if any child is currently active to auto-open the accordion
          $isActiveOrHasActiveChild = ($item['label'] === $activeMenu);
          if ($hasChildren) {
              foreach ($item['children'] as $child) {
                  $isChildActive = ($child['label'] === $activeMenu) || 
                                   ($child['label'] === 'Notes' && $activeMenu === 'Study Notes') ||
                                   ($child['label'] === 'Study Notes' && $activeMenu === 'Notes') ||
                                   ($child['label'] === 'Nota Rujukan' && $activeMenu === 'Study Notes') ||
                                   ($child['label'] === 'Notes' && $activeMenu === 'Nota Rujukan');
                  if ($isChildActive) {
                      $isActiveOrHasActiveChild = true;
                      break;
                  }
              }
          }
      ?>
      <?php if ($hasChildren): ?>
        <div class="nav-item has-submenu <?= $isActiveOrHasActiveChild ? 'open' : '' ?>" onclick="this.classList.toggle('open'); this.nextElementSibling.classList.toggle('open');">
          <i class="<?= htmlspecialchars($item['icon']) ?> nav-icon"></i>
          <span class="lbl"><?= htmlspecialchars($item['label']) ?></span>
          <i class="fas fa-chevron-down chevron"></i>
        </div>
        <div class="submenu <?= $isActiveOrHasActiveChild ? 'open' : '' ?>">
          <?php foreach ($item['children'] as $child): 
              $isChildActive = ($child['label'] === $activeMenu) || 
                               ($child['label'] === 'Notes' && $activeMenu === 'Study Notes') ||
                               ($child['label'] === 'Study Notes' && $activeMenu === 'Notes') ||
                               ($child['label'] === 'Nota Rujukan' && $activeMenu === 'Study Notes') ||
                               ($child['label'] === 'Notes' && $activeMenu === 'Nota Rujukan');
          ?>
            <a href="<?= htmlspecialchars($child['href']) ?>" class="submenu-item <?= $isChildActive ? 'active' : '' ?>">
              <?= htmlspecialchars($child['label']) ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <a href="<?= htmlspecialchars($item['href']) ?>"
           class="nav-item <?= ($item['label'] === $activeMenu) ? 'active' : '' ?>">
          <i class="<?= htmlspecialchars($item['icon']) ?> nav-icon"></i>
          <span class="lbl"><?= htmlspecialchars($item['label']) ?></span>
        </a>
      <?php endif; ?>
      <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
      <div class="user-card" style="justify-content: center;">
        <a href="<?= str_repeat('../', substr_count($_SERVER['PHP_SELF'],'/') - 2) ?>auth/logout.php"
           class="logout-btn" title="Log keluar" style="width: 100%; text-align: center; background: rgba(248,113,113,.1); color: #f87171; padding: 10px; border-radius: 8px;">
          <i class="fas fa-sign-out-alt"></i> Log Keluar
        </a>
      </div>
    </div>
  </aside>

  <!-- Main -->
  <div class="main">
    <!-- Topbar -->
    <?php
    $daysMalay = ['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'];
    $monthsMalay = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    $dayName = $daysMalay[date('w')];
    $monthName = $monthsMalay[(int)date('n')];
    $currentDateMalay = $dayName . ', ' . date('d') . ' ' . $monthName . ' ' . date('Y');
    ?>
    <header class="topbar">
      <button class="toggle-btn" onclick="toggleSidebar()" title="Toggle sidebar">
        <i class="fas fa-bars"></i>
      </button>
      <div class="topbar-title" style="flex: none; margin-right: 20px; min-width: max-content;"><?= htmlspecialchars($pageTitle ?? $pageName) ?></div>
      <div class="topbar-date" style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 700; color: var(--text-2); background: rgba(var(--accent-rgb), 0.05); padding: 8px 16px; border-radius: 30px; border: 1px solid rgba(var(--accent-rgb), 0.15); margin-left: 10px;">
        <i class="far fa-calendar-alt" style="color: var(--accent);"></i>
        <span><?= $currentDateMalay ?></span>
      </div>
      <div class="topbar-right">
        <a href="profile.php" class="role-pill" title="Kemaskini profil">
          <?php if (!empty($_SESSION['profile_picture'])): ?>
            <img src="<?= str_repeat('../', substr_count($_SERVER['PHP_SELF'],'/') - 2) ?><?= htmlspecialchars($_SESSION['profile_picture']) ?>" class="role-pill-avatar" style="object-fit:cover; padding:0; border:none;"/>
          <?php else: ?>
            <div class="role-pill-avatar"><?= strtoupper(substr($_SESSION['user_name']??'U',0,2)) ?></div>
          <?php endif; ?>
          <span class="role-pill-name"><?= htmlspecialchars($_SESSION['user_name'] ?? 'Pelajar') ?></span>
          <?php
            $roleMalay = 'Pelajar';
            if ($role === 'instructor') $roleMalay = 'Pengajar';
            elseif ($role === 'admin') $roleMalay = 'Pentadbir';
          ?>
          <span class="role-pill-badge"><?= htmlspecialchars(strtoupper($roleMalay)) ?></span>
        </a>
        <div class="notif-wrapper" style="position: relative; display: inline-block;">
          <a href="#" class="notif-btn" id="notifBtn" onclick="toggleNotifDropdown(event)" title="Notifikasi">
            <i class="fas fa-bell"></i>
            <?php if ($unreadCount > 0): ?>
              <span class="notif-dot"></span>
            <?php endif; ?>
          </a>
          
          <div class="notif-dropdown" id="notifDropdown">
            <div class="notif-header">
              <span class="notif-title">Notifikasi</span>
              <?php if ($unreadCount > 0): ?>
                <a class="notif-clear-all" onclick="markAllNotifsAsRead()">Tanda semua dibaca</a>
              <?php endif; ?>
            </div>
            <div class="notif-list">
              <?php if (empty($notifications)): ?>
                <div class="notif-empty">
                  <i class="far fa-bell-slash"></i>
                  <span>Tiada notifikasi baharu</span>
                </div>
              <?php else: ?>
                <?php foreach ($notifications as $n): 
                  $isUnread = ($n['ReadStatusID'] === null);
                  $iconClass = 'fa-info-circle';
                  $typeClass = 'notice';
                  if ($n['Type'] === 'assignment') {
                      $iconClass = 'fa-tasks';
                      $typeClass = 'assignment';
                  } elseif ($n['Type'] === 'exam') {
                      $iconClass = 'fa-file-signature';
                      $typeClass = 'exam';
                  }
                  
                  // Setup redirection URL based on type
                  $redirection = '';
                  if ($n['Type'] === 'assignment') {
                      $redirection = 'assignments.php';
                  } elseif ($n['Type'] === 'exam') {
                      $redirection = 'tests.php';
                  }
                  
                  // Convert relative redirect to match the level of the page
                  if ($redirection) {
                      $redirection = str_repeat('../', substr_count($_SERVER['PHP_SELF'],'/') - 2) . ($role === 'student' ? 'student/' : ($role === 'instructor' ? 'instructor/' : 'admin/')) . $redirection;
                  }
                ?>
                  <div class="notif-item <?= $isUnread ? 'unread' : '' ?>" 
                       onclick="markNotifAsRead(<?= $n['NotificationID'] ?>, this, '<?= $redirection ?>')">
                    <div class="notif-icon-wrapper notif-icon-<?= $typeClass ?>">
                      <i class="fas <?= $iconClass ?>"></i>
                    </div>
                    <div class="notif-content">
                      <div class="notif-item-title"><?= htmlspecialchars($n['Title']) ?></div>
                      <div class="notif-item-msg"><?= htmlspecialchars($n['Message']) ?></div>
                      <div class="notif-item-meta">
                        <span><?= htmlspecialchars($n['SenderName'] ?? 'Sistem') ?></span>
                        <div style="display: flex; align-items: center; gap: 6px;">
                          <?php if ($n['IsUrgent']): ?>
                            <span class="notif-urgent-badge">PENTING</span>
                          <?php endif; ?>
                          <span><?= getFormattedTime($n['CreatedDate']) ?></span>
                        </div>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <script>
        function toggleNotifDropdown(event) {
          event.preventDefault();
          event.stopPropagation();
          const dropdown = document.getElementById('notifDropdown');
          dropdown.classList.toggle('show');
        }

        // Close dropdown when clicking outside
        document.addEventListener('click', function(event) {
          const dropdown = document.getElementById('notifDropdown');
          const btn = document.getElementById('notifBtn');
          if (dropdown && btn && !dropdown.contains(event.target) && !btn.contains(event.target)) {
            dropdown.classList.remove('show');
          }
        });

        function markNotifAsRead(notifId, element, redirectUrl = null) {
          if (element && !element.classList.contains('unread')) {
            if (redirectUrl) {
              window.location.href = redirectUrl;
            }
            return;
          }
          
          const formData = new FormData();
          formData.append('action', 'read_one');
          formData.append('notification_id', notifId);
          
          const pathPrefix = '<?= str_repeat('../', substr_count($_SERVER['PHP_SELF'],'/') - 2) ?>';
          
          fetch(pathPrefix + 'includes/ajax_notifications.php', {
            method: 'POST',
            body: formData
          })
          .then(response => response.json())
          .then(data => {
            if (data.ok) {
              if (element) {
                element.classList.remove('unread');
              }
              updateUnreadCount();
              if (redirectUrl) {
                window.location.href = redirectUrl;
              }
            }
          })
          .catch(err => console.error(err));
        }

        function markAllNotifsAsRead() {
          const formData = new FormData();
          formData.append('action', 'read_all');
          
          const pathPrefix = '<?= str_repeat('../', substr_count($_SERVER['PHP_SELF'],'/') - 2) ?>';
          
          fetch(pathPrefix + 'includes/ajax_notifications.php', {
            method: 'POST',
            body: formData
          })
          .then(response => response.json())
          .then(data => {
            if (data.ok) {
              const items = document.querySelectorAll('.notif-item.unread');
              items.forEach(item => {
                item.classList.remove('unread');
              });
              const dot = document.querySelector('.notif-dot');
              if (dot) {
                dot.remove();
              }
              const clearBtn = document.querySelector('.notif-clear-all');
              if (clearBtn) {
                clearBtn.style.display = 'none';
              }
            }
          })
          .catch(err => console.error(err));
        }

        function updateUnreadCount() {
          const dot = document.querySelector('.notif-dot');
          const remainingUnread = document.querySelectorAll('.notif-item.unread').length;
          if (remainingUnread === 0 && dot) {
            dot.remove();
          }
        }
        </script>
      </div>
    </header>

    <!-- Content slot -->
    <div class="page-content">


