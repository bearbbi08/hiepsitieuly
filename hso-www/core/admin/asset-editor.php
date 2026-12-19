<?php
require dirname(__DIR__).'/app/admin_init.php';
require dirname(__DIR__).'/app/live_game.php';
function asset_schema(): void {
 try { query('SELECT request_id FROM web_asset_edits LIMIT 0'); return; } catch (PDOException $e) { if (($e->errorInfo[1]??0)!==1146) throw $e; }
 db()->exec('CREATE TABLE IF NOT EXISTS web_asset_edits (request_id CHAR(36) PRIMARY KEY, player_id INT NOT NULL, player_name VARCHAR(100) NOT NULL, actor VARCHAR(100) NOT NULL, reason VARCHAR(500) NOT NULL, kind VARCHAR(8) NOT NULL, slot INT NOT NULL, before_json MEDIUMTEXT NOT NULL, after_json MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL, INDEX(player_id,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}
function asset_int(string $key,int $min,int $max): int {
 $s=input($key);if(!preg_match('/\A-?[0-9]{1,16}\z/D',$s)||(int)$s<$min||(int)$s>$max)throw new InvalidArgumentException('Trường '.$key.' phải từ '.$min.' đến '.$max.'.');return (int)$s;
}
function asset_percent(string $s): int {
 if(!preg_match('/\A([0-9]{1,8})(?:[.,]([0-9]{1,2}))?\z/D',$s,$m))throw new InvalidArgumentException('Nhập % không âm, tối đa 2 chữ số thập phân.');
 $n=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');if($n>2000000000)throw new InvalidArgumentException('Thuộc tính % vượt khoảng game hỗ trợ.');return $n;
}
function asset_options(array $catalog,string $prefix,bool $pet=false): array {
 $ids=$_POST[$prefix.'_id']??[];$values=$_POST[$prefix.'_value']??[];$maximum=$_POST[$prefix.'_max']??[];
 if(!is_array($ids)||!is_array($values)||!is_array($maximum)||count($ids)>64)throw new InvalidArgumentException('Tối đa 64 thuộc tính.');
 $out=[];$seen=[];$known=array_column($catalog,null,'id');
 foreach($ids as $k=>$raw){
  if(!is_string($raw))throw new InvalidArgumentException('Dòng thuộc tính không hợp lệ.');if($raw==='')continue;
  if(!digits($raw)||!isset($known[(int)$raw])||isset($seen[(int)$raw]))throw new InvalidArgumentException('Chọn thuộc tính hợp lệ và không trùng.');
  $id=(int)$raw;$seen[$id]=true;$meta=$known[$id];$v=$values[$k]??null;
  if(!is_string($v))throw new InvalidArgumentException('Thiếu giá trị thuộc tính.');
  if($meta['percent'])$n=asset_percent($v);else{
   if(!preg_match('/\A-?[0-9]{1,10}\z/D',$v)||(int)$v<(int)$meta['min']||(int)$v>(int)$meta['maximum'])throw new InvalidArgumentException('Giá trị thuộc tính nằm ngoài khoảng cho phép.');$n=(int)$v;
  }
  $row=[$id,$n];if($pet){
   $m=$maximum[$k]??'0';if(!is_string($m))throw new InvalidArgumentException('Giá trị lớn nhất không hợp lệ.');
   if($meta['percent'])$m=asset_percent($m);else{if(!preg_match('/\A[0-9]{1,10}\z/D',$m)||(int)$m>(int)$meta['maximum'])throw new InvalidArgumentException('Giá trị lớn nhất không hợp lệ.');$m=(int)$m;}
   if($m!==0&&$m<$n)throw new InvalidArgumentException('Giá trị lớn nhất phải bằng 0 hoặc không nhỏ hơn giá trị gốc.');$row[]=$m;
  }$out[]=$row;
 }return $out;
}
function asset_expiry(int $old): int {
 $raw=input('expiry');if($raw==='')return 0;
 $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,new DateTimeZone('Asia/Ho_Chi_Minh'));
 if(!$date||$date->format('Y-m-d\TH:i')!==$raw||$date->getTimestamp()<0)throw new InvalidArgumentException('Hạn sử dụng không hợp lệ.');
 if($old>0&&(new DateTimeImmutable('@'.intdiv($old,1000)))->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d\TH:i')===$raw)return $old;
 return $date->getTimestamp()*1000;
}
function asset_number_field(string $key,string $label,int $value,int $min,int $max): void {
 echo '<label class="field"><span>'.h($label).'</span><input type="number" name="'.h($key).'" min="'.$min.'" max="'.$max.'" step="1" required value="'.h(is_post()?input($key):(string)$value).'"></label>';
}
function asset_option_fields(array $catalog,array $options,string $prefix,string $title,bool $pet=false): void {
 $known=array_column($catalog,null,'id');
 if(is_post()&&isset($_POST[$prefix.'_id'])&&is_array($_POST[$prefix.'_id'])){
  $options=[];foreach(array_slice($_POST[$prefix.'_id'],0,64,true) as $k=>$id)if(is_string($id)&&isset($known[(int)$id])){
   $v=$_POST[$prefix.'_value'][$k]??'';$m=$_POST[$prefix.'_max'][$k]??'0';$options[]=[(int)$id,is_string($v)?$v:'',is_string($m)?$m:'','draft'=>true];
  }
 }
 $render=static function(?array $option)use($catalog,$known,$prefix,$pet): void {
  $id=$option[0]??'';$meta=$known[$id]??null;$percent=$meta['percent']??false;$draft=$option['draft']??false;
  $value=$option===null?'':($draft?$option[1]:($percent?number_format($option[1]/100,2,'.',''):(string)$option[1]));
  $max=$option===null?'0':($draft?$option[2]:($percent?number_format(($option[2]??0)/100,2,'.',''):(string)($option[2]??0)));
  echo '<div class="asset-option" data-option-row><label class="field"><span>Thuộc tính</span><select name="'.$prefix.'_id[]" data-option-id><option value="">Chọn thuộc tính</option>';
  foreach($catalog as $c)echo '<option value="'.(int)$c['id'].'" data-percent="'.($c['percent']?'1':'0').'" data-min="'.(int)$c['min'].'" data-max="'.(int)$c['maximum'].'"'.((string)$id===(string)$c['id']?' selected':'').'>'.h($c['name'].' · #'.$c['id'].($c['percent']?' (%)':'')).'</option>';
  echo '</select></label><label class="field"><span>Giá trị <small data-option-unit>'.($percent?'%':'').'</small></span><input type="number" name="'.$prefix.'_value[]" value="'.h($value).'" data-option-value min="'.($meta['min']??0).'" max="'.($percent?($meta['maximum']??2000000000)/100:($meta['maximum']??2000000000)).'" step="'.($percent?'0.01':'1').'"></label>';
  if($pet)echo '<label class="field"><span>Giá trị lớn nhất <small>(0 = cố định)</small></span><input type="number" name="'.$prefix.'_max[]" value="'.h($max).'" data-option-max min="0" max="'.($percent?($meta['maximum']??2000000000)/100:2000000000).'" step="'.($percent?'0.01':'1').'"></label>';
  echo '<button type="button" class="btn secondary" data-option-remove aria-label="Xóa thuộc tính">Xóa</button></div>';
 };
 echo '<section class="asset-options" data-options><h3>'.h($title).'</h3><p class="muted">Chọn tên thuộc tính, nhập giá trị; có thể nhập trên 100%. Hiệu lực tuân theo giới hạn nhân vật do admin đặt. Tối đa 64 dòng, không chọn trùng.</p><div data-options-list>';
 foreach($options as $o)$render($o);
 echo '</div><template data-option-template>';$render(null);echo '</template><button type="button" class="btn secondary" data-option-add>+ Thêm thuộc tính</button><span class="muted" data-options-count aria-live="polite"></span></section>';
}
$error='';$schemaError='';$connection=null;$connectError='';$players=[];$snapshot=null;$catalog=[];$selected=null;$history=[];
$mode=($_GET['mode']??'')==='mount'?'mount':'assets';$player=is_post()?input('player'):($_GET['player']??'');if(!is_string($player))$player='';
$choice=$_GET['asset']??'';if(!is_string($choice))$choice='';$mount=$_GET['mount']??'0:-1';if(!is_string($mount))$mount='0:-1';
try{asset_schema();}catch(Throwable $e){error_log('[Asset schema] '.$e->getMessage());$schemaError='Chưa tạo được bảng lưu bản gốc. Import WebAdmin/MIGRATION_ASSET_EDITS.sql vào database game, sau đó tải lại trang.';}
try{
 $connection=live_read($mode==='mount'?'/v1/mount-stats':'/v1/status');
 if(($connection['percent_limits_version']??0)!==2)throw new RuntimeException('Game còn dùng trần % cũ. Chép JAR bỏ trần 100% mới và restart game một lần.');
 if(($connection['asset_editor_version']??0)!==1)throw new RuntimeException('Game chưa có bộ chỉnh thông số. Chép đủ WWW và WebAdmin mới, rồi restart game một lần.');
 if($mode==='mount')$snapshot=$connection['mount_stats']??null;else{
  $players=live_read('/v1/players')['players']??[];
  if($player!==''){if(!preg_match('/\A[a-zA-Z0-9]{1,100}\z/D',$player))throw new InvalidArgumentException('Tên nhân vật không hợp lệ.');$snapshot=live_read('/v1/assets/'.$player)['assets']??null;}
 }
 if($snapshot!==null){
  if(!is_array($snapshot)||!is_array($snapshot['rows']??null)||!is_array($snapshot['catalog']??null)||!preg_match('/\A[a-f0-9]{64}\z/D',(string)($snapshot['revision']??'')))throw new RuntimeException('Dữ liệu thông số chưa đầy đủ. Kiểm tra JAR mới.');
  $catalog=$snapshot['catalog'];foreach($snapshot['rows'] as $row)if(is_array($row)&&($mode==='mount'?($row['key']??'')===$mount:(($row['kind']??'').':'.($row['slot']??''))===$choice))$selected=$row;
 }
}catch(Throwable $e){$connection=null;$snapshot=null;$selected=null;$connectError=$e->getMessage();}
$mountLabels=['hp_bp'=>'Tăng HP tối đa (%)','def_bp'=>'Tăng phòng thủ (%)','damage_bp'=>'Tăng sát thương (%)','mp_regen_bp'=>'Hồi MP mỗi lần (%)','gold_bp'=>'Tăng vàng nhặt (%)','extra_hit_chance_bp'=>'Tỉ lệ đòn phụ (%)','extra_hit_damage_bp'=>'Sát thương đòn phụ (%)'];
if(is_post()){
 check_csrf();
 try{
  if(!$connection||!$selected||!$snapshot)throw new RuntimeException('Tải lại danh sách và chọn đối tượng cần chỉnh.');
  if($schemaError)throw new RuntimeException($schemaError);
  $action=input('action');$revision=input('revision');if(!preg_match('/\A[a-f0-9]{64}\z/D',$revision))throw new InvalidArgumentException('Tải lại thông số trước khi lưu.');
  $reason=input('reason');if(text_length($reason)<3||text_length($reason)>500)throw new InvalidArgumentException('Nhập lý do chỉnh từ 3 đến 500 ký tự.');
  $params=['revision'=>$revision,'reason'=>$reason];
  if($mode==='mount'){
   if(!in_array($action,['mount_stats_save','mount_stats_reset'],true))throw new InvalidArgumentException('Thao tác không hợp lệ.');
   $params['key']=$selected['key'];$target='mount:'.$params['key'];
   if($action==='mount_stats_save'){
    $data=[];foreach($mountLabels as $k=>$label)$data[$k]=asset_percent(input($k));
    $data['mp_interval_ms']=asset_int('mp_interval_ms',1000,3600000);$data['can_attack']=input('can_attack')==='1';$data['options']=asset_options($catalog,'option');$params['data']=(object)$data;
   }$next='admin/asset-editor.php?mode=mount&mount='.rawurlencode($selected['key']);
  }else{
   if($action!=='asset_edit')throw new InvalidArgumentException('Thao tác không hợp lệ.');
   if(input('kind')!==$selected['kind']||input('slot')!==(string)$selected['slot'])throw new InvalidArgumentException('Đối tượng đã thay đổi. Tải lại.');
   $params+=['player'=>$player,'kind'=>$selected['kind'],'slot'=>(int)$selected['slot'],'fingerprint'=>input('fingerprint')];$data=[];
   $data['level']=asset_int('level',1,139);$data['color']=asset_int('color',0,5);$data['expiry_date']=asset_expiry((int)$selected['data']['expiry_date']);
   if($selected['kind']==='pet'){
    foreach(['grown','maxgrown','point1','point2','point3','point4','maxpoint'] as $k)$data[$k]=asset_int($k,$k==='maxgrown'?1:0,32767);
    $data['exp']=asset_int('exp',0,9000000000000000);$data['owner_options']=asset_options($catalog,'owner');
   }else{
    $data['clazz']=asset_int('clazz',0,4);$data['tier']=asset_int('tier',0,15);$data['star_rank']=asset_int('star_rank',0,9);$data['locked']=input('locked')==='1';$data['wing_count']=asset_int('wing_count',0,1000000);
   }
   $data['options']=asset_options($catalog,'option',$selected['kind']==='pet');$params['data']=(object)$data;$target=$player;$next='admin/asset-editor.php?player='.rawurlencode($player).'&asset='.rawurlencode($choice);
  }
  $message=live_submit($action,$params,$target);flash($message,str_contains($message,'chưa rõ')?'warn':'success');redirect($next.'#asset-edit');
 }catch(Throwable $e){if($e instanceof PDOException){error_log('[Asset editor] '.$e->getMessage());$error='Chưa lưu được nhật ký. Kiểm tra Nhật ký lệnh game trước khi thao tác lại.';}else $error=$e->getMessage();}
}
if(!$schemaError)try{$history=query('SELECT request_id,player_name,actor,reason,kind,slot,created_at FROM web_asset_edits ORDER BY created_at DESC LIMIT 20')->fetchAll();}catch(Throwable $e){$schemaError='Chưa đọc được bản lưu thông số.';}
$pageTitle='Thông số trang bị & pet';$pageDescription='Chỉnh từng món của nhân vật online; cấu hình bonus theo loại thú cưỡi.';$adminPage='asset-editor.php';$pageStyles=['public/live-admin.css?v=2','public/asset-editor.css?v=1'];$pageScripts=['public/live-admin.js?v=2','public/asset-editor.js?v=2'];
(static function()use($pageTitle,$pageDescription,$adminPage,$pageStyles,$pageScripts,$currentAdmin){require dirname(__DIR__).'/app/admin_header.php';})();
if($error)echo '<div class="alert error" role="alert">'.h($error).'</div>';if($schemaError)echo '<div class="alert error" role="alert">'.h($schemaError).'</div>';
?>
<nav class="asset-tabs" aria-label="Chọn nhóm chỉnh thông số"><a class="<?= $mode==='assets'?'active':'' ?>" href="<?= h(url('admin/asset-editor.php')) ?>">Trang bị & pet nhân vật</a><a class="<?= $mode==='mount'?'active':'' ?>" href="<?= h(url('admin/asset-editor.php?mode=mount')) ?>">Thú cưỡi</a><a href="<?= h(url('admin/character-limits.php')) ?>">Giới hạn nhân vật →</a></nav>
<?php live_connection($connection,$connectError);?>
<p><a href="<?= h(url('admin/live-commands.php')) ?>">Nhật ký lệnh game →</a> · <a href="<?= h(url('admin/buff-items.php')) ?>">Buff & thu hồi trang bị →</a></p>
<div class="alert info">Thông số gốc có thể điều chỉnh trong khoảng game hỗ trợ; hiệu lực trên nhân vật vẫn tuân theo mức trần tại <strong>Giới hạn thuộc tính</strong>. Thuộc tính % có thể trên 100%; admin tự đặt mức trần. Hồi/hút HP–MP chỉ bù phần còn thiếu.</div>
<?php if($connection):?>
<section class="panel"><h2><?= $mode==='mount'?'Chọn loại thú cưỡi':'Chọn nhân vật và món cần chỉnh' ?></h2>
<?php if($mode==='mount'):?>
<p class="muted">Các vật phẩm gọi cùng một loại thú cưỡi dùng chung cấu hình này. Áp dụng cho toàn server, bao gồm người đang cưỡi.</p>
<form method="get"><input type="hidden" name="mode" value="mount"><label class="field"><span>Thú cưỡi</span><select name="mount"><?php foreach($snapshot['rows']??[] as $r):?><option value="<?= h($r['key']) ?>" <?= $r['key']===$mount?'selected':'' ?>><?= h($r['name'].' · '.$r['key'].($r['custom']?' · Đã chỉnh':'')) ?></option><?php endforeach;?></select></label><button class="btn secondary">Xem thông số thú cưỡi</button></form>
<?php else:?>
<form method="get"><label class="field"><span>Nhân vật chính đang online</span><select name="player" required><option value="">Chọn nhân vật</option><?php foreach($players as $p):?><option value="<?= h($p['name']) ?>" <?= $p['name']===$player?'selected':'' ?>><?= h($p['name'].' · Cấp '.$p['level']) ?></option><?php endforeach;?></select></label><button class="btn secondary">Lấy trang bị & pet</button></form>
<?php if($snapshot):?><form method="get" class="asset-pick"><input type="hidden" name="player" value="<?= h($player) ?>"><label class="field"><span>Món đồ / pet</span><select name="asset" required><option value="">Chọn món đồ hoặc pet</option><?php foreach($snapshot['rows'] as $r):?><option value="<?= h($r['kind'].':'.$r['slot']) ?>" <?= $r['kind'].':'.$r['slot']===$choice?'selected':'' ?>><?= h($r['name'].' · '.$r['category'].' · '.(['bag'=>'Túi','wear'=>'Đang mặc','box'=>'Rương','pet'=>'Pet'][$r['kind']]??'').' ô '.($r['slot']+1).' · ID '.$r['id']) ?></option><?php endforeach;?></select></label><button class="btn secondary">Mở thông số</button></form><?php if(!$snapshot['rows']):?><p>Nhân vật chưa có trang bị hoặc pet.</p><?php endif;endif;?>
<?php endif;?></section>
<?php if($selected):$data=$mode==='mount'?$selected:$selected['data'];?>
<section class="panel" id="asset-edit"><div class="asset-heading"><div><p class="muted"><?= $mode==='mount'?'Thú cưỡi dùng chung':h($player.' · '.$selected['category']) ?></p><h2><?= h($selected['name']) ?></h2></div><span class="tag"><?= h($mode==='mount'?$selected['key']:'ID '.$selected['id']) ?></span></div>
<form method="post" data-live-submit data-confirm="<?= $mode==='mount'?'Áp dụng thông số này cho mọi nhân vật dùng loại thú cưỡi đã chọn?':'Lưu thông số mới cho món đã chọn? Hệ thống lưu bản gốc trước khi thay đổi.' ?>">
<?php live_fields($mode==='mount'?'mount_stats_save':'asset_edit',$connection);?><input type="hidden" name="revision" value="<?= h(is_post()?input('revision'):$snapshot['revision']) ?>"><input type="hidden" name="player" value="<?= h($player) ?>">
<?php if($mode==='mount'):?>
<div class="asset-fields"><?php foreach($mountLabels as $k=>$label):?><label class="field"><span><?= h($label) ?></span><input name="<?= h($k) ?>" type="number" min="0" max="20000000" step="0.01" required value="<?= h(is_post()?input($k):number_format($data[$k]/100,2,'.','')) ?>"></label><?php endforeach;asset_number_field('mp_interval_ms','Chu kỳ hồi MP (mili giây)',$data['mp_interval_ms'],1000,3600000);?></div><label class="asset-check"><input type="checkbox" name="can_attack" value="1" <?= (is_post()?input('can_attack')==='1':$data['can_attack'])?'checked':'' ?>> Cho phép đánh khi đang cưỡi</label>
<?php asset_option_fields($catalog,$data['options'],'option','Thuộc tính cộng thêm cho người cưỡi');?>
<?php else:?>
<input type="hidden" name="kind" value="<?= h($selected['kind']) ?>"><input type="hidden" name="slot" value="<?= (int)$selected['slot'] ?>"><input type="hidden" name="fingerprint" value="<?= h(is_post()?input('fingerprint'):$selected['fingerprint']) ?>">
<div class="asset-fields"><?php asset_number_field('level',$selected['kind']==='pet'?'Cấp pet':'Cấp yêu cầu',$data['level'],1,139);asset_number_field('color','Phẩm chất (0–5)',$data['color'],0,5);
if($selected['kind']==='pet'){foreach(['grown'=>'Độ trưởng thành','maxgrown'=>'Trưởng thành tối đa','point1'=>'Điểm sức mạnh','point2'=>'Điểm khéo léo','point3'=>'Điểm thể lực','point4'=>'Điểm tinh thần','maxpoint'=>'Điểm tối đa mỗi loại','exp'=>'EXP pet'] as $k=>$label)asset_number_field($k,$label,$data[$k],$k==='maxgrown'?1:0,$k==='exp'?9000000000000000:32767);}
else{foreach(['clazz'=>['Lớp nhân vật (0–4)',0,4],'tier'=>['Cường hóa / bậc mề đay',0,15],'star_rank'=>['Bậc Tinh Tú (đồ khác = 0)',0,9],'wing_count'=>['Số lượt kích hoạt cánh (đồ khác = 0)',0,1000000]] as $k=>[$label,$min,$max])asset_number_field($k,$label,$data[$k],$min,$max);}
$expiry=$data['expiry_date']>0?(new DateTimeImmutable('@'.intdiv($data['expiry_date'],1000)))->setTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))->format('Y-m-d\TH:i'):'';?>
<label class="field"><span>Hạn sử dụng (giờ Việt Nam)</span><input type="datetime-local" name="expiry" value="<?= h(is_post()?input('expiry'):$expiry) ?>"><small>Để trống = vĩnh viễn.</small></label></div>
<?php if($selected['kind']!=='pet'):?><label class="asset-check"><input type="checkbox" name="locked" value="1" <?= (is_post()?input('locked')==='1':$data['locked'])?'checked':'' ?>> Khóa trang bị</label><p class="muted">Thuộc tính nhập là giá trị gốc ở cường hóa +0; game tính thêm theo cường hóa/bậc mề đay. Mề đay có phẩm chất tối đa 4. Mã vật phẩm và hình dạng được giữ theo món đã chọn.</p><?php endif;
asset_option_fields($catalog,$data['options'],'option',$selected['kind']==='pet'?'Thuộc tính gốc của pet':'Thuộc tính trang bị',$selected['kind']==='pet');
if($selected['kind']==='pet'){?><p class="muted">Thuộc tính gốc dùng theo cơ chế chiến đấu/tăng điểm của pet. Mục bên dưới cộng thêm cho nhân vật khi pet đi theo và còn hạn. Pet đang ấp cần hoàn tất ấp theo game.</p><?php asset_option_fields($catalog,$data['owner_options'],'owner','Thuộc tính cộng thêm cho chủ nhân');}
endif;?>
<label class="field"><span>Lý do chỉnh</span><textarea name="reason" minlength="3" maxlength="500" required placeholder="Ví dụ: cân bằng trang bị sự kiện"><?= h(is_post()?input('reason'):'') ?></textarea></label>
<?php live_password_field();?><button type="submit" <?= $schemaError?'disabled':'' ?>>Lưu thông số</button><a class="btn secondary" href="<?= h($_SERVER['REQUEST_URI']) ?>">Tải lại dữ liệu mới nhất</a>
</form>
<?php if($mode==='mount'&&$selected['custom']):?><details class="asset-reset"><summary>Khôi phục thông số thú cưỡi mặc định</summary><form method="post" data-confirm="Khôi phục toàn bộ thông số mặc định của loại thú cưỡi này?"><?php live_fields('mount_stats_reset',$connection);?><input type="hidden" name="revision" value="<?= h($snapshot['revision']) ?>"><input type="hidden" name="reason" value="Khôi phục thông số thú cưỡi mặc định"><?php live_password_field();?><button class="btn secondary">Khôi phục mặc định</button></form></details><?php endif;?></section>
<?php endif;endif;?>
<section class="panel"><h2>20 bản lưu trang bị & pet gần nhất</h2><p class="muted">Mỗi lần chỉnh lưu toàn bộ trang bị và pet trước/sau trong cùng giao dịch. Tải JSON để đối chiếu khi cần.</p><div class="table-wrap"><table><thead><tr><th>Thời gian</th><th>Nhân vật</th><th>Vị trí</th><th>Lý do</th><th>Bản gốc</th></tr></thead><tbody><?php foreach($history as $r):?><tr><td><?= h($r['created_at']) ?></td><td><?= h($r['player_name']) ?></td><td><?= h($r['kind'].' · '.($r['slot']+1)) ?></td><td><?= h($r['reason']) ?></td><td><a href="<?= h(url('admin/asset-backup.php?id='.$r['request_id'])) ?>">Tải JSON</a></td></tr><?php endforeach;if(!$history):?><tr><td colspan="5">Chưa có lần chỉnh nào.</td></tr><?php endif;?></tbody></table></div></section>
<?php require dirname(__DIR__).'/app/admin_footer.php';?>
