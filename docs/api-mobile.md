# API de l’application mobile de scan de badges

L’agent se connecte avec son adresse e-mail **ou** son numéro de pièce d’identité,
son mot de passe et la **zone**
(point de contrôle actif) où il travaille. Tout compte actif peut se connecter.
Les échanges sont en JSON ; les routes protégées exigent l’en-tête
`Authorization: Bearer <token>`.

## Jetons et session

- **Jeton d’accès** (JWT signé RS256, 1 h) : revendications `username` (e-mail),
  `zone` (identifiant du point de contrôle) et `sid` (session).
- **Jeton de rafraîchissement** (64 caractères, opaque) : à usage unique, il est
  remplacé à chaque rafraîchissement. Seule son empreinte SHA-256 est stockée
  (table `mobile_session`).
- **Session** : 12 h au plus (`mobile.session_ttl` dans `config/services.yaml`),
  puis nouvelle connexion. Elle devient inutilisable, jeton d’accès compris, dès
  la déconnexion, la désactivation du compte ou celle de la zone.
- **Connexion** : 5 essais par 15 minutes et par adresse e-mail et IP.

## Routes

| Méthode | Route | Authentification | Rôle |
|---|---|---|---|
| GET | `/api/zones` | publique | zones actives à proposer à la connexion |
| POST | `/api/login` | publique | connexion |
| POST | `/api/token/refresh` | publique | nouveau jeton d’accès |
| GET | `/api/me` | jeton | agent et zone de la session |
| POST | `/api/scans` | jeton | scan d’un badge dans la zone de la session |
| POST | `/api/logout` | jeton | fermeture de la session |

### Connexion

```http
POST /api/login
Content-Type: application/json

{"identifier": "agent@presidency.gov.mg", "password": "…", "zone": 3, "device": "Terminal PP3"}
```

`identifier` accepte l’adresse e-mail ou le numéro de pièce d’identité de
l’employé ; le numéro est normalisé (espaces, tirets et minuscules acceptés :
« 101 011-012 345 »). L’ancien nom de champ `email` reste accepté. Comme sur la
connexion web, le compte doit avoir une adresse e-mail, qui reste son
identifiant interne (revendication `username` du jeton).

Réponse 200 :

```json
{
  "token": "eyJ…", "token_type": "Bearer", "expires_in": 3600,
  "refresh_token": "9f…", "refresh_token_expires_at": "2026-11-22T23:00:00+03:00",
  "agent": {"id": 12, "email": "agent@presidency.gov.mg", "last_name": "…", "first_name": "…"},
  "zone": {"id": 3, "name": "PP3", "location": "Iavoloha", "color": "red", "color_label": "rouge"}
}
```

Erreur 401 : `{"error": "…"}` (champs manquants, zone inconnue ou inactive,
identifiants incorrects, compte désactivé, trop d’essais).

### Rafraîchissement et déconnexion

`POST /api/token/refresh` avec `{"refresh_token": "…"}` renvoie la même structure
que la connexion (nouveaux jetons). Un jeton déjà utilisé, expiré ou révoqué
renvoie 401 `{"code": 401, "message": "…"}` : l’application doit alors proposer
une nouvelle connexion. `POST /api/logout` (avec le jeton d’accès) ferme la session.

### Scan d’un badge

```http
POST /api/scans
Authorization: Bearer eyJ…
Content-Type: application/json

{"badge_code": "B-0042", "fire_detected": false, "fire_details": null}
```

Réponse 201 :

```json
{
  "id": 981, "result": "access_granted", "result_label": "Accès autorisé", "granted": true,
  "holder_type": "visitor",
  "badge": {"code": "B-0042", "number": "0042", "color": "red", "color_label": "rouge",
            "status": "assigned", "status_label": "Attribué"},
  "person": {"last_name": "…", "first_name": "…"},
  "zone": {"id": 3, "name": "PP3", "location": "Iavoloha", "color": "red", "color_label": "rouge"},
  "fire_detected": false, "scanned_at": "2026-11-22T09:15:02+03:00"
}
```

`holder_type` vaut `employee` (code d’un employé), `visitor` (badge visiteur)
ou `null` (code inconnu). `badge` donne le code, le numéro (`number`, chaîne :
numéro de série du badge pour un employé, numéro physique pour un badge
visiteur ; `null` s’il n’est pas renseigné), la couleur et le statut du badge.
Il vaut `null` si le code est inconnu.

`person` (employé ou titulaire du badge visiteur) donne l’identité à comparer
avec la personne présente : nom, prénom, genre, date et lieu de naissance, pièce
d’identité (type, numéro, date et lieu de délivrance, expiration) et photo
(`data:image/…;base64,…`, `null` si aucune). Pour un employé, `employee` donne sa
situation ; il vaut `null` pour un visiteur :

```json
"person": {
  "last_name": "RAKOTO", "first_name": "Hanta", "gender": "female", "gender_label": "Féminin",
  "birth_date": "1985-04-12", "birth_place": "Antsirabe",
  "identity_document": {"type": "national_id", "type_label": "…", "number": "101011012345",
    "issue_date": "2010-06-01", "issue_place": "Antananarivo", "expiry_date": null},
  "photo": "data:image/jpeg;base64,…"
},
"employee": {
  "id": 57, "code": "EMP-0057", "serial_number": 1204, "position": "Chef de service",
  "department": {"id": 4, "name": "Direction …", "abbreviation": "D…"},
  "supervisor": "RABE Jean", "status": "active", "status_label": "Actif",
  "badge_status": "assigned", "badge_status_label": "Attribué"
}
```

Règles appliquées, dans l’ordre. Les couleurs sont hiérarchisées
**rouge > bleu > vert** : un badge ouvre les zones de sa couleur et des couleurs
inférieures.

1. Le code est d’abord cherché parmi les **employés** :

| Résultat | Condition |
|---|---|
| `former_employee` | l’employé ne travaille plus à la Présidence (compte inactif ou suspendu) |
| `lost_badge` | badge de l’employé déclaré perdu |
| `access_denied` | badge de l’employé inactif, en maintenance ou hors service |
| `access_denied` | couleur du badge insuffisante pour la zone |
| `access_granted` | couleur du badge suffisante pour la zone |

2. S’il n’appartient à aucun employé, il est cherché parmi les **badges** :

| Résultat | Condition |
|---|---|
| `unknown_badge` | aucun badge ne porte ce code |
| `lost_badge` | badge déclaré perdu |
| `access_denied` | badge inactif, en maintenance ou hors service |
| `badge_not_assigned` | badge attribué à personne actuellement |
| `access_denied` | attribué, mais couleur insuffisante pour la zone |
| `access_granted` | attribué, et couleur suffisante pour la zone |

Chaque scan est enregistré comme événement d’accès (agent, zone, badge, personne,
résultat, incendie signalé) et apparaît dans Accès et sécurité. Un incendie
signalé (`fire_detected: true`) rend un rapport obligatoire. Code vide : 422.

## Installation

- Clés de signature : `php bin/console lexik:jwt:generate-keypair` (fichiers
  `config/jwt/*.pem`, non versionnés). Sous Windows, si la commande échoue sur
  OpenSSL, définir `OPENSSL_CONF` vers le `openssl.cnf` livré avec PHP
  (`…/bin/php/php8.4.15/extras/ssl/openssl.cnf`).
- En production : clés propres au serveur et `JWT_PASSPHRASE` dans `.env.local`
  ou le coffre (`php bin/console secrets:set JWT_PASSPHRASE`), pas la valeur de `.env`.
- Migration additive `Version20261122140114` (table `mobile_session`).
