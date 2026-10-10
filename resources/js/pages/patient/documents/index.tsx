import { Head } from '@inertiajs/react';
import { Download, FileText } from 'lucide-react';
import DocumentController from '@/actions/App/Http/Controllers/Patient/DocumentController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { formatLongDate } from '@/lib/dates';

type DocumentPatient = {
    id: number;
    titre: string;
    type: 'resultat' | 'document';
    format: 'pdf' | 'jpeg' | 'png';
    date: string | null;
    praticien: string;
};

/** Mes résultats (PAT-08) : documents publiés par les praticiens, du plus récent au plus ancien. */
export default function MesResultats({
    documents,
}: {
    documents: DocumentPatient[];
}) {
    return (
        <>
            <Head title="Mes résultats" />
            <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-6">
                <Heading
                    title="Mes résultats"
                    description="Les résultats d’examens et documents que vos praticiens ont publiés pour vous"
                />

                {documents.length === 0 ? (
                    <p className="rounded-lg border p-4 text-sm text-muted-foreground">
                        Aucun document publié pour le moment.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {documents.map((doc) => (
                            <li
                                key={doc.id}
                                className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                            >
                                <div className="flex items-start gap-3">
                                    <FileText
                                        aria-hidden="true"
                                        className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                                    />
                                    <div>
                                        <p className="font-medium">
                                            {doc.titre}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {doc.type === 'resultat'
                                                ? 'Résultat d’examen'
                                                : 'Document'}
                                            {doc.date &&
                                                `, publié le ${formatLongDate(doc.date.slice(0, 10))}`}{' '}
                                            par {doc.praticien}
                                        </p>
                                    </div>
                                </div>
                                <Button size="sm" variant="outline" asChild>
                                    <a
                                        href={DocumentController.download.url(
                                            doc.id,
                                        )}
                                    >
                                        <Download /> Télécharger (
                                        {doc.format.toUpperCase()})
                                    </a>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
