<?php
require dirname(__DIR__).'/app/admin_init.php';
require dirname(__DIR__).'/app/live_game.php';
require dirname(__DIR__).'/app/medal_drops.php';
$error=''; $connection=null; $connectError=''; $stale=false;
if (is_post()) {
    check_csrf();
    try {
        $params=medal_params();
        $message=live_submit(input('action'),$params,'medal_drop:'.$params['source']);
        flash($message,strpos($message,'chưa rõ')!==false?'warn':'success');
        redirect('admin/medal-drops.php?source='.rawurlencode($params['source']).'#medal-edit');
    } catch (PDOException $e) { error_log('[SPARKS medal] '.$e->getMessage()); $error='Chưa lưu được lệnh và nhật ký. Kiểm tra Nhật ký lệnh game trước khi thao tác lại.'; }
      catch (InvalidArgumentException | RuntimeException $e) { $error=$e->getMessage(); $stale=strpos($error,'thay đổi')!==false || strpos($error,'Dữ liệu đã được sửa')!==false; }
}
try {
    $connection=live_read('/v1/medal-drops');
    if (($connection['medal_drop_version']??0)!==1 || !is_array($connection['medal_drops']['sources']??null)) throw new RuntimeException('Cần WebAdmin JAR mới để chỉnh rơi nguyên liệu mề đay.');
} catch (Throwable $e) { $connection=null; $connectError=$e->getMessage().' Kiểm tra đã thay JAR mới và khởi động lại game.'; }
$config=$connection['medal_drops']??null; $rows=$config['sources']??[]; $materials=$config['materials']??[];
$source=is_post()?input('source'):($_GET['source']??'mob');
if (!is_string($source) || !isset(medal_sources()[$source])) $source='mob';
$selected=null; foreach ($rows as $row) if ($row['source']===$source) $selected=$row;
$draft=is_post()&&!$stale&&input('action')==='medal_drop_save';
$mode=$draft&&in_array(input('mode'),['legacy','off','custom'],true)?input('mode'):($selected['mode']??'legacy');
$chosen=$selected['material_ids']??[];
if ($draft&&$mode==='custom') $chosen=is_array($_POST['material_ids']??null)?array_values(array_filter($_POST['material_ids'],'is_string')):[];
$chosen=array_map('strval',$chosen); $labels=['legacy'=>'Giữ cơ chế gốc','off'=>'Tắt rơi','custom'=>'Tùy chỉnh'];
$pageTitle='Rơi nguyên liệu mề đay'; $pageDescription='Chọn nguồn rơi, tỷ lệ, nguyên liệu và số lượng; áp dụng trực tiếp trong game.'; $adminPage='medal-drops.php';
$pageStyles=['public/live-admin.css?v=2','public/medal-drops.css?v=1']; $pageScripts=['public/live-admin.js?v=2','public/medal-drops.js?v=1'];
require dirname(__DIR__).'/app/admin_header.php';
if ($error) echo '<div class="alert error" role="alert">'.h($error).'</div>';
live_connection($connection,$connectError); live_recent();
?>
<?php if ($config && $selected): ?>
<div class="alert info"><strong>Mặc định giữ cơ chế rơi gốc.</strong> Khi chọn Tùy chỉnh, mỗi lượt hạ mục tiêu đủ điều kiện được xét tỷ lệ một lần. Nếu trúng, rơi một loại ngẫu nhiên trong danh sách đã chọn với số lượng đã nhập. Cấu hình từng nguồn độc lập.</div>
<div class="admin-grid"><section class="panel" id="medal-edit"><h2>Thiết lập nguồn rơi</h2><form method="get" data-medal-selection><label class="field"><span>Nguồn rơi</span><select name="source" data-medal-source><?php foreach (medal_sources() as $key=>$label): ?><option value="<?= h($key) ?>" <?= $key===$source?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select></label><button type="submit" class="btn secondary">Xem cấu hình</button></form>
<div class="hr"></div><h3><?= h($selected['label']) ?></h3><p class="muted"><?= h($selected['description']) ?></p>
<form method="post" data-medal-edit data-live-submit data-confirm="Lưu cấu hình rơi nguyên liệu cho nguồn đã chọn? Thiết lập áp dụng cho các lượt rơi tiếp theo."><?php live_fields('medal_drop_save',$connection); ?><input type="hidden" name="source" value="<?= h($source) ?>"><input type="hidden" name="revision" value="<?= h($config['revision']) ?>">
<label class="field"><span>Chế độ</span><select name="mode" data-medal-mode><?php foreach ($labels as $key=>$label): ?><option value="<?= h($key) ?>" <?= $mode===$key?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select></label>
<fieldset data-medal-fields <?= $mode!=='custom'?'disabled hidden':'' ?>><legend>Thông số tùy chỉnh</legend>
<div class="split"><label class="field"><span>Tỷ lệ rơi (%)</span><input type="number" name="chance" min="0" max="100" step="0.01" required value="<?= h($draft&&$mode==='custom'?str_replace(',','.',input('chance')):medal_chance_value((int)$selected['chance_bp'])) ?>" data-medal-chance><small>0–100%, tối đa hai chữ số thập phân.</small></label><label class="field"><span>Số lượng khi trúng</span><input type="number" name="quantity" min="1" max="100" step="1" required value="<?= h($draft&&$mode==='custom'?input('quantity'):(string)$selected['quantity']) ?>" data-medal-quantity><small>1–100 đơn vị của một loại nguyên liệu.</small></label></div>
<label class="field"><span>Tìm nguyên liệu</span><input type="search" maxlength="100" placeholder="Tên hoặc ID nguyên liệu..." data-medal-search autocomplete="off"></label>
<div class="actions"><button type="button" class="btn small secondary" data-medal-check-visible>Chọn các mục đang hiện</button><button type="button" class="btn small secondary" data-medal-clear>Bỏ chọn tất cả</button></div>
<div class="medal-materials" data-medal-materials><?php foreach ($materials as $item): ?><label class="medal-material"><input type="checkbox" name="material_ids[]" value="<?= (int)$item['id'] ?>" <?= in_array((string)$item['id'],$chosen,true)?'checked':'' ?>><span><?= h($item['name']) ?><small>ID <?= (int)$item['id'] ?></small></span></label><?php endforeach; ?></div>
<p class="muted" data-medal-count role="status"><?= count($chosen) ?> nguyên liệu được chọn. Các mục đã chọn vẫn được giữ khi lọc.</p>
</fieldset><p class="medal-preview" data-medal-preview role="status">Thông số tùy chỉnh chỉ có hiệu lực ở chế độ Tùy chỉnh.</p>
<?php live_password_field(); ?><button type="submit">Lưu cấu hình rơi</button></form>
<?php if ($selected['custom']): ?><form method="post" class="live-delete" data-confirm="Khôi phục nguồn này về cơ chế rơi nguyên liệu gốc của game?"><?php live_fields('medal_drop_reset',$connection); ?><input type="hidden" name="source" value="<?= h($source) ?>"><input type="hidden" name="revision" value="<?= h($config['revision']) ?>"><?php live_password_field(); ?><button type="submit" class="btn secondary">Khôi phục cơ chế gốc cho nguồn này</button></form><?php endif; ?>
</section><section class="panel"><h2>Cấu hình đang áp dụng</h2><div class="table-wrap"><table><thead><tr><th>Nguồn</th><th>Chế độ / Tỷ lệ</th><th>Số lượng</th><th></th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><td><?= h($row['label']) ?></td><td><?= h($labels[$row['mode']]??$row['mode']) ?><?php if ($row['mode']==='custom'): ?><br><?= h(str_replace('.',',',medal_chance_value((int)$row['chance_bp']))) ?>% · <?= count($row['material_ids']) ?> loại<?php endif; ?></td><td><?= $row['mode']==='custom'?(int)$row['quantity']:'Theo chế độ' ?></td><td><a href="<?= h(url('admin/medal-drops.php?source='.rawurlencode($row['source']).'#medal-edit')) ?>">Chỉnh</a></td></tr><?php endforeach; ?></tbody></table></div>
<p class="muted">Tùy chỉnh thay thế phần rơi nguyên liệu mề đay của nguồn đã chọn. Trang bị, vàng và quà khác vẫn theo game. Vật phẩm đã rơi trên đất giữ nguyên.</p><p class="muted">Người chơi vẫn cần bật nhận nguyên liệu mề đay trong game. Nếu mặt đất đã đầy ô vật phẩm, game không tạo thêm vật phẩm rơi.</p><p class="muted">Danh sách đọc từ nguyên liệu loại 7, ID 46–345 trong server. Mọi loại đã chọn có cơ hội ngang nhau khi lượt rơi trúng.</p><p class="muted">Thiết lập được giữ sau restart. Lưu thay đổi cần mật khẩu admin và có nhật ký; không cần khởi động lại sau mỗi lần chỉnh.</p>
</section></div><?php endif; require dirname(__DIR__).'/app/admin_footer.php'; ?>
