import type { StatutRendezVous } from '@/types/rendez-vous';

/** Patient en relation thérapeutique avec le praticien (« Mes patients »). */
export type PatientSuivi = {
    id: number;
    nom: string;
    dossier: string;
    dernier: string | null;
    prochain: string | null;
};

export type EtatDocument = 'depose' | 'publie' | 'retire';

export type DocumentDossier = {
    id: number;
    titre: string;
    type: 'resultat' | 'document';
    format: 'pdf' | 'jpeg' | 'png';
    etat: EtatDocument;
    date: string | null;
    auteur: string;
    /** Publier un document déposé : réservé à l'auteur. */
    actions: boolean;
    /** Retirer un document publié : tout praticien en relation avec le patient. */
    retirable: boolean;
};

export type CompteRenduResume = {
    id: number;
    auteur: string;
    date: string;
    version: number;
    extrait: string;
    modifiable: boolean;
};

export type Dossier = {
    patient: {
        id: number;
        nom: string;
        dossier: string;
        naissance: string | null;
    };
    rendezVous: {
        id: number;
        debut: string;
        clinique: string;
        statut: StatutRendezVous;
    }[];
    comptesRendus: CompteRenduResume[];
    documents: DocumentDossier[];
};
