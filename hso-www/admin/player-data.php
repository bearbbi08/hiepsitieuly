<?php
declare(strict_types=1);
define('SPARKS_ADMIN', true);
require dirname(__DIR__) . '/app/bootstrap.php';
if (!admin()) {
    http_response_code(401);
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    exit;
}
session_write_close();
require dirname(__DIR__) . '/app/live_game.php';
require dirname(__DIR__) . '/app/player_admin.php';

if (array_key_exists('icon', $_GET)) {
    $icon = $_GET['icon'];
    if (!is_string($icon) || !preg_match('/^-?[0-9]{1,5}$/D', $icon) || (int)$icon < -32768 || (int)$icon > 32767) {
        http_response_code(404);
        exit;
    }
    try {
        $response = live_read('/v1/player-icon/' . (int)$icon);
        $png = base64_decode((string)($response['png'] ?? ''), true);
        if ($png === false || !str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: image/png');
        header('Cache-Control: private, max-age=300');
        echo $png;
    } catch (InvalidArgumentException | RuntimeException $exception) {
        http_response_code(404);
    }
    exit;
}

header('Content-Type: application/json; charset=utf-8');
try {
    $group = player_admin_get_int('group', 0, 12);
    if (!isset(PLAYER_ADMIN_CATALOGS[$group])) throw new InvalidArgumentException('Nhóm vật phẩm không hợp lệ.');
    $response = live_read('/v1/player-catalog/' . $group);
    echo json_encode(['items' => $response['items']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException | RuntimeException $exception) {
    http_response_code($exception instanceof InvalidArgumentException ? 422 : 503);
    echo json_encode(['error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE);
}
