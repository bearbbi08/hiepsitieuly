<?php
$scanPlayer=is_string($_GET['scan_player']??null)?trim($_GET['scan_player']):'';
if(is_post()&&input('action')==='equipment_reclaim')$scanPlayer=input('player');
$scan=null;$scanError='';
try{$scan=reclaim_scan($connection,$scanPlayer);}catch(Throwable $e){$scanError=$e->getMessage();}
$labels=['ok'=>'Trong giới hạn đối chiếu','over'=>'Vượt chỉ số gốc','invalid'=>'Lỗi thông số','review'=>'Cần kiểm tra thủ công'];
$places=['bag'=>'Hành trang','wear'=>'Đang mặc','box'=>'Rương'];
?>
<section class="panel" id="reclaim-equipment"><h2>Quét & cưỡng chế thu hồi trang bị</h2>
<p class="section-note">Quét nhân vật online trước, xem lý do và chỉ số đối chiếu rồi chọn từng món cần thu hồi. Không tự xóa đồ sau khi quét.</p>
<form method="get" action="<?= h(url('admin/buff-items.php#reclaim-equipment')) ?>"><div class="split"><label class="field"><span>Nhân vật cần kiểm tra</span><select name="scan_player" required><option value="">— Chọn nhân vật online —</option><?php foreach($players as $pl):?><option value="<?= h($pl['name']) ?>" <?= $scanPlayer===$pl['name']?'selected':'' ?>><?= h($pl['name']) ?></option><?php endforeach;?></select></label></div><button type="submit" class="secondary">Quét trang bị</button></form>
<p class="muted">So sánh giá trị gốc lưu trên món đồ, có xét công thức Tinh Tú/mề đay. Chỉ số hiển thị đã nhân cường hóa không được so thẳng với mẫu cấp 0. Cánh, giáp và biến thể chưa có mốc chắc chắn sẽ yêu cầu kiểm tra thủ công.</p>
<?php if($scanError):?><div class="alert error" role="alert"><?= h($scanError) ?></div><?php endif;?>
<?php if($scan):?>
<h3><?= h($scan['player']) ?> · <?= (int)$scan['total'] ?> trang bị · <?= (int)$scan['suspected'] ?> món cần đối chiếu</h3>
<form method="post" data-live-submit data-confirm="Thu hồi các món đã chọn? Đồ đang mặc sẽ bị gỡ; giao dịch/gian hàng được đóng. Bản gốc sẽ được lưu trong lịch sử thu hồi." data-reclaim-form>
<?php live_fields('equipment_reclaim',$connection);?><input type="hidden" name="player" value="<?= h($scan['player']) ?>"><input type="hidden" name="revision" value="<?= h($scan['revision']) ?>">
<p><button type="button" class="btn secondary" data-reclaim-select-invalid>Chọn món vượt gốc / lỗi thông số</button> <span class="muted" data-reclaim-count>Chưa chọn món nào.</span></p>
<div class="table-wrap"><table><thead><tr><th>Chọn</th><th>Vị trí</th><th>Trang bị</th><th>Kết quả</th><th>Chi tiết đối chiếu</th></tr></thead><tbody>
<?php foreach($scan['items'] as $it):$status=$it['status'];$key=$it['location'].':'.$it['slot'].':'.$it['fingerprint'];?>
<tr data-reclaim-status="<?= h($status) ?>"><td><input type="checkbox" name="items[]" value="<?= h($key) ?>" <?= $status==='ok'?'disabled':'' ?> aria-label="<?= h('Thu hồi '.$it['name'].' tại '.($places[$it['location']]??'').' ô '.$it['slot']) ?>"></td><td><?= h($places[$it['location']]??$it['location']) ?><br><small>Ô <?= (int)$it['slot'] ?></small></td><td><?= h($it['name']) ?><br><small>ID <?= (int)$it['id'] ?> · +<?= (int)$it['tier'] ?> · Tinh Tú <?= (int)$it['star_rank'] ?> · Phẩm chất <?= (int)$it['color'] ?></small></td><td><span class="tag <?= $status==='ok'?'ok':'warn' ?>"><?= h($labels[$status]??$status) ?></span><?php if($it['reasons']):?><ul><?php foreach($it['reasons'] as $r):?><li><?= h($r) ?></li><?php endforeach;?></ul><?php endif;?></td><td><details><summary>Xem chỉ số</summary><table><thead><tr><th>Thuộc tính</th><th>Giá trị gốc</th><th>Trần đối chiếu</th><th>Hiển thị</th></tr></thead><tbody><?php foreach($it['attributes'] as $op):?><tr><td><?= h($op['name']) ?><br><small><?= h($op['basis']??'') ?></small></td><td><?= number_format((int)$op['base']) ?></td><td><?= isset($op['limit'])?number_format((int)$op['limit']):'Kiểm tra thủ công' ?></td><td><?= isset($op['display'])?number_format((int)$op['display']):'—' ?></td></tr><?php endforeach;?></tbody></table></details></td></tr>
<?php endforeach;?>
<?php if(!$scan['items']):?><tr><td colspan="5">Nhân vật không có trang bị trong phạm vi quét.</td></tr><?php endif;?></tbody></table></div>
<label class="check"><input type="checkbox" name="allow_review" value="1"> Tôi đã đối chiếu thủ công các món mang nhãn “Cần kiểm tra thủ công” và muốn thu hồi chúng.</label>
<label class="field"><span>Lý do thu hồi</span><input name="reason" required maxlength="500" placeholder="Ví dụ: Thu hồi món buff thử có chỉ số sát thương vượt gốc"></label>
<label class="check"><input type="checkbox" name="confirm_reclaim" value="1" required> Tôi đã kiểm tra đúng nhân vật và danh sách các món cần thu hồi.</label>
<?php live_password_field();?><button type="submit">Cưỡng chế thu hồi các món đã chọn</button>
<p class="muted">Tối đa 100 món mỗi lệnh. Bản gốc được lưu trước khi hoàn tất thu hồi. Nếu trang bị đổi vị trí/chỉ số hoặc nhân vật đăng nhập lại, hãy quét lại. Phạm vi không gồm đồ đang mặc riêng trên đệ tử hoặc nhân vật offline.</p>
</form><?php endif;?>
</section>
<?php $reclaimed=query('SELECT request_id,player_name,actor,reason,removed_json,created_at FROM web_equipment_reclaims ORDER BY created_at DESC LIMIT 20')->fetchAll();?>
<section class="panel"><h2>Lịch sử thu hồi và bản gốc</h2><div class="table-wrap"><table><thead><tr><th>Thời gian</th><th>Nhân vật</th><th>Số món</th><th>Lý do</th><th>Bản gốc</th></tr></thead><tbody><?php foreach($reclaimed as $row):?><tr><td><?= h($row['created_at']) ?></td><td><?= h($row['player_name']) ?></td><td><?= count(json_decode($row['removed_json'],true)?:[]) ?></td><td><?= h($row['reason']) ?></td><td><a href="<?= h(url('admin/reclaim-backup.php?id='.$row['request_id'])) ?>">Tải JSON bản gốc</a></td></tr><?php endforeach;?><?php if(!$reclaimed):?><tr><td colspan="5">Chưa có lệnh thu hồi hoàn tất.</td></tr><?php endif;?></tbody></table></div><p class="muted">Bản gốc và lịch sử được giữ trong database để đối chiếu/khôi phục khi cần. Trang này không tự phục hồi đồ đã thu hồi.</p></section>
