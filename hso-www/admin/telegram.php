<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/admin_init.php';
require dirname(__DIR__) . '/app/telegram_queue.php';

$error = '';
$s = settings();
$telegram = telegram_settings($s);
$playerTexts = array_intersect_key($telegram, TELEGRAM_PLAYER_TEXT_DEFAULTS);
if (is_post()) {
    check_csrf();
    try {
        $action = input('action');
        if ($action === 'save') {
            foreach (array_keys($playerTexts) as $key) {
                if (array_key_exists($key, $_POST)) {
                    $playerTexts[$key] = str_replace(["\r\n", "\r"], "\n", input($key));
                }
            }
            if (array_filter($playerTexts, static fn(string $text): bool => !telegram_player_text_valid($text))) {
                throw new InvalidArgumentException('Nhập nội dung hợp lệ, tối đa ' . TELEGRAM_PLAYER_TEXT_LIMIT . ' ký tự mỗi ô hướng dẫn hoặc hỗ trợ.');
            }
            $users = [];
            foreach (['approval_users', 'management_users'] as $key) {
                $ids = array_key_exists($key, $_POST)
                    ? preg_split('/[\s,;]+/', input($key), -1, PREG_SPLIT_NO_EMPTY)
                    : $telegram[$key];
                $ids = array_values(array_unique($ids));
                if (count($ids) > 10 || array_filter($ids, static fn($id): bool => telegram_numeric_id($id) === null)) {
                    throw new InvalidArgumentException('Mỗi ô quyền quản trị nhận tối đa 10 Telegram ID cá nhân dạng số dương.');
                }
                $users[$key] = $ids;
            }
            $destination = input('gift_chat');
            $chat = telegram_gift_destination($destination);
            if ($destination !== '' && $chat === null) {
                throw new InvalidArgumentException('Nơi nhận giftcode phải là ID chat hoặc @tenkenh hợp lệ.');
            }
            $approvalEnabled = input('approval_enabled') === '1';
            $giftEnabled = input('gift_enabled') === '1';
            if ($approvalEnabled && !$users['approval_users']) {
                throw new InvalidArgumentException('Thêm ít nhất một Telegram ID để bật duyệt tài khoản.');
            }
            if ($giftEnabled && $chat === null) {
                throw new InvalidArgumentException('Chọn nơi nhận trước khi bật thông báo giftcode.');
            }
            $website = input('website_url');
            $websiteUrl = telegram_public_web_url($website);
            if ($website !== '' && $websiteUrl === null) {
                throw new InvalidArgumentException('Nhập địa chỉ HTTPS của trang chủ, gồm thư mục web nếu có.');
            }
            $telegram = [
                'approval_enabled' => $approvalEnabled,
                'gift_enabled' => $giftEnabled, 'gift_chat' => $chat ?? '',
                'website_url' => $websiteUrl ?? '',
            ] + $users + $playerTexts;
            if (!rate_attempt('telegram_reauth')) {
                throw new InvalidArgumentException('Đã thử quá nhiều lần. Vui lòng chờ 15 phút.');
            }
            $admin = one('SELECT password_hash FROM web_admins WHERE id=?', [$currentAdmin['id']]);
            if (!$admin || !password_verify(input('admin_password'), $admin['password_hash'])) {
                throw new InvalidArgumentException('Mật khẩu admin không đúng.');
            }
            reset_rate('telegram_reauth');
            telegram_schema_upgrade();
            save_settings(['telegram' => $telegram], 'telegram_settings');
            flash('Đã lưu cấu hình Bot Telegram.');
        } elseif ($action === 'announce') {
            $id = input('gift_id');
            if (!$telegram['gift_enabled']) {
                throw new InvalidArgumentException('Bật thông báo giftcode và lưu nơi nhận trước khi gửi.');
            }
            if (!digits($id) || strlen($id) > 10 || (int)$id < 1 || (float)$id > 2147483647
                || !in_array((int)$id, telegram_public_ids($s), true) || !telegram_public_gifts([(int)$id])) {
                throw new InvalidArgumentException('Chọn giftcode công khai còn lượt.');
            }
            telegram_schema_upgrade();
            db()->beginTransaction();
            $queued = telegram_queue_gifts([(int)$id], $s);
            if ($queued) {
                audit('telegram_giftcode_queued', $id, ['chat' => $telegram['gift_chat']]);
            }
            db()->commit();
            flash($queued ? 'Đã đưa giftcode vào hàng gửi.' : 'Giftcode đã có trong hàng gửi hoặc đã được thông báo cho chat này.');
        } elseif ($action === 'retry') {
            telegram_schema_upgrade();
            db()->beginTransaction();
            $changed = query("UPDATE web_telegram_outbox SET state='pending',attempts=0,next_attempt_at=NOW(),
                              last_error='',updated_at=NOW() WHERE state='failed'")->rowCount();
            audit('telegram_retry', 'outbox', ['queued' => $changed]);
            db()->commit();
            flash('Đã đưa ' . $changed . ' tin lỗi vào hàng gửi lại.');
        } else {
            throw new InvalidArgumentException('Thao tác không hợp lệ.');
        }
        redirect('admin/telegram.php');
    } catch (InvalidArgumentException $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        error_log('[SPARKS Telegram] Lỗi lưu thiết lập hoặc hàng gửi.');
        $error = 'Chưa lưu được. Kiểm tra quyền tạo bảng của tài khoản MySQL và thử lại.';
    }
}

$runtime = null;
$jobs = [];
$totals = [];
try {
    $runtime = one('SELECT last_error,heartbeat_at,TIMESTAMPDIFF(SECOND,heartbeat_at,NOW()) AS age_seconds
                    FROM web_telegram_runtime WHERE id=1');
    $totals = query('SELECT state, COUNT(*) FROM web_telegram_outbox GROUP BY state')->fetchAll(PDO::FETCH_KEY_PAIR);
    $jobs = query('SELECT kind,subject_id,chat_id,state,attempts,last_error,updated_at
                   FROM web_telegram_outbox ORDER BY id DESC LIMIT 15')->fetchAll();
} catch (PDOException $exception) {
    if (!telegram_missing_table($exception)) {
        throw $exception;
    }
}
$publicGifts = $telegram['gift_enabled'] ? telegram_public_gifts(telegram_public_ids($s)) : [];
$isRunning = $runtime && (int)$runtime['age_seconds'] < 75;
$playerBotLink = telegram_player_bot_link();
$labels = ['pending'=>'Chờ gửi', 'sent'=>'Đã gửi', 'failed'=>'Lỗi', 'cancelled'=>'Đã bỏ qua'];
$kinds = ['account'=>'Duyệt tài khoản', 'activation'=>'Yêu cầu kích hoạt', 'giftcode'=>'Giftcode'];
$pageTitle = 'Bot Telegram';
$pageDescription = 'Kích hoạt tài khoản, duyệt nhiều tên và gửi giftcode qua Telegram.';
$adminPage = 'telegram.php';
require dirname(__DIR__) . '/app/admin_header.php';
?>
<?php if ($error !== ''): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?>

<section class="panel">
    <h2>Kết nối bot</h2>
    <p>
        <?php if (!$isRunning): ?>
            <span class="tag warn">Chờ tiến trình bot</span>
        <?php elseif ($runtime['last_error'] !== ''): ?>
            <span class="tag bad">Lỗi kết nối</span>
        <?php else: ?>
            <span class="tag ok">Đang kết nối</span>
        <?php endif; ?>
        <?php if ($runtime): ?>
            <small>Lần kiểm tra gần nhất <?= h($runtime['heartbeat_at']) ?></small>
        <?php endif; ?>
    </p>
    <?php if ($runtime && $runtime['last_error'] !== ''): ?><p class="muted"><?= h($runtime['last_error']) ?></p><?php endif; ?>
    <p>Đặt token BotFather vào biến môi trường <code>SPARKS_TELEGRAM_BOT_TOKEN</code> của tiến trình bot. Chạy bot trên máy chủ rồi gõ <code>/id</code> trong chat riêng để lấy ID của bạn.</p>
    <p>Sau khi đăng ký, người chơi mở bot, bấm <strong>Bắt đầu</strong> rồi gửi tên đăng nhập. Bot tự duyệt và trả kết quả cùng <a href="<?= h(url('admin/giftcodes.php')) ?>">giftcode công khai còn lượt</a> trong chat riêng.</p>
    <div class="actions">
        <?php if ($playerBotLink !== ''): ?>
            <a class="btn secondary" href="<?= h($playerBotLink) ?>" target="_blank" rel="noopener noreferrer">Mở bot Telegram</a>
        <?php endif; ?>
        <a class="btn secondary" href="<?= h(url('admin/accounts.php?approval=pending')) ?>">Duyệt danh sách tài khoản</a>
    </div>
</section>

<section class="panel">
    <h2>Cấu hình Telegram</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <label class="field">
            <span>Địa chỉ website cho người chơi</span>
            <input type="url" name="website_url" maxlength="300" placeholder="https://ten-web-cua-ban.vn/hso" value="<?= h($telegram['website_url']) ?>">
            <small>Hiện liên kết đăng ký trong lời chào và liên kết xem trạng thái sau khi duyệt.</small>
        </label>
        <div class="split">
            <div>
                <h3>Quyền quản lý tài khoản</h3>
                <label class="check">
                    <input type="checkbox" name="approval_enabled" value="1" <?= $telegram['approval_enabled'] ? 'checked' : '' ?>>
                    Cho phép các ID có quyền duyệt nhận thông báo tài khoản mới và duyệt qua bot
                </label>
                <label class="field">
                    <span>Telegram ID được cấp quyền duyệt</span>
                    <textarea name="approval_users" maxlength="200" rows="3" placeholder="Mỗi dòng một ID"><?= h(implode("\n", $telegram['approval_users'])) ?></textarea>
                    <small>Mỗi admin dùng /id trong chat riêng với bot để lấy ID. Dùng /choduyet để xem tài khoản chờ hoặc /duyet ten1 ten2 để duyệt nhiều tài khoản.</small>
                </label>
                <label class="field">
                    <span>Telegram ID được phép khóa và xóa</span>
                    <textarea name="management_users" maxlength="200" rows="3" placeholder="Mỗi dòng một ID"><?= h(implode("\n", $telegram['management_users'])) ?></textarea>
                    <small>Trong chat riêng, dùng <code>/khoa ten1 ten2</code> hoặc <code>/xoa ten1 ten2</code> và xác nhận danh sách.</small>
                </label>
            </div>
            <div>
                <h3>Thông báo giftcode cho nhóm hoặc kênh</h3>
                <label class="check">
                    <input type="checkbox" name="gift_enabled" value="1" <?= $telegram['gift_enabled'] ? 'checked' : '' ?>>
                    Gửi tự động khi công khai giftcode mới
                </label>
                <label class="field">
                    <span>ID chat hoặc @tên kênh nhận mã</span>
                    <input name="gift_chat" maxlength="33" placeholder="-100… hoặc @tenkenh" value="<?= h($telegram['gift_chat']) ?>">
                    <small>Thêm bot vào nhóm hoặc cấp quyền đăng bài ở kênh. Gõ /id@TênBot tại đó để lấy ID.</small>
                </label>
            </div>
        </div>
        <h3>Nội dung cho người chơi</h3>
        <p class="section-note">Mỗi ô nhập tối đa <?= number_format(TELEGRAM_PLAYER_TEXT_LIMIT, 0, ',', '.') ?> ký tự. Bỏ trống ô nào để dùng nội dung mẫu của ô đó.</p>
        <div class="split">
            <label class="field">
                <span>Hướng dẫn người chơi</span>
                <textarea name="player_guide" rows="7" maxlength="<?= TELEGRAM_PLAYER_TEXT_LIMIT ?>"><?= h($playerTexts['player_guide']) ?></textarea>
                <small>Bot gửi nội dung này khi người chơi dùng <code>/huongdan</code> hoặc bấm <strong>Hướng dẫn</strong>.</small>
            </label>
            <label class="field">
                <span>Hỗ trợ người chơi</span>
                <textarea name="player_support" rows="7" maxlength="<?= TELEGRAM_PLAYER_TEXT_LIMIT ?>"><?= h($playerTexts['player_support']) ?></textarea>
                <small>Điền cách liên hệ hoặc link hỗ trợ. Người chơi mở bằng <code>/hotro</code> hoặc nút <strong>Hỗ trợ</strong>.</small>
            </label>
        </div>
        <label class="field"><span>Mật khẩu admin hiện tại</span><input type="password" name="admin_password" required maxlength="72" autocomplete="current-password"></label>
        <button type="submit">Lưu cấu hình</button>
    </form>
</section>

<?php if ($publicGifts): ?>
<section class="panel">
    <h2>Thông báo giftcode đang công khai</h2>
    <p class="section-note">Chọn một mã còn lượt để đưa vào hàng gửi. Mỗi chat nhận một lần cho cùng mã.</p>
    <form method="post" data-confirm="Đưa giftcode đã chọn vào hàng gửi Telegram?">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="announce">
        <label class="field"><span>Giftcode</span>
            <select name="gift_id" required>
                <option value="">Chọn mã</option>
                <?php foreach ($publicGifts as $gift): ?>
                    <option value="<?= (int)$gift['id'] ?>"><?= h($gift['giftname']) ?> · <?= number_format((int)$gift['limit']) ?> lượt</option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Đưa vào hàng gửi</button>
    </form>
</section>
<?php endif; ?>

<section class="panel">
    <h2>Hàng gửi Telegram</h2>
    <p class="muted"><?= number_format((int)($totals['pending'] ?? 0)) ?> chờ gửi · <?= number_format((int)($totals['sent'] ?? 0)) ?> đã gửi · <?= number_format((int)($totals['failed'] ?? 0)) ?> lỗi</p>
    <?php if (!empty($totals['failed'])): ?>
        <form method="post" data-confirm="Đưa các tin lỗi vào hàng gửi lại?">
            <?= csrf_field() ?><input type="hidden" name="action" value="retry">
            <button class="btn secondary" type="submit">Gửi lại tin lỗi</button>
        </form>
    <?php endif; ?>
    <?php if ($jobs): ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Loại tin</th><th>Nơi nhận</th><th>Trạng thái</th><th>Số lần thử</th><th>Cập nhật</th></tr></thead>
            <tbody>
            <?php foreach ($jobs as $job): ?>
                <tr>
                    <td><?= h($kinds[$job['kind']] ?? $job['kind']) ?> #<?= (int)$job['subject_id'] ?></td>
                    <td><code><?= h($job['chat_id']) ?></code></td>
                    <td><?= h($labels[$job['state']] ?? $job['state']) ?><?php if ($job['last_error'] !== ''): ?><br><small><?= h($job['last_error']) ?></small><?php endif; ?></td>
                    <td><?= (int)$job['attempts'] ?></td>
                    <td><?= h($job['updated_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php require dirname(__DIR__) . '/app/admin_footer.php'; ?>
