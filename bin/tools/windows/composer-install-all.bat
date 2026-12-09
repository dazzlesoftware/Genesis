@echo off
setlocal

set "REPOSITORY_ROOT=%~dp0..\..\..\"
cd /d "%REPOSITORY_ROOT%"

where php >nul 2>&1
if errorlevel 1 (
    echo ERROR: PHP was not found in PATH.
    exit /b 1
)

php -r "exit(version_compare(PHP_VERSION, '8.3.0', '>=') ? 0 : 1);"
if errorlevel 1 (
    echo ERROR: PHP 8.3.0 or newer is required.
    php -r "echo 'Current PHP version: ' . PHP_VERSION . PHP_EOL;"
    exit /b 1
)

where composer >nul 2>&1
if errorlevel 1 (
    echo ERROR: Composer was not found in PATH.
    exit /b 1
)

rem The build tools and the platform packages, without dev packages (bin/build refuses to package dev
rem dependencies); links each package's src\ to the shared src\.
echo ============================================================
echo Installing the build tools and platform packages
echo ============================================================
php "bin\composer-install"
if errorlevel 1 (
    echo ERROR: Composer install of the platform packages failed.
    exit /b 1
)

rem The repository's own development tools (PHP_CodeSniffer, PHPStan).
echo.
echo ============================================================
echo Running composer install in the repository root
echo ============================================================
call composer install
if errorlevel 1 (
    echo ERROR: Composer install failed in the repository root.
    exit /b 1
)

echo.
echo All Composer installs completed successfully.
exit /b 0
