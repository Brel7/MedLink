import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import BandeauMaintenance from '@/components/medlink/bandeau-maintenance';
import MedLinkLogo from '@/components/medlink/medlink-logo';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, privacy } from '@/routes';

export default function PublicShell({ children }: { children: ReactNode }) {
    const { auth } = usePage().props;

    return (
        <div className="flex min-h-dvh flex-col bg-background text-foreground">
            <a
                href="#contenu"
                className="sr-only focus:not-sr-only focus:absolute focus:start-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-card focus:px-4 focus:py-2"
            >
                Aller au contenu
            </a>

            <BandeauMaintenance />

            <header className="border-b border-border/70 bg-card/80 backdrop-blur">
                <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                    <Link href={home()} aria-label="MedLink, accueil">
                        <MedLinkLogo size={36} />
                    </Link>
                    <nav
                        aria-label="Navigation principale"
                        className="flex items-center gap-2 sm:gap-4"
                    >
                        {auth.user ? (
                            <Button asChild>
                                <Link href={dashboard()}>Mon espace</Link>
                            </Button>
                        ) : (
                            <>
                                <Link
                                    href="/activation"
                                    className="hidden rounded-md px-2 py-1.5 text-sm font-medium text-link underline-offset-4 hover:underline sm:inline-block"
                                >
                                    Activer mon compte
                                </Link>
                                <Button asChild>
                                    <Link href={login()}>Se connecter</Link>
                                </Button>
                            </>
                        )}
                    </nav>
                </div>
            </header>

            <main id="contenu" className="flex-1">
                {children}
            </main>

            <footer className="border-t border-border bg-card">
                <div className="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-8 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div className="flex items-center gap-3">
                        <MedLinkLogo variant="shield" size={28} />
                        <p>Connexion Médicale, Simplifiée et Sécurisée</p>
                    </div>
                    <nav aria-label="Liens légaux" className="flex gap-6">
                        <Link
                            href={privacy()}
                            className="text-link underline-offset-4 hover:underline"
                        >
                            Politique de confidentialité
                        </Link>
                        <span>© {new Date().getFullYear()} MedLink</span>
                    </nav>
                </div>
            </footer>
        </div>
    );
}
