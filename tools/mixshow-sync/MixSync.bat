@echo off
rem LUGA RADIO - mixshow sync for the SAM Broadcaster PC.
rem Without arguments: opens the window (button "Обновить сейчас", 18:00 timer).
rem With arguments: runs the script in the console (e.g. MixSync.bat -RunOnce).
if "%~1"=="" (
    start "" powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "%~dp0MixSync.ps1"
) else (
    powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0MixSync.ps1" %*
)
