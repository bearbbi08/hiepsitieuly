<?php
require __DIR__.'/app/bootstrap.php'; $pageTitle='Top Server';
$players=query('SELECT name,level,exp FROM player ORDER BY level DESC,exp DESC,id ASC LIMIT 20')->fetchAll();
require __DIR__.'/app/header.php';
?>
<section class="panel"><h1 class="panel-title">Top Server</h1><p class="muted">Xếp theo cấp độ, sau đó theo kinh nghiệm. Dữ liệu được cập nhật khi game lưu nhân vật.</p><div class="table-wrap"><table><thead><tr><th>TOP</th><th>Nhân vật</th><th>Cấp độ</th><th>Kinh nghiệm</th></tr></thead><tbody><?php foreach ($players as $i=>$row): ?><tr><td><?= $i+1 ?></td><td><?= h($row['name']) ?></td><td><?= (int)$row['level'] ?></td><td><?= number_format((int)$row['exp']) ?></td></tr><?php endforeach; ?><?php if (!$players): ?><tr><td colspan="4" class="empty">Chưa có nhân vật.</td></tr><?php endif; ?></tbody></table></div></section>
<?php require __DIR__.'/app/footer.php'; ?>
