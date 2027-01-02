@echo off
cd /d "%~dp0"
schtasks /delete /f /tn "GG Website Income Tax"
del key.txt state.json 2>nul
rmdir /s /q "%APPDATA%\GG-Law-Sync" 2>nul
pause
