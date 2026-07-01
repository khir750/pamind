<?php $year = date("Y"); ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="Malaysia's #1 platform to master Pengajian Am — 500+ real STPM questions, interactive games, and progress tracking.">
<title>PAMind — Unlock Your STPM Potential</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
*{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:'Inter',sans-serif;background:#f8f9fa;color:#0f172a;line-height:1.6;overflow-x:hidden;-webkit-font-smoothing:antialiased}
a{color:inherit;text-decoration:none}
ul{list-style:none}
img{max-width:100%;display:block}
button{cursor:pointer;font-family:'Inter',sans-serif}
::-webkit-scrollbar{width:5px}
::-webkit-scrollbar-track{background:#f1f4f8}
::-webkit-scrollbar-thumb{background:#cbd5e1;border-radius:3px}
.container{max-width:1200px;margin:0 auto;padding:0 2rem}

/* LOADER */
#page-loader{position:fixed;inset:0;z-index:99999;background:#060d1a;display:flex;align-items:center;justify-content:center;transition:opacity .5s ease,visibility .5s ease}
#page-loader.hidden{opacity:0;visibility:hidden;pointer-events:none}
.loader-boxes{width:250px;display:flex;justify-content:space-between;align-items:center}
.loader-boxes .box{width:33px;height:33px;position:relative;display:block;transform-origin:-50% center;border-radius:15%}
.loader-boxes .box::after{content:'';width:100%;height:100%;position:absolute;top:0;right:0;background-color:lightblue;border-radius:15%;box-shadow:0 0 10px 0 rgba(28,159,255,.4)}
.loader-boxes .box:nth-child(1){animation:box-slide 1.5s ease-in-out infinite alternate}
.loader-boxes .box:nth-child(1)::after{animation:box-color-change 1.5s ease-in-out infinite alternate}
.loader-boxes .box:nth-child(2){animation:box-flip-1 1.5s ease-in-out infinite alternate}
.loader-boxes .box:nth-child(2)::after{animation:box-squidge-1 1.5s ease-in-out infinite alternate;background-color:#1C9FFF}
.loader-boxes .box:nth-child(3){animation:box-flip-2 1.5s ease-in-out infinite alternate}
.loader-boxes .box:nth-child(3)::after{animation:box-squidge-2 1.5s ease-in-out infinite alternate;background-color:#1FB1FD}
.loader-boxes .box:nth-child(4){animation:box-flip-3 1.5s ease-in-out infinite alternate}
.loader-boxes .box:nth-child(4)::after{animation:box-squidge-3 1.5s ease-in-out infinite alternate;background-color:#22C7FB}
.loader-boxes .box:nth-child(5){animation:box-flip-4 1.5s ease-in-out infinite alternate}
.loader-boxes .box:nth-child(5)::after{animation:box-squidge-4 1.5s ease-in-out infinite alternate;background-color:#23D3FB}
@keyframes box-slide{0%{background-color:#1795FF;transform:translateX(0)}100%{background-color:#23D3FB;transform:translateX(calc(250px - (33px * 1.25)))}}
@keyframes box-color-change{0%{background-color:#1795FF}100%{background-color:#23D3FB}}
@keyframes box-flip-1{0%,15%{transform:rotate(0)}35%,100%{transform:rotate(-180deg)}}
@keyframes box-flip-2{0%,30%{transform:rotate(0)}50%,100%{transform:rotate(-180deg)}}
@keyframes box-flip-3{0%,45%{transform:rotate(0)}65%,100%{transform:rotate(-180deg)}}
@keyframes box-flip-4{0%,60%{transform:rotate(0)}80%,100%{transform:rotate(-180deg)}}
@keyframes box-squidge-1{5%{transform-origin:center bottom;transform:scaleX(1) scaleY(1)}15%{transform-origin:center bottom;transform:scaleX(1.3) scaleY(0.7)}20%,25%{transform-origin:center bottom;transform:scaleX(0.8) scaleY(1.4)}40%{transform-origin:center top;transform:scaleX(1.3) scaleY(0.7)}55%,100%{transform-origin:center top;transform:scaleX(1) scaleY(1)}}
@keyframes box-squidge-2{20%{transform-origin:center bottom;transform:scaleX(1) scaleY(1)}30%{transform-origin:center bottom;transform:scaleX(1.3) scaleY(0.7)}35%,40%{transform-origin:center bottom;transform:scaleX(0.8) scaleY(1.4)}55%{transform-origin:center top;transform:scaleX(1.3) scaleY(0.7)}70%,100%{transform-origin:center top;transform:scaleX(1) scaleY(1)}}
@keyframes box-squidge-3{35%{transform-origin:center bottom;transform:scaleX(1) scaleY(1)}45%{transform-origin:center bottom;transform:scaleX(1.3) scaleY(0.7)}50%,55%{transform-origin:center bottom;transform:scaleX(0.8) scaleY(1.4)}70%{transform-origin:center top;transform:scaleX(1.3) scaleY(0.7)}85%,100%{transform-origin:center top;transform:scaleX(1) scaleY(1)}}
@keyframes box-squidge-4{50%{transform-origin:center bottom;transform:scaleX(1) scaleY(1)}60%{transform-origin:center bottom;transform:scaleX(1.3) scaleY(0.7)}65%,70%{transform-origin:center bottom;transform:scaleX(0.8) scaleY(1.4)}85%{transform-origin:center top;transform:scaleX(1.3) scaleY(0.7)}100%{transform-origin:center top;transform:scaleX(1) scaleY(1)}}

/* ANNOUNCE */
.announce-bar{background:linear-gradient(90deg,#1e3a8a,#2563eb);color:#fff;text-align:center;padding:10px 2rem;font-size:.82rem;font-weight:500;display:flex;align-items:center;justify-content:center;gap:1rem;position:relative;z-index:1001}
.announce-bar a{color:#fff;font-weight:700;background:rgba(255,255,255,.15);padding:3px 12px;border-radius:20px;border:1px solid rgba(255,255,255,.3);transition:.2s;white-space:nowrap}
.announce-bar a:hover{background:rgba(255,255,255,.28)}

/* NAVBAR */
.navbar-wrapper{position:fixed;top:36px;left:0;right:0;z-index:1000;background:rgba(255,255,255,.96);border-bottom:1px solid #e2e8f0;backdrop-filter:blur(14px);transition:box-shadow .2s,top .2s}
.navbar-wrapper.scrolled{box-shadow:0 1px 3px rgba(0,0,0,.07);top:0}
.navbar{max-width:1200px;margin:0 auto;padding:0 2rem;display:flex;align-items:center;justify-content:space-between;height:72px;gap:2rem}
.logo{display:flex;align-items:center;gap:.6rem;flex-shrink:0}
.logo-mark{width:30px;height:30px;background:linear-gradient(135deg,#1d4ed8,#2563eb);border-radius:8px;position:relative;flex-shrink:0;box-shadow:0 2px 8px rgba(37,99,235,.4)}
.logo-mark::after{content:'';position:absolute;width:3px;height:15px;background:#fff;border-radius:2px;left:50%;top:50%;transform:translate(-50%,-50%)}
.logo-text{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;font-size:1rem;letter-spacing:-.02em;color:#0f172a}
.nav-links{display:flex;align-items:center;gap:.1rem;flex:1;justify-content:center}
.nav-link{font-size:.83rem;color:#64748b;padding:.4rem .75rem;border-radius:6px;transition:.2s;white-space:nowrap;font-weight:500}
.nav-link:hover{color:#0f172a;background:#f1f4f8}
.nav-actions{display:flex;align-items:center;gap:.6rem;flex-shrink:0}
.btn-nav-ghost{font-size:.83rem;font-weight:600;color:#64748b;padding:.42rem .9rem;border-radius:6px;border:1px solid #e2e8f0;transition:.2s}
.btn-nav-ghost:hover{color:#0f172a;border-color:#94a3b8}
.btn-primary{display:inline-flex;align-items:center;gap:.5rem;background:#2563eb;color:#fff;padding:.75rem 1.6rem;border-radius:8px;border:none;font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:.875rem;cursor:pointer;transition:.2s;box-shadow:0 2px 10px rgba(37,99,235,.3)}
#lang-toggle{display:inline-flex;align-items:center;gap:.35rem;background:linear-gradient(135deg,#1e3a8a,#2563eb);color:#fff;border:none;padding:.38rem .85rem;border-radius:20px;font-size:.78rem;font-weight:700;cursor:pointer;transition:.2s;box-shadow:0 2px 8px rgba(37,99,235,.3);letter-spacing:.02em}
#lang-toggle:hover{opacity:.88;transform:translateY(-1px)}
.lang-flag{font-size:.9rem}
.lang-label{font-size:.75rem;font-weight:800;letter-spacing:.05em}
.btn-primary:hover{opacity:.88;transform:translateY(-1px)}
.hamburger{display:none;flex-direction:column;justify-content:space-between;width:22px;height:16px;background:none;border:none;padding:0}
.hamburger span{display:block;width:100%;height:2px;background:#0f172a;border-radius:2px;transition:.2s}
.mobile-nav{position:fixed;top:0;right:-300px;width:280px;height:100vh;background:#fff;border-left:1px solid #e2e8f0;z-index:2000;padding:1.5rem;display:flex;flex-direction:column;transition:right .28s ease;box-shadow:0 10px 30px rgba(0,0,0,.13)}
.mobile-nav.open{right:0}
.mobile-nav ul{margin-top:2.5rem;display:flex;flex-direction:column;gap:.25rem}
.mobile-nav a{display:block;padding:.65rem .75rem;font-size:.9rem;color:#64748b;border-radius:6px;transition:.2s;font-weight:500}
.mobile-nav a:hover{color:#0f172a;background:#f1f4f8}
.mobile-nav-close{background:#f0f4f8;border:1px solid #e2e8f0;color:#64748b;border-radius:6px;padding:.45rem .7rem;align-self:flex-end;font-size:.9rem;transition:.2s;cursor:pointer}
.overlay{position:fixed;inset:0;background:rgba(0,0,0,.35);z-index:1500;opacity:0;pointer-events:none;transition:opacity .25s ease}
.overlay.active{opacity:1;pointer-events:all}

/* BUTTONS */
.btn-hero-primary{display:inline-flex;align-items:center;gap:.6rem;background:linear-gradient(135deg,#f59e0b,#d97706);color:#fff;padding:.9rem 1.9rem;border-radius:12px;font-family:'Plus Jakarta Sans',sans-serif;font-weight:700;font-size:.95rem;cursor:pointer;transition:.2s;box-shadow:0 4px 20px rgba(245,158,11,.35);border:none}
.btn-hero-primary:hover{box-shadow:0 8px 28px rgba(245,158,11,.5);transform:translateY(-2px)}
.btn-hero-ghost{display:inline-flex;align-items:center;gap:.6rem;background:transparent;color:#475569;padding:.9rem 1.9rem;border-radius:12px;font-family:'Plus Jakarta Sans',sans-serif;font-weight:600;font-size:.95rem;border:1.5px solid #cbd5e1;transition:.2s}
.btn-hero-ghost:hover{background:#f1f5f9;border-color:#94a3b8;color:#0f172a}
.btn-large{padding:.9rem 1.9rem;font-size:.95rem}
.btn-ghost-light{background:transparent;border-color:rgba(37,99,235,.35);color:#2563eb}
.btn-ghost-light:hover{background:rgba(37,99,235,.08);border-color:#2563eb}

/* SECTIONS COMMONS */
.section-label{display:inline-block;font-size:.7rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#2563eb;margin-bottom:1rem;background:#eff6ff;padding:3px 12px;border-radius:20px;border:1px solid rgba(37,99,235,.2)}
.section-label-dark{display:inline-block;font-size:.7rem;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#93c5fd;margin-bottom:1rem;background:rgba(147,197,253,.1);padding:3px 12px;border-radius:20px;border:1px solid rgba(147,197,253,.25)}
.section-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(1.8rem,3.5vw,2.6rem);font-weight:800;line-height:1.2;letter-spacing:-.025em;margin-bottom:1rem;color:#0f172a}
.section-desc{color:#64748b;font-size:1rem;max-width:540px;margin-bottom:3rem;line-height:1.75}
@keyframes fadeUp{from{opacity:0;transform:translateY(24px)}to{opacity:1;transform:translateY(0)}}
@keyframes pulse{0%,100%{box-shadow:0 0 0 0 rgba(37,99,235,.5)}50%{box-shadow:0 0 0 6px transparent}}
@keyframes floatY{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}
.animate-fade-up{opacity:0;animation:fadeUp .7s ease forwards}
.delay-1{animation-delay:.1s}.delay-2{animation-delay:.2s}.delay-3{animation-delay:.35s}.delay-4{animation-delay:.5s}.delay-5{animation-delay:.65s}
.animate-on-scroll{opacity:0;transform:translateY(20px);transition:opacity .6s ease,transform .6s ease}
.animate-on-scroll.visible{opacity:1;transform:translateY(0)}

/* HERO */
.hero-section {
    position: relative;
    padding: 8.5rem 0 5rem;
    background: linear-gradient(135deg, #f8fafc 0%, #e0e7ff 100%);
    overflow: hidden;
    display: flex;
    align-items: center;
}
.hero-bg-blobs {
    position: absolute;
    inset: 0;
    z-index: 0;
    pointer-events: none;
    overflow: hidden;
}
.hero-blob {
    position: absolute;
    border-radius: 50%;
    filter: blur(80px);
    opacity: 0.6;
}
.hero-blob-1 { width: 500px; height: 500px; background: #bfdbfe; top: -100px; right: -100px; }
.hero-blob-2 { width: 400px; height: 400px; background: #fed7aa; bottom: -50px; left: -100px; }
.hero-blob-3 { width: 300px; height: 300px; background: #c7d2fe; top: 40%; right: 40%; }

.hero-grid {
    display: grid;
    grid-template-columns: 1.1fr 0.9fr;
    gap: 3rem;
    align-items: center;
    position: relative;
    z-index: 2;
}
.hero-content {
    text-align: left;
}

.hero-badge{display:inline-flex;align-items:center;gap:.5rem;background:#eff6ff;border:1px solid #bfdbfe;color:#2563eb;padding:.35rem 1rem;border-radius:100px;font-size:.72rem;font-weight:700;letter-spacing:.07em;text-transform:uppercase;margin-bottom:1.5rem}
.badge-dot{width:6px;height:6px;border-radius:50%;background:#3b82f6;animation:pulse 2s infinite}
.hero-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(2.5rem,4.5vw,4rem);font-weight:800;line-height:1.15;letter-spacing:-.03em;margin-bottom:1.5rem;color:#0f172a}
.accent-hero{background:linear-gradient(135deg,#d97706,#b45309,#92400e);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
.hero-subtitle{font-size:clamp(1rem,1.5vw,1.15rem);color:#475569;max-width:540px;line-height:1.7;margin-bottom:2.5rem}
.hero-cta{display:flex;gap:1rem;margin-bottom:3.5rem;flex-wrap:wrap;}
.hero-stats{display:inline-flex;align-items:center;gap:2rem;padding:1.25rem 2rem;background:rgba(255,255,255,.8);backdrop-filter:blur(10px);border:1px solid rgba(255,255,255,.5);border-radius:20px;box-shadow:0 10px 30px rgba(0,0,0,.05);flex-wrap:wrap;}
.stat{text-align:left}
.stat-num{font-family:'Plus Jakarta Sans',sans-serif;font-size:1.8rem;font-weight:800;color:#0f172a;}
.stat-plus{font-size:1.4rem;font-weight:700;color:#2563eb;}
.stat-label{display:block;font-size:.7rem;color:#64748b;text-transform:uppercase;font-weight:600;letter-spacing:.05em;margin-top:2px;}
.stat-divider{width:1px;height:40px;background:#e2e8f0}

/* Hero Visual Mockup */
.hero-visual { position: relative; width: 100%; }
.hero-mockup { position: relative; background: #ffffff; border-radius: 24px; padding: 1.75rem; box-shadow: 0 25px 50px -12px rgba(37, 99, 235, 0.25); border: 1px solid #e2e8f0; z-index: 2; }
.mockup-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; border-bottom: 1px solid #f1f5f9; padding-bottom: 1rem; }
.mockup-user { display: flex; align-items: center; gap: 0.75rem; }
.mockup-avatar { width: 42px; height: 42px; border-radius: 50%; background: linear-gradient(135deg, #3b82f6, #2563eb); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: bold; font-size: 1.1rem; }
.mockup-greeting { font-weight: 700; color: #0f172a; font-size: 0.95rem; }
.mockup-greeting span { display: block; font-size: 0.75rem; color: #64748b; font-weight: 500; }
.mockup-score-badge { display: flex; align-items: center; gap: 0.5rem; background: #fef3c7; color: #b45309; padding: 0.4rem 0.8rem; border-radius: 20px; font-weight: 700; font-size: 0.8rem; }

.mockup-quiz-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px; padding: 1.25rem; margin-bottom: 1.25rem; }
.mockup-tag { display: inline-block; font-size: 0.65rem; font-weight: 700; color: #2563eb; background: #eff6ff; padding: 4px 10px; border-radius: 12px; margin-bottom: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; border: 1px solid #bfdbfe; }
.mockup-question { font-weight: 700; color: #1e293b; font-size: 0.95rem; margin-bottom: 1.25rem; line-height: 1.5; }
.mockup-options { display: flex; flex-direction: column; gap: 0.6rem; }
.mockup-option { display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem 0.8rem; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; font-size: 0.85rem; color: #475569; }
.mockup-option.active { border-color: #3b82f6; background: #eff6ff; color: #1d4ed8; font-weight: 600; box-shadow: 0 4px 10px rgba(37,99,235,0.05); }
.mockup-option-letter { width: 24px; height: 24px; border-radius: 6px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; font-size: 0.75rem; font-weight: 700; }
.mockup-option.active .mockup-option-letter { background: #3b82f6; color: #fff; }

.mockup-progress { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 16px; padding: 1.25rem; }
.mp-title { font-size: 0.85rem; font-weight: 700; color: #0f172a; margin-bottom: 0.75rem; display: flex; justify-content: space-between; }
.mp-bar-bg { height: 8px; background: #e2e8f0; border-radius: 4px; overflow: hidden; margin-bottom: 0.75rem; }
.mp-bar-fill { height: 100%; background: linear-gradient(90deg, #f59e0b, #f97316); border-radius: 4px; width: 68%; }

/* Floating Elements */
.float-el { position: absolute; z-index: 3; background: #fff; padding: 0.75rem 1rem; border-radius: 16px; box-shadow: 0 15px 35px rgba(0,0,0,0.1); border: 1px solid rgba(255,255,255,0.8); display: flex; align-items: center; gap: 0.75rem; font-size: 0.85rem; font-weight: 700; color: #0f172a; animation: floatY 4s ease-in-out infinite; }
.fe-icon { width: 32px; height: 32px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 0.9rem; }
.float-1 { top: -20px; right: -30px; animation-delay: 0.5s; }
.float-1 .fe-icon { background: #dcfce7; color: #16a34a; }
.float-2 { bottom: 40px; left: -40px; animation-delay: 1.5s; }
.float-2 .fe-icon { background: #fef08a; color: #ca8a04; }

@media (max-width: 992px) {
    .hero-grid { grid-template-columns: 1fr; text-align: center; }
    .hero-content { align-items: center; display: flex; flex-direction: column; text-align: center; }
    .hero-stats { justify-content: center; }
    .hero-visual { max-width: 500px; margin: 0 auto; margin-top: 2rem; }
    .float-1 { right: 10px; }
    .float-2 { left: 10px; }
}

.text-center{text-align:center;}
.text-left{text-align:left;}
</style>
</head>
<body>
<div id="page-loader"><div class="loader-boxes"><div class="box"></div><div class="box"></div><div class="box"></div><div class="box"></div><div class="box"></div></div></div>
<div class="announce-bar"><span data-key="announce-text">&#127891; New: Semester 1 Complete Question Bank now live!</span><a href="login.php" data-key="announce-link">Start practising <i class="fa-solid fa-arrow-right"></i></a></div>
<header class="navbar-wrapper" id="navbar">
  <nav class="navbar">
    <a href="#" class="logo"><div class="logo-mark"></div><span class="logo-text">PAMind</span></a>
    <ul class="nav-links">
      <li><a href="#features" class="nav-link" data-key="nav-features">Features</a></li>
      <li><a href="#mission" class="nav-link" data-key="nav-about">About</a></li>
    </ul>
    <div class="nav-actions">
      <a href="login.php" class="btn-nav-ghost" data-key="nav-signin">Log Masuk</a>
      <button id="lang-toggle"><span class="lang-flag">&#127474;&#127486;</span><span class="lang-label">BM</span></button>
      <a href="login.php" class="btn-primary" data-key="nav-getstarted">Get Started</a>
      <button class="hamburger" id="hamburger"><span></span><span></span><span></span></button>
    </div>
  </nav>
</header>
<div class="mobile-nav" id="mobile-nav">
  <button class="mobile-nav-close" id="mobile-close"><i class="fa-solid fa-xmark"></i></button>
  <ul>
    <li><a href="#features" data-key="mnav-features">Features</a></li>
    <li><a href="#mission" data-key="mnav-about">About</a></li>
    <li><a href="login.php" class="btn-primary" style="display:inline-block;margin-top:1rem;" data-key="mnav-signin">Log Masuk</a></li>
  </ul>
</div>
<div class="overlay" id="overlay"></div>

<section class="hero-section" id="hero">
  <div class="hero-bg-blobs">
      <div class="hero-blob hero-blob-1"></div>
      <div class="hero-blob hero-blob-2"></div>
      <div class="hero-blob hero-blob-3"></div>
  </div>
  <div class="container hero-grid">
    <div class="hero-content">
      <div class="hero-badge animate-fade-up delay-1" data-key="hero-badge" style="margin-bottom:1.5rem;"><span class="badge-dot"></span>Malaysia's #1 STPM Pengajian Am Platform</div>
      <h1 class="hero-title animate-fade-up delay-2" data-key="hero-title">Master Pengajian Am<br><span class="accent-hero">The Smart Way.</span></h1>
      <p class="hero-subtitle animate-fade-up delay-3" data-key="hero-subtitle">Practice with real STPM-style questions, interactive learning games, and track your progress in one smart platform.</p>
      <div class="hero-cta animate-fade-up delay-4">
        <a href="login.php" class="btn-hero-primary btn-large" data-key="hero-cta-primary">Start Now</a>
      </div>
      <div class="hero-stats animate-fade-up delay-5">
        <div class="stat"><span class="stat-num" data-target="500">0</span><span class="stat-plus">+</span><span class="stat-label" data-key="stat-questions">Soalan-soalan</span></div>
        <div class="stat-divider" style="width:1px;height:40px;background:#e2e8f0"></div>
        <div class="stat"><span class="stat-num" data-target="18">0</span><span class="stat-label" data-key="stat-chapters">Total Chapters</span></div>
        <div class="stat-divider" style="width:1px;height:40px;background:#e2e8f0"></div>
        <div class="stat"><span class="stat-num" data-target="3">0</span><span class="stat-label" data-key="stat-games">Game Modes</span></div>
      </div>
    </div>
    
    <div class="hero-visual animate-fade-up delay-4">
        <div class="float-el float-1">
            <div class="fe-icon"><i class="fa-solid fa-check"></i></div>
            Correct! +10 pts
        </div>
        <div class="float-el float-2">
            <div class="fe-icon"><i class="fa-solid fa-fire"></i></div>
            7 Day Streak
        </div>
        
        <div class="hero-mockup">
            <div class="mockup-header">
                <div class="mockup-user">
                    <div class="mockup-avatar"><i class="fa-solid fa-user"></i></div>
                    <div class="mockup-greeting">Welcome back, Student!<span>Ready to practice?</span></div>
                </div>
                <div class="mockup-score-badge"><i class="fa-solid fa-star"></i> 2,450 pts</div>
            </div>
            
            <div class="mockup-quiz-card">
                <div class="mockup-tag">Topik 4: Perlembagaan</div>
                <div class="mockup-question">Yang manakah bidang kuasa Mahkamah Persekutuan?</div>
                <div class="mockup-options">
                    <div class="mockup-option"><div class="mockup-option-letter">A</div>Membicarakan kes-kes rayuan</div>
                    <div class="mockup-option active"><div class="mockup-option-letter">B</div>Menentukan pertikaian antara Kerajaan Negeri<i class="fa-solid fa-circle-check" style="margin-left:auto;color:#3b82f6;"></i></div>
                    <div class="mockup-option"><div class="mockup-option-letter">C</div>Mengampunkan pesalah</div>
                </div>
            </div>
            
            <div class="mockup-progress">
                <div class="mp-title"><span>Chapter Progress</span><span>68%</span></div>
                <div class="mp-bar-bg"><div class="mp-bar-fill"></div></div>
                <div style="display:flex; justify-content:space-between; font-size:0.7rem; color:#64748b;">
                    <span>42/60 Questions Completed</span>
                    <span style="color:#10b981; font-weight:600;"><i class="fa-solid fa-arrow-trend-up"></i> On Track</span>
                </div>
            </div>
        </div>
    </div>
  </div>
</section>

<style>
.in-action { padding: 4rem 0; background: #0f172a; color: #fff; overflow: hidden; position: relative; border-top: 1px solid rgba(59,130,246,0.18); }
.in-action::before { content:""; position:absolute; inset:0; background: radial-gradient(ellipse 60% 60% at 50% 0%, rgba(37,99,235,0.06) 0%, transparent 60%); pointer-events: none; }
.in-action .section-title { color: #fff; }
.in-action .section-desc { color: #94a3b8; }
.action-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1.5rem; margin-top: 4rem; position: relative; z-index: 1; }
.action-card { background: #111827; border: 1px solid rgba(59,130,246,0.18); border-radius: 20px; padding: 2.5rem; transition: background 0.3s, border-color 0.3s; text-align: left; box-shadow: 0 10px 30px rgba(0,0,0,0.2); }
.action-card:hover { background: #1e293b; border-color: #2563eb; }
.ac-header { display: flex; align-items: center; gap: 1.25rem; margin-bottom: 1.25rem; }
.ac-icon { width: 48px; height: 48px; border-radius: 12px; background: rgba(37,99,235,0.06); color: #60a5fa; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; border: 1px solid rgba(37,99,235,0.3); }
.ac-title { font-family: 'Plus Jakarta Sans', sans-serif; font-size: 1.2rem; font-weight: 700; color: #f1f5f9; letter-spacing: -0.01em; }
.ac-desc { color: #94a3b8; font-size: 0.95rem; line-height: 1.7; }
@media (max-width: 768px) { .action-grid { grid-template-columns: 1fr; } .hiw-grid { grid-template-columns: 1fr; } }
</style>
<section class="in-action" id="in-action">
    <div class="container text-center">
        <div class="section-label-dark animate-on-scroll" data-key="in-action-label">Platform Preview</div>
        <h2 class="section-title animate-on-scroll" style="text-align:center;" data-key="in-action-title">See PAMind in Action</h2>
        <p class="section-desc animate-on-scroll" style="margin: 0 auto 3rem auto; text-align:center; max-width: 600px;" data-key="in-action-desc">Everything you need in one unified, student-friendly platform.</p>
        <div class="action-grid text-left">
            <div class="action-card animate-on-scroll delay-1">
                <div class="ac-header">
                    <div class="ac-icon"><i class="fa-solid fa-gauge-high"></i></div>
                    <div class="ac-title" data-key="in-action-1-title">Dashboard Preview</div>
                </div>
                <div class="ac-desc" data-key="in-action-1-desc">A centralized hub showing your daily streak, recent quiz scores, and overall progress at a glance. Always know exactly where you stand.</div>
            </div>
            <div class="action-card animate-on-scroll delay-2">
                <div class="ac-header">
                    <div class="ac-icon"><i class="fa-solid fa-list-check"></i></div>
                    <div class="ac-title" data-key="in-action-2-title">Quiz Interface</div>
                </div>
                <div class="ac-desc" data-key="in-action-2-desc">Clean, distraction-free testing environment simulating real exam conditions. Get immediate feedback and detailed explanations for every answer.</div>
            </div>
            <div class="action-card animate-on-scroll delay-3">
                <div class="ac-header">
                    <div class="ac-icon"><i class="fa-solid fa-chart-column"></i></div>
                    <div class="ac-title" data-key="in-action-3-title">Progress Tracking</div>
                </div>
                <div class="ac-desc" data-key="in-action-3-desc">Visual analytics breaking down your performance by chapter and topic. Easily identify your weak spots to focus your revision effectively.</div>
            </div>
            <div class="action-card animate-on-scroll delay-4">
                <div class="ac-header">
                    <div class="ac-icon"><i class="fa-solid fa-comments"></i></div>
                    <div class="ac-title" data-key="in-action-4-title">Discussion Forum</div>
                </div>
                <div class="ac-desc" data-key="in-action-4-desc">Connect with peers and instructors. Ask questions about difficult topics, share study notes, and learn collaboratively in a supportive community.</div>
            </div>
        </div>
    </div>
</section>
<style>

/* AHA */
.aha-section{position:relative;padding:4rem 0;background:#020617;overflow:hidden;border-top: 1px solid rgba(59,130,246,0.18);}
.aha-bg{position:absolute;inset:0;background:radial-gradient(ellipse 55% 60% at 15% 55%,rgba(37,99,235,.06) 0%,transparent 60%),radial-gradient(ellipse 50% 50% at 85% 45%,rgba(245,158,11,.04) 0%,transparent 60%);pointer-events:none}
.aha-grid{display:grid;grid-template-columns:1fr 1fr;gap:4.5rem;align-items:center;position:relative;z-index:1}
.aha-grid-reverse{direction:rtl}.aha-grid-reverse>*{direction:ltr}
.aha-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(1.8rem,3.5vw,2.6rem);font-weight:800;line-height:1.2;letter-spacing:-.025em;color:#f1f5f9;margin-bottom:1.75rem}
.aha-title em{font-style:italic;color:#60a5fa}.aha-title strong{color:#fff}
.aha-checklist{display:flex;flex-direction:column;gap:1rem}
.aha-checklist li{display:flex;align-items:flex-start;gap:.9rem;font-size:.95rem;color:#64748b;line-height:1.65}
.aha-checklist li strong{color:#cbd5e1}
.check-icon{width:22px;height:22px;background:rgba(37,99,235,.15);border:1px solid rgba(59,130,246,0.18);border-radius:50%;display:flex;align-items:center;justify-content:center;color:#60a5fa;font-size:.65rem;flex-shrink:0;margin-top:2px}
.aha-image-wrap{position:relative}
.aha-float-badge{position:absolute;background:#fff;color:#0f172a;font-size:.8rem;font-weight:700;padding:.5rem 1rem;border-radius:100px;box-shadow:0 4px 20px rgba(0,0,0,.25);display:flex;align-items:center;gap:.5rem;white-space:nowrap;animation:floatY 3.5s ease-in-out infinite}
.aha-badge-1{bottom:-18px;left:-18px}.aha-badge-1 i{color:#f59e0b}
.aha-badge-2{top:-18px;right:-18px;animation-delay:1.2s}.aha-badge-2 i{color:#ef4444}

/* Mock dashboard */
.mock-dashboard{padding:.5rem}
.mock-dash-header{display:flex;align-items:center;gap:5px;margin-bottom:1.25rem;padding-bottom:.75rem;border-bottom:1px solid rgba(255,255,255,.07)}
.mock-dot{width:10px;height:10px;border-radius:50%}
.mock-progress-list{display:flex;flex-direction:column;gap:.9rem;margin-bottom:1.25rem}
.mock-prog-item{display:grid;grid-template-columns:90px 1fr 36px;align-items:center;gap:.75rem;font-size:.78rem;color:#64748b}
.mock-prog-bar{height:6px;background:#1e293b;border-radius:3px;overflow:hidden}
.mock-prog-bar div{height:100%;border-radius:3px}
.mock-pct{font-size:.75rem;font-weight:700;color:#cbd5e1;text-align:right}
.mock-summary{display:flex;gap:1.25rem;padding-top:.75rem;border-top:1px solid rgba(255,255,255,.07)}
.mock-sum-item{display:flex;align-items:center;gap:.4rem;font-size:.8rem;color:#64748b}
.aha-image-card{border-radius:20px;overflow:hidden;box-shadow:0 20px 50px rgba(0,0,0,.3);border:1px solid rgba(59,130,246,0.18);background:#111827}
.aha-card-alt{padding:1.5rem}

/* FEATURES */
.features-section{padding:4rem 0;background:#f8fafc;border-top:1px solid #e2e8f0;border-bottom:1px solid #e2e8f0}
.features-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}
.feature-card{position:relative;background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:2rem;overflow:hidden;transition:.2s;box-shadow:0 4px 15px rgba(0,0,0,.02)}
.feature-card:hover{transform:translateY(-3px);box-shadow:0 4px 14px rgba(0,0,0,.09)}
.feature-card:hover .feature-card-glow{opacity:1}
.feature-card-icon{width:44px;height:44px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;margin-bottom:1.25rem;border:1px solid transparent}
.feature-card h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:700;margin-bottom:.6rem;color:#0f172a}
.feature-card p{color:#64748b;font-size:.875rem;line-height:1.7}
.feature-card-glow{position:absolute;bottom:-30px;left:50%;transform:translateX(-50%);width:160px;height:160px;background:radial-gradient(circle,rgba(37,99,235,.05) 0%,transparent 70%);border-radius:50%;opacity:0;transition:opacity .4s;pointer-events:none}

/* THINKING SECTION */
.thinking-section{padding:4rem 0;background:#f8f9fa;border-top:1px solid #e2e8f0;overflow:hidden}
.thinking-inner{display:grid;grid-template-columns:1fr auto;gap:3rem;align-items:center}
.thinking-text h2{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(1.4rem,2.5vw,2rem);font-weight:800;letter-spacing:-.025em;color:#0f172a;margin-bottom:.75rem;line-height:1.25}
.thinking-text p{color:#64748b;font-size:.95rem;line-height:1.8;max-width:440px}
.thinking-img-wrap{position:relative;width:260px;flex-shrink:0}
.thinking-img{width:100%;height:auto;display:block;filter:drop-shadow(0 8px 24px rgba(37,99,235,.18));animation:floatY 4s ease-in-out infinite}
.float-icons{position:absolute;inset:0;pointer-events:none}
.float-icon{position:absolute;width:32px;height:32px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.9rem;font-weight:700;box-shadow:0 4px 14px rgba(0,0,0,.09)}
@keyframes bookBounce{0%,100%{transform:translateY(0) rotate(-3deg)}25%{transform:translateY(-14px) rotate(3deg)}50%{transform:translateY(-20px) rotate(-2deg)}75%{transform:translateY(-10px) rotate(2deg)}}
.fi-book{top:-10px;right:10px;background:#eff6ff;color:#2563eb;animation:bookBounce 2.4s ease-in-out infinite}
.fi-star{bottom:0;left:0;background:#fef3c7;color:#b45309;animation:bookBounce 2.4s ease-in-out .6s infinite}
.fi-brain{top:40%;right:-20px;background:#f5f3ff;color:#7c3aed;animation:bookBounce 2.8s ease-in-out .3s infinite}

/* MISSION */
.mission-section{padding:4rem 0;background:#fff;border-top:1px solid #e2e8f0}
.mission-grid{display:grid;grid-template-columns:1fr 1fr;gap:4rem;align-items:start}
.mission-desc{color:#64748b;font-size:.95rem;line-height:1.8;margin-bottom:1.25rem}
.volunteer-card{background:#fff;border:1.5px solid #e2e8f0;border-radius:20px;padding:2rem;box-shadow:0 1px 3px rgba(0,0,0,.05);transition:.2s}
.volunteer-card:hover{box-shadow:0 4px 14px rgba(0,0,0,.09);border-color:rgba(37,99,235,.25)}
.volunteer-header{display:flex;align-items:center;gap:.75rem;margin-bottom:1.75rem;padding-bottom:1.25rem;border-bottom:1px solid #f1f5f9;color:#2563eb}
.volunteer-header h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;font-weight:700;color:#0f172a}
.volunteer-items{display:flex;flex-direction:column;gap:1.5rem}
.volunteer-item{display:flex;gap:1rem;align-items:flex-start}
.vi-icon{width:36px;height:36px;border-radius:8px;background:#eff6ff;border:1px solid rgba(37,99,235,.15);display:flex;align-items:center;justify-content:center;color:#2563eb;font-size:.9rem;flex-shrink:0;margin-top:2px}
.volunteer-item h4{font-size:.88rem;font-weight:700;color:#0f172a;margin-bottom:.3rem}
.volunteer-item p{font-size:.83rem;color:#64748b;line-height:1.65}

/* CTA BAND */
.cta-band{background:#020617;padding:4rem 0;position:relative;overflow:hidden;border-top: 1px solid rgba(59,130,246,0.18);}
.cta-band::before{content:'';position:absolute;inset:0;background:radial-gradient(ellipse 70% 80% at 80% 50%,rgba(245,158,11,.05) 0%,transparent 60%);pointer-events:none}
.cta-band-inner{display:flex;align-items:center;justify-content:space-between;gap:2.5rem;flex-wrap:wrap;position:relative;z-index:1}
.cta-band-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:clamp(1.5rem,3vw,2.2rem);font-weight:800;color:#fff;margin-bottom:.5rem;letter-spacing:-.025em}
.cta-band-sub{color:rgba(255,255,255,.7);font-size:.95rem}
.cta-band-actions{display:flex;gap:.75rem;flex-wrap:wrap;flex-shrink:0}

/* FOOTER */
.site-footer{background:#0f172a;border-top:1px solid rgba(59,130,246,0.18);padding:4.5rem 0 2rem}
.footer-top{display:flex;justify-content:space-between;gap:3rem;margin-bottom:3rem;flex-wrap:wrap}
.footer-brand{max-width:240px}
.footer-logo{display:flex;align-items:center;gap:.5rem;margin-bottom:1rem;color:#f1f5f9;font-size:1rem;font-weight:700}
.footer-brand>p{color:#94a3b8;font-size:.85rem;line-height:1.75}
.footer-tagline{display:inline-block;margin-top:.75rem;font-size:.75rem;color:#60a5fa;background:rgba(37,99,235,.15);border:1px solid rgba(37,99,235,.25);padding:3px 10px;border-radius:20px}
.footer-cols{display:flex;gap:3rem;flex-wrap:wrap}
.footer-col h4{font-size:.72rem;font-weight:800;text-transform:uppercase;letter-spacing:.12em;color:#94a3b8;margin-bottom:1.1rem}
.footer-col ul{display:flex;flex-direction:column;gap:.55rem}
.footer-col a{font-size:.85rem;color:#94a3b8;transition:.2s}
.footer-col a:hover{color:#93c5fd}
.footer-bottom{border-top:1px solid #334155;padding-top:1.5rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.75rem}
.footer-bottom p{font-size:.85rem;color:#94a3b8}

/* RESPONSIVE */
@media(max-width:1024px){.topics-grid{grid-template-columns:repeat(2,1fr)}.aha-grid{grid-template-columns:1fr;gap:2.5rem}.aha-grid-reverse{direction:ltr}.thinking-inner{grid-template-columns:1fr}.thinking-img-wrap{width:200px;margin:0 auto}.hero-banner-img{height:min(380px,50vw)}}
@media(max-width:768px){.announce-bar{padding:8px 1rem;font-size:.75rem;flex-direction:column;gap:.3rem}.navbar-wrapper{top:0}.nav-links,.btn-nav-ghost{display:none}.hamburger{display:flex}.hero-section{padding:8rem 0 5rem}.features-grid{grid-template-columns:1fr}.topics-grid{grid-template-columns:1fr 1fr}.mission-grid{grid-template-columns:1fr}.cta-band-inner{flex-direction:column;text-align:center}.footer-top{flex-direction:column}.footer-cols{gap:2rem}.hero-stats{flex-direction:column;gap:1rem;align-items:flex-start}.stat-divider{width:60px;height:1px}.hero-banner-img{display:none}}
@media(max-width:480px){.topics-grid{grid-template-columns:1fr}.hero-cta{flex-direction:column}.container{padding:0 1.25rem}}
</style>

<!-- FEATURES -->
<section class="features-section" id="features">
<div class="container" style="text-align:center;">
<div class="section-label animate-on-scroll" data-key="feat-label">Why PAMind</div>
<h2 class="section-title animate-on-scroll" data-key="feat-title">Everything You Need to Ace PA</h2>
<p class="section-desc animate-on-scroll" style="margin-left:auto;margin-right:auto;text-align:center;" data-key="feat-desc">One platform. All the tools to go from confused to confident in Pengajian Am.</p>
<div class="features-grid">
<div class="feature-card animate-on-scroll">
<div class="feature-card-icon" style="background:#eff6ff;color:#2563eb;border-color:rgba(37,99,235,.2);"><i class="fa-solid fa-file-circle-question"></i></div>
<h3 data-key="feat1-title">500+ Exam Questions</h3>
<p data-key="feat1-desc">Real STPM past-year MCQs mapped to every chapter of the PA syllabus, with step-by-step explanations for every answer.</p>
<div class="feature-card-glow"></div>
</div>
<div class="feature-card animate-on-scroll">
<div class="feature-card-icon" style="background:#fef3c7;color:#b45309;border-color:rgba(180,83,9,.2);"><i class="fa-solid fa-gamepad"></i></div>
<h3 data-key="feat2-title">Interactive Learning Games</h3>
<p data-key="feat2-desc">Dewan Rakyat: Bantah!, Flashcards, and True/False Speed Quizzes make revision fun and memorable.</p>
<div class="feature-card-glow" style="background:radial-gradient(circle,rgba(245,158,11,.09) 0%,transparent 70%);"></div>
</div>
<div class="feature-card animate-on-scroll">
<div class="feature-card-icon" style="background:#f0fdf4;color:#059669;border-color:rgba(5,150,105,.2);"><i class="fa-solid fa-chart-line"></i></div>
<h3 data-key="feat3-title">Track Every Mark</h3>
<p data-key="feat3-desc">Detailed progress dashboard per chapter. See your strengths, flag weak spots, and track score history over time.</p>
<div class="feature-card-glow" style="background:radial-gradient(circle,rgba(5,150,105,.09) 0%,transparent 70%);"></div>
</div>
</div>
</div>
</section>

<!-- MISSION -->
<section class="mission-section" id="mission">
<div class="container">
<div class="mission-grid">
<div class="animate-on-scroll">
<div class="section-label" data-key="mission-label">Our Mission</div>
<h2 class="section-title" data-key="mission-title">Because every student deserves a fair chance.</h2>
<p class="mission-desc" data-key="mission-desc1">PAMind was built by a teacher who wanted every Form 6 student &mdash; regardless of school or background &mdash; to have access to the best Pengajian Am study tools.</p>
<p class="mission-desc" data-key="mission-desc2">No hidden fees. No paywalls on core content. Just a clean, focused platform that puts learning first.</p>

</div>
<div class="animate-on-scroll">
<div class="volunteer-card">
<div class="volunteer-header"><i class="fa-solid fa-box-open fa-lg"></i><h3 data-key="inside-title">What&rsquo;s Inside PAMind</h3></div>
<div class="volunteer-items">
<div class="volunteer-item"><div class="vi-icon"><i class="fa-solid fa-file-circle-question"></i></div><div><h4 data-key="inside1-title">Question Bank</h4><p data-key="inside1-desc">500+ STPM Pengajian Am MCQs with full explanations, organised by Semester and Chapter.</p></div></div>
<div class="volunteer-item"><div class="vi-icon"><i class="fa-solid fa-comments"></i></div><div><h4 data-key="inside2-title">Discussion Forum</h4><p data-key="inside2-desc">Ask questions, share notes, and discuss topics with fellow Form 6 students in a moderated forum.</p></div></div>
<div class="volunteer-item"><div class="vi-icon"><i class="fa-solid fa-chalkboard-teacher"></i></div><div><h4 data-key="inside3-title">Instructor Lessons</h4><p data-key="inside3-desc">Video lessons and PDF notes uploaded by verified PA instructors, mapped to your syllabus.</p></div></div>
</div>
</div>
</div>
</div>
</div>
</section>

<!-- CTA BAND -->
<section class="cta-band">
<div class="container">
<div class="cta-band-inner">
<div>
<div class="section-label-dark" style="margin-bottom:.75rem;" data-key="cta-label">No Credit Card. Always.</div>
<h2 class="cta-band-title" data-key="cta-title">Ready to ace Pengajian Am?</h2>
<p class="cta-band-sub" data-key="cta-sub">Join thousands of Form 6 students mastering PA the smart way.</p>
</div>
<div class="cta-band-actions">
  <a href="login.php" class="btn-hero-primary btn-large" data-key="cta-primary">Register Now</a>
</div>
</div>
</div>
</section>

<!-- FOOTER -->
<footer class="site-footer">
<div class="container">
<div class="footer-top">
<div class="footer-brand animate-on-scroll">
<div class="footer-logo"><div class="logo-mark" style="width:26px;height:26px;"></div>PAMind</div>
<p data-key="footer-desc">Malaysia&rsquo;s STPM Pengajian Am study platform. 500+ questions, interactive games, and progress tracking.</p>
<span class="footer-tagline" data-key="footer-tagline">Always available.</span>
</div>
<div class="footer-cols">
<div class="footer-col animate-on-scroll"><h4 data-key="footer-platform">Platform</h4><ul><li><a href="login.php" data-key="footer-qbank">Question Bank</a></li><li><a href="login.php" data-key="footer-games">Learning Games</a></li><li><a href="login.php" data-key="footer-progress">Progress Dashboard</a></li><li><a href="login.php" data-key="footer-forum">Discussion Forum</a></li></ul></div>
<div class="footer-col animate-on-scroll"><h4 data-key="footer-syllabus">Syllabus</h4><ul><li><a href="login.php">Semester 1</a></li><li><a href="login.php" data-key="footer-sem2">Semester 2 (Soon)</a></li><li><a href="login.php" data-key="footer-sem3">Semester 3 (Soon)</a></li></ul></div>
<div class="footer-col animate-on-scroll"><h4 data-key="footer-account">Account</h4><ul><li><a href="login.php" data-key="footer-signin">Log Masuk</a></li><li><a href="login.php" data-key="footer-getstarted">Get Started</a></li></ul></div>
</div>
</div>
<div class="footer-bottom"><p>&copy; <?php echo date("Y"); ?> PAMind. <span data-key="footer-copy">Dibuat dengan <i class="fa-solid fa-heart" style="color:#ef4444;"></i> untuk pelajar Malaysia.</span></p><p style="font-size:.8rem;color:#64748b;">Pengajian Am &middot; STPM &middot; Perlembagaan Malaysia</p></div>
</div>
</footer>

<script>
const MIN_SHOW=1800,t0=Date.now();
window.addEventListener('load',()=>{
  const rem=Math.max(0,MIN_SHOW-(Date.now()-t0));
  setTimeout(()=>document.getElementById('page-loader').classList.add('hidden'),rem);
});

// Navbar scroll
const nav=document.getElementById('navbar');
window.addEventListener('scroll',()=>{nav.classList.toggle('scrolled',window.scrollY>10);},{ passive:true });

// Mobile nav
const ham=document.getElementById('hamburger'),mNav=document.getElementById('mobile-nav'),ov=document.getElementById('overlay');
ham.addEventListener('click',()=>{mNav.classList.add('open');ov.classList.add('active');document.body.style.overflow='hidden';});
[document.getElementById('mobile-close'),ov].forEach(el=>el.addEventListener('click',()=>{mNav.classList.remove('open');ov.classList.remove('active');document.body.style.overflow='';}));
mNav.querySelectorAll('a').forEach(a=>a.addEventListener('click',()=>{mNav.classList.remove('open');ov.classList.remove('active');document.body.style.overflow='';}));

// IntersectionObserver scroll animations
const io=new IntersectionObserver((entries)=>{entries.forEach(e=>{if(e.isIntersecting){e.target.classList.add('visible');io.unobserve(e.target);}});},{threshold:.12});
document.querySelectorAll('.animate-on-scroll').forEach(el=>io.observe(el));

// Count-up animation
function countUp(el,target,dur=2000){let start=null;const step=ts=>{if(!start)start=ts;const p=Math.min((ts-start)/dur,1);el.textContent=Math.floor(p*target);if(p<1)requestAnimationFrame(step);};requestAnimationFrame(step);}
const statsIO=new IntersectionObserver((entries)=>{entries.forEach(e=>{if(e.isIntersecting){document.querySelectorAll('.stat-num').forEach(el=>countUp(el,+el.dataset.target));statsIO.disconnect();}});},{threshold:.5});
const statsRow=document.querySelector('.hero-stats');if(statsRow)statsIO.observe(statsRow);

</script>
<script src="lang.js?v=2"></script>
</body>
</html>
