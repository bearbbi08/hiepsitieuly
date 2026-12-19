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
<section class="panel"><form class="form-card" method="post"><h1>Đăng Nhập</h1><?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?><?= csrf_field() ?><label class="field"><span>Tên tài khoản</span><input name="username" maxlength="15" required autocomplete="username" value="<?= h(input('username')) ?>"></label><label class="field"><span>Mật khẩu</span><input type="password" name="password" maxlength="15" required autocomplete="current-password"></label><button type="submit" name="submit">Đăng nhập</button><p class="muted">Chưa có tài khoản? <a href="<?= h(url('pages/dangky.php')) ?>">Đăng ký</a></p></form></section>
<?php require dirname(__DIR__).'/app/footer.php'; ?>
