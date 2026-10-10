import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            session: { idleSeconds: number; warningSeconds: number } | null;
            /** Compteur de la cloche, pour le personnel seulement. */
            notifications: { nonLues: number } | null;
            /** Prochaine maintenance annoncée (dates ISO 8601 à l'heure de Tunis), ou null. */
            maintenance: { debut: string; fin: string; message: string } | null;
            [key: string]: unknown;
        };
    }
}
