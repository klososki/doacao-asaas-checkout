@echo off
chcp 65001 >nul
title Doacoes Demo - nao feche esta janela
cd /d "%~dp0"

set "PHP=php"
if exist "C:\xampp\php\php.exe" set "PHP=C:\xampp\php\php.exe"
set "MYSQL=mysql"
if exist "C:\xampp\mysql\bin\mysql.exe" set "MYSQL=C:\xampp\mysql\bin\mysql.exe"

if not exist "vendor\autoload.php" (
    echo Dependencias nao encontradas. Execute: composer install
    pause
    exit /b 1
)

for %%D in (bootstrap\cache storage\app\public storage\app\private storage\framework\cache\data storage\framework\sessions storage\framework\testing storage\framework\views storage\logs) do if not exist "%%D" mkdir "%%D"

if not exist ".env" (
    copy ".env.example" ".env" >nul
    "%PHP%" artisan key:generate --force
)

echo Preparando o banco de dados...
"%MYSQL%" -h 127.0.0.1 -P 3306 -u root -e "CREATE DATABASE IF NOT EXISTS checkout_laravel CHARACTER SET utf8mb4"
if errorlevel 1 (
    echo.
    echo Nao foi possivel conectar ao MySQL. Abra o XAMPP e clique em Start no MySQL.
    pause
    exit /b 1
)

"%PHP%" artisan migrate --seed --force
if errorlevel 1 (
    echo.
    echo Erro ao preparar as tabelas.
    pause
    exit /b 1
)

echo.
echo Site no ar: http://127.0.0.1:8000
echo Para desligar, aperte Ctrl + C ou feche esta janela.
echo.
start "" "http://127.0.0.1:8000"
"%PHP%" artisan serve --host=127.0.0.1 --port=8000
pause
