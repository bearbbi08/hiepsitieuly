<?php
require dirname(__DIR__).'/app/admin_init.php'; $error='';
require_once dirname(__DIR__).'/app/game_account_batch.php';
require_once dirname(__DIR__).'/app/game_registration.php';
require_once dirname(__DIR__).'/app/player_wallet.php';
$filter=is_string($_GET['approval']??null)?$_GET['approval']:input('approval');
if (!in_array($filter,['pending','approved','telegram'],true)) $filter='';
$q=is_string($_GET['q']??null)?trim($_GET['q']):input('q'); $q=substr($q,0,50);
$listArgs = ['approval' => $filter, 'q' => $q];
if (is_post()) {
    check_csrf();
    try {
        $action = input('action');
        if ($action === 'create') {
            live_password();
            $name = input('username');
            $id = create_game_account($name, input('password'), input('confirm'), settings(), true, input('approve') === '1');
            flash('Đã tạo tài khoản ' . $name . '.');
            redirect('admin/accounts.php?edit=' . $id . '#account-detail');
        }
        if ($action === 'approve_batch') {
            $ids = game_account_batch_ids($_POST['account_ids'] ?? null);

            db()->beginTransaction();
            $markers = implode(',', array_fill(0, count($ids), '?'));
            $accounts = query("SELECT id,user,status,`lock` FROM account
                               WHERE id IN ($markers) ORDER BY id FOR UPDATE", $ids)->fetchAll();
            $approved = count(approve_pending_game_accounts($accounts));
            db()->commit();
            $skipped = count($ids) - $approved;
            $message = 'Đã duyệt ' . $approved . ' tài khoản.';
            if ($skipped > 0) {
                $message .= ' Bỏ qua ' . $skipped . ' tài khoản không còn đủ điều kiện duyệt.';
            }
            flash($message, $approved ? 'success' : 'warn');
            redirect('admin/accounts.php?' . http_build_query($listArgs));
        }
        $id = wallet_id(input('id'), 'ID tài khoản');
        if ($action === 'account_delete' || $action === 'inventory_reset') {
            $account = one('SELECT id,user,`char` FROM account WHERE id=?', [$id]);
            if (!$account) throw new InvalidArgumentException('Không tìm thấy tài khoản.');
            if ($action === 'account_delete') {
                if (input('confirm_user') !== $account['user']) {
                    throw new InvalidArgumentException('Nhập đúng tên tài khoản để xác nhận xóa.');
                }
                $message = live_submit($action, ['account_id'=>$id, 'username'=>$account['user']], (string)$id);
            } else {
                $playerId = wallet_id(input('player_id'), 'ID nhân vật');
                $characters = array_column(wallet_characters($account), null, 'id');
                if (!isset($characters[$playerId])) {
                    throw new InvalidArgumentException('Nhân vật không thuộc tài khoản đã chọn.');
                }
                $message = live_submit($action, ['account_id'=>$id, 'player_id'=>$playerId], $characters[$playerId]['name']);
            }
            $uncertain = str_contains($message, 'chưa rõ') || str_contains($message, 'đã được ghi nhận');
            flash($message, $uncertain ? 'warn' : 'success');
            $destination = $action === 'inventory_reset' || $uncertain ? ['edit'=>$id] + $listArgs : $listArgs;
            redirect('admin/accounts.php?' . http_build_query($destination) . (isset($destination['edit']) ? '#account-maintenance' : ''));
        }
        if (!in_array($action,['lock','unlock','approve','resetpass'],true)) throw new InvalidArgumentException('Thao tác không hợp lệ.');
        if ($action==='resetpass') live_password();
        db()->beginTransaction();
        $target=one('SELECT id,user,status,`lock` FROM account WHERE id=? FOR UPDATE',[$id]);
        if (!$target) throw new InvalidArgumentException('Không tìm thấy tài khoản.');
        if ($action==='resetpass') {
            $pass=input('newpassword'); if (!game_credential($pass,6)) throw new InvalidArgumentException('Mật khẩu game cần 6–15 ký tự: chữ, số, @ hoặc dấu chấm.');
            if ($pass!==input('confirm')) throw new InvalidArgumentException('Hai mật khẩu chưa khớp.');
            query('UPDATE account SET pass=? WHERE id=?',[game_password_hash($pass),$id]);
        } elseif ($action==='approve') {
            approve_pending_game_account($target);
        } else query('UPDATE account SET `lock`=? WHERE id=?',[$action==='lock'?1:0,$id]);
        if ($action !== 'approve') audit('account_'.$action, (string)$id, ['user'=>$target['user']]);
        db()->commit();
        flash($action==='approve'?'Đã duyệt tài khoản '.$target['user'].'. Người chơi đăng nhập lại game để tạo nhân vật và chơi.':'Đã cập nhật tài khoản '.$target['user'].'. Người chơi cần đăng nhập lại game để nhận thay đổi.');
        redirect('admin/accounts.php?'.http_build_query(['edit'=>$id,'approval'=>$filter,'q'=>$q]));
    } catch (PDOException $e) {
        if (db()->inTransaction()) db()->rollBack();
        error_log('[SPARKS accounts] ' . $e->getCode());
        $error='Chưa ghi được thao tác. Kiểm tra Nhật ký lệnh game trước khi thao tác lại.';
    } catch (InvalidArgumentException | RuntimeException $e) {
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
$canApproveRows = (bool)array_filter($rows, static fn(array $row): bool => (int)$row['status'] === 1 && (int)$row['lock'] === 0);
$pending=(int)query('SELECT COUNT(*) FROM account WHERE status=1')->fetchColumn();
$editId=filter_var($_GET['edit']??input('id'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>2147483647]]);
$edit=$editId?one('SELECT id,user,coin,status,`lock`,ac_admin,`char` FROM account WHERE id=?',[$editId]):null;
$characters = $edit ? wallet_characters($edit) : [];
$maintenance = null;
$maintenanceError = '';
if ($edit) {
    try {
        $maintenance = live_read('/v1/status');
        if (($maintenance['game_account_admin_version'] ?? 0) !== 1) {
            throw new RuntimeException('Cập nhật WebAdmin JAR và khởi động lại game để xóa tài khoản hoặc reset hành trang.');
        }
    } catch (InvalidArgumentException | RuntimeException $e) {
        $maintenanceError = $e->getMessage();
        $maintenance = null;
    }
}
$label=function($status) { return (int)$status===0?'Đã duyệt':((int)$status===1?'Chờ duyệt':'Cần kiểm tra'); };
$pageTitle='Tài khoản game'; $pageDescription='Tạo, duyệt và quản lý tài khoản đăng nhập. Đặt lại hành trang theo nhân vật.'; $adminPage='accounts.php';
$pageStyles = ['public/live-admin.css?v=2'];
$pageScripts = ['public/live-admin.js?v=3', 'public/accounts-approval.js?v=2'];
require dirname(__DIR__).'/app/admin_header.php';
?>
<?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>
<div class="alert info"><strong><?= number_format($pending) ?> tài khoản chờ duyệt.</strong> Admin có thể duyệt tại đây. Người chơi cũng có thể kích hoạt bằng tên đăng nhập trong <a href="<?= h(url('admin/telegram.php')) ?>">bot Telegram của game</a>.</div>
<details class="panel"<?= input('action') === 'create' ? ' open' : '' ?>>
    <summary><strong>Thêm tài khoản</strong></summary>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <label class="field"><span>Tên tài khoản</span><input name="username" required minlength="4" maxlength="15" pattern="[a-zA-Z0-9]{4,15}" autocomplete="off" value="<?= h(input('username')) ?>"><small>4–15 chữ hoặc số, không dấu.</small></label>
        <div class="split">
            <label class="field"><span>Mật khẩu game</span><input type="password" name="password" required minlength="6" maxlength="15" pattern="[a-zA-Z0-9@.]{6,15}" autocomplete="new-password"><small>6–15 ký tự gồm chữ, số, @ hoặc dấu chấm.</small></label>
            <label class="field"><span>Nhập lại mật khẩu game</span><input type="password" name="confirm" required minlength="6" maxlength="15" autocomplete="new-password"></label>
        </div>
        <label class="check"><input type="checkbox" name="approve" value="1"<?= input('action') !== 'create' || input('approve') === '1' ? ' checked' : '' ?>> Duyệt HSO ngay khi tạo</label>
        <?php live_password_field(); ?>
        <button type="submit">Tạo tài khoản</button>
    </form>
</details>
<?php if ($edit): ?><section class="panel" id="account-detail"><h2><?= h($edit['user']) ?> <small>#<?= (int)$edit['id'] ?></small></h2><p class="section-note"><?= (int)$edit['ac_admin']>0?'Tài khoản GM trong game. ':'' ?><?= number_format((int)$edit['coin']) ?> Coin · <span class="tag <?= (int)$edit['status']===0?'ok':'warn' ?>"><?= h($label($edit['status'])) ?></span> · <?= (int)$edit['lock']?'Đang khóa':'Đang mở' ?></p>
<div class="actions"><a class="btn secondary" href="<?= h(url('admin/coins.php?edit='.$edit['id'].'#coin-detail')) ?>"><?= admin_currency_icon('coin', 20) ?> Nạp / Chỉnh Coin</a><a class="btn secondary" href="<?= h(url('admin/player-wallet.php?'.http_build_query(['wallet_user'=>$edit['user']]))) ?>"><?= admin_currency_icon('gold', 20) ?> <?= admin_currency_icon('gem', 20) ?> Cấp / Thu hồi Vàng Ngọc</a><?php
$controls=[(int)$edit['lock']?'unlock':'lock'=>(int)$edit['lock']?'Mở khóa tài khoản':'Khóa tài khoản'];
if ((int)$edit['status']===1 && (int)$edit['lock']===0) $controls['approve']='Duyệt tài khoản';
foreach ($controls as $action=>$text): ?>
<form method="post" data-confirm="<?= h($action==='approve'?'Duyệt '.$edit['user'].' để người chơi được tạo nhân vật và vào game?':$text.' '.$edit['user'].'?') ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="action" value="<?= h($action) ?>"><input type="hidden" name="approval" value="<?= h($filter) ?>"><input type="hidden" name="q" value="<?= h($q) ?>"><button class="btn <?= $action==='approve'?'':'secondary' ?>" type="submit"><?= h($text) ?></button></form><?php endforeach; ?></div>
<?php if ((int)$edit['status']===1 && (int)$edit['lock']!==0): ?><p class="muted">Tài khoản đang bị khóa. Mở khóa trước khi duyệt.</p><?php endif; ?>
<div class="hr"></div><h3>Đặt lại mật khẩu game</h3><form method="post" data-confirm="Đặt lại mật khẩu game cho tài khoản này?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><input type="hidden" name="action" value="resetpass"><div class="split"><label class="field"><span>Mật khẩu game mới</span><input type="password" name="newpassword" required minlength="6" maxlength="15" pattern="[a-zA-Z0-9@.]{6,15}" autocomplete="new-password"></label><label class="field"><span>Nhập lại mật khẩu game mới</span><input type="password" name="confirm" required maxlength="15" autocomplete="new-password"></label></div><label class="field"><span>Mật khẩu admin web hiện tại để xác nhận</span><input type="password" name="admin_password" required maxlength="72" autocomplete="current-password"></label><button type="submit">Đặt lại mật khẩu</button></form></section><?php endif; ?>
<?php if ($edit): ?>
<section class="panel" id="account-maintenance">
    <h2>Reset hành trang</h2>
    <p class="section-note">Dọn trang bị trong túi, vật phẩm tiêu hao và nguyên liệu của nhân vật được chọn. Bản sao nằm trong <a href="<?= h(url('admin/audit.php')) ?>">Nhật ký thao tác</a>.</p>
    <?php if (!$maintenance): ?>
        <p class="alert info"><?= h($maintenanceError) ?></p>
    <?php elseif (!$characters): ?>
        <p class="muted">Tài khoản này chưa có nhân vật.</p>
    <?php else: ?>
    <form method="post" data-live-submit data-confirm="Dọn toàn bộ vật phẩm trong túi của nhân vật đã chọn?">
        <?php live_fields('inventory_reset', $maintenance); ?>
        <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <label class="field"><span>Nhân vật</span>
            <select name="player_id" required>
                <option value="">Chọn nhân vật</option>
                <?php foreach ($characters as $character): ?>
                <option value="<?= (int)$character['id'] ?>"<?= input('player_id') === (string)$character['id'] ? ' selected' : '' ?>><?= h($character['name']) ?> · Cấp <?= (int)$character['level'] ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php live_password_field(); ?>
        <button type="submit" class="secondary">Reset hành trang</button>
    </form>
    <?php endif; ?>
</section>
<?php if ($maintenance): ?>
<details class="panel"<?= input('action') === 'account_delete' ? ' open' : '' ?>>
    <summary><strong>Xóa tài khoản</strong></summary>
    <p class="section-note">Thu hồi quyền đăng nhập HSO và các game dùng chung tài khoản. Thoát HSO và chờ lưu dữ liệu trước khi xóa.</p>
    <form method="post" data-live-submit data-confirm="<?= h('Xóa tài khoản đăng nhập chung ' . $edit['user'] . '?') ?>">
        <?php live_fields('account_delete', $maintenance); ?>
        <input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <label class="field"><span>Nhập lại tên tài khoản <?= h($edit['user']) ?></span>
            <input name="confirm_user" type="text" required maxlength="255" autocomplete="off" spellcheck="false">
        </label>
        <?php live_password_field(); ?>
        <button type="submit" class="danger">Xóa tài khoản</button>
    </form>
</details>
<?php endif; ?>
<?php endif; ?>
<section class="panel"><h2>Danh sách tài khoản</h2><form method="get"><div class="split"><label class="field"><span>Tìm theo tên hoặc ID</span><input type="search" name="q" maxlength="50" placeholder="Tìm tên tài khoản hoặc ID..." value="<?= h($q) ?>"></label><label class="field"><span>Trạng thái duyệt</span><select name="approval"><option value="">Tất cả tài khoản</option><option value="pending" <?= $filter==='pending'?'selected':'' ?>>Chờ duyệt</option><option value="approved" <?= $filter==='approved'?'selected':'' ?>>Đã duyệt</option><option value="telegram" <?= $filter==='telegram'?'selected':'' ?>>Yêu cầu từ Telegram</option></select></label></div><div class="actions"><button type="submit">Lọc tài khoản</button><a class="btn secondary" href="<?= h(url('admin/accounts.php?approval=pending')) ?>">Chờ duyệt (<?= $pending ?>)</a><a class="btn secondary" href="<?= h(url('admin/accounts.php?approval=telegram')) ?>">Yêu cầu Telegram (<?= $telegramPending ?>)</a></div></form><p class="muted"><?= number_format($total) ?> tài khoản trong danh sách</p>
<?php if ($rows): ?>
    <form class="actions" id="account-batch-selection" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="approve_batch">
        <input type="hidden" name="approval" value="<?= h($filter) ?>">
        <input type="hidden" name="q" value="<?= h($q) ?>">
        <input type="hidden" name="page" value="<?= $page ?>">
        <?php if ($canApproveRows): ?>
            <button type="submit" name="operation" value="approve">Duyệt các tài khoản đã chọn</button>
        <?php endif; ?>
        <button type="submit" name="operation" value="lock" formaction="<?= h(url('admin/accounts-batch.php')) ?>" class="btn secondary">Khóa các tài khoản đã chọn</button>
        <button type="submit" name="operation" value="delete" formaction="<?= h(url('admin/accounts-batch.php')) ?>" class="btn secondary">Xóa các tài khoản đã chọn</button>
        <span class="muted" id="account-batch-count" role="status" hidden></span>
    </form>
<?php endif; ?>
<div class="table-wrap"><table><thead><tr>
    <?php if ($rows): ?>
        <th scope="col"><input type="checkbox" id="select-account-batch" aria-label="Chọn mọi tài khoản trên trang này" hidden> Chọn</th>
    <?php endif; ?>
    <th>ID</th><th>Tài khoản</th><th>Đăng ký lúc</th><th><span class="player-money-inline"><?= admin_currency_icon('coin', 18) ?> Coin</span></th><th>Duyệt tài khoản</th><th>Trạng thái</th><th></th>
</tr></thead><tbody>
<?php foreach ($rows as $row): ?>
    <tr>
        <td><input type="checkbox" form="account-batch-selection" name="account_ids[]" value="<?= (int)$row['id'] ?>" aria-label="<?= h('Chọn ' . $row['user']) ?>"></td>
        <td><?= (int)$row['id'] ?></td>
        <td><?= h($row['user']) ?> <?= (int)$row['ac_admin']>0?'<span class="tag">GM</span>':'' ?></td>
        <td><?= h($row['create_time']) ?></td>
        <td><?= number_format((int)$row['coin']) ?></td>
        <td><span class="tag <?= (int)$row['status']===0?'ok':'warn' ?>"><?= h($label($row['status'])) ?></span></td>
        <td><span class="tag <?= (int)$row['lock']?'bad':'ok' ?>"><?= (int)$row['lock']?'Đang khóa':'Đang mở' ?></span></td>
        <td><a class="btn small secondary" href="<?= h(url('admin/accounts.php?'.http_build_query(['edit'=>$row['id'],'approval'=>$filter,'q'=>$q]).'#account-detail')) ?>"><?= (int)$row['status']===1?'Xem / Duyệt':'Quản lý' ?></a></td>
    </tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="7" class="empty"><?= $filter==='telegram'?'Không có yêu cầu Telegram phù hợp.':($filter==='pending'?'Không còn tài khoản chờ duyệt.':'Không tìm thấy tài khoản.') ?></td></tr><?php endif; ?></tbody></table></div>
<div class="pagination"><?php if ($page>1): ?><a class="btn small secondary" href="<?= h(url('admin/accounts.php?'.http_build_query(['page'=>$page-1,'approval'=>$filter,'q'=>$q]))) ?>">← Trước</a><?php endif; ?><span class="muted">Trang <?= $page ?>/<?= $last ?></span><?php if ($page<$last): ?><a class="btn small secondary" href="<?= h(url('admin/accounts.php?'.http_build_query(['page'=>$page+1,'approval'=>$filter,'q'=>$q]))) ?>">Sau →</a><?php endif; ?></div></section>
<?php require dirname(__DIR__).'/app/admin_footer.php'; ?>
