#!/usr/bin/env bash
# Worker de la GED (version Linux de bin/ged-worker.bat) :
#  - lecture du texte (OCR) et analyse IA en arrière-plan (messenger:consume async) ;
#  - rappels d'échéance de réponse (ged:reminders), une fois par heure, à chaque redémarrage.
# Relance automatiquement le worker après chaque arrêt (limite d'une heure, erreur...).
#
# Utilisation (poste de développement / test) :   bin/ged-worker.sh
# Pour arrêter : Ctrl+C.
# En production, préférer le service systemd : voir docs/deploy/README-worker-linux.md

cd "$(dirname "$0")/.." || exit 1
PHP_BIN="${PHP_BIN:-php}"

trap 'echo; echo "[$(date "+%d/%m/%Y %H:%M:%S")] Arrêt du worker GED."; exit 0' INT TERM

while true; do
    echo "[$(date "+%d/%m/%Y %H:%M:%S")] Rappels d'échéance..."
    "$PHP_BIN" bin/console ged:reminders

    echo "[$(date "+%d/%m/%Y %H:%M:%S")] Démarrage du worker GED..."
    "$PHP_BIN" bin/console messenger:consume async --time-limit=3600 --memory-limit=512M -vv

    echo "[$(date "+%d/%m/%Y %H:%M:%S")] Worker arrêté, redémarrage dans 5 secondes..."
    sleep 5
done
