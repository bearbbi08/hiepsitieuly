<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('SPARKS_TELEGRAM_CLI', true);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/telegram_bot.php';

$token = trim((string)(getenv('SPARKS_TELEGRAM_BOT_TOKEN') ?: ($appConfig['telegram_bot_token'] ?? '')));
if (!preg_match('/\A[1-9][0-9]{3,19}:[a-zA-Z0-9_-]{20,120}\z/D', $token)) {
    fwrite(STDERR, "Điền token BotFather vào telegram_bot_token trong .private/web.json hoặc biến SPARKS_TELEGRAM_BOT_TOKEN.\n");
    exit(1);
}
if (!extension_loaded('curl') || !extension_loaded('pdo_mysql')) {
    fwrite(STDERR, "Bật curl và pdo_mysql trong cấu hình PHP CLI để chạy bot.\n");
    exit(1);
}

$lockName = 'hso_telegram_' . substr(hash('sha256', (string)$appConfig['db_name']), 0, 40);
$locked = false;
try {
    if (!one('SELECT id FROM web_settings WHERE id=1')) {
        throw new RuntimeException('Hãy hoàn tất cài website trước khi chạy bot.');
    }
    $locked = (int)query('SELECT GET_LOCK(?,0)', [$lockName])->fetchColumn() === 1;
    if (!$locked) {
        fwrite(STDERR, "Bot đã chạy cho database này.\n");
        exit(1);
    }
    telegram_schema_upgrade();
    $api = static function (string $method, array $payload = [], int $timeout = 10) use ($token) {
        return telegram_api($token, $method, $payload, $timeout);
    };
    $botUsername = '';
    $offset = 0;
    $lastUpdateAt = time();
    $lastError = '';
    while (true) {
        try {
            if ($botUsername === '') {
                $bot = $api('getMe');
                $botUsername = (string)($bot['username'] ?? '');
                if ($botUsername === '') {
                    throw new TelegramApiError(0);
                }
                echo "Bot @" . $botUsername . " đang chạy. Người chơi bấm Bắt đầu hoặc gửi /start. Admin dùng /id và /choduyet.\n";
            }

            // Telegram can restart update IDs after a week without new updates.
            if (time() - $lastUpdateAt >= 6 * 86400) {
                $offset = 0;
            }
            $updates = $api('getUpdates', [
                'offset' => $offset, 'timeout' => 6, 'limit' => 20,
                'allowed_updates' => ['message', 'callback_query', 'channel_post'],
            ], 14);
            if (!is_array($updates)) {
                throw new TelegramApiError(0);
            }
            telegram_worker_heartbeat();
            $lastError = '';
            foreach ($updates as $update) {
                if (!is_array($update) || !is_int($update['update_id'] ?? null)) {
                    continue;
                }
                try {
                    telegram_handle_update($update, $api, $token, $botUsername);
                } catch (TelegramApiError $error) {
                    if (!in_array($error->getCode(), [400, 403], true)) {
                        throw $error;
                    }
                    // A stale callback or a user blocking messages must not stall polling.
                }
                $offset = max($offset, $update['update_id'] + 1);
                $lastUpdateAt = time();
            }
            telegram_flush_outbox($api, $token);
        } catch (TelegramApiError $error) {
            $message = $error->getMessage();
            telegram_worker_heartbeat($message);
            if ($message !== $lastError) {
                fwrite(STDERR, $message . "\n");
                $lastError = $message;
            }
            sleep(max($error->retryAfter, in_array($error->getCode(), [401, 409], true) ? 30 : 8));
        }
    }
} catch (Throwable $error) {
    // Do not print request URLs, credentials or database statements to the console.
    fwrite(STDERR, "Bot dừng vì chưa đọc được cấu hình hoặc database web. Kiểm tra MySQL và quyền tạo bảng Telegram.\n");
    exit(1);
} finally {
    if ($locked) {
        try {
            query('SELECT RELEASE_LOCK(?)', [$lockName]);
        } catch (Throwable $error) {
            // A closed PDO connection releases its named lock.
        }
    }
}
