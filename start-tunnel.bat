@echo off
title BS LINE Tunnel - DO NOT CLOSE THIS WINDOW
echo ============================================================
echo   BS LINE Tunnel
echo   Starting HTTPS tunnel for webhook connection...
echo   *** DO NOT CLOSE THIS WINDOW DURING TESTING/USE ***
echo ============================================================
echo.
echo Starting cloudflared tunnel...
echo (The public URL will be saved inside tunnel.log)
echo.
"%~dp0cloudflared.exe" tunnel --url http://localhost:8080 --no-autoupdate > "%~dp0tunnel.log" 2>&1
echo.
echo Tunnel closed. If this was not intended, double-click this file again.
pause
