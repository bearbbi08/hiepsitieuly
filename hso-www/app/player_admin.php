<?php
declare(strict_types=1);

const PLAYER_ADMIN_PAGE_SIZE = 15;
const PLAYER_ADMIN_CATALOGS = [
    3 => 'Trang bị',
    4 => 'Vật phẩm sử dụng',
    7 => 'Nguyên liệu',
    8 => 'Đồ Tinh Tú',
    9 => 'Mề đay',
    10 => 'Nguyên liệu mề đay (NLMD)',
    12 => 'Vật phẩm sự kiện',
];

function player_admin_path(array $filters, string $anchor = ''): string
{
    $query = http_build_query(array_filter($filters, static fn($value) => $value !== '' && $value !== 0));
    return 'admin/players.php' . ($query === '' ? '' : '?' . $query) . $anchor;
}

function player_admin_get_int(string $key, int $default, int $max): int
{
    $value = $_GET[$key] ?? '';
    return is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/D', $value) && (float)$value <= $max
        ? (int)$value : $default;
}

function player_admin_list(string $search, int $page): array
{
    $where = " WHERE name IS NOT NULL AND name<>''";
    $args = [];
    if ($search !== '') {
        $where .= " AND (name LIKE ? ESCAPE '!' OR id=?)";
        $args = ['%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%',
            preg_match('/^[0-9]{1,10}$/D', $search) && (float)$search <= 2147483647 ? (int)$search : 0];
    }
    $total = (int)query('SELECT COUNT(*) FROM player' . $where, $args)->fetchColumn();
    $pages = max(1, (int)ceil($total / PLAYER_ADMIN_PAGE_SIZE));
    $page = min($pages, $page);
    $offset = ($page - 1) * PLAYER_ADMIN_PAGE_SIZE;
    $players = query('SELECT id,name,level,exp FROM player' . $where
        . ' ORDER BY id DESC LIMIT ' . PLAYER_ADMIN_PAGE_SIZE . ' OFFSET ' . $offset, $args)->fetchAll();
    return [$players, $page, $pages, $total];
}

function player_admin_exp(string $value): string
{
    return preg_replace('/\B(?=(?:\d{3})+(?!\d))/', '.', $value) ?? $value;
}

function player_admin_command(int $id): string
{
    if (input('action') !== 'player_admin' || $id < 1
        || live_number('player_id', 1, 2147483647, 'ID nhân vật') !== $id) {
        throw new InvalidArgumentException('Biểu mẫu nhân vật không hợp lệ.');
    }
    $player = one('SELECT name FROM player WHERE id=?', [$id]);
    if (!$player) throw new InvalidArgumentException('Không tìm thấy nhân vật.');
    $operation = input('operation');
    $params = ['player_id' => $id, 'operation' => $operation];
    if ($operation !== 'add') {
        $revision = input('revision');
        if (!preg_match('/^[a-f0-9]{64}$/D', $revision)) throw new InvalidArgumentException('Tải lại dữ liệu trước khi chỉnh.');
        $params['revision'] = $revision;
    }

    if (in_array($operation, ['set_progress', 'reset_progress'], true)) {
        if ($operation === 'set_progress') {
            $params['level'] = live_number('level', 1, 32767, 'Cấp nhân vật');
            $params['exp'] = input('exp');
            if (!preg_match('/^-?[0-9]{1,19}$/D', $params['exp'])) throw new InvalidArgumentException('EXP phải là số nguyên.');
        }
        return live_submit('player_admin', $params, (string)$player['name']);
    }

    $params['storage'] = input('storage');
    if (!in_array($params['storage'], ['bag', 'chest'], true)
        || !in_array($operation, ['add', 'edit', 'replace', 'reset_item', 'delete'], true)) {
        throw new InvalidArgumentException('Thao tác vật phẩm không hợp lệ.');
    }
    if ($operation !== 'add') {
        $params['slot_group'] = live_number('slot_group', 3, 7, 'Nhóm vật phẩm');
        $params['slot'] = live_number('slot', 0, 65535, 'Ô vật phẩm');
    }
    if ($operation === 'add' || $operation === 'replace') {
        if (!preg_match('/^([347]):([0-9]{1,5})$/D', input('template'), $item) || (int)$item[2] > 32767) {
            throw new InvalidArgumentException('Chọn vật phẩm từ danh mục game.');
        }
        $params['template_group'] = (int)$item[1];
        $params['item_id'] = (int)$item[2];
    }
    if (in_array($operation, ['add', 'replace', 'edit'], true)) {
        $group = $params['template_group'] ?? $params['slot_group'];
        if ($group === 3) {
            $params['locked'] = input('locked') === '1';
            foreach (['tier'=>15, 'rank'=>15, 'color'=>5, 'item_level'=>32767] as $key => $max) {
                if (input($key) !== '') $params[$key] = live_number($key, 0, $max, 'Thông số vật phẩm');
            }
        } else {
            $params['quantity'] = live_number('quantity', 1, 32000, 'Số lượng');
        }
    }
    return live_submit('player_admin', $params, (string)$player['name']);
}
