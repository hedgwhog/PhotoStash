<?php
// slows down password guessing and bot signup
const rateLimits = [
    'login' => ['window' => 15 * 60, 'username' => 5, 'ip' => 20],
    'signup' => ['window' => 60 * 60, 'ip' => 10],
];

// Take the same duration to see if username or/and password exist
const waitPasswordHash = '$2y$12$SOd4zY4kkaQ/ZU23Cq3TFeN7e76QmPqEjRMYOmoPCGOUFp5cPnir2';

// IPV6 thingy
function clientIp(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $binary = @inet_pton($ip);

    if ($binary !== false && strlen($binary) === 16) {
        return inet_ntop(substr($binary, 0, 8) . str_repeat("\0", 8)) . '/64';
    }
    return $ip;
}

function secondsUntilAllowed(PDO $db, string $kind, string $username, string $ip): int
{
    $limits = rateLimits[$kind];
    $now = time();
    $since = $now - $limits['window'];
    $wait = 0;

    foreach (['username' => $username, 'ip' => $ip] as $column => $value) {
        if (!isset($limits[$column])) {
            continue;
        }
        $query = $db->prepare("
            SELECT attempted_at FROM auth_attempts
            WHERE kind = ? AND $column = ? AND attempted_at > ?
            ORDER BY attempted_at DESC LIMIT 1 OFFSET ?
        ");
        $query->execute([$kind, $value, $since, $limits[$column] - 1]);
        $attemptedAt = $query->fetchColumn();

        if ($attemptedAt !== false) {
            $wait = max($wait, (int)$attemptedAt + $limits['window'] - $now);
        }
    }
    return $wait;
}

function recordAttempt(PDO $db, string $kind, string $username, string $ip): void
{
    $insert = $db->prepare('INSERT INTO auth_attempts (kind, username, ip, attempted_at) VALUES (?, ?, ?, ?)');
    $insert->execute([$kind, mb_substr($username, 0, 100), $ip, time()]);

    // delete all attempts after a day
    $db->prepare('DELETE FROM auth_attempts WHERE attempted_at < ?')->execute([time() - 86400]);
}

// after the user logs in succesfully, failed attemps count get deleted. So that if someone tries, those attemps keep always stacking.
function clearAttempts(PDO $db, string $username, string $ip): void
{
    $delete = $db->prepare("DELETE FROM auth_attempts WHERE kind = 'login' AND username = ? AND ip = ?");
    $delete->execute([mb_substr($username, 0, 100), $ip]);
}

function waitMessage(int $seconds): string
{
    $minutes = max(1, (int)ceil($seconds / 60));
    return 'Too many attempts. Try again in ' . $minutes . ($minutes === 1 ? ' minute.' : ' minutes.');
}
