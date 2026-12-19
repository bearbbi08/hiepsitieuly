<?php
require dirname(__DIR__) . '/app/admin_init.php';
require dirname(__DIR__) . '/app/live_game.php';
require dirname(__DIR__) . '/app/player_wallet.php';

$error = '';
if (is_post()) {
    check_csrf();
    try {
        if (input('action') !== 'player_wallet') {
            throw new InvalidArgumentException('Thao tác không hợp lệ.');
        }
        wallet_submit_adjustment();
    } catch (PDOException $e) {
        error_log('[SPARKS wallet] ' . $e->getMessage());
        $error = 'Chưa ghi được lệnh. Kiểm tra kết quả trong Nhật ký lệnh game trước khi thao tác tiếp.';
    } catch (InvalidArgumentException | RuntimeException $e) {
        $error = $e->getMessage();
    }
}

$connection = null;
$connectError = '';
try {
    $connection = live_read('/v1/status');
} catch (InvalidArgumentException | RuntimeException $e) {
    $connectError = $e->getMessage();
}

$pageTitle = 'Vàng & Ngọc';
$pageDescription = 'Cấp hoặc thu hồi số dư theo nhân vật, kể cả khi offline.';
$adminPage = 'player-wallet.php';
$pageStyles = ['public/live-admin.css?v=2'];
$pageScripts = ['public/live-admin.js?v=3'];
require dirname(__DIR__) . '/app/admin_header.php';

if ($error !== '') {
    echo '<div class="alert error" role="alert">' . h($error) . '</div>';
}
live_connection($connection, $connectError);
live_recent();
require dirname(__DIR__) . '/app/player_wallet_panel.php';
require dirname(__DIR__) . '/app/admin_footer.php';
