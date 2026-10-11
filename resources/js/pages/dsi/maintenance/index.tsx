import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import MaintenanceController from '@/actions/App/Http/Controllers/Dsi/MaintenanceController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ActionConfirmee from '@/components/medlink/action-confirmee';
import { texteMaintenance } from '@/components/medlink/bandeau-maintenance';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type MaintenanceAnnoncee = {
    id: number;
    debut: string;
    fin: string;
    message: string;
};

type Props = {
    maintenances: MaintenanceAnnoncee[];
    preavisHeures: number;
    messageMax: number;
};

/**
 * Maintenance annoncée (SEC-09) : le début est au moins {preavisHeures} h après l'annonce.
 * Les heures saisies sont celles de Tunis ; le bandeau s'affiche pour tous dès l'annonce.
 */
export default function MaintenanceIndex({
    maintenances,
    preavisHeures,
    messageMax,
}: Props) {
    const [message, setMessage] = useState('');

    return (
        <>
            <Head title="Maintenance" />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Maintenance"
                    description={`Une maintenance est annoncée au moins ${preavisHeures} h à l’avance. Le bandeau s’affiche pour tous, page de connexion comprise, jusqu’à la fin.`}
                />

                <section aria-labelledby="annoncer" className="max-w-xl">
                    <h3 id="annoncer" className="mb-3 text-base font-medium">
                        Annoncer une maintenance
                    </h3>
                    <Form
                        {...MaintenanceController.store.form()}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        onSuccess={() => setMessage('')}
                        className="flex flex-col gap-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="debut">
                                        Début (heure de Tunis)
                                    </Label>
                                    <Input
                                        id="debut"
                                        name="debut"
                                        type="datetime-local"
                                        required
                                    />
                                    <InputError message={errors.debut} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="fin">
                                        Fin (heure de Tunis)
                                    </Label>
                                    <Input
                                        id="fin"
                                        name="fin"
                                        type="datetime-local"
                                        required
                                    />
                                    <InputError message={errors.fin} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="message">Message</Label>
                                    <Input
                                        id="message"
                                        name="message"
                                        maxLength={messageMax}
                                        value={message}
                                        onChange={(event) =>
                                            setMessage(event.target.value)
                                        }
                                        aria-describedby="message-aide"
                                        required
                                    />
                                    <p
                                        id="message-aide"
                                        className="text-xs text-muted-foreground"
                                    >
                                        {message.length} / {messageMax}{' '}
                                        caractères. Ne mentionnez aucune donnée
                                        personnelle.
                                    </p>
                                    <InputError message={errors.message} />
                                </div>
                                <div>
                                    <Button disabled={processing}>
                                        Annoncer
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </section>

                <section aria-labelledby="annoncees">
                    <h3 id="annoncees" className="mb-3 text-base font-medium">
                        Maintenances annoncées
                    </h3>
                    {maintenances.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Aucune maintenance annoncée.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {maintenances.map((maintenance) => (
                                <li
                                    key={maintenance.id}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3"
                                >
                                    <p className="min-w-0 flex-1 text-sm break-words">
                                        {texteMaintenance(maintenance)}
                                    </p>
                                    <ActionConfirmee
                                        libelle="Annuler"
                                        titre="Annuler cette maintenance ?"
                                        description="Le bandeau disparaît pour tous les utilisateurs."
                                        formulaire={MaintenanceController.cancel.form(
                                            maintenance.id,
                                        )}
                                        destructive
                                    />
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}
