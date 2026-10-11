import { Form, Head, Link } from '@inertiajs/react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/dsi/journal';

type Entree = {
    id: number;
    quand: string;
    email: string | null;
    action: string;
    libelle: string;
    resultat: 'success' | 'denied' | 'failed';
    ip: string | null;
    sujet: string | null;
    contexte: Record<string, unknown>;
};

type Domaine = {
    value: string;
    label: string;
    actions: { value: string; label: string }[];
};

type Props = {
    entrees: {
        data: Entree[];
        prev_page_url: string | null;
        next_page_url: string | null;
        current_page: number;
        last_page: number;
        total: number;
    };
    filtres: {
        email: string;
        dossier: string;
        action: string;
        resultat: string;
        du: string;
        au: string;
    };
    domaines: Domaine[];
    resultats: { value: string; label: string }[];
};

const dateHeure = new Intl.DateTimeFormat('fr-FR', {
    dateStyle: 'short',
    timeStyle: 'medium',
    timeZone: 'Africa/Tunis',
});

const variantes: Record<Entree['resultat'], 'secondary' | 'outline'> = {
    success: 'secondary',
    denied: 'outline',
    failed: 'outline',
};

const libellesResultat: Record<Entree['resultat'], string> = {
    success: 'Réussi',
    denied: 'Refusé',
    failed: 'Échec',
};

/** Journal d’audit (DSI-02) : lecture seule ; chaque consultation est elle-même journalisée. */
export default function JournalIndex({
    entrees,
    filtres,
    domaines,
    resultats,
}: Props) {
    return (
        <>
            <Head title="Journal d’audit" />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Journal d’audit"
                    description="Lecture seule. Les dates sont à l’heure de Tunis. Votre consultation est elle-même enregistrée."
                />

                <Form
                    {...index.form()}
                    className="flex flex-wrap items-start gap-4"
                >
                    {({ errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="email">Email du compte</Label>
                                <Input
                                    id="email"
                                    name="email"
                                    defaultValue={filtres.email}
                                    className="w-56"
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="dossier">N° de dossier</Label>
                                <Input
                                    id="dossier"
                                    name="dossier"
                                    placeholder="ML-000123"
                                    defaultValue={filtres.dossier}
                                    className="w-36"
                                />
                                <InputError message={errors.dossier} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="action">Action</Label>
                                <select
                                    id="action"
                                    name="action"
                                    defaultValue={filtres.action}
                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">Toutes</option>
                                    {domaines.map((domaine) => (
                                        <optgroup
                                            key={domaine.value}
                                            label={domaine.label}
                                        >
                                            <option value={domaine.value}>
                                                Tout : {domaine.label}
                                            </option>
                                            {domaine.actions.map((action) => (
                                                <option
                                                    key={action.value}
                                                    value={action.value}
                                                >
                                                    {action.label}
                                                </option>
                                            ))}
                                        </optgroup>
                                    ))}
                                </select>
                                <InputError message={errors.action} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="resultat">Résultat</Label>
                                <select
                                    id="resultat"
                                    name="resultat"
                                    defaultValue={filtres.resultat}
                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                >
                                    <option value="">Tous</option>
                                    {resultats.map((resultat) => (
                                        <option
                                            key={resultat.value}
                                            value={resultat.value}
                                        >
                                            {resultat.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.resultat} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="du">Du</Label>
                                <Input
                                    id="du"
                                    name="du"
                                    type="date"
                                    defaultValue={filtres.du}
                                />
                                <InputError message={errors.du} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="au">Au</Label>
                                <Input
                                    id="au"
                                    name="au"
                                    type="date"
                                    defaultValue={filtres.au}
                                />
                                <InputError message={errors.au} />
                            </div>
                            <Button variant="outline" className="mt-6">
                                Filtrer
                            </Button>
                        </>
                    )}
                </Form>

                <p className="text-sm text-muted-foreground">
                    {entrees.total} entrée{entrees.total > 1 ? 's' : ''}
                </p>

                {entrees.data.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Aucune entrée ne correspond à ces critères.
                    </p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {entrees.data.map((entree) => (
                            <li
                                key={entree.id}
                                className="flex flex-col gap-1 px-4 py-3"
                            >
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span className="font-medium">
                                        {entree.libelle}
                                    </span>
                                    <Badge variant={variantes[entree.resultat]}>
                                        {libellesResultat[entree.resultat]}
                                    </Badge>
                                    <span className="font-mono text-xs text-muted-foreground">
                                        {entree.action}
                                    </span>
                                </div>
                                <p className="text-sm text-muted-foreground">
                                    {dateHeure.format(new Date(entree.quand))}
                                    {' · '}
                                    {entree.email ?? 'Aucun compte'}
                                    {entree.ip ? ` · ${entree.ip}` : ''}
                                    {entree.sujet ? ` · ${entree.sujet}` : ''}
                                </p>
                                {Object.keys(entree.contexte).length > 0 && (
                                    <p className="font-mono text-xs break-all text-muted-foreground">
                                        {JSON.stringify(entree.contexte)}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {entrees.last_page > 1 && (
                    <nav
                        aria-label="Pages"
                        className="flex items-center justify-between text-sm"
                    >
                        {entrees.prev_page_url ? (
                            <Link href={entrees.prev_page_url}>
                                Page précédente
                            </Link>
                        ) : (
                            <span />
                        )}
                        <span className="text-muted-foreground">
                            Page {entrees.current_page} sur {entrees.last_page}
                        </span>
                        {entrees.next_page_url ? (
                            <Link href={entrees.next_page_url}>
                                Page suivante
                            </Link>
                        ) : (
                            <span />
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}
