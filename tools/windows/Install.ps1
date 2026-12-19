# Thư viện dùng cho Windows PowerShell 5.1 và PowerShell 7.
function Write-Utf8($Path, $Value) {
    [IO.File]::WriteAllText($Path, $Value, [Text.UTF8Encoding]::new($false))
}

function New-Key {
    $bytes = New-Object byte[] 32
    $rng = [Security.Cryptography.RandomNumberGenerator]::Create()
    try { $rng.GetBytes($bytes) } finally { $rng.Dispose() }
    return [BitConverter]::ToString($bytes).Replace('-', '').ToLowerInvariant()
}

function Test-Digest($Path, $Expected) {
    return (Test-Path -LiteralPath $Path -PathType Leaf) -and
        ((Get-FileHash -LiteralPath $Path -Algorithm SHA256).Hash -eq $Expected)
}

function Get-PackageFile($Pkg) {
    $name = [IO.Path]::GetFileName($Pkg.urls[0])
    $target = Join-Path $Cache $name
    if (Test-Digest $target $Pkg.sha256) { return $target }
    Write-Host "  Đang tải $name ..."
    $temp = "$target.part"
    foreach ($url in $Pkg.urls) {
        try {
            $client = New-Object Net.WebClient
            try { $client.DownloadFile($url, $temp) } finally { $client.Dispose() }
            if (!(Test-Digest $temp $Pkg.sha256)) { throw "Sai SHA-256 của $name" }
            Move-Item -LiteralPath $temp -Destination $target -Force
            return $target
        } catch {
            Write-Warning $_.Exception.Message
        } finally {
            if (Test-Path -LiteralPath $temp) { Remove-Item -LiteralPath $temp }
        }
    }
    throw "Không tải được $name. Kiểm tra mạng, ngày giờ của máy và chạy lại CAI-DAT.bat."
}

function Install-Tools {
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    $packages = Get-Content -Raw -LiteralPath "$PSScriptRoot/packages.json" | ConvertFrom-Json
    foreach ($pkg in $packages) {
        if ($pkg.name -eq 'vc-redist') {
            $reg = 'HKLM:\SOFTWARE\Microsoft\VisualStudio\14.0\VC\Runtimes\x64'
            $vc = Get-ItemProperty -LiteralPath $reg -ErrorAction SilentlyContinue
            if ($vc -and $vc.Installed -eq 1 -and [version]($vc.Version.TrimStart('v')) -ge [version]'14.44.0.0') { continue }
            $installer = Get-PackageFile $pkg
            $signature = Get-AuthenticodeSignature -LiteralPath $installer
            if ($signature.Status -ne 'Valid' -or $signature.SignerCertificate.Subject -notmatch 'CN=Microsoft Corporation,') {
                throw 'Không xác thực được chữ ký Microsoft của Visual C++ Runtime.'
            }
            Write-Host '  Cài Visual C++ Runtime. Chọn Yes nếu Windows hỏi quyền.'
            $job = Start-Process -FilePath $installer -ArgumentList '/install /quiet /norestart' -Verb RunAs -Wait -PassThru
            if ($job.ExitCode -eq 3010) { Write-Warning 'Windows yêu cầu khởi động lại để hoàn tất cài Visual C++.' }
            elseif ($job.ExitCode -notin 0,1638) { throw "Visual C++ trả mã $($job.ExitCode)." }
            continue
        }

        $folder = Join-Path $Runtime $pkg.name
        if (Test-Path -LiteralPath "$folder/$($pkg.check)") { continue }
        if (Test-Path -LiteralPath $folder) { throw "Cài đặt chưa hoàn chỉnh tại $folder. Đổi tên thư mục này và thử lại." }
        $zip = Get-PackageFile $pkg
        $stage = Join-Path $Runtime ([guid]::NewGuid().ToString('N'))
        Write-Host "  Giải nén $($pkg.name) ..."
        try {
            [IO.Compression.ZipFile]::ExtractToDirectory($zip, $stage)
            $source = if ($pkg.base) { Join-Path $stage $pkg.base } else { $stage }
            if (!(Test-Path -LiteralPath "$source/$($pkg.check)")) { throw "Thiếu $($pkg.check) trong gói tải về." }
            [IO.Directory]::Move($source, $folder)
        } finally {
            if (Test-Path -LiteralPath $stage) { Remove-Item -LiteralPath $stage -Recurse -Force }
        }
    }
    $ini = @"
[PHP]
extension_dir="$Runtime/php/ext"
extension=pdo_mysql
extension=mysqli
extension=mbstring
extension=curl
extension=openssl
extension=fileinfo
extension=gd
extension=zip
date.timezone=Asia/Ho_Chi_Minh
memory_limit=256M
post_max_size=32M
upload_max_filesize=24M
display_errors=Off
log_errors=On
expose_php=Off
session.save_path="$Runtime/sessions"
"@
    Write-Utf8 "$Runtime/php/php.ini" $ini.Replace('\','/')
    $modules = & $Php -c "$Runtime/php/php.ini" -m
    if ($LASTEXITCODE -ne 0) { throw 'PHP không khởi động được. Kiểm tra Visual C++ Runtime.' }
    foreach ($m in 'pdo_mysql','mbstring','openssl','curl','zip','gd','fileinfo') {
        if ($modules -notcontains $m) { throw "PHP thiếu mô-đun $m." }
    }
}

function Expand-GameData {
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $manifest = Get-Content -LiteralPath "$Root/assets/manifest.json" -Raw | ConvertFrom-Json
    $data = [IO.Path]::GetFullPath("$Game/data") + [IO.Path]::DirectorySeparatorChar
    $count = 0
    foreach ($pack in $manifest) {
        $zip = "$Root/assets/$($pack.name)"
        if (!(Test-Digest $zip $pack.sha256)) { throw "Gói $($pack.name) thiếu hoặc sai SHA-256. Hãy tải lại dự án." }
        $archive = [IO.Compression.ZipFile]::OpenRead($zip)
        try {
            if ($archive.Entries.Count -ne $pack.files) { throw "Thiếu tài nguyên trong $zip." }
            foreach ($entry in $archive.Entries) {
                $path = [IO.Path]::GetFullPath($data + $entry.FullName)
                if (!$path.StartsWith($data, [StringComparison]::OrdinalIgnoreCase)) { throw "Đường dẫn sai trong $zip." }
                if (![IO.File]::Exists($path)) {
                    [void][IO.Directory]::CreateDirectory([IO.Path]::GetDirectoryName($path))
                    [IO.Compression.ZipFileExtensions]::ExtractToFile($entry, "$path.part", $true)
                    [IO.File]::Move("$path.part", $path)
                }
                $count++
            }
        } finally { $archive.Dispose() }
    }
    Write-Host "  Đã kiểm tra $count tệp tài nguyên. Giữ lại các tệp đã có."
}

function Initialize-Settings {
    if (!(Test-Path -LiteralPath "$Private/root.ini")) {
        if (Test-Path -LiteralPath "$Runtime/db/mysql") {
            throw 'Đã có MariaDB nhưng thiếu .private/root.ini. Hãy khôi phục bản sao của thư mục .private.'
        }
        $key = New-Key
        Write-Utf8 "$Private/root.ini" "[client]`nprotocol=tcp`nhost=127.0.0.1`nport=13306`nuser=root`npassword=$key`n"
    }
    if (!(Test-Path -LiteralPath "$Private/web.json")) {
        if ((Test-Path -LiteralPath "$Game/hso.conf") -or (Test-Path -LiteralPath "$Runtime/db/mysql")) {
            throw 'Còn cấu hình game hoặc dữ liệu cũ. Hãy khôi phục .private/web.json của bản này.'
        }
        $web = [ordered]@{db_host='127.0.0.1'; db_port=13306; db_user='sparks'; db_pass=(New-Key); db_name='hso_spk'}
        Write-Utf8 "$Private/web.json" ($web | ConvertTo-Json)
    }
    $web = Get-Content -Raw -LiteralPath "$Private/web.json" -Encoding UTF8 | ConvertFrom-Json
    if ($web.db_pass -notmatch '^[a-f0-9]{64}$' -or $web.db_user -ne 'sparks' -or $web.db_name -ne 'hso_spk' -or
        $web.db_host -ne '127.0.0.1' -or $web.db_port -ne 13306) { throw 'Cấu hình web.json khác cấu hình cài tự động.' }
    $key = $web.db_pass
    Write-Utf8 "$Private/client.ini" "[client]`nprotocol=tcp`nhost=127.0.0.1`nport=13306`nuser=sparks`npassword=$key`n"
    if (!(Test-Path -LiteralPath "$Game/hso.conf")) {
        $template = [IO.File]::ReadAllText("$Game/hso.conf.example")
        Write-Utf8 "$Game/hso.conf" ($template.Replace('CHANGE_ME', $key))
    }
    foreach ($entry in @{'server-control'=19131; 'web-admin'=19130}.GetEnumerator()) {
        $file = "$Game/$($entry.Key).properties"
        if (!(Test-Path -LiteralPath $file)) { Write-Utf8 $file "port=$($entry.Value)`ntoken=$(New-Key)`n" }
    }
}
