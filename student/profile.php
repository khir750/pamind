<?php
/**
 * Shared profile page â€" works for student, instructor, admin
 */
session_start();
require_once '../auth/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: ../login.php?role=student');
    exit;
}
$role = 'student';

$uid  = (int)$_SESSION['user_id'];
$msg  = ''; $err = '';

// Fetch current data from unified users table
$st = $conn->prepare("SELECT * FROM users WHERE UserID=? AND Role=?");
$st->bind_param("is", $uid, $role); $st->execute();
$user = $st->get_result()->fetch_assoc();
if (!$user) { session_destroy(); header('Location: ../login.php'); exit; }

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newName  = trim($_POST['name']  ?? '');
    $newEmail = trim($_POST['email'] ?? '');
    $oldPass  = trim($_POST['old_pass']  ?? '');
    $newPass  = trim($_POST['new_pass']  ?? '');
    $confPass = trim($_POST['conf_pass'] ?? '');

    if (!$newName || !$newEmail) { $err = 'Nama dan e-mel diperlukan.'; }
    elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) { $err = 'Alamat e-mel tidak sah.'; }
    else {
        // Check email uniqueness (exclude self)
        $st2 = $conn->prepare("SELECT UserID FROM users WHERE Email=? AND UserID!=?");
        $st2->bind_param("si", $newEmail, $uid); $st2->execute(); $st2->store_result();
        if ($st2->num_rows > 0) { $err = 'E-mel tersebut telah digunakan oleh akaun lain.'; }
        else {
            $st2->close();

            $profilePicPath = $user['ProfilePicture'] ?? '';
            if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
                $tmpName = $_FILES['profile_picture']['tmp_name'];
                $fileName = basename($_FILES['profile_picture']['name']);
                $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                if (in_array($fileExt, $allowed)) {
                    $newFileName = 'user_' . $uid . '_' . time() . '.' . $fileExt;
                    $dest = '../uploads/profiles/' . $newFileName;
                    if (move_uploaded_file($tmpName, $dest)) {
                        $profilePicPath = 'uploads/profiles/' . $newFileName;
                        $_SESSION['profile_picture'] = $profilePicPath;
                    }
                }
            }

            // Password change
            if ($newPass !== '') {
                if ($oldPass === '') {
                    $err = 'Sila masukkan kata laluan semasa untuk menukar kata laluan.';
                } elseif (!password_verify($oldPass, $user['Password'])) {
                    $err = 'Kata laluan semasa tidak tepat.';
                } elseif (strlen($newPass) < 6) {
                    $err = 'Kata laluan baharu mesti mengandungi sekurang-kurangnya 6 aksara.';
                } elseif ($newPass !== $confPass) {
                    $err = 'Kata laluan baharu tidak sepadan.';
                } else {
                    $hashed = password_hash($newPass, PASSWORD_DEFAULT);
                    $st3 = $conn->prepare("UPDATE users SET Name=?,Email=?,Password=?,ProfilePicture=? WHERE UserID=?");
                    $st3->bind_param("ssssi", $newName, $newEmail, $hashed, $profilePicPath, $uid);
                    if ($st3->execute()) {
                        $_SESSION['user_name'] = $newName;
                        $msg = 'Profil dan kata laluan berjaya dikemaskini!';
                    } else { $err = $conn->error; }
                }
            } else {
                $st3 = $conn->prepare("UPDATE users SET Name=?,Email=?,ProfilePicture=? WHERE UserID=?");
                $st3->bind_param("sssi", $newName, $newEmail, $profilePicPath, $uid);
                if ($st3->execute()) {
                    $_SESSION['user_name'] = $newName;
                    $msg = 'Profil berjaya dikemaskini!';
                } else { $err = $conn->error; }
            }
        }

        // Re-fetch
        $st4 = $conn->prepare("SELECT * FROM users WHERE UserID=?");
        $st4->bind_param("i", $uid); $st4->execute();
        $user = $st4->get_result()->fetch_assoc();
    }

    // Log profile update
    if (!$err) {
        $actType = ucfirst($role) . ' Updated Profile';
        $logSql  = "INSERT INTO activity_log (UserID, ActivityType) VALUES (?,?)";
        $ls = $conn->prepare($logSql);
        $ls->bind_param("is", $uid, $actType);
        $ls->execute();
    }
}

// Layout arrays per role
$pageName   = 'Sunting Profil';
$pageTitle  = 'Profil Saya';
$activeMenu = 'Profile';
$roleConfigs = [
    'student' => [
        '#2563eb', 'linear-gradient(135deg,#1e3a8a,#2563eb)', '37,99,235',
        ['Pembelajaran'=>[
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
        ],'Kemajuan'=>[
            ['label'=>'Keputusan & Gred',       'icon'=>'fas fa-chart-bar',        'href'=>'grades.php'],
            ['label'=>'Ujian Pelajaran',     'icon'=>'fas fa-clipboard-list',   'href'=>'quiz.php'],
            ['label'=>'Permainan',        'icon'=>'fas fa-gamepad',          'href'=>'games.php'],
        ]]
    ],
    'instructor' => [
        '#2b6cb0', 'linear-gradient(135deg,#2c5282,#2b6cb0)', '43,108,176',
        ['Pembelajaran'=>[
            ['label'=>'Papan Pemuka',  'icon'=>'fas fa-chart-bar',          'href'=>'dashboard.php'],
            ['label'=>'Pembelajaran Saya', 'icon'=>'fas fa-book-open',          'href'=>'lessons.php'],
            ['label'=>'Tugasan','icon'=>'fas fa-tasks',              'href'=>'assignments.php'],
            [
                'label'=>'Aktiviti Pembelajaran', 'icon'=>'fas fa-chalkboard-teacher', 'href'=>'#',
                'children' => [
                    ['label'=>'Nota Rujukan',        'href'=>'notes.php'],
                    ['label'=>'Video',        'href'=>'video.php'],
                    ['label'=>'Latihan Soalan',    'href'=>'questions.php'],
                    ['label'=>'Soalan Tahun Lepas',    'href'=>'pastyear.php'],
                ]
            ],
            ['label'=>'Forum Perbincangan', 'icon'=>'fas fa-comments',           'href'=>'discussion.php'],
        ],'Kelas'=>[
            ['label'=>'Urus Ujian','icon'=>'fas fa-users',              'href'=>'students.php'],
            ['label'=>'Permainan',      'icon'=>'fas fa-gamepad',            'href'=>'games.php'],
        ]]
    ],
    'admin' => [
        '#6b46c1', 'linear-gradient(135deg,#553c9a,#6b46c1)', '107,70,193',
        ['Utama'=>[
            ['label'=>'Papan Pemuka',   'icon'=>'fas fa-chart-pie',         'href'=>'dashboard.php'],
            ['label'=>'Senarai Pelajar',    'icon'=>'fas fa-user-graduate',     'href'=>'students.php'],
            ['label'=>'Senarai Pengajar', 'icon'=>'fas fa-chalkboard-teacher','href'=>'instructors.php'],
        ],'Sistem'=>[
            ['label'=>'Log Aktiviti','icon'=>'fas fa-clock-rotate-left', 'href'=>'activity.php'],
            ['label'=>'Forum Perbincangan',  'icon'=>'fas fa-comments',          'href'=>'discussion.php'],
            ['label'=>'Tetapan',    'icon'=>'fas fa-gear',              'href'=>'settings.php'],
        ]]
    ],
];
[$accentColor, $accentGrad, $accentRgb, $menuItems] = $roleConfigs[$role];
include '../includes/layout_top.php';

$initials = strtoupper(substr($user['Name'], 0, 2));
?>
<style>
.profile-grid { display:grid; grid-template-columns:300px 1fr; gap:20px; align-items:start; }
.profile-card { background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:24px; }
.profile-avatar-big {
  width:80px; height:80px; border-radius:50%;
  background:var(--accent-grad); display:flex; align-items:center;
  justify-content:center; font-size:30px; font-weight:800; color:#fff;
  margin:0 auto 14px; box-shadow:0 4px 16px rgba(0,0,0,.12);
}
.profile-name { text-align:center; font-size:18px; font-weight:800; color:#1a202c; }
.profile-role { text-align:center; font-size:12.5px; color:#718096; margin-top:4px; }
.profile-meta { margin-top:20px; border-top:1px solid #edf2f7; padding-top:16px; }
.meta-row { display:flex; align-items:center; gap:10px; padding:10px 0; border-bottom:1px solid #edf2f7; font-size:13px; }
.meta-row:last-child { border-bottom:none; }
.meta-row i { width:18px; text-align:center; color:var(--accent); }
.form-section { margin-bottom:22px; padding-bottom:18px; border-bottom:1px solid #edf2f7; }
.form-section:last-child { margin-bottom:0; padding-bottom:0; border-bottom:none; }
.form-section h4 { font-size:12.5px; font-weight:700; color:#4a5568; text-transform:uppercase; letter-spacing:.5px; margin-bottom:14px; }
.f-field { margin-bottom:14px; }
.f-field label { display:block; font-size:11.5px; font-weight:700; color:#4a5568; text-transform:uppercase; letter-spacing:.4px; margin-bottom:6px; }
.f-field input { width:100%; padding:10px 12px; border:1.5px solid #e2e8f0; border-radius:8px; font-family:inherit; font-size:14px; color:#1a202c; outline:none; transition:.15s; }
.f-field input:focus { border-color:var(--accent); box-shadow:0 0 0 3px rgba(107,70,193,.08); }
.btn-save { background:var(--accent-grad); color:#fff; border:none; padding:11px 22px; border-radius:8px; font-family:inherit; font-size:14px; font-weight:700; cursor:pointer; transition:.15s; }
.btn-save:hover { opacity:.88; }
.alert-ok  { background:#eff6ff; border:1px solid #bfdbfe; color:#2563eb; padding:12px 16px; border-radius:9px; font-size:13.5px; margin-bottom:16px; }
.alert-err { background:#fff5f5; border:1px solid #fed7d7; color:#c53030; padding:12px 16px; border-radius:9px; font-size:13.5px; margin-bottom:16px; }
@media(max-width:760px){.profile-grid{grid-template-columns:1fr}}
</style>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="profile-grid">
  <!-- Left: avatar card -->
  <div class="profile-card">
    <?php if (!empty($user['ProfilePicture'])): ?>
      <img src="../<?= htmlspecialchars($user['ProfilePicture']) ?>" class="profile-avatar-big" style="object-fit: cover;" id="profilePreview" />
    <?php else: ?>
      <div class="profile-avatar-big" id="profileInitials"><?= $initials ?></div>
    <?php endif; ?>
    <div class="profile-name"><?= htmlspecialchars($user['Name']) ?></div>
    <?php
      $roleMalay = 'Pelajar';
      if ($role === 'instructor') $roleMalay = 'Pengajar';
      elseif ($role === 'admin') $roleMalay = 'Pentadbir';
    ?>
    <div class="profile-role">Akaun <?= $roleMalay ?></div>
    <div class="profile-meta">
      <div class="meta-row"><i class="fas fa-user"></i><?= htmlspecialchars($user['Name']) ?></div>
      <div class="meta-row"><i class="fas fa-envelope"></i><?= htmlspecialchars($user['Email']) ?></div>
      <div class="meta-row"><i class="fas fa-id-badge"></i>ID: #<?= $uid ?></div>
      <div class="meta-row"><i class="fas fa-shield-halved"></i>Peranan: <?= $roleMalay ?></div>
    </div>
  </div>

  <!-- Right: edit form -->
  <div class="profile-card">
    <h3 style="font-size:16px;font-weight:800;color:#1a202c;margin-bottom:20px;padding-bottom:14px;border-bottom:1px solid #edf2f7;">
      <i class="fas fa-pen" style="color:var(--accent);"></i> Sunting Profil
    </h3>
    <form method="POST" enctype="multipart/form-data">
      <div class="form-section">
        <h4>Maklumat Peribadi</h4>
        <div class="f-field">
          <label>Nama Penuh *</label>
          <input type="text" name="name" value="<?= htmlspecialchars($user['Name']) ?>" required/>
        </div>
        <div class="f-field">
          <label>Alamat E-mel *</label>
          <input type="email" name="email" value="<?= htmlspecialchars($user['Email']) ?>" required/>
        </div>
        <div class="f-field">
          <label>Gambar Profil</label>
          <input type="file" name="profile_picture" accept="image/*" id="profileInput" />
        </div>
      </div>

      <div class="form-section">
        <h4>Tukar Kata Laluan <span style="color:#a0aec0;font-weight:400;text-transform:none;">(biarkan kosong jika tidak mahu tukar)</span></h4>
        <div class="f-field">
          <label>Kata Laluan Semasa</label>
          <input type="password" name="old_pass" placeholder="Masukkan kata laluan semasa" autocomplete="new-password"/>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
          <div class="f-field">
            <label>Kata Laluan Baharu</label>
            <input type="password" name="new_pass" placeholder="Min 6 aksara" autocomplete="new-password"/>
          </div>
          <div class="f-field">
            <label>Sahkan Kata Laluan</label>
            <input type="password" name="conf_pass" placeholder="Masukkan semula kata laluan" autocomplete="new-password"/>
          </div>
        </div>
      </div>

      <button type="submit" class="btn-save">
        <i class="fas fa-save"></i> Simpan Perubahan
      </button>
    </form>
  </div>
</div>

<?php include '../includes/layout_bottom.php'; ?>

<script>
document.getElementById('profileInput').addEventListener('change', function(e) {
    if (this.files && this.files[0]) {
        var reader = new FileReader();
        reader.onload = function(e) {
            var avatar = document.querySelector('.profile-avatar-big');
            if(avatar.tagName === 'IMG') {
                avatar.src = e.target.result;
            } else {
                var img = document.createElement('img');
                img.className = 'profile-avatar-big';
                img.style.objectFit = 'cover';
                img.id = 'profilePreview';
                img.src = e.target.result;
                avatar.parentNode.replaceChild(img, avatar);
            }
        }
        reader.readAsDataURL(this.files[0]);
    }
});
</script>
