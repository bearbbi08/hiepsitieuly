# Chỉ quản lý tiến trình do chính bản cài này khởi chạy.
function Get-ManagedProcess($Name, $Exe) {
    $record = "$Runtime/$Name.json"
    if (!(Test-Path -LiteralPath $record)) { return }
    $state = Get-Content -Raw -LiteralPath $record | ConvertFrom-Json
    $proc = Get-Process -Id $state.id -ErrorAction SilentlyContinue
    if ($proc -and $proc.Path -eq [IO.Path]::GetFullPath($Exe) -and
        [string]$proc.StartTime.ToUniversalTime().Ticks -eq $state.ticks) { return $proc }
}

function Test-LocalPort([int]$Port) {
    $socket = New-Object Net.Sockets.TcpClient
    try { return $socket.ConnectAsync('127.0.0.1', $Port).Wait(350) -and $socket.Connected }
    catch { return $false }
    finally { $socket.Dispose() }
}

function Start-ManagedProcess($Name, $Exe, $Arguments, $Directory, $Port) {
    if (Get-ManagedProcess $Name $Exe) { return }
    if (Test-LocalPort $Port) { throw "Cổng $Port đang được ứng dụng khác sử dụng. Không thể mở $Name." }
    $params = @{
        FilePath=$Exe; WorkingDirectory=$Directory; ArgumentList=$Arguments
        RedirectStandardOutput="$Logs/$Name.out.log"; RedirectStandardError="$Logs/$Name.err.log"
    }
    if ($env:OS -eq 'Windows_NT') { $params.WindowStyle = 'Hidden' }
    $proc = Start-Process @params -PassThru
    if ($proc.HasExited) { throw "$Name đã thoát. Xem .runtime/logs/$Name.err.log." }
    $state = @{id=$proc.Id; ticks=[string]$proc.StartTime.ToUniversalTime().Ticks}
    Write-Utf8 "$Runtime/$Name.json" ($state | ConvertTo-Json)
    for ($i = 0; $i -lt 160; $i++) {
        if ($proc.HasExited) { throw "$Name đã thoát. Xem .runtime/logs/$Name.err.log." }
        if (Test-LocalPort $Port) { return }
        Start-Sleep -Milliseconds 300
    }
    throw "Hết thời gian đợi $Name trên cổng $Port."
}

function Stop-ManagedProcess($Name, $Exe) {
    $proc = Get-ManagedProcess $Name $Exe
    if ($proc) {
        Stop-Process -InputObject $proc -ErrorAction Stop
        [void]$proc.WaitForExit(8000)
    }
}

function Read-Sql($Query, [switch]$Owner) {
    $ini = if ($Owner) { "$Private/root.ini" } else { "$Private/client.ini" }
    $argsDb = @("--defaults-file=$ini", '--batch', '--skip-column-names', '--connect-timeout=4')
    if (!$Owner) { $argsDb += 'hso_spk' }
    $out = $Query | & $Sql @argsDb
    if ($LASTEXITCODE -ne 0) { throw 'Lỗi kết nối hoặc truy vấn MariaDB. Kiểm tra .private và nhật ký MariaDB.' }
    return $out
}

function Import-Sql($File) {
    # Truyền byte UTF-8 trực tiếp để không làm hỏng dấu tiếng Việt trong PowerShell 5.
    $p = New-Object Diagnostics.Process
    $p.StartInfo.FileName = $Sql
    $p.StartInfo.Arguments = "--defaults-file=`"$Private/client.ini`" --default-character-set=utf8mb4 --binary-mode --local-infile=0 hso_spk"
    $p.StartInfo.UseShellExecute = $false
    $p.StartInfo.RedirectStandardInput = $true
    $p.StartInfo.CreateNoWindow = $true
    $stream = [IO.File]::OpenRead($File)
    try {
        [void]$p.Start()
        try { $stream.CopyTo($p.StandardInput.BaseStream) } finally { $p.StandardInput.Close() }
        $p.WaitForExit()
        if ($p.ExitCode -ne 0) { throw "Nhập $([IO.Path]::GetFileName($File)) thất bại." }
    } finally { $stream.Dispose(); $p.Dispose() }
}

function Start-Database {
    $db = "$Runtime/db"
    if (!(Test-Path -LiteralPath "$db/mysql")) {
        if (Test-LocalPort 13306) { throw 'Cổng 13306 đã bận. Dừng chương trình đang dùng cổng này rồi chạy lại.' }
        $password = [regex]::Match([IO.File]::ReadAllText("$Private/root.ini"), '(?m)^password=([0-9a-f]{64})\r?$').Groups[1].Value
        if (!$password) { throw 'Kiểm tra tệp .private/root.ini.' }
        & "$DbBin/mariadb-install-db.exe" "--datadir=$db" "--password=$password" '--port=13306' | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'Không khởi tạo được MariaDB trong .runtime/db.' }
    }
    $base = "$Runtime/mariadb"
    $serverArgs = "--no-defaults --basedir=`"$base`" --datadir=`"$db`" --port=13306 --bind-address=127.0.0.1 --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci --max-allowed-packet=64M --local-infile=0 --console"
    Start-ManagedProcess 'db' $DbServer $serverArgs $base 13306
    if ((Read-Sql 'SELECT 1;' -Owner) -ne '1') { throw 'MariaDB chưa sẵn sàng.' }
}

function Initialize-Database {
    # Chỉ nạp dữ liệu khi chưa có bảng. Không xóa CSDL nếu lần chạy trước bị gián đoạn.
    $key = (Get-Content -Raw -LiteralPath "$Private/web.json" | ConvertFrom-Json).db_pass
    if ($key -notmatch '^[a-f0-9]{64}$') { throw 'Thông tin kết nối CSDL không hợp lệ.' }
    $setup = @"
CREATE DATABASE IF NOT EXISTS hso_spk CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'sparks'@'127.0.0.1' IDENTIFIED BY '$key';
CREATE USER IF NOT EXISTS 'sparks'@'localhost' IDENTIFIED BY '$key';
GRANT ALL ON hso_spk.* TO 'sparks'@'127.0.0.1';
GRANT ALL ON hso_spk.* TO 'sparks'@'localhost';
"@
    Read-Sql $setup -Owner
    $tables = Read-Sql 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE();'
    if ($tables -eq '0') {
        Write-Host '  Tạo dữ liệu game lần đầu ...'
        Import-Sql "$Root/hso_spk.sql"
        Import-Sql "$Root/tests/seed.sql"
        Write-Utf8 "$Private/seed.done" 'SPARKS'
    } elseif (!(Test-Path -LiteralPath "$Private/seed.done")) {
        throw 'Có dữ liệu nhưng thiếu xác nhận nhập hoàn tất. Kiểm tra bản sao .private và .runtime/db. Trình cài giữ nguyên dữ liệu.'
    }
    if ((Read-Sql 'SELECT COUNT(*) FROM web_admins;') -eq '0') {
        if (Test-Path -LiteralPath "$Private/admin.sql") {
            Import-Sql "$Private/admin.sql"
            if ((Read-Sql 'SELECT COUNT(*) FROM web_admins;') -eq '0') { throw 'Không tìm thấy quản trị viên cũ sau khi nhập.' }
            Write-Host '  Đã khôi phục quyền đăng nhập quản trị cũ.'
        } else {
            Write-Warning 'Bản công khai chưa có tệp .private/admin.sql. Trang quản trị sẽ bị khóa.'
        }
    }
}

function Invoke-GameCommand([ValidateSet('start','stop')] $Action) {
    $props = Get-Content -LiteralPath "$Game/server-control.properties" -Raw | ConvertFrom-StringData
    if ($props.port -ne '19131' -or $props.token -notmatch '^[a-f0-9]{64}$') { throw 'Kiểm tra server-control.properties.' }
    $api = 'http://127.0.0.1:19131/v1'
    $auth = @{Authorization="Bearer $($props.token)"}
    $state = Invoke-RestMethod "$api/status" -Headers $auth -TimeoutSec 6
    $target = if ($Action -eq 'start') { 'running' } else { 'stopped' }
    if ($state.state -eq $target) { return }
    if ($Action -eq 'stop' -and !$state.can_stop -and $state.can_start) { return }
    if (!$state."can_$Action") { throw "Không thể $Action. $($state.state) $($state.message)" }
    $command = @{
        action=$Action; request_id=[guid]::NewGuid().ToString(); instance_id=$state.instance_id
        database=$state.database; revision=[string]$state.revision
    } | ConvertTo-Json -Compress
    $null = Invoke-RestMethod "$api/control" -Headers $auth -Method Post -Body $command -ContentType 'application/json' -TimeoutSec 8
    for ($i=0; $i -lt 240; $i++) {
        Start-Sleep -Milliseconds 500
        $state = Invoke-RestMethod "$api/status" -Headers $auth -TimeoutSec 6
        if ($state.state -eq $target) { return }
        if ($state.result -eq 'failed') { throw "Game báo lỗi. $($state.message)" }
    }
    throw "Hết thời gian đợi game $Action. Xem HSOSPK/data/web_admin/server-control.log."
}

function Start-Sparks {
    Write-Host '[4/5] Đang bật website ...'
    $phpArgs = "-c `"$Runtime/php/php.ini`" -S 127.0.0.1:8080 -t `"$Root/hso-www`" `"$Root/hso-www/router.php`""
    Start-ManagedProcess 'web' $Php $phpArgs "$Root/hso-www" 8080
    $page = Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:8080/' -TimeoutSec 20
    if ($page.StatusCode -ne 200) { throw 'Website chưa sẵn sàng.' }
    Write-Host '[5/5] Đang bật bộ điều khiển và máy chủ game ...'
    $classpath = 'WebAdmin/web-admin-bridge.jar' + [IO.Path]::PathSeparator + 'target/Knightageonline-1.0-jar-with-dependencies-panel.jar'
    $options = "-Xms32m -Xmx128m -Dfile.encoding=UTF-8 -Duser.timezone=Asia/Ho_Chi_Minh -cp `"$classpath`" admin.web.GameServerControl"
    Start-ManagedProcess 'control' $Java $options $Game 19131
    Invoke-GameCommand start
    Write-Host 'SPARKS sẵn sàng tại http://127.0.0.1:8080/  |  Game 127.0.0.1:19129' -ForegroundColor Green
}

function Stop-Sparks {
    Write-Host 'Đang lưu dữ liệu và dừng game ...'
    if (Get-ManagedProcess 'control' $Java) {
        Invoke-GameCommand stop
        Stop-ManagedProcess 'control' $Java
    } elseif (Test-LocalPort 19130) {
        throw 'Game đang chạy ngoài bộ điều khiển. Hãy lưu và dừng game trước khi tắt MariaDB.'
    }
    Stop-ManagedProcess 'web' $Php
    $dbProcess = Get-ManagedProcess 'db' $DbServer
    if ($dbProcess) {
        & "$DbBin/mariadb-admin.exe" "--defaults-file=$Private/root.ini" shutdown
        if ($LASTEXITCODE -ne 0 -or !$dbProcess.WaitForExit(30000)) { throw 'Chưa dừng được MariaDB.' }
    }
    Write-Host 'Đã dừng SPARKS.' -ForegroundColor Green
}
