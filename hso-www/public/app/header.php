<?php $s = settings(); $p = player(); ?>
<!doctype html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h(($pageTitle ?? 'Trang chủ') . ' · ' . $s['title']) ?></title>
<meta name="description" content="<?= h($s['server_name']) ?> — Trang chủ, tải game và quản lý tài khoản SPARKS.">
<link rel="icon" href="<?= h(url('public/images/logo/obito.png')) ?>">
<link rel="stylesheet" href="<?= h(url('public/site.css')) ?>"><script defer src="<?= h(url('public/site.js')) ?>"></script></head>
<body><div class="site-shell"><header class="game-header">
<a class="brand" href="<?= h(url()) ?>"><img src="<?= h(url('logo.png')) ?>" width="184" height="85" alt="Thời Đại Hiệp Sĩ"></a>
<div class="server-name"><?= h($s['server_name']) ?></div>
<nav class="game-nav" aria-label="Điều hướng chính"><a href="<?= h(url()) ?>">⌂ Trang chủ</a><a href="<?= h(url('bxh.php')) ?>">Top Server</a><a href="<?= h($s['zalo_url'] ?: url('thong_tin_game.php')) ?>" rel="noopener">Group Zalo</a></nav>
<div class="download-icons">
<?php foreach (['android'=>['android.png','Android'],'java'=>['jar.png','Java'],'pc'=>['PC.png','PC'],'ios'=>['ip.png','iOS']] as $key=>$item): if ($s[$key.'_url'] !== ''): ?>
<a href="<?= h($s[$key.'_url']) ?>" rel="noopener"><img src="<?= h(url('public/images/logo/'.$item[0])) ?>" alt="" width="45" height="45"> <?= h($item[1]) ?></a>
<?php endif; endforeach; ?>
</div><p class="welcome"><?= h($s['welcome']) ?></p></header>
<div class="account-bar">
<?php if ($p): ?><p>Chào, <strong><?= h($p['user']) ?></strong> · <strong><?= number_format((int)$p['coin']) ?> Coin</strong></p>
<div class="actions center"><a class="btn small light" href="<?= h(url('pages/profile.php')) ?>">Tài khoản</a><a class="btn small light" href="<?= h(url('pages/doimatkhau.php')) ?>">Đổi mật khẩu</a><a class="btn small light" href="<?= h(url('pages/kichhoat.php')) ?>">Trạng thái duyệt</a><a class="btn small secondary" href="<?= h(url('pages/dangxuat.php')) ?>">Đăng xuất</a></div>
<?php else: ?><div class="actions center"><a class="btn small light" href="<?= h(url('pages/dangnhap.php')) ?>">Đăng nhập</a><a class="btn small light" href="<?= h(url('pages/dangky.php')) ?>">Đăng ký</a></div><?php endif; ?>
</div>
<?php if ($s['maintenance_enabled'] && admin()): ?><div class="alert info">Bạn đang xem website bằng quyền admin. Người chơi đang thấy trang bảo trì. <a href="<?= h(url('admin/maintenance.php')) ?>">Quản lý bảo trì</a></div><?php endif; ?>
<?php messages(); ?><main>
