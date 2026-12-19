<?php
// Virtual game currency. Keep these limits and the GM seed in sync with core.CoinWallet.
const COIN_MAX = 2000000000000000;
const COIN_GM_DEFAULT = 10000000000;

function coin_schema_sql(): array {
    return [
        'ALTER TABLE account MODIFY coin BIGINT NOT NULL DEFAULT 0, MODIFY coin_old BIGINT NOT NULL DEFAULT 0',
        'ALTER TABLE history_coin MODIFY coin_change BIGINT NULL DEFAULT NULL',
        'CREATE TABLE IF NOT EXISTS web_coin_defaults (account_id INT NOT NULL PRIMARY KEY, account_user VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        'CREATE TABLE IF NOT EXISTS web_coin_transactions (request_id VARCHAR(64) NOT NULL PRIMARY KEY, fingerprint CHAR(64) NOT NULL, account_id INT NOT NULL, account_user VARCHAR(255) NOT NULL, actor VARCHAR(100) NOT NULL, operation VARCHAR(20) NOT NULL, amount BIGINT NOT NULL, delta BIGINT NOT NULL, balance_before BIGINT NOT NULL, balance_after BIGINT NOT NULL, reason VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL, INDEX(account_id,created_at), INDEX(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    ];
}
function coin_schema_ready(): bool {
    if (PHP_INT_SIZE < 8) return false;
    $tables = query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('account','web_audit','web_coin_defaults','web_coin_transactions')")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($tables)!==4 || array_filter($tables,fn($v)=>strtolower((string)$v)!=='innodb')) return false;
    $types=query("SELECT CONCAT(TABLE_NAME,'.',COLUMN_NAME) AS k,DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='account' AND COLUMN_NAME IN ('coin','coin_old')) OR (TABLE_NAME='history_coin' AND COLUMN_NAME='coin_change'))")->fetchAll(PDO::FETCH_KEY_PAIR);
    if (count($types)!==3 || array_filter($types,fn($v)=>$v!=='bigint')) return false;
    // A failed or foreign CREATE IF NOT EXISTS must never be mistaken for a usable ledger.
    foreach (['web_coin_defaults'=>['account_id','account_user','created_at'], 'web_coin_transactions'=>['request_id','fingerprint','account_id','account_user','actor','operation','amount','delta','balance_before','balance_after','reason','created_at']] as $table=>$required) {
        $columns=query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_COLUMN);
        if (array_diff($required,$columns)) return false;
    }
    return true;
}
function coin_schema_upgrade(): void {
    if (PHP_INT_SIZE<8) throw new RuntimeException('Coin yêu cầu PHP 64-bit.');
    if (db()->inTransaction()) throw new LogicException('Nâng cấp Coin phải chạy ngoài giao dịch.');
    if ((int)query("SELECT GET_LOCK('sparks_coin_schema',10)")->fetchColumn()!==1) throw new RuntimeException('Một lượt nâng cấp Coin khác đang chạy.');
    try {
        $engine=one("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='account'");
        if (strtolower((string)($engine['ENGINE']??''))!=='innodb') throw new RuntimeException('Bảng account cần dùng InnoDB trước khi nâng cấp Coin.');
        if (one('SELECT id FROM account WHERE coin<0 OR coin>? LIMIT 1',[COIN_MAX])) throw new RuntimeException('Có số dư Coin nằm ngoài giới hạn; kiểm tra dữ liệu trước khi nâng cấp.');
        // MySQL/MariaDB DDL commits implicitly. Do not wrap this in the money/audit transaction.
        foreach (coin_schema_sql() as $sql) db()->exec($sql);
        if (!coin_schema_ready()) throw new RuntimeException('Cấu trúc Coin chưa đúng. Kiểm tra quyền ALTER/CREATE và bảng nhật ký.');
    } finally { query("SELECT RELEASE_LOCK('sparks_coin_schema')"); }
}
function coin_check_runtime(bool $mustStop=false): void {
    global $appConfig;
    if (empty($appConfig['game_bridge_config'])) return;
    require_once __DIR__.'/live_game.php';
    $config=live_config();
    $probe=@stream_socket_client('tcp://127.0.0.1:'.$config['port'],$errno,$errstr,1,STREAM_CLIENT_CONNECT);
    if ($probe===false) return; // Offline wallet changes use the same database transaction.
    fclose($probe);
    if ($mustStop) throw new InvalidArgumentException('Game WebAdmin vẫn đang chạy. Dừng game trước khi nâng cấp Coin.');
    $health=live_read('/v1/status');
    if (($health['coin_wallet_version']??0)!==1) throw new InvalidArgumentException('Game đang chạy WebAdmin cũ. Thay WebAdmin JAR mới và khởi động lại trước khi chỉnh Coin.');
}
function coin_integer(string $raw, bool $zero=true): int {
    if (!preg_match('/\A(?:0|[1-9][0-9]{0,15})\z/D',$raw) || strlen($raw)>strlen((string)COIN_MAX) || (strlen($raw)===strlen((string)COIN_MAX) && strcmp($raw,(string)COIN_MAX)>0)) throw new InvalidArgumentException('Coin phải là số nguyên từ 0 đến 2.000.000.000.000.000, không có dấu phân cách.');
    $n=(int)$raw;
    if (!$zero && $n===0) throw new InvalidArgumentException('Số Coin cần lớn hơn 0.');
    return $n;
}
function coin_reauth(array $admin): void {
    if (!rate_attempt('admin_coin_reauth')) throw new InvalidArgumentException('Đã thử quá nhiều lần. Vui lòng chờ 15 phút.');
    $row=one('SELECT password_hash FROM web_admins WHERE id=?',[$admin['id']]);
    if (!$row || !password_verify(input('admin_password'),$row['password_hash'])) throw new InvalidArgumentException('Mật khẩu admin web không đúng.');
    reset_rate('admin_coin_reauth');
}
function coin_request_id(): string {
    $id=bin2hex(random_bytes(16));
    $_SESSION['coin_requests'][$id]=time();
    $_SESSION['coin_requests']=array_filter($_SESSION['coin_requests'],fn($t)=>$t>=time()-7200);
    if (count($_SESSION['coin_requests'])>100) $_SESSION['coin_requests']=array_slice($_SESSION['coin_requests'],-100,null,true);
    return $id;
}
function coin_seed_locked(array $account): bool {
    if ((int)$account['ac_admin']<=0) return false;
    $marker=one('SELECT account_user FROM web_coin_defaults WHERE account_id=?',[$account['id']]);
    if ($marker) {
        if ($marker['account_user']!==$account['user']) throw new RuntimeException('ID GM đã được đổi tên hoặc tái sử dụng; cần kiểm tra nhật ký mặc định.');
        return false;
    }
    $before=coin_integer((string)$account['coin']); $after=max($before,COIN_GM_DEFAULT);
    query('UPDATE account SET coin=? WHERE id=?',[$after,$account['id']]);
    query('INSERT INTO web_coin_defaults (account_id,account_user,created_at) VALUES (?,?,NOW())',[$account['id'],$account['user']]);
    $id='gm-default:'.$account['id'];
    $reason='Cấp mặc định GM một lần; giữ nguyên số dư nếu đã cao hơn 10 tỷ.';
    query('INSERT INTO web_coin_transactions (request_id,fingerprint,account_id,account_user,actor,operation,amount,delta,balance_before,balance_after,reason,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())',[$id,hash('sha256',$id),$account['id'],$account['user'],'system:gm_default','gm_default',COIN_GM_DEFAULT,$after-$before,$before,$after,$reason]);
    audit('coin_gm_default',(string)$account['id'],['request_id'=>$id,'user'=>$account['user'],'before'=>$before,'after'=>$after,'delta'=>$after-$before],'system:gm_default');
    return true;
}
function coin_seed_gms(): int {
    $ids=query('SELECT id FROM account WHERE ac_admin>0 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN); $count=0;
    foreach ($ids as $id) {
        db()->beginTransaction();
        try {
            $account=one('SELECT id,user,coin,ac_admin FROM account WHERE id=? FOR UPDATE',[$id]);
            if ($account && coin_seed_locked($account)) $count++;
            db()->commit();
        } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
    }
    return $count;
}
function coin_write_locked(array $account, string $requestId, string $fingerprint, string $actor,
    string $operation, int $amount, int $before, int $after, string $reason): void
{
    if (!db()->inTransaction()) {
        throw new LogicException('Coin writes require a locked account transaction.');
    }
    query('UPDATE account SET coin=? WHERE id=?', [$after, $account['id']]);
    query('INSERT INTO web_coin_transactions (request_id,fingerprint,account_id,account_user,actor,operation,amount,delta,balance_before,balance_after,reason,created_at)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())',
        [$requestId, $fingerprint, $account['id'], $account['user'], $actor, $operation, $amount, $after-$before, $before, $after, $reason]);
}

function coin_change(array $admin, string $requestId, int $accountId, string $operation, int $amount, int $expected, string $reason): array {
    if (!preg_match('/\A[a-f0-9]{32}\z/D',$requestId) || !isset($_SESSION['coin_requests'][$requestId]) || $_SESSION['coin_requests'][$requestId]<time()-7200) throw new InvalidArgumentException('Biểu mẫu đã hết hạn. Tải lại trang rồi thử lại.');
    if (!in_array($operation,['credit','debit','set'],true)) throw new InvalidArgumentException('Thao tác Coin không hợp lệ.');
    coin_integer((string)$amount,$operation==='set'); coin_integer((string)$expected);
    if ($accountId<1 || $reason==='' || text_length($reason)>255) throw new InvalidArgumentException('Chọn tài khoản và nhập lý do (tối đa 255 ký tự).');
    $actor='admin:'.$admin['id'];
    $fingerprint=hash('sha256',json_encode([$accountId,$operation,(string)$amount,(string)$expected,$reason,$actor],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    db()->beginTransaction();
    try {
        // All writers, including Java purchases and GM defaults, lock the account first.
        $account=one('SELECT id,user,coin,ac_admin FROM account WHERE id=? FOR UPDATE',[$accountId]);
        if (!$account) throw new InvalidArgumentException('Không tìm thấy tài khoản game.');
        $done=one('SELECT * FROM web_coin_transactions WHERE request_id=? FOR UPDATE',[$requestId]);
        if ($done) {
            if (!hash_equals($done['fingerprint'],$fingerprint)) throw new InvalidArgumentException('Mã giao dịch đã được dùng cho nội dung khác. Tải lại trang.');
            db()->commit(); return $done+['duplicate'=>true];
        }
        if ((int)$account['ac_admin']>0 && !one('SELECT account_id FROM web_coin_defaults WHERE account_id=?',[$accountId])) throw new InvalidArgumentException('GM này chưa được cấp mặc định. Dùng nút cấp mặc định cho GM mới trước rồi tải lại số dư.');
        $before=coin_integer((string)$account['coin']);
        // Absolute replacement needs optimistic checking; credit/debit always use the latest locked balance.
        if ($operation==='set' && $before!==$expected) throw new InvalidArgumentException('Số dư đã thay đổi từ lúc mở biểu mẫu. Tải lại trang, kiểm tra số dư rồi đặt lại.');
        if ($operation==='credit' && $amount>COIN_MAX-$before) throw new InvalidArgumentException('Số dư sau khi nạp vượt giới hạn Coin.');
        if ($operation==='debit' && $amount>$before) throw new InvalidArgumentException('Số dư hiện tại không đủ để trừ Coin.');
        $after=$operation==='set'?$amount:($operation==='credit'?$before+$amount:$before-$amount);
        coin_write_locked($account, $requestId, $fingerprint, $actor, $operation, $amount, $before, $after, $reason);
        audit('coin_'.$operation,(string)$accountId,['request_id'=>$requestId,'user'=>$account['user'],'before'=>$before,'after'=>$after,'delta'=>$after-$before,'reason'=>$reason]);
        db()->commit();
        return ['request_id'=>$requestId,'account_user'=>$account['user'],'balance_before'=>$before,'balance_after'=>$after,'delta'=>$after-$before,'duplicate'=>false];
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
}
