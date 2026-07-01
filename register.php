<?php
session_start();
require_once 'auth/db.php';

if (isset($_SESSION['role'])) {
    header('Location: ' . $_SESSION['role'] . '/dashboard.php');
    exit;
}

$error   = htmlspecialchars($_GET['error']   ?? '');
$success = htmlspecialchars($_GET['success'] ?? '');
$selectedRole = htmlspecialchars($_GET['role'] ?? 'student');
$titleRole = ($selectedRole === 'instructor') ? 'Pengajar' : 'Pelajar';

// Fetch active courses
$courses = [];
$res_courses = $conn->query("SELECT c.CourseID, c.CourseTitle, u.Name AS InstructorName FROM course c JOIN users u ON c.InstructorUserID = u.UserID WHERE c.IsActive = 1");
if ($res_courses) {
    while($row = $res_courses->fetch_assoc()) {
        $courses[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>PAMind – Daftar <?= $titleRole ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
  --bg:     #f0f4f8;
  --card:   #ffffff;
  --border: #e2e8f0;
  --text-1: #1a202c;
  --text-2: #718096;
  --text-3: #a0aec0;
  --green:  #2f855a;
  --trans:  .2s ease;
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

.wrapper {
  width: 100%;
  max-width: 860px;
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0;
  border-radius: 18px;
  overflow: hidden;
  box-shadow: var(--shadow-md);
  border: 1px solid var(--border);
}

/* Left panel â€" Register */
.panel-register {
  background: var(--card);
  padding: 40px 36px;
}

/* Right panel â€" Sign In teaser */
.panel-signin {
  background: linear-gradient(135deg, #1e3a8a, #2f855a);
  padding: 40px 36px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  color: #fff;
}
.panel-signin h2 { font-size: 26px; font-weight: 800; margin-bottom: 12px; }
.panel-signin p  { font-size: 14px; opacity: .85; line-height: 1.65; margin-bottom: 28px; }

.brand-icon {
  width: 50px; height: 50px;
  background: rgba(255,255,255,.2);
  border-radius: 14px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 22px;
  margin: 0 auto 24px;
}

h1.panel-title {
  font-size: 22px; font-weight: 800;
  color: var(--text-1); margin-bottom: 5px;
}
.panel-sub {
  font-size: 13.5px; color: var(--text-2);
  margin-bottom: 26px;
}

.field { margin-bottom: 15px; }
.field label {
  display: block;
  font-size: 11.5px; font-weight: 700;
  color: var(--text-1); margin-bottom: 7px;
  text-transform: uppercase; letter-spacing: 0.5px;
}
.input-wrap { position: relative; }
.input-icon {
  position: absolute; left: 12px; top: 50%;
  transform: translateY(-50%);
  color: var(--text-3); font-size: 13px;
  pointer-events: none;
}
.field input {
  width: 100%;
  padding: 11px 40px 11px 38px;
  background: #fff;
  border: 1.5px solid var(--border);
  border-radius: 8px;
  color: var(--text-1);
  font-family: inherit;
  font-size: 14px;
  outline: none;
  transition: var(--trans);
}
.field input:focus {
  border-color: var(--green);
  box-shadow: 0 0 0 3px rgba(47,133,90,.1);
}
.field input::placeholder { color: var(--text-3); }
.field select {
  width: 100%;
  padding: 11px 40px 11px 38px;
  background: #fff;
  border: 1.5px solid var(--border);
  border-radius: 8px;
  color: var(--text-1);
  font-family: inherit;
  font-size: 14px;
  outline: none;
  transition: var(--trans);
  appearance: none;
  background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23718096' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
  background-repeat: no-repeat;
  background-position: right 14px center;
  background-size: 15px;
}
.field select:focus {
  border-color: var(--green);
  box-shadow: 0 0 0 3px rgba(47,133,90,.1);
}

.eye-btn {
  position: absolute; right: 12px; top: 50%;
  transform: translateY(-50%);
  color: var(--text-3); font-size: 13px;
  cursor: pointer; background: none; border: none;
  transition: var(--trans);
}
.eye-btn:hover { color: var(--text-2); }

.btn-create {
  width: 100%; padding: 12px;
  background: var(--green); color: #fff;
  border: none; border-radius: 8px;
  font-family: inherit; font-size: 14px; font-weight: 700;
  cursor: pointer; transition: var(--trans); margin-top: 6px;
}
.btn-create:hover { opacity: .88; }

.btn-signin-white {
  display: inline-block;
  padding: 11px 28px;
  background: rgba(255,255,255,.15);
  color: #fff;
  border: 1.5px solid rgba(255,255,255,.5);
  border-radius: 8px;
  font-family: inherit; font-size: 14px; font-weight: 700;
  cursor: pointer; transition: var(--trans);
  text-decoration: none;
}
.btn-signin-white:hover { background: rgba(255,255,255,.25); }

.alert {
  display: flex; align-items: center; gap: 10px;
  border-radius: 8px; padding: 11px 14px;
  margin-bottom: 16px; font-size: 13.5px;
}
.alert-error   { background: #fff5f5; border: 1px solid #fed7d7; color: #c53030; }
.alert-success { background: #eff6ff; border: 1px solid #bfdbfe; color: #2563eb; }

.hint { font-size: 11.5px; color: var(--text-3); margin-top: 4px; }
.hint.error { color: #e53e3e; }

@media (max-width: 640px) {
  .wrapper { grid-template-columns: 1fr; }
  .panel-signin { padding: 30px 28px; }
  .panel-register { padding: 28px 22px; }
}
</style>
</head>
<body>

<div class="wrapper">
  <!-- LEFT: Register form -->
  <div class="panel-register">
    <h1 class="panel-title">Helo, Kawan!</h1>
    <p class="panel-sub">Masukkan butiran anda dan mulakan perjalanan pembelajaran anda.</p>

    <?php if ($error): ?>
    <div class="alert alert-error">
      <i class="fas fa-circle-exclamation"></i> <?= $error ?>
    </div>
    <?php endif; ?>
    <?php if ($success): ?>
    <div class="alert alert-success">
      <i class="fas fa-circle-check"></i> <?= $success ?> <a href="login.php" style="font-weight:700;color:#2563eb;">Log masuk →</a>
    </div>
    <?php endif; ?>

    <form method="POST" action="auth/register_process.php" id="reg-form" autocomplete="off">
      <div class="field">
        <label for="reg-role">Daftar Sebagai</label>
        <div class="input-wrap">
          <i class="fas fa-user-tag input-icon"></i>
          <select id="reg-role" name="role" onchange="toggleRoleNotice(this)">
            <option value="student" <?= $selectedRole === 'student' ? 'selected' : '' ?>>Pelajar (Student)</option>
            <option value="instructor" <?= $selectedRole === 'instructor' ? 'selected' : '' ?>>Pengajar (Instructor)</option>
          </select>
        </div>
        <div class="hint" id="role-notice" style="display: <?= $selectedRole === 'instructor' ? 'block' : 'none' ?>; color: #2b6cb0; margin-top: 6px; font-weight: 500;">
          <i class="fas fa-info-circle"></i> Akaun pengajar memerlukan kelulusan pentadbir sebelum anda boleh log masuk.
        </div>
      </div>

      <div class="field" id="course-field" style="display: <?= $selectedRole === 'student' ? 'block' : 'none' ?>;">
        <label for="reg-course">Pilih Kelas / Pengajar *</label>
        <div class="input-wrap">
          <i class="fas fa-school input-icon"></i>
          <select id="reg-course" name="course_id" <?= $selectedRole === 'student' ? 'required' : '' ?>>
            <option value="" disabled selected>-- Pilih Kelas Anda --</option>
            <?php foreach ($courses as $c): ?>
              <option value="<?= $c['CourseID'] ?>"><?= htmlspecialchars($c['CourseTitle']) ?> (<?= htmlspecialchars($c['InstructorName']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="field">
        <label for="reg-name">Nama Penuh</label>
        <div class="input-wrap">
          <i class="fas fa-user input-icon"></i>
          <input type="text" id="reg-name" name="name"
                 placeholder="Ahmad bin Ali" required
                 value="<?= htmlspecialchars($_GET['name'] ?? '') ?>"/>
        </div>
      </div>

      <div class="field">
        <label for="reg-email">Emel</label>
        <div class="input-wrap">
          <i class="fas fa-envelope input-icon"></i>
          <input type="email" id="reg-email" name="email"
                 placeholder="pelajar@example.com" required
                 value="<?= htmlspecialchars($_GET['email'] ?? '') ?>"/>
        </div>
      </div>

      <div class="field">
        <label for="reg-pass">Kata Laluan</label>
        <div class="input-wrap">
          <i class="fas fa-lock input-icon"></i>
          <input type="password" id="reg-pass" name="password"
                 placeholder="Minimum 6 aksara" required minlength="6"/>
          <button type="button" class="eye-btn" onclick="togglePwd('reg-pass',this)">
            <i class="fas fa-eye"></i>
          </button>
        </div>
      </div>

      <div class="field">
        <label for="reg-confirm">Sahkan Kata Laluan</label>
        <div class="input-wrap">
          <i class="fas fa-lock input-icon"></i>
          <input type="password" id="reg-confirm" name="confirm_password"
                 placeholder="Masukkan semula kata laluan" required/>
          <button type="button" class="eye-btn" onclick="togglePwd('reg-confirm',this)">
            <i class="fas fa-eye"></i>
          </button>
        </div>
        <div class="hint" id="match-hint"></div>
      </div>

      <button type="submit" class="btn-create" id="submit-btn">
        <i class="fas fa-user-plus"></i> DAFTAR AKAUN
      </button>
    </form>
  </div>

  <!-- RIGHT: Sign-in panel -->
  <div class="panel-signin">
    <div class="brand-icon"><i class="fas fa-graduation-cap"></i></div>
    <h2>Selamat Kembali!</h2>
    <p>Sudah mempunyai akaun? Log masuk dan teruskan perjalanan pembelajaran anda di tempat anda berhenti.</p>
    <a href="login.php" class="btn-signin-white">
      <i class="fas fa-right-to-bracket"></i> LOG MASUK
    </a>
  </div>
</div>

<script>
function togglePwd(id, btn) {
  const el = document.getElementById(id);
  const icon = btn.querySelector('i');
  if (el.type === 'password') {
    el.type = 'text';
    icon.classList.replace('fa-eye','fa-eye-slash');
  } else {
    el.type = 'password';
    icon.classList.replace('fa-eye-slash','fa-eye');
  }
}

// Real-time password match hint
const passEl    = document.getElementById('reg-pass');
const confirmEl = document.getElementById('reg-confirm');
const hint      = document.getElementById('match-hint');
const submitBtn = document.getElementById('submit-btn');

function checkMatch() {
  if (!confirmEl.value) { hint.textContent = ''; return; }
  if (passEl.value === confirmEl.value) {
    hint.textContent = '✔ Kata laluan sepadan';
    hint.className   = 'hint';
    hint.style.color = '#2f855a';
    submitBtn.disabled = false;
  } else {
    hint.textContent = '✖ Kata laluan tidak sepadan';
    hint.className   = 'hint error';
    submitBtn.disabled = true;
  }
}
confirmEl.addEventListener('input', checkMatch);
passEl.addEventListener('input', checkMatch);

function toggleRoleNotice(select) {
  const notice = document.getElementById('role-notice');
  const courseField = document.getElementById('course-field');
  const courseSelect = document.getElementById('reg-course');
  
  if (select.value === 'instructor') {
    notice.style.display = 'block';
    courseField.style.display = 'none';
    courseSelect.required = false;
  } else {
    notice.style.display = 'none';
    courseField.style.display = 'block';
    courseSelect.required = true;
  }
}
</script>
</body>
</html>



