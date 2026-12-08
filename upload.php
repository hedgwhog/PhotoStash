<?php
require 'app.php';
$userId = requireLogin();
header('Content-Type: application/json');
header('Cache-Control: no-store');

// Allowed file types and the extension they're saved with
const ALLOWED_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
    'image/webp' => 'webp',
    'image/heic' => 'heic',
    'image/heif' => 'heif',
    'video/mp4' => 'mp4',
    'video/quicktime' => 'mov',
    'video/webm' => 'webm',
    'video/3gpp' => '3gp',
    'video/x-m4v' => 'm4v',
    'video/x-matroska' => 'mkv',
    'audio/mpeg' => 'mp3',
    'audio/mp4' => 'm4a',
    'audio/x-m4a' => 'm4a',
    'audio/aac' => 'aac',
    'audio/x-hx-aac-adts' => 'aac',
    'audio/wav' => 'wav',
    'audio/x-wav' => 'wav',
    'audio/ogg' => 'ogg',
    'audio/webm' => 'webm',
    'audio/flac' => 'flac',
    'audio/x-flac' => 'flac',
];

if (empty($_POST) && empty($_FILES) && !empty($_SERVER['CONTENT_LENGTH'])) {
    respondWithError('This piece is larger than the server allows.');
}

checkCsrf();
session_write_close(); // don't block other requests while a piece arrives
set_time_limit(0);

$incomingDir = $dataDir . '/incoming';
if (!is_dir($incomingDir)) {
    mkdir($incomingDir, 0700, true);
}

$action = $_POST['action'] ?? '';

if ($action === 'start') {
    cleanUpAbandoned($db, $incomingDir);

    $token = bin2hex(random_bytes(16));
    $db->prepare('INSERT INTO upload_sessions (token, user_id, started_at) VALUES (?, ?, ?)')->execute([$token, $userId, time()]);
    touch(partPath($token));

    respond(['token' => $token, 'chunkSize' => chunkSize()]);
}

$token = (string)($_POST['token'] ?? '');
$query = $db->prepare('SELECT 1 FROM upload_sessions WHERE token = ? AND user_id = ?');
$query->execute([$token, $userId]);
if (!preg_match('/^[a-f0-9]{32}$/', $token) || !$query->fetchColumn()) {
    respondWithError('This upload has expired. Please try again.');
}
$part = partPath($token);

if ($action === 'cancel') {
    endSession($db, $token);
    respond(['ok' => true]);
}

if ($action === 'chunk') {
    $chunk = $_FILES['chunk'] ?? null;
    if ($chunk === null || $chunk['error'] !== UPLOAD_ERR_OK) {
        http_response_code(503); // the browser tries this piece again
        respond(['error' => 'A piece of the upload failed.']);
    }

    $handle = fopen($part, 'ab');
    flock($handle, LOCK_EX);
    $received = fstat($handle)['size'];

    if ((int)($_POST['offset'] ?? -1) === $received) {
        $newSize = $received + $chunk['size'];

        if ($newSize > $config['max_file_size']) {
            fclose($handle);
            endSession($db, $token);
            respondWithError('This file is too large.');
        }
        if (storageUsedBy($db, $userId) + $newSize > $config['storage_quota']) {
            fclose($handle);
            endSession($db, $token);
            respondWithError('Your storage is full.');
        }

        $source = fopen($chunk['tmp_name'], 'rb');
        stream_copy_to_stream($source, $handle);
        fclose($source);
        fflush($handle);
        $received = fstat($handle)['size'];
    }

    flock($handle, LOCK_UN);
    fclose($handle);
    respond(['received' => $received]);
}

if ($action !== 'finish') {
    respondWithError('Unknown action.');
}

// check full file, then add to library
clearstatcache(true, $part);
$size = is_file($part) ? filesize($part) : 0;

if ($size === 0 || $size !== (int)($_POST['size'] ?? -1)) {
    respondWithError('The upload is incomplete. Please try again.');
}
if (storageUsedBy($db, $userId) + $size > $config['storage_quota']) {
    endSession($db, $token);
    respondWithError('Your storage is full.');
}

$mimeType = detectFileType($part);
$browserSaysAudio = str_starts_with((string)($_POST['type'] ?? ''), 'audio/');

if ($browserSaysAudio && $mimeType === 'video/mp4') {
    $mimeType = 'audio/mp4';
}
if ($browserSaysAudio && $mimeType === 'video/webm') {
    $mimeType = 'audio/webm';
}

if (!isset(ALLOWED_TYPES[$mimeType])) {
    endSession($db, $token);
    respondWithError('This is not a supported photo, video or voice note file.');
}

if (str_starts_with($mimeType, 'video/')) {
    $kind = 'video';
} elseif (str_starts_with($mimeType, 'audio/')) {
    $kind = 'audio';
} else {
    $kind = 'photo';
}

$style = $_POST['style'] ?? null;
if ($style !== null && $style !== '' && !preg_match('/^[a-z0-9-]{1,30}$/', $style)) {
    $style = null;
}

// Index to the front, so the video starts playing right away
if (in_array($mimeType, faststartTypes, true)) {
    faststart($part);
}

$storedName = bin2hex(random_bytes(16)) . '.' . ALLOWED_TYPES[$mimeType];
$storedPath = mediaPath(['user_id' => $userId, 'stored_name' => $storedName]);

if (!rename($part, $storedPath)) {
    respondWithError('Could not save the file.');
}
endSession($db, $token);

$hasThumbnail = saveThumbnail($_FILES['thumb'] ?? null, $storedPath . '.thumb.jpg');
$takenAt = findDate($storedPath, $mimeType, $_POST['modified'] ?? 0);
$publicId = newPublicId();

$insert = $db->prepare('
    INSERT INTO media (user_id, public_id, stored_name, original_name, mime, kind, style, size_bytes, has_thumb, created_at, added_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
');
$insert->execute([
    $userId,
    $publicId,
    $storedName,
    mb_substr(basename((string)($_POST['name'] ?? 'upload')), 0, 255),
    $mimeType,
    $kind,
    $style,
    $size,
    $hasThumbnail ? 1 : 0,
    $takenAt,
    date('Y-m-d H:i:s'),
]);

respond(['ok' => true, 'id' => $publicId]);


function respond($data)
{
    echo json_encode($data);
    exit;
}

function partPath($token)
{
    global $incomingDir;
    return $incomingDir . '/' . $token . '.part';
}

function endSession($db, $token)
{
    $db->prepare('DELETE FROM upload_sessions WHERE token = ?')->execute([$token]);
    @unlink(partPath($token));
}

// if upload isnt finished in a day, it gets deleted
function cleanUpAbandoned($db, $incomingDir)
{
    $dayAgo = time() - 86400;
    $old = $db->prepare('SELECT token FROM upload_sessions WHERE started_at < ?');
    $old->execute([$dayAgo]);
    foreach ($old->fetchAll(PDO::FETCH_COLUMN) as $token) {
        @unlink(partPath($token));
    }
    $db->prepare('DELETE FROM upload_sessions WHERE started_at < ?')->execute([$dayAgo]);

    // if upload without session, it gets deleted
    foreach (glob($incomingDir . '/*.part') ?: [] as $file) {
        if (filemtime($file) < $dayAgo) {
            @unlink($file);
        }
    }
}

// working around CPanel limit
function chunkSize()
{
    $limit = min(iniBytes(ini_get('upload_max_filesize')), iniBytes(ini_get('post_max_size')));
    return max(256 * 1024, min(8 * 1024 * 1024, $limit - 64 * 1024));
}

function iniBytes($value)
{
    $value = trim((string)$value);
    if ($value === '' || $value === '0') {
        return PHP_INT_MAX; // no limit
    }
    $number = (int)$value;
    switch (strtolower(substr($value, -1))) {
        case 'g': $number *= 1024;
        // no break
        case 'm': $number *= 1024;
        // no break
        case 'k': $number *= 1024;
    }
    return $number;
}

function respondWithError($message)
{
    echo json_encode(['error' => $message]);
    exit;
}

function storageUsedBy($db, $userId)
{
    $query = $db->prepare('SELECT COALESCE(SUM(size_bytes), 0) FROM media WHERE user_id = ?');
    $query->execute([$userId]);
    return (int)$query->fetchColumn();
}

function detectFileType($path)
{
    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    return $fileInfo->file($path);
}

function saveThumbnail($thumb, $targetPath)
{
    if ($thumb === null || $thumb['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    if ($thumb['size'] > 2 * 1024 * 1024) {
        return false;
    }
    if (detectFileType($thumb['tmp_name']) !== 'image/jpeg') {
        return false;
    }
    return move_uploaded_file($thumb['tmp_name'], $targetPath);
}

function findDate($path, $mimeType, $deviceTimeMs)
{
    if ($mimeType === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($path);

        if (!empty($exif['DateTimeOriginal'])) {
            $date = DateTime::createFromFormat('Y:m:d H:i:s', $exif['DateTimeOriginal']);
            if ($date) {
                return $date->format('Y-m-d H:i:s');
            }
        }
    }

    $deviceTime = intdiv((int)$deviceTimeMs, 1000);
    $year2000 = 946684800;
    $tomorrow = time() + 86400;

    if ($deviceTime > $year2000 && $deviceTime < $tomorrow) {
        return date('Y-m-d H:i:s', $deviceTime);
    }

    return date('Y-m-d H:i:s');
}