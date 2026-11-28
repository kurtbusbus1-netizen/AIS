@echo off
rem Starts the Student Information System with PHP's built-in server. No XAMPP or MySQL needed.
title Student Information System - Design 3 Aurora
cd /d "%~dp0"
set "PORT=8083"
rem Own login cookie, so signing in here does not affect the other design copies
set "SIS_SESSION=sis_session_design3"

rem Find PHP: XAMPP's php.exe if it's installed (the control panel isn't needed), otherwise php on the PATH
set "PHP="
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
if not defined PHP for %%P in (php.exe) do if not "%%~$PATH:P"=="" set "PHP=%%~$PATH:P"
if not defined PHP (
  echo PHP was not found.
  echo Install PHP 8.1 or newer from https://windows.php.net/download/ and add it to PATH, then run this again.
  pause
  exit /b 1
)

rem Turn on the two extensions the app needs if this PHP doesn't load them already
for %%D in ("%PHP%") do set "PHPDIR=%%~dpD"
set "EXT="
"%PHP%" -m 2>nul | findstr /i /x "pdo_sqlite" >nul || set "EXT=%EXT% -d extension=pdo_sqlite"
"%PHP%" -m 2>nul | findstr /i /x "mbstring" >nul || set "EXT=%EXT% -d extension=mbstring"
if defined EXT set EXT=-d extension_dir="%PHPDIR%ext"%EXT%

echo.
echo   Student Information System - Design 3 (Aurora)
echo   Running at http://localhost:%PORT%
echo   Keep this window open while you use the app. Close it to stop.
echo.
start "" cmd /c "timeout /t 2 >nul & start http://localhost:%PORT%/"
"%PHP%" %EXT% -S localhost:%PORT% -t "%~dp0." "%~dp0router.php"
pause
