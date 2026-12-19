<?php
define('SPARKS_ADMIN', true);
require dirname(__DIR__) . '/app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
if (!admin()) {
    http_response_code(401); echo json_encode(['error' => 'Phiên admin đã hết hạn. Hãy đăng nhập lại.'], JSON_UNESCAPED_UNICODE); exit;
}
require dirname(__DIR__) . '/app/giftcodes.php';
try {
    $rawGroup = $_GET['group'] ?? '4';
    $group = gift_uint($rawGroup, 3, 11, 'Loại vật phẩm');
    $search = $_GET['q'] ?? '';
    if (!is_string($search) || text_length($search) > 100) throw new InvalidArgumentException('Từ khóa tìm kiếm quá dài.');
    echo json_encode(gift_catalog($group, trim($search)), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (InvalidArgumentException $e) {
    http_response_code(422); echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
