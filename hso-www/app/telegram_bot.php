<?php
declare(strict_types=1);

require_once __DIR__ . '/telegram_queue.php';
require_once __DIR__ . '/account_approval.php';
require_once __DIR__ . '/telegram_players.php';
require_once __DIR__ . '/telegram_account_batch.php';

final class TelegramApiError extends RuntimeException
{
    public int $retryAfter;

    public function __construct(int $code, int $retryAfter = 0)
    {
        $message = match ($code) {
            400 => 'Telegram không nhận nội dung hoặc không tìm thấy chat.',
            401 => 'Telegram không chấp nhận token của bot.',
            403 => 'Bot chưa được phép gửi tin vào chat.',
            409 => 'Bot đang dùng webhook hoặc có tiến trình khác đang lấy tin.',
            429 => 'Telegram yêu cầu chờ trước khi gửi tiếp.',
            default => 'Máy chủ chưa kết nối được với Telegram.',
        };
        parent::__construct($message, $code);
        $this->retryAfter = max(0, min(86400, $retryAfter));
    }
}

function telegram_api(string $token, string $method, array $parameters, int $timeout = 10)
{
    $handle = curl_init('https://api.telegram.org/bot' . $token . '/' . $method);
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($parameters ?: (object)[], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $body = curl_exec($handle);
    $httpCode = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);

    $response = is_string($body) ? json_decode($body, true, 32, JSON_BIGINT_AS_STRING) : null;
    if (!is_array($response) || ($response['ok'] ?? false) !== true) {
        $code = (int)($response['error_code'] ?? $httpCode);
        throw new TelegramApiError($code, (int)($response['parameters']['retry_after'] ?? 0));
    }
    return $response['result'] ?? null;
}

function telegram_identify_bot(callable $api): string
{
    $profile = $api('getMe');
    $username = telegram_bot_username($profile['username'] ?? null);
    if (($profile['is_bot'] ?? false) !== true || $username === null) {
        throw new TelegramApiError(0);
    }
    query('INSERT INTO web_telegram_bot_profile (id,username) VALUES (1,?)
           ON DUPLICATE KEY UPDATE username=VALUES(username)', [$username]);
    return $username;
}

function telegram_account_signature(array $account, string $operator, int $expires, string $token): string
{
    $data = json_encode([
        'account_approve', (string)$account['id'], $account['user'], $account['create_time'], $operator, $expires,
    ], JSON_THROW_ON_ERROR);
    return substr(hash_hmac('sha256', $data, $token), 0, 24);
}

function telegram_approve_button(array $account, string $operator, string $token): array
{
    $expires = time() + 86400;
    $signature = telegram_account_signature($account, $operator, $expires, $token);
    return [
        'text' => 'Duyệt ' . $account['user'],
        'callback_data' => 'a:' . $account['id'] . ':' . $expires . ':' . $signature,
    ];
}

function telegram_private_sender(array $message, array $sender): ?string
{
    $chat = $message['chat'] ?? [];
    $from = telegram_numeric_id($sender['id'] ?? null);
    if (($chat['type'] ?? '') !== 'private' || ($sender['is_bot'] ?? true) !== false
        || $from === null || $from !== telegram_numeric_id($chat['id'] ?? null)) {
        return null;
    }
    return $from;
}

function telegram_require_approval_operator(string $operator): void
{
    $stored = one('SELECT value_json FROM web_settings WHERE id=1 FOR UPDATE');
    $telegram = telegram_settings(json_decode($stored['value_json'] ?? '{}', true) ?: []);
    if (!$telegram['approval_enabled'] || !in_array($operator, $telegram['approval_users'], true)) {
        throw new InvalidArgumentException('Chỉ Telegram ID được cấp quyền mới có thể duyệt trong chat riêng.');
    }
}

function telegram_approve_callback(array $callback, callable $api, string $token): void
{
    $queryId = $callback['id'] ?? null;
    if (!is_string($queryId) || $queryId === '') {
        return;
    }
    $operator = telegram_private_sender((array)($callback['message'] ?? []), (array)($callback['from'] ?? []));
    $alert = true;
    $answer = 'Chỉ Telegram ID được cấp quyền mới có thể duyệt trong chat riêng.';
    if ($operator !== null) {
        try {
            db()->beginTransaction();
            telegram_require_approval_operator($operator);

            $data = $callback['data'] ?? '';
            if (!is_string($data) || !preg_match('/\Aa:([1-9][0-9]{0,9}):([0-9]{10}):([a-f0-9]{24})\z/D', $data, $match)
                || (float)$match[1] > 2147483647 || (int)$match[2] < time()) {
                throw new InvalidArgumentException('Nút duyệt đã hết hạn hoặc chưa hợp lệ. Gõ /choduyet để lấy nút mới.');
            }

            $account = one('SELECT id,user,status,`lock`,create_time FROM account WHERE id=? FOR UPDATE', [(int)$match[1]]);
            if (!$account || !hash_equals(telegram_account_signature($account, $operator, (int)$match[2], $token), $match[3])) {
                throw new InvalidArgumentException('Nút duyệt chưa hợp lệ. Gõ /choduyet để lấy nút mới.');
            }
            approve_pending_game_account($account, 'telegram:' . $operator);
            db()->commit();
            $answer = 'Đã duyệt ' . $account['user'] . '. Người chơi đăng nhập lại game.';
            $alert = false;
        } catch (Throwable $error) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            if ($error instanceof InvalidArgumentException) {
                $answer = $error->getMessage();
            } else {
                error_log('[SPARKS Telegram] Lỗi khi lưu duyệt tài khoản.');
                $answer = 'Chưa duyệt được tài khoản. Hãy thử lại.';
            }
        }
    }

    $api('answerCallbackQuery', [
        'callback_query_id' => $queryId, 'text' => $answer, 'show_alert' => $alert,
    ]);
}

function telegram_approve_many(string $operator, string $argument, callable $api): void
{
    $names = array_values(array_unique(preg_split('/[\s,;]+/', trim($argument), -1, PREG_SPLIT_NO_EMPTY)));
    if (!$names || count($names) > GAME_ACCOUNT_BATCH_LIMIT
        || array_filter($names, static fn(string $name): bool => !game_credential($name))) {
        $api('sendMessage', [
            'chat_id' => $operator,
            'text' => 'Dùng /duyet ten1 ten2 để duyệt tối đa ' . GAME_ACCOUNT_BATCH_LIMIT . ' tài khoản mỗi lệnh.',
        ]);
        return;
    }

    try {
        db()->beginTransaction();
        telegram_require_approval_operator($operator);
        $markers = implode(',', array_fill(0, count($names), '?'));
        $accounts = query("SELECT id,user,status,`lock` FROM account
                           WHERE user IN ($markers) ORDER BY id FOR UPDATE", $names)->fetchAll();
        $approved = array_column(approve_pending_game_accounts($accounts, 'telegram:' . $operator), 'user');
        db()->commit();

        $text = 'Đã duyệt ' . count($approved) . ' tài khoản.';
        if ($approved) {
            $text .= "\n" . implode(', ', $approved) . "\nNgười chơi có thể đăng nhập lại game.";
        }
        $skipped = array_udiff($names, $approved, 'strcasecmp');
        if ($skipped) {
            $text .= "\n\nBỏ qua những tên sau vì tài khoản đã duyệt, chưa thể duyệt hoặc không tìm thấy.\n" . implode(', ', $skipped);
        }
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        if ($error instanceof InvalidArgumentException) {
            $text = $error->getMessage();
        } else {
            error_log('[SPARKS Telegram] Lỗi khi duyệt nhiều tài khoản.');
            $text = 'Chưa duyệt được danh sách. Hãy thử lại.';
        }
    }
    $api('sendMessage', ['chat_id' => $operator, 'text' => $text, 'protect_content' => true]);
}

function telegram_handle_update(array $update, callable $api, string $token, string $botUsername): void
{
    if (is_array($update['callback_query'] ?? null)) {
        $callback = $update['callback_query'];
        $data = $callback['data'] ?? null;
        if (is_string($data) && str_starts_with($data, 'ab:')) {
            telegram_account_batch_callback($callback, $api);
            return;
        }
        $topic = match ($data) {
            'p:guide' => 'guide',
            'p:support' => 'support',
            default => null,
        };
        $isGiftPage = is_string($data) && preg_match('/\Ag:([1-9][0-9]?)\z/D', $data, $page);
        if ($topic !== null || $isGiftPage) {
            $message = (array)($callback['message'] ?? []);
            $peer = telegram_private_sender($message, (array)($callback['from'] ?? []));
            $queryId = $callback['id'] ?? null;
            $messageId = $message['message_id'] ?? null;
            if ($peer !== null && is_string($queryId) && is_int($messageId) && $messageId > 0) {
                $api('answerCallbackQuery', ['callback_query_id' => $queryId]);
                if ($topic !== null) {
                    telegram_send_player_info($peer, $api, $topic);
                } else {
                    telegram_player_gift_page($peer, $api, (int)$page[1], $messageId);
                }
            }
        } else {
            telegram_approve_callback($callback, $api, $token);
        }
        return;
    }

    $message = $update['message'] ?? $update['channel_post'] ?? null;
    if (!is_array($message) || !is_string($message['text'] ?? null)) {
        return;
    }
    $text = trim($message['text']);
    $peer = telegram_private_sender($message, (array)($message['from'] ?? []));
    if (!str_starts_with($text, '/')) {
        if ($peer !== null && telegram_activation_pending($peer)) {
            telegram_submit_activation($peer, $text, $api);
        }
        return;
    }
    if (!preg_match('/\A\/(id|start|choduyet|duyet|khoa|xoa|kichhoat|giftcode|huongdan|hotro)(?:@([a-z0-9_]+))?(?:[ \t]+([^\r\n]+))?\z/iD',
        $text, $parts, PREG_UNMATCHED_AS_NULL)) {
        return;
    }
    if (isset($parts[2]) && strcasecmp($parts[2], $botUsername) !== 0) {
        return;
    }

    $command = strtolower($parts[1]);
    $argument = $parts[3] ?? '';
    if ($argument !== '' && !in_array($command, ['start', 'duyet', 'khoa', 'xoa', 'kichhoat'], true)) {
        return;
    }
    $chat = telegram_numeric_id($message['chat']['id'] ?? null, true);
    $groupCommand = isset($parts[2]) && in_array($message['chat']['type'] ?? '', ['group', 'supergroup', 'channel'], true);
    if ($command === 'id' && $chat !== null && ($peer !== null || $groupCommand)) {
        $api('sendMessage', ['chat_id' => $chat, 'text' => 'ID chat Telegram: ' . $chat]);
        return;
    }
    if ($peer === null) {
        return;
    }
    if ($command === 'start') {
        telegram_player_welcome($peer, $api);
        return;
    }
    if ($command === 'giftcode') {
        telegram_player_gift_page($peer, $api);
        return;
    }
    if ($command === 'huongdan' || $command === 'hotro') {
        telegram_send_player_info($peer, $api, $command === 'huongdan' ? 'guide' : 'support');
        return;
    }
    if ($command === 'kichhoat') {
        if ($argument === '') {
            telegram_activation_prompt($peer, $api);
        } else {
            telegram_submit_activation($peer, trim($argument), $api);
        }
        return;
    }
    if ($command === 'khoa' || $command === 'xoa') {
        telegram_account_batch_request($peer, $command, $argument, $api);
        return;
    }

    $telegram = telegram_settings(settings(true));
    if (!$telegram['approval_enabled'] || !in_array($peer, $telegram['approval_users'], true)) {
        $api('sendMessage', ['chat_id' => $peer, 'text' => 'Telegram ID này chưa được cấp quyền duyệt tài khoản.']);
        return;
    }
    if ($command === 'duyet') {
        telegram_approve_many($peer, $argument, $api);
        return;
    }

    $accounts = query('SELECT a.id,a.user,a.create_time FROM account a
        LEFT JOIN web_telegram_activation_requests r ON r.account_id=a.id
        WHERE a.status=1 AND a.`lock`=0 ORDER BY r.account_id IS NULL,r.requested_at,a.id DESC LIMIT 8')->fetchAll();
    if (!$accounts) {
        $api('sendMessage', ['chat_id' => $peer, 'text' => 'Không còn tài khoản có thể duyệt.']);
        return;
    }
    $keyboard = [];
    foreach ($accounts as $account) {
        $keyboard[] = [telegram_approve_button($account, $peer, $token)];
    }
    $api('sendMessage', [
        'chat_id' => $peer,
        'text' => "Chọn tài khoản cần duyệt hoặc gửi /duyet ten1 ten2 để duyệt nhiều tên cùng lúc.",
        'protect_content' => true,
        'reply_markup' => ['inline_keyboard' => $keyboard],
    ]);
}

function telegram_delivery_payload(array $row, array $settings, string $token): ?array
{
    $telegram = telegram_settings($settings);
    $subject = (int)$row['subject_id'];
    $chat = (string)$row['chat_id'];
    if ($row['kind'] === 'account' || $row['kind'] === 'activation') {
        if (!$telegram['approval_enabled'] || !in_array($chat, $telegram['approval_users'], true)) {
            return null;
        }
        $account = one('SELECT id,user,create_time FROM account WHERE id=? AND status=1 AND `lock`=0', [$subject]);
        if (!$account) {
            return null;
        }
        $title = $row['kind'] === 'activation' ? 'Yêu cầu kích hoạt từ Telegram' : 'Tài khoản mới chờ duyệt';
        return [
            'chat_id' => $chat,
            'text' => $title . "\n" . $account['user'] . ' · #' . $account['id'],
            'protect_content' => true,
            'reply_markup' => ['inline_keyboard' => [[telegram_approve_button($account, $chat, $token)]]],
        ];
    }
    if ($row['kind'] !== 'giftcode' || !$telegram['gift_enabled'] || $chat !== $telegram['gift_chat']
        || !in_array($subject, telegram_public_ids($settings), true)) {
        return null;
    }
    $gift = telegram_public_gifts([$subject])[0] ?? null;
    if (!$gift) {
        return null;
    }
    return [
        'chat_id' => $chat,
        'text' => '<b>Giftcode mới · ' . h($settings['server_name']) . "</b>\nMã: <code>" . h($gift['giftname']) .
            "</code>\nLượt còn lại: " . number_format((int)$gift['limit']) . "\nNhập mã tại NPC đổi giftcode trong game.",
        'parse_mode' => 'HTML',
    ];
}

function telegram_flush_outbox(callable $api, string $token): void
{
    $rows = query("SELECT id,kind,subject_id,chat_id,attempts FROM web_telegram_outbox
                   WHERE state='pending' AND next_attempt_at<=NOW() ORDER BY next_attempt_at,id LIMIT 6")->fetchAll();
    foreach ($rows as $row) {
        $payload = telegram_delivery_payload($row, settings(true), $token);
        if ($payload === null) {
            query("UPDATE web_telegram_outbox SET state='cancelled',last_error=?,updated_at=NOW() WHERE id=?",
                ['Mã, tài khoản hoặc nơi nhận đã đổi trạng thái.', $row['id']]);
            continue;
        }

        try {
            $api('sendMessage', $payload);
        } catch (TelegramApiError $error) {
            $attempts = (int)$row['attempts'] + 1;
            $code = $error->getCode();
            $terminal = in_array($code, [400, 403], true) || $attempts >= 8;
            $delay = max($error->retryAfter, min(3600, 15 * (2 ** min($attempts - 1, 8))));
            query('UPDATE web_telegram_outbox SET state=?,attempts=?,next_attempt_at=TIMESTAMPADD(SECOND,?,NOW()),
                   last_error=?,updated_at=NOW() WHERE id=?',
                [$terminal ? 'failed' : 'pending', $attempts, $delay, $error->getMessage(), $row['id']]);
            if (in_array($code, [401, 409, 429], true)) {
                throw $error;
            }
            continue;
        }
        query("UPDATE web_telegram_outbox SET state='sent',attempts=attempts+1,last_error='',updated_at=NOW() WHERE id=?", [$row['id']]);
    }
}

function telegram_worker_heartbeat(string $error = ''): void
{
    query('INSERT INTO web_telegram_runtime (id,heartbeat_at,last_error) VALUES (1,NOW(),?)
           ON DUPLICATE KEY UPDATE heartbeat_at=NOW(),last_error=?', [$error, $error]);
}
