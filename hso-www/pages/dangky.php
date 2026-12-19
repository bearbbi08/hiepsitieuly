<?php
require dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/game_registration.php';
if (player()) redirect();
$error=''; $s=settings();
if (is_post()) {
    check_csrf();
    try {
        if (!$s['registration_open']) throw new InvalidArgumentException('Website tạm dừng đăng ký tài khoản mới.');
        if (!rate_attempt('register')) throw new InvalidArgumentException('Đã thử quá nhiều lần. Vui lòng chờ 15 phút.');
        $username = input('username');
        create_game_account($username, input('password'), input('confirm'), $s);
        $_SESSION['registered_game_username'] = $username;
        redirect('pages/dangnhap.php');
    } catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
}
$pageTitle='Đăng ký'; require dirname(__DIR__).'/app/header.php';
?>
<div class="auth-layout">
<?php site_auth_intro(true);?>
<section class="auth-panel" aria-labelledby="register-title">
<h1 id="register-title">Đăng ký</h1>
<?php if($error):?><div class="alert error auth-error" role="alert" tabindex="-1"><?= h($error) ?></div><?php endif;?>
<?php if(!$s['registration_open']):?><div class="alert info">Website đang tạm dừng đăng ký tài khoản mới.</div>
<?php else:?><div class="auth-note"><?= site_icon('shield') ?><span>Dùng tài khoản này để đăng nhập các game đã kết nối. Nhân vật được tạo riêng trong từng game. SPARKS yêu cầu duyệt trước khi tạo nhân vật.</span></div>
<form class="form-card" method="post" data-account-form data-loading-text="Đang tạo tài khoản…"><?= csrf_field() ?>
<div class="field"><label for="register-username">Tên tài khoản</label><div class="input-wrap"><?= site_icon('user') ?><input id="register-username" name="username" required minlength="4" maxlength="15" pattern="[a-zA-Z0-9]{4,15}" autocomplete="username" autocapitalize="none" spellcheck="false" aria-describedby="username-help" placeholder="Chọn tên tài khoản" value="<?= h(input('username')) ?>"></div><small id="username-help">4–15 chữ hoặc số, không dấu.</small></div>
<div class="field"><label for="register-password">Mật khẩu</label><div class="input-wrap password-wrap"><?= site_icon('lock') ?><input id="register-password" name="password" type="password" required minlength="6" maxlength="15" pattern="[a-zA-Z0-9@.]{6,15}" autocomplete="new-password" aria-describedby="password-help" placeholder="Tạo mật khẩu"><button class="password-toggle" type="button" data-toggle-password="register-password" aria-controls="register-password" aria-label="Hiện mật khẩu" aria-pressed="false" hidden><?= site_icon('eye') ?><?= site_icon('eye-off') ?></button></div><small id="password-help">6–15 ký tự: chữ, số, @ hoặc dấu chấm.</small></div>
<div class="field"><label for="register-confirm">Nhập lại mật khẩu</label><div class="input-wrap password-wrap"><?= site_icon('shield') ?><input id="register-confirm" name="confirm" type="password" required maxlength="15" autocomplete="new-password" placeholder="Nhập lại mật khẩu"><button class="password-toggle" type="button" data-toggle-password="register-confirm" aria-controls="register-confirm" aria-label="Hiện mật khẩu" aria-pressed="false" hidden><?= site_icon('eye') ?><?= site_icon('eye-off') ?></button></div></div>
<button class="auth-submit" type="submit" name="submit"><span data-submit-label>Tạo tài khoản</span><?= site_icon('arrow') ?></button></form>
<?php endif;?>
<p class="auth-switch">Đã có tài khoản? <a href="<?= h(url('pages/dangnhap.php')) ?>">Đăng nhập</a></p>
</section></div>
<?php require dirname(__DIR__).'/app/footer.php';?>
