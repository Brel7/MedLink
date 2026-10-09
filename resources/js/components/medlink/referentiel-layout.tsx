import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import Heading from '@/components/heading';
import { cn } from '@/lib/utils';
import { index as cliniques } from '@/routes/administratif/referentiel/cliniques';
import { index as praticiens } from '@/routes/administratif/referentiel/praticiens';
import { index as specialites } from '@/routes/administratif/referentiel/specialites';

export type ReferentielSection = 'cliniques' | 'specialites' | 'praticiens';

const sections: { key: ReferentielSection; title: string; href: string }[] = [
    { key: 'cliniques', title: 'Cliniques', href: cliniques.url() },
    { key: 'specialites', title: 'Spécialités', href: specialites.url() },
    { key: 'praticiens', title: 'Praticiens', href: praticiens.url() },
];

/** Cadre commun des pages du référentiel (ADM-03) : titre et onglets de navigation. */
export default function ReferentielLayout({
    current,
    children,
}: {
    current: ReferentielSection;
    children: ReactNode;
}) {
    return (
        <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-6">
            <Heading
                title="Référentiel"
                description="Les cliniques, les spécialités et les praticiens qui alimentent la prise de rendez-vous"
            />

            <nav aria-label="Sections du référentiel" className="border-b">
                <ul className="-mb-px flex gap-4">
                    {sections.map((section) => (
                        <li key={section.key}>
                            <Link
                                href={section.href}
                                aria-current={
                                    section.key === current ? 'page' : undefined
                                }
                                className={cn(
                                    'inline-block border-b-2 px-1 pb-2 text-sm font-medium transition-colors',
                                    section.key === current
                                        ? 'border-primary text-foreground'
                                        : 'border-transparent text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {section.title}
                            </Link>
                        </li>
                    ))}
                </ul>
            </nav>

            {children}
        </div>
    );
}
