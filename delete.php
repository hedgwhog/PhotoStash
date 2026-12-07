<?php
require 'app.php';
$userId = requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
checkCsrf();

$item = findOwnMedia($db, $userId, $_POST['id'] ?? '');

if ($item) {
    $filePath = mediaPath($item);
    $thumbnailPath = $filePath . '.thumb.jpg';

    if (is_file($filePath)) {
        unlink($filePath);
    }
    if (is_file($thumbnailPath)) {
        unlink($thumbnailPath);
    }

    $delete = $db->prepare('DELETE FROM media WHERE id = ?');
    $delete->execute([$item['id']]);
}

// Back to the same folder
$type = in_array($_POST['type'] ?? '', ['all', 'photo', 'video', 'audio'], true) ? $_POST['type'] : 'all';

redirect('index.php?type=' . $type);
