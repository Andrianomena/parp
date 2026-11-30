# Worker GED sous Linux

Sous Windows, le worker se lance avec `bin\ged-worker.bat`. Sous Linux, deux possibilités.

## 1. Poste de développement ou de test : le script

```bash
chmod +x bin/ged-worker.sh     # une seule fois
bin/ged-worker.sh              # Ctrl+C pour arrêter
```

Même fonctionnement que le `.bat` : rappels d'échéance, puis worker, relancé toutes les heures.

## 2. Serveur de production : services systemd (recommandé)

Le worker démarre avec le serveur, redémarre seul en cas d'arrêt, et les rappels tournent toutes les heures.

1. Adapter `User=` (utilisateur du serveur web, souvent `www-data`) et `WorkingDirectory=` (dossier du projet)
   dans les 3 fichiers de `docs/deploy/`.
2. Installer et démarrer :

```bash
sudo cp docs/deploy/ged-worker.service docs/deploy/ged-reminders.service docs/deploy/ged-reminders.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now ged-worker.service
sudo systemctl enable --now ged-reminders.timer
```

3. Vérifier :

```bash
systemctl status ged-worker.service          # doit être « active (running) »
systemctl list-timers | grep ged             # prochaine exécution des rappels
journalctl -u ged-worker.service -f          # journal en direct (Ctrl+C pour quitter)
```

4. Après chaque mise à jour du code (déploiement) :

```bash
php bin/console cache:clear --env=prod
sudo systemctl restart ged-worker.service
```

## Outils nécessaires sur le serveur

```bash
sudo apt install tesseract-ocr tesseract-ocr-fra poppler-utils   # OCR et lecture des PDF
curl -fsSL https://ollama.com/install.sh | sh                    # IA locale (crée le service « ollama »)
ollama pull qwen2.5:3b && ollama pull bge-m3
```

Sous Linux, `tesseract`, `pdftotext` et `pdftoppm` sont trouvés automatiquement : il n'est pas nécessaire
de renseigner `GED_TESSERACT_PATH`, `GED_PDFTOTEXT_PATH` ni `GED_PDFTOPPM_PATH` dans `.env.local`.
