<?php
session_start();
require_once '../auth/db.php';
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'instructor') {
    header('Location: ../login.php?role=instructor'); exit;
}
$msg = ''; $err = '';

// -- CRUD: Games and Cards -------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_game') {
        $title = trim($_POST['title'] ?? '');
        $type  = trim($_POST['type']  ?? 'anagram');
        $desc  = trim($_POST['desc']  ?? '');
        $active= isset($_POST['active']) ? 1 : 0;
        if (!$title) { $err = 'Game title required.'; }
        else {
            $st = $conn->prepare("INSERT INTO game (GameTitle,GameType,Description,IsActive) VALUES (?,?,?,?)");
            $st->bind_param("sssi",$title,$type,$desc,$active);
            $st->execute() ? $msg='Game created!' : $err=$conn->error;
        }
    }
    elseif ($action === 'edit_game') {
        $gid   = (int)$_POST['gid'];
        $title = trim($_POST['title'] ?? '');
        $desc  = trim($_POST['desc']  ?? '');
        $active= isset($_POST['active']) ? 1 : 0;
        $st = $conn->prepare("UPDATE game SET GameTitle=?,Description=?,IsActive=? WHERE GameID=?");
        $st->bind_param("ssii",$title,$desc,$active,$gid);
        $st->execute() ? $msg='Game updated!' : $err=$conn->error;
    }
    elseif ($action === 'delete_game') {
        $gid = (int)$_POST['gid'];
        $st  = $conn->prepare("DELETE FROM game WHERE GameID=?");
        $st->bind_param("i",$gid);
        $st->execute() ? $msg='Game deleted.' : $err=$conn->error;
    }
    elseif ($action === 'add_card') {
        $gid   = (int)$_POST['gid'];
        $front = trim($_POST['front'] ?? '');
        $back  = trim($_POST['back']  ?? '');
        $isTrue= strlen($_POST['is_true'] ?? '') ? (int)$_POST['is_true'] : null;
        if (!$front || !$back) { $err='Both front and back are required.'; }
        else {
            $st = $conn->prepare("INSERT INTO game_card (GameID,Front,Back,IsTrue) VALUES (?,?,?,?)");
            $st->bind_param("issi",$gid,$front,$back,$isTrue);
            $st->execute() ? $msg='Card added!' : $err=$conn->error;
        }
    }
    elseif ($action === 'delete_card') {
        $cid = (int)$_POST['card_id'];
        $st  = $conn->prepare("DELETE FROM game_card WHERE CardID=?");
        $st->bind_param("i",$cid);
        $st->execute() ? $msg='Card deleted.' : $err=$conn->error;
    }
    elseif ($action === 'edit_card') {
        $cid   = (int)$_POST['card_id'];
        $front = trim($_POST['front'] ?? '');
        $back  = trim($_POST['back']  ?? '');
        $isTrue= strlen($_POST['is_true'] ?? '') ? (int)$_POST['is_true'] : null;
        $st = $conn->prepare("UPDATE game_card SET Front=?,Back=?,IsTrue=? WHERE CardID=?");
        $st->bind_param("ssii",$front,$back,$isTrue,$cid);
        $st->execute() ? $msg='Card updated!' : $err=$conn->error;
    }

    header('Location: games.php?gid='.($_POST['gid']??'').($msg?'&msg='.urlencode($msg):'&err='.urlencode($err)));
    exit;
}

$msg = htmlspecialchars($_GET['msg'] ?? '');
$err = htmlspecialchars($_GET['err'] ?? '');
$selGid = (int)($_GET['gid'] ?? 0);
$editGid= (int)($_GET['edit_game'] ?? 0);

// Fetch all games
$games = [];
$res = $conn->query("SELECT g.*, (SELECT COUNT(*) FROM game_card gc WHERE gc.GameID=g.GameID) AS CardCount, (SELECT COUNT(*) FROM game_session gs WHERE gs.GameID=g.GameID) AS PlayCount FROM game g ORDER BY g.GameID");
if ($res) while ($r = $res->fetch_assoc()) $games[] = $r;

// Selected game + its cards
$selGame  = null; $cards = [];
if ($selGid) {
    $st = $conn->prepare("SELECT * FROM game WHERE GameID=?");
    $st->bind_param("i",$selGid); $st->execute();
    $selGame = $st->get_result()->fetch_assoc();

    $st2 = $conn->prepare("SELECT * FROM game_card WHERE GameID=? ORDER BY SortOrder, CardID");
    $st2->bind_param("i",$selGid); $st2->execute();
    $res2 = $st2->get_result();
    while ($r = $res2->fetch_assoc()) $cards[] = $r;
}
$editGame = null;
if ($editGid) {
    $st = $conn->prepare("SELECT * FROM game WHERE GameID=?");
    $st->bind_param("i",$editGid); $st->execute();
    $editGame = $st->get_result()->fetch_assoc();
}

// Layout
$role='instructor'; $pageName='Urus Permainan'; $pageTitle='Pengurus Permainan';
$activeMenu='Permainan'; $accentColor='#2b6cb0';
$accentGrad='linear-gradient(135deg,#2c5282,#2b6cb0)';
$accentRgb  = '43,108,176';
$menuItems  = [
    'Pembelajaran' => [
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
    ],
    'Bilik Darjah' => [
        ['label'=>'Urus Ujian',  'icon'=>'fas fa-clipboard-question', 'href'=>'tests.php'],
        ['label'=>'Permainan',        'icon'=>'fas fa-gamepad',          'href'=>'games.php'],
        ['label'=>'Laporan Pelajar','icon'=>'fas fa-file-pdf',       'href'=>'reports.php'],
    ],
];

include '../includes/layout_top.php';
?>
<style>
.gm-layout { display:grid; grid-template-columns:320px 1fr; gap:20px; align-items:start; }
.form-card { background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:22px; margin-bottom:14px; }
.form-card h3 { font-size:13.5px; font-weight:700; color:#1a202c; margin-bottom:14px; padding-bottom:10px; border-bottom:1px solid #edf2f7; }
.f-field { margin-bottom:12px; }
.f-field label { display:block; font-size:11px; font-weight:700; color:#4a5568; text-transform:uppercase; letter-spacing:.4px; margin-bottom:5px; }
.f-field input,.f-field textarea,.f-field select { width:100%; padding:9px 12px; border:1.5px solid #e2e8f0; border-radius:7px; font-family:inherit; font-size:13.5px; color:#1a202c; outline:none; transition:.15s; }
.f-field input:focus,.f-field textarea:focus,.f-field select:focus { border-color:#2b6cb0; }
.f-field textarea { min-height:70px; resize:vertical; }
.btn-blue { background:linear-gradient(135deg,#2c5282,#2b6cb0); color:#fff; border:none; padding:9px 16px; border-radius:7px; font-family:inherit; font-size:13px; font-weight:700; cursor:pointer; }
.btn-red  { background:#e53e3e; color:#fff; border:none; padding:6px 10px; border-radius:6px; font-size:11.5px; font-weight:700; cursor:pointer; }
.btn-outline { background:#fff; color:#2b6cb0; border:1.5px solid #bee3f8; padding:6px 10px; border-radius:6px; font-size:11.5px; font-weight:700; text-decoration:none; display:inline-flex; align-items:center; gap:5px; }
.game-row { padding:12px 14px; border-bottom:1px solid #edf2f7; display:flex; align-items:center; gap:10px; cursor:pointer; }
.game-row:hover { background:#f7fafc; }
.game-row.active { background:#ebf8ff; border-left:3px solid #2b6cb0; }
.type-pill { font-size:10px; font-weight:800; padding:2px 7px; border-radius:4px; text-transform:uppercase; }
.type-flashcard  { background:#eff6ff; color:#2563eb; border:1px solid #bfdbfe; }
.type-speedquiz  { background:#fffbeb; color:#b7791f; border:1px solid #fde68a; }
.type-wordmatch  { background:#ebf8ff; color:#2b6cb0; border:1px solid #bee3f8; }
.type-anagram    { background:#fef3c7; color:#d97706; border:1px solid #fde68a; }
.type-memory     { background:#e0e7ff; color:#4f46e5; border:1px solid #c7d2fe; }
.card-row { display:flex; align-items:flex-start; gap:10px; padding:10px 14px; border-bottom:1px solid #edf2f7; font-size:13px; }
.card-front { font-weight:600; color:#1a202c; flex:1; }
.card-back  { color:#718096; font-size:12.5px; flex:1; }
.alert-ok  { background:#eff6ff; border:1px solid #bfdbfe; color:#2563eb; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
.alert-err { background:#fff5f5; border:1px solid #fed7d7; color:#c53030; padding:10px 14px; border-radius:7px; font-size:13px; margin-bottom:14px; }
@media(max-width:860px){.gm-layout{grid-template-columns:1fr}}
</style>

<?php if ($msg): ?><div class="alert-ok"><i class="fas fa-check-circle"></i> <?= $msg ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert-err"><i class="fas fa-circle-exclamation"></i> <?= $err ?></div><?php endif; ?>

<div class="gm-layout">
  <!-- LEFT -->
  <div>
    <!-- Create / Edit game form -->
    <div class="form-card">
      <h3><i class="fas fa-<?= $editGame?'pen':'plus' ?>" style="color:#2b6cb0;"></i>
        <?= $editGame ? 'Sunting Permainan' : 'Cipta Permainan Baharu' ?>
        <?php if ($editGame): ?><a href="games.php" style="float:right;font-size:11px;color:#a0aec0;">Batal</a><?php endif; ?>
      </h3>
      <form method="POST">
        <input type="hidden" name="action" value="<?= $editGame ? 'edit_game' : 'create_game' ?>"/>
        <?php if ($editGame): ?><input type="hidden" name="gid" value="<?= $editGame['GameID'] ?>"/><?php endif; ?>
        <div class="f-field">
          <label>Tajuk Permainan *</label>
          <input type="text" name="title" value="<?= htmlspecialchars($editGame['GameTitle'] ?? '') ?>" required/>
        </div>
        <?php if (!$editGame): ?>
        <div class="f-field">
          <label>Jenis Permainan</label>
          <select name="type">
            <option value="anagram">Penyusun Kata (Anagram)</option>
            <option value="memory">Padanan Memori (Memory Match)</option>
          </select>
        </div>
        <?php endif; ?>
        <div class="f-field">
          <label>Penerangan</label>
          <textarea name="desc"><?= htmlspecialchars($editGame['Description'] ?? '') ?></textarea>
        </div>
        <label style="display:flex;align-items:center;gap:8px;font-size:13px;cursor:pointer;margin-bottom:12px;">
          <input type="checkbox" name="active" value="1" <?= ($editGame['IsActive']??1)?'checked':'' ?> style="width:auto;"/> Aktif (kelihatan kepada pelajar)
        </label>
        <button type="submit" class="btn-blue"><i class="fas fa-<?= $editGame?'save':'plus' ?>"></i> <?= $editGame?'Kemaskini':'Cipta' ?></button>
      </form>
    </div>

    <!-- Game list -->
    <div class="form-card" style="padding:0;overflow:hidden;">
      <div style="padding:14px 16px;border-bottom:1px solid #edf2f7;font-size:13px;font-weight:700;color:#1a202c;background:#fafbfc;">
        <i class="fas fa-gamepad" style="color:#2b6cb0;"></i> Semua Permainan (<?= count($games) ?>)
      </div>
      <?php foreach ($games as $g): ?>
      <div class="game-row <?= $selGid==$g['GameID']?'active':'' ?>">
        <span class="type-pill type-<?= $g['GameType'] ?>"><?= str_replace(['flashcard','speedquiz','wordmatch','anagram','memory'],['FC','TF','WM','AG','MM'],$g['GameType']) ?></span>
        <div style="flex:1;">
          <a href="games.php?gid=<?= $g['GameID'] ?>" style="font-weight:600;font-size:13px;color:#1a202c;text-decoration:none;"><?= htmlspecialchars($g['GameTitle']) ?></a>
          <div style="font-size:11px;color:#a0aec0;margin-top:2px;"><?= $g['CardCount'] ?> kad · <?= $g['PlayCount'] ?> dimainkan</div>
        </div>
        <?php if (!$g['IsActive']): ?><span style="font-size:10px;color:#e53e3e;font-weight:700;">TERSEMBUNYI</span><?php endif; ?>
        <a href="games.php?edit_game=<?= $g['GameID'] ?>&gid=<?= $selGid ?>" class="btn-outline"><i class="fas fa-pen"></i></a>
        <form method="POST" style="display:inline;" onsubmit="return confirm('Padam permainan ini?')">
          <input type="hidden" name="action" value="delete_game"/>
          <input type="hidden" name="gid" value="<?= $g['GameID'] ?>"/>
          <button type="submit" class="btn-red"><i class="fas fa-trash"></i></button>
        </form>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Custom Playable Games Showcase -->
    <div class="form-card" style="padding:18px; margin-top: 14px;">
      <h3 style="font-size:13.5px;font-weight:700;color:#2b6cb0;margin-bottom:10px;border-bottom:1px solid #edf2f7;padding-bottom:8px;">
        <i class="fas fa-play"></i> Uji Permainan Khas
      </h3>
      <p style="font-size:12px;color:#718096;margin-bottom:12px;line-height:1.5;">Main & uji permainan khas yang disediakan untuk pelajar:</p>
      
      <div style="display:flex;flex-direction:column;gap:8px;">
        <a href="../student/susun_huruf.php" class="btn-outline" style="display:flex;align-items:center;justify-content:center;padding:8px 12px;font-size:12px;text-decoration:none;"><i class="fas fa-keyboard"></i> Susun Huruf (Anagram)</a>
        <a href="../student/padanan_memori.php" class="btn-outline" style="display:flex;align-items:center;justify-content:center;padding:8px 12px;font-size:12px;text-decoration:none;"><i class="fas fa-clone"></i> Padanan Memori (Memory Match)</a>
      </div>
    </div>
  </div>

  <!-- RIGHT: Cards management -->
  <div>    <?php if ($selGame): ?>
      <?php if ($selGame['GameType'] === 'speedquiz' || $selGame['GameType'] === 'wordmatch'): ?>
        <div class="form-card" style="text-align:center; padding:40px 24px; border: 1.5px dashed #cbd5e1; border-radius: 12px; background: #fff;">
          <div style="font-size:48px; margin-bottom:16px;">⚙️</div>
          <h3 style="font-size:15px; font-weight:800; color:#1e293b; border:none; margin-bottom:8px; padding:0; justify-content:center; display:flex;">Permainan Khas Statik</h3>
          <p style="font-size:13px; color:#64748b; line-height:1.6; max-width:340px; margin:0 auto 20px;">
            Permainan <strong><?= htmlspecialchars($selGame['GameTitle']) ?></strong> dibina menggunakan kod HTML, CSS, dan JavaScript statik secara tersendiri.
          </p>
          <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:14px; font-size:12.5px; color:#475569; margin-bottom:20px; text-align:left; line-height:1.5;">
            <i class="fas fa-info-circle" style="color:#3b82f6; margin-right:6px;"></i> Soalan dan mekanik permainan ini ditetapkan secara langsung di dalam fail kod sumber (<code><?= $selGame['GameType'] === 'speedquiz' ? 'bantah.php' : 'millionaire.php' ?></code>) untuk mengekalkan fungsi khasnya.
          </div>
          <?php if ($selGame['GameType'] === 'speedquiz'): ?>
            <a href="../student/bantah.php" target="_blank" class="btn-outline" style="padding:10px 20px; font-size:12.5px; font-weight:700; display:inline-flex; align-items:center; gap:8px;"><i class="fas fa-play"></i> Uji Permainan (Bantah!)</a>
          <?php else: ?>
            <a href="../student/millionaire.php" target="_blank" class="btn-outline" style="padding:10px 20px; font-size:12.5px; font-weight:700; display:inline-flex; align-items:center; gap:8px;"><i class="fas fa-play"></i> Uji Permainan (Millionaire)</a>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <!-- Add card form -->
        <div class="form-card">
          <h3><i class="fas fa-plus" style="color:#2b6cb0;"></i>
            Tambah Kad pada: <em><?= htmlspecialchars($selGame['GameTitle']) ?></em>
            <?php if ($selGame['GameType'] === 'anagram'): ?>
              <a href="../student/susun_huruf.php?gid=<?= $selGame['GameID'] ?>" target="_blank" class="btn-outline" style="float:right; margin-left: 8px; padding: 4px 8px; font-size: 11px;"><i class="fas fa-play"></i> Uji Permainan</a>
            <?php elseif ($selGame['GameType'] === 'memory'): ?>
              <a href="../student/padanan_memori.php?gid=<?= $selGame['GameID'] ?>" target="_blank" class="btn-outline" style="float:right; margin-left: 8px; padding: 4px 8px; font-size: 11px;"><i class="fas fa-play"></i> Uji Permainan</a>
            <?php endif; ?>
            <span class="type-pill type-<?= $selGame['GameType'] ?>" style="float:right;"><?= ucfirst($selGame['GameType']) ?></span>
          </h3>
          <form method="POST">
            <input type="hidden" name="action" value="add_card"/>
            <input type="hidden" name="gid" value="<?= $selGid ?>"/>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
              <div class="f-field">
                <label>Hadapan (Soalan / Terma) *</label>
                <textarea name="front" placeholder="Taip soalan atau terma..." required></textarea>
              </div>
              <div class="f-field">
                <label>Belakang (Jawapan / Definisi) *</label>
                <textarea name="back" placeholder="Taip jawapan atau definisi..." required></textarea>
              </div>
            </div>
            <?php if ($selGame['GameType'] === 'speedquiz'): ?>
            <div class="f-field">
              <label>Adakah pernyataan ini BENAR atau SALAH?</label>
              <select name="is_true">
                <option value="1">BENAR</option>
                <option value="0">SALAH</option>
              </select>
            </div>
            <?php else: ?>
            <input type="hidden" name="is_true" value=""/>
            <?php endif; ?>
            <button type="submit" class="btn-blue"><i class="fas fa-plus"></i> Tambah Kad</button>
          </form>
        </div>

        <!-- Cards list -->
        <div class="form-card" style="padding:0;overflow:hidden;">
          <div style="padding:14px 16px;border-bottom:1px solid #edf2f7;display:flex;align-items:center;justify-content:space-between;background:#fafbfc;">
            <span style="font-size:13px;font-weight:700;color:#1a202c;"><i class="fas fa-cards-blank" style="color:#2b6cb0;"></i> Kad (<?= count($cards) ?>)</span>
          </div>
          <?php if (empty($cards)): ?>
          <div style="text-align:center;padding:32px;color:#a0aec0;font-size:13px;">Belum ada kad. Tambah kad pertama di atas!</div>
          <?php else: ?>
          <?php foreach ($cards as $i => $c): ?>
          <div class="card-row">
            <span style="min-width:22px;height:22px;background:#f0f4f8;border-radius:5px;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#718096;"><?= $i+1 ?></span>
            <div class="card-front"><?= htmlspecialchars(substr($c['Front'],0,60)).(strlen($c['Front'])>60?'...':'') ?></div>
            <div class="card-back"><?= htmlspecialchars(substr($c['Back'],0,60)).(strlen($c['Back'])>60?'...':'') ?></div>
            <?php if (!is_null($c['IsTrue'])): ?>
            <span style="font-size:10px;font-weight:800;padding:2px 7px;border-radius:4px;<?= $c['IsTrue']?'background:#eff6ff;color:#2563eb;border:1px solid #bfdbfe;':'background:#fff5f5;color:#c53030;border:1px solid #fed7d7;' ?>">
              <?= $c['IsTrue']?'BENAR':'SALAH' ?>
            </span>
            <?php endif; ?>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Padam kad ini?')">
              <input type="hidden" name="action" value="delete_card"/>
              <input type="hidden" name="card_id" value="<?= $c['CardID'] ?>"/>
              <input type="hidden" name="gid" value="<?= $selGid ?>"/>
              <button type="submit" class="btn-red"><i class="fas fa-trash"></i></button>
            </form>
          </div>
          <?php endforeach; ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>

    <?php else: ?>
    <div style="background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:48px;text-align:center;color:#a0aec0;">
      <i class="fas fa-gamepad" style="font-size:36px;opacity:.25;display:block;margin-bottom:12px;"></i>
      <p style="font-size:14px;">Klik pada mana-mana permainan di panel kiri untuk mengurus kadnya.</p>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php include '../includes/layout_bottom.php'; ?>



