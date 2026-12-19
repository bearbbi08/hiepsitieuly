<?php
require __DIR__.'/app/bootstrap.php';
$pageTitle = 'Trang chủ'; $s = settings();
$posts = query('SELECT id,title,content,pinned,created_at FROM web_posts WHERE published=1 ORDER BY pinned DESC,id DESC LIMIT 30')->fetchAll();
$codes = [];
if ($s['public_codes']) {
    $ids = array_slice(array_map('intval', $s['public_codes']),0,100);
    $codes = query('SELECT giftname FROM giftcode WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).') AND `limit` > 0 AND giftfor=\'0\' ORDER BY id DESC', $ids)->fetchAll();
}
require __DIR__.'/app/header.php';
?>
<div class="quick-actions"><a class="btn" href="<?= h(url('napthe.php')) ?>">Nạp Thẻ</a><a class="btn" href="<?= h(url('napatm.php')) ?>">Nạp ATM</a><a class="btn" href="<?= h($s['zalo_url'] ?: url('thong_tin_game.php')) ?>">Group Zalo</a></div>
<section class="panel"><h1 class="panel-title">Bảng Thông Tin</h1>
<details class="announcement"><summary><img src="<?= h(url('public/images/logo/avatar.png')) ?>" width="42" height="42" alt=""><span>Giftcode<small>Quà tặng từ ban quản trị</small></span></summary><div class="announcement-body">
<?php if (!$codes): ?><p>Chưa có giftcode công khai. Hãy theo dõi thông báo mới từ admin.</p><?php else: ?><p>Nhập mã tại NPC đổi giftcode trong game.</p><div class="actions"><?php foreach ($codes as $code): ?><code><?= h($code['giftname']) ?></code><?php endforeach; ?></div><?php endif; ?>
</div></details>
<?php foreach ($posts as $post): ?><details class="announcement"><summary><img src="<?= h(url('public/images/logo/obito.png')) ?>" width="42" height="42" alt=""><span><?= h($post['title']) ?> <?php if ($post['pinned']): ?><span class="new-badge">GHIM</span><?php endif; ?><small>Đăng bởi Admin · <?= h(date('d/m/Y',strtotime($post['created_at']))) ?></small></span></summary><div class="announcement-body"><p><?= h($post['content']) ?></p></div></details><?php endforeach; ?>
</section><section class="panel"><h2>Download Game</h2><p class="muted">Chọn phiên bản phù hợp với thiết bị của bạn.</p><div class="actions">
<?php $hasDownload=false; foreach (['android'=>'Android','java'=>'Java / J2ME','pc'=>'Windows PC','ios'=>'iOS'] as $key=>$name): if (!$s[$key.'_url']) continue; $hasDownload=true; ?><a class="btn" href="<?= h($s[$key.'_url']) ?>" rel="noopener"><?= h($name) ?></a><?php endforeach; ?>
<?php if (!$hasDownload): ?><p>Link tải đang được cập nhật. Liên hệ admin để nhận bản game.</p><?php endif; ?></div></section>
<?php require __DIR__.'/app/footer.php'; ?>
