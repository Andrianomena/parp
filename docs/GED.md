# Module GED — Gestion électronique des documents

Module Symfony de gestion des documents de la Présidence : enregistrement, circuit de validation
entre les entités, versions, annexes, lecture du texte (OCR) et assistant IA **entièrement local**
(aucun document n'est envoyé sur Internet).

Accès : `/ged/` (utilisateurs connectés).

---

## 1. Fonctionnalités

| Domaine | Ce que fait le module |
|---|---|
| Documents | Enregistrement avec numéro automatique `GED-AAAA-NNNNN`, référence, date du document (proposée par l'IA), type, entité, destination (signature / avis / exécution), objet, mots-clés, emplacement physique. Fichiers PDF, images, Word, Excel, OpenDocument, texte — 20 Mo max. |
| Consultation | Liste, recherche (titre, numéro, objet, mots-clés, **contenu du fichier**), filtres, fiche avec aperçu PDF/image, export Excel, fiche imprimable / PDF. |
| Circuit de validation | Étapes successives par entité. À la soumission, l'expéditeur peut fixer une **date de réponse souhaitée** : l'entité de l'étape en cours est prévenue 3 jours avant, la veille et le jour même, puis l'entité et l'expéditeur en cas de retard (badge d'échéance dans les listes). Un membre de l'entité de l'étape en cours valide ou rejette (motif obligatoire). Rejet → remise en brouillon → resoumission. Validé → archivage. |
| Documents similaires | Sur la fiche : documents au contenu proche, avec signalement des **doublons probables** (≥ 95 %). |
| Versions et annexes | Remplacer un fichier conserve l'ancien (téléchargement, restauration). Plusieurs annexes par document. |
| Historique | Journal de toutes les actions par document et page globale, y compris les **téléchargements**. Un document soumis au circuit ne peut plus être supprimé. |
| Rapports et synthèses | Page `/ged/reports` : par **semaine, mois ou année**, documents enregistrés (avec comparaison à la période précédente), validés, rejetés, en attente, archivés, évolution du volume, types, entités émettrices, flux entre entités, thèmes fréquents, stockage, et **synthèse textuelle rédigée par l'IA**. Période choisie à l'écran (listes mois / année, date pour la semaine, flèches précédent / suivant) ; chiffres et barres cliquables vers la liste des documents correspondants. Imprimable en PDF. |
| Notifications | Cloche : document à traiter par mon entité, validation, rejet, commentaire, fin d'analyse IA. |
| Recherche intelligente | Mots (titre, numéro, référence, mots-clés, objet, texte OCR — mots partiels et accents tolérés ; mots de 3 lettres comme « TIC » : mot entier) **et** sens (embeddings), classement combiné, **extrait du texte avec les mots surlignés**, « Vouliez-vous dire… » pour les fautes de frappe, et suggestions de l'IA quand rien ne correspond exactement. |
| Texte lisible | Lecture du texte (pdftotext, ou OCR Tesseract à 300 dpi si la couche texte du PDF est illisible), nettoyage, **note de lisibilité**, et **correction par l'IA** des scans mal lus (automatique ou bouton « Corriger le texte avec l'IA »). Le texte brut est conservé ; le texte corrigé sert à l'affichage, à la recherche et à l'IA. |
| IA (Ollama, local) | Résumé, suggestion de titre / date du document / type / entité / destination / mots-clés avec score de confiance (appliqués seulement après validation humaine), questions sur un document, recherche intelligente par le sens. |
| Droits de consultation | Chacun voit les documents de son entité, ceux qu'il a créés et ceux dont le circuit passe par son entité. Les administrateurs voient tout. |

---

## 2. Installation (après le merge de la branche `GED`)

```powershell
composer install
php bin/console doctrine:migrations:migrate
php bin/console cache:clear
```

La migration `Version20261023160000` ajoute la date de réponse souhaitée et le suivi des rappels.
La migration `Version20261023140000` ajoute la date du document (`document.document_date`) et la date proposée par l'IA.
La migration `Version20261022093000` ajoute à `document` les colonnes du texte corrigé par l'IA.
La migration `Version20261020094926` crée uniquement les 7 tables de la GED
(`document`, `document_step`, `validation_log`, `document_version`, `document_attachment`,
`document_ai_insight`, `ged_notification`). Elle s'exécute après `Version20261020075028`.

**Entités de la Présidence** (27 entités, table `department`) :

```powershell
C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 erpprmsf -e "source departements_presidence.sql"
```

**Premier administrateur :**

```powershell
php bin/console ged:create-user admin@presidence.mg MotDePasse DSI --last-name=NOM --first-name=Prénom --admin
```

**Réglages :** copier le contenu de `ged.env.example` à la fin de `.env.local`, adapter les chemins,
puis `php bin/console cache:clear`.

**Vérification :** `/ged/settings/status` (menu GED → Administration). Toutes les lignes doivent être vertes.

---

## 3. Outils à installer sur le serveur

| Outil | Rôle | Installation (Windows) |
|---|---|---|
| Poppler | Texte des PDF numériques, conversion des PDF scannés en images | Zip « poppler-windows » (GitHub) décompressé dans `C:\poppler` |
| Tesseract | OCR des scans et photos | Installateur UB Mannheim, cocher **French** ; sinon copier `fra.traineddata` dans `tessdata` |
| Ollama | Moteur d'IA local | ollama.com, puis `ollama pull qwen2.5:3b` et `ollama pull bge-m3` |
| Extensions PHP | `curl` (IA), `zip` (Word/ODT, export Excel) | `php.ini` : `extension=curl`, `extension=zip` |

**Modèles conseillés :** `qwen2.5:3b` (bon en français, fonctionne sur processeur) ;
`qwen2.5:7b` si une carte graphique compatible est disponible. `bge-m3` pour la recherche intelligente.

---

## 4. Réglages (`.env.local`)

| Variable | Défaut | Rôle |
|---|---|---|
| `GED_RESTRICT_READ` | `1` | Consultation limitée par entité / auteur / circuit (`0` = tout le monde voit tout) |
| `GED_AI_ENABLED` | `1` | Active les fonctions IA |
| `GED_AI_ASYNC` | `1` | OCR et IA en arrière-plan (nécessite le worker, §5) ; `0` = la page attend la fin |
| `GED_AI_AUTO` | `1` | Analyse IA lancée automatiquement à chaque nouveau document / nouvelle version |
| `GED_AI_CORRECT` | `1` | Correction automatique par l'IA du texte des scans mal lus (lisibilité < 80 %), dans le worker, avant l'analyse |
| `GED_OLLAMA_URL` | `http://127.0.0.1:11434` | Adresse d'Ollama |
| `GED_AI_MODEL` | `qwen2.5:7b` | Modèle de texte (mettre `qwen2.5:3b` sur un PC sans carte graphique) |
| `GED_EMBED_MODEL` | `bge-m3` | Modèle de la recherche intelligente |
| `GED_AI_NUM_CTX` | `4096` | Taille du contexte ; `2048` si le modèle manque de mémoire |
| `GED_AI_TIMEOUT` | `300` | Délai maximum d'une réponse IA (secondes) |
| `GED_PDFTOTEXT_PATH`, `GED_PDFTOPPM_PATH`, `GED_TESSERACT_PATH` | nom du programme | Chemins complets si les outils ne sont pas dans le PATH |
| `GED_OCR_LANG` | `fra` | Langue(s) de l'OCR, ex. `fra+eng` |
| `GED_OCR_MAX_PAGES` | `15` | Pages maximum lues par OCR dans un PDF scanné |

---

## 5. Worker (traitement en arrière-plan)

Avec `GED_AI_ASYNC=1`, la lecture du texte et l'analyse IA passent par Symfony Messenger
(transport `async`, table `messenger_messages`). Le message `App\Message\Ged\AnalyzeDocumentMessage`
se route lui-même vers `async` : **`messenger.yaml` n'est pas modifié**.

Lancer le worker (fenêtre à laisser ouverte) :

```powershell
php bin/console messenger:consume async -vv --time-limit=3600
```

Ou, pour qu'il redémarre tout seul : `bin\ged-worker.bat` (il envoie aussi les rappels d'échéance à chaque redémarrage, soit toutes les heures).
Pour le lancer au démarrage de Windows : Planificateur de tâches → Créer une tâche →
Déclencheur « Au démarrage » → Action : `C:\xampp\htdocs\dashboard\parp.presidency.gov\bin\ged-worker.bat`.

**Après toute modification du code : arrêter et relancer le worker**, sinon il garde l'ancienne version.
Sans worker, les documents restent « Traitement en cours » ; la page d'état indique la taille de la file.

---

## 6. Commandes

| Commande | Rôle |
|---|---|
| `php bin/console ged:create-user EMAIL MDP SIGLE [--admin] [--last-name=] [--first-name=]` | Créer un compte employé rattaché à une entité |
| `php bin/console ged:process` | Lire le texte et analyser les documents qui ne l'ont pas encore été |
| `php bin/console ged:process --id=12 --force` | Retraiter un document précis |
| `php bin/console ged:reminders` | Envoie les rappels d'échéance (lancé automatiquement par `bin\ged-worker.bat` toutes les heures) |
| `php bin/console ged:process --text-only` | Seulement l'extraction du texte (sans IA) |
| `php bin/console ged:process --reextract --correct --limit=1000` | Relire le texte de tous les documents, puis corriger par l'IA ceux qui restent mal lus (long : environ 1 min par page) |
| `php bin/console ged:process --correct --limit=1000` | Seulement la correction IA des textes mal lus pas encore corrigés |
| `php bin/console ged:process --reextract --limit=1000` | Relire le texte de **tous** les documents (OCR si la couche texte du PDF est illisible) et recalculer l'index de recherche, sans refaire l'analyse IA |

---

## 7. Règles de droits

| Action | Qui |
|---|---|
| Consulter un document | Auteur, membres de l'entité du document, membres d'une entité du circuit, administrateurs (tout le monde si `GED_RESTRICT_READ=0`) |
| Modifier, gérer le circuit, soumettre | Auteur ou administrateur, document au statut **Brouillon** |
| Valider / rejeter | Membres de l'entité de l'étape **en cours**, ou administrateur |
| Remettre en brouillon | Auteur ou administrateur, document **Rejeté** |
| Archiver | Auteur ou administrateur, document **Validé** |
| Supprimer | Auteur ou administrateur, uniquement un brouillon **jamais soumis** au circuit (l'historique des documents soumis est conservé définitivement) |
| Appliquer les suggestions IA | Comme « Modifier » |

Un accès refusé affiche une page « Accès refusé » dans la GED (ou un message après une action).

---

## 8. Dépannage

| Symptôme | Cause / solution |
|---|---|
| IA : « llama-server process has terminated … 0xe06d7363 » | Pilote graphique incompatible (`ggml_vulkan: device lost` dans `%LOCALAPPDATA%\Ollama\server.log`). Forcer le processeur : variables utilisateur `OLLAMA_LLM_LIBRARY=cpu`, `OLLAMA_VULKAN=0`, puis relancer Ollama. Utiliser `qwen2.5:3b`. |
| IA : « Ollama est injoignable » | Ollama non lancé (menu Démarrer → Ollama). |
| IA : « Modèle IA non installé » | `ollama pull <modèle>` |
| « Traitement en cours » qui ne finit pas | Worker non lancé (§5). |
| « Langue non installée » (page d'état) | Ajouter `fra.traineddata` dans le dossier `tessdata` de Tesseract. |
| Texte non extrait d'un PDF | PDF scanné sans Tesseract, ou chemins `GED_*_PATH` incorrects. |
| Extraits pleins de caractères bizarres (« t6lticonrnunic&lirls ») | Couche texte de mauvaise qualité ajoutée par le scanner. L'extraction la détecte et refait l'OCR (300 dpi) ; pour les documents déjà enregistrés : `php bin/console ged:process --reextract --limit=1000`. Un extrait illisible n'est jamais affiché. Pour un scan très flou : renumériser à 300 dpi. |
| « metadata storage is not up to date » (migrations) | `serverVersion` de `DATABASE_URL` incorrect. Pour XAMPP : `serverVersion=10.4.32-MariaDB`, à placer dans `.env.dev.local`. |
| Erreur PHP « Namespace declaration … line 3 » après une modification sous PowerShell | Fichier enregistré avec BOM. Réécrire sans BOM : `[IO.File]::WriteAllText($p, $t, (New-Object System.Text.UTF8Encoding $false))`. |

---

## 9. Organisation du code

```
src/Controller/Ged/        GedController (tableau de bord, listes, notifications, état),
                           DocumentController (CRUD, circuit, export), DocumentFileController
                           (versions, annexes), AiController (texte, analyse, questions)
src/Service/Ged/           DocumentWorkflow (règles et droits), DocumentQuery (requêtes, filtres,
                           visibilité), DocumentFiles / DocumentFileStorage (fichiers, versions,
                           annexes), TextExtractor (Poppler / Tesseract), TextQuality (nettoyage et
                           lisibilité du texte), OllamaClient, DocumentAi,
                           DocumentAiQueue (arrière-plan), GedNotifier, XlsxWriter, GedConfig
src/Message|MessageHandler/Ged/   Traitement en arrière-plan (Messenger)
src/EventListener/         Contrôle d'accès aux documents, page « Accès refusé »
src/Entity/                Document, DocumentStep, ValidationLog, DocumentVersion,
                           DocumentAttachment, DocumentAiInsight, GedNotification
src/Command/               ged:create-user, ged:process
templates/ged/             Pages du module ; templates/home/ : « Mes documents », « Documents à signer »
var/uploads/ged/AAAA/MM/   Fichiers (hors du dossier public, servis par le contrôleur)
```

Sauvegarde : la base **et** le dossier `var/uploads/ged`.
