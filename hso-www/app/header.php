<?php
require_once __DIR__.'/public_ui.php';
$siteSettings=settings();$sitePlayer=player();
$sitePath=(string)($_SERVER['SCRIPT_NAME']??'');
$siteHome=basename($sitePath)==='index.php'||rtrim($sitePath,'/')==='';
?>
<!doctype html>
<html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h(($pageTitle??'Trang chủ').' · '.$siteSettings['title']) ?></title>
<meta name="description" content="<?= h($siteSettings['server_name']) ?> — Trang chủ, tải game và quản lý tài khoản SPARKS.">
<meta name="theme-color" content="#131612">
<link rel="icon" href="<?= h(url('public/images/logo/obito.png')) ?>">
<link rel="stylesheet" href="<?= h(url('public/site.css')) ?>">
<link rel="stylesheet" href="<?= h(url('public/player-site.css?v=2')) ?>">
<script defer src="<?= h(url('public/site.js')) ?>"></script>
<script defer src="<?= h(url('public/player-site.js?v=2')) ?>"></script></head>
<body class="public-site"><a class="site-skip" href="#site-content">Đi tới nội dung</a>
<div class="site-shell">
<header class="public-header">
    <a class="brand" href="<?= h(url()) ?>" aria-label="<?= h($siteSettings['server_name'].' · Trang chủ') ?>"><img src="<?= h(url('logo.png?v=2')) ?>" width="184" height="85" alt="Hiệp Sĩ Tiểu Ly" decoding="async"><span class="server-name"><?= h($siteSettings['server_name']) ?></span></a>
    <nav class="game-nav" aria-label="Điều hướng chính">
        <a href="<?= h(url()) ?>" <?= $siteHome?'aria-current="page"':'' ?>><?= site_icon('home') ?><span>Trang chủ</span></a>
        <a href="<?= h(url('#tai-game')) ?>"><?= site_icon('download') ?><span>Tải game</span></a>
        <a href="<?= h(url('bxh.php')) ?>" <?= basename($sitePath)==='bxh.php'?'aria-current="page"':'' ?>><?= site_icon('trophy') ?><span>Top Server</span></a>
        <a href="<?= h($siteSettings['zalo_url']?:url('thong_tin_game.php')) ?>" rel="noopener"><?= site_icon('users') ?><span>Group Zalo</span></a>
    </nav>
    <div class="header-actions">
    <?php if($sitePlayer):?><a class="btn secondary small" href="<?= h(url('pages/profile.php')) ?>"><?= site_icon('user') ?><span>Tài khoản</span></a>
    <?php else:?><a class="btn secondary small" href="<?= h(url('pages/dangnhap.php')) ?>" <?= basename($sitePath)==='dangnhap.php'?'aria-current="page"':'' ?>>Đăng nhập</a><a class="btn small" href="<?= h(url('pages/dangky.php')) ?>" <?= basename($sitePath)==='dangky.php'?'aria-current="page"':'' ?>>Đăng ký <?= site_icon('arrow') ?></a><?php endif;?>
    </div>
</header>
<?php if($sitePlayer):?>
<section class="account-bar" aria-label="Tài khoản đang đăng nhập">
    <div class="account-identity"><span class="account-avatar" aria-hidden="true"><?= site_icon('user') ?></span><div><small>Chào mừng trở lại</small><strong><?= h($sitePlayer['user']) ?></strong></div><span class="account-balance"><?= site_icon('coin') ?> <?= number_format((int)$sitePlayer['coin']) ?> Coin</span></div>
    <div class="actions"><a class="btn small secondary" href="<?= h(url('napatm.php')) ?>"><?= site_icon('coin') ?> Ví Coin</a><a class="btn small secondary" href="<?= h(url('pages/profile.php')) ?>">Tài khoản</a><a class="btn small secondary" href="<?= h(url('pages/doimatkhau.php')) ?>"><?= site_icon('lock') ?> Đổi mật khẩu</a><a class="btn small secondary" href="<?= h(url('pages/kichhoat.php')) ?>"><?= site_icon('shield') ?> Trạng thái duyệt</a><a class="account-logout" href="<?= h(url('pages/dangxuat.php')) ?>"><?= site_icon('logout') ?> Đăng xuất</a></div>
</section>
<?php endif;?>
<?php if($siteSettings['maintenance_enabled']&&admin()):?><div class="alert info">Bạn đang xem website bằng quyền admin. Người chơi đang thấy trang bảo trì. <a href="<?= h(url('admin/maintenance.php')) ?>">Quản lý bảo trì</a></div><?php endif;?>
<?php messages();?><main id="site-content" tabindex="-1">
