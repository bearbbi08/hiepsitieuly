@echo off
setlocal
chcp 65001 >nul
title SPARKS - Server Control
cd /d "%~dp0.."
if exist "..\.runtime\java\bin\java.exe" set "PATH=%CD%\..\.runtime\java\bin;%PATH%"
if not exist web-admin.properties (
  echo Hãy chạy WebAdmin/setup-web-admin.bat trước.
  pause
  exit /b 1
)
java -Xms32m -Xmx128m -Dfile.encoding=UTF-8 -cp "WebAdmin/web-admin-bridge.jar;target/Knightageonline-1.0-jar-with-dependencies-panel.jar" admin.web.GameServerControl
pause
