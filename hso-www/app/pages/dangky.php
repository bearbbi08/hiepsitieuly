<?php
require dirname(__DIR__).'/app/bootstrap.php';
require_once dirname(__DIR__).'/app/telegram_queue.php';
if (player()) redirect();
$error=''; $s=settings();
if (is_post()) {
    check_csrf();
    try {
        if (!$s['registration_open']) throw new InvalidArgumentException('Website tạm dừng đăng ký tài khoản mới.');
        if (!rate_attempt('register')) throw new InvalidArgumentException('Đã thử quá nhiều lần. Vui lòng chờ 15 phút.');
        $name=input('username'); $pass=input('password');
        if (!preg_match('/\A[a-zA-Z0-9]{4,15}\z/D',$name)) throw new InvalidArgumentException('Tên tài khoản cần 4–15 chữ hoặc số, không dấu.');
        if (!game_credential($pass,6)) throw new InvalidArgumentException('Mật khẩu cần 6–15 ký tự: chữ, số, @ hoặc dấu chấm.');
        if ($pass!==input('confirm')) throw new InvalidArgumentException('Hai mật khẩu chưa khớp.');
        $lock='hso_register_'.substr(hash('sha256',strtolower($name)),0,40);
        if ((int)query('SELECT GET_LOCK(?,5)',[$lock])->fetchColumn()!==1) throw new InvalidArgumentException('Hệ thống đang bận. Hãy thử lại.');
        try {
            db()->beginTransaction();
            if (one('SELECT id FROM account WHERE user=? LIMIT 1',[$name])) throw new InvalidArgumentException('Tên tài khoản đã tồn tại.');
            query('INSERT INTO account (user,pass,coin,`char`,status,`lock`,ac_admin,admin_web,ip) VALUES (?,?,0,?,1,0,0,0,?)',[$name,$pass,'[]',substr($_SERVER['REMOTE_ADDR']??'',0,64)]);
            $id = (int)db()->lastInsertId();
            audit('game_register', $name, [], 'player:' . $id);
            telegram_queue_account($id, $s);
            db()->commit();
        } finally { if (db()->inTransaction()) db()->rollBack(); query('SELECT RELEASE_LOCK(?)',[$lock]); }
        flash('Đăng ký thành công. Tài khoản đang chờ quản trị viên duyệt. Bạn có thể đăng nhập website để xem trạng thái; sau khi được duyệt mới tạo nhân vật và chơi game.'); redirect('pages/dangnhap.php');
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
<?php else:?><div class="auth-note"><?= site_icon('shield') ?><span>Tài khoản mới cần quản trị viên duyệt trước khi tạo nhân vật và chơi game.</span></div>
<form class="form-card" method="post" data-account-form data-loading-text="Đang tạo tài khoản…"><?= csrf_field() ?>
<div class="field"><label for="register-username">Tên tài khoản</label><div class="input-wrap"><?= site_icon('user') ?><input id="register-username" name="username" required minlength="4" maxlength="15" pattern="[a-zA-Z0-9]{4,15}" autocomplete="username" autocapitalize="none" spellcheck="false" aria-describedby="username-help" placeholder="Chọn tên tài khoản" value="<?= h(input('username')) ?>"></div><small id="username-help">4–15 chữ hoặc số, không dấu.</small></div>
<div class="field"><label for="register-password">Mật khẩu</label><div class="input-wrap password-wrap"><?= site_icon('lock') ?><input id="register-password" name="password" type="password" required minlength="6" maxlength="15" pattern="[a-zA-Z0-9@.]{6,15}" autocomplete="new-password" aria-describedby="password-help" placeholder="Tạo mật khẩu"><button class="password-toggle" type="button" data-toggle-password="register-password" aria-controls="register-password" aria-label="Hiện mật khẩu" aria-pressed="false" hidden><?= site_icon('eye') ?><?= site_icon('eye-off') ?></button></div><small id="password-help">6–15 ký tự: chữ, số, @ hoặc dấu chấm.</small></div>
<div class="field"><label for="register-confirm">Nhập lại mật khẩu</label><div class="input-wrap password-wrap"><?= site_icon('shield') ?><input id="register-confirm" name="confirm" type="password" required maxlength="15" autocomplete="new-password" placeholder="Nhập lại mật khẩu"><button class="password-toggle" type="button" data-toggle-password="register-confirm" aria-controls="register-confirm" aria-label="Hiện mật khẩu" aria-pressed="false" hidden><?= site_icon('eye') ?><?= site_icon('eye-off') ?></button></div></div>
<button class="auth-submit" type="submit" name="submit"><span data-submit-label>Tạo tài khoản</span><?= site_icon('arrow') ?></button></form>
<?php endif;?>
<p class="auth-switch">Đã có tài khoản? <a href="<?= h(url('pages/dangnhap.php')) ?>">Đăng nhập</a></p>
</section></div>
<?php require dirname(__DIR__).'/app/footer.php';?>
