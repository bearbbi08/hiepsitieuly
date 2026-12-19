<?php
require dirname(__DIR__) . '/app/admin_init.php'; require dirname(__DIR__) . '/app/live_game.php';
$error=''; $connection=null; $connectError='';
if (is_post()) { check_csrf(); try {
    if (input('action')!=='memory_gc') throw new InvalidArgumentException('Thao tác không hợp lệ.');
    $message=live_submit('memory_gc',[],'jvm_memory'); flash($message,strpos($message,'chưa rõ')!==false?'warn':'success'); redirect('admin/memory.php');
} catch (InvalidArgumentException | RuntimeException $e) { $error=$e->getMessage(); } }
try { $connection=live_read('/v1/status'); } catch (Throwable $e) { $connectError=$e->getMessage(); }
$memory=$connection['memory']??null;
$pageTitle='Dọn dẹp bộ nhớ'; $pageDescription='Theo dõi heap của game Java và yêu cầu JVM thu gom rác.'; $adminPage='memory.php'; $pageStyles=['public/live-admin.css?v=1']; $pageScripts=['public/live-admin.js?v=1']; require dirname(__DIR__) . '/app/admin_header.php';
if ($error) echo '<div class="alert error" role="alert">'.h($error).'</div>'; live_connection($connection,$connectError); live_recent(); ?>
<?php if ($memory): ?><div class="stats"><div class="stat"><small>RAM HEAP ĐANG DÙNG</small><strong><?= h(live_money((int)$memory['used'])) ?></strong><small>Đối tượng đang chiếm bộ nhớ</small></div><div class="stat"><small>HEAP ĐÃ CẤP CHO JVM</small><strong><?= h(live_money((int)$memory['committed'])) ?></strong><small>Bộ nhớ Java hiện giữ</small></div><div class="stat"><small>HEAP TỐI ĐA</small><strong><?= h(live_money((int)$memory['max'])) ?></strong><small>Theo cấu hình -Xmx / mặc định JVM</small></div></div>
<section class="panel"><h2>Bộ nhớ server game</h2><label class="live-memory-label" for="heap-usage">Đang dùng <?= number_format(100*$memory['used']/max(1,$memory['max']),1) ?>% heap tối đa</label><progress id="heap-usage" max="<?= (int)$memory['max'] ?>" value="<?= (int)$memory['used'] ?>"></progress><dl class="kv"><dt>Game đã chạy</dt><dd><?= number_format($memory['uptime_ms']/60000,1) ?> phút</dd><dt>Luồng Java</dt><dd><?= (int)$memory['threads'] ?></dd><dt>Người chơi online</dt><dd><?= (int)$connection['online'] ?></dd></dl>
<p>Nút bên dưới gọi <code>System.gc()</code> trong chính tiến trình game. Java tự quyết định thời điểm và lượng RAM thu hồi; số RAM của tiến trình trong Task Manager có thể giữ nguyên.</p><p class="muted">Không xóa database, hành trang, log hoặc dữ liệu người chơi. Giãn cách ít nhất 60 giây giữa hai yêu cầu để hạn chế gián đoạn game.</p>
<form method="post" data-confirm="Yêu cầu JVM thu gom rác? Game có thể tạm dừng ngắn khi Java xử lý." data-live-submit><?php live_fields('memory_gc',$connection); live_password_field(); ?><button <?= $memory['gc_wait_seconds']>0?'disabled':'' ?>>Yêu cầu dọn bộ nhớ</button><?php if ($memory['gc_wait_seconds']>0): ?><p class="muted">Chờ <?= (int)$memory['gc_wait_seconds'] ?> giây rồi làm mới trang để yêu cầu tiếp.</p><?php endif; ?></form></section><?php endif; require dirname(__DIR__) . '/app/admin_footer.php'; ?>
