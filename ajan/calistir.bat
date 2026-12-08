@echo off
REM Gorev Zamanlayici bu dosyayi 5 dakikada bir calistirir.
cd /d "%~dp0"
php\php.exe ajan.php %*
