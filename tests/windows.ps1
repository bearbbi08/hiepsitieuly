#Requires -Version 5.1
# Run only on a fresh checkout. No private data should be present.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $root
if ((Test-Path .private) -or (Test-Path .runtime)) { throw 'Use a clean working directory.' }
function Invoke-Launcher($Mode) {
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\tools\windows\SPARKS.ps1 -Mode $Mode -NoBrowser
    if ($LASTEXITCODE -ne 0) { throw "SPARKS $Mode failed" }
}
function Confirm-Game {
    $response = Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:8080/' -TimeoutSec 15
    if ($response.StatusCode -ne 200) { throw 'Website unavailable' }
    $status = 0
    try {
        $status = (Invoke-WebRequest -UseBasicParsing -Uri 'http://127.0.0.1:8080/admin/login.php' -TimeoutSec 10).StatusCode
    } catch { $status = [int]$_.Exception.Response.StatusCode }
    if ($status -ne 403) { throw "Unexpected admin HTTP status $status" }
    foreach ($port in 19129,19130,19131,13306) {
        $s = [Net.Sockets.TcpClient]::new()
        try { $s.Connect('127.0.0.1',$port) } finally { $s.Dispose() }
    }
    if (git status --porcelain --untracked-files=normal | Where-Object { $_ -match '\.private|web-admin\.properties|hso\.conf$|server-control\.properties' }) {
        throw 'A local configuration file is visible to Git'
    }
}
try {
    Invoke-Launcher Install
    Confirm-Game
    Invoke-Launcher Stop
    Invoke-Launcher Start
    Confirm-Game
} finally {
    Invoke-Launcher Stop
}
