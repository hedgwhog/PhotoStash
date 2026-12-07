<?php
require 'app.php';
$userId = requireLogin();

$item = findViewableMedia($db, $userId, $_GET['id'] ?? '');

if (!$item) {
    http_response_code(404);
    exit('Not found');
}

$fileUrl = 'file.php?id=' . rawurlencode($item['public_id']);
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= escape($item['original_name']) ?></title>
  <link rel="stylesheet" href="style.css">
</head>
<body class="viewer">

  <?php if ($item['kind'] === 'photo'): ?>
    <img src="<?= escape($fileUrl) ?>" alt="">

  <?php elseif ($item['kind'] === 'video'): ?>
    <video src="<?= escape($fileUrl) ?>" controls autoplay playsinline></video>

  <?php else: ?>
    <div class="viewer-audio">
      <p><?= escape($item['original_name']) ?></p>
      <audio src="<?= escape($fileUrl) ?>" controls autoplay></audio>
    </div>
  <?php endif; ?>

</body>
</html>
