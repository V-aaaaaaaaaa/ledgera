@echo off
rem =====================================================
rem LEDGERA - Lee la conexion a la base de datos del archivo .env
rem Lo usan respaldar.bat y restaurar.bat (no se ejecuta solo).
rem =====================================================
set "DB_HOST=127.0.0.1"
set "DB_PORT=3306"
set "DB_DATABASE=ledgera"
set "DB_USERNAME=root"
set "DB_PASSWORD="
set "LEDGERA_RESPALDO_EXTERNO="
if not exist ".env" exit /b 0
for /f "usebackq eol=# tokens=1,* delims==" %%a in (".env") do call :guardar "%%a" "%%b"
exit /b 0

:guardar
set "VALOR=%~2"
if defined VALOR set "VALOR=%VALOR:"=%"
if /i "%~1"=="DB_HOST" set "DB_HOST=%VALOR%"
if /i "%~1"=="DB_PORT" set "DB_PORT=%VALOR%"
if /i "%~1"=="DB_DATABASE" set "DB_DATABASE=%VALOR%"
if /i "%~1"=="DB_USERNAME" set "DB_USERNAME=%VALOR%"
if /i "%~1"=="DB_PASSWORD" set "DB_PASSWORD=%VALOR%"
if /i "%~1"=="LEDGERA_RESPALDO_EXTERNO" set "LEDGERA_RESPALDO_EXTERNO=%VALOR%"
exit /b 0
