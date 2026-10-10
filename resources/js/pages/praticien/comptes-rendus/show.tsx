import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import CompteRenduController from '@/actions/App/Http/Controllers/Praticien/CompteRenduController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { zoneTexte } from '@/components/medlink/dossier/editeur-compte-rendu';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { formatMoment } from '@/lib/dates';
import { show as dossier } from '@/routes/praticien/patients';

type CompteRendu = {
    id: number;
    patient: { id: number; nom: string; dossier: string };
    auteur: string;
    contenu: string;
    version: number;
    date: string;
    modifiable: boolean;
};

type Version = { numero: number; date: string; contenu: string };

/** Compte-rendu (PRA-05) : dernière version pour les praticiens du patient ; historique pour l'auteur (RG-10). */
export default function CompteRenduPage({
    compteRendu: cr,
    versions,
}: {
    compteRendu: CompteRendu;
    versions: Version[] | null;
}) {
    const [edition, setEdition] = useState(false);

    return (
        <>
            <Head title="Compte-rendu" />
            <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-6">
                <Button variant="ghost" size="sm" asChild>
                    <Link href={dossier(cr.patient.id)}>
                        <ArrowLeft /> Dossier de {cr.patient.nom}
                    </Link>
                </Button>
                <Heading
                    title="Compte-rendu de consultation"
                    description={`${cr.auteur} · version ${cr.version} du ${formatMoment(cr.date)}`}
                />

                {edition ? (
                    <Form
                        {...CompteRenduController.update.form(cr.id)}
                        onSuccess={() => setEdition(false)}
                        className="space-y-3"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="contenu">
                                        Nouvelle version
                                    </Label>
                                    <textarea
                                        id="contenu"
                                        name="contenu"
                                        required
                                        defaultValue={cr.contenu}
                                        className={zoneTexte}
                                    />
                                    <InputError message={errors.contenu} />
                                </div>
                                <div className="flex gap-2">
                                    <Button disabled={processing}>
                                        Enregistrer la version {cr.version + 1}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setEdition(false)}
                                    >
                                        Annuler
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                ) : (
                    <article className="space-y-4">
                        <p className="rounded-lg border p-5 text-sm leading-relaxed whitespace-pre-line">
                            {cr.contenu}
                        </p>
                        {cr.modifiable && (
                            <Button onClick={() => setEdition(true)}>
                                Modifier
                            </Button>
                        )}
                    </article>
                )}

                {versions && versions.length > 1 && (
                    <section className="space-y-3">
                        <h2 className="text-lg font-semibold">
                            Versions précédentes
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Visibles de vous seul. Une version n’est jamais
                            modifiée ni supprimée.
                        </p>
                        <ol className="space-y-3">
                            {versions.slice(1).map((v) => (
                                <li
                                    key={v.numero}
                                    className="rounded-lg border p-4"
                                >
                                    <p className="text-sm text-muted-foreground first-letter:uppercase">
                                        Version {v.numero} ·{' '}
                                        {formatMoment(v.date)}
                                    </p>
                                    <p className="mt-2 text-sm whitespace-pre-line">
                                        {v.contenu}
                                    </p>
                                </li>
                            ))}
                        </ol>
                    </section>
                )}
            </div>
        </>
    );
}
