<?php
define('SPARKS_ADMIN',true); require dirname(__DIR__).'/app/bootstrap.php';
if (admin()) redirect('admin/');
$error='';
if (is_post()) {
    check_csrf();
    if (!rate_attempt('admin_login')) $error='Đã thử quá nhiều lần. Vui lòng chờ 15 phút.';
    else {
        $a=one('SELECT id,password_hash,session_version FROM web_admins WHERE username=? LIMIT 1',[input('username')]);
        // Vẫn chạy bcrypt khi tên đăng nhập không tồn tại.
        if (!$a) password_hash('', PASSWORD_BCRYPT, ['cost' => 12]);
        $valid = $a && password_verify(input('password'), $a['password_hash']);
        if ($valid) {
            session_regenerate_id(true); $_SESSION['admin_id']=(int)$a['id']; $_SESSION['admin_version']=(int)$a['session_version']; $_SESSION['admin_start']=time(); $_SESSION['admin_touch']=time(); $_SESSION['csrf']=bin2hex(random_bytes(32));
            reset_rate('admin_login'); audit('admin_login'); redirect('admin/');
        }
        audit('admin_login_failed','',[],'anonymous'); $error='Tên admin hoặc mật khẩu không đúng.';
    }
}
?>
<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Đăng nhập quản trị · SPARKS</title><link rel="stylesheet" href="<?= h(url('public/site.css')) ?>"></head><body class="admin-body"><main class="admin-login"><section class="panel"><div class="brand"><img src="<?= h(url('logo.png?v=2')) ?>" width="184" height="85" alt="Hiệp Sĩ Tiểu Ly"></div><h1>Đăng nhập quản trị</h1><p class="muted">Dùng tài khoản và mật khẩu quản trị hiện có.</p><?php messages(); ?><?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?><form method="post"><?= csrf_field() ?><label class="field"><span>Tên admin</span><input name="username" required maxlength="50" autocomplete="username" value="<?= h(input('username')) ?>"></label><label class="field"><span>Mật khẩu</span><input type="password" name="password" required maxlength="72" autocomplete="current-password"></label><button class="w-full" type="submit">Vào trang quản trị</button></form><p class="muted"><a href="<?= h(url()) ?>">← Quay về website</a></p></section></main></body></html>
