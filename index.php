<?php
require 'app.php';
$userId = requireLogin();
$userQuery = $db->prepare('SELECT username FROM users WHERE id = ?');
$userQuery->execute([$userId]);
$user = $userQuery->fetch();

$type = $_GET['type'] ?? 'all'; // all, photo, video or audio
if (!in_array($type, ['all', 'photo', 'video', 'audio'], true)) {
    $type = 'all';
}

$group = $_GET['group'] ?? 'month'; // day, 3days, week, month or year
if (!in_array($group, ['day', '3days', 'week', 'month', 'year'], true)) {
    $group = 'month';
}

$columns = 'id, kind, original_name, size_bytes, has_thumb, created_at';

if ($type === 'all') {
    $query = $db->prepare("SELECT $columns FROM media WHERE user_id = ? ORDER BY created_at, id");
    $query->execute([$userId]);
} else {
    $query = $db->prepare("SELECT $columns FROM media WHERE user_id = ? AND kind = ? ORDER BY created_at, id");
    $query->execute([$userId, $type]);
}

$items = $query->fetchAll();

$periods = [];

foreach ($items as $item) {
    $timestamp = strtotime($item['created_at']);

    if ($group === 'year') {
        $label = date('Y', $timestamp);
    } elseif ($group === 'month') {
        $label = date('F Y', $timestamp);
    } elseif ($group === 'week') {
        $label = 'Week ' . date('W, o', $timestamp);
    } elseif ($group === '3days') {
        $dayStart = strtotime(date('Y-m-d', $timestamp) . ' 00:00:00');
        $yearStart = strtotime(date('Y-01-01', $timestamp) . ' 00:00:00');
        $daysSinceYearStart = (int)floor(($dayStart - $yearStart) / 86400);
        $periodStart = strtotime(date('Y-01-01', $timestamp) . ' +' . (intdiv($daysSinceYearStart, 3) * 3) . ' days');
        $periodEnd = strtotime('+2 days', $periodStart);
        $label = date('M j', $periodStart) . ' - ' . date('M j, Y', $periodEnd);
    } elseif ($group === 'day') {
        $label = date('F j, Y', $timestamp);
    } else {
        $label = date('F Y', $timestamp);
    }

    $periods[$label][] = $item;
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= escape($_SESSION['csrf']) ?>">
  <title>PhotoStash</title>
  <link rel="stylesheet" href="style.css">
  <script src="shared.js" defer></script>
  <script src="app.js" defer></script>
</head>
<body>

<div class="border">
  <?php if (count($items) === 0): ?>
    <p>No content yet.</p>
  <?php endif; ?>

  <div id="content">

    <?php foreach ($periods as $label => $periodItems): ?>
      <section class="period">
        <h3><?= escape($label) ?> (<?= count($periodItems) ?>)</h3>

        <div class="items">
          <?php foreach ($periodItems as $item): ?>
            <?php
              $id = (int)$item['id'];
              $fileUrl = 'file.php?id=' . $id;
              $thumbUrl = 'file.php?id=' . $id . '&thumb=1';
            ?>

            <div class="item">

              <?php if ($item['kind'] === 'photo'): ?>
                <?php if ($item['has_thumb']): ?>
                  <img src="<?= escape($thumbUrl) ?>" loading="lazy" alt="">
                <?php else: ?>
                  <span class="placeholder">Photo</span>
                <?php endif; ?>

              <?php elseif ($item['kind'] === 'video'): ?>
                <video
                  src="<?= escape($fileUrl) ?>"
                  controls
                  playsinline
                  preload="none"
                  <?php if ($item['has_thumb']): ?>poster="<?= escape($thumbUrl) ?>"<?php endif; ?>>
                </video>

              <?php else: ?>
                <div class="placeholder audio-placeholder">
                  Audio<br>
                  <small><?= escape($item['original_name']) ?></small>
                  <audio src="<?= escape($fileUrl) ?>" controls preload="none"></audio>
                </div>
              <?php endif; ?>

              <div class="actions">
                <button class="popout-button" data-id="<?= $id ?>">Pop out</button>

                <a class="download-link"
                   href="<?= escape($fileUrl) ?>&amp;download=1"
                   data-name="<?= escape($item['original_name']) ?>"
                   data-size="<?= (int)$item['size_bytes'] ?>">Download</a>

                <form class="delete-form" action="delete.php" method="post">
                  <?= fieldCsrf() ?>
                  <input type="hidden" name="id" value="<?= $id ?>">
                  <input type="hidden" name="type" value="<?= escape($type) ?>">
                  <input type="hidden" name="group" value="<?= escape($group) ?>">
                  <button>Delete</button>
                </form>
              </div>

            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>

  </div>
</div>

    <p>
    Info: All your files are private, and you can only see them on this account. <br>
    WARNING: I am not responsible for any lost content! Also, dont lose your password, because I cant recover it for you.
  </p>
    <form action="logout.php" method="post">
    <?= fieldCsrf() ?>
    <button>Log out</button> <-> Logged in as <strong><?= escape($user['username']) ?></strong>
  </form>
  </p>
    <a href="camera.php">Open camera</a>
  </p>

  <p>
    <input type="file" id="file-input" accept="image/*,video/*,audio/*" multiple>
    <button id="upload-button">Upload</button>
    <span id="upload-status"></span>
  </p>

  <form method="get">
    <select name="type" onchange="this.form.submit()">
      <option value="all" <?= selected($type === 'all') ?>>Everything</option>
      <option value="photo" <?= selected($type === 'photo') ?>>Only photos</option>
      <option value="video" <?= selected($type === 'video') ?>>Only videos</option>
      <option value="audio" <?= selected($type === 'audio') ?>>Only audio</option>
    </select>

    <select name="group" onchange="this.form.submit()">
      <option value="day" <?= selected($group === 'day') ?>>Per day</option>
      <option value="3days" <?= selected($group === '3days') ?>>Per 3 days</option>
      <option value="week" <?= selected($group === 'week') ?>>Per week</option>
      <option value="month" <?= selected($group === 'month') ?>>Per month</option>
      <option value="year" <?= selected($group === 'year') ?>>Per year</option>
    </select>
  </form>

</body>
</html>
