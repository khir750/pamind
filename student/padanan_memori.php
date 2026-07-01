<?php
session_start();
require_once '../auth/db.php';

// Allow both student and instructor to play
if (!isset($_SESSION['role']) || !in_array($_SESSION['role'], ['student', 'instructor'])) {
    header('Location: ../login.php'); exit;
}

$sid = (int)($_SESSION['user_id'] ?? 0);
$userRole = $_SESSION['role'];

// Save score via AJAX (only for students)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save') {
    if ($userRole === 'student') {
        $score = (int)($_POST['score'] ?? 0);
        $max = (int)($_POST['max_score'] ?? 600);
        $gameId = (int)($_POST['game_id'] ?? 995);
        
        $st = $conn->prepare("INSERT INTO game_session (UserID, GameID, Score, MaxScore) VALUES (?, ?, ?, ?)");
        $st->bind_param("iiii", $sid, $gameId, $score, $max);
        $st->execute();
        
        // Fetch game title for activity log
        $st2 = $conn->prepare("SELECT GameTitle FROM game WHERE GameID=?");
        $st2->bind_param("i", $gameId);
        $st2->execute();
        $gtitle = $st2->get_result()->fetch_assoc()['GameTitle'] ?? 'Padanan Memori';
        $st2->close();
        
        // Log Activity
        $act = "Student Played Game: $gtitle (Score: $score/$max)";
        $ls = $conn->prepare("INSERT INTO activity_log (UserID, ActivityType) VALUES (?, ?)");
        $ls->bind_param("is", $sid, $act);
        $ls->execute();
        
        echo json_encode(['ok' => true]);
        exit;
    }
    echo json_encode(['ok' => false, 'reason' => 'Not a student']);
    exit;
}

$gid = isset($_GET['gid']) ? (int)$_GET['gid'] : 0;
if ($gid <= 0) {
    // Default to the first active memory game
    $resG = $conn->query("SELECT GameID FROM game WHERE GameType='memory' AND IsActive=1 ORDER BY GameID LIMIT 1");
    if ($resG && $resG->num_rows > 0) {
        $gid = (int)$resG->fetch_assoc()['GameID'];
    }
}

// Fetch the game details
$gameDetails = null;
if ($gid > 0) {
    $st = $conn->prepare("SELECT * FROM game WHERE GameID=?");
    $st->bind_param("i", $gid);
    $st->execute();
    $gameDetails = $st->get_result()->fetch_assoc();
    $st->close();
}

// Fetch cards for this game from the database
$dbPairs = [];
if ($gid > 0) {
    $st = $conn->prepare("SELECT CardID, Front, Back FROM game_card WHERE GameID=? ORDER BY SortOrder, CardID");
    $st->bind_param("i", $gid);
    $st->execute();
    $resC = $st->get_result();
    while ($r = $resC->fetch_assoc()) {
        $dbPairs[] = [
            'id' => (int)$r['CardID'],
            'term' => trim($r['Front']),
            'desc' => trim($r['Back'])
        ];
    }
    $st->close();
}

$role = $userRole; 
$pageName = 'Padanan Memori'; 
$pageTitle = ($gameDetails ? htmlspecialchars($gameDetails['GameTitle']) : 'Permainan Padanan Memori') . ' --- PAMind';
$activeMenu = 'Games'; 

if ($role === 'student') {
    $accentColor = '#6366f1';
    $accentGrad = 'linear-gradient(135deg,#4f46e5,#6366f1)';
    $accentRgb = '99,102,241';
} else {
    $accentColor = '#2b6cb0';
    $accentGrad = 'linear-gradient(135deg,#2c5282,#2b6cb0)';
    $accentRgb = '43,108,176';
}

include '../includes/layout_top.php';
?>
<style>
:root {
  --mem-indigo: #6366f1;
  --mem-indigo-hover: #4f46e5;
  --mem-dark: #0f172a;
  --mem-card: #1e293b;
  --mem-border: #334155;
  --mem-text-light: #f8fafc;
}

.mem-back {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 13.5px;
  color: var(--text-2);
  text-decoration: none;
  margin-bottom: 18px;
  transition: color var(--trans);
}
.mem-back:hover {
  color: var(--accent);
}

.mem-hero {
  background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 50%, #2e1065 100%);
  border: 1px solid var(--mem-border);
  border-radius: 16px;
  padding: 24px 28px;
  color: #fff;
  margin-bottom: 24px;
  position: relative;
  overflow: hidden;
  box-shadow: var(--shadow-md);
}
.mem-hero::before {
  content: '🧠';
  position: absolute;
  right: 28px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 72px;
  opacity: 0.08;
}
.mem-hero h1 {
  font-size: 22px;
  font-weight: 800;
  margin-bottom: 6px;
  letter-spacing: -0.02em;
}
.mem-hero p {
  font-size: 13.5px;
  color: #cbd5e1;
  line-height: 1.6;
  max-width: 600px;
}
.mem-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: rgba(99, 102, 241, 0.12);
  border: 1px solid rgba(99, 102, 241, 0.3);
  color: var(--mem-indigo);
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  padding: 4px 12px;
  border-radius: 20px;
  margin-bottom: 12px;
}

.mem-grid {
  display: grid;
  grid-template-columns: 1fr 300px;
  gap: 20px;
  align-items: start;
}
@media (max-width: 900px) {
  .mem-grid {
    grid-template-columns: 1fr;
  }
}

/* Panel Utama */
.mem-panel {
  background: var(--mem-card);
  border: 1px solid var(--mem-border);
  border-radius: 16px;
  padding: 24px;
  box-shadow: var(--shadow-sm);
  position: relative;
}

.mem-status-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 20px;
  border-bottom: 1px solid var(--mem-border);
  padding-bottom: 14px;
}
.mem-pairs {
  font-size: 14px;
  font-weight: 700;
  color: #94a3b8;
}
.mem-score {
  font-family: monospace;
  font-size: 15px;
  color: var(--mem-indigo);
  background: rgba(99, 102, 241, 0.1);
  padding: 4px 12px;
  border-radius: 6px;
  border: 1px solid rgba(99, 102, 241, 0.2);
  font-weight: 700;
}

.timer-wrap {
  margin-bottom: 24px;
}
.timer-text-row {
  display: flex;
  justify-content: space-between;
  font-size: 12px;
  color: #94a3b8;
  margin-bottom: 6px;
  font-weight: 600;
}
.timer-bar-bg {
  height: 10px;
  background: #0f172a;
  border-radius: 5px;
  overflow: hidden;
  border: 1px solid #1e293b;
}
.timer-bar-fill {
  height: 100%;
  width: 100%;
  background: var(--mem-indigo);
  transition: width 0.1s linear, background-color 0.3s;
  border-radius: 5px;
}

/* Grid Kad */
.card-board {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 12px;
  perspective: 1000px;
  margin-bottom: 20px;
}
@media (max-width: 500px) {
  .card-board {
    grid-template-columns: repeat(3, 1fr);
  }
}

/* Kad Container */
.m-card {
  aspect-ratio: 4 / 3;
  position: relative;
  transform-style: preserve-3d;
  transition: transform 0.6s cubic-bezier(0.175, 0.885, 0.32, 1.275);
  cursor: pointer;
}
.m-card.flipped {
  transform: rotateY(180deg);
}

.m-card-face {
  position: absolute;
  inset: 0;
  backface-visibility: hidden;
  border-radius: 10px;
  border: 1.5px solid var(--mem-border);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 8px;
  text-align: center;
  font-size: 12px;
  font-weight: 700;
  user-select: none;
  box-shadow: var(--shadow-sm);
}

/* Front (Face Down) */
.m-card-front {
  background: linear-gradient(135deg, #1e293b, #0f172a);
  color: var(--mem-indigo);
  font-size: 24px;
}
.m-card:hover .m-card-front {
  border-color: var(--mem-indigo);
  box-shadow: 0 0 12px rgba(99, 102, 241, 0.3);
}

/* Back (Face Up) */
.m-card-back {
  background: #1e293b;
  color: #fff;
  transform: rotateY(180deg);
  border-color: #3b82f6;
}
.m-card.matched .m-card-back {
  background: rgba(16, 185, 129, 0.08);
  border-color: #10b981;
  color: #a7f3d0;
}

.control-row {
  display: flex;
  gap: 12px;
  justify-content: center;
}
.btn-game {
  padding: 12px 28px;
  border-radius: 8px;
  font-family: inherit;
  font-size: 13.5px;
  font-weight: 700;
  cursor: pointer;
  border: none;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  transition: opacity 0.15s, transform 0.1s;
}
.btn-game:active {
  transform: scale(0.98);
}
.btn-indigo {
  background: linear-gradient(135deg, var(--mem-indigo-hover), var(--mem-indigo));
  color: #fff;
}
.btn-game:hover {
  opacity: 0.9;
}

/* Sidebar Info */
.mem-side-card {
  background: var(--mem-card);
  border: 1px solid var(--mem-border);
  border-radius: 16px;
  padding: 20px;
}
.mem-side-card h3 {
  font-size: 13.5px;
  font-weight: 700;
  color: var(--mem-indigo);
  margin-bottom: 12px;
  border-bottom: 1px solid var(--mem-border);
  padding-bottom: 8px;
}
.mem-side-card p {
  font-size: 12.5px;
  color: #94a3b8;
  line-height: 1.6;
}

/* End Screen */
.end-overlay {
  display: none;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  padding: 40px 20px;
}
.end-overlay.on {
  display: flex;
}
.end-icon {
  font-size: 64px;
  margin-bottom: 16px;
  animation: bounce-icon 0.8s ease-in-out infinite alternate;
}
@keyframes bounce-icon {
  from { transform: translateY(0) rotate(-5deg); }
  to { transform: translateY(-10px) rotate(5deg); }
}
.end-title {
  font-size: 24px;
  font-weight: 800;
  color: var(--mem-indigo);
  margin-bottom: 10px;
}
.end-desc {
  font-size: 14px;
  color: #94a3b8;
  max-width: 400px;
  line-height: 1.6;
  margin-bottom: 24px;
}
.end-score-box {
  background: rgba(99, 102, 241, 0.08);
  border: 1.5px solid rgba(99, 102, 241, 0.25);
  border-radius: 100px;
  padding: 10px 28px;
  font-size: 18px;
  font-weight: 800;
  color: var(--mem-indigo);
  margin-bottom: 24px;
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

/* Confetti */
canvas#confetti-mem {
  position: fixed;
  top: 0; left: 0;
  width: 100%; height: 100%;
  pointer-events: none;
  z-index: 9999;
}
</style>

<canvas id="confetti-mem"></canvas>

<a href="games.php" class="mem-back">
  <i class="fas fa-arrow-left"></i> Kembali ke Hab Permainan
</a>

<div class="mem-hero">
  <div class="mem-badge"><i class="fas fa-brain"></i> Pengajian Am</div>
  <h1>Padanan Memori (Memory Match)</h1>
  <p>Cabar ingatan anda dengan memadankan istilah Pengajian Am bersama penjelasan rasmi yang betul! Padankan kesemua 6 pasangan kad sebelum pemasa tamat.</p>
</div>

<div class="mem-grid">
  <!-- Kiri: Game Area -->
  <div>
    <div class="mem-panel" id="game-container">
      <div class="mem-status-row">
        <div class="mem-pairs" id="pairs-lbl">Padanan: 0 / 6</div>
        <div class="mem-score" id="score-lbl">Mata: 0</div>
      </div>

      <div class="timer-wrap">
        <div class="timer-text-row">
          <span>Sisa Masa</span>
          <span id="timer-sec">60s</span>
        </div>
        <div class="timer-bar-bg">
          <div class="timer-bar-fill" id="timer-bar" style="width: 100%;"></div>
        </div>
      </div>

      <div class="card-board" id="card-board"></div>
    </div>

    <!-- End Screen -->
    <div class="mem-panel end-overlay" id="end-container">
      <div class="end-icon" id="end-icon">🏆</div>
      <div class="end-title" id="end-title">Tamat Permainan!</div>
      <div class="end-desc" id="end-desc">Anda telah menyelesaikan cabaran padanan memori. Teruskan usaha anda untuk memantapkan pemahaman subjek Pengajian Am!</div>
      <div class="end-score-box" id="end-score-box">
        <i class="fas fa-star"></i> MATA: 600 / 600
      </div>
      <br>
      <button class="btn-game btn-indigo" onclick="resetGame()"><i class="fas fa-rotate"></i> Main Semula</button>
    </div>
  </div>

  <!-- Kanan: Sidebar Info -->
  <div>
    <div class="mem-side-card">
      <h3>Peraturan Permainan</h3>
      <p style="margin-bottom: 12px;">1. Sebanyak 12 kad disusun terbalik di atas papan grid.</p>
      <p style="margin-bottom: 12px;">2. Klik kad untuk membukanya. Anda boleh membuka 2 kad pada satu masa.</p>
      <p style="margin-bottom: 12px;">3. Jika kedua-dua kad mempunyai hubungan Istilah &amp; Huraian yang betul, ia akan kekal terbuka.</p>
      <p style="margin-bottom: 12px;">4. Sekiranya salah, kad akan ditutup semula selepas 1 saat.</p>
      <p>5. Selesaikan padanan secepat mungkin dalam masa 60 saat!</p>
    </div>
  </div>
</div>

<script>
// -- Data Pasangan Kad ----------------------------------------------
const PAIRS = <?= json_encode($dbPairs) ?>;

let cards = [];
let firstCard = null;
let secondCard = null;
let lockBoard = false;
let matchesFound = 0;
let score = 0;
let timerInterval = null;
let secondsLeft = 60;
const TIMER_MAX = 60;

// -- Sound Synth (Web Audio API) -------------------------------------
let audioCtx = null;
let isMuted = false;

function initAudio() {
  if (!audioCtx) {
    audioCtx = new (window.AudioContext || window.webkitAudioContext)();
  }
  if (audioCtx.state === 'suspended') {
    audioCtx.resume();
  }
}

function playTone(freq, duration, type = 'sine', gainVal = 0.25) {
  if (isMuted) return;
  try {
    initAudio();
    const osc = audioCtx.createOscillator();
    const gainNode = audioCtx.createGain();
    
    osc.connect(gainNode);
    gainNode.connect(audioCtx.destination);
    
    osc.type = type;
    osc.frequency.value = freq;
    
    const now = audioCtx.currentTime;
    gainNode.gain.setValueAtTime(0, now);
    gainNode.gain.linearRampToValueAtTime(gainVal, now + 0.01);
    gainNode.gain.exponentialRampToValueAtTime(0.001, now + duration);
    
    osc.start(now);
    osc.stop(now + duration + 0.05);
  } catch (e) {}
}

function playFlip() { playTone(500, 0.06, 'triangle', 0.15); }
function playMatchSound() {
  playTone(523.25, 0.08, 'square', 0.15); // C5
  setTimeout(() => playTone(659.25, 0.08, 'square', 0.15), 80); // E5
  setTimeout(() => playTone(783.99, 0.15, 'square', 0.15), 160); // G5
}
function playMismatchSound() {
  playTone(200, 0.12, 'sawtooth', 0.18);
  setTimeout(() => playTone(150, 0.18, 'sawtooth', 0.18), 100);
}
function playTimeTick() { playTone(1000, 0.02, 'sine', 0.08); }
function playWin() {
  const notes = [523.25, 659.25, 783.99, 1046.50, 783.99, 1046.50];
  notes.forEach((freq, idx) => {
    setTimeout(() => playTone(freq, 0.15, 'sine', 0.2), idx * 110);
  });
}

// -- Game Logic -----------------------------------------------------
function startNewGame() {
  if (PAIRS.length === 0) {
    document.getElementById('card-board').innerHTML = "<div style='grid-column:1/-1;text-align:center;color:#ef4444;padding:24px;'>Tiada kad ditemui untuk permainan ini. Sila tambah kad dalam Game Manager dahulu.</div>";
    document.getElementById('pairs-lbl').style.display = 'none';
    document.getElementById('score-lbl').style.display = 'none';
    return;
  }
  cards = [];
  firstCard = null;
  secondCard = null;
  lockBoard = false;
  matchesFound = 0;
  score = 0;
  
  document.getElementById('game-container').style.display = 'block';
  document.getElementById('end-container').classList.remove('on');
  
  // Pick up to 6 pairs randomly
  const selectedPairs = [...PAIRS].sort(() => 0.5 - Math.random()).slice(0, Math.min(6, PAIRS.length));
  
  document.getElementById('pairs-lbl').textContent = `Padanan: 0 / ${selectedPairs.length}`;
  document.getElementById('score-lbl').textContent = `Mata: 0`;
  
  // Construct cards (Terms, Descriptions)
  selectedPairs.forEach(pair => {
    cards.push({
      pairId: pair.id,
      text: pair.term,
      type: 'term'
    });
    cards.push({
      pairId: pair.id,
      text: pair.desc,
      type: 'desc'
    });
  });
  
  // Shuffle cards
  cards.sort(() => 0.5 - Math.random());
  
  // Adjust grid columns count dynamically based on cards length
  const board = document.getElementById('card-board');
  if (cards.length <= 6) {
    board.style.gridTemplateColumns = "repeat(3, 1fr)";
  } else {
    board.style.gridTemplateColumns = "repeat(4, 1fr)";
  }
  
  renderBoard();
  startTimer();
}

function renderBoard() {
  const board = document.getElementById('card-board');
  board.innerHTML = "";
  
  cards.forEach((card, idx) => {
    const cardDiv = document.createElement('div');
    cardDiv.className = 'm-card';
    cardDiv.dataset.idx = idx;
    cardDiv.onclick = () => flipCard(cardDiv, idx);
    
    // Front face-down
    const frontDiv = document.createElement('div');
    frontDiv.className = 'm-card-face m-card-front';
    frontDiv.textContent = '?';
    
    // Back face-up
    const backDiv = document.createElement('div');
    backDiv.className = 'm-card-face m-card-back';
    backDiv.textContent = card.text;
    
    cardDiv.appendChild(frontDiv);
    cardDiv.appendChild(backDiv);
    board.appendChild(cardDiv);
  });
}

function flipCard(cardDiv, idx) {
  if (lockBoard) return;
  if (cardDiv.classList.contains('flipped')) return;
  
  playFlip();
  cardDiv.classList.add('flipped');
  
  if (!firstCard) {
    firstCard = { cardDiv, idx };
    return;
  }
  
  secondCard = { cardDiv, idx };
  checkMatch();
}

function checkMatch() {
  lockBoard = true;
  const card1 = cards[firstCard.idx];
  const card2 = cards[secondCard.idx];
  
  const isMatch = (card1.pairId === card2.pairId && card1.type !== card2.type);
  
  if (isMatch) {
    handleCorrectMatch();
  } else {
    handleMismatch();
  }
}

function handleCorrectMatch() {
  playMatchSound();
  firstCard.cardDiv.classList.add('matched');
  secondCard.cardDiv.classList.add('matched');
  
  matchesFound++;
  score += 100;
  
  document.getElementById('pairs-lbl').textContent = `Padanan: ${matchesFound} / ${cards.length / 2}`;
  document.getElementById('score-lbl').textContent = `Mata: ${score}`;
  
  resetSelection();
  
  if (matchesFound === (cards.length / 2)) {
    setTimeout(endGame, 800);
  }
}

function handleMismatch() {
  playMismatchSound();
  setTimeout(() => {
    firstCard.cardDiv.classList.remove('flipped');
    secondCard.cardDiv.classList.remove('flipped');
    resetSelection();
  }, 1000);
}

function resetSelection() {
  firstCard = null;
  secondCard = null;
  lockBoard = false;
}

// -- Timer Handlers -------------------------------------------------
function startTimer() {
  clearInterval(timerInterval);
  secondsLeft = TIMER_MAX;
  updateTimerUI();
  
  timerInterval = setInterval(() => {
    secondsLeft--;
    updateTimerUI();
    
    if (secondsLeft <= 8 && secondsLeft > 0) {
      playTimeTick();
    }
    
    if (secondsLeft <= 0) {
      clearInterval(timerInterval);
      timeOut();
    }
  }, 1000);
}

function stopTimer() {
  clearInterval(timerInterval);
}

function updateTimerUI() {
  const lbl = document.getElementById('timer-sec');
  const bar = document.getElementById('timer-bar');
  lbl.textContent = `${secondsLeft}s`;
  
  const pct = (secondsLeft / TIMER_MAX) * 100;
  bar.style.width = `${pct}%`;
  
  if (secondsLeft > 30) {
    bar.style.backgroundColor = '#10b981'; // Green
  } else if (secondsLeft > 15) {
    bar.style.backgroundColor = '#f59e0b'; // Amber
  } else {
    bar.style.backgroundColor = '#ef4444'; // Red
  }
}

function timeOut() {
  lockBoard = true;
  // Reveal all cards
  const allCards = document.querySelectorAll('.m-card');
  allCards.forEach(card => card.classList.add('flipped'));
  
  setTimeout(endGame, 2000);
}

// -- End Game -------------------------------------------------------
function endGame() {
  stopTimer();
  document.getElementById('game-container').style.display = 'none';
  document.getElementById('end-container').classList.add('on');
  
  const totalPairs = cards.length / 2;
  const maxPossibleScore = totalPairs * 100;
  document.getElementById('end-score-box').innerHTML = `<i class="fas fa-star"></i> MATA: ${score} / ${maxPossibleScore}`;
  
  if (matchesFound === totalPairs && secondsLeft > 0) {
    playWin();
    document.getElementById('end-icon').textContent = '🏆';
    document.getElementById('end-title').textContent = 'Tamat, Menang!';
    document.getElementById('end-desc').textContent = 'Tahniah! Ingatan anda amat tajam dan menguasai istilah Pengajian Am!';
    launchConfetti();
  } else {
    playTone(200, 0.6, 'sawtooth');
    document.getElementById('end-icon').textContent = '⏳';
    document.getElementById('end-title').textContent = 'Masa Tamat!';
    document.getElementById('end-desc').textContent = 'Anda kehabisan masa sebelum sempat memadankan semua kad. Sila cuba lagi!';
  }
  
  // Save score (Only for student roles)
  <?php if ($userRole === 'student'): ?>
  saveStudentScore(score, maxPossibleScore);
  <?php endif; ?>
}

function saveStudentScore(finalScore, maxScore) {
  fetch('padanan_memori.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: `action=save&score=${finalScore}&max_score=${maxScore}&game_id=<?= $gid ?>`
  })
  .then(res => res.json())
  .then(data => {
    console.log("Score saved:", data);
  });
}

function resetGame() {
  startNewGame();
}

// -- Confetti Animation ---------------------------------------------
function launchConfetti() {
  const canvas = document.getElementById('confetti-mem');
  const ctx = canvas.getContext('2d');
  canvas.width = window.innerWidth;
  canvas.height = window.innerHeight;
  
  const colors = ['#6366f1', '#10b981', '#3b82f6', '#ec4899', '#f43f5e'];
  const particles = Array.from({ length: 100 }, () => ({
    x: Math.random() * canvas.width,
    y: -20,
    w: Math.random() * 8 + 4,
    h: Math.random() * 6 + 3,
    color: colors[Math.floor(Math.random() * colors.length)],
    r: Math.random() * 360,
    vx: (Math.random() - 0.5) * 3,
    vy: Math.random() * 4 + 2,
    vr: Math.random() * 6 - 3
  }));
  
  let frame = 0;
  function update() {
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    particles.forEach(p => {
      p.x += p.vx;
      p.y += p.vy;
      p.r += p.vr;
      ctx.save();
      ctx.translate(p.x, p.y);
      ctx.rotate(p.r * Math.PI / 180);
      ctx.fillStyle = p.color;
      ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h);
      ctx.restore();
    });
    
    if (++frame < 180) {
      requestAnimationFrame(update);
    } else {
      ctx.clearRect(0, 0, canvas.width, canvas.height);
    }
  }
  update();
}

// Start immediately
startNewGame();
</script>
<?php
include '../includes/layout_bottom.php';
?>
