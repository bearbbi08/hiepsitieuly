<?php
require dirname(__DIR__).'/app/bootstrap.php';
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
            audit('game_register',$name,[],'player:'.db()->lastInsertId()); db()->commit();
        } finally { if (db()->inTransaction()) db()->rollBack(); query('SELECT RELEASE_LOCK(?)',[$lock]); }
        flash('Đăng ký thành công. Tài khoản đang chờ quản trị viên duyệt. Bạn có thể đăng nhập website để xem trạng thái; sau khi được duyệt mới tạo nhân vật và chơi game.'); redirect('pages/dangnhap.php');
    } catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
}
$pageTitle='Đăng ký'; require dirname(__DIR__).'/app/header.php';
?>
<section class="panel"><div class="form-card"><h1>Đăng Ký</h1><?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?><?php if (!$s['registration_open']): ?><div class="alert info">Website đang tạm dừng đăng ký tài khoản mới.</div><?php else: ?><p class="muted">Tài khoản mới cần quản trị viên duyệt trước khi tạo nhân vật và chơi game.</p><form method="post"><?= csrf_field() ?><label class="field"><span>Tên tài khoản</span><input name="username" required minlength="4" maxlength="15" pattern="[a-zA-Z0-9]{4,15}" autocomplete="username" value="<?= h(input('username')) ?>"><small>4–15 chữ hoặc số, không dấu.</small></label><label class="field"><span>Mật khẩu</span><input name="password" type="password" required minlength="6" maxlength="15" pattern="[a-zA-Z0-9@.]{6,15}" autocomplete="new-password"><small>6–15 ký tự: chữ, số, @ hoặc dấu chấm.</small></label><label class="field"><span>Nhập lại mật khẩu</span><input name="confirm" type="password" required maxlength="15" autocomplete="new-password"></label><button type="submit" name="submit">Tạo tài khoản</button></form><?php endif; ?><p class="muted">Đã có tài khoản? <a href="<?= h(url('pages/dangnhap.php')) ?>">Đăng nhập</a></p></div></section>
<?php require dirname(__DIR__).'/app/footer.php'; ?>
