import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import ManageTwoFactor from '@/components/manage-two-factor';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import { dashboard, logout } from '@/routes';

type Props = {
    enrolled: boolean;
};

export default function ForcedMfa({ enrolled }: Props) {
    const { recoveryCodesList, fetchRecoveryCodes, errors } =
        useTwoFactorAuth();
    const [saved, setSaved] = useState(false);

    return (
        <>
            <Head title="Activer la double authentification" />

            {enrolled ? (
                <div className="flex flex-col gap-6">
                    <p className="text-sm text-muted-foreground">
                        La double authentification est activée. Conservez vos
                        codes de secours en lieu sûr : ils vous permettront de
                        vous connecter si vous perdez votre téléphone.
                    </p>
                    <TwoFactorRecoveryCodes
                        recoveryCodesList={recoveryCodesList}
                        fetchRecoveryCodes={fetchRecoveryCodes}
                        errors={errors}
                    />
                    <div className="flex items-start gap-3">
                        <Checkbox
                            id="saved"
                            checked={saved}
                            onCheckedChange={(value) =>
                                setSaved(value === true)
                            }
                            className="mt-0.5"
                        />
                        <Label
                            htmlFor="saved"
                            className="leading-snug font-normal"
                        >
                            J’ai sauvegardé mes codes de secours.
                        </Label>
                    </div>
                    <Button
                        asChild={saved}
                        disabled={!saved}
                        className="w-full"
                    >
                        {saved ? (
                            <Link href={dashboard()}>
                                Continuer vers mon espace
                            </Link>
                        ) : (
                            <span>Continuer vers mon espace</span>
                        )}
                    </Button>
                </div>
            ) : (
                <ManageTwoFactor
                    canManageTwoFactor
                    requiresConfirmation
                    twoFactorEnabled={false}
                />
            )}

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

ForcedMfa.layout = {
    title: 'Activer la double authentification',
    description:
        'Pour protéger les dossiers des patients, la double authentification est obligatoire pour le personnel MedLink.',
};
