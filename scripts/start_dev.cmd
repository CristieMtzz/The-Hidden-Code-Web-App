@echo off
setlocal
echo ==============================================
echo Entorno local de desarrollo
echo ⚠️ ADVERTENCIA: La opcion "Restaurar" sobrescribe archivos del sitio.
echo Usala unicamente en entorno de desarrollo.
echo ==============================================
set APP_ENV=development
where php >nul 2>&1
if errorlevel 1 (
  echo No se encontro "php" en PATH.
  echo Instala PHP y asegurate de que "php.exe" este disponible.
  exit /b 1
)
set HOST=127.0.0.1
set PORT=8000
echo Iniciando servidor en %HOST%:%PORT% ...
start "Servidor PHP" cmd /c "set APP_ENV=development && php -S %HOST%:%PORT% -t public"
timeout /t 2 >nul
start "" http://%HOST%:%PORT%/admin_db.php
echo Servidor iniciado. Cierra la ventana del servidor para detenerlo.
exit /b 0
