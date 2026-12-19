<?php
require dirname(__DIR__).'/app/admin_init.php'; $error='';
require_once dirname(__DIR__).'/app/account_approval.php';
require_once dirname(__DIR__).'/app/telegram_queue.php';
$filter=is_string($_GET['approval']??null)?$_GET['approval']:input('approval');
if (!in_array($filter,['pending','approved','telegram'],true)) $filter='';
$q=is_string($_GET['q']??null)?trim($_GET['q']):input('q'); $q=substr($q,0,50);
if (is_post()) {
    check_csrf();
    try {
        $rawId=input('id');
        if (!digits($rawId) || strlen($rawId)>10 || (float)$rawId>2147483647 || (int)$rawId<1) throw new InvalidArgumentException('ID tài khoản không hợp lệ.');
        $id=(int)$rawId; $action=input('action');
        if (!in_array($action,['lock','unlock','approve','resetpass'],true)) throw new InvalidArgumentException('Thao tác không hợp lệ.');
        if ($action==='resetpass' && !rate_attempt('admin_reauth')) throw new InvalidArgumentException('Đã thử quá nhiều lần. Vui lòng chờ 15 phút.');
        db()->beginTransaction();
        $target=one('SELECT id,user,status,`lock` FROM account WHERE id=? FOR UPDATE',[$id]);
        if (!$target) throw new InvalidArgumentException('Không tìm thấy tài khoản.');
        if ($action==='resetpass') {
            $pass=input('newpassword'); if (!game_credential($pass,6)) throw new InvalidArgumentException('Mật khẩu game cần 6–15 ký tự: chữ, số, @ hoặc dấu chấm.');
            if ($pass!==input('confirm')) throw new InvalidArgumentException('Hai mật khẩu chưa khớp.');
            $a=one('SELECT password_hash FROM web_admins WHERE id=?',[$currentAdmin['id']]);
            if (!password_verify(input('admin_password'),$a['password_hash'])) throw new InvalidArgumentException('Mật khẩu admin không đúng.');
            query('UPDATE account SET pass=? WHERE id=?',[$pass,$id]);
        } elseif ($action==='approve') {
            approve_pending_game_account($target);
        } else query('UPDATE account SET `lock`=? WHERE id=?',[$action==='lock'?1:0,$id]);
        if ($action !== 'approve') audit('account_'.$action, (string)$id, ['user'=>$target['user']]);
        db()->commit();
        flash($action==='approve'?'Đã duyệt tài khoản '.$target['user'].'. Người chơi đăng nhập lại game để tạo nhân vật và chơi.':'Đã cập nhật tài khoản '.$target['user'].'. Người chơi cần đăng nhập lại game để nhận thay đổi.');
        redirect('admin/accounts.php?'.http_build_query(['edit'=>$id,'approval'=>$filter,'q'=>$q]));
    } catch (InvalidArgumentException $e) {
        if (db()->inTransaction()) db()->rollBack(); $error=$e->getMessage();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('[SPARKS accounts] '.$e->getMessage());
        $error='Chưa lưu được thay đổi và nhật ký. Tài khoản được giữ nguyên; vui lòng thử lại.';
    }
}
$clauses=[]; $args=[];
$telegramPending = 0;
try {
    $telegramPending = (int)query('SELECT COUNT(*) FROM web_telegram_activation_requests r
        JOIN account a ON a.id=r.account_id WHERE a.status=1')->fetchColumn();
} catch (PDOException $e) {
    if (!telegram_missing_table($e)) throw $e;
}
if ($q!=='') { $clauses[]="(user LIKE ? ESCAPE '!' OR id=?)"; $args[]='%'.strtr($q,['!'=>'!!','%'=>'!%','_'=>'!_']).'%'; $args[]=digits($q)&&strlen($q)<11?(int)$q:0; }
if ($filter === 'telegram') {
    $clauses[] = $telegramPending > 0
        ? 'status=1 AND id IN (SELECT account_id FROM web_telegram_activation_requests)'
        : '1=0';
} elseif ($filter !== '') {
    $clauses[] = 'status=' . ($filter === 'pending' ? '1' : '0');
}
$where=$clauses?' WHERE '.implode(' AND ',$clauses):'';
$total=(int)query('SELECT COUNT(*) FROM account'.$where,$args)->fetchColumn();
$last=max(1,(int)ceil($total/25)); $page=min(max(1,(int)($_GET['page']??1)),$last); $offset=($page-1)*25;
$rows=query('SELECT id,user,coin,status,`lock`,ac_admin,create_time FROM account'.$where.' ORDER BY id DESC LIMIT 25 OFFSET '.$offset,$args)->fetchAll();
$pending=(int)query('SELECT COUNT(*) FROM account WHERE status=1')->fetchColumn();
$editId=(int)($_GET['edit']??input('id')); $edit=$editId>0?one('SELECT id,user,coin,status,`lock`,ac_admin,`char` FROM account WHERE id=?',[$editId]):null;
$label=function($status) { return (int)$status===0?'Đã duyệt':((int)$status===1?'Chờ duyệt':'Cần kiểm tra'); };
$pageTitle='Tài khoản game'; $pageDescription='Duyệt tài khoản mới trước khi tạo nhân vật và chơi game.'; $adminPage='accounts.php';
require dirname(__DIR__).'/app/admin_header.php';
?>
<?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<div class="alert info"><strong><?= number_format($pending) ?> tài khoản chờ duyệt.</strong> Tài khoản mới chỉ vào game sau khi admin duyệt. Duyệt không trừ Coin. <a href="<?= h(url('admin/telegram.php')) ?>">Cấu hình duyệt trong Telegram</a>. Khóa tài khoản không ngắt phiên game đang mở.</div>
<?php if ($edit): ?><section class="panel" id="account-detail"><h2><?= h($edit['user']) ?> <small>#<?= (int)$edit['id'] ?></small></h2><p class="section-note"><?= (int)$edit['ac_admin']>0?'Tài khoản GM trong game. ':'' ?><?= number_format((int)$edit['coin']) ?> Coin · <span class="tag <?= (int)$edit['status']===0?'ok':'warn' ?>"><?= h($label($edit['status'])) ?></span> · <?= (int)$edit['lock']?'Đang khóa':'Đang mở' ?></p>
<div class="actions"><a class="btn secondary" href="<?= h(url('admin/coins.php?edit='.$edit['id'].'#coin-detail')) ?>">Nạp / Chỉnh Coin</a><a class="btn secondary" href="<?= h(url('admin/buff-items.php?'.http_build_query(['wallet_user'=>$edit['user']]).'#player-wallet')) ?>">Cấp / Thu hồi Vàng Ngọc</a><?php
$controls=[(int)$edit['lock']?'unlock':'lock'=>(int)$edit['lock']?'Mở khóa tài khoản':'Khóa tài khoản'];
if ((int)$edit['status']===1 && (int)$edit['lock']===0) $controls['approve']='Duyệt tài khoản';
foreach ($controls as $action=>$text): ?>
<form method="post" data-confirm="<?= h($action==='approve'?'Duyệt '.$edit['user'].' để người chơi được tạo nhân vật và vào game?':$text.' '.$edit['user'].'?') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="action" value="<?= h($action) ?>"><input type="hidden" name="approval" value="<?= h($filter) ?>"><input type="hidden" name="q" value="<?= h($q) ?>"><button class="btn <?= $action==='approve'?'':'secondary' ?>" type="submit"><?= h($text) ?></button></form><?php endforeach; ?></div>
<?php if ((int)$edit['status']===1 && (int)$edit['lock']!==0): ?><p class="muted">Tài khoản đang bị khóa. Mở khóa trước khi duyệt.</p><?php endif; ?>
<div class="hr"></div><h3>Đặt lại mật khẩu game</h3><form method="post" data-confirm="Đặt lại mật khẩu game cho tài khoản này?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="action" value="resetpass"><div class="split"><label class="field"><span>Mật khẩu game mới</span><input type="password" name="newpassword" required minlength="6" maxlength="15" pattern="[a-zA-Z0-9@.]{6,15}" autocomplete="new-password"></label><label class="field"><span>Nhập lại mật khẩu game mới</span><input type="password" name="confirm" required maxlength="15" autocomplete="new-password"></label></div><label class="field"><span>Mật khẩu admin web hiện tại để xác nhận</span><input type="password" name="admin_password" required maxlength="72" autocomplete="current-password"></label><button type="submit">Đặt lại mật khẩu</button></form></section><?php endif; ?>
<section class="panel"><h2>Danh sách tài khoản</h2><form method="get"><div class="split"><label class="field"><span>Tìm theo tên hoặc ID</span><input type="search" name="q" maxlength="50" placeholder="Tìm tên tài khoản hoặc ID..." value="<?= h($q) ?>"></label><label class="field"><span>Trạng thái duyệt</span><select name="approval"><option value="">Tất cả tài khoản</option><option value="pending" <?= $filter==='pending'?'selected':'' ?>>Chờ duyệt</option><option value="approved" <?= $filter==='approved'?'selected':'' ?>>Đã duyệt</option><option value="telegram" <?= $filter==='telegram'?'selected':'' ?>>Yêu cầu từ Telegram</option></select></label></div><div class="actions"><button type="submit">Lọc tài khoản</button><a class="btn secondary" href="<?= h(url('admin/accounts.php?approval=pending')) ?>">Chờ duyệt (<?= $pending ?>)</a><a class="btn secondary" href="<?= h(url('admin/accounts.php?approval=telegram')) ?>">Yêu cầu Telegram (<?= $telegramPending ?>)</a></div></form><p class="muted"><?= number_format($total) ?> tài khoản trong danh sách</p>
<div class="table-wrap"><table><thead><tr><th>ID</th><th>Tài khoản</th><th>Đăng ký lúc</th><th>Coin</th><th>Duyệt tài khoản</th><th>Trạng thái</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><?= (int)$row['id'] ?></td><td><?= h($row['user']) ?> <?= (int)$row['ac_admin']>0?'<span class="tag">GM</span>':'' ?></td><td><?= h($row['create_time']) ?></td><td><?= number_format((int)$row['coin']) ?></td><td><span class="tag <?= (int)$row['status']===0?'ok':'warn' ?>"><?= h($label($row['status'])) ?></span></td><td><span class="tag <?= (int)$row['lock']?'bad':'ok' ?>"><?= (int)$row['lock']?'Đang khóa':'Đang mở' ?></span></td><td><a class="btn small secondary" href="<?= h(url('admin/accounts.php?'.http_build_query(['edit'=>$row['id'],'approval'=>$filter,'q'=>$q]).'#account-detail')) ?>"><?= (int)$row['status']===1?'Xem / Duyệt':'Quản lý' ?></a></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="empty"><?= $filter==='telegram'?'Không có yêu cầu Telegram phù hợp.':($filter==='pending'?'Không còn tài khoản chờ duyệt.':'Không tìm thấy tài khoản.') ?></td></tr><?php endif; ?></tbody></table></div>
<div class="pagination"><?php if ($page>1): ?><a class="btn small secondary" href="<?= h(url('admin/accounts.php?'.http_build_query(['page'=>$page-1,'approval'=>$filter,'q'=>$q]))) ?>">← Trước</a><?php endif; ?><span class="muted">Trang <?= $page ?>/<?= $last ?></span><?php if ($page<$last): ?><a class="btn small secondary" href="<?= h(url('admin/accounts.php?'.http_build_query(['page'=>$page+1,'approval'=>$filter,'q'=>$q]))) ?>">Sau →</a><?php endif; ?></div></section>
<?php require dirname(__DIR__).'/app/admin_footer.php'; ?>
