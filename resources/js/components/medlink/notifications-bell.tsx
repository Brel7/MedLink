import { router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatMoment } from '@/lib/dates';
import { index, read } from '@/routes/notifications';

type Notification = {
    id: string;
    data: { type: string; message: string; rendezVousId?: number };
    lue: boolean;
    date: string;
};

/** Cloche du personnel (PRA-07, PRA-03) : la liste est chargée à l'ouverture, marquée lue à la fermeture. */
export default function NotificationsBell() {
    const { notifications } = usePage().props;
    const [liste, setListe] = useState<Notification[] | null>(null);

    if (notifications === null) {
        return null;
    }

    const nonLues = notifications.nonLues;

    const onOpenChange = (open: boolean) => {
        if (open) {
            fetch(index.url(), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            })
                .then((reponse) => reponse.json())
                .then(setListe)
                .catch(() => setListe([]));
        } else if (nonLues > 0) {
            router.post(
                read.url(),
                {},
                { preserveScroll: true, preserveState: true },
            );
        }
    };

    return (
        <DropdownMenu onOpenChange={onOpenChange}>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative"
                    aria-label={
                        nonLues > 0
                            ? `${nonLues} notification${nonLues > 1 ? 's' : ''} non lue${nonLues > 1 ? 's' : ''}`
                            : 'Notifications'
                    }
                >
                    <Bell />
                    {nonLues > 0 && (
                        <span className="absolute -top-0.5 -right-0.5 flex min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] leading-4 font-semibold text-white">
                            {nonLues > 9 ? '9+' : nonLues}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="w-96 max-w-[calc(100vw-2rem)]"
            >
                <DropdownMenuLabel>Notifications</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {liste === null ? (
                    <p className="px-2 py-3 text-sm text-muted-foreground">
                        Chargement…
                    </p>
                ) : liste.length === 0 ? (
                    <p className="px-2 py-3 text-sm text-muted-foreground">
                        Aucune notification.
                    </p>
                ) : (
                    <ul className="max-h-96 overflow-y-auto">
                        {liste.map((n) => (
                            <li
                                key={n.id}
                                className="flex gap-2 rounded-sm px-2 py-2 text-sm"
                            >
                                <span
                                    aria-hidden
                                    className={`mt-1.5 size-2 shrink-0 rounded-full ${n.lue ? 'bg-transparent' : 'bg-link'}`}
                                />
                                <div className="space-y-0.5">
                                    <p>{n.data.message}</p>
                                    <p className="text-xs text-muted-foreground first-letter:uppercase">
                                        {formatMoment(n.date)}
                                        {!n.lue && (
                                            <span className="sr-only">
                                                {' '}
                                                (non lue)
                                            </span>
                                        )}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
