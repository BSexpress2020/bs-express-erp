@echo off
title BS Admin Server
echo ========================================
echo  BS Admin - PHP Server
echo  http://localhost:8000
echo ========================================
echo.
echo กำลังเริ่มต้น server...
echo กด Ctrl+C เพื่อหยุด server
echo.
cd /d "%~dp0"
php -S localhost:8000
pause
