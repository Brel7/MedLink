<?php

namespace Database\Seeders;

use App\Dossier\AntivirusIndisponible;
use App\Dossier\DepotDocument;
use App\Enums\TypeDocument;
use App\Models\CompteRendu;
use App\Models\CompteRenduVersion;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Dossier médical de démonstration (données fictives) pour le patient de démo : un compte-rendu de
 * Dr Ben Ali en deux versions, un PDF publié et une image déposée non publiée. Les fichiers passent
 * par le vrai dépôt (format, antivirus, coffre chiffré) : sans antivirus joignable, ils ne sont pas
 * créés. Sans effet si le dossier a déjà un compte-rendu ou un document.
 */
class DossierDemoSeeder extends Seeder
{
    private const VERSIONS = [
        "Motif : toux sèche depuis dix jours, sans fièvre.\nExamen : auscultation pulmonaire normale.\nConduite : bilan sanguin prescrit, contrôle dans deux semaines.",
        "Motif : toux sèche depuis dix jours, sans fièvre.\nExamen : auscultation pulmonaire normale.\nConduite : bilan sanguin prescrit, contrôle dans deux semaines.\nComplément : bilan sanguin sans anomalie, toux en voie de résolution.",
    ];

    public function run(DepotDocument $depot): void
    {
        $patient = User::where('email', 'patient@demo.medlink.tn')->first()?->patient;
        $benali = User::where('email', 'dr.benali@demo.medlink.tn')->first()?->praticien;

        if ($patient === null || $benali === null || $patient->comptesRendus()->exists() || $patient->documents()->exists()) {
            return;
        }

        $compteRendu = CompteRendu::create(['patient_id' => $patient->id, 'praticien_id' => $benali->id]);
        foreach (self::VERSIONS as $indice => $contenu) {
            CompteRenduVersion::create(['compte_rendu_id' => $compteRendu->id, 'numero' => $indice + 1, 'contenu' => $contenu]);
        }

        try {
            $bilan = $depot->deposer($patient, $benali, 'Bilan sanguin', TypeDocument::Resultat,
                UploadedFile::fake()->createWithContent('bilan-sanguin.pdf', $this->pdf('Bilan sanguin - donnees fictives')));
            $bilan->update(['publie_le' => now()]);

            $depot->deposer($patient, $benali, 'Radiographie thoracique', TypeDocument::Resultat,
                UploadedFile::fake()->createWithContent('radio.png', $this->png(240, 160)));
        } catch (AntivirusIndisponible|ValidationException $e) {
            $this->command->warn('Documents de démonstration non créés : '.$e->getMessage().' (démarrez le service clamav puis relancez ce seeder).');
        }
    }

    /** PDF d'une page avec une ligne de texte, construit à la main (aucune dépendance). */
    private function pdf(string $texte): string
    {
        $flux = "BT /F1 18 Tf 72 720 Td ({$texte}) Tj ET";
        $objets = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($flux)." >>\nstream\n{$flux}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $positions = [];
        foreach ($objets as $numero => $objet) {
            $positions[] = strlen($pdf);
            $pdf .= ($numero + 1)." 0 obj\n{$objet}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objets) + 1)."\n0000000000 65535 f \n";
        foreach ($positions as $position) {
            $pdf .= sprintf("%010d 00000 n \n", $position);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objets) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** Image PNG en niveaux de gris (dégradé), construite sans extension GD. */
    private function png(int $largeur, int $hauteur): string
    {
        $lignes = '';
        for ($y = 0; $y < $hauteur; $y++) {
            $lignes .= "\0";
            for ($x = 0; $x < $largeur; $x++) {
                $lignes .= chr((int) (40 + 160 * (1 - abs($x - $largeur / 2) / ($largeur / 2)) * (1 - $y / $hauteur / 2)));
            }
        }

        $bloc = fn (string $type, string $donnees) => pack('N', strlen($donnees)).$type.$donnees.pack('N', crc32($type.$donnees));

        return "\x89PNG\r\n\x1A\n"
            .$bloc('IHDR', pack('NNCCCCC', $largeur, $hauteur, 8, 0, 0, 0, 0))
            .$bloc('IDAT', (string) gzcompress($lignes))
            .$bloc('IEND', '');
    }
}
