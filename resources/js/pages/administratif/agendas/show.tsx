import { Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import AgendaView from '@/components/medlink/agenda/agenda-view';
import { Label } from '@/components/ui/label';
import { todayInTunis } from '@/lib/dates';
import { show } from '@/routes/administratif/agendas';
import type { Agenda } from '@/types/agenda';

type Props = {
    praticiens: { userId: number; nom: string }[];
    selection: number | null;
    agenda: Agenda | null;
};

export default function AgendasShow({ praticiens, selection, agenda }: Props) {
    const hrefFor = (query: { vue: string; date: string }) =>
        show.url({ query: { ...query, praticien: selection ?? undefined } });

    return (
        <>
            <Head title="Agendas des praticiens" />
            <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-6">
                <Heading
                    title="Agendas des praticiens"
                    description="Consultation seule : chaque praticien gère lui-même ses disponibilités"
                />

                {praticiens.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Aucun praticien n’a encore de fiche complétée.
                    </p>
                ) : (
                    <div className="grid max-w-sm gap-2">
                        <Label htmlFor="praticien">Praticien</Label>
                        <select
                            id="praticien"
                            value={selection ?? ''}
                            onChange={(event) =>
                                router.get(
                                    show.url({
                                        query: {
                                            praticien: event.target.value,
                                            vue: agenda?.vue,
                                            date: agenda?.debut,
                                        },
                                    }),
                                    {},
                                    { preserveState: true },
                                )
                            }
                            className="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        >
                            {praticiens.map((praticien) => (
                                <option
                                    key={praticien.userId}
                                    value={praticien.userId}
                                >
                                    {praticien.nom}
                                </option>
                            ))}
                        </select>
                    </div>
                )}

                {agenda && (
                    <AgendaView
                        agenda={agenda}
                        today={todayInTunis()}
                        hrefFor={hrefFor}
                    />
                )}
            </div>
        </>
    );
}
