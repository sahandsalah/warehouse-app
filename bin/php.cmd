@echo off
rem Runs this project's PHP 8.3 (C:\PHP) with the project-only settings in .php\php.ini.
rem PHPRC makes child PHP processes (composer scripts, artisan serve, tests) use the same settings.
set "PHPRC=%~dp0..\.php"
"C:\PHP\php.exe" -c "%~dp0..\.php\php.ini" %*
