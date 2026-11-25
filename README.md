# MedLink — Portail web sécurisé

> **Connexion Médicale, Simplifiée et Sécurisée**

MedLink est le portail de prise de rendez-vous et d'accès sécurisé aux résultats médicaux du réseau de cliniques MedLink (Tunis, Sousse, Sfax). Il est réalisé dans le cadre du module _Labs — Cyber Security and Coding_ (ESPRIM, 5CC1).

⚠️ **Projet pédagogique : toutes les données sont fictives.** N'y saisissez jamais de données réelles de patients.

|                     |                                                               |
| ------------------- | ------------------------------------------------------------- |
| Preuves de sécurité | `docs/rapport/preuves-securite.md` et `docs/rapport/preuves/` |
| Captures d'écran    | `docs/rapport/captures/`                                      |

## Pile technique

Laravel 13 (PHP 8.4) · Inertia 3 + React 19 + TypeScript · Tailwind 4 / shadcn/ui · Fortify (2FA TOTP) · spatie/laravel-permission · PostgreSQL 18 · Pest · PHPStan (Larastan, niveau 7) · Docker.

## Prérequis

- **Docker Desktop**, avec l'intégration WSL activée pour Ubuntu (_Settings → Resources → WSL integration_).
- **Windows : travailler dans WSL (Ubuntu).** Le projet doit se trouver dans le système de fichiers Linux (`~/medlink`) : sur le disque Windows, Docker est beaucoup trop lent.
- Pour éditer le code : VS Code avec l'extension **WSL**, puis _Open Folder_ → `~/medlink`. Le projet est aussi visible dans l'Explorateur : `\\wsl.localhost\Ubuntu\home\<utilisateur>\medlink`.

## Installation

Toutes les commandes se lancent dans un terminal **Ubuntu**, à la racine du projet.

```bash
cp .env.example .env
docker compose build app                                  # image PHP 8.4 + Node 22 (≈ 4 min, une seule fois)
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app npm install
docker compose run --rm --no-deps app php artisan key:generate
docker compose up -d                                      # repartiteur, app, app2, queue, scheduler, pgsql, mailpit, clamav, minio
docker compose exec app php artisan migrate --seed
docker compose exec app npm run build
```

| Service                     | Adresse                                                                                           |
| --------------------------- | ------------------------------------------------------------------------------------------------- |
| Application                 | http://localhost:8088                                                                             |
| Emails capturés (Mailpit)   | http://localhost:8025                                                                             |
| PostgreSQL (depuis l'hôte)  | `localhost:54320` (utilisateur `sail`, mot de passe `password`)                                   |
| Console MinIO (sauvegardes) | http://localhost:9001 (compte des fichiers `~/.medlink/minio-root-user` et `minio-root-password`) |

Deux serveurs applicatifs, `app` et `app2`, tournent derrière le service `repartiteur`, un nginx qui tient le port 8088 et distribue les requêtes entre eux. Aucun des deux ne garde d'état en mémoire, sessions, cache et file d'attente vivant dans PostgreSQL : ils sont interchangeables, et la panne de l'un n'interrompt pas le service. Pour le vérifier, naviguez dans l'application pendant que vous coupez un serveur, puis remettez-le :

```bash
docker compose kill -s SIGKILL app2          # panne brutale ; la navigation continue
docker compose logs repartiteur --tail 20 | grep servi_par   # qui a répondu
docker compose start app2                    # retour dans la rotation
```

Le répartiteur rejoue sur le serveur restant toute requête perdue, sauf les écritures (`POST`, `PATCH`), qu'il ne rejoue jamais : réserver deux fois le même créneau serait pire qu'une erreur affichée. Les services `queue` et `scheduler` restent en un seul exemplaire, deux planificateurs enverraient chaque rappel en double.

Le service `scheduler` exécute les tâches planifiées : la commande `rendez-vous:rappels` envoie toutes les 15 minutes les rappels des rendez-vous qui commencent dans les 24 h.

Le service `clamav` analyse les documents médicaux avant leur stockage. Il n'expose aucun port : seule l'application le joint, sur le réseau interne de Docker. Il occupe environ 1 Go de mémoire, et son premier démarrage télécharge les signatures, ce qui prend quelques minutes ; tant qu'il n'est pas prêt, les dépôts de documents sont refusés (« L’analyse antivirus est indisponible »). Les tests du vrai service se lancent à part : `docker compose exec app php artisan test --group=clamav`.

Les fichiers des documents sont chiffrés sur le disque (AES-256-GCM) avec une clé qui leur est propre, `MEDLINK_FILES_KEY`, distincte de `APP_KEY` : l'application refuse de démarrer le coffre sans elle, ou si elle est égale à `APP_KEY`. Pour la créer :

```bash
echo "MEDLINK_FILES_KEY=base64:$(openssl rand -base64 32)" >> .env
```

Rotation de cette clé :

1. générer une nouvelle clé comme ci-dessus ;
2. placer l'ancienne valeur dans `MEDLINK_FILES_PREVIOUS_KEYS` (plusieurs clés séparées par des virgules) et la nouvelle dans `MEDLINK_FILES_KEY` ;
3. redémarrer `app` et `queue` (`docker compose restart app queue`) : les fichiers restent lisibles grâce à l'ancienne clé ;
4. lancer `docker compose exec app php artisan documents:rechiffrer`, qui réécrit chaque fichier avec la nouvelle clé et vérifie son empreinte ;
5. si la commande se termine sans erreur, retirer l'ancienne clé de `MEDLINK_FILES_PREVIOUS_KEYS` et redémarrer à nouveau. Si elle signale des documents altérés, garder l'ancienne clé et examiner ces fichiers.

Rechargement à chaud pendant le développement : `docker compose up -d node` (serveur Vite sur le port 5173), puis `docker compose stop node` pour revenir aux assets compilés.

## Comptes de démonstration

Tous les comptes de démonstration, sauf `nouveau.personnel`, utilisent le mot de passe **`Demo-MedLink-2026!`**.

Les comptes déjà enrôlés en double authentification partagent le secret TOTP **`JBSWY3DPEHPK3PXP`**. Ajoutez-le à Google Authenticator, Microsoft Authenticator ou FreeOTP pour obtenir les codes.

| Rôle                    | Email                                | Particularité                                                                                                |
| ----------------------- | ------------------------------------ | ------------------------------------------------------------------------------------------------------------ |
| Administrateur (DSI)    | `dsi@demo.medlink.tn`                | MFA enrôlée                                                                                                  |
| Personnel administratif | `admin.sousse@demo.medlink.tn`       | MFA enrôlée                                                                                                  |
| Personnel administratif | `admin.sfax@demo.medlink.tn`         | MFA enrôlée                                                                                                  |
| Personnel administratif | `admin.temporaire@demo.medlink.tn`   | Mot de passe temporaire : changement imposé à la connexion                                                   |
| Praticien               | `dr.benali@demo.medlink.tn`          | MFA enrôlée                                                                                                  |
| Praticien               | `dr.haddad@demo.medlink.tn`          | MFA enrôlée                                                                                                  |
| Praticien               | `praticien.sans-mfa@demo.medlink.tn` | Enrôlement MFA imposé à la première connexion                                                                |
| Patient                 | `patient@demo.medlink.tn`            | Dossier `ML-000100`, MFA facultative                                                                         |
| Personnel sans rôle     | `nouveau.personnel@demo.medlink.tn`  | Sans mot de passe connu : l'administratif en émet un temporaire (menu Comptes), puis le DSI attribue le rôle |

### Activer un compte patient

Les dossiers `ML-000101` à `ML-000105` ne sont rattachés à aucun compte. Le code d'activation est normalement remis à l'accueil de la clinique ; en développement, on l'obtient avec cette commande :

```bash
docker compose exec app php artisan medlink:activation-code ML-000102
```

Saisissez ensuite le numéro de dossier, la date de naissance et le code sur http://localhost:8088/activation. Les dates de naissance figurent dans `database/seeders/PatientRecordSeeder.php`.

## Référentiel et agenda

- **Personnel administratif** (`admin.sousse@demo.medlink.tn`) : menu **Référentiel** pour les cliniques, leurs fermetures, les temps de trajet, les spécialités (durée de consultation) et les fiches des praticiens ; menu **Agendas** pour consulter l'agenda de chaque praticien.
- **Praticien** (`dr.benali@demo.medlink.tn`, qui exerce à Tunis, Sousse et Sfax) : menu **Agenda** pour la vue semaine ou jour sur toutes ses cliniques, et **Mes disponibilités** pour la semaine type et les absences.
- Les créneaux ne sont pas stockés : ils sont calculés à partir de la semaine type, des absences, des fermetures et de la durée de la spécialité (`app/Agenda/SlotCalculator.php`).

## Rendez-vous

- **Patient** (`patient@demo.medlink.tn`) : `/patient/rendez-vous/nouveau` cherche les créneaux libres (par spécialité, clinique ou praticien) et réserve, avec un motif facultatif de 500 caractères au plus, chiffré en base. **Mes rendez-vous** liste les rendez-vous, à déplacer ou à annuler en ligne jusqu'à 24 h avant ; au-delà, il faut appeler la clinique.
- **Praticien** (`dr.benali@demo.medlink.tn`) : les rendez-vous apparaissent dans l'**Agenda**. Leur fiche (`/praticien/rendez-vous/{id}`) montre le motif et permet de les annuler (le patient reçoit trois créneaux de remplacement par email), de les déplacer, ou de les marquer « non honoré » une fois l'heure de début passée. La cloche du portail liste les alertes. Quand un changement de disponibilités laisse un rendez-vous confirmé hors de ses disponibilités, un bandeau et une alerte le signalent : le rendez-vous reste confirmé, le praticien décide.
- **Personnel administratif** (`admin.sousse@demo.medlink.tn`) : menu **Rendez-vous** (`/administratif/rendez-vous`). Le dossier se retrouve par son numéro exact (`ML-000100`) ; sinon : « Aucun dossier ne porte ce numéro. » Il réserve, déplace ou annule pour le patient sans la règle des 24 h ni le délai d'une heure, et ne voit jamais le motif.
- **Règles** (`config/medlink.php`, clé `rendez_vous`) : annulation ou report en ligne jusqu'à 24 h avant, 5 rendez-vous à venir au plus par dossier, réservation en ligne au moins 60 min avant le début, rappel 24 h avant.
- **Pas de double réservation** : deux contraintes d'exclusion PostgreSQL (`rendez_vous_praticien_no_overlap` et `rendez_vous_patient_no_overlap`) refusent deux rendez-vous confirmés qui se chevauchent, même pour des requêtes simultanées. Deux annulations simultanées ne notifient qu'une fois.
- **Emails** : date, heure, nom et adresse de la clinique seulement (RG-08) : ni praticien, ni spécialité, ni motif. Le rappel part 24 h avant ; le patient peut le désactiver dans **Profil**.
- **Rappels** : `rendez-vous:rappels` est lancé par le service `scheduler` (voir Installation) ; on peut aussi l'exécuter à la main avec `docker compose exec app php artisan rendez-vous:rappels`.

Le worker `queue` garde en mémoire le code avec lequel il a démarré (routes, classes de notification). Après une mise à jour du code, ou l'ajout d'une notification, il faut donc le redémarrer ; sinon les emails échouent (par exemple `RouteNotFoundException`) et restent dans `failed_jobs`. Le `scheduler` n'a pas ce défaut : `schedule:work` lance un nouveau processus chaque minute.

Mettre à jour une base de développement existante :

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed --class=RoleSeeder            # permissions rendez-vous.book-own, manage-own, manage-any
docker compose exec app php artisan permission:cache-reset
docker compose exec app php artisan db:seed --class=RendezVousDemoSeeder  # facultatif : rendez-vous de démonstration
docker compose exec app npm run build
docker compose up -d                                                      # démarre le service scheduler
docker compose restart queue
docker compose exec app php artisan queue:retry all                       # seulement si des emails ont échoué
```

`RendezVousDemoSeeder` donne au patient de démonstration trois rendez-vous à venir, sur des créneaux libres à plus de 24 h, et un rendez-vous passé non honoré. Il ne fait rien si le dossier a déjà des rendez-vous, et une installation neuve (`migrate --seed`) l'exécute déjà.

## Dossier médical

- **Praticien** (`dr.benali@demo.medlink.tn`) : **Mes patients** (`/praticien/patients`) liste les patients avec qui il a au moins un rendez-vous confirmé ou passé ; un rendez-vous annulé ne compte pas. Le dossier montre les rendez-vous avec ce patient, les comptes-rendus et les documents ; chaque ouverture est journalisée. Un compte-rendu se rédige depuis le dossier ou depuis un rendez-vous ; le modifier ajoute une version, seul l'auteur le peut et voit l'historique.
- **Documents** : « Déposer un document » (titre, type, fichier PDF, JPEG ou PNG de 10 Mo au plus). Le vrai format est lu dans le contenu, puis ClamAV analyse le fichier ; ensuite seulement il est chiffré et stocké. Le document reste invisible du patient jusqu'à **Publier** ; le patient reçoit alors un email neutre, sans titre. **Retirer** le masque au patient sans le supprimer ; tout praticien du patient peut retirer un document publié, et le journal indique qui l'a fait.
- **Patient** (`patient@demo.medlink.tn`) : **Mes résultats** (`/patient/documents`) liste les documents publiés et non retirés ; l'accueil indique ceux qu'il n'a pas encore téléchargés. Le fichier téléchargé porte un nom neutre (`medlink-document-{id}.pdf`).
- **Personnel administratif et DSI** : aucun accès au dossier médical (403 journalisé).
- **Tester l'antivirus** : un fichier EICAR brut renommé en `.pdf` est refusé dès le contrôle du format ; pour atteindre ClamAV, placer la chaîne EICAR dans un vrai PDF (voir `ClamAvIntegrationTest`).

Mettre à jour une base de développement existante : créer `MEDLINK_FILES_KEY` (voir plus haut), puis

```bash
docker compose up -d clamav
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed --class=RoleSeeder        # permissions dossier.access-own, documents.view-own
docker compose exec app php artisan permission:cache-reset
docker compose exec app php artisan db:seed --class=DossierDemoSeeder # facultatif : compte-rendu et documents de démonstration
docker compose exec app npm run build
docker compose restart app queue
```

`DossierDemoSeeder` ne fait rien si le dossier du patient de démonstration a déjà un compte-rendu ou un document ; sans ClamAV joignable, il crée le compte-rendu mais aucun fichier.

## Back-office et supervision

- **Personnel administratif** (`admin.sousse@demo.medlink.tn`) :
    - **Comptes** crée un compte du personnel (nom, email), sans rôle. Le mot de passe temporaire s'affiche une seule fois, à remettre en main propre ; il doit être changé à la première connexion. Les actions désactiver, réactiver et nouveau mot de passe temporaire demandent une confirmation. Un mot de passe temporaire n'est jamais remis à un patient, ni à un membre du personnel qui a un rôle sans second facteur enrôlé. Le DSI n'attribue un rôle qu'après la première connexion du titulaire.
    - **Dossiers patients** crée un dossier (numéro `ML-…` attribué automatiquement), enregistre le contrôle d'identité, puis émet le code d'activation.
    - Les pages qui affichent un mot de passe temporaire ou un code d'activation sont chiffrées dans l'historique du navigateur, et l'historique est effacé au retour et à la déconnexion : « Précédent » ne les réaffiche pas. Le navigateur ne chiffre que sur `localhost` ou en HTTPS : ouvrez l'application par http://localhost:8088.
    - **Supervision** affiche l'activité par clinique et par période (rendez-vous pris, honorés, non honorés, annulés, reportés, taux de remplissage) et l'exporte en CSV anonymisé : toute ligne qui concerne moins de 5 patients est retirée, et une cellule qui commence comme une formule est neutralisée. Aucun contenu médical n'y figure.
- **DSI** (`dsi@demo.medlink.tn`), sans aucun accès au dossier médical :
    - **Rôles et accès** attribue un rôle (un seul par compte) et réinitialise la double authentification. Chaque modification demande un code TOTP de moins de 5 minutes, et le dernier DSI ne peut pas perdre son rôle.
    - **Journal d'audit** se consulte avec des filtres (email de l'auteur ou du compte visé, numéro de dossier, action, résultat, période), en lecture seule ; chaque consultation est elle-même journalisée.
    - **Alertes** : consultations en rafale (20 dossiers en 10 min), échecs de connexion répétés (10 en 15 min), connexion inhabituelle (hors de 06:00–22:00, ou depuis une adresse IP absente des 90 derniers jours). Les DSI reçoivent un email. Les seuils, la plage horaire et la durée d'historique se modifient à l'écran ; une plage dont le début égale la fin couvre toute la journée, et seule l'adresse IP est alors jugée.
    - **Maintenance** s'annonce au moins 48 h à l'avance ; le bandeau s'affiche pour tous, page de connexion comprise, jusqu'à la fin.
    - **État du système** montre le dernier résultat des contrôles lancés toutes les 5 minutes : base, file d'attente, planificateur, ClamAV, espace disque, âge de la dernière sauvegarde, copie hors site. Les DSI reçoivent un email quand un contrôle passe en échec, puis quand il est rétabli.

Tâches planifiées du service `scheduler` (heure de Tunis) : `alertes:analyser` et `supervision:verifier` toutes les 5 minutes, `sauvegardes:creer` à 02:00, `sauvegardes:verifier` à 06:00.

### Sauvegardes et restauration

Chaque nuit, `sauvegardes:creer` place dans une archive le `pg_dump` de la base, les documents (déjà chiffrés) et un manifeste (nombre de lignes par table, empreinte de chaque document). L'archive est chiffrée avec [age](https://age-encryption.org) et la **clé publique** du DSI : le serveur sait chiffrer, jamais déchiffrer, car la clé privée reste hors du serveur. `APP_KEY` et `MEDLINK_FILES_KEY` ne sont jamais dans l'archive ; conservez-les à part. Les 7 dernières archives restent sur le disque local, et chacune est copiée hors site dans MinIO (stockage compatible S3). À 06:00, `sauvegardes:verifier` relit la copie distante, compare son empreinte et la renvoie si elle manque. Le compte de l'application peut déposer et relire, mais pas supprimer ; la rétention (35 jours) est appliquée par MinIO, sur un compartiment versionné.

Mise en place, une seule fois :

```bash
docker compose run --rm --no-deps -T app age-keygen > ~/medlink-cle-sauvegarde.txt # clé privée : hors du dépôt et du serveur
grep -o 'age1[0-9a-z]*' ~/medlink-cle-sauvegarde.txt                                # clé publique → MEDLINK_BACKUP_RECIPIENT dans .env
openssl rand -hex 20                                                                # secret du compte de l'application → BACKUP_S3_SECRET dans .env
install -d -m 700 ~/.medlink                                                        # identifiants administrateur de MinIO : hors du dépôt, jamais dans .env
printf 'medlink-admin' > ~/.medlink/minio-root-user
openssl rand -hex 20 | tr -d '
' > ~/.medlink/minio-root-password
chmod 600 ~/.medlink/minio-root-*
docker compose up -d minio
docker compose run --rm minio-init                                                  # compartiment, rétention, compte limité de l'application
docker compose restart app queue scheduler
```

Les identifiants administrateur de MinIO sont des secrets Docker Compose, remis aux seuls conteneurs `minio` et `minio-init` : l'application, qui voit tout le dépôt et son `.env`, ne peut ni les lire ni supprimer une sauvegarde. Si un fichier manque, Docker crée un dossier à sa place et MinIO refuse de démarrer : supprimer ce dossier (`sudo rmdir ~/.medlink/minio-root-user`), créer le fichier, puis relancer `docker compose up -d minio`. Une installation existante garde ses valeurs : copier `MINIO_ROOT_USER` et `MINIO_ROOT_PASSWORD` du `.env` dans ces deux fichiers, puis les retirer du `.env`.

Utilisation :

```bash
docker compose exec app php artisan sauvegardes:creer       # sauvegarde immédiate
docker compose exec app php artisan sauvegardes:verifier    # relecture de la copie hors site
docker compose run --rm -v ~/medlink-cle-sauvegarde.txt:/cle.txt:ro app php artisan sauvegardes:restaurer --cle=/cle.txt
```

`sauvegardes:restaurer` déchiffre la dernière sauvegarde réussie (ou celle passée en argument), la restaure dans une base jetable `medlink_restauration_…`, compare chaque table et chaque document au manifeste, mesure la durée, puis supprime la base. La clé privée est seulement lue : elle n'est ni copiée ni journalisée. L'écran **État du système** affiche la date du dernier test réussi. Les tests qui utilisent les vrais `pg_dump`, `age` et MinIO se lancent à part : `docker compose exec app php artisan test --group=exploitation` ; leurs objets vont sous le préfixe `tests/`, que MinIO efface au bout d'un jour.

Les images officielles de MinIO n'étant plus publiées sur Docker Hub, `compose.yaml` utilise `pgsty/minio` et `pgsty/mc`, des reconstructions de MinIO maintenues par le projet Pigsty.

Mettre à jour une installation existante (après la mise en place ci-dessus) :

```bash
docker compose build app                                                   # ajoute pg_dump 18 et age à l'image
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed --class=RoleSeeder             # permissions du back-office et du DSI
docker compose exec app php artisan permission:cache-reset
docker compose exec app php artisan db:seed --class=BackOfficeDemoSeeder   # facultatif : données de démonstration
docker compose exec app npm run build
docker compose restart queue scheduler
```

`BackOfficeDemoSeeder` crée le compte `nouveau.personnel@demo.medlink.tn` sans rôle, une alerte « consultations en rafale » non traitée, une maintenance annoncée à J+3 et huit semaines de rendez-vous passés (patients fictifs `ML-800001` à `ML-800012`) pour le tableau de bord. Il ne recrée rien s'il a déjà tourné, et une installation neuve (`migrate --seed`) l'exécute déjà.

## Environnement de recette

La recette fait tourner MedLink « comme en production », sur le poste : image de production sans outil de développement, HTTPS de bout en bout et pare-feu applicatif (ModSecurity v3 et OWASP CRS 4, en mode blocage) devant l'application. Adresse : **https://medlink.localhost:8443**. Les ports sont liés à 127.0.0.1 : la recette n'est joignable que depuis le poste, jamais depuis le réseau de la salle, alors que les mots de passe de démonstration sont publics. Le port HTTP 8081 ne fait que rediriger vers HTTPS ; il remplace 8080, souvent pris sous Windows, par exemple par Oracle XE.

```
poste ──HTTPS──▶ waf (Nginx + ModSecurity, TLS 1.2/1.3, HSTS) ──HTTPS──▶ app (PHP-FPM + Nginx, production)
                                                                          │ réseau « interne », sans accès extérieur
                                     pgsql · minio · queue · scheduler · clamav · mailpit (console 127.0.0.1:8026)
```

Prérequis, une seule fois :

1. Dans un PowerShell Windows : `winget install FiloSottile.mkcert` puis `mkcert -install`. Cette commande crée une autorité de certification locale et l'ajoute aux certificats de confiance de Windows, ce qui permet à Chrome d'ouvrir la recette sans avertissement. L'erreur `keytool` éventuelle concerne seulement Java et peut être ignorée.
2. Dans WSL : `curl -fsSL -o ~/.local/bin/mkcert "https://dl.filippo.io/mkcert/latest?for=linux/amd64" && chmod +x ~/.local/bin/mkcert`.

Commandes, depuis la racine du dépôt dans WSL :

```bash
scripts/recette.sh init         # certificats (autorité mkcert de Windows) et secrets dans ~/.medlink/recette, jamais écrasés
scripts/recette.sh construire   # image de production medlink/app:recette (refusée sous 5 Go libres sur C:)
docker compose stop             # la pile de développement et la recette ne tournent pas ensemble
scripts/recette.sh up           # démarre la pile ; base et données de démonstration au premier démarrage
scripts/recette.sh status       # état des conteneurs, contrôles TLS et ports
python3 scripts/controle-recette.py   # 14 contrôles : TLS, redirection, en-têtes, hôte forgé, WAF, ports, image, comptes de démonstration…
python3 scripts/scan-zap.py waf       # scan OWASP ZAP authentifié (« application » : sans le WAF), rapports dans docs/rapport/zap
python3 scripts/preuves.py 33 34 35 36 37 38 39   # preuves de la recette pour le rapport
scripts/recette.sh down         # arrêt ; « reset » supprime aussi les volumes (confirmation tapée)
```

La preuve 38 lit les temps de chargement mesurés par Chrome sous Windows : `MEDLINK_BASE=https://medlink.localhost:8443`, puis `node scripts/captures-authentifiees.mjs docs/rapport/preuves performance`.

Les comptes de démonstration sont les mêmes qu'en développement. Les secrets (clés, mots de passe, certificats) sont des secrets Docker lus dans `~/.medlink/recette` (dossier 700, fichiers 600). Ils ne sont jamais dans l'image ni dans un `.env`, et l'application refuse de démarrer s'il en manque un. Les exceptions au CRS se déclarent dans `docker/waf/exclusions.conf`, une règle et un champ à la fois. La recette n'en a eu besoin d'aucune.

Limites assumées : c'est une recette locale pour la démonstration, pas un hébergement. Les échanges entre l'application et PostgreSQL, MinIO ou ClamAV restent en clair sur le réseau Docker interne, qui n'est joignable que par les conteneurs. Sous Docker Desktop, toutes les connexions arrivent au WAF depuis la passerelle de son réseau (172.30.10.1) : le journal d'audit enregistre cette adresse, et les limites par adresse IP sont communes à tous les clients.

## Qualité et sécurité

```bash
docker compose exec app composer test                     # Pint + PHPStan niveau 7 + tests Pest
docker compose exec app php artisan test --coverage       # couverture (pcov)
docker compose exec app composer audit                    # vulnérabilités des dépendances PHP
docker compose exec app npm audit --audit-level=high      # vulnérabilités des dépendances JavaScript
docker compose exec app npm run check                     # format + lint TypeScript
docker compose exec app npm run types:check               # vérification des types
python3 scripts/preuves.py                                # régénère les preuves de sécurité du rapport
```

Les mesures de sécurité et leurs preuves sont décrites dans [`docs/rapport/preuves-securite.md`](docs/rapport/preuves-securite.md).

## Organisation du code

| Dossier                       | Contenu                                                                                                                       |
| ----------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| `app/Activation`              | Codes d'activation et activation des comptes patients (PAT-01, RG-09)                                                         |
| `app/Administration`          | Comptes du personnel, dossiers patients, rôles et ré-authentification TOTP (ADM-02, ADM-04, DSI-01)                           |
| `app/Agenda`                  | Calcul des créneaux et agenda unifié (PRA-02, PRA-03, RG-05)                                                                  |
| `app/Alertes`                 | Détection des activités suspectes (DSI-03)                                                                                    |
| `app/Audit`                   | Journal d'audit en insertion seule et sa consultation filtrée (SEC-06, DSI-02)                                                |
| `app/Auth`                    | Verrouillage anti force brute et révocation des sessions                                                                      |
| `app/Exploitation`            | Sauvegardes chiffrées, restauration testée, maintenance et contrôles de supervision (SEC-09, SEC-11)                          |
| `app/Http/Middleware`         | En-têtes de sécurité, sessions, compte actif, MFA obligatoire, mot de passe temporaire                                        |
| `app/Policies`                | Contrôle d'accès par objet (refus par défaut)                                                                                 |
| `app/RendezVous`              | Réservation atomique, règles de gestion, créneaux proposés, détection des conflits (PAT-05, RG-01 à RG-03)                    |
| `app/Statistiques`            | Indicateurs d'activité et export CSV anonymisé (ADM-05, ADM-06)                                                               |
| `resources/js/pages`          | Pages Inertia/React (`activation/`, `auth/`, `patient/`, `praticien/`, `administratif/`, `dsi/`, `security/`, `settings/`)    |
| `scripts/preuves.py`          | Génération des preuves de sécurité                                                                                            |
| `scripts/recette.sh`          | Environnement de recette : certificats, secrets, image, démarrage (`compose.recette.yaml`, `docker/production`, `docker/waf`) |
| `scripts/controle-recette.py` | Contrôles automatiques de la recette (TLS, WAF, ports, image, comptes)                                                        |
| `scripts/scan-zap.py`         | Scan OWASP ZAP de la recette, avec la session d'un patient                                                                    |
