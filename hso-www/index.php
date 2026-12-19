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
<section class="home-hero" aria-labelledby="home-title">
    <div class="hero-copy">
        <div class="hero-title">
            <h1 id="home-title"><?= h($s['server_name']) ?></h1>
            <span class="hero-rule" aria-hidden="true"><?= site_icon('spark') ?></span>
        </div>
        <p class="hero-welcome"><?= h($s['welcome']) ?></p>
        <div class="hero-actions">
            <a class="btn primary-action" href="#tai-game"><?= site_icon('download') ?> Tải game ngay <?= site_icon('arrow') ?></a>
            <a class="text-action" href="<?= h(url($sitePlayer?'pages/profile.php':'pages/dangky.php')) ?>"><?= $sitePlayer?'Quản lý tài khoản':'Tạo tài khoản' ?> <?= site_icon('arrow') ?></a>
        </div>
        <a class="hero-support" href="<?= h(url('thong_tin_game.php')) ?>"><?= site_icon('help') ?> Hướng dẫn & hỗ trợ người chơi</a>
    </div>
    <div class="hero-visual" data-motion-scene data-tilt-art>
        <div class="hero-art">
            <span class="hero-rim" aria-hidden="true"></span>
            <div class="hero-plate">
                <img src="<?= h(url('public/images/bg/banner/4.png')) ?>" width="1366" height="768" alt="Ảnh giới thiệu Thời Đại Hiệp Sĩ" decoding="async" fetchpriority="high">
            </div>
            <span class="art-corner art-corner-a" aria-hidden="true"></span>
            <span class="art-corner art-corner-b" aria-hidden="true"></span>
            <span class="art-embers" aria-hidden="true"><i></i><i></i><i></i></span>
        </div>
    </div>
</section>
<div class="service-rail" aria-label="Tiện ích người chơi" data-reveal>
    <a href="<?= h(url('napthe.php')) ?>"><span class="service-icon"><?= site_icon('card') ?></span><span><strong>Nạp Thẻ</strong><small>Truy cập trang nạp thẻ</small></span><?= site_icon('arrow') ?></a>
    <a href="<?= h(url('napatm.php')) ?>"><span class="service-icon"><?= site_icon('bank') ?></span><span><strong>Nạp ATM</strong><small>Thông tin chuyển khoản</small></span><?= site_icon('arrow') ?></a>
    <a href="<?= h($s['zalo_url']?:url('thong_tin_game.php')) ?>" rel="noopener"><span class="service-icon"><?= site_icon('users') ?></span><span><strong>Group Telegram</strong><small>Hỗ trợ & cộng đồng</small></span><?= site_icon('arrow') ?></a>
</div>
<section class="download-section" id="tai-game" aria-labelledby="download-title" tabindex="-1" data-reveal>
    <div class="section-heading">
        <div><h2 id="download-title">Tải game</h2><p class="muted">Chọn phiên bản phù hợp với thiết bị của bạn.</p></div>
        <span class="download-hint" data-platform-hint hidden><?= site_icon('download') ?><span></span></span>
    </div>
    <div class="download-grid">
    <?php $hasDownload=false;foreach(site_platforms() as $platformKey=>$platform):if(!$s[$platformKey.'_url'])continue;$hasDownload=true;?>
        <article class="download-card" data-platform="<?= h($platformKey) ?>"><div class="download-card-top"><img src="<?= h(url('public/images/logo/'.$platform['image'])) ?>" width="143" height="49" alt="" loading="lazy" decoding="async"><span class="file-tag"><?= h($platform['file']) ?></span></div><h3><?= h($platform['name']) ?></h3><p><?= h($platform['description']) ?></p><a class="btn secondary" href="<?= h($s[$platformKey.'_url']) ?>" rel="noopener" data-game-download><?= site_icon('download') ?> Tải bản <?= h($platform['name']) ?> <?= site_icon('arrow') ?></a><span class="platform-match" hidden>Phù hợp thiết bị của bạn</span></article>
    <?php endforeach;if(!$hasDownload):?><div class="download-empty"><?= site_icon('download') ?><h3>Link tải đang được cập nhật</h3><p>Liên hệ admin để nhận bản game phù hợp với thiết bị của bạn.</p><a class="btn secondary" href="<?= h(url('thong_tin_game.php')) ?>">Liên hệ hỗ trợ <?= site_icon('arrow') ?></a></div><?php endif;?>
    </div>
</section>
<section class="community-section" aria-labelledby="info-title" data-reveal>
    <div class="section-heading"><div><span class="eyebrow">CẬP NHẬT TỪ MÁY CHỦ</span><h2 id="info-title">Bảng Thông Tin</h2></div><a class="text-action" href="<?= h(url('thong_tin_game.php')) ?>">Cần trợ giúp? <?= site_icon('arrow') ?></a></div>
    <div class="community-grid"><section class="gift-panel" aria-labelledby="gift-title"><span class="gift-illustration" aria-hidden="true"><?= site_icon('gift') ?><i></i><i></i></span><span class="eyebrow">QUÀ TẶNG TỪ BAN QUẢN TRỊ</span><h3 id="gift-title">Giftcode dành cho bạn</h3>
    <?php if(!$codes):?><p>Chưa có giftcode công khai. Hãy theo dõi thông báo mới từ admin.</p><?php else:?><p>Nhập mã tại NPC đổi giftcode trong game.</p><div class="gift-code-list"><?php foreach($codes as $code):?><div class="gift-code"><code><?= h($code['giftname']) ?></code><button type="button" class="copy-code" data-copy-code="<?= h($code['giftname']) ?>" aria-label="<?= h('Sao chép mã '.$code['giftname']) ?>"><?= site_icon('copy') ?><span>Sao chép</span></button></div><?php endforeach;?></div><?php endif;?></section>
    <div class="news-panel"><div class="news-heading"><span class="service-icon"><?= site_icon('news') ?></span><h3>Thông báo mới</h3></div>
    <?php foreach($posts as $post):?><details class="announcement"><summary><span class="post-icon"><?= site_icon($post['pinned']?'spark':'news') ?></span><span class="post-title"><?= h($post['title']) ?><?php if($post['pinned']):?><span class="new-badge">GHIM</span><?php endif;?><small>Đăng bởi Admin · <?= h(date('d/m/Y',strtotime($post['created_at']))) ?></small></span><?= site_icon('chevron') ?></summary><div class="announcement-body"><p><?= h($post['content']) ?></p></div></details><?php endforeach;if(!$posts):?><div class="news-empty"><?= site_icon('news') ?><p>Chưa có thông báo mới.</p><small>Các tin từ ban quản trị sẽ xuất hiện tại đây.</small></div><?php endif;?>
    </div></div>
</section>
<?php require __DIR__.'/app/footer.php';?>
