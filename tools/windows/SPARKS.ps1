#Requires -Version 5.1
[CmdletBinding()]
param(
    [ValidateSet('Install','Start','Stop')] [string]$Mode = 'Install',
    [switch]$NoBrowser
)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
[Console]::OutputEncoding = [Text.UTF8Encoding]::new($false)
$Root = [IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
$Game = Join-Path $Root 'HSOSPK'
$Runtime = Join-Path $Root '.runtime'
$Private = Join-Path $Root '.private'
$Cache = Join-Path $Root '.cache'
$Logs = Join-Path $Runtime 'logs'
$DbBin = "$Runtime/mariadb/bin"
$DbServer = "$DbBin/mariadbd.exe"
$Sql = "$DbBin/mariadb.exe"
$Php = "$Runtime/php/php.exe"
$Java = "$Runtime/java/bin/java.exe"
. "$PSScriptRoot/Install.ps1"
. "$PSScriptRoot/Services.ps1"

try {
    if ($env:OS -ne 'Windows_NT' -or ![Environment]::Is64BitProcess) {
        throw 'Hãy dùng Windows 10/11 x64 và PowerShell 64-bit.'
    }
    Write-Host "SPARKS  |  Hiệp Sĩ Tiểu Ly  |  $Mode" -ForegroundColor Cyan
    foreach ($dir in $Runtime,$Private,$Cache,$Logs,"$Runtime/sessions") {
        [void][IO.Directory]::CreateDirectory($dir)
    }
    try {
        $lock = [IO.File]::Open("$Runtime/task.lock", 'OpenOrCreate', 'ReadWrite', 'None')
    } catch { throw 'SPARKS đang chạy một thao tác khác. Vui lòng đợi.' }

    if ($Mode -eq 'Stop') {
        Stop-Sparks
        exit 0
    }
    if ($Mode -eq 'Install') {
        Write-Host '[1/5] Kiểm tra Java, PHP, MariaDB và Visual C++ ...'
        Install-Tools
        Write-Host '[2/5] Kiểm tra tài nguyên và cấu hình ...'
        Expand-GameData
        Initialize-Settings
    } elseif (!(Test-Path -LiteralPath "$Private/seed.done")) {
        throw 'Cài đặt chưa hoàn tất. Hãy mở CAI-DAT.bat trước.'
    }
    Write-Host '[3/5] Khởi động MariaDB cục bộ ...'
    Start-Database
    if ($Mode -eq 'Install') { Initialize-Database }
    Start-Sparks
    if (!$NoBrowser) { Start-Process 'http://127.0.0.1:8080/' }
} catch {
    Write-Host "SPARKS gặp lỗi. $($_.Exception.Message)" -ForegroundColor Red
    Write-Host "Nhật ký tại $Logs và HSOSPK\data\web_admin\server-control.log"
    Write-Host 'Có thể dùng DUNG-GAME.bat để dừng các dịch vụ vừa mở rồi thử lại.'
    exit 1
} finally {
    if ($lock) { $lock.Dispose() }
}
