import { Link } from '@inertiajs/react';
import { CalendarClock, FileText } from 'lucide-react';
import RoleDashboard from '@/components/medlink/role-dashboard';
import { formatMoment } from '@/lib/dates';
import { index as mesResultats } from '@/routes/patient/documents';
import { index as mesRendezVous } from '@/routes/patient/rendez-vous';

type ProchainRendezVous = {
    id: number;
    debut: string;
    cliniqueNom: string;
    praticienNom: string;
} | null;

export default function Dashboard({
    displayName,
    prochainRendezVous,
    nouveauxDocuments,
}: {
    displayName: string;
    prochainRendezVous: ProchainRendezVous;
    nouveauxDocuments: number;
}) {
    return (
        <RoleDashboard role="patient" displayName={displayName}>
            <section
                aria-labelledby="prochain-rdv"
                className="flex items-start gap-4 rounded-lg border border-border bg-card p-5"
            >
                <CalendarClock
                    aria-hidden="true"
                    className="mt-0.5 size-6 shrink-0 text-link"
                />
                <div className="flex flex-col gap-1">
                    <h2 id="prochain-rdv" className="font-semibold">
                        Prochain rendez-vous
                    </h2>
                    <p className="text-sm text-muted-foreground first-letter:uppercase">
                        {prochainRendezVous
                            ? `${formatMoment(prochainRendezVous.debut)} avec ${prochainRendezVous.praticienNom}, clinique ${prochainRendezVous.cliniqueNom}`
                            : 'Aucun rendez-vous à venir.'}
                    </p>
                    <Link
                        href={mesRendezVous()}
                        className="w-fit text-sm font-medium text-link underline-offset-4 hover:underline"
                    >
                        Voir mes rendez-vous
                    </Link>
                </div>
            </section>
            <section
                aria-labelledby="nouveaux-documents"
                className="flex items-start gap-4 rounded-lg border border-border bg-card p-5"
            >
                <FileText
                    aria-hidden="true"
                    className="mt-0.5 size-6 shrink-0 text-link"
                />
                <div className="flex flex-col gap-1">
                    <h2 id="nouveaux-documents" className="font-semibold">
                        Mes résultats
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {nouveauxDocuments === 0
                            ? 'Aucun nouveau document.'
                            : nouveauxDocuments === 1
                              ? '1 nouveau document à consulter.'
                              : `${nouveauxDocuments} nouveaux documents à consulter.`}
                    </p>
                    <Link
                        href={mesResultats()}
                        className="w-fit text-sm font-medium text-link underline-offset-4 hover:underline"
                    >
                        Voir mes résultats
                    </Link>
                </div>
            </section>
        </RoleDashboard>
    );
}
