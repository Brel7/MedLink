import { Head } from '@inertiajs/react';
import MedLinkLogo from '@/components/medlink/medlink-logo';
import { Button } from '@/components/ui/button';

const messages: Record<number, { title: string; text: string }> = {
    403: {
        title: 'Accès refusé',
        text: 'Vous n’avez pas les droits nécessaires pour afficher cette page. La tentative a été enregistrée.',
    },
    404: {
        title: 'Page introuvable',
        text: 'Cette adresse ne correspond à aucune page. Vérifiez le lien ou revenez à l’accueil.',
    },
    413: {
        title: 'Fichier trop volumineux',
        text: 'L’envoi dépasse la taille autorisée : un document du dossier ne peut pas dépasser 10 Mo. Réduisez le fichier, puis réessayez.',
    },
    419: {
        title: 'Session expirée',
        text: 'Pour votre sécurité, votre session a expiré. Reconnectez-vous pour continuer.',
    },
    422: {
        title: 'Période indisponible',
        text: 'La période demandée n’est pas disponible. L’agenda couvre les quatre dernières semaines et les huit prochaines ; les statistiques, une année au plus, avec une fin après le début.',
    },
    429: {
        title: 'Trop de tentatives',
        text: 'Vous avez effectué trop de demandes en peu de temps. Patientez quelques minutes avant de réessayer.',
    },
    500: {
        title: 'Erreur du serveur',
        text: 'Une erreur inattendue est survenue. Réessayez dans un instant ; si le problème persiste, contactez votre clinique.',
    },
    503: {
        title: 'Maintenance en cours',
        text: 'Le portail est temporairement indisponible pour maintenance. Merci de revenir plus tard.',
    },
};

export default function ErrorPage({ status }: { status: number }) {
    const message = messages[status] ?? messages[500];
    const toLogin = status === 419;

    return (
        <div className="flex min-h-dvh items-center justify-center bg-background px-4 text-foreground">
            <Head title={message.title} />
            <main className="flex max-w-md flex-col items-start gap-5">
                <MedLinkLogo size={36} />
                <p className="font-display text-5xl font-light text-link">
                    {status}
                </p>
                <h1 className="font-display text-2xl font-semibold text-primary">
                    {message.title}
                </h1>
                <p className="text-muted-foreground">{message.text}</p>
                <Button asChild>
                    <a href={toLogin ? '/login' : '/'}>
                        {toLogin ? 'Se reconnecter' : 'Retour à l’accueil'}
                    </a>
                </Button>
            </main>
        </div>
    );
}
