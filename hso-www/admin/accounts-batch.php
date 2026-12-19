<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/admin_init.php';
require_once dirname(__DIR__) . '/app/game_account_batch.php';

if (!is_post()) {
    redirect('admin/accounts.php');
}
check_csrf();

$returnPath = 'admin/accounts.php?' . http_build_query([
    'approval' => input('approval'),
    'q' => substr(input('q'), 0, 50),
    'page' => max(1, (int)input('page')),
]);
$action = input('operation');
$preview = null;
$results = null;
$error = '';
$missing = 0;
$operation = '';
try {
    if (isset(GAME_ACCOUNT_BATCH_LABELS[$action])) {
        $ids = game_account_batch_ids($_POST['account_ids'] ?? null);
        $markers = implode(',', array_fill(0, count($ids), '?'));
        $accounts = query("SELECT id,user,create_time FROM account WHERE id IN ($markers) ORDER BY id", $ids)->fetchAll();
        $preview = game_account_batch_preview($action, $accounts);
        $preview['admin_id'] = (int)$currentAdmin['id'];
        $_SESSION['game_account_batch'] = $preview;
        $operation = $action;
        $missing = count($ids) - count($accounts);
    } elseif (in_array($action, ['confirm', 'cancel'], true)) {
        $saved = $_SESSION['game_account_batch'] ?? null;
        if (!is_array($saved) || ($saved['admin_id'] ?? null) !== (int)$currentAdmin['id']
            || $saved['expires'] <= time() || !hash_equals($saved['token'], input('batch_token'))) {
            throw new InvalidArgumentException('Danh sách xác nhận đã hết hạn hoặc đã được xử lý. Hãy chọn lại tài khoản.');
        }
        if ($action === 'cancel') {
            unset($_SESSION['game_account_batch']);
            redirect($returnPath);
        }
        $operation = $saved['operation'];
        $preview = $saved;
        if ($operation === 'delete') {
            live_password();
        }
        unset($_SESSION['game_account_batch']);
        $preview = null;
        $adminId = (int)$currentAdmin['id'];
        $results = game_account_batch_run($saved, $adminId, 'admin:' . $adminId . ':' . $currentAdmin['username']);
    } else {
        throw new InvalidArgumentException('Chọn thao tác khóa hoặc xóa tài khoản.');
    }
} catch (PDOException $errorToLog) {
    error_log('[SPARKS accounts batch] ' . $errorToLog->getCode());
    $error = 'Chưa nhận được đầy đủ kết quả. Kiểm tra Nhật ký thao tác và Nhật ký lệnh game.';
} catch (InvalidArgumentException | RuntimeException $exception) {
    $error = $exception->getMessage();
}

$label = GAME_ACCOUNT_BATCH_LABELS[$operation] ?? 'Quản lý';
$pageTitle = $label . ' nhiều tài khoản';
$pageDescription = 'Kiểm tra danh sách tài khoản và kết quả xử lý.';
$adminPage = 'accounts.php';
$pageStyles = ['public/live-admin.css?v=2'];
require dirname(__DIR__) . '/app/admin_header.php';
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<?php if ($preview): ?>
    <section class="panel">
        <h2><?= h($label) ?> <?= count($preview['accounts']) ?> tài khoản</h2>
        <?php if ($operation === 'delete'): ?>
            <p class="section-note">Xóa bản ghi đăng nhập dùng chung. Game kiểm tra phiên HSO của từng tài khoản trước khi xóa.</p>
        <?php else: ?>
            <p class="section-note">Khóa chặn đăng nhập mới. Người chơi đang trong game vẫn có thể hoàn thành phiên hiện tại.</p>
        <?php endif; ?>
        <?php if ($missing): ?><p class="muted">Không còn tìm thấy <?= $missing ?> tài khoản đã chọn.</p><?php endif; ?>
        <ul>
            <?php foreach ($preview['accounts'] as $account): ?>
                <li><?= h($account['user']) ?> <span class="muted">#<?= (int)$account['id'] ?></span></li>
            <?php endforeach; ?>
        </ul>
        <form method="post" id="confirm-account-batch">
            <?= csrf_field() ?>
            <input type="hidden" name="batch_token" value="<?= h($preview['token']) ?>">
            <input type="hidden" name="approval" value="<?= h(input('approval')) ?>">
            <input type="hidden" name="q" value="<?= h(input('q')) ?>">
            <input type="hidden" name="page" value="<?= h(input('page')) ?>">
            <?php if ($operation === 'delete') live_password_field(); ?>
            <div class="actions">
                <button type="submit" name="operation" value="confirm" class="<?= $operation === 'delete' ? 'danger' : 'btn' ?>">Xác nhận <?= h($operation === 'delete' ? 'xóa' : 'khóa') ?></button>
                <button type="submit" name="operation" value="cancel" class="btn secondary" formnovalidate>Hủy</button>
            </div>
        </form>
    </section>
<?php elseif ($results !== null): ?>
    <section class="panel" aria-labelledby="batch-result-heading">
        <h2 id="batch-result-heading"><?= h(game_account_batch_summary($operation, $results)) ?></h2>
        <div class="table-wrap"><table>
            <thead><tr><th scope="col">Tài khoản</th><th scope="col">Kết quả</th></tr></thead>
            <tbody>
            <?php foreach ($results as $row): ?>
                <tr>
                    <td><?= h($row['user']) ?> <span class="muted">#<?= $row['id'] ?></span></td>
                    <td class="<?= $row['state'] === 'done' ? '' : 'muted' ?>"><?= h($row['message']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
<?php endif; ?>
<div class="actions">
    <a class="btn secondary" href="<?= h(url($returnPath)) ?>">Về danh sách tài khoản</a>
    <?php if ($operation === 'delete' || $error !== ''): ?>
        <a class="btn secondary" href="<?= h(url('admin/live-commands.php')) ?>">Nhật ký lệnh game</a>
    <?php endif; ?>
</div>
<?php require dirname(__DIR__) . '/app/admin_footer.php'; ?>
