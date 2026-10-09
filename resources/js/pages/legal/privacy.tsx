import { Head } from '@inertiajs/react';
import PublicShell from '@/components/medlink/public-shell';

const sections = [
    {
        title: 'Responsable du traitement',
        body: 'Le réseau de cliniques MedLink (siège social à Sousse) traite vos données pour gérer vos rendez-vous et vous donner accès à vos résultats et documents médicaux.',
    },
    {
        title: 'Données collectées',
        body: 'Identité (nom, prénom, date de naissance), coordonnées (email, téléphone facultatif), rendez-vous, comptes-rendus et résultats publiés par vos praticiens, ainsi que le journal des accès à votre dossier. Nous ne collectons que les données nécessaires à ces finalités.',
    },
    {
        title: 'Protection et hébergement',
        body: "Les données de santé sont chiffrées et hébergées sur le territoire tunisien. Seuls vous et les praticiens qui vous ont reçu en consultation peuvent consulter votre dossier. Le personnel administratif et l'équipe informatique n'ont pas accès à son contenu médical.",
    },
    {
        title: 'Notifications',
        body: 'Les emails et SMS que nous envoyons ne contiennent jamais de donnée médicale : seulement la date, l’heure et la clinique de vos rendez-vous.',
    },
    {
        title: 'Durée de conservation',
        body: 'Les dossiers et journaux sont conservés pendant les durées fixées par la réglementation sanitaire. Un compte n’est jamais supprimé mais désactivé, afin de préserver la traçabilité des soins.',
    },
    {
        title: 'Vos droits',
        body: "Conformément à la loi organique n° 2004-63 relative à la protection des données à caractère personnel, vous disposez d'un droit d'accès, de rectification et d'opposition. Pour l'exercer, adressez-vous à l'accueil de votre clinique ou écrivez à confidentialite@medlink.tn.",
    },
];

export default function Privacy({ version }: { version: string }) {
    return (
        <PublicShell>
            <Head title="Politique de confidentialité" />
            <article className="mx-auto max-w-3xl px-4 py-14 sm:px-6">
                <h1 className="font-display text-3xl font-bold tracking-tight text-primary">
                    Politique de confidentialité
                </h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    Version {version}. Document fictif établi dans un cadre
                    pédagogique.
                </p>
                <div className="mt-10 space-y-8">
                    {sections.map((section) => (
                        <section key={section.title}>
                            <h2 className="font-display text-xl font-semibold">
                                {section.title}
                            </h2>
                            <p className="mt-2 leading-relaxed text-muted-foreground">
                                {section.body}
                            </p>
                        </section>
                    ))}
                </div>
            </article>
        </PublicShell>
    );
}
