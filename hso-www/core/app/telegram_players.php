<?php
declare(strict_types=1);

const TELEGRAM_ACTIVATION_PROMPT = 'Gửi tên tài khoản game của bạn để yêu cầu kích hoạt.';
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

function telegram_player_gift_page(string $peer, callable $api, int $page = 1, ?int $messageId = null): void
{
    $gifts = telegram_player_gifts(settings(true));
    $pages = max(1, (int)ceil(count($gifts) / TELEGRAM_GIFTS_PER_PAGE));
    $page = max(1, min($page, $pages));
    $visible = array_slice($gifts, ($page - 1) * TELEGRAM_GIFTS_PER_PAGE, TELEGRAM_GIFTS_PER_PAGE);

    $text = "<b>Giftcode công khai còn lượt</b>\n";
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

    $payload = [
        'chat_id' => $peer,
        'text' => $text,
        'parse_mode' => 'HTML',
        'link_preview_options' => ['is_disabled' => true],
        'reply_markup' => ['inline_keyboard' => $buttons ? [$buttons] : []],
    ];
    if ($messageId === null) {
        $api('sendMessage', $payload);
    } else {
        $api('editMessageText', $payload + ['message_id' => $messageId]);
    }
}

function telegram_activation_prompt(string $peer, callable $api, string $intro = '', bool $html = false): void
{
    $payload = [
        'chat_id' => $peer,
        'text' => $intro . "Chỉ gửi tên đăng nhập, giữ mật khẩu của bạn trên web.\n" . TELEGRAM_ACTIVATION_PROMPT,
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
        $register = 'Đăng ký mới đang tạm đóng. Bạn vẫn có thể gửi yêu cầu cho tài khoản đã tạo.';
    }

    $text = '<b>Chào mừng đến với ' . h($settings['server_name']) . "</b>\n\n<b>Kích hoạt tài khoản</b>\n"
        . "1. $register\n2. Trả lời tin này bằng tên tài khoản game của bạn.\n"
        . "3. Sau khi admin duyệt, đăng nhập lại game để tạo nhân vật hoặc chơi.\n";
    if ($site !== '') {
        $text .= '<a href="' . h($site . '/pages/kichhoat.php') . '">Đăng nhập để xem trạng thái</a>' . "\n";
    }

    $gifts = telegram_player_gifts($settings);
    $total = count($gifts);
    $text .= "\n<b>Giftcode hiện có</b>\n";
    if ($total === 0) {
        $text .= "Hiện chưa có giftcode công khai còn lượt.\n";
    } else {
        $text .= telegram_gift_lines(array_slice($gifts, 0, TELEGRAM_GIFTS_PER_PAGE)) . "\n";
        if ($total > TELEGRAM_GIFTS_PER_PAGE) {
            $text .= "Gõ /giftcode để xem đủ $total mã.\n";
        }
        $text .= "Nhập mã tại NPC đổi giftcode trong game.\n";
    }

    if ($telegram['approval_enabled'] && in_array($peer, $telegram['approval_users'], true)) {
        $text .= "\nQuản trị: /choduyet xem tài khoản chờ, /id xem ID Telegram.\n";
    }
    $text .= "\nDùng /kichhoat để mở lại ô nhập tên hoặc /giftcode để cập nhật mã.\n\n";
    telegram_activation_prompt($peer, $api, $text, true);
}

function telegram_is_activation_reply(array $message, string $botUsername): bool
{
    $reply = $message['reply_to_message'] ?? [];
    $sender = $reply['from'] ?? [];
    return ($sender['is_bot'] ?? false) === true
        && is_string($sender['username'] ?? null)
        && strcasecmp($sender['username'], $botUsername) === 0
        && is_string($reply['text'] ?? null)
        && str_ends_with($reply['text'], TELEGRAM_ACTIVATION_PROMPT);
}

function telegram_submit_activation(string $peer, string $username, callable $api): void
{
    if (!game_credential($username)) {
        telegram_activation_prompt($peer, $api, "Tên tài khoản gồm tối đa 15 ký tự chữ, số, @ hoặc dấu chấm.\n\n");
        return;
    }
    if (!rate_attempt('telegram_activation', $peer)) {
        $api('sendMessage', ['chat_id' => $peer, 'text' => 'Bạn đã gửi nhiều yêu cầu. Vui lòng chờ 15 phút rồi thử lại.']);
        return;
    }

    $settings = settings(true);
    db()->beginTransaction();
    try {
        $account = one("SELECT id,user FROM account WHERE user=? AND status=1 AND `lock`=0 LIMIT 1 FOR UPDATE", [$username]);
        if ($account) {
            $id = (int)$account['id'];
            $request = query('INSERT INTO web_telegram_activation_requests (account_id,requested_at) VALUES (?,NOW())
                              ON DUPLICATE KEY UPDATE requested_at=requested_at', [$id]);
            if ($request->rowCount() === 1) {
                audit('telegram_activation_requested', (string)$id, ['user' => $account['user']], 'telegram:' . $peer);
                telegram_queue_account($id, $settings, 'activation');
            }
        }
        db()->commit();
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        throw $error;
    }

    // The same reply avoids disclosing another account's status from a username alone.
    $site = telegram_settings($settings)['website_url'];
    $text = 'Đã nhận tên tài khoản. Yêu cầu hợp lệ sẽ được chuyển cho quản trị viên duyệt. Đăng nhập website để xem trạng thái.';
    $payload = ['chat_id' => $peer, 'text' => $text];
    if ($site !== '') {
        $payload['reply_markup'] = ['inline_keyboard' => [[
            ['text' => 'Xem trạng thái tài khoản', 'url' => $site . '/pages/kichhoat.php'],
        ]]];
    }
    $api('sendMessage', $payload);
}
