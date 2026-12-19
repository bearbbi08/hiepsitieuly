<?php
declare(strict_types=1);

require_once __DIR__ . '/telegram_queue.php';

// Cấu trúc quà khớp client/TextFromClient.java trong server SPARKS gốc.
function gift_item_groups(): array {
    return [3 => 'Trang bị', 4 => 'Vật phẩm sử dụng', 7 => 'Nguyên liệu / Sự kiện'];
}

function gift_reward_groups(): array {
    return gift_item_groups() + [8 => 'Đồ Tinh Tú', 9 => 'Mề đay / Medal',
        10 => 'Nguyên liệu mề đay cấp 2', 11 => 'Nguyên liệu mề đay cấp 3'];
}

function gift_storage_group(int $group): int {
    if (in_array($group, [8,9], true)) return 3;
    return in_array($group, [10,11], true) ? 7 : $group;
}

// Source item7: 100 materials per tier, all use the native material type 54.
function gift_material_bounds(int $group): ?array {
    if ($group === 10) return [146,245];
    return $group === 11 ? [246,345] : null;
}

function gift_colors(int $group): array {
    $colors = [0 => 'Trắng', 1 => 'Xanh lá', 2 => 'Xanh dương', 3 => 'Vàng', 4 => 'Tím'];
    if ($group === 8) $colors[5] = 'Cam';
    return $colors;
}

function gift_schema_sql(): array {
    return [
        'CREATE TABLE IF NOT EXISTS web_gift_rewards (gift_id INT NOT NULL PRIMARY KEY, version INT NOT NULL DEFAULT 1, coin BIGINT NOT NULL DEFAULT 0, equipment_json MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS web_gift_redemptions (gift_id INT NOT NULL, player_id INT NOT NULL, account_id INT NOT NULL, code VARCHAR(15) NOT NULL, coin BIGINT NOT NULL, rewards_json MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY(gift_id,player_id), INDEX(account_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    ];
}

function gift_schema_upgrade(): void {
    if (db()->inTransaction()) throw new LogicException('Khởi tạo giftcode phải ở ngoài giao dịch.');
    foreach (gift_schema_sql() as $sql) db()->exec($sql);
    foreach (['web_gift_rewards'=>['gift_id','version','coin','equipment_json','created_at'], 'web_gift_redemptions'=>['gift_id','player_id','account_id','code','coin','rewards_json','created_at']] as $table=>$required) {
        $columns = query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll(PDO::FETCH_COLUMN);
        if (array_diff($required, $columns)) throw new RuntimeException('Cấu trúc giftcode mở rộng chưa đúng. Kiểm tra bản cập nhật database.');
    }
}

function gift_extended_runtime(): void {
    require_once __DIR__ . '/coins.php';
    require_once __DIR__ . '/live_game.php';
    if (!coin_schema_ready()) throw new InvalidArgumentException('Mở Admin → Nạp & chỉnh Coin để nâng cấp Coin trước khi tạo quà mở rộng.');
    try { $health = live_read('/v1/status'); }
    catch (RuntimeException $e) { throw new InvalidArgumentException('Cần chạy game bằng WebAdmin JAR mới trước khi tạo giftcode Coin/Tinh Tú/mề đay. ' . $e->getMessage()); }
    if (($health['gift_rewards_version'] ?? 0) !== 1) throw new InvalidArgumentException('Game chưa hỗ trợ giftcode mở rộng. Cập nhật WWW + WebAdmin JAR và khởi động lại game.');
    $engines = query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('account','player','giftcode','web_gift_rewards','web_gift_redemptions','web_coin_transactions','web_audit')")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($engines) !== 7 || array_filter($engines, fn($e)=>strtolower((string)$e)!=='innodb')) throw new InvalidArgumentException('Các bảng nhận giftcode cần dùng InnoDB để lưu quà trong cùng giao dịch.');
}

function gift_uint($value, int $min, int $max, string $label): int {
    if (!is_string($value) || !digits($value) || strlen($value) > 10 || (float)$value < $min || (float)$value > $max) {
        throw new InvalidArgumentException($label . ' phải từ ' . number_format($min) . ' đến ' . number_format($max) . '.');
    }
    return (int)$value;
}

function gift_catalog(int $group, string $search = ''): array {
    if (!isset(gift_reward_groups()[$group])) throw new InvalidArgumentException('Loại vật phẩm không hợp lệ.');
    $table = 'item' . gift_storage_group($group);
    $where = " WHERE id BETWEEN 0 AND 32767 AND name IS NOT NULL AND name<>''";
    if ($group === 8) $where .= ' AND id BETWEEN 4656 AND 4675';
    if ($group === 9) $where .= ' AND id BETWEEN 4587 AND 4590';
    $bounds = gift_material_bounds($group);
    if ($bounds) $where .= ' AND id BETWEEN ' . $bounds[0] . ' AND ' . $bounds[1] . ' AND `type`=54';
    $args = [];
    if ($search !== '') {
        $where .= " AND (name LIKE ? ESCAPE '!' OR id=?)";
        $args = ['%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%', digits($search) && strlen($search) < 6 ? (int)$search : -1];
    }
    $total = (int)query('SELECT COUNT(*) FROM `' . $table . '`' . $where, $args)->fetchColumn();
    $select = in_array($group, [3,8,9], true) ? 'id,name,level' : 'id,name';
    $rows = query('SELECT ' . $select . ' FROM `' . $table . '`' . $where . ' ORDER BY id ASC LIMIT 150', $args)->fetchAll();
    $items = [];
    foreach ($rows as $row) $items[] = ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'level' => isset($row['level']) ? (int)$row['level'] : null];
    return ['items' => $items, 'total' => $total];
}

function gift_item(int $group, int $id): ?array {
    if (!isset(gift_reward_groups()[$group]) || $id < 0 || $id > 32767) return null;
    if (($group === 8 && ($id < 4656 || $id > 4675)) || ($group === 9 && ($id < 4587 || $id > 4590))) return null;
    $bounds = gift_material_bounds($group);
    if ($bounds && ($id < $bounds[0] || $id > $bounds[1])) return null;
    return one('SELECT id,name FROM `item' . gift_storage_group($group) . '` WHERE id=? AND name IS NOT NULL AND name<>\'\'' . ($bounds ? ' AND `type`=54' : ''), [$id]);
}

function gift_build_rewards($rows): array {
    if (!is_array($rows) || count($rows) > 30) throw new InvalidArgumentException('Mỗi giftcode có tối đa 30 dòng vật phẩm.');
    $equipment = []; $special = []; $equipmentCount = 0; $stacked = [4 => [], 7 => []]; $summary = []; $lookups = []; $materialGift = false;
    foreach ($rows as $row) {
        if (!is_array($row)) throw new InvalidArgumentException('Dòng vật phẩm không hợp lệ.');
        $rawId = $row['item_id'] ?? '';
        if ($rawId === '') continue; // Dòng trống mặc định; mã có thể chỉ tặng vàng/ngọc.
        $group = gift_uint($row['group'] ?? '', 3, 11, 'Loại vật phẩm');
        if (!isset(gift_reward_groups()[$group])) throw new InvalidArgumentException('Nhóm quà tặng không hợp lệ.');
        $id = gift_uint($rawId, 0, 32767, 'ID vật phẩm');
        $isEquipment = in_array($group, [3,8,9], true);
        $quantity = gift_uint($row['quantity'] ?? '', 1, $isEquipment ? 100 : 32000, 'Số lượng');
        $storageGroup = gift_storage_group($group);
        $materialGift = $materialGift || in_array($group, [10,11], true);
        $lookupKey = $group . ':' . $id;
        if (!array_key_exists($lookupKey, $lookups)) $lookups[$lookupKey] = gift_item($group, $id);
        if (!$lookups[$lookupKey]) throw new InvalidArgumentException('Không tìm thấy vật phẩm thuộc nhóm ' . gift_reward_groups()[$group] . ', ID ' . $id . ' trong database.');
        $key = ($storageGroup === 7 ? 7 : $group) . ':' . $id;
        if ($isEquipment) {
            $equipmentCount += $quantity;
            if ($equipmentCount > 100) throw new InvalidArgumentException('Tổng số trang bị trong một giftcode không vượt quá 100 món.');
        }
        $extra = [];
        if (in_array($group, [8,9], true)) {
            $extra = ['group'=>$group, 'id'=>$id, 'quantity'=>$quantity,
                'rank'=>gift_uint($row['rank'] ?? '', 0, $group === 8 ? 9 : 15, 'Cấp bậc'),
                'color'=>gift_uint($row['color'] ?? '', 0, $group === 8 ? 5 : 4, 'Phẩm chất'),
                'clazz'=>gift_uint($row['clazz'] ?? '0', 0, 3, 'Lớp nhân vật')];
            $special[] = $extra;
            $key .= ':' . $extra['rank'] . ':' . $extra['color'] . ':' . $extra['clazz'];
        } elseif ($group === 3) {
            // Server gốc nhận 1 trang bị cho mỗi phần tử, không đọc số lượng ở phần tử đó.
            for ($i = 0; $i < $quantity; $i++) $equipment[] = [$id, 1];
        } else {
            $combined = ($stacked[$storageGroup][$id] ?? 0) + $quantity;
            if ($combined > 32000) throw new InvalidArgumentException('Tổng số lượng của cùng một vật phẩm không vượt quá 32.000.');
            $stacked[$storageGroup][$id] = $combined;
        }
        if (!isset($summary[$key])) $summary[$key] = ['group' => $storageGroup === 7 ? 7 : $group, 'id' => $id, 'name' => $lookups[$lookupKey]['name'], 'quantity' => 0] + $extra;
        $summary[$key]['quantity'] += $quantity;
    }
    $item4 = []; $item7 = [];
    foreach ($stacked[4] as $id => $quantity) $item4[] = [(int)$id, $quantity];
    foreach ($stacked[7] as $id => $quantity) $item7[] = [(int)$id, $quantity];
    $slots = $equipmentCount + count($item4) + count($item7);
    if ($slots > 100) throw new InvalidArgumentException('Tổng số ô hành trang cần cho giftcode không vượt quá 100.');
    return ['item3' => $equipment, 'item4' => $item4, 'item7' => $item7, 'special'=>$special, 'material_gift'=>$materialGift, 'slots' => $slots, 'summary' => array_values($summary)];
}

function gift_create(array $data): int {
    $code = is_string($data['giftname'] ?? null) ? strtolower(trim($data['giftname'])) : '';
    if (!preg_match('/\A[a-z0-9]{1,15}\z/D', $code)) throw new InvalidArgumentException('Giftcode gồm 1–15 chữ không dấu hoặc số; mã được lưu bằng chữ thường.');
    $limit = gift_uint($data['use_limit'] ?? '', 1, 2000000000, 'Số lượt sử dụng');
    $gold = gift_uint($data['gold'] ?? '0', 0, 2000000000, 'Vàng');
    $gems = gift_uint($data['gems'] ?? '0', 0, 2000000000, 'Ngọc');
    require_once __DIR__ . '/coins.php';
    $rawCoin = $data['coin'] ?? '0';
    if (!is_string($rawCoin)) throw new InvalidArgumentException('Coin phải là số nguyên.');
    $coin = coin_integer($rawCoin);
    $target = is_string($data['giftfor'] ?? null) ? trim($data['giftfor']) : '';
    if ($target === '') $target = '0';
    if (text_length($target) > 100) throw new InvalidArgumentException('Tên nhân vật quá dài.');
    if ($target !== '0' && !one('SELECT id FROM player WHERE name=? LIMIT 1', [$target])) throw new InvalidArgumentException('Không tìm thấy nhân vật nhận riêng trong database.');
    $publish = ($data['publish'] ?? '') === '1';
    if ($publish && $target !== '0') throw new InvalidArgumentException('Giftcode riêng cho nhân vật không thể hiện công khai.');
    $reward = gift_build_rewards($data['rewards'] ?? []);
    if (!$reward['slots'] && !$gold && !$gems && !$coin) throw new InvalidArgumentException('Hãy chọn ít nhất một vật phẩm hoặc nhập Coin/vàng/ngọc.');
    $extended = $coin > 0 || count($reward['special']) > 0 || $reward['material_gift'];
    if ($extended) { gift_schema_upgrade(); gift_extended_runtime(); }
    $lock = 'hso_gift_' . substr(hash('sha256', $code), 0, 40);
    if ((int)query('SELECT GET_LOCK(?,5)', [$lock])->fetchColumn() !== 1) throw new InvalidArgumentException('Một lượt tạo mã này đang được xử lý. Hãy thử lại.');
    try {
        db()->beginTransaction();
        if (one('SELECT id FROM giftcode WHERE giftname=? LIMIT 1', [$code])) throw new InvalidArgumentException('Giftcode đã tồn tại. Hãy chọn mã khác.');
        query('INSERT INTO giftcode (giftname,`limit`,item3,item4,item5,item7,item47random,countrandom,vang,ngoc,empty_box,message,giftfor) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)', [
            $code, $limit, json_encode($reward['item3'], JSON_THROW_ON_ERROR), json_encode($reward['item4'], JSON_THROW_ON_ERROR), '[]',
            json_encode($reward['item7'], JSON_THROW_ON_ERROR), '[]', 0, $gold, $gems, $reward['slots'], 'Tạo từ SPARKS Web Admin', $target,
        ]);
        $id = (int)db()->lastInsertId();
        if ($extended) query('INSERT INTO web_gift_rewards (gift_id,version,coin,equipment_json,created_at) VALUES (?,1,?,?,NOW())', [$id, $coin, json_encode($reward['special'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        if ($publish) {
            $stored = one('SELECT value_json FROM web_settings WHERE id=1 FOR UPDATE');
            $settings = array_replace(defaults(), json_decode($stored['value_json'], true) ?: []);
            $public = array_values(array_unique(array_map('intval', $settings['public_codes'])));
            if (count($public) >= 100) throw new InvalidArgumentException('Danh sách công khai đã đủ 100 mã. Hãy bỏ chọn một mã cũ hoặc tạo mã chưa công khai.');
            $public[] = $id; $settings['public_codes'] = $public;
            query('UPDATE web_settings SET value_json=? WHERE id=1', [json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            telegram_queue_gifts([$id], $settings);
        }
        audit('giftcode_create', (string)$id, ['code' => $code, 'limit' => $limit, 'target' => $target, 'gold' => $gold, 'gems' => $gems, 'coin'=>$coin, 'slots' => $reward['slots'], 'items' => $reward['summary'], 'published' => $publish]);
        db()->commit();
        if ($publish) settings(true);
        return $id;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    } finally { query('SELECT RELEASE_LOCK(?)', [$lock]); }
}

function gift_reward_lines(array $row): array {
    static $names = [];
    $items = []; $lines = [];
    foreach ([3,4,7] as $group) {
        $decoded = json_decode((string)($row['item' . $group] ?? '[]'), true);
        if (!is_array($decoded)) { $lines[] = 'Không đọc được danh sách vật phẩm loại ' . $group . '.'; continue; }
        foreach (array_slice($decoded, 0, 500) as $reward) {
            if (!is_array($reward) || !isset($reward[0]) || !is_numeric($reward[0])) continue;
            $id = (int)$reward[0]; $qty = $group === 3 ? 1 : (int)($reward[1] ?? 0);
            $key = $group . ':' . $id;
            if (!isset($items[$key])) $items[$key] = ['group' => $group, 'id' => $id, 'quantity' => 0];
            $items[$key]['quantity'] += $qty;
        }
    }
    foreach ($items as $key => $item) {
        if (!array_key_exists($key, $names)) $names[$key] = gift_item($item['group'], $item['id'])['name'] ?? 'Vật phẩm không còn trong database';
        $lines[] = $names[$key] . ' · ID ' . $item['id'] . ' · Loại ' . $item['group'] . ' × ' . number_format($item['quantity']);
    }
    if ((int)($row['vang'] ?? 0) > 0) $lines[] = number_format((int)$row['vang']) . ' vàng';
    if ((int)($row['ngoc'] ?? 0) > 0) $lines[] = number_format((int)$row['ngoc']) . ' ngọc';
    if ((int)($row['coin'] ?? 0) > 0) $lines[] = number_format((int)$row['coin']) . ' Coin (ví tài khoản)';
    foreach (json_decode((string)($row['equipment_json'] ?? '[]'), true) ?: [] as $special) {
        if (!is_array($special) || !isset($special['group'],$special['id'],$special['rank'],$special['color'],$special['quantity'])) continue;
        $group = (int)$special['group']; $id = (int)$special['id'];
        $name = gift_item($group, $id)['name'] ?? ('ID ' . $id);
        $lines[] = $name . ' · Cấp ' . (int)$special['rank'] . ' · ' . (gift_colors($group)[(int)$special['color']] ?? '?') . ' × ' . number_format((int)$special['quantity']);
    }
    $random = json_decode((string)($row['item47random'] ?? '[]'), true);
    if (is_array($random) && $random) $lines[] = 'Có phần thưởng ngẫu nhiên được cấu hình từ game.';
    return $lines;
}
