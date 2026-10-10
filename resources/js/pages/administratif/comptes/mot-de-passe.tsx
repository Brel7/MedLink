import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { index } from '@/routes/administratif/comptes';

type Props = {
    compte: { nom: string; email: string };
    motDePasse: string;
};

/** Affichage unique du mot de passe temporaire (ADM-02) : il n'est conservé nulle part en clair. */
export default function MotDePasseTemporaire({ compte, motDePasse }: Props) {
    return (
        <>
            <Head title="Mot de passe temporaire" />
            <div className="flex max-w-xl flex-col gap-6 p-4">
                <Heading
                    title="Mot de passe temporaire"
                    description={`${compte.nom} (${compte.email})`}
                />

                <Alert>
                    <AlertTitle>
                        Mot de passe temporaire, à remettre en main propre. Il
                        ne sera plus affiché.
                    </AlertTitle>
                    <AlertDescription>
                        La personne devra le remplacer à sa première connexion.
                    </AlertDescription>
                </Alert>

                <p
                    className="rounded-lg border bg-muted px-4 py-3 text-center font-mono text-xl tracking-wider select-all"
                    aria-label="Mot de passe temporaire"
                >
                    {motDePasse}
                </p>

                <Link
                    href={index()}
                    className="text-sm font-medium text-link underline-offset-4 hover:underline"
                >
                    Retour aux comptes
                </Link>
            </div>
        </>
    );
}
