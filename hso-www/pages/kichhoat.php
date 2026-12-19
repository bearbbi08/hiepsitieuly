<?php
require dirname(__DIR__).'/app/bootstrap.php'; $p=require_player();
// Account approval is handled by Telegram or the admin page.
if (is_post()) {
    check_csrf();
    http_response_code(403);
    $error='Hãy kích hoạt qua bot Telegram của game hoặc liên hệ quản trị viên.';
}
$approved=(int)$p['status']===0;
$pageTitle='Trạng thái duyệt'; require dirname(__DIR__).'/app/header.php';
?>
<section class="panel"><div class="form-card"><h1>Trạng thái tài khoản</h1><?php if (!empty($error)): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<p>Tài khoản: <strong><?= h($p['user']) ?></strong></p><p>Trạng thái: <span class="tag <?= $approved?'ok':'warn' ?>"><?= $approved?'Đã duyệt — được phép chơi':((int)$p['status']===1?'Chờ kích hoạt':'Cần quản trị viên kiểm tra') ?></span></p>
<?php if ($approved): ?><p>Hãy đăng nhập lại game để tạo nhân vật hoặc tiếp tục chơi.</p><a class="btn" href="<?= h(url('pages/profile.php')) ?>">Xem tài khoản</a>
<?php else: ?>
    <?php if ((int)$p['status'] === 1): ?>
        <?php site_telegram_activation($p['user']); ?>
    <?php else: ?>
        <p>Liên hệ quản trị viên để kiểm tra tài khoản.</p>
    <?php endif; ?>
    <div class="actions"><a class="btn" href="<?= h(url('pages/kichhoat.php')) ?>">Kiểm tra lại trạng thái</a><a class="btn secondary" href="<?= h(url('thong_tin_game.php')) ?>">Liên hệ hỗ trợ</a></div>
<?php endif; ?>
</div></section>
<?php require dirname(__DIR__).'/app/footer.php'; ?>
