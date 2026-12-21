@echo off
rem ============================================================
rem  NILIYA SHOP — به‌روزرسانی سایت روی هاست (FIX-071)
rem  دابل‌کلیک کنید؛ گزینه‌ها را می‌پرسد.
rem ============================================================
chcp 65001 >nul
title NILIYA - Shop Update
cd /d "%~dp0"

where python >nul 2>nul
if errorlevel 1 (
  echo [خطا] پایتون نصب نیست. از python.org نسخهٔ ۳.۱۰+ نصب کنید و دوباره اجرا کنید.
  pause
  exit /b 1
)

python -c "import paramiko" >nul 2>nul
if errorlevel 1 (
  echo بار اول: نصب پیش‌نیاز paramiko ...
  pip install paramiko
)

echo.
echo  ===== NILIYA SHOP - به‌روزرسانی فروشگاه =====
echo   1) پیش‌نمایش تغییرات  (dry-run)
echo   2) انتشار تغییرات روی هاست
echo   3) وضعیت نسخهٔ عملیاتی هاست
echo   4) بازیابی آخرین بکاپ دیتابیس (Rollback)
echo   5) Build کامل فرانت‌اند + انتشار
echo.
set /p choice="انتخاب (1-5): "

if "%choice%"=="1" python update.py --dry-run
if "%choice%"=="2" python update.py
if "%choice%"=="3" python update.py --status
if "%choice%"=="4" python update.py --rollback
if "%choice%"=="5" python update.py --full

echo.
pause
