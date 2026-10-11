import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import Heading from '@/components/heading';
import { formatMoment } from '@/lib/dates';
import { show } from '@/routes/praticien/patients';
import type { PatientSuivi } from '@/types/dossier';

/** « Mes patients » (PRA-04) : les patients reçus ou attendus en consultation. */
export default function MesPatients({
    patients,
    fiche,
}: {
    patients: PatientSuivi[];
    fiche: boolean;
}) {
    return (
        <>
            <Head title="Mes patients" />
            <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-6">
                <Heading
                    title="Mes patients"
                    description="Les patients avec qui vous avez au moins un rendez-vous non annulé, à venir ou passé. Chaque ouverture de dossier est enregistrée."
                />

                {!fiche ? (
                    <p
                        role="status"
                        className="rounded-md border bg-accent px-4 py-3 text-sm"
                    >
                        Votre fiche praticien n’est pas encore complétée par
                        l’administration : vos patients apparaîtront dès qu’une
                        spécialité et des cliniques vous seront attribuées.
                    </p>
                ) : patients.length === 0 ? (
                    <p className="rounded-lg border p-6 text-sm text-muted-foreground">
                        Aucun patient pour le moment : un dossier s’ouvre dès
                        qu’un patient prend rendez-vous avec vous.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {patients.map((patient) => (
                            <li key={patient.id}>
                                <Link
                                    href={show(patient.id)}
                                    className="flex items-center gap-4 px-4 py-3 hover:bg-muted/40 focus-visible:bg-muted/40"
                                >
                                    <div className="min-w-0 flex-1">
                                        <p className="font-medium">
                                            {patient.nom}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            Dossier {patient.dossier}
                                        </p>
                                    </div>
                                    <dl className="hidden text-right text-sm sm:block">
                                        {patient.prochain && (
                                            <div>
                                                <dt className="inline text-muted-foreground">
                                                    Prochain :{' '}
                                                </dt>
                                                <dd className="inline">
                                                    {formatMoment(
                                                        patient.prochain,
                                                    )}
                                                </dd>
                                            </div>
                                        )}
                                        {patient.dernier && (
                                            <div>
                                                <dt className="inline text-muted-foreground">
                                                    Dernier :{' '}
                                                </dt>
                                                <dd className="inline">
                                                    {formatMoment(
                                                        patient.dernier,
                                                    )}
                                                </dd>
                                            </div>
                                        )}
                                    </dl>
                                    <ChevronRight className="size-4 text-muted-foreground" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
