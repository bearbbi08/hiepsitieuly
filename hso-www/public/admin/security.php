<?php
require dirname(__DIR__).'/app/admin_init.php'; $error='';
if (is_post()) {
    check_csrf();
    try {
        if (!rate_attempt('admin_reauth')) throw new InvalidArgumentException('Đã thử quá nhiều lần. Vui lòng chờ 15 phút.');
        $pass=input('newpassword');
        if (strlen($pass)<12 || strlen($pass)>72) throw new InvalidArgumentException('Mật khẩu admin cần dài 12–72 byte.');
        if ($pass!==input('confirm')) throw new InvalidArgumentException('Hai mật khẩu mới chưa khớp.');
        db()->beginTransaction();
        $a=one('SELECT password_hash,session_version FROM web_admins WHERE id=? FOR UPDATE',[$currentAdmin['id']]);
        if (!$a || !password_verify(input('password'),$a['password_hash'])) throw new InvalidArgumentException('Mật khẩu admin hiện tại không đúng.');
        query('UPDATE web_admins SET password_hash=?,session_version=session_version+1 WHERE id=?',[password_hash($pass,PASSWORD_DEFAULT),$currentAdmin['id']]); audit('admin_password_change'); db()->commit();
        $_SESSION['admin_version']=(int)$a['session_version']+1; session_regenerate_id(true); $_SESSION['csrf']=bin2hex(random_bytes(32)); reset_rate('admin_reauth');
        flash('Đã đổi mật khẩu admin và hết hạn các phiên admin khác.'); redirect('admin/security.php');
    } catch (InvalidArgumentException $e) { if (db()->inTransaction()) db()->rollBack(); $error=$e->getMessage(); }
}
$pageTitle='Mật khẩu admin'; $pageDescription='Đổi mật khẩu và kết thúc các phiên quản trị khác.'; $adminPage='security.php'; require dirname(__DIR__).'/app/admin_header.php';
?>
<section class="panel"><form class="form-card" method="post"><?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?><?= csrf_field() ?><label class="field"><span>Mật khẩu admin hiện tại</span><input type="password" name="password" required maxlength="72" autocomplete="current-password"></label><label class="field"><span>Mật khẩu admin mới</span><input type="password" name="newpassword" required minlength="12" maxlength="72" autocomplete="new-password"><small>Ít nhất 12 ký tự; tối đa 72 byte.</small></label><label class="field"><span>Nhập lại mật khẩu mới</span><input type="password" name="confirm" required maxlength="72" autocomplete="new-password"></label><button type="submit">Đổi mật khẩu admin</button></form></section>
<?php require dirname(__DIR__).'/app/admin_footer.php'; ?>
