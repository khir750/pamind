<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php?role=admin'); exit;
}
$msg = ''; $err = '';

// -- CRUD ------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name     = trim($_POST['name']  ?? '');
        $email    = trim($_POST['email'] ?? '');
        $pass     = trim($_POST['pass']  ?? '');
        $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;

        if (!$name || !$email || !$pass || $courseId <= 0) { $err = 'Semua medan termasuk kelas diperlukan.'; }
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $err = 'Emel tidak sah.'; }
        else {
            $st = $conn->prepare("SELECT UserID FROM users WHERE Email=?");
            $st->bind_param("s", $email); $st->execute(); $st->store_result();
            if ($st->num_rows > 0) { $err = 'Emel sudah didaftarkan.'; $st->close(); }
            else {
                $st->close();
                $hashed = password_hash($pass, PASSWORD_DEFAULT);
                $st = $conn->prepare("INSERT INTO users (Name, Email, Password, Role) VALUES (?,?,?,'student')");
                $st->bind_param("sss", $name, $email, $hashed);
                if ($st->execute()) {
                    $newUserId = $conn->insert_id;
                    $st_enroll = $conn->prepare("INSERT INTO enrollment (UserID, CourseID, EnrollmentDate, Status) VALUES (?, ?, NOW(), 'active')");
                    $st_enroll->bind_param("ii", $newUserId, $courseId);
                    $st_enroll->execute();
                    $st_enroll->close();
                    $msg = "Pelajar \"$name\" dicipta dan didaftarkan kelas!";
                } else {
                    $err = $conn->error;
                }
            }
        }
    }

    elseif ($action === 'edit') {
        $sid      = (int)$_POST['sid'];
        $name     = trim($_POST['name']  ?? '');
        $email    = trim($_POST['email'] ?? '');
        $pass     = trim($_POST['pass']  ?? '');
        $courseId = isset($_POST['course_id']) ? (int)$_POST['course_id'] : 0;

        if (!$name || !$email || $courseId <= 0) { $err = 'Nama, emel, dan kelas diperlukan.'; }
        else {
            if ($pass !== '') {
                $hashed = password_hash($pass, PASSWORD_DEFAULT);
                $st = $conn->prepare("UPDATE users SET Name=?,Email=?,Password=? WHERE UserID=? AND Role='student'");
                $st->bind_param("sssi", $name, $email, $hashed, $sid);
            } else {
                $st = $conn->prepare("UPDATE users SET Name=?,Email=? WHERE UserID=? AND Role='student'");
                $st->bind_param("ssi", $name, $email, $sid);
            }
            if ($st->execute()) {
                // Update or insert enrollment
                $st_check = $conn->prepare("SELECT EnrollmentID FROM enrollment WHERE UserID = ?");
                $st_check->bind_param("i", $sid); $st_check->execute();
                $existing_enroll = $st_check->get_result()->fetch_assoc();
                $st_check->close();
                
                if ($existing_enroll) {
                    $st_up_enroll = $conn->prepare("UPDATE enrollment SET CourseID = ? WHERE UserID = ?");
                    $st_up_enroll->bind_param("ii", $courseId, $sid);
                    $st_up_enroll->execute();
                    $st_up_enroll->close();
                } else {
                    $st_in_enroll = $conn->prepare("INSERT INTO enrollment (UserID, CourseID, EnrollmentDate, Status) VALUES (?, ?, NOW(), 'active')");
                    $st_in_enroll->bind_param("ii", $sid, $courseId);
                    $st_in_enroll->execute();
                    $st_in_enroll->close();
                }
                $msg = 'Pelajar dikemaskini!';
            } else {
                $err = $conn->error;
            }
        }
    }

    elseif ($action === 'delete') {
        $sid = (int)$_POST['sid'];
        
        $st_del_enroll = $conn->prepare("DELETE FROM enrollment WHERE UserID = ?");
        $st_del_enroll->bind_param("i", $sid); $st_del_enroll->execute(); $st_del_enroll->close();
        
        $st  = $conn->prepare("DELETE FROM users WHERE UserID=? AND Role='student'");
        $st->bind_param("i", $sid);
        $st->execute() ? $msg = 'Pelajar dipadam.' : $err = $conn->error;
    }

    header('Location: students.php?' . ($msg ? 'msg='.urlencode($msg) : 'err='.urlencode($err)));
    exit;
}

$msg = htmlspecialchars($_GET['msg'] ?? '');
$err = htmlspecialchars($_GET['err'] ?? '');

$editId = (int)($_GET['edit'] ?? 0);
$editSt = null;
if ($editId) {
    $st = $conn->prepare("SELECT * FROM users WHERE UserID=? AND Role='student'");
    $st->bind_param("i", $editId); $st->execute();
    $editSt = $st->get_result()->fetch_assoc();
    if ($editSt) {
        $st_curr_enroll = $conn->prepare("SELECT CourseID FROM enrollment WHERE UserID = ?");
        $st_curr_enroll->bind_param("i", $editId); $st_curr_enroll->execute();
        $curr_enroll = $st_curr_enroll->get_result()->fetch_assoc();
        $editSt['CourseID'] = $curr_enroll['CourseID'] ?? 0;
        $st_curr_enroll->close();
    }
}

// Fetch active courses for dropdown
$courses = [];
$res_c = $conn->query("SELECT CourseID, CourseTitle FROM course WHERE IsActive=1");
if ($res_c) while ($row = $res_c->fetch_assoc()) $courses[] = $row;

// Fetch students + search
$search = trim($_GET['q'] ?? '');
$students = [];
$sql = "SELECT u.*, c.CourseTitle, c.CourseID 
        FROM users u 
        LEFT JOIN enrollment e ON u.UserID = e.UserID 
        LEFT JOIN course c ON e.CourseID = c.CourseID 
        WHERE u.Role='student' AND (u.Name LIKE ? OR u.Email LIKE ?) 
        ORDER BY u.UserID DESC";
$like = "%$search%";
$st = $conn->prepare($sql);
$st->bind_param("ss", $like, $like);
$st->execute();
$res = $st->get_result();
while ($r = $res->fetch_assoc()) $students[] = $r;

// Layout
$role='admin'; $pageName='Urus Pelajar'; $pageTitle='Pengurusan Pelajar';
$activeMenu='Pelajar'; $accentColor='#881337';
$accentGrad='linear-gradient(135deg,#4c0519,#881337)';
$accentRgb  = '136,19,55';
$menuItems  = [
    'Utama' => [
        ['label'=>'Papan Pemuka',   'icon'=>'fas fa-chart-pie',         'href'=>'dashboard.php'],
        ['label'=>'Pelajar',    'icon'=>'fas fa-user-graduate',     'href'=>'students.php'],
        ['label'=>'Pengajar', 'icon'=>'fas fa-chalkboard-teacher','href'=>'instructors.php'],
    ],
    'Sistem' => [
        ['label'=>'Log Aktiviti','icon'=>'fas fa-clock-rotate-left', 'href'=>'activity.php'],
        ['label'=>'Forum Perbincangan',  'icon'=>'fas fa-comments',          'href'=>'discussion.php'],
    ],
];
include '../includes/layout_top.php';
?>
<style>
.crud-g { display:grid; grid-template-columns:340px 1fr; gap:20px; align-items:start; }
.form-card { background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:22px; }
.form-card h3 { font-size:14px; font-weight:700; color:#1a202c; margin-bottom:16px; padding-bottom:10px; border-bottom:1px solid #edf2f7; }
.f-field { margin-bottom:13px; }
.f-field label { display:block; font-size:11.5px; font-weight:700; color:#4a5568; text-transform:uppercase; letter-spacing:.4px; margin-bottom:6px; }
.f-field input { width:100%; padding:9px 12px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; color:#1a202c; outline:none; transition:.15s; }
.f-field input:focus { border-color:#881337; box-shadow:0 0 0 3px rgba(136,19,55,.08); }
.btn-crimson { background:linear-gradient(135deg,#4c0519,#881337); color:#fff; border:none; padding:10px 18px; border-radius:7px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; }
.btn-red  { background:#e53e3e; color:#fff; border:none; padding:6px 10px; border-radius:6px; font-size:11.5px; font-weight:700; cursor:pointer; }
.btn-edit { background:#fff; color:#881337; border:1.5px solid #fecdd3; padding:6px 10px; border-radius:6px; font-size:11.5px; font-weight:700; text-decoration:none; }
.search-bar { display:flex; gap:8px; margin-bottom:14px; }
.search-bar input { flex:1; padding:9px 12px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; color:#1a202c; outline:none; }
.search-bar input:focus { border-color:#881337; }
.alert-ok  { background:#eff6ff; border:1px solid #bfdbfe; color:#2563eb; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
.alert-err { background:#fff5f5; border:1px solid #fed7d7; color:#c53030; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
@media(max-width:860px){.crud-g{grid-template-columns:1fr}}
</style>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= $err ?></div><?php endif; ?>

<div class="crud-g">
  <!-- LEFT: Form -->
  <div class="form-card">
    <h3>
      <i class="fas fa-<?= $editSt ? 'pen':'user-plus' ?>" style="color:#881337;"></i>
      <?= $editSt ? 'Sunting Pelajar' : 'Tambah Pelajar Baharu' ?>
      <?php if ($editSt): ?>
        <a href="students.php" style="float:right;font-size:12px;color:#718096;font-weight:400;"><i class="fas fa-times"></i> Batal</a>
      <?php endif; ?>
    </h3>
    <form method="POST">
      <input type="hidden" name="action" value="<?= $editSt ? 'edit' : 'create' ?>"/>
      <?php if ($editSt): ?><input type="hidden" name="sid" value="<?= $editSt['UserID'] ?>"/><?php endif; ?>
      <div class="f-field">
        <label>Nama Penuh *</label>
        <input type="text" name="name" value="<?= htmlspecialchars($editSt['Name'] ?? '') ?>" placeholder="Ahmad bin Ali" required/>
      </div>
      <div class="f-field">
        <label>Emel *</label>
        <input type="email" name="email" value="<?= htmlspecialchars($editSt['Email'] ?? '') ?>" placeholder="student@example.com" required/>
      </div>
      <div class="f-field">
        <label><?= $editSt ? 'Kata Laluan Baharu' : 'Kata Laluan *' ?> <?= $editSt ? '<span style="color:#a0aec0;font-weight:400;">(biarkan kosong untuk kekalkan)</span>' : '' ?></label>
        <input type="password" name="pass" placeholder="••••••••" <?= $editSt ? '' : 'required' ?>/>
      </div>
      <div class="f-field">
        <label>Kelas / Kursus *</label>
        <select name="course_id" required style="width:100%; padding:9px 12px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; color:#1a202c; outline:none; background:#ffffff;">
          <option value="">-- Pilih Kelas --</option>
          <?php foreach ($courses as $cOption): ?>
            <option value="<?= $cOption['CourseID'] ?>" <?= (isset($editSt['CourseID']) && $editSt['CourseID'] == $cOption['CourseID']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($cOption['CourseTitle']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="btn-crimson">
        <i class="fas fa-<?= $editSt ? 'save':'user-plus' ?>"></i>
        <?= $editSt ? 'Kemaskini Pelajar' : 'Cipta Pelajar' ?>
      </button>
    </form>
  </div>

  <!-- RIGHT: Table -->
  <div>
    <form method="GET" class="search-bar">
      <input type="text" name="q" placeholder="Cari dengan nama atau emel..." value="<?= htmlspecialchars($search) ?>"/>
      <button type="submit" class="btn-crimson" style="padding:9px 16px;">Cari</button>
      <?php if ($search): ?><a href="students.php" class="btn-edit" style="padding:9px 14px;">Kosongkan</a><?php endif; ?>
    </form>

    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
      <table class="data-table" style="width:100%;">
        <thead>
          <tr>
            <th>ID</th><th>Nama</th><th>Kelas</th><th>Emel</th><th style="text-align:right;">Tindakan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($students)): ?>
          <tr><td colspan="5" style="text-align:center;padding:28px;color:#a0aec0;">Tiada pelajar dijumpai.</td></tr>
          <?php else: ?>
          <?php foreach ($students as $s): ?>
          <tr>
            <td style="color:#a0aec0;font-size:12px;">#<?= $s['UserID'] ?></td>
            <td>
              <div style="display:flex;align-items:center;gap:9px;">
                <div class="avatar-sm" style="background:linear-gradient(135deg,#4c0519,#881337);">
                  <?= strtoupper(substr($s['Name'],0,2)) ?>
                </div>
                <span style="font-weight:600;"><?= htmlspecialchars($s['Name']) ?></span>
              </div>
            </td>
            <td style="color:#4a5568;font-size:13px;font-weight:600;"><?= htmlspecialchars($s['CourseTitle'] ?? 'Tiada Kelas') ?></td>
            <td style="color:#718096;font-size:13px;"><?= htmlspecialchars($s['Email']) ?></td>
            <td style="text-align:right;">
              <a href="students.php?edit=<?= $s['UserID'] ?><?= $search?'&q='.urlencode($search):'' ?>" class="btn-edit" style="margin-right:6px;">
                <i class="fas fa-pen"></i> Sunting
              </a>
              <form method="POST" style="display:inline;" onsubmit="return confirm('Padam pelajar <?= addslashes($s['Name']) ?>?')">
                <input type="hidden" name="action" value="delete"/>
                <input type="hidden" name="sid" value="<?= $s['UserID'] ?>"/>
                <button type="submit" class="btn-red"><i class="fas fa-trash"></i></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
      <div style="padding:10px 16px;font-size:12px;color:#a0aec0;border-top:1px solid #edf2f7;">
        <?= count($students) ?> pelajar dijumpai
      </div>
    </div>
  </div>
</div>

<?php include '../includes/layout_bottom.php'; ?>



