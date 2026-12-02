@echo off
cd /d "%~dp0"
echo.
echo  Ledgera se esta iniciando en http://127.0.0.1:8000
echo  Deja esta ventana abierta mientras uses el sistema. Para apagarlo, cierrala.
echo  (Recuerda encender MySQL en el panel de XAMPP.)
echo.
start "" cmd /c "timeout /t 3 /nobreak >nul && start http://127.0.0.1:8000"
C:\xampp\php\php.exe artisan serve
