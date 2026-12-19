<?php
require dirname(__DIR__) . '/app/admin_init.php';
require dirname(__DIR__) . '/app/live_game.php';
require dirname(__DIR__) . '/app/buff_options.php';
require dirname(__DIR__) . '/app/buff_equipment.php';
require dirname(__DIR__) . '/app/equipment_reclaim.php';
require dirname(__DIR__) . '/app/player_wallet.php';
$reclaimSchemaError='';try{reclaim_schema();}catch(Throwable $e){error_log('[Reclaim schema] '.$e->getMessage());$reclaimSchemaError='Chưa đọc/tạo được bảng bản gốc thu hồi. Import WebAdmin/MIGRATION_EQUIPMENT_RECLAIMS.sql vào database game rồi tải lại trang.';}
$error=''; $connection=null; $connectError=''; $optionCatalog=[];
if (is_post()) check_csrf();
try { $connection=live_read('/v1/players'); $optionCatalog=buff_option_catalog($connection); } catch (Throwable $e) { $connectError=$e->getMessage(); }
if (is_post()) {
    try {
        if (input('action') === 'player_wallet') {
            wallet_submit_adjustment();
        }
        if(input('action')==='equipment_reclaim') {
            $params=reclaim_params();$message=live_submit('equipment_reclaim',$params,$params['player']);
            flash($message,strpos($message,'chưa rõ')!==false?'warn':'success');redirect('admin/buff-items.php?scan_player='.rawurlencode($params['player']).'#reclaim-equipment');
        }
        if (input('action')!=='buff_item') throw new InvalidArgumentException('Thao tác không hợp lệ.');
        $params=buff_item_params($connection); $name=$params['player'];
        $message=live_submit('buff_item',$params,$name); flash($message,strpos($message,'chưa rõ')!==false?'warn':'success'); redirect('admin/buff-items.php');
    } catch (PDOException $e) { error_log('[SPARKS buff] '.$e->getMessage()); $error='Chưa ghi được lệnh và nhật ký. Kiểm tra kết quả trong Nhật ký lệnh game trước khi buff tiếp.'; }
      catch (InvalidArgumentException | RuntimeException $e) { $error=$e->getMessage(); }
}
$players=$connection['players']??[];
$buffGroup=is_post() && isset(buff_item_groups()[(int)input('group')])?(int)input('group'):3;
$pageTitle='Buff vật phẩm'; $pageDescription='Cấp vật phẩm, chỉnh số dư Vàng/Ngọc và thu hồi trang bị lỗi.'; $adminPage='buff-items.php';
$optionMode=input('option_mode')==='custom'?'custom':'template';
$pageStyles=['public/live-admin.css?v=2','public/buff-options.css?v=1']; $pageScripts=['public/live-admin.js?v=3','public/buff-equipment.js?v=1','public/buff-options.js?v=2','public/equipment-reclaim.js?v=1']; // The shared header has its own scope: navigation variables must never replace form state.
(static function(string $pageTitle,string $pageDescription,string $adminPage,array $pageStyles,array $pageScripts,array $currentAdmin): void {
    require dirname(__DIR__) . '/app/admin_header.php';
})($pageTitle,$pageDescription,$adminPage,$pageStyles,$pageScripts,$currentAdmin);
if ($error) echo '<div class="alert error" role="alert">'.h($error).'</div>';
live_connection($connection,$connectError); live_recent();
echo '<div class="actions"><a class="btn secondary" href="#player-wallet">Vàng &amp; Ngọc</a>' .
     '<a class="btn secondary" href="#reclaim-equipment">Quét &amp; cưỡng chế thu hồi trang bị</a></div>';
require dirname(__DIR__) . '/app/player_wallet_panel.php';
?>
<?php if ($connection): ?><div class="admin-grid"><section class="panel"><h2>Gửi vật phẩm</h2><p class="section-note">Sử dụng hàm cấp vật phẩm của server; game kiểm tra số ô và giới hạn cộng dồn trước khi cấp.</p>
<?php if (!$players): ?><div class="alert info">Chưa có nhân vật online. Cho nhân vật vào game rồi làm mới trang để buff.</div><?php else: ?>
<form method="post" data-confirm="Xác nhận gửi vật phẩm cho nhân vật đã chọn? Kiểm tra tên, ID và số lượng trước khi tiếp tục." data-live-submit><?php live_fields('buff_item',$connection); ?>
<label class="field"><span>Nhân vật nhận</span><select name="player" required><option value="">— Chọn nhân vật online —</option><?php foreach ($players as $player): ?><option value="<?= h($player['name']) ?>" <?= input('player')===$player['name']?'selected':'' ?>><?= h($player['name']) ?> · Cấp <?= (int)$player['level'] ?> · Map <?= (int)$player['map_id'] ?></option><?php endforeach; ?></select></label>
<?php live_item_picker($buffGroup,input('item_id'),true,buff_item_groups()); ?>
<div class="split"><label class="field"><span>Số lượng</span><input type="number" name="quantity" required min="1" max="<?= buff_is_equipment($buffGroup)?100:32000 ?>" value="<?= h(input('quantity')?:'1') ?>" data-live-quantity></label><label class="field" data-equipment-only data-buff-tier-field><span>Cường hóa trang bị</span><input type="number" name="tier" min="0" max="15" required value="<?= h(input('tier')?:'0') ?>"><small>+0 đến +15; chỉ áp dụng cho trang bị.</small></label></div>
<section class="live-options" data-buff-special <?= !in_array($buffGroup,[8,9],true)?'hidden':'' ?>>
<h3>Cấp bậc và phẩm chất</h3>
<div class="split"><label class="field"><span data-buff-rank-label><?= $buffGroup===9?'Bậc mề đay':'Cấp Tinh Tú' ?></span><select name="rank" data-buff-rank><?php for($rank=0;$rank<=($buffGroup===9?15:9);$rank++): ?><option value="<?= $rank ?>" <?= (input('rank')?:'0')===(string)$rank?'selected':'' ?>>Cấp <?= $rank ?></option><?php endfor; ?></select></label>
<label class="field"><span>Phẩm chất</span><select name="color" data-buff-color><?php foreach(gift_colors($buffGroup) as $color=>$label): ?><option value="<?= $color ?>" <?= (input('color')!==''?input('color'):'4')===(string)$color?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select></label></div>
<label class="field" data-buff-clazz-field <?= $buffGroup!==8?'hidden':'' ?>><span>Lớp cho đồ dùng chung</span><select name="clazz" data-buff-clazz><?php foreach([0=>'Chiến binh',1=>'Sát thủ',2=>'Pháp sư',3=>'Xạ thủ'] as $clazz=>$label): ?><option value="<?= $clazz ?>" <?= (input('clazz')?:'0')===(string)$clazz?'selected':'' ?>><?= h($label) ?></option><?php endforeach; ?></select><small>Món có lớp riêng vẫn dùng lớp gốc. Lựa chọn này dùng công thức chỉ số cho món dùng chung.</small></label>
<p class="muted">Tinh Tú cấp 0–9, mề đay cấp 0–15. Mặc định tạo chỉ số theo công thức game; chế độ tự chọn thuộc tính bên dưới sẽ thay thế toàn bộ các chỉ số đó.</p>
</section>
<label class="check" data-equipment-only><input type="checkbox" name="locked" value="1" <?= !is_post()||input('locked')==='1'?'checked':'' ?>> Khóa trang bị sau khi nhận</label>
<section class="buff-options" data-buff-options data-equipment-only data-buff-options-ready="<?= $optionCatalog?'1':'0' ?>">
<h3>Thuộc tính trang bị</h3>
<label class="field"><span>Cách cấp thuộc tính</span><select name="option_mode" data-buff-option-mode><option value="template">Giữ thuộc tính gốc của trang bị</option><option value="custom" <?= $optionMode==='custom'?'selected':'' ?> <?= !$optionCatalog?'disabled':'' ?>>Tự chọn thuộc tính và giá trị</option></select></label>
<?php if (!$optionCatalog): ?><p class="alert info">Cập nhật WebAdmin JAR mới và khởi động lại game để mở danh sách thuộc tính tùy chọn. Bạn vẫn có thể buff theo thuộc tính gốc.</p><?php endif; ?>
<fieldset data-buff-option-fields <?= $optionMode!=='custom'||!buff_is_equipment($buffGroup)?'disabled hidden':'' ?>><legend>Danh sách thuộc tính tự chọn</legend><p class="muted">Các dòng bên dưới thay thế toàn bộ thuộc tính gốc của món nhận. Giá trị từ 0 đến 1.000.000, theo đơn vị gốc của server; cường hóa có thể thay đổi chỉ số hiển thị. Tối đa 64 dòng, không chọn trùng thuộc tính.</p>
<div data-buff-option-rows><?php foreach (buff_option_form_rows() as [$optionId,$optionValue]) buff_option_form_row($optionCatalog,$optionId,$optionValue); ?></div>
<button type="button" class="btn secondary" data-buff-option-add>+ Thêm thuộc tính</button><p class="muted buff-option-count" data-buff-option-count role="status"></p>
<template data-buff-option-template><?php buff_option_form_row($optionCatalog); ?></template>
</fieldset><p class="buff-option-summary muted" data-buff-option-summary role="status">Giữ thuộc tính gốc theo ID trang bị đã chọn.</p>
</section>
<p class="live-selection" data-live-selection aria-live="polite">Chọn vật phẩm để xem trước.</p>
<?php live_password_field(); ?><button type="submit">Gửi vật phẩm vào game</button></form><?php endif; ?></section>
<section class="panel"><h2>Nhân vật online <span class="tag"><?= count($players) ?></span></h2><div class="table-wrap"><table><thead><tr><th>Nhân vật</th><th>Cấp</th><th>Map</th></tr></thead><tbody><?php foreach ($players as $player): ?><tr><td><?= h($player['name']) ?></td><td><?= (int)$player['level'] ?></td><td><?= (int)$player['map_id'] ?></td></tr><?php endforeach; ?><?php if (!$players): ?><tr><td colspan="3" class="empty">Chưa có người chơi online.</td></tr><?php endif; ?></tbody></table></div><p class="muted">Trang bị thường giữ thuộc tính gốc. Tinh Tú và mề đay tạo chỉ số theo cấp/phẩm chất đã chọn; chọn Tự chọn thuộc tính để thay bằng các dòng đã nhập. Giới hạn 100 trang bị mỗi lệnh, tổng cộng dồn 32.000 cho item loại 4/7.</p><p class="muted">Nếu mất phản hồi, kiểm tra Nhật ký lệnh game trước khi buff tiếp để tránh cấp trùng.</p></section></div><?php endif; // Keep the scan/history view independent of buff form and navigation loop variables.
(static function(?array $connection,array $players,string $schemaError): void {
    if($schemaError){echo '<div class="alert error" role="alert">'.h($schemaError).'</div>';return;}
    require dirname(__DIR__) . '/app/equipment_reclaim_panel.php';
})($connection,$players,$reclaimSchemaError); require dirname(__DIR__) . '/app/admin_footer.php'; ?>
