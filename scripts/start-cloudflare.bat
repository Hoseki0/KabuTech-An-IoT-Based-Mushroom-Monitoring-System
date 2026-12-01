@echo off
title KabuTech - Cloudflare HTTPS Tunnel (port 8000)
cd /d "%~dp0.."
echo.
echo =========================================================
echo   KabuTech Cloudflare HTTPS Tunnel (port 8000 - FREE)
echo =========================================================
echo.
echo Make sure scripts\start-server.bat (port 8000) and XAMPP MySQL are running.
echo Copy the https://xxxx-xxxx.trycloudflare.com link shown below
echo to open KabuTech from any phone or browser!
echo NOTE: the link changes every restart - update BASE_URL in
echo hardware\esp32\esp32.ino and re-upload the ESP32.
echo Press Ctrl+C to stop the tunnel.
echo.

where cloudflared >nul 2>&1
if %errorlevel%==0 (
    cloudflared tunnel --url http://localhost:8000
) else if exist "%ProgramFiles(x86)%\cloudflared\cloudflared.exe" (
    "%ProgramFiles(x86)%\cloudflared\cloudflared.exe" tunnel --url http://localhost:8000
) else if exist "%ProgramFiles%\cloudflared\cloudflared.exe" (
    "%ProgramFiles%\cloudflared\cloudflared.exe" tunnel --url http://localhost:8000
) else if exist "%~dp0..\cloudflared.exe" (
    "%~dp0..\cloudflared.exe" tunnel --url http://localhost:8000
) else (
    echo ERROR: cloudflared.exe not found.
    echo Run in PowerShell: winget install --id Cloudflare.cloudflared
)

pause
