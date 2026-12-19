<?php
require dirname(__DIR__).'/app/admin_init.php'; $error='';
if (is_post()) {
    check_csrf();
    try {
        $message=validated_text('maintenance_message',2000); $until=input('maintenance_until');
        if ($until!=='') { $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$until); if (!$date || $date->format('Y-m-d\TH:i')!==$until) throw new InvalidArgumentException('Thời gian dự kiến không hợp lệ.'); }
        $enabled=input('maintenance_enabled')==='1';
        save_settings(['maintenance_enabled'=>$enabled,'maintenance_message'=>$message,'maintenance_until'=>$until],$enabled?'maintenance_on':'maintenance_off');
        flash($enabled?'Đã bật bảo trì website. Admin vẫn truy cập được trang quản trị.':'Đã mở lại website cho người chơi.'); redirect('admin/maintenance.php');
    } catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
}
$s=settings(); $pageTitle='Bảo trì website'; $pageDescription='Chặn các trang người chơi trong thời gian cập nhật.'; $adminPage='maintenance.php'; require dirname(__DIR__).'/app/admin_header.php';
?>
<?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<div class="admin-grid"><section class="panel"><h2>Điều khiển bảo trì</h2><form method="post"><?= csrf_field() ?><label class="toggle-row"><span><strong>Bật bảo trì website</strong><small>Chặn truy cập, đăng ký và đăng nhập người chơi</small></span><input type="checkbox" name="maintenance_enabled" value="1" <?= $s['maintenance_enabled']?'checked':'' ?>></label><label class="field"><span>Thông báo cho người chơi</span><textarea name="maintenance_message" maxlength="2000" required><?= h($s['maintenance_message']) ?></textarea></label><label class="field"><span>Thời gian mở lại dự kiến</span><input type="datetime-local" name="maintenance_until" value="<?= h($s['maintenance_until']) ?>"><small>Giờ Việt Nam. Admin tắt công tắc để mở lại website.</small></label><button type="submit">Lưu trạng thái bảo trì</button></form></section><section class="panel"><h2>Trạng thái hiện tại</h2><p><span class="tag <?= $s['maintenance_enabled']?'warn':'ok' ?>"><?= $s['maintenance_enabled']?'Website đang bảo trì':'Website đang mở' ?></span></p><p class="preserve"><?= h($s['maintenance_message']) ?></p><div class="hr"></div><p>Bảo trì website vẫn giữ đường vào <code>/admin/</code>. Bạn có thể xem trang người chơi bằng cửa sổ ẩn danh.</p><p class="muted">Công tắc này chỉ điều khiển website. Server Java và người đang chơi game tiếp tục hoạt động; việc dừng hoặc khởi động game thực hiện tại máy chạy server.</p></section></div>
<?php require dirname(__DIR__).'/app/admin_footer.php'; ?>
