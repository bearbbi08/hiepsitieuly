<?php
require dirname(__DIR__).'/app/admin_init.php';
if (is_post()) { check_csrf(); audit('admin_logout'); unset($_SESSION['admin_id'],$_SESSION['admin_version'],$_SESSION['admin_start'],$_SESSION['admin_touch']); session_regenerate_id(true); flash('Đã đăng xuất admin.'); redirect('admin/login.php'); }
$pageTitle='Đăng xuất'; require dirname(__DIR__).'/app/admin_header.php';
?>
<section class="panel"><h2>Đăng xuất trang quản trị</h2><p>Phiên đăng nhập người chơi, nếu có, vẫn được giữ.</p><form method="post"><?= csrf_field() ?><button type="submit">Đăng xuất admin</button> <a class="btn secondary" href="<?= h(url('admin/')) ?>">Quay lại</a></form></section>
<?php require dirname(__DIR__).'/app/admin_footer.php'; ?>
