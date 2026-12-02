@echo off
rem =====================================================
rem LEDGERA - Restaurar la base de datos desde una copia
rem Doble clic: usa la copia MAS RECIENTE de respaldo\copias.
rem Para usar otra copia: arrastra el archivo .sql encima de este .bat
rem Antes de restaurar hace una copia del estado actual, por si acaso.
rem =====================================================
setlocal
cd /d "%~dp0.."
call "%~dp0_leer-env.bat"

set "MYSQL=C:\xampp\mysql\bin\mysql.exe"
if not exist "%MYSQL%" set "MYSQL=mysql"

set "ARCHIVO=%~1"
if defined ARCHIVO goto revisar
for /f "delims=" %%f in ('dir /b /o-d "respaldo\copias\ledgera_*.sql" 2^>nul') do if not defined ARCHIVO set "ARCHIVO=%CD%\respaldo\copias\%%f"

:revisar
if not defined ARCHIVO goto sin_copia
if not exist "%ARCHIVO%" goto sin_copia

echo.
echo  ============================================================
echo   RESTAURAR LA BASE DE DATOS "%DB_DATABASE%"
echo  ============================================================
echo   Copia a usar: %ARCHIVO%
echo.
echo   La base quedara EXACTAMENTE como estaba en esa copia.
echo   Todo lo registrado despues de esa copia se pierde.
echo   (Antes se guarda una copia del estado actual, por si acaso.)
echo.
set "CONFIRMA="
set /p "CONFIRMA= Escribe SI para continuar: "
if /i not "%CONFIRMA%"=="SI" goto cancelado

echo.
echo  1/2 Guardando el estado actual...
call "%~dp0respaldar.bat" /auto
if errorlevel 1 goto fallo_previo

echo  2/2 Restaurando... (no cierres esta ventana)
set "INICIO=%TIME%"
set "MYSQL_PWD=%DB_PASSWORD%"
"%MYSQL%" --host=%DB_HOST% --port=%DB_PORT% --user=%DB_USERNAME% --default-character-set=utf8mb4 < "%ARCHIVO%"
set "RESULTADO=%ERRORLEVEL%"
set "MYSQL_PWD="
if not "%RESULTADO%"=="0" goto fallo

echo.
echo  Listo. La base quedo restaurada.
echo  Empezo: %INICIO%   Termino: %TIME%
echo.
echo  IMPORTANTE: si restauraste en otro PC, su archivo .env debe tener
echo  el MISMO APP_KEY del PC original. Si no, cedulas y telefonos
echo  (que estan cifrados) no se podran leer.
echo.
pause
endlocal
exit /b 0

:sin_copia
echo.
echo  No se encontro ninguna copia en respaldo\copias.
echo  Haz una con respaldar.bat o arrastra un archivo .sql encima de este .bat.
echo.
pause
endlocal
exit /b 1

:cancelado
echo.
echo  Cancelado. No se cambio nada.
echo.
pause
endlocal
exit /b 0

:fallo_previo
echo.
echo  No se pudo guardar el estado actual, asi que NO se restauro nada.
echo  Revisa que MySQL este encendido en el panel de XAMPP.
echo.
pause
endlocal
exit /b 1

:fallo
echo.
echo  La restauracion FALLO. Revisa que MySQL este encendido y que el archivo
echo  sea una copia hecha con respaldar.bat. El estado anterior quedo guardado
echo  en respaldo\copias (la copia mas reciente).
echo.
pause
endlocal
exit /b 1
