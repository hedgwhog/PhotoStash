<?php
require 'app.php';
$userId = requireLogin();
session_write_close(); // dont block other requests during long downloads

$mediaId = (int)($_GET['id'] ?? 0);

$query = $db->prepare('SELECT * FROM media WHERE id = ? AND user_id = ?');
$query->execute([$mediaId, $userId]);
$item = $query->fetch();

if (!$item) {
    http_response_code(404);
    exit('Not found');
}

$path = $storageDir . '/' . $item['stored_name'];
$mimeType = $item['mime'];

if (isset($_GET['thumb'])) {
    $path = $path . '.thumb.jpg';
    $mimeType = 'image/jpeg';
}

if (!is_file($path)) {
    http_response_code(404);
    exit('Not found');
}

$fileSize = filesize($path);

header('Content-Type: ' . $mimeType);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
header('Accept-Ranges: bytes');

if (isset($_GET['download'])) {
    $originalName = $item['original_name'];
    $safeName = preg_replace('/[^A-Za-z0-9._ -]/', '_', $originalName);

    header('Content-Disposition: attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($originalName));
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
