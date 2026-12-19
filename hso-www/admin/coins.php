<?php
require dirname(__DIR__).'/app/admin_init.php';
require dirname(__DIR__).'/app/coins.php';
$error=''; $ready=false;
try { $ready=coin_schema_ready(); } catch (Throwable $e) { error_log('[SPARKS coin schema] '.$e->getMessage()); }
if (is_post()) {
    check_csrf();
    try {
        $action=input('action');
        if (!in_array($action,['upgrade','seed_gms','change'],true)) throw new InvalidArgumentException('Thao tác không hợp lệ.');
        coin_reauth($currentAdmin);
        coin_check_runtime($action==='upgrade');
        if ($action==='upgrade') {
            if (input('prepared')!=='1') throw new InvalidArgumentException('Hãy sao lưu database, dừng game và chép WebAdmin JAR mới trước khi nâng cấp.');
            coin_schema_upgrade(); $count=coin_seed_gms();
            audit('coin_schema_upgraded','database',['gm_initialized'=>$count]);
            flash('Đã nâng cấp Coin 64-bit và khởi tạo mặc định cho '.$count.' GM. Có thể khởi động game bằng WebAdmin mới.');
            redirect('admin/coins.php');
        }
        if (!$ready) throw new InvalidArgumentException('Cần nâng cấp dữ liệu Coin trước.');
        if ($action==='seed_gms') {
            $count=coin_seed_gms(); flash('Đã cấp mặc định cho '.$count.' GM mới. GM đã được cấp trước đây được giữ số dư hiện tại.'); redirect('admin/coins.php');
        }
        $rawId=input('account_id');
        if (!preg_match('/\A[1-9][0-9]{0,9}\z/D',$rawId) || (int)$rawId>2147483647) throw new InvalidArgumentException('ID tài khoản không hợp lệ.');
        $result=coin_change($currentAdmin,input('request_id'),(int)$rawId,input('operation'),coin_integer(input('amount'),input('operation')==='set'),coin_integer(input('expected_balance')),validated_text('reason',255));
        flash(($result['duplicate']?'Giao dịch đã được xử lý trước đó, không cộng/trừ lần nữa. ':'Đã lưu Coin cho '.$result['account_user'].'. ').'Số dư sau giao dịch: '.number_format((int)$result['balance_after'],0,',','.').' Coin.');
        redirect('admin/coins.php?edit='.(int)$rawId.'#coin-detail');
    } catch (PDOException $e) { if (db()->inTransaction()) db()->rollBack(); error_log('[SPARKS coins SQL] '.$e->getMessage()); $error='Không lưu được thay đổi và nhật ký Coin. Tải lại lịch sử để kiểm tra; nếu đang nâng cấp, kiểm tra quyền ALTER/CREATE rồi chạy lại.'; }
      catch (InvalidArgumentException | RuntimeException $e) { $error=$e->getMessage(); }
      catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); error_log('[SPARKS coins] '.$e->getMessage()); $error='Chưa hoàn tất thao tác Coin. Giao dịch đổi số dư và nhật ký được lưu cùng nhau; tải lại lịch sử để kiểm tra trước khi gửi lệnh mới. Nếu đang nâng cấp, DDL có thể đã hoàn tất một phần và có thể chạy lại.'; }
}
$q=is_string($_GET['q']??null)?substr(trim($_GET['q']),0,50):'';
$editId=(int)($_GET['edit']??input('account_id'));
$edit=$ready && $editId>0?one('SELECT id,user,coin,ac_admin,status,`lock` FROM account WHERE id=?',[$editId]):null;
$args=[]; $where='';
if ($q!=='') { $where=" WHERE (user LIKE ? ESCAPE '!' OR id=?)"; $args=['%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%',digits($q)&&strlen($q)<11?(int)$q:0]; }
$total=$ready?(int)query('SELECT COUNT(*) FROM account'.$where,$args)->fetchColumn():0;
$last=max(1,(int)ceil($total/20)); $page=min(max(1,(int)($_GET['page']??1)),$last);
$rows=$ready?query('SELECT id,user,coin,ac_admin,status FROM account'.$where.' ORDER BY id DESC LIMIT 20 OFFSET '.(($page-1)*20),$args)->fetchAll():[];
$history=$ready?query('SELECT * FROM web_coin_transactions'.($edit?' WHERE account_id=?':'').' ORDER BY created_at DESC,request_id DESC LIMIT 50',$edit?[$edit['id']]:[])->fetchAll():[];
$unseeded=$ready?(int)query('SELECT COUNT(*) FROM account a LEFT JOIN web_coin_defaults d ON d.account_id=a.id WHERE a.ac_admin>0 AND d.account_id IS NULL')->fetchColumn():0;
$labels=['credit'=>'Nạp thêm','debit'=>'Trừ Coin','set'=>'Đặt số dư','gm_default'=>'Mặc định GM','giftcode'=>'Giftcode','topup'=>'Duyệt phiếu ATM','nro_exchange'=>'Đổi kim cương NRO'];
$fmt=fn($n)=>number_format((int)$n,0,',','.');
$pageTitle='Nạp & chỉnh Coin'; $pageDescription='Nạp thêm, trừ hoặc đặt số dư Coin của từng tài khoản game.'; $adminPage='coins.php';
$pageStyles=['public/coins.css?v=1']; $pageScripts=['public/coins.js?v=1'];
require dirname(__DIR__).'/app/admin_header.php';
?>
<?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<div class="actions"><a class="btn secondary" href="<?= h(url('admin/coin-topups.php')) ?>">Đối soát nạp Coin</a></div>
<?php if (!$ready): ?>
<section class="panel"><h2>Nâng cấp dữ liệu Coin</h2><p>Cột Coin cũ chỉ hỗ trợ số nguyên 32-bit. Bản này chuyển Coin sang BIGINT và dùng game WebAdmin mới để xử lý số dư lớn hơn 2 tỷ.</p><ol><li>Tải bản sao lưu tại <a href="<?= h(url('admin/backup.php')) ?>">Sao lưu dữ liệu</a>.</li><li>Dừng game, chép toàn bộ thư mục WebAdmin mới vào server (gồm <code>web-admin-bridge.jar</code>), giữ cấu hình kết nối hiện tại.</li><li>Nâng cấp bên dưới, sau đó khởi động game bằng WebAdmin hoặc dịch vụ <code>sparks</code> trên Ubuntu.</li></ol><p>GM có <code>ac_admin &gt; 0</code> được khởi tạo 10.000.000.000 Coin một lần; số dư đã cao hơn được giữ nguyên. Tài khoản đăng ký mới bắt đầu từ 0 Coin.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="upgrade"><label class="check"><input type="checkbox" name="prepared" value="1" required> Tôi đã sao lưu database, dừng game và chép WebAdmin mới.</label><label class="field"><span>Mật khẩu admin web</span><input type="password" name="admin_password" required maxlength="72" autocomplete="current-password"></label><button type="submit">Nâng cấp Coin & cấp mặc định GM</button></form><p class="muted">Thay đổi cấu trúc bảng không thể hoàn tác bằng nút quay lại. Nếu thiếu quyền ALTER/CREATE, cấp quyền trên đúng database rồi chạy lại. Yêu cầu PHP 64-bit.</p></section>
<?php else: ?>
<div class="alert info"><strong>GM mặc định: 10.000.000.000 Coin, cấp một lần.</strong> Tiêu Coin không tự nạp lại. Admin web thao tác trên ví tài khoản game; mỗi lần đổi số dư đều có lý do và nhật ký. Đây là nạp Coin thủ công, không kết nối cổng thanh toán.</div>
<?php if ($unseeded): ?><section class="panel"><h2><?= $unseeded ?> GM mới chưa nhận mặc định</h2><p>Game WebAdmin mới tự cấp ở lần đăng nhập tiếp theo. Bạn cũng có thể cấp ngay tại đây.</p><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="seed_gms"><label class="field"><span>Mật khẩu admin web</span><input type="password" name="admin_password" required maxlength="72" autocomplete="current-password"></label><button type="submit">Cấp mặc định cho GM mới</button></form></section><?php endif; ?>
<?php if ($edit): ?><section class="panel" id="coin-detail"><div class="coin-heading"><div><h2><?= h($edit['user']) ?> <small>#<?= (int)$edit['id'] ?></small> <?= (int)$edit['ac_admin']>0?'<span class="tag">GM</span>':'' ?></h2><p class="muted"><?= (int)$edit['status']===0?'Đã duyệt':'Chờ duyệt' ?> · <?= (int)$edit['lock']?'Đang khóa':'Đang mở' ?></p></div><div class="coin-balance player-currency-balance">
        <?= admin_currency_icon('coin', 40) ?>
        <div><small>Số dư Coin</small><strong><?= $fmt($edit['coin']) ?></strong></div>
    </div></div>
<form method="post" data-coin-form data-confirm="Lưu thay đổi Coin cho tài khoản đã chọn? Kiểm tra số dư sau thay đổi và lý do."><?= csrf_field() ?><input type="hidden" name="action" value="change"><input type="hidden" name="account_id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="request_id" value="<?= h(coin_request_id()) ?>"><input type="hidden" name="expected_balance" value="<?= h((string)$edit['coin']) ?>">
<div class="split"><label class="field"><span>Thao tác</span><select name="operation" required><option value="credit">Nạp thêm Coin</option><option value="debit" <?= input('operation')==='debit'?'selected':'' ?>>Trừ Coin</option><option value="set" <?= input('operation')==='set'?'selected':'' ?>>Đặt số dư chính xác</option></select></label><label class="field"><span class="player-money-inline"><?= admin_currency_icon('coin', 19) ?> Số Coin</span><input name="amount" type="text" inputmode="numeric" pattern="(?:0|[1-9][0-9]{0,15})" maxlength="16" required value="<?= h(input('amount')) ?>" placeholder="Ví dụ: 1000000" autocomplete="off"><small>Nhập số nguyên, không có dấu chấm/phẩy. Đặt số dư cho phép nhập 0.</small></label></div>
<p class="coin-preview" data-coin-preview role="status">Nhập số Coin để xem số dư dự kiến.</p><label class="field"><span>Lý do / mã giao dịch nạp</span><input name="reason" required maxlength="255" value="<?= h(input('reason')) ?>" placeholder="Ví dụ: Nạp thủ công theo mã giao dịch..." autocomplete="off"></label><label class="field"><span>Mật khẩu admin web để xác nhận</span><input name="admin_password" type="password" required maxlength="72" autocomplete="current-password"></label><div class="actions"><button type="submit">Lưu thay đổi Coin</button><a class="btn secondary" href="<?= h(url('admin/coins.php?edit='.$edit['id'].'#coin-detail')) ?>">Tải lại số dư</a></div><p class="muted">Nạp/trừ dùng số dư mới nhất khi lưu. Đặt số dư sẽ bị từ chối nếu số dư đã thay đổi từ lúc mở trang. Thay đổi Coin không tự duyệt hoặc mở khóa tài khoản.</p></form></section><?php elseif ($editId>0): ?><div class="alert warn">Không tìm thấy tài khoản đã chọn.</div><?php endif; ?>
<section class="panel"><h2>Chọn tài khoản game</h2><form method="get" class="search"><label class="field coin-search"><span>Tên tài khoản hoặc ID</span><input type="search" name="q" value="<?= h($q) ?>" maxlength="50" placeholder="Tìm tài khoản cần nạp Coin..."></label><button type="submit">Tìm tài khoản</button></form><div class="table-wrap"><table><thead><tr><th>ID</th><th>Tài khoản</th><th><span class="player-money-inline"><?= admin_currency_icon('coin', 18) ?> Số dư Coin</span></th><th></th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><td><?= (int)$row['id'] ?></td><td><?= h($row['user']) ?> <?= (int)$row['ac_admin']>0?'<span class="tag">GM</span>':'' ?></td><td class="coin-number"><?= $fmt($row['coin']) ?></td><td><a class="btn small secondary" href="<?= h(url('admin/coins.php?edit='.$row['id'].'#coin-detail')) ?>">Nạp / Chỉnh Coin</a></td></tr><?php endforeach; ?><?php if (!$rows): ?><tr><td colspan="4" class="empty">Không tìm thấy tài khoản.</td></tr><?php endif; ?></tbody></table></div><div class="actions"><span class="muted"><?= $total ?> tài khoản · Trang <?= $page ?>/<?= $last ?></span><?php if ($page>1): ?><a href="<?= h(url('admin/coins.php?'.http_build_query(['q'=>$q,'page'=>$page-1]))) ?>">← Trước</a><?php endif; ?><?php if ($page<$last): ?><a href="<?= h(url('admin/coins.php?'.http_build_query(['q'=>$q,'page'=>$page+1]))) ?>">Sau →</a><?php endif; ?></div></section>
<section class="panel"><h2>Lịch sử Coin<?= $edit?' · '.h($edit['user']):'' ?></h2><p class="muted">50 giao dịch nạp/chỉnh Coin, giftcode và cấp mặc định gần nhất<?= $edit?' của tài khoản này':'' ?>. Giao dịch mua vật phẩm trong game dùng lịch sử game riêng.</p><div class="table-wrap"><table><thead><tr><th>Thời gian / Mã</th><th>Tài khoản / Người thao tác</th><th>Thao tác</th><th>Trước</th><th>Thay đổi</th><th>Sau</th><th>Lý do</th></tr></thead><tbody><?php foreach ($history as $tx): ?><tr><td><?= h($tx['created_at']) ?><br><small class="coin-id"><?= h($tx['request_id']) ?></small></td><td><?= h($tx['account_user']) ?><br><small><?= h($tx['actor']) ?></small></td><td><?= h($labels[$tx['operation']]??$tx['operation']) ?></td><td class="coin-number"><?= $fmt($tx['balance_before']) ?></td><td class="coin-number"><?= (int)$tx['delta']>0?'+':'' ?><?= $fmt($tx['delta']) ?></td><td class="coin-number"><?= $fmt($tx['balance_after']) ?></td><td class="coin-reason"><?= h($tx['reason']) ?></td></tr><?php endforeach; ?><?php if (!$history): ?><tr><td colspan="7" class="empty">Chưa có giao dịch Coin.</td></tr><?php endif; ?></tbody></table></div></section>
<?php endif; require dirname(__DIR__).'/app/admin_footer.php'; ?>
