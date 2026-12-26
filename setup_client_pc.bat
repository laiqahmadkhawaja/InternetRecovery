@echo off
setlocal EnableExtensions EnableDelayedExpansion
title IRMS - Client PC Auto Setup (Static IP, Deploy & Local Wi-Fi)

:: 1. Auto-elevate to Administrator (required for Static IP & Firewall)
net session >nul 2>&1
if %errorlevel% neq 0 (
    echo Requesting Administrator privileges...
    powershell -NoProfile -ExecutionPolicy Bypass -Command "Start-Process -FilePath '%~f0' -Verb RunAs"
    exit /b
)

echo ============================================================
echo   IRMS - Client PC Auto Setup (XAMPP + Static IP + Wi-Fi)
echo ============================================================
echo.

set "XAMPP_DIR=C:\xampp"
set "TARGET_DIR=%XAMPP_DIR%\htdocs\InternetRecovery"
set "SCRIPT_DIR=%~dp0"

:: 2. Extract ZIP if InternetRecovery.zip (or any zip next to this .bat) exists
set "ZIP_FILE="
if exist "%SCRIPT_DIR%InternetRecovery.zip" (
    set "ZIP_FILE=%SCRIPT_DIR%InternetRecovery.zip"
) else (
    for %%F in ("%SCRIPT_DIR%*.zip") do (
        set "ZIP_FILE=%%~fF"
        goto :found_zip
    )
)
:found_zip

if defined ZIP_FILE (
    echo [1/5] Extracting "%ZIP_FILE%" to "%TARGET_DIR%"...
    if not exist "%TARGET_DIR%" mkdir "%TARGET_DIR%"
    powershell -NoProfile -ExecutionPolicy Bypass -Command "Expand-Archive -Path '%ZIP_FILE%' -DestinationPath '%TARGET_DIR%' -Force"
    if exist "%TARGET_DIR%\InternetRecovery\index.php" (
        powershell -NoProfile -ExecutionPolicy Bypass -Command "Copy-Item -Path '%TARGET_DIR%\InternetRecovery\*' -Destination '%TARGET_DIR%' -Recurse -Force; Remove-Item -Path '%TARGET_DIR%\InternetRecovery' -Recurse -Force"
    )
    echo       Extraction complete.
) else (
    echo [1/5] No .zip file found next to script. Using existing "%TARGET_DIR%".
)
echo.

:: 3. Detect Active Wi-Fi / Ethernet Adapter and Configure Static IP
echo [2/5] Detecting active network adapter for Static IP...
for /f "usebackq tokens=1,2,3,4 delims=|" %%A in (`powershell -NoProfile -ExecutionPolicy Bypass -Command ^
  "$cfg = Get-NetIPConfiguration | Where-Object { $_.IPv4DefaultGateway -ne $null -and $_.NetAdapter.Status -eq 'Up' } | Select-Object -First 1; ^
   if ($cfg) { ^
     $ip = $cfg.IPv4Address.IPAddress; ^
     $gw = $cfg.IPv4DefaultGateway.NextHop; ^
     $parts = $ip.Split('.'); ^
     $suggested = $parts[0] + '.' + $parts[1] + '.' + $parts[2] + '.50'; ^
     Write-Output ($cfg.InterfaceAlias + '|' + $ip + '|' + $gw + '|' + $suggested) ^
   }"`) do (
    set "IF_NAME=%%A"
    set "CUR_IP=%%B"
    set "GW_IP=%%C"
    set "SUG_IP=%%D"
)

if defined IF_NAME (
    echo       Adapter : !IF_NAME!
    echo       Current : !CUR_IP!  (Gateway: !GW_IP!^)
    set "STATIC_IP=!SUG_IP!"
    set /p "USER_IP=Enter Static IP [!SUG_IP!] (or press Enter to accept): "
    if not "!USER_IP!"=="" set "STATIC_IP=!USER_IP!"

    echo       Setting Static IP !STATIC_IP! on "!IF_NAME!"...
    netsh interface ip set address name="!IF_NAME!" static !STATIC_IP! 255.255.255.0 !GW_IP! 1 >nul 2>&1
    netsh interface ip set dns name="!IF_NAME!" static !GW_IP! primary >nul 2>&1
    netsh interface ip add dns name="!IF_NAME!" 8.8.8.8 index=2 >nul 2>&1
    echo       Static IP configured: !STATIC_IP!
) else (
    echo       [WARN] No active Wi-Fi/Ethernet adapter with gateway detected. Skipping Static IP.
    set "STATIC_IP=localhost"
)
echo.

:: 4. Open Windows Firewall Port 80 for Local Wi-Fi Access
echo [3/5] Allowing TCP Port 80 in Windows Firewall for Local Wi-Fi...
netsh advfirewall firewall delete rule name="IRMS Local WiFi Port 80" >nul 2>&1
netsh advfirewall firewall add rule name="IRMS Local WiFi Port 80" dir=in action=allow protocol=TCP localport=80 profile=any >nul
echo       Firewall rule added.
echo.

:: 5. Start XAMPP Apache & MySQL + Run Database Migration
echo [4/5] Starting XAMPP Apache and MySQL...
tasklist /FI "IMAGENAME eq httpd.exe" | find /I "httpd.exe" >nul || start "" "%XAMPP_DIR%\apache_start.bat"
tasklist /FI "IMAGENAME eq mysqld.exe" | find /I "mysqld.exe" >nul || start "" "%XAMPP_DIR%\mysql_start.bat"
timeout /t 4 /nobreak >nul

echo [5/5] Running database migration...
if exist "%TARGET_DIR%\database\migrate.php" (
    "%XAMPP_DIR%\php\php.exe" "%TARGET_DIR%\database\migrate.php"
) else (
    echo       [WARN] migrate.php not found in %TARGET_DIR%\database\
)
echo.

echo ============================================================
echo   IRMS Setup Complete!
echo   Office PC URL    : http://localhost/InternetRecovery/
echo   Mobile Wi-Fi URL : http://!STATIC_IP!/InternetRecovery/
echo ============================================================
echo.
start "" "http://localhost/InternetRecovery/"
pause
