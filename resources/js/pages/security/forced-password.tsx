import { Form, Head, router } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { logout } from '@/routes';

export default function ForcedPassword({
    passwordRules,
}: {
    passwordRules: string;
}) {
    return (
        <>
            <Head title="Choisir un nouveau mot de passe" />

            <Form
                action="/securite/mot-de-passe-obligatoire"
                method="put"
                resetOnError
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="current_password">
                                Mot de passe temporaire
                            </Label>
                            <PasswordInput
                                id="current_password"
                                name="current_password"
                                required
                                autoFocus
                                autoComplete="current-password"
                            />
                            <InputError message={errors.current_password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">
                                Nouveau mot de passe
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                aria-describedby="password_hint"
                            />
                            <p
                                id="password_hint"
                                className="text-xs text-muted-foreground"
                            >
                                Au moins 12 caractères, avec majuscules,
                                minuscules, chiffres et symboles.
                            </p>
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Confirmer le nouveau mot de passe
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                required
                                autoComplete="new-password"
                            />
                        </div>

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                        >
                            {processing && (
                                <LoaderCircle className="h-4 w-4 animate-spin" />
                            )}
                            Enregistrer mon mot de passe
                        </Button>
                    </>
                )}
            </Form>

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

ForcedPassword.layout = {
    title: 'Choisir un nouveau mot de passe',
    description:
        'Votre compte a été créé avec un mot de passe temporaire. Remplacez-le avant de continuer.',
};
