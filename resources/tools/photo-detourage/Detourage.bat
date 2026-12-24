@echo off
chcp 65001 >nul
setlocal
cd /d "%~dp0"

if "%~1"=="" (
  echo.
  echo  Glissez le fichier ZIP exporte depuis le site ^(Fond des photos ^> Exporter pour le modele^)
  echo  sur ce fichier Detourage.bat.
  echo.
  pause
  exit /b 1
)

set "PYTHON="
where py >nul 2>nul && set "PYTHON=py -3"
if not defined PYTHON where python >nul 2>nul && set "PYTHON=python"
if not defined PYTHON (
  echo.
  echo  Python 3.9 ou plus recent est necessaire. Installation en une commande :
  echo      winget install Python.Python.3.12
  echo  Puis relancez ce fichier.
  echo.
  pause
  exit /b 1
)

if not exist ".venv\ok" (
  echo Premiere utilisation : installation de l'outil ^(quelques minutes, une seule fois^)...
  %PYTHON% -m venv .venv || goto erreur
  ".venv\Scripts\python.exe" -m pip install --quiet --disable-pip-version-check "rembg[cpu]" pillow || goto erreur
  echo ok> ".venv\ok"
)

".venv\Scripts\python.exe" detourage.py "%~1"
echo.
pause
exit /b 0

:erreur
echo.
echo  L'installation a echoue. Verifiez la connexion Internet puis relancez.
pause
exit /b 1
