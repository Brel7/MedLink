import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import { update as updateRappels } from '@/routes/settings/rappels';
import { send } from '@/routes/verification';

type Props = {
    mustVerifyEmail: boolean;
    pendingEmail?: string | null;
    status?: string;
    rappelsActifs: boolean | null;
};

/** Préférence de rappel 24 h avant (PAT-09), enregistrée dès qu'on coche ou décoche. */
function Rappels({ actifs }: { actifs: boolean }) {
    const [envoi, setEnvoi] = useState(false);

    return (
        <div className="space-y-4 border-t pt-6">
            <Heading
                variant="small"
                title="Rappels"
                description="Un email la veille de chaque rendez-vous : date, heure et clinique, sans donnée médicale"
            />
            <div className="flex items-center gap-3">
                <Checkbox
                    id="rappels_actifs"
                    checked={actifs}
                    disabled={envoi}
                    onCheckedChange={(coche) =>
                        router.put(
                            updateRappels.url(),
                            { rappels_actifs: coche === true },
                            {
                                preserveScroll: true,
                                onStart: () => setEnvoi(true),
                                onFinish: () => setEnvoi(false),
                            },
                        )
                    }
                />
                <Label htmlFor="rappels_actifs">
                    Recevoir un rappel par email 24 h avant mes rendez-vous
                </Label>
            </div>
        </div>
    );
}

export default function Profile({
    mustVerifyEmail,
    pendingEmail,
    status,
    rappelsActifs,
}: Props) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Profil" />

            <h1 className="sr-only">Profil</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Profil"
                    description="Votre identité provient de votre dossier vérifié en clinique"
                />

                <dl className="grid grid-cols-[auto_1fr] gap-x-6 gap-y-3 text-sm">
                    <dt className="text-muted-foreground">Nom</dt>
                    <dd className="font-medium">{auth.user?.name}</dd>
                    <dt className="text-muted-foreground">Rôle</dt>
                    <dd className="font-medium">
                        {auth.user?.roleLabel as string}
                    </dd>
                    <dt className="text-muted-foreground">Adresse email</dt>
                    <dd className="font-medium">{auth.user?.email}</dd>
                </dl>

                {pendingEmail && (
                    <p
                        role="status"
                        className="rounded-md border border-border bg-accent px-3 py-2 text-sm"
                    >
                        Nouvelle adresse en attente de confirmation :{' '}
                        <span className="font-medium">{pendingEmail}</span>.
                    </p>
                )}

                {mustVerifyEmail && auth.user?.email_verified_at === null && (
                    <div className="text-sm text-muted-foreground">
                        Votre adresse email n’est pas vérifiée.{' '}
                        <Link
                            href={send()}
                            as="button"
                            className="font-medium text-link underline-offset-4 hover:underline"
                        >
                            Renvoyer l’email de vérification.
                        </Link>
                        {status === 'verification-link-sent' && (
                            <p className="mt-2 font-medium text-foreground">
                                Un nouveau lien de vérification a été envoyé à
                                votre adresse email.
                            </p>
                        )}
                    </div>
                )}

                <p className="text-sm text-muted-foreground">
                    Une erreur dans votre nom ? Adressez-vous à l’accueil de
                    votre clinique. Pour changer d’adresse email, rendez-vous
                    dans{' '}
                    <Link
                        href={editSecurity()}
                        className="font-medium text-link underline-offset-4 hover:underline"
                    >
                        Sécurité
                    </Link>
                    .
                </p>

                {rappelsActifs !== null && <Rappels actifs={rappelsActifs} />}
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Profil',
            href: edit(),
        },
    ],
};
