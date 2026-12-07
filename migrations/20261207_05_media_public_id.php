<?php
// random ids
return function (PDO $db) {
    if (!columnExists($db, 'media', 'public_id')) {
        $db->exec('ALTER TABLE media ADD COLUMN public_id TEXT');
    }

    $update = $db->prepare('UPDATE media SET public_id = ? WHERE id = ?');
    foreach ($db->query('SELECT id FROM media WHERE public_id IS NULL')->fetchAll() as $row) {
        $update->execute([newPublicId(), $row['id']]);
    }

    $db->exec('CREATE UNIQUE INDEX IF NOT EXISTS media_by_public_id ON media (public_id)');
};
