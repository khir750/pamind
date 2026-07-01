<?php
session_start();
require_once '../auth/db.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor');
    exit;
}

$instructorId = (int)$_SESSION['user_id'];
$msg = $_GET['msg'] ?? '';
$err = $_GET['err'] ?? '';

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'create_notif') {
        $title = trim($_POST['title'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $type = $_POST['type'] ?? 'notice';
        $targetAudience = $_POST['target_audience'] ?? 'all';
        $targetUserId = null;
        if ($targetAudience === 'user') {
            $targetUserId = (int)($_POST['target_user_id'] ?? 0);
        }
        $isUrgent = isset($_POST['is_urgent']) ? 1 : 0;
        
        if ($title === '') {
            $err = 'Tajuk pengumuman diperlukan.';
        } elseif ($message === '') {
            $err = 'Mesej pengumuman diperlukan.';
        } else {
            $stmt = $conn->prepare("INSERT INTO notification (Title, Message, Type, SenderUserID, TargetAudience, TargetUserID, IsUrgent) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssiisi", $title, $message, $type, $instructorId, $targetAudience, $targetUserId, $isUrgent);
            if ($stmt->execute()) {
                $msg = 'Pengumuman berjaya dicipta!';
            } else {
                $err = 'Gagal mencipta pengumuman: ' . $conn->error;
            }
            $stmt->close();
        }
    } elseif ($_POST['action'] === 'edit_notif') {
        $notifId = (int)($_POST['notification_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $type = $_POST['type'] ?? 'notice';
        $targetAudience = $_POST['target_audience'] ?? 'all';
        $targetUserId = null;
        if ($targetAudience === 'user') {
            $targetUserId = (int)($_POST['target_user_id'] ?? 0);
        }
        $isUrgent = isset($_POST['is_urgent']) ? 1 : 0;
        
        // Check if the notification belongs to this instructor
        $checkStmt = $conn->prepare("SELECT SenderUserID FROM notification WHERE NotificationID = ?");
        $checkStmt->bind_param("i", $notifId);
        $checkStmt->execute();
        $checkStmt->bind_result($senderId);
        $checkStmt->fetch();
        $checkStmt->close();
        
        if ($senderId === $instructorId) {
            if ($title === '') {
                $err = 'Tajuk pengumuman diperlukan.';
            } elseif ($message === '') {
                $err = 'Mesej pengumuman diperlukan.';
            } else {
                $stmt = $conn->prepare("UPDATE notification SET Title = ?, Message = ?, Type = ?, TargetAudience = ?, TargetUserID = ?, IsUrgent = ? WHERE NotificationID = ?");
                $stmt->bind_param("ssssiii", $title, $message, $type, $targetAudience, $targetUserId, $isUrgent, $notifId);
                if ($stmt->execute()) {
                    $msg = 'Pengumuman berjaya dikemaskini!';
                } else {
                    $err = 'Gagal mengemaskini pengumuman: ' . $conn->error;
                }
                $stmt->close();
            }
        } else {
            $err = 'Tindakan tidak dibenarkan.';
        }
    } elseif ($_POST['action'] === 'delete_notif') {
        $notifId = (int)($_POST['notification_id'] ?? 0);
        
        // Check if the notification belongs to this instructor
        $checkStmt = $conn->prepare("SELECT SenderUserID FROM notification WHERE NotificationID = ?");
        $checkStmt->bind_param("i", $notifId);
        $checkStmt->execute();
        $checkStmt->bind_result($senderId);
        $checkStmt->fetch();
        $checkStmt->close();
        
        if ($senderId === $instructorId) {
            // First delete read receipts
            $conn->query("DELETE FROM notification_read WHERE NotificationID = $notifId");
            // Then delete the notification
            $delStmt = $conn->prepare("DELETE FROM notification WHERE NotificationID = ?");
            $delStmt->bind_param("i", $notifId);
            if ($delStmt->execute()) {
                $msg = 'Pengumuman berjaya dipadam.';
            } else {
                $err = 'Gagal memadam pengumuman: ' . $conn->error;
            }
            $delStmt->close();
        } else {
            $err = 'Tindakan tidak dibenarkan.';
        }
    }
    header('Location: notifications.php' . ($msg ? '?msg='.urlencode($msg) : '?err='.urlencode($err)));
    exit;
}

// Fetch notification to edit if edit_id is passed
$editNotif = null;
$editId = (int)($_GET['edit_id'] ?? 0);
if ($editId > 0) {
    $stmt = $conn->prepare("SELECT * FROM notification WHERE NotificationID = ? AND SenderUserID = ?");
    $stmt->bind_param("ii", $editId, $instructorId);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $res->num_rows > 0) {
        $editNotif = $res->fetch_assoc();
    }
    $stmt->close();
}

// Fetch all students for specific target dropdown
$students = [];
$resStudents = $conn->query("SELECT UserID, Name FROM users WHERE Role = 'student' ORDER BY Name ASC");
if ($resStudents) {
    while ($row = $resStudents->fetch_assoc()) {
        $students[] = $row;
    }
}

// Fetch sent notifications
$sentNotifications = [];
$stmt = $conn->prepare("
    SELECT n.*, u.Name AS TargetUserName
    FROM notification n
    LEFT JOIN users u ON n.TargetUserID = u.UserID
    WHERE n.SenderUserID = ?
    ORDER BY n.CreatedDate DESC
");
$stmt->bind_param("i", $instructorId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $sentNotifications[] = $row;
}
$stmt->close();

$role = 'instructor';
$pageName = 'Pengumuman & Notifikasi';
$pageTitle = 'Urus Pengumuman & Notifikasi';
$activeMenu = 'Pengumuman';
$accentColor = '#2563eb';
$accentGrad = 'linear-gradient(135deg,#1e3a8a,#2563eb)';
$accentRgb = '37,99,235';

include '../includes/layout_top.php';
?>
<style>
.notif-layout { display: grid; grid-template-columns: 350px 1fr; gap: 20px; align-items: start; }
.form-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 22px; margin-bottom: 14px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
.form-card h3 { font-size: 14px; font-weight: 700; color: #1a202c; margin-bottom: 14px; padding-bottom: 10px; border-bottom: 1px solid #edf2f7; }
.f-field { margin-bottom: 14px; }
.f-field label { display: block; font-size: 11px; font-weight: 700; color: #4a5568; text-transform: uppercase; letter-spacing: .4px; margin-bottom: 5px; }
.f-field input[type="text"], .f-field select, .f-field textarea { width: 100%; padding: 10px 12px; border: 1.5px solid #e2e8f0; border-radius: 8px; font-family: inherit; font-size: 13.5px; color: #1a202c; outline: none; transition: .15s; }
.f-field textarea { resize: vertical; min-height: 80px; }
.f-field input:focus, .f-field select:focus, .f-field textarea:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(var(--accent-rgb), 0.1); }
.checkbox-field { display: flex; align-items: center; gap: 8px; cursor: pointer; user-select: none; }
.checkbox-field input { width: 16px; height: 16px; cursor: pointer; }
.checkbox-field span { font-size: 12.5px; font-weight: 600; color: #4a5568; }
.btn-blue { background: linear-gradient(135deg,#1e3a8a,#2563eb); color: #fff; border: none; padding: 10px 18px; border-radius: 8px; font-family: inherit; font-size: 13px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: opacity 0.2s; }
.btn-blue:hover { opacity: 0.9; }
.btn-edit { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; padding: 6px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 4px; transition: all 0.2s; }
.btn-edit:hover { background: #2563eb; color: #fff; }
.btn-red { background: #fee2e2; color: #ef4444; border: 1px solid #fca5a5; padding: 6px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 700; cursor: pointer; transition: all 0.2s; }
.btn-red:hover { background: #ef4444; color: #fff; }
.btn-gray { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; padding: 10px 18px; border-radius: 8px; font-family: inherit; font-size: 13px; font-weight: 700; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; transition: all 0.2s; }
.btn-gray:hover { background: #cbd5e1; color: #1e293b; }
.card-row { display: flex; align-items: center; gap: 14px; padding: 14px 18px; border-bottom: 1px solid #edf2f7; font-size: 13px; transition: background 0.2s; }
.card-row:hover { background: #fafbfe; }
.alert-ok { background: #eff6ff; border: 1px solid #bfdbfe; color: #2563eb; padding: 10px 14px; border-radius: 8px; font-size: 13px; margin-bottom: 14px; display: flex; align-items: center; gap: 8px; }
.alert-err { background: #fff5f5; border: 1px solid #fed7d7; color: #c53030; padding: 10px 14px; border-radius: 8px; font-size: 13px; margin-bottom: 14px; display: flex; align-items: center; gap: 8px; }
.badge { font-size: 10px; padding: 2px 6px; border-radius: 12px; font-weight: bold; text-transform: uppercase; }
.badge-notice { background: #e0f2fe; color: #0369a1; }
.badge-assignment { background: #f5f3ff; color: #6d28d9; }
.badge-exam { background: #fef2f2; color: #b91c1c; }
.badge-urgent { background: #fee2e2; color: #ef4444; border: 1px solid #fca5a5; }
@media(max-width: 900px) { .notif-layout { grid-template-columns: 1fr; } }
</style>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="notif-layout">
  <!-- LEFT: Creation/Edit Form -->
  <div>
    <div class="form-card">
      <h3>
        <?php if ($editNotif): ?>
          <i class="fas fa-edit" style="color:var(--accent);"></i> Sunting Pengumuman
        <?php else: ?>
          <i class="fas fa-bullhorn" style="color:var(--accent);"></i> Cipta Pengumuman Baru
        <?php endif; ?>
      </h3>
      
      <form method="POST" action="notifications.php">
        <?php if ($editNotif): ?>
          <input type="hidden" name="action" value="edit_notif"/>
          <input type="hidden" name="notification_id" value="<?= $editNotif['NotificationID'] ?>"/>
        <?php else: ?>
          <input type="hidden" name="action" value="create_notif"/>
        <?php endif; ?>
        
        <div class="f-field">
          <label>Tajuk Pengumuman</label>
          <input type="text" name="title" required value="<?= htmlspecialchars($editNotif['Title'] ?? '') ?>" placeholder="cth. Tugasan Baru Diterbitkan"/>
        </div>
        
        <div class="f-field">
          <label>Mesej Pengumuman</label>
          <textarea name="message" required placeholder="Tulis mesej pengumuman di sini..."><?= htmlspecialchars($editNotif['Message'] ?? '') ?></textarea>
        </div>
        
        <div class="f-field">
          <label>Jenis Pengumuman</label>
          <select name="type">
            <option value="notice" <?= (isset($editNotif) && $editNotif['Type'] === 'notice') ? 'selected' : '' ?>>Notis Am</option>
            <option value="assignment" <?= (isset($editNotif) && $editNotif['Type'] === 'assignment') ? 'selected' : '' ?>>Tugasan</option>
            <option value="exam" <?= (isset($editNotif) && $editNotif['Type'] === 'exam') ? 'selected' : '' ?>>Ujian / Peperiksaan</option>
          </select>
        </div>
        
        <div class="f-field">
          <label>Sasaran Penerima</label>
          <select name="target_audience" id="targetAudience" onchange="toggleStudentSelector()">
            <option value="all" <?= (isset($editNotif) && $editNotif['TargetAudience'] === 'all') ? 'selected' : '' ?>>Semua Pengguna</option>
            <option value="student" <?= (isset($editNotif) && $editNotif['TargetAudience'] === 'student') ? 'selected' : '' ?>>Pelajar Sahaja</option>
            <option value="instructor" <?= (isset($editNotif) && $editNotif['TargetAudience'] === 'instructor') ? 'selected' : '' ?>>Pengajar Sahaja</option>
            <option value="user" <?= (isset($editNotif) && $editNotif['TargetAudience'] === 'user') ? 'selected' : '' ?>>Pelajar Spesifik</option>
          </select>
        </div>
        
        <div class="f-field" id="studentSelectorWrapper" style="display: <?= (isset($editNotif) && $editNotif['TargetAudience'] === 'user') ? 'block' : 'none' ?>;">
          <label>Pilih Pelajar</label>
          <select name="target_user_id">
            <?php foreach ($students as $student): ?>
              <option value="<?= $student['UserID'] ?>" <?= (isset($editNotif) && (int)$editNotif['TargetUserID'] === (int)$student['UserID']) ? 'selected' : '' ?>><?= htmlspecialchars($student['Name']) ?> (ID: <?= $student['UserID'] ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="f-field" style="margin-top: 18px; margin-bottom: 20px;">
          <label class="checkbox-field">
            <input type="checkbox" name="is_urgent" value="1" <?= (isset($editNotif) && $editNotif['IsUrgent']) ? 'checked' : '' ?>/>
            <span>Tandakan sebagai Penting (Urgent)</span>
          </label>
        </div>
        
        <div style="display: flex; gap: 8px;">
          <button type="submit" class="btn-blue">
            <?php if ($editNotif): ?>
              <i class="fas fa-save"></i> Kemaskini Pengumuman
            <?php else: ?>
              <i class="fas fa-paper-plane"></i> Hantar Pengumuman
            <?php endif; ?>
          </button>
          <?php if ($editNotif): ?>
            <a href="notifications.php" class="btn-gray"><i class="fas fa-times"></i> Batal</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>

  <!-- RIGHT: Past Sent Notifications -->
  <div style="display:flex; flex-direction:column; gap:20px;">
    <div class="form-card" style="padding:0; overflow:hidden;">
      <div style="padding:16px 20px; border-bottom:1px solid #edf2f7; display:flex; align-items:center; justify-content:space-between; background:#fafbfc;">
        <span style="font-size:14px; font-weight:700; color:#1a202c;"><i class="fas fa-history" style="color:var(--accent);"></i> Pengumuman Yang Dihantar (<?= count($sentNotifications) ?>)</span>
      </div>
      
      <?php if (empty($sentNotifications)): ?>
        <div style="text-align:center; padding:40px; color:#a0aec0; font-size:13.5px;">
          <i class="far fa-bell-slash" style="font-size: 24px; margin-bottom: 10px; display:block; color:#cbd5e1;"></i>
          Tiada rekod pengumuman dihantar lagi.
        </div>
      <?php else: ?>
        <?php foreach ($sentNotifications as $notif): 
          $badgeClass = 'badge-notice';
          $badgeLabel = 'Notis';
          if ($notif['Type'] === 'assignment') {
              $badgeClass = 'badge-assignment';
              $badgeLabel = 'Tugasan';
          } elseif ($notif['Type'] === 'exam') {
              $badgeClass = 'badge-exam';
              $badgeLabel = 'Ujian';
          }
          
          $audienceLabel = 'Semua Pengguna';
          if ($notif['TargetAudience'] === 'student') {
              $audienceLabel = 'Pelajar';
          } elseif ($notif['TargetAudience'] === 'instructor') {
              $audienceLabel = 'Pengajar';
          } elseif ($notif['TargetAudience'] === 'user') {
              $audienceLabel = 'Pelajar: ' . ($notif['TargetUserName'] ?? 'ID ' . $notif['TargetUserID']);
          }
        ?>
          <div class="card-row">
            <div style="width:40px; height:40px; background:#eff6ff; color:var(--accent); border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:18px; flex-shrink:0;">
              <i class="fas <?= $notif['Type'] === 'assignment' ? 'fa-tasks' : ($notif['Type'] === 'exam' ? 'fa-file-signature' : 'fa-bullhorn') ?>"></i>
            </div>
            <div style="flex:1; min-width:0;">
              <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                <span style="font-weight:700; color:#1a202c; font-size:13.5px;"><?= htmlspecialchars($notif['Title']) ?></span>
                <span class="badge <?= $badgeClass ?>"><?= $badgeLabel ?></span>
                <?php if ($notif['IsUrgent']): ?>
                  <span class="badge badge-urgent">Penting</span>
                <?php endif; ?>
              </div>
              <div style="font-size:12.5px; color:#4a5568; line-height:1.4; margin-bottom:6px;"><?= htmlspecialchars($notif['Message']) ?></div>
              <div style="font-size:11px; color:#718096; display:flex; gap:12px; flex-wrap:wrap;">
                <span>Penerima: <strong><?= $audienceLabel ?></strong></span>
                <span>Tarikh: <strong><?= date('d/m/Y H:i', strtotime($notif['CreatedDate'])) ?></strong></span>
              </div>
            </div>
            <div style="flex-shrink:0; display:flex; gap:8px; align-items:center;">
              <a href="notifications.php?edit_id=<?= $notif['NotificationID'] ?>" class="btn-edit"><i class="fas fa-edit"></i> Edit</a>
              <form method="POST" action="notifications.php" onsubmit="return confirm('Padam pengumuman ini? Tindakan ini tidak boleh diundurkan.')" style="margin:0;">
                <input type="hidden" name="action" value="delete_notif"/>
                <input type="hidden" name="notification_id" value="<?= $notif['NotificationID'] ?>"/>
                <button type="submit" class="btn-red"><i class="fas fa-trash"></i> Padam</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
function toggleStudentSelector() {
    const audience = document.getElementById('targetAudience').value;
    const wrapper = document.getElementById('studentSelectorWrapper');
    if (audience === 'user') {
        wrapper.style.display = 'block';
    } else {
        wrapper.style.display = 'none';
    }
}
</script>

<?php include '../includes/layout_bottom.php'; ?>
