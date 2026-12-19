<!doctype html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Đang bảo trì · <?= h($s['title']) ?></title><link rel="stylesheet" href="<?= h(url('public/site.css')) ?>"></head><body><main class="panel maintenance-card">
<div class="brand"><img src="<?= h(url('logo.png?v=2')) ?>" width="184" height="85" alt="Hiệp Sĩ Tiểu Ly"></div>
<h1>Website đang bảo trì</h1><p class="preserve"><?= h($s['maintenance_message']) ?></p>
<?php if ($s['maintenance_until'] !== ''): ?><p><span class="tag warn">Dự kiến mở lại: <?= h(str_replace('T',' ', $s['maintenance_until'])) ?> (giờ Việt Nam)</span></p><?php endif; ?>
<p class="muted">Thời gian mở lại là dự kiến. Trang sẽ mở khi admin tắt bảo trì.</p>
<?php if ($s['zalo_url']): ?><a class="btn" href="<?= h($s['zalo_url']) ?>">Liên hệ Group Zalo</a><?php endif; ?>
<div class="hr"></div><a href="<?= h(url('admin/login.php')) ?>">Đăng nhập quản trị</a></main></body></html>
