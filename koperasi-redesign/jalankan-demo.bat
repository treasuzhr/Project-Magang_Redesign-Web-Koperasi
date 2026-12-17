@echo off
start "Laravel - Demo Koperasi" /D "%~dp0." "%ComSpec%" /k php artisan serve --host=127.0.0.1 --port=8000 --no-interaction
start "Reverb - Demo Koperasi" /D "%~dp0." "%ComSpec%" /k php artisan reverb:start --host=127.0.0.1 --port=8080 --no-interaction
