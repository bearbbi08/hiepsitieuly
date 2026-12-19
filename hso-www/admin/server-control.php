<?php
require dirname(__DIR__) . '/app/admin_init.php';
require dirname(__DIR__) . '/app/live_game.php';
require dirname(__DIR__) . '/app/server_control.php';
require dirname(__DIR__) . '/app/game_connections.php';

$error = '';
if (is_post()) {
    check_csrf();
    try {
        live_password();
        $action = input('action');
        if ($action === 'server_command') {
            server_control_submit();
        } elseif (in_array($action, ['save_hso_network', 'save_hso_port', 'save_hso_connection', 'delete_hso_connection'], true)) {
            $saved = game_connection_update($action, input('hso_revision'));
            if ($action === 'save_hso_port') {
                flash($saved['changed'] ? 'Đã lưu cổng game ' . (int)input('game_port') . ' vào hso.conf.' : 'hso.conf đã có cổng này.');
                redirect('admin/server-control.php#game-server');
            }
            flash($saved['changed'] ? 'Đã lưu hso.conf. Cấu hình áp dụng khi game khởi động lại.' : 'hso.conf đã có giá trị này.');
            redirect('admin/server-control.php#hso-settings');
        } else {
            $changed = app_connection_update($action, input('config_revision'));
            flash($changed ? 'Đã lưu cấu hình kết nối.' : 'Cấu hình đã đúng với giá trị đang dùng.');
        }
        redirect('admin/server-control.php');
    } catch (PDOException $e) {
        error_log('[SPARKS server control] ' . $e->getMessage());
        $error = 'Không lưu được cấu hình hoặc nhật ký. Kiểm tra kết nối database rồi thử lại.';
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$serverState = null;
$serverError = '';
try { $serverState = server_control_request(); }
catch (InvalidArgumentException | RuntimeException $e) { $serverError = $e->getMessage(); }
$serverView = server_control_view($serverState, $serverError);
if (!is_post() && ($_GET['status'] ?? '') === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($serverView, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}
$gameNetwork = null;
$networkError = '';
try { $gameNetwork = game_network_read(); }
catch (RuntimeException $e) { $networkError = $e->getMessage(); }
$hsoCanSave = !empty($gameNetwork['writable']) && $gameNetwork['database'] === $appConfig['db_name'];
$fileConflict = !empty($gameNetwork['database_conflict']) ? (int)$gameNetwork['port'] : null;
$conflictingPort = $serverView['database_port_conflict'] ?? $fileConflict;
$hsoKey = is_string($_GET['edit_hso'] ?? null) ? $_GET['edit_hso'] : '';
$hsoValue = $gameNetwork['connections'][$hsoKey] ?? null;
$profile = app_connection_profile(settings());
$configRevision = app_connection_revision($profile);
$paths = [
    'game_config_path' => 'Cấu hình game · hso.conf',
    'game_bridge_config' => 'Cầu nối quản trị · web-admin.properties',
    'game_supervisor_config' => 'Bộ điều khiển · server-control.properties',
];
$editKey = is_string($_GET['edit_connection'] ?? null) ? $_GET['edit_connection'] : '';
$edit = $profile['extra'][$editKey] ?? null;

$pageTitle = 'Kết nối & điều khiển server';
$pageDescription = 'Cấu hình kết nối website, hso.conf và điều khiển máy chủ game.';
$adminPage = 'server-control.php';
$pageStyles = ['public/live-admin.css?v=2'];
$pageScripts = ['public/server-control.js?v=1'];
require dirname(__DIR__) . '/app/admin_header.php';
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>

<section class="panel" id="game-server" data-server-status="<?= h(url('admin/server-control.php?status=1')) ?>"
    data-busy="<?= $serverView['busy'] ? '1' : '0' ?>">
    <h2>Máy chủ game</h2>
    <?php if ($serverState === null): ?>
        <p class="alert info"><?= h($serverView['message']) ?></p>
        <p>Khởi chạy <code>WebAdmin/run-server-control.bat</code> trên Windows hoặc <code>sparks-control.service</code> trên Ubuntu.</p>
    <?php else: ?>
        <p role="status"><span class="tag <?= h($serverView['tone']) ?>" data-state-label><?= h($serverView['label']) ?></span>
            <span class="muted" data-state-database><?= h($serverView['database']) ?></span></p>
        <p class="muted" data-state-ports <?= $serverView['ports'] === '' ? 'hidden' : '' ?>><?= h($serverView['ports']) ?></p>
        <p role="status" data-state-message <?= $serverView['message'] === '' || $serverView['database_port_conflict'] !== null ? 'hidden' : '' ?>><?= h($serverView['message']) ?></p>
        <?php if ($serverView['state'] === 'external' && $conflictingPort === null): ?><p>Kiểm tra chương trình đang giữ cổng. Nếu đó là phiên SPARKS cũ, lưu và tắt phiên đó trước khi bấm Bật server.</p><?php endif; ?>
        <form method="post" data-server-command data-confirm="Xác nhận gửi lệnh điều khiển máy chủ game?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="server_command">
            <input type="hidden" name="request_id" value="<?= h(live_uuid()) ?>">
            <input type="hidden" name="instance_id" value="<?= h($serverView['instance_id']) ?>">
            <input type="hidden" name="server_revision" value="<?= (int)$serverView['revision'] ?>">
            <?php if ($conflictingPort === null || $serverView['can']['stop'] || $serverView['busy']) live_password_field(); ?>
            <div class="actions">
                <button type="submit" name="server_action" value="start" <?= $serverView['can']['start'] ? '' : 'disabled' ?>>Bật server</button>
                <button class="secondary" type="submit" name="server_action" value="stop" <?= $serverView['can']['stop'] ? '' : 'disabled' ?>>Tắt server</button>
                <button class="secondary" type="submit" name="server_action" value="restart" <?= $serverView['can']['restart'] ? '' : 'disabled' ?>>Khởi động lại</button>
            </div>
        </form>
    <?php endif; ?>
    <?php if ($conflictingPort !== null): ?>
        <div class="alert error" role="alert">
            <strong>Cổng game <?= (int)$conflictingPort ?> đang trùng cổng MySQL/MariaDB.</strong>
            <p>Giữ MySQL/MariaDB chạy. Dùng cổng mà client hoặc tunnel của bạn đang trỏ đến, ví dụ <?= GAME_DEFAULT_PORT ?> nếu cổng đó còn trống.</p>
        </div>
        <?php if ($hsoCanSave && $fileConflict === $conflictingPort): ?>
            <form method="post" class="form-card">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_hso_port">
                <input type="hidden" name="hso_revision" value="<?= h($gameNetwork['revision']) ?>">
                <label class="field"><span>Cổng game mới</span>
                    <input name="game_port" type="number" min="1" max="65535" required value="<?= $conflictingPort === GAME_DEFAULT_PORT ? '' : GAME_DEFAULT_PORT ?>">
                    <small>Lưu dòng <code>port:</code> trong <code>hso.conf</code> cho lần bật game tiếp theo.</small>
                </label>
                <?php live_password_field(); ?>
                <button type="submit">Lưu cổng game</button>
            </form>
        <?php else: ?>
            <p>Kiểm tra quyền ghi và đường dẫn tới <code>hso.conf</code> cạnh thư mục <code>WebAdmin</code> đang chạy.</p>
            <a href="#hso-settings">Kiểm tra cấu hình game</a>
        <?php endif; ?>
    <?php endif; ?>
    <div class="actions">
        <a class="btn secondary" href="<?= h(url('admin/server-control.php#game-server')) ?>">Làm mới trạng thái</a>
        <a href="<?= h(url('admin/audit.php')) ?>">Nhật ký thao tác</a>
    </div>
</section>

<section class="panel" id="connections">
    <h2>Cấu hình kết nối</h2>
    <p class="section-note">Nhập đường dẫn đầy đủ trên máy chủ. Để trống để dùng giá trị trong <code>config.php</code>.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_paths">
        <input type="hidden" name="config_revision" value="<?= h($configRevision) ?>">
        <?php foreach ($paths as $key => $label): ?>
        <label class="field"><span><?= h($label) ?></span>
            <input type="text" name="<?= h($key) ?>" maxlength="1500" spellcheck="false"
                value="<?= h($appConfig[$key] ?? '') ?>"
                placeholder="<?= h($key === 'game_supervisor_config' ? 'Tự tìm bên cạnh web-admin.properties' : 'C:/SPARKS/' . APP_CONNECTION_FILES[$key]) ?>">
        </label>
        <?php endforeach; ?>
        <?php live_password_field(); ?>
        <button type="submit">Lưu đường dẫn</button>
    </form>
</section>

<section class="panel" id="feature-connections">
    <h2>Kết nối bổ sung cho website</h2>
    <p class="section-note">Thêm khóa đường dẫn hoặc URL để website đọc cùng cấu hình từ <code>config.php</code>.</p>
    <?php if ($profile['extra']): ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Tên hiển thị</th><th>Khóa</th><th>Địa chỉ</th><th>Thao tác</th></tr></thead>
        <tbody>
        <?php foreach ($profile['extra'] as $key => $entry): ?>
        <tr>
            <td><?= h($entry['label']) ?></td><td><code><?= h($key) ?></code></td><td><?= h($entry['value']) ?></td>
            <td><a href="<?= h(url('admin/server-control.php?edit_connection=' . rawurlencode($key) . '#feature-connections')) ?>">Sửa</a></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="config_revision" value="<?= h($configRevision) ?>">
        <div class="split">
            <label class="field"><span>Tên hiển thị</span><input name="connection_label" maxlength="90" required value="<?= h($edit['label'] ?? '') ?>"></label>
            <label class="field"><span>Khóa cấu hình</span><input name="connection_key" maxlength="60" pattern="[a-z][a-z0-9_]{1,59}" required
                placeholder="community_url" value="<?= h($edit ? $editKey : '') ?>" <?= $edit ? 'readonly' : '' ?>></label>
        </div>
        <label class="field"><span>Kiểu kết nối</span><select name="connection_type">
            <option value="path">Đường dẫn máy chủ</option><option value="url" <?= ($edit['type'] ?? '') === 'url' ? 'selected' : '' ?>>URL HTTP/HTTPS</option>
        </select></label>
        <label class="field"><span>Đường dẫn hoặc URL</span><input name="connection_value" maxlength="1500" required value="<?= h($edit['value'] ?? '') ?>"></label>
        <?php live_password_field(); ?>
        <div class="actions">
            <button type="submit" name="action" value="save_connection"><?= $edit ? 'Lưu kết nối' : 'Thêm kết nối' ?></button>
            <?php if ($edit): ?>
            <button class="secondary" type="submit" name="action" value="delete_connection">Xóa kết nối</button>
            <a href="<?= h(url('admin/server-control.php#feature-connections')) ?>">Tạo mục mới</a>
            <?php endif; ?>
        </div>
    </form>
</section>
<section class="panel" id="hso-settings">
    <h2>Cấu hình game trong hso.conf</h2>
    <?php if ($gameNetwork === null): ?>
        <p class="alert info"><?= h($networkError) ?></p>
        <a href="#connections">Khai báo đường dẫn hso.conf</a>
    <?php else: ?>
        <p class="muted"><code><?= h($gameNetwork['path']) ?></code></p>
        <p class="section-note">Các giá trị được nạp vào lần bật hoặc khởi động lại game tiếp theo.</p>
        <p class="muted">Database game <strong><?= h($gameNetwork['database']) ?></strong> · Cổng MySQL của game <?= GAME_DATABASE_PORT ?> · Cổng MySQL của website <?= (int)$appConfig['db_port'] ?></p>
        <?php if (!$gameNetwork['writable']): ?>
            <p class="alert info">Cần quyền ghi hso.conf và thư mục chứa file để lưu thay đổi.</p>
        <?php elseif (!$hsoCanSave): ?>
            <p class="alert info">Kiểm tra đường dẫn hso.conf để game và website dùng cùng database.</p>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_hso_network">
            <input type="hidden" name="hso_revision" value="<?= h($gameNetwork['revision']) ?>">
            <fieldset <?= $hsoCanSave ? '' : 'disabled' ?>>
                <div class="split">
                    <label class="field"><span>Tên server</span><input name="game_name" maxlength="150" value="<?= h($gameNetwork['name']) ?>"></label>
                    <label class="field"><span>Cổng game</span><input type="number" name="game_port" min="1" max="65535" required value="<?= h($gameNetwork['port']) ?>">
                        <small>Cổng client dùng để vào game. Lưu ở dòng <code>port:</code> trong <code>hso.conf</code>.</small>
                    </label>
                </div>
                <?php live_password_field(); ?>
                <button type="submit">Lưu tên và cổng</button>
            </fieldset>
        </form>

        <h3 id="hso-connections">Kết nối bổ sung cho game</h3>
        <?php if ($gameNetwork['connections']): ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Khóa</th><th>Đường dẫn hoặc URL</th><th>Thao tác</th></tr></thead>
            <tbody><?php foreach ($gameNetwork['connections'] as $name => $value): ?>
                <tr><td><code><?= h($name) ?></code></td><td><?= h($value) ?></td>
                    <td><a href="<?= h(url('admin/server-control.php?edit_hso=' . rawurlencode($name) . '#hso-connections')) ?>">Sửa</a></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="hso_revision" value="<?= h($gameNetwork['revision']) ?>">
            <fieldset <?= $hsoCanSave ? '' : 'disabled' ?>>
                <div class="split">
                    <label class="field"><span>Tên khóa</span><input name="hso_connection_key" pattern="[a-z][a-z0-9_]{1,59}" maxlength="60" required
                        value="<?= h($hsoValue === null ? '' : $hsoKey) ?>" <?= $hsoValue === null ? '' : 'readonly' ?> placeholder="asset_url"></label>
                    <label class="field"><span>Kiểu kết nối</span><select name="hso_connection_type">
                        <option value="path">Đường dẫn máy chủ</option>
                        <option value="url" <?= preg_match('~^https?://~i', $hsoValue ?? '') ? 'selected' : '' ?>>URL HTTP/HTTPS</option>
                    </select></label>
                </div>
                <label class="field"><span>Đường dẫn hoặc URL</span><input name="hso_connection_value" maxlength="1500" required value="<?= h($hsoValue ?? '') ?>"></label>
                <?php live_password_field(); ?>
                <div class="actions">
                    <button type="submit" name="action" value="save_hso_connection"><?= $hsoValue === null ? 'Thêm kết nối game' : 'Lưu kết nối game' ?></button>
                    <?php if ($hsoValue !== null): ?>
                    <button class="secondary" type="submit" name="action" value="delete_hso_connection">Xóa kết nối game</button>
                    <a href="<?= h(url('admin/server-control.php#hso-connections')) ?>">Tạo mục mới</a>
                    <?php endif; ?>
                </div>
            </fieldset>
        </form>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/app/admin_footer.php'; ?>
