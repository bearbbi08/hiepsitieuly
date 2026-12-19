<?php
declare(strict_types=1);

function game_auth_reply(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    game_auth_reply(405, ['error' => 'method']);
}
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/json') {
    game_auth_reply(415, ['error' => 'content_type']);
}

define('SPARKS_GAME_AUTH_API', true);
try {
    require dirname(__DIR__) . '/app/bootstrap.php';
    require dirname(__DIR__) . '/app/game_auth_clients.php';
    if (!hso_protected_transport()) {
        game_auth_reply(403, ['error' => 'https_required']);
    }

    $game = (string)($_SERVER['HTTP_X_SPARKS_GAME'] ?? '');
    $token = (string)($_SERVER['HTTP_X_SPARKS_KEY'] ?? '');
    if ($game === 'nro-coin' || !game_auth_client_allowed($game, $token)) game_auth_reply(401, ['error' => 'invalid_game']);
    if (!rate_attempt('shared_game', $game, 2400)) game_auth_reply(429, ['error' => 'retry_later']);

    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if ($raw === false || strlen($raw) > 4096) game_auth_reply(413, ['error' => 'body_size']);
    try { $data = json_decode($raw, true, 8, JSON_THROW_ON_ERROR); }
    catch (JsonException $error) { game_auth_reply(400, ['error' => 'invalid_request']); }
    if (!is_array($data) || !is_string($data['username'] ?? null) || !is_string($data['password'] ?? null)) {
        game_auth_reply(400, ['error' => 'invalid_request']);
    }
    $name = trim($data['username']);
    $password = $data['password'];
    if (!game_login_name($name) || !game_login_password($password)) {
        game_auth_reply(401, ['error' => 'invalid_credentials']);
    }
    $subject = strtolower($name);
    if (!rate_attempt('shared_game_account', $subject, 12)) game_auth_reply(429, ['error' => 'retry_later']);
    $account = game_authenticate($name, $password);
    if (!$account || (int)$account['lock'] !== 0) game_auth_reply(401, ['error' => 'invalid_credentials']);
    reset_rate('shared_game_account', $subject);
    $identity = ['account_id' => (string)$account['id'], 'username' => $account['user']];
    if (($data['wallet_session'] ?? false) === true) {
        $identity['wallet_proof'] = game_wallet_proof($account, $game, hash('sha256', $token));
    }
    game_auth_reply(200, $identity);
} catch (Throwable $error) {
    error_log('[SPARKS shared login] ' . get_class($error) . ' ' . $error->getCode());
    game_auth_reply(503, ['error' => 'unavailable']);
}
