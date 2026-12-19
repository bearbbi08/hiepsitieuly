<?php
declare(strict_types=1);

function game_control_events(): array {
    return [0 => 'Không có sự kiện', 1 => 'Giáng Sinh', 2 => 'Sự kiện Hè', 3 => 'Vu Lan', 4 => 'Tết Nguyên Đán', 5 => 'Trung Thu', 6 => 'Halloween'];
}

function game_control_path(): string {
    global $appConfig;
    $configured = $appConfig['game_config_path'] ?? '';
    if (!is_string($configured) || trim($configured) === '') throw new RuntimeException('Chưa kết nối file game. Chọn hso.conf trong Vận hành → Kết nối & điều khiển.');
    try { return app_connection_file($configured, 'hso.conf'); }
    catch (InvalidArgumentException $e) { throw new RuntimeException($e->getMessage(), 0, $e); }
}

function game_control_bytes(string $path): string {
    clearstatcache(true, $path);
    $raw = @file_get_contents($path, false, null, 0, 262145);
    if ($raw === false || strlen($raw) > 262144) throw new RuntimeException('Không đọc được hso.conf hoặc file vượt quá 256 KB.');
    if (strpos($raw, "\0") !== false) throw new RuntimeException('hso.conf cần là file văn bản UTF-8/ANSI, không dùng UTF-16.');
    return $raw;
}

function game_control_entries(string $raw): array {
    $body = substr($raw, 0, 3) === "\xEF\xBB\xBF" ? substr($raw, 3) : $raw;
    $entries = [];
    foreach (preg_split('/\r\n|\n|\r/', $body) as $line) {
        $line = explode('#', $line, 2)[0];
        if (preg_match('/^[ \t]*([A-Za-z][A-Za-z0-9_.-]*)[ \t]*:[ \t]*(.*?)[ \t]*$/D', $line, $match)) {
            $entries[$match[1]] = $match[2];
        }
    }
    return $entries;
}

function game_control_parse(string $raw): array {
    $entries = game_control_entries($raw);
    $values = ['exp' => 1, 'event' => 0]; $present = ['exp' => false, 'event' => false];
    foreach ($values as $key => $default) {
        if (!isset($entries[$key])) continue;
        if (!preg_match('/^[+-]?[0-9]{1,10}$/D', $entries[$key])) throw new RuntimeException('Giá trị ' . $key . ' trong hso.conf không phải số nguyên. Kiểm tra file game trước khi lưu.');
        $values[$key] = (int)$entries[$key]; $present[$key] = true;
    }
    return ['values' => $values, 'present' => $present];
}

function game_control_revision(string $path, string $raw): string {
    return hash('sha256', $path . "\0" . $raw);
}

function game_control_read(): array {
    $path = game_control_path(); $raw = game_control_bytes($path);
    return game_control_parse($raw) + ['path' => $path, 'revision' => game_control_revision($path, $raw),
        'writable' => is_writable($path) && is_writable(dirname($path))];
}

function game_control_rewrite(string $raw, array $changes): string {
    $bom = substr($raw, 0, 3) === "\xEF\xBB\xBF" ? "\xEF\xBB\xBF" : '';
    $body = $bom === '' ? $raw : substr($raw, 3);
    preg_match('/\r\n|\n|\r/', $body, $newline); $newline = $newline[0] ?? PHP_EOL;
    $parts = preg_split('/(\r\n|\n|\r)/', $body, -1, PREG_SPLIT_DELIM_CAPTURE);
    $seen = [];
    for ($i = 0; $i < count($parts); $i += 2) {
        if (!preg_match('/^([ \t]*([A-Za-z][A-Za-z0-9_.-]*)[ \t]*:[ \t]*)([^#]*?)([ \t]*(?:#.*)?)$/D', $parts[$i], $match)) continue;
        $key = $match[2]; if (!array_key_exists($key, $changes)) continue;
        if ($changes[$key] === null) {
            $parts[$i] = '';
            if (isset($parts[$i + 1])) $parts[$i + 1] = '';
        } else {
            $parts[$i] = $match[1] . $changes[$key] . $match[4];
        }
        $seen[$key] = true;
    }
    $result = implode('', $parts);
    foreach ($changes as $key => $value) if (!isset($seen[$key]) && $value !== null) {
        if ($result !== '' && !preg_match('/[\r\n]$/D', $result)) $result .= $newline;
        $result .= $key . ': ' . $value . $newline;
    }
    return $bom . $result;
}

function game_control_event_data(): array {
    $available = [0 => true];
    foreach (query('SELECT id,data FROM event WHERE id BETWEEN 0 AND 5')->fetchAll() as $row) {
        $data = json_decode((string)$row['data'], true);
        $available[(int)$row['id'] + 1] = is_array($data) && json_last_error() === JSON_ERROR_NONE;
    }
    return $available;
}

function game_control_temp(string $path, string $bytes, int $permissions): string {
    $temp = @tempnam(dirname($path), 'hso-web-tmp-');
    if ($temp === false || realpath(dirname($temp)) !== realpath(dirname($path))) {
        if ($temp !== false) @unlink($temp);
        throw new RuntimeException('Không tạo được file tạm trong thư mục game. Kiểm tra quyền ghi của Apache.');
    }
    if (@file_put_contents($temp, $bytes, LOCK_EX) !== strlen($bytes)) {
        @unlink($temp); throw new RuntimeException('Không ghi đủ dữ liệu cấu hình. File game hiện tại được giữ nguyên.');
    }
    @chmod($temp, $permissions);
    return $temp;
}

function game_control_save(string $key, string $value, string $revision): array {
    if (!in_array($key, ['exp','event'], true)) throw new InvalidArgumentException('Chỉ được đổi EXP hoặc sự kiện.');
    $min = $key === 'exp' ? 1 : 0; $max = $key === 'exp' ? 1000 : 6;
    if (!digits($value) || strlen($value) > 4 || (int)$value < $min || (int)$value > $max) throw new InvalidArgumentException($key === 'exp' ? 'Hệ số EXP phải là số nguyên từ 1 đến 1000.' : 'Sự kiện phải có ID từ 0 đến 6.');
    $number = (int)$value;
    if ($key === 'event' && empty(game_control_event_data()[$number])) throw new InvalidArgumentException('Database chưa có dữ liệu hợp lệ cho sự kiện này. Kiểm tra bảng event trước khi bật.');
    return game_control_write($revision, 'game_' . $key . '_saved', static function (string $raw) use ($key, $number): array {
        $before = game_control_parse($raw);
        return [[$key => $number], ['before' => $before['values'][$key], 'after' => $number]];
    }) + ['value' => $number];
}

function game_control_write(string $revision, string $action, callable $prepare): array {
    if (!preg_match('/^[a-f0-9]{64}$/D', $revision)) throw new InvalidArgumentException('Phiên cấu hình đã hết hạn. Tải lại trang trước khi lưu.');
    $path = game_control_path();
    if (!is_writable($path) || !is_writable(dirname($path))) throw new RuntimeException('Website chưa có quyền ghi hso.conf và thư mục chứa file. Cấp quyền Modify/ghi cho tài khoản chạy Apache rồi thử lại.');
    $lock = @fopen(dirname($path) . '/.hso-web-admin.lock', 'c');
    if ($lock === false) throw new RuntimeException('Không tạo được khóa ghi cấu hình. Kiểm tra quyền thư mục game.');
    $temp = null; $renamed = false; $raw = ''; $next = ''; $permissions = 0600;
    $guardPath = dirname($path) . '/.hso-web-config.guard'; $guardHeld = false;
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Một quản trị viên khác đang lưu cấu hình. Hãy thử lại.');
        if (!@mkdir($guardPath, 0700)) throw new RuntimeException('Game hoặc web đang lưu cấu hình. Chờ thao tác đó hoàn tất; xem hướng dẫn nếu khóa còn sau khi server đã dừng.');
        $guardHeld = true;
        $raw = game_control_bytes($path);
        if (!hash_equals(game_control_revision($path, $raw), $revision)) throw new InvalidArgumentException('hso.conf đã được sửa hoặc đổi đường dẫn. Tải lại trang trước khi lưu.');
        [$changes, $details] = $prepare($raw);
        $next = game_control_rewrite($raw, $changes);
        if ($next === $raw) return ['changed' => false];
        if (strlen($next) > 262144) throw new InvalidArgumentException('hso.conf sẽ vượt quá 256 KB.');
        $permissions = (int)fileperms($path) & 0777;
        $backup = $path . '.web-backup.' . date('Ymd_His') . '-' . bin2hex(random_bytes(4)) . '.bak';
        $backupHandle = @fopen($backup, 'xb');
        if ($backupHandle === false) throw new RuntimeException('Không tạo được bản sao hso.conf. File gốc chưa bị thay đổi.');
        @chmod($backup, 0600);
        try { $written = fwrite($backupHandle, $raw); fflush($backupHandle); }
        finally { fclose($backupHandle); }
        if ($written !== strlen($raw)) { @unlink($backup); throw new RuntimeException('Không sao lưu đủ cấu hình. File gốc chưa bị thay đổi.'); }
        $temp = game_control_temp($path, $next, $permissions);
        db()->beginTransaction();
        audit($action, 'hso.conf', $details + ['applies' => 'next_game_restart', 'backup' => basename($backup)]);
        if (!hash_equals(hash('sha256', $raw), hash('sha256', game_control_bytes($path)))) throw new InvalidArgumentException('File game vừa thay đổi. Tải lại trang trước khi lưu.');
        if (!@rename($temp, $path)) throw new RuntimeException('Không thay thế được hso.conf. File gốc được giữ nguyên; kiểm tra quyền ghi và ứng dụng đang giữ file.');
        $temp = null; $renamed = true;
        if (!hash_equals(hash('sha256', $next), hash('sha256', game_control_bytes($path)))) throw new RuntimeException('File cấu hình đã có thay đổi khác trong lúc lưu. Hãy kiểm tra tại máy chạy game.');
        db()->commit();
        return ['changed' => true, 'backup' => basename($backup)];
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        if ($renamed) {
            // Chỉ phục hồi nếu file vẫn đúng nội dung do lần lưu này tạo ra.
            if (!hash_equals(hash('sha256', $next), hash('sha256', game_control_bytes($path)))) throw new RuntimeException('Có thay đổi cấu hình khác trong lúc lưu. Kiểm tra hso.conf và bản sao lưu tại máy game; website chưa xác nhận hoàn tất.');
            $restore = game_control_temp($path, $raw, $permissions);
            if (!@rename($restore, $path)) { @unlink($restore); throw new RuntimeException('Không hoàn tất lưu/khôi phục. Dùng bản hso.conf.web-backup trong thư mục game để kiểm tra và phục hồi.'); }
        }
        if ($e instanceof InvalidArgumentException || ($e instanceof RuntimeException && !$e instanceof PDOException)) throw $e;
        error_log('[SPARKS game control] ' . $e->getMessage());
        throw new RuntimeException('Không ghi được nhật ký thay đổi. Cấu hình game đã được giữ nguyên. Kiểm tra kết nối database rồi thử lại.');
    } finally {
        if ($temp !== null) @unlink($temp);
        if ($guardHeld) @rmdir($guardPath);
        flock($lock, LOCK_UN); fclose($lock);
    }
}
