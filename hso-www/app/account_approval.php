<?php
declare(strict_types=1);

const GAME_ACCOUNT_BATCH_LIMIT = 25;

/** Approve the account row already locked by the caller in its transaction. */
function approve_pending_game_account(array $account, ?string $actor = null): void
{
    if (!db()->inTransaction()) {
        throw new LogicException('Duyệt tài khoản cần giao dịch.');
    }
    if ((int)$account['status'] === 0) {
        throw new InvalidArgumentException('Tài khoản này đã được duyệt.');
    }
    if ((int)$account['status'] !== 1) {
        throw new InvalidArgumentException('Trạng thái tài khoản cần được kiểm tra trước khi duyệt.');
    }
    if ((int)$account['lock'] !== 0) {
        throw new InvalidArgumentException('Tài khoản đang bị khóa. Mở khóa trước khi duyệt.');
    }

    $id = (int)$account['id'];
    $changed = query('UPDATE account SET status=0 WHERE id=? AND status=1 AND `lock`=0', [$id]);
    if ($changed->rowCount() !== 1) {
        throw new InvalidArgumentException('Trạng thái tài khoản vừa thay đổi. Hãy kiểm tra lại.');
    }
    audit('account_approved', (string)$id, [
        'user' => $account['user'], 'before' => 1, 'after' => 0, 'coin_charged' => 0,
    ], $actor);
}

/** Approve eligible account rows locked by the caller in a single transaction. */
function approve_pending_game_accounts(array $accounts, ?string $actor = null): array
{
    $approved = [];
    foreach ($accounts as $account) {
        if ((int)$account['status'] === 1 && (int)$account['lock'] === 0) {
            approve_pending_game_account($account, $actor);
            $approved[] = $account;
        }
    }
    return $approved;
}
