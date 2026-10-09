import { Head, Link } from '@inertiajs/react';
import ClinicNetworkMap from '@/components/medlink/clinic-network-map';
import PublicShell from '@/components/medlink/public-shell';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';

type WelcomeProps = {
    clinics: string[];
    specialties: string[];
};

function frenchList(items: string[]): string {
    return items.length < 2
        ? items.join('')
        : `${items.slice(0, -1).join(', ')} et ${items[items.length - 1]}`;
}

const activationSteps = [
    {
        title: 'Recevez votre code en clinique',
        text: "À l'accueil, après vérification de votre identité, on vous remet un code d'activation valable 7 jours.",
    },
    {
        title: 'Confirmez votre dossier',
        text: 'Saisissez votre numéro de dossier, votre date de naissance et le code reçu.',
    },
    {
        title: 'Choisissez vos identifiants',
        text: 'Indiquez votre adresse email et un mot de passe robuste, puis confirmez votre adresse.',
    },
];

const guarantees = [
    {
        title: 'Données chiffrées',
        text: 'Votre identité et vos documents sont chiffrés dans nos bases.',
    },
    {
        title: 'Hébergées en Tunisie',
        text: 'Les données de santé ne quittent pas le territoire tunisien.',
    },
    {
        title: 'Chaque accès est tracé',
        text: 'Vous pourrez voir qui a consulté votre dossier, et quand.',
    },
];

export default function Welcome({ clinics, specialties }: WelcomeProps) {
    return (
        <PublicShell>
            <Head title="Rendez-vous et résultats en ligne" />

            <section className="relative overflow-hidden">
                <div className="mx-auto grid max-w-6xl items-center gap-10 px-4 py-14 sm:px-6 lg:grid-cols-[1.15fr_1fr] lg:py-20">
                    <div className="max-w-xl">
                        <h1 className="font-display text-4xl leading-[1.08] font-bold tracking-tight text-primary sm:text-5xl">
                            Vos rendez-vous et vos résultats médicaux, en ligne
                            et protégés.
                        </h1>
                        <p className="mt-6 text-lg leading-relaxed text-muted-foreground">
                            MedLink relie les cliniques de {frenchList(clinics)}
                            . Prenez rendez-vous sans attendre le standard et
                            consultez vos résultats dès que votre médecin les
                            publie.
                        </p>
                        <div className="mt-8 flex flex-wrap gap-3">
                            <Button asChild size="lg">
                                <Link href={login()}>Se connecter</Link>
                            </Button>
                            <Button asChild size="lg" variant="outline">
                                <Link href="/activation">
                                    Activer mon compte
                                </Link>
                            </Button>
                        </div>
                    </div>

                    <ClinicNetworkMap className="mx-auto w-full max-w-sm lg:max-w-md" />
                </div>
            </section>

            <section
                aria-labelledby="activation-title"
                className="border-y border-border bg-card"
            >
                <div className="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:px-6 lg:grid-cols-[1fr_2fr]">
                    <div>
                        <h2
                            id="activation-title"
                            className="font-display text-2xl font-semibold text-primary"
                        >
                            Activer votre compte
                        </h2>
                        <p className="mt-3 text-muted-foreground">
                            Pour protéger vos données, un compte ne peut être
                            créé qu'à partir d'un dossier vérifié en clinique.
                        </p>
                    </div>
                    <ol className="grid gap-8 sm:grid-cols-3">
                        {activationSteps.map((step, index) => (
                            <li
                                key={step.title}
                                className="border-s-2 border-accent-cyan ps-4"
                            >
                                <span
                                    className="font-display text-3xl font-light text-link"
                                    aria-hidden="true"
                                >
                                    {index + 1}
                                </span>
                                <h3 className="mt-2 font-semibold">
                                    {step.title}
                                </h3>
                                <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                                    {step.text}
                                </p>
                            </li>
                        ))}
                    </ol>
                </div>
            </section>

            <section aria-labelledby="network-title">
                <div className="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:px-6 lg:grid-cols-2">
                    <div>
                        <h2
                            id="network-title"
                            className="font-display text-2xl font-semibold text-primary"
                        >
                            Trois cliniques, un seul dossier
                        </h2>
                        <dl className="mt-6 grid grid-cols-[auto_1fr] gap-x-6 gap-y-3">
                            <dt className="font-semibold">Cliniques</dt>
                            <dd className="text-muted-foreground">
                                {frenchList(clinics)}
                            </dd>
                            <dt className="font-semibold">Spécialités</dt>
                            <dd className="text-muted-foreground">
                                {frenchList(specialties)}
                            </dd>
                        </dl>
                    </div>
                    <ul className="grid gap-6">
                        {guarantees.map((item) => (
                            <li key={item.title} className="flex gap-4">
                                <span
                                    aria-hidden="true"
                                    className="mt-2 size-2.5 shrink-0 rounded-full bg-accent-cyan ring-4 ring-accent-cyan/20"
                                />
                                <div>
                                    <h3 className="font-semibold">
                                        {item.title}
                                    </h3>
                                    <p className="text-sm text-muted-foreground">
                                        {item.text}
                                    </p>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>
            </section>
        </PublicShell>
    );
}
