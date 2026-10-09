import { Form, Head } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { privacy } from '@/routes';
import { complete } from '@/routes/activation';

type Props = {
    consentVersion: string;
    passwordRules: string;
};

export default function ActivationCreateAccount({
    consentVersion,
    passwordRules,
}: Props) {
    return (
        <>
            <Head title="Créer mes identifiants" />

            <Form
                {...complete.form()}
                resetOnError={['password', 'password_confirmation']}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="email">Adresse email</Label>
                            <Input
                                id="email"
                                name="email"
                                type="email"
                                required
                                autoFocus
                                autoComplete="email"
                                placeholder="prenom.nom@exemple.tn"
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Mot de passe</Label>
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
                                Confirmer le mot de passe
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                required
                                autoComplete="new-password"
                            />
                        </div>

                        <div className="grid gap-2">
                            <div className="flex items-start gap-3">
                                <Checkbox
                                    id="consent"
                                    name="consent"
                                    value="1"
                                    required
                                    className="mt-0.5"
                                />
                                <Label
                                    htmlFor="consent"
                                    className="leading-snug font-normal"
                                >
                                    J’ai lu la{' '}
                                    <TextLink
                                        href={privacy()}
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        politique de confidentialité
                                    </TextLink>{' '}
                                    (version {consentVersion}) et j’accepte le
                                    traitement de mes données de santé par
                                    MedLink.
                                </Label>
                            </div>
                            <InputError message={errors.consent} />
                        </div>

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                        >
                            {processing && (
                                <LoaderCircle className="h-4 w-4 animate-spin" />
                            )}
                            Créer mon compte
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

ActivationCreateAccount.layout = {
    title: 'Créer mes identifiants',
    description:
        'Étape 2 sur 2 : choisissez votre adresse email et votre mot de passe.',
};
