<?php require __DIR__.'/app/bootstrap.php'; require_player(); $pageTitle='Nạp Thẻ'; require __DIR__.'/app/header.php'; ?>
<section class="panel"><h1>Nạp Thẻ</h1><div class="alert info">Nạp thẻ tự động chưa được kết nối nhà cung cấp. Vui lòng liên hệ admin; không gửi mã thẻ lên website.</div><a class="btn" href="<?= h(settings()['zalo_url'] ?: url('thong_tin_game.php')) ?>">Liên hệ admin</a> <a class="btn secondary" href="<?= h(url('napatm.php')) ?>">Thông tin nạp ATM</a></section>
<?php require __DIR__.'/app/footer.php'; ?>
