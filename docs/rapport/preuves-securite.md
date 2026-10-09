# MedLink — Preuves de sécurité (sous-projet 1 : socle et identité)

Ce document relie chaque exigence de sécurité du cahier des charges (v2.1) à la mesure mise en œuvre, à sa **preuve observable** et au **test automatisé** qui la vérifie en continu.

- **Preuves :** elles sont générées sur l'application en fonctionnement par `python3 scripts/preuves.py`, et rangées dans `docs/rapport/preuves/` : sortie brute en `.txt` et rendu image en `.png`.
- **Données :** toutes les données sont fictives.
- **Tests :** ils sont lancés par `composer test`, qui enchaîne Pint, PHPStan niveau 7 et Pest.

## Correspondance exigences → preuves

| Exigence (CDC) | OWASP 2021 | Mesure mise en œuvre | Preuve | Test automatisé |
|---|---|---|---|---|
| **SEC-04** En-têtes et protection web | A03, A05 | CSP stricte avec nonce aléatoire par requête, `object-src 'none'`, `frame-ancestors 'none'`, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS en production. Pages d'erreur sans détail technique. | `01-entetes-http` | `Security/SecurityHeadersTest`, `Security/ErrorPagesTest` |
| **SEC-05** Sessions | A07 | Session serveur (PostgreSQL), cookie `HttpOnly` et `SameSite=lax`, expiration après 15 min d'inactivité (`Max-Age=900`), durée absolue de 8 h, avertissement avant expiration, « se souvenir de moi » refusé côté serveur. | `01-entetes-http` (cookie) | `Auth/SessionLifetimeTest`, `Auth/LoginSecurityTest › ignores remember me`, `ConfigurationTest` |
| **SEC-02** Chiffrement au repos | A02 | Identité des patients (nom, prénom, date de naissance, téléphone) chiffrée en AES-256 (cast `encrypted`). La clé `APP_KEY` est hors du code. | `02-chiffrement-au-repos` | `Activation/ActivationCodeIssuerTest › stores patient identity encrypted` |
| **CDC §6.1** Mots de passe | A02, A07 | Hachage Argon2id. Politique d'au moins 12 caractères, avec majuscules, minuscules, chiffres et symboles, et refus des mots de passe compromis. Appliquée dans **tous** les environnements (le kit ne l'appliquait qu'en production). | `03-hachage-argon2id` | `Unit/PasswordPolicyTest` |
| **SEC-06** Journalisation inaltérable | A09 | Un seul point d'entrée, `AuditLogger` (qui, quoi, quand, IP, résultat). Un trigger PostgreSQL refuse `UPDATE`, `DELETE` et `TRUNCATE`. Le modèle Eloquent est en lecture seule. Les clés sensibles sont filtrées. | `04-journal-inalterable` | `Audit/AuditLogTest` |
| **PAT-02** Anti force brute | A07 | Verrouillage de 15 min après 5 échecs, même avec le bon mot de passe. Limiteur de 20 tentatives par minute et par IP. Message générique. Email de prévention via la file d'attente. | `05-verrouillage-force-brute`, `05b-email-verrouillage` | `Auth/LoginSecurityTest` |
| **RG-08** Notifications sans donnée médicale | — | Gabarit d'email MedLink, avec la mention « Ce message ne contient aucune donnée médicale ». | `05b-email-verrouillage-mailpit` | — (contrôle visuel) |
| **PAT-01 / RG-09** Activation sécurisée | A01, A07 | Le compte n'est créé qu'à partir d'un dossier vérifié en clinique : n° de dossier, date de naissance et code. Le code est haché, à usage unique, valable 7 jours, et invalidé après 5 erreurs. Message neutre. Limiteur de 5 essais par 15 min. Transaction avec verrouillage contre la double soumission. Consentement versionné. | `06-activation-message-neutre`, `03-hachage-argon2id` | `Activation/ActivationFlowTest`, `Activation/ActivationCodeIssuerTest` |
| **PAT-03** Réinitialisation | A07 | Réponse identique que le compte existe ou non. Lien à usage unique valable 30 min. Toutes les sessions sont révoquées et le verrouillage est levé. | `07-reinitialisation-neutre` | `Auth/PasswordResetSecurityTest` |
| **RG-07** Aucune suppression de compte | — | Route, contrôleur et interface de suppression retirés. | — | `Auth/RegistrationDisabledTest` |
| **TEC-02 / SEC-08** Qualité et dépendances | A06, A08 | Tests automatisés, PHPStan niveau 7, `composer audit` et `npm audit` (3 vulnérabilités critiques de `tinypool` corrigées). | `08-qualite-et-dependances` | `composer test` |

## Constats faits pendant la réalisation

Trois points de sécurité absents du starter kit ont été repérés et corrigés pendant la réalisation :

1. **Politique de mots de passe inactive hors production.** Le kit n'appliquait les règles qu'en production : en recette, `password` était accepté. Elle est désormais appliquée partout.
2. **« Se souvenir de moi ».** Le cookie de connexion longue durée contournait l'expiration de session imposée par SEC-05. La case est retirée et la valeur est ignorée côté serveur.
3. **Vulnérabilités critiques dans l'outillage front.** `npm audit` signalait 3 vulnérabilités critiques (`tinypool`, exécution de code à distance par pollution de prototype) dans l'outil de build. Elles sont corrigées par un `overrides` npm.

Un défaut d'exploitation a aussi été corrigé : les notifications en file d'attente n'étaient traitées par aucun *worker*. Un service `queue` a été ajouté à l'environnement Docker (TEC-01).

## Écarts acceptés et limites

| Point | Justification |
|---|---|
| `style-src 'unsafe-inline'` dans la CSP | Les composants Radix/shadcn posent des styles en ligne. OWASP ZAP le signalera comme alerte de niveau *moyen*, ce qui reste compatible avec le critère « zéro vulnérabilité critique ou élevée » (CDC §10). Les **scripts**, eux, restent strictement contrôlés par nonce. |
| HSTS uniquement en production | HSTS n'a de sens qu'en HTTPS. Le développement local se fait en HTTP. |
| TLS, WAF (ModSecurity), LUKS, bastion | Ils relèvent du déploiement sur le VPS et sont hors du sous-projet 1. |
| Expiration après 15 min d'inactivité | Elle repose sur le mécanisme natif de Laravel (`SESSION_LIFETIME=15`). Sa configuration est testée, et la preuve est l'attribut `Max-Age=900` du cookie. L'environnement de test ne permet pas de la simuler fidèlement. |
