<?php
// the original table, but then implemented for the next features
return function (PDO $db) {
    $db->exec("
        CREATE TABLE IF NOT EXISTS users (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          username TEXT NOT NULL UNIQUE,
          password_hash TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS media (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
          stored_name TEXT NOT NULL,       -- random file name in storage
          original_name TEXT NOT NULL,     -- name used when downloading
          mime TEXT NOT NULL,              -- type: image/jpeg, video/mp4, audio/mpeg
          kind TEXT NOT NULL CHECK (kind IN ('photo', 'video', 'audio')),
          style TEXT,                      -- camera style
          size_bytes INTEGER NOT NULL,
          has_thumb INTEGER NOT NULL DEFAULT 0,
          created_at TEXT NOT NULL         -- date the photo/video was made (from the file)
        );

        CREATE INDEX IF NOT EXISTS media_by_user_and_date ON media (user_id, created_at);
    ");
};
