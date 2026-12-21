@echo off
rem ASCII-only launcher: switch the console to UTF-8 and re-run this file in a new cmd.
rem (Changing the code page inside a running batch makes cmd misread the UTF-8 lines.)
rem chcp can clear the screen, so skip it when the console is already UTF-8
rem and do not restore the original code page at the end (the console stays UTF-8).
if "%~1"=="__build_publish_utf8__" goto :main
setlocal
set "ORIG_CP="
for /f "tokens=2 delims=:." %%C in ('chcp ^<nul') do set /a "ORIG_CP=%%C" 2>nul
if not "%ORIG_CP%"=="65001" chcp 65001 <nul >nul
cmd /d /c ""%~f0" __build_publish_utf8__ %*"
set "RC=%ERRORLEVEL%"
rem Pause so the output can be read before the window closes (e.g. when started by double-click).
pause
exit /b %RC%

rem ============================================================
rem  サーバーへ送る publish\ を、コミット済みの内容から git archive で作る
rem  コミットしていない変更、vendor、.env、masterdata.sql は入らない
rem  サーバーで "composer install --no-dev --prefer-dist --optimize-autoloader" を実行すること
rem
rem  使い方: tools\build-publish.bat [リビジョン]
rem    リビジョン : 送るコミット・タグ・ブランチ (省略時は HEAD)
rem  ※ UTF-8 (BOM なし)・改行 CRLF で保存すること
rem ============================================================

:main
setlocal EnableExtensions
rem 起動部分が付けた目印の引数を外す (スクリプト自身のパスは残す)
shift /1

set "ROOT=%~dp0.."
for %%I in ("%ROOT%") do set "ROOT=%%~fI"
set "OUT=%ROOT%\publish"
set "REV=%~1"
if "%REV%"=="" set "REV=HEAD"
set "TAR=%SystemRoot%\System32\tar.exe"
set "ARCHIVE=%TEMP%\live-stream-db-publish-%RANDOM%%RANDOM%.tar"

where git >nul 2>&1
if errorlevel 1 (
    echo [ERROR] git が見つかりません。
    exit /b 1
)
if not exist "%TAR%" (
    echo [ERROR] tar.exe が見つかりません: %TAR%
    exit /b 1
)

git -C "%ROOT%" rev-parse --verify --quiet "%REV%^{commit}" >nul
if errorlevel 1 (
    echo [ERROR] リビジョンが見つかりません: %REV%
    exit /b 1
)
set "COMMIT="
for /f "delims=" %%C in ('git -C "%ROOT%" rev-parse "%REV%^{commit}"') do set "COMMIT=%%C"
if not defined COMMIT (
    echo [ERROR] リビジョンからコミットを特定できませんでした: %REV%
    exit /b 1
)

if exist "%OUT%" rmdir /s /q "%OUT%"
if exist "%OUT%" (
    echo [ERROR] 既存のフォルダーを削除できませんでした: %OUT%
    exit /b 1
)
mkdir "%OUT%"
if errorlevel 1 (
    echo [ERROR] フォルダーを作成できませんでした: %OUT%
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
    echo [ERROR] git archive に失敗しました。
    goto fail
)

"%TAR%" -xf "%ARCHIVE%" -C "%OUT%"
if errorlevel 1 (
    echo [ERROR] アーカイブの展開に失敗しました。
    goto fail
)

del /q "%ARCHIVE%"
echo %REV% ^(%COMMIT%^) を %OUT% へ出力しました。
exit /b 0

:fail
if exist "%ARCHIVE%" del /q "%ARCHIVE%"
exit /b 1
