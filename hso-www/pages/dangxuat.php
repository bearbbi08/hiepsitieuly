<?php
require dirname(__DIR__).'/app/bootstrap.php';
if (is_post()) { check_csrf(); unset($_SESSION['game_id']); session_regenerate_id(true); flash('Đã đăng xuất tài khoản game.'); redirect(); }
$pageTitle='Đăng xuất'; require dirname(__DIR__).'/app/header.php';
?>
<section class="panel"><h1>Đăng xuất tài khoản game</h1><form method="post"><?= csrf_field() ?><button type="submit">Đăng xuất</button> <a class="btn secondary" href="<?= h(url()) ?>">Quay lại</a></form></section>
<?php require dirname(__DIR__).'/app/footer.php'; ?>
