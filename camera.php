<?php
require 'app.php';
requireLogin();
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= escape($_SESSION['csrf']) ?>">
  <title>PhotoStash Camera</title>
  <link rel="stylesheet" href="style.css">
  <script src="shared.js" defer></script>
  <script src="styles.js" defer></script>
  <script src="camera.js" defer></script>
</head>
<body>

  <p>
    <a href="index.php">Back to content</a>
  </p>

  <p>
    <button class="mode-button active" data-mode="photo">Photo</button>
    <button class="mode-button" data-mode="video">Video</button>
    <button class="mode-button" data-mode="audio">Audio</button>
  </p>

  <p>
    <label>Style <select id="style-select"></select></label>
    <button id="switch-button">Switch camera</button>
  </p>

  <canvas id="preview"></canvas>
  <div id="audio-indicator" hidden>Microphone ready</div>

  <p>
    <button id="camera-button">Take photo</button>
    <span id="camera-status"></span>
  </p>

  <div id="last-capture" hidden>
    <h3>Last capture</h3>
    <div id="last-capture-media"></div>
    <button id="save-button">Save to device</button>
  </div>

</body>
</html>
