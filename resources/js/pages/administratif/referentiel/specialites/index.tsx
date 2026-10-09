import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import SpecialiteController from '@/actions/App/Http/Controllers/Referentiel/SpecialiteController';
import InputError from '@/components/input-error';
import ReferentielLayout from '@/components/medlink/referentiel-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Specialite = {
    id: number;
    libelle: string;
    duree_minutes: number;
    active: boolean;
};

function SpecialiteDialog({ specialite }: { specialite?: Specialite }) {
    const [open, setOpen] = useState(false);
    const form = specialite
        ? SpecialiteController.update.form(specialite.id)
        : SpecialiteController.store.form();

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                {specialite ? (
                    <Button variant="ghost" size="sm">
                        Modifier
                        <span className="sr-only"> {specialite.libelle}</span>
                    </Button>
                ) : (
                    <Button>Ajouter une spécialité</Button>
                )}
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {specialite
                            ? `Modifier ${specialite.libelle}`
                            : 'Nouvelle spécialité'}
                    </DialogTitle>
                    <DialogDescription>
                        La durée découpe les plages des praticiens en créneaux.
                        Elle s’applique à tous les praticiens de la spécialité.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...form}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="libelle">Libellé</Label>
                                <Input
                                    id="libelle"
                                    name="libelle"
                                    defaultValue={specialite?.libelle}
                                    maxLength={120}
                                    required
                                />
                                <InputError message={errors.libelle} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="duree_minutes">
                                    Durée d’une consultation (minutes)
                                </Label>
                                <Input
                                    id="duree_minutes"
                                    name="duree_minutes"
                                    type="number"
                                    min={10}
                                    max={120}
                                    step={5}
                                    defaultValue={
                                        specialite?.duree_minutes ?? 20
                                    }
                                    className="w-32"
                                    required
                                />
                                <InputError message={errors.duree_minutes} />
                            </div>
                            <div className="flex items-center gap-3">
                                <Checkbox
                                    id="active"
                                    name="active"
                                    defaultChecked={specialite?.active ?? true}
                                />
                                <Label htmlFor="active">
                                    Spécialité active
                                </Label>
                            </div>
                            <DialogFooter>
                                <Button disabled={processing}>
                                    {specialite
                                        ? 'Enregistrer la spécialité'
                                        : 'Ajouter la spécialité'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function SpecialitesIndex({
    specialites,
}: {
    specialites: Specialite[];
}) {
    return (
        <>
            <Head title="Spécialités" />
            <ReferentielLayout current="specialites">
                <div className="flex justify-end">
                    <SpecialiteDialog />
                </div>
                <ul className="divide-y rounded-lg border">
                    {specialites.map((specialite) => (
                        <li
                            key={specialite.id}
                            className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3"
                        >
                            <p className="flex-1 font-medium">
                                {specialite.libelle}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {specialite.duree_minutes} min par consultation
                            </p>
                            {!specialite.active && (
                                <Badge variant="secondary">Désactivée</Badge>
                            )}
                            <SpecialiteDialog specialite={specialite} />
                        </li>
                    ))}
                </ul>
            </ReferentielLayout>
        </>
    );
}
