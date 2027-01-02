@echo off
cd /d "%~dp0"
echo Income tax for the website: one-time setup
echo.
where node >nul 2>nul || (echo Node.js was not found on this computer. & pause & exit /b 1)
echo On the website open Acts and Rules, press "Make a new key", and copy it.
set /p KEY=Paste the key here and press Enter: 
if "%KEY%"=="" (echo No key given. & pause & exit /b 1)
if not exist "%APPDATA%\GG-Law-Sync" mkdir "%APPDATA%\GG-Law-Sync"
>"%APPDATA%\GG-Law-Sync\key.txt" echo %KEY%
del key.txt 2>nul
schtasks /create /f /tn "GG Website Income Tax" /sc minute /mo 10 /tr "wscript.exe \"%~dp0run-hidden.vbs\""
if errorlevel 1 (echo The scheduled job could not be created. & pause & exit /b 1)
echo.
echo Sending now. This takes a few minutes. Please keep this window open.
node send-income-tax.js
echo.
pause
