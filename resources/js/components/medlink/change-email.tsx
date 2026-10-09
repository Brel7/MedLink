import { Form, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** Changement d'adresse email : effectif seulement après confirmation sur la nouvelle adresse. */
export default function ChangeEmail({
    pendingEmail,
}: {
    pendingEmail?: string | null;
}) {
    const { auth } = usePage().props;

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Adresse email"
                description="Le changement ne prend effet qu’après confirmation depuis la nouvelle adresse"
            />

            <p className="text-sm">
                <span className="text-muted-foreground">Actuelle : </span>
                <span className="font-medium">{auth.user?.email}</span>
            </p>

            {pendingEmail && (
                <p
                    role="status"
                    className="rounded-md border border-border bg-accent px-3 py-2 text-sm"
                >
                    En attente de confirmation :{' '}
                    <span className="font-medium">{pendingEmail}</span>. Ouvrez
                    le lien reçu à cette adresse (valable 60 minutes).
                </p>
            )}

            <Form
                action="/settings/email"
                method="post"
                options={{ preserveScroll: true }}
                resetOnSuccess
                className="space-y-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="new_email">
                                Nouvelle adresse email
                            </Label>
                            <Input
                                id="new_email"
                                name="email"
                                type="email"
                                required
                                autoComplete="email"
                            />
                            <InputError message={errors.email} />
                        </div>
                        <Button disabled={processing}>
                            Envoyer le lien de confirmation
                        </Button>
                    </>
                )}
            </Form>
        </div>
    );
}
