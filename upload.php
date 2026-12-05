<?php
require 'app.php';
$userId = requireLogin();
header('Content-Type: application/json');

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
    respondWithError('This file is larger than the server allows.');
}

checkCsrf();
session_write_close();
set_time_limit(0);

$upload = $_FILES['file'] ?? null;

if ($upload === null || $upload['error'] !== UPLOAD_ERR_OK) {
    respondWithError('The upload failed. Please try again.');
}

if ($upload['size'] > $config['max_file_size']) {
    respondWithError('This file is too large.');
}

if (storageUsedBy($db, $userId) + $upload['size'] > $config['storage_quota']) {
    respondWithError('Your storage is full.');
}

$mimeType = detectFileType($upload['tmp_name']);

// Audio recorded in the browser can look like video: trust the browser here
$browserSaysAudio = str_starts_with((string)$upload['type'], 'audio/');

if ($browserSaysAudio && $mimeType === 'video/mp4') {
    $mimeType = 'audio/mp4';
}
if ($browserSaysAudio && $mimeType === 'video/webm') {
    $mimeType = 'audio/webm';
}

if (!isset(ALLOWED_TYPES[$mimeType])) {
    respondWithError('This is not a supported photo, video or voice note file.');
}

if (str_starts_with($mimeType, 'video/')) {
    $kind = 'video';
} elseif (str_starts_with($mimeType, 'audio/')) {
    $kind = 'audio';
} else {
    $kind = 'photo';
}

// null = transferred, '' = camera voice memo, otherwise the camera style key
$style = $_POST['style'] ?? null;
if ($style !== null && $style !== '' && !preg_match('/^[a-z0-9-]{1,30}$/', $style)) {
    $style = null;
}

$storedName = bin2hex(random_bytes(16)) . '.' . ALLOWED_TYPES[$mimeType];
$storedPath = $storageDir . '/' . $storedName;

if (!move_uploaded_file($upload['tmp_name'], $storedPath)) {
    respondWithError('Could not save the file.');
}

$hasThumbnail = saveThumbnail($_FILES['thumb'] ?? null, $storedPath . '.thumb.jpg');
$takenAt = findDate($storedPath, $mimeType, $_POST['modified'] ?? 0);

$insert = $db->prepare('
    INSERT INTO media (user_id, stored_name, original_name, mime, kind, style, size_bytes, has_thumb, created_at, added_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
');
$insert->execute([
    $userId,
    $storedName,
    mb_substr(basename($upload['name']), 0, 255),
    $mimeType,
    $kind,
    $style,
    $upload['size'],
    $hasThumbnail ? 1 : 0,
    $takenAt,
    date('Y-m-d H:i:s'),
]);

echo json_encode(['ok' => true]);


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
