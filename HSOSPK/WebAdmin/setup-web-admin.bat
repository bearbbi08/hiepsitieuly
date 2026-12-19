@echo off
setlocal
chcp 65001 >nul
cd /d "%~dp0.."
if exist "..\.runtime\java\bin\java.exe" set "PATH=%CD%\..\.runtime\java\bin;%PATH%"
java -Dfile.encoding=UTF-8 -cp "WebAdmin/web-admin-bridge.jar;target/Knightageonline-1.0-jar-with-dependencies-panel.jar" admin.web.WebAdminStart --setup
if errorlevel 1 echo Lỗi: Cần Java 17+ và đặt WebAdmin đúng bên cạnh hso.conf của server gốc.
pause
