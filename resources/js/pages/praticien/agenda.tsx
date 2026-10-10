import { Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import AgendaView from '@/components/medlink/agenda/agenda-view';
import ConflitsBandeau from '@/components/medlink/rendez-vous/conflits-bandeau';
import { Button } from '@/components/ui/button';
import { todayInTunis } from '@/lib/dates';
import { agenda as agendaRoute } from '@/routes/praticien';
import { show as rendezVousShow } from '@/routes/praticien/rendez-vous';
import { index as disponibilites } from '@/routes/praticien/disponibilites';
import type { Agenda } from '@/types/agenda';
import type { ConflitRendezVous } from '@/types/rendez-vous';

export default function AgendaPage({
    fiche,
    agenda,
    conflits,
}: {
    fiche: boolean;
    agenda: Agenda | null;
    conflits: ConflitRendezVous[];
}) {
    return (
        <>
            <Head title="Agenda" />
            <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Agenda"
                        description="Vos créneaux sur toutes vos cliniques, avec vos absences et les fermetures"
                    />
                    {fiche && (
                        <Button variant="outline" asChild>
                            <Link href={disponibilites()}>
                                Mes disponibilités
                            </Link>
                        </Button>
                    )}
                </div>

                <ConflitsBandeau conflits={conflits} />

                {agenda === null ? (
                    <p
                        role="status"
                        className="rounded-md border bg-accent px-4 py-3 text-sm"
                    >
                        Votre fiche praticien n’est pas encore complétée par
                        l’administration : votre agenda apparaîtra dès qu’une
                        spécialité et des cliniques vous seront attribuées.
                    </p>
                ) : (
                    <AgendaView
                        agenda={agenda}
                        today={todayInTunis()}
                        hrefFor={(query) => agendaRoute.url({ query })}
                        hrefRendezVous={(id) => rendezVousShow.url(id)}
                    />
                )}
            </div>
        </>
    );
}
