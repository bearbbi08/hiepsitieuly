<?php
require dirname(__DIR__) . '/app/admin_init.php';
require dirname(__DIR__) . '/app/live_game.php';
$error = ''; $connection = null; $connectError = '';
if (is_post()) {
    check_csrf();
    try {
        $action = input('action'); $revision = input('revision');
        if (!preg_match('/^[a-f0-9]{64}$/D', $revision)) throw new InvalidArgumentException('Tải lại trang để lấy phiên shop mới.');
        $params = ['revision'=>$revision]; $target = 'shop_coin';
        if ($action === 'shop_upsert') {
            $id = live_number('item_id',0,32767,'ID vật phẩm');
            if (!gift_item(3,$id)) throw new InvalidArgumentException('Không tìm thấy trang bị trong database.');
            $price = live_number('price',1,2147483647,'Giá Coin');
            $color = input('color');
            if (!preg_match('/^-?[0-9]{1,3}$/D',$color) || (int)$color < -128 || (int)$color > 127) throw new InvalidArgumentException('Màu phải là số nguyên từ -128 đến 127 theo server gốc.');
            $ops = input('options'); $options = $ops === '' ? null : json_decode($ops,true);
            if ($ops !== '' && (json_last_error() !== JSON_ERROR_NONE || !is_array($options) || array_values($options) !== $options || count($options)>64)) throw new InvalidArgumentException('Thuộc tính cần JSON dạng [[ID,giá trị]], tối đa 64 dòng.');
            if ($options !== null) foreach ($options as $op) if (!is_array($op) || array_keys($op)!==[0,1] || !is_int($op[0]) || !is_int($op[1]) || $op[0]<-128 || $op[0]>127 || $op[1]<-2147483648 || $op[1]>2147483647) throw new InvalidArgumentException('Mỗi thuộc tính gồm ID byte và giá trị số nguyên 32 bit.');
            $mode = input('mode'); if (!in_array($mode,['add','edit'],true)) throw new InvalidArgumentException('Thao tác shop không hợp lệ.');
            $params += ['item_id'=>$id,'price'=>$price,'color'=>(int)$color,'options'=>$options,'mode'=>$mode]; $target = 'shop_coin:' . $id;
        } elseif ($action === 'shop_remove') {
            $params['item_id'] = live_number('item_id',0,32767,'ID vật phẩm'); $target = 'shop_coin:' . $params['item_id'];
        } elseif ($action === 'shop_toggle') {
            if (!in_array(input('enabled'),['0','1'],true)) throw new InvalidArgumentException('Trạng thái shop không hợp lệ.');
            $params['enabled'] = input('enabled') === '1';
        } else throw new InvalidArgumentException('Thao tác không hợp lệ.');
        $message = live_submit($action,$params,$target); flash($message, strpos($message,'chưa rõ')!==false?'warn':'success'); redirect('admin/shop-coin.php');
    } catch (InvalidArgumentException | RuntimeException $e) { $error = $e->getMessage(); }
}
try { $connection = live_read('/v1/shop'); } catch (Throwable $e) { $connectError=$e->getMessage(); }
$shop = $connection['shop'] ?? null; $edit = null;
$editId = is_string($_GET['edit']??null) ? $_GET['edit'] : '';
if ($shop && digits($editId)) foreach ($shop['items'] as $row) if ((string)$row['id']===$editId) $edit=$row;
$pageTitle='Quản lý shop Coin'; $pageDescription='Thêm, sửa giá và bật / tắt cửa hàng Coin trong game.'; $adminPage='shop-coin.php';
$pageStyles=['public/live-admin.css?v=1']; $pageScripts=['public/live-admin.js?v=1'];
require dirname(__DIR__) . '/app/admin_header.php';
if ($error) echo '<div class="alert error" role="alert">'.h($error).'</div>';
live_connection($connection,$connectError); live_recent();
?>
<?php if ($shop): ?>
<section class="panel live-toolbar"><div><h2>Cửa hàng Coin</h2><p class="section-note"><?= count($shop['items']) ?> trang bị · Đọc từ bộ nhớ game, lưu tại <code>data/shop_coin.json</code>.</p><span class="tag <?= $shop['enabled']?'ok':'warn' ?>"><?= $shop['enabled']?'Đang mở':'Đang đóng' ?></span></div><form method="post" data-confirm="Xác nhận đổi trạng thái shop Coin trong game?"><?php live_fields('shop_toggle',$connection); ?><input type="hidden" name="revision" value="<?= h($shop['revision']) ?>"><input type="hidden" name="enabled" value="<?= $shop['enabled']?'0':'1' ?>"><?php live_password_field(); ?><button class="<?= $shop['enabled']?'danger':'' ?>"><?= $shop['enabled']?'Đóng shop Coin':'Mở shop Coin' ?></button></form></section>
<section class="panel" id="edit-item"><div class="live-heading"><div><h2><?= $edit?'Sửa trang bị #'.(int)$edit['id']:'Thêm trang bị vào shop' ?></h2><p class="section-note">Áp dụng ngay; người chơi mở lại shop để xem thay đổi.</p></div><?php if ($edit): ?><a class="btn secondary" href="<?= h(url('admin/shop-coin.php#edit-item')) ?>">+ Thêm item mới</a><?php endif; ?></div>
<form method="post" data-confirm="Lưu trang bị và giá Coin vào cửa hàng game?" data-live-submit><?php live_fields('shop_upsert',$connection); ?><input type="hidden" name="revision" value="<?= h($shop['revision']) ?>"><input type="hidden" name="mode" value="<?= $edit?'edit':'add' ?>">
<?php if ($edit): ?><input type="hidden" name="item_id" value="<?= (int)$edit['id'] ?>"><p><strong><?= h($edit['name']) ?></strong> · ID <?= (int)$edit['id'] ?></p><?php else: live_item_picker(3,'',false); endif; ?>
<div class="split"><label class="field"><span>Giá Coin</span><input type="number" name="price" min="1" max="2147483647" required value="<?= $edit?(int)$edit['price']:1000 ?>"></label><label class="field"><span>Mã màu của server</span><input type="number" name="color" min="-128" max="127" required value="<?= $edit?(int)$edit['color']:0 ?>"><small>Giữ mã hiện tại khi sửa; server gốc dùng giá trị byte.</small></label></div>
<details class="live-options"><summary>Thuộc tính trang bị (nâng cao)</summary><label class="field"><span>Danh sách [ID thuộc tính, giá trị]</span><textarea name="options" rows="4" maxlength="12000" placeholder="Để trống = thuộc tính gốc của trang bị"><?= $edit?h(json_encode($edit['options'],JSON_UNESCAPED_UNICODE)):'' ?></textarea><small>Để trống lấy thuộc tính mặc định. Nhập <code>[]</code> tạo món không có thuộc tính; giữ nguyên JSON khi chỉ đổi giá.</small></label></details>
<?php live_password_field(); ?><button type="submit"><?= $edit?'Lưu thay đổi':'Thêm vào shop Coin' ?></button></form>
<?php if ($edit): ?><form method="post" class="live-delete" data-confirm="Xóa trang bị này khỏi danh sách bán Coin? Vật phẩm người chơi đã mua vẫn giữ nguyên."><?php live_fields('shop_remove',$connection); ?><input type="hidden" name="revision" value="<?= h($shop['revision']) ?>"><input type="hidden" name="item_id" value="<?= (int)$edit['id'] ?>"><?php live_password_field(); ?><button class="danger">Xóa khỏi shop Coin</button></form><?php endif; ?></section>
<section class="panel"><h2>Danh sách bán</h2><label class="field"><span>Lọc item trong shop</span><input type="search" data-live-table-search placeholder="Tên hoặc ID trong danh sách bên dưới…"></label><div class="table-wrap"><table data-live-table><thead><tr><th>ID</th><th>Trang bị</th><th>Giá Coin</th><th>Màu</th><th>Thuộc tính</th><th></th></tr></thead><tbody><?php foreach ($shop['items'] as $item): ?><tr><td><?= (int)$item['id'] ?></td><td><?= h($item['name']) ?></td><td><?= number_format((int)$item['price']) ?></td><td><?= (int)$item['color'] ?></td><td><details><summary><?= count($item['options']) ?> dòng</summary><code><?= h(json_encode($item['options'],JSON_UNESCAPED_UNICODE)) ?></code></details></td><td><a href="<?= h(url('admin/shop-coin.php?edit='.(int)$item['id'].'#edit-item')) ?>">Sửa / Xóa</a></td></tr><?php endforeach; ?><?php if (!$shop['items']): ?><tr><td colspan="6" class="empty">Shop chưa có trang bị. Thêm món đầu tiên ở phía trên.</td></tr><?php endif; ?></tbody></table></div><p class="muted">Cầu nối sao lưu file shop trước mỗi thay đổi. Giá sử dụng Coin của game gốc.</p></section>
<?php endif; require dirname(__DIR__) . '/app/admin_footer.php'; ?>
