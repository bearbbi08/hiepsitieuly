@echo off
setlocal
chcp 65001 >nul
title SPARKS - CAI-DAT
pushd "%~dp0" || exit /b 1
"%SystemRoot%\System32\WindowsPowerShell\v1.0\powershell.exe" -NoLogo -NoProfile -ExecutionPolicy Bypass -File ".\tools\windows\SPARKS.ps1" -Mode Install
set "rc=%ERRORLEVEL%"
popd
if not "%rc%"=="0" pause
exit /b %rc%
