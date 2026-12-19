<?php
declare(strict_types=1);

const APP_CONNECTION_FILES = [
    'game_config_path' => 'hso.conf',
    'game_bridge_config' => 'web-admin.properties',
    'game_supervisor_config' => 'server-control.properties',
];

function app_connection_profile(array $settings): array
{
    $profile = $settings['app_connections'] ?? [];
    $site = hash('sha256', PHP_OS_FAMILY . '|' . (realpath(dirname(__DIR__)) ?: dirname(__DIR__)));
    if (!is_array($profile)) $profile = [];
    $paths = is_array($profile['paths'] ?? null) ? $profile['paths'] : [];
    $extra = is_array($profile['extra'] ?? null) ? $profile['extra'] : [];
    if (($profile['site'] ?? '') !== $site) {
        // Backups can carry URLs to the new host. File paths are local to the old install.
        $paths = [];
        $extra = array_filter($extra, static fn($connection) => is_array($connection)
            && ($connection['type'] ?? '') === 'url' && is_string($connection['value'] ?? null));
    }
    return ['site' => $site, 'paths' => $paths, 'extra' => $extra];
}

function app_connection_apply(array $base, array $settings): array
{
    $profile = app_connection_profile($settings);
    foreach (APP_CONNECTION_FILES as $key => $file) {
        if (is_string($profile['paths'][$key] ?? null) && $profile['paths'][$key] !== '') {
            $base[$key] = $profile['paths'][$key];
        }
    }
    $connections = is_array($base['feature_connections'] ?? null) ? $base['feature_connections'] : [];
    foreach ($profile['extra'] as $key => $connection) {
        if (is_string($key) && is_array($connection) && is_string($connection['value'] ?? null)) {
            $connections[$key] = $connection['value'];
        }
    }
    $base['feature_connections'] = $connections;
    return $base;
}

function app_connection_absolute(string $value): bool
{
    if ($value === '' || strlen($value) > 1500 || preg_match('/[\x00-\x1f\x7f]/', $value)) return false;
    if (PHP_OS_FAMILY === 'Windows') {
        return (bool)preg_match('~\A[A-Za-z]:[\\\\/][^:]+$~D', $value);
    }
    return $value[0] === '/' && !str_starts_with($value, '//');
}

function app_connection_file(string $value, string $name): string
{
    if (!app_connection_absolute($value)) {
        throw new InvalidArgumentException('Nhập đường dẫn đầy đủ trên máy chủ tới ' . $name . '.');
    }
    $file = realpath($value);
    if ($file === false || strtolower(basename($file)) !== $name || !is_file($file) || !is_readable($file)) {
        throw new InvalidArgumentException('Apache chưa tìm thấy hoặc chưa đọc được ' . $name . '.');
    }
    $document = (string)($_SERVER['DOCUMENT_ROOT'] ?? '');
    $roots = [realpath(dirname(__DIR__))];
    if ($document !== '') $roots[] = realpath($document);
    $normalized = str_replace('\\', '/', $file);
    foreach (array_filter($roots) as $root) {
        $prefix = rtrim(str_replace('\\', '/', $root), '/') . '/';
        $inside = PHP_OS_FAMILY === 'Windows' ? strncasecmp($normalized, $prefix, strlen($prefix)) === 0
            : str_starts_with($normalized, $prefix);
        if ($inside) throw new InvalidArgumentException('Đặt ' . $name . ' ngoài htdocs hoặc thư mục công khai của website.');
    }
    return $file;
}

function app_connection_key(string $key): string
{
    if (!preg_match('/\A[a-z][a-z0-9_]{1,59}\z/D', $key)) {
        throw new InvalidArgumentException('Tên khóa dùng chữ thường, số và dấu gạch dưới, từ 2 đến 60 ký tự.');
    }
    return $key;
}

function app_connection_value(string $type, string $value): string
{
    if ($type === 'path') {
        if (!app_connection_absolute($value)) throw new InvalidArgumentException('Nhập đường dẫn tuyệt đối trên máy chủ.');
    } elseif ($type === 'url') {
        $url = parse_url($value);
        if (strlen($value) > 1500 || !valid_link($value) || !is_array($url)
            || empty($url['host']) || isset($url['user']) || isset($url['pass'])) {
            throw new InvalidArgumentException('Nhập URL HTTP hoặc HTTPS, không kèm tài khoản trong URL.');
        }
    } else {
        throw new InvalidArgumentException('Chọn kiểu đường dẫn hoặc URL.');
    }
    return $value;
}

function app_connection_revision(array $profile): string
{
    return hash('sha256', json_encode($profile, JSON_THROW_ON_ERROR));
}

function app_connection_update(string $action, string $revision): bool
{
    global $appConfig;
    if (!in_array($action, ['save_paths', 'save_connection', 'delete_connection'], true)) {
        throw new InvalidArgumentException('Thao tác cấu hình không hợp lệ.');
    }
    db()->beginTransaction();
    try {
        $row = one('SELECT value_json FROM web_settings WHERE id=1 FOR UPDATE');
        if (!$row) throw new RuntimeException('Chưa khởi tạo cấu hình website.');
        $settings = json_decode($row['value_json'], true, 512, JSON_THROW_ON_ERROR);
        $before = app_connection_profile($settings);
        if (!hash_equals(app_connection_revision($before), $revision)) {
            throw new InvalidArgumentException('Cấu hình đã được thay đổi. Làm mới trang rồi lưu lại.');
        }
        $after = $before;
        $keys = [];
        if ($action === 'save_paths') {
            foreach (APP_CONNECTION_FILES as $key => $name) {
                if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
                    throw new InvalidArgumentException('Thiếu trường ' . $key . '.');
                }
                $value = input($key);
                if ($value === ($before['paths'][$key] ?? $appConfig[$key] ?? '')) continue;
                if ($value === '') {
                    unset($after['paths'][$key]);
                } else {
                    app_connection_file($value, $name);
                    if ($key !== 'game_config_path') local_admin_properties($value, $name);
                    // Retain the configured path, including the symlink on standard Ubuntu installs.
                    $after['paths'][$key] = $value;
                }
                if (($after['paths'][$key] ?? '') !== ($before['paths'][$key] ?? '')) $keys[] = $key;
            }
        } else {
            $key = app_connection_key(input('connection_key'));
            if ($action === 'delete_connection') {
                unset($after['extra'][$key]);
            } else {
                $type = input('connection_type');
                $value = app_connection_value($type, input('connection_value'));
                $label = validated_text('connection_label', 90);
                if (!isset($after['extra'][$key]) && count($after['extra']) >= 50) {
                    throw new InvalidArgumentException('Tối đa 50 kết nối bổ sung.');
                }
                $after['extra'][$key] = ['label' => $label, 'type' => $type, 'value' => $value];
            }
            $keys[] = $key;
        }
        if ($before === $after) {
            db()->rollBack();
            return false;
        }
        $settings['app_connections'] = $after;
        query('UPDATE web_settings SET value_json=? WHERE id=1',
            [json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        audit('app_connections_' . $action, 'config.php', ['keys' => $keys]);
        db()->commit();
        return true;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}
