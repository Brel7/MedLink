// Captures d’écran authentifiées via le Chrome DevTools Protocol. À lancer sous Windows (Node 22 + Chrome) :
//   node scripts/captures-authentifiees.mjs <dossier-de-sortie> <série>
//   séries : socle, referentiel, disponibilites, agenda, rendez-vous-a, rendez-vous-b, rendez-vous-c,
//   rendez-vous-deplacement, listes-sombres, dossier-a, dossier-b, dossier-c,
//   back-office-a, back-office-b, back-office-c, back-office-d, recette (avec MEDLINK_BASE)
import { spawn } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const CHROME = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
// Recette : MEDLINK_BASE=https://medlink.localhost:8443 (certificat de l'autorité mkcert reconnu par Windows).
const BASE = process.env.MEDLINK_BASE ?? 'http://localhost:8088';
const OUT = process.argv[2];
const SET = process.argv[3] ?? 'socle';
const PASSWORD = 'Demo-MedLink-2026!';
const SECRET = 'JBSWY3DPEHPK3PXP';
mkdirSync(OUT, { recursive: true });

function totp(secret) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    let bits = '';
    for (const c of secret)
        bits += alphabet.indexOf(c).toString(2).padStart(5, '0');
    const key = Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)));
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
    const h = createHmac('sha1', key).update(counter).digest();
    const o = h[h.length - 1] & 0xf;
    return String((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000).padStart(
        6,
        '0',
    );
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function session(name, port, scenario, scheme = 'light') {
    // Profil Chrome dans le dossier temporaire local : rapide, et jamais laissé dans le dossier des captures.
    const profile = join(tmpdir(), `medlink-captures-${name}`);
    const chrome = spawn(CHROME, [
        '--headless=new',
        '--disable-gpu',
        '--hide-scrollbars',
        `--remote-debugging-port=${port}`,
        `--user-data-dir=${profile}`,
        '--window-size=1440,900',
        'about:blank',
    ]);
    let targets;
    for (let i = 0; i < 50; i++) {
        try {
            targets = await (
                await fetch(`http://127.0.0.1:${port}/json/list`)
            ).json();
            break;
        } catch {
            await sleep(200);
        }
    }
    const ws = new WebSocket(
        targets.find((t) => t.type === 'page').webSocketDebuggerUrl,
    );
    await new Promise((r) => ws.addEventListener('open', r));
    let id = 0;
    const pending = new Map();
    const listeners = [];
    ws.addEventListener('message', (e) => {
        const msg = JSON.parse(e.data);
        if (msg.id && pending.has(msg.id)) {
            pending.get(msg.id)(msg.result);
            pending.delete(msg.id);
        } else listeners.forEach((l) => l(msg));
    });
    const send = (method, params = {}) =>
        new Promise((r) => {
            const i = ++id;
            pending.set(i, r);
            ws.send(JSON.stringify({ id: i, method, params }));
        });
    await send('Page.enable');
    await send('Emulation.setDeviceMetricsOverride', {
        width: 1440,
        height: 900,
        deviceScaleFactor: 1,
        mobile: false,
    });
    await send('Emulation.setEmulatedMedia', {
        features: [{ name: 'prefers-color-scheme', value: scheme }],
    });

    const page = {
        async go(path) {
            await send('Page.navigate', { url: BASE + path });
            await sleep(3500);
        },
        async fill(selector, value) {
            await send('Runtime.evaluate', {
                expression: `(() => { const el = document.querySelector(${JSON.stringify(selector)});
                const setter = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value').set;
                setter.call(el, ${JSON.stringify(value)}); el.dispatchEvent(new Event('input', { bubbles: true })); })()`,
            });
        },
        async submit() {
            await send('Runtime.evaluate', {
                expression: `document.querySelector('form button[type=submit], form button:not([type])').click()`,
            });
            await sleep(4000);
        },
        async url() {
            return (
                await send('Runtime.evaluate', {
                    expression: 'location.pathname',
                    returnByValue: true,
                })
            ).result.value;
        },
        async shot(file) {
            const { data } = await send('Page.captureScreenshot', {
                format: 'png',
            });
            writeFileSync(join(OUT, file), Buffer.from(data, 'base64'));
            console.log(`  ✓ ${file}  (${await page.url()})`);
        },
        /** Capture de la page entière (hauteur du document), puis retour à la fenêtre de 1440 × 900. */
        async shotFull(file) {
            const hauteur = await page.eval(
                'Math.max(document.documentElement.scrollHeight, document.body.scrollHeight)',
            );
            await send('Emulation.setDeviceMetricsOverride', {
                width: 1440,
                height: Math.min(Math.max(900, hauteur), 4000),
                deviceScaleFactor: 1,
                mobile: false,
            });
            await sleep(1500);
            await page.shot(file);
            await send('Emulation.setDeviceMetricsOverride', {
                width: 1440,
                height: 900,
                deviceScaleFactor: 1,
                mobile: false,
            });
        },
        /** Remplace le texte d'un secret affiché une fois (mot de passe, code) avant la capture ; `motif` : caractères masqués. */
        async mask(selector, motif = '.') {
            await send('Runtime.evaluate', {
                expression: `(() => { const el = document.querySelector(${JSON.stringify(selector)});
                if (el) el.textContent = el.textContent.trim().replace(new RegExp(${JSON.stringify(motif)}, 'g'), '•'); })()`,
            });
        },
        async eval(expression) {
            return (
                await send('Runtime.evaluate', {
                    expression,
                    returnByValue: true,
                })
            ).result.value;
        },
        /** Suit le lien dont le texte contient `text` (navigation Inertia). */
        async follow(text) {
            await send('Runtime.evaluate', {
                expression: `[...document.querySelectorAll('a')].find((a) => a.textContent.includes(${JSON.stringify(text)}))?.click()`,
            });
            await sleep(3500);
        },
        /** Clique le bouton dont le texte contient `text`. */
        async press(text) {
            await send('Runtime.evaluate', {
                expression: `[...document.querySelectorAll('button')].find((b) => b.textContent.includes(${JSON.stringify(text)}))?.click()`,
            });
            await sleep(2500);
        },
        /** Joint un fichier construit en mémoire au champ `selector` (comme un choix dans l'explorateur). */
        async attach(selector, name, type, base64) {
            await send('Runtime.evaluate', {
                expression: `(() => { const bytes = Uint8Array.from(atob(${JSON.stringify(base64)}), (c) => c.charCodeAt(0));
                const dt = new DataTransfer(); dt.items.add(new File([bytes], ${JSON.stringify(name)}, { type: ${JSON.stringify(type)} }));
                const el = document.querySelector(${JSON.stringify(selector)}); el.files = dt.files;
                el.dispatchEvent(new Event('change', { bubbles: true })); })()`,
            });
        },
        /** Attend qu'un élément soit affiché (premier lancement de Chrome lent sur une machine chargée). */
        /** Cache HTTP du navigateur : désactivé pour mesurer un premier chargement. */
        async cache(actif) {
            await send('Network.enable');
            await send('Network.setCacheDisabled', { cacheDisabled: !actif });
        },
        async waitFor(selector, delai = 30000) {
            for (let t = 0; t < delai; t += 500) {
                if (
                    await page.eval(
                        `!!document.querySelector(${JSON.stringify(selector)})`,
                    )
                )
                    return;
                await sleep(500);
            }
        },
        async login(email, withTotp = false) {
            await page.go('/login');
            await page.waitFor('#email');
            await page.fill('#email', email);
            await page.fill('#password', PASSWORD);
            await page.submit();
            // Argon2id rend la vérification volontairement coûteuse : on attend de quitter /login (30 s au plus)
            // au lieu de naviguer pendant la requête, ce qui l'annulerait.
            for (let i = 0; i < 60 && (await page.url()) === '/login'; i++)
                await sleep(500);
            if (withTotp) {
                // Un code TOTP ne sert qu'une fois (anti-rejeu) : on attend une fenêtre de 30 s neuve.
                await sleep(30000 - (Date.now() % 30000) + 1000);
                await page.fill(
                    'input[name=code], input[autocomplete=one-time-code]',
                    totp(SECRET),
                );
                await page.submit();
            }
        },
    };

    try {
        await scenario(page);
    } finally {
        ws.close();
        chrome.kill();
        await sleep(1500);
        try {
            rmSync(profile, { recursive: true, force: true });
        } catch {
            /* profil encore verrouillé par Chrome : sans conséquence */
        }
    }
}

if (SET === 'socle') {
    await session('patient', 9331, async (p) => {
        await p.login('patient@demo.medlink.tn');
        await p.go('/patient');
        await p.shot('espace-patient.png');
        await p.go('/settings/profile');
        await p.shot('profil-lecture-seule.png');
    });

    await session('praticien', 9332, async (p) => {
        await p.go('/login');
        await p.fill('#email', 'dr.benali@demo.medlink.tn');
        await p.fill('#password', PASSWORD);
        await p.submit();
        await p.shot('challenge-2fa.png');
        await p.fill(
            'input[name=code], input[autocomplete=one-time-code]',
            totp(SECRET),
        );
        await p.submit();
        await p.shot('espace-praticien.png');
        await p.go('/settings/security');
        await p.fill('#password', PASSWORD);
        await p.submit();
        await p.shot('securite-compte-personnel.png');
    });

    await session('sans-mfa', 9333, async (p) => {
        await p.login('praticien.sans-mfa@demo.medlink.tn');
        await p.go('/praticien');
        await p.fill('#password', PASSWORD);
        await p.submit();
        await p.shot('mfa-obligatoire.png');
    });

    await session('temporaire', 9334, async (p) => {
        await p.login('admin.temporaire@demo.medlink.tn', true);
        await p.go('/administratif');
        await p.shot('mot-de-passe-temporaire.png');
    });

    await sleep(31000); // les comptes de démo partagent le secret TOTP : un code ne sert qu'une fois
    await session(
        'dsi',
        9335,
        async (p) => {
            await p.login('dsi@demo.medlink.tn', true);
            await p.go('/dsi');
            await p.shot('espace-dsi-sombre.png');
        },
        'dark',
    );
}

if (SET === 'referentiel') {
    await session('referentiel', 9336, async (p) => {
        await p.login('admin.sousse@demo.medlink.tn', true);
        await p.go('/administratif');
        await p.shot('accueil-administratif-referentiel.png');
        await p.go('/administratif/referentiel/cliniques');
        await p.shot('referentiel-cliniques.png');
        await p.follow('Modifier');
        await p.shot('referentiel-clinique-fermetures.png');
        await p.go('/administratif/referentiel/specialites');
        await p.shot('referentiel-specialites.png');
        await p.go('/administratif/referentiel/praticiens');
        await p.shot('referentiel-praticiens.png');
        await p.follow('Ben Ali');
        await p.shot('referentiel-fiche-praticien.png');
    });

    await sleep(31000); // un code TOTP ne sert qu'une fois
    await session(
        'referentiel-sombre',
        9337,
        async (p) => {
            await p.login('admin.sfax@demo.medlink.tn', true);
            await p.go('/administratif/referentiel/praticiens');
            await p.shot('referentiel-praticiens-sombre.png');
        },
        'dark',
    );
}

if (SET === 'disponibilites') {
    await session('disponibilites', 9338, async (p) => {
        await p.login('dr.benali@demo.medlink.tn', true);
        await p.go('/praticien/disponibilites');
        await p.shot('disponibilites-semaine-type.png');
        await p.press('Ajouter une plage');
        await p.shot('disponibilites-nouvelle-plage.png');
        await p.press('Ajouter la plage');
        await p.shot('disponibilites-chevauchement-refuse.png');
        await p.fill('#debut', '12:30');
        await p.fill('#fin', '13:30');
        await p.press('Ajouter la plage');
        await p.shot('disponibilites-trajet-refuse.png');
    });
}

if (SET === 'agenda') {
    await session('agenda', 9339, async (p) => {
        await p.login('dr.benali@demo.medlink.tn', true);
        await p.go('/praticien/agenda');
        await p.shot('agenda-semaine.png');
        await p.eval(
            `document.querySelector('[aria-label="Période suivante"]')?.click()`,
        );
        await sleep(3000);
        await p.shot('agenda-semaine-suivante.png');
        await p.press('Sousse');
        await p.shot('agenda-filtre-sans-sousse.png');
        await p.go('/praticien/agenda?vue=jour');
        await p.shot('agenda-jour.png');
    });

    await sleep(31000); // un code TOTP ne sert qu'une fois
    await session(
        'agenda-administratif',
        9340,
        async (p) => {
            await p.login('admin.sousse@demo.medlink.tn', true);
            await p.go('/administratif/agendas');
            const benali = await p.eval(
                `[...document.querySelectorAll('#praticien option')].find((o) => o.textContent.includes('Ben Ali'))?.value`,
            );
            const lundi = new Date();
            lundi.setDate(lundi.getDate() + ((8 - lundi.getDay()) % 7 || 7));
            await p.go(
                `/administratif/agendas?praticien=${benali}&date=${lundi.toISOString().slice(0, 10)}`,
            );
            await p.shot('agendas-administratif-sombre.png');
            await p.go('/administratif/referentiel/cliniques');
            await p.shot('referentiel-temps-trajet-sombre.png');
        },
        'dark',
    );
}

if (SET === 'rendez-vous-a') {
    await session('rendez-vous-a', 9341, async (p) => {
        await p.login('patient@demo.medlink.tn');
        await p.go('/patient');
        await p.shot('accueil-patient-sans-rendez-vous.png');
        await p.go('/patient/rendez-vous/nouveau');
        await p.shot('recherche-creneaux.png');
        const cardio = await p.eval(
            `[...document.querySelectorAll('#filtre-specialite option')].find((o) => o.textContent.includes('Cardiologie'))?.value`,
        );
        await p.go(`/patient/rendez-vous/nouveau?specialite=${cardio}`);
        await p.shot('recherche-creneaux-cardiologie.png');
        await p.eval(`document.querySelector('section button')?.click()`);
        await sleep(1500);
        await p.eval(`(() => { const el = document.querySelector('#motif');
            const setter = Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value').set;
            setter.call(el, 'Essoufflement à l’effort depuis deux semaines');
            el.dispatchEvent(new Event('input', { bubbles: true })); })()`);
        await sleep(500);
        await p.shot('recapitulatif-reservation.png');
        await p.press('Confirmer le rendez-vous');
        await sleep(1500);
        await p.shot('mes-rendez-vous.png');
        await p.go('/patient');
        await p.shot('accueil-patient-prochain-rendez-vous.png');
        await p.eval(`location.href = 'http://localhost:8025/view/latest'`);
        await sleep(3500);
        await p.shot('email-confirmation-mailpit.png');
    });
}

if (SET === 'rendez-vous-b') {
    await session('rendez-vous-b-patient', 9342, async (p) => {
        await p.login('patient@demo.medlink.tn');
        await p.go('/patient/rendez-vous');
        await p.shot('mes-rendez-vous-actions.png');
        await p.press('Annuler');
        await p.shot('annulation-confirmation.png');
        await p.press('Annuler le rendez-vous');
        await sleep(1500);
        await p.shot('annulation-effectuee.png');
        await p.go('/patient/rendez-vous/nouveau');
        const benali = await p.eval(
            `[...document.querySelectorAll('#filtre-praticien option')].find((o) => o.textContent.includes('Ben Ali'))?.value`,
        );
        await p.go(`/patient/rendez-vous/nouveau?praticien=${benali}`);
        await p.eval(`document.querySelector('section button')?.click()`);
        await sleep(1500);
        await p.eval(`(() => { const el = document.querySelector('#motif');
            const setter = Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value').set;
            setter.call(el, 'Renouvellement d’ordonnance');
            el.dispatchEvent(new Event('input', { bubbles: true })); })()`);
        await p.press('Confirmer le rendez-vous');
        await sleep(1500);
    });

    await session('rendez-vous-b-haddad', 9343, async (p) => {
        await p.login('dr.haddad@demo.medlink.tn', true);
        await p.go('/praticien/agenda');
        await p.eval(
            `[...document.querySelectorAll('button')].find((b) => (b.getAttribute('aria-label') ?? '').includes('notification'))?.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }))`,
        );
        await sleep(2500);
        await p.shot('cloche-praticien-annulation.png');
    });
}

// Préparé avant : un rappel envoyé (rendez-vous:rappels) et une absence de Dr Ben Ali posée sur un rendez-vous.
if (SET === 'rendez-vous-c') {
    await session('rendez-vous-c-patient', 9346, async (p) => {
        await p.login('patient@demo.medlink.tn');
        await p.go('/settings/profile');
        await p.shot('profil-preference-rappels.png');
        await p.eval(`location.href = 'http://localhost:8025/view/latest'`);
        await sleep(3500);
        await p.shot('email-rappel-mailpit.png');
    });

    await session('rendez-vous-c-benali', 9347, async (p) => {
        await p.login('dr.benali@demo.medlink.tn', true);
        await p.go('/praticien/agenda');
        await p.shot('agenda-bandeau-conflit.png');
        await p.eval(
            `[...document.querySelectorAll('button')].find((b) => (b.getAttribute('aria-label') ?? '').includes('notification'))?.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true }))`,
        );
        await sleep(2500);
        await p.shot('cloche-conflit-disponibilites.png');
        await p.go('/praticien/disponibilites');
        await p.shot('disponibilites-bandeau-conflit.png');
    });
}

// Série séparée : une troisième session Chrome dans la même série restait bloquée sur /login (comme au lot B).
if (SET === 'rendez-vous-c2') {
    await session('rendez-vous-c-profil', 9349, async (p) => {
        await p.login('patient@demo.medlink.tn');
        await p.go('/settings/profile');
        await p.shot('profil-preference-rappels.png');
    });

    await session('rendez-vous-c-standard', 9350, async (p) => {
        await p.login('admin.sousse@demo.medlink.tn', true);
        await p.go('/administratif/rendez-vous?dossier=ML-00010');
        await p.shot('standard-dossier-introuvable.png');
        await p.go('/administratif/rendez-vous?dossier=ml-000100');
        await p.shot('standard-dossier-patient.png');
        await p.follow('Prendre un rendez-vous');
        await p.shot('standard-recherche-creneaux.png');
        await p.eval(`document.querySelector('section button')?.click()`);
        await sleep(1500);
        await p.shot('standard-confirmation.png');
        await p.press('Confirmer le rendez-vous');
        await sleep(2000);
        await p.shot('standard-rendez-vous-pris.png');
    });
}

// Déplacement par le praticien : même clinique, jour férié affiché vide, fenêtre fermée après confirmation.
if (SET === 'rendez-vous-deplacement') {
    await session('rendez-vous-deplacement', 9351, async (p) => {
        await p.login('dr.benali@demo.medlink.tn', true);
        await p.go(`/praticien/rendez-vous/${process.argv[4]}?date=2026-10-15`);
        await p.shot('deplacement-meme-clinique-jour-ferie.png');
        await p.eval(
            `[...document.querySelectorAll('button[aria-label*=" avec "]')][0]?.click()`,
        );
        await sleep(1500);
        await p.shot('deplacement-confirmation.png');
        await p.press('Confirmer le déplacement');
        await sleep(2500);
        await p.shot('deplacement-effectue.png');
    });
}

// Contrôle du thème sombre : la liste déroulante native doit suivre le thème (pas de blanc sur blanc).
if (SET === 'listes-sombres') {
    await session(
        'listes-sombres',
        9352,
        async (p) => {
            await p.login('patient@demo.medlink.tn');
            await p.go('/patient/rendez-vous/nouveau');
            console.log(
                await p.eval(`(() => { const s = document.querySelector('#filtre-specialite');
                    const o = s.querySelector('option');
                    return JSON.stringify({ schema: getComputedStyle(s).colorScheme, texte: getComputedStyle(s).color,
                        optionFond: getComputedStyle(o).backgroundColor, optionTexte: getComputedStyle(o).color }); })()`),
            );
            await p.shot('liste-sombre.png');
        },
        'dark',
    );
}

// Sous-projet 4, lot A : « Mes patients », dossier, compte-rendu.
if (SET === 'dossier-a') {
    await session('dossier-a-benali', 9353, async (p) => {
        await p.login('dr.benali@demo.medlink.tn', true);
        await p.go('/praticien/patients');
        await p.shot('mes-patients.png');
        await p.eval(
            `document.querySelector('a[href*="/praticien/patients/"]')?.click()`,
        );
        await sleep(2500);
        await p.shot('dossier-patient.png');
        await p.press('Rédiger un compte-rendu');
        await sleep(1000);
        await p.eval(`(() => { const el = document.querySelector('#contenu');
            const setter = Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value').set;
            setter.call(el, 'Consultation de suivi. Tension 13/8, auscultation normale. Poursuite du traitement, contrôle dans trois mois.');
            el.dispatchEvent(new Event('input', { bubbles: true })); })()`);
        await p.shot('compte-rendu-redaction.png');
        await p.press('Enregistrer');
        await sleep(2500);
        await p.shot('compte-rendu-enregistre.png');
    });
}

if (SET === 'rendez-vous-b2') {
    await session('rendez-vous-b-benali', 9345, async (p) => {
        await p.login('dr.benali@demo.medlink.tn', true);
        await p.go('/praticien/agenda');
        await p.shot('agenda-praticien-rendez-vous.png');
        await p.eval(
            `document.querySelector('a[href*="/praticien/rendez-vous/"]')?.click()`,
        );
        await sleep(3500);
        await p.shot('detail-rendez-vous-praticien.png');
        await p.press('Annuler le rendez-vous');
        await p.shot('annulation-praticien-confirmation.png');
        await p.eval(
            `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.includes('Annuler le rendez-vous'))?.click()`,
        );
        await sleep(4000);
        await p.eval(`location.href = 'http://localhost:8025/view/latest'`);
        await sleep(3500);
        await p.shot('email-annulation-propositions.png');
    });
}

/** PDF d'une page avec une ligne de texte, lisible par tout lecteur PDF (table xref comprise). */
function pdfUnePage(texte) {
    const flux = `BT /F1 18 Tf 72 720 Td (${texte}) Tj ET`;
    const objets = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        `<< /Length ${flux.length} >>\nstream\n${flux}\nendstream`,
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    let pdf = '%PDF-1.4\n';
    const positions = objets.map((objet, i) => {
        const position = pdf.length;
        pdf += `${i + 1} 0 obj\n${objet}\nendobj\n`;
        return position;
    });
    const xref = pdf.length;
    pdf += `xref\n0 ${objets.length + 1}\n0000000000 65535 f \n`;
    pdf += positions
        .map((p) => `${String(p).padStart(10, '0')} 00000 n \n`)
        .join('');
    pdf += `trailer\n<< /Size ${objets.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`;

    return pdf;
}

// Fichiers de démonstration : un vrai PDF d'une page et un texte renommé en .pdf.
const PDF_DEMO = Buffer.from(
    pdfUnePage('Echographie abdominale - donnees fictives'),
).toString('base64');
const FAUX_PDF = Buffer.from(
    'Ceci est un simple texte renommé en .pdf',
).toString('base64');
// Fichier de test antivirus EICAR dans un vrai PDF : le format est accepté, ClamAV le bloque. Il est
// encodé ici, pour que l'antivirus de Windows (qui lit ce script) ne mette pas le script en quarantaine.
const EICAR = Buffer.from(
    'WDVPIVAlQEFQWzRcUFpYNTQoUF4pN0NDKTd9JEVJQ0FSLVNUQU5EQVJELUFOVElWSVJVUy1URVNULUZJTEUhJEgrSCo=',
    'base64',
).toString();
const PDF_EICAR = Buffer.from(
    `%PDF-1.4\n1 0 obj\n<< /Length ${EICAR.length} >>\nstream\n${EICAR}\nendstream\nendobj\n%%EOF\n`,
).toString('base64');

if (SET === 'dossier-b') {
    await session('dossier-b-benali', 9354, async (p) => {
        await p.login('dr.benali@demo.medlink.tn', true);
        await p.go('/praticien/patients');
        await p.follow('Kefi');
        await p.press('Déposer un document');
        await sleep(800);
        await p.fill('#titre', 'Échographie abdominale');
        await p.attach(
            '#fichier',
            'echographie.pdf',
            'application/pdf',
            FAUX_PDF,
        );
        // Le bouton « Déposer » de la fenêtre, pas celui qui l'ouvre (« Déposer un document »).
        const deposer = async () => {
            await p.eval(
                `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.trim() === 'Déposer')?.click()`,
            );
            await sleep(3500);
        };
        await p.shot('depot-formulaire.png');
        await deposer();
        await p.shot('depot-faux-pdf-refuse.png');
        await p.attach(
            '#fichier',
            'echographie.pdf',
            'application/pdf',
            PDF_EICAR,
        );
        await deposer();
        await p.shot('depot-virus-bloque.png');
        await p.attach(
            '#fichier',
            'echographie.pdf',
            'application/pdf',
            PDF_DEMO,
        );
        await deposer();
        await p.shot('depot-accepte.png');
        await p.eval(
            `[...document.querySelectorAll('li')].find((li) => li.textContent.includes('Échographie abdominale'))?.querySelector('button:not([disabled])')?.click()`,
        );
        await sleep(1500);
        await p.shot('publication-confirmation.png');
        await p.eval(
            `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.trim() === 'Publier')?.click()`,
        );
        await sleep(3500);
        await p.shot('document-publie.png');
        await sleep(5000);
        await p.eval(`location.href = 'http://localhost:8025/view/latest'`);
        await sleep(3500);
        await p.shot('email-document-disponible.png');
    });
}

if (SET === 'dossier-c') {
    await session('dossier-c-patient', 9355, async (p) => {
        await p.login('patient@demo.medlink.tn');
        await p.go('/patient');
        await p.shot('accueil-nouveaux-documents.png');
        await p.go('/patient/documents');
        await p.shot('mes-resultats.png');
    });
    await session(
        'dossier-c-patient-sombre',
        9356,
        async (p) => {
            await p.login('patient@demo.medlink.tn');
            await p.go('/patient/documents');
            await p.shot('mes-resultats-sombre.png');
        },
        'dark',
    );
}

/** Attend que la page affiche `chemin` (une validation peut être lente, par exemple la vérification des mots de passe compromis). */
async function attendre(p, chemin, delai = 45000) {
    for (let t = 0; t < delai && (await p.url()) !== chemin; t += 1000) {
        await sleep(1000);
    }
}

/** Date du jour à Tunis, au format AAAA-MM-JJ, décalée de `jours`. */
function dateTunis(jours = 0) {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Africa/Tunis',
    }).format(new Date(Date.now() + jours * 86400000));
}

// Sous-projet 5, lot A : comptes du personnel, dossier patient, compte en attente, rôles et ré-authentification.
// Un compte jetable est créé puis désactivé ; le mot de passe temporaire et le code d'activation sont masqués.
if (SET === 'back-office-a') {
    const suffixe = new Date().toISOString().replace(/\D/g, '').slice(4, 14);
    const email = `agent.capture-${suffixe}@demo.medlink.tn`;
    const nouveau = 'Agent-Capture-2026!MedLink';
    let temporaire = '';

    await session('bo-a-administratif', 9360, async (p) => {
        await p.login('admin.sousse@demo.medlink.tn', true);
        await p.go('/administratif/comptes');
        await p.shot('01-comptes.png');
        await p.go('/administratif/comptes/nouveau');
        await p.fill('#name', 'Agent Démonstration');
        await p.fill('#email', email);
        await p.shot('02-nouveau-compte.png');
        await p.press('Créer le compte');
        await sleep(1500);
        temporaire = await p.eval(
            `document.querySelector('[aria-label="Mot de passe temporaire"]')?.textContent.trim() ?? ''`,
        );
        await p.mask('[aria-label="Mot de passe temporaire"]');
        await p.shot('03-mot-de-passe-temporaire.png');
        // Dossier de démonstration ML-900001 : contrôle d'identité si besoin, puis émission d'un code.
        await p.go('/administratif/dossiers?numero=ML-900001');
        if (await p.eval(`!!document.querySelector('#identite_controlee')`)) {
            await p.eval(
                `document.querySelector('#identite_controlee').click()`,
            );
            await sleep(500);
            await p.press('Enregistrer le contrôle');
        }
        await p.press('Émettre un code d’activation');
        await p.eval(
            `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.includes('Émettre un code'))?.click()`,
        );
        await sleep(3500);
        await p.mask('[aria-label="Code d’activation"]', '[^-]');
        await p.shot('04-dossier-code-activation.png');
    });

    await session('bo-a-compte-en-attente', 9361, async (p) => {
        await p.go('/login');
        await p.fill('#email', email);
        await p.fill('#password', temporaire);
        await p.submit();
        await p.shot('05-mot-de-passe-a-remplacer.png');
        await p.fill('#current_password', temporaire);
        await p.fill('#password', nouveau);
        await p.fill('#password_confirmation', nouveau);
        await p.submit();
        await attendre(p, '/compte-en-attente');
        await p.shot('06-compte-en-attente.png');
    });

    await session('bo-a-dsi', 9362, async (p) => {
        await p.login('dsi@demo.medlink.tn', true);
        await p.go('/dsi/roles');
        await p.shot('07-roles-et-acces.png');
        // Attribuer un rôle sans ré-authentification récente : le DSI est renvoyé vers la saisie du code.
        await p.eval(`(() => { const li = [...document.querySelectorAll('li')].find((l) => l.textContent.includes(${JSON.stringify(email)}));
            const select = li.querySelector('select'); select.value = 'praticien';
            select.dispatchEvent(new Event('change', { bubbles: true }));
            [...li.querySelectorAll('button')].find((b) => b.textContent.includes('Attribuer')).click(); })()`);
        await sleep(3500);
        await p.shot('08-reauthentification.png');
    });

    await session('bo-a-desactivation', 9363, async (p) => {
        await p.login('admin.sousse@demo.medlink.tn', true);
        await p.go(
            `/administratif/comptes?recherche=${encodeURIComponent(email)}`,
        );
        await p.press('Désactiver');
        await p.eval(
            `[...document.querySelectorAll('[role=dialog] button')].find((b) => b.textContent.trim() === 'Désactiver')?.click()`,
        );
        await sleep(3500);
        await p.shot('09-compte-desactive.png');
    });
}

// Sous-projet 5, lot B : journal d'audit filtré, alertes et seuils.
if (SET === 'back-office-b') {
    await session('bo-b-dsi', 9364, async (p) => {
        await p.login('dsi@demo.medlink.tn', true);
        await p.go('/dsi/journal?dossier=ML-000100');
        await p.shot('01-journal-filtre-dossier.png');
        await p.go('/dsi/journal?action=role.');
        await p.shot('02-journal-roles.png');
        await p.go('/dsi/alertes');
        // L'alerte de démonstration (24 dossiers en 10 minutes) au centre de la capture.
        await p.eval(
            `[...document.querySelectorAll('li')].find((li) => li.textContent.includes('24 dossiers différents'))?.scrollIntoView({ block: 'center' })`,
        );
        await sleep(1000);
        await p.shot('03-alertes.png');
        await p.eval(
            `document.querySelector('#regles')?.scrollIntoView({ block: 'start' })`,
        );
        await sleep(1000);
        await p.shot('04-alertes-seuils.png');
    });
}

// Sous-projet 5, lot C : tableau de bord de supervision sur les 8 semaines d'activité de démonstration.
if (SET === 'back-office-c') {
    const au = dateTunis(-1);
    const debut = new Date(`${dateTunis(-56)}T12:00:00Z`);
    debut.setUTCDate(debut.getUTCDate() - ((debut.getUTCDay() + 6) % 7));
    const du = debut.toISOString().slice(0, 10);

    await session('bo-c-administratif', 9365, async (p) => {
        await p.login('admin.sousse@demo.medlink.tn', true);
        await p.go(`/administratif/supervision?du=${du}&au=${au}`);
        await p.shotFull('01-supervision-activite.png');
        const sousse = await p.eval(
            `[...document.querySelectorAll('#clinique option')].find((o) => o.textContent.includes('Sousse'))?.value`,
        );
        await p.go(
            `/administratif/supervision?du=${du}&au=${au}&clinique=${sousse}`,
        );
        await p.shotFull('02-supervision-sousse.png');
    });
}

// Sous-projet 5, lot D : bandeau de maintenance, page Maintenance, état du système (après supervision:verifier).
if (SET === 'back-office-d') {
    await session('bo-d-dsi', 9366, async (p) => {
        await p.go('/login');
        await p.shot('01-bandeau-maintenance-connexion.png');
        await p.login('dsi@demo.medlink.tn', true);
        await p.go('/dsi/maintenance');
        await p.shotFull('02-maintenance.png');
        await p.go('/dsi/etat-systeme');
        await p.shotFull('03-etat-systeme.png');
    });
}

// Sous-projet 6 : la recette derrière le WAF (MEDLINK_BASE=https://medlink.localhost:8443).
if (SET === 'recette') {
    await session('recette', 9367, async (p) => {
        await p.go('/login');
        await p.shot('01-connexion-https.png');
        await p.go(`/login?email=${encodeURIComponent("' OR 1=1--")}`);
        await p.shot('02-waf-refus-injection.png');
        await p.login('dsi@demo.medlink.tn', true);
        await p.go('/dsi/etat-systeme');
        await p.shotFull('03-etat-systeme.png');
    });
}

// Phase 4 : temps de chargement complet des pages principales (critère « moins de 2 s »), mesuré par le navigateur
// (Navigation Timing : de la requête à la fin de l'événement load), trois fois sans cache puis trois fois avec.
if (SET === 'performance') {
    const pages = {
        anonyme: [null, ['/login', '/']],
        patient: [
            'patient@demo.medlink.tn',
            [
                '/patient',
                '/patient/rendez-vous',
                '/patient/rendez-vous/nouveau',
                '/patient/documents',
            ],
        ],
        praticien: [
            'dr.benali@demo.medlink.tn',
            ['/praticien', '/praticien/agenda', '/praticien/patients'],
        ],
        administratif: [
            'admin.sousse@demo.medlink.tn',
            [
                '/administratif',
                '/administratif/dossiers',
                '/administratif/supervision',
            ],
        ],
        dsi: [
            'dsi@demo.medlink.tn',
            ['/dsi', '/dsi/journal', '/dsi/etat-systeme'],
        ],
    };
    const mesures = [];
    let port = 9370;
    // MEDLINK_ROLES=patient,dsi : seulement ces rôles.
    const roles = process.env.MEDLINK_ROLES?.split(',');
    for (const [role, [email, chemins]] of Object.entries(pages)) {
        if (roles && !roles.includes(role)) continue;
        await session(`performance-${role}`, port++, async (p) => {
            if (email) await p.login(email, role !== 'patient');
            if (process.env.MEDLINK_DEBUG)
                await p.shot(`apres-connexion-${role}.png`);
            for (const chemin of chemins) {
                for (const avecCache of [false, true]) {
                    await p.cache(avecCache);
                    for (let i = 0; i < 3; i++) {
                        await p.go(chemin);
                        // Durée totale, part du serveur (requête → premier octet du document) et ressource la plus lente.
                        const [ms, serveur, lente] = await p.eval(
                            `(() => { const n = performance.getEntriesByType('navigation')[0]; const r = performance.getEntriesByType('resource').sort((x, y) => y.duration - x.duration)[0]; return [Math.round(n.loadEventEnd - n.startTime), Math.round(n.responseStart - n.requestStart), r ? [new URL(r.name).pathname, Math.round(r.duration)] : null]; })()`,
                        );
                        mesures.push({
                            role,
                            chemin,
                            cache: avecCache,
                            ms,
                            serveur,
                            lente,
                            arrivee: await p.url(),
                        });
                    }
                }
            }
        });
    }
    writeFileSync(
        join(OUT, 'mesures-chargement.json'),
        JSON.stringify(mesures, null, 1),
    );
    console.log(`  ✓ ${mesures.length} mesures`);
}
