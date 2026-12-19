@echo off
setlocal
chcp 65001 >nul
cd /d "%~dp0"
set "dump=..\.runtime\mariadb\bin\mariadb-dump.exe"
if not exist "%dump%" set "dump=..\.runtime\mariadb\bin\mysqldump.exe"
if not exist "%dump%" goto missing
if not exist "..\.private\client.ini" goto missing
:loop
echo [%date% %time%] Sao lưu hso_spk...
"%dump%" --defaults-extra-file="..\.private\client.ini" --single-transaction --quick --skip-lock-tables --no-tablespaces --default-character-set=utf8mb4 --result-file="..\.private\backup.sql.tmp" hso_spk
if errorlevel 1 goto failed
move /y "..\.private\backup.sql.tmp" "..\.private\backup.sql" >nul || goto failed
echo Đã lưu .private\backup.sql. Nhấn Ctrl+C để dừng sao lưu định kỳ.
timeout /t 1800 /nobreak >nul
goto loop
:missing
echo Thiếu công cụ MariaDB hoặc cấu hình. Chạy bộ cài Windows ở thư mục dự án trước.
exit /b 1
:failed
echo Sao lưu thất bại. Kiểm tra MariaDB và dung lượng ổ đĩa. Bản sao trước vẫn được giữ.
exit /b 1
