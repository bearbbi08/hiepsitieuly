<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
$appConfig = require dirname(__DIR__) . '/config.php';
require_once __DIR__ . '/app_connections.php';
require_once __DIR__ . '/game_credentials.php';
require_once __DIR__ . '/request_transport.php';
date_default_timezone_set($appConfig['timezone']);

function h($text): string { return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function base_path(): string {
    global $appConfig;
    if ($appConfig['base_path'] !== null) return rtrim((string)$appConfig['base_path'], '/');
    $root = str_replace('\\', '/', dirname(__DIR__));
    $file = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '');
    $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
    $relative = strpos($file, $root . '/') === 0 ? substr($file, strlen($root)) : '';
    return $relative !== '' && substr($script, -strlen($relative)) === $relative
        ? rtrim(substr($script, 0, -strlen($relative)), '/') : '';
}
function url(string $path = ''): string { return base_path() . '/' . ltrim($path, '/'); }
function redirect(string $path = ''): void { header('Location: ' . url($path), true, 303); exit; }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function fail_page(string $title, string $message, int $code = 503): void {
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . h($title) . '</title><link rel="stylesheet" href="' . h(url('public/site.css')) . '"></head><body class="admin-body"><main class="install-shell panel"><h1>' . h($title) . '</h1><p>' . h($message) . '</p><a href="' . h(url('admin/')) . '">Trang quản trị</a></main></body></html>';
    exit;
}
$telegramCli = PHP_SAPI === 'cli' && defined('SPARKS_TELEGRAM_CLI');
$gameAuthApi = defined('SPARKS_GAME_AUTH_API');
if (!$telegramCli && !$gameAuthApi) {
    set_exception_handler(function (Throwable $e): void {
        error_log('[SPARKS web] ' . get_class($e) . ': ' . $e->getMessage());
        fail_page('Chưa thể xử lý yêu cầu', 'Hãy kiểm tra Apache/PHP, MySQL hoặc MariaDB và cấu hình kết nối. Chi tiết được ghi trong nhật ký PHP của máy chủ.');
    });
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store, max-age=0');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('SPARKS_' . substr(hash('sha256', base_path()), 0, 10));
    session_set_cookie_params([
        'lifetime' => 0, 'path' => url(),
        'secure' => hso_is_https(),
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
}

function db(): PDO {
    global $appConfig;
    static $db;
    if (!$db) {
        if (!extension_loaded('pdo_mysql')) {
            if (defined('SPARKS_GAME_AUTH_API') || (PHP_SAPI === 'cli' && defined('SPARKS_TELEGRAM_CLI'))) {
                throw new RuntimeException('Thiếu PDO MySQL.');
            }
            fail_page('Thiếu PDO MySQL', 'Bật extension pdo_mysql trong php.ini rồi khởi động lại Apache.');
        }
        $db = new PDO('mysql:host=' . $appConfig['db_host'] . ';port=' . (int)$appConfig['db_port'] . ';dbname=' . $appConfig['db_name'] . ';charset=utf8mb4', $appConfig['db_user'], $appConfig['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $db;
}
function query(string $sql, array $args = []): PDOStatement { $q = db()->prepare($sql); $q->execute($args); return $q; }
function one(string $sql, array $args = []): ?array { $row = query($sql, $args)->fetch(); return $row === false ? null : $row; }
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function check_csrf(): void {
    if (!is_post() || !is_string($_POST['csrf'] ?? null) || !hash_equals(csrf(), $_POST['csrf'])) fail_page('Phiên biểu mẫu đã hết hạn', 'Tải lại trang và thử lại.', 403);
}
function input(string $key): string { return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : ''; }
function flash(string $text, string $kind = 'success'): void { $_SESSION['flash'] = ['text' => $text, 'kind' => $kind]; }
function messages(): void {
    if (isset($_SESSION['flash'])) { $f = $_SESSION['flash']; unset($_SESSION['flash']); echo '<div role="status" class="alert ' . h($f['kind']) . '">' . h($f['text']) . '</div>'; }
}
function defaults(): array {
    return [
        'title' => 'SPARKS', 'server_name' => 'SPARKS', 'operator' => 'SPARKS',
        'welcome' => 'Chào mừng bạn đến với SPARKS', 'zalo_url' => 'https://zalo.me/',
        'android_url' => '', 'java_url' => '', 'pc_url' => '', 'ios_url' => '',
        'registration_open' => true, 'activation_fee' => 10000,
        'maintenance_enabled' => false,
        'maintenance_message' => 'Website đang được bảo trì. Bạn vui lòng quay lại sau nhé!',
        'maintenance_until' => '', 'support' => 'Liên hệ quản trị viên qua nhóm Zalo để được hỗ trợ.',
        'bank_name' => '', 'bank_account' => '', 'bank_owner' => '', 'public_codes' => [],
    ];
}
function settings(bool $refresh = false): array {
    static $cache;
    if ($cache === null || $refresh) {
        $row = one('SELECT value_json FROM web_settings WHERE id=1');
        $cache = array_replace(defaults(), $row ? (json_decode($row['value_json'], true) ?: []) : []);
    }
    return $cache;
}
function audit(string $action, string $target = '', array $details = [], ?string $actor = null): void {
    $who = $actor ?? ('admin:' . (int)($_SESSION['admin_id'] ?? 0));
    query('INSERT INTO web_audit (actor,action,target,details,ip,created_at) VALUES (?,?,?,?,?,NOW())', [
        $who, $action, $target, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), substr($_SERVER['REMOTE_ADDR'] ?? 'cli', 0, 64),
    ]);
}
function save_settings(array $changes, string $action, ?callable $beforeCommit = null): void {
    db()->beginTransaction();
    try {
        $row = one('SELECT value_json FROM web_settings WHERE id=1 FOR UPDATE');
        $previous = array_replace(defaults(), json_decode($row['value_json'], true) ?: []);
        $value = array_replace($previous, $changes);
        query('UPDATE web_settings SET value_json=? WHERE id=1', [json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        if ($beforeCommit !== null) $beforeCommit($previous, $value);
        audit($action, 'website', $changes);
        db()->commit(); settings(true);
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
}
function admin(): ?array {
    if (empty($_SESSION['admin_id'])) return null;
    $now = time();
    if ($now - (int)($_SESSION['admin_touch'] ?? 0) > 1800 || $now - (int)($_SESSION['admin_start'] ?? 0) > 43200) {
        unset($_SESSION['admin_id']); return null;
    }
    $a = one('SELECT id,username,session_version FROM web_admins WHERE id=?', [(int)$_SESSION['admin_id']]);
    if (!$a || (int)$a['session_version'] !== (int)($_SESSION['admin_version'] ?? 0)) { unset($_SESSION['admin_id']); return null; }
    $_SESSION['admin_touch'] = $now;
    return $a;
}
function require_admin(): array { $a = admin(); if (!$a) redirect('admin/login.php'); return $a; }
function player(): ?array {
    if (empty($_SESSION['game_id'])) return null;
    $a = one('SELECT id,user,pass,coin,status,`lock`,`char`,create_time FROM account WHERE id=?', [(int)$_SESSION['game_id']]);
    if (!$a || (int)$a['lock'] !== 0 || !hash_equals((string)($_SESSION['game_auth'] ?? ''), hash('sha256',(string)$a['pass']))) { unset($_SESSION['game_id'],$_SESSION['game_auth']); return null; }
    unset($a['pass']);
    return $a;
}
function require_player(): array { $p = player(); if (!$p) redirect('pages/dangnhap.php'); return $p; }
function game_credential(string $value, int $min = 1): bool { return (bool)preg_match('/\A[a-zA-Z0-9@.]{' . $min . ',15}\z/D', $value); }
function rate_bucket(string $realm, ?string $source): string {
    return hash('sha256', $realm . '|' . ($source ?? $_SERVER['REMOTE_ADDR'] ?? 'local'));
}
function rate_attempt(string $realm, ?string $source = null, int $limit = 8): bool {
    $bucket = rate_bucket($realm, $source);
    $now = time();
    query('INSERT INTO web_login_attempts (bucket,attempts,window_start) VALUES (?,1,?) ON DUPLICATE KEY UPDATE attempts=IF(window_start < ?,1,attempts+1),window_start=IF(window_start < ?,?,window_start)', [$bucket,$now,$now-900,$now-900,$now]);
    return (int)(one('SELECT attempts FROM web_login_attempts WHERE bucket=?', [$bucket])['attempts'] ?? PHP_INT_MAX) <= $limit;
}
function reset_rate(string $realm, ?string $source = null): void { query('DELETE FROM web_login_attempts WHERE bucket=?', [rate_bucket($realm, $source)]); }
function text_length(string $text): int { return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text); }
function digits(string $text): bool { return (bool)preg_match('/\A[0-9]+\z/D', $text); }
function validated_text(string $key, int $max, bool $required = true): string {
    $s = input($key);
    if (($required && $s === '') || text_length($s) > $max) throw new InvalidArgumentException('Trường ' . $key . ' cần có nội dung, tối đa ' . $max . ' ký tự.');
    return $s;
}
function valid_link(string $s): bool { return $s === '' || (filter_var($s, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($s, PHP_URL_SCHEME)), ['http','https'], true)); }

function apply_admin_connections(): void {
    global $appConfig;
    try {
        $appConfig = app_connection_apply($appConfig, settings());
    } catch (PDOException $e) {
        // A fresh installation can load bootstrap before creating web_settings.
        if (($e->errorInfo[1] ?? 0) !== 1146) throw $e;
    }
}

if ($gameAuthApi) return;
if ($telegramCli) {
    apply_admin_connections();
    return;
}
// Không mở trình tạo quản trị viên khi dùng bản dữ liệu công khai.
if (defined('SPARKS_ADMIN') && !one('SELECT id FROM web_admins LIMIT 1')) {
    fail_page('Chưa có dữ liệu quản trị', 'Cần khôi phục dữ liệu quản trị riêng để đăng nhập bằng tài khoản cũ.', 403);
}
apply_admin_connections();
if (!defined('SPARKS_ADMIN')) {
    $s = settings();
    if ($s['maintenance_enabled'] && !admin()) {
        header('Retry-After: 600'); http_response_code(503);
        require __DIR__ . '/maintenance.php'; exit;
    }
}
