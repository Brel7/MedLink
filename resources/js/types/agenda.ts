export type CliniqueOption = { id: number; nom: string; couleur: string };

export type Plage = {
    id: number;
    jour: number;
    debut: string;
    fin: string;
    cliniqueId: number;
    cliniqueNom: string;
    cliniqueActive: boolean;
    couleur: string;
    nbCreneaux: number;
    alerteTrajet: string | null;
};

/** Jours ISO : 1 = lundi … 7 = dimanche. */
export const JOURS: Record<number, string> = {
    1: 'Lundi',
    2: 'Mardi',
    3: 'Mercredi',
    4: 'Jeudi',
    5: 'Vendredi',
    6: 'Samedi',
    7: 'Dimanche',
};

export type AbsenceItem = {
    id: number;
    debut: string;
    fin: string;
    cliniqueNom: string | null;
};

export type AgendaClinique = {
    id: number;
    nom: string;
    couleur: string;
    active: boolean;
};

/** Agenda d'une semaine (à partir du lundi) ou d'un jour ; instants ISO en heure de Tunis. */
export type Agenda = {
    vue: 'semaine' | 'jour';
    debut: string;
    fin: string;
    precedent: string | null;
    suivant: string | null;
    cliniques: AgendaClinique[];
    creneaux: { debut: string; fin: string; cliniqueId: number }[];
    absences: { debut: string; fin: string; cliniqueId: number | null }[];
    fermetures: { date: string; cliniqueId: number; libelle: string }[];
};
