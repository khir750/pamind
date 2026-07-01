<?php
session_start();
require_once '../auth/db.php';

// Auth guard
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php?role=admin'); 
    exit;
}

// Filters
$filterType = trim($_GET['type'] ?? '');
$filterDate = trim($_GET['date'] ?? '');

// -- CSV Export Handler ------------------------------------
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $where = ["1=1"]; 
    $types = ""; 
    $params = [];
    if ($filterType) { 
        $where[] = "al.ActivityType LIKE ?"; 
        $params[] = "%$filterType%"; 
        $types .= "s"; 
    }
    if ($filterDate) { 
        $where[] = "DATE(al.ActivityDateTime) = ?"; 
        $params[] = $filterDate; 
        $types .= "s"; 
    }
    $whereStr = implode(' AND ', $where);

    $sql = "SELECT al.LogID, al.ActivityType, al.ActivityDateTime, u.Name AS UserName, u.Role AS UserRole
            FROM activity_log al
            LEFT JOIN users u ON al.UserID = u.UserID
            WHERE $whereStr
            ORDER BY al.ActivityDateTime DESC";

    if ($types) {
        $st = $conn->prepare($sql);
        $st->bind_param($types, ...$params);
        $st->execute();
        $res = $st->get_result();
    } else {
        $res = $conn->query($sql);
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=activity_log_export_' . date('Ymd_His') . '.csv');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
    
    fputcsv($output, ['Log ID', 'Nama Pengguna', 'Peranan', 'Jenis Aktiviti', 'Tarikh & Masa']);
    
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            fputcsv($output, [
                $row['LogID'],
                $row['UserName'] ?? 'Sistem / Padam',
                $row['UserRole'] ?? '-',
                $row['ActivityType'],
                $row['ActivityDateTime']
            ]);
        }
    }
    fclose($output);
    exit;
}

$page  = max(1, (int)($_GET['p'] ?? 1));
$limit = 12; // Pagination limit (10-15 rows)
$offset= ($page - 1) * $limit;

// Build WHERE conditions
$where = ["1=1"]; 
$types = ""; 
$params = [];
if ($filterType) { 
    $where[] = "al.ActivityType LIKE ?"; 
    $params[] = "%$filterType%"; 
    $types .= "s"; 
}
if ($filterDate) { 
    $where[] = "DATE(al.ActivityDateTime) = ?"; 
    $params[] = $filterDate; 
    $types .= "s"; 
}
$whereStr = implode(' AND ', $where);

// Total count for pagination
$countSql = "SELECT COUNT(*) AS c FROM activity_log al WHERE $whereStr";
if ($types) {
    $st = $conn->prepare($countSql); 
    $st->bind_param($types, ...$params); 
    $st->execute();
    $total = $st->get_result()->fetch_assoc()['c'] ?? 0;
    $st->close();
} else {
    $total = $conn->query($countSql)->fetch_assoc()['c'] ?? 0;
}
$totalPages = max(1, ceil($total / $limit));

// Fetch logs with limit and offset
$logs = [];
$sql = "SELECT al.*, u.Name AS UserName, u.Role AS UserRole
        FROM activity_log al
        LEFT JOIN users u ON al.UserID = u.UserID
        WHERE $whereStr
        ORDER BY al.ActivityDateTime DESC
        LIMIT ? OFFSET ?";
if ($types) {
    $allParams = array_merge($params, [$limit, $offset]);
    $allTypes  = $types . "ii";
    $st = $conn->prepare($sql); 
    $st->bind_param($allTypes, ...$allParams); 
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $logs[] = $r;
    }
    $st->close();
} else {
    $st = $conn->prepare($sql); 
    $st->bind_param("ii", $limit, $offset); 
    $st->execute();
    $res = $st->get_result();
    while ($r = $res->fetch_assoc()) {
        $logs[] = $r;
    }
    $st->close();
}

// Unique activity types for filters
$typeList = [];
$tr = $conn->query("SELECT DISTINCT ActivityType FROM activity_log ORDER BY ActivityType");
if ($tr) {
    while ($row = $tr->fetch_assoc()) {
        $typeList[] = $row['ActivityType'];
    }
}

// Stats summary count
$totalLog  = $conn->query("SELECT COUNT(*) AS c FROM activity_log")->fetch_assoc()['c'] ?? 0;
$todayLog  = $conn->query("SELECT COUNT(*) AS c FROM activity_log WHERE DATE(ActivityDateTime)=CURDATE()")->fetch_assoc()['c'] ?? 0;
$quizLog   = $conn->query("SELECT COUNT(*) AS c FROM activity_log WHERE ActivityType LIKE '%quiz%' OR ActivityType LIKE '%attempt%'")->fetch_assoc()['c'] ?? 0;
$loginLog  = $conn->query("SELECT COUNT(*) AS c FROM activity_log WHERE ActivityType LIKE '%login%'")->fetch_assoc()['c'] ?? 0;

// Layout config
$role       = 'admin'; 
$pageName   = 'Log Aktiviti'; 
$pageTitle  = 'Log Aktiviti Sistem';
$activeMenu = 'Log Aktiviti'; 
$accentColor= '#881337'; // Velvet Crimson
$accentGrad = 'linear-gradient(135deg,#4c0519,#881337)';
$accentRgb  = '136,19,55';

include '../includes/layout_top.php';

// Helper: icon + color per activity type
function activityStyle(string $type): array {
    $t = strtolower($type);
    if (str_contains($t,'quiz')  || str_contains($t,'attempt')) return ['fas fa-clipboard-question', '#b45309','#fffbeb','#fde68a'];
    if (str_contains($t,'login') || str_contains($t,'logout'))  return ['fas fa-right-to-bracket','#1d4ed8','#eff6ff','#bfdbfe'];
    if (str_contains($t,'creat') || str_contains($t,'add'))     return ['fas fa-plus-circle', '#15803d','#f0fdf4','#bbf7d0'];
    if (str_contains($t,'delet') || str_contains($t,'remov'))   return ['fas fa-trash-can',   '#be123c','#fff1f2','#fecdd3'];
    if (str_contains($t,'updat') || str_contains($t,'edit'))    return ['fas fa-pen-to-square','#6d28d9','#faf5ff','#ddd6fe'];
    if (str_contains($t,'regist'))                              return ['fas fa-user-plus',    '#4338ca','#e0e7ff','#c7d2fe'];
    return ['fas fa-circle-info', '#475569','#f8fafc','#e2e8f0'];
}
?>

<style>
/* ═══════════════════════════════════════════
   PREMIUM SYSTEM LOGS REDESIGN
   ═══════════════════════════════════════════ */
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@600;700;800;900&display=swap');

body {
    background-color: #fffcfc !important;
    background-image: 
        radial-gradient(circle at 10% 15%, rgba(136, 19, 55, 0.03) 0%, transparent 40%),
        radial-gradient(circle at 90% 85%, rgba(136, 19, 55, 0.02) 0%, transparent 40%) !important;
    font-family: 'Inter', sans-serif !important;
}

.logs-container {
    display: flex;
    flex-direction: column;
    gap: 20px;
    padding-bottom: 40px;
}

/* Stat Cards Row */
.stat-cards-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}
.stat-mini-card {
    background: #ffffff;
    border: 1px solid #f3e8ff;
    border-radius: 12px;
    padding: 18px 20px;
    box-shadow: 0 4px 15px rgba(136, 19, 55, 0.01);
    transition: transform 0.2s;
    position: relative;
    overflow: hidden;
}
.stat-mini-card:hover {
    transform: translateY(-1px);
}
.stat-mini-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0; height: 3px;
    background: #881337;
}
.stat-mini-card.gold::before { background: #d97706; }
.stat-mini-card.blue::before { background: #2563eb; }
.stat-mini-card.green::before { background: #16a34a; }

.smc-val {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.1;
    margin-bottom: 2px;
}
.smc-label {
    font-size: 12px;
    font-weight: 700;
    color: #64748b;
}

/* Filters Card */
.filter-card {
    background: #ffffff;
    border: 1px solid #f3e8ff;
    border-radius: 14px;
    padding: 16px 20px;
    box-shadow: 0 4px 15px rgba(136, 19, 55, 0.01);
}
.filter-flex {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
}
.filter-select, .filter-date-input {
    height: 38px;
    border-radius: 8px;
    border: 1.5px solid #cbd5e1;
    padding: 0 12px;
    font-size: 13px;
    color: #1e293b;
    background: #f8fafc;
    outline: none;
    transition: all 0.2s;
    min-width: 180px;
}
.filter-select:focus, .filter-date-input:focus {
    border-color: #881337;
    background: #ffffff;
    box-shadow: 0 0 0 3px rgba(136, 19, 55, 0.12);
}
.btn-filter-submit {
    height: 38px;
    padding: 0 16px;
    border-radius: 8px;
    background: linear-gradient(135deg, #4c0519, #881337);
    color: #ffffff;
    font-weight: 700;
    font-size: 12.5px;
    border: none;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    transition: opacity 0.2s, transform 0.2s;
}
.btn-filter-submit:hover {
    opacity: 0.95;
    transform: translateY(-1px);
}
.btn-filter-clear {
    height: 38px;
    padding: 0 14px;
    border-radius: 8px;
    background: #ffffff;
    color: #64748b;
    border: 1.5px solid #cbd5e1;
    font-weight: 700;
    font-size: 12.5px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: background 0.2s;
}
.btn-filter-clear:hover {
    background: #f1f5f9;
    color: #0f172a;
}
.filter-count-badge {
    margin-left: auto;
    font-size: 12px;
    font-weight: 700;
    color: #881337;
    background: #fff1f2;
    padding: 4px 10px;
    border-radius: 20px;
    border: 1px solid #fecdd3;
}

/* Activity Feed Card List */
.logs-feed {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
.log-card {
    background: #ffffff;
    border: 1px solid #edf2f7;
    border-radius: 12px;
    padding: 16px 20px;
    display: flex;
    align-items: center;
    gap: 16px;
    box-shadow: 0 2px 8px rgba(136, 19, 55, 0.01);
    transition: transform 0.2s, box-shadow 0.2s;
}
.log-card:hover {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(136, 19, 55, 0.03);
}

/* Role borders */
.log-card.role-admin { border-left: 4px solid #881337; }
.log-card.role-instructor { border-left: 4px solid #d97706; }
.log-card.role-student { border-left: 4px solid #2563eb; }
.log-card.role-system { border-left: 4px solid #64748b; }

.log-icon-circle {
    width: 38px; height: 38px;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: 14px; flex-shrink: 0;
}

.log-content {
    flex: 1;
}
.log-type-text {
    font-size: 13.5px;
    font-weight: 800;
    color: #0f172a;
}
.log-meta-text {
    font-size: 12.5px;
    color: #64748b;
    margin-top: 3px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.log-user-badge {
    font-size: 9.5px;
    font-weight: 700;
    padding: 1px 6px;
    border-radius: 4px;
    text-transform: uppercase;
}
.log-user-badge.badge-admin { background: #fff1f2; color: #881337; border: 1px solid #fecdd3; }
.log-user-badge.badge-instructor { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
.log-user-badge.badge-student { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }
.log-user-badge.badge-system { background: #f8fafc; color: #475569; border: 1px solid #e2e8f0; }

.log-time-text {
    font-size: 12px;
    color: #94a3b8;
    margin-left: auto;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 6px;
}

/* Pagination container */
.pagination-container {
    display: flex;
    gap: 6px;
    align-items: center;
    justify-content: center;
    margin-top: 10px;
}
.page-link-btn {
    width: 36px; height: 36px;
    border-radius: 8px;
    border: 1.5px solid #cbd5e1;
    background: #ffffff;
    color: #64748b;
    font-size: 13px;
    font-weight: 700;
    text-decoration: none;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
}
.page-link-btn:hover {
    border-color: #881337;
    color: #881337;
    background: #fff1f2;
}
.page-link-btn.active {
    background: #881337;
    color: #ffffff;
    border-color: #881337;
    box-shadow: 0 4px 10px rgba(136, 19, 55, 0.25);
}

@media (max-width: 1024px) {
    .stat-cards-row { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 640px) {
    .stat-cards-row { grid-template-columns: 1fr; }
    .filter-flex { flex-direction: column; align-items: stretch; }
    .filter-count-badge { margin-left: 0; text-align: center; }
    .log-card { flex-direction: column; align-items: flex-start; gap: 10px; }
    .log-time-text { margin-left: 0; margin-top: 4px; }
}
</style>

<div class="logs-container">

    <!-- 1. Stats summary Mini Cards -->
    <div class="stat-cards-row">
        <div class="stat-mini-card">
            <div class="smc-val"><?= number_format($totalLog) ?></div>
            <div class="smc-label">Jumlah Keseluruhan Log</div>
        </div>
        <div class="stat-mini-card gold">
            <div class="smc-val"><?= $todayLog ?></div>
            <div class="smc-label">Aktiviti Hari Ini</div>
        </div>
        <div class="stat-mini-card blue">
            <div class="smc-val"><?= $quizLog ?></div>
            <div class="smc-label">Acara Kuiz & Ujian</div>
        </div>
        <div class="stat-mini-card green">
            <div class="smc-val"><?= $loginLog ?></div>
            <div class="smc-label">Kemasukan Log Masuk</div>
        </div>
    </div>

    <!-- 2. Smart Filter control panel -->
    <div class="filter-card">
        <form method="GET" class="filter-flex">
            <!-- Event Type -->
            <select name="type" class="filter-select">
                <option value="">Semua Jenis Acara</option>
                <?php foreach ($typeList as $t): ?>
                    <option value="<?= htmlspecialchars($t) ?>" <?= $filterType===$t?'selected':'' ?>><?= htmlspecialchars($t) ?></option>
                <?php endforeach; ?>
            </select>
            
            <!-- Date Filter -->
            <input type="date" name="date" class="filter-date-input" value="<?= htmlspecialchars($filterDate) ?>" title="Tapis mengikut tarikh"/>
            
            <!-- Actions -->
            <button type="submit" class="btn-filter-submit">
                <i class="fas fa-filter"></i> Tapis Log
            </button>
            <?php if ($filterType || $filterDate): ?>
                <a href="activity.php" class="btn-filter-clear">Kosongkan</a>
            <?php endif; ?>
            
            <a href="activity.php?export=csv<?= $filterType?'&type='.urlencode($filterType):'' ?><?= $filterDate?'&date='.urlencode($filterDate):'' ?>" class="btn-filter-submit" style="background:#047857; text-decoration:none; display:inline-flex; align-items:center; gap:6px; height:38px; line-height:38px; box-sizing:border-box;">
                <i class="fas fa-file-csv"></i> Eksport CSV
            </a>
            
            <!-- Count badge -->
            <span class="filter-count-badge"><?= $total ?> acara dijumpai</span>
        </form>
    </div>

    <!-- 3. Logs Card Feed -->
    <div class="logs-feed">
        <?php if (empty($logs)): ?>
            <div class="report-empty-state" style="background:#ffffff; border:1px solid #f3e8ff; padding:50px;">
                <i class="fas fa-clock-rotate-left"></i>
                <p>Tiada log aktiviti sistem dijumpai bagi penapisan ini.</p>
            </div>
        <?php else: ?>
            <?php foreach ($logs as $log):
                $who = $log['UserName'] ?? 'Sistem';
                $roleClass = 'system';
                $badgeClass = 'system';
                $roleLabel = 'Sistem';

                if ($log['UserRole'] === 'admin') {
                    $roleClass = 'admin';
                    $badgeClass = 'admin';
                    $roleLabel = 'Pentadbir';
                } elseif ($log['UserRole'] === 'instructor') {
                    $roleClass = 'instructor';
                    $badgeClass = 'instructor';
                    $roleLabel = 'Pengajar';
                } elseif ($log['UserRole'] === 'student') {
                    $roleClass = 'student';
                    $badgeClass = 'student';
                    $roleLabel = 'Pelajar';
                }

                [$icon, $clr, $bgClr, $bdClr] = activityStyle($log['ActivityType']);
                
                // Format date cleanly using 12-hour AM/PM and no odd characters
                $dt = date('d M Y, h:i A', strtotime($log['ActivityDateTime']));
            ?>
                <div class="log-card role-<?= $roleClass ?>">
                    <!-- Role icon circle -->
                    <div class="log-icon-circle" style="background: <?= $bgClr ?>; border: 1px solid <?= $bdClr ?>; color: <?= $clr ?>;">
                        <i class="<?= $icon ?>"></i>
                    </div>
                    
                    <!-- Content block -->
                    <div class="log-content">
                        <div class="log-type-text"><?= htmlspecialchars($log['ActivityType']) ?></div>
                        <div class="log-meta-text">
                            <span class="log-user-badge badge-<?= $badgeClass ?>"><?= $roleLabel ?></span>
                            <span style="font-weight: 600; color: #1e293b;"><?= htmlspecialchars($who) ?></span>
                        </div>
                    </div>
                    
                    <!-- Time block -->
                    <div class="log-time-text">
                        <i class="far fa-clock"></i> <?= $dt ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- 4. Pagination Links -->
    <?php if ($totalPages > 1): ?>
        <div class="pagination-container">
            <?php if ($page > 1): ?>
                <a href="?p=<?= $page-1 ?>&type=<?= urlencode($filterType) ?>&date=<?= urlencode($filterDate) ?>" class="page-link-btn" title="Halaman Sebelum"><i class="fas fa-chevron-left"></i></a>
            <?php endif; ?>
            
            <?php for ($i = max(1, $page-2); $i <= min($totalPages, $page+2); $i++): ?>
                <a href="?p=<?= $i ?>&type=<?= urlencode($filterType) ?>&date=<?= urlencode($filterDate) ?>" class="page-link-btn <?= $i===$page?'active':'' ?>"><?= $i ?></a>
            <?php endfor; ?>
            
            <?php if ($page < $totalPages): ?>
                <a href="?p=<?= $page+1 ?>&type=<?= urlencode($filterType) ?>&date=<?= urlencode($filterDate) ?>" class="page-link-btn" title="Halaman Seterusnya"><i class="fas fa-chevron-right"></i></a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>

<?php include '../includes/layout_bottom.php'; ?>
