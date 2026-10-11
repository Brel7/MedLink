import { Form } from '@inertiajs/react';
import { useState } from 'react';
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

type Props = {
    /** Texte du bouton qui ouvre la confirmation, repris sur le bouton qui confirme. */
    libelle: string;
    titre: string;
    description: string;
    formulaire: {
        action: string;
        method: 'get' | 'post' | 'put' | 'patch' | 'delete';
    };
    destructive?: boolean;
};

/** Action du back-office confirmée dans une fenêtre, avant d'être envoyée au serveur. */
export default function ActionConfirmee({
    libelle,
    titre,
    description,
    formulaire,
    destructive = false,
}: Props) {
    const [ouvert, setOuvert] = useState(false);

    return (
        <Dialog open={ouvert} onOpenChange={setOuvert}>
            <DialogTrigger asChild>
                <Button size="sm" variant="outline">
                    {libelle}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{titre}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <Form
                    {...formulaire}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOuvert(false)}
                >
                    {({ processing, errors }) => (
                        <>
                            {/* Un refus du serveur (état du compte changé depuis l'affichage) reste dans la fenêtre. */}
                            {Object.values(errors).map((message) => (
                                <InputError
                                    key={message}
                                    message={message}
                                    className="mb-4"
                                />
                            ))}
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="outline">
                                        Annuler
                                    </Button>
                                </DialogClose>
                                <Button
                                    variant={
                                        destructive ? 'destructive' : 'default'
                                    }
                                    disabled={processing}
                                >
                                    {libelle}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
