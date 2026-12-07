<?php
require 'app.php';
$userId = requireLogin();
$storage = storageInfo($db, $userId, $config['storage_quota']);
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="<?= escape($_SESSION['csrf']) ?>">
  <title>PhotoStash Camera</title>
<?= headIcons() ?>  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
  <script src="shared.js?v=<?= filemtime(__DIR__ . '/shared.js') ?>" defer></script>
  <script src="styles.js?v=<?= filemtime(__DIR__ . '/styles.js') ?>" defer></script>
  <script src="camera.js?v=<?= filemtime(__DIR__ . '/camera.js') ?>" defer></script>
</head>
<body class="screen-page camera-page" data-mode="photo">
  <header class="bar top-bar">
    <span class="top-bar-item rec" id="rec" hidden><span class="rec-dot"></span>REC <span id="recTime">00:00</span></span>

    <strong class="title-bar" id="modeTitle">PHOTO</strong>

    <span class="top-bar-item top-bar-right" title="<?= escape($storage['text']) ?>"><?= icon('storage') ?><?= escape(storageShort($storage)) ?></span>
    <?= battery($storage) ?>
  </header>

  <main class="stage viewfinder" id="stage">
    <canvas id="preview"></canvas>

    <div class="audio-screen" id="audioScreen" hidden>
      <?= icon('audio', 'x4') ?>
      <span class="audio-screen-title">VOICE MEMO</span>
      <span class="audio-screen-subtitle" id="audioHint">● Record</span>
    </div>

    <div class="review" id="review" hidden></div>

    <div class="media media-top-left">
      <span class="media-line"><span class="media-mode media-mode-camera" id="modeIcon"><?= icon('camera') ?></span><span id="styleName">NORMAL</span></span>
    </div>
    <div class="media media-top-right media-film" id="filmDate"></div>
    <p class="notice" id="notice" aria-live="polite"></p>

    <div class="overlay" id="overlay" hidden>
      <section class="panel" id="menuCamera" hidden>
        <h2 class="panel-head"><?= icon('camera') ?>Camera</h2>
        <div class="panel-rows">
          <button type="button" class="row" data-submenu="menuMode" data-setting="mode" data-key="1" data-default><span class="row-num">1</span><?= icon('mode') ?>Mode<span class="row-value"><span id="valueMode">Photo</span></span></button>
          <button type="button" class="row" id="styleRow" data-submenu="menuStyle" data-setting="style" data-key="2"><span class="row-num">2</span><?= icon('style') ?>Style<span class="row-value"><span id="valueStyle">Normal</span></span></button>
          <button type="button" class="row" id="facingRow" data-action="facing" data-key="3"><span class="row-num">3</span><?= icon('flip') ?>Swap Camera</button>
          <hr>
          <button type="button" class="row" data-action="save" data-key="4"><span class="row-num">4</span><?= icon('save') ?>Save last</button>
          <a class="row" href="index.php" data-key="5"><span class="row-num">5</span><?= icon('back') ?>Library</a>
          <button type="button" class="row" data-submenu="menuSettings" data-key="*"><span class="row-num">*</span><?= icon('settings') ?>Settings<span class="row-value"><span data-theme-value>Ocean</span></span></button>
        </div>
        <p class="panel-hint"><span>▲▼ Select</span><span>● OK</span><span class="desktop-only">Esc Back</span><span class="phone-only">Tap outside: Back</span></p>
      </section>

      <section class="panel" id="menuMode" data-back="menuCamera" hidden>
        <h2 class="panel-head"><button type="button" class="panel-back" data-overlay-back aria-label="Back to Camera menu"><?= icon('back') ?>Mode</button></h2>
        <div class="panel-rows" id="modeRows"></div>
        <p class="panel-hint"><span>▲▼ Select</span><span>● OK</span><span class="desktop-only">Esc Back</span><span class="phone-only">Tap title: Back</span></p>
      </section>

      <section class="panel" id="menuStyle" data-back="menuCamera" hidden>
        <h2 class="panel-head"><button type="button" class="panel-back" data-overlay-back aria-label="Back to Camera menu"><?= icon('back') ?>Style</button></h2>
        <div class="panel-rows" id="styleRows"></div>
        <p class="panel-hint"><span>▲▼ Select</span><span>● OK</span><span class="desktop-only">Esc Back</span><span class="phone-only">Tap title: Back</span></p>
      </section>

      <?= settingsPanels('menuCamera') ?>
    </div>

    <select id="styleSelect" hidden></select>
  </main>

  <nav class="keys keys-camera" aria-label="Camera keys">
    <button type="button" class="key" data-action="menu"><?= icon('menu') ?><span id="menuLabel">Menu</span></button>
    <button type="button" class="key key-middle key-shutter" id="shutter" data-action="shutter" aria-label="Shutter"><span class="key-ring"></span><span id="shutterLabel">Shoot</span></button>
    <button type="button" class="key" id="flipButton" data-action="flip"><?= icon('flip') ?>Flip</button>
  </nav>

</body>
</html>
