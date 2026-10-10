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
docker compose up -d                                      # app, queue, scheduler, pgsql, mailpit
docker compose exec app php artisan migrate --seed
docker compose exec app npm run build
```

| Service                    | Adresse                                                         |
| -------------------------- | --------------------------------------------------------------- |
| Application                | http://localhost:8088                                           |
| Emails capturés (Mailpit)  | http://localhost:8025                                           |
| PostgreSQL (depuis l'hôte) | `localhost:54320` (utilisateur `sail`, mot de passe `password`) |

Le service `scheduler` exécute les tâches planifiées : la commande `rendez-vous:rappels` envoie toutes les 15 minutes les rappels des rendez-vous qui commencent dans les 24 h.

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
| `resources/js/pages`  | Pages Inertia/React (`activation/`, `auth/`, `patient/`, `praticien/`, `administratif/`, `dsi/`, `security/`, `settings/`) |
| `scripts/preuves.py`  | Génération des preuves de sécurité                                                                                         |
