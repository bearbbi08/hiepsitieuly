<?php
require dirname(__DIR__).'/app/bootstrap.php'; $p=require_player();
// Old forms cannot provide a second path around administrator approval.
if (is_post()) {
    check_csrf();
    http_response_code(403);
    $error='Tài khoản chỉ được kích hoạt sau khi quản trị viên duyệt. Bạn không thể tự kích hoạt bằng Coin.';
}
$approved=(int)$p['status']===0;
$pageTitle='Trạng thái duyệt'; require dirname(__DIR__).'/app/header.php';
?>
<section class="panel"><div class="form-card"><h1>Trạng thái tài khoản</h1><?php if (!empty($error)): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<p>Tài khoản: <strong><?= h($p['user']) ?></strong></p><p>Trạng thái: <span class="tag <?= $approved?'ok':'warn' ?>"><?= $approved?'Đã duyệt — được phép chơi':((int)$p['status']===1?'Chờ quản trị viên duyệt':'Cần quản trị viên kiểm tra') ?></span></p>
<?php if ($approved): ?><p>Quản trị viên đã duyệt tài khoản. Hãy đăng nhập lại game để tạo nhân vật hoặc tiếp tục chơi.</p><a class="btn" href="<?= h(url('pages/profile.php')) ?>">Xem tài khoản</a>
<?php else: ?><p>Đăng ký của bạn đã được ghi nhận. Vui lòng chờ quản trị viên duyệt trước khi tạo nhân vật và vào game.</p><p class="muted">Duyệt tài khoản không trừ Coin. Bạn vẫn có thể đăng nhập website để theo dõi trạng thái.</p><div class="actions"><a class="btn" href="<?= h(url('pages/kichhoat.php')) ?>">Kiểm tra lại trạng thái</a><a class="btn secondary" href="<?= h(url('thong_tin_game.php')) ?>">Liên hệ hỗ trợ</a></div><?php endif; ?>
</div></section>
<?php require dirname(__DIR__).'/app/footer.php'; ?>
