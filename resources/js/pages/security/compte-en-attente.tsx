import { Head, router } from '@inertiajs/react';
import { logout } from '@/routes';

export default function CompteEnAttente() {
    return (
        <>
            <Head title="Compte en attente" />

            <p className="text-sm text-muted-foreground">
                Vous pourrez vous reconnecter dès que votre rôle aura été
                attribué. En cas de doute, contactez le service informatique.
            </p>

            <button
                type="button"
                onClick={() => router.post(logout())}
                className="text-center text-sm text-muted-foreground underline-offset-4 hover:underline"
            >
                Se déconnecter
            </button>
        </>
    );
}

CompteEnAttente.layout = {
    title: 'Votre compte attend l’attribution d’un rôle',
    description:
        'Un administrateur (DSI) doit vous attribuer un rôle avant que vous puissiez utiliser MedLink.',
};
