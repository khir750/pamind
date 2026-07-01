<?php
$c_month = date('m');
$c_year = date('Y');
$firstDayOfMonth = mktime(0,0,0,$c_month,1,$c_year);
$numberDays = date('t',$firstDayOfMonth);
$dateComponents = getdate($firstDayOfMonth);
$monthName = date('F', $firstDayOfMonth); // English, can translate to Malay
$dayOfWeek = $dateComponents['wday']; 
$dayOfWeek = ($dayOfWeek == 0) ? 6 : $dayOfWeek - 1; // Mon=0, Sun=6
$today = date('j');

$malayMonths = [
    'January'=>'Januari','February'=>'Februari','March'=>'Mac',
    'April'=>'April','May'=>'Mei','June'=>'Jun','July'=>'Julai',
    'August'=>'Ogos','September'=>'September','October'=>'Oktober',
    'November'=>'November','December'=>'Disember'
];
$m_monthName = $malayMonths[$monthName] ?? $monthName;
?>

<style>
/* ─── CALENDAR STYLES ──────────────────── */
.calendar-card {
  background: #fff;
  border-radius: 20px;
  border: 1px solid #edf2f7;
  padding: 24px;
  box-shadow: 0 4px 15px rgba(0,0,0,0.02);
  margin-bottom: 24px;
}
.cal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 20px;
}
.cal-title {
  font-size: 15px;
  font-weight: 800;
  color: #1a202c;
}
.cal-nav {
  display: flex;
  gap: 12px;
  color: #94a3b8;
  font-size: 12px;
}
.cal-nav i { cursor: pointer; transition: .2s; }
.cal-nav i:hover { color: #0f172a; }

.cal-grid {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 8px;
  text-align: center;
}
.cal-day-name {
  font-size: 11px;
  font-weight: 700;
  color: #94a3b8;
  margin-bottom: 8px;
}
.cal-date {
  width: 32px;
  height: 32px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 13px;
  font-weight: 600;
  color: #334155;
  border-radius: 50%;
  margin: 0 auto;
  cursor: pointer;
  transition: .2s;
  position: relative;
}
.cal-date:hover {
  background: #f1f5f9;
}
.cal-date.active {
  background: #8b5cf6;
  color: #fff;
  box-shadow: 0 4px 10px rgba(139, 92, 246, 0.4);
}
.cal-date.empty {
  color: #cbd5e1;
  cursor: default;
}
.cal-date.empty:hover { background: transparent; }

.cal-dot {
  position: absolute;
  bottom: 2px;
  width: 4px;
  height: 4px;
  border-radius: 50%;
  background: #f59e0b;
}
.cal-date.active .cal-dot { background: #fff; }
</style>

<div class="calendar-card">
  <div class="cal-header">
    <div class="cal-title"><?= $m_monthName ?> <?= $c_year ?></div>
    <div class="cal-nav">
      <i class="fas fa-chevron-left"></i>
      <i class="fas fa-chevron-right"></i>
    </div>
  </div>
  <div class="cal-grid">
    <div class="cal-day-name">Isn</div>
    <div class="cal-day-name">Sel</div>
    <div class="cal-day-name">Rab</div>
    <div class="cal-day-name">Kha</div>
    <div class="cal-day-name">Jum</div>
    <div class="cal-day-name">Sab</div>
    <div class="cal-day-name">Aha</div>
    
    <?php
    // Empty slots before 1st day
    if ($dayOfWeek > 0) {
        $prevDays = date('t', mktime(0,0,0,$c_month-1,1,$c_year));
        for($i = $dayOfWeek - 1; $i >= 0; $i--) {
            echo '<div class="cal-date empty">'.($prevDays - $i).'</div>';
        }
    }
    
    // Days of month
    for($i = 1; $i <= $numberDays; $i++) {
        $class = ($i == $today) ? 'cal-date active' : 'cal-date';
        $dot = '';
        // Randomly assign a dot for mockup purposes
        if (in_array($i, [$today+2, $today+5, $today+8])) {
            $dot = '<div class="cal-dot"></div>';
        }
        echo '<div class="'.$class.'">'.$i.$dot.'</div>';
    }
    
    // Empty slots after end of month
    $totalSlots = $dayOfWeek + $numberDays;
    $remaining = 42 - $totalSlots; // 6 rows max
    if ($remaining >= 7 && $totalSlots <= 35) $remaining -= 7;
    for($i = 1; $i <= $remaining; $i++) {
        echo '<div class="cal-date empty">'.$i.'</div>';
    }
    ?>
  </div>
</div>
