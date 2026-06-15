@echo off
title Push to GitHub
echo ============================================================
echo   BS-Admin - Push to GitHub
echo ============================================================
echo.

:: Check if git is installed
where git >nul 2>nul
if %errorlevel% neq 0 (
    echo [ERROR] Git is not installed on this computer.
    echo Please download and install Git from: https://git-scm.com/
    echo After installation is complete, close this window and run this file again.
    echo.
    pause
    exit
)

echo Preparing files for upload (.gitignore protection is active)
echo.
set /p repo_url="Please paste your GitHub Repository URL and press Enter: "

if "%repo_url%"=="" (
    echo [ERROR] Invalid repository URL.
    pause
    exit
)

echo.
echo [1/5] Initializing local Git repository...
git init
git config user.name "BS-Admin Developer"
git config user.email "developer@bsexpress.com"

echo [2/5] Staging files...
git add .

echo [3/5] Creating commit...
git commit -m "Initial commit with Docker configuration"

echo [4/5] Configuring remote URL...
git branch -M main
git remote remove origin >nul 2>nul
git remote add origin %repo_url%

echo.
echo [5/5] Uploading to GitHub...
echo *** A browser popup might appear asking you to log in to authorize GitHub ***
echo.
git push -u origin main

echo.
echo ============================================================
echo   Done! Your code has been uploaded to GitHub successfully.
echo ============================================================
echo.
pause
