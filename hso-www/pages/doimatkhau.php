<?php
require dirname(__DIR__).'/app/bootstrap.php'; $p=require_player(); $error='';
if (is_post()) {
    check_csrf();
    try {
        if (!rate_attempt('game_password')) throw new InvalidArgumentException('Đã thử quá nhiều lần. Vui lòng chờ 15 phút.');
        $pass=input('newpassword');
        if (!game_credential($pass,6)) throw new InvalidArgumentException('Mật khẩu mới cần 6–15 ký tự: chữ, số, @ hoặc dấu chấm.');
        if ($pass!==input('confirm')) throw new InvalidArgumentException('Hai mật khẩu mới chưa khớp.');
        db()->beginTransaction();
        $old=one('SELECT pass,`lock` FROM account WHERE id=? FOR UPDATE',[$p['id']]);
        if (!$old || (int)$old['lock']!==0 || !game_password_verify(input('password'), (string)$old['pass'])) throw new InvalidArgumentException('Mật khẩu hiện tại không đúng hoặc tài khoản đã bị khóa.');
        $stored=game_password_hash($pass);
        query('UPDATE account SET pass=? WHERE id=?',[$stored,$p['id']]);
        audit('game_password_change',(string)$p['id'],[],'player:'.$p['id']); db()->commit();
        session_regenerate_id(true); $_SESSION['game_auth']=hash('sha256',$stored); reset_rate('game_password'); flash('Đã đổi mật khẩu chung. Dùng mật khẩu mới ở lần đăng nhập tiếp theo.'); redirect('pages/profile.php');
    } catch (InvalidArgumentException $e) { if (db()->inTransaction()) db()->rollBack(); $error=$e->getMessage(); }
}
$pageTitle='Đổi mật khẩu'; require dirname(__DIR__).'/app/header.php';
?>
<section class="panel"><form class="form-card" method="post"><h1>Đổi Mật Khẩu</h1><?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?><?= csrf_field() ?><label class="field"><span>Mật khẩu hiện tại</span><input type="password" name="password" required maxlength="15" autocomplete="current-password"></label><label class="field"><span>Mật khẩu mới</span><input type="password" name="newpassword" required minlength="6" maxlength="15" pattern="[a-zA-Z0-9@.]{6,15}" autocomplete="new-password"><small>6–15 ký tự: chữ, số, @ hoặc dấu chấm.</small></label><label class="field"><span>Nhập lại mật khẩu mới</span><input type="password" name="confirm" required maxlength="15" autocomplete="new-password"></label><button type="submit" name="submit">Lưu mật khẩu mới</button></form></section>
<?php require dirname(__DIR__).'/app/footer.php'; ?>
