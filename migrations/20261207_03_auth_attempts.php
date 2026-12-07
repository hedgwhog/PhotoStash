<?php
// Failed logins and signups
return function (PDO $db) {
    $db->exec("
        CREATE TABLE IF NOT EXISTS auth_attempts (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          kind TEXT NOT NULL CHECK (kind IN ('login', 'signup')),
          username TEXT NOT NULL,
          ip TEXT NOT NULL,
          attempted_at INTEGER NOT NULL  -- unix time
        );

        CREATE INDEX IF NOT EXISTS auth_attempts_by_username ON auth_attempts (kind, username, attempted_at);
        CREATE INDEX IF NOT EXISTS auth_attempts_by_ip ON auth_attempts (kind, ip, attempted_at);
    ");
};
