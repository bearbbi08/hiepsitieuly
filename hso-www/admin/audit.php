<?php
require dirname(__DIR__).'/app/admin_init.php';
$total=(int)query('SELECT COUNT(*) FROM web_audit')->fetchColumn(); $last=max(1,(int)ceil($total/30)); $page=min(max(1,(int)($_GET['page']??1)),$last); $offset=($page-1)*30;
$rows=query('SELECT * FROM web_audit ORDER BY id DESC LIMIT 30 OFFSET '.$offset)->fetchAll();
$pageTitle='Nhật ký thao tác'; $pageDescription='Lưu dấu các thay đổi cấu hình, tài khoản và nội dung.'; $adminPage='audit.php'; require dirname(__DIR__).'/app/admin_header.php';
?>
<section class="panel"><div class="table-wrap"><table><thead><tr><th>Thời gian</th><th>Người thao tác</th><th>Thao tác</th><th>Đối tượng</th><th>Chi tiết</th><th>IP</th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><td><?= h($row['created_at']) ?></td><td><?= h($row['actor']) ?></td><td><?= h($row['action']) ?></td><td><?= h($row['target']) ?></td><td class="audit-details">
<?php
$detail = $row['action'] === 'inventory_reset' ? json_decode($row['details'], true) : null;
$inventory = $detail['inventory_before'] ?? null;
?>
<?php if (is_array($inventory)): ?>
    <?= h($detail['player'] ?? '') ?> · Lệnh <?= h($detail['request_id'] ?? '') ?>
    <details>
        <summary>Bản sao hành trang</summary>
        <pre class="table-wrap"><?= h(json_encode($inventory, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) ?></pre>
    </details>
<?php else: ?>
    <?= h($row['details']) ?>
<?php endif; ?>
</td><td><?= h($row['ip']) ?></td></tr><?php endforeach; ?></tbody></table></div><div class="pagination"><?php if ($page>1): ?><a class="btn small secondary" href="<?= h(url('admin/audit.php?page='.($page-1))) ?>">← Trước</a><?php endif; ?><span class="muted">Trang <?= $page ?>/<?= $last ?></span><?php if ($page<$last): ?><a class="btn small secondary" href="<?= h(url('admin/audit.php?page='.($page+1))) ?>">Sau →</a><?php endif; ?></div></section>
<?php require dirname(__DIR__).'/app/admin_footer.php'; ?>
