<?php
require dirname(__DIR__).'/app/bootstrap.php'; $p=require_player(); $characters=[];
$names=json_decode($p['char']??'[]',true);
if (is_array($names) && $names) {
    $names=array_slice(array_values(array_filter($names,'is_string')),0,3);
    if ($names) $characters=query('SELECT name,level,exp,clazz FROM player WHERE name IN ('.implode(',',array_fill(0,count($names),'?')).')',$names)->fetchAll();
}
$pageTitle='Tài khoản'; require dirname(__DIR__).'/app/header.php';
?>
<section class="panel"><h1>Tài khoản của bạn</h1><dl class="kv"><dt>Tài khoản</dt><dd><?= h($p['user']) ?></dd><dt>Số dư</dt><dd><?= number_format((int)$p['coin']) ?> Coin</dd><dt>Duyệt tài khoản</dt><dd><?= (int)$p['status']===0?'Đã duyệt':((int)$p['status']===1?'Chờ duyệt':'Cần kiểm tra') ?></dd></dl><?php if ((int)$p['status']!==0): ?><div class="alert info">Vui lòng chờ quản trị viên duyệt trước khi tạo nhân vật và chơi game. <a href="<?= h(url('pages/kichhoat.php')) ?>">Xem trạng thái</a></div><?php endif; ?><h2>Nhân vật</h2><?php if (!$characters): ?><p class="empty"><?= (int)$p['status']===0?'Bạn chưa tạo nhân vật. Hãy đăng nhập lại game để tạo.':'Chưa có nhân vật. Bạn có thể tạo trong game sau khi quản trị viên duyệt tài khoản.' ?></p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Tên</th><th>Cấp</th><th>Kinh nghiệm</th></tr></thead><tbody><?php foreach ($characters as $c): ?><tr><td><?= h($c['name']) ?></td><td><?= (int)$c['level'] ?></td><td><?= number_format((int)$c['exp']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php require dirname(__DIR__).'/app/footer.php'; ?>
