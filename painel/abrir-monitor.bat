@echo off
REM Abre o painel em tela cheia (modo quiosque) no PC ligado ao monitor da montagem.
REM Troque localhost pelo IP do computador onde roda o servidor, se for outro PC.
REM Para sair da tela cheia: Alt+F4

set ENDERECO=http://localhost:3000

timeout /t 15 /nobreak >nul
if exist "C:\Program Files\Google\Chrome\Application\chrome.exe" (
  start "" "C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk --noerrdialogs --disable-session-crashed-bubble --incognito %ENDERECO%
) else (
  start "" msedge --kiosk %ENDERECO% --edge-kiosk-type=fullscreen
)
