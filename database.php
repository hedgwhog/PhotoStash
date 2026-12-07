<?php
// creates db tables for new migrations
function runMigrations(PDO $db, string $folder): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS migrations (name TEXT PRIMARY KEY, applied_at TEXT NOT NULL)');

    $applied = array_flip($db->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN));
    $files = glob($folder . '/*.php') ?: [];
    sort($files, SORT_STRING);

    foreach ($files as $file) {
        $name = basename($file, '.php');
        if (isset($applied[$name])) {
            continue;
        }

        $migrate = require $file;

        // 2 requests cant run at the same time
        $db->exec('BEGIN IMMEDIATE');
        try {
            $check = $db->prepare('SELECT 1 FROM migrations WHERE name = ?');
            $check->execute([$name]);

            if (!$check->fetchColumn()) {
                $migrate($db);
                $record = $db->prepare('INSERT INTO migrations (name, applied_at) VALUES (?, ?)');
                $record->execute([$name, date('Y-m-d H:i:s')]);
            }
            $db->exec('COMMIT');
        } catch (Throwable $error) {
            $db->exec('ROLLBACK');
            throw $error;
        }
    }
}

function columnExists(PDO $db, string $table, string $column): bool
{
    foreach ($db->query('PRAGMA table_info(' . $table . ')') as $row) {
        if ($row['name'] === $column) {
            return true;
        }
    }
    return false;
}
