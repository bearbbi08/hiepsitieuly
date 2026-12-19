<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/admin_init.php';
require_once dirname(__DIR__) . '/app/asset_option_editor.php';

header('Content-Type: application/json; charset=UTF-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo '{"items":[]}';
    exit;
}

$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (strlen($q) > 360 || preg_match('//u', $q) !== 1) {
    http_response_code(422);
    echo '{"items":[]}';
    exit;
}
$match = '';
$args = [];
if ($q !== '') {
    $match = " AND (id=? OR name LIKE ? ESCAPE '!')";
    $args = [digits($q) && strlen($q) < 6 ? (int)$q : -1, '%' . strtr($q, ['!'=>'!!','%'=>'!%','_'=>'!_']) . '%'];
}
try {
    $rows = query("SELECT id,name,data FROM item3 WHERE id BETWEEN 0 AND 32767
        AND name<>'' AND data IS NOT NULL AND TRIM(data) NOT IN ('','[]')$match ORDER BY id LIMIT 30", $args)->fetchAll();
    $items = [];
    foreach ($rows as $row) {
        $attributes = asset_template_attributes((string)$row['data']);
        if ($attributes) $items[] = ['name'=>(string)$row['name'], 'id'=>(int)$row['id'], 'options'=>$attributes];
    }
    echo json_encode(['items'=>$items], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
} catch (PDOException $e) {
    error_log('[HSO asset source] ' . $e->getCode());
    http_response_code(503);
    echo '{"items":[]}';
}
