<?php
declare(strict_types=1);

function game_auth_client_schema_sql(): string
{
    return <<<'SQL'
CREATE TABLE IF NOT EXISTS web_game_auth_clients (
    game_code VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    game_name VARCHAR(80) NOT NULL,
    key_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    enabled TINYINT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL;
}

function game_auth_slug(string $value): bool
{
    return preg_match('/\A[a-z0-9][a-z0-9_-]{1,39}\z/D', $value) === 1;
}

function game_auth_token(string $value): bool
{
    return preg_match('/\A[a-f0-9]{64}\z/D', $value) === 1;
}

function game_auth_client_allowed(string $game, string $token): bool
{
    if (!game_auth_slug($game) || !game_auth_token($token)) return false;
    $client = one('SELECT key_hash,enabled FROM web_game_auth_clients WHERE game_code=?', [$game]);
    return $client && (int)$client['enabled'] === 1 && hash_equals($client['key_hash'], hash('sha256', $token));
}

function game_wallet_proof(array $account, string $game, string $keyHash): string
{
    return hash_hmac('sha256', json_encode([
        'nro-wallet-v1', (string)$account['id'], $account['user'], $account['pass'], $game,
    ], JSON_THROW_ON_ERROR), $keyHash);
}

function game_auth_manage_client(string $action, string $game): ?string
{
    if (!game_auth_slug($game)) throw new InvalidArgumentException('Mã game cần 2–40 ký tự chữ thường, số, gạch dưới hoặc gạch ngang.');
    if (!in_array($action, ['create', 'rotate', 'pause', 'resume'], true)) throw new InvalidArgumentException('Thao tác không hợp lệ.');
    $name = $action === 'create' ? validated_text('game_name', 80) : '';
    $token = in_array($action, ['create', 'rotate'], true) ? bin2hex(random_bytes(32)) : null;
    db()->beginTransaction();
    try {
        $client = one('SELECT enabled FROM web_game_auth_clients WHERE game_code=? FOR UPDATE', [$game]);
        if ($action === 'create') {
            if ($client) throw new InvalidArgumentException('Mã game này đã tồn tại.');
            query('INSERT INTO web_game_auth_clients (game_code,game_name,key_hash,enabled,updated_at) VALUES (?,?,?,1,NOW())',
                [$game, $name, hash('sha256', $token)]);
        } elseif (!$client) {
            throw new InvalidArgumentException('Không tìm thấy mã game.');
        } elseif ($action === 'rotate') {
            query('UPDATE web_game_auth_clients SET key_hash=?,updated_at=NOW() WHERE game_code=?', [hash('sha256', $token), $game]);
        } else {
            query('UPDATE web_game_auth_clients SET enabled=?,updated_at=NOW() WHERE game_code=?', [$action === 'resume' ? 1 : 0, $game]);
        }
        audit('shared_game_' . $action, $game);
        db()->commit();
        return $token;
    } catch (Throwable $error) {
        if (db()->inTransaction()) db()->rollBack();
        throw $error;
    }
}
