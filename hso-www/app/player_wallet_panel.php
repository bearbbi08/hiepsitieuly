<?php
[$walletUser, $walletAccount, $walletCharacters, $walletCharacter] = wallet_selection();
$wallet = null;
$walletError = '';
if ($walletAccount && $walletCharacter && $connection && ($connection['wallet_version'] ?? 0) === 1) {
    try {
        $snapshot = live_read('/v1/wallet/' . $walletAccount['id'] . '/' . $walletCharacter['id']);
        $wallet = $snapshot['wallet'];
    } catch (RuntimeException | InvalidArgumentException $e) {
        $walletError = $e->getMessage();
    }
}
?>
<section class="panel" id="player-wallet">
    <h2>Tài khoản và nhân vật</h2>
    <div class="player-wallet-lookup">
        <form method="get" action="<?= h(url('admin/player-wallet.php')) ?>">
            <label class="field"><span>Tên đăng nhập game</span>
                <input type="search" name="wallet_user" required maxlength="80" value="<?= h($walletUser) ?>" placeholder="Nhập đúng tên tài khoản">
            </label>
            <button class="btn secondary" type="submit">Tìm tài khoản</button>
        </form>
        <?php if ($walletAccount && $walletCharacters): ?>
            <form method="get" action="<?= h(url('admin/player-wallet.php')) ?>">
                <input type="hidden" name="wallet_user" value="<?= h($walletAccount['user']) ?>">
                <label class="field"><span>Nhân vật của <?= h($walletAccount['user']) ?></span>
                    <select name="wallet_player" required>
                        <option value="">— Chọn nhân vật —</option>
                        <?php foreach ($walletCharacters as $character): ?>
                            <option value="<?= (int)$character['id'] ?>" <?= $walletCharacter && (int)$walletCharacter['id'] === (int)$character['id'] ? 'selected' : '' ?>>
                                <?= h($character['name']) ?> · Cấp <?= (int)$character['level'] ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button class="btn secondary" type="submit">Xem số dư</button>
            </form>
        <?php elseif ($walletUser !== ''): ?>
            <p class="muted player-wallet-lookup-note"><?= $walletAccount ? 'Tài khoản này chưa có nhân vật.' : 'Không tìm thấy tài khoản với tên này.' ?></p>
        <?php endif; ?>
    </div>

    <?php if (!$connection): ?>
        <p class="alert info">Kết nối game để xem và chỉnh số dư. Xem hướng dẫn trong <code>CAP_NHAT_VANG_NGOC.txt</code>.</p>
    <?php elseif (($connection['wallet_version'] ?? 0) !== 1): ?>
        <p class="alert info"><?= h($connection['wallet_error'] ?? 'Cập nhật WebAdmin JAR mới và khởi động lại game để chỉnh Vàng/Ngọc.') ?></p>
    <?php elseif ($walletError !== ''): ?>
        <p class="alert error" role="alert"><?= h($walletError) ?></p>
    <?php elseif ($wallet): ?>
        <div class="player-wallet-status">
            <strong><?= h($walletCharacter['name']) ?></strong>
            <span class="tag<?= $wallet['online'] ? ' ok' : '' ?>"><?= $wallet['online'] ? 'Online' : 'Offline' ?></span>
        </div>
        <div class="player-currency-balances">
            <div class="player-currency-balance">
                <?= admin_currency_icon('gold', 40) ?>
                <div><small>Vàng</small><strong><?= number_format((float)$wallet['gold'], 0, ',', '.') ?></strong></div>
            </div>
            <div class="player-currency-balance is-gem">
                <?= admin_currency_icon('gem', 40) ?>
                <div><small>Ngọc</small><strong><?= number_format((float)$wallet['gems'], 0, ',', '.') ?></strong></div>
            </div>
        </div>
        <?php if (!$wallet['adjustable']): ?>
            <p class="alert info">Nhân vật đang đổi phiên hoặc điều khiển đệ tử. Chuyển về nhân vật chính rồi tải lại.</p>
        <?php elseif (PHP_INT_SIZE < 8): ?>
            <p class="alert info">Dùng PHP 64 bit để chỉnh số dư tới 20 tỷ.</p>
        <?php else: ?>
            <?php $walletQuery = http_build_query(['wallet_user' => $walletAccount['user'], 'wallet_player' => $walletCharacter['id']]); ?>
            <form method="post" action="<?= h(url('admin/player-wallet.php?' . $walletQuery)) ?>" data-confirm="Xác nhận thay đổi Vàng và Ngọc của nhân vật đã chọn?" data-live-submit>
                <?php live_fields('player_wallet', $connection); ?>
                <input type="hidden" name="wallet_account" value="<?= (int)$walletAccount['id'] ?>">
                <input type="hidden" name="wallet_player" value="<?= (int)$walletCharacter['id'] ?>">
                <label class="field"><span>Thao tác</span>
                    <select name="wallet_mode">
                        <option value="add" <?= input('wallet_mode') === 'add' ? 'selected' : '' ?>>Cấp thêm</option>
                        <option value="take" <?= input('wallet_mode') === 'take' ? 'selected' : '' ?>>Thu hồi</option>
                    </select>
                </label>
                <div class="split">
                    <label class="field"><span class="player-money-inline"><?= admin_currency_icon('gold', 19) ?> Số Vàng</span><input type="number" name="wallet_gold" min="0" max="<?= PLAYER_WALLET_MAX ?>" step="1" value="<?= h(input('wallet_gold') ?: '0') ?>"></label>
                    <label class="field"><span class="player-money-inline"><?= admin_currency_icon('gem', 19) ?> Số Ngọc</span><input type="number" name="wallet_gems" min="0" max="<?= PLAYER_WALLET_MAX ?>" step="1" value="<?= h(input('wallet_gems') ?: '0') ?>"></label>
                </div>
                <p class="muted">Mỗi loại có số dư từ 0 đến 20 tỷ. Số thực cấp hoặc thu hồi được ghi trong Nhật ký lệnh game.</p>
                <?php live_password_field(); ?>
                <button type="submit">Lưu thay đổi Vàng &amp; Ngọc</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>
