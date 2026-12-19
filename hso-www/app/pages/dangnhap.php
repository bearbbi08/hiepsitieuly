<?php
require dirname(__DIR__).'/app/bootstrap.php';
if (player()) redirect();
$error = '';
if (is_post()) {
    check_csrf();
    if (!rate_attempt('game_login')) $error='Đã thử quá nhiều lần. Vui lòng chờ 15 phút.';
    else {
        $name=input('username'); $pass=input('password');
        $account=game_credential($name) && game_credential($pass) ? one('SELECT id,pass,status,`lock` FROM account WHERE user=? LIMIT 1',[$name]) : null;
        if ($account && hash_equals((string)$account['pass'],$pass) && (int)$account['lock']===0) {
            session_regenerate_id(true); $_SESSION['game_id']=(int)$account['id']; $_SESSION['game_auth']=hash('sha256',$pass); reset_rate('game_login');
            flash((int)$account['status']===0?'Đăng nhập thành công.':'Đăng nhập thành công. Tài khoản đang chờ quản trị viên duyệt trước khi tạo nhân vật và chơi game.');
            redirect((int)$account['status']===0?'':'pages/kichhoat.php');
        }
        $error='Thông tin đăng nhập không đúng hoặc tài khoản đang bị khóa.';
    }
}
$pageTitle='Đăng nhập'; require dirname(__DIR__).'/app/header.php';
?>
<div class="auth-layout">
<?php site_auth_intro();?>
<section class="auth-panel" aria-labelledby="login-title">
<h1 id="login-title">Đăng nhập</h1>
<form class="form-card" method="post" data-account-form data-loading-text="Đang đăng nhập…">
<?php if($error):?><div class="alert error auth-error" role="alert" tabindex="-1"><?= h($error) ?></div><?php endif;?><?= csrf_field() ?>
<div class="field"><label for="login-username">Tên tài khoản</label><div class="input-wrap"><?= site_icon('user') ?><input id="login-username" name="username" maxlength="15" required autocomplete="username" autocapitalize="none" spellcheck="false" placeholder="Nhập tên tài khoản" value="<?= h(input('username')) ?>"></div></div>
<div class="field"><label for="login-password">Mật khẩu</label><div class="input-wrap password-wrap"><?= site_icon('lock') ?><input id="login-password" type="password" name="password" maxlength="15" required autocomplete="current-password" placeholder="Nhập mật khẩu"><button class="password-toggle" type="button" data-toggle-password="login-password" aria-controls="login-password" aria-label="Hiện mật khẩu" aria-pressed="false" hidden><?= site_icon('eye') ?><?= site_icon('eye-off') ?></button></div></div>
<button class="auth-submit" type="submit" name="submit"><span data-submit-label>Đăng nhập</span><?= site_icon('arrow') ?></button>
</form><p class="auth-switch">Chưa có tài khoản? <a href="<?= h(url('pages/dangky.php')) ?>">Đăng ký ngay</a></p></section>
</div>
<?php require dirname(__DIR__).'/app/footer.php';?>
