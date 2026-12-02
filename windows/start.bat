@echo off
setlocal enableextensions
title mLITE Portable Server
chcp 65001 >nul
cd /d "%~dp0"

set "BASE=%~dp0"
set "PORT=%~1"
if "%PORT%"=="" set "PORT=8000"

if not exist "%BASE%php\php.exe" (
    echo [GAGAL] Runtime PHP tidak ditemukan: %BASE%php\php.exe
    echo Unduh ulang paket mlite-built-in-server dari https://github.com/basoro/mlite/releases
    pause
    exit /b 1
)

if not exist "%BASE%logs" mkdir "%BASE%logs"
if not exist "%BASE%tmp" mkdir "%BASE%tmp"

echo ============================================
echo  mLITE Portable Server
echo  Alamat : http://127.0.0.1:%PORT%
"%BASE%php\php.exe" -v
echo  Tekan Ctrl+C untuk menghentikan server.
echo ============================================
echo.

REM Buka browser setelah server punya waktu start.
start "" /b powershell -NoProfile -WindowStyle Hidden -Command "Start-Sleep -Seconds 2; Start-Process 'http://127.0.0.1:%PORT%'"

"%BASE%php\php.exe" -c "%BASE%php\php.ini" ^
  -d extension_dir="%BASE%php\ext" ^
  -d curl.cainfo="%BASE%php\extras\ssl\cacert.pem" ^
  -d openssl.cafile="%BASE%php\extras\ssl\cacert.pem" ^
  -S 127.0.0.1:%PORT% tools.php

echo.
echo Server berhenti.
pause
