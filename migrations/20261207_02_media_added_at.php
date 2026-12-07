<?php
return function (PDO $db) {
    if (!columnExists($db, 'media', 'added_at')) {
        $db->exec('ALTER TABLE media ADD COLUMN added_at TEXT');
        $db->exec('UPDATE media SET added_at = created_at');
    }
};
