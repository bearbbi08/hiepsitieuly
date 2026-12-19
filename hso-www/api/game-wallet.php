<?php
declare(strict_types=1);

header('X-Sparks-Coin-Web: hso-2');

function game_wallet_reply(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    game_wallet_reply(405, ['error' => 'method']);
}
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0])) !== 'application/json') {
    game_wallet_reply(415, ['error' => 'content_type']);
}

define('SPARKS_GAME_AUTH_API', true);
try {
    require dirname(__DIR__) . '/app/bootstrap.php';
    require dirname(__DIR__) . '/app/coin_topups.php';
    require_once dirname(__DIR__) . '/app/nro_wallet.php';
    if (!hso_protected_transport()) {
        game_wallet_reply(403, ['error' => 'https_required']);
    }
    if (!game_auth_client_allowed('nro-coin', (string)($_SERVER['HTTP_X_SPARKS_KEY'] ?? ''))) {
        game_wallet_reply(401, ['error' => 'invalid_key']);
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if ($raw === false || strlen($raw) > 4096) {
        game_wallet_reply(413, ['error' => 'body_size']);
    }
    try {
        $input = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        game_wallet_reply(400, ['error' => 'invalid_request']);
    }
    if (!is_array($input) || !is_string($input['username'] ?? null) || !game_login_name($input['username'])
        || !is_string($input['login_code'] ?? null) || !game_auth_slug($input['login_code'])
        || !is_string($input['proof'] ?? null) || !game_auth_token($input['proof'])) {
        game_wallet_reply(400, ['error' => 'invalid_request']);
    }
    $id = nro_wallet_number($input['account_id'] ?? null, NRO_DIAMOND_LIMIT, 'Mã tài khoản');
    $name = $input['username'];
    $proof = ['code' => $input['login_code'], 'token' => $input['proof']];
    $server = nro_wallet_number($input['server_id'] ?? null, NRO_DIAMOND_LIMIT, 'Mã máy chủ');
    if ($server !== nro_wallet_config()['server_id']) {
        game_wallet_reply(409, ['message' => 'Mã máy chủ của HSO và NRO cần khớp nhau.']);
    }
    if (!rate_attempt('nro-wallet', (string)$id, 120)) {
        game_wallet_reply(429, ['message' => 'Bạn đã gửi nhiều yêu cầu. Hãy đợi rồi thử lại.']);
    }

    $action = $input['action'] ?? '';
    if ($action === 'exchange') {
        apply_admin_connections();
    }
    $data = match ($action) {
        'quote' => nro_wallet_quote($id, $name, $proof),
        'topups' => hso_topup_info(nro_wallet_account($id, $name, $proof)),
        'topup' => ['id' => hso_topup_create(
            nro_wallet_account($id, $name, $proof),
            is_string($input['request_key'] ?? null) ? $input['request_key'] : '',
            nro_wallet_number($input['vnd'] ?? null, COIN_MAX, 'Số tiền nạp')
        )],
        'exchange' => nro_wallet_exchange(
            $id, $name, is_string($input['request_key'] ?? null) ? $input['request_key'] : '',
            nro_wallet_number($input['packs'] ?? null, NRO_DIAMOND_LIMIT, 'Số lượt đổi'),
            nro_wallet_number($input['version'] ?? null, 4294967295, 'Phiên bản tỷ lệ'), $proof
        ),
        default => throw new NroWalletError('Thao tác ví không hợp lệ.', 400),
    };
    game_wallet_reply(200, ['ok' => true, 'data' => $data]);
} catch (NroWalletError | InvalidArgumentException $error) {
    game_wallet_reply($error instanceof NroWalletError ? $error->getCode() : 409, ['message' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log('[HSO NRO Wallet] ' . get_class($error) . ' ' . $error->getCode());
    game_wallet_reply(503, ['error' => 'unavailable']);
}
