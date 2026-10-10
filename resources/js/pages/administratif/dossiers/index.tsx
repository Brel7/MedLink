import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, index } from '@/routes/administratif/dossiers';

type Props = { numero: string; introuvable: boolean };

/** Dossiers patients (ADM-04) : recherche par numéro exact ; l'identité est chiffrée, donc introuvable par nom. */
export default function DossiersIndex({ numero, introuvable }: Props) {
    return (
        <>
            <Head title="Dossiers patients" />
            <div className="flex max-w-xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Dossiers patients"
                        description="Retrouvez un dossier par son numéro, ou créez-en un après avoir contrôlé la pièce d’identité."
                    />
                    <Button asChild>
                        <Link href={create()}>Nouveau dossier</Link>
                    </Button>
                </div>

                <Form {...index.form()} className="flex items-end gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="numero">Numéro de dossier</Label>
                        <Input
                            id="numero"
                            name="numero"
                            defaultValue={numero}
                            placeholder="ML-000101"
                            className="w-48"
                            required
                        />
                    </div>
                    <Button variant="outline">Ouvrir</Button>
                </Form>

                {introuvable && (
                    <p className="text-sm text-muted-foreground" role="status">
                        Aucun dossier ne porte ce numéro.
                    </p>
                )}
            </div>
        </>
    );
}
