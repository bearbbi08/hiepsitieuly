<?php
declare(strict_types=1);

require_once __DIR__ . '/account_approval.php';
require_once __DIR__ . '/live_game.php';

const GAME_ACCOUNT_BATCH_PREVIEW_SECONDS = 300;
const GAME_ACCOUNT_BATCH_LABELS = ['lock' => 'Khóa', 'delete' => 'Xóa'];

function game_account_batch_ids($selection): array
{
    if (!is_array($selection) || !$selection || count($selection) > GAME_ACCOUNT_BATCH_LIMIT) {
        throw new InvalidArgumentException('Chọn từ 1 đến ' . GAME_ACCOUNT_BATCH_LIMIT . ' tài khoản.');
    }
    $ids = array_map(static fn($value): int => gift_uint($value, 1, 2147483647, 'ID tài khoản'), $selection);
    return array_values(array_unique($ids));
}

function game_account_delete_connection(): array
{
    $health = live_read('/v1/status');
    if (($health['game_account_admin_version'] ?? 0) !== 1) {
        throw new InvalidArgumentException('Cập nhật WebAdmin JAR hỗ trợ xóa tài khoản và khởi động lại game.');
    }
    return $health;
}

function game_account_batch_preview(string $operation, array $accounts): array
{
    if (!$accounts) {
        throw new InvalidArgumentException('Không tìm thấy tài khoản nào trong danh sách.');
    }
    return [
        'operation' => $operation,
        'accounts' => $accounts,
        'instance_id' => $operation === 'delete' ? game_account_delete_connection()['instance_id'] : null,
        'token' => bin2hex(random_bytes(16)),
        'expires' => time() + GAME_ACCOUNT_BATCH_PREVIEW_SECONDS,
    ];
}

function game_account_batch_result(array $account, string $state, string $message): array
{
    return ['id' => (int)$account['id'], 'user' => $account['user'], 'state' => $state, 'message' => $message];
}

function game_account_batch_lock(array $accounts, ?string $actor): array
{
    $results = [];
    $ids = array_column($accounts, 'id');
    $markers = implode(',', array_fill(0, count($ids), '?'));
    db()->beginTransaction();
    try {
        $rows = array_column(query("SELECT id,user,create_time,`lock` FROM account
                                     WHERE id IN ($markers) ORDER BY id FOR UPDATE", $ids)->fetchAll(), null, 'id');
        foreach ($accounts as $account) {
            $id = (int)$account['id'];
            $current = $rows[$id] ?? null;
            if (!$current || $current['user'] !== $account['user'] || $current['create_time'] !== $account['create_time']) {
                $results[] = game_account_batch_result($account, 'skipped', 'Tài khoản đã đổi hoặc không còn tồn tại.');
                continue;
            }
            if ((int)$current['lock'] !== 0) {
                $results[] = game_account_batch_result($account, 'skipped', 'Tài khoản đã bị khóa từ trước.');
                continue;
            }
            query('UPDATE account SET `lock`=1 WHERE id=?', [$id]);
            audit('account_lock', (string)$id, ['user'=>$account['user'], 'bulk'=>true], $actor);
            $results[] = game_account_batch_result($account, 'done', 'Đã khóa đăng nhập.');
        }
        db()->commit();
        return $results;
    } finally {
        if (db()->inTransaction()) db()->rollBack();
    }
}

function game_account_batch_run(array $preview, int $adminId, string $actor, ?string $auditActor = null): array
{
    if ($preview['operation'] === 'lock') {
        return game_account_batch_lock($preview['accounts'], $auditActor);
    }
    if ($preview['operation'] !== 'delete') {
        throw new InvalidArgumentException('Thao tác xác nhận chưa hợp lệ.');
    }

    $deadline = microtime(true) + 15;
    $health = game_account_delete_connection();
    if ($health['instance_id'] !== $preview['instance_id']) {
        throw new InvalidArgumentException('Game vừa khởi động lại. Hãy chọn lại danh sách để xác nhận.');
    }

    $results = [];
    $stopped = false;
    foreach ($preview['accounts'] as $account) {
        if ($stopped || microtime(true) >= $deadline) {
            $results[] = game_account_batch_result($account, 'not_sent', 'Chưa gửi lệnh. Đối chiếu kết quả danh sách này trước khi chọn lại.');
            continue;
        }
        $id = live_uuid();
        $params = ['account_id'=>(int)$account['id'], 'username'=>$account['user'], 'account_created_at'=>$account['create_time']];
        try {
            $result = live_dispatch($id, 'account_delete', $params, (string)$account['id'], $health, $adminId, $actor, $auditActor);
            $state = ($result['status'] ?? '') === 'done' ? 'done' : 'unknown';
            $message = (string)($result['message'] ?? 'Chưa nhận được kết quả xóa.');
        } catch (InvalidArgumentException $error) {
            $state = 'failed';
            $message = $error->getMessage();
        } catch (RuntimeException $error) {
            // The game may have committed the receipt before its response was lost.
            $receipt = one('SELECT status,result_json FROM web_live_commands WHERE request_id=?', [$id]);
            $state = $receipt ? 'unknown' : 'failed';
            $message = $error->getMessage();
            if (($receipt['status'] ?? '') === 'done') {
                $state = 'done';
                $message = (string)(json_decode((string)$receipt['result_json'], true)['message'] ?? 'Đã xóa tài khoản.');
            }
            $stopped = $state !== 'done';
        }
        if ($state === 'unknown') {
            $stopped = true;
            $message = 'Lệnh #' . substr($id, 0, 8) . ' chưa rõ kết quả. Xem Nhật ký lệnh game.';
        }
        $results[] = game_account_batch_result($account, $state, $message);
    }
    return $results;
}

function game_account_batch_summary(string $operation, array $results): string
{
    $done = count(array_filter($results, static fn(array $row): bool => $row['state'] === 'done'));
    $label = $operation === 'lock' ? 'Đã khóa' : 'Đã xóa';
    return $label . ' ' . $done . '/' . count($results) . ' tài khoản.';
}
