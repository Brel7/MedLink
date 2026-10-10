import { Form } from '@inertiajs/react';
import { FilePenLine } from 'lucide-react';
import CompteRenduController from '@/actions/App/Http/Controllers/Praticien/CompteRenduController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

export const zoneTexte =
    'min-h-64 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

/**
 * Rédaction d'un compte-rendu (PRA-05), depuis le dossier ou depuis un rendez-vous (lien facultatif).
 * Le contenu est chiffré côté serveur ; une modification ultérieure créera une nouvelle version.
 */
export function EditeurCompteRendu({
    patientId,
    rendezVousId,
    libelle = 'Rédiger un compte-rendu',
}: {
    patientId: number;
    rendezVousId?: number;
    libelle?: string;
}) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <FilePenLine /> {libelle}
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Nouveau compte-rendu</DialogTitle>
                    <DialogDescription>
                        Visible des praticiens qui suivent ce patient, pas du
                        patient. Chaque modification sera conservée comme une
                        nouvelle version.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...CompteRenduController.store.form(patientId)}
                    className="space-y-3"
                >
                    {({ errors, processing }) => (
                        <>
                            {rendezVousId !== undefined && (
                                <input
                                    type="hidden"
                                    name="rendez_vous_id"
                                    value={rendezVousId}
                                />
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="contenu">Compte-rendu</Label>
                                <textarea
                                    id="contenu"
                                    name="contenu"
                                    required
                                    className={zoneTexte}
                                />
                                <InputError message={errors.contenu} />
                                <InputError message={errors.rendez_vous_id} />
                            </div>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        Annuler
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    Enregistrer
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
