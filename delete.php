<?php
require 'app.php';
$userId = requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
checkCsrf();

$mediaId = (int)($_POST['id'] ?? 0);

$query = $db->prepare('SELECT id, stored_name FROM media WHERE id = ? AND user_id = ?');
$query->execute([$mediaId, $userId]);
$item = $query->fetch();

if ($item) {
    $filePath = $storageDir . '/' . $item['stored_name'];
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

$type = in_array($_POST['type'] ?? '', ['all', 'photo', 'video', 'audio'], true) ? $_POST['type'] : 'all';
$group = in_array($_POST['group'] ?? '', ['day', '3days', 'week', 'month', 'year'], true) ? $_POST['group'] : 'month';

redirect('index.php?type=' . $type . '&group=' . $group);
