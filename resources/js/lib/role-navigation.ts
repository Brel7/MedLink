import type { LucideIcon } from 'lucide-react';
import { index as referentielCliniques } from '@/routes/administratif/referentiel/cliniques';
import { show as agendasAdministratif } from '@/routes/administratif/agendas';
import { index as comptesAdministratif } from '@/routes/administratif/comptes';
import { index as dossiersAdministratif } from '@/routes/administratif/dossiers';
import { index as rendezVousAdministratif } from '@/routes/administratif/rendez-vous';
import { index as supervisionAdministratif } from '@/routes/administratif/supervision';
import { agenda as agendaPraticien } from '@/routes/praticien';
import { index as patientsPraticien } from '@/routes/praticien/patients';
import { index as documentsPatient } from '@/routes/patient/documents';
import { index as rendezVousPatient } from '@/routes/patient/rendez-vous';
import { index as alertesDsi } from '@/routes/dsi/alertes';
import { index as journalDsi } from '@/routes/dsi/journal';
import { index as etatSystemeDsi } from '@/routes/dsi/etat-systeme';
import { index as maintenanceDsi } from '@/routes/dsi/maintenance';
import { index as rolesDsi } from '@/routes/dsi/roles';
import {
    Activity,
    CalendarClock,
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
    Wrench,
} from 'lucide-react';

export type RoleName = 'patient' | 'praticien' | 'administratif' | 'dsi';

export type RoleModule = {
    title: string;
    description: string;
    icon: LucideIcon;
    /** Adresse du module une fois livré ; sans adresse, il est annoncé « bientôt disponible ». */
    href?: string;
};

/** Modules de chaque espace ; ceux qui n'ont pas encore d'adresse arrivent avec les sous-projets suivants. */
export const roleModules: Record<RoleName, RoleModule[]> = {
    patient: [
        {
            title: 'Mes rendez-vous',
            description:
                'Prendre, déplacer ou annuler un rendez-vous dans l’une des trois cliniques.',
            icon: CalendarDays,
            href: rendezVousPatient.url(),
        },
        {
            title: 'Mes résultats',
            description:
                'Consulter et télécharger les documents publiés par vos praticiens.',
            icon: FileText,
            href: documentsPatient.url(),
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
            href: agendaPraticien.url(),
        },
        {
            title: 'Mes patients',
            description:
                'Les dossiers des patients que vous avez reçus en consultation.',
            icon: Stethoscope,
            href: patientsPraticien.url(),
        },
        {
            title: 'Comptes-rendus',
            description: 'Rédiger les comptes-rendus et publier les résultats.',
            icon: FolderHeart,
            href: patientsPraticien.url(),
        },
    ],
    administratif: [
        {
            title: 'Comptes',
            description:
                'Créer les comptes du personnel, désactiver un compte, émettre un mot de passe temporaire.',
            icon: Users,
            href: comptesAdministratif.url(),
        },
        {
            title: 'Dossiers patients',
            description:
                'Créer un dossier après contrôle de la pièce d’identité, remettre un code d’activation.',
            icon: FolderHeart,
            href: dossiersAdministratif.url(),
        },
        {
            title: 'Rendez-vous',
            description:
                'Réserver, déplacer ou annuler un rendez-vous pour un patient, à partir de son numéro de dossier.',
            icon: CalendarClock,
            href: rendezVousAdministratif.url(),
        },
        {
            title: 'Référentiel',
            description: 'Cliniques, spécialités et praticiens.',
            icon: ClipboardList,
            href: referentielCliniques.url(),
        },
        {
            title: 'Agendas',
            description:
                'L’agenda de chaque praticien sur les trois cliniques, en consultation.',
            icon: CalendarDays,
            href: agendasAdministratif.url(),
        },
        {
            title: 'Supervision',
            description:
                'Activité des trois cliniques, sans aucun contenu médical.',
            icon: LineChart,
            href: supervisionAdministratif.url(),
        },
    ],
    dsi: [
        {
            title: 'Rôles et accès',
            description:
                'Attribuer les rôles et réinitialiser le second facteur.',
            icon: KeyRound,
            href: rolesDsi.url(),
        },
        {
            title: 'Journal d’audit',
            description:
                'Consulter les accès aux dossiers et les événements de sécurité.',
            icon: ScrollText,
            href: journalDsi.url(),
        },
        {
            title: 'Alertes',
            description:
                'Connexions inhabituelles, consultations en rafale, échecs répétés.',
            icon: ShieldCheck,
            href: alertesDsi.url(),
        },
        {
            title: 'Maintenance',
            description:
                'Annoncer une maintenance au moins 48 h à l’avance, ou l’annuler.',
            icon: Wrench,
            href: maintenanceDsi.url(),
        },
        {
            title: 'État du système',
            description:
                'Contrôles toutes les 5 minutes, sauvegardes et restauration testée.',
            icon: Activity,
            href: etatSystemeDsi.url(),
        },
    ],
};

export const homeIcon = Home;
