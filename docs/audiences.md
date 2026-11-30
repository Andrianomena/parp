# Demandes d’audience en ligne

Le formulaire public `/demande-d-audience` enregistre une demande au statut `draft`,
avec une référence. Cette référence ne constitue ni une confirmation de rendez-vous
ni un code de suivi. Le formulaire en quatre étapes utilise Symfony UX Live Components.
Le demandeur saisit lui-même son nom, son prénom, son numéro de CIN ou de passeport
et, s'il en a, son e-mail et son téléphone. L'e-mail et le téléphone restent facultatifs.
Le formulaire ne recherche pas une fiche existante et ne réaffiche aucune information
de l'annuaire : connaître un numéro de pièce ne donne accès à aucune personne.
Une organisation est indiquée par son nom, sans liste des organisations déjà connues.
Le destinataire est un département ou un VIP ; seuls les VIP dotés d'un nom sont proposés.

La demande conserve ces informations. Elle ne crée ni `Person` ni `Organization`.
À l'acceptation ou au report, la personne est créée si le numéro de pièce est inconnu,
ou rattachée sans modification si le nom correspond à une fiche existante. Un numéro
déjà associé à un autre nom bloque la décision, sans rien révéler au public au moment
du dépôt. Une adresse e-mail déjà utilisée par une autre personne n'empêche pas
l'enregistrement : elle reste sur la demande et n'est pas recopiée sur la nouvelle fiche.
L'organisation déclarée est rattachée si son nom existe déjà, sinon elle est créée
avec le type `other`. Le refus et l'annulation ne créent aucune fiche.

Ces fiches sont réutilisées par les demandes suivantes et par l'accueil. Une fois la
demande acceptée ou reportée, l'accueil les vérifie depuis « Audiences programmées »
(icône fiche) ou la page de la visite (`/reception-service/audiences/{id}/directory`).
La page compare la fiche `Person` aux informations déclarées. Avec le droit
`ROLE_RECEPTION_SERVICE_EDIT`, l'agent complète les champs encore vides, préremplis avec
la déclaration et corrigés d'après la pièce présentée ; un champ déjà renseigné n'est
jamais proposé ni écrasé. Une adresse e-mail déjà utilisée par une autre personne est
refusée ; un téléphone déjà utilisé n'est pas enregistré et un avertissement s'affiche.
Pour une personne morale, l'agent saisit ou corrige le type et les coordonnées de la
fiche `Organization` (raison sociale, numéros d'enregistrement et fiscal, e-mail,
téléphone, adresse) ; le nom, qui rattache les demandes suivantes, n'y est pas modifiable.
Le droit `ROLE_RECEPTION_SERVICE_VIEW` seul permet la consultation.

Configurer un `MAILER_DSN` fonctionnel et, si nécessaire, `AUDIENCE_MAIL_SENDER`
(par défaut `noreply@presidency.gov.mg`). L'e-mail sert à prévenir les décisionnaires
et, après décision, le demandeur s'il a fourni une adresse. Il ne sert plus à
retrouver une fiche. L'envoi utilise le transport Mailer directement et de manière
synchrone, sans worker Messenger. Les erreurs d'envoi sont journalisées.

Les pièces facultatives (PDF, JPEG, PNG) sont limitées à cinq fichiers de
5 000 000 octets chacun. Elles sont stockées hors de `public/`, dans
`var/uploads/audience`, avec des noms aléatoires. Aucun téléchargement ni écran
de consultation n’est fourni pour le moment. Le compte exécutant PHP doit pouvoir
écrire dans ce répertoire ; les sauvegardes doivent inclure ce répertoire.

Avant le déploiement, sauvegarder la base puis appliquer les migrations Doctrine,
notamment `Version20261113141000`, `Version20261118122407` et `Version20261118124238`.
Ces deux dernières, additives, conservent la date et le lieu de délivrance de la pièce,
puis le sexe, la date et le lieu de naissance, désormais obligatoires dans le formulaire
public ; les demandes existantes restent sans ces valeurs. À l'acceptation, ils sont
recopiés sur la fiche créée pour un nouveau demandeur, jamais sur une fiche existante. Renseigner les noms
des VIP dans la base avant de les proposer dans le formulaire. Configurer le serveur
PHP qui reçoit les requêtes : `upload_max_filesize` au moins `5M`,
`post_max_size` au moins `26M` et `max_file_uploads` au moins `5`. Vérifier
également les limites de taille des requêtes du serveur web ou du proxy.
Ces paramètres concernent le PHP utilisé par le serveur web, pas uniquement le CLI.
Les fichiers sélectionnés restent côté navigateur pendant les rendus Live et ne sont
envoyés qu'au dépôt final. Après une erreur de validation du dépôt, le navigateur
impose de les sélectionner à nouveau.

La configuration des VIP et de leur décisionnaire se fait dans Accès et
sécurité (`/gas/vips`), avec les droits GAS de consultation, de création et
de modification. Le service d'accueil consulte cette liste
(`/reception-service/vips`) sans la modifier. Elle nécessite la migration additive
`Version20261110003000` : les VIP existants conservent leurs données et n'ont pas
de décisionnaire tant qu'ils ne sont pas configurés. La liste propose les employés
actifs ayant une adresse e-mail et un mot de passe.

Chaque VIP est actif ou désactivé (migration additive `Version20261119155343` : les VIP
existants restent actifs). Seuls les VIP actifs et nommés sont proposés dans les
demandes d'audience, en ligne comme à l'accueil ; un VIP désactivé entre le choix et
le dépôt est refusé avec un message invitant à en choisir un autre. Les demandes déjà
adressées à un VIP désactivé restent traitées par son décisionnaire. Dans
`/gas/vips`, la liste se filtre par statut (tous, actifs, désactivés) ; le droit de
modification permet d'activer ou de désactiver un VIP depuis la liste ou son
formulaire. Le droit de suppression permet de supprimer un VIP qui n'a reçu aucune
demande ; un VIP déjà sollicité ne peut qu'être désactivé. Deux VIP ne peuvent pas
porter le même nom.

La migration `Version20261110004000` ajoute le suivi des notifications. À chaque
demande, qu'elle soit déposée en ligne ou saisie à l'accueil, le responsable et le
secrétaire du département, ou le décisionnaire du VIP, reçoivent une notification
dans l'application et un e-mail. Chaque destinataire doit disposer d'un compte actif,
d'un mot de passe et d'une adresse e-mail valide. Pour un département, celui des deux
qui remplit ces conditions est notifié même si l'autre manque ; l'absence est
journalisée. Un même employé occupant les deux fonctions ne reçoit qu'une notification.
Une demande ne s'adresse qu'à un VIP ou à un département, à l'accueil comme en ligne.

L'e-mail résume la demande (demandeur, organisation, objet, destinataire, date
souhaitée) et contient le lien direct vers la notification. Dans l'application, la
cloche de l'en-tête affiche le nombre de notifications non lues ; la migration
`Version20261119084357` ajoute leur date de lecture, enregistrée à la première
ouverture. La liste `/my-audience-notifications` distingue les demandes « À traiter »
(sans décision) de toutes les autres ; depuis la notification, le décisionnaire
accepte, reporte, refuse ou annule la demande.

Si aucun décisionnaire n'est joignable, la demande reste enregistrée et l'accueil
en est averti lors de la saisie. Les e-mails déjà
transmis ne sont pas renvoyés. En cas d'échec SMTP ou de transport `null://`,
les notifications internes restent disponibles pour les destinataires déjà créés.
Aucun traitement automatique en arrière-plan n'est prévu. Le transport direct
confirme la transmission au serveur de messagerie, pas la réception finale.
Après changement de destinataire, les anciennes notifications ne sont plus
consultables par les personnes qui ne sont plus désignées.

Les demandes historiques ne sont pas notifiées automatiquement.

La migration additive `Version20261110005000` ajoute l'historique des décisions et
de leur notification au demandeur. Le responsable ou le secrétaire du département,
ou le décisionnaire du VIP, peut décider depuis sa notification. La réception ne
prend pas de décision. Une acceptation ou un report exige une date et heure futures
et crée ou met à jour une visite ; un report ou une annulation reste possible après
acceptation ou report. Un refus ou une annulation est définitif dans ce circuit.
Une visite déjà commencée ou terminée ne peut pas être modifiée depuis la demande.
Les décisions concurrentes sont vérifiées avant enregistrement.

Chaque décision est conservée avec son auteur, sa date et son éventuel motif.
Un e-mail est envoyé au demandeur s'il a fourni une adresse. Le service d'accueil
ne consulte pas les demandes et ne réessaie pas les envois.

Le service d'accueil propose des consultations paginées des audiences programmées,
un agenda des audiences par date, l'historique des visites, les badges, les points
d'accès et les contrôles de sécurité. Les référentiels et contrôles restent gérés
par la sécurité. Les contrôles ne précisent pas le sens d'entrée ou de sortie et
ne constituent pas un registre des présences.

La migration additive `Version20261110011000` ajoute un registre des participants
individuels. Avec les droits d'accueil appropriés, un agent employé peut créer une
visite spontanée en indiquant son objet, un employé hôte actif et le nom, prénom et
numéro de CIN ou de passeport du premier visiteur. Il peut ensuite ajouter des
participants individuellement, y compris sur une visite liée à une audience. Une
personne ne peut être ajoutée deux fois à la même visite. Le rapprochement utilise
le numéro de pièce et le nom sans modifier les fiches existantes ; le prénom saisi
est conservé sur la participation. Une discordance de nom ou de type de pièce doit
être corrigée avant de poursuivre.

L'acceptation ou le report d'une demande inscrit le demandeur comme participant de
la visite programmée. La réception ajoute ensuite les autres participants. Elle
attribue un badge disponible à l'arrivée et enregistre sa restitution, ou sa perte,
au départ. Les visites historiques sans participant restent à compléter manuellement.
La saisie d'une visite ou d'un participant n'enregistre pas son arrivée et ne
constitue pas une autorisation d'accès physique.

La migration additive `Version20261110012000` permet aux employés disposant du droit
`ROLE_RECEPTION_SERVICE_EDIT` d'enregistrer l'arrivée administrative individuelle
avec un badge disponible, puis son départ avec restitution ou déclaration de perte
motivée. Un badge perdu reste indisponible ; sa remise en service après récupération
et vérification relève de la sécurité. Les dates, l'agent de remise et l'agent de
départ sont conservés.
Les attributions et changements de statut sont transactionnels et les badges
attribués ne peuvent pas être rendus disponibles par une modification concurrente
du référentiel. Les routes de gestion des badges et points d'accès exigent désormais
les droits GAS de consultation et, selon l'action, de création, modification ou
suppression ; les droits d'accueil seuls ne donnent accès qu'aux pages de consultation
de l'accueil. La visite se clôt au départ de la dernière personne présente, même
si des participants enregistrés ne se sont pas présentés ; leurs arrivées ne peuvent
alors plus être enregistrées sur cette visite. Les visites déjà commencées avec
des données historiques sans participant associé nécessitent une vérification
administrative et ne sont pas automatiquement converties. Les présences
administratives ne constituent pas des autorisations ou des scans d'accès physique.

Pour tester les limites exactes depuis le CLI avec la base de test configurée :
`php -d upload_max_filesize=5M -d post_max_size=26M vendor/bin/phpunit tests/Controller/PublicAudienceTest.php`.
