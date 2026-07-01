<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student'); exit;
}
$sid = (int)$_SESSION['user_id'];

// Save score via AJAX
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['action']) && $_POST['action']==='save') {
    $attempts = (int)($_POST['attempts'] ?? 1);
    $score    = max(0, 100 - ($attempts - 1) * 10);
    $st = $conn->prepare("INSERT INTO game_session (UserID,GameID,Score,MaxScore) VALUES (?,999,?,100)");
    $st->bind_param("ii", $sid, $score);
    $st->execute();
    $act = "Student Completed: The Bill Architect (Score: $score/100)";
    $ls  = $conn->prepare("INSERT INTO activity_log (UserID,ActivityType) VALUES (?,?)");
    $ls->bind_param("is", $sid, $act); $ls->execute();
    echo json_encode(['ok'=>true,'score'=>$score]); exit;
}

$role='student'; $pageName='Bill Architect'; $pageTitle='The Bill Architect --- Gubal Undang-Undang';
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
:root{--game-dark:#0d1117;--game-card:#161b22;--game-border:#30363d;--gold:#f0b429;--gold2:#e09d18;}
.ba-wrap{display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start;}
.ba-hero{background:linear-gradient(135deg,#0d1117 0%,#1a2744 50%,#0d1117 100%);border-radius:16px;padding:28px;color:#fff;margin-bottom:20px;border:1px solid #30363d;position:relative;overflow:hidden;}
.ba-hero::before{content:'';position:absolute;top:-60px;right:-60px;width:220px;height:220px;border-radius:50%;background:radial-gradient(circle,rgba(37,99,235,.25),transparent 70%);pointer-events:none;}
.ba-hero h1{font-size:22px;font-weight:800;margin-bottom:6px;letter-spacing:-.02em;}
.ba-hero p{font-size:13px;color:#94a3b8;line-height:1.6;}
.ba-badge{display:inline-flex;align-items:center;gap:6px;background:rgba(240,180,41,.15);border:1px solid rgba(240,180,41,.3);color:#f0b429;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;padding:4px 12px;border-radius:20px;margin-bottom:14px;}

/* Drop zone */
.dropzone-wrap{background:#0d1117;border:2px dashed #30363d;border-radius:14px;padding:20px;min-height:540px;transition:.2s;}
.dropzone-wrap.drag-over{border-color:#2563eb;background:rgba(37,99,235,.05);}
.dropzone-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#475569;margin-bottom:14px;}
.drop-slot{border:1.5px dashed #30363d;border-radius:10px;padding:14px 16px;margin-bottom:10px;min-height:62px;display:flex;align-items:center;gap:12px;transition:.2s;position:relative;}
.drop-slot.filled{border-color:#30363d;border-style:solid;}
.drop-slot .slot-num{width:26px;height:26px;border-radius:50%;background:#1e293b;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;color:#64748b;flex-shrink:0;}
.drop-slot .slot-hint{font-size:12px;color:#334155;font-style:italic;}
.drop-slot.drag-over-slot{border-color:#2563eb;background:rgba(37,99,235,.08);}

/* Action blocks */
.blocks-panel{background:#0d1117;border:1px solid #30363d;border-radius:14px;padding:18px;}
.action-block{background:#161b22;border:1.5px solid #30363d;border-radius:10px;padding:13px 15px;margin-bottom:10px;cursor:grab;transition:all .18s;display:flex;align-items:center;gap:12px;user-select:none;}
.action-block:hover{border-color:#2563eb;transform:translateX(-3px);box-shadow:0 4px 16px rgba(37,99,235,.2);}
.action-block:active{cursor:grabbing;opacity:.8;}
.action-block.dragging{opacity:.4;transform:scale(.97);}
.action-block.used{opacity:.35;pointer-events:none;filter:grayscale(1);}
.ab-icon{width:38px;height:38px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0;}
.ab-text strong{display:block;font-size:13px;font-weight:700;color:#e2e8f0;line-height:1.3;}
.ab-text small{font-size:11px;color:#64748b;}

/* Placed block inside slot */
.placed-block{background:#1e293b;border-radius:8px;padding:10px 13px;flex:1;display:flex;align-items:center;gap:10px;cursor:default;}
.placed-block .pb-icon{width:32px;height:32px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:13px;flex-shrink:0;}
.placed-block strong{font-size:12.5px;color:#e2e8f0;font-weight:600;}
.remove-btn{width:24px;height:24px;border-radius:5px;background:#27313f;border:none;color:#64748b;cursor:pointer;font-size:12px;display:flex;align-items:center;justify-content:center;margin-left:auto;flex-shrink:0;transition:.15s;}
.remove-btn:hover{background:#ef4444;color:#fff;}

/* Feedback */
.feedback-box{border-radius:12px;padding:16px 18px;margin-bottom:18px;font-size:13.5px;line-height:1.6;display:none;}
.feedback-box.show{display:block;}
.feedback-box.wrong{background:#1a0a0a;border:1.5px solid #ef4444;color:#fca5a5;}
.feedback-box.right{background:#0a1a0f;border:1.5px solid #22c55e;color:#86efac;}
.feedback-box .fb-head{font-weight:800;font-size:14px;margin-bottom:6px;display:flex;align-items:center;gap:8px;}

/* Progress */
.progress-track{background:#0d1117;border:1px solid #30363d;border-radius:12px;padding:18px;margin-bottom:18px;}
.progress-track h4{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#475569;margin-bottom:12px;}
.pt-bar-wrap{height:8px;background:#1e293b;border-radius:4px;overflow:hidden;margin-bottom:8px;}
.pt-bar{height:100%;background:linear-gradient(90deg,#1e3a8a,#2563eb);border-radius:4px;transition:width .5s ease;}
.pt-count{font-size:12px;color:#64748b;}

/* Buttons */
.btn-check{width:100%;padding:13px;border-radius:10px;background:linear-gradient(135deg,#1e3a8a,#2563eb);color:#fff;border:none;font-family:inherit;font-size:14px;font-weight:700;cursor:pointer;transition:.15s;margin-bottom:10px;}
.btn-check:hover{opacity:.88;transform:translateY(-1px);}
.btn-reset{width:100%;padding:11px;border-radius:10px;background:#1e293b;color:#94a3b8;border:1px solid #30363d;font-family:inherit;font-size:13px;font-weight:600;cursor:pointer;transition:.15s;}
.btn-reset:hover{background:#27313f;color:#e2e8f0;}

/* Win screen */
.win-screen{display:none;text-align:center;padding:32px 20px;}
.win-screen.show{display:block;}
.win-trophy{font-size:72px;margin-bottom:16px;animation:bounce .8s ease infinite alternate;}
@keyframes bounce{from{transform:translateY(0);}to{transform:translateY(-12px);}}
.win-title{font-size:26px;font-weight:800;color:#f0b429;margin-bottom:8px;letter-spacing:-.02em;}
.win-sub{font-size:14px;color:#94a3b8;margin-bottom:20px;line-height:1.7;}
.score-pill{display:inline-flex;align-items:center;gap:8px;background:rgba(240,180,41,.12);border:1.5px solid rgba(240,180,41,.3);color:#f0b429;padding:10px 22px;border-radius:100px;font-size:16px;font-weight:800;margin-bottom:24px;}
.confetti{position:fixed;pointer-events:none;top:0;left:0;width:100%;height:100%;z-index:9999;}

/* Attempt counter */
.attempt-badge{display:inline-flex;align-items:center;gap:5px;background:#1e293b;border:1px solid #30363d;border-radius:20px;padding:4px 12px;font-size:11.5px;color:#94a3b8;margin-bottom:14px;}

@media(max-width:900px){.ba-wrap{grid-template-columns:1fr;}}
</style>

<a href="games.php" style="display:inline-flex;align-items:center;gap:7px;font-size:13px;color:var(--text-2);text-decoration:none;margin-bottom:18px;transition:.15s;" onmouseenter="this.style.color='var(--accent)'" onmouseleave="this.style.color='var(--text-2)'">
  <i class="fas fa-arrow-left"></i> Back to Games
</a>

<!-- Hero banner -->
<div class="ba-hero">
  <div class="ba-badge"><i class="fas fa-landmark"></i> Pengajian Am --- Semester 1</div>
  <h1>🏛️ The Bill Architect <span style="font-weight:400;font-size:16px;color:#64748b;">--- Gubal Undang-Undang</span></h1>
  <p>You are a government officer. Drag the legislative stages into the correct order to pass a Bill into Law.<br>
  Arrange all <strong style="color:#fff;">8 stages</strong> in the proper sequence --- from drafting to the Government Gazette.</p>
</div>

<div class="ba-wrap">
  <!-- Left: Drop Zone -->
  <div>
    <div class="feedback-box" id="feedback-box"></div>

    <div class="progress-track">
      <h4><i class="fas fa-route"></i> Bill Journey</h4>
      <div class="pt-bar-wrap"><div class="pt-bar" id="pt-bar" style="width:0%"></div></div>
      <div class="pt-count" id="pt-count">0 / 8 stages placed</div>
    </div>

    <div class="dropzone-wrap" id="dropzone" ondragover="onDragOver(event)" ondragleave="onDragLeave(event)" ondrop="onDropZone(event)">
      <div class="dropzone-label"><i class="fas fa-arrows-up-down"></i> Arrange stages here (1 → 8)</div>
      <div id="slots"></div>
    </div>

    <div class="win-screen" id="win-screen">
      <canvas class="confetti" id="confetti-canvas"></canvas>
      <div class="win-trophy">🏆</div>
      <div class="win-title">Undang-Undang Berjaya Digubal!</div>
      <div class="win-sub">
        Tahniah! The Bill has been signed by the Yang di-Pertuan Agong and<br>
        published in the <em>Warta Kerajaan</em>. Malaysia's legal process is complete!
      </div>
      <div class="score-pill" id="score-pill"><i class="fas fa-star"></i> Score: ---</div>
      <br>
      <button class="btn-reset" style="max-width:220px;margin:0 auto;" onclick="resetGame()">
        <i class="fas fa-rotate"></i> Play Again
      </button>
    </div>
  </div>

  <!-- Right: Action Blocks + Controls -->
  <div>
    <div class="attempt-badge" id="attempt-badge"><i class="fas fa-redo"></i> Attempt: <strong id="attempt-num">1</strong></div>

    <div class="blocks-panel">
      <div class="dropzone-label" style="margin-bottom:14px;"><i class="fas fa-grip-vertical"></i> Action Blocks --- drag to arrange</div>
      <div id="blocks-list"></div>
    </div>

    <div style="margin-top:14px;">
      <button class="btn-check" onclick="checkAnswer()"><i class="fas fa-check-circle"></i> Check My Order</button>
      <button class="btn-reset" onclick="resetGame()"><i class="fas fa-rotate"></i> Reset & Try Again</button>
    </div>

    <div style="background:#0d1117;border:1px solid #30363d;border-radius:12px;padding:16px;margin-top:14px;">
      <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;color:#475569;margin-bottom:10px;">💡 Did You Know?</div>
      <div style="font-size:12.5px;color:#64748b;line-height:1.7;" id="did-you-know"></div>
    </div>
  </div>
</div>

<script>
// -- Data ----------------------------------------------------
const STAGES = [
  { id:1, label:'Jabatan Peguam Negara', sub:'Drafting by Attorney General\'s Chambers',
    icon:'⚖️', color:'#1e3a8a', bg:'#172554',
    hint:'A legal expert must first draft the bill before Parliament sees it.' },
  { id:2, label:'Bacaan Pertama', sub:'First Reading --- Bill introduced formally',
    icon:'📄', color:'#1d4ed8', bg:'#1e3a8a',
    hint:'The bill title is read. No debate happens yet --- this is just introduction.' },
  { id:3, label:'Bacaan Kedua', sub:'Second Reading --- Principles debated',
    icon:'🗣️', color:'#2563eb', bg:'#1e3a8a',
    hint:'MPs debate the main principles and purpose of the bill.' },
  { id:4, label:'Peringkat Jawatankuasa', sub:'Committee Stage --- Clause-by-clause review',
    icon:'🔍', color:'#0891b2', bg:'#0e4f6b',
    hint:'A committee examines every clause in detail for accuracy.' },
  { id:5, label:'Bacaan Ketiga', sub:'Third Reading --- Final vote in Dewan Rakyat',
    icon:'🗳️', color:'#7c3aed', bg:'#3b0764',
    hint:'The final amended bill is voted on by Dewan Rakyat members.' },
  { id:6, label:'Dewan Negara', sub:'Senate approval --- Upper house review',
    icon:'🏛️', color:'#9333ea', bg:'#581c87',
    hint:'The Senate (upper house) reviews and may suggest amendments.' },
  { id:7, label:'Perkenan Diraja', sub:'Royal Assent by Yang di-Pertuan Agong',
    icon:'👑', color:'#b45309', bg:'#451a03',
    hint:'The King grants royal assent. Without it, the bill cannot become law.' },
  { id:8, label:'Warta Kerajaan', sub:'Publication in the Government Gazette',
    icon:'📰', color:'#16a34a', bg:'#052e16',
    hint:'Once gazetted, the law is officially in force across Malaysia.' },
];

const FEEDBACK = [
  null,
  "Yang di-Pertuan Agong tidak boleh memperkenan rang undang-undang yang belum sampai ke Parlimen! The King cannot sign a bill that hasn't been drafted yet.",
  "Rang undang-undang perlu draf dahulu oleh Jabatan Peguam Negara sebelum dibawa ke Parlimen untuk Bacaan Pertama!",
  "Bacaan Pertama mesti berlaku dahulu --- ini adalah pengenalan rasmi rang undang-undang sebelum sebarang perbahasan.",
  "Bacaan Kedua (perbahasan prinsip) mesti berlaku sebelum jawatankuasa boleh menyemak klausa secara terperinci.",
  "Peringkat Jawatankuasa mesti selesai sebelum undian akhir Bacaan Ketiga boleh dijalankan.",
  "Dewan Rakyat (Bacaan Ketiga) mesti meluluskan rang undang-undang dahulu sebelum dihantar ke Dewan Negara!",
  "Dewan Negara mesti meluluskan rang undang-undang sebelum ia dikemukakan kepada Yang di-Pertuan Agong untuk Perkenan Diraja.",
  "Perkenan Diraja mesti diberikan sebelum undang-undang boleh diwartakan dalam Warta Kerajaan."
];

const FACTS = [
  "Malaysia's Parliament consists of two houses: Dewan Rakyat (lower) and Dewan Negara (upper).",
  "The Yang di-Pertuan Agong must assent to a bill within 30 days, or it automatically becomes law.",
  "The Attorney General's Chambers (Jabatan Peguam Negara) is responsible for all government legal matters.",
  "During Committee Stage, any MP may propose amendments to specific clauses.",
  "The Government Gazette (Warta Kerajaan) has been published since Malaysia's independence in 1957.",
];

let placed = [];   // array of stage IDs in drop slots (null = empty)
let usedIds = new Set();
let attempts = 1;
let dragId   = null;
let dragFromSlot = null;

// -- Init -----------------------------------------------------
function init() {
  placed = Array(8).fill(null);
  usedIds = new Set();
  attempts = 1;
  dragId = null; dragFromSlot = null;
  document.getElementById('attempt-num').textContent = '1';
  hideFeedback();
  renderBlocks();
  renderSlots();
  updateProgress();
  document.getElementById('win-screen').classList.remove('show');
  document.getElementById('dropzone').style.display = 'block';
  document.getElementById('did-you-know').textContent = FACTS[Math.floor(Math.random()*FACTS.length)];
}

// -- Render blocks ---------------------------------------------
function renderBlocks() {
  const cont = document.getElementById('blocks-list');
  cont.innerHTML = STAGES.map(s => `
    <div class="action-block ${usedIds.has(s.id)?'used':''}" id="block-${s.id}"
         draggable="true"
         ondragstart="onDragStart(event,${s.id})"
         ondragend="onDragEnd(event)">
      <div class="ab-icon" style="background:${s.bg};font-size:18px;">${s.icon}</div>
      <div class="ab-text">
        <strong>${s.label}</strong>
        <small>${s.sub}</small>
      </div>
    </div>`).join('');
}

// -- Render slots ----------------------------------------------
function renderSlots() {
  const cont = document.getElementById('slots');
  cont.innerHTML = placed.map((sid, i) => {
    const s = sid ? STAGES.find(x=>x.id===sid) : null;
    return `
    <div class="drop-slot ${sid?'filled':''}" id="slot-${i}"
         ondragover="onSlotOver(event,${i})"
         ondragleave="onSlotLeave(event,${i})"
         ondrop="onDropSlot(event,${i})">
      <div class="slot-num">${i+1}</div>
      ${s ? `
        <div class="placed-block">
          <div class="pb-icon" style="background:${s.bg};">${s.icon}</div>
          <div><strong>${s.label}</strong><br><span style="font-size:11px;color:#64748b;">${s.sub}</span></div>
        </div>
        <button class="remove-btn" onclick="removeFromSlot(${i})" title="Remove"><i class="fas fa-times"></i></button>
      ` : `<div class="slot-hint">Drop a stage here…</div>`}
    </div>`;
  }).join('');
}

// -- Drag events -----------------------------------------------
function onDragStart(e, id) {
  if (usedIds.has(id)) { e.preventDefault(); return; }
  dragId = id; dragFromSlot = null;
  document.getElementById('block-'+id).classList.add('dragging');
  e.dataTransfer.effectAllowed = 'move';
}
function onDragEnd(e) {
  if (dragId) {
    const el = document.getElementById('block-'+dragId);
    if (el) el.classList.remove('dragging');
  }
}
function onDragOver(e) { e.preventDefault(); document.getElementById('dropzone').classList.add('drag-over'); }
function onDragLeave(e) { document.getElementById('dropzone').classList.remove('drag-over'); }
function onDropZone(e) { e.preventDefault(); document.getElementById('dropzone').classList.remove('drag-over'); }
function onSlotOver(e, i) { e.preventDefault(); document.getElementById('slot-'+i)?.classList.add('drag-over-slot'); }
function onSlotLeave(e, i) { document.getElementById('slot-'+i)?.classList.remove('drag-over-slot'); }

function onDropSlot(e, i) {
  e.preventDefault();
  document.getElementById('slot-'+i)?.classList.remove('drag-over-slot');
  if (!dragId) return;
  // If slot already filled, swap or reject
  if (placed[i] !== null) return;
  placed[i] = dragId;
  usedIds.add(dragId);
  dragId = null;
  renderBlocks();
  renderSlots();
  updateProgress();
  hideFeedback();
}

function removeFromSlot(i) {
  const sid = placed[i];
  if (!sid) return;
  usedIds.delete(sid);
  placed[i] = null;
  renderBlocks();
  renderSlots();
  updateProgress();
  hideFeedback();
}

// -- Progress --------------------------------------------------
function updateProgress() {
  const count = placed.filter(x=>x!==null).length;
  const pct   = Math.round((count/8)*100);
  document.getElementById('pt-bar').style.width = pct+'%';
  document.getElementById('pt-count').textContent = count+' / 8 stages placed';
}

// -- Check -----------------------------------------------------
function checkAnswer() {
  const filled = placed.filter(x=>x!==null).length;
  if (filled < 8) {
    showFeedback('wrong','⚠️ Belum Lengkap!','Please fill all 8 slots before checking your answer.'); return;
  }
  // Find first wrong position
  let firstWrong = -1;
  for (let i=0;i<8;i++) {
    if (placed[i] !== i+1) { firstWrong = i; break; }
  }
  if (firstWrong === -1) {
    // All correct!
    saveScore();
    return;
  }
  // Constructivist feedback
  attempts++;
  document.getElementById('attempt-num').textContent = attempts;
  const wrongId  = placed[firstWrong];
  const msg = FEEDBACK[wrongId] || `Stage ${wrongId} is not in the correct position. Think about what must happen before this step.`;
  showFeedback('wrong',
    `❌ Susunan Tidak Betul --- Slot ${firstWrong+1}`,
    msg + `<br><br><em>💡 Hint: Think about what must happen before "<strong>${STAGES.find(s=>s.id===wrongId)?.label}</strong>".</em>`
  );
  // Flash wrong slot
  const slotEl = document.getElementById('slot-'+firstWrong);
  if (slotEl) {
    slotEl.style.borderColor='#ef4444';
    slotEl.style.background='rgba(239,68,68,.06)';
    setTimeout(()=>{ slotEl.style.borderColor=''; slotEl.style.background=''; },2000);
  }
}

// -- Save & Win ------------------------------------------------
function saveScore() {
  const score = Math.max(10, 100 - (attempts-1)*12);
  fetch('bill_architect.php',{
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:'action=save&attempts='+attempts
  });
  // Show win
  document.getElementById('dropzone').style.display = 'none';
  document.getElementById('win-screen').classList.add('show');
  document.getElementById('score-pill').innerHTML = '<i class="fas fa-star"></i> Score: '+score+'/100';
  hideFeedback();
  launchConfetti();
}

// -- Feedback helpers ------------------------------------------
function showFeedback(type, title, body) {
  const box = document.getElementById('feedback-box');
  box.className = 'feedback-box show '+type;
  box.innerHTML = `<div class="fb-head">${title}</div>${body}`;
  box.scrollIntoView({behavior:'smooth',block:'nearest'});
}
function hideFeedback() {
  document.getElementById('feedback-box').classList.remove('show');
}

// -- Confetti --------------------------------------------------
function launchConfetti() {
  const canvas = document.getElementById('confetti-canvas');
  const ctx    = canvas.getContext('2d');
  canvas.width = window.innerWidth; canvas.height = window.innerHeight;
  const pieces = Array.from({length:120},()=>({
    x:Math.random()*canvas.width, y:Math.random()*canvas.height-canvas.height,
    w:Math.random()*10+5, h:Math.random()*6+3,
    color:['#f0b429','#2563eb','#22c55e','#a855f7','#ef4444'][Math.floor(Math.random()*5)],
    rot:Math.random()*360, vx:(Math.random()-.5)*3, vy:Math.random()*4+2, vr:Math.random()*4-2
  }));
  let frame = 0;
  function draw() {
    ctx.clearRect(0,0,canvas.width,canvas.height);
    pieces.forEach(p=>{
      p.x+=p.vx; p.y+=p.vy; p.rot+=p.vr;
      ctx.save(); ctx.translate(p.x,p.y); ctx.rotate(p.rot*Math.PI/180);
      ctx.fillStyle=p.color; ctx.fillRect(-p.w/2,-p.h/2,p.w,p.h);
      ctx.restore();
    });
    if (++frame < 180) requestAnimationFrame(draw);
    else { ctx.clearRect(0,0,canvas.width,canvas.height); }
  }
  draw();
}

// -- Reset -----------------------------------------------------
function resetGame() { init(); }

// -- Boot ------------------------------------------------------
init();
</script>

<?php include '../includes/layout_bottom.php'; ?>
