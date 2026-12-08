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

// makes sure that names like "example.html" doesnt get saved as that type.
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

// File types that can be moved to the front
const faststartTypes = ['video/mp4', 'video/quicktime', 'video/3gpp', 'video/x-m4v', 'audio/mp4', 'audio/x-m4a'];

function faststart(string $path): bool
{
    $size = (int)@filesize($path);
    $file = @fopen($path, 'rb');
    if (!$file) {
        return false;
    }

    // find data
    $moov = $mdat = null;
    for ($pos = 0; $pos < $size; $pos += $length) {
        fseek($file, $pos);
        [$type, $length] = readBox(fread($file, 16), $size - $pos);
        if ($length === 0 || ($type === 'moov' && $moov)) {
            return closeAndFail($file); // broken file, or two indexes
        }
        if ($type === 'moov') {
            $moov = ['pos' => $pos, 'length' => $length];
        } elseif ($type === 'mdat' && !$mdat) {
            $mdat = ['pos' => $pos, 'length' => $length];
        }
    }
    
    if (!$moov || !$mdat || $moov['pos'] < $mdat['pos'] || $moov['length'] > 64 * 1024 * 1024) {
        return closeAndFail($file);
    }

    // faststartfiles get moved to the front, are prioritized by size
    fseek($file, $moov['pos']);
    $index = fread($file, $moov['length']);
    if (strlen($index) !== $moov['length'] || str_contains($index, 'cmov')
        || !shiftChunkPositions($index, 8, $moov['length'], $mdat['pos'], $moov['pos'], $moov['length'])) {
        return closeAndFail($file);
    }

    $temp = $path . '.faststart';
    $out = @fopen($temp, 'wb');
    $end = $moov['pos'] + $moov['length'];
    $ok = $out
        && copyBytes($file, $out, 0, $mdat['pos'])
        && fwrite($out, $index) === $moov['length']
        && copyBytes($file, $out, $mdat['pos'], $moov['pos'] - $mdat['pos'])
        && copyBytes($file, $out, $end, $size - $end);
    fclose($file);
    if ($out) {
        fclose($out);
    }

    clearstatcache(true, $temp);
    if (!$ok || filesize($temp) !== $size || !rename($temp, $path)) {
        @unlink($temp);
        return false;
    }
    return true;
}

function readBox(string $header, int $room): array
{
    if (strlen($header) < 8) {
        return ['', 0, 0];
    }
    $type = substr($header, 4, 4);
    $length = unpack('N', $header)[1];
    $headerLength = 8;

    if ($length === 1 && strlen($header) >= 16) {
        $length = unpack('J', $header, 8)[1]; // large box
        $headerLength = 16;
    } elseif ($length === 0) {
        $length = $room; // box runs to the end
    }
    if ($length < $headerLength || $length > $room) {
        return ['', 0, 0];
    }
    return [$type, $length, $headerLength];
}

// chunk positions
function shiftChunkPositions(string &$index, int $start, int $end, int $from, int $to, int $shift): bool
{
    for ($pos = $start; $pos < $end; $pos += $length) {
        [$type, $length, $headerLength] = readBox(substr($index, $pos, 16), $end - $pos);
        $body = $pos + $headerLength;

        if ($length === 0) {
            return false;
        } elseif (in_array($type, ['trak', 'mdia', 'minf', 'stbl'], true)) {
            if (!shiftChunkPositions($index, $body, $pos + $length, $from, $to, $shift)) {
                return false;
            }
        } elseif ($type === 'stco' || $type === 'co64') {
            [$format, $width] = $type === 'stco' ? ['N', 4] : ['J', 8];
            $count = unpack('N', $index, $body + 4)[1]; // after 4 bytes
            $table = $body + 8;
            if ($table + $count * $width > $pos + $length) {
                return false;
            }
            if ($count === 0) {
                continue;
            }
            $positions = array_map(
                fn ($p) => $p >= $from && $p < $to ? $p + $shift : $p,
                unpack($format . $count, $index, $table)
            );
            if ($width === 4 && max($positions) > 0xFFFFFFFF) {
                return false;
            }
            $index = substr_replace($index, pack($format . '*', ...$positions), $table, $count * $width);
        }
    }
    return true;
}

function copyBytes($in, $out, int $from, int $length): bool
{
    fseek($in, $from);
    return $length === 0 || stream_copy_to_stream($in, $out, $length) === $length;
}

function closeAndFail($file): bool
{
    fclose($file);
    return false;
}
