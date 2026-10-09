import { Form, Head } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { login } from '@/routes';
import { verify } from '@/routes/activation';

export default function ActivationVerify() {
    return (
        <>
            <Head title="Activer mon compte" />

            <Form {...verify.form()} className="flex flex-col gap-6">
                {({ processing, errors }) => (
                    <>
                        <div
                            role="alert"
                            aria-live="polite"
                            className={
                                errors.code
                                    ? 'rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive'
                                    : 'sr-only'
                            }
                        >
                            {errors.code}
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="record_number">
                                Numéro de dossier
                            </Label>
                            <Input
                                id="record_number"
                                name="record_number"
                                required
                                autoFocus
                                autoComplete="off"
                                placeholder="ML-000123"
                                className="uppercase"
                                aria-describedby="record_number_hint"
                            />
                            <p
                                id="record_number_hint"
                                className="text-xs text-muted-foreground"
                            >
                                Il figure sur le document remis à l’accueil de
                                votre clinique.
                            </p>
                            <InputError message={errors.record_number} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="birth_date">
                                Date de naissance
                            </Label>
                            <Input
                                id="birth_date"
                                name="birth_date"
                                type="date"
                                required
                                autoComplete="bday"
                            />
                            <InputError message={errors.birth_date} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="code">Code d’activation</Label>
                            <Input
                                id="code"
                                name="code"
                                required
                                autoComplete="one-time-code"
                                inputMode="text"
                                maxLength={11}
                                placeholder="XXXXX-XXXXX"
                                className="font-mono tracking-widest uppercase"
                                aria-describedby="code_hint"
                            />
                            <p
                                id="code_hint"
                                className="text-xs text-muted-foreground"
                            >
                                Code à usage unique, valable 7 jours.
                            </p>
                        </div>

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                        >
                            {processing && (
                                <LoaderCircle className="h-4 w-4 animate-spin" />
                            )}
                            Vérifier mon dossier
                        </Button>
                    </>
                )}
            </Form>

            <p className="text-center text-sm text-muted-foreground">
                Vous avez déjà un compte ?{' '}
                <TextLink href={login()}>Se connecter</TextLink>
            </p>
        </>
    );
}

ActivationVerify.layout = {
    title: 'Activer mon compte',
    description:
        'Étape 1 sur 2 : confirmez votre dossier avec le code remis par votre clinique.',
};
