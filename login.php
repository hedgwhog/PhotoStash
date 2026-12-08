<?php
require 'app.php';
require 'ratelimit.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $username = strtolower(trim((string)($_POST['username'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $ip = clientIp();

    $wait = secondsUntilAllowed($db, 'login', $username, $ip);

    if ($wait > 0) {
        $error = waitMessage($wait);
    } else {
        $query = $db->prepare('SELECT id, password_hash FROM users WHERE username = ?');
        $query->execute([$username]);
        $user = $query->fetch();

        // Check hash
        $passwordOk = password_verify($password, $user['password_hash'] ?? waitPasswordHash);

        if ($user && $passwordOk) {
            clearAttempts($db, $username, $ip);
            logIn($user['id']);
            redirect('index.php');
        }

        recordAttempt($db, 'login', $username, $ip);
        sleep(1); // slow down password guessing
        $error = 'Wrong username or password.';
    }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>PhotoStash Login</title>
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
        <h1 class="panel-head"><?= icon('user') ?>Log in</h1>

        <div class="panel-form">
          <input class="field" name="username" type="text" placeholder="Username" autocomplete="username" autocapitalize="none" required autofocus>
          <input class="field" name="password" type="password" placeholder="Password" autocomplete="current-password" required>
        </div>

        <?php if ($error !== ''): ?>
          <p class="panel-message panel-message-error"><?= escape($error) ?></p>
        <?php else: ?>
          <p class="panel-message"><small><?= isset($_GET['deleted']) ? 'Your account has been deleted.' : 'Log in to your PhotoStash' ?></small></p>
        <?php endif; ?>

        <div class="panel-rows">
          <button type="submit" class="row is-selected"><span class="row-num">1</span>Log in</button>
          <a class="row" href="signup.php"><span class="row-num">2</span>Sign up instead</a>
        </div>
      </form>
    </div>
  </main>

  <footer class="bar bar-bottom">
    <span class="bar-hint">Photos | Movies | Voice notes</span>
  </footer>

</body>
</html>
