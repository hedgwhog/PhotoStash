<?php
require 'app.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $username = strtolower(trim($_POST['username'] ?? ''));
    $password = $_POST['password'] ?? '';

    // Check whether the username is already in use.
    $query = $db->prepare('SELECT id FROM users WHERE username = ?');
    $query->execute([$username]);
    $usernameTaken = (bool)$query->fetch();

    if (!filter_var($username)) {
        $error = 'Please enter a valid username address.';
    } elseif (strlen($password) < 8) {
        $error = 'Your password must be at least 8 characters.';
    } elseif ($usernameTaken) {
        $error = 'That username is already registered.';
    } else {
        // Store only the password hash.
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
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign up - PhotoStash</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>

  <h1>Sign up</h1>

  <?php if ($error !== ''): ?>
    <p class="error"><?= escape($error) ?></p>
  <?php endif; ?>

  <form method="post">
    <?= fieldCsrf() ?>
    <p><input name="username" type="username" placeholder="username" required></p>
    <p><input name="password" type="password" placeholder="Password (at least 8 characters)" minlength="8" required></p>
    <p><button>Create account</button></p>
  </form>

  <p>Already have an account? <a href="login.php">Log in</a></p>

</body>
</html>
