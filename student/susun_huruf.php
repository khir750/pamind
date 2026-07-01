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
        $max = (int)($_POST['max_score'] ?? 500);
        $gameId = (int)($_POST['game_id'] ?? 996);
        
        $st = $conn->prepare("INSERT INTO game_session (UserID, GameID, Score, MaxScore) VALUES (?, ?, ?, ?)");
        $st->bind_param("iiii", $sid, $gameId, $score, $max);
        $st->execute();
        
        // Fetch game title for activity log
        $st2 = $conn->prepare("SELECT GameTitle FROM game WHERE GameID=?");
        $st2->bind_param("i", $gameId);
        $st2->execute();
        $gtitle = $st2->get_result()->fetch_assoc()['GameTitle'] ?? 'Susun Huruf';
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
    // Default to the first active anagram game
    $resG = $conn->query("SELECT GameID FROM game WHERE GameType='anagram' AND IsActive=1 ORDER BY GameID LIMIT 1");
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
$dbWords = [];
if ($gid > 0) {
    $st = $conn->prepare("SELECT Front, Back FROM game_card WHERE GameID=? ORDER BY SortOrder, CardID");
    $st->bind_param("i", $gid);
    $st->execute();
    $resC = $st->get_result();
    while ($r = $resC->fetch_assoc()) {
        $dbWords[] = [
            'word' => strtoupper(trim($r['Front'])),
            'clue' => trim($r['Back'])
        ];
    }
    $st->close();
}

$role = $userRole; 
$pageName = 'Susun Huruf'; 
$pageTitle = ($gameDetails ? htmlspecialchars($gameDetails['GameTitle']) : 'Permainan Susun Huruf') . ' --- PAMind';
$activeMenu = 'Games'; 

if ($role === 'student') {
    $accentColor = '#d97706';
    $accentGrad = 'linear-gradient(135deg,#b45309,#d97706)';
    $accentRgb = '217,119,6';
} else {
    $accentColor = '#2b6cb0';
    $accentGrad = 'linear-gradient(135deg,#2c5282,#2b6cb0)';
    $accentRgb = '43,108,176';
}

include '../includes/layout_top.php';
?>
<style>
:root {
  --game-amber: #f59e0b;
  --game-amber-hover: #d97706;
  --game-dark: #0f172a;
  --game-card: #1e293b;
  --game-border: #334155;
  --game-text-light: #f8fafc;
}

.sh-back {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 13.5px;
  color: var(--text-2);
  text-decoration: none;
  margin-bottom: 18px;
  transition: color var(--trans);
}
.sh-back:hover {
  color: var(--accent);
}

.sh-hero {
  background: linear-gradient(135deg, #1e1b4b 0%, #311005 50%, #0f172a 100%);
  border: 1px solid var(--game-border);
  border-radius: 16px;
  padding: 24px 28px;
  color: #fff;
  margin-bottom: 24px;
  position: relative;
  overflow: hidden;
  box-shadow: var(--shadow-md);
}
.sh-hero::before {
  content: '✍️';
  position: absolute;
  right: 28px;
  top: 50%;
  transform: translateY(-50%);
  font-size: 72px;
  opacity: 0.08;
}
.sh-hero h1 {
  font-size: 22px;
  font-weight: 800;
  margin-bottom: 6px;
  letter-spacing: -0.02em;
}
.sh-hero p {
  font-size: 13.5px;
  color: #cbd5e1;
  line-height: 1.6;
  max-width: 600px;
}
.sh-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: rgba(245, 158, 11, 0.12);
  border: 1px solid rgba(245, 158, 11, 0.3);
  color: var(--game-amber);
  font-size: 11px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  padding: 4px 12px;
  border-radius: 20px;
  margin-bottom: 12px;
}

.sh-grid {
  display: grid;
  grid-template-columns: 1fr 300px;
  gap: 20px;
  align-items: start;
}
@media (max-width: 860px) {
  .sh-grid {
    grid-template-columns: 1fr;
  }
}

/* Panel Utama */
.sh-panel {
  background: var(--game-card);
  border: 1px solid var(--game-border);
  border-radius: 16px;
  padding: 24px;
  box-shadow: var(--shadow-sm);
  position: relative;
}

.sh-status-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 20px;
  border-bottom: 1px solid var(--game-border);
  padding-bottom: 14px;
}
.sh-round {
  font-size: 14px;
  font-weight: 700;
  color: #94a3b8;
}
.sh-score {
  font-family: monospace;
  font-size: 15px;
  color: var(--game-amber);
  background: rgba(245, 158, 11, 0.1);
  padding: 4px 12px;
  border-radius: 6px;
  border: 1px solid rgba(245, 158, 11, 0.2);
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
  background: var(--game-amber);
  transition: width 0.1s linear, background-color 0.3s;
  border-radius: 5px;
}

.clue-box {
  background: #0f172a;
  border-left: 4px solid var(--game-amber);
  padding: 14px 18px;
  border-radius: 4px 12px 12px 4px;
  margin-bottom: 24px;
}
.clue-label {
  font-size: 10.5px;
  text-transform: uppercase;
  color: #64748b;
  font-weight: 800;
  letter-spacing: 0.08em;
  margin-bottom: 4px;
}
.clue-text {
  font-size: 14px;
  color: #e2e8f0;
  line-height: 1.5;
}

/* Huruf / Jawapan */
.ans-area {
  min-height: 56px;
  border: 2px dashed var(--game-border);
  border-radius: 12px;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 12px;
  margin-bottom: 20px;
  background: rgba(15, 23, 42, 0.4);
  transition: border-color var(--trans);
}
.ans-area.correct-pulse {
  border-color: #10b981;
}
.ans-area.wrong-pulse {
  border-color: #ef4444;
}

.scrambled-area {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 8px;
  padding: 12px;
  background: #0f172a;
  border-radius: 12px;
  margin-bottom: 28px;
}

.tile {
  width: 44px;
  height: 44px;
  background: var(--sidebar-bg2);
  border: 1.5px solid var(--game-border);
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
  font-weight: 800;
  color: var(--game-text-light);
  cursor: pointer;
  user-select: none;
  box-shadow: var(--shadow-sm);
  transition: transform 0.1s, border-color 0.15s, background-color 0.15s;
}
.tile:hover:not(.empty-tile) {
  transform: translateY(-2px);
  border-color: var(--game-amber);
  background: #334155;
}
.tile:active:not(.empty-tile) {
  transform: scale(0.95);
}
.tile.used-tile {
  opacity: 0.25;
  pointer-events: none;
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
.btn-amber {
  background: linear-gradient(135deg, var(--game-amber-hover), var(--game-amber));
  color: #fff;
}
.btn-secondary {
  background: #334155;
  color: #cbd5e1;
}
.btn-game:hover {
  opacity: 0.9;
}

/* Sidebar Info */
.sh-side-card {
  background: var(--game-card);
  border: 1px solid var(--game-border);
  border-radius: 16px;
  padding: 20px;
}
.sh-side-card h3 {
  font-size: 13.5px;
  font-weight: 700;
  color: var(--game-amber);
  margin-bottom: 12px;
  border-bottom: 1px solid var(--game-border);
  padding-bottom: 8px;
}
.sh-side-card p {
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
  color: var(--game-amber);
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
  background: rgba(245, 158, 11, 0.08);
  border: 1.5px solid rgba(245, 158, 11, 0.25);
  border-radius: 100px;
  padding: 10px 28px;
  font-size: 18px;
  font-weight: 800;
  color: var(--game-amber);
  margin-bottom: 24px;
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

/* Confetti */
canvas#confetti-sh {
  position: fixed;
  top: 0; left: 0;
  width: 100%; height: 100%;
  pointer-events: none;
  z-index: 9999;
}
</style>

<canvas id="confetti-sh"></canvas>

<a href="games.php" class="sh-back">
  <i class="fas fa-arrow-left"></i> Kembali ke Hab Permainan
</a>

<div class="sh-hero">
  <div class="sh-badge"><i class="fas fa-keyboard"></i> Pengajian Am</div>
  <h1>Penyusun Kata (Anagram Game)</h1>
  <p>Susun semula abjad yang berselerak menjadi istilah Pengajian Am yang betul berdasarkan petunjuk yang diberikan sebelum pemasa tamat! 5 pusingan &bull; 30 saat setiap pusingan.</p>
</div>

<div class="sh-grid">
  <!-- Kiri: Game Area -->
  <div>
    <div class="sh-panel" id="game-container">
      <div class="sh-status-row">
        <div class="sh-round" id="round-lbl">PUSINGAN 1 / 5</div>
        <div class="sh-score" id="score-lbl">Mata: 0</div>
      </div>

      <div class="timer-wrap">
        <div class="timer-text-row">
          <span>Sisa Masa</span>
          <span id="timer-sec">30s</span>
        </div>
        <div class="timer-bar-bg">
          <div class="timer-bar-fill" id="timer-bar" style="width: 100%;"></div>
        </div>
      </div>

      <div class="clue-box">
        <div class="clue-label">Petunjuk Istilah</div>
        <div class="clue-text" id="clue-text">Memuatkan petunjuk...</div>
      </div>

      <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #475569; margin-bottom: 8px; text-align: center;">
        Jawapan Anda (Klik huruf untuk batal)
      </div>
      <div class="ans-area" id="ans-area"></div>

      <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.08em; color: #475569; margin-bottom: 8px; text-align: center;">
        Klik Huruf Di Bawah
      </div>
      <div class="scrambled-area" id="scrambled-area"></div>

      <div class="control-row">
        <button class="btn-game btn-secondary" onclick="clearAnswer()"><i class="fas fa-undo"></i> Set Semula</button>
        <button class="btn-game btn-amber" onclick="checkAnswer()"><i class="fas fa-check"></i> Hantar</button>
      </div>
    </div>

    <!-- End Screen -->
    <div class="sh-panel end-overlay" id="end-container">
      <div class="end-icon" id="end-icon">🏆</div>
      <div class="end-title" id="end-title">Tamat Permainan!</div>
      <div class="end-desc" id="end-desc">Anda telah menyelesaikan cabaran anagram. Teruskan usaha anda untuk memantapkan pemahaman subjek Pengajian Am!</div>
      <div class="end-score-box" id="end-score-box">
        <i class="fas fa-star"></i> MATA: 500 / 500
      </div>
      <br>
      <button class="btn-game btn-amber" onclick="resetGame()"><i class="fas fa-rotate"></i> Main Semula</button>
    </div>
  </div>

  <!-- Kanan: Sidebar Info -->
  <div>
    <div class="sh-side-card">
      <h3>Peraturan Permainan</h3>
      <p style="margin-bottom: 12px;">1. Abjad-abjad telah diberantakkan secara rawak.</p>
      <p style="margin-bottom: 12px;">2. Baca petunjuk di dalam kotak secara teliti sebelum menyusun.</p>
      <p style="margin-bottom: 12px;">3. Klik huruf untuk memasukkannya ke slot jawapan. Klik semula pada huruf di slot jawapan untuk membatalkannya.</p>
      <p style="margin-bottom: 12px;">4. Hantar jawapan apabila selesai disusun. Setiap pusingan memberi 100 mata.</p>
      <p>5. Masa terhad kepada 30 saat bagi setiap perkataan!</p>
    </div>
  </div>
</div>

<script>
// -- Data Soalan ----------------------------------------------------
const ALL_WORDS = <?= json_encode($dbWords) ?>;

let selectedWords = [];
let currentIndex = 0;
let score = 0;
let timerInterval = null;
let secondsLeft = 30;
const TIMER_MAX = 30;

let currentAnswer = []; // Array of { index, letter }
let scrambledWord = []; // Array of strings (letters)
let originalWord = "";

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

function playClick() { playTone(800, 0.06, 'sine', 0.15); }
function playSelect() { playTone(1200, 0.04, 'triangle', 0.2); }
function playCorrect() {
  playTone(523.25, 0.1, 'square', 0.15); // C5
  setTimeout(() => playTone(659.25, 0.1, 'square', 0.15), 100); // E5
  setTimeout(() => playTone(783.99, 0.2, 'square', 0.15), 200); // G5
}
function playWrong() {
  playTone(220, 0.15, 'sawtooth', 0.2);
  setTimeout(() => playTone(147, 0.25, 'sawtooth', 0.2), 150);
}
function playTimeTick() { playTone(1000, 0.02, 'sine', 0.08); }
function playWin() {
  const notes = [523.25, 587.33, 659.25, 698.46, 783.99, 880.00, 987.77, 1046.50];
  notes.forEach((freq, idx) => {
    setTimeout(() => playTone(freq, 0.15, 'triangle', 0.2), idx * 120);
  });
}

// -- Game Logic -----------------------------------------------------
function startNewGame() {
  if (ALL_WORDS.length === 0) {
    document.getElementById('clue-text').innerHTML = "<span style='color:#ef4444;'>Tiada perkataan ditemui untuk permainan ini. Sila tambah kad dalam Game Manager dahulu.</span>";
    document.getElementById('ans-area').style.display = 'none';
    document.getElementById('scrambled-area').style.display = 'none';
    document.querySelector('.control-row').style.display = 'none';
    return;
  }
  // Shuffle and select up to 5 words
  selectedWords = [...ALL_WORDS].sort(() => 0.5 - Math.random()).slice(0, Math.min(5, ALL_WORDS.length));
  currentIndex = 0;
  score = 0;
  
  document.getElementById('game-container').style.display = 'block';
  document.getElementById('end-container').classList.remove('on');
  
  loadRound();
}

function loadRound() {
  if (currentIndex >= selectedWords.length) {
    endGame();
    return;
  }
  
  const currentObj = selectedWords[currentIndex];
  originalWord = currentObj.word;
  document.getElementById('clue-text').textContent = currentObj.clue;
  document.getElementById('round-lbl').textContent = `PUSINGAN ${currentIndex + 1} / ${selectedWords.length}`;
  document.getElementById('score-lbl').textContent = `Mata: ${score}`;
  
  // Scramble the word
  let letters = originalWord.split('');
  // Ensure scramble actually scrambles
  do {
    letters.sort(() => 0.5 - Math.random());
  } while (letters.join('') === originalWord && originalWord.length > 2);
  
  scrambledWord = letters;
  currentAnswer = [];
  
  renderTiles();
  startTimer();
}

function renderTiles() {
  // Render scrambled tiles
  const scramArea = document.getElementById('scrambled-area');
  scramArea.innerHTML = "";
  scrambledWord.forEach((letter, idx) => {
    // Check if letter has already been clicked and is in the answer
    const isUsed = currentAnswer.some(item => item.scramIndex === idx);
    const tileDiv = document.createElement('div');
    tileDiv.className = `tile ${isUsed ? 'used-tile' : ''}`;
    tileDiv.textContent = letter;
    tileDiv.onclick = () => selectLetter(letter, idx);
    scramArea.appendChild(tileDiv);
  });
  
  // Render answer area
  const ansArea = document.getElementById('ans-area');
  ansArea.innerHTML = "";
  currentAnswer.forEach((item, ansIdx) => {
    const tileDiv = document.createElement('div');
    tileDiv.className = 'tile';
    tileDiv.textContent = item.letter;
    tileDiv.onclick = () => unselectLetter(ansIdx);
    ansArea.appendChild(tileDiv);
  });
}

function selectLetter(letter, scramIndex) {
  playSelect();
  currentAnswer.push({ letter, scramIndex });
  renderTiles();
}

function unselectLetter(ansIdx) {
  playClick();
  currentAnswer.splice(ansIdx, 1);
  renderTiles();
}

function clearAnswer() {
  playClick();
  currentAnswer = [];
  renderTiles();
}

function checkAnswer() {
  const guess = currentAnswer.map(item => item.letter).join('');
  
  if (guess.length === 0) return;
  
  stopTimer();
  const ansArea = document.getElementById('ans-area');
  
  if (guess === originalWord) {
    // Betul!
    playCorrect();
    ansArea.classList.add('correct-pulse');
    score += 100;
    document.getElementById('score-lbl').textContent = `Mata: ${score}`;
    
    setTimeout(() => {
      ansArea.classList.remove('correct-pulse');
      currentIndex++;
      loadRound();
    }, 1200);
  } else {
    // Salah!
    playWrong();
    ansArea.classList.add('wrong-pulse');
    
    setTimeout(() => {
      ansArea.classList.remove('wrong-pulse');
      // Reset answer to let them try again if timer has time
      currentAnswer = [];
      renderTiles();
      resumeTimer();
    }, 1000);
  }
}

// -- Timer Handlers -------------------------------------------------
function startTimer() {
  clearInterval(timerInterval);
  secondsLeft = TIMER_MAX;
  updateTimerUI();
  
  timerInterval = setInterval(() => {
    secondsLeft--;
    updateTimerUI();
    
    if (secondsLeft <= 5 && secondsLeft > 0) {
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

function resumeTimer() {
  // Resume interval countdown
  clearInterval(timerInterval);
  timerInterval = setInterval(() => {
    secondsLeft--;
    updateTimerUI();
    
    if (secondsLeft <= 5 && secondsLeft > 0) {
      playTimeTick();
    }
    
    if (secondsLeft <= 0) {
      clearInterval(timerInterval);
      timeOut();
    }
  }, 1000);
}

function updateTimerUI() {
  const lbl = document.getElementById('timer-sec');
  const bar = document.getElementById('timer-bar');
  lbl.textContent = `${secondsLeft}s`;
  
  const pct = (secondsLeft / TIMER_MAX) * 100;
  bar.style.width = `${pct}%`;
  
  if (secondsLeft > 15) {
    bar.style.backgroundColor = '#10b981'; // Green
  } else if (secondsLeft > 7) {
    bar.style.backgroundColor = '#f59e0b'; // Amber
  } else {
    bar.style.backgroundColor = '#ef4444'; // Red
  }
}

function timeOut() {
  playWrong();
  const ansArea = document.getElementById('ans-area');
  ansArea.classList.add('wrong-pulse');
  ansArea.innerHTML = originalWord.split('').map(letter => `<div class="tile" style="border-color:#ef4444;color:#ef4444">${letter}</div>`).join('');
  
  setTimeout(() => {
    ansArea.classList.remove('wrong-pulse');
    currentIndex++;
    loadRound();
  }, 2000);
}

// -- End Game -------------------------------------------------------
function endGame() {
  stopTimer();
  document.getElementById('game-container').style.display = 'none';
  document.getElementById('end-container').classList.add('on');
  
  const maxPossibleScore = selectedWords.length * 100;
  document.getElementById('end-score-box').innerHTML = `<i class="fas fa-star"></i> MATA: ${score} / ${maxPossibleScore}`;
  
  if (score >= (maxPossibleScore * 0.8)) {
    playWin();
    document.getElementById('end-icon').textContent = '🏆';
    document.getElementById('end-title').textContent = 'Syabas, Cemerlang!';
    document.getElementById('end-desc').textContent = 'Anda mempunyai penguasaan perbendaharaan kata Pengajian Am yang sangat mantap!';
    launchConfetti();
  } else if (score >= (maxPossibleScore * 0.4)) {
    playTone(600, 0.4, 'triangle');
    document.getElementById('end-icon').textContent = '⭐';
    document.getElementById('end-title').textContent = 'Usaha Baik!';
    document.getElementById('end-desc').textContent = 'Ulang kaji semula nota pembelajaran dan cuba capai markah penuh!';
  } else {
    playTone(200, 0.6, 'sawtooth');
    document.getElementById('end-icon').textContent = '📚';
    document.getElementById('end-title').textContent = 'Jangan Putus Asa!';
    document.getElementById('end-desc').textContent = 'Kaji semula istilah asas pengajian am dan cuba sekali lagi.';
  }
  
  // Save score (Only for student roles)
  <?php if ($userRole === 'student'): ?>
  saveStudentScore(score, maxPossibleScore);
  <?php endif; ?>
}

function saveStudentScore(finalScore, maxScore) {
  fetch('susun_huruf.php', {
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
  const canvas = document.getElementById('confetti-sh');
  const ctx = canvas.getContext('2d');
  canvas.width = window.innerWidth;
  canvas.height = window.innerHeight;
  
  const colors = ['#f59e0b', '#10b981', '#3b82f6', '#ec4899', '#f43f5e'];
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
