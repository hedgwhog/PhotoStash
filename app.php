<?php
// data outside codefolder. Delete to reset.
$dataDir = dirname(__DIR__) . '/photostash-data';
$storageDir = $dataDir . '/media_storage';

$config = [
    'max_file_size' => 5000 * 1024 * 1024, // 5000 MB per file
    'storage_quota' => 15 * 1024 * 1024 * 1024, // 15 GB per account
    'timezone' => 'Europe/Stockholm', // time zone for file dates
];

date_default_timezone_set($config['timezone']);

ini_set('display_errors', '0');

if (!is_dir($storageDir)) {
    mkdir($storageDir, 0700, true);
}

// Session
$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Lax',
]);
session_start();

// CSRF token for forms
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

$db->exec('PRAGMA foreign_keys = ON'); // deleting a user deletes their files
$db->exec('PRAGMA journal_mode = WAL'); // reads dont block writes
$db->exec('PRAGMA busy_timeout = 5000'); // wait up to 5 sec if busy

$databaseVersion = (int)$db->query('PRAGMA user_version')->fetchColumn();

if ($databaseVersion === 0) {
    $db->exec(file_get_contents(__DIR__ . '/schema.sql'));
    $db->exec('PRAGMA user_version = 2');
} elseif ($databaseVersion === 1) {
    // new version expends database
    $db->exec('ALTER TABLE media ADD COLUMN added_at TEXT');
    $db->exec('UPDATE media SET added_at = created_at');
    $db->exec('PRAGMA user_version = 2');
}

function escape($text)
{
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

// icons
function headIcons()
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $site = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return 
<<<HTML
  <link rel="icon" href="favicon.ico" sizes="32x32">
  <link rel="apple-touch-icon" href="icons/apple-touch-icon.png">
  <link rel="manifest" href="manifest.webmanifest">
  <meta name="theme-color" content="#000000">
  <meta name="apple-mobile-web-app-title" content="PhotoStash">
  <meta name="apple-mobile-web-app-status-bar-style" content="black">
  <meta name="mobile-web-app-capable" content="yes">
  <meta property="og:type" content="website">
  <meta property="og:title" content="PhotoStash">
  <meta property="og:description" content="Stash your Photos!">
  <meta property="og:image" content="{$site}/icons/share.png">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta name="twitter:card" content="summary_large_image">
  <script>try { var theme = localStorage.getItem('photostash-theme'); if (theme) document.documentElement.dataset.theme = theme; } catch (error) {}</script>
HTML;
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
    session_regenerate_id(true); // prevent session id 
    $_SESSION['user_id'] = (int)$userId;
}

function requireLogin()
{
    global $db;

    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }

    $query = $db->prepare('SELECT 1 FROM users WHERE id = ?');
    $query->execute([(int)$_SESSION['user_id']]);
    if (!$query->fetchColumn()) {
        $_SESSION = [];
        session_regenerate_id(true);
        redirect('login.php');
    }

    return (int)$_SESSION['user_id'];
}

function selected($isSelected)
{
    return $isSelected ? 'selected' : '';
}

function formatBytes($bytes)
{
    if ($bytes >= 1024 ** 3) {
        return number_format($bytes / 1024 ** 3, 1) . ' GB';
    }
    if ($bytes >= 1024 ** 2) {
        return number_format($bytes / 1024 ** 2, 0) . ' MB';
    }
    return number_format($bytes / 1024, 0) . ' KB';
}

// Storage left (battery)
function storageInfo($db, $userId, $quota)
{
    $query = $db->prepare('SELECT COALESCE(SUM(size_bytes), 0) FROM media WHERE user_id = ?');
    $query->execute([$userId]);
    $used = (int)$query->fetchColumn();
    $free = max(0, $quota - $used);

    return [
        'percentFree' => (int)round($free / $quota * 100),
        'text' => formatBytes($free) . ' free of ' . formatBytes($quota),
    ];
}

// storage shown per battery bar
function battery($storage)
{
    $percent = $storage['percentFree'];
    $blocks = $percent > 66 ? 3 : ($percent > 33 ? 2 : 1);
    $low = $percent < 15 ? ' data-low' : '';

    $text = escape($storage['text']);
    $html = '<button type="button" class="battery" data-battery' . $low
        . ' title="' . $text . '" aria-label="Storage: ' . $text . '"><span class="battery-body">';
    for ($i = 1; $i <= 3; $i++) {
        $html .= '<i' . ($i <= $blocks ? '' : ' class="off"') . '></i>';
    }
    return $html . '</span><span class="battery-tip"></span></button>';
}

function storageShort($storage)
{
    return str_replace(' ', '', explode(' free', $storage['text'])[0]);
}

// All icons are 16x16 pixels and defined by grid. (Made with AI [it fits perfectly])
function icon($name, $size = '')
{
    static $icons = [
        'files' => ['', '.....##########', '.....#........#', '...##########.#', '...#........#.#', '.##########.#.#', '.#........#.#.#', '.#..##....#.#.#', '.#..##....#.#.#', '.#......#.#.#.#', '.#.....####.#.#', '.#..#######.###', '.#........#.#', '.#........###', '.##########'],
        'list' => ['', '..##########', '..#........#', '..#.######.#', '..#........#', '..#.######.#', '..#........#', '..#.######.#', '..#........#', '..#.####...#', '..#........#', '..##########'],
        'storage' => ['', '....#########', '...#.#.#.#..#', '..#..#.#.#..#', '..#.........#', '..#.........#', '..#.........#', '..#.........#', '..#.........#', '..#.........#', '..#.........#', '..#.........#', '..###########'],
        'all' => ['', '.#####..#####', '.#...#..#...#', '.#...#..#...#', '.#...#..#...#', '.#####..#####', '', '', '.#####..#####', '.#...#..#...#', '.#...#..#...#', '.#...#..#...#', '.#####..#####'],
        'photo' => ['', '', '.############', '.#..........#', '.#.##.......#', '.#.##.......#', '.#.......#..#', '.#......###.#', '.#..#..#####', '.#.###.#####', '.###########', '.#..........#', '.############'],
        'video' => ['', '', '.########', '.#......#', '.#......#.##', '.#......####', '.#......####', '.#......#.##', '.#......#', '.########'],
        'audio' => ['', '.......#######', '.......#######', '.......##...##', '.......##...##', '.......##...##', '.......##...##', '.......##...##', '..#####....##', '.######..####', '.######.#####', '..####..#####', '.........###'],
        'note' => ['', '.......#######', '.......#######', '.......##...##', '.......##...##', '.......##...##', '.......##...##', '.......##...##', '..#####....##', '.######..####', '.######.#####', '..####..#####', '.........###'],
        'camera' => ['', '', '.....####', '....#....#', '.###########', '.#.........#', '.#...###...#', '.#..#...#..#', '.#..#...#..#', '.#..#...#..#', '.#...###...#', '.#.........#', '.###########'],
        'upload' => ['', '......##', '.....####', '....######', '...##.##.##', '......##', '......##', '......##', '......##', '......##'],
        'transfer' => ['', '......##', '.....####', '....######', '...##.##.##', '......##', '......##', '......##', '......##', '......##', '', '..##########', '..##########'],
        'save' => ['', '......##', '......##', '......##', '......##', '......##', '...##.##.##', '....######', '.....####', '......##', '', '..##########', '..##########'],
        'flip' => ['', '....######', '...#......#', '..#........#..#', '..#.........###', '..#..........#', '', '', '..#', '.###.........#', '#..#........#', '....#......#', '.....######'],
        'calendar' => ['', '...#....#', '.##########', '.#........#', '.##########', '.#........#', '.#.##.##..#', '.#........#', '.#.##.##..#', '.#........#', '.##########'],
        'file' => ['', '..#######', '..#.....##', '..#.....#.#', '..#.....####', '..#........#', '..#........#', '..#........#', '..#........#', '..#........#', '..#........#', '..##########'],
        'rename' => ['', '..........##', '.........####', '........####', '.......####', '......####', '.....####', '....####', '...####', '..####', '..###', '..##########'],
        'delete' => ['', '.....####', '.###########', '', '..#########', '..#.#.#.#.#', '..#.#.#.#.#', '..#.#.#.#.#', '..#.#.#.#.#', '..#.#.#.#.#', '..#.#.#.#.#', '..#########'],
        'info' => ['', '....######', '...#......#', '..#...##...#', '..#........#', '..#...##...#', '..#...##...#', '..#...##...#', '..#...##...#', '...#......#', '....######'],
        'full' => ['', '.####....####', '.#..........#', '.#..........#', '.#..........#', '', '', '', '.#..........#', '.#..........#', '.#..........#', '.####....####'],
        'logout' => ['', '.######', '.#....#', '.#....#..#', '.#....#..##', '.#....#######', '.#....#..##', '.#....#..#', '.#....#', '.######'],
        'back' => ['', '........##', '.......##', '......##', '.....##', '....##', '.....##', '......##', '.......##', '........##'],
        'index' => ['', '.#####..#####', '.#####..#####', '.#####..#####', '.#####..#####', '.#####..#####', '', '', '.#####..#####', '.#####..#####', '.#####..#####', '.#####..#####', '.#####..#####'],
        'single' => ['', '', '.############', '.#..........#', '.#..........#', '.#..........#', '.#..........#', '.#..........#', '.#..........#', '.#..........#', '.############'],
        'menu' => ['', '', '.############', '.############', '', '', '.############', '.############', '', '', '.############', '.############'],
        'folder' => ['', '', '.#####', '.#...#', '.#...########', '.#..........#', '.############', '.#..........#', '.#..........#', '.#..........#', '.#..........#', '.############'],
        'style' => ['', '....######', '...#...####', '..#....#####', '..#....#####', '..#....#####', '..#....#####', '..#....#####', '..#....#####', '...#...####', '....######'],
        'mode' => ['', '', '.########', '.#......#', '.#......#.##', '.#......####', '.#......####', '.#......#.##', '.#......#', '.########'],
        'user' => ['', '.....####', '....######', '....######', '....######', '.....####', '', '...########', '..##########', '..##########', '..##########'],
        'warn' => ['', '......##', '.....####', '.....####', '....##..##', '....##..##', '...###..###', '...###..###', '..####..####', '..##########', '.#####..#####', '.############', '##############'],
        'play' => ['', '', '...##', '...###', '...####', '...#####', '...######', '...#######', '...######', '...#####', '...####', '...###', '...##'],
        'left' => ['', '', '', '........##', '......####', '....######', '..########', '....######', '......####', '........##'],
        'right' => ['', '', '', '..##', '..####', '..######', '..########', '..######', '..####', '..##'],
        'settings' => ['', '......###', '..##..###..##', '..###########', '...###...###', '.####.....####', '.###.......###', '.###.......###', '.####.....####', '...###...###', '..###########', '..##..###..##', '......###'],
        'theme' => ['', '....#######', '....#.....#', '....#.....#', '....#.....#', '....#######', '...#########', '....#######', '....#.#.#.#', '....#######', '....#.#.#.#', '....#######'],
        'ok' => ['', '....######', '...#......#', '..#........#', '..#..####..#', '..#..####..#', '..#..####..#', '..#..####..#', '..#........#', '...#......#', '....######'],
    ];

    $path = '';
    foreach ($icons[$name] ?? [] as $y => $row) {
        $length = strlen($row);
        for ($x = 0; $x < $length; $x++) {
            if ($row[$x] === '#') {
                $path .= "M{$x} {$y}h1v1h-1z";
            }
        }
    }

    $class = 'icon' . ($size !== '' ? ' icon-' . $size : '');
    return '<svg class="' . $class . '" viewBox="0 0 16 16" aria-hidden="true" shape-rendering="crispEdges">'
        . '<path d="' . $path . '" fill="currentColor"/></svg>';
}

// themes
function themes()
{
    return [
        'ocean' => 'Ocean',
        'sakura' => 'Sakura',
        'silver' => 'Silver',
        'black' => 'Black',
        'ruby' => 'Ruby',
    ];
}

// Settings
function settingsPanels($back)
{
    $hint = '<p class="panel-hint"><span>▲▼ Select</span><span>● OK</span><span class="desktop-only">Esc Back</span><span class="phone-only">Tap title: Back</span></p>';

    $html = '<section class="panel" id="menuSettings" data-back="' . escape($back) . '" hidden>'
        . '<h2 class="panel-head"><button type="button" class="panel-back" data-overlay-back aria-label="Back to Menu">' . icon('back') . 'Settings</button></h2>'
        . '<div class="panel-rows">'
        . '<button type="button" class="row" data-submenu="menuTheme" data-setting="theme" data-key="1" data-default><span class="row-num">1</span>' . icon('theme') . 'Theme<span class="row-value"><span data-theme-value>Ocean</span></span></button>'
        . '</div>'
        . '<p class="panel-hint"><span>▲▼ Select</span><span>◀▶ Change</span><span class="desktop-only">Esc Back</span><span class="phone-only">Tap title: Back</span></p>'
        . '</section>';

    $html .= '<section class="panel" id="menuTheme" data-back="menuSettings" hidden>'
        . '<h2 class="panel-head"><button type="button" class="panel-back" data-overlay-back aria-label="Back to Settings">' . icon('back') . 'Theme</button></h2>'
        . '<div class="panel-rows">';
    $number = 1;
    foreach (themes() as $key => $label) {
        $html .= '<button type="button" class="row" data-theme-pick="' . escape($key) . '" data-key="' . $number . '">'
            . '<span class="row-num">' . $number++ . '</span>'
            . '<span class="theme-swatch" data-theme="' . escape($key) . '"></span>' . escape($label) . '</button>';
    }
    return $html . '</div>' . $hint . '</section>';
}
