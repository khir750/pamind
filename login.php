<?php
session_start();

// Redirect already logged in users
if (isset($_SESSION['role'])) {
    $role = $_SESSION['role'];
    header("Location: $role/dashboard.php");
    exit;
}

$error     = htmlspecialchars($_GET['error'] ?? '');
$activeTab = htmlspecialchars($_GET['role'] ?? 'student');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>PAMind – Log Masuk</title>
<meta name="description" content="Log masuk ke PAMind sebagai pelajar, pengajar, atau pentadbir." />
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

  :root {
    --bg:        #f0f4f8;
    --card:      #ffffff;
    --border:    #e2e8f0;
    --border-s:  #edf2f7;
    --text-1:    #1a202c;
    --text-2:    #718096;
    --text-3:    #a0aec0;
    --accent-s:  #2f855a;   /* student   - green */
    --accent-i:  #2b6cb0;   /* instructor - blue */
    --accent-a:  #6b46c1;   /* admin     - purple */
    --radius:    10px;
    --trans:     .2s ease;
    --shadow:    0 1px 3px rgba(0,0,0,.08), 0 1px 2px rgba(0,0,0,.04);
    --shadow-md: 0 4px 16px rgba(0,0,0,.1);
  }

  body {
    font-family: 'Inter', sans-serif;
    min-height: 100vh;
    background: var(--bg);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px 16px;
  }

  .login-wrapper {
    width: 100%;
    max-width: 440px;
  }

  /* Brand */
  .brand {
    text-align: center;
    margin-bottom: 28px;
  }
  .brand-icon {
    width: 54px; height: 54px;
    background: linear-gradient(135deg, #553c9a, #6b46c1);
    border-radius: 14px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    color: #fff;
    margin-bottom: 14px;
    box-shadow: 0 4px 12px rgba(107,70,193,.25);
  }
  .brand h1 { font-size: 24px; font-weight: 800; color: var(--text-1); }
  .brand p  { font-size: 13.5px; color: var(--text-2); margin-top: 5px; }

  /* Card */
  .card {
    background: var(--card);
    border: 1px solid var(--border);
    border-radius: 14px;
    padding: 32px;
    box-shadow: var(--shadow-md);
  }

  /* Tabs */
  .tabs {
    display: flex;
    gap: 4px;
    background: var(--bg);
    border: 1px solid var(--border);
    border-radius: 9px;
    padding: 4px;
    margin-bottom: 28px;
  }
  .tab-btn {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 9px 6px;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: var(--text-2);
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: var(--trans);
  }
  .tab-btn:hover { background: #fff; color: var(--text-1); }

  .tab-btn.active-student {
    background: #fff;
    color: var(--accent-s);
    box-shadow: var(--shadow);
  }
  .tab-btn.active-instructor {
    background: #fff;
    color: var(--accent-i);
    box-shadow: var(--shadow);
  }
  .tab-btn.active-admin {
    background: #fff;
    color: var(--accent-a);
    box-shadow: var(--shadow);
  }

  /* Forms */
  .form-panel { display: none; }
  .form-panel.active { display: block; animation: fadeUp .2s ease; }

  @keyframes fadeUp {
    from { opacity: 0; transform: translateY(6px); }
    to   { opacity: 1; transform: translateY(0); }
  }

  .form-title    { font-size: 17px; font-weight: 700; color: var(--text-1); margin-bottom: 4px; }
  .form-subtitle { font-size: 13px; color: var(--text-2); margin-bottom: 22px; }

  .field { margin-bottom: 16px; }
  .field label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: var(--text-1);
    margin-bottom: 7px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }
  .input-wrap { position: relative; }
  .input-icon {
    position: absolute;
    left: 12px; top: 50%;
    transform: translateY(-50%);
    color: var(--text-3);
    font-size: 13px;
    pointer-events: none;
    transition: var(--trans);
  }
  .field input {
    width: 100%;
    padding: 11px 12px 11px 38px;
    background: #fff;
    border: 1.5px solid var(--border);
    border-radius: 8px;
    color: var(--text-1);
    font-family: inherit;
    font-size: 14px;
    outline: none;
    transition: var(--trans);
  }
  .field input::placeholder { color: var(--text-3); }

  /* Per-role focus */
  #student-panel .field input:focus    { border-color: var(--accent-s); box-shadow: 0 0 0 3px rgba(47,133,90,.1); }
  #instructor-panel .field input:focus { border-color: var(--accent-i); box-shadow: 0 0 0 3px rgba(43,108,176,.1); }
  #admin-panel .field input:focus      { border-color: var(--accent-a); box-shadow: 0 0 0 3px rgba(107,70,193,.1); }

  .input-icon-right {
    position: absolute;
    right: 12px; top: 50%;
    transform: translateY(-50%);
    color: var(--text-3);
    font-size: 13px;
    cursor: pointer;
    transition: var(--trans);
  }
  .input-icon-right:hover { color: var(--text-2); }

  .forgot {
    text-align: right;
    margin-top: -8px;
    margin-bottom: 16px;
  }
  .forgot a {
    font-size: 12px;
    color: var(--text-2);
    text-decoration: none;
    transition: var(--trans);
  }
  .forgot a:hover { color: var(--text-1); }

  /* Buttons */
  .btn-submit {
    width: 100%;
    padding: 12px;
    border: none;
    border-radius: 8px;
    font-family: inherit;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    transition: var(--trans);
    margin-top: 4px;
    color: #fff;
  }
  #student-panel    .btn-submit { background: var(--accent-s); }
  #instructor-panel .btn-submit { background: var(--accent-i); }
  #admin-panel      .btn-submit { background: var(--accent-a); }
  .btn-submit:hover { opacity: .88; }
  .btn-submit:active { transform: scale(.98); }

  /* Error */
  .alert-error {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #fff5f5;
    border: 1px solid #fed7d7;
    border-radius: 8px;
    padding: 11px 14px;
    margin-bottom: 18px;
    color: #c53030;
    font-size: 13.5px;
  }

  /* Role badge */
  .role-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    padding: 3px 9px;
    border-radius: 12px;
    margin-bottom: 10px;
  }
  .role-badge.student    { background: #eff6ff; color: var(--accent-s); border: 1px solid #bfdbfe; }
  .role-badge.instructor { background: #ebf8ff; color: var(--accent-i); border: 1px solid #bee3f8; }
  .role-badge.admin      { background: #faf5ff; color: var(--accent-a); border: 1px solid #e9d8fd; }

  /* Divider */
  .login-footer {
    text-align: center;
    margin-top: 20px;
    font-size: 12px;
    color: var(--text-3);
  }

  @media (max-width: 480px) {
    .card { padding: 24px 18px; }
    .tab-btn span.tab-lbl { display: none; }
  }
</style>
</head>
<body>

<div class="login-wrapper">
  <!-- Brand -->
  <div class="brand">
    <div class="brand-icon"><i class="fas fa-graduation-cap"></i></div>
    <h1>PAMind</h1>
    <p>Sistem pengurusan e-pembelajaran semua-dalam-satu anda</p>
  </div>

  <!-- Card -->
  <div class="card">
    <?php if ($error): ?>
    <div class="alert-error">
      <i class="fas fa-circle-exclamation"></i>
      <?= $error ?>
    </div>
    <?php endif; ?>

    <!-- Tabs -->
    <div class="tabs" role="tablist">
      <button id="tab-student"
              class="tab-btn <?= $activeTab === 'student' ? 'active-student' : '' ?>"
              onclick="switchTab('student')" role="tab">
        <i class="fas fa-user-graduate"></i>
        <span class="tab-lbl">Pelajar</span>
      </button>
      <button id="tab-instructor"
              class="tab-btn <?= $activeTab === 'instructor' ? 'active-instructor' : '' ?>"
              onclick="switchTab('instructor')" role="tab">
        <i class="fas fa-chalkboard-teacher"></i>
        <span class="tab-lbl">Pengajar</span>
      </button>
      <button id="tab-admin"
              class="tab-btn <?= $activeTab === 'admin' ? 'active-admin' : '' ?>"
              onclick="switchTab('admin')" role="tab">
        <i class="fas fa-shield-halved"></i>
        <span class="tab-lbl">Pentadbir</span>
      </button>
    </div>

    <!-- Student Form -->
    <div id="student-panel" class="form-panel <?= $activeTab === 'student' ? 'active' : '' ?>">
      <div class="role-badge student"><i class="fas fa-user-graduate"></i> Pelajar</div>
      <div class="form-title">Selamat kembali!</div>
      <div class="form-subtitle">Log masuk untuk mengakses kursus dan kemajuan anda.</div>
      <form method="POST" action="auth/login_process.php" autocomplete="off">
        <input type="hidden" name="role" value="student"/>
        <div class="field">
          <label for="s-email">Alamat Emel</label>
          <div class="input-wrap">
            <i class="fas fa-envelope input-icon"></i>
            <input type="email" id="s-email" name="email" placeholder="pelajar@example.com" required/>
          </div>
        </div>
        <div class="field">
          <label for="s-pass">Kata Laluan</label>
          <div class="input-wrap">
            <i class="fas fa-lock input-icon"></i>
            <input type="password" id="s-pass" name="password" placeholder="••••••••" required/>
            <i class="fas fa-eye input-icon-right" onclick="togglePwd('s-pass',this)"></i>
          </div>
        </div>
        <div class="forgot"><a href="forgot_password.php?role=student">Lupa Kata Laluan?</a></div>
        <button type="submit" class="btn-submit">
          <i class="fas fa-right-to-bracket"></i> Log Masuk sebagai Pelajar
        </button>
      </form>
    </div>

    <!-- Instructor Form -->
    <div id="instructor-panel" class="form-panel <?= $activeTab === 'instructor' ? 'active' : '' ?>">
      <div class="role-badge instructor"><i class="fas fa-chalkboard-teacher"></i> Pengajar</div>
      <div class="form-title">Helo, Pengajar!</div>
      <div class="form-subtitle">Log masuk untuk menguruskan pelajaran dan pelajar anda.</div>
      <form method="POST" action="auth/login_process.php" autocomplete="off">
        <input type="hidden" name="role" value="instructor"/>
        <div class="field">
          <label for="i-email">Alamat Emel</label>
          <div class="input-wrap">
            <i class="fas fa-envelope input-icon"></i>
            <input type="email" id="i-email" name="email" placeholder="pengajar@example.com" required/>
          </div>
        </div>
        <div class="field">
          <label for="i-pass">Kata Laluan</label>
          <div class="input-wrap">
            <i class="fas fa-lock input-icon"></i>
            <input type="password" id="i-pass" name="password" placeholder="••••••••" required/>
            <i class="fas fa-eye input-icon-right" onclick="togglePwd('i-pass',this)"></i>
          </div>
        </div>
        <div class="forgot"><a href="forgot_password.php?role=instructor">Lupa Kata Laluan?</a></div>
        <button type="submit" class="btn-submit">
          <i class="fas fa-right-to-bracket"></i> Log Masuk sebagai Pengajar
        </button>
      </form>
    </div>

    <!-- Admin Form -->
    <div id="admin-panel" class="form-panel <?= $activeTab === 'admin' ? 'active' : '' ?>">
      <div class="role-badge admin"><i class="fas fa-shield-halved"></i> Pentadbir</div>
      <div class="form-title">Akses Pentadbir</div>
      <div class="form-subtitle">Terhad kepada pentadbir yang dibenarkan sahaja.</div>
      <form method="POST" action="auth/login_process.php" autocomplete="off">
        <input type="hidden" name="role" value="admin"/>
        <div class="field">
          <label for="a-email">Emel Pentadbir</label>
          <div class="input-wrap">
            <i class="fas fa-envelope input-icon"></i>
            <input type="email" id="a-email" name="email" placeholder="pentadbir@example.com" required/>
          </div>
        </div>
        <div class="field">
          <label for="a-pass">Kata Laluan</label>
          <div class="input-wrap">
            <i class="fas fa-lock input-icon"></i>
            <input type="password" id="a-pass" name="password" placeholder="••••••••" required/>
            <i class="fas fa-eye input-icon-right" onclick="togglePwd('a-pass',this)"></i>
          </div>
        </div>
        <div class="forgot"><a href="forgot_password.php?role=admin">Lupa Kata Laluan?</a></div>
        <button type="submit" class="btn-submit">
          <i class="fas fa-right-to-bracket"></i> Log Masuk sebagai Pentadbir
        </button>
      </form>
    </div>
  </div><!-- /card -->

  <div class="login-footer">
    PAMind &nbsp;•&nbsp; © <?= date('Y') ?>
    &nbsp;–&nbsp; Pelajar baharu? <a href="register.php" style="color:#2f855a;font-weight:700;">Daftar akaun</a>
  </div>
</div>

<script>
const TABS = ['student','instructor','admin'];
const ACTIVE_CLASSES = {
  student: 'active-student',
  instructor: 'active-instructor',
  admin: 'active-admin'
};

function switchTab(role) {
  TABS.forEach(t => {
    document.getElementById('tab-' + t).className = 'tab-btn';
    document.getElementById(t + '-panel').classList.remove('active');
  });
  document.getElementById('tab-' + role).classList.add(ACTIVE_CLASSES[role]);
  document.getElementById(role + '-panel').classList.add('active');
}

function togglePwd(id, icon) {
  const el = document.getElementById(id);
  if (el.type === 'password') {
    el.type = 'text';
    icon.classList.replace('fa-eye', 'fa-eye-slash');
  } else {
    el.type = 'password';
    icon.classList.replace('fa-eye-slash', 'fa-eye');
  }
}
</script>
</body>
</html>



