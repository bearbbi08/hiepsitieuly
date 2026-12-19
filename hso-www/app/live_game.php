<?php
declare(strict_types=1);
require_once __DIR__ . '/game_control.php';
require_once __DIR__ . '/giftcodes.php';

function live_schema(): void {
    static $ready = false;
    if ($ready) return;
    try { query('SELECT request_id FROM web_live_commands LIMIT 0'); $ready=true; return; } catch (PDOException $e) { if (($e->errorInfo[1]??0)!==1146) throw $e; }
    db()->exec('CREATE TABLE IF NOT EXISTS web_live_commands (request_id CHAR(36) PRIMARY KEY, admin_id INT UNSIGNED NOT NULL, action VARCHAR(50) NOT NULL, target VARCHAR(150) NOT NULL, status VARCHAR(12) NOT NULL, payload_json MEDIUMTEXT NOT NULL, result_json MEDIUMTEXT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, INDEX(status), INDEX(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $ready = true;
}

function live_config(): array {
    global $appConfig;
    $file = $appConfig['game_bridge_config'] ?? '';
    if (!is_string($file) || trim($file) === '') throw new RuntimeException('Chưa kết nối game trực tiếp. Khai báo web-admin.properties trong Vận hành → Kết nối & điều khiển.');
    return local_admin_properties($file, 'web-admin.properties');
}

function local_admin_properties(string $file, string $basename): array {
    try { $path = app_connection_file($file, $basename); }
    catch (InvalidArgumentException $e) { throw new RuntimeException($e->getMessage(), 0, $e); }
    $raw = @file_get_contents($path, false, null, 0, 4097);
    if ($raw === false || strlen($raw) > 4096) throw new RuntimeException('Apache chưa đọc được file kết nối game hoặc file quá lớn.');
    $values = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        if (preg_match('/^\s*(port|token)\s*=\s*([^\s#]+)\s*$/D', $line, $m)) $values[$m[1]] = $m[2];
    }
    if (!preg_match('/^[a-f0-9]{64}$/D', $values['token'] ?? '') || !digits($values['port'] ?? '') || (int)$values['port'] < 1024 || (int)$values['port'] > 65535) throw new RuntimeException('Cổng hoặc khóa trong ' . $basename . ' không hợp lệ.');
    return ['port' => (int)$values['port'], 'token' => $values['token']];
}

/** Local TCP transport works with stock XAMPP; no cURL/allow_url_fopen requirement. */
function live_http(string $path, ?array $command = null): array {
    if (!preg_match('~^/v1/(?:status|shop|guild-shop|players|player-roster|player-inventory/[1-9][0-9]{0,9}|player-catalog/(?:3|4|7|8|9|10|12)|player-icon/-?[0-9]{1,5}|maps|npcs|mount-stats|assets/[a-zA-Z0-9]{1,100}|character-limits|character-stats/[a-zA-Z0-9]{1,100}|boss-spawns|medal-drops|event-drops|battle-units|equipment-scan/[a-zA-Z0-9]{1,100}|wallet/[1-9][0-9]{0,9}/[1-9][0-9]{0,9}|commands(?:/[0-9a-f-]{36})?)$~D', $path)) throw new RuntimeException('Đường dẫn API không hợp lệ.');
    return local_admin_http($path, $command, live_config(),
        'Game chưa kết nối. Kiểm tra máy chủ trong Vận hành → Kết nối & điều khiển.');
}

function local_admin_http(string $path, ?array $command, array $config, string $offline): array {
    $socket = @stream_socket_client('tcp://127.0.0.1:' . $config['port'], $errno, $errstr, 2, STREAM_CLIENT_CONNECT);
    if ($socket === false) throw new RuntimeException($offline);
    stream_set_timeout($socket, 12);
    $json = $command === null ? '' : json_encode($command, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $request = ($command === null ? 'GET' : 'POST') . ' ' . $path . " HTTP/1.1\r\nHost: 127.0.0.1:" . $config['port'] . "\r\nAuthorization: Bearer " . $config['token'] . "\r\nAccept: application/json\r\nConnection: close\r\n";
    if ($command !== null) $request .= 'Content-Type: application/json; charset=utf-8' . "\r\nContent-Length: " . strlen($json) . "\r\n";
    $request .= "\r\n" . $json;
    try {
        $sent = 0;
        while ($sent < strlen($request)) {
            $n = @fwrite($socket, substr($request, $sent));
            if ($n === false || $n === 0) throw new RuntimeException('Mất kết nối lúc gửi lệnh. Kiểm tra kết quả trước khi thao tác lại.');
            $sent += $n;
        }
        $raw = '';
        while (!feof($socket)) {
            $chunk = @fread($socket, 8192);
            if ($chunk === false) throw new RuntimeException('Không đọc được kết quả game.');
            $raw .= $chunk; $meta = stream_get_meta_data($socket);
            if ($meta['timed_out'] || strlen($raw) > 2097152) throw new RuntimeException('Game chưa trả kết quả đầy đủ. Kiểm tra lệnh trong Nhật ký lệnh game.');
        }
    } finally { fclose($socket); }
    $parts = explode("\r\n\r\n", $raw, 2);
    if (count($parts) !== 2 || !preg_match('~^HTTP/1\.[01] ([0-9]{3})\b~', $parts[0], $m)) throw new RuntimeException('Phản hồi game không hợp lệ.');
    $status = (int)$m[1]; $data = json_decode($parts[1], true);
    if (!is_array($data)) throw new RuntimeException('Phản hồi game không phải JSON hợp lệ.');
    if ($status < 200 || $status >= 300) {
        if ($status === 401) throw new RuntimeException('Khóa kết nối không khớp. Kiểm tra đường dẫn trong Vận hành → Kết nối & điều khiển.');
        $message = is_string($data['message'] ?? null) ? $data['message'] : 'Game chưa xử lý được yêu cầu.';
        if ($status === 422) throw new InvalidArgumentException($message);
        throw new RuntimeException($message);
    }
    return $data;
}

function live_read(string $path): array {
    global $appConfig;
    $data = live_http($path);
    if (($data['bridge_version'] ?? 0) !== 1 || !is_string($data['instance_id'] ?? null)) throw new RuntimeException('Phiên bản cầu nối game không tương thích.');
    if (($data['database'] ?? '') !== $appConfig['db_name']) throw new RuntimeException('Website và game đang dùng database khác nhau. Kiểm tra db_name và mysql-database trước khi quản trị.');
    return $data;
}

function live_uuid(): string {
    $bytes = random_bytes(16); $bytes[6] = chr((ord($bytes[6]) & 15) | 64); $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
    $s = bin2hex($bytes); return substr($s, 0, 8) . '-' . substr($s, 8, 4) . '-' . substr($s, 12, 4) . '-' . substr($s, 16, 4) . '-' . substr($s, 20);
}

function live_fields(string $action, array $connection): void {
    $id = live_uuid();
    $_SESSION['live_forms'] = array_slice($_SESSION['live_forms'] ?? [], -80, null, true);
    $_SESSION['live_forms'][$id] = $action;
    echo csrf_field() . '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="request_id" value="' . h($id) . '"><input type="hidden" name="instance_id" value="' . h($connection['instance_id']) . '">';
}

function live_password(): void {
    global $currentAdmin;
    if (!rate_attempt('admin_reauth')) throw new InvalidArgumentException('Đã thử quá nhiều lần. Chờ 15 phút rồi thử lại.');
    $admin = one('SELECT password_hash FROM web_admins WHERE id=?', [$currentAdmin['id']]);
    if (!$admin || !password_verify(input('admin_password'), $admin['password_hash'])) throw new InvalidArgumentException('Mật khẩu admin không đúng.');
    reset_rate('admin_reauth');
}

function live_password_field(): void {
    echo '<label class="field live-password"><span>Xác nhận mật khẩu admin</span><input type="password" name="admin_password" required autocomplete="current-password"><small>Xác thực trước khi thay đổi dữ liệu game.</small></label>';
}

function live_submit(string $action, array $params, string $target): string {
    global $currentAdmin;
    live_schema();
    $id = input('request_id');
    if (!preg_match('/^[a-f0-9-]{36}$/D', $id) || ($_SESSION['live_forms'][$id] ?? '') !== $action) throw new InvalidArgumentException('Biểu mẫu đã hết hạn. Tải lại trang trước khi thao tác.');
    $existing = one('SELECT status FROM web_live_commands WHERE request_id=?', [$id]);
    if ($existing) return 'Lệnh này đã được ghi nhận. Mở Nhật ký lệnh game để xem kết quả; hệ thống không gửi lại.';
    live_password();
    $health = live_read($action === 'guild_shop_upsert' ? '/v1/guild-shop' : '/v1/status');
    if(($action==='asset_edit'||str_starts_with($action,'mount_stats_')||str_starts_with($action,'character_limit_'))&&($health['percent_limits_version']??0)!==2)throw new InvalidArgumentException('Cập nhật WWW + JAR bỏ trần 100% mới rồi restart game một lần.');
    if(($action==='asset_edit'||str_starts_with($action,'mount_stats_'))&&($health['asset_editor_version']??0)!==1)throw new InvalidArgumentException('Cập nhật đầy đủ WWW + JAR chỉnh thông số mới rồi restart game.');
    if(str_starts_with($action,'character_limit_')&&($health['character_limits_version']??0)!==1)throw new InvalidArgumentException('Cập nhật WWW + JAR giới hạn thuộc tính và restart game trước khi chỉnh.');
    if ((str_starts_with($action,'battle_unit_')||str_starts_with($action,'battle_drop_'))&&($health['battle_units_version']??0)!==1)throw new InvalidArgumentException('Cập nhật WWW + JAR lính/nhà chiến trường mới và restart game trước khi lưu.');
    if (str_starts_with($action,'event_drop_')&&($health['event_drop_version']??0)!==1)throw new InvalidArgumentException('Cập nhật WWW + JAR rơi sự kiện mới và restart game trước khi chỉnh vật phẩm rơi.');
    if (str_starts_with($action,'npc_')&&($health['npc_admin_version']??0)!==1)throw new InvalidArgumentException('Cập nhật WWW + JAR NPC mới và restart game.');
    if (str_starts_with($action,'npc_quest_')&&($health['npc_workflow_version']??0)!==1)throw new InvalidArgumentException('Cập nhật WWW + JAR chế biến nhiệm vụ mới có ba mục NPC và quà Tinh Tú, rồi restart game.');
    if (str_starts_with($action,'npc_quest_')&&($health['npc_craft_version']??0)!==1)throw new InvalidArgumentException('Cập nhật WWW + JAR chế biến nhiệm vụ mới và restart game trước khi lưu nhiệm vụ.');
    if (str_starts_with($action,'npc_quest_')&&($health['npc_recipe_version']??0)!==1)throw new InvalidArgumentException('Cập nhật WWW + JAR nguyên liệu nhiệm vụ mới và restart game trước khi lưu nhiệm vụ.');
    if ($action==='equipment_reclaim'&&($health['equipment_reclaim_version']??0)!==1)throw new InvalidArgumentException('Cập nhật web + JAR mới rồi restart game để thu hồi trang bị.');
    if (str_starts_with($action,'map_')&&($health['map_admin_version']??0)!==1)throw new InvalidArgumentException('Cập nhật web + JAR mới rồi restart game để quản lý MAP.');
    if (strpos($action,'medal_drop_')===0 && ($health['medal_drop_version']??0)!==1) throw new InvalidArgumentException('Game đang chạy WebAdmin cũ. Cập nhật JAR mới và khởi động lại trước khi chỉnh rơi nguyên liệu mề đay.');
    if (strpos($action,'boss_spawn_')===0 && ($health['boss_spawn_version']??0)!==1) throw new InvalidArgumentException('Game đang chạy WebAdmin cũ. Cập nhật JAR mới và khởi động lại trước khi quản lý tỷ lệ boss.');
    if (strpos($action,'boss_spawn_')===0 && ($health['boss_controls_version']??0)!==1) throw new InvalidArgumentException('Game đang chạy WebAdmin cũ chưa hỗ trợ HP/Dame và bật/tắt boss. Cập nhật cả WWW và JAR rồi khởi động lại game.');
    if ($action==='buff_item' && ($params['options']??null)!==null && ($health['buff_options_version']??0)!==1) throw new InvalidArgumentException('Game đang chạy WebAdmin cũ. Cập nhật JAR mới và khởi động lại trước khi buff thuộc tính tùy chọn.');
    if ($action==='buff_item' && in_array($params['group']??0,[8,9],true) && ($health['buff_equipment_version']??0)!==1) throw new InvalidArgumentException('Game đang chạy WebAdmin cũ. Cập nhật WWW + JAR mới và khởi động lại trước khi buff Tinh Tú/mề đay theo cấp.');
    if ($action === 'player_admin' && ($health['player_admin_version'] ?? 0) !== 1) {
        throw new InvalidArgumentException('Cập nhật WWW và WebAdmin JAR rồi khởi động lại game để quản lý người chơi.');
    }
    if ($action === 'player_wallet' && ($health['wallet_version'] ?? 0) !== 1) {
        throw new InvalidArgumentException($health['wallet_error'] ?? 'Cập nhật WebAdmin JAR mới và khởi động lại game trước khi chỉnh Vàng/Ngọc.');
    }
    if (in_array($action, ['account_delete','inventory_reset'], true) && ($health['game_account_admin_version'] ?? 0) !== 1) {
        throw new InvalidArgumentException('Cập nhật WebAdmin JAR và khởi động lại game để xóa tài khoản hoặc reset hành trang.');
    }
    if ($action === 'guild_shop_upsert' && ($health['guild_shop_version'] ?? 0) !== 1) {
        throw new InvalidArgumentException('Chép JAR Shop Bang rồi khởi động lại game để lưu giá.');
    }
    if (input('instance_id') !== $health['instance_id']) throw new InvalidArgumentException('Game vừa khởi động lại. Tải lại trang trước khi gửi lệnh.');
    if (in_array($action,['buff_item','equipment_reclaim','asset_edit','inventory_reset','player_admin'],true) && one("SELECT request_id FROM web_live_commands WHERE action IN ('buff_item','equipment_reclaim','asset_edit','inventory_reset','player_admin') AND target=? AND status IN ('pending','unknown') LIMIT 1", [$target])) throw new InvalidArgumentException('Nhân vật này có lệnh chưa rõ kết quả. Kiểm tra Nhật ký lệnh game trước khi chỉnh hành trang tiếp.');
    if ($action === 'player_wallet' && one("SELECT request_id FROM web_live_commands WHERE action='player_wallet' AND target=? AND status IN ('pending','unknown') LIMIT 1", [$target])) {
        throw new InvalidArgumentException('Ví nhân vật có lệnh chưa rõ kết quả. Kiểm tra Nhật ký lệnh game trước khi chỉnh tiếp.');
    }
    $actor = 'admin:' . $currentAdmin['id'] . ':' . $currentAdmin['username'];
    $result = live_dispatch($id, $action, $params, $target, $health, (int)$currentAdmin['id'], $actor);
    return ($result['status'] ?? '') === 'done' ? (string)$result['message'] : 'Lệnh chưa rõ kết quả. Kiểm tra Nhật ký lệnh game và hành trang; không gửi lại.';
}

/** Send and journal a command after the caller has authenticated and checked the game instance. */
function live_dispatch(string $id, string $action, array $params, string $target,
                       array $health, int $adminId, string $actor, ?string $auditActor = null): array {
    global $appConfig;
    live_schema();
    $payload = ['request_id' => $id, 'action' => $action, 'actor' => $actor, 'database' => $appConfig['db_name'], 'instance_id' => $health['instance_id'], 'params' => (object)$params];
    db()->beginTransaction();
    try {
        if ($action === 'account_delete') {
            // Serialize the pending-command check for this account across web and Telegram.
            $account = one('SELECT user,create_time FROM account WHERE id=? FOR UPDATE', [$params['account_id']]);
            if (!$account || $account['user'] !== $params['username']
                || (array_key_exists('account_created_at', $params) && $account['create_time'] !== $params['account_created_at'])) {
                throw new InvalidArgumentException('Tài khoản đã đổi hoặc không còn tồn tại. Kiểm tra lại danh sách.');
            }
            if (one("SELECT request_id FROM web_live_commands WHERE action='account_delete' AND target=? AND status IN ('pending','unknown') LIMIT 1", [$target])) {
                throw new InvalidArgumentException('Tài khoản có lệnh xóa chưa rõ kết quả. Kiểm tra Nhật ký lệnh game.');
            }
        }
        query("INSERT INTO web_live_commands (request_id,admin_id,action,target,status,payload_json,created_at,updated_at) VALUES (?,?,?,?,'pending',?,NOW(),NOW())", [$id,$adminId,$action,$target,json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        audit('live_requested', $target, ['request_id'=>$id,'action'=>$action,'params'=>$params], $auditActor);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        if ($e instanceof InvalidArgumentException) throw $e;
        throw new RuntimeException('Chưa ghi được nhật ký; lệnh chưa gửi đến game.', 0, $e);
    }
    $recorded=false;
    try {
        $result = live_http('/v1/commands', $payload);
        live_record($id, $result, $auditActor);
        $recorded=true;
        if(($result['status']??'')==='failed')throw new InvalidArgumentException((string)($result['message']??'Lệnh bị từ chối.'));
        return $result;
    } catch (InvalidArgumentException $e) {
        if(!$recorded)live_record($id, ['request_id'=>$id,'status'=>'failed','message'=>$e->getMessage()], $auditActor);
        throw $e;
    } catch (Throwable $e) {
        // A timeout is not proof that the game rejected the command. Never resend it automatically.
        try { live_record($id, ['request_id'=>$id,'status'=>'unknown','message'=>'Mất phản hồi. Kiểm tra kết quả trước khi thao tác lại.'], $auditActor); } catch (Throwable $ignored) { }
        throw new RuntimeException('Lệnh #' . substr($id, 0, 8) . ' chưa rõ kết quả. Vào Nhật ký lệnh game → Kiểm tra kết quả.');
    }
}

function live_record(string $id, array $result, ?string $auditActor = null): void {
    if (($result['request_id'] ?? '') !== $id) throw new RuntimeException('Mã kết quả không khớp.');
    $status = in_array($result['status'] ?? '', ['done','failed'], true) ? $result['status'] : 'unknown';
    db()->beginTransaction();
    try {
        $updated = query("UPDATE web_live_commands SET status=?,result_json=?,updated_at=NOW()
            WHERE request_id=? AND (?<>'unknown' OR status NOT IN ('done','failed'))",
            [$status,json_encode($result,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),$id,$status]);
        if ($updated->rowCount() > 0) {
            audit('live_' . $status, $id, ['message'=>$result['message'] ?? 'Đang xử lý / chưa rõ kết quả'], $auditActor);
        }
        db()->commit();
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
}

function live_recent(): void {
    live_schema();
    $count = (int)query("SELECT COUNT(*) FROM web_live_commands WHERE status IN ('pending','unknown')")->fetchColumn();
    echo '<p class="live-history"><a href="' . h(url('admin/live-commands.php')) . '">Nhật ký lệnh game →</a>' . ($count ? ' <span class="tag warn">' . $count . ' lệnh cần kiểm tra</span>' : '') . '</p>';
}

function live_connection(?array $connection, string $error): void {
    if ($connection) {
        echo '<div class="live-connection"><span class="tag ok">Game đã kết nối</span><span>Database: ' . h($connection['database']) . ' · Giờ server: ' . h($connection['timezone']) . '</span><a href="' . h($_SERVER['REQUEST_URI'] ?? url('admin/')) . '">Làm mới trạng thái ↻</a></div>';
    } else {
        echo '<div class="alert error" role="alert">' . h($error) . '</div><section class="panel"><h2>Kết nối quản trị game</h2><ol><li>Chép thư mục <code>WebAdmin</code> trong bộ cập nhật vào thư mục server SPARKS, bên cạnh <code>hso.conf</code>; đặt ngoài <code>htdocs</code>.</li><li>Chạy <code>WebAdmin/setup-web-admin.bat</code> một lần để tạo khóa riêng.</li><li>Dừng server cũ rồi chạy <code>WebAdmin/run-web-admin.bat</code>. Chờ dòng <code>Web Admin ready</code>.</li><li>Mở <a href="' . h(url('admin/server-control.php')) . '">Vận hành → Kết nối &amp; điều khiển</a> để khai báo <code>web-admin.properties</code>. Website và game dùng cùng database.</li></ol><p>Không cần mở cổng 19130 ra Internet. Cầu nối chỉ lắng nghe 127.0.0.1. Hướng dẫn đầy đủ: <code>CAP_NHAT_QUAN_TRI_GAME.txt</code> trong bộ tải về.</p></section>';
    }
}

function live_item_picker(int $group, string $id = '', bool $allowGroups = true, ?array $groups = null): void {
    $catalog = gift_catalog($group); $items = $catalog['items'];
    if ($id !== '' && digits($id)) {
        $chosen = gift_item($group, (int)$id);
        if ($chosen && !in_array((int)$id, array_column($items,'id'), true)) $items[] = $chosen;
    }
    echo '<div class="live-picker" data-live-picker data-items-url="' . h(url('admin/giftcode-items.php')) . '">';
    if ($allowGroups) {
        echo '<label class="field"><span>Nhóm vật phẩm</span><select name="group" data-live-group>';
        foreach ($groups??gift_item_groups() as $value=>$label) echo '<option value="' . $value . '"' . ($group===$value?' selected':'') . '>' . h($label) . '</option>';
        echo '</select></label>';
    } else echo '<input type="hidden" name="group" value="3" data-live-group>';
    echo '<label class="field"><span>Tìm vật phẩm</span><input type="search" data-live-search placeholder="Tên hoặc ID vật phẩm…" maxlength="100" autocomplete="off"></label><label class="field"><span>Chọn vật phẩm</span><select name="item_id" required data-live-item><option value="">— Xổ danh sách để chọn item —</option>';
    foreach ($items as $item) echo '<option value="' . (int)$item['id'] . '"' . ($id===(string)$item['id']?' selected':'') . '>' . h($item['name']) . ' · ID ' . (int)$item['id'] . '</option>';
    echo '</select></label><small data-live-hint aria-live="polite">Gõ tên hoặc ID để lọc trong ' . number_format($catalog['total']) . ' vật phẩm.</small></div>';
}

function live_number(string $key, int $min, int $max, string $label): int { return gift_uint(input($key),$min,$max,$label); }
function live_money(int $bytes): string { return number_format($bytes / 1048576, 1) . ' MB'; }
