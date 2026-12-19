<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/admin_init.php';
require_once dirname(__DIR__) . '/app/request_transport.php';
require_once dirname(__DIR__) . '/app/coin_topups.php';

if (!hso_protected_transport()) {
    $peer = hso_connection_ip();
    $forwarded = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' ? 'https' : 'khac-hoac-thieu';
    error_log('[HSO HTTPS] coin-topups peer=' . ($peer ?: 'chua-nhan-tu-Apache') . ' forwarded=' . $forwarded);
    fail_page('Kết nối cần HTTPS', 'Mở bằng HTTPS hoặc localhost trên máy cài HSO. Nếu HTTPS đi qua Cloudflare Tunnel, xem mục cấu hình Tunnel trong HUONG_DAN_COIN_HSO_NRO.md.', 403);
}
if (is_post()) {
    check_csrf();
    $id = filter_var(input('id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    try {
        $action = input('action');
        coin_reauth($currentAdmin);
        if ($action === 'setup') {
            $schema = hso_topups_layout();
            if ($schema['sql'] !== '') db()->exec($schema['sql']);
            if (!hso_topups_ready()) throw new InvalidArgumentException('Đối chiếu cột và khóa còn thiếu trong bảng phiếu nạp.');
            flash('Bảng đối soát nạp Coin đã sẵn sàng.');
            redirect('admin/coin-topups.php');
        }
        if (!$id) throw new InvalidArgumentException('ID phiếu nạp không hợp lệ.');
        $coins = $action === 'approve' ? coin_integer(input('coins'), false) : 0;
        hso_topup_review($currentAdmin, $id, $action, strtoupper(input('bank_ref')), $coins);
        flash('Đã xử lý phiếu nạp #' . $id . '.');
    } catch (InvalidArgumentException $error) {
        flash($error->getMessage(), 'error');
    } catch (Throwable $error) {
        error_log('[HSO topup review] ' . get_class($error) . ' ' . $error->getCode());
        if ($action === 'setup' && $error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
            flash('Có mã trùng trong bảng phiếu. Đối chiếu các phiếu trước khi thêm khóa duy nhất.', 'error');
        } else {
            flash($action === 'setup'
                ? 'Chưa cập nhật được bảng phiếu. Xem SQL cho phpMyAdmin và quyền CREATE hoặc ALTER trên database HSO.'
                : 'Chưa xác nhận được thao tác. Kiểm tra trạng thái phiếu trước khi thử lại.', 'error');
        }
    }
    redirect('admin/coin-topups.php' . ($id ? '?id=' . $id : ''));
}
$schema = ['state'=>'unavailable', 'sql'=>'', 'issues'=>[]];
$coinReady = false;
$readError = '';
$coinError = '';
$topup = null;
$topups = [];
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
try {
    $schema = hso_topups_layout();
    if ($schema['state'] === 'ready') {
        $topup = $id ? one('SELECT * FROM web_coin_topups WHERE id=?', [$id]) : null;
        $topups = query("SELECT id,account_user,vnd_amount,coins,status,created_at FROM web_coin_topups
            ORDER BY (status='pending') DESC,id DESC LIMIT 60")->fetchAll();
    }
} catch (PDOException $error) {
    error_log('[HSO topup schema/read] SQLSTATE=' . $error->getCode() . ' SQL=' . ($error->errorInfo[1] ?? 0));
    $readError = 'Chưa đọc được bảng phiếu đối soát. Kiểm tra quyền SQL trên database của website.';
}
try {
    $coinReady = coin_schema_ready();
} catch (PDOException $error) {
    error_log('[HSO topup Coin wallet] ' . $error->getCode());
    $coinError = 'Chưa đọc được cấu trúc ví Coin. Kiểm tra quyền SQL của tài khoản website.';
}
$topupsState = $schema['state'];
$pageTitle = 'Đối soát nạp Coin';
$pageDescription = 'Đối chiếu tiền đã nhận rồi duyệt số Coin cộng vào ví HSO.';
require dirname(__DIR__) . '/app/admin_header.php';
?>
<?php if ($readError): ?><div class="alert error" role="alert"><?= h($readError) ?></div><?php endif; ?>
<?php if ($coinError): ?><div class="alert error" role="alert"><?= h($coinError) ?></div><?php endif; ?>
<?php if ($topupsState !== 'ready' || !$coinReady): ?>
    <section class="panel">
        <h2>Thiết lập đối soát</h2>
        <p>Database website <code><?= h($appConfig['db_name']) ?></code></p>
        <?php if ($schema['issues']): ?><p>Thiếu <code><?= h(implode(', ', $schema['issues'])) ?></code> trong bảng <code>web_coin_topups</code>.</p><?php endif; ?>
        <?php if ($schema['sql'] !== ''): ?>
        <p><?= $topupsState === 'missing' ? 'Khởi tạo bảng phiếu nạp trong database này.' : 'Bổ sung cột hoặc khóa cho bảng phiếu nạp đang dùng.' ?></p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="setup">
            <label class="field"><span>Mật khẩu admin</span><input name="admin_password" type="password" autocomplete="current-password" required></label>
            <button type="submit"><?= $topupsState === 'missing' ? 'Khởi tạo bảng phiếu nạp' : 'Sửa cấu trúc bảng phiếu nạp' ?></button>
        </form>
        <details><summary>SQL cho phpMyAdmin</summary>
            <p>Chọn đúng database ở trên rồi chạy lệnh trong tab SQL bằng tài khoản có quyền <?= $topupsState === 'missing' ? 'CREATE' : 'ALTER' ?>.</p>
            <pre class="table-wrap"><code><?= h($schema['sql']) ?>;</code></pre>
        </details>
        <?php elseif ($topupsState === 'invalid'): ?>
        <p>Bảng <code>web_coin_topups</code> cần đủ các cột và khóa duy nhất theo <code>Database/UPGRADE_HSO_COIN_TOPUPS.sql</code>. Đối chiếu cấu trúc trong phpMyAdmin.</p>
        <?php endif; ?>
        <?php if (!$coinReady): ?><p>Hoàn tất nâng cấp ví 64-bit ở <a href="<?= h(url('admin/coins.php')) ?>">Nạp &amp; chỉnh Coin</a>.</p><?php endif; ?>
    </section>
<?php endif; ?>
<?php if ($topupsState === 'ready' && !$readError): ?>
    <?php if ($topup && $topup['status'] === 'pending'): ?>
    <section class="panel">
        <h2>Phiếu HSO <?= h($topup['id']) ?> · <?= h($topup['account_user']) ?></h2>
        <p>Đối chiếu <?= h(number_format((int)$topup['vnd_amount'])) ?> VND và nội dung <code>HSO <?= h($topup['id']) ?></code> trên sao kê.</p>
        <?php if ($coinReady): ?>
        <form method="post" class="form-card" data-confirm="Xác nhận đã kiểm tra giao dịch ngân hàng và cộng Coin?">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= h($topup['id']) ?>">
            <input type="hidden" name="action" value="approve">
            <label class="field">Mã giao dịch ngân hàng <input name="bank_ref" maxlength="64" required></label>
            <label class="field">Coin cộng vào ví <input name="coins" type="number" min="1" max="<?= COIN_MAX ?>" step="1" required></label>
            <label class="field">Mật khẩu admin <input name="admin_password" type="password" autocomplete="current-password" required></label>
            <button class="btn" type="submit">Duyệt và cộng Coin</button>
        </form>
        <?php else: ?>
        <p class="muted">Ví Coin cần hoàn tất nâng cấp trước khi duyệt phiếu này.</p>
        <?php endif; ?>
        <form method="post" class="form-card" data-confirm="Từ chối phiếu nạp này?">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= h($topup['id']) ?>">
            <input type="hidden" name="action" value="reject">
            <label class="field">Mật khẩu admin để từ chối <input name="admin_password" type="password" autocomplete="current-password" required></label>
            <button class="btn secondary" type="submit">Từ chối phiếu</button>
        </form>
    </section>
    <?php endif; ?>
    <section class="panel">
        <h2>Phiếu nạp gần đây</h2>
        <?php if (!$topups): ?><p>Chưa có phiếu mới.</p><?php else: ?>
            <div class="table-wrap"><table>
                <thead><tr><th>Phiếu</th><th>Tài khoản</th><th>VND</th><th>Coin</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
                <tbody><?php foreach ($topups as $row): ?>
                    <tr><td>#<?= h($row['id']) ?><br><small><?= h($row['created_at'] ?? '—') ?></small></td><td><?= h($row['account_user']) ?></td><td><?= h(number_format((int)$row['vnd_amount'])) ?></td>
                        <td><?= $row['coins'] === null ? '—' : h(number_format((int)$row['coins'])) ?></td>
                        <td><?= h(hso_topup_label($row['status'])) ?></td>
                        <td><?php if ($row['status'] === 'pending'): ?><a href="<?= h(url('admin/coin-topups.php?id=' . (int)$row['id'])) ?>">Đối soát</a><?php endif; ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php require dirname(__DIR__) . '/app/admin_footer.php'; ?>
