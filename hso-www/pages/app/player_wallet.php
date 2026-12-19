<?php
declare(strict_types=1);

const PLAYER_WALLET_MAX = 20000000000;

function wallet_characters(array $account): array
{
    $names = json_decode((string)$account['char'], true);
    if (!is_array($names)) {
        return [];
    }
    $names = array_slice(array_values(array_filter($names, static fn($name) => is_string($name) && $name !== '')), 0, 3);
    if (!$names) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($names), '?'));
    return query("SELECT id,name,level FROM player WHERE name IN ($placeholders) ORDER BY id", $names)->fetchAll();
}

function wallet_id(string $value, string $label): int
{
    return gift_uint($value, 1, 2147483647, $label);
}

function wallet_amount(string $field, string $label): int
{
    $value = input($field);
    if ($value === '') {
        return 0;
    }
    if (!digits($value) || strlen($value) > 11 || (float)$value > PLAYER_WALLET_MAX) {
        throw new InvalidArgumentException($label . ' phải là số nguyên từ 0 đến 20.000.000.000.');
    }
    return (int)$value;
}

function wallet_selection(): array
{
    $username = is_string($_GET['wallet_user'] ?? null) ? trim($_GET['wallet_user']) : '';
    $username = substr($username, 0, 80);
    $account = $username === '' ? null : one('SELECT id,user,`char` FROM account WHERE user=? LIMIT 1', [$username]);
    $characters = $account ? wallet_characters($account) : [];
    $selected = null;
    $requested = is_string($_GET['wallet_player'] ?? null) ? $_GET['wallet_player'] : '';
    foreach ($characters as $character) {
        if ($requested === '' || $requested === (string)$character['id']) {
            $selected = $character;
            break;
        }
    }
    return [$username, $account, $characters, $selected];
}

function wallet_submit_adjustment(): void
{
    if (PHP_INT_SIZE < 8) {
        throw new InvalidArgumentException('Dùng PHP 64 bit để xử lý số dư tới 20 tỷ.');
    }
    $accountId = wallet_id(input('wallet_account'), 'ID tài khoản');
    $playerId = wallet_id(input('wallet_player'), 'ID nhân vật');
    $mode = input('wallet_mode');
    if (!in_array($mode, ['add', 'take'], true)) {
        throw new InvalidArgumentException('Chọn Cấp hoặc Thu hồi.');
    }
    $gold = wallet_amount('wallet_gold', 'Vàng');
    $gems = wallet_amount('wallet_gems', 'Ngọc');
    if ($gold === 0 && $gems === 0) {
        throw new InvalidArgumentException('Nhập số Vàng hoặc Ngọc cần điều chỉnh.');
    }

    $account = one('SELECT id,user,`char` FROM account WHERE id=?', [$accountId]);
    $characters = $account ? array_column(wallet_characters($account), null, 'id') : [];
    if (!isset($characters[$playerId])) {
        throw new InvalidArgumentException('Nhân vật không thuộc tài khoản đã chọn. Tìm lại tài khoản.');
    }
    $message = live_submit('player_wallet', [
        'account_id' => $accountId, 'player_id' => $playerId,
        'mode' => $mode, 'gold' => $gold, 'gems' => $gems,
    ], $characters[$playerId]['name']);
    flash($message, str_contains($message, 'chưa rõ') ? 'warn' : 'success');
    redirect('admin/buff-items.php?' . http_build_query([
        'wallet_user' => $account['user'], 'wallet_player' => $playerId,
    ]) . '#player-wallet');
}
