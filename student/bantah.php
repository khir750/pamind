<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student'); exit;
}
$sid = (int)$_SESSION['user_id'];
$userRole = $_SESSION['role'];

// Save score via AJAX (only for students)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save') {
    if ($userRole === 'student') {
        $score = (int)($_POST['score'] ?? 0);
        $max = (int)($_POST['max_score'] ?? 700);
        $gameId = 1; // GameID 1 is Dewan Rakyat
        
        $st = $conn->prepare("INSERT INTO game_session (UserID, GameID, Score, MaxScore) VALUES (?, ?, ?, ?)");
        $st->bind_param("iiii", $sid, $gameId, $score, $max);
        $st->execute();
        
        // Fetch game title for activity log
        $st2 = $conn->prepare("SELECT GameTitle FROM game WHERE GameID=?");
        $st2->bind_param("i", $gameId);
        $st2->execute();
        $gtitle = $st2->get_result()->fetch_assoc()['GameTitle'] ?? 'Dewan Rakyat: Bantah!';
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
?>
<!DOCTYPE html>
<html lang="ms">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dewan Rakyat: Bantah!</title>
  <link href="https://fonts.googleapis.com/css2?family=Saira+Condensed:wght@400;600;700;900&family=Share+Tech+Mono&display=swap" rel="stylesheet">
  <style>
    *{box-sizing:border-box;margin:0;padding:0}
    :root{--wood-dark:#7a4a1a;--cream:#fdf3dc;--navy:#1a3060;--gold:#d4a017}
    body{font-family:'Saira Condensed',sans-serif;background:#2a1a08;display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:100vh;overflow:hidden;gap:12px}
    .back-to-hub{color:var(--gold);text-decoration:none;font-size:16px;font-weight:700;letter-spacing:1.5px;transition:color .2s;z-index:100;text-transform:uppercase}
    .back-to-hub:hover{color:#fff}
    #game{width:860px;height:600px;position:relative;border:4px solid var(--wood-dark);overflow:hidden;box-shadow:0 0 80px rgba(0,0,0,.8)}
    #bg{position:absolute;inset:0;overflow:hidden}
    .bg-ceiling{position:absolute;top:0;left:0;right:0;height:30px;background:#3a2010}
    .bg-wall{position:absolute;top:30px;left:0;right:0;height:200px;background:linear-gradient(180deg,#c8923a,#d4a44a 40%,#c8923a)}
    .wall-panel{position:absolute;top:40px;height:160px;left:0;right:0;background:linear-gradient(135deg,#e0b060,#c88030 50%,#e0b060);border:4px solid #8b5a1a}
    .bg-window{position:absolute;top:45px;width:80px;height:120px;background:linear-gradient(180deg,#a8c8f0,#d0e8ff);border:5px solid #6a3a10;border-radius:2px}
    .bg-window::before{content:'';position:absolute;top:0;left:50%;transform:translateX(-50%);width:5px;height:100%;background:#6a3a10}
    .bg-window::after{content:'';position:absolute;top:50%;left:0;width:100%;height:5px;background:#6a3a10}
    .bg-floor{position:absolute;bottom:0;left:0;right:0;height:200px;background:linear-gradient(180deg,#8b5a20,#6a3a10)}
    .bg-tile{position:absolute;bottom:60px;left:0;right:0;height:80px;background:repeating-linear-gradient(90deg,#7a4a18 0px,#7a4a18 58px,#6a3a10 58px,#6a3a10 60px)}
    .bg-desk{position:absolute;bottom:0;left:50%;transform:translateX(-50%);width:300px;height:80px;background:linear-gradient(180deg,#a06020,#7a4010);border-top:6px solid #c07030;border-radius:4px 4px 0 0}
    .bg-pillar{position:absolute;bottom:0;width:35px;background:linear-gradient(90deg,#b07030,#e0a050 30%,#f0c070 50%,#e0a050 70%,#b07030);border-top:8px solid #c08040}
    .bunting{position:absolute;top:28px;left:0;right:0;height:20px;display:flex;justify-content:center;overflow:hidden;pointer-events:none}
    .flag-tri{width:30px;height:20px;clip-path:polygon(0 0,100% 0,50% 100%);flex-shrink:0}
    .coat-of-arms{position:absolute;top:38px;left:50%;transform:translateX(-50%);width:60px;height:70px;display:flex;flex-direction:column;align-items:center;justify-content:center}
    .coa-shield{width:48px;height:54px;background:linear-gradient(135deg,#c0392b,#e74c3c 50%,#c0392b);clip-path:polygon(0 0,100% 0,100% 75%,50% 100%,0 75%);border:3px solid #d4a017;display:flex;align-items:center;justify-content:center;font-size:18px}
    .coa-star{position:absolute;bottom:-8px;font-size:20px;color:#d4a017}
    #char-stage{position:absolute;bottom:100px;left:0;right:0;height:280px;pointer-events:none}
    .character{position:absolute;bottom:0;width:100%;display:flex;flex-direction:column;align-items:center;opacity:0}
    .character.slide-in-left{animation:slideInLeft .35s cubic-bezier(.22,1,.36,1) forwards}
    .character.slide-in-right{animation:slideInRight .35s cubic-bezier(.22,1,.36,1) forwards}
    .character.slide-out-left{animation:slideOutLeft .25s ease-in forwards}
    .character.slide-out-right{animation:slideOutRight .25s ease-in forwards}
    @keyframes slideInLeft{from{transform:translateX(-120px);opacity:0}to{transform:translateX(0);opacity:1}}
    @keyframes slideInRight{from{transform:translateX(120px);opacity:0}to{transform:translateX(0);opacity:1}}
    @keyframes slideOutLeft{from{opacity:1}to{transform:translateX(-100px);opacity:0}}
    @keyframes slideOutRight{from{opacity:1}to{transform:translateX(100px);opacity:0}}
    .character.shaking{animation:charShake .5s ease !important;opacity:1}
    @keyframes charShake{0%,100%{transform:translateX(0)}15%{transform:translateX(-12px) rotate(-2deg)}35%{transform:translateX(12px) rotate(2deg)}55%{transform:translateX(-8px)}75%{transform:translateX(8px)}}
    #hp-bars{position:absolute;top:8px;left:12px;right:12px;display:flex;justify-content:space-between;pointer-events:none;z-index:10}
    .hp-block{display:flex;flex-direction:column;gap:3px;width:180px}
    .hp-name{font-size:11px;font-weight:700;letter-spacing:1px;color:var(--wood-dark);background:rgba(255,255,255,.85);padding:1px 6px;border-radius:2px}
    .hp-bar-bg{height:12px;background:rgba(0,0,0,.4);border-radius:3px;border:1.5px solid rgba(0,0,0,.5);overflow:hidden}
    .hp-fill{height:100%;border-radius:2px;transition:width .5s ease,background .4s}
    #opp-fill{background:#e74c3c;width:100%}
    #plr-fill{background:#27ae60;width:100%}
    #score-badge{position:absolute;top:8px;left:50%;transform:translateX(-50%);background:var(--wood-dark);color:var(--gold);font-family:'Share Tech Mono',monospace;font-size:13px;padding:3px 14px;border-radius:2px;border:2px solid var(--gold);z-index:10;letter-spacing:1px}
    #round-badge{position:absolute;top:34px;left:50%;transform:translateX(-50%);background:rgba(255,255,255,.8);color:var(--wood-dark);font-size:10px;font-weight:700;letter-spacing:1px;padding:1px 10px;border-radius:2px;z-index:10}
    #dialogue-box{position:absolute;bottom:0;left:0;right:0;z-index:15}
    #speaker-name-box{display:inline-block;background:var(--navy);color:#fff;font-size:13px;font-weight:700;letter-spacing:2px;padding:3px 16px 3px 12px;clip-path:polygon(0 0,95% 0,100% 100%,0 100%);margin-left:10px;min-width:140px}
    #dialogue-inner{background:rgba(10,20,50,.93);border-top:3px solid var(--gold);padding:8px 16px 4px;cursor:pointer;min-height:80px;display:flex;flex-direction:column;justify-content:space-between}
    #dialogue-text{font-size:18px;line-height:1.5;color:#f0e8d0;letter-spacing:.3px;min-height:50px}
    #dialogue-hint{text-align:right;font-family:'Share Tech Mono',monospace;font-size:11px;color:rgba(212,160,23,.8);animation:blink 1s infinite}
    @keyframes blink{0%,100%{opacity:1}50%{opacity:.15}}
    #mute-btn{position:absolute;bottom:4px;left:10px;z-index:20;background:rgba(10,20,50,.7);border:1px solid rgba(212,160,23,.5);color:rgba(212,160,23,.8);font-family:'Saira Condensed',sans-serif;font-weight:700;font-size:11px;letter-spacing:1px;padding:2px 8px;cursor:pointer;border-radius:2px}
    #choices-box{position:absolute;bottom:0;left:0;right:0;background:rgba(10,20,50,.97);border-top:3px solid var(--gold);padding:8px 14px 10px;z-index:15;display:none}
    #timer-row{display:flex;align-items:center;gap:8px;margin-bottom:7px}
    #timer-num{font-family:'Share Tech Mono',monospace;font-size:18px;font-weight:700;color:var(--gold);min-width:32px;text-align:center}
    #timer-bar-bg{flex:1;height:8px;background:rgba(255,255,255,.1);border-radius:4px;overflow:hidden}
    #timer-bar-fill{height:100%;background:var(--gold);border-radius:4px;transition:width .9s linear,background .5s}
    #choices-question{font-size:13px;color:var(--gold);margin-bottom:6px;font-weight:700;letter-spacing:.5px}
    .c-btn{display:block;width:100%;background:rgba(255,255,255,.06);border:1.5px solid rgba(212,160,23,.3);color:#f0e8d0;font-family:'Saira Condensed',sans-serif;font-size:15px;font-weight:600;padding:5px 12px;cursor:pointer;text-align:left;margin-bottom:4px;border-radius:2px;transition:background .15s,border-color .15s}
    .c-btn:hover:not(:disabled){background:rgba(212,160,23,.15);border-color:var(--gold)}
    .c-btn.correct{border-color:#27ae60;color:#5aff90;background:rgba(39,174,96,.12)}
    .c-btn.wrong{border-color:#e74c3c;color:#ff7070;background:rgba(231,76,60,.12)}
    #timer-num.danger{color:#e74c3c;animation:shake-num .3s infinite}
    @keyframes shake-num{0%,100%{transform:scale(1)}50%{transform:scale(1.15)}}
    #fact-overlay{position:absolute;inset:0;background:rgba(0,0,0,.78);z-index:30;display:none;align-items:center;justify-content:center}
    #fact-overlay.on{display:flex;animation:fIn .3s ease}
    @keyframes fIn{from{opacity:0}to{opacity:1}}
    #fact-card{width:420px;background:var(--cream);border:5px solid var(--wood-dark);border-radius:4px;box-shadow:0 0 60px rgba(212,160,23,.5);animation:cardPop .4s cubic-bezier(.34,1.56,.64,1);overflow:hidden}
    @keyframes cardPop{from{transform:scale(.4) rotate(-6deg);opacity:0}to{transform:scale(1) rotate(0);opacity:1}}
    .fc-header{background:var(--navy);padding:10px 16px;display:flex;align-items:center;gap:10px}
    .fc-header-label{font-family:'Share Tech Mono',monospace;font-size:11px;letter-spacing:3px;color:var(--gold)}
    .fc-seal{width:32px;height:32px;border-radius:50%;background:var(--gold);display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0}
    .fc-body{padding:16px 20px}
    .fc-title{font-size:20px;font-weight:900;color:var(--navy);margin-bottom:10px;line-height:1.2}
    .fc-text{font-size:15px;line-height:1.6;color:#2a1a00;margin-bottom:10px}
    .fc-source{font-family:'Share Tech Mono',monospace;font-size:11px;color:#7a5a20;padding-top:8px;border-top:1px solid #d4b070}
    .fc-btn{display:block;width:100%;background:var(--navy);color:var(--gold);border:none;padding:10px;font-family:'Saira Condensed',sans-serif;font-weight:700;font-size:15px;letter-spacing:3px;cursor:pointer}
    .fc-btn:hover{background:#2a4080}
    #flash{position:absolute;inset:0;pointer-events:none;z-index:20;opacity:0}
    #flash.red{background:rgba(231,76,60,.55);animation:fl .4s ease}
    #flash.gold{background:rgba(212,160,23,.45);animation:fl .4s ease}
    @keyframes fl{0%{opacity:1}100%{opacity:0}}
    #bantah{position:absolute;top:28%;left:-400px;font-family:'Saira Condensed',sans-serif;font-size:72px;font-weight:900;color:#fff;text-shadow:5px 5px 0 #c0392b,-3px -3px 0 #8b0000;letter-spacing:6px;z-index:25;pointer-events:none;white-space:nowrap}
    #bantah.show{animation:bSlide 1.3s cubic-bezier(.22,1,.36,1) forwards}
    @keyframes bSlide{0%{left:-400px;opacity:1}22%{left:50%;transform:translateX(-50%);opacity:1}70%{left:50%;transform:translateX(-50%);opacity:1}100%{left:120%;opacity:0}}
    #salah{position:absolute;top:28%;right:-400px;font-family:'Saira Condensed',sans-serif;font-size:72px;font-weight:900;color:#fff;text-shadow:5px 5px 0 #8b0000;letter-spacing:6px;z-index:25;pointer-events:none}
    #salah.show{animation:sSlide 1.1s ease forwards}
    @keyframes sSlide{0%{right:-400px;opacity:1}20%{right:50%;transform:translateX(50%);opacity:1}65%{right:50%;transform:translateX(50%);opacity:1}100%{right:120%;opacity:0}}
    #end-screen{position:absolute;inset:0;background:rgba(10,5,0,.94);z-index:40;display:none;flex-direction:column;align-items:center;justify-content:center;gap:14px;text-align:center}
    #end-screen.on{display:flex}
    #end-title{font-family:'Saira Condensed',sans-serif;font-size:56px;font-weight:900;letter-spacing:4px;line-height:1}
    .end-win{color:var(--gold);text-shadow:3px 3px 0 #7a5000}
    .end-lose{color:#e74c3c;text-shadow:3px 3px 0 #5a0000}
    #end-sub{color:#c8a870;font-size:16px;max-width:380px;line-height:1.5}
    #end-score{font-family:'Share Tech Mono',monospace;font-size:20px;color:var(--gold)}
    #restart-btn{background:var(--navy);border:3px solid var(--gold);color:var(--gold);font-family:'Saira Condensed',sans-serif;font-weight:900;font-size:18px;letter-spacing:4px;padding:10px 36px;cursor:pointer;margin-top:6px}
    #restart-btn:hover{background:#2a4080}
    #title-screen{position:absolute;inset:0;background:var(--navy);z-index:50;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;overflow:hidden}
    .title-bg-strip{position:absolute;top:0;left:-100px;right:-100px;height:50%;background:linear-gradient(135deg,#c0392b,#e74c3c 50%,#c0392b);transform:skewY(-4deg);transform-origin:top left}
    .title-main{font-family:'Saira Condensed',sans-serif;font-weight:900;font-size:52px;color:#fff;text-shadow:4px 4px 0 rgba(0,0,0,.4);z-index:1;letter-spacing:3px;text-align:center;line-height:1}
    .title-sub{font-size:16px;color:rgba(255,255,255,.8);z-index:1;letter-spacing:2px;text-align:center}
    .title-badge{background:var(--gold);color:var(--navy);font-size:13px;font-weight:900;padding:3px 18px;letter-spacing:2px;z-index:1;margin-top:4px}
    #start-btn{background:var(--gold);border:none;color:var(--navy);font-family:'Saira Condensed',sans-serif;font-weight:900;font-size:20px;letter-spacing:4px;padding:12px 48px;cursor:pointer;z-index:1;margin-top:20px;animation:pulse 1.5s ease infinite}
    #start-btn:hover{transform:scale(1.05)}
    @keyframes pulse{0%,100%{box-shadow:0 0 0 0 rgba(212,160,23,.5)}50%{box-shadow:0 0 0 12px rgba(212,160,23,0)}}
    .title-back-btn{background:rgba(26,48,96,.8);border:3px solid var(--gold);color:var(--gold);font-family:'Saira Condensed',sans-serif;font-weight:900;font-size:20px;letter-spacing:4px;padding:10px 44px;cursor:pointer;text-decoration:none;display:inline-block;border-radius:4px;transition:background .2s,transform .2s}
    .title-back-btn:hover{background:#2a4080;transform:scale(1.05)}
    #exit-btn{background:var(--wood-dark);border:3px solid var(--gold);color:var(--gold);font-family:'Saira Condensed',sans-serif;font-weight:900;font-size:18px;letter-spacing:4px;padding:10px 36px;cursor:pointer;text-decoration:none;display:inline-block;transition:background .2s}
    #exit-btn:hover{background:#9e6024}
  </style>
</head>
<body>
<a href="games.php" class="back-to-hub">◀ KEMBALI KE HAB PERMAINAN</a>
<div id="game">
  <div id="bg">
    <div class="bg-ceiling"></div>
    <div class="bg-wall">
      <div class="wall-panel"></div>
      <div class="bg-window" style="left:80px;"></div>
      <div class="bg-window" style="right:80px;"></div>
      <div class="coat-of-arms"><div class="coa-shield">&#10004;</div><div class="coa-star">&#9733;</div></div>
    </div>
    <div class="bunting" id="bunting"></div>
    <div class="bg-floor"></div><div class="bg-tile"></div><div class="bg-desk"></div>
    <div class="bg-pillar" style="left:10px;height:220px;"></div>
    <div class="bg-pillar" style="left:60px;height:180px;"></div>
    <div class="bg-pillar" style="right:10px;height:220px;"></div>
    <div class="bg-pillar" style="right:60px;height:180px;"></div>
  </div>
  <div id="hp-bars">
    <div class="hp-block">
      <div class="hp-name" id="opp-hp-name">PEMBANGKANG</div>
      <div class="hp-bar-bg"><div class="hp-fill" id="opp-fill"></div></div>
    </div>
    <div class="hp-block" style="align-items:flex-end;">
      <div class="hp-name" style="text-align:right;">ANDA</div>
      <div class="hp-bar-bg"><div class="hp-fill" id="plr-fill"></div></div>
    </div>
  </div>
  <div id="score-badge">MATA: <span id="score-val">0</span></div>
  <div id="round-badge">PUSINGAN <span id="round-val">1</span> / 7</div>
  <div id="char-stage"><div id="char-slot" class="character"></div></div>
  <div id="bantah">BANTAH!</div>
  <div id="salah">SALAH!</div>
  <div id="flash"></div>
  <div id="dialogue-box">
    <div id="speaker-name-box">PEMBANGKANG</div>
    <div id="dialogue-inner" onclick="clickDialogue()">
      <div id="dialogue-text">Memuatkan kes...</div>
      <div id="dialogue-hint">&#9658; KLIK UNTUK TERUSKAN</div>
    </div>
    <button id="mute-btn" onclick="toggleMute()">&#128266; BUNYI</button>
  </div>
  <div id="choices-box">
    <div id="timer-row">
      <div id="timer-num">30</div>
      <div id="timer-bar-bg"><div id="timer-bar-fill" style="width:100%"></div></div>
    </div>
    <div id="choices-question"></div>
    <div id="choices-list"></div>
  </div>
  <div id="fact-overlay">
    <div id="fact-card">
      <div class="fc-header"><div class="fc-seal">&#128220;</div><div class="fc-header-label">&#8212; KAD FAKTA RASMI &#8212;</div></div>
      <div class="fc-body"><div class="fc-title" id="fc-title"></div><div class="fc-text" id="fc-text"></div><div class="fc-source" id="fc-source"></div></div>
      <button class="fc-btn" onclick="closeFactCard()">FAHAM &#8212; TERUSKAN</button>
    </div>
  </div>
  <div id="end-screen">
    <div id="end-title"></div><div id="end-sub"></div><div id="end-score"></div>
    <div style="display:flex; gap:15px; margin-top:10px; z-index:1;">
      <button id="restart-btn" onclick="initGame()" style="margin-top:0;">MAIN SEMULA</button>
      <a href="games.php" id="exit-btn">KEMBALI</a>
    </div>
  </div>
  <div id="title-screen">
    <div class="title-bg-strip"></div>
    <div class="title-main">DEWAN RAKYAT</div>
    <div class="title-sub">PENGAJIAN AM &#8212; PERLEMBAGAAN</div>
    <div class="title-badge">BANTAH!</div>
    <div style="z-index:1;color:rgba(255,255,255,.6);font-size:13px;max-width:320px;text-align:center;margin-top:8px;">Pertahankan perlembagaan Malaysia! Bantah kenyataan salah pembangkang dengan fakta tepat. 7 pusingan &#8226; 30 saat setiap soalan</div>
    <div style="display:flex; gap:15px; z-index:1; margin-top:20px;">
      <button id="start-btn" onclick="startGame()" style="margin-top:0;">&#9658; MULA</button>
      <a href="games.php" class="title-back-btn">KEMBALI</a>
    </div>
  </div>
</div>

<script>
const CASES=[{id:1,oppName:"YB Zulkefli",oppColor:"#c0392b",plrColor:"#1a3060",dialogue:[{who:'opp',text:"Yang di-Pertuan Agong hanyalah boneka! Baginda tiada kuasa perlembagaan yang sebenar!",audio:'voices/k1_opp1.mp3'},{who:'opp',text:"Perdana Menteri yang putuskan semua perkara. Agong hanya tandatangan sahaja!",audio:'voices/k1_opp2.mp3'},{who:'sys',text:"Kenyataan yang salah bergema di dewan. Kebenaran mesti dipertahankan!",audio:'voices/k1_sys1.mp3'}],soalan:"Apakah kuasa budi bicara Yang di-Pertuan Agong yang termaktub dalam Perlembagaan?",pilihan:[{t:"A) Agong boleh menangguhkan kebenaran membubarkan Parlimen.",betul:true},{t:"B) Agong langsung tiada peranan — hanya PM dan Kabinet yang berkuasa.",betul:false},{t:"C) Agong dipilih oleh rakyat setiap 5 tahun sekali.",betul:false},{t:"D) Agong mesti luluskan semua undang-undang dalam masa 24 jam.",betul:false}],faktaKad:{tajuk:"Peranan Perlembagaan YDPA",isi:"Di bawah Perkara 40, Yang di-Pertuan Agong memiliki kuasa budi bicara termasuk melantik PM dan menolak pembubaran Parlimen (Perkara 55(4)).",sumber:"Perlembagaan Persekutuan, Perkara 40 & 55"},jawabBetul:"Tepat sekali! Agong mempunyai kuasa budi bicara yang nyata!",audioBetul:'voices/k1_betul.mp3',jawabSalah:"Jawapan itu salah. Kaji Perlembagaan Persekutuan dengan teliti!",audioSalah:'voices/k1_salah.mp3'},{id:2,oppName:"YB Ravi",oppColor:"#1e6e3a",plrColor:"#1a3060",dialogue:[{who:'opp',text:"Parlimen Malaysia adalah unikameral — hanya ada satu dewan, Dewan Rakyat!",audio:'voices/k2_opp1.mp3'},{who:'opp',text:"Semua undang-undang diluluskan oleh Dewan Rakyat sahaja. Tiada dewan kedua!",audio:'voices/k2_opp2.mp3'},{who:'sys',text:"Kesilapan asas perlembagaan! Galeri berbisik. Bangkit dan betulkan rekod!",audio:'voices/k2_sys1.mp3'}],soalan:"Apakah struktur sebenar Parlimen Malaysia?",pilihan:[{t:"A) Unikameral — hanya Dewan Rakyat sahaja.",betul:false},{t:"B) Bikameral — Dewan Rakyat (222 kerusi) dan Dewan Negara (70 senator).",betul:true},{t:"C) Trikameral — Dewan Rakyat, Dewan Negara dan Dewan Undangan Negeri.",betul:false},{t:"D) Bikameral — Dewan Rakyat dan Majlis Raja-Raja.",betul:false}],faktaKad:{tajuk:"Parlimen Malaysia Adalah Bikameral",isi:"Malaysia mempunyai Parlimen bikameral: Dewan Rakyat (222 ahli dipilih) dan Dewan Negara (70 senator — 26 dipilih DUN, 44 dilantik YDPA).",sumber:"Perlembagaan Persekutuan, Perkara 44 & 45"},jawabBetul:"Parlimen adalah bikameral! Dewan Negara memainkan peranan penting!",audioBetul:'voices/k2_betul.mp3',jawabSalah:"Salah! Parlimen mempunyai dua dewan. Dewan Negara bukan rekaan!",audioSalah:'voices/k2_salah.mp3'},{id:3,oppName:"YB Lim",oppColor:"#7a4a1a",plrColor:"#1a3060",dialogue:[{who:'opp',text:"Mana-mana rakyat Malaysia boleh jadi Perdana Menteri — tiada sekatan perlembagaan langsung!",audio:'voices/k3_opp1.mp3'},{who:'opp',text:"Kewarganegaraan sahaja syaratnya. Umur, agama — tiada yang penting!",audio:'voices/k3_opp2.mp3'},{who:'sys',text:"Kenyataan perlembagaan yang melampau! Dewan perlu pembetulan segera!",audio:'voices/k3_sys1.mp3'}],soalan:"Apakah syarat perlembagaan untuk menjadi Perdana Menteri Malaysia?",pilihan:[{t:"A) Warganegara Malaysia, berumur 18+, dan ahli Dewan Negara.",betul:false},{t:"B) Mesti Melayu Islam, warganegara Malaysia, dan berumur 18+.",betul:false},{t:"C) Warganegara Malaysia, ahli Dewan Rakyat, dan mendapat kepercayaan majoriti.",betul:true},{t:"D) Dilantik oleh Agong tanpa syarat lain.",betul:false}],faktaKad:{tajuk:"Syarat Perdana Menteri",isi:"Di bawah Perkara 43(2)(a), PM mestilah ahli Dewan Rakyat yang mendapat kepercayaan majoriti. Tiada syarat kaum atau agama dalam Perlembagaan.",sumber:"Perlembagaan Persekutuan, Perkara 43(2)"},jawabBetul:"Tepat! PM mestilah ahli Dewan Rakyat yang mendapat kepercayaan majoriti!",audioBetul:'voices/k3_betul.mp3',jawabSalah:"Salah! Baca Perkara 43(2) dengan teliti.",audioSalah:'voices/k3_salah.mp3'},{id:4,oppName:"YB Faizal",oppColor:"#2c3e70",plrColor:"#1a3060",dialogue:[{who:'opp',text:"Darurat di Malaysia hanya boleh diisytiharkan oleh Parlimen melalui undian majoriti dua pertiga!",audio:'voices/k4_opp1.mp3'},{who:'opp',text:"Tiada seorang pun boleh mengisytiharkan darurat secara unilateral!",audio:'voices/k4_opp2.mp3'},{who:'sys',text:"Peristiwa sejarah menyanggah dakwaan ini. Rakyat berhak mengetahui kebenaran!",audio:'voices/k4_sys1.mp3'}],soalan:"Siapakah yang mempunyai kuasa mengisytiharkan Darurat di Malaysia?",pilihan:[{t:"A) Parlimen, melalui undian majoriti dua pertiga.",betul:false},{t:"B) Kabinet secara kolektif melalui resolusi.",betul:false},{t:"C) Yang di-Pertuan Agong, atas nasihat Kabinet.",betul:true},{t:"D) Perdana Menteri sahaja, dengan pengesahan Parlimen dalam 30 hari.",betul:false}],faktaKad:{tajuk:"Kuasa Pengisytiharan Darurat",isi:"Perkara 150(1) memberi kuasa kepada Yang di-Pertuan Agong untuk mengisytiharkan Darurat atas nasihat Kabinet. Parlimen kemudian mengesahkan proklamasi tersebut.",sumber:"Perlembagaan Persekutuan, Perkara 150(1)"},jawabBetul:"Betul! Agong atas nasihat Kabinet memegang kuasa di bawah Perkara 150!",audioBetul:'voices/k4_betul.mp3',jawabSalah:"Salah! Perkara 150 jelas memberikan kuasa ini kepada Yang di-Pertuan Agong.",audioSalah:'voices/k4_salah.mp3'},{id:5,oppName:"YB Siti",oppColor:"#6a1a6a",plrColor:"#1a3060",dialogue:[{who:'opp',text:"Hak asasi manusia tidak dilindungi langsung oleh Perlembagaan Malaysia!",audio:'voices/k5_opp1.mp3'},{who:'opp',text:"Perlembagaan kita hanya mengatur struktur kerajaan, bukan hak rakyat!",audio:'voices/k5_opp2.mp3'},{who:'sys',text:"Tuntutan yang bertentangan dengan fakta! Ini perlu dijawab segera!",audio:'voices/k5_sys1.mp3'}],soalan:"Di bawah Bahagian manakah Perlembagaan Persekutuan melindungi hak asasi rakyat Malaysia?",pilihan:[{t:"A) Bahagian II — Kebebasan Asasi.",betul:true},{t:"B) Bahagian V — Parlimen.",betul:false},{t:"C) Hak asasi tidak ada dalam Perlembagaan.",betul:false},{t:"D) Bahagian VII — Peruntukan Kewangan.",betul:false}],faktaKad:{tajuk:"Kebebasan Asasi dalam Perlembagaan",isi:"Bahagian II Perlembagaan Persekutuan (Perkara 5-13) memperuntukkan kebebasan asasi termasuk kebebasan diri (Perkara 5), larangan perhambaan (Perkara 6), kebebasan bergerak (Perkara 9), dan harta (Perkara 13).",sumber:"Perlembagaan Persekutuan, Perkara 5-13"},jawabBetul:"Tepat! Bahagian II Perlembagaan memperuntukkan kebebasan asasi rakyat Malaysia!",audioBetul:'voices/k5_betul.mp3',jawabSalah:"Salah! Bahagian II jelas memperuntukkan hak asasi. Baca Perkara 5 hingga 13!",audioSalah:'voices/k5_salah.mp3'},{id:6,oppName:"YB Kassim",oppColor:"#1a5a3a",plrColor:"#1a3060",dialogue:[{who:'opp',text:"Badan kehakiman Malaysia tidak bebas — ia dikawal sepenuhnya oleh Perdana Menteri!",audio:'voices/k6_opp1.mp3'},{who:'opp',text:"Hakim-hakim dilantik mengikut kehendak PM semata-mata tanpa semakan lain!",audio:'voices/k6_opp2.mp3'},{who:'sys',text:"Tohmahan serius terhadap institusi kehakiman! Fakta mesti dikemukakan!",audio:'voices/k6_sys1.mp3'}],soalan:"Bagaimanakah Hakim-hakim Mahkamah Persekutuan dilantik di Malaysia?",pilihan:[{t:"A) Dilantik oleh PM sahaja tanpa sebarang semakan.",betul:false},{t:"B) Dipilih melalui pilihan raya umum.",betul:false},{t:"C) Dilantik oleh YDPA atas nasihat PM setelah berunding dengan Majlis Raja-Raja.",betul:true},{t:"D) Dipilih oleh Parlimen melalui undian majoriti mudah.",betul:false}],faktaKad:{tajuk:"Pelantikan Hakim Mahkamah Persekutuan",isi:"Perkara 122B memperuntukkan bahawa hakim-hakim Mahkamah Persekutuan dilantik oleh Yang di-Pertuan Agong atas nasihat Perdana Menteri setelah berunding dengan Majlis Raja-Raja.",sumber:"Perlembagaan Persekutuan, Perkara 122B"},jawabBetul:"Tepat! Pelantikan hakim melibatkan YDPA, PM, dan Majlis Raja-Raja — ada semakan dan imbangan!",audioBetul:'voices/k6_betul.mp3',jawabSalah:"Salah! Perkara 122B jelas menyebut prosedur pelantikan yang melibatkan pelbagai pihak!",audioSalah:'voices/k6_salah.mp3'},{id:7,oppName:"YB Hamdan",oppColor:"#5a1a1a",plrColor:"#1a3060",dialogue:[{who:'opp',text:"Perlembagaan Malaysia boleh dipinda dengan mudah — majoriti mudah Parlimen sudah cukup!",audio:'voices/k7_opp1.mp3'},{who:'opp',text:"Tiada perlindungan khas untuk mana-mana peruntukan perlembagaan!",audio:'voices/k7_opp2.mp3'},{who:'sys',text:"Dakwaan yang mengelirukan rakyat! Perlu dijawab dengan bukti perlembagaan!",audio:'voices/k7_sys1.mp3'}],soalan:"Berapakah majoriti yang diperlukan untuk meminda Perlembagaan Persekutuan Malaysia?",pilihan:[{t:"A) Majoriti mudah — lebih separuh ahli yang hadir.",betul:false},{t:"B) Dua pertiga majoriti ahli setiap dewan Parlimen.",betul:true},{t:"C) Sebulat suara — semua ahli Parlimen mesti bersetuju.",betul:false},{t:"D) Kelulusan rakyat melalui referendum.",betul:false}],faktaKad:{tajuk:"Pindaan Perlembagaan",isi:"Perkara 159 memperuntukkan bahawa kebanyakan pindaan Perlembagaan memerlukan sokongan tidak kurang daripada dua pertiga daripada jumlah ahli setiap Dewan Parlimen.",sumber:"Perlembagaan Persekutuan, Perkara 159"},jawabBetul:"Betul! Dua pertiga majoriti diperlukan — ini melindungi Perlembagaan daripada dipinda sesuka hati!",audioBetul:'voices/k7_betul.mp3',jawabSalah:"Salah! Perkara 159 memerlukan dua pertiga majoriti, bukan majoriti mudah!",audioSalah:'voices/k7_salah.mp3'}];

function makeOppSVG(c){return`<svg width="200" height="270" viewBox="0 0 200 270" xmlns="http://www.w3.org/2000/svg"><ellipse cx="100" cy="268" rx="60" ry="8" fill="rgba(0,0,0,0.25)"/><rect x="38" y="130" width="124" height="130" rx="8" fill="${c}"/><polygon points="100,135 70,155 80,130" fill="#fff" opacity="0.9"/><polygon points="100,135 130,155 120,130" fill="#fff" opacity="0.9"/><rect x="88" y="130" width="24" height="60" fill="#f0f0f0"/><polygon points="100,138 93,145 97,185 100,190 103,185 107,145" fill="#e74c3c"/><rect x="86" y="110" width="28" height="30" rx="4" fill="#d4a574"/><ellipse cx="100" cy="95" rx="44" ry="50" fill="#d4a574"/><ellipse cx="100" cy="55" rx="44" ry="22" fill="#1a0a00"/><rect x="56" y="55" width="88" height="18" fill="#1a0a00"/><line x1="72" y1="78" x2="88" y2="84" stroke="#1a0a00" stroke-width="4" stroke-linecap="round"/><line x1="112" y1="84" x2="128" y2="78" stroke="#1a0a00" stroke-width="4" stroke-linecap="round"/><ellipse cx="82" cy="90" rx="7" ry="8" fill="#fff"/><ellipse cx="118" cy="90" rx="7" ry="8" fill="#fff"/><circle cx="82" cy="91" r="4" fill="#1a0a00"/><circle cx="118" cy="91" r="4" fill="#1a0a00"/><circle cx="83" cy="89" r="1.5" fill="#fff"/><circle cx="119" cy="89" r="1.5" fill="#fff"/><ellipse cx="100" cy="102" rx="5" ry="4" fill="#c8a070"/><path d="M 86 114 Q 100 110 114 114" stroke="#8b4513" stroke-width="2.5" fill="none" stroke-linecap="round"/><rect x="162" y="135" width="28" height="16" rx="8" fill="${c}" transform="rotate(-20 162 143)"/><rect x="185" y="128" width="18" height="14" rx="6" fill="#d4a574" transform="rotate(-20 185 135)"/><ellipse cx="201" cy="124" rx="7" ry="4" fill="#d4a574" transform="rotate(-20 201 124)"/><rect x="10" y="135" width="28" height="16" rx="8" fill="${c}"/></svg>`;}
function makePlrSVG(c){return`<svg width="200" height="270" viewBox="0 0 200 270" xmlns="http://www.w3.org/2000/svg"><ellipse cx="100" cy="268" rx="60" ry="8" fill="rgba(0,0,0,0.25)"/><rect x="38" y="130" width="124" height="130" rx="8" fill="${c}"/><polygon points="100,135 70,155 80,130" fill="#c8d8f0" opacity="0.9"/><polygon points="100,135 130,155 120,130" fill="#c8d8f0" opacity="0.9"/><rect x="88" y="130" width="24" height="60" fill="#f8f8ff"/><polygon points="100,138 93,145 97,185 100,190 103,185 107,145" fill="#d4a017"/><circle cx="118" cy="150" r="4" fill="#d4a017"/><rect x="86" y="110" width="28" height="30" rx="4" fill="#c8956a"/><ellipse cx="100" cy="95" rx="44" ry="50" fill="#c8956a"/><ellipse cx="100" cy="52" rx="40" ry="18" fill="#1a0a00"/><polygon points="70,58 60,30 80,55" fill="#1a0a00"/><polygon points="88,52 85,22 100,50" fill="#1a0a00"/><polygon points="106,50 110,20 120,52" fill="#1a0a00"/><polygon points="120,55 138,32 130,58" fill="#1a0a00"/><line x1="72" y1="82" x2="90" y2="79" stroke="#1a0a00" stroke-width="3.5" stroke-linecap="round"/><line x1="110" y1="79" x2="128" y2="82" stroke="#1a0a00" stroke-width="3.5" stroke-linecap="round"/><ellipse cx="82" cy="91" rx="8" ry="9" fill="#fff"/><ellipse cx="118" cy="91" rx="8" ry="9" fill="#fff"/><circle cx="84" cy="92" r="5" fill="#1a0a00"/><circle cx="116" cy="92" r="5" fill="#1a0a00"/><circle cx="85" cy="90" r="2" fill="#fff"/><circle cx="117" cy="90" r="2" fill="#fff"/><ellipse cx="100" cy="104" rx="5" ry="4" fill="#b07850"/><path d="M 84 116 Q 100 126 116 116" stroke="#7a3a10" stroke-width="2.5" fill="none" stroke-linecap="round"/><rect x="10" y="110" width="28" height="18" rx="8" fill="${c}" transform="rotate(-50 24 119)"/><rect x="-4" y="90" width="18" height="16" rx="6" fill="#c8956a" transform="rotate(-50 4 98)"/><ellipse cx="-4" cy="80" rx="7" ry="5" fill="#c8956a" transform="rotate(-50 -4 80)"/><rect x="162" y="140" width="28" height="16" rx="8" fill="${c}"/></svg>`;}
function makeJudgeSVG(){return`<svg width="200" height="270" viewBox="0 0 200 270" xmlns="http://www.w3.org/2000/svg"><ellipse cx="100" cy="268" rx="60" ry="8" fill="rgba(0,0,0,0.25)"/><rect x="30" y="125" width="140" height="140" rx="10" fill="#1a1a3a"/><rect x="85" y="125" width="30" height="80" fill="#c0392b"/><ellipse cx="100" cy="75" rx="52" ry="38" fill="#f0f0e8"/><rect x="48" y="75" width="104" height="40" fill="#f0f0e8"/><circle cx="56" cy="88" r="12" fill="#e8e8d8"/><circle cx="144" cy="88" r="12" fill="#e8e8d8"/><circle cx="62" cy="105" r="10" fill="#e8e8d8"/><circle cx="138" cy="105" r="10" fill="#e8e8d8"/><ellipse cx="100" cy="100" rx="38" ry="42" fill="#d4b090"/><rect x="70" y="82" width="22" height="6" rx="3" fill="#e8e8d8"/><rect x="108" y="82" width="22" height="6" rx="3" fill="#e8e8d8"/><ellipse cx="82" cy="96" rx="7" ry="7" fill="#fff"/><ellipse cx="118" cy="96" rx="7" ry="7" fill="#fff"/><circle cx="82" cy="97" r="4" fill="#3a2010"/><circle cx="118" cy="97" r="4" fill="#3a2010"/><ellipse cx="100" cy="108" rx="7" ry="5" fill="#c09870"/><path d="M 85 120 Q 100 117 115 120" stroke="#7a5030" stroke-width="2.5" fill="none"/><rect x="148" y="130" width="30" height="14" rx="6" fill="#1a1a3a" transform="rotate(-30 163 137)"/><rect x="170" y="112" width="14" height="28" rx="4" fill="#7a4010" transform="rotate(-30 177 126)"/></svg>`;}

// ══ AUDIO ══
let _cur=null;
function playLineAudio(src){if(muted||!src)return;if(_cur){_cur.pause();_cur.currentTime=0;_cur=null;}const a=new Audio(src);a.volume=0.9;_cur=a;a.play().catch(()=>{});}
function stopLineAudio(){if(_cur){_cur.pause();_cur.currentTime=0;_cur=null;}}

// ══ SFX — no BGM, no sfxTick, sfxTimerWarn only at 10/5/3 ══
let AC=null,muted=false,G={};
function getAC(){if(!AC)AC=new(window.AudioContext||window.webkitAudioContext)();if(AC.state==='suspended')AC.resume();return AC;}
function playTone(f,d,t='sine',v=.3,delay=0){if(muted)return;try{const ac=getAC(),o=ac.createOscillator(),g=ac.createGain();o.connect(g);g.connect(ac.destination);o.type=t;o.frequency.value=f;const s=ac.currentTime+delay;g.gain.setValueAtTime(0,s);g.gain.linearRampToValueAtTime(v,s+.01);g.gain.exponentialRampToValueAtTime(.001,s+d);o.start(s);o.stop(s+d+.05);}catch(e){}}
function sfxClick(){playTone(900,.06,'square',.08);}
function sfxSlide(){playTone(300,.1,'sine',.12);playTone(480,.07,'sine',.1,.06);}
function sfxBetul(){playTone(523,.1,'square',.2,0);playTone(659,.1,'square',.2,.12);playTone(784,.2,'square',.2,.24);playTone(1046,.15,'square',.15,.38);}
function sfxSalah(){playTone(280,.15,'sawtooth',.25,0);playTone(200,.2,'sawtooth',.22,.14);playTone(140,.25,'sawtooth',.2,.3);}
function sfxBantah(){playTone(440,.04,'square',.3,0);playTone(660,.04,'square',.3,.05);playTone(880,.04,'square',.3,.1);playTone(1100,.18,'square',.35,.15);playTone(80,.25,'sine',.35,0);}
function sfxCard(){playTone(600,.04,'sine',.18,0);playTone(900,.07,'sine',.2,.04);playTone(1200,.1,'sine',.18,.09);}
function sfxHP(){playTone(200,.07,'sine',.18,0);playTone(170,.1,'sine',.18,.07);}
// Timer warn: hanya berbunyi pada saat 10, 5, dan 3 sahaja — bukan setiap saat
function sfxTimerWarn(sec){
  if(sec===10){playTone(523,.08,'square',.18);}
  else if(sec===5){playTone(659,.08,'square',.22);playTone(523,.08,'square',.2,.1);}
  else if(sec===3){playTone(784,.06,'square',.28);playTone(659,.06,'square',.25,.08);playTone(523,.1,'square',.25,.16);}
}
function sfxMenang(){[523,659,784,1046,784,1046].forEach((f,i)=>playTone(f,.15,'square',.22,[0,.11,.22,.33,.48,.58][i]));}
function sfxKalah(){playTone(440,.18,'sawtooth',.28,0);playTone(330,.18,'sawtooth',.25,.18);playTone(220,.35,'sawtooth',.22,.36);}
function startBGM(){}
function stopBGM(){}
function toggleMute(){muted=!muted;document.getElementById('mute-btn').textContent=muted?'🔇 BISU':'🔊 BUNYI';if(muted)stopLineAudio();}

// ══ TIMER ══
const TIMER_MAX=30;
let timerInterval=null,timerSec=TIMER_MAX;
function startTimer(){
  clearInterval(timerInterval);
  timerSec=TIMER_MAX;
  updateTimerUI();
  timerInterval=setInterval(()=>{
    timerSec--;
    updateTimerUI();
    // Bunyi warning HANYA pada saat-saat tertentu, bukan setiap saat
    sfxTimerWarn(timerSec);
    if(timerSec<=0){clearInterval(timerInterval);timeOut();}
  },1000);
}
function stopTimer(){clearInterval(timerInterval);timerInterval=null;}
function updateTimerUI(){
  const n=document.getElementById('timer-num'),f=document.getElementById('timer-bar-fill');
  n.textContent=timerSec;
  f.style.width=(timerSec/TIMER_MAX*100)+'%';
  if(timerSec>15){f.style.background='#27ae60';n.className='';}
  else if(timerSec>8){f.style.background='#d4a017';n.className='';}
  else{f.style.background='#e74c3c';n.className='danger';}
}
function timeOut(){
  if(G.phase!=='choose')return;
  G.phase='result';
  const c=CASES[G.ci];
  const btns=document.querySelectorAll('.c-btn');
  btns.forEach((b,i)=>{b.disabled=true;if(c.pilihan[i].betul)b.classList.add('correct');});
  sfxSalah();
  const se=document.getElementById('salah');se.className='';void se.offsetWidth;se.className='show';
  flashScreen('red');
  G.plrHP=Math.max(0,G.plrHP-25);updateBars();sfxHP();
  setTimeout(()=>{
    document.getElementById('choices-box').style.display='none';
    document.getElementById('dialogue-box').style.display='';
    showChar('judge',c);setSpeaker('judge',c);
    playLineAudio(c.audioSalah);
    typeText("Masa telah tamat! "+c.jawabSalah,'dialogue-text',()=>{G.locked=false;});
    document.getElementById('dialogue-hint').textContent='▶ KLIK UNTUK JAWAPAN BETUL';
    setClickOverride(()=>showFactCard(c.faktaKad));
  },700);
}

// ══ BUNTING ══
(function(){const colors=['#c0392b','#fff','#1a3060','#d4a017','#27ae60'];const b=document.getElementById('bunting');for(let i=0;i<30;i++){const t=document.createElement('div');t.className='flag-tri';t.style.background=colors[i%colors.length];b.appendChild(t);}})();

// ══ GAME ══
function startGame(){sfxClick();document.getElementById('title-screen').style.display='none';initGame();}
function initGame(){
  sfxClick();stopTimer();
  G={ci:0,step:0,phase:'dialogue',oppHP:100,plrHP:100,score:0,locked:false,clickFn:null,currentWho:null};
  document.getElementById('end-screen').classList.remove('on');
  document.getElementById('choices-box').style.display='none';
  document.getElementById('dialogue-box').style.display='';
  document.getElementById('bantah').className='';
  document.getElementById('salah').className='';
  document.getElementById('flash').className='';
  updateBars();updateScore();loadCase();
}
function loadCase(){
  document.getElementById('round-val').textContent=G.ci+1;
  G.step=0;G.phase='dialogue';G.locked=false;G.clickFn=null;
  document.getElementById('choices-box').style.display='none';
  document.getElementById('dialogue-box').style.display='';
  showDialogue();
}
function showDialogue(){
  const c=CASES[G.ci];
  if(G.step>=c.dialogue.length){enterChoose();return;}
  const line=c.dialogue[G.step];
  setSpeaker(line.who,c);showChar(line.who,c);
  playLineAudio(line.audio);
  typeText(line.text,'dialogue-text',()=>{G.locked=false;});
  document.getElementById('dialogue-hint').textContent='▶ KLIK UNTUK TERUSKAN';
}
function setSpeaker(who,c){const b=document.getElementById('speaker-name-box');if(who==='opp'){b.textContent=c.oppName;b.style.background='#8b1a1a';}else if(who==='plr'){b.textContent='ANDA';b.style.background='#1a3060';}else{b.textContent='HAKIM';b.style.background='#1a1a3a';}}
function showChar(who,c,emotion){const slot=document.getElementById('char-slot');const prev=G.currentWho;if(prev===who&&!emotion)return;if(prev&&prev!==who){const od=prev==='opp'?'slide-out-left':'slide-out-right';slot.className='character '+od;setTimeout(()=>{renderChar(who,c,emotion,slot);},270);}else{renderChar(who,c,emotion,slot);}G.currentWho=who;}
function renderChar(who,c,emotion,slot){sfxSlide();let svg='',align='',dir='';if(who==='opp'){svg=makeOppSVG(c.oppColor||'#8b1a1a');align='flex-start';dir='slide-in-left';slot.style.paddingLeft='60px';slot.style.paddingRight='';}else if(who==='plr'){svg=makePlrSVG(c.plrColor||'#1a3060');align='flex-end';dir='slide-in-right';slot.style.paddingRight='60px';slot.style.paddingLeft='';}else{svg=makeJudgeSVG();align='center';dir='slide-in-left';slot.style.paddingLeft='';slot.style.paddingRight='';}slot.style.alignItems=align;slot.innerHTML=svg;slot.className='character '+dir;if(emotion==='shake')setTimeout(()=>{slot.className='character shaking';},350);}

// ══ TYPEWRITER — race condition fix ══
function typeText(text,elId,cb){
  const el=document.getElementById(elId);
  if(el._iv){clearInterval(el._iv);el._iv=null;}
  G.locked=true;
  el.textContent='';
  let i=0;
  const iv=setInterval(()=>{
    if(el._iv!==iv){clearInterval(iv);return;}
    el.textContent+=text[i];i++;
    if(i>=text.length){clearInterval(iv);el._iv=null;if(cb)cb();}
  },28);
  el._iv=iv;el._full=text;el._cb=cb;
}
function skipType(elId){const el=document.getElementById(elId);if(el._iv){clearInterval(el._iv);el._iv=null;el.textContent=el._full||'';G.locked=false;if(el._cb)el._cb();}}
function clickDialogue(){if(G.phase!=='dialogue')return;sfxClick();if(G.locked){skipType('dialogue-text');return;}G.step++;showDialogue();}
function setClickOverride(fn){G.clickFn=fn;document.getElementById('dialogue-inner').onclick=()=>{if(G.clickFn){const f=G.clickFn;G.clickFn=null;document.getElementById('dialogue-inner').onclick=clickDialogue;f();}};}
function enterChoose(){
  G.phase='choose';const c=CASES[G.ci];
  document.getElementById('dialogue-box').style.display='none';
  document.getElementById('choices-box').style.display='block';
  document.getElementById('choices-question').textContent=c.soalan;
  showChar('judge',c);
  const list=document.getElementById('choices-list');list.innerHTML='';
  c.pilihan.forEach((p,i)=>{const btn=document.createElement('button');btn.className='c-btn';btn.textContent=p.t;btn.onclick=()=>handleChoice(i);list.appendChild(btn);});
  startTimer();
}
function handleChoice(idx){
  if(G.phase!=='choose')return;
  stopTimer();G.phase='result';
  const c=CASES[G.ci];const choice=c.pilihan[idx];
  const btns=document.querySelectorAll('.c-btn');
  btns.forEach((b,i)=>{b.disabled=true;if(c.pilihan[i].betul)b.classList.add('correct');});
  if(choice.betul){
    btns[idx].classList.add('correct');sfxBantah();triggerBantah();
    setTimeout(()=>{
      flashScreen('gold');sfxBetul();showChar('opp',c,'shake');
      G.oppHP=Math.max(0,G.oppHP-25);G.score+=100;updateBars();updateScore();sfxHP();
      setTimeout(()=>{
        document.getElementById('choices-box').style.display='none';
        document.getElementById('dialogue-box').style.display='';
        showChar('plr',c);setSpeaker('plr',c);
        playLineAudio(c.audioBetul);
        typeText(c.jawabBetul,'dialogue-text',()=>{G.locked=false;});
        document.getElementById('dialogue-hint').textContent='▶ KLIK UNTUK KAD FAKTA';
        setClickOverride(()=>showFactCard(c.faktaKad));
      },600);
    },1400);
  }else{
    btns[idx].classList.add('wrong');sfxSalah();triggerSalah();flashScreen('red');
    G.plrHP=Math.max(0,G.plrHP-25);updateBars();sfxHP();
    setTimeout(()=>{
      document.getElementById('choices-box').style.display='none';
      document.getElementById('dialogue-box').style.display='';
      showChar('judge',c);setSpeaker('judge',c);
      playLineAudio(c.audioSalah);
      typeText(c.jawabSalah,'dialogue-text',()=>{G.locked=false;});
      document.getElementById('dialogue-hint').textContent='▶ KLIK UNTUK JAWAPAN BETUL';
      setClickOverride(()=>showFactCard(c.faktaKad));
    },700);
  }
}
function showFactCard(fk){stopLineAudio();G.phase='fact';sfxCard();document.getElementById('fc-title').textContent=fk.tajuk;document.getElementById('fc-text').textContent=fk.isi;document.getElementById('fc-source').textContent='— '+fk.sumber+' —';document.getElementById('fact-overlay').classList.add('on');}
function closeFactCard(){sfxClick();document.getElementById('fact-overlay').classList.remove('on');document.getElementById('dialogue-inner').onclick=clickDialogue;G.ci++;if(G.plrHP<=0){endGame(true);return;}if(G.ci>=CASES.length){endGame(false);return;}loadCase();}
function endGame(lose){
  stopTimer();
  stopLineAudio();
  const sc=document.getElementById('end-screen'),et=document.getElementById('end-title'),es=document.getElementById('end-sub'),ef=document.getElementById('end-score');
  if(lose){
    sfxKalah();
    et.textContent='DITOLAK!';
    et.className='end-lose';
    es.textContent='Pembangkang berjaya menewaskan anda. Kaji Perlembagaan dengan lebih mendalam!';
  }else{
    sfxMenang();
    et.textContent='MENANG!';
    et.className='end-win';
    es.textContent='Tertib dipulihkan! Anda mempertahankan Perlembagaan Malaysia dalam semua 7 pusingan!';
  }
  ef.textContent='MATA AKHIR: '+G.score+' / 700';
  sc.classList.add('on');
  
  // Save score (Only for student roles)
  <?php if ($userRole === 'student'): ?>
  saveStudentScore(G.score, 700);
  <?php endif; ?>
}
function saveStudentScore(finalScore, maxScore) {
  fetch('bantah.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: `action=save&score=${finalScore}&max_score=${maxScore}`
  })
  .then(res => res.json())
  .then(data => {
    console.log("Score saved:", data);
  });
}
function triggerBantah(){const el=document.getElementById('bantah');el.className='';void el.offsetWidth;el.className='show';}
function triggerSalah(){const el=document.getElementById('salah');el.className='';void el.offsetWidth;el.className='show';}
function flashScreen(c){const el=document.getElementById('flash');el.className='';void el.offsetWidth;el.className=c;}
function updateBars(){document.getElementById('opp-fill').style.width=G.oppHP+'%';document.getElementById('plr-fill').style.width=G.plrHP+'%';if(G.plrHP<=25)document.getElementById('plr-fill').style.background='#e74c3c';if(G.oppHP<=25)document.getElementById('opp-fill').style.background='#f39c12';}
function updateScore(){document.getElementById('score-val').textContent=G.score;}
</script>
</body>
</html>