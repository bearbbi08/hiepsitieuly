<?php
declare(strict_types=1);

function telegram_numeric_id($value, bool $allowGroup = false): ?string
{
    if (!is_int($value) && !is_string($value)) {
        return null;
    }
    $id = (string)$value;
    $pattern = $allowGroup ? '/\A-?[1-9][0-9]{0,15}\z/D' : '/\A[1-9][0-9]{0,15}\z/D';
    if (!preg_match($pattern, $id)) {
        return null;
    }
    $magnitude = ltrim($id, '-');
    if (strlen($magnitude) === 16 && strcmp($magnitude, '4503599627370495') > 0) {
        return null;
    }
    return $id;
}

function telegram_gift_destination(string $value): ?string
{
    $value = trim($value);
    if (preg_match('/\A@[a-z][a-z0-9_]{4,31}\z/iD', $value)) {
        return strtolower($value);
    }
    return telegram_numeric_id($value, true);
}

function telegram_public_web_url(string $value): ?string
{
    $value = trim($value);
    if (strlen($value) > 300 || !filter_var($value, FILTER_VALIDATE_URL)) {
        return null;
    }
    $parts = parse_url($value);
    if (strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
        || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts))) {
        return null;
    }
    return rtrim($value, '/');
}

function telegram_settings(array $settings): array
{
    $raw = is_array($settings['telegram'] ?? null) ? $settings['telegram'] : [];
    $admins = [];
    foreach (array_slice((array)($raw['approval_users'] ?? []), 0, 10) as $id) {
        $id = telegram_numeric_id($id);
        if ($id !== null) {
            $admins[] = $id;
        }
    }
    $admins = array_values(array_unique($admins));
    $destination = is_string($raw['gift_chat'] ?? null) ? telegram_gift_destination($raw['gift_chat']) : null;
    $websiteUrl = is_string($raw['website_url'] ?? null) ? telegram_public_web_url($raw['website_url']) : null;
    return [
        'approval_enabled' => ($raw['approval_enabled'] ?? false) === true && $admins !== [],
        'approval_users' => $admins,
        'gift_enabled' => ($raw['gift_enabled'] ?? false) === true && $destination !== null,
        'gift_chat' => $destination ?? '',
        'website_url' => $websiteUrl ?? '',
    ];
}

function telegram_schema_upgrade(): void
{
    if (db()->inTransaction()) {
        throw new LogicException('Khởi tạo bảng Telegram cần thực hiện ngoài giao dịch.');
    }
    db()->exec("CREATE TABLE IF NOT EXISTS web_telegram_outbox (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        kind VARCHAR(12) NOT NULL,
        subject_id INT UNSIGNED NOT NULL,
        chat_id VARCHAR(64) NOT NULL,
        state VARCHAR(12) NOT NULL DEFAULT 'pending',
        attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        next_attempt_at DATETIME NOT NULL,
        last_error VARCHAR(180) NOT NULL DEFAULT '',
        updated_at DATETIME NOT NULL,
        UNIQUE KEY notification (kind, subject_id, chat_id),
        KEY delivery (state, next_attempt_at, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS web_telegram_runtime (
        id INT PRIMARY KEY,
        heartbeat_at DATETIME NOT NULL,
        last_error VARCHAR(180) NOT NULL DEFAULT ''
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    db()->exec("CREATE TABLE IF NOT EXISTS web_telegram_activation_requests (
        account_id INT NOT NULL PRIMARY KEY,
        requested_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function telegram_missing_table(PDOException $error): bool
{
    return (int)($error->errorInfo[1] ?? 0) === 1146;
}

function telegram_enqueue(string $kind, int $subjectId, string $chat): bool
{
    try {
        $write = query("INSERT INTO web_telegram_outbox (kind,subject_id,chat_id,next_attempt_at,updated_at)
            VALUES (?,?,?,NOW(),NOW())
            ON DUPLICATE KEY UPDATE
                attempts=IF(state='cancelled',0,attempts),
                next_attempt_at=IF(state='cancelled',NOW(),next_attempt_at),
                last_error=IF(state='cancelled','',last_error),
                updated_at=IF(state='cancelled',NOW(),updated_at),
                state=IF(state='cancelled','pending',state)", [$kind, $subjectId, $chat]);
        return $write->rowCount() > 0;
    } catch (PDOException $error) {
        if (!telegram_missing_table($error)) {
            throw $error;
        }
        // A partial database restore must not disable registration or publishing giftcodes.
        error_log('[SPARKS Telegram] Thiếu bảng gửi tin. Lưu cấu hình bot để tạo lại bảng.');
        return false;
    }
}

function telegram_queue_account(int $id, array $settings, string $kind = 'account'): void
{
    $telegram = telegram_settings($settings);
    if ($telegram['approval_enabled']) {
        foreach ($telegram['approval_users'] as $recipient) {
            telegram_enqueue($kind, $id, $recipient);
        }
    }
}

function telegram_public_ids(array $settings): array
{
    return array_map('intval', array_slice((array)($settings['public_codes'] ?? []), 0, 100));
}

function telegram_public_gifts(array $ids): array
{
    if ($ids === []) {
        return [];
    }
    $markers = implode(',', array_fill(0, count($ids), '?'));
    return query("SELECT id,giftname,`limit` FROM giftcode
        WHERE id IN ($markers) AND giftfor='0' AND `limit`>0 ORDER BY id DESC", $ids)->fetchAll();
}

function telegram_queue_gifts(array $ids, array $settings): int
{
    $telegram = telegram_settings($settings);
    if (!$telegram['gift_enabled']) {
        return 0;
    }

    $public = array_values(array_intersect(telegram_public_ids($settings), $ids));
    $queued = 0;
    foreach (telegram_public_gifts($public) as $gift) {
        if (telegram_enqueue('giftcode', (int)$gift['id'], $telegram['gift_chat'])) {
            $queued++;
        }
    }
    return $queued;
}
