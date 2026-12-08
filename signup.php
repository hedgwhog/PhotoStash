<?php
require 'app.php';
require 'ratelimit.php';
require 'rules.php';

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $username = strtolower(trim((string)($_POST['username'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm'] ?? '');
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
    } elseif (($nameError = usernameError($username)) !== '') {
        $error = $nameError;
    } elseif (($passError = passwordError($password, $confirm)) !== '') {
        $error = $passError;
    } elseif ($usernameTaken) {
        $error = 'That username is already registered.';
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $insert = $db->prepare('INSERT INTO users (username, password_hash, created_at) VALUES (?, ?, ?)');
        $insert->execute([$username, $passwordHash, date('Y-m-d H:i:s')]);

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
          <input class="field" name="username" type="text" placeholder="Username (a-z 0-9 _ .)" value="<?= escape($username) ?>" minlength="3" maxlength="20" pattern="[A-Za-z0-9_.]{3,20}" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
          <input class="field" name="password" type="password" placeholder="Password" minlength="8" maxlength="72" autocomplete="new-password" required>
          <input class="field" name="confirm" type="password" placeholder="Confirm password" minlength="8" maxlength="72" autocomplete="new-password" required>
        </div>

        <?php if ($error !== ''): ?>
          <p class="panel-message panel-message-error"><?= escape($error) ?></p>
        <?php else: ?>
          <p class="panel-message"><small><?= escape(passwordHint) ?></small></p>
        <?php endif; ?>

        <div class="panel-rows">
          <button type="submit" class="row is-selected"><span class="row-num">1</span>Create account</button>
          <a class="row" href="login.php"><span class="row-num">2</span>Log in instead</a>
        </div>
      </form>
    </div>
  </main>

  <footer class="bar bar-bottom">
    <span class="bar-hint">Photos | Movies | Voice notes</span>
  </footer>

</body>
</html>
