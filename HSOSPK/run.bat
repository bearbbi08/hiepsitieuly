@ECHO OFF
setlocal
TITLE SPARKS Control Panel
cd /d "%~dp0"
if exist "..\.runtime\java\bin\java.exe" set "PATH=%CD%\..\.runtime\java\bin;%PATH%"
java -Dfile.encoding=UTF-8 -cp target/Knightageonline-1.0-jar-with-dependencies-panel.jar core.AdminStart
if exist restart.flag (
    timeout /t 3 /nobreak > NUL
    del restart.flag
    start "" call run.bat
)
