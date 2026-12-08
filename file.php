<?php
require 'app.php';
$userId = requireLogin();
session_write_close(); // dont block other requests during long downloads
header('Cache-Control: private, no-store');

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header('Allow: GET, HEAD');
    exit;
}

$item = findViewableMedia($db, $userId, $_GET['id'] ?? '');
$path = $item ? mediaPath($item) : '';
$mimeType = $item['mime'] ?? '';

if ($item && isset($_GET['thumb'])) {
    $path = $path . '.thumb.jpg';
    $mimeType = 'image/jpeg';
}

if (!$item || !is_file($path)) {
    http_response_code(404);
    exit('Not found');
}

$fileSize = filesize($path);
$isPlayback = in_array($item['kind'], ['video', 'audio'], true) && !isset($_GET['thumb']) && !isset($_GET['download']);
if ($isPlayback) {
    header('Cache-Control: private, max-age=3600');
}

header('Content-Type: ' . $mimeType);
header('Accept-Ranges: bytes');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox");
header('Cross-Origin-Resource-Policy: same-origin'); // embedded removed

$name = downloadName($item);
$asciiName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
$disposition = isset($_GET['download']) ? 'attachment' : 'inline';
header('Content-Disposition: ' . $disposition . '; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($name));

if ($fileSize === 0) {
    header('Content-Length: 0');
    exit;
}

$start = 0;
$end = $fileSize - 1;
$range = $_SERVER['HTTP_RANGE'] ?? '';

if (preg_match('/^bytes=(\d*)-(\d*)$/', $range, $match) && ($match[1] !== '' || $match[2] !== '')) {
    if ($match[1] === '') {
        $start = max(0, $fileSize - (int)$match[2]);
    } else {
        $start = (int)$match[1];
        if ($match[2] !== '') {
            $end = min((int)$match[2], $fileSize - 1);
        }
    }

    if ($start > $end) {
        http_response_code(416); // range not possible
        header('Content-Range: bytes */' . $fileSize);
        exit;
    }

    http_response_code(206); // partial content
    header('Content-Range: bytes ' . $start . '-' . $end . '/' . $fileSize);
}

header('Content-Length: ' . ($end - $start + 1));

set_time_limit(0);
while (ob_get_level() > 0) {
    ob_end_clean();
}

$file = fopen($path, 'rb');
fseek($file, $start);
$bytesLeft = $end - $start + 1;

while ($bytesLeft > 0 && !feof($file) && !connection_aborted()) {
    $chunk = fread($file, min(64 * 1024, $bytesLeft));
    echo $chunk;
    flush();
    $bytesLeft -= strlen($chunk);
}

fclose($file);
