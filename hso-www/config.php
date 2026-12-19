<?php
declare(strict_types=1);

// Trình cài đặt ghi cấu hình riêng ngoài thư mục phục vụ web.
$root = dirname(__DIR__);
$private = $root . '/.private/web.json';
$raw = @file_get_contents($private);
try {
    if ($raw === false) throw new RuntimeException();
    $settings = json_decode(preg_replace('/^\xEF\xBB\xBF/', '', $raw), true, 16, JSON_THROW_ON_ERROR);
    if (!isset($settings['db_host'], $settings['db_port'], $settings['db_name'], $settings['db_user'], $settings['db_pass'])) {
        throw new RuntimeException();
    }
} catch (JsonException | RuntimeException $e) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Thiếu cấu hình kết nối SPARKS hoặc tệp không hợp lệ. Hãy chạy lại trình cài đặt.');
}

return $settings + [
    'base_path' => null,
    'timezone' => 'Asia/Ho_Chi_Minh',
    'game_config_path' => $root . '/HSOSPK/hso.conf',
    'game_bridge_config' => $root . '/HSOSPK/web-admin.properties',
    'game_supervisor_config' => $root . '/HSOSPK/server-control.properties',
    'telegram_bot_token' => '',
];
