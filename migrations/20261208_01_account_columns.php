<?php
// adds account created date + logs out users on all devices if they change their password d
return function (PDO $db) {
    if (!columnExists($db, 'users', 'created_at')) {
        $db->exec('ALTER TABLE users ADD COLUMN created_at TEXT');
        // older accouts have account created date from the first upload. 
        $db->prepare("
            UPDATE users SET created_at = COALESCE(
                (SELECT MIN(COALESCE(added_at, created_at)) FROM media WHERE media.user_id = users.id),
                ?
            )
        ")->execute([date('Y-m-d H:i:s')]);
    }
    if (!columnExists($db, 'users', 'session_version')) {
        $db->exec('ALTER TABLE users ADD COLUMN session_version INTEGER NOT NULL DEFAULT 1');
    }
};
