import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { formatMoment } from '@/lib/dates';
import type { StatutRendezVous } from '@/types/rendez-vous';

/** Rendez-vous d'un dossier : le motif n'est transmis qu'au patient lui-même. */
export type RendezVousCarte = {
    id: number;
    debut: string;
    fin: string;
    statut: StatutRendezVous;
    annulePar: 'patient' | 'praticien' | 'administratif' | null;
    clinique: { nom: string; couleur: string; adresse: string | null };
    praticienNom: string;
    specialite: string;
    motif?: string | null;
    modifiable: boolean;
};

const ANNULE_PAR = {
    patient: {
        patient: 'par vous',
        praticien: 'par le praticien',
        administratif: 'par la clinique',
    },
    standard: {
        patient: 'par le patient',
        praticien: 'par le praticien',
        administratif: 'par le standard',
    },
} as const;

function StatutBadge({
    rdv,
    vue,
}: {
    rdv: RendezVousCarte;
    vue: 'patient' | 'standard';
}) {
    if (rdv.statut === 'annule') {
        return (
            <Badge variant="outline">
                Annulé {rdv.annulePar ? ANNULE_PAR[vue][rdv.annulePar] : ''}
            </Badge>
        );
    }

    if (rdv.statut === 'non_honore') {
        return <Badge variant="destructive">Non honoré</Badge>;
    }

    return <Badge variant="secondary">Confirmé</Badge>;
}

export function CarteRendezVous({
    rdv,
    vue = 'patient',
    actions,
}: {
    rdv: RendezVousCarte;
    vue?: 'patient' | 'standard';
    actions?: ReactNode;
}) {
    return (
        <li
            className="grid gap-3 rounded-lg border p-4 sm:grid-cols-[1fr_auto]"
            style={{ borderLeft: `4px solid ${rdv.clinique.couleur}` }}
        >
            <div className="space-y-1 text-sm">
                <p className="font-semibold first-letter:uppercase">
                    {formatMoment(rdv.debut)}
                </p>
                <p>
                    {rdv.praticienNom} · {rdv.specialite}
                </p>
                <p className="text-muted-foreground">
                    Clinique {rdv.clinique.nom}
                    {rdv.clinique.adresse ? ` — ${rdv.clinique.adresse}` : ''}
                </p>
                {rdv.motif && (
                    <p className="text-muted-foreground">Motif : {rdv.motif}</p>
                )}
            </div>
            <div className="flex flex-col items-start gap-2 sm:items-end">
                <StatutBadge rdv={rdv} vue={vue} />
                {actions}
            </div>
        </li>
    );
}
