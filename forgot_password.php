<?php
session_start();
require_once 'auth/db.php';

// Initialize role
$role = htmlspecialchars($_GET['role'] ?? $_SESSION['reset_role'] ?? 'student');
if (!in_array($role, ['student', 'instructor', 'admin'])) {
    $role = 'student';
}

// Clear reset flow if cancel is requested
if (isset($_GET['action']) && $_GET['action'] === 'cancel') {
    unset($_SESSION['reset_step']);
    unset($_SESSION['reset_email']);
    unset($_SESSION['reset_role']);
    unset($_SESSION['reset_code']);
    unset($_SESSION['reset_verified']);
    header("Location: login.php?role=" . urlencode($role));
    exit;
}

$step = $_SESSION['reset_step'] ?? 1;
$error = '';

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'submit_email') {
        $email = trim($_POST['email'] ?? '');
        if (empty($email)) {
            $error = "Sila masukkan alamat emel anda.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Format emel tidak sah.";
        } else {
            // Verify email exists for this role
            $stmt = $conn->prepare("SELECT UserID FROM users WHERE Email = ? AND Role = ?");
            $stmt->bind_param("ss", $email, $role);
            $stmt->execute();
            $stmt->store_result();
            
            if ($stmt->num_rows > 0) {
                $code = mt_rand(100000, 999999);
                $_SESSION['reset_email'] = $email;
                $_SESSION['reset_role'] = $role;
                $_SESSION['reset_code'] = $code;
                $_SESSION['reset_step'] = 2;
                $stmt->close();
                header("Location: forgot_password.php");
                exit;
            } else {
                $roleLabel = ($role === 'student' ? 'Pelajar' : ($role === 'instructor' ? 'Pengajar' : 'Pentadbir'));
                $error = "Alamat emel tidak dijumpai bagi peranan " . $roleLabel . ".";
            }
            $stmt->close();
        }
    }
    
    elseif ($action === 'verify_code') {
        $entered_code = trim($_POST['code'] ?? '');
        if (empty($entered_code)) {
            $error = "Sila masukkan kod verifikasi.";
        } elseif ($entered_code == ($_SESSION['reset_code'] ?? '')) {
            $_SESSION['reset_verified'] = true;
            $_SESSION['reset_step'] = 3;
            header("Location: forgot_password.php");
            exit;
        } else {
            $error = "Kod verifikasi salah. Sila cuba lagi.";
        }
    }
    
    elseif ($action === 'reset_password') {
        if (!isset($_SESSION['reset_verified']) || $_SESSION['reset_verified'] !== true) {
            $error = "Akses tidak dibenarkan. Sila mula semula.";
            $_SESSION['reset_step'] = 1;
        } else {
            $password = trim($_POST['password'] ?? '');
            $confirm_password = trim($_POST['confirm_password'] ?? '');
            
            if (empty($password) || empty($confirm_password)) {
                $error = "Semua ruangan kata laluan wajib diisi.";
            } elseif (strlen($password) < 6) {
                $error = "Kata laluan mestilah sekurang-kurangnya 6 aksara.";
            } elseif ($password !== $confirm_password) {
                $error = "Kata laluan tidak sepadan.";
            } else {
                $hashed = password_hash($password, PASSWORD_DEFAULT);
                $email = $_SESSION['reset_email'];
                $reset_role = $_SESSION['reset_role'];
                
                $stmt = $conn->prepare("UPDATE users SET Password = ? WHERE Email = ? AND Role = ?");
                $stmt->bind_param("sss", $hashed, $email, $reset_role);
                
                if ($stmt->execute()) {
                    $_SESSION['reset_step'] = 4;
                    unset($_SESSION['reset_code']);
                    unset($_SESSION['reset_verified']);
                    $stmt->close();
                    header("Location: forgot_password.php");
                    exit;
                } else {
                    $error = "Gagal mengemas kini kata laluan. Sila cuba lagi.";
                }
                $stmt->close();
            }
        }
    }
}

// Map role details
$roleClasses = [
    'student' => 'role-student',
    'instructor' => 'role-instructor',
    'admin' => 'role-admin'
];
$roleClass = $roleClasses[$role] ?? 'role-student';

$roleLabels = [
    'student' => 'Pelajar',
    'instructor' => 'Pengajar',
    'admin' => 'Pentadbir'
];
$roleLabel = $roleLabels[$role] ?? 'Pelajar';

$roleIcons = [
    'student' => 'fa-user-graduate',
    'instructor' => 'fa-chalkboard-teacher',
    'admin' => 'fa-shield-halved'
];
$roleIcon = $roleIcons[$role] ?? 'fa-user-graduate';
?>
<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>PAMind – Set Semula Kata Laluan</title>
<meta name="description" content="Set semula kata laluan anda untuk mengakses akaun PAMind." />
<link rel="preconnect" href="https://fonts.googleapis.com"/>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet"/>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

  :root {
    --bg:        #f0f4f8;
    --card:      #ffffff;
    --border:    #e2e8f0;
    --text-1:    #1a202c;
    --text-2:    #718096;
    --text-3:    #a0aec0;
    --accent-s:  #2f855a;   /* student   - green */
    --accent-i:  #2b6cb0;   /* instructor - blue */
    --accent-a:  #6b46c1;   /* admin     - purple */
    --radius:    14px;
    --trans:     .2s ease;
    --shadow:    0 1px 3px rgba(0,0,0,.08), 0 1px 2px rgba(0,0,0,.04);
    --shadow-md: 0 4px 16px rgba(0,0,0,.1);
  }

  /* Role specific styles */
  .role-student {
    --accent: var(--accent-s);
    --accent-light: rgba(47,133,90,.1);
    --badge-bg: #eff6ff;
    --badge-border: #bfdbfe;
  }
  .role-instructor {
    --accent: var(--accent-i);
    --accent-light: rgba(43,108,176,.1);
    --badge-bg: #ebf8ff;
    --badge-border: #bee3f8;
  }
  .role-admin {
    --accent: var(--accent-a);
    --accent-light: rgba(107,70,193,.1);
    --badge-bg: #faf5ff;
    --badge-border: #e9d8fd;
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
    border-radius: var(--radius);
    padding: 32px;
    box-shadow: var(--shadow-md);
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
    padding: 4px 10px;
    border-radius: 12px;
    margin-bottom: 14px;
    background: var(--badge-bg);
    color: var(--accent);
    border: 1px solid var(--badge-border);
  }

  /* Steps Tracker UI */
  .steps-tracker {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    padding: 0 8px;
  }
  .step-node {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: var(--border);
    color: var(--text-2);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 700;
    position: relative;
    z-index: 2;
    transition: var(--trans);
  }
  .step-node.active {
    background: var(--accent);
    color: #fff;
    box-shadow: 0 0 0 4px var(--accent-light);
  }
  .step-node.completed {
    background: var(--accent);
    color: #fff;
  }
  .step-line {
    flex: 1;
    height: 3px;
    background: var(--border);
    margin: 0 -4px;
    position: relative;
    z-index: 1;
  }
  .step-line.completed {
    background: var(--accent);
  }

  .form-title    { font-size: 18px; font-weight: 700; color: var(--text-1); margin-bottom: 6px; }
  .form-subtitle { font-size: 13.5px; color: var(--text-2); margin-bottom: 22px; line-height: 1.5; }

  .field { margin-bottom: 18px; }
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
  .field input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-light); }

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
    background: var(--accent);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
  }
  .btn-submit:hover { opacity: .88; }
  .btn-submit:active { transform: scale(.98); }

  .btn-back {
    display: block;
    text-align: center;
    margin-top: 16px;
    font-size: 13px;
    color: var(--text-2);
    text-decoration: none;
    transition: var(--trans);
    font-weight: 500;
  }
  .btn-back:hover { color: var(--accent); }

  /* Alert styles */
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
    animation: fadeUp .2s ease;
  }

  /* Simulated Email Box Style */
  .simulated-email-box {
    background: #f8fafc;
    border: 2px dashed #cbd5e1;
    border-radius: 10px;
    margin-bottom: 20px;
    overflow: hidden;
    animation: fadeUp .2s ease;
  }
  .email-header {
    background: #475569;
    color: #fff;
    padding: 8px 12px;
    font-size: 11px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 6px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
  }
  .email-body {
    padding: 14px;
    font-size: 13px;
    color: #475569;
    line-height: 1.5;
  }
  .email-body p { margin-bottom: 8px; }
  .verification-code-display {
    font-family: 'Courier New', Courier, monospace;
    font-size: 26px;
    font-weight: 800;
    color: #1e3a8a;
    background: #eff6ff;
    border: 1px solid #bfdbfe;
    border-radius: 6px;
    text-align: center;
    padding: 10px;
    letter-spacing: 4px;
    margin: 12px 0;
    user-select: all;
    box-shadow: inset 0 1px 3px rgba(0,0,0,0.02);
  }
  .email-note {
    font-size: 11px;
    color: #94a3b8;
    margin-bottom: 0 !important;
    text-align: center;
  }

  /* Success Screen Animation */
  .success-check-wrapper {
    display: flex;
    justify-content: center;
    margin-bottom: 18px;
  }
  .success-circle {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    background: #e6fffa;
    border: 2px solid #319795;
    color: #319795;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
    animation: scaleIn .3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
  }

  @keyframes scaleIn {
    from { transform: scale(0); opacity: 0; }
    to { transform: scale(1); opacity: 1; }
  }

  @keyframes fadeUp {
    from { opacity: 0; transform: translateY(6px); }
    to   { opacity: 1; transform: translateY(0); }
  }

  .login-footer {
    text-align: center;
    margin-top: 20px;
    font-size: 12px;
    color: var(--text-3);
  }
</style>
</head>
<body class="<?= $roleClass ?>">

<div class="login-wrapper">
  <!-- Brand -->
  <div class="brand">
    <div class="brand-icon"><i class="fas fa-graduation-cap"></i></div>
    <h1>PAMind</h1>
    <p>Sistem pengurusan e-pembelajaran semua-dalam-satu anda</p>
  </div>

  <!-- Card -->
  <div class="card">
    <div class="role-badge"><i class="fas <?= $roleIcon ?>"></i> <?= $roleLabel ?></div>

    <!-- Steps Tracker -->
    <div class="steps-tracker">
      <div class="step-node <?= $step >= 1 ? 'active' : '' ?> <?= $step > 1 ? 'completed' : '' ?>" id="step1">
        <?php if ($step > 1): ?><i class="fas fa-check"></i><?php else: ?>1<?php endif; ?>
      </div>
      <div class="step-line <?= $step > 1 ? 'completed' : '' ?>"></div>
      <div class="step-node <?= $step >= 2 ? 'active' : '' ?> <?= $step > 2 ? 'completed' : '' ?>" id="step2">
        <?php if ($step > 2): ?><i class="fas fa-check"></i><?php else: ?>2<?php endif; ?>
      </div>
      <div class="step-line <?= $step > 2 ? 'completed' : '' ?>"></div>
      <div class="step-node <?= $step >= 3 ? 'active' : '' ?> <?= $step > 3 ? 'completed' : '' ?>" id="step3">
        <?php if ($step > 3): ?><i class="fas fa-check"></i><?php else: ?>3<?php endif; ?>
      </div>
    </div>

    <!-- Error Message -->
    <?php if ($error): ?>
    <div class="alert-error" id="error-alert">
      <i class="fas fa-circle-exclamation"></i>
      <span><?= htmlspecialchars($error) ?></span>
    </div>
    <?php endif; ?>

    <!-- STEP 1: Enter Email -->
    <?php if ($step === 1): ?>
      <div class="form-title">Lupa Kata Laluan?</div>
      <div class="form-subtitle">Sila masukkan alamat emel berdaftar anda untuk menerima kod verifikasi set semula kata laluan.</div>
      
      <form method="POST" action="forgot_password.php" autocomplete="off" id="form-step1">
        <input type="hidden" name="action" value="submit_email"/>
        <div class="field">
          <label for="f-email">Alamat Emel</label>
          <div class="input-wrap">
            <i class="fas fa-envelope input-icon"></i>
            <input type="email" id="f-email" name="email" placeholder="contoh@example.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required autofocus/>
          </div>
        </div>
        <button type="submit" class="btn-submit" id="btn-submit-1">
          Seterusnya <i class="fas fa-arrow-right"></i>
        </button>
      </form>
      <a href="forgot_password.php?action=cancel" class="btn-back" id="link-cancel-1">
        <i class="fas fa-arrow-left"></i> Kembali ke Log Masuk
      </a>

    <!-- STEP 2: Enter Verification Code -->
    <?php elseif ($step === 2): ?>
      <div class="form-title">Pengesahan Kod</div>
      <div class="form-subtitle">Kod verifikasi 6-digit telah dihantar. Sila masukkan kod tersebut di bawah.</div>

      <!-- Simulated Email Block -->
      <div class="simulated-email-box">
        <div class="email-header">
          <i class="fas fa-envelope-open-text"></i>
          <span>Simulasi Penghantaran Emel (Pembangunan)</span>
        </div>
        <div class="email-body">
          <p>Kepada: <strong><?= htmlspecialchars($_SESSION['reset_email'] ?? '') ?></strong></p>
          <p>Sila gunakan kod pengesahan berikut untuk menetapkan semula kata laluan anda:</p>
          <div class="verification-code-display"><?= htmlspecialchars($_SESSION['reset_code'] ?? '') ?></div>
          <p class="email-note">Klik/Sentuh kod di atas untuk menyalin.</p>
        </div>
      </div>

      <form method="POST" action="forgot_password.php" autocomplete="off" id="form-step2">
        <input type="hidden" name="action" value="verify_code"/>
        <div class="field">
          <label for="f-code">Kod Verifikasi</label>
          <div class="input-wrap">
            <i class="fas fa-key input-icon"></i>
            <input type="text" id="f-code" name="code" placeholder="123456" pattern="\d{6}" maxlength="6" required autofocus/>
          </div>
        </div>
        <button type="submit" class="btn-submit" id="btn-submit-2">
          Sahkan Kod <i class="fas fa-check-circle"></i>
        </button>
      </form>
      <a href="forgot_password.php?action=cancel" class="btn-back" id="link-cancel-2">
        <i class="fas fa-arrow-left"></i> Batal & Kembali
      </a>

    <!-- STEP 3: Enter New Password -->
    <?php elseif ($step === 3): ?>
      <div class="form-title">Kata Laluan Baharu</div>
      <div class="form-subtitle">Sila masukkan kata laluan baharu anda. Gunakan sekurang-kurangnya 6 aksara.</div>

      <form method="POST" action="forgot_password.php" autocomplete="off" id="form-step3">
        <input type="hidden" name="action" value="reset_password"/>
        
        <div class="field">
          <label for="f-pass">Kata Laluan Baharu</label>
          <div class="input-wrap">
            <i class="fas fa-lock input-icon"></i>
            <input type="password" id="f-pass" name="password" placeholder="••••••••" minlength="6" required autofocus/>
            <i class="fas fa-eye input-icon-right" onclick="togglePwd('f-pass',this)"></i>
          </div>
        </div>

        <div class="field">
          <label for="f-confirm">Sahkan Kata Laluan</label>
          <div class="input-wrap">
            <i class="fas fa-lock input-icon"></i>
            <input type="password" id="f-confirm" name="confirm_password" placeholder="••••••••" minlength="6" required/>
            <i class="fas fa-eye input-icon-right" onclick="togglePwd('f-confirm',this)"></i>
          </div>
        </div>

        <button type="submit" class="btn-submit" id="btn-submit-3">
          Kemaskini Kata Laluan <i class="fas fa-save"></i>
        </button>
      </form>
      <a href="forgot_password.php?action=cancel" class="btn-back" id="link-cancel-3">
        <i class="fas fa-arrow-left"></i> Batal & Kembali
      </a>

    <!-- STEP 4: Success Screen -->
    <?php elseif ($step === 4): ?>
      <div class="success-check-wrapper">
        <div class="success-circle">
          <i class="fas fa-check"></i>
        </div>
      </div>
      <div class="form-title" style="text-align: center;">Kemaskini Berjaya!</div>
      <div class="form-subtitle" style="text-align: center; margin-bottom: 24px;">Kata laluan anda telah berjaya dikemas kini. Anda boleh log masuk sekarang menggunakan kata laluan baharu.</div>

      <a href="forgot_password.php?action=cancel" class="btn-submit" style="text-decoration: none;" id="btn-success-login">
        Log Masuk Sekarang <i class="fas fa-right-to-bracket"></i>
      </a>
    <?php endif; ?>

  </div><!-- /card -->

  <div class="login-footer">
    PAMind &nbsp;•&nbsp; © <?= date('Y') ?>
  </div>
</div>

<script>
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
