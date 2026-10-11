import { Form, Head, Link } from '@inertiajs/react';
import CompteController from '@/actions/App/Http/Controllers/Administratif/CompteController';
import Heading from '@/components/heading';
import ActionConfirmee from '@/components/medlink/action-confirmee';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, index } from '@/routes/administratif/comptes';

type Compte = {
    id: number;
    nom: string;
    email: string;
    role: string | null;
    actif: boolean;
    verrouille: boolean;
    derniereConnexion: string | null;
    estSoi: boolean;
    /** Faux pour un patient ou un membre du personnel sans second facteur : réinitialisation par email. */
    motDePasseTemporaire: boolean;
};

type Props = {
    comptes: {
        data: Compte[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
    };
    filtres: { recherche: string; role: string; statut: string };
    roles: { value: string; label: string }[];
};

const dateHeure = new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Africa/Tunis',
});

/** Comptes (ADM-02) : création, désactivation sans suppression, mot de passe temporaire. */
export default function ComptesIndex({ comptes, filtres, roles }: Props) {
    return (
        <>
            <Head title="Comptes" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Comptes"
                        description="Aucun compte n’est jamais supprimé : il est désactivé."
                    />
                    <Button asChild>
                        <Link href={create()}>Nouveau compte</Link>
                    </Button>
                </div>

                <Form
                    {...index.form()}
                    className="flex flex-wrap items-end gap-4"
                >
                    <div className="grid gap-2">
                        <Label htmlFor="recherche">Nom ou email</Label>
                        <Input
                            id="recherche"
                            name="recherche"
                            defaultValue={filtres.recherche}
                            className="w-64"
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="role">Rôle</Label>
                        <select
                            id="role"
                            name="role"
                            defaultValue={filtres.role}
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">Tous</option>
                            <option value="aucun">Sans rôle</option>
                            {roles.map((role) => (
                                <option key={role.value} value={role.value}>
                                    {role.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="statut">Statut</Label>
                        <select
                            id="statut"
                            name="statut"
                            defaultValue={filtres.statut}
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">Tous</option>
                            <option value="active">Actifs</option>
                            <option value="disabled">Désactivés</option>
                        </select>
                    </div>
                    <Button variant="outline">Filtrer</Button>
                </Form>

                {comptes.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Aucun compte ne correspond à ces critères.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {comptes.data.map((compte) => (
                            <li
                                key={compte.id}
                                className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3"
                            >
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium">{compte.nom}</p>
                                    <p className="text-sm text-muted-foreground">
                                        {compte.email} ·{' '}
                                        {compte.derniereConnexion
                                            ? `dernière connexion le ${dateHeure.format(new Date(compte.derniereConnexion))}`
                                            : 'jamais connecté'}
                                    </p>
                                </div>
                                <Badge variant="secondary">
                                    {compte.role ?? 'Sans rôle'}
                                </Badge>
                                {!compte.actif && (
                                    <Badge variant="outline">Désactivé</Badge>
                                )}
                                {compte.verrouille && (
                                    <Badge variant="outline">Verrouillé</Badge>
                                )}
                                {!compte.estSoi && (
                                    <div className="flex flex-wrap gap-2">
                                        {compte.motDePasseTemporaire && (
                                            <ActionConfirmee
                                                libelle="Nouveau mot de passe"
                                                titre={`Nouveau mot de passe temporaire pour ${compte.nom} ?`}
                                                description="L’ancien mot de passe cesse de fonctionner, le compte est déverrouillé et toutes ses sessions sont fermées."
                                                formulaire={CompteController.temporaryPassword.form(
                                                    compte.id,
                                                )}
                                            />
                                        )}
                                        {compte.actif ? (
                                            <ActionConfirmee
                                                libelle="Désactiver"
                                                titre={`Désactiver le compte de ${compte.nom} ?`}
                                                description="Le compte ne pourra plus se connecter et ses sessions sont fermées tout de suite. Il n’est pas supprimé et pourra être réactivé."
                                                formulaire={CompteController.deactivate.form(
                                                    compte.id,
                                                )}
                                                destructive
                                            />
                                        ) : (
                                            <ActionConfirmee
                                                libelle="Réactiver"
                                                titre={`Réactiver le compte de ${compte.nom} ?`}
                                                description="Le compte pourra de nouveau se connecter avec son mot de passe actuel."
                                                formulaire={CompteController.reactivate.form(
                                                    compte.id,
                                                )}
                                            />
                                        )}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {comptes.last_page > 1 && (
                    <nav
                        aria-label="Pages"
                        className="flex items-center justify-between text-sm"
                    >
                        {comptes.prev_page_url ? (
                            <Link href={comptes.prev_page_url}>
                                Page précédente
                            </Link>
                        ) : (
                            <span />
                        )}
                        <span className="text-muted-foreground">
                            Page {comptes.current_page} sur {comptes.last_page}
                        </span>
                        {comptes.next_page_url ? (
                            <Link href={comptes.next_page_url}>
                                Page suivante
                            </Link>
                        ) : (
                            <span />
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}
