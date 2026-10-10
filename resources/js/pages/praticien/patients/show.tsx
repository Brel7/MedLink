import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ReactNode } from 'react';
import Heading from '@/components/heading';
import {
    ActionsDocument,
    DepotDocument,
} from '@/components/medlink/dossier/depot-document';
import { EditeurCompteRendu } from '@/components/medlink/dossier/editeur-compte-rendu';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatMoment } from '@/lib/dates';
import { show as compteRendu } from '@/routes/praticien/comptes-rendus';
import { index } from '@/routes/praticien/patients';
import type { Dossier, EtatDocument } from '@/types/dossier';

const STATUTS = {
    confirme: 'Confirmé',
    annule: 'Annulé',
    non_honore: 'Non honoré',
} as const;

const ETATS: Record<EtatDocument, string> = {
    depose: 'Déposé, non publié',
    publie: 'Publié au patient',
    retire: 'Retiré',
};

function Section({
    titre,
    vide,
    estVide,
    action,
    children,
}: {
    titre: string;
    vide: string;
    estVide: boolean;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">{titre}</h2>
                {action}
            </div>
            {estVide ? (
                <p className="rounded-lg border p-4 text-sm text-muted-foreground">
                    {vide}
                </p>
            ) : (
                children
            )}
        </section>
    );
}

/** Dossier du patient (PRA-04) : rendez-vous, comptes-rendus et documents. */
export default function DossierPatient({
    patient,
    rendezVous,
    comptesRendus,
    documents,
}: Dossier) {
    return (
        <>
            <Head title={`Dossier ${patient.dossier}`} />
            <div className="mx-auto w-full max-w-5xl space-y-8 px-4 py-6">
                <Button variant="ghost" size="sm" asChild>
                    <Link href={index()}>
                        <ArrowLeft /> Mes patients
                    </Link>
                </Button>
                <Heading
                    title={patient.nom}
                    description={`Dossier ${patient.dossier}${patient.naissance ? ` · né(e) le ${new Date(patient.naissance).toLocaleDateString('fr-FR')}` : ''}`}
                />

                <Section
                    titre="Rendez-vous avec vous"
                    vide="Aucun rendez-vous."
                    estVide={rendezVous.length === 0}
                >
                    <ul className="divide-y rounded-lg border text-sm">
                        {rendezVous.map((rdv) => (
                            <li
                                key={rdv.id}
                                className="flex flex-wrap items-center justify-between gap-2 px-4 py-2"
                            >
                                <span className="first-letter:uppercase">
                                    {formatMoment(rdv.debut)}, clinique{' '}
                                    {rdv.clinique}
                                </span>
                                <Badge variant="secondary">
                                    {STATUTS[rdv.statut]}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section
                    titre="Comptes-rendus"
                    vide="Aucun compte-rendu pour ce patient."
                    estVide={comptesRendus.length === 0}
                    action={<EditeurCompteRendu patientId={patient.id} />}
                >
                    <ul className="space-y-3">
                        {comptesRendus.map((cr) => (
                            <li key={cr.id} className="rounded-lg border p-4">
                                <p className="text-sm text-muted-foreground">
                                    {cr.auteur} ·{' '}
                                    <span className="first-letter:uppercase">
                                        {formatMoment(cr.date)}
                                    </span>
                                    {cr.version > 1 &&
                                        ` · version ${cr.version}`}
                                </p>
                                <p className="mt-2 text-sm whitespace-pre-line">
                                    {cr.extrait}
                                </p>
                                <Link
                                    href={compteRendu(cr.id)}
                                    className="mt-2 inline-block text-sm font-medium underline-offset-4 hover:underline"
                                >
                                    {cr.modifiable
                                        ? 'Lire et modifier'
                                        : 'Lire'}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </Section>

                <Section
                    titre="Résultats et documents"
                    vide="Aucun document dans ce dossier."
                    estVide={documents.length === 0}
                    action={<DepotDocument patientId={patient.id} />}
                >
                    <ul className="divide-y rounded-lg border text-sm">
                        {documents.map((doc) => (
                            <li
                                key={doc.id}
                                className="flex flex-wrap items-center justify-between gap-2 px-4 py-3"
                            >
                                <div>
                                    <p className="font-medium">{doc.titre}</p>
                                    <p className="text-muted-foreground">
                                        {doc.type === 'resultat'
                                            ? 'Résultat d’examen'
                                            : 'Document'}{' '}
                                        · {doc.format.toUpperCase()} ·{' '}
                                        {doc.auteur}
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge
                                        variant={
                                            doc.etat === 'publie'
                                                ? 'default'
                                                : 'secondary'
                                        }
                                    >
                                        {ETATS[doc.etat]}
                                    </Badge>
                                    <ActionsDocument document={doc} />
                                </div>
                            </li>
                        ))}
                    </ul>
                </Section>
            </div>
        </>
    );
}
