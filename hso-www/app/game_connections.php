<?php
declare(strict_types=1);

const GAME_CONNECTION_PREFIX = 'feature_connection.';
const GAME_DEFAULT_PORT = 19129;
// Cổng JDBC mặc định nếu mysql-host không ghi cổng.
const GAME_DATABASE_PORT = 3306;

function game_local_database_host(string $host): bool
{
    $host = strtolower(trim($host));
    return in_array($host, ['localhost', '::1', '[::1]'], true)
        || preg_match('/\A127(?:\.[0-9]{1,3}){3}\z/D', $host) === 1;
}

function game_conf_database_conflict(int $port, array $entries): bool
{
    global $appConfig;
    $host = trim($entries['mysql-host'] ?? '127.0.0.1');
    $dbPort = GAME_DATABASE_PORT;
    if (preg_match('/\A(\[::1\]|[^:]+):([0-9]{1,5})\z/', $host, $parts)) {
        $host = $parts[1];
        $dbPort = (int)$parts[2];
    }
    return ($port === $dbPort && game_local_database_host($host))
        || ($port === (int)$appConfig['db_port'] && game_local_database_host($appConfig['db_host']));
}

function game_connection_entries(array $entries): array
{
    $connections = [];
    foreach ($entries as $key => $value) {
        if (!str_starts_with($key, GAME_CONNECTION_PREFIX)) continue;
        $name = substr($key, strlen(GAME_CONNECTION_PREFIX));
        if (!preg_match('/\A[a-z][a-z0-9_]{1,59}\z/D', $name)) continue;
        $connections[$name] = $value;
    }
    ksort($connections);
    return $connections;
}

function game_network_read(): array
{
    $path = game_control_path();
    $raw = game_control_bytes($path);
    $entries = game_control_entries($raw);
    $port = $entries['port'] ?? (string)GAME_DEFAULT_PORT;
    return [
        'path' => $path,
        'revision' => game_control_revision($path, $raw),
        'writable' => is_writable($path) && is_writable(dirname($path)),
        'port' => $port,
        'database_conflict' => preg_match('/\A\+?[0-9]+\z/D', $port) === 1
            && game_conf_database_conflict((int)$port, $entries),
        'name' => $entries['server_name'] ?? '',
        'database' => $entries['mysql-database'] ?? 'hso',
        'connections' => game_connection_entries($entries),
    ];
}

function game_conf_text(string $value, int $limit): string
{
    if (strlen($value) > $limit || preg_match('//u', $value) !== 1 || preg_match('/[#\x00-\x1f\x7f]/', $value)) {
        throw new InvalidArgumentException('Giá trị trong hso.conf cần là văn bản một dòng, không chứa dấu #.');
    }
    return $value;
}

function game_conf_port(string $port, array $entries): int
{
    if (!digits($port) || strlen($port) > 5 || (int)$port < 1 || (int)$port > 65535) {
        throw new InvalidArgumentException('Cổng game phải là số nguyên từ 1 đến 65535.');
    }
    if (game_conf_database_conflict((int)$port, $entries)) {
        throw new InvalidArgumentException('Cổng game ' . (int)$port . ' trùng cổng MySQL/MariaDB trên máy này. Chọn cổng game riêng trong hso.conf.');
    }
    $existing = [];
    foreach (['live_config', 'server_control_config'] as $readConfig) {
        try { $existing[] = $readConfig()['port']; }
        catch (RuntimeException $e) { /* A connector may be unconfigured while the game is offline. */ }
    }
    if (in_array((int)$port, $existing, true)) {
        throw new InvalidArgumentException('Cổng game đang trùng với cổng cầu nối hoặc bộ điều khiển.');
    }
    return (int)$port;
}

function game_connection_update(string $action, string $revision): array
{
    global $appConfig;
    return game_control_write($revision, 'game_' . $action, static function (string $raw) use ($action, $appConfig): array {
        $entries = game_control_entries($raw);
        if (($entries['mysql-database'] ?? 'hso') !== $appConfig['db_name']) {
            throw new InvalidArgumentException('hso.conf và website đang trỏ đến hai database khác nhau. Kiểm tra đường dẫn đã khai báo.');
        }
        if ($action === 'save_hso_network' || $action === 'save_hso_port') {
            $port = game_conf_port(input('game_port'), $entries);
            if ($action === 'save_hso_port') return [['port' => $port], ['keys' => ['port']]];
            $name = game_conf_text(input('game_name'), 150);
            return [['port' => $port, 'server_name' => $name], ['keys' => ['port', 'server_name']]];
        }
        $name = app_connection_key(input('hso_connection_key'));
        $key = GAME_CONNECTION_PREFIX . $name;
        if ($action === 'delete_hso_connection') {
            return [[$key => null], ['keys' => [$key]]];
        }
        if ($action !== 'save_hso_connection') throw new InvalidArgumentException('Thao tác hso.conf không hợp lệ.');
        if (!isset($entries[$key]) && count(game_connection_entries($entries)) >= 50) {
            throw new InvalidArgumentException('Tối đa 50 kết nối trong hso.conf.');
        }
        $value = game_conf_text(app_connection_value(input('hso_connection_type'), input('hso_connection_value')), 1500);
        return [[$key => $value], ['keys' => [$key]]];
    });
}
