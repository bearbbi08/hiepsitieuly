<?php
declare(strict_types=1);

// Máy chủ PHP tích hợp không xử lý .htaccess. Chỉ phục vụ các đường dẫn của website.
if (PHP_SAPI !== 'cli-server'
    || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
    || !preg_match('/\A(?:127\.0\.0\.1|localhost|\[::1\])(?::[0-9]+)?\z/i', $_SERVER['HTTP_HOST'] ?? '')) {
    http_response_code(403);
    exit;
}

$path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0]);
if ($path === '/admin') {
    header('Location: /admin/', true, 308);
    exit;
}
if ($path === '/' || $path === '/admin/') $path .= 'index.php';

$script = preg_match('~\A/(?:index|bxh|lich-su-nap|lichsunap|napatm|napthe|thong_tin_game'
    . '|admin/[a-z0-9-]+|pages/(?:dangky|dangnhap|dangxuat|doimatkhau|kichhoat|profile)'
    . '|api/game-(?:auth|wallet))\.php\z~', $path);
$asset = preg_match('~\A/(?:logo\.png|public/[a-z0-9-]+\.(?:css|js)'
    . '|public/player-money/(?:coin|gem|gold)\.png'
    . '|public/images/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.(?:png|gif))\z~', $path);

if ((!$script && !$asset) || !is_file(__DIR__ . $path)) {
    http_response_code(404);
    exit;
}
header('X-Content-Type-Options: nosniff');
if ($asset) {
    $types = ['css' => 'text/css', 'js' => 'application/javascript', 'png' => 'image/png', 'gif' => 'image/gif'];
    header('Content-Type: ' . $types[pathinfo($path, PATHINFO_EXTENSION)]);
    readfile(__DIR__ . $path);
    exit;
}

$_SERVER['SCRIPT_FILENAME'] = __DIR__ . $path;
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $path;
require $_SERVER['SCRIPT_FILENAME'];
