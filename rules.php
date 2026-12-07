<?php
// rules
function usernameError(string $username): string
{
    if ($username === '') {
        return 'Please enter a username.';
    }
    if (!preg_match('/^[a-z0-9_.]{3,20}$/', $username)) {
        return 'Usernames are 3-20 characters (a-z, 0-9, _ and . only.)';
    }
    return '';
}

function passwordError(string $password, string $confirm): string
{
    if (strlen($password) < 8) {
        return 'Your password must be at least 8 characters.';
    }
    // more characters then 72 would be false safety
    if (strlen($password) > 72) {
        return 'Your password can be at most 72 characters.';
    }
    if (!preg_match('/[a-z]/', $password)
        || !preg_match('/[A-Z]/', $password)
        || !preg_match('/[0-9]/', $password)
        || !preg_match('/[^a-zA-Z0-9]/', $password)) {
        return 'Use at least one uppercase letter, lowercase letter, number and symbol.';
    }
    if (!hash_equals($password, $confirm)) {
        return 'The passwords do not match.';
    }
    return '';
}

const passwordHint = 'Rules: 8 characters: A-Z, a-z, 0-9 and a symbol';