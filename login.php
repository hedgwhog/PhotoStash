<?php
require 'app.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $username = strtolower(trim($_POST['username'] ?? ''));
    $password = $_POST['password'] ?? '';

    $query = $db->prepare('SELECT id, password_hash FROM users WHERE username = ?');
    $query->execute([$username]);
    $user = $query->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        logIn($user['id']);
        redirect('index.php');
    }

    sleep(1); // one sec wait after password guessing
    $error = 'Wrong username or password.';
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>PhotoStash Login</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <p><strong>Log in</strong></p>
  <?php if ($error !== ''): ?>
    <p class="error"><?= escape($error) ?></p>
  <?php endif; ?>

  <form method="post">
    <?= fieldCsrf() ?>
    <p><input name="username" type="username" placeholder="username" required></p>
    <p><input name="password" type="password" placeholder="Password" required></p>
    <p><button>Log in</button></p>
  </form>

  <p>No account yet? <a href="signup.php">Sign up</a></p>

</body>
</html>
