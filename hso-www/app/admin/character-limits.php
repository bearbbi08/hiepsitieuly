<?php
require dirname(__DIR__).'/app/admin_init.php';
require dirname(__DIR__).'/app/live_game.php';
if(!function_exists('character_limit_display')){
function character_limit_display(?int $value,bool $percent): string {
    if($value===null)return '—';
    return $percent?number_format($value/100,2,',','.') . '%':number_format($value,0,',','.');
}
function character_limit_input(int $value,bool $percent): string {return $percent?number_format($value/100,2,'.',''):(string)$value;}
function character_limit_params(array $rows): array {
    $action=input('action');if(!in_array($action,['character_limit_save','character_limit_reset'],true))throw new InvalidArgumentException('Thao tác giới hạn không hợp lệ.');
    $key=input('key');$row=null;foreach($rows as $r)if(($r['key']??'')===$key)$row=$r;
    if(!$row)throw new InvalidArgumentException('Chọn thuộc tính hợp lệ từ danh sách.');
    $revision=input('revision');if(!preg_match('/\A[a-f0-9]{64}\z/D',$revision))throw new InvalidArgumentException('Tải lại trang để lấy cấu hình mới nhất.');
    $params=['key'=>$key,'revision'=>$revision];if($action==='character_limit_reset')return $params;
    $raw=input('maximum');
    if($row['percent']){
        if(!preg_match('/\A([0-9]{1,8})(?:[.,]([0-9]{1,2}))?\z/D',$raw,$m))throw new InvalidArgumentException('Nhập % không âm, tối đa 2 chữ số thập phân.');
        $maximum=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }else{
        if(!preg_match('/\A[0-9]{1,10}\z/D',$raw))throw new InvalidArgumentException('Giới hạn dạng số cần là số nguyên.');
        $maximum=(int)$raw;
    }
    if($maximum<(int)$row['min']||$maximum>(int)$row['hard_max'])throw new InvalidArgumentException('Giới hạn nằm ngoài khoảng game hỗ trợ.');
    $params['maximum']=$maximum;return $params;
}
}

$error='';$connection=null;$connectError='';$stats=null;$statsError='';$rows=[];
try{
    $connection=live_read('/v1/character-limits');
    if(($connection['percent_limits_version']??0)!==2)throw new RuntimeException('Game còn dùng bộ giới hạn % cũ. Chép JAR bỏ trần 100% mới và restart game một lần.');
    if(($connection['character_limits_version']??0)!==1||!is_array($connection['character_limits']['rows']??null))throw new RuntimeException('Cần cập nhật JAR giới hạn thuộc tính và restart game một lần.');
    $rows=$connection['character_limits']['rows'];
    if(!preg_match('/\A[a-f0-9]{64}\z/D',(string)($connection['character_limits']['revision']??'')))throw new RuntimeException('Phản hồi giới hạn không đầy đủ. Cập nhật JAR mới.');
    foreach($rows as $r){
        if(!is_array($r))throw new RuntimeException('Danh sách giới hạn không hợp lệ.');
        foreach(['key','name','unit'] as $field)if(!is_string($r[$field]??null))throw new RuntimeException('Thiếu dữ liệu giới hạn.');
        foreach(['percent','custom'] as $field)if(!is_bool($r[$field]??null))throw new RuntimeException('Thiếu kiểu giới hạn.');
        foreach(['maximum','min','hard_max'] as $field)if(!is_int($r[$field]??null))throw new RuntimeException('Thiếu giá trị giới hạn.');
    }
}catch(Throwable $e){$rows=[];$connection=null;$connectError=$e->getMessage();}
if(is_post()){
    check_csrf();
    try{
        if(!$connection)throw new RuntimeException('Chưa kết nối được bộ giới hạn thuộc tính trong game.');
        $params=character_limit_params($rows);$message=live_submit(input('action'),$params,'character_limit:'.$params['key']);
        flash($message,strpos($message,'chưa rõ')!==false?'warn':'success');redirect('admin/character-limits.php?key='.rawurlencode($params['key']).'#limit-edit');
    }catch(PDOException $e){error_log('[Character limits] '.$e->getMessage());$error='Chưa lưu được nhật ký. Kiểm tra Nhật ký lệnh game trước khi thao tác lại.';}
    catch(InvalidArgumentException|RuntimeException $e){$error=$e->getMessage();}
}
$key=is_post()?input('key'):($_GET['key']??'hp_max');if(!is_string($key))$key='hp_max';
$selected=null;foreach($rows as $row)if($row['key']===$key)$selected=$row;
if(!$selected&&$rows){$selected=$rows[0];$key=$selected['key'];}
$player=$_GET['player']??'';if(!is_string($player))$player='';$players=[];
if($connection){
    try{$players=live_read('/v1/players')['players']??[];}catch(Throwable $e){}
    if($player!=='')try{
        if(!preg_match('/\A[a-zA-Z0-9]{1,100}\z/D',$player))throw new InvalidArgumentException('Tên nhân vật không hợp lệ.');
        $stats=live_read('/v1/character-stats/'.$player)['character_stats']??null;
        if(!is_array($stats)||!is_array($stats['rows']??null)||!is_string($stats['name']??null)||!isset($stats['level'],$stats['hp'],$stats['hp_max'],$stats['mp'],$stats['mp_max'],$stats['dead']))throw new RuntimeException('Chưa có dữ liệu nhân vật.');
    }catch(Throwable $e){$stats=null;$statsError=$e->getMessage();}
}
$values=[];foreach($stats['rows']??[] as $r)if(is_array($r)&&is_string($r['key']??null)&&isset($r['raw'],$r['effective']))$values[$r['key']]=$r;
$query=$_GET['q']??'';if(!is_string($query))$query='';$query=substr($query,0,100);
$onlyPercent=($_GET['percent']??'')==='1';$visible=array_filter($rows,fn($row)=>(!$onlyPercent||$row['percent'])&&($query===''||stripos($row['name'],$query)!==false||stripos($row['key'],$query)!==false));
$draft=is_post()&&input('action')==='character_limit_save';
$pageTitle='Giới hạn thuộc tính';$pageDescription='Thiết lập mức trần, theo dõi thuộc tính nhân vật và bảo vệ HP/MP hiện tại.';$adminPage='character-limits.php';
$pageStyles=['public/live-admin.css?v=2','public/character-limits.css?v=1'];$pageScripts=['public/live-admin.js?v=2'];
(static function() use($pageTitle,$pageDescription,$adminPage,$pageStyles,$pageScripts,$currentAdmin){require dirname(__DIR__).'/app/admin_header.php';})();
if($error)echo '<div class="alert error" role="alert">'.h($error).'</div>';
live_connection($connection,$connectError);echo '<p><a href="'.h(url('admin/live-commands.php')).'">Nhật ký lệnh game →</a></p>';
?>
<div class="alert info"><strong>Admin tự đặt giới hạn cho từng thuộc tính, kể cả trên 100%.</strong> Mặc định không còn trần cứng 100%. Các mức admin đã lưu riêng được giữ; có thể chỉnh lại hoặc khôi phục mặc định. HP/MP hiện tại chỉ được hồi hoặc hút tới mức tối đa; khi đã đầy, lượng thực cộng bằng 0. Khi bị mất HP/MP, nhân vật mới được hồi bù phần còn thiếu.</div>
<?php if($connection&&$selected):?>
<div class="limit-summary"><span><strong><?= count($rows) ?></strong> thuộc tính số</span><span><strong><?= count(array_filter($rows,fn($r)=>$r['percent'])) ?></strong> thuộc tính %</span><span><strong><?= count(array_filter($rows,fn($r)=>$r['custom'])) ?></strong> giới hạn tùy chỉnh</span><span><strong><?= number_format((int)($connection['character_limits']['corrected_vitals']??0)) ?></strong> lượt sửa HP/MP vượt khoảng từ khi game chạy</span></div>
<div class="admin-grid"><section class="panel" id="limit-edit"><h2>Điều chỉnh giới hạn</h2>
<form method="get"><label class="field"><span>Thuộc tính</span><select name="key"><?php foreach($rows as $r):?><option value="<?= h($r['key']) ?>" <?= $r['key']===$key?'selected':'' ?>><?= h($r['name'].' · '.$r['unit']) ?></option><?php endforeach;?></select></label><button type="submit" class="btn secondary">Chọn thuộc tính</button></form>
<div class="hr"></div><h3><?= h($selected['name']) ?></h3><p class="muted">Đang áp dụng: <strong><?= h(character_limit_display((int)$selected['maximum'],$selected['percent'])) ?></strong> · <?= $selected['custom']?'Admin đã điều chỉnh':'Mặc định' ?></p>
<form method="post" data-live-submit data-confirm="Áp dụng mức trần mới cho các nhân vật? HP/MP vượt trần sẽ được đưa về mức tối đa mới."><?php live_fields('character_limit_save',$connection);?><input type="hidden" name="key" value="<?= h($key) ?>"><input type="hidden" name="revision" value="<?= h($connection['character_limits']['revision']) ?>">
<label class="field"><span>Giới hạn tối đa (<?= h($selected['unit']) ?>)</span><input type="number" name="maximum" required min="<?= h(character_limit_input((int)$selected['min'],$selected['percent'])) ?>" max="<?= h(character_limit_input((int)$selected['hard_max'],$selected['percent'])) ?>" step="<?= $selected['percent']?'0.01':'1' ?>" value="<?= h($draft?str_replace(',','.',input('maximum')):character_limit_input((int)$selected['maximum'],$selected['percent'])) ?>"><small>Khoảng: <?= h(character_limit_display((int)$selected['min'],$selected['percent'])) ?> đến <?= h(character_limit_display((int)$selected['hard_max'],$selected['percent'])) ?>. <?= $selected['percent']?'Nhập % hiển thị; hệ thống tự đổi sang đơn vị game.':'Nhập số nguyên; mặc định dùng mức an toàn kỹ thuật, admin có thể hạ theo cân bằng game.' ?></small></label>
<?php live_password_field();?><button type="submit">Lưu giới hạn</button></form>
<?php if($selected['custom']):?><form method="post" class="live-delete" data-confirm="Khôi phục mức mặc định cho thuộc tính này? Thuộc tính % không còn bị ép về 100%."><?php live_fields('character_limit_reset',$connection);?><input type="hidden" name="key" value="<?= h($key) ?>"><input type="hidden" name="revision" value="<?= h($connection['character_limits']['revision']) ?>"><?php live_password_field();?><button class="btn secondary" type="submit">Khôi phục giới hạn mặc định</button></form><?php endif;?>
<p class="muted">Áp dụng trực tiếp khi lưu, giữ sau restart. Trang bị và điểm gốc được giữ để admin có thể điều chỉnh lại mức trần. Thay đổi có xác nhận mật khẩu và nhật ký lệnh game.</p></section>
<section class="panel"><h2>Theo dõi nhân vật online</h2><form method="get"><input type="hidden" name="key" value="<?= h($key) ?>"><label class="field"><span>Nhân vật</span><select name="player" required><option value="">Chọn nhân vật đang online</option><?php foreach($players as $p):?><option value="<?= h($p['name']) ?>" <?= $p['name']===$player?'selected':'' ?>><?= h($p['name']) ?> · Cấp <?= (int)$p['level'] ?></option><?php endforeach;?></select></label><button type="submit" class="btn secondary">Lấy số liệu nhân vật</button></form>
<?php if($statsError):?><p class="alert warn"><?= h($statsError) ?></p><?php endif;?>
<?php if($stats):?><h3><?= h($stats['name']) ?> · Cấp <?= (int)$stats['level'] ?></h3><div class="limit-vitals"><p><span>HP</span><strong><?= number_format((int)$stats['hp']) ?> / <?= number_format((int)$stats['hp_max']) ?></strong></p><p><span>MP</span><strong><?= number_format((int)$stats['mp']) ?> / <?= number_format((int)$stats['mp_max']) ?></strong></p></div><p class="muted"><?= $stats['dead']?'Nhân vật đang chết; hồi phục không tự hồi sinh.':'Nhân vật đang hoạt động.' ?> Số liệu tại lúc bấm lấy, xem trước/sau giới hạn trong bảng dưới.</p><?php else:?><p class="muted">Chọn nhân vật online để đối chiếu giá trị tính trước giới hạn với giá trị có hiệu lực. Chưa chọn sẽ hiển thị dấu —.</p><?php endif;?>
<p class="muted">Bộ bảo vệ tự sửa HP/MP vượt khoảng khi nhân vật cập nhật, hồi phục hoặc gửi thông tin chiến đấu. Khi hạ mức tối đa, HP/MP đang có được cắt theo mức mới; khi tăng trần sẽ không tự nạp đầy.</p><p class="muted">Mục ký hiệu, lỗ khảm và chức năng vật phẩm không phải thuộc tính số sẽ không nằm trong danh sách. Đơn vị thời gian giữ đúng đơn vị gốc của game.</p></section></div>
<section class="panel"><h2>Thuộc tính và mức trần đang áp dụng</h2><form method="get" class="limit-filter"><input type="hidden" name="key" value="<?= h($key) ?>"><input type="hidden" name="player" value="<?= h($player) ?>"><label class="field"><span>Tìm thuộc tính</span><input name="q" maxlength="100" value="<?= h($query) ?>" placeholder="Tên hoặc mã thuộc tính"></label><label class="limit-checkbox"><input type="checkbox" name="percent" value="1" <?= $onlyPercent?'checked':'' ?>> Chỉ hiển thị thuộc tính %</label><button class="btn secondary" type="submit">Lọc danh sách</button></form>
<div class="table-wrap"><table><thead><tr><th>Thuộc tính</th><th>Giới hạn</th><th>Trước giới hạn</th><th>Đang áp dụng</th><th></th></tr></thead><tbody><?php foreach($visible as $r):$v=$values[$r['key']]??null;?><tr><td><?= h($r['name']) ?><small class="limit-key"><?= h($r['key'].' · '.$r['unit']) ?></small></td><td><?= h(character_limit_display((int)$r['maximum'],$r['percent'])) ?><?php if($r['custom']):?><small class="limit-key">Admin điều chỉnh</small><?php endif;?></td><td><?= h(character_limit_display($v===null?null:(int)$v['raw'],$r['percent'])) ?></td><td><span class="<?= !empty($v['limited'])?'limit-capped':'' ?>"><?= h(character_limit_display($v===null?null:(int)$v['effective'],$r['percent'])) ?></span><?php if(!empty($v['limited'])):?><small class="limit-key">Đã áp mức trần</small><?php endif;?></td><td><a href="<?= h(url('admin/character-limits.php?key='.rawurlencode($r['key']).'&player='.rawurlencode($player).'#limit-edit')) ?>">Chỉnh</a></td></tr><?php endforeach;?><?php if(!$visible):?><tr><td colspan="5">Không có thuộc tính phù hợp bộ lọc.</td></tr><?php endif;?></tbody></table></div></section>
<?php endif;require dirname(__DIR__).'/app/admin_footer.php';?>
