import type { LucideIcon } from 'lucide-react';
import {
    CalendarDays,
    ClipboardList,
    FileText,
    FolderHeart,
    Home,
    KeyRound,
    LineChart,
    ScrollText,
    ShieldCheck,
    Stethoscope,
    Users,
} from 'lucide-react';

export type RoleName = 'patient' | 'praticien' | 'administratif' | 'dsi';

export type RoleModule = {
    title: string;
    description: string;
    icon: LucideIcon;
};

/** Modules de chaque espace, livrés par les sous-projets suivants. */
export const roleModules: Record<RoleName, RoleModule[]> = {
    patient: [
        {
            title: 'Mes rendez-vous',
            description:
                'Prendre, déplacer ou annuler un rendez-vous dans l’une des trois cliniques.',
            icon: CalendarDays,
        },
        {
            title: 'Mes résultats',
            description:
                'Consulter et télécharger les documents publiés par vos praticiens.',
            icon: FileText,
        },
        {
            title: 'Accès à mon dossier',
            description: 'Voir qui a consulté votre dossier, et quand.',
            icon: ScrollText,
        },
    ],
    praticien: [
        {
            title: 'Agenda',
            description:
                'Votre agenda unifié sur Tunis, Sousse et Sfax, et vos disponibilités.',
            icon: CalendarDays,
        },
        {
            title: 'Mes patients',
            description:
                'Les dossiers des patients que vous avez reçus en consultation.',
            icon: Stethoscope,
        },
        {
            title: 'Comptes-rendus',
            description: 'Rédiger les comptes-rendus et publier les résultats.',
            icon: FolderHeart,
        },
    ],
    administratif: [
        {
            title: 'Comptes',
            description:
                'Créer les dossiers, remettre les codes d’activation, désactiver un compte.',
            icon: Users,
        },
        {
            title: 'Référentiel',
            description: 'Cliniques, spécialités et praticiens.',
            icon: ClipboardList,
        },
        {
            title: 'Supervision',
            description:
                'Activité des trois cliniques, sans aucun contenu médical.',
            icon: LineChart,
        },
    ],
    dsi: [
        {
            title: 'Rôles et accès',
            description:
                'Attribuer les rôles et réinitialiser le second facteur.',
            icon: KeyRound,
        },
        {
            title: 'Journal d’audit',
            description:
                'Consulter les accès aux dossiers et les événements de sécurité.',
            icon: ScrollText,
        },
        {
            title: 'Alertes',
            description:
                'Connexions inhabituelles, consultations en rafale, échecs répétés.',
            icon: ShieldCheck,
        },
    ],
};

export const homeIcon = Home;
