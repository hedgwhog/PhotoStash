<?php
// every file gets into its own folder (sorted per user)
return function (PDO $db) {
    global $storageDir;

    foreach ($db->query('SELECT user_id, stored_name FROM media') as $row) {
        $name = basename($row['stored_name']);
        $folder = userStorageDir($row['user_id']);

        foreach ([$name, $name . '.thumb.jpg'] as $file) {
            $oldPath = $storageDir . '/' . $file;
            $newPath = $folder . '/' . $file;

            if (is_file($oldPath) && !file_exists($newPath) && !rename($oldPath, $newPath)) {
                throw new RuntimeException('Could not move ' . $file);
            }
        }
    }
};
