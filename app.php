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

function userStorageDir($userId)
{
    global $storageDir, $db;
    static $folders = [];

    $userId = (int)$userId;
    if (isset($folders[$userId])) {
        return $folders[$userId];
    }

    $query = $db->prepare('SELECT username FROM users WHERE id = ?');
    $query->execute([$userId]);
    $username = (string)$query->fetchColumn();
    $label = preg_replace('/[^a-z0-9_.]/', '_', $username);
    $prefix = sprintf('%04d', $userId);
    $folder = $storageDir . '/' . $prefix . ($label !== '' ? ' (' . $label . ')' : '');

    if (!is_dir($folder)) {
        $existing = array_merge(glob($storageDir . '/' . $prefix . ' (*)', GLOB_ONLYDIR) ?: [], glob($storageDir . '/' . $prefix, GLOB_ONLYDIR) ?: [], glob($storageDir . '/' . $userId, GLOB_ONLYDIR) ?: []);

        if ($existing) {
            if (!@rename($existing[0], $folder)) {
                $folder = $existing[0]; // failed rename, so keep old.
            }
        } else {
            mkdir($folder, 0700, true);
        }
    }
    return $folders[$userId] = $folder;
}

function mediaPath($item)
{
    return userStorageDir($item['user_id']) . '/' . basename($item['stored_name']);
}

$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

// Security headers
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; " . "img-src 'self' blob: data:; media-src 'self' blob:; font-src 'self'; connect-src 'self'; " . "manifest-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('X-Frame-Options: DENY'); // frame blocking for older browsers
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Cross-Origin-Opener-Policy: same-origin');
header('Permissions-Policy: camera=(self), microphone=(self), geolocation=(), payment=(), usb=()');
header_remove('X-Powered-By'); // dont share the php version
if ($isHttps) {
    header('Strict-Transport-Security: max-age=15552000'); // only use https for 180 days
}

// Session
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

require __DIR__ . '/database.php';
require __DIR__ . '/media.php';
runMigrations($db, __DIR__ . '/migrations'); // to migration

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
  <script src="theme.js"></script>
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
    global $db;

    session_regenerate_id(true); // prevent session id
    $_SESSION['user_id'] = (int)$userId;

    // Remember account session
    $query = $db->prepare('SELECT session_version FROM users WHERE id = ?');
    $query->execute([(int)$userId]);
    $_SESSION['session_version'] = (int)$query->fetchColumn();
}

// Log out every device except this one (when passward changes or the user says: "Logout all devices"
function logOutOtherDevices($userId)
{
    global $db;

    $db->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')->execute([(int)$userId]);
    logIn($userId); // the device gets a new session
}

function requireLogin()
{
    global $db;

    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }

    $query = $db->prepare('SELECT session_version FROM users WHERE id = ?');
    $query->execute([(int)$_SESSION['user_id']]);
    $version = $query->fetchColumn();

    // account deleted
    if ($version === false || (int)$version !== (int)($_SESSION['session_version'] ?? 0)) {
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
        . '<button type="button" class="row" data-submenu="menuAccount" data-key="2"><span class="row-num">2</span>' . icon('user') . 'Account<span class="row-value">' . escape(currentUsername()) . '</span></button>'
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
    return $html . '</div>' . $hint . '</section>' . accountPanels();
}

function currentUsername()
{
    global $db;
    $query = $db->prepare('SELECT username FROM users WHERE id = ?');
    $query->execute([(int)($_SESSION['user_id'] ?? 0)]);
    return (string)$query->fetchColumn();
}

// account
function accountPanels()
{
    global $db, $config;
    $userId = (int)($_SESSION['user_id'] ?? 0);

    $query = $db->prepare('SELECT username, created_at FROM users WHERE id = ?');
    $query->execute([$userId]);
    $user = $query->fetch();

    $stats = $db->prepare('SELECT COUNT(*) AS files, COALESCE(SUM(size_bytes), 0) AS bytes FROM media WHERE user_id = ?');
    $stats->execute([$userId]);
    $stats = $stats->fetch();

    // result of the last action in account.
    $state = $_SESSION['account'] ?? [];
    unset($_SESSION['account']);
    $open = $state['panel'] ?? '';
    $error = $state['error'] ?? '';
    $message = $state['message'] ?? '';

    $onLoad = function ($panel) use ($open) {
        return $panel === $open ? ' data-open-on-load' : '';
    };
    $errorFor = function ($panel) use ($open, $error) {
        return ($panel === $open && $error !== '') ? '<p class="panel-message panel-message-error">' . escape($error) . '</p>' : '';
    };

    // Where account.php sends you back to
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'camera.php' ? 'camera' : 'index';
    $hidden = fieldCsrf()
        . '<input type="hidden" name="return" value="' . $page . '">'
        . '<input type="hidden" name="type" value="' . escape((string)($_GET['type'] ?? 'all')) . '">';

    $back = function ($title) {
        return '<h2 class="panel-head"><button type="button" class="panel-back" data-overlay-back aria-label="Back">' . icon('back') . escape($title) . '</button></h2>';
    };
    $buttons = function ($label) {
        return '<div class="panel-buttons">'
            . '<button type="submit" class="row button" data-default>' . escape($label) . '</button>'
            . '<button type="button" class="row button" data-overlay-back>Cancel</button></div>';
    };
    $hint = '<p class="panel-hint"><span>▲▼ Select</span><span>● OK</span><span class="desktop-only">Esc Back</span><span class="phone-only">Tap title: Back</span></p>';

    ob_start();
    ?>
      <section class="panel" id="menuAccount" data-back="menuSettings"<?= $onLoad('menuAccount') ?> hidden>
        <?= $back('Account') ?>
        <dl class="info-list">
          <dt>Username</dt><dd><?= escape($user['username'] ?? '') ?></dd>
          <dt>Member since</dt><dd><?= escape(!empty($user['created_at']) ? date('Y.m.d', strtotime($user['created_at'])) : '-') ?></dd>
          <dt>Storage</dt><dd><?= escape(formatBytes((int)$stats['bytes']) . ' of ' . formatBytes($config['storage_quota'])) ?></dd>
          <dt>Files</dt><dd><?= (int)$stats['files'] ?></dd>
        </dl>
        <?php if ($open === 'menuAccount' && $message !== ''): ?>
          <div class="panel-message"><?= icon('ok') ?><p><?= escape($message) ?></p></div>
        <?php endif; ?>
        <div class="panel-rows">
          <button type="button" class="row" data-submenu="dialogAccountUsername" data-key="1" data-default><span class="row-num">1</span><?= icon('rename') ?>Change username</button>
          <button type="button" class="row" data-submenu="dialogAccountPassword" data-key="2"><span class="row-num">2</span><?= icon('settings') ?>Change password</button>
          <button type="button" class="row" data-submenu="dialogAccountDevices" data-key="3"><span class="row-num">3</span><?= icon('logout') ?>Log out other devices</button>
          <hr>
          <button type="button" class="row" data-submenu="dialogAccountDelete" data-key="4"><span class="row-num">4</span><?= icon('delete') ?>Delete account</button>
        </div>
        <?= $hint ?>
      </section>

      <section class="panel panel-dialog" id="dialogAccountUsername" data-back="menuAccount"<?= $onLoad('dialogAccountUsername') ?> hidden>
        <?= $back('Change username') ?>
        <form class="panel-form" method="post" action="account.php">
          <?= $hidden ?>
          <input type="hidden" name="action" value="username">
          <input class="field" name="username" type="text" placeholder="New username (a-z 0-9 _ .)" value="<?= escape($state['username'] ?? ($user['username'] ?? '')) ?>" minlength="3" maxlength="20" pattern="[A-Za-z0-9_.]{3,20}" autocomplete="username" autocapitalize="none" spellcheck="false" required aria-label="New username" data-focus>
          <input class="field" name="current" type="password" placeholder="Current password" autocomplete="current-password" required aria-label="Current password">
          <?= $errorFor('dialogAccountUsername') ?>
          <?= $buttons('Save') ?>
        </form>
      </section>

      <section class="panel panel-dialog" id="dialogAccountPassword" data-back="menuAccount"<?= $onLoad('dialogAccountPassword') ?> hidden>
        <?= $back('Change password') ?>
        <form class="panel-form" method="post" action="account.php">
          <?= $hidden ?>
          <input type="hidden" name="action" value="password">
          <input class="field" name="current" type="password" placeholder="Current password" autocomplete="current-password" required aria-label="Current password" data-focus>
          <input class="field" name="password" type="password" placeholder="New password" minlength="8" maxlength="72" autocomplete="new-password" required aria-label="New password">
          <input class="field" name="confirm" type="password" placeholder="Confirm new password" minlength="8" maxlength="72" autocomplete="new-password" required aria-label="Confirm new password">
          <?= $errorFor('dialogAccountPassword') ?: '<div class="panel-message"><p><small>' . escape(passwordHintText()) . '</small></p></div>' ?>
          <?= $buttons('Save') ?>
        </form>
      </section>

      <section class="panel panel-dialog" id="dialogAccountDevices" data-back="menuAccount" hidden>
        <?= $back('Log out devices') ?>
        <form method="post" action="account.php">
          <?= $hidden ?>
          <input type="hidden" name="action" value="devices">
          <div class="panel-message"><?= icon('logout', 'x2') ?><p>Log out every other device?<small>This device stays logged in.</small></p></div>
          <?= $buttons('Log out') ?>
        </form>
      </section>

      <section class="panel panel-dialog" id="dialogAccountDelete" data-back="menuAccount"<?= $onLoad('dialogAccountDelete') ?> hidden>
        <?= $back('Delete account') ?>
        <form class="panel-form" method="post" action="account.php">
          <?= $hidden ?>
          <input type="hidden" name="action" value="delete">
          <div class="panel-message"><?= icon('warn', 'x2') ?><p>Delete your account and all <?= (int)$stats['files'] ?> files?<small>This cannot be undone.</small></p></div>
          <input class="field" name="current" type="password" placeholder="Current password" autocomplete="current-password" required aria-label="Current password" data-focus>
          <input class="field" name="confirm" type="text" placeholder='Type "confirm"' autocomplete="off" autocapitalize="none" spellcheck="false" required aria-label="Type confirm">
          <?= $errorFor('dialogAccountDelete') ?>
          <?= $buttons('Delete') ?>
        </form>
      </section>
    <?php
    return ob_get_clean();
}

// passoword rules
function passwordHintText()
{
    if (!defined('passwordHint')) {
        require_once __DIR__ . '/rules.php';
    }
    return passwordHint;
}
