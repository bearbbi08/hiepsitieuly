<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';
require dirname(__DIR__) . '/app/live_game.php';
require dirname(__DIR__) . '/app/player_admin.php';

$search = $_GET['q'] ?? '';
$search = is_string($search) && strlen($search) <= 400 && text_length($search) <= 100 ? trim($search) : '';
$page = player_admin_get_int('page', 1, 2147483647);
$id = player_admin_get_int('player', 0, 2147483647);
$storage = ($_GET['storage'] ?? '') === 'chest' ? 'chest' : 'bag';
$filters = ['q' => $search, 'page' => $page > 1 ? $page : 0, 'player' => $id, 'storage' => $storage === 'chest' ? $storage : ''];
$error = '';
if (is_post()) {
    check_csrf();
    try {
        flash(player_admin_command($id));
        redirect(player_admin_path($filters, '#player-detail'));
    } catch (PDOException $exception) {
        error_log('[SPARKS player admin] ' . $exception->getMessage());
        $error = 'Chưa xác nhận được kết quả. Kiểm tra Nhật ký lệnh game trước khi thao tác tiếp.';
    } catch (InvalidArgumentException | RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

[$players, $page, $pages, $total] = player_admin_list($search, $page);
$filters['page'] = $page > 1 ? $page : 0;
$connection = null;
$detail = null;
$online = [];
$connectError = '';
$detailError = '';
try {
    $connection = live_read('/v1/status');
    if (($connection['player_admin_version'] ?? 0) !== 1) {
        throw new RuntimeException('Cập nhật WWW và WebAdmin JAR rồi khởi động lại game để mở hành trang và rương đồ.');
    }
    $online = array_column(live_read('/v1/player-roster')['online_players'], null, 'id');
} catch (InvalidArgumentException | RuntimeException $exception) {
    $connection = null;
    $connectError = $exception->getMessage();
}
if ($connection && $id > 0) {
    try {
        $detail = live_read('/v1/player-inventory/' . $id)['player'];
    } catch (InvalidArgumentException | RuntimeException $exception) {
        $detailError = $exception->getMessage();
    }
}

$pageTitle = 'Player – Người chơi';
$pageDescription = 'Xem cấp, EXP, hành trang và rương đồ của từng nhân vật.';
$adminPage = 'players.php';
$pageStyles = ['public/live-admin.css?v=2', 'public/players.css?v=1'];
$pageScripts = ['public/players.js?v=1'];
require dirname(__DIR__) . '/app/admin_header.php';
if ($error !== '' && !$detail): ?>
    <div class="alert error" role="alert"><?= h($error) ?></div>
<?php endif; ?>
<section class="panel players-roster" aria-labelledby="players-list-title">
    <div class="players-section-head">
        <div>
            <h2 id="players-list-title">Danh sách nhân vật</h2>
            <p class="muted"><?= player_admin_exp((string)$total) ?> nhân vật<?= $search === '' ? ($connection ? ' · ' . count($online) . ' online' : ' · Dữ liệu lần lưu gần nhất') : '' ?></p>
        </div>
        <form method="get" action="<?= h(url('admin/players.php')) ?>" class="players-search">
            <label for="players-search" class="players-visually-hidden">Tên hoặc ID nhân vật</label>
            <input id="players-search" name="q" type="search" value="<?= h($search) ?>" placeholder="Tên hoặc ID nhân vật" maxlength="100">
            <button class="secondary">Tìm</button>
            <?php if ($search !== ''): ?><a class="players-clear" href="<?= h(url('admin/players.php')) ?>">Xóa lọc</a><?php endif; ?>
        </form>
    </div>
    <div class="table-wrap">
        <table class="players-table">
            <thead><tr><th scope="col">Nhân vật</th><th scope="col">Cấp</th><th scope="col">EXP</th><th scope="col">Trạng thái</th><th scope="col"><span class="players-visually-hidden">Chi tiết</span></th></tr></thead>
            <tbody>
            <?php foreach ($players as $player):
                $playerId = (int)$player['id'];
                $progress = $online[$playerId] ?? $player;
                $selected = $id === $playerId;
                $link = player_admin_path(array_replace($filters, ['player' => $playerId, 'storage' => '']), '#player-detail');
            ?>
                <tr<?= $selected ? ' class="players-selected"' : '' ?>>
                    <td><strong><?= h($player['name']) ?></strong><small>#<?= $playerId ?></small></td>
                    <td><?= (int)$progress['level'] ?></td>
                    <td><?= h(player_admin_exp((string)$progress['exp'])) ?></td>
                    <td><?php if ($connection): ?>
                        <span class="players-state<?= isset($online[$playerId]) ? ' is-online' : '' ?>"><?= isset($online[$playerId]) ? 'Online' : 'Offline' ?></span>
                    <?php else: ?>—<?php endif; ?></td>
                    <td><a href="<?= h(url($link)) ?>" <?= $selected ? 'aria-current="true"' : '' ?>><?= $selected ? 'Đang xem' : 'Xem đồ' ?></a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$players): ?><tr><td colspan="5" class="empty">Không tìm thấy nhân vật.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($pages > 1): ?>
        <nav class="players-pages" aria-label="Phân trang nhân vật">
            <?php if ($page > 1): ?><a class="button secondary small" href="<?= h(url(player_admin_path(array_replace($filters, ['page' => $page - 1])))) ?>">← Trước</a><?php endif; ?>
            <span class="muted">Trang <?= $page ?> / <?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="button secondary small" href="<?= h(url(player_admin_path(array_replace($filters, ['page' => $page + 1])))) ?>">Sau →</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>

<?php if (!$connection): ?>
    <div id="player-detail" class="alert error" role="status"><?= h($connectError) ?> <a href="<?= h(url('admin/server-control.php')) ?>">Kết nối &amp; điều khiển</a></div>
<?php elseif ($detailError !== ''): ?>
    <div id="player-detail" class="alert error" role="alert"><?= h($detailError) ?></div>
<?php elseif ($detail): ?>
    <?php require dirname(__DIR__) . '/app/player_admin_panel.php'; ?>
<?php endif; ?>
<?php require dirname(__DIR__) . '/app/admin_footer.php'; ?>
