<?php

namespace App\Audit;

/**
 * Libellés français des actions du journal d'audit, regroupés par domaine (filtre de l'écran DSI-02).
 * Toute nouvelle action enregistrée par `audit()->record()` doit être ajoutée ici : un test parcourt le code.
 */
final class LibellesActions
{
    /** @var array<string, array{libelle: string, actions: array<string, string>}> */
    private const DOMAINES = [
        'auth' => ['libelle' => 'Authentification et accès', 'actions' => [
            'auth.login' => 'Connexion',
            'auth.login_failed' => 'Échec de connexion',
            'auth.locked' => 'Compte verrouillé',
            'auth.logout' => 'Déconnexion',
            'auth.logout_disabled' => 'Déconnexion d’un compte désactivé',
            'auth.password_confirm_failed' => 'Échec de confirmation du mot de passe',
            'auth.password_reset' => 'Mot de passe réinitialisé',
            'auth.session_expired' => 'Session expirée',
            'access.denied' => 'Accès refusé',
        ]],
        'account' => ['libelle' => 'Comptes', 'actions' => [
            'account.created' => 'Compte créé',
            'account.deactivated' => 'Compte désactivé',
            'account.reactivated' => 'Compte réactivé',
            'account.temporary_password_issued' => 'Mot de passe temporaire émis',
            'account.email_change_requested' => 'Changement d’adresse email demandé',
            'account.email_changed' => 'Adresse email modifiée',
            'account.email_verified' => 'Adresse email vérifiée',
            'account.password_changed' => 'Mot de passe modifié',
            'account.recovery_codes_regenerated' => 'Codes de récupération régénérés',
        ]],
        'activation' => ['libelle' => 'Activation des comptes patients', 'actions' => [
            'activation.code_issued' => 'Code d’activation émis',
            'activation.completed' => 'Compte patient activé',
            'activation.failed' => 'Échec d’activation',
        ]],
        'patient' => ['libelle' => 'Dossiers patients (administratif)', 'actions' => [
            'patient.created' => 'Dossier patient créé',
            'patient.identity_verified' => 'Identité du patient contrôlée',
            'patient.viewed' => 'Fiche patient consultée',
        ]],
        'dossier' => ['libelle' => 'Dossiers médicaux', 'actions' => [
            'dossier.viewed' => 'Dossier médical consulté',
            'compte_rendu.created' => 'Compte rendu créé',
            'compte_rendu.versioned' => 'Compte rendu modifié (nouvelle version)',
            'compte_rendu.viewed' => 'Compte rendu consulté',
            'compte_rendu.versions_viewed' => 'Historique d’un compte rendu consulté',
        ]],
        'document' => ['libelle' => 'Documents', 'actions' => [
            'document.uploaded' => 'Document déposé',
            'document.published' => 'Document publié',
            'document.rejected' => 'Document rejeté',
            'document.withdrawn' => 'Document retiré',
            'document.downloaded' => 'Document téléchargé',
            'document.integrity_failed' => 'Échec du contrôle d’intégrité d’un document',
            'document.virus_detected' => 'Virus détecté dans un document',
            'documents.listed' => 'Liste des documents consultée',
        ]],
        'rendez_vous' => ['libelle' => 'Rendez-vous', 'actions' => [
            'rendez_vous.created' => 'Rendez-vous réservé',
            'rendez_vous.moved' => 'Rendez-vous déplacé',
            'rendez_vous.cancelled' => 'Rendez-vous annulé',
            'rendez_vous.no_show' => 'Rendez-vous non honoré',
            'rendez_vous.record_viewed' => 'Dossier ouvert depuis un rendez-vous',
        ]],
        'agenda' => ['libelle' => 'Agendas des praticiens', 'actions' => [
            'disponibilite.created' => 'Disponibilité créée',
            'disponibilite.updated' => 'Disponibilité modifiée',
            'disponibilite.deleted' => 'Disponibilité supprimée',
            'absence.created' => 'Absence enregistrée',
            'absence.deleted' => 'Absence supprimée',
        ]],
        'referentiel' => ['libelle' => 'Référentiel', 'actions' => [
            'referentiel.clinique.updated' => 'Clinique modifiée',
            'referentiel.fermeture.created' => 'Fermeture ajoutée',
            'referentiel.fermeture.deleted' => 'Fermeture supprimée',
            'referentiel.praticien.created' => 'Praticien ajouté',
            'referentiel.praticien.updated' => 'Praticien modifié',
            'referentiel.specialite.created' => 'Spécialité ajoutée',
            'referentiel.specialite.updated' => 'Spécialité modifiée',
            'referentiel.trajet.updated' => 'Temps de trajet modifié',
        ]],
        'role' => ['libelle' => 'Rôles et second facteur', 'actions' => [
            'role.assigned' => 'Rôle attribué',
            'role.revoked' => 'Rôle retiré',
            'mfa.reset' => 'Second facteur réinitialisé',
            'reauth.succeeded' => 'Ré-authentification réussie',
            'reauth.failed' => 'Échec de ré-authentification',
        ]],
        'audit' => ['libelle' => 'Journal d’audit', 'actions' => [
            'audit.viewed' => 'Journal d’audit consulté',
        ]],
        'alert' => ['libelle' => 'Alertes de sécurité', 'actions' => [
            'alert.raised' => 'Alerte levée',
            'alert.resolved' => 'Alerte traitée',
            'alert_rule.updated' => 'Règle d’alerte modifiée',
        ]],
        'stats' => ['libelle' => 'Statistiques', 'actions' => [
            'stats.viewed' => 'Statistiques consultées',
            'stats.exported' => 'Statistiques exportées',
        ]],
        'maintenance' => ['libelle' => 'Maintenance', 'actions' => [
            'maintenance.scheduled' => 'Maintenance annoncée',
            'maintenance.cancelled' => 'Maintenance annulée',
        ]],
        'backup' => ['libelle' => 'Sauvegardes', 'actions' => [
            'backup.created' => 'Sauvegarde créée',
            'backup.failed' => 'Échec de sauvegarde',
            'backup.verified' => 'Copie de sauvegarde vérifiée',
            'backup.restore_tested' => 'Restauration testée',
        ]],
        'system_check' => ['libelle' => 'État du système', 'actions' => [
            'system_check.changed' => 'État d’un contrôle modifié',
        ]],
    ];

    /** Libellé français ; une action inconnue (ajoutée sans libellé) s'affiche telle quelle plutôt que de disparaître. */
    public static function libelle(string $action): string
    {
        foreach (self::DOMAINES as $domaine) {
            if (isset($domaine['actions'][$action])) {
                return $domaine['actions'][$action];
            }
        }

        return $action;
    }

    public static function connue(string $action): bool
    {
        return in_array($action, self::actions(), true);
    }

    /** @return list<string> */
    public static function actions(): array
    {
        return array_merge(...array_map(fn (array $domaine) => array_keys($domaine['actions']), array_values(self::DOMAINES)));
    }

    /**
     * Actions de chaque domaine, indexées par la clé du domaine (le filtre s'écrit « clé. », par exemple `auth.`).
     *
     * @return array<string, list<string>>
     */
    public static function domaines(): array
    {
        return array_map(fn (array $domaine) => array_keys($domaine['actions']), self::DOMAINES);
    }

    /**
     * Valeurs acceptées par le filtre « action » : une action exacte ou un domaine suivi d'un point.
     *
     * @return list<string>
     */
    public static function filtres(): array
    {
        return [...self::actions(), ...array_map(fn (string $cle) => $cle.'.', array_keys(self::DOMAINES))];
    }

    /**
     * Actions visées par une valeur du filtre : un domaine (`auth.`) en regroupe plusieurs, une action exacte une seule.
     *
     * @return list<string>
     */
    public static function actionsDuFiltre(string $filtre): array
    {
        if (str_ends_with($filtre, '.') && isset(self::DOMAINES[substr($filtre, 0, -1)])) {
            return self::domaines()[substr($filtre, 0, -1)];
        }

        return [$filtre];
    }

    /**
     * Options du filtre : domaines puis actions, pour l'écran.
     *
     * @return list<array{value: string, label: string, actions: list<array{value: string, label: string}>}>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::DOMAINES as $cle => $domaine) {
            $options[] = [
                'value' => $cle.'.',
                'label' => $domaine['libelle'],
                'actions' => array_map(
                    fn (string $action, string $libelle) => ['value' => $action, 'label' => $libelle],
                    array_keys($domaine['actions']),
                    array_values($domaine['actions']),
                ),
            ];
        }

        return $options;
    }
}
