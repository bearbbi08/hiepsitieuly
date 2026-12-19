<?php
require dirname(__DIR__) . '/app/admin_init.php';
require dirname(__DIR__) . '/app/live_game.php';
require dirname(__DIR__) . '/app/game_auth_clients.php';

$error = '';
$games = [];
$issuedKey = null;
$gameCode = '';
$ready = false;
$needsSetup = false;
$action = input('action');
$sql = 'SELECT game_code,game_name,enabled,updated_at FROM web_game_auth_clients ORDER BY game_code';
if (is_post()) check_csrf();
try {
    $games = query($sql)->fetchAll();
    $ready = true;
} catch (PDOException $e) {
    $needsSetup = (int)($e->errorInfo[1] ?? 0) === 1146;
    if (!$needsSetup) {
        $error = 'Chưa đọc được cấu hình game kết nối.';
        error_log('[SPARKS shared account read] ' . $e->getCode());
    }
}
if (is_post() && ($ready || ($needsSetup && $action === 'setup'))) {
    try {
        live_password();
        if ($action === 'setup') {
            if ($needsSetup) {
                db()->exec(game_auth_client_schema_sql());
                $needsSetup = false;
                $games = query($sql)->fetchAll();
                $ready = true;
                audit('shared_game_setup', 'web_game_auth_clients');
            }
            flash('Bảng kết nối liên game đã sẵn sàng.');
            redirect('admin/shared-accounts.php');
        }
        $gameCode = input('game_code');
        $issuedKey = game_auth_manage_client($action, $gameCode);
        if ($issuedKey === null) {
            flash('Đã cập nhật kết nối của game.');
            redirect('admin/shared-accounts.php');
        }
        $games = query($sql)->fetchAll();
    } catch (PDOException $e) {
        if ($action === 'setup' && $needsSetup) {
            $error = 'Chưa tạo được bảng liên game. Dùng mục SQL cho phpMyAdmin bên dưới để tạo bảng bằng tài khoản MariaDB có quyền CREATE.';
        } elseif ($action === 'setup' && $ready) {
            $error = 'Bảng liên game đã sẵn sàng. Chưa ghi được nhật ký khởi tạo.';
        } else {
            $error = 'Chưa đọc hoặc lưu được cấu hình game kết nối.';
        }
        error_log('[SPARKS shared account write] ' . $e->getCode());
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
    }
}
$authPath = url('api/game-auth.php');
$pageTitle = 'Tài khoản liên game';
$pageDescription = 'Một tài khoản đăng nhập cho các game đã kết nối. Người chơi tạo nhân vật trong từng game.';
$adminPage = 'shared-accounts.php';
$pageStyles = ['public/live-admin.css?v=2'];
$pageScripts = ['public/shared-accounts.js?v=1'];
require dirname(__DIR__) . '/app/admin_header.php';
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php if ($needsSetup): ?>
<section class="panel">
    <h2>Khởi tạo kết nối liên game</h2>
    <p>Database <code><?= h($appConfig['db_name']) ?></code> đang thiếu bảng <code>web_game_auth_clients</code>. Khởi tạo bảng này để cấp khóa cho các máy chủ game.</p>
    <form method="post">
        <?= csrf_field() ?>
        <?php live_password_field(); ?>
        <button name="action" value="setup">Khởi tạo bảng liên game</button>
    </form>
    <details class="live-options">
        <summary>SQL cho phpMyAdmin</summary>
        <p>Trong phpMyAdmin, chọn database <code><?= h($appConfig['db_name']) ?></code>, mở tab <strong>SQL</strong> và chạy đoạn lệnh dưới đây. Sau đó tải lại trang này.</p>
        <pre class="table-wrap"><code><?= h(game_auth_client_schema_sql()) ?>;</code></pre>
    </details>
</section>
<?php endif; ?>
<?php if ($issuedKey !== null): ?>
<section class="panel">
    <h2>Khóa kết nối vừa cấp</h2>
    <p>Lưu khóa này vào cấu hình riêng của máy chủ game. Khóa hiển thị một lần.</p>
    <label class="field"><span>Mã game</span><input readonly value="<?= h($gameCode) ?>"></label>
    <label class="field"><span>Khóa kết nối</span><input readonly value="<?= h($issuedKey) ?>" spellcheck="false"></label>
</section>
<?php endif; ?>
<section class="panel">
    <h2>Máy chủ game kết nối</h2>
    <label class="field"><span>URL xác thực cho máy chủ game</span><input id="shared-auth-url" readonly spellcheck="false" value="<?= h($authPath) ?>"></label>
    <div class="actions">
        <button type="button" class="secondary" id="shared-auth-copy" hidden>Sao chép URL</button>
        <a href="<?= h($authPath) ?>" target="_blank" rel="noopener">Kiểm tra URL</a>
    </div>
    <p id="shared-auth-copy-status" class="muted" role="status" hidden></p>
    <p class="muted">Dán nguyên URL vào cấu hình của máy chủ game. Khi mở bằng trình duyệt, HTTP 405 với <code>{"error":"method"}</code> xác nhận đúng đường dẫn. Máy chủ game gửi yêu cầu POST.</p>
    <p class="muted">Nếu game chạy cùng máy với Apache ở cổng 80, dùng <code>http://127.0.0.1<?= h($authPath) ?></code>.</p>
    <?php if ($ready): ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Game</th><th>Mã game</th><th>Trạng thái</th><th>Cập nhật lúc</th></tr></thead>
        <tbody>
        <?php foreach ($games as $game): ?>
        <tr><td><?= h($game['game_name']) ?></td><td><code><?= h($game['game_code']) ?></code></td>
            <td><span class="tag <?= (int)$game['enabled'] === 1 ? 'ok' : 'warn' ?>"><?= (int)$game['enabled'] === 1 ? 'Được phép' : 'Tạm dừng' ?></span></td>
            <td><?= h($game['updated_at']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$games): ?><tr><td colspan="4">Chưa cấp khóa cho game nào.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php if ($ready): ?>
<section class="panel">
    <h2>Thêm game</h2>
    <form method="post">
        <?= csrf_field() ?>
        <div class="split">
            <label class="field"><span>Tên game</span><input name="game_name" required maxlength="80"></label>
            <label class="field"><span>Mã game</span><input name="game_code" required maxlength="40" pattern="[a-z0-9][a-z0-9_\-]{1,39}" placeholder="game-thu-hai"></label>
        </div>
        <?php live_password_field(); ?>
        <button name="action" value="create">Cấp khóa kết nối</button>
    </form>
</section>
<?php if ($games): ?>
<section class="panel">
    <h2>Quản lý khóa</h2>
    <form method="post" data-confirm="Áp dụng thay đổi cho game đã chọn? Cấp lại khóa sẽ vô hiệu hóa khóa cũ ngay.">
        <?= csrf_field() ?>
        <label class="field"><span>Máy chủ game</span><select name="game_code" required>
            <option value="">Chọn game</option>
            <?php foreach ($games as $game): ?>
            <option value="<?= h($game['game_code']) ?>"><?= h($game['game_name'] . ' · ' . $game['game_code']) ?></option>
            <?php endforeach; ?>
        </select></label>
        <?php live_password_field(); ?>
        <div class="actions">
            <button name="action" value="rotate">Cấp lại khóa</button>
            <button class="secondary" name="action" value="pause">Tạm dừng</button>
            <button class="secondary" name="action" value="resume">Cho phép lại</button>
        </div>
    </form>
</section>
<?php endif; ?>
<?php endif; ?>
<?php require dirname(__DIR__) . '/app/admin_footer.php'; ?>
