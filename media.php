<?php
// finds media by the hash
function newPublicId(): string
{
    return bin2hex(random_bytes(12)); // 96 random bits
}

function isPublicId($value): bool
{
    return is_string($value) && preg_match('/^[a-f0-9]{24}$/', $value) === 1;
}

// A file changed
function findOwnMedia(PDO $db, int $userId, $publicId): ?array
{
    if (!isPublicId($publicId)) {
        return null;
    }
    $query = $db->prepare('SELECT * FROM media WHERE public_id = ? AND user_id = ?');
    $query->execute([$publicId, $userId]);
    return $query->fetch() ?: null;
}

// view media
function findViewableMedia(PDO $db, int $userId, $publicId): ?array
{
    return findOwnMedia($db, $userId, $publicId);
}

// makes sure that names like "example.html" doesnt get saved as tht type.
function downloadName(array $item): string
{
    $storedExtension = strtolower(pathinfo($item['stored_name'], PATHINFO_EXTENSION));

    $name = preg_replace('/[\x00-\x1F\x7F\/\\\\"<>:|?*]/u', '', (string)$item['original_name']) ?? '';
    $name = trim($name, " .");
    if ($name === '') {
        $name = 'photostash';
    }
    return mb_substr(withExtension($name, $storedExtension), -200);
}

// adds a real extension if it doesnt exist yet.
function withExtension(string $name, string $extension): string
{
    $aliases = ['jpeg' => 'jpg', 'jpe' => 'jpg'];
    $current = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $extension = strtolower($extension);

    if (($aliases[$current] ?? $current) === ($aliases[$extension] ?? $extension)) {
        return $name;
    }
    return $name . '.' . $extension;
}
