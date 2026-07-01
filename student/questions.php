<?php
session_start();
require_once '../auth/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student');
    exit;
}

// Filters
$sem     = intval($_GET['sem']     ?? 0);
$section = strtoupper($_GET['sec'] ?? '');
$search  = trim($_GET['q']         ?? '');
$selId   = intval($_GET['id']      ?? 0);
$page    = max(1, intval($_GET['page'] ?? 1));
$perPage = 10;

// Section type labels
$sectionLabels = ['A' => 'Aneka Pilihan (MCQ)', 'B' => 'Soalan Struktur', 'C' => 'Soalan Esei'];

// Build query
$where  = ["1=1"];
$params = [];
$types  = "";

if ($sem > 0)      { $where[] = "Semester = ?"; $params[] = $sem;     $types .= "i"; }
if (in_array($section,['A','B','C'])) { $where[] = "SectionType = ?"; $params[] = $section; $types .= "s"; }
if ($search !== '') { $where[] = "QuestionText LIKE ?"; $params[] = "%$search%"; $types .= "s"; }

$whereStr = implode(' AND ', $where);

// -- Total count --
$totalQ = 0;
$countSql = "SELECT COUNT(*) AS c FROM question WHERE $whereStr";
if ($types) {
    $stmt = $conn->prepare($countSql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) $totalQ = $res->fetch_assoc()['c'] ?? 0;
        $stmt->close();
    }
} else {
    $res = $conn->query($countSql);
    if ($res) $totalQ = $res->fetch_assoc()['c'] ?? 0;
}

// Pagination calc
$totalPages = max(1, ceil($totalQ / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// -- Question list (paginated) --
$questions = [];
$listSql = "SELECT QuestionID, Semester, SectionType, QuestionNum, QuestionText
            FROM question WHERE $whereStr
            ORDER BY Semester, SectionType, QuestionNum
            LIMIT $perPage OFFSET $offset";
if ($types) {
    $stmt = $conn->prepare($listSql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) while ($row = $res->fetch_assoc()) $questions[] = $row;
        $stmt->close();
    }
} else {
    $res = $conn->query($listSql);
    if ($res) while ($row = $res->fetch_assoc()) $questions[] = $row;
}

// -- ALL question IDs (for prev/next navigation across pages) --
$allIds = [];
$allSql = "SELECT QuestionID FROM question WHERE $whereStr ORDER BY Semester, SectionType, QuestionNum";
if ($types) {
    $stmt = $conn->prepare($allSql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) while ($row = $res->fetch_assoc()) $allIds[] = $row['QuestionID'];
        $stmt->close();
    }
} else {
    $res = $conn->query($allSql);
    if ($res) while ($row = $res->fetch_assoc()) $allIds[] = $row['QuestionID'];
}

// Auto-select first question if none selected
if ($selId === 0 && !empty($questions)) {
    $selId = $questions[0]['QuestionID'];
}

// Selected question detail
$detail = null;
if ($selId > 0) {
    $stmt = $conn->prepare("SELECT * FROM question WHERE QuestionID = ?");
    $stmt->bind_param("i", $selId);
    $stmt->execute();
    $detail = $stmt->get_result()->fetch_assoc();
}

// Find global position of selected question
$globalIdx = array_search($selId, $allIds);
$prevId = ($globalIdx !== false && $globalIdx > 0) ? $allIds[$globalIdx - 1] : null;
$nextId = ($globalIdx !== false && $globalIdx < count($allIds) - 1) ? $allIds[$globalIdx + 1] : null;

// Which page should the prev/next question be on?
function getPageForId($id, $allIds, $perPage) {
    $idx = array_search($id, $allIds);
    return $idx !== false ? floor($idx / $perPage) + 1 : 1;
}

// Points mapping
$pointsMap = ['A' => 10, 'B' => 15, 'C' => 25];

// Build base query string for links
$baseQ = ['sem' => $sem, 'sec' => $section, 'q' => $search];

// Progress calculation
$progressCount = $offset + count($questions);

// Layout config
$role       = 'student';
$pageName   = 'Bank Soalan';
$pageTitle  = 'Latihan Soalan';
$activeMenu = 'Latihan Soalan';
$accentColor= '#2563eb';
$accentGrad = 'linear-gradient(135deg,#1e3a8a,#2563eb)';
$accentRgb  = '37,99,235';

include '../includes/layout_top.php';
?>

<style>
/* ═══════════════════════════════════════
   QUESTION BANK — PREMIUM REDESIGN
   ═══════════════════════════════════════ */

/* Animations */
@keyframes fadeIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }
@keyframes pulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.05); } }

/* Layout */
.qb-page {
  display: grid;
  grid-template-columns: 380px 1fr;
  gap: 22px;
  height: calc(100vh - var(--topbar-h) - 48px);
  animation: fadeIn .4s ease;
}

/* ── LEFT PANEL ──────────────── */
.qb-sidebar {
  background: #fff;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

.qb-sidebar-header {
  padding: 22px 22px 0;
  flex-shrink: 0;
}

.qb-sidebar-title {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 4px;
}
.qb-sidebar-title h2 {
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: 18px;
  font-weight: 800;
  color: #0f172a;
}
.qb-sidebar-title .sparkle {
  color: #7c3aed;
  font-size: 16px;
  animation: pulse 2s ease-in-out infinite;
}
.qb-sidebar-sub {
  font-size: 12.5px;
  color: #94a3b8;
  margin-bottom: 14px;
}

/* Progress */
.qb-progress {
  margin-bottom: 16px;
}
.qb-progress-text {
  font-size: 12px;
  font-weight: 700;
  color: #6366f1;
  margin-bottom: 6px;
}
.qb-progress-text span { color: #0f172a; }
.qb-progress-bar {
  width: 100%;
  height: 5px;
  background: #e2e8f0;
  border-radius: 3px;
  overflow: hidden;
}
.qb-progress-fill {
  height: 100%;
  background: linear-gradient(90deg, #6366f1, #818cf8);
  border-radius: 3px;
  transition: width .6s ease;
}

/* Filter pills */
.qb-filters {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
  margin-bottom: 16px;
  padding: 0 22px;
}
.qb-filter-wrap {
  position: relative;
}
.qb-filter-select {
  appearance: none;
  padding: 7px 28px 7px 12px;
  border: 1.5px solid #e2e8f0;
  border-radius: 20px;
  font-family: inherit;
  font-size: 12px;
  font-weight: 600;
  color: #475569;
  background: #f8fafc;
  cursor: pointer;
  outline: none;
  transition: all .2s;
}
.qb-filter-select:focus { border-color: #6366f1; background: #fff; }
.qb-filter-wrap i {
  position: absolute;
  right: 10px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 10px;
  color: #94a3b8;
  pointer-events: none;
}

.qb-type-pills {
  display: flex;
  gap: 6px;
}
.qb-type-pill {
  padding: 6px 14px;
  border-radius: 20px;
  font-size: 11.5px;
  font-weight: 700;
  border: 1.5px solid #e2e8f0;
  background: #fff;
  color: #64748b;
  cursor: pointer;
  transition: all .2s;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  gap: 4px;
}
.qb-type-pill:hover {
  border-color: #c4b5fd;
  color: #6366f1;
  background: #f5f3ff;
}
.qb-type-pill.active {
  background: #6366f1;
  border-color: #6366f1;
  color: #fff;
}

/* Question list */
.qb-list {
  flex: 1;
  overflow-y: auto;
  border-top: 1px solid #edf2f7;
}
.qb-list::-webkit-scrollbar { width: 4px; }
.qb-list::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 2px; }

.qb-item {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 14px 22px;
  border-bottom: 1px solid #f1f5f9;
  cursor: pointer;
  transition: all .15s;
  text-decoration: none;
  color: inherit;
  position: relative;
}
.qb-item:hover { background: #f8fafc; }
.qb-item.active {
  background: #f5f3ff;
  border-left: 3px solid #6366f1;
}

.qb-item-num {
  width: 30px; height: 30px;
  border-radius: 50%;
  background: #f1f5f9;
  border: 2px solid #e2e8f0;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 12px;
  font-weight: 800;
  color: #64748b;
  flex-shrink: 0;
  transition: all .2s;
}
.qb-item.active .qb-item-num {
  background: #6366f1;
  border-color: #6366f1;
  color: #fff;
}

.qb-item-content { flex: 1; min-width: 0; }
.qb-item-text {
  font-size: 13px;
  font-weight: 500;
  color: #1e293b;
  line-height: 1.45;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  margin-bottom: 5px;
}
.qb-item-meta {
  display: flex;
  align-items: center;
  gap: 8px;
}
.qb-item-meta .qb-sec-tag {
  font-size: 10.5px;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 4px;
  text-transform: uppercase;
  letter-spacing: .3px;
}
.qb-sec-a { background: #eff6ff; color: #3b82f6; }
.qb-sec-b { background: #fffbeb; color: #d97706; }
.qb-sec-c { background: #faf5ff; color: #7c3aed; }
.qb-item-meta .qb-type-tag {
  font-size: 10.5px;
  font-weight: 600;
  color: #94a3b8;
}
.qb-item-bookmark {
  position: absolute;
  right: 18px;
  top: 14px;
  color: #d4d4d8;
  font-size: 14px;
  cursor: pointer;
  transition: color .2s;
  border: none;
  background: none;
  padding: 0;
}
.qb-item-bookmark:hover, .qb-item-bookmark.saved { color: #6366f1; }
.qb-item.active .qb-item-bookmark { color: #6366f1; }

/* Pagination */
.qb-pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  padding: 14px 16px;
  border-top: 1px solid #edf2f7;
  flex-shrink: 0;
}
.qb-pg-btn {
  min-width: 34px;
  height: 34px;
  border-radius: 8px;
  border: 1.5px solid #e2e8f0;
  background: #fff;
  color: #475569;
  font-size: 12.5px;
  font-weight: 700;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  text-decoration: none;
  transition: all .2s;
  font-family: inherit;
}
.qb-pg-btn:hover { border-color: #6366f1; color: #6366f1; background: #f5f3ff; }
.qb-pg-btn.active {
  background: #6366f1;
  border-color: #6366f1;
  color: #fff;
}
.qb-pg-btn.disabled {
  opacity: .4;
  pointer-events: none;
}
.qb-pg-dots {
  color: #94a3b8;
  font-size: 12px;
  font-weight: 700;
  padding: 0 4px;
}

/* ── RIGHT PANEL ─────────────── */
.qb-detail {
  background: #fff;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  box-shadow: 0 2px 8px rgba(0,0,0,.04);
}

/* Detail header */
.qb-detail-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 16px 28px;
  border-bottom: 1px solid #edf2f7;
  flex-shrink: 0;
}
.qb-detail-header-left {
  display: flex;
  align-items: center;
  gap: 14px;
}
.qb-detail-sec-badge {
  font-size: 11px;
  font-weight: 800;
  padding: 5px 14px;
  border-radius: 6px;
  text-transform: uppercase;
  letter-spacing: .5px;
}
.qb-detail-points {
  display: flex;
  align-items: center;
  gap: 5px;
  font-size: 13px;
  font-weight: 700;
  color: #f59e0b;
}
.qb-detail-header-right {
  display: flex;
  align-items: center;
  gap: 16px;
}
.qb-detail-counter {
  font-size: 13px;
  font-weight: 600;
  color: #64748b;
}
.qb-detail-bookmark {
  color: #d4d4d8;
  font-size: 18px;
  cursor: pointer;
  transition: color .2s;
  background: none;
  border: none;
}
.qb-detail-bookmark:hover { color: #6366f1; }
.qb-help-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  font-weight: 600;
  color: #6366f1;
  text-decoration: none;
  padding: 6px 12px;
  border-radius: 8px;
  transition: all .2s;
}
.qb-help-link:hover { background: #f5f3ff; }
.qb-help-link i { font-size: 16px; }

/* Detail body */
.qb-detail-body {
  flex: 1;
  overflow-y: auto;
  padding: 32px;
}

.qb-question-display {
  display: flex;
  align-items: flex-start;
  gap: 18px;
  margin-bottom: 28px;
}
.qb-question-num {
  width: 44px; height: 44px;
  border-radius: 50%;
  background: linear-gradient(135deg, #6366f1, #818cf8);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-family: 'Plus Jakarta Sans', sans-serif;
  font-size: 18px;
  font-weight: 800;
  flex-shrink: 0;
  box-shadow: 0 4px 12px rgba(99,102,241,.3);
}
.qb-question-text {
  font-size: 17px;
  font-weight: 700;
  color: #0f172a;
  line-height: 1.6;
  padding-top: 8px;
}

/* Option cards */
.qb-options { display: flex; flex-direction: column; gap: 12px; margin-bottom: 24px; }
.qb-option {
  display: flex;
  align-items: center;
  gap: 16px;
  padding: 16px 20px;
  border-radius: 12px;
  border: 2px solid #e2e8f0;
  background: #fff;
  cursor: pointer;
  transition: all .2s;
  font-family: inherit;
  font-size: 14.5px;
  font-weight: 500;
  color: #1e293b;
  width: 100%;
  text-align: left;
}
.qb-option:hover:not(.answered) {
  border-color: #818cf8;
  background: #f5f3ff;
}
.qb-opt-letter {
  width: 36px; height: 36px;
  border-radius: 50%;
  background: #f1f5f9;
  border: 2px solid #e2e8f0;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 800;
  font-size: 14px;
  color: #64748b;
  flex-shrink: 0;
  transition: all .2s;
}
.qb-option:hover:not(.answered) .qb-opt-letter {
  background: #6366f1;
  border-color: #6366f1;
  color: #fff;
}
.qb-option.correct {
  border-color: #6366f1;
  background: #f5f3ff;
}
.qb-option.correct .qb-opt-letter {
  background: #6366f1;
  border-color: #6366f1;
  color: #fff;
}
.qb-option.wrong {
  border-color: #ef4444;
  background: #fef2f2;
}
.qb-option.wrong .qb-opt-letter {
  background: #ef4444;
  border-color: #ef4444;
  color: #fff;
}

/* Result boxes */
.qb-result {
  padding: 14px 18px;
  border-radius: 10px;
  font-size: 14px;
  font-weight: 600;
  display: none;
  align-items: center;
  gap: 8px;
  margin-bottom: 20px;
  animation: fadeIn .3s ease;
}
.qb-result.correct {
  background: #f5f3ff;
  border: 1px solid #c4b5fd;
  color: #6366f1;
}
.qb-result.wrong {
  background: #fef2f2;
  border: 1px solid #fecaca;
  color: #dc2626;
}

/* Tip box */
.qb-tip {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 14px 18px;
  background: #fefce8;
  border: 1px solid #fef08a;
  border-radius: 10px;
  margin-top: 16px;
}
.qb-tip-icon {
  font-size: 18px;
  flex-shrink: 0;
  margin-top: 1px;
}
.qb-tip p {
  font-size: 13px;
  color: #854d0e;
  line-height: 1.5;
}
.qb-tip strong {
  color: #713f12;
}

/* Section B/C reveal styles */
.qb-bc-hint {
  font-size: 13.5px;
  color: #64748b;
  font-style: italic;
  margin-bottom: 20px;
  line-height: 1.5;
}
.qb-btn-reveal {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 12px 24px;
  border-radius: 10px;
  background: linear-gradient(135deg, #6366f1, #7c3aed);
  color: #fff;
  border: none;
  font-family: inherit;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition: all .2s;
  margin-bottom: 20px;
  box-shadow: 0 4px 14px rgba(99,102,241,.3);
}
.qb-btn-reveal:hover {
  transform: translateY(-2px);
  box-shadow: 0 6px 20px rgba(99,102,241,.4);
}
.qb-answer-box {
  background: #f5f3ff;
  border: 1px solid #ddd6fe;
  border-radius: 12px;
  padding: 20px 24px;
  display: none;
}
.qb-answer-box.visible { display: block; animation: fadeIn .3s ease; }
.qb-answer-box h4 {
  font-size: 12px;
  font-weight: 700;
  color: #6366f1;
  text-transform: uppercase;
  letter-spacing: .5px;
  margin-bottom: 12px;
  display: flex;
  align-items: center;
  gap: 6px;
}
.qb-answer-box p {
  font-size: 14px;
  color: #1e293b;
  line-height: 1.75;
}

/* Detail footer */
.qb-detail-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 28px;
  border-top: 1px solid #edf2f7;
  flex-shrink: 0;
}
.qb-review-btn {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 8px 16px;
  border-radius: 8px;
  border: 1.5px solid #e2e8f0;
  background: #fff;
  font-family: inherit;
  font-size: 12.5px;
  font-weight: 600;
  color: #475569;
  cursor: pointer;
  transition: all .2s;
}
.qb-review-btn:hover { border-color: #6366f1; color: #6366f1; background: #f5f3ff; }
.qb-footer-nav {
  display: flex;
  align-items: center;
  gap: 10px;
}
.qb-nav-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 9px 18px;
  border-radius: 8px;
  border: 1.5px solid #e2e8f0;
  background: #fff;
  font-family: inherit;
  font-size: 12.5px;
  font-weight: 600;
  color: #475569;
  cursor: pointer;
  transition: all .2s;
  text-decoration: none;
}
.qb-nav-btn:hover { border-color: #6366f1; color: #6366f1; background: #f5f3ff; }
.qb-nav-btn.primary {
  background: #6366f1;
  border-color: #6366f1;
  color: #fff;
}
.qb-nav-btn.primary:hover {
  background: #4f46e5;
  border-color: #4f46e5;
}
.qb-nav-btn.disabled {
  opacity: .35;
  pointer-events: none;
}

/* Empty state */
.qb-empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  height: 100%;
  color: #94a3b8;
  gap: 14px;
  text-align: center;
  padding: 40px;
}
.qb-empty i { font-size: 48px; opacity: .25; }
.qb-empty p { font-size: 15px; font-weight: 600; color: #64748b; }
.qb-empty span { font-size: 12.5px; color: #94a3b8; }

/* Responsive */
@media (max-width: 1024px) {
  .qb-page { grid-template-columns: 1fr; height: auto; }
  .qb-sidebar { height: 480px; }
  .qb-detail { min-height: 500px; }
}
@media (max-width: 480px) {
  .qb-sidebar-header { padding: 16px 16px 0; }
  .qb-filters { padding: 0 16px; }
  .qb-item { padding: 12px 16px; }
  .qb-detail-body { padding: 20px; }
  .qb-detail-header { padding: 12px 16px; }
  .qb-detail-footer { padding: 12px 16px; flex-wrap: wrap; gap: 10px; }
}
</style>

<div class="qb-page">
  <!-- ═══ LEFT: Question Sidebar ═══ -->
  <div class="qb-sidebar">
    <div class="qb-sidebar-header">
      <div class="qb-sidebar-title">
        <h2>Bank Soalan</h2>
        <i class="fas fa-sparkles sparkle"></i>
      </div>
      <p class="qb-sidebar-sub">Tingkatkan kefahaman anda melalui latihan soalan</p>

      <div class="qb-progress">
        <div class="qb-progress-text">
          <span><?= $progressCount ?></span> daripada <?= $totalQ ?> Soalan
        </div>
        <div class="qb-progress-bar">
          <div class="qb-progress-fill" style="width:<?= $totalQ > 0 ? round(($progressCount / $totalQ) * 100) : 0 ?>%"></div>
        </div>
      </div>
    </div>

    <!-- Filters -->
    <div class="qb-filters">
      <form method="GET" action="questions.php" id="filterForm" style="display:contents;">
        <input type="hidden" name="q" value="<?= htmlspecialchars($search) ?>">
        <div class="qb-filter-wrap">
          <select name="sem" class="qb-filter-select" onchange="document.getElementById('filterForm').submit()">
            <option value="0" <?= $sem==0?'selected':'' ?>>📋 Semua Topik</option>
            <option value="1" <?= $sem==1?'selected':'' ?>>Semester 1</option>
            <option value="2" <?= $sem==2?'selected':'' ?>>Semester 2</option>
            <option value="3" <?= $sem==3?'selected':'' ?>>Semester 3</option>
          </select>
          <i class="fas fa-chevron-down"></i>
        </div>
        <div class="qb-type-pills">
          <a href="questions.php?<?= http_build_query(array_merge($baseQ, ['sec'=>'', 'sem'=>$sem])) ?>"
             class="qb-type-pill <?= $section==='' ? 'active' : '' ?>">Semua</a>
          <a href="questions.php?<?= http_build_query(array_merge($baseQ, ['sec'=>'A', 'sem'=>$sem])) ?>"
             class="qb-type-pill <?= $section==='A' ? 'active' : '' ?>"><i class="fas fa-circle" style="font-size:6px;"></i> Aneka Pilihan</a>
          <a href="questions.php?<?= http_build_query(array_merge($baseQ, ['sec'=>'B', 'sem'=>$sem])) ?>"
             class="qb-type-pill <?= $section==='B' ? 'active' : '' ?>"><i class="fas fa-circle" style="font-size:6px;"></i> Struktur</a>
          <a href="questions.php?<?= http_build_query(array_merge($baseQ, ['sec'=>'C', 'sem'=>$sem])) ?>"
             class="qb-type-pill <?= $section==='C' ? 'active' : '' ?>"><i class="fas fa-circle" style="font-size:6px;"></i> Esei</a>
        </div>
      </form>
    </div>

    <!-- Question List -->
    <div class="qb-list">
      <?php if (empty($questions)): ?>
      <div class="qb-empty" style="height:auto;padding:40px 20px;">
        <i class="fas fa-search"></i>
        <p>Tiada soalan ditemui</p>
        <span>Cuba penapis yang berbeza</span>
      </div>
      <?php else: ?>
      <?php foreach ($questions as $i => $q):
            $globalNum = $offset + $i + 1;
            $secClass = 'qb-sec-' . strtolower($q['SectionType']);
            $typeLabel = $sectionLabels[$q['SectionType']] ?? 'Unknown';
            $text = mb_strlen($q['QuestionText']) > 70
                  ? mb_substr($q['QuestionText'], 0, 70) . '...'
                  : $q['QuestionText'];
            $isActive = $selId == $q['QuestionID'];
            $queryStr = http_build_query(array_merge($baseQ, ['id'=>$q['QuestionID'], 'page'=>$page]));
      ?>
      <a href="questions.php?<?= $queryStr ?>" class="qb-item <?= $isActive ? 'active' : '' ?>">
        <div class="qb-item-num"><?= $globalNum ?></div>
        <div class="qb-item-content">
          <div class="qb-item-text"><?= htmlspecialchars($text) ?></div>
          <div class="qb-item-meta">
            <span class="qb-sec-tag <?= $secClass ?>">Bahagian <?= $q['SectionType'] ?></span>
            <span class="qb-type-tag"><?= $typeLabel ?></span>
          </div>
        </div>
        <button class="qb-item-bookmark <?= $isActive ? 'saved' : '' ?>" onclick="event.preventDefault();this.classList.toggle('saved');" title="Bookmark">
          <i class="<?= $isActive ? 'fas' : 'far' ?> fa-bookmark"></i>
        </button>
      </a>
      <?php endforeach; ?>
      <?php endif; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="qb-pagination">
      <?php
        // Previous button
        $prevPage = $page - 1;
        $prevDisabled = $page <= 1;
      ?>
      <a href="<?= $prevDisabled ? '#' : 'questions.php?' . http_build_query(array_merge($baseQ, ['page'=>$prevPage])) ?>"
         class="qb-pg-btn <?= $prevDisabled ? 'disabled' : '' ?>"><i class="fas fa-chevron-left"></i></a>

      <?php
        // Page numbers with ellipsis
        $range = 2;
        $startPg = max(1, $page - $range);
        $endPg = min($totalPages, $page + $range);

        if ($startPg > 1): ?>
          <a href="questions.php?<?= http_build_query(array_merge($baseQ, ['page'=>1])) ?>" class="qb-pg-btn">1</a>
          <?php if ($startPg > 2): ?><span class="qb-pg-dots">···</span><?php endif; ?>
        <?php endif;

        for ($p = $startPg; $p <= $endPg; $p++): ?>
          <a href="questions.php?<?= http_build_query(array_merge($baseQ, ['page'=>$p])) ?>"
             class="qb-pg-btn <?= $p === $page ? 'active' : '' ?>"><?= $p ?></a>
        <?php endfor;

        if ($endPg < $totalPages): ?>
          <?php if ($endPg < $totalPages - 1): ?><span class="qb-pg-dots">···</span><?php endif; ?>
          <a href="questions.php?<?= http_build_query(array_merge($baseQ, ['page'=>$totalPages])) ?>" class="qb-pg-btn"><?= $totalPages ?></a>
        <?php endif;
      ?>

      <?php
        $nextPage = $page + 1;
        $nextDisabled = $page >= $totalPages;
      ?>
      <a href="<?= $nextDisabled ? '#' : 'questions.php?' . http_build_query(array_merge($baseQ, ['page'=>$nextPage])) ?>"
         class="qb-pg-btn <?= $nextDisabled ? 'disabled' : '' ?>"><i class="fas fa-chevron-right"></i></a>
    </div>
    <?php endif; ?>
  </div>

  <!-- ═══ RIGHT: Question Detail ═══ -->
  <div class="qb-detail">
    <?php if ($detail):
          $secType = $detail['SectionType'];
          $secColor = ['A'=>'qb-sec-a','B'=>'qb-sec-b','C'=>'qb-sec-c'][$secType] ?? 'qb-sec-a';
          $pts = $pointsMap[$secType] ?? 10;
          $globalPosition = $globalIdx !== false ? $globalIdx + 1 : 1;

          // Compute which page prev/next questions would be on
          $prevPageNum = $prevId ? getPageForId($prevId, $allIds, $perPage) : $page;
          $nextPageNum = $nextId ? getPageForId($nextId, $allIds, $perPage) : $page;
    ?>

    <!-- Detail Header -->
    <div class="qb-detail-header">
      <div class="qb-detail-header-left">
        <span class="qb-detail-sec-badge <?= $secColor ?>">Bahagian <?= $secType ?></span>
        <div class="qb-detail-points"><i class="fas fa-star"></i> <?= $pts ?> Markah</div>
      </div>
      <div class="qb-detail-header-right">
        <span class="qb-detail-counter">Soalan <?= $globalPosition ?> daripada <?= count($allIds) ?></span>
        <button class="qb-detail-bookmark" title="Bookmark" onclick="this.querySelector('i').classList.toggle('fas');this.querySelector('i').classList.toggle('far');">
          <i class="far fa-bookmark"></i>
        </button>
        <a href="#" class="qb-help-link"><i class="fas fa-circle-question"></i> Perlukan bantuan?</a>
      </div>
    </div>

    <!-- Detail Body -->
    <div class="qb-detail-body">
      <!-- Question -->
      <div class="qb-question-display">
        <div class="qb-question-num"><?= $detail['QuestionNum'] ?></div>
        <div class="qb-question-text"><?= htmlspecialchars($detail['QuestionText']) ?></div>
      </div>

      <?php if ($secType === 'A'): ?>
      <!-- ===== SECTION A: Multiple Choice ===== -->
      <div class="qb-options" id="qb-options">
        <?php foreach (['A','B','C','D'] as $opt):
              $text = $detail['Option'.$opt] ?? null;
              if (!$text) continue;
        ?>
        <button class="qb-option" data-opt="<?= $opt ?>" data-correct="<?= $detail['CorrectAnswer'] ?>" onclick="selectOption(this)">
          <div class="qb-opt-letter"><?= $opt ?></div>
          <span><?= htmlspecialchars($text) ?></span>
        </button>
        <?php endforeach; ?>
      </div>

      <div class="qb-result correct" id="res-correct">
        <i class="fas fa-circle-check"></i> Betul! Syabas.
      </div>
      <div class="qb-result wrong" id="res-wrong">
        <i class="fas fa-circle-xmark"></i> Jawapan salah. Jawapan yang betul ialah <strong><?= htmlspecialchars($detail['CorrectAnswer']) ?></strong>.
      </div>

      <?php elseif ($secType === 'B'): ?>
      <!-- ===== SECTION B: Short Answer ===== -->
      <p class="qb-bc-hint">Fikirkan jawapan anda, kemudian klik "Papar Jawapan" untuk melihat contoh jawapan.</p>
      <button class="qb-btn-reveal" onclick="revealAnswer('ans-box')">
        <i class="fas fa-eye"></i> Papar Jawapan
      </button>
      <div class="qb-answer-box" id="ans-box">
        <h4><i class="fas fa-check-circle"></i> Contoh Jawapan</h4>
        <p><?= nl2br(htmlspecialchars($detail['SampleAnswer'])) ?></p>
      </div>

      <?php else: ?>
      <!-- ===== SECTION C: Essay ===== -->
      <p class="qb-bc-hint">Soalan esei — rangka jawapan di minda atau di atas kertas, kemudian papar contoh jawapan di bawah.</p>
      <button class="qb-btn-reveal" style="background:linear-gradient(135deg,#7c3aed,#9333ea);" onclick="revealAnswer('ans-box-c')">
        <i class="fas fa-eye"></i> Papar Contoh Jawapan
      </button>
      <div class="qb-answer-box" id="ans-box-c" style="background:#faf5ff;border-color:#e9d8fd;">
        <h4 style="color:#7c3aed;"><i class="fas fa-check-circle"></i> Contoh Jawapan Esei</h4>
        <p><?= nl2br(htmlspecialchars($detail['SampleAnswer'])) ?></p>
      </div>
      <?php endif; ?>
    </div>

    <!-- Detail Footer -->
    <div class="qb-detail-footer">
      <button class="qb-review-btn" onclick="this.classList.toggle('active');this.style.borderColor=this.classList.contains('active')?'#6366f1':'';this.style.color=this.classList.contains('active')?'#6366f1':'';">
        <i class="fas fa-bookmark"></i> Ulang Kaji Nanti
      </button>
      <div class="qb-footer-nav">
        <?php if ($prevId): ?>
        <a href="questions.php?<?= http_build_query(array_merge($baseQ, ['id'=>$prevId, 'page'=>$prevPageNum])) ?>" class="qb-nav-btn">
          <i class="fas fa-chevron-left"></i> Soalan Sebelumnya
        </a>
        <?php else: ?>
        <span class="qb-nav-btn disabled"><i class="fas fa-chevron-left"></i> Soalan Sebelumnya</span>
        <?php endif; ?>

        <?php if ($nextId): ?>
        <a href="questions.php?<?= http_build_query(array_merge($baseQ, ['id'=>$nextId, 'page'=>$nextPageNum])) ?>" class="qb-nav-btn primary">
          Soalan Seterusnya <i class="fas fa-chevron-right"></i>
        </a>
        <?php else: ?>
        <span class="qb-nav-btn disabled">Soalan Seterusnya <i class="fas fa-chevron-right"></i></span>
        <?php endif; ?>
      </div>
    </div>

    <?php else: ?>
    <!-- No question selected -->
    <div class="qb-empty">
      <i class="fas fa-hand-pointer"></i>
      <p>Pilih soalan untuk bermula</p>
      <span>Klik mana-mana soalan di sebelah kiri untuk melihatnya di sini.</span>
    </div>
    <?php endif; ?>
  </div>
</div>

<script>
let answered = false;

function selectOption(btn) {
  if (answered) return;
  answered = true;
  const chosen  = btn.dataset.opt;
  const correct = btn.dataset.correct;

  document.querySelectorAll('.qb-option').forEach(b => b.classList.add('answered'));

  if (chosen === correct) {
    btn.classList.add('correct');
    document.getElementById('res-correct').style.display = 'flex';
  } else {
    btn.classList.add('wrong');
    document.getElementById('res-wrong').style.display = 'flex';
    document.querySelectorAll('.qb-option').forEach(b => {
      if (b.dataset.opt === correct) b.classList.add('correct');
    });
  }
}

function revealAnswer(id) {
  const box = document.getElementById(id);
  box.classList.add('visible');
  event.target.closest('.qb-btn-reveal').style.display = 'none';
}
</script>

<?php include '../includes/layout_bottom.php'; ?>
