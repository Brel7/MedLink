import { Form, Head } from '@inertiajs/react';
import RoleController from '@/actions/App/Http/Controllers/Dsi/RoleController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ActionConfirmee from '@/components/medlink/action-confirmee';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Compte = {
    id: number;
    nom: string;
    email: string;
    role: string | null;
    roleLibelle: string | null;
    mfaActive: boolean;
    actif: boolean;
    estSoi: boolean;
    /** Le titulaire n'a pas encore remplacé son mot de passe temporaire : pas d'attribution de rôle. */
    premiereConnexionAttendue: boolean;
};

type Props = {
    comptes: Compte[];
    roles: { value: string; label: string }[];
};

/**
 * Rôles et accès (DSI-01) : un rôle par compte du personnel, réinitialisation du MFA.
 * Chaque écriture demande le code TOTP du DSI s'il n'a pas été saisi depuis 5 minutes.
 */
export default function RolesIndex({ comptes, roles }: Props) {
    return (
        <>
            <Head title="Rôles et accès" />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Rôles et accès"
                    description="Un compte du personnel a au plus un rôle. Changer un rôle ou réinitialiser le MFA ferme les sessions de la personne."
                />

                <ul className="divide-y rounded-lg border">
                    {comptes.map((compte) => (
                        <li
                            key={compte.id}
                            className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="font-medium">{compte.nom}</p>
                                <p className="text-sm text-muted-foreground">
                                    {compte.email}
                                </p>
                            </div>
                            <Badge variant="secondary">
                                {compte.roleLibelle ?? 'Sans rôle'}
                            </Badge>
                            <Badge variant="outline">
                                {compte.mfaActive
                                    ? 'MFA actif'
                                    : 'MFA à activer'}
                            </Badge>
                            {!compte.actif && (
                                <Badge variant="outline">Désactivé</Badge>
                            )}
                            {compte.premiereConnexionAttendue && (
                                <Badge
                                    variant="outline"
                                    title="Le rôle s’attribue après la première connexion du titulaire, quand il a remplacé son mot de passe temporaire."
                                >
                                    Première connexion attendue
                                </Badge>
                            )}

                            {compte.estSoi ? (
                                <p className="text-sm text-muted-foreground">
                                    Votre propre compte
                                </p>
                            ) : (
                                <div className="flex flex-wrap items-center gap-2">
                                    <Form
                                        {...RoleController.assign.form(
                                            compte.id,
                                        )}
                                        options={{ preserveScroll: true }}
                                        className="flex items-center gap-2"
                                    >
                                        {({ errors, processing }) => (
                                            <>
                                                <label
                                                    htmlFor={`role-${compte.id}`}
                                                    className="sr-only"
                                                >
                                                    Rôle de {compte.nom}
                                                </label>
                                                <select
                                                    id={`role-${compte.id}`}
                                                    name="role"
                                                    defaultValue={
                                                        compte.role ?? ''
                                                    }
                                                    required
                                                    disabled={
                                                        compte.premiereConnexionAttendue
                                                    }
                                                    className="h-8 rounded-md border bg-background px-2 text-sm"
                                                >
                                                    <option value="" disabled>
                                                        Choisir un rôle
                                                    </option>
                                                    {roles.map((role) => (
                                                        <option
                                                            key={role.value}
                                                            value={role.value}
                                                        >
                                                            {role.label}
                                                        </option>
                                                    ))}
                                                </select>
                                                <Button
                                                    size="sm"
                                                    disabled={
                                                        processing ||
                                                        compte.premiereConnexionAttendue
                                                    }
                                                >
                                                    Attribuer
                                                </Button>
                                                <InputError
                                                    message={errors.role}
                                                />
                                            </>
                                        )}
                                    </Form>
                                    {compte.role && (
                                        <ActionConfirmee
                                            libelle="Retirer le rôle"
                                            titre={`Retirer le rôle de ${compte.nom} ?`}
                                            description="Le compte n’aura plus accès qu’à la page d’attente, jusqu’à l’attribution d’un nouveau rôle. Ses sessions sont fermées."
                                            formulaire={RoleController.revoke.form(
                                                compte.id,
                                            )}
                                            destructive
                                        />
                                    )}
                                    {compte.mfaActive && (
                                        <ActionConfirmee
                                            libelle="Réinitialiser le MFA"
                                            titre={`Réinitialiser le MFA de ${compte.nom} ?`}
                                            description="Le second facteur et les codes de secours sont effacés. La personne devra enrôler un nouveau téléphone à sa prochaine connexion."
                                            formulaire={RoleController.resetMfa.form(
                                                compte.id,
                                            )}
                                            destructive
                                        />
                                    )}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}
