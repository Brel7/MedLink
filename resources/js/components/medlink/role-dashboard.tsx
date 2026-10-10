import { Head, Link, usePage } from '@inertiajs/react';
import { ShieldAlert, ShieldCheck } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import type { RoleName } from '@/lib/role-navigation';
import { roleModules } from '@/lib/role-navigation';
import { edit as editSecurity } from '@/routes/security';

type Props = {
    role: RoleName;
    displayName: string;
    /** Encarts propres à l'espace (par exemple le prochain rendez-vous du patient). */
    children?: React.ReactNode;
};

export default function RoleDashboard({ role, displayName, children }: Props) {
    const { auth } = usePage().props;
    const twoFactor = Boolean(auth.user?.two_factor_enabled);

    return (
        <>
            <Head title="Accueil" />
            <div className="mx-auto flex w-full max-w-5xl flex-col gap-10 p-4 sm:p-8">
                <header className="flex flex-col gap-3">
                    <Badge variant="secondary" className="w-fit">
                        {auth.user?.roleLabel as string}
                    </Badge>
                    <h1 className="font-display text-3xl font-semibold text-primary">
                        Bonjour {displayName}
                    </h1>
                    <p className="max-w-2xl text-muted-foreground">
                        Votre espace MedLink est prêt. Les modules ci-dessous
                        seront ouverts au fil des prochaines livraisons.
                    </p>
                </header>

                {children}

                <section
                    aria-labelledby="security-status"
                    className="flex items-start gap-4 rounded-lg border border-border bg-card p-5"
                >
                    {twoFactor ? (
                        <ShieldCheck
                            aria-hidden="true"
                            className="mt-0.5 size-6 shrink-0 text-link"
                        />
                    ) : (
                        <ShieldAlert
                            aria-hidden="true"
                            className="mt-0.5 size-6 shrink-0 text-destructive"
                        />
                    )}
                    <div className="flex flex-col gap-1">
                        <h2 id="security-status" className="font-semibold">
                            {twoFactor
                                ? 'Double authentification activée'
                                : 'Double authentification désactivée'}
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {twoFactor
                                ? 'Un code de votre application d’authentification est demandé à chaque connexion.'
                                : 'Vos résultats médicaux sont sensibles : activez un second facteur pour mieux protéger votre compte.'}
                        </p>
                        <Link
                            href={editSecurity()}
                            className="w-fit text-sm font-medium text-link underline-offset-4 hover:underline"
                        >
                            Gérer la sécurité de mon compte
                        </Link>
                    </div>
                </section>

                <section
                    aria-labelledby="modules-title"
                    className="flex flex-col gap-4"
                >
                    <h2
                        id="modules-title"
                        className="font-display text-xl font-semibold"
                    >
                        Votre espace
                    </h2>
                    <ul className="grid gap-x-8 gap-y-6 sm:grid-cols-3">
                        {roleModules[role].map((module) => (
                            <li
                                key={module.title}
                                className="flex flex-col gap-2 border-t-2 border-accent-cyan pt-4"
                            >
                                <module.icon
                                    aria-hidden="true"
                                    className="size-5 text-link"
                                />
                                <h3 className="font-semibold">
                                    {module.href ? (
                                        <Link
                                            href={module.href}
                                            className="text-link underline-offset-4 hover:underline"
                                        >
                                            {module.title}
                                        </Link>
                                    ) : (
                                        module.title
                                    )}
                                </h3>
                                <p className="text-sm text-muted-foreground">
                                    {module.description}
                                </p>
                                {!module.href && (
                                    <Badge
                                        variant="secondary"
                                        className="self-start"
                                    >
                                        Bientôt disponible
                                    </Badge>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </>
    );
}
