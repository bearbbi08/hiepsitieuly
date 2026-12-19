<?php
require dirname(__DIR__).'/app/admin_init.php';
require dirname(__DIR__).'/app/live_game.php';
require dirname(__DIR__).'/app/maps.php';
map_vip_schema();$error='';$connectError='';$connection=null;$stale=false;
if(is_post()){
    check_csrf();
    try{
        $action=input('action');$params=map_admin_params($action);
        $message=live_submit($action,$params,'map:'.$params['map_id'].(isset($params['mob_id'])?':mob:'.$params['mob_id']:':vip'));
        flash($message,strpos($message,'chưa rõ')!==false?'warn':'success');
        redirect('admin/maps.php?'.http_build_query(['map_id'=>$params['map_id'],'mob_id'=>$params['mob_id']??'']).'#map-edit');
    }catch(PDOException $e){error_log('[SPARKS maps] '.$e->getMessage());$error='Chưa lưu được lệnh. Kiểm tra Nhật ký lệnh game trước khi thao tác lại.';}
     catch(InvalidArgumentException|RuntimeException $e){$error=$e->getMessage();$stale=strpos($error,'thay đổi')!==false||strpos($error,'sửa bên ngoài')!==false;}
}
try{$connection=live_read('/v1/maps');if(($connection['map_admin_version']??0)!==1||!is_array($connection['map_admin']['maps']??null))throw new RuntimeException('Cần cập nhật WebAdmin JAR mới để quản lý MAP.');}catch(Throwable $e){$connection=null;$connectError=$e->getMessage();}
$config=$connection['map_admin']??null;$maps=$config['maps']??[];$selected=null;
$requested=is_post()?input('map_id'):($_GET['map_id']??'');foreach($maps as $m)if(is_scalar($requested)&&(string)$m['id']===(string)$requested)$selected=$m;$selected??=$maps[0]??null;
$mapId=(int)($selected['id']??-1);$mobs=array_values(array_filter($config['mobs']??[],fn($m)=>(int)$m['map_id']===$mapId));$mob=null;
$requestedMob=is_post()?input('mob_id'):($_GET['mob_id']??'');foreach($mobs as $m)if(is_scalar($requestedMob)&&(string)$m['mob_id']===(string)$requestedMob)$mob=$m;$mob??=$mobs[0]??null;
$draft=is_post()&&!$stale;$pageTitle='Quản lý MAP';$pageDescription='Giới hạn lượt vào khu VIP và điều chỉnh quái thường theo từng map.';$adminPage='maps.php';
$pageStyles=['public/live-admin.css?v=2'];$pageScripts=['public/live-admin.js?v=3'];require dirname(__DIR__).'/app/admin_header.php';
if($error)echo '<div class="alert error" role="alert">'.h($error).'</div>';live_connection($connection,$connectError);live_recent();
?>
<?php if($config&&$selected):?>
<section class="panel" id="map-edit"><h2>Chọn MAP</h2><form method="get"><div class="split"><label class="field"><span>Map</span><select name="map_id" required><?php foreach($maps as $m):?><option value="<?= (int)$m['id'] ?>" <?= (int)$m['id']===$mapId?'selected':'' ?>><?= h($m['name']) ?> · ID <?= (int)$m['id'] ?></option><?php endforeach;?></select></label><div><p><?= h($selected['name']) ?> · <?= (int)$selected['zones'] ?> khu thường · <?= (int)$selected['online'] ?> người online</p></div></div><button type="submit" class="secondary">Xem map</button></form></section>
<div class="admin-grid"><section class="panel"><h2>Lượt vào khu VIP</h2>
<?php if($selected['vip_supported']):?>
<p class="muted">Khu VIP là khu 2. Giới hạn riêng cho từng nhân vật và map, làm mới lúc 00:00 giờ Việt Nam. Mỗi lượt mở một phiên VIP tại map; ra/vào lại khi phiên còn hạn không mất thêm lượt.</p>
<form method="post" data-live-submit data-confirm="Lưu giới hạn VIP cho map này? Phiên VIP đang còn hạn được giữ đến hết hạn."><?php live_fields('map_vip_save',$connection);?><input type="hidden" name="revision" value="<?= h($config['revision']) ?>"><input type="hidden" name="map_id" value="<?= $mapId ?>">
<label class="field"><span>Số lượt tối đa/ngày tại map này</span><input type="number" name="limit" min="0" max="1000" required step="1" value="<?= h($draft&&input('action')==='map_vip_save'?input('limit'):(string)$selected['vip_limit']) ?>"><small>0 chặn lượt mới; mặc định 3. Giảm giới hạn không xóa lượt đã sử dụng.</small></label>
<?php live_password_field();?><button type="submit">Lưu giới hạn VIP</button></form>
<?php if($selected['vip_custom']):?><form method="post" class="live-delete" data-confirm="Khôi phục giới hạn VIP về 3 lượt/ngày? Lượt đã dùng giữ nguyên."><?php live_fields('map_vip_reset',$connection);?><input type="hidden" name="revision" value="<?= h($config['revision']) ?>"><input type="hidden" name="map_id" value="<?= $mapId ?>"><?php live_password_field();?><button class="secondary" type="submit">Khôi phục 3 lượt/ngày</button></form><?php endif;?>
<p class="muted">Giữ giá vé 20.000 Coin/2 giờ. Vào map khác khi vé còn hạn không thu thêm Coin, vẫn xét lượt riêng của map đó. Vé và lượt được lưu để giữ qua đăng nhập lại.</p>
<?php else:?><p class="alert info">Map này không có khu VIP theo cơ chế gốc.</p><?php endif;?>
</section><section class="panel"><h2>Thông số quái trong map</h2>
<?php if($mob):?>
<form method="get"><input type="hidden" name="map_id" value="<?= $mapId ?>"><label class="field"><span>Loại quái</span><select name="mob_id"><?php foreach($mobs as $m):?><option value="<?= (int)$m['mob_id'] ?>" <?= (int)$mob['mob_id']===(int)$m['mob_id']?'selected':'' ?>><?= h($m['name']) ?> · ID <?= (int)$m['mob_id'] ?> · <?= (int)$m['slots'] ?> điểm</option><?php endforeach;?></select></label><button type="submit" class="secondary">Xem quái</button></form>
<div class="hr"></div><h3><?= h($mob['name']) ?></h3><p class="muted">Áp dụng cho mọi điểm xuất hiện của loại quái này trong map đã chọn, kể cả khu VIP. Quái đang sống giữ chỉ số đến lần hồi sinh tiếp theo.</p>
<form method="post" data-live-submit data-confirm="Lưu thông số quái tại map đã chọn? Áp dụng từ lần hồi sinh tiếp theo."><?php live_fields('map_mob_save',$connection);?><input type="hidden" name="revision" value="<?= h($config['revision']) ?>"><input type="hidden" name="map_id" value="<?= $mapId ?>"><input type="hidden" name="mob_id" value="<?= (int)$mob['mob_id'] ?>">
<div class="split"><?php foreach(['hp'=>['HP tối đa',1,2000000000],'damage'=>['Dame cơ bản',0,100000000],'level'=>['Cấp quái',1,(int)$config['max_mob_level']],'respawn_seconds'=>['Hồi sinh sau khi chết (giây)',1,86400]] as $key=>[$label,$min,$max]):?><label class="field"><span><?= h($label) ?></span><input type="number" name="<?= h($key) ?>" min="<?= $min ?>" max="<?= $max ?>" step="1" placeholder="Để trống dùng gốc" value="<?= h($draft&&input('action')==='map_mob_save'?input($key):(string)($mob[$key]??'')) ?>"></label><?php endforeach;?></div>
<p class="muted">Để trống từng ô để dùng gốc. Dame tùy chỉnh thay công thức sát thương cơ bản, trước phòng thủ/kỹ năng. Cấp quái ảnh hưởng các công thức rơi đồ/EXP hiện có; không chỉnh hệ số EXP tại đây.</p>
<?php live_password_field();?><button type="submit">Lưu thông số quái</button></form>
<?php if($mob['custom']):?><form method="post" class="live-delete" data-confirm="Khôi phục thông số gốc của quái tại map này từ lần hồi sinh tiếp theo?"><?php live_fields('map_mob_reset',$connection);?><input type="hidden" name="revision" value="<?= h($config['revision']) ?>"><input type="hidden" name="map_id" value="<?= $mapId ?>"><input type="hidden" name="mob_id" value="<?= (int)$mob['mob_id'] ?>"><?php live_password_field();?><button type="submit" class="secondary">Khôi phục quái gốc</button></form><?php endif;?>
<dl class="kv"><dt>Gốc</dt><dd>HP <?= number_format((int)$mob['original_hp']) ?> · Cấp <?= (int)$mob['original_level'] ?> · Hồi sinh <?= (int)$mob['original_respawn_seconds'] ?> giây</dd><dt>Lần hồi sinh tiếp</dt><dd>HP <?= number_format((int)$mob['next_hp']) ?> · Cấp <?= (int)$mob['next_level'] ?> · Hồi sinh <?= (int)$mob['next_respawn_seconds'] ?> giây · Dame <?= isset($mob['damage'])?number_format((int)$mob['damage']):'công thức gốc' ?></dd><dt>Điểm mẫu hiện tại</dt><dd>HP tối đa <?= number_format((int)$mob['current_hp_max']) ?> · Cấp <?= (int)$mob['current_level'] ?></dd></dl>
<?php else:?><p class="alert info">Không có quái thường hỗ trợ điều chỉnh trong map này.</p><?php endif;?>
<p class="muted">Boss điều chỉnh tại <a href="<?= h(url('admin/boss-spawns.php')) ?>">Quản lý Boss</a>. Các mục tiêu chiến trường và nhà chính giữ cơ chế sự kiện.</p></section></div>
<?php if($selected['vip_supported']):$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d');$usage=query('SELECT p.name,u.used,u.pass_until FROM web_map_vip_usage u JOIN player p ON p.id=u.player_id WHERE u.map_id=? AND u.usage_day=? ORDER BY u.updated_at DESC LIMIT 50',[$mapId,$today])->fetchAll();?>
<section class="panel"><h2>Lượt VIP đã dùng hôm nay tại map</h2><div class="table-wrap"><table><thead><tr><th>Nhân vật</th><th>Lượt đã dùng / giới hạn</th><th>Phiên VIP tại map</th></tr></thead><tbody><?php foreach($usage as $u):?><tr><td><?= h($u['name']) ?></td><td><?= (int)$u['used'] ?> / <?= (int)$selected['vip_limit'] ?></td><td><?= (int)$u['pass_until']>time()*1000?'Còn hạn đến '.h(date('d/m H:i:s',intdiv((int)$u['pass_until'],1000))):'Đã hết hạn' ?></td></tr><?php endforeach;?><?php if(!$usage):?><tr><td colspan="3">Chưa có lượt sử dụng hôm nay.</td></tr><?php endif;?></tbody></table></div></section><?php endif;?>
<section class="panel"><h2>Danh sách map</h2><div class="table-wrap"><table><thead><tr><th>MAP</th><th>Khu thường</th><th>Online</th><th>Lượt VIP/ngày</th><th></th></tr></thead><tbody><?php foreach($maps as $m):?><tr><td><?= h($m['name']) ?> · <?= (int)$m['id'] ?></td><td><?= (int)$m['zones'] ?></td><td><?= (int)$m['online'] ?></td><td><?= $m['vip_supported']?(int)$m['vip_limit']:'Không có khu VIP' ?></td><td><a class="btn secondary small" href="<?= h(url('admin/maps.php?map_id='.$m['id'])) ?>">Quản lý</a></td></tr><?php endforeach;?></tbody></table></div></section>
<?php endif;require dirname(__DIR__).'/app/admin_footer.php';?>
