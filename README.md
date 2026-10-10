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
docker compose up -d                                      # app, queue, scheduler, pgsql, mailpit, clamav
docker compose exec app php artisan migrate --seed
docker compose exec app npm run build
```

| Service                    | Adresse                                                         |
| -------------------------- | --------------------------------------------------------------- |
| Application                | http://localhost:8088                                           |
| Emails capturés (Mailpit)  | http://localhost:8025                                           |
| PostgreSQL (depuis l'hôte) | `localhost:54320` (utilisateur `sail`, mot de passe `password`) |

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

Tous les comptes de démonstration utilisent le mot de passe **`Demo-MedLink-2026!`**.

Les comptes déjà enrôlés en double authentification partagent le secret TOTP **`JBSWY3DPEHPK3PXP`**. Ajoutez-le à Google Authenticator, Microsoft Authenticator ou FreeOTP pour obtenir les codes.

| Rôle                    | Email                                | Particularité                                              |
| ----------------------- | ------------------------------------ | ---------------------------------------------------------- |
| Administrateur (DSI)    | `dsi@demo.medlink.tn`                | MFA enrôlée                                                |
| Personnel administratif | `admin.sousse@demo.medlink.tn`       | MFA enrôlée                                                |
| Personnel administratif | `admin.sfax@demo.medlink.tn`         | MFA enrôlée                                                |
| Personnel administratif | `admin.temporaire@demo.medlink.tn`   | Mot de passe temporaire : changement imposé à la connexion |
| Praticien               | `dr.benali@demo.medlink.tn`          | MFA enrôlée                                                |
| Praticien               | `dr.haddad@demo.medlink.tn`          | MFA enrôlée                                                |
| Praticien               | `praticien.sans-mfa@demo.medlink.tn` | Enrôlement MFA imposé à la première connexion              |
| Patient                 | `patient@demo.medlink.tn`            | Dossier `ML-000100`, MFA facultative                       |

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
- **Documents** : « Déposer un document » (titre, type, fichier PDF, JPEG ou PNG de 10 Mo au plus). Le vrai format est lu dans le contenu, puis ClamAV analyse le fichier ; ensuite seulement il est chiffré et stocké. Le document reste invisible du patient jusqu'à **Publier** ; le patient reçoit alors un email neutre, sans titre. **Retirer** le masque au patient sans le supprimer.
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

| Dossier               | Contenu                                                                                                                    |
| --------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `app/Activation`      | Codes d'activation et activation des comptes patients (PAT-01, RG-09)                                                      |
| `app/Agenda`          | Calcul des créneaux et agenda unifié (PRA-02, PRA-03, RG-05)                                                               |
| `app/Audit`           | Journal d'audit en insertion seule (SEC-06)                                                                                |
| `app/Auth`            | Verrouillage anti force brute et révocation des sessions                                                                   |
| `app/Http/Middleware` | En-têtes de sécurité, sessions, compte actif, MFA obligatoire, mot de passe temporaire                                     |
| `app/Policies`        | Contrôle d'accès par objet (refus par défaut)                                                                              |
| `app/RendezVous`      | Réservation atomique, règles de gestion, créneaux proposés, détection des conflits (PAT-05, RG-01 à RG-03)                 |
| `resources/js/pages`  | Pages Inertia/React (`activation/`, `auth/`, `patient/`, `praticien/`, `administratif/`, `dsi/`, `security/`, `settings/`) |
| `scripts/preuves.py`  | Génération des preuves de sécurité                                                                                         |
