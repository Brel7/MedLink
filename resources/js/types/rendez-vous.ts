/** Créneau libre proposé à la réservation (instants ISO, heure de Tunis). */
export type Creneau = {
    debut: string;
    fin: string;
    praticienId: number;
    praticienNom: string;
    specialite: string;
    cliniqueId: number;
    cliniqueNom: string;
    couleur: string;
};

export type JourCreneaux = { date: string; creneaux: Creneau[] };

export type FiltresCreneaux = {
    date: string;
    specialite: number | null;
    clinique: number | null;
    praticien: number | null;
};

export type OptionsCreneaux = {
    specialites: { id: number; libelle: string }[];
    cliniques: { id: number; nom: string; couleur: string }[];
    praticiens: {
        id: number;
        nom: string;
        specialiteId: number;
        cliniqueIds: number[];
    }[];
};

/** Semaine de créneaux libres, telle que renvoyée par RechercheCreneaux. */
export type SemaineCreneaux = {
    filtres: FiltresCreneaux;
    options: OptionsCreneaux;
    jours: JourCreneaux[];
    bornes: { min: string; max: string };
    precedent: string | null;
    suivant: string | null;
};

export type StatutRendezVous = 'confirme' | 'annule' | 'non_honore';

/** Rendez-vous confirmé sorti des disponibilités du praticien (PRA-03), sans le motif. */
export type ConflitRendezVous = {
    id: number;
    debut: string;
    cliniqueNom: string;
    patientNom: string;
};
