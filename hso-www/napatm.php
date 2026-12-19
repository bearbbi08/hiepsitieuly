<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/coin_topups.php';
require_once __DIR__ . '/app/nro_wallet.php';

if (!hso_protected_transport()) {
    fail_page('Kết nối cần HTTPS', 'Mở website HSO qua HTTPS hoặc dùng localhost trên máy chủ.', 403);
}
$p = require_player();
if (is_post()) {
    check_csrf();
    try {
        switch (input('action')) {
            case 'topup':
                $id = hso_topup_create($p, input('request_key'), coin_integer(input('vnd'), false));
                flash('Đã tạo phiếu nạp. Nội dung chuyển khoản là HSO ' . $id . '.');
                break;
            case 'exchange':
                $receipt = nro_wallet_exchange((int)$p['id'], $p['user'], input('request_key'),
                    nro_wallet_number(input('packs'), NRO_DIAMOND_LIMIT, 'Số lượt đổi'),
                    nro_wallet_number(input('version'), 4294967295, 'Phiên bản tỷ lệ'));
                flash('Lệnh #' . $receipt['id'] . ' đã ghi nhận ' . number_format((int)$receipt['diamonds'])
                    . ' kim cương. Đăng nhập lại game NRO để nhận.');
                break;
            default:
                throw new InvalidArgumentException('Thao tác không hợp lệ.');
        }
    } catch (NroWalletError | InvalidArgumentException $error) {
        flash($error->getMessage(), 'error');
    } catch (Throwable $error) {
        error_log('[HSO wallet] ' . get_class($error) . ' ' . $error->getCode());
        flash('Chưa thể xác nhận giao dịch. Kiểm tra lịch sử và số dư trước khi gửi lại.', 'error');
    }
    redirect('napatm.php');
}

$topupInfo = hso_topup_info($p);
$bank = $topupInfo['bank'];
$topups = $topupInfo['history'];
$quote = null;
$exchangeHistory = [];
$coinMessage = '';
try {
    $quote = nro_wallet_quote((int)$p['id'], $p['user']);
    $config = nro_wallet_config();
    $schema = '`' . $config['db_name'] . '`';
    $exchangeHistory = query("SELECT id,coins_spent,diamonds,player_name,delivered_at,created_at
        FROM $schema.nro_web_coin_exchange WHERE server_id=? AND hso_account_id=? AND account_user=?
        ORDER BY id DESC LIMIT 30", [$config['server_id'], $p['id'], $p['user']])->fetchAll();
} catch (NroWalletError $error) {
    $coinMessage = $error->getMessage();
} catch (Throwable $error) {
    error_log('[HSO NRO quote] ' . get_class($error) . ' ' . $error->getCode());
    $coinMessage = 'Chưa lấy được tỷ lệ của NRO.';
}
$pageTitle = 'Ví Coin HSO';
require __DIR__ . '/app/header.php';
?>
<section class="panel">
    <h1>Ví Coin HSO</h1>
    <p>Số dư <strong><?= h(number_format((int)$p['coin'])) ?> Coin</strong></p>
    <div class="actions"><a href="#lich-su">Lịch sử nạp</a><a href="#doi-coin">Đổi Coin sang NRO</a></div>
    <?php if ($bank): ?>
        <h2>Nạp Coin qua ATM</h2>
        <dl class="kv">
            <dt>Ngân hàng</dt><dd><?= h($bank['name']) ?></dd>
            <dt>Số tài khoản</dt><dd><code><?= h($bank['account']) ?></code></dd>
            <dt>Chủ tài khoản</dt><dd><?= h($bank['owner']) ?></dd>
        </dl>
        <?php if ($topupInfo['can_create']): ?>
            <p>Tạo phiếu, chuyển đúng số tiền và ghi mã phiếu trong nội dung chuyển khoản. Admin đối soát trước khi cộng Coin.</p>
            <form method="post" class="form-card">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="topup">
                <input type="hidden" name="request_key" value="<?= h(bin2hex(random_bytes(16))) ?>">
                <label class="field">Số tiền chuyển (VND) <input name="vnd" type="number" min="1" max="<?= COIN_MAX ?>" step="1" required></label>
                <button class="btn" type="submit">Tạo phiếu nạp Coin</button>
            </form>
        <?php else: ?>
            <p>Liên hệ admin để được hướng dẫn phiếu nạp Coin hoặc duyệt tài khoản.</p>
        <?php endif; ?>
    <?php else: ?>
        <p>Admin sẽ cung cấp thông tin nạp Coin khi cấu hình ngân hàng hoàn tất.</p>
    <?php endif; ?>
</section>

<section class="panel" id="doi-coin">
    <h2>Đổi Coin lấy kim cương NRO</h2>
    <?php if ($quote && $quote['version']): ?>
        <p>Mỗi lượt dùng <strong><?= h(number_format($quote['coins_per_pack'])) ?> Coin</strong> để nhận
            <strong><?= h(number_format($quote['diamonds_per_pack'])) ?> kim cương</strong>.</p>
    <?php endif; ?>
    <?php if ($quote && $quote['max_packs'] > 0): ?>
        <p>Nhân vật nhận <strong><?= h($quote['player']) ?></strong>. Kim cương được giao ở lần đăng nhập NRO tiếp theo.</p>
        <form method="post" class="form-card" data-confirm="Trừ Coin HSO để đổi kim cương theo tỷ lệ đang hiển thị?"
              data-coin-per-pack="<?= h($quote['coins_per_pack']) ?>" data-diamond-per-pack="<?= h($quote['diamonds_per_pack']) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="exchange">
            <input type="hidden" name="request_key" value="<?= h(bin2hex(random_bytes(16))) ?>">
            <input type="hidden" name="version" value="<?= h($quote['version']) ?>">
            <label class="field">Số lượt đổi <input name="packs" type="number" min="1" max="<?= h($quote['max_packs']) ?>" value="1" step="1" required></label>
            <output data-coin-total aria-live="polite"></output>
            <button class="btn" type="submit">Đổi Coin sang NRO</button>
        </form>
    <?php else: ?>
        <p><?= h($quote['reason'] ?? $coinMessage) ?></p>
    <?php endif; ?>
    <?php if ($exchangeHistory): ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Lệnh</th><th>Nhân vật</th><th>Coin đã trừ</th><th>Kim cương</th><th>Trạng thái</th></tr></thead>
            <tbody><?php foreach ($exchangeHistory as $item): ?>
                <tr><td>#<?= h($item['id']) ?><br><small><?= h($item['created_at']) ?></small></td><td><?= h($item['player_name']) ?></td>
                    <td><?= h(number_format((int)$item['coins_spent'])) ?></td><td><?= h(number_format((int)$item['diamonds'])) ?></td>
                    <td><?= $item['delivered_at'] ? 'Đã giao' : 'Chờ giao' ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>

<section class="panel" id="lich-su">
    <h2>Lịch sử nạp Coin</h2>
    <?php if (!$topups): ?><p>Chưa có phiếu nạp.</p><?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Nội dung chuyển khoản</th><th>Số tiền</th><th>Coin đã cộng</th><th>Trạng thái</th></tr></thead>
            <tbody><?php foreach ($topups as $row): ?>
                <tr><td><code>HSO <?= h($row['id']) ?></code><br><small><?= h($row['created_at']) ?></small></td><td><?= h(number_format((int)$row['vnd_amount'])) ?> VND</td>
                    <td><?= $row['coins'] === null ? '—' : h(number_format((int)$row['coins'])) ?></td><td><?= h(hso_topup_label($row['status'])) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
<script src="<?= h(url('public/coin-preview.js')) ?>" defer></script>
<?php require __DIR__ . '/app/footer.php'; ?>
