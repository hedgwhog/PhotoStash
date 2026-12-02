<?php
// nobody can see the data folder. To start from 0, delete that folder.
$dataDir = dirname(__DIR__) . '/photostash-data';
$storageDir = $dataDir . '/media_storage';

$config = [
    'max_file_size' => 5000 * 1024 * 1024, // 5000 MB per file
    'storage_quota' => 15 * 1024 * 1024 * 1024, // 15 GB per account
];

ini_set('display_errors', '0');

if (!is_dir($storageDir)) {
    mkdir($storageDir, 0700, true);
}

// sessions
$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Lax',
]);
session_start();

// secret token checker
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

if (!extension_loaded('pdo_sqlite')) {
    exit('No PHP SQLite');
}

$db = new PDO('sqlite:' . $dataDir . '/photostash.db', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$db->exec('PRAGMA foreign_keys = ON'); // delete account = delete all files
$db->exec('PRAGMA journal_mode = WAL'); // more disk space
$db->exec('PRAGMA busy_timeout = 5000'); // busy = wait for 5 sec

$databaseVersion = (int)$db->query('PRAGMA user_version')->fetchColumn();

if ($databaseVersion === 0) {
    $db->exec(file_get_contents(__DIR__ . '/schema.sql'));
    $db->exec('PRAGMA user_version = 1');
}

function escape($text)
{
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function fieldCsrf()
{
    return '<input type="hidden" name="csrf" value="' . escape($_SESSION['csrf']) . '">';
}

function checkCsrf()
{
    $sentToken = (string)($_POST['csrf'] ?? '');

    if (!hash_equals($_SESSION['csrf'], $sentToken)) {
        http_response_code(400);
        exit('Bad request.');
    }
}

function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

function logIn($userId)
{
    session_regenerate_id(true); // new session id
    $_SESSION['user_id'] = (int)$userId;
}

function requireLogin()
{
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
    return (int)$_SESSION['user_id'];
}

function selected($isSelected)
{
    return $isSelected ? 'selected' : '';
}
