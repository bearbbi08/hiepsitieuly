<?php
declare(strict_types=1);

require_once __DIR__ . '/telegram_queue.php';

function create_game_account(string $name, string $password, string $confirmation, array $settings,
                             bool $byAdmin = false, bool $approve = false): int
{
    if (!preg_match('/\A[a-zA-Z0-9]{4,15}\z/D', $name)) {
        throw new InvalidArgumentException('Tên tài khoản cần 4–15 chữ hoặc số, không dấu.');
    }
    if (!game_credential($password, 6)) {
        throw new InvalidArgumentException('Mật khẩu cần 6–15 ký tự: chữ, số, @ hoặc dấu chấm.');
    }
    if ($password !== $confirmation) {
        throw new InvalidArgumentException('Hai mật khẩu chưa khớp.');
    }

    $status = $byAdmin && $approve ? 0 : 1;
    $lock = 'hso_register_' . substr(hash('sha256', strtolower($name)), 0, 40);
    if ((int)query('SELECT GET_LOCK(?,5)', [$lock])->fetchColumn() !== 1) {
        throw new InvalidArgumentException('Hệ thống đang bận. Hãy thử lại.');
    }
    try {
        db()->beginTransaction();
        if (one('SELECT id FROM account WHERE user=? LIMIT 1', [$name])) {
            throw new InvalidArgumentException('Tên tài khoản đã tồn tại.');
        }
        try {
            query('INSERT INTO account (user,pass,coin,`char`,status,`lock`,ac_admin,admin_web,ip)
                VALUES (?,?,0,?, ?,0,0,0,?)', [$name,game_password_hash($password),'[]',$status,substr($_SERVER['REMOTE_ADDR'] ?? '',0,64)]);
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) {
                throw new InvalidArgumentException('Tên tài khoản đã tồn tại.', 0, $e);
            }
            throw $e;
        }
        $id = (int)db()->lastInsertId();
        if ($byAdmin) {
            audit('account_create', (string)$id, ['user' => $name, 'status' => $status]);
        } else {
            audit('game_register', $name, [], 'player:' . $id);
        }
        if ($status === 1) {
            telegram_queue_account($id, $settings);
        }
        db()->commit();
        return $id;
    } finally {
        if (db()->inTransaction()) db()->rollBack();
        query('SELECT RELEASE_LOCK(?)', [$lock]);
    }
}
