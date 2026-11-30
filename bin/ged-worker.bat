@echo off
REM Worker de la GED : lecture du texte (OCR) et analyse IA en arriere-plan,
REM et rappels d'echeance de reponse (une fois par heure, a chaque redemarrage).
REM Relance automatiquement le worker apres chaque arret (limite d'une heure, erreur...).
REM Pour arreter : fermer cette fenetre (ou Ctrl+C puis O).

cd /d "%~dp0.."

:boucle
echo [%date% %time%] Rappels d'echeance...
php bin\console ged:reminders
echo [%date% %time%] Demarrage du worker GED...
php bin\console messenger:consume async --time-limit=3600 --memory-limit=512M -vv
echo [%date% %time%] Worker arrete, redemarrage dans 5 secondes...
timeout /t 5 /nobreak >nul
goto boucle
