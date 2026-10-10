import { Link } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { formatMoment } from '@/lib/dates';
import { show } from '@/routes/praticien/rendez-vous';
import type { ConflitRendezVous } from '@/types/rendez-vous';

/** PRA-03 : rendez-vous confirmés qui ne tiennent plus dans les disponibilités, à reprendre un par un. */
export default function ConflitsBandeau({
    conflits,
}: {
    conflits: ConflitRendezVous[];
}) {
    if (conflits.length === 0) {
        return null;
    }

    return (
        <Alert variant="destructive">
            <TriangleAlert />
            <AlertTitle>
                {conflits.length === 1
                    ? '1 rendez-vous est hors de vos disponibilités'
                    : `${conflits.length} rendez-vous sont hors de vos disponibilités`}
            </AlertTitle>
            <AlertDescription>
                <p>
                    Ils restent confirmés. Ouvrez-les pour les déplacer ou les
                    annuler : le patient sera prévenu.
                </p>
                <ul className="mt-1 space-y-1">
                    {conflits.map((conflit) => (
                        <li key={conflit.id}>
                            <Link
                                href={show(conflit.id)}
                                className="font-medium underline underline-offset-4"
                            >
                                <span className="inline-block first-letter:uppercase">
                                    {formatMoment(conflit.debut)}
                                </span>
                                , {conflit.cliniqueNom} : {conflit.patientNom}
                            </Link>
                        </li>
                    ))}
                </ul>
            </AlertDescription>
        </Alert>
    );
}
