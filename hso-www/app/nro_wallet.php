<?php
declare(strict_types=1);

require_once __DIR__ . '/coins.php';
require_once __DIR__ . '/game_auth_clients.php';

const NRO_DIAMOND_LIMIT = 2147483647;

final class NroWalletError extends RuntimeException
{
    public function __construct(string $message, int $status = 409)
    {
        parent::__construct($message, $status);
    }
}

function nro_wallet_config(): array
{
    global $appConfig;
    $settings = $appConfig['nro_wallet'] ?? [];
    $schema = $settings['db_name'] ?? 'rto';
    $server = $settings['server_id'] ?? 1;
    if (!is_string($schema) || !preg_match('/\A[a-zA-Z0-9_]{1,64}\z/D', $schema)
        || !is_int($server) || $server < 1 || $server > 2147483647) {
        throw new NroWalletError('Kiểm tra cấu hình ví NRO trên HSO.', 503);
    }
    return ['db_name' => $schema, 'server_id' => $server];
}

function nro_wallet_number(mixed $value, int $max, string $label): int
{
    $raw = is_int($value) || is_string($value) ? (string)$value : '';
    if (!preg_match('/\A[1-9][0-9]{0,15}\z/D', $raw) || (int)$raw > $max) {
        throw new NroWalletError($label . ' cần là số nguyên dương hợp lệ.', 400);
    }
    return (int)$raw;
}

function nro_wallet_require_schema(array $config): string
{
    if (!coin_schema_ready()) {
        throw new NroWalletError('Ví Coin HSO cần được nâng cấp trước khi chuyển đổi.', 503);
    }
    $tables = query("SELECT TABLE_NAME, LOWER(ENGINE) FROM information_schema.TABLES WHERE TABLE_SCHEMA=?
        AND TABLE_NAME IN ('nro_web_coin_rate','nro_web_coin_exchange','rto_player','rto_user','rto_hso_account','rto_order')",
        [$config['db_name']])->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($tables) !== 6 || array_filter($tables, static fn ($engine) => $engine !== 'innodb')) {
        throw new NroWalletError('Kiểm tra bảng rto và quyền kết nối từ HSO trên cùng MariaDB.', 503);
    }
    return '`' . $config['db_name'] . '`';
}

function nro_wallet_account(int $id, string $name, ?array $proof, bool $lock = false): array
{
    $account = one('SELECT id,user,pass,coin,status,`lock`,ac_admin FROM account WHERE id=?'
        . ($lock ? ' FOR UPDATE' : ''), [$id]);
    if (!$account || !hash_equals($account['user'], $name) || (int)$account['status'] !== 0 || (int)$account['lock'] !== 0) {
        throw new NroWalletError('Tài khoản HSO cần còn hiệu lực và đã được duyệt.', 403);
    }
    if ($proof === null) {
        $valid = hash_equals(hash('sha256', $account['pass']), (string)($_SESSION['game_auth'] ?? ''));
    } else {
        $client = one('SELECT key_hash,enabled FROM web_game_auth_clients WHERE game_code=?', [$proof['code']]);
        $valid = $client && (int)$client['enabled'] === 1
            && hash_equals(game_wallet_proof($account, $proof['code'], $client['key_hash']), $proof['token']);
    }
    if (!$valid) {
        throw new NroWalletError('Phiên xác minh HSO đã hết hiệu lực. Hãy đăng xuất và đăng nhập lại.', 401);
    }
    return $account;
}

function nro_wallet_snapshot(string $schema, int $server, array $account): array
{
    $balance = coin_integer((string)$account['coin']);
    $rate = one("SELECT coin_per_pack,diamond_per_pack,enabled,version FROM $schema.nro_web_coin_rate WHERE server_id=?", [$server]);
    $target = one("SELECT p.id AS player_id, p.user_id, p.name, p.diamond,
        GREATEST(p.is_lock,u.is_lock,IF(u.lock_time>NOW(),1,0)) AS locked,
        (SELECT COALESCE(SUM(x.diamonds),0) FROM $schema.nro_web_coin_exchange x
            WHERE x.server_id=p.server AND x.player_id=p.id AND x.rto_user_id=p.user_id
              AND x.hso_account_id=h.hso_account_id AND x.delivered_at IS NULL) AS pending,
        (SELECT COALESCE(SUM(o.diamond),0) FROM $schema.rto_order o
            WHERE o.server=p.server AND o.user_id=p.user_id AND o.status=0 AND o.type<>4 AND o.diamond>0) AS legacy_pending
        FROM $schema.rto_hso_account h JOIN $schema.rto_user u ON h.rto_user_id=u.id
        JOIN $schema.rto_player p ON p.user_id=u.id AND p.server=u.server
        WHERE h.hso_account_id=? AND p.server=?", [$account['id'], $server]);
    $coins = $rate ? coin_integer((string)$rate['coin_per_pack'], false) : 0;
    $diamonds = $rate ? nro_wallet_number($rate['diamond_per_pack'], NRO_DIAMOND_LIMIT, 'Tỷ lệ kim cương') : 0;
    $reason = match (true) {
        !$rate || (int)$rate['enabled'] !== 1 => 'Admin NRO đang tạm dừng chuyển đổi coin.',
        !$target => 'Hãy đăng nhập game NRO bằng tài khoản HSO và tạo nhân vật trước.',
        (int)($target['locked'] ?? 0) !== 0 => 'Nhân vật hoặc tài khoản NRO đang bị khóa.',
        $balance < $coins => 'Coin HSO hiện tại chưa đủ cho một lượt đổi.',
        default => '',
    };
    $room = $target ? max(0, NRO_DIAMOND_LIMIT - max(0, (int)$target['diamond'])
        - min(NRO_DIAMOND_LIMIT, (int)$target['pending']) - min(NRO_DIAMOND_LIMIT, (int)$target['legacy_pending'])) : 0;
    $maxPacks = $reason === '' ? min(intdiv($balance, $coins), intdiv($room, $diamonds)) : 0;
    if ($reason === '' && $maxPacks === 0) {
        $reason = 'Số dư kim cương và lệnh chờ đã gần giới hạn của nhân vật.';
    }
    return [
        'balance' => $balance, 'coins_per_pack' => $coins, 'diamonds_per_pack' => $diamonds,
        'version' => (int)($rate['version'] ?? 0), 'max_packs' => $maxPacks, 'reason' => $reason,
        'player' => $target['name'] ?? null, 'player_id' => (int)($target['player_id'] ?? 0),
        'rto_user_id' => (int)($target['user_id'] ?? 0),
    ];
}

function nro_wallet_quote(int $id, string $name, ?array $proof = null): array
{
    $account = nro_wallet_account($id, $name, $proof);
    $config = nro_wallet_config();
    return nro_wallet_snapshot(nro_wallet_require_schema($config), $config['server_id'], $account);
}

function nro_wallet_exchange(int $id, string $name, string $request, int $packs, int $version, ?array $proof = null): array
{
    if (!preg_match('/\A[a-f0-9]{32}\z/D', $request) || $packs < 1 || $version < 1) {
        throw new NroWalletError('Biểu mẫu chuyển đổi không hợp lệ.', 400);
    }
    $config = nro_wallet_config();
    $schema = nro_wallet_require_schema($config);
    $server = $config['server_id'];
    db()->beginTransaction();
    try {
        $account = nro_wallet_account($id, $name, $proof, true);
        $receipt = one("SELECT id,hso_account_id,account_user,server_id,packs,rate_version,coins_spent,diamonds,balance_after
            FROM $schema.nro_web_coin_exchange WHERE request_key=?", [$request]);
        if ($receipt) {
            if ((int)$receipt['hso_account_id'] !== $id || $receipt['account_user'] !== $name
                || (int)$receipt['server_id'] !== $server || (int)$receipt['packs'] !== $packs
                || (int)$receipt['rate_version'] !== $version) {
                throw new NroWalletError('Mã giao dịch đã được dùng. Vui lòng mở lại trang.');
            }
            db()->commit();
            return $receipt;
        }

        coin_check_runtime();
        $quote = nro_wallet_snapshot($schema, $server, $account);
        if ($quote['version'] !== $version) {
            throw new NroWalletError('Tỷ lệ đã đổi. Hãy tải lại trang và kiểm tra số coin cần trả.');
        }
        if ($quote['reason'] !== '' || $packs > $quote['max_packs']) {
            throw new NroWalletError($quote['reason'] ?: 'Số lượt đổi vượt số dư coin hoặc hạn mức kim cương.');
        }
        if ((int)$account['ac_admin'] > 0 && !one('SELECT account_id FROM web_coin_defaults WHERE account_id=?', [$id])) {
            throw new NroWalletError('Ví GM cần được khởi tạo trong quản trị Coin HSO.');
        }
        $spent = $packs * $quote['coins_per_pack'];
        $diamonds = $packs * $quote['diamonds_per_pack'];
        $before = $quote['balance'];
        $after = $before - $spent;

        query("INSERT INTO $schema.nro_web_coin_exchange
            (request_key,server_id,hso_account_id,account_user,rto_user_id,player_id,player_name,packs,rate_version,
             coin_per_pack,diamond_per_pack,coins_spent,diamonds,balance_after)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$request,$server,$id,$name,$quote['rto_user_id'],$quote['player_id'],$quote['player'],$packs,$version,
             $quote['coins_per_pack'],$quote['diamonds_per_pack'],$spent,$diamonds,$after]);
        $receiptId = db()->lastInsertId();
        $reason = 'Đổi ' . $diamonds . ' kim cương NRO · Lệnh #' . $receiptId;
        $fingerprint = hash('sha256', json_encode([$id,$server,$packs,$version,$spent,$diamonds], JSON_THROW_ON_ERROR));
        coin_write_locked($account, 'nro:' . $request, $fingerprint, 'game:nro', 'nro_exchange', $spent, $before, $after, $reason);
        audit('nro_coin_exchange', (string)$id, ['exchange_id'=>$receiptId,'spent'=>$spent,'diamonds'=>$diamonds], 'game:nro');
        db()->commit();
        return ['id'=>$receiptId,'coins_spent'=>$spent,'diamonds'=>$diamonds,'balance_after'=>$after];
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $error;
    }
}
