<?php
require 'app.php';
$userId = requireLogin();

$types = [
  'all' => 'All',
  'photo' => 'Photos',
  'video' => 'Movies',
  'audio' => 'Voice notes',
];

$type = $_GET['type'] ?? 'all';
if (!isset($types[$type])) {
  $type = 'all';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'rename') {
  checkCsrf();

  $query = $db->prepare('SELECT id, original_name FROM media WHERE id = ? AND user_id = ?');
  $query->execute([(int)($_POST['id'] ?? 0), $userId]);
  $item = $query->fetch();

  // Strip slashes and control characters
  $newName = (string)($_POST['name'] ?? '');
  $newName = trim(preg_replace('/[\/\\\\\x00-\x1F\x7F]/u', '', $newName) ?? '');
  if ($item && $newName !== '') {
    $extension = pathinfo($item['original_name'], PATHINFO_EXTENSION);
    if ($extension !== '' && strtolower(pathinfo($newName, PATHINFO_EXTENSION)) !== strtolower($extension)) {
      $newName .= '.' . $extension;
    }
    $update = $db->prepare('UPDATE media SET original_name = ? WHERE id = ?');
    $update->execute([mb_substr($newName, 0, 255), $item['id']]);
  }
  redirect('index.php?type=' . urlencode($type));
}

$columns = 'id, kind, style, original_name, size_bytes, has_thumb, created_at, added_at';

if ($type === 'all') {
  $query = $db->prepare("SELECT $columns FROM media WHERE user_id = ? ORDER BY id");
  $query->execute([$userId]);
} else {
  $query = $db->prepare("SELECT $columns FROM media WHERE user_id = ? AND kind = ? ORDER BY id");
  $query->execute([$userId, $type]);
}

$items = [];
foreach ($query->fetchAll() as $row) {
  $items[] = [
    'id' => (int)$row['id'],
    'kind' => $row['kind'],
    'name' => $row['original_name'],
    'title' => pathinfo($row['original_name'], PATHINFO_FILENAME),
    'ext' => strtoupper(pathinfo($row['original_name'], PATHINFO_EXTENSION)),
    'size' => formatBytes((int)$row['size_bytes']),
    'bytes' => (int)$row['size_bytes'],
    'date' => date('Y.m.d', strtotime($row['added_at'] ?? $row['created_at'])),
    'time' => date('H:i', strtotime($row['added_at'] ?? $row['created_at'])),
    'created' => date('Y.m.d H:i', strtotime($row['created_at'])),
    'style' => $row['style'] ? strtoupper($row['style']) : '',
    'source' => $row['style'] === null ? 'upload' : 'camera',
    'label' => $row['style'] === null ? 'TRANSFERRED' : ($row['style'] === '' ? 'VOICE' : strtoupper($row['style'])),
    'hasThumb' => (bool)$row['has_thumb'],
  ];
}

$countQuery = $db->prepare('SELECT COUNT(*) FROM media WHERE user_id = ?');
$countQuery->execute([$userId]);
$totalFiles = (int)$countQuery->fetchColumn();
$storage = storageInfo($db, $userId, $config['storage_quota']);
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="<?= escape($_SESSION['csrf']) ?>">
  <title>PhotoStash</title>
<?= headIcons() ?>  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
  <script src="shared.js?v=<?= filemtime(__DIR__ . '/shared.js') ?>" defer></script>
  <script src="app.js?v=<?= filemtime(__DIR__ . '/app.js') ?>" defer></script>
</head>
<body class="screen-page library" data-view="single">
  <header class="bar top-bar">
    <span class="top-bar-item" title="Files in your PhotoStash"><?= icon('files') ?><?= str_pad($totalFiles, 3, '0', STR_PAD_LEFT)?></span>
    <span class="top-bar-item" title="Position"><?= icon('list') ?><span id="counter">000/000</span></span>
    <strong class="title-bar" id="topTitle"><?= escape($types[$type]) ?></strong>
    <span class="top-bar-item top-bar-right" title="<?= escape($storage['text']) ?>"><?= icon('storage') ?><?= escape(storageShort($storage)) ?></span>
    <?= battery($storage) ?>
  </header>

  <main class="stage" id="stage">
    <div class="single" id="single">
      <div class="single-media" id="media"></div>

      <!-- Audio files -->
      <div class="audio-screen" id="audioScreen" hidden><?= icon('note', 'x4') ?>
        <span class="audio-screen-title">VOICE MEMO</span>
        <span class="audio-screen-subtitle">● Play</span>
      </div>

      <div class="media media-top-left"><span class="media-name" id="title"></span></div>
      <div class="media media-top-right">
        <span class="media-date" id="mediaDate"></span>
        <span class="media-line"><span class="media-number" id="idNumber"></span><span class="media-mode"><?= icon('play') ?></span></span>
      </div>
      <div class="media media-bottom-left">
        <span class="label" id="badge"></span>
        <span class="label label-style" id="styleBadge"></span>
        <span class="media-spec" id="specs"></span>
      </div>

      <span class="media edge-arrow edge-arrow-prev" id="arrowPrev" aria-hidden="true"><?= icon('left') ?></span>
      <span class="media edge-arrow edge-arrow-next" id="arrowNext" aria-hidden="true"><?= icon('right') ?></span>
      <button type="button" class="exit-full" data-action="exit-full"><?= icon('full') ?>Exit</button>
    </div>

    <!-- index-->
    <div class="index" id="index" hidden>
      <div class="index-grid" id="grid"></div>
    </div>

    <p class="stage-empty" id="empty" hidden>No files.<br>Menu -> Transfer or Camera</p>
    <p class="notice" id="notice" aria-live="polite"></p>

    <!--Menus and dialogs -->
    <div class="overlay" id="overlay" hidden>

      <section class="panel" id="menuMain" hidden>
        <h2 class="panel-head"><?= icon('menu') ?>Menu <small id="menuPosition"></small></h2>
        <div class="panel-rows">
          <button type="button" class="row" data-action="toggle-view" data-key="1"><span class="row-num">1</span><span class="when-single"><?= icon('index') ?>Index</span><span class="when-index"><?= icon('single') ?>Single view</span></button>
          <button type="button" class="row" data-submenu="menuFolder" data-key="2"><span class="row-num">2</span><?= icon('folder') ?>Folder<span class="row-value"><?= escape($types[$type]) ?></span></button>
          <hr>
          <button type="button" class="row" data-action="transfer" data-key="3"><span class="row-num">3</span><?= icon('transfer') ?>Transfer</button>
          <a class="row" href="camera.php" data-key="4"><span class="row-num">4</span><?= icon('camera') ?>Camera</a>
          <hr>
          <button type="button" class="row" data-action="save" data-key="5" data-needs-file><span class="row-num">5</span><?= icon('save') ?>Save</button>
          <button type="button" class="row" data-action="rename" data-key="6" data-needs-file><span class="row-num">6</span><?= icon('rename') ?>Rename</button>
          <button type="button" class="row" data-action="delete" data-key="7" data-needs-file><span class="row-num">7</span><?= icon('delete') ?>Delete</button>
          <button type="button" class="row" data-action="info" data-key="8" data-needs-file><span class="row-num">8</span><?= icon('info') ?>Info</button>
          <button type="button" class="row" data-action="full" data-key="9" data-needs-file><span class="row-num">9</span><?= icon('full') ?>Full screen</button>
          <hr>
          <button type="button" class="row" data-submenu="menuSettings" data-key="*"><span class="row-num">*</span><?= icon('settings') ?>Settings<span class="row-value"><span data-theme-value>Ocean</span></span></button>
          <button type="button" class="row" data-action="logout" data-key="0"><span class="row-num">0</span><?= icon('logout') ?>Log out</button>
        </div>
        <p class="panel-hint"><span>▲▼ Select</span><span>● OK</span><span class="desktop-only">Esc Back</span><span class="phone-only">Tap outside: Back</span></p>
      </section>

      <section class="panel" id="menuFolder" data-back="menuMain" hidden>
        <h2 class="panel-head"><button type="button" class="panel-back" data-overlay-back aria-label="Back to Menu"><?= icon('back') ?>Folder</button></h2>
        <div class="panel-rows">
          <?php $number = 1; foreach ($types as $typeKey => $typeLabel): ?>
            <a class="row" href="index.php?type=<?= escape($typeKey) ?>" data-key="<?= $number ?>" <?= $typeKey === $type ? 'data-default aria-current="true"' : '' ?>>
              <span class="row-num"><?= $number++ ?></span><?= icon($typeKey) ?><?= escape($typeLabel) ?>
            </a>
          <?php endforeach; ?>
        </div>
        <p class="panel-hint"><span>▲▼ Select</span><span>● OK</span><span class="desktop-only">Esc Back</span><span class="phone-only">Tap title: Back</span></p>
      </section>

      <?= settingsPanels('menuMain') ?>

      <section class="panel panel-dialog" id="dialogDelete" hidden>
        <h2 class="panel-head"><?= icon('delete') ?>Delete</h2>
        <div class="panel-message"><?= icon('warn', 'x2') ?><p>Delete this file?<small id="deleteName"></small></p></div>
        <div class="panel-buttons">
          <button type="button" class="row button" data-action="confirm-delete">Yes</button>
          <button type="button" class="row button" data-action="close" data-default>No</button>
        </div>
      </section>

      <section class="panel panel-dialog" id="dialogRename" hidden>
        <h2 class="panel-head"><?= icon('rename') ?>Rename</h2>
        <form class="panel-form" id="renameForm" method="post" action="index.php?type=<?= escape(urlencode($type)) ?>">
          <?= fieldCsrf() ?>
          <input type="hidden" name="action" value="rename">
          <input type="hidden" name="id" id="renameId">
          <input type="text" class="field" name="name" id="renameInput" maxlength="200" required autocomplete="off" aria-label="New name">
          <div class="panel-buttons">
            <button type="submit" class="row button" data-default>OK</button>
            <button type="button" class="row button" data-action="close">Cancel</button>
          </div>
        </form>
      </section>

      <section class="panel panel-dialog" id="dialogInfo" hidden>
        <h2 class="panel-head"><?= icon('info') ?>Info</h2>
        <dl class="info-list" id="infoList"></dl>
        <div class="panel-buttons">
          <button type="button" class="row button" data-action="close" data-default>OK</button>
        </div>
      </section>

      <section class="panel panel-dialog" id="dialogTransfer" hidden>
        <h2 class="panel-head"><?= icon('transfer') ?>Transfer</h2>
        <div class="panel-message"><p><span id="transferText">Transferring...</span><small id="transferFile"></small></p></div>
        <div class="meter"><span id="transferBar"></span></div>
        <p class="meter-percent" id="transferPercent">0%</p>
        <div class="panel-buttons">
          <button type="button" class="row button" data-action="cancel-transfer" data-default>Cancel</button>
        </div>
      </section>

      <section class="panel panel-dialog" id="dialogMessage" hidden>
        <h2 class="panel-head" id="messageTitle">Notice</h2>
        <div class="panel-message"><?= icon('warn', 'x2') ?><p id="messageText"></p></div>
        <div class="panel-buttons">
          <button type="button" class="row button" data-action="message-ok" data-default>OK</button>
        </div>
      </section>

    </div>
  </main>

  <!-- Bottom bar -->
  <footer class="bar bar-bottom">
    <button type="button" class="soft-key" data-action="toggle-view">
      <span class="when-single"><?= icon('index') ?><span class="soft-key-text">Index</span></span>
      <span class="when-index"><?= icon('single') ?><span class="soft-key-text">Single</span></span>
    </button>

    <div class="player" id="player">
      <button type="button" class="play-button" id="play" data-action="play" aria-label="Play" disabled><span class="play-button-play"><?= icon('play') ?></span><span class="play-button-pause"></span></button>
      <span class="time" id="timeLeft">00:00</span>
      <input type="range" class="progress" id="progress" min="0" max="0" value="0" step="any" aria-label="Position" disabled>
      <span class="time" id="timeRight">00:00</span>
    </div>

    <p class="index-info" id="indexInfo"></p>

    <button type="button" class="soft-key desktop-only" data-action="menu"><?= icon('menu') ?><span class="soft-key-text">Menu</span></button>
  </footer>

  <!-- Phone -->
  <nav class="keys" aria-label="Keys">
    <button type="button" class="key" data-action="prev"><?= icon('left') ?>Prev</button>
    <button type="button" class="key key-middle" data-action="middle"><span class="key-ring"></span><span id="middle">Menu</span></button>
    <button type="button" class="key" data-action="next">Next<?= icon('right') ?></button>
  </nav>

  <!--icon-->
  <template id="iconNote"><?= icon('note', 'x2') ?></template>

  <!-- Hidden helpers (data)-->
  <script type="application/json" id="items"><?= json_encode($items, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  <input type="file" id="fileInput" accept="image/*,video/*,audio/*" multiple hidden>

  <form id="deleteForm" action="delete.php" method="post" hidden>
    <?= fieldCsrf() ?>
    <input type="hidden" name="id" id="deleteId">
    <input type="hidden" name="type" value="<?= escape($type) ?>">
  </form>

  <form id="logoutForm" action="logout.php" method="post" hidden>
    <?= fieldCsrf() ?>
  </form>

</body>
</html>
