<?php
require 'app.php';
require 'ratelimit.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $username = strtolower(trim((string)($_POST['username'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $ip = clientIp();

    $wait = secondsUntilAllowed($db, 'signup', $username, $ip);
    if ($wait === 0) {
        recordAttempt($db, 'signup', $username, $ip);
    }

    $query = $db->prepare('SELECT id FROM users WHERE username = ?');
    $query->execute([$username]);
    $usernameTaken = (bool)$query->fetch();

    if ($wait > 0) {
        $error = waitMessage($wait);
    } elseif ($username === '') {
        $error = 'Please enter a username.';
    } elseif (strlen($password) < 8) {
        $error = 'Your password must be at least 8 characters.';
    } elseif ($usernameTaken) {
        $error = 'That username is already registered.';
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $insert = $db->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
        $insert->execute([$username, $passwordHash]);

        logIn($db->lastInsertId());
        redirect('index.php');
    }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Sign up - PhotoStash</title>
<?= headIcons() ?>  <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body class="screen-page login-page">

  <header class="bar top-bar">
    <strong class="title-bar">PhotoStash</strong>
  </header>

  <main class="stage">
    <div class="login-stack">
      <div class="panel panel-brand">
        <div class="brand">
          <img class="brand-icon" src="icons/icon-192.png" width="64" height="64" alt="">
          <p class="brand-text"><strong>PhotoStash</strong><small>Stash your Photos!</small></p>
        </div>
      </div>

      <form method="post" class="panel panel-login">
        <?= fieldCsrf() ?>
        <h1 class="panel-head"><?= icon('user') ?>Sign up</h1>

        <div class="panel-form">
          <input class="field" name="username" type="text" placeholder="Username" autocomplete="username" autocapitalize="none" required autofocus>
          <input class="field" name="password" type="password" placeholder="Password (min. 8)" minlength="8" autocomplete="new-password" required>
        </div>

        <?php if ($error !== ''): ?>
          <p class="panel-message panel-message-error"><?= escape($error) ?></p>
        <?php else: ?>
          <p class="panel-message"><small>Pick a username and a password</small></p>
        <?php endif; ?>

        <div class="panel-rows">
          <button type="submit" class="row is-selected"><span class="row-num">1</span>Create account</button>
          <a class="row" href="login.php"><span class="row-num">2</span>Log in instead</a>
        </div>
      </form>
    </div>
  </main>

  <footer class="bar bar-bottom">
    <span class="bar-hint">Photos · Movies · Voice notes</span>
  </footer>

</body>
</html>
