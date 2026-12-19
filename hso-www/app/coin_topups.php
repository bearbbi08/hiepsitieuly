<?php
declare(strict_types=1);

require_once __DIR__ . '/coins.php';

function hso_topups_schema_sql(): string
{
    return <<<'SQL'
CREATE TABLE IF NOT EXISTS web_coin_topups (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    request_key CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    account_id INT NOT NULL,
    account_user VARCHAR(80) NOT NULL,
    vnd_amount BIGINT UNSIGNED NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    bank_ref VARCHAR(64) CHARACTER SET ascii COLLATE ascii_general_ci NULL UNIQUE,
    coins BIGINT UNSIGNED DEFAULT NULL,
    admin_id INT UNSIGNED DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at TIMESTAMP NULL DEFAULT NULL,
    INDEX ix_hso_topup_account (account_id, id),
    INDEX ix_hso_topup_status (status, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL;
}

function hso_topups_layout(): array
{
    $engine = one("SELECT LOWER(ENGINE) AS engine FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='web_coin_topups'");
    if (!$engine) return ['state'=>'missing', 'sql'=>hso_topups_schema_sql(), 'issues'=>[]];
    if ($engine['engine'] !== 'innodb') return ['state'=>'invalid', 'sql'=>'', 'issues'=>['ENGINE InnoDB']];
    $columns = query("SELECT COLUMN_NAME FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='web_coin_topups'")->fetchAll(PDO::FETCH_COLUMN);
    $required = ['id','request_key','account_id','account_user','vnd_amount','status','bank_ref','coins','admin_id','created_at','processed_at'];
    $missingColumns = array_diff($required, $columns);
    $unique = query("SELECT MAX(COLUMN_NAME) FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='web_coin_topups' AND NON_UNIQUE=0
        GROUP BY INDEX_NAME HAVING COUNT(*)=1 AND MAX(SUB_PART) IS NULL")->fetchAll(PDO::FETCH_COLUMN);
    $missingKeys = array_diff(['id','request_key','bank_ref'], $unique);
    $optional = [
        'admin_id'=>'INT UNSIGNED DEFAULT NULL',
        'created_at'=>'TIMESTAMP NULL DEFAULT NULL',
        'processed_at'=>'TIMESTAMP NULL DEFAULT NULL',
    ];
    $issues = [...$missingColumns, ...array_map(static fn(string $key): string => 'UNIQUE (' . $key . ')', $missingKeys)];
    if (array_diff($missingColumns, array_keys($optional)) || in_array('id', $missingKeys, true)) {
        return ['state'=>'invalid', 'sql'=>'', 'issues'=>$issues];
    }
    $changes = [];
    foreach ($missingColumns as $column) $changes[] = "ADD COLUMN `$column` " . $optional[$column];
    foreach ($missingKeys as $key) $changes[] = "ADD UNIQUE (`$key`)";
    return $changes
        ? ['state'=>'repair', 'sql'=>'ALTER TABLE web_coin_topups' . "\n    " . implode(",\n    ", $changes), 'issues'=>$issues]
        : ['state'=>'ready', 'sql'=>'', 'issues'=>[]];
}

function hso_topups_ready(): bool
{
    return hso_topups_layout()['state'] === 'ready';
}

function hso_topup_bank(): ?array
{
    $settings = settings();
    if (!$settings['bank_name'] || !$settings['bank_account'] || !$settings['bank_owner']) {
        return null;
    }
    return ['name' => $settings['bank_name'], 'account' => $settings['bank_account'], 'owner' => $settings['bank_owner']];
}

function hso_topup_info(array $player): array
{
    $bank = hso_topup_bank();
    $ready = hso_topups_ready();
    $history = $ready ? query('SELECT id,vnd_amount,coins,status,created_at FROM web_coin_topups
        WHERE account_id=? AND account_user=? ORDER BY id DESC LIMIT 30', [$player['id'], $player['user']])->fetchAll() : [];
    return ['bank' => $bank, 'can_create' => $ready && $bank !== null && (int)$player['status'] === 0, 'history' => $history];
}

function hso_topup_create(array $player, string $request, int $vnd): string
{
    if (!hso_topups_ready() || hso_topup_bank() === null) {
        throw new InvalidArgumentException('Trang nạp Coin đang chờ admin cấu hình.');
    }
    if (!preg_match('/\A[a-f0-9]{32}\z/D', $request) || (int)$player['status'] !== 0) {
        throw new InvalidArgumentException('Hãy dùng tài khoản đã duyệt và tải lại biểu mẫu.');
    }
    $fields = [$request, $player['id'], $player['user'], $vnd];
    $existing = 'SELECT id FROM web_coin_topups WHERE request_key=? AND account_id=? AND account_user=? AND vnd_amount=?';
    if ($previous = one($existing, $fields)) {
        return (string)$previous['id'];
    }
    if (!rate_attempt('hso-topup', (string)$player['id'], 20)) {
        throw new InvalidArgumentException('Bạn đã tạo nhiều phiếu. Hãy xem lịch sử nạp trước khi thử lại.');
    }
    try {
        query('INSERT INTO web_coin_topups (request_key,account_id,account_user,vnd_amount,created_at) VALUES (?,?,?,?,CURRENT_TIMESTAMP)',
            [$request, $player['id'], $player['user'], $vnd]);
        return db()->lastInsertId();
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) !== 1062 || !($previous = one($existing, $fields))) {
            throw $error;
        }
        return (string)$previous['id'];
    }
}

function hso_topup_review(array $admin, int $id, string $action, string $bank, int $coins): void
{
    if (!in_array($action, ['approve','reject'], true) || $id < 1) {
        throw new InvalidArgumentException('Thao tác hoặc mã phiếu không hợp lệ.');
    }
    if (!hso_topups_ready()) {
        throw new InvalidArgumentException('Hoàn tất thiết lập bảng phiếu nạp trước.');
    }
    if ($action === 'approve' && !coin_schema_ready()) {
        throw new InvalidArgumentException('Mở Nạp & chỉnh Coin để hoàn tất nâng cấp ví trước khi duyệt.');
    }
    if ($action === 'reject' && query("SELECT LOWER(ENGINE) FROM information_schema.TABLES
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='web_audit'")->fetchColumn() !== 'innodb') {
        throw new InvalidArgumentException('Kiểm tra bảng Nhật ký thao tác trước khi từ chối phiếu.');
    }
    if ($action === 'approve' && !preg_match('/\A[A-Z0-9._:-]{4,64}\z/D', $bank)) {
        throw new InvalidArgumentException('Nhập mã giao dịch ngân hàng đã đối chiếu.');
    }
    db()->beginTransaction();
    try {
        $topup = one('SELECT * FROM web_coin_topups WHERE id=? FOR UPDATE', [$id]);
        if (!$topup) {
            throw new InvalidArgumentException('Phiếu nạp không tồn tại.');
        }
        $status = $action === 'approve' ? 'approved' : 'rejected';
        if ($topup['status'] === $status && ($status === 'rejected'
            || ($topup['bank_ref'] === $bank && (int)$topup['coins'] === $coins))) {
            db()->commit();
            return;
        }
        if ($topup['status'] !== 'pending') {
            throw new InvalidArgumentException('Phiếu nạp đã được xử lý.');
        }
        if ($action === 'approve') {
            coin_check_runtime();
            $account = one('SELECT id,user,coin,status,`lock`,ac_admin FROM account WHERE id=? FOR UPDATE', [$topup['account_id']]);
            if (!$account || $account['user'] !== $topup['account_user'] || (int)$account['lock'] !== 0 || (int)$account['status'] !== 0) {
                throw new InvalidArgumentException('Tài khoản nhận Coin cần còn hiệu lực và đã được duyệt.');
            }
            if (coin_seed_locked($account)) {
                $account['coin'] = max((int)$account['coin'], COIN_GM_DEFAULT);
            }
            $before = coin_integer((string)$account['coin']);
            if ($coins < 1 || $coins > COIN_MAX - $before) {
                throw new InvalidArgumentException('Số Coin cộng vào sẽ vượt giới hạn ví.');
            }
            query("UPDATE web_coin_topups SET status='approved', bank_ref=?, coins=?, admin_id=?, processed_at=CURRENT_TIMESTAMP WHERE id=?",
                [$bank, $coins, $admin['id'], $id]);
            $fingerprint = hash('sha256', json_encode([$id, $bank, $coins], JSON_THROW_ON_ERROR));
            coin_write_locked($account, 'topup:' . $id, $fingerprint, 'admin:' . $admin['id'], 'topup', $coins,
                $before, $before + $coins, 'Duyệt phiếu nạp HSO #' . $id);
        } else {
            query("UPDATE web_coin_topups SET status='rejected', admin_id=?, processed_at=CURRENT_TIMESTAMP WHERE id=?",
                [$admin['id'], $id]);
        }
        audit('coin_topup_' . $status, (string)$id, ['coins'=>$coins, 'vnd'=>$topup['vnd_amount']]);
        db()->commit();
    } catch (Throwable $error) {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        if ($error instanceof PDOException && (int)($error->errorInfo[1] ?? 0) === 1062) {
            throw new InvalidArgumentException('Mã giao dịch ngân hàng đã được dùng.');
        }
        throw $error;
    }
}

function hso_topup_label(string|int|null $status): string
{
    return match ($status) {
        'approved' => 'Đã cộng Coin',
        'rejected' => 'Từ chối',
        'pending' => 'Chờ đối soát',
        default => 'Cần kiểm tra',
    };
}
