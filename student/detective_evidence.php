<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student'); exit;
}
$sid = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action']) && $_POST['action']==='save') {
    $attempts = (int)($_POST['attempts'] ?? 1);
    $score    = max(10, 100 - ($attempts - 1) * 7);
    $st = $conn->prepare("INSERT INTO game_session (UserID,GameID,Score,MaxScore) VALUES (?,997,?,100)");
    $st->bind_param("ii", $sid, $score); $st->execute();
    $act = "Student Completed: The Detective's Evidence (Score: $score/100)";
    $ls  = $conn->prepare("INSERT INTO activity_log (UserID,ActivityType) VALUES (?,?)");
    $ls->bind_param("is", $sid, $act); $ls->execute();
    echo json_encode(['ok'=>true,'score'=>$score]); exit;
}

$role='student'; $pageName="Detective's Evidence"; $pageTitle="The Detective's Evidence --- Sumber Sejarah";
$activeMenu='Permainan'; $accentColor='#2563eb';
$accentGrad='linear-gradient(135deg,#1e3a8a,#2563eb)'; $accentRgb='37,99,235';
$menuItems = [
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
/* -- Base -- */
.det-hero{background:linear-gradient(135deg,#0a0c10,#111827 50%,#0a0c10);border-radius:16px;padding:26px 28px;color:#fff;margin-bottom:20px;border:1px solid #1f2937;position:relative;overflow:hidden;}
.det-hero::before{content:'🔍';position:absolute;right:24px;top:50%;transform:translateY(-50%);font-size:72px;opacity:.07;}
.det-hero h1{font-size:21px;font-weight:800;margin-bottom:6px;letter-spacing:-.02em;}
.det-hero p{font-size:13px;color:#94a3b8;line-height:1.65;}
.det-badge{display:inline-flex;align-items:center;gap:6px;background:rgba(251,191,36,.1);border:1px solid rgba(251,191,36,.25);color:#fbbf24;font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;padding:4px 12px;border-radius:20px;margin-bottom:12px;}

/* -- Case meter -- */
.case-meter{background:#0d1117;border:1px solid #1f2937;border-radius:14px;padding:18px;margin-bottom:20px;}
.cm-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;}
.cm-title{font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#64748b;}
.cm-pct{font-size:22px;font-weight:800;color:#fbbf24;font-family:'Plus Jakarta Sans',sans-serif;}
.cm-bar-wrap{height:12px;background:#1e293b;border-radius:6px;overflow:hidden;margin-bottom:8px;}
.cm-bar{height:100%;border-radius:6px;background:linear-gradient(90deg,#b45309,#f59e0b,#22c55e);transition:width .55s cubic-bezier(.4,0,.2,1);}
.cm-pips{display:flex;gap:5px;flex-wrap:wrap;margin-top:8px;}
.cm-pip{width:24px;height:24px;border-radius:6px;border:1.5px solid #1f2937;display:flex;align-items:center;justify-content:center;font-size:11px;transition:.3s;color:#374151;}
.cm-pip.solved{border-color:#22c55e;background:rgba(34,197,94,.12);color:#22c55e;}

/* -- Feedback -- */
.det-fb{border-radius:12px;padding:14px 18px;margin-bottom:18px;font-size:13.5px;line-height:1.65;display:none;}
.det-fb.show{display:block;}
.det-fb.wrong{background:#120a0a;border:1.5px solid #ef4444;color:#fca5a5;}
.det-fb.right{background:#071610;border:1.5px solid #22c55e;color:#86efac;}
.det-fb .fbh{font-weight:800;margin-bottom:5px;display:flex;align-items:center;gap:7px;}

/* -- Main layout -- */
.det-layout{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px;}

/* -- Drop zones -- */
.det-zone{border-radius:14px;padding:18px;min-height:300px;border:2px dashed;transition:.25s;}
.det-zone.primary-zone{border-color:#1d4ed8;background:rgba(29,78,216,.04);}
.det-zone.secondary-zone{border-color:#92400e;background:rgba(146,64,14,.04);}
.det-zone.drag-over{transform:scale(1.02);}
.det-zone.primary-zone.drag-over{border-color:#60a5fa;background:rgba(96,165,250,.08);}
.det-zone.secondary-zone.drag-over{border-color:#fbbf24;background:rgba(251,191,36,.07);}
.zone-header{display:flex;align-items:center;gap:10px;margin-bottom:14px;padding-bottom:12px;border-bottom:1px solid #1f2937;}
.zone-badge{padding:4px 12px;border-radius:20px;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;}
.zone-badge.p{background:rgba(29,78,216,.15);color:#60a5fa;border:1px solid rgba(29,78,216,.25);}
.zone-badge.s{background:rgba(146,64,14,.15);color:#fbbf24;border:1px solid rgba(146,64,14,.25);}
.zone-icon{font-size:22px;}
.zone-desc{font-size:11.5px;color:#4b5563;line-height:1.5;margin-bottom:12px;}
.dropped-list{display:flex;flex-direction:column;gap:8px;}
.dropped-card{border-radius:8px;padding:9px 12px;display:flex;align-items:center;gap:9px;font-size:12.5px;font-weight:600;color:#e2e8f0;}
.dropped-card.p-card{background:rgba(29,78,216,.12);border:1px solid rgba(29,78,216,.25);}
.dropped-card.s-card{background:rgba(146,64,14,.12);border:1px solid rgba(146,64,14,.25);}
.dc-icon{font-size:15px;}

/* -- Evidence cards panel -- */
.evidence-panel{background:#0d1117;border:1px solid #1f2937;border-radius:14px;padding:18px;}
.ev-panel-title{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#4b5563;margin-bottom:14px;}
.ev-cards-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;}
.evidence-card{background:#111827;border:1.5px solid #1f2937;border-radius:10px;padding:13px 12px;cursor:grab;user-select:none;transition:all .18s;display:flex;align-items:flex-start;gap:10px;}
.evidence-card:hover{border-color:#2563eb;transform:translateY(-3px);box-shadow:0 6px 18px rgba(37,99,235,.18);}
.evidence-card.dragging{opacity:.3;transform:scale(.95);}
.evidence-card.used{opacity:.25;pointer-events:none;filter:grayscale(1);}
.ec-icon{font-size:22px;flex-shrink:0;margin-top:1px;}
.ec-name{font-size:12.5px;font-weight:700;color:#e2e8f0;line-height:1.3;margin-bottom:2px;}
.ec-malay{font-size:11px;color:#4b5563;font-style:italic;}

/* -- Info box -- */
.info-box{background:#0d1117;border:1px solid #1f2937;border-radius:12px;padding:14px;margin-top:14px;}
.ib-label{font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#4b5563;margin-bottom:7px;}
.ib-text{font-size:12px;color:#4b5563;line-height:1.7;}

/* -- Attempt + reset -- */
.attempt-badge{display:inline-flex;align-items:center;gap:5px;background:#111827;border:1px solid #1f2937;border-radius:20px;padding:4px 12px;font-size:11.5px;color:#6b7280;margin-bottom:12px;}
.btn-reset-det{width:100%;padding:11px;border-radius:10px;background:#111827;color:#6b7280;border:1px solid #1f2937;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;transition:.15s;margin-top:10px;}
.btn-reset-det:hover{background:#1f2937;color:#e2e8f0;}

/* -- Win -- */
.win-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:8888;align-items:center;justify-content:center;backdrop-filter:blur(6px);}
.win-overlay.show{display:flex;}
.win-card{background:#0d1117;border:1.5px solid #1f2937;border-radius:20px;padding:40px 36px;text-align:center;max-width:460px;width:90%;box-shadow:0 24px 64px rgba(0,0,0,.5);}
.win-emoji{font-size:72px;animation:det-bounce .9s ease-in-out infinite alternate;}
@keyframes det-bounce{from{transform:translateY(0) rotate(-5deg);}to{transform:translateY(-14px) rotate(5deg);}}
.win-title{font-size:24px;font-weight:800;color:#fbbf24;margin:14px 0 8px;letter-spacing:-.02em;}
.win-sub{font-size:13.5px;color:#6b7280;line-height:1.75;margin-bottom:20px;}
.win-pill{display:inline-flex;align-items:center;gap:8px;background:rgba(251,191,36,.1);border:1.5px solid rgba(251,191,36,.28);color:#fbbf24;padding:10px 26px;border-radius:100px;font-size:16px;font-weight:800;}
.btn-play-again{display:inline-flex;align-items:center;gap:8px;background:#1f2937;color:#94a3b8;border:1px solid #374151;padding:11px 22px;border-radius:10px;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;transition:.15s;margin-top:14px;}
.btn-play-again:hover{background:#374151;color:#e2e8f0;}
canvas#det-confetti{position:fixed;inset:0;pointer-events:none;z-index:9999;}

@media(max-width:860px){.det-layout{grid-template-columns:1fr;}.ev-cards-grid{grid-template-columns:1fr;}}
</style>

<a href="games.php" style="display:inline-flex;align-items:center;gap:7px;font-size:13px;color:var(--text-2);text-decoration:none;margin-bottom:16px;transition:.15s;" onmouseenter="this.style.color='var(--accent)'" onmouseleave="this.style.color='var(--text-2)'">
  <i class="fas fa-arrow-left"></i> Back to Games
</a>

<!-- Hero -->
<div class="det-hero">
  <div class="det-badge"><i class="fas fa-magnifying-glass"></i> Pengajian Am --- Kaedah Sejarah</div>
  <h1>🕵️ The Detective's Evidence <span style="font-weight:400;font-size:15px;color:#64748b;">--- Sumber Primer &amp; Sekunder</span></h1>
  <p>You are a History Detective. Sort each <strong style="color:#fbbf24;">Evidence Card</strong> into the correct zone: <strong style="color:#60a5fa;">Primary Source</strong> (created at the time of the event) or <strong style="color:#fbbf24;">Secondary Source</strong> (created later, interpreting events). Solve all 10 clues to close the case!</p>
</div>

<!-- Case Meter -->
<div class="case-meter">
  <div class="cm-header">
    <div class="cm-title"><i class="fas fa-briefcase"></i> Case Progress --- Kemajuan Siasatan</div>
    <div class="cm-pct" id="cm-pct">0%</div>
  </div>
  <div class="cm-bar-wrap"><div class="cm-bar" id="cm-bar" style="width:0%"></div></div>
  <div class="cm-pips" id="cm-pips"></div>
</div>

<!-- Feedback -->
<div class="det-fb" id="det-fb"></div>

<!-- Drop Zones -->
<div class="det-layout">
  <!-- Primary -->
  <div class="det-zone primary-zone" id="zone-primary"
       ondragover="onZoneOver(event,'primary')"
       ondragleave="onZoneLeave(event,'primary')"
       ondrop="onZoneDrop(event,'primary')">
    <div class="zone-header">
      <div class="zone-icon">📜</div>
      <div>
        <div class="zone-badge p">Sumber Primer</div>
        <div style="font-size:11px;color:#4b5563;margin-top:3px;">Primary Source</div>
      </div>
    </div>
    <div class="zone-desc">Created <strong style="color:#60a5fa;">at the time</strong> of the event by a direct witness or participant. First-hand, original evidence.</div>
    <div class="dropped-list" id="dropped-primary"></div>
  </div>

  <!-- Secondary -->
  <div class="det-zone secondary-zone" id="zone-secondary"
       ondragover="onZoneOver(event,'secondary')"
       ondragleave="onZoneLeave(event,'secondary')"
       ondrop="onZoneDrop(event,'secondary')">
    <div class="zone-header">
      <div class="zone-icon">📚</div>
      <div>
        <div class="zone-badge s">Sumber Sekunder</div>
        <div style="font-size:11px;color:#4b5563;margin-top:3px;">Secondary Source</div>
      </div>
    </div>
    <div class="zone-desc">Created <strong style="color:#fbbf24;">after</strong> the event by someone who analyses, interprets or summarises primary sources.</div>
    <div class="dropped-list" id="dropped-secondary"></div>
  </div>
</div>

<!-- Evidence Cards -->
<div style="display:grid;grid-template-columns:1fr 320px;gap:16px;align-items:start;">
  <div>
    <div class="evidence-panel">
      <div class="ev-panel-title"><i class="fas fa-folder-open"></i> Evidence Files --- drag to classify</div>
      <div class="ev-cards-grid" id="ev-cards-grid"></div>
    </div>
  </div>
  <div>
    <div class="attempt-badge"><i class="fas fa-redo"></i> Attempt: <strong id="attempt-num">1</strong></div>
    <div class="info-box">
      <div class="ib-label">🔑 Key Distinction</div>
      <div class="ib-text" id="key-fact"></div>
    </div>
    <button class="btn-reset-det" onclick="resetGame()"><i class="fas fa-rotate"></i> Reset Case</button>
  </div>
</div>

<!-- Win Overlay -->
<div class="win-overlay" id="win-overlay">
  <canvas id="det-confetti"></canvas>
  <div class="win-card">
    <div class="win-emoji">🕵️</div>
    <div class="win-title">Case Solved! Kes Diselesaikan!</div>
    <div class="win-sub">
      Syabas, Detektif! You have correctly classified all 10 historical sources.<br>
      <em>"A good historian questions every source."</em>
    </div>
    <div class="win-pill" id="win-score"><i class="fas fa-star"></i> Score: ---</div><br>
    <button class="btn-play-again" onclick="resetGame()"><i class="fas fa-rotate"></i> New Case</button>
  </div>
</div>

<script>
// -- Evidence Data -------------------------------------------------
const EVIDENCE = [
  { id:'e1',  icon:'🏺', name:'Ancient Artifact',          malay:'Artifak Purba',            type:'primary',
    fb:'An artifact is a physical object from the period itself --- it is a direct, first-hand primary source created at the time.' },
  { id:'e2',  icon:'📔', name:'Diary Entry',               malay:'Catatan Diari Peribadi',   type:'primary',
    fb:'A diary is written by a person experiencing events directly --- it is a first-hand account and therefore a primary source.' },
  { id:'e3',  icon:'📋', name:'Government Record',         malay:'Rekod Kerajaan Rasmi',      type:'primary',
    fb:'Official government records (census, treaties, laws) are produced during the event and are primary sources.' },
  { id:'e4',  icon:'📷', name:'Photograph',                malay:'Gambar/Foto Asal',          type:'primary',
    fb:'A photograph taken at the time of an event is a direct visual record --- a primary source.' },
  { id:'e5',  icon:'🗣️', name:'Oral Testimony',           malay:'Keterangan Lisan Saksi',    type:'primary',
    fb:'Oral testimony from an eyewitness provides first-hand experience of an event --- it is a primary source.' },
  { id:'e6',  icon:'📖', name:'Textbook',                  malay:'Buku Teks Sejarah',         type:'secondary',
    fb:'A textbook is written long after events, summarising and interpreting them. It is a secondary source, not primary.' },
  { id:'e7',  icon:'🎬', name:'Documentary Film',          malay:'Filem Dokumentari',         type:'secondary',
    fb:'A documentary is produced after events, using analysis and interpretation. It is a secondary source.' },
  { id:'e8',  icon:'🔬', name:'Academic Journal Article',  malay:'Artikel Jurnal Akademik',   type:'secondary',
    fb:'Academic articles analyse and interpret historical events after they occur. They are secondary sources.' },
  { id:'e9',  icon:'📰', name:'Newspaper Article',         malay:'Artikel Akhbar (Analisis)', type:'secondary',
    fb:'Analytical newspaper articles written after events are secondary. (Note: a news report written *during* events can be primary!)' },
  { id:'e10', icon:'🌐', name:'Website Summary',           malay:'Ringkasan Laman Web',       type:'secondary',
    fb:'A website summarising historical events uses other sources --- it is a secondary source, not a first-hand account.' },
];

const KEY_FACTS = [
  'Sumber Primer = dicipta SEMASA peristiwa berlaku. Sumber Sekunder = dicipta SELEPAS peristiwa, berdasarkan sumber lain.',
  'Primary sources give raw evidence; secondary sources provide analysis and interpretation of that evidence.',
  'The same document can shift --- a news report written during a war is primary; a book about that war written 50 years later is secondary.',
  'Sejarawan menggunakan sumber primer sebagai bukti utama dan sumber sekunder untuk konteks dan tafsiran.',
];

let solved   = new Set();
let attempts = 1;
let dragId   = null;

// -- Init ----------------------------------------------------------
function init() {
  solved   = new Set();
  attempts = 1;
  dragId   = null;
  document.getElementById('attempt-num').textContent = '1';
  document.getElementById('dropped-primary').innerHTML   = '';
  document.getElementById('dropped-secondary').innerHTML = '';
  document.getElementById('win-overlay').classList.remove('show');
  hideFb();
  renderCards();
  updateMeter();
  renderPips();
  document.getElementById('key-fact').textContent = KEY_FACTS[Math.floor(Math.random()*KEY_FACTS.length)];
}

// -- Render cards --------------------------------------------------
function renderCards() {
  document.getElementById('ev-cards-grid').innerHTML = EVIDENCE.map(e => `
    <div class="evidence-card ${solved.has(e.id)?'used':''}" id="card-${e.id}"
         draggable="true"
         ondragstart="onDragStart(event,'${e.id}')"
         ondragend="onDragEnd(event)">
      <div class="ec-icon">${e.icon}</div>
      <div>
        <div class="ec-name">${e.name}</div>
        <div class="ec-malay">${e.malay}</div>
      </div>
    </div>`).join('');
}

// -- Drag handlers -------------------------------------------------
function onDragStart(e, id) {
  if (solved.has(id)) { e.preventDefault(); return; }
  dragId = id;
  setTimeout(()=>{ document.getElementById('card-'+id)?.classList.add('dragging'); },0);
  e.dataTransfer.effectAllowed = 'move';
}
function onDragEnd() {
  if (dragId) document.getElementById('card-'+dragId)?.classList.remove('dragging');
}
function onZoneOver(e, zone) {
  e.preventDefault();
  document.getElementById('zone-'+zone)?.classList.add('drag-over');
}
function onZoneLeave(e, zone) {
  document.getElementById('zone-'+zone)?.classList.remove('drag-over');
}
function onZoneDrop(e, zone) {
  e.preventDefault();
  document.getElementById('zone-'+zone)?.classList.remove('drag-over');
  if (!dragId) return;

  const ev = EVIDENCE.find(x => x.id === dragId);
  if (!ev) return;
  dragId = null;

  if (ev.type === zone) {
    // ✅ Correct
    solved.add(ev.id);
    const listId = 'dropped-' + zone;
    const cls    = zone === 'primary' ? 'p-card' : 's-card';
    document.getElementById(listId).insertAdjacentHTML('beforeend',
      `<div class="dropped-card ${cls}"><div class="dc-icon">${ev.icon}</div><div><strong>${ev.name}</strong><br><span style="font-size:10.5px;opacity:.6;">${ev.malay}</span></div></div>`
    );
    showFb('right', `✅ Betul! --- ${ev.name}`, ev.fb);
    renderCards();
    updateMeter();
    renderPips();
    if (solved.size === EVIDENCE.length) setTimeout(showWin, 800);
  } else {
    // ❌ Wrong
    attempts++;
    document.getElementById('attempt-num').textContent = attempts;
    const zoneName = zone === 'primary' ? 'Sumber Primer' : 'Sumber Sekunder';
    showFb('wrong',
      `❌ Tidak Tepat! ${ev.name} bukan ${zoneName}`,
      ev.fb + `<br><br><em>💡 Cuba semula --- perhatikan sama ada ia dicipta SEMASA atau SELEPAS peristiwa berlaku.</em>`
    );
    const zEl = document.getElementById('zone-'+zone);
    if (zEl) {
      zEl.style.borderColor='#ef4444';
      setTimeout(()=>{ zEl.style.borderColor=''; },1600);
    }
  }
}

// -- Meter ---------------------------------------------------------
function updateMeter() {
  const pct = Math.round((solved.size / EVIDENCE.length) * 100);
  document.getElementById('cm-bar').style.width  = pct + '%';
  document.getElementById('cm-pct').textContent  = pct + '%';
}
function renderPips() {
  document.getElementById('cm-pips').innerHTML = EVIDENCE.map(e =>
    `<div class="cm-pip ${solved.has(e.id)?'solved':''}" title="${e.name}">${solved.has(e.id)?'✓':'·'}</div>`
  ).join('');
}

// -- Win -----------------------------------------------------------
function showWin() {
  const score = Math.max(10, 100 - (attempts-1)*7);
  fetch('detective_evidence.php',{
    method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:'action=save&attempts='+attempts
  });
  document.getElementById('win-score').innerHTML = '<i class="fas fa-star"></i> Score: '+score+'/100';
  document.getElementById('win-overlay').classList.add('show');
  launchConfetti();
}

// -- Feedback ------------------------------------------------------
function showFb(type, title, body) {
  const b = document.getElementById('det-fb');
  b.className = 'det-fb show '+type;
  b.innerHTML = `<div class="fbh">${title}</div>${body}`;
  b.scrollIntoView({behavior:'smooth',block:'nearest'});
}
function hideFb() { document.getElementById('det-fb').classList.remove('show'); }

// -- Confetti ------------------------------------------------------
function launchConfetti() {
  const cv = document.getElementById('det-confetti');
  const cx = cv.getContext('2d');
  cv.width=innerWidth; cv.height=innerHeight;
  const ps = Array.from({length:140},()=>({
    x:Math.random()*cv.width, y:-20,
    w:Math.random()*10+4, h:Math.random()*6+3,
    c:['#fbbf24','#60a5fa','#22c55e','#f472b6','#a78bfa'][~~(Math.random()*5)],
    r:Math.random()*360, vx:(Math.random()-.5)*3, vy:Math.random()*4+2, vr:Math.random()*5-2.5
  }));
  let f=0;
  (function draw(){
    cx.clearRect(0,0,cv.width,cv.height);
    ps.forEach(p=>{ p.x+=p.vx; p.y+=p.vy; p.r+=p.vr;
      cx.save(); cx.translate(p.x,p.y); cx.rotate(p.r*Math.PI/180);
      cx.fillStyle=p.c; cx.fillRect(-p.w/2,-p.h/2,p.w,p.h); cx.restore();
    });
    if(++f<220) requestAnimationFrame(draw);
    else cx.clearRect(0,0,cv.width,cv.height);
  })();
}

function resetGame() {
  document.getElementById('win-overlay').classList.remove('show');
  init();
}
init();
</script>
<?php include '../includes/layout_bottom.php'; ?>
