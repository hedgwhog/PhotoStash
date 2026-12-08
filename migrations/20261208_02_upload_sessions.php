<?php
// progress updates
return function (PDO $db) {
    $db->exec("
        CREATE TABLE IF NOT EXISTS upload_sessions (
          token TEXT PRIMARY KEY,
          user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
          started_at INTEGER NOT NULL
        );
    ");
};
