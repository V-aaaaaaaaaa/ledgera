@echo off
rem =====================================================
rem LEDGERA - Copia de seguridad de la base de datos (RNF005)
rem Doble clic para hacer una copia. Con /auto no espera tecla
rem (para programarla todos los dias en Windows).
rem Guarda en respaldo\copias y conserva las 30 mas recientes.
rem =====================================================
setlocal
cd /d "%~dp0.."
set "RAIZ=%CD%"
set "MODO=%~1"
call "%~dp0_leer-env.bat"

set "MYSQLDUMP=C:\xampp\mysql\bin\mysqldump.exe"
if not exist "%MYSQLDUMP%" set "MYSQLDUMP=mysqldump"

set "FECHA="
for /f %%i in ('powershell -NoProfile -Command "Get-Date -Format yyyy-MM-dd_HH-mm-ss"') do set "FECHA=%%i"
if not defined FECHA set "FECHA=copia"

set "CARPETA=%RAIZ%\respaldo\copias"
if not exist "%CARPETA%" mkdir "%CARPETA%"
set "ARCHIVO=%CARPETA%\ledgera_%FECHA%.sql"

echo.
echo  Haciendo la copia de seguridad de la base "%DB_DATABASE%"...

set "MYSQL_PWD=%DB_PASSWORD%"
"%MYSQLDUMP%" --host=%DB_HOST% --port=%DB_PORT% --user=%DB_USERNAME% --single-transaction --routines --triggers --events --default-character-set=utf8mb4 --add-drop-database --databases %DB_DATABASE% --result-file="%ARCHIVO%"
set "RESULTADO=%ERRORLEVEL%"
set "MYSQL_PWD="
if not "%RESULTADO%"=="0" goto fallo
if not exist "%ARCHIVO%" goto fallo
for %%F in ("%ARCHIVO%") do if %%~zF LSS 2000 goto fallo

rem Segunda copia fuera del PC (memoria USB, disco externo u OneDrive), si se configuro
set "EXTERNA=no configurada"
if not defined LEDGERA_RESPALDO_EXTERNO goto limpiar
if not exist "%LEDGERA_RESPALDO_EXTERNO%\" goto externa_no_esta
copy /y "%ARCHIVO%" "%LEDGERA_RESPALDO_EXTERNO%\" >nul
if errorlevel 1 goto externa_no_esta
set "EXTERNA=%LEDGERA_RESPALDO_EXTERNO%"
goto limpiar

:externa_no_esta
set "EXTERNA=NO SE PUDO (no se encontro %LEDGERA_RESPALDO_EXTERNO%)"

:limpiar
rem Conserva solo las 30 copias mas recientes de esta carpeta
powershell -NoProfile -Command "Get-ChildItem -LiteralPath '%CARPETA%' -Filter 'ledgera_*.sql' | Sort-Object LastWriteTime -Descending | Select-Object -Skip 30 | Remove-Item -Force"

>> "%CARPETA%\registro.txt" echo %DATE% %TIME% - OK - ledgera_%FECHA%.sql - copia externa: %EXTERNA%
echo.
echo  Listo. Copia guardada en:
echo    %ARCHIVO%
echo  Copia externa: %EXTERNA%
echo.
if /i not "%MODO%"=="/auto" pause
endlocal
exit /b 0

:fallo
if exist "%ARCHIVO%" del /q "%ARCHIVO%"
>> "%CARPETA%\registro.txt" echo %DATE% %TIME% - FALLO - no se pudo hacer la copia
echo.
echo  NO se pudo hacer la copia de seguridad.
echo  Revisa que MySQL este encendido en el panel de XAMPP y vuelve a intentarlo.
echo.
if /i not "%MODO%"=="/auto" pause
endlocal
exit /b 1
