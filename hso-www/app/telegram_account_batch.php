<?php
declare(strict_types=1);

require_once __DIR__ . '/game_account_batch.php';

function telegram_require_management_operator(string $peer, array $settings): void
{
    if (!in_array($peer, telegram_settings($settings)['management_users'], true)) {
        throw new InvalidArgumentException('Telegram ID này chưa được cấp quyền khóa và xóa tài khoản.');
    }
}

function telegram_account_batch_request(string $peer, string $command, string $argument, callable $api): void
{
    $payload = ['chat_id' => $peer, 'protect_content' => true];
    try {
        telegram_require_management_operator($peer, settings(true));
        $operation = $command === 'khoa' ? 'lock' : 'delete';
        $names = array_values(array_unique(preg_split('/[\s,;]+/', trim($argument), -1, PREG_SPLIT_NO_EMPTY)));
        if (!$names || count($names) > GAME_ACCOUNT_BATCH_LIMIT
            || array_filter($names, static fn(string $name): bool => !game_login_name($name))) {
            throw new InvalidArgumentException('Dùng /' . $command . ' ten1 ten2, tối đa ' . GAME_ACCOUNT_BATCH_LIMIT . ' tài khoản mỗi lần.');
        }
        $markers = implode(',', array_fill(0, count($names), '?'));
        $accounts = query("SELECT id,user,create_time FROM account WHERE user IN ($markers) ORDER BY id", $names)->fetchAll();
        $preview = game_account_batch_preview($operation, $accounts);
        query('DELETE FROM web_telegram_account_batches WHERE expires_at<=NOW() LIMIT 50');
        query('INSERT INTO web_telegram_account_batches (operator_id,token,payload_json,expires_at)
               VALUES (?,?,?,TIMESTAMPADD(SECOND,?,NOW()))
               ON DUPLICATE KEY UPDATE token=VALUES(token),payload_json=VALUES(payload_json),expires_at=VALUES(expires_at)',
            [$peer, $preview['token'], json_encode($preview, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), GAME_ACCOUNT_BATCH_PREVIEW_SECONDS]);

        $label = GAME_ACCOUNT_BATCH_LABELS[$operation];
        $lines = array_map(static fn(array $row): string => '• ' . $row['user'] . ' (#' . $row['id'] . ')', $accounts);
        $payload['text'] = $label . ' ' . count($accounts) . " tài khoản\n" . implode("\n", $lines);
        $missing = array_udiff($names, array_column($accounts, 'user'), 'strcasecmp');
        if ($missing) {
            $payload['text'] .= "\n\nKhông tìm thấy " . implode(', ', $missing) . '.';
        }
        if ($operation === 'delete') {
            $payload['text'] .= "\n\nGame kiểm tra phiên HSO trước khi xóa bản ghi đăng nhập dùng chung.";
        }
        $payload['text'] .= "\n\nXác nhận danh sách trong 5 phút.";
        $payload['reply_markup'] = ['inline_keyboard' => [[
            ['text' => 'Xác nhận ' . ($operation === 'delete' ? 'xóa' : 'khóa'), 'callback_data' => 'ab:' . $preview['token']],
            ['text' => 'Hủy', 'callback_data' => 'ab:' . $preview['token'] . ':cancel'],
        ]]];
    } catch (PDOException $error) {
        error_log('[SPARKS Telegram account batch] ' . $error->getCode());
        $payload['text'] = 'Chưa tạo được danh sách. Kiểm tra kết nối database và thử lại.';
    } catch (InvalidArgumentException | RuntimeException $error) {
        $payload['text'] = $error->getMessage();
    }
    $api('sendMessage', $payload);
}

function telegram_account_batch_take(string $peer, string $token): array
{
    db()->beginTransaction();
    try {
        $stored = one('SELECT value_json FROM web_settings WHERE id=1 FOR UPDATE');
        telegram_require_management_operator($peer, json_decode($stored['value_json'] ?? '{}', true) ?: []);
        $batch = one('SELECT payload_json FROM web_telegram_account_batches
                      WHERE operator_id=? AND token=? AND expires_at>NOW() FOR UPDATE', [$peer, $token]);
        if (!$batch) {
            throw new InvalidArgumentException('Danh sách xác nhận đã hết hạn hoặc đã được xử lý. Hãy gửi lệnh mới.');
        }
        $preview = json_decode($batch['payload_json'], true, 512, JSON_THROW_ON_ERROR);
        query('DELETE FROM web_telegram_account_batches WHERE operator_id=? AND token=?', [$peer, $token]);
        db()->commit();
        return $preview;
    } finally {
        if (db()->inTransaction()) db()->rollBack();
    }
}

function telegram_account_batch_callback(array $callback, callable $api): void
{
    $queryId = $callback['id'] ?? null;
    $data = $callback['data'] ?? null;
    if (!is_string($queryId) || $queryId === '' || !is_string($data)
        || !preg_match('/\Aab:([a-f0-9]{32})(:cancel)?\z/D', $data, $parts)) {
        return;
    }
    $peer = telegram_private_sender((array)($callback['message'] ?? []), (array)($callback['from'] ?? []));
    try {
        if ($peer === null) {
            throw new InvalidArgumentException('Xác nhận trong chat riêng với bot.');
        }
        $preview = telegram_account_batch_take($peer, $parts[1]);
    } catch (InvalidArgumentException $error) {
        $api('answerCallbackQuery', ['callback_query_id'=>$queryId, 'text'=>$error->getMessage(), 'show_alert'=>true]);
        return;
    } catch (Throwable $error) {
        error_log('[SPARKS Telegram account batch] Không đọc được danh sách xác nhận.');
        $api('answerCallbackQuery', ['callback_query_id'=>$queryId, 'text'=>'Chưa đọc được danh sách xác nhận.', 'show_alert'=>true]);
        return;
    }

    $cancelled = isset($parts[2]);
    $api('answerCallbackQuery', ['callback_query_id'=>$queryId, 'text'=>$cancelled ? 'Đã hủy danh sách.' : 'Đang xử lý danh sách.']);
    if ($cancelled) {
        return;
    }

    try {
        $actor = 'telegram:' . $peer;
        $results = game_account_batch_run($preview, 0, $actor, $actor);
    } catch (PDOException $error) {
        error_log('[SPARKS Telegram account batch] ' . $error->getCode());
        $api('sendMessage', ['chat_id'=>$peer, 'text'=>'Chưa nhận được đầy đủ kết quả. Kiểm tra Nhật ký thao tác và Nhật ký lệnh game.', 'protect_content'=>true]);
        return;
    } catch (InvalidArgumentException | RuntimeException $error) {
        $api('sendMessage', ['chat_id'=>$peer, 'text'=>$error->getMessage(), 'protect_content'=>true]);
        return;
    }

    $heading = game_account_batch_summary($preview['operation'], $results);
    $lines = array_map(static fn(array $row): string => '• ' . $row['user'] . ' (#' . $row['id'] . ') — ' . $row['message'], $results);
    foreach (array_chunk($lines, 10) as $chunk) {
        $api('sendMessage', ['chat_id'=>$peer, 'text'=>$heading . "\n" . implode("\n", $chunk), 'protect_content'=>true]);
    }
}
