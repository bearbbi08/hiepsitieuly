<?php
require dirname(__DIR__).'/app/admin_init.php'; $error='';
if (is_post()) {
    check_csrf();
    try {
        if (!rate_attempt('admin_reauth')) throw new InvalidArgumentException('Đã thử quá nhiều lần. Vui lòng chờ 15 phút.');
        $a=one('SELECT password_hash FROM web_admins WHERE id=?',[$currentAdmin['id']]);
        if (!$a || !password_verify(input('password'),$a['password_hash'])) throw new InvalidArgumentException('Mật khẩu admin không đúng.');
        reset_rate('admin_reauth'); audit('database_backup','database');
        $tables=query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        session_write_close(); set_time_limit(300);
        db()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        db()->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="SPARKS_backup_'.date('Ymd_His').'.sql"');
        echo "-- SPARKS database backup\n-- ".date('c')."\n-- Restore into a separate database to verify before use.\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n";
        foreach ($tables as $table) {
            $quoted='`'.str_replace('`','``',(string)$table).'`';
            $ddl=query('SHOW CREATE TABLE '.$quoted)->fetch(PDO::FETCH_NUM);
            echo 'DROP TABLE IF EXISTS '.$quoted.";\n".$ddl[1].";\n";
            db()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
            $rows=query('SELECT * FROM '.$quoted); $columns=null;
            while ($row=$rows->fetch()) {
                if ($columns===null) $columns=implode(',',array_map(static function ($key) { return '`'.str_replace('`','``',$key).'`'; },array_keys($row)));
                $values=[]; foreach ($row as $value) $values[]=$value===null?'NULL':"UNHEX('".bin2hex((string)$value)."')";
                echo 'INSERT INTO '.$quoted.' ('.$columns.') VALUES ('.implode(',',$values).");\n";
            }
            $rows->closeCursor(); db()->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,true); echo "\n";
        }
        db()->commit(); echo "SET FOREIGN_KEY_CHECKS=1;\n-- SPARKS BACKUP COMPLETE\n"; exit;
    } catch (InvalidArgumentException $e) { $error=$e->getMessage(); }
}
$pageTitle='Sao lưu dữ liệu'; $pageDescription='Tải bản SQL của database đang kết nối.'; $adminPage='backup.php'; require dirname(__DIR__).'/app/admin_header.php';
?>
<section class="panel"><h2>Tải bản sao lưu SQL</h2><p>Bản sao gồm các bảng game và website trong database hiện tại. File được tải về máy của bạn.</p><div class="alert info">Bản sao chứa thông tin tài khoản. Hãy cất ở nơi riêng tư. Dữ liệu người chơi trong game được lấy từ lần lưu gần nhất; để sao lưu trước bảo trì game, hãy lưu và dừng server game tại máy chạy server trước.</div><?php if ($error): ?><div class="alert error" role="alert"><?= h($error) ?></div><?php endif; ?><form method="post"><?= csrf_field() ?><label class="field"><span>Mật khẩu admin hiện tại</span><input type="password" name="password" required maxlength="72" autocomplete="current-password"></label><button type="submit">Tải bản SQL</button></form><p class="muted">Với database lớn, dùng Export trong phpMyAdmin hoặc mysqldump. Kiểm tra cuối file có dòng SPARKS BACKUP COMPLETE trước khi sử dụng.</p></section>
<?php require dirname(__DIR__).'/app/admin_footer.php'; ?>
