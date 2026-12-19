<?php
require dirname(__DIR__).'/app/admin_init.php'; $error='';
if (is_post()) {
    check_csrf();
    try {
        $changes=[];
        foreach (['title'=>100,'server_name'=>100,'operator'=>100,'welcome'=>250,'support'=>3000] as $field=>$max) $changes[$field]=validated_text($field,$max);
        foreach (['zalo_url','android_url','java_url','pc_url','ios_url'] as $field) {
            $value=validated_text($field,1500,false); if (!valid_link($value)) throw new InvalidArgumentException('Link chỉ chấp nhận địa chỉ http:// hoặc https:// hợp lệ.'); $changes[$field]=$value;
        }
        foreach (['bank_name'=>100,'bank_account'=>100,'bank_owner'=>150] as $field=>$max) $changes[$field]=validated_text($field,$max,false);
        $changes['registration_open']=input('registration_open')==='1';
        save_settings($changes,'settings_update'); flash('Đã lưu cấu hình website.'); redirect('admin/settings.php');
    } catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
}
$s=settings(); if ($error) foreach (array_keys($s) as $key) if (isset($_POST[$key]) && is_string($_POST[$key])) $s[$key]=input($key);
$pageTitle='Cấu hình website'; $pageDescription='Tên server, link tải, liên hệ và thiết lập tài khoản.'; $adminPage='settings.php'; require dirname(__DIR__).'/app/admin_header.php';
?>
<?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?><form method="post"><?= csrf_field() ?><section class="panel"><h2>Thông tin chung</h2><p class="section-note">Hiển thị trên trang chủ và thanh tiêu đề trình duyệt.</p><div class="split"><?php foreach (['title'=>'Tiêu đề website','server_name'=>'Tên server','operator'=>'Đơn vị vận hành','welcome'=>'Lời chào trên trang chủ'] as $key=>$label): ?><label class="field"><span><?= h($label) ?></span><input name="<?= h($key) ?>" required maxlength="<?= $key==='welcome'?250:100 ?>" value="<?= h($s[$key]) ?>"></label><?php endforeach; ?></div><label class="field"><span>Link Group Zalo</span><input type="url" name="zalo_url" maxlength="1500" placeholder="https://zalo.me/g/..." value="<?= h($s['zalo_url']) ?>"></label><label class="field"><span>Nội dung hỗ trợ người chơi</span><textarea name="support" maxlength="3000" required><?= h($s['support']) ?></textarea></label></section>
<section class="panel"><h2>Link tải game</h2><p class="section-note">Dùng link trực tiếp hoặc link chia sẻ. Bỏ trống để ẩn phiên bản đó.</p><div class="split"><?php foreach (['android'=>'Android APK','java'=>'Java / J2ME JAR','pc'=>'Windows PC','ios'=>'iOS'] as $key=>$label): ?><label class="field"><span><?= h($label) ?></span><input type="url" name="<?= h($key) ?>_url" maxlength="1500" placeholder="https://..." value="<?= h($s[$key.'_url']) ?>"></label><?php endforeach; ?></div></section>
<section class="panel"><h2>Đăng ký & duyệt tài khoản</h2><label class="check"><input type="checkbox" name="registration_open" value="1" <?= $s['registration_open']?'checked':'' ?>> Cho phép đăng ký tài khoản mới</label><p>Tài khoản mới luôn chờ quản trị viên duyệt trước khi tạo nhân vật và chơi game.</p><p class="muted">Duyệt thủ công, không trừ Coin. Cấu hình phí kích hoạt cũ không còn áp dụng.</p><a class="btn secondary" href="<?= h(url('admin/accounts.php?approval=pending')) ?>">Xem tài khoản chờ duyệt</a></section>
<section class="panel"><h2>Thông tin chuyển khoản</h2><p class="section-note">Hiện ở Ví Coin của HSO và NRO. Admin đối chiếu sao kê trước khi duyệt phiếu.</p><div class="split"><?php foreach (['bank_name'=>'Ngân hàng','bank_account'=>'Số tài khoản','bank_owner'=>'Chủ tài khoản'] as $key=>$label): ?><label class="field"><span><?= h($label) ?></span><input name="<?= h($key) ?>" maxlength="<?= $key==='bank_owner'?150:100 ?>" value="<?= h($s[$key]) ?>"></label><?php endforeach; ?></div></section><button type="submit">Lưu cấu hình website</button></form>
<?php require dirname(__DIR__).'/app/admin_footer.php'; ?>
