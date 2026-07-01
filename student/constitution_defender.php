<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student'); exit;
}
$sid = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action']) && $_POST['action']==='save') {
    $attempts = (int)($_POST['attempts'] ?? 1);
    $score    = max(10, 100 - ($attempts - 1) * 8);
    $st = $conn->prepare("INSERT INTO game_session (UserID,GameID,Score,MaxScore) VALUES (?,998,?,100)");
    $st->bind_param("ii", $sid, $score); $st->execute();
    $act = "Student Completed: Constitution Defender (Score: $score/100)";
    $ls  = $conn->prepare("INSERT INTO activity_log (UserID,ActivityType) VALUES (?,?)");
    $ls->bind_param("is", $sid, $act); $ls->execute();
    echo json_encode(['ok'=>true,'score'=>$score]); exit;
}

$role='student'; $pageName='Constitution Defender'; $pageTitle='Constitution Defender --- Pertahan Perlembagaan';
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
:root{--gold:#f0b429;--shield-green:#22c55e;--dark:#0d1117;--dark2:#161b22;--border:#30363d;}

/* Layout */
.cd-wrap{display:grid;grid-template-columns:1fr 320px;gap:20px;align-items:start;}
.cd-hero{background:linear-gradient(135deg,#0a0f1a,#0d2137 50%,#0a0f1a);border-radius:16px;padding:26px 28px;color:#fff;margin-bottom:20px;border:1px solid #1e3a5f;position:relative;overflow:hidden;}
.cd-hero::before{content:'';position:absolute;top:-80px;left:-80px;width:260px;height:260px;border-radius:50%;background:radial-gradient(circle,rgba(240,180,41,.15),transparent 70%);pointer-events:none;}
.cd-hero h1{font-size:21px;font-weight:800;margin-bottom:6px;letter-spacing:-.02em;}
.cd-hero p{font-size:13px;color:#94a3b8;line-height:1.65;}
.cd-badge{display:inline-flex;align-items:center;gap:6px;background:rgba(240,180,41,.12);border:1px solid rgba(240,180,41,.28);color:#f0b429;font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;padding:4px 12px;border-radius:20px;margin-bottom:12px;}

/* Shield Meter */
.shield-section{background:#0d1117;border:1px solid #1e3a5f;border-radius:14px;padding:18px;margin-bottom:20px;}
.shield-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;}
.shield-title{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#64748b;}
.shield-pct{font-size:22px;font-weight:800;color:#f0b429;font-family:'Plus Jakarta Sans',sans-serif;}
.shield-bar-wrap{height:14px;background:#1e293b;border-radius:7px;overflow:hidden;margin-bottom:6px;}
.shield-bar{height:100%;border-radius:7px;background:linear-gradient(90deg,#1e3a8a,#2563eb,#22c55e);transition:width .6s cubic-bezier(.4,0,.2,1);}
.shield-icons{display:flex;gap:6px;margin-top:8px;}
.shield-pip{width:28px;height:28px;border-radius:6px;border:2px solid #30363d;display:flex;align-items:center;justify-content:center;font-size:13px;transition:.3s;}
.shield-pip.active{border-color:#22c55e;background:rgba(34,197,94,.12);}

/* Institution zones */
.zones-grid{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:20px;}
.zone{border:2px dashed #30363d;border-radius:14px;padding:16px 12px;text-align:center;transition:.25s;min-height:130px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;position:relative;}
.zone.drag-over{border-color:#2563eb;background:rgba(37,99,235,.07);transform:scale(1.02);}
.zone.matched{border-color:#22c55e;border-style:solid;background:rgba(34,197,94,.06);}
.zone-icon{font-size:30px;margin-bottom:4px;}
.zone-name{font-size:12px;font-weight:700;color:#e2e8f0;line-height:1.3;}
.zone-article{font-size:10.5px;color:#22c55e;font-weight:600;margin-top:4px;background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.2);border-radius:8px;padding:3px 8px;display:none;}
.zone.matched .zone-article{display:block;}
.zone-sub{font-size:10px;color:#475569;line-height:1.4;}

/* Article cards */
.cards-panel{background:#0d1117;border:1px solid #30363d;border-radius:14px;padding:18px;}
.article-card{background:#161b22;border:1.5px solid #1e3a5f;border-radius:10px;padding:12px 14px;margin-bottom:10px;cursor:grab;user-select:none;transition:all .18s;position:relative;overflow:hidden;}
.article-card::before{content:'';position:absolute;left:0;top:0;bottom:0;width:3px;background:linear-gradient(180deg,#f0b429,#b45309);}
.article-card:hover{border-color:#2563eb;transform:translateX(-4px);box-shadow:0 4px 16px rgba(37,99,235,.2);}
.article-card.dragging{opacity:.35;transform:scale(.96);}
.article-card.used{opacity:.3;pointer-events:none;filter:grayscale(1);}
.ac-perkara{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.07em;color:#f0b429;margin-bottom:4px;}
.ac-desc{font-size:12.5px;font-weight:600;color:#e2e8f0;line-height:1.4;}
.ac-sub{font-size:11px;color:#64748b;margin-top:3px;}

/* Feedback */
.cd-feedback{border-radius:12px;padding:15px 18px;margin-bottom:18px;font-size:13.5px;line-height:1.65;display:none;}
.cd-feedback.show{display:block;}
.cd-feedback.wrong{background:#160808;border:1.5px solid #ef4444;color:#fca5a5;}
.cd-feedback.right{background:#071610;border:1.5px solid #22c55e;color:#86efac;}
.cd-feedback .fb-head{font-weight:800;font-size:13.5px;margin-bottom:5px;display:flex;align-items:center;gap:7px;}

/* Win */
.win-screen{display:none;text-align:center;padding:32px 16px;}
.win-screen.show{display:block;}
.win-shield{font-size:80px;animation:pulse-shield 1.2s ease-in-out infinite alternate;}
@keyframes pulse-shield{from{transform:scale(1);}to{transform:scale(1.1) rotate(-3deg);}}
.win-title{font-size:24px;font-weight:800;color:#f0b429;margin:14px 0 8px;letter-spacing:-.02em;}
.win-sub{font-size:13.5px;color:#94a3b8;line-height:1.7;margin-bottom:20px;}
.score-pill{display:inline-flex;align-items:center;gap:8px;background:rgba(240,180,41,.12);border:1.5px solid rgba(240,180,41,.3);color:#f0b429;padding:10px 24px;border-radius:100px;font-size:16px;font-weight:800;}

/* Attempt + Reset */
.attempt-badge{display:inline-flex;align-items:center;gap:5px;background:#1e293b;border:1px solid #30363d;border-radius:20px;padding:4px 12px;font-size:11.5px;color:#94a3b8;margin-bottom:12px;}
.btn-reset-cd{width:100%;padding:11px;border-radius:10px;background:#1e293b;color:#94a3b8;border:1px solid #30363d;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;transition:.15s;margin-top:10px;}
.btn-reset-cd:hover{background:#27313f;color:#e2e8f0;}

/* Trivia */
.trivia-box{background:#0d1117;border:1px solid #30363d;border-radius:12px;padding:14px;margin-top:12px;}
.trivia-box .tb-label{font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#475569;margin-bottom:8px;}
.trivia-box p{font-size:12px;color:#64748b;line-height:1.7;}

@media(max-width:920px){.cd-wrap{grid-template-columns:1fr;}.zones-grid{grid-template-columns:1fr 1fr;}}
@media(max-width:560px){.zones-grid{grid-template-columns:1fr;}}
</style>

<a href="games.php" style="display:inline-flex;align-items:center;gap:7px;font-size:13px;color:var(--text-2);text-decoration:none;margin-bottom:16px;transition:.15s;" onmouseenter="this.style.color='var(--accent)'" onmouseleave="this.style.color='var(--text-2)'">
  <i class="fas fa-arrow-left"></i> Back to Games
</a>

<div class="cd-hero">
  <div class="cd-badge"><i class="fas fa-shield-halved"></i> Pengajian Am --- Perlembagaan Malaysia</div>
  <h1>🛡️ Constitution Defender <span style="font-weight:400;font-size:15px;color:#64748b;">--- Pertahan Perlembagaan</span></h1>
  <p>You are the Guardian of Malaysia's Federal Constitution. Drag each <strong style="color:#f0b429;">Perkara (Article)</strong> card onto the correct Institution Zone. Each correct match strengthens the <strong style="color:#22c55e;">Shield of Sovereignty</strong>!</p>
</div>

<!-- Shield Meter -->
<div class="shield-section">
  <div class="shield-header">
    <div class="shield-title"><i class="fas fa-shield-halved"></i> Shield of Sovereignty --- Perisai Kedaulatan</div>
    <div class="shield-pct" id="shield-pct">0%</div>
  </div>
  <div class="shield-bar-wrap"><div class="shield-bar" id="shield-bar" style="width:0%"></div></div>
  <div class="shield-icons" id="shield-pips"></div>
</div>

<div class="cd-feedback" id="cd-feedback"></div>

<div class="cd-wrap">
  <!-- Left: Institution Zones -->
  <div>
    <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#475569;margin-bottom:12px;"><i class="fas fa-building-columns"></i> Institution Zones --- drop the correct Perkara here</div>
    <div class="zones-grid" id="zones-grid"></div>
    <div class="win-screen" id="win-screen">
      <canvas id="confetti-cd" style="position:fixed;top:0;left:0;width:100%;height:100%;pointer-events:none;z-index:9999;"></canvas>
      <div class="win-shield">🛡️</div>
      <div class="win-title">Kedaulatan Malaysia Terpelihara!</div>
      <div class="win-sub">
        Tahniah Penjaga Perlembagaan! You have successfully matched all constitutional articles<br>
        to their rightful institutions. <em>Malaysia Kekal Berdaulat!</em>
      </div>
      <div class="score-pill" id="win-score"><i class="fas fa-star"></i> Score: ---</div>
      <br><br>
      <button class="btn-reset-cd" style="max-width:200px;margin:0 auto;" onclick="resetGame()"><i class="fas fa-rotate"></i> Play Again</button>
    </div>
  </div>

  <!-- Right: Cards + controls -->
  <div>
    <div class="attempt-badge"><i class="fas fa-redo"></i> Attempt: <strong id="attempt-num">1</strong></div>
    <div class="cards-panel">
      <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#475569;margin-bottom:12px;"><i class="fas fa-file-contract"></i> Perkara Cards --- drag to match</div>
      <div id="cards-list"></div>
    </div>
    <button class="btn-reset-cd" onclick="resetGame()"><i class="fas fa-rotate"></i> Reset Game</button>
    <div class="trivia-box">
      <div class="tb-label">📖 Constitutional Fact</div>
      <p id="trivia-text"></p>
    </div>
  </div>
</div>

<script>
// -- Data ---------------------------------------------------------
const INSTITUTIONS = [
  { id:'ydpa',      name:'Yang di-Pertuan Agong', icon:'👑', sub:'Ketua Utama Negara' },
  { id:'parlimen',  name:'Parlimen',               icon:'🏛️', sub:'Dewan Rakyat & Dewan Negara' },
  { id:'eksekutif', name:'Eksekutif / Kabinet',    icon:'⚙️', sub:'Jemaah Menteri' },
  { id:'kehakiman', name:'Kehakiman',               icon:'⚖️', sub:'Mahkamah Persekutuan' },
  { id:'rajraja',   name:'Majlis Raja-Raja',        icon:'👥', sub:'Conference of Rulers' },
  { id:'perlembagaan', name:'Perlembagaan',         icon:'📜', sub:'Undang-Undang Tertinggi' },
];

const ARTICLES = [
  { id:'a32', perkara:'Perkara 32', desc:'Yang di-Pertuan Agong adalah Ketua Utama Persekutuan', hint:'Kuasa Agong', target:'ydpa',
    feedback_wrong: 'Perkara 32 menetapkan Yang di-Pertuan Agong sebagai Ketua Utama Negara --- bukan institusi lain. Hanya Agong yang memegang peranan ini secara perlembagaan.' },
  { id:'a44', perkara:'Perkara 44', desc:'Kuasa perundangan Persekutuan ada pada Parlimen', hint:'Badan Perundangan', target:'parlimen',
    feedback_wrong: 'Perkara 44 berkaitan dengan Parlimen --- badan yang membuat undang-undang persekutuan. Bukan kuasa eksekutif atau kehakiman!' },
  { id:'a39', perkara:'Perkara 39', desc:'Kuasa eksekutif Persekutuan ada pada Yang di-Pertuan Agong, dijalankan oleh Kabinet', hint:'Pemerintahan', target:'eksekutif',
    feedback_wrong: 'Perkara 39 menetapkan kuasa eksekutif --- kuasa pemerintahan yang dijalankan oleh Jemaah Menteri (Kabinet), bukan badan perundangan atau kehakiman.' },
  { id:'a121', perkara:'Perkara 121', desc:'Kuasa kehakiman ada pada Mahkamah Tinggi Persekutuan', hint:'Pengadilan', target:'kehakiman',
    feedback_wrong: 'Perkara 121 berkaitan Mahkamah Tinggi --- institusi kehakiman yang bebas untuk mentafsir undang-undang. Ia tidak tergolong di bawah Parlimen atau Kabinet.' },
  { id:'a38', perkara:'Perkara 38', desc:'Majlis Raja-Raja boleh memperakukan pindaan Perlembagaan tertentu', hint:'Majlis Diraja', target:'rajraja',
    feedback_wrong: 'Perkara 38 merujuk kepada Majlis Raja-Raja --- badan yang terdiri daripada semua Raja dan Yang di-Pertua Negeri. Ia bukan Parlimen atau Kabinet.' },
  { id:'a4', perkara:'Perkara 4', desc:'Perlembagaan Persekutuan adalah undang-undang tertinggi negara', hint:'Supremasi Perlembagaan', target:'perlembagaan',
    feedback_wrong: 'Perkara 4 menyatakan Perlembagaan sebagai undang-undang tertinggi yang mengikat SEMUA institusi --- ia bukan milik satu institusi sahaja, tetapi menjadi asas kepada semuanya.' },
];

const TRIVIA = [
  'Perlembagaan Persekutuan Malaysia digubal pada tahun 1957 berdasarkan Perjanjian Persekutuan Tanah Melayu 1948.',
  'Yang di-Pertuan Agong dipilih oleh Majlis Raja-Raja setiap 5 tahun secara bergilir-gilir.',
  'Malaysia mengamalkan sistem dua dewan (bicameral): Dewan Rakyat dan Dewan Negara.',
  'Kehakiman Malaysia adalah bebas daripada pengaruh eksekutif untuk memastikan keadilan yang saksama.',
  'Perlembagaan Malaysia mengandungi 183 Perkara dan beberapa Jadual yang mengawal sistem kerajaan.',
  'Kontrak Sosial termaktub dalam Perlembagaan melalui Perkara 14, 152, 153 dan 181.',
];

let matched   = new Set();
let attempts  = 1;
let dragId    = null;

// -- Init ----------------------------------------------------------
function init() {
  matched   = new Set();
  attempts  = 1;
  dragId    = null;
  document.getElementById('attempt-num').textContent = '1';
  document.getElementById('win-screen').classList.remove('show');
  document.getElementById('zones-grid').style.display = 'grid';
  hideFeedback();
  renderZones();
  renderCards();
  updateShield();
  document.getElementById('trivia-text').textContent = TRIVIA[Math.floor(Math.random()*TRIVIA.length)];
  renderPips();
}

// -- Zones ---------------------------------------------------------
function renderZones() {
  document.getElementById('zones-grid').innerHTML = INSTITUTIONS.map(inst => {
    const matchedArt = ARTICLES.find(a => a.target === inst.id && matched.has(a.id));
    return `
    <div class="zone ${matchedArt?'matched':''}" id="zone-${inst.id}"
         ondragover="onZoneOver(event,'${inst.id}')"
         ondragleave="onZoneLeave(event,'${inst.id}')"
         ondrop="onZoneDrop(event,'${inst.id}')">
      <div class="zone-icon">${inst.icon}</div>
      <div class="zone-name">${inst.name}</div>
      <div class="zone-sub">${inst.sub}</div>
      ${matchedArt?`<div class="zone-article">✓ ${matchedArt.perkara}</div>`:''}
    </div>`;
  }).join('');
}

// -- Cards ---------------------------------------------------------
function renderCards() {
  document.getElementById('cards-list').innerHTML = ARTICLES.map(a => `
    <div class="article-card ${matched.has(a.id)?'used':''}" id="card-${a.id}"
         draggable="true"
         ondragstart="onDragStart(event,'${a.id}')"
         ondragend="onDragEnd(event)">
      <div class="ac-perkara">${a.perkara} · ${a.hint}</div>
      <div class="ac-desc">${a.desc}</div>
    </div>`).join('');
}

// -- Drag ----------------------------------------------------------
function onDragStart(e, id) {
  if (matched.has(id)) { e.preventDefault(); return; }
  dragId = id;
  setTimeout(()=>{ const el=document.getElementById('card-'+id); if(el) el.classList.add('dragging'); },0);
  e.dataTransfer.effectAllowed='move';
}
function onDragEnd(e) {
  if(dragId){ const el=document.getElementById('card-'+dragId); if(el) el.classList.remove('dragging'); }
}
function onZoneOver(e, zoneId) {
  e.preventDefault();
  document.getElementById('zone-'+zoneId)?.classList.add('drag-over');
}
function onZoneLeave(e, zoneId) {
  document.getElementById('zone-'+zoneId)?.classList.remove('drag-over');
}
function onZoneDrop(e, zoneId) {
  e.preventDefault();
  document.getElementById('zone-'+zoneId)?.classList.remove('drag-over');
  if (!dragId) return;

  const art  = ARTICLES.find(a => a.id === dragId);
  const inst = INSTITUTIONS.find(i => i.id === zoneId);
  if (!art || !inst) return;

  if (art.target === zoneId) {
    // Correct!
    matched.add(art.id);
    showFeedback('right',
      `✅ Betul! ${art.perkara} → ${inst.name}`,
      `<strong>${art.perkara}</strong> memang berkaitan dengan <strong>${inst.name}</strong>. ${art.desc}.`
    );
    renderZones();
    renderCards();
    updateShield();
    renderPips();
    if (matched.size === ARTICLES.length) setTimeout(showWin, 900);
  } else {
    // Wrong!
    attempts++;
    document.getElementById('attempt-num').textContent = attempts;
    showFeedback('wrong',
      `❌ Tidak Tepat! ${art.perkara} ≠ ${inst.name}`,
      art.feedback_wrong
    );
    // Flash zone
    const zEl = document.getElementById('zone-'+zoneId);
    if (zEl) {
      zEl.style.borderColor='#ef4444';
      zEl.style.background='rgba(239,68,68,.07)';
      setTimeout(()=>{ zEl.style.borderColor=''; zEl.style.background=''; },1800);
    }
  }
  dragId = null;
}

// -- Shield --------------------------------------------------------
function updateShield() {
  const pct = Math.round((matched.size / ARTICLES.length)*100);
  document.getElementById('shield-bar').style.width = pct+'%';
  document.getElementById('shield-pct').textContent  = pct+'%';
}
function renderPips() {
  document.getElementById('shield-pips').innerHTML = ARTICLES.map((a,i) =>
    `<div class="shield-pip ${matched.has(a.id)?'active':''}" title="${a.perkara}">
      ${matched.has(a.id)?'✓':'·'}
    </div>`
  ).join('');
}

// -- Win -----------------------------------------------------------
function showWin() {
  const score = Math.max(10, 100 - (attempts-1)*8);
  fetch('constitution_defender.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:'action=save&attempts='+attempts
  });
  document.getElementById('zones-grid').style.display='none';
  document.getElementById('win-screen').classList.add('show');
  document.getElementById('win-score').innerHTML = '<i class="fas fa-star"></i> Score: '+score+'/100';
  hideFeedback();
  launchConfetti();
}

// -- Feedback ------------------------------------------------------
function showFeedback(type, title, body) {
  const box = document.getElementById('cd-feedback');
  box.className = 'cd-feedback show '+type;
  box.innerHTML = `<div class="fb-head">${title}</div>${body}`;
  box.scrollIntoView({behavior:'smooth',block:'nearest'});
}
function hideFeedback() { document.getElementById('cd-feedback').classList.remove('show'); }

// -- Confetti ------------------------------------------------------
function launchConfetti() {
  const cv = document.getElementById('confetti-cd');
  const ctx = cv.getContext('2d');
  cv.width=innerWidth; cv.height=innerHeight;
  const ps = Array.from({length:130},()=>({
    x:Math.random()*cv.width, y:-20,
    w:Math.random()*10+4, h:Math.random()*6+3,
    c:['#f0b429','#22c55e','#2563eb','#a855f7','#ef4444'][Math.floor(Math.random()*5)],
    r:Math.random()*360, vx:(Math.random()-.5)*2.5, vy:Math.random()*4+2, vr:Math.random()*5-2.5
  }));
  let f=0;
  (function draw(){
    ctx.clearRect(0,0,cv.width,cv.height);
    ps.forEach(p=>{ p.x+=p.vx; p.y+=p.vy; p.r+=p.vr;
      ctx.save(); ctx.translate(p.x,p.y); ctx.rotate(p.r*Math.PI/180);
      ctx.fillStyle=p.c; ctx.fillRect(-p.w/2,-p.h/2,p.w,p.h); ctx.restore();
    });
    if(++f<200) requestAnimationFrame(draw);
    else ctx.clearRect(0,0,cv.width,cv.height);
  })();
}

function resetGame() { init(); }
init();
</script>
<?php include '../includes/layout_bottom.php'; ?>
