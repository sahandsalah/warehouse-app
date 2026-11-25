@echo off
rem Local development server using this project's PHP 8.3 settings.
rem   bin\serve.cmd          -> http://127.0.0.1:8000
rem   bin\serve.cmd 8001     -> http://127.0.0.1:8001  (e.g. a second server for testing)
rem ("php artisan serve" is not used because it drops the PHPRC setting that loads .php\php.ini.)
rem Laravel's router script expects to run from inside the public folder.
set "PORT=%~1"
if "%PORT%"=="" set "PORT=8000"
cd /d "%~dp0..\public"
call "%~dp0php.cmd" -S 127.0.0.1:%PORT% ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
