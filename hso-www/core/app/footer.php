</main>
<footer class="game-footer">
    <div class="footer-brand"><img src="<?= h(url('logo.png?v=2')) ?>" width="184" height="85" alt="Hiệp Sĩ Tiểu Ly" loading="lazy" decoding="async"><p>© <?= date('Y') ?> · Được vận hành bởi<br><strong><?= h(settings()['operator']) ?></strong></p></div>
    <nav class="footer-links" aria-label="Liên kết cuối trang"><a href="<?= h(url('thong_tin_game.php')) ?>"><?= site_icon('help') ?> Hỗ trợ</a><a href="<?= h(url('admin/')) ?>"><?= site_icon('shield') ?> Quản trị</a><button class="motion-control" type="button" data-public-motion aria-pressed="false" hidden><?= site_icon('motion') ?><span>Hiệu ứng: Bật</span></button></nav>
</footer>
</div><div class="site-toast" role="status" aria-live="polite" data-site-toast></div></body></html>
