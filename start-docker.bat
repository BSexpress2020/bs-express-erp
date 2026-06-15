@echo off
title BS-Admin Docker Starter
echo ============================================================
echo   BS-Admin - Docker Starter
echo   Starting systems with Docker...
echo ============================================================
echo.
cd /d "%~dp0"
docker compose up -d
echo.
echo ============================================================
echo   System started successfully!
echo   - Local Access: http://localhost:8080
echo   - LAN Access:   http://server:8080
echo ============================================================
echo.
pause
