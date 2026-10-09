import { Link } from '@inertiajs/react';
import MedLinkLogo from '@/components/medlink/medlink-logo';
import NetworkPattern from '@/components/medlink/network-pattern';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const guarantees = [
    'Données chiffrées',
    'Hébergées en Tunisie',
    'Accès tracés',
];

export default function AuthSplitLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="grid min-h-dvh lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            <aside className="relative overflow-hidden bg-panel text-panel-foreground">
                <NetworkPattern className="absolute inset-0 h-full w-full text-accent-cyan opacity-30" />
                <div className="relative flex h-full flex-col gap-6 px-6 py-5 lg:justify-between lg:px-12 lg:py-12">
                    <Link
                        href={home()}
                        aria-label="MedLink, accueil"
                        className="self-start"
                    >
                        <MedLinkLogo tone="light" size={40} />
                    </Link>
                    <div className="hidden lg:block">
                        <p className="max-w-sm font-display text-3xl leading-tight font-light">
                            Connexion Médicale, Simplifiée et Sécurisée
                        </p>
                        <ul className="mt-8 space-y-3 text-sm">
                            {guarantees.map((item) => (
                                <li
                                    key={item}
                                    className="flex items-center gap-3"
                                >
                                    <span
                                        aria-hidden="true"
                                        className="size-2 rounded-full bg-accent-cyan"
                                    />
                                    {item}
                                </li>
                            ))}
                        </ul>
                    </div>
                </div>
            </aside>

            <div className="flex items-center justify-center px-4 py-10 sm:px-8">
                <div className="flex w-full max-w-sm flex-col gap-6">
                    <div className="flex flex-col gap-2">
                        <h1 className="font-display text-2xl font-semibold text-primary">
                            {title}
                        </h1>
                        {description && (
                            <p className="text-sm text-balance text-muted-foreground">
                                {description}
                            </p>
                        )}
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
