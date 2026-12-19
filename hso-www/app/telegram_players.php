<?php
declare(strict_types=1);

const TELEGRAM_GIFTS_PER_PAGE = 10;

function telegram_player_gifts(array $settings): array
{
    return array_values(array_filter(
        telegram_public_gifts(telegram_public_ids($settings)),
        static fn(array $gift): bool => trim((string)$gift['giftname']) !== ''
    ));
}

function telegram_gift_lines(array $gifts): string
{
    $lines = [];
    foreach ($gifts as $gift) {
        $remaining = number_format((int)$gift['limit'], 0, ',', '.');
        $lines[] = '• <code>' . h($gift['giftname']) . '</code> · ' . $remaining . ' lượt';
    }
    return implode("\n", $lines);
}

function telegram_player_gift_payload(string $peer, array $settings, int $page = 1, string $intro = ''): array
{
    $gifts = telegram_player_gifts($settings);
    $pages = max(1, (int)ceil(count($gifts) / TELEGRAM_GIFTS_PER_PAGE));
    $page = max(1, min($page, $pages));
    $visible = array_slice($gifts, ($page - 1) * TELEGRAM_GIFTS_PER_PAGE, TELEGRAM_GIFTS_PER_PAGE);

    $text = $intro . "<b>Giftcode công khai còn lượt</b>\n";
    if ($visible) {
        $text .= telegram_gift_lines($visible) . "\n\nNhập mã tại NPC đổi giftcode trong game.";
    } else {
        $text .= 'Hiện chưa có giftcode công khai còn lượt.';
    }
    if ($pages > 1) {
        $text .= "\nTrang $page/$pages";
    }

    $buttons = [];
    if ($page > 1) {
        $buttons[] = ['text' => 'Trang trước', 'callback_data' => 'g:' . ($page - 1)];
    }
    if ($page < $pages) {
        $buttons[] = ['text' => 'Trang sau', 'callback_data' => 'g:' . ($page + 1)];
    }
    $keyboard = $buttons ? [$buttons] : [];
    $keyboard[] = [
        ['text' => 'Hướng dẫn', 'callback_data' => 'p:guide'],
        ['text' => 'Hỗ trợ', 'callback_data' => 'p:support'],
    ];

    return [
        'chat_id' => $peer,
        'text' => $text,
        'parse_mode' => 'HTML',
        'link_preview_options' => ['is_disabled' => true],
        'reply_markup' => ['inline_keyboard' => $keyboard],
    ];
}

function telegram_player_gift_page(string $peer, callable $api, int $page = 1, ?int $messageId = null): void
{
    $payload = telegram_player_gift_payload($peer, settings(true), $page);
    if ($messageId === null) {
        $api('sendMessage', $payload);
    } else {
        $api('editMessageText', $payload + ['message_id' => $messageId]);
    }
}

function telegram_send_player_info(string $peer, callable $api, string $topic): void
{
    $telegram = telegram_settings(settings(true));
    $isGuide = $topic === 'guide';
    $title = $isGuide ? 'Hướng dẫn người chơi' : 'Hỗ trợ người chơi';
    $content = $telegram[$isGuide ? 'player_guide' : 'player_support'];
    $payload = [
        'chat_id' => $peer,
        'text' => $title . "\n\n" . $content,
        'link_preview_options' => ['is_disabled' => true],
    ];
    if (!$isGuide && $telegram['website_url'] !== '') {
        $payload['reply_markup'] = ['inline_keyboard' => [[
            ['text' => 'Trang hỗ trợ của game', 'url' => $telegram['website_url'] . '/thong_tin_game.php'],
        ]]];
    }
    $api('sendMessage', $payload);
}

function telegram_activation_prompt(string $peer, callable $api, string $intro = '', bool $html = false): void
{
    query('DELETE FROM web_telegram_activation_sessions WHERE expires_at<=NOW() LIMIT 50');
    query('INSERT INTO web_telegram_activation_sessions (chat_id,expires_at)
           VALUES (?,TIMESTAMPADD(MINUTE,15,NOW()))
           ON DUPLICATE KEY UPDATE expires_at=VALUES(expires_at)', [$peer]);
    $payload = [
        'chat_id' => $peer,
        'text' => $intro . "Gửi tên đăng nhập game để kích hoạt tài khoản.\nChỉ nhập tên tài khoản. Hãy giữ mật khẩu của bạn.",
        'link_preview_options' => ['is_disabled' => true],
        'reply_markup' => ['force_reply' => true, 'input_field_placeholder' => 'Nhập tên tài khoản game'],
    ];
    if ($html) {
        $payload['parse_mode'] = 'HTML';
    }
    $api('sendMessage', $payload);
}

function telegram_player_welcome(string $peer, callable $api): void
{
    $settings = settings(true);
    $telegram = telegram_settings($settings);
    $site = $telegram['website_url'];
    $register = $site === '' ? 'Đăng ký tài khoản trên website của game.'
        : '<a href="' . h($site . '/pages/dangky.php') . '">Đăng ký tài khoản</a> trên website.';
    if (empty($settings['registration_open'])) {
        $register = 'Đăng ký mới đang tạm đóng. Bạn vẫn có thể kích hoạt tài khoản đã tạo.';
    }

    $text = '<b>Chào mừng đến với ' . h($settings['server_name']) . "</b>\n\n"
        . $register . "\nBot sẽ gửi kết quả kích hoạt cùng giftcode còn lượt.\n"
        . "Dùng /huongdan để xem các bước chơi hoặc /hotro để mở thông tin hỗ trợ.\n";
    if ($telegram['approval_enabled'] && in_array($peer, $telegram['approval_users'], true)) {
        $text .= "\nAdmin dùng /choduyet để xem tài khoản chờ và /duyet ten1 ten2 để duyệt nhiều tài khoản.\n";
    }
    if (in_array($peer, $telegram['management_users'], true)) {
        $text .= "\nDùng /khoa ten1 ten2 hoặc /xoa ten1 ten2 để chọn nhiều tài khoản và xác nhận.\n";
    }
    telegram_activation_prompt($peer, $api, $text . "\n", true);
}

function telegram_activation_pending(string $peer): bool
{
    return one('SELECT 1 FROM web_telegram_activation_sessions WHERE chat_id=? AND expires_at>NOW()', [$peer]) !== null;
}

function telegram_activate_account(string $peer, string $username): bool
{
    db()->beginTransaction();
    try {
        $account = one('SELECT id,user,status,`lock` FROM account WHERE user=? LIMIT 1 FOR UPDATE', [$username]);
        if (!$account || (int)$account['lock'] !== 0 || !in_array((int)$account['status'], [0, 1], true)) {
            return false;
        }
        if ((int)$account['status'] === 1) {
            approve_pending_game_account($account, 'telegram-auto:' . $peer);
        }
        db()->commit();
        return true;
    } finally {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
    }
}

function telegram_submit_activation(string $peer, string $username, callable $api): void
{
    if (!rate_attempt('telegram_activation', $peer)) {
        $api('sendMessage', ['chat_id' => $peer, 'text' => 'Bạn đã gửi nhiều yêu cầu. Vui lòng chờ 15 phút rồi thử lại.']);
        return;
    }
    if (!game_credential($username)) {
        telegram_activation_prompt($peer, $api, "Tên tài khoản gồm tối đa 15 ký tự chữ, số, @ hoặc dấu chấm.\n\n");
        return;
    }
    if (!telegram_activate_account($peer, $username)) {
        telegram_activation_prompt($peer, $api, "Chưa kích hoạt được tài khoản. Kiểm tra tên đăng nhập hoặc liên hệ quản trị viên.\n\n");
        return;
    }

    $settings = settings(true);
    $intro = '✅ Tài khoản <code>' . h($username) . "</code> đã được duyệt. Bạn có thể đăng nhập lại game.\n\n";
    $payload = telegram_player_gift_payload($peer, $settings, 1, $intro);
    $site = telegram_settings($settings)['website_url'];
    if ($site !== '') {
        $payload['reply_markup']['inline_keyboard'][] = [
            ['text' => 'Xem trạng thái tài khoản', 'url' => $site . '/pages/kichhoat.php'],
        ];
    }
    $api('sendMessage', $payload);
    query('DELETE FROM web_telegram_activation_sessions WHERE chat_id=?', [$peer]);
}
