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
        $name  = trim($_POST['name']  ?? '');
        $email = trim($_POST['email'] ?? '');
        $pass  = trim($_POST['pass']  ?? '');
        if (!$name || !$email || !$pass) { $err = 'Semua medan diperlukan.'; }
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $err = 'Emel tidak sah.'; }
        else {
            $st = $conn->prepare("SELECT UserID FROM users WHERE Email=?");
            $st->bind_param("s", $email); $st->execute(); $st->store_result();
            if ($st->num_rows > 0) { $err = 'Emel sudah didaftarkan.'; $st->close(); }
            else {
                $st->close();
                $hashed = password_hash($pass, PASSWORD_DEFAULT);
                $st = $conn->prepare("INSERT INTO users (Name, Email, Password, Role) VALUES (?,?,?,'instructor')");
                $st->bind_param("sss", $name, $email, $hashed);
                $st->execute() ? $msg = "Pengajar \"$name\" dicipta!" : $err = $conn->error;
            }
        }
    }

    elseif ($action === 'edit') {
        $iid   = (int)$_POST['iid'];
        $name  = trim($_POST['name']  ?? '');
        $email = trim($_POST['email'] ?? '');
        $pass  = trim($_POST['pass']  ?? '');
        if (!$name || !$email) { $err = 'Nama dan emel diperlukan.'; }
        else {
            if ($pass !== '') {
                $hashed = password_hash($pass, PASSWORD_DEFAULT);
                $st = $conn->prepare("UPDATE users SET Name=?,Email=?,Password=? WHERE UserID=? AND Role='instructor'");
                $st->bind_param("sssi", $name, $email, $hashed, $iid);
            } else {
                $st = $conn->prepare("UPDATE users SET Name=?,Email=? WHERE UserID=? AND Role='instructor'");
                $st->bind_param("ssi", $name, $email, $iid);
            }
            $st->execute() ? $msg = 'Pengajar dikemaskini!' : $err = $conn->error;
        }
    }

    elseif ($action === 'delete') {
        $iid = (int)$_POST['iid'];
        $st  = $conn->prepare("DELETE FROM users WHERE UserID=? AND Role='instructor'");
        $st->bind_param("i", $iid);
        $st->execute() ? $msg = 'Pengajar dipadam.' : $err = $conn->error;
    }

    elseif ($action === 'approve') {
        $iid = (int)$_POST['iid'];
        $st = $conn->prepare("SELECT Name FROM users WHERE UserID=? AND Role='instructor'");
        $st->bind_param("i", $iid);
        $st->execute();
        $res = $st->get_result()->fetch_assoc();
        $name = $res ? $res['Name'] : 'Pengajar';
        $st->close();

        $st = $conn->prepare("UPDATE users SET IsApproved=1 WHERE UserID=? AND Role='instructor'");
        $st->bind_param("i", $iid);
        if ($st->execute()) {
            $msg = "Akaun pengajar \"$name\" berjaya diluluskan!";
            logActivity($conn, $_SESSION['user_id'], "Meluluskan Pengajar: " . $name);
        } else {
            $err = $conn->error;
        }
        $st->close();
    }

    header('Location: instructors.php?' . ($msg ? 'msg='.urlencode($msg) : 'err='.urlencode($err)));
    exit;
}

$msg = htmlspecialchars($_GET['msg'] ?? '');
$err = htmlspecialchars($_GET['err'] ?? '');

$editId = (int)($_GET['edit'] ?? 0);
$editIn = null;
if ($editId) {
    $st = $conn->prepare("SELECT * FROM users WHERE UserID=? AND Role='instructor'");
    $st->bind_param("i", $editId); $st->execute();
    $editIn = $st->get_result()->fetch_assoc();
}

// Fetch pending instructors
$pending_instructors = [];
$st_pending = $conn->prepare("SELECT * FROM users WHERE Role='instructor' AND IsApproved=0 ORDER BY UserID DESC");
$st_pending->execute();
$res_pending = $st_pending->get_result();
while ($r = $res_pending->fetch_assoc()) $pending_instructors[] = $r;
$st_pending->close();

// Fetch approved instructors + search
$search = trim($_GET['q'] ?? '');
$instructors = [];
$like = "%$search%";
$st = $conn->prepare("SELECT u.*, (SELECT COUNT(*) FROM assignment a WHERE a.InstructorUserID=u.UserID) AS AssignmentCount FROM users u WHERE u.Role='instructor' AND u.IsApproved=1 AND (u.Name LIKE ? OR u.Email LIKE ?) ORDER BY u.UserID DESC");
$st->bind_param("ss", $like, $like);
$st->execute();
$res = $st->get_result();
while ($r = $res->fetch_assoc()) $instructors[] = $r;
$st->close();

// Layout
$role='admin'; $pageName='Urus Pengajar'; $pageTitle='Pengurusan Pengajar';
$activeMenu='Pengajar'; $accentColor='#881337';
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
.btn-crimson   { background:linear-gradient(135deg,#4c0519,#881337); color:#fff; border:none; padding:10px 18px; border-radius:7px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; }
.btn-red    { background:#e53e3e; color:#fff; border:none; padding:6px 10px; border-radius:6px; font-size:11.5px; font-weight:700; cursor:pointer; }
.btn-edit   { background:#fff; color:#881337; border:1.5px solid #fecdd3; padding:6px 10px; border-radius:6px; font-size:11.5px; font-weight:700; text-decoration:none; }
.search-bar { display:flex; gap:8px; margin-bottom:14px; }
.search-bar input { flex:1; padding:9px 12px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; outline:none; }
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
      <i class="fas fa-<?= $editIn ? 'pen':'chalkboard-teacher' ?>" style="color:#881337;"></i>
      <?= $editIn ? 'Sunting Pengajar' : 'Tambah Pengajar Baharu' ?>
      <?php if ($editIn): ?>
        <a href="instructors.php" style="float:right;font-size:12px;color:#718096;font-weight:400;"><i class="fas fa-times"></i> Batal</a>
      <?php endif; ?>
    </h3>
    <form method="POST">
      <input type="hidden" name="action" value="<?= $editIn ? 'edit' : 'create' ?>"/>
      <?php if ($editIn): ?><input type="hidden" name="iid" value="<?= $editIn['UserID'] ?>"/><?php endif; ?>
      <div class="f-field">
        <label>Nama Penuh *</label>
        <input type="text" name="name" value="<?= htmlspecialchars($editIn['Name'] ?? '') ?>" placeholder="Tn. Hj. Ahmad" required/>
      </div>
      <div class="f-field">
        <label>Emel *</label>
        <input type="email" name="email" value="<?= htmlspecialchars($editIn['Email'] ?? '') ?>" placeholder="instructor@example.com" required/>
      </div>
      <div class="f-field">
        <label><?= $editIn ? 'Kata Laluan Baharu' : 'Kata Laluan *' ?> <?= $editIn ? '<span style="color:#a0aec0;font-weight:400;">(biarkan kosong untuk kekalkan)</span>' : '' ?></label>
        <input type="password" name="pass" placeholder="••••••••" <?= $editIn ? '' : 'required' ?>/>
      </div>
      <button type="submit" class="btn-crimson">
        <i class="fas fa-<?= $editIn ? 'save':'plus' ?>"></i>
        <?= $editIn ? 'Kemaskini Pengajar' : 'Cipta Pengajar' ?>
      </button>
    </form>
  </div>

  <!-- RIGHT: Table -->
  <div>
    <?php if (!empty($pending_instructors)): ?>
    <div style="margin-bottom: 24px;">
      <h3 style="font-size:14px; font-weight:700; color:#881337; margin-bottom:12px; display:flex; align-items:center; gap:8px;">
        <i class="fas fa-user-clock"></i> Permohonan Pengajar Baharu
        <span style="background:#fecdd3; color:#881337; font-size:11px; padding:2px 8px; border-radius:10px; font-weight:700;"><?= count($pending_instructors) ?> Menunggu</span>
      </h3>
      <div style="background:#fff; border:1px solid #fecdd3; border-radius:10px; overflow:hidden; box-shadow: 0 4px 12px rgba(136,19,55,0.04);">
        <table class="data-table" style="width:100%;">
          <thead>
            <tr style="background:#fff5f5; border-bottom:1.5px solid #fecdd3;">
              <th>Nama</th><th>Emel</th><th style="text-align:right; padding-right:20px;">Tindakan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pending_instructors as $p): ?>
            <tr>
              <td>
                <div style="display:flex;align-items:center;gap:9px;">
                  <div class="avatar-sm" style="background:linear-gradient(135deg,#db2777,#f43f5e); width:28px; height:28px; font-size:10px; font-weight:700; display:flex; align-items:center; justify-content:center; border-radius:50%; color:#fff;">
                    <?= strtoupper(substr($p['Name'],0,2)) ?>
                  </div>
                  <span style="font-weight:600; font-size:13.5px;"><?= htmlspecialchars($p['Name']) ?></span>
                </div>
              </td>
              <td style="color:#718096; font-size:13px;"><?= htmlspecialchars($p['Email']) ?></td>
              <td style="text-align:right; padding-right:20px; display:flex; align-items:center; justify-content:flex-end; gap:6px; min-height: 50px;">
                <form method="POST" style="margin:0;">
                  <input type="hidden" name="action" value="approve"/>
                  <input type="hidden" name="iid" value="<?= $p['UserID'] ?>"/>
                  <button type="submit" class="btn-crimson" style="padding:6px 12px; font-size:11.5px; display:inline-flex; align-items:center; gap:4px; height:28px; border-radius:6px; cursor:pointer;">
                    <i class="fas fa-check"></i> Luluskan
                  </button>
                </form>
                <form method="POST" style="margin:0;" onsubmit="return confirm('Tolak permohonan pengajar <?= addslashes($p['Name']) ?>?')">
                  <input type="hidden" name="action" value="delete"/>
                  <input type="hidden" name="iid" value="<?= $p['UserID'] ?>"/>
                  <button type="submit" class="btn-red" style="padding:6px 10px; font-size:11.5px; height:28px; display:inline-flex; align-items:center; justify-content:center; border-radius:6px; cursor:pointer; border:none;">
                    <i class="fas fa-times"></i> Tolak
                  </button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
    <form method="GET" class="search-bar">
      <input type="text" name="q" placeholder="Cari dengan nama atau emel..." value="<?= htmlspecialchars($search) ?>"/>
      <button type="submit" class="btn-crimson" style="padding:9px 16px;">Cari</button>
      <?php if ($search): ?><a href="instructors.php" class="btn-edit" style="padding:9px 14px;">Kosongkan</a><?php endif; ?>
    </form>

    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
      <table class="data-table" style="width:100%;">
        <thead>
          <tr>
            <th>ID</th><th>Nama</th><th>Emel</th><th>Tugasan</th><th style="text-align:right;">Tindakan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($instructors)): ?>
          <tr><td colspan="5" style="text-align:center;padding:28px;color:#a0aec0;">Tiada pengajar dijumpai.</td></tr>
          <?php else: ?>
          <?php foreach ($instructors as $i): ?>
          <tr>
            <td style="color:#a0aec0;font-size:12px;">#<?= $i['UserID'] ?></td>
            <td>
              <div style="display:flex;align-items:center;gap:9px;">
                <div class="avatar-sm" style="background:linear-gradient(135deg,#4c0519,#881337);">
                  <?= strtoupper(substr($i['Name'],0,2)) ?>
                </div>
                <span style="font-weight:600;"><?= htmlspecialchars($i['Name']) ?></span>
              </div>
            </td>
            <td style="color:#718096;font-size:13px;"><?= htmlspecialchars($i['Email']) ?></td>
            <td><span class="badge badge-blue"><?= $i['AssignmentCount'] ?></span></td>
            <td style="text-align:right;">
              <a href="instructors.php?edit=<?= $i['UserID'] ?><?= $search?'&q='.urlencode($search):'' ?>" class="btn-edit" style="margin-right:6px;">
                <i class="fas fa-pen"></i> Sunting
              </a>
              <form method="POST" style="display:inline;" onsubmit="return confirm('Padam pengajar <?= addslashes($i['Name']) ?>? Ini juga akan memadamkan pelajaran mereka.')">
                <input type="hidden" name="action" value="delete"/>
                <input type="hidden" name="iid" value="<?= $i['UserID'] ?>"/>
                <button type="submit" class="btn-red"><i class="fas fa-trash"></i></button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
      <div style="padding:10px 16px;font-size:12px;color:#a0aec0;border-top:1px solid #edf2f7;">
        <?= count($instructors) ?> pengajar dijumpai
      </div>
    </div>
  </div>
</div>

<?php include '../includes/layout_bottom.php'; ?>



