import { Form } from '@inertiajs/react';
import { Download, FileUp } from 'lucide-react';
import { useState } from 'react';
import DocumentController from '@/actions/App/Http/Controllers/Praticien/DocumentController';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { DocumentDossier } from '@/types/dossier';

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

/**
 * Dépôt d'un résultat ou d'un document (PRA-06). Le fichier est contrôlé (vrai format, taille,
 * antivirus) puis chiffré côté serveur ; il reste invisible du patient jusqu'à sa publication.
 */
export function DepotDocument({ patientId }: { patientId: number }) {
    const [ouvert, setOuvert] = useState(false);

    return (
        <Dialog open={ouvert} onOpenChange={setOuvert}>
            <DialogTrigger asChild>
                <Button variant="outline">
                    <FileUp /> Déposer un document
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Nouveau document</DialogTitle>
                    <DialogDescription>
                        Le patient ne le verra qu’après sa publication. Il
                        recevra alors un message sans le titre du document.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...DocumentController.store.form(patientId)}
                    onSuccess={() => setOuvert(false)}
                    className="space-y-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="titre">Titre</Label>
                                <Input
                                    id="titre"
                                    name="titre"
                                    required
                                    maxLength={150}
                                    placeholder="Bilan sanguin du 3 octobre"
                                />
                                <InputError message={errors.titre} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="type">Type</Label>
                                <select
                                    id="type"
                                    name="type"
                                    defaultValue="resultat"
                                    className={selectClass}
                                >
                                    <option value="resultat">
                                        Résultat d’examen
                                    </option>
                                    <option value="document">Document</option>
                                </select>
                                <InputError message={errors.type} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="fichier">Fichier</Label>
                                <Input
                                    id="fichier"
                                    name="fichier"
                                    type="file"
                                    required
                                    accept="application/pdf,image/jpeg,image/png"
                                />
                                <p className="text-sm text-muted-foreground">
                                    PDF, JPEG ou PNG, 10 Mo au plus. Chaque
                                    fichier est analysé par l’antivirus.
                                </p>
                                <InputError message={errors.fichier} />
                            </div>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        Annuler
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    {processing
                                        ? 'Analyse en cours…'
                                        : 'Déposer'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/** Confirmation d'une publication ou d'un retrait, réservés à l'auteur du document. */
function Confirmation({
    document,
    action,
}: {
    document: DocumentDossier;
    action: 'publier' | 'retirer';
}) {
    const [ouvert, setOuvert] = useState(false);
    const publier = action === 'publier';

    return (
        <Dialog open={ouvert} onOpenChange={setOuvert}>
            <DialogTrigger asChild>
                <Button size="sm" variant={publier ? 'default' : 'outline'}>
                    {publier ? 'Publier' : 'Retirer'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {publier
                            ? 'Publier ce document au patient ?'
                            : 'Retirer ce document ?'}
                    </DialogTitle>
                    <DialogDescription>
                        {publier
                            ? `« ${document.titre} » apparaîtra dans l’espace du patient, qui recevra un message neutre.`
                            : `« ${document.titre} » disparaîtra de l’espace du patient. Il reste conservé dans le dossier.`}
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...(publier
                        ? DocumentController.publish.form(document.id)
                        : DocumentController.withdraw.form(document.id))}
                    onSuccess={() => setOuvert(false)}
                >
                    {({ processing }) => (
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button type="button" variant="outline">
                                    Annuler
                                </Button>
                            </DialogClose>
                            <Button
                                variant={publier ? 'default' : 'destructive'}
                                disabled={processing}
                            >
                                {publier ? 'Publier' : 'Retirer'}
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/** Actions sur un document du dossier : télécharger pour tous, publier pour l'auteur, retirer pour tout praticien du patient. */
export function ActionsDocument({ document }: { document: DocumentDossier }) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            <Button size="sm" variant="ghost" asChild>
                <a href={DocumentController.download.url(document.id)}>
                    <Download /> Télécharger
                </a>
            </Button>
            {document.actions && document.etat === 'depose' && (
                <Confirmation document={document} action="publier" />
            )}
            {document.retirable && (
                <Confirmation document={document} action="retirer" />
            )}
        </div>
    );
}
