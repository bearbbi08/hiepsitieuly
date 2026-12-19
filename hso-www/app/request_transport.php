<?php
declare(strict_types=1);

function hso_connection_ip(): string
{
    // Apache sets this from the connection, independently of mod_remoteip.
    $ip = $_SERVER['HSO_CONNECTION_IP'] ?? $_SERVER['REDIRECT_HSO_CONNECTION_IP'] ?? '';
    return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '';
}

function hso_is_https(): bool
{
    if (in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)) {
        return true;
    }

    global $appConfig;
    $proxies = $appConfig['nro_wallet']['trusted_proxies'] ?? [];
    $peer = hso_connection_ip();
    return $peer !== '' && is_array($proxies) && in_array($peer, $proxies, true)
        && strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function hso_protected_transport(): bool
{
    if (hso_is_https()) {
        return true;
    }

    $peer = hso_connection_ip();
    $loopback = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', $loopback, true)
        && ($peer === '' || in_array($peer, $loopback, true))
        && preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::\d+)?\z/iD', (string)($_SERVER['HTTP_HOST'] ?? '')) === 1
        && !isset($_SERVER['HTTP_FORWARDED']) && !isset($_SERVER['HTTP_X_FORWARDED_FOR'])
        && !isset($_SERVER['HTTP_X_FORWARDED_HOST']) && !isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
        && !isset($_SERVER['HTTP_CF_CONNECTING_IP']);
}
