<?php
require 'app.php';
require 'ratelimit.php';
require 'rules.php';

$userId = requireLogin();
$back = ($_POST['return'] ?? '') === 'camera' ? 'camera.php' : 'index.php';
$type = $_POST['type'] ?? 'all';
if ($back === 'index.php' && in_array($type, ['all', 'photo', 'video', 'audio'], true)) {
    $back .= '?type=' . $type;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($back);
}
checkCsrf();

$query = $db->prepare('SELECT id, username, password_hash FROM users WHERE id = ?');
$query->execute([$userId]);
$user = $query->fetch();

$action = $_POST['action'] ?? '';
$error = '';

if ($action === 'devices') {
    logOutOtherDevices($userId);
    accountResult('menuAccount', 'All other devices are logged out.');
}

if (!in_array($action, ['username', 'password', 'delete'], true)) {
    redirect($back);
}

// Everything else needs the current password
$error = currentPasswordError($db, $user, (string)($_POST['current'] ?? ''));
$panel = ['username' => 'dialogAccountUsername', 'password' => 'dialogAccountPassword', 'delete' => 'dialogAccountDelete'][$action];

if ($error === '' && $action === 'username') {
    $newName = strtolower(trim((string)($_POST['username'] ?? '')));
    $error = usernameError($newName);

    if ($error === '' && $newName === $user['username']) {
        $error = 'That is already your username.';
    }
    if ($error === '') {
        try {
            $db->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$newName, $userId]);
            userStorageDir($userId); // renames the folder to "0001 (new name)"
            accountResult('menuAccount', 'Your username is now ' . $newName . '.');
        } catch (PDOException $exception) {
            $error = 'That username is already taken.'; // need a unique username
        }
    }
}

if ($error === '' && $action === 'password') {
    $error = passwordError((string)($_POST['password'] ?? ''), (string)($_POST['confirm'] ?? ''));

    if ($error === '') {
        $hash = password_hash((string)$_POST['password'], PASSWORD_DEFAULT);
        $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $userId]);
        logOutOtherDevices($userId);
        accountResult('menuAccount', 'Password changed. Other devices are logged out.');
    }
}

if ($error === '' && $action === 'delete') {
    if (strtolower(trim((string)($_POST['confirm'] ?? ''))) !== 'confirm') {
        $error = 'Type confirm to delete your account.';
    } else {
        deleteAccount($db, $userId);
        $_SESSION = [];
        session_destroy();
        redirect('login.php?deleted=1');
    }
}

$_SESSION['account'] = ['panel' => $panel, 'error' => $error, 'username' => (string)($_POST['username'] ?? '')];
redirect($back);

function accountResult(string $panel, string $message)
{
    global $back;
    $_SESSION['account'] = ['panel' => $panel, 'message' => $message];
    redirect($back);
}

function currentPasswordError(PDO $db, array $user, string $password): string
{
    $ip = clientIp();
    $wait = secondsUntilAllowed($db, 'login', $user['username'], $ip);

    if ($wait > 0) {
        return waitMessage($wait);
    }
    if (!password_verify($password, $user['password_hash'])) {
        recordAttempt($db, 'login', $user['username'], $ip);
        sleep(1);
        return 'Your current password is wrong.';
    }
    return '';
}

// delete account
function deleteAccount(PDO $db, int $userId): void
{
    global $storageDir;

    $folder = userStorageDir($userId);
    $db->prepare('DELETE FROM users WHERE id = ?')->execute([$userId]);

    // Only ever delete inside media_storage
    $real = realpath($folder);
    $root = realpath($storageDir);
    if ($real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
        return;
    }
    foreach (scandir($real) as $file) {
        if (is_file($real . '/' . $file)) {
            unlink($real . '/' . $file);
        }
    }
    @rmdir($real);
}
