@echo off
REM IRONWORKS.LK demo app on this laptop (IW-149). Sample data only, no server, no internet needed.
REM   Double-click this file          -> runs on the emulator or phone that is connected
REM   run-demo.bat chrome             -> runs in Chrome
REM It adds the demo data to pubspec.yaml only while it runs and puts the file back afterwards.
setlocal
cd /d "%~dp0"

where flutter >nul 2>nul
if errorlevel 1 (
  echo Flutter is not installed, or not on PATH. Install it from https://docs.flutter.dev/get-started/install/windows
  pause
  exit /b 1
)

copy /y pubspec.yaml pubspec.yaml.bak >nul
copy /y analysis_options.yaml analysis_options.yaml.bak >nul
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0tools\add_demo_assets.ps1"
if errorlevel 1 goto restore

call flutter pub get
if errorlevel 1 goto restore

if /i "%~1"=="chrome" (
  if not exist web\index.html call flutter create --platforms web .
  call flutter run -d chrome -t lib/main_demo.dart
) else (
  call flutter run -t lib/main_demo.dart
)

:restore
copy /y pubspec.yaml.bak pubspec.yaml >nul
del pubspec.yaml.bak
REM "flutter create" also rewrites analysis_options.yaml: put it back too (IW-151).
copy /y analysis_options.yaml.bak analysis_options.yaml >nul
del analysis_options.yaml.bak
echo.
echo Done. pubspec.yaml and analysis_options.yaml are back to normal.
pause
