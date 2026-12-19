@echo off
setlocal
chcp 65001 >nul
title SPARKS - Game and Web Admin
cd /d "%~dp0.."
if exist "..\.runtime\java\bin\java.exe" set "PATH=%CD%\..\.runtime\java\bin;%PATH%"
if not exist web-admin.properties (
  echo Hãy chạy WebAdmin/setup-web-admin.bat trước.
  pause
  exit /b 1
)
:start
java -Dfile.encoding=UTF-8 -Duser.timezone=Asia/Ho_Chi_Minh -cp "WebAdmin/web-admin-bridge.jar;target/Knightageonline-1.0-jar-with-dependencies-panel.jar" admin.web.WebAdminStart %*
set "HSO_LAUNCH_EXIT=%ERRORLEVEL%"
if "%HSO_LAUNCH_EXIT%"=="0" if exist restart.flag (
  del restart.flag
  timeout /t 3 /nobreak >nul
  goto start
)
pause
exit /b %HSO_LAUNCH_EXIT%
