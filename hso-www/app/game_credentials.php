<?php
declare(strict_types=1);

const GAME_PASSWORD_PREFIX = '{HSO-PBKDF2-SHA256-V1}$';
const GAME_PASSWORD_ROUNDS = 600000;

function game_login_name(string $name): bool
{
    return game_credential($name) || preg_match('/\Aknightauto_hsr_[0-9]{1,30}\z/D', $name) === 1;
}

function game_login_password(string $password): bool
{
    return $password !== '' && strlen($password) <= 255 && !str_contains($password, chr(0));
}

function game_password_legacy(string $stored): bool
{
    return !str_starts_with($stored, GAME_PASSWORD_PREFIX);
}

function game_password_hash(string $password): string
{
    $salt = random_bytes(16);
    $digest = hash_pbkdf2('sha256', $password, $salt, GAME_PASSWORD_ROUNDS, 32, true);
    return GAME_PASSWORD_PREFIX . bin2hex($salt) . '$' . bin2hex($digest);
}

function game_password_verify(string $password, string $stored): bool
{
    if (!game_login_password($password)) return false;
    if (game_password_legacy($stored)) return $stored !== '' && hash_equals($stored, $password);
    if (!preg_match('/\A([a-f0-9]{32})\$([a-f0-9]{64})\z/D', substr($stored, strlen(GAME_PASSWORD_PREFIX)), $parts)) {
        return false;
    }
    $digest = hash_pbkdf2('sha256', $password, hex2bin($parts[1]), GAME_PASSWORD_ROUNDS, 32, true);
    return hash_equals($parts[2], bin2hex($digest));
}

function game_authenticate(string $name, string $password): ?array
{
    if (!game_login_name($name) || !game_login_password($password)) return null;
    $sql = 'SELECT id,user,pass,status,`lock` FROM account WHERE user=? LIMIT 1';
    $account = one($sql, [$name]);
    $stored = (string)($account['pass'] ?? '');
    if (!game_password_verify($password, $stored)) {
        // Keep unknown accounts and legacy failures on the same hashing path as known accounts.
        if (game_password_legacy($stored)) {
            hash_pbkdf2('sha256', $password, str_repeat(chr(0), 16), GAME_PASSWORD_ROUNDS, 32, true);
        }
        return null;
    }
    if (!game_password_legacy($account['pass'])) return $account;

    $encoded = game_password_hash($password);
    $updated = query('UPDATE account SET pass=? WHERE id=? AND BINARY pass=?', [$encoded, $account['id'], $account['pass']]);
    if ($updated->rowCount() === 1) {
        $account['pass'] = $encoded;
        return $account;
    }
    // Another login or a password change can win the conditional update.
    $latest = one('SELECT id,user,pass,status,`lock` FROM account WHERE id=? AND user=?', [$account['id'], $name]);
    return $latest && game_password_verify($password, (string)$latest['pass']) ? $latest : null;
}
