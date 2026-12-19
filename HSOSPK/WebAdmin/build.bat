@echo off
setlocal
chcp 65001 >nul
cd /d "%~dp0.."
if exist "..\.runtime\java\bin\java.exe" set "PATH=%CD%\..\.runtime\java\bin;%PATH%"
set "game=target\Knightageonline-1.0-jar-with-dependencies-panel.jar"
set "bridge=WebAdmin\web-admin-bridge.jar"
for %%F in ("%game%" "%bridge%") do if not exist "%%~F" (
  echo Thiếu %%~F
  exit /b 1
)
set "work=WebAdmin\build\compile-%RANDOM%-%RANDOM%"
mkdir "%work%" || exit /b 1
rem Use relative paths to avoid spaces and non-ASCII characters in the project root.
powershell.exe -NoProfile -Command "$ErrorActionPreference='Stop'; Get-ChildItem -Recurse -File -Filter '*.java' -Path 'src/main/java' | ForEach-Object { $_.FullName.Substring($PWD.Path.Length+1).Replace('\','/') } | Set-Content -Encoding ASCII -Path ($env:work+'\game.txt')" || goto failed
javac --release 17 -encoding UTF-8 -cp "%game%" -d "%work%\game" @"%work%\game.txt" || goto failed
rem Only update matching sources. Keep newer WebAdmin features from the supplied JAR.
javac --release 17 -encoding UTF-8 -cp "%bridge%;%work%\game;%game%" -d "%work%\bridge" @WebAdmin/build-sources.txt || goto failed
jar --update --file "%game%" -C "%work%\game" . || goto failed
jar --update --file "%bridge%" -C "%work%\bridge" . || goto failed
rmdir /s /q "%work%"
echo Đã biên dịch máy chủ và cập nhật WebAdmin cho Java 17.
exit /b 0
:failed
echo Biên dịch thất bại. Kiểm tra JDK 17 và thông báo phía trên.
exit /b 1
