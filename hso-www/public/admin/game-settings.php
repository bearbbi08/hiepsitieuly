<?php
require dirname(__DIR__) . '/app/admin_init.php';
require dirname(__DIR__) . '/app/live_game.php';
require dirname(__DIR__) . '/app/event_drops.php';
$error = ''; $state = null; $connectionError = '';
if (is_post()) {
    check_csrf();
    try {
        $action = input('action');
        if(in_array($action,['event_drop_save','event_drop_reset'],true)){$params=event_drop_params();$message=live_submit($action,$params,'event_drop:'.$params['event_id']);flash($message,strpos($message,'chưa rõ')!==false?'warn':'success');redirect('admin/game-settings.php?event_id='.$params['event_id'].'#event-drops');}
        if (!in_array($action, ['exp','event'], true)) throw new InvalidArgumentException('Thao tác không hợp lệ.');
        $result = game_control_save($action, input($action), input('config_revision'));
        $label = $action === 'exp' ? 'EXP x' . $result['value'] : 'sự kiện ' . game_control_events()[$result['value']];
        flash($result['changed'] ? 'Đã lưu ' . $label . ' vào hso.conf và tạo bản sao lưu. Khởi động lại server game để áp dụng.' : 'File đã có cấu hình ' . $label . '. Không cần ghi lại.');
        redirect('admin/game-settings.php'.($action==='event'?'?event_id='.$result['value'].'#event-drops':''));
    } catch (InvalidArgumentException | RuntimeException $e) { $error = $e->getMessage(); }
}
try { $state = game_control_read(); } catch (RuntimeException $e) { $connectionError = $e->getMessage(); }
$events = game_control_events(); $available = game_control_event_data();
$rawEvent=is_post()?(input('event_id')!==''?input('event_id'):input('event')):($_GET['event_id']??($state['values']['event']??0));$selectedEvent=is_scalar($rawEvent)&&preg_match('/\A[0-6]\z/D',(string)$rawEvent)?(int)$rawEvent:(int)($state['values']['event']??0);
$connection=null;$dropError='';try{$connection=live_read('/v1/event-drops');if(($connection['event_drop_version']??0)!==1||!is_array($connection['event_drops']['events']??null))throw new RuntimeException('Cập nhật WWW + JAR rơi sự kiện mới và restart game.');}catch(Throwable $e){$connection=null;$dropError=$e->getMessage();}
$dropConfig=$connection['event_drops']??null;$selectedDrop=null;foreach($dropConfig['events']??[] as $row)if((int)$row['event_id']===$selectedEvent)$selectedDrop=$row;
$dropDraft=is_post()&&input('action')==='event_drop_save'&&strpos($error,'thay đổi')===false;
$dropMode=$dropDraft&&in_array(input('mode'),['legacy','off','custom'],true)?input('mode'):($selectedDrop['mode']??'legacy');
$chosen=event_drop_keys($selectedDrop['items']??[]);if($dropDraft&&$dropMode==='custom')$chosen=is_array($_POST['items']??null)?array_values(array_filter($_POST['items'],'is_string')):[];
$recommended=event_drop_keys($selectedDrop['recommended']??[]);$dropModes=['legacy'=>'Giữ cơ chế gốc','off'=>'Tắt rơi từ quái thường','custom'=>'Tùy chỉnh vật phẩm rơi'];
$pageTitle = 'EXP & Sự kiện'; $pageDescription = 'Đổi hệ số kinh nghiệm và chọn sự kiện cho server SPARKS.';
$adminPage = 'game-settings.php'; $pageStyles = ['public/game-settings.css?v=4','public/live-admin.css?v=2']; $pageScripts=['public/live-admin.js?v=3','public/game-settings.js?v=1'];
require dirname(__DIR__) . '/app/admin_header.php';
?>
<?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<div class="alert info"><strong>Đổi EXP/sự kiện áp dụng sau khi khởi động lại game.</strong> Hai nút lưu bên dưới cập nhật file hso.conf. Sau khi lưu, hãy lưu dữ liệu và khởi động lại server Java tại máy game để nạp EXP/sự kiện mới.</div>
<?php if ($connectionError): ?><section class="panel"><h2>Chưa kết nối cấu hình game</h2><p class="section-note"><?= h($connectionError) ?></p><p>Khai báo đường dẫn ở phần hướng dẫn bên dưới. Trang vẫn giữ các chức năng quản trị website và giftcode như trước.</p></section><?php else: ?>
<div class="game-control-summary"><div class="stat"><small>EXP TRONG FILE</small><strong>x<?= (int)$state['values']['exp'] ?></strong><small><?= $state['present']['exp'] ? 'Đã có dòng exp trong hso.conf' : 'Mặc định server khi chưa có dòng exp' ?></small></div><div class="stat"><small>SỰ KIỆN TRONG FILE</small><strong><?= h($events[$state['values']['event']] ?? 'ID ' . $state['values']['event']) ?></strong><small>ID <?= (int)$state['values']['event'] ?> · Cấu hình cho lần chạy kế tiếp</small></div></div>
<?php if (!$state['writable']): ?><div class="alert error">Website đọc được file nhưng chưa có quyền ghi. Cấp quyền Modify/ghi hso.conf và thư mục chứa file cho tài khoản chạy Apache.</div><?php endif; ?>
<div class="game-control-forms"><section class="panel"><h2>Đổi hệ số EXP</h2><p class="section-note">Nhập hệ số nhân kinh nghiệm. Ví dụ 2 = x2, 10 = x10.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="exp"><input type="hidden" name="config_revision" value="<?= h($state['revision']) ?>"><label class="field"><span>Hệ số EXP mới</span><input type="number" name="exp" required min="1" max="1000" step="1" value="<?= (int)$state['values']['exp'] ?>"><small>Giá trị từ 1 đến 1000, theo giới hạn công cụ quản trị game gốc.</small></label><button type="submit" <?= !$state['writable'] ? 'disabled' : '' ?>>Lưu hệ số EXP</button></form></section>
<section class="panel"><h2>Đổi sự kiện</h2><p class="section-note">Chọn sự kiện đã có sẵn trong source game.</p><form method="post" data-confirm="Lưu sự kiện cho lần khởi động game kế tiếp?"><?= csrf_field() ?><input type="hidden" name="action" value="event"><input type="hidden" name="config_revision" value="<?= h($state['revision']) ?>"><label class="field"><span>Sự kiện mới</span><select name="event" required data-event-choice data-event-url="<?= h(url('admin/game-settings.php')) ?>"><?php foreach ($events as $id => $name): ?><option value="<?= $id ?>" <?= $selectedEvent === $id ? 'selected' : '' ?> <?= empty($available[$id]) ? 'disabled' : '' ?>><?= $id ?> — <?= h($name) ?><?= empty($available[$id]) ? ' (thiếu dữ liệu)' : '' ?></option><?php endforeach; ?></select><small>Chọn sự kiện để xem vật phẩm rơi bên dưới. ID 0 tắt sự kiện. Không xóa điểm sự kiện đang có.</small></label><button type="submit" <?= !$state['writable'] ? 'disabled' : '' ?>>Lưu sự kiện cho lần restart kế tiếp</button></form></section></div>
<section class="panel"><h2>Kết nối với server game</h2><dl class="kv"><dt>File đang dùng</dt><dd><code><?= h($state['path']) ?></code></dd><dt>Quyền truy cập</dt><dd><span class="tag <?= $state['writable'] ? 'ok' : 'warn' ?>"><?= $state['writable'] ? 'Đọc và ghi được' : 'Chỉ đọc được' ?></span></dd></dl><p class="muted">EXP/sự kiện bên trên lấy từ hso.conf cho lần restart kế tiếp. Mục Vật phẩm rơi hiển thị riêng sự kiện trong Java đang chạy. Mỗi lần đổi giá trị trong file đều tạo bản hso.conf.web-backup cạnh file gốc.</p></section>
<?php endif; ?>
<?php require dirname(__DIR__).'/app/event_drops_view.php'; ?>
<section class="panel"><h2>Thiết lập kết nối một lần</h2><p>Web và server game cần cùng máy, với hso.conf nằm ngoài thư mục htdocs. Mở <code>config.php</code> của website và thêm dòng sau vào mảng cấu hình:</p><pre class="game-control-example"><code>'game_config_path' =&gt; 'C:/SPARKS/hso.conf',</code></pre><p class="muted">Thay C:/SPARKS bằng thư mục thật có file run.bat và hso.conf của bạn. Dùng dấu / trên Windows. Nếu chạy Linux, ví dụ /opt/hso/hso.conf. Chỉ cần thay đường dẫn, các thông tin MySQL hiện tại giữ nguyên.</p><ol><li>Đảm bảo Apache được đọc/ghi file và thư mục server game.</li><li>Mở lại trang này, kiểm tra EXP/sự kiện đọc từ đúng file.</li><li>Lưu giá trị mong muốn, lưu dữ liệu game rồi khởi động lại server Java.</li></ol><p class="muted">Khởi động lại Apache không nạp lại cấu hình cho game Java.</p></section>
<?php require dirname(__DIR__) . '/app/admin_footer.php'; ?>
