import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { login, logout } from '@/routes';

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

function formatRemaining(seconds: number): string {
    const minutes = Math.floor(seconds / 60);
    const rest = seconds % 60;

    return minutes > 0
        ? `${minutes} min ${String(rest).padStart(2, '0')} s`
        : `${rest} s`;
}

/**
 * Prévient l'utilisateur avant l'expiration de sa session pour inactivité (SEC-05).
 * « Rester connecté » prolonge l'inactivité, jamais la durée absolue de 8 h.
 */
export default function SessionTimeoutDialog() {
    const { session } = usePage().props;
    const [lastActivity, setLastActivity] = useState(() => Date.now());
    const [now, setNow] = useState(() => Date.now());

    useEffect(
        () => router.on('navigate', () => setLastActivity(Date.now())),
        [],
    );

    useEffect(() => {
        const timer = window.setInterval(() => setNow(Date.now()), 1000);

        return () => window.clearInterval(timer);
    }, []);

    const remaining = session
        ? Math.max(
              0,
              Math.round(session.idleSeconds - (now - lastActivity) / 1000),
          )
        : Infinity;
    const open = session !== null && remaining <= session.warningSeconds;

    useEffect(() => {
        if (session && remaining === 0) {
            router.visit(login());
        }
    }, [session, remaining]);

    const stayConnected = useCallback(async () => {
        const response = await fetch('/session/ping', {
            method: 'POST',
            headers: {
                'X-XSRF-TOKEN': xsrfToken(),
                Accept: 'application/json',
            },
            credentials: 'same-origin',
        });

        if (response.status === 204) {
            setLastActivity(Date.now());
        } else {
            router.visit(login());
        }
    }, []);

    if (!session) {
        return null;
    }

    return (
        <Dialog open={open}>
            <DialogContent
                className="sm:max-w-md"
                onEscapeKeyDown={(event) => event.preventDefault()}
                onPointerDownOutside={(event) => event.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>Votre session va expirer</DialogTitle>
                    <DialogDescription>
                        Pour protéger vos données, vous serez déconnecté dans{' '}
                        <span
                            className="font-semibold text-foreground"
                            aria-live="polite"
                        >
                            {formatRemaining(remaining)}
                        </span>{' '}
                        sans activité.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2">
                    <Button
                        variant="outline"
                        onClick={() => router.post(logout())}
                    >
                        Se déconnecter
                    </Button>
                    <Button onClick={() => void stayConnected()} autoFocus>
                        Rester connecté
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
