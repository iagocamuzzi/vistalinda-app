@echo off
title Painel da Otica - Servidor
cd /d "%~dp0"
echo Iniciando o servidor do painel... (nao feche esta janela)
:loop
node server.js
echo O servidor parou. Reiniciando em 10 segundos...
timeout /t 10 /nobreak >nul
goto loop
