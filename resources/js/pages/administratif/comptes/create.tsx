import { Form, Head, Link } from '@inertiajs/react';
import CompteController from '@/actions/App/Http/Controllers/Administratif/CompteController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/administratif/comptes';

/** Nouveau compte du personnel (ADM-02) : créé sans rôle, le DSI l'attribue ensuite. */
export default function CompteCreate() {
    return (
        <>
            <Head title="Nouveau compte" />
            <div className="flex max-w-xl flex-col gap-6 p-4">
                <Heading
                    title="Nouveau compte du personnel"
                    description="Le compte est créé sans rôle : un administrateur (DSI) devra lui attribuer un rôle avant qu’il puisse servir."
                />

                <Form {...CompteController.store.form()} className="grid gap-6">
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Nom et prénom</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    maxLength={255}
                                    autoComplete="off"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Adresse email</Label>
                                <Input
                                    id="email"
                                    name="email"
                                    type="email"
                                    required
                                    maxLength={255}
                                    autoComplete="off"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="flex items-center gap-4">
                                <Button disabled={processing}>
                                    Créer le compte
                                </Button>
                                <Link
                                    href={index()}
                                    className="text-sm text-muted-foreground underline-offset-4 hover:underline"
                                >
                                    Annuler
                                </Link>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
