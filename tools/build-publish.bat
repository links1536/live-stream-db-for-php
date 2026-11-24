@echo off
setlocal EnableExtensions

rem Build the publish folder (publish\) from a committed revision with git archive.
rem Uncommitted changes, vendor, .env and masterdata.sql are not included.
rem Run "composer install --no-dev --prefer-dist --optimize-autoloader" on the server.
rem
rem Usage: tools\build-publish.bat [revision]
rem   revision : commit, tag or branch to publish (default: HEAD)

set "ROOT=%~dp0.."
for %%I in ("%ROOT%") do set "ROOT=%%~fI"
set "OUT=%ROOT%\publish"
set "REV=%~1"
if "%REV%"=="" set "REV=HEAD"
set "TAR=%SystemRoot%\System32\tar.exe"
set "ARCHIVE=%TEMP%\live-stream-db-publish-%RANDOM%%RANDOM%.tar"

where git >nul 2>&1
if errorlevel 1 (
    echo [ERROR] git was not found.
    exit /b 1
)
if not exist "%TAR%" (
    echo [ERROR] tar.exe was not found: %TAR%
    exit /b 1
)

git -C "%ROOT%" rev-parse --verify --quiet "%REV%^{commit}" >nul
if errorlevel 1 (
    echo [ERROR] Revision was not found: %REV%
    exit /b 1
)
set "COMMIT="
for /f "delims=" %%C in ('git -C "%ROOT%" rev-parse "%REV%^{commit}"') do set "COMMIT=%%C"
if not defined COMMIT (
    echo [ERROR] Failed to resolve revision: %REV%
    exit /b 1
)

if exist "%OUT%" rmdir /s /q "%OUT%"
if exist "%OUT%" (
    echo [ERROR] Failed to remove the existing folder: %OUT%
    exit /b 1
)
mkdir "%OUT%"
if errorlevel 1 (
    echo [ERROR] Failed to create the folder: %OUT%
    exit /b 1
)

git -C "%ROOT%" archive --format=tar -o "%ARCHIVE%" %COMMIT% ^
    bin ^
    bootstrap ^
    config ^
    public ^
    src ^
    "database/migrations/*.sql" ^
    composer.json ^
    composer.lock ^
    .env.template ^
    LICENSE
if errorlevel 1 (
    echo [ERROR] git archive failed.
    goto fail
)

"%TAR%" -xf "%ARCHIVE%" -C "%OUT%"
if errorlevel 1 (
    echo [ERROR] Failed to extract the archive.
    goto fail
)

del /q "%ARCHIVE%"
echo Published %REV% ^(%COMMIT%^) to %OUT%
pause /t 5
exit /b 0

:fail
if exist "%ARCHIVE%" del /q "%ARCHIVE%"
pause /t 5
exit /b 1
