<?php
require dirname(__DIR__) . '/app/admin_init.php'; require dirname(__DIR__) . '/app/live_game.php'; live_schema(); $error='';
if (is_post()) { check_csrf(); try {
    $id=input('request_id'); if (!preg_match('/^[a-f0-9-]{36}$/D',$id)) throw new InvalidArgumentException('Mã lệnh không hợp lệ.');
    $row=one('SELECT * FROM web_live_commands WHERE request_id=?',[$id]); if (!$row) throw new InvalidArgumentException('Không tìm thấy lệnh.');
    if (input('action')==='check') {
        $data=live_read('/v1/commands/'.$id); live_record($id,$data['command']); flash('Đã kiểm tra lại kết quả lệnh; không gửi lại thao tác.','info');
    } elseif (input('action')==='review') {
        if (!in_array($row['status'],['pending','unknown'],true) || input('reviewed')!=='1') throw new InvalidArgumentException('Chỉ xác nhận sau khi đã kiểm tra kết quả thực tế trong game.');
        live_password();
        db()->beginTransaction();
        try { query("UPDATE web_live_commands SET status='reviewed',updated_at=NOW() WHERE request_id=? AND status IN ('pending','unknown')",[$id]); audit('live_reviewed',$id,['previous_status'=>$row['status'],'checked_in_game'=>true]); db()->commit(); }
        catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
        flash('Đã ghi nhận bạn kiểm tra kết quả trong game. Lệnh cũ không được gửi lại.','info');
    } else throw new InvalidArgumentException('Thao tác không hợp lệ.');
    redirect('admin/live-commands.php');
} catch (InvalidArgumentException | RuntimeException $e) { $error=$e->getMessage(); } }
$rows=query('SELECT * FROM web_live_commands ORDER BY created_at DESC,request_id DESC LIMIT 150')->fetchAll();
$labels=['pending'=>'Đang chờ / cần kiểm tra','unknown'=>'Chưa rõ kết quả','done'=>'Đã thực hiện','failed'=>'Bị từ chối','reviewed'=>'Đã kiểm tra trong game'];
$actions=['shop_upsert'=>'Lưu shop Coin','shop_remove'=>'Xóa item shop','shop_toggle'=>'Mở / đóng shop','buff_item'=>'Buff vật phẩm','player_wallet'=>'Cấp / Thu hồi Vàng Ngọc','battle_settings'=>'Lưu lịch chiến trường','battle_open'=>'Mở đăng ký','battle_start'=>'Bắt đầu chiến trường','battle_finish'=>'Kết thúc chiến trường','memory_gc'=>'Dọn bộ nhớ','medal_drop_save'=>'Lưu rơi nguyên liệu mề đay','medal_drop_reset'=>'Khôi phục rơi nguyên liệu','boss_spawn_save'=>'Lưu cấu hình Boss','boss_spawn_reset'=>'Khôi phục cấu hình Boss'];
$pageTitle='Nhật ký lệnh game'; $pageDescription='Theo dõi kết quả và kiểm tra các lệnh bị mất phản hồi.'; $adminPage='live-commands.php'; $pageStyles=['public/live-admin.css?v=1']; require dirname(__DIR__) . '/app/admin_header.php';
if ($error) echo '<div class="alert error" role="alert">'.h($error).'</div>'; ?>
<section class="panel"><h2>Lệnh gửi từ web admin</h2><p class="section-note">Mỗi lệnh có mã riêng và chỉ được thực thi một lần. Mất kết nối không đồng nghĩa lệnh thất bại.</p><div class="table-wrap"><table class="live-command-table"><thead><tr><th>Thời gian / Mã lệnh</th><th>Thao tác</th><th>Kết quả</th><th>Kiểm tra</th></tr></thead><tbody>
<?php foreach ($rows as $row): $result=json_decode($row['result_json']??'',true)?:[]; $pending=in_array($row['status'],['pending','unknown'],true); ?>
<tr><td><?= h($row['created_at']) ?><small class="live-id"><?= h($row['request_id']) ?></small></td><td><?= h($actions[$row['action']]??$row['action']) ?><small class="live-id"><?= h($row['target']) ?></small><details><summary>Thông tin đã gửi</summary><pre><?= h(json_encode((json_decode($row['payload_json'],true)?:[])['params']??[],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) ?></pre></details></td><td><span class="tag <?= $row['status']==='done'?'ok':($pending?'warn':'') ?>"><?= h($labels[$row['status']]??$row['status']) ?></span><p><?= h($result['message']??'Chưa nhận được kết quả từ game.') ?></p></td><td><?php if ($pending): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="check"><input type="hidden" name="request_id" value="<?= h($row['request_id']) ?>"><button class="secondary small">Kiểm tra kết quả</button></form><details class="live-review"><summary>Đã kiểm tra trực tiếp?</summary><form method="post" data-confirm="Bạn đã đối chiếu kết quả thực tế trong game? Lệnh cũ không được gửi lại."><?= csrf_field() ?><input type="hidden" name="action" value="review"><input type="hidden" name="request_id" value="<?= h($row['request_id']) ?>"><label class="check"><input type="checkbox" name="reviewed" value="1" required>Tôi đã đối chiếu số dư, hành trang hoặc trạng thái trong game</label><?php live_password_field(); ?><button class="secondary small">Ghi nhận đã kiểm tra</button></form></details><?php else: ?>—<?php endif; ?></td></tr><?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="4" class="empty">Chưa có lệnh quản trị game.</td></tr><?php endif; ?></tbody></table></div><p class="muted">Hiển thị 150 lệnh gần nhất. Với lệnh buff chưa rõ kết quả, hệ thống chặn buff tiếp cùng nhân vật cho đến khi kiểm tra. Không xóa thư mục <code>data/web_admin/requests</code> của game.</p></section>
<?php require dirname(__DIR__) . '/app/admin_footer.php'; ?>
