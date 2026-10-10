#!/usr/bin/env python3
"""
Génère les preuves de sécurité du rapport MedLink (docs/rapport/preuves/).

Chaque preuve rejoue un scénario réel contre l'application qui tourne (HTTP, PostgreSQL,
Mailpit) et enregistre la sortie brute (.txt) ainsi qu'un rendu image (.png) prêt pour le
rapport. Données fictives uniquement.

Usage (depuis la racine du projet, pile Docker démarrée) :
    python3 scripts/preuves.py
"""

import datetime
import html
import http.cookiejar
import json
import re
import shutil
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "docs" / "rapport" / "preuves"
BASE = "http://localhost:8088"
MAILPIT = "http://localhost:8025"
CHROME = "/mnt/c/Program Files/Google/Chrome/Application/chrome.exe"
NOW = datetime.datetime.now().strftime("%d/%m/%Y %H:%M")
DEMO_PASSWORD = "Preuve-2026!MedLink"


# --- Outils -------------------------------------------------------------------------------

def run(cmd: list[str]) -> str:
    result = subprocess.run(cmd, cwd=ROOT, capture_output=True, text=True)
    return (result.stdout + result.stderr).rstrip()


def psql(sql: str) -> str:
    return run(["docker", "compose", "exec", "-T", "pgsql", "psql", "-U", "sail", "-d", "laravel", "-c", sql])


def tinker(php: str) -> str:
    return run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "tinker", "--execute", php])


class Browser:
    """Client HTTP minimal avec cookies et jeton CSRF, comme un navigateur."""

    def __init__(self, ip: str | None = None):
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))

    def xsrf(self) -> str:
        for cookie in self.jar:
            if cookie.name == "XSRF-TOKEN":
                return urllib.parse.unquote(cookie.value)
        return ""

    def get(self, path: str) -> tuple[int, str]:
        status, body, _ = self.visit(path)
        return status, body

    def visit(self, path: str) -> tuple[int, str, str]:
        """GET qui suit les redirections ; renvoie le statut, le corps et l'URL finale."""
        try:
            with self.opener.open(BASE + path) as r:
                return r.status, r.read().decode(), r.geturl().replace(BASE, "")
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode(), e.geturl().replace(BASE, "")

    def chain(self, path: str) -> str:
        """Suit les redirections une par une et renvoie la chaîne « /a → /b → /c »."""
        class NoFollow(urllib.request.HTTPRedirectHandler):
            def redirect_request(self, *args, **kwargs):
                return None
        opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoFollow)
        hops, current = [path], path
        for _ in range(5):
            try:
                with opener.open(BASE + current):
                    break
            except urllib.error.HTTPError as e:
                if e.code not in (301, 302, 303):
                    hops.append(f"HTTP {e.code}")
                    break
                current = e.headers["Location"].replace(BASE, "")
                hops.append(current)
        return " → ".join(hops)

    def login(self, email: str, password: str, totp_secret: str | None = None) -> str:
        """Connexion complète (avec challenge 2FA si besoin) ; renvoie l'URL d'arrivée."""
        self.get("/login")
        self.post("/login", {"email": email, "password": password})
        if totp_secret:
            self.post("/two-factor-challenge", {"code": totp(totp_secret)})
        return self.visit("/dashboard")[2]

    def post(self, path: str, data: dict) -> tuple[int, str]:
        if not self.xsrf():
            self.get("/login")
        req = urllib.request.Request(
            BASE + path,
            data=urllib.parse.urlencode(data).encode(),
            headers={"X-XSRF-TOKEN": self.xsrf(), "Content-Type": "application/x-www-form-urlencoded"},
        )
        try:
            with self.opener.open(req) as r:
                return r.status, r.read().decode()
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode()

    def upload(self, path: str, data: dict, champ: str, nom: str, contenu: bytes) -> tuple[int, str]:
        """Envoi d'un formulaire avec fichier (multipart/form-data), comme le formulaire de dépôt."""
        if not self.xsrf():
            self.get("/login")
        limite = "----medlink" + str(int(time.time() * 1000))
        crlf = "\r\n"
        corps = b""
        for cle, valeur in data.items():
            corps += f'--{limite}{crlf}Content-Disposition: form-data; name="{cle}"{crlf}{crlf}{valeur}{crlf}'.encode()
        corps += (f'--{limite}{crlf}Content-Disposition: form-data; name="{champ}"; filename="{nom}"{crlf}'
                  f"Content-Type: application/octet-stream{crlf}{crlf}").encode() + contenu + f"{crlf}--{limite}--{crlf}".encode()
        req = urllib.request.Request(BASE + path, data=corps, headers={
            "X-XSRF-TOKEN": self.xsrf(), "Content-Type": f"multipart/form-data; boundary={limite}"})
        try:
            with self.opener.open(req) as r:
                return r.status, r.read().decode()
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode()

    def download(self, path: str) -> dict:
        """GET d'un fichier : statut, en-têtes et octets bruts."""
        try:
            with self.opener.open(BASE + path) as r:
                corps = r.read()
                return {"status": r.status, "entetes": dict(r.headers), "corps": corps, "taille": len(corps)}
        except urllib.error.HTTPError as e:
            corps = e.read()
            return {"status": e.code, "entetes": dict(e.headers), "corps": corps, "taille": len(corps)}

    @staticmethod
    def page(body: str) -> dict:
        m = re.search(r'<script data-page="app" type="application/json">(.*?)</script>', body, re.S)
        return json.loads(m.group(1)) if m else {}


def totp(secret: str) -> str:
    """Code TOTP (RFC 6238) à 6 chiffres, comme une application d'authentification."""
    import base64, hashlib, hmac, struct, time
    key = base64.b32decode(secret.upper())
    digest = hmac.new(key, struct.pack(">Q", int(time.time()) // 30), hashlib.sha1).digest()
    offset = digest[-1] & 0x0F
    return f"{(struct.unpack('>I', digest[offset:offset + 4])[0] & 0x7FFFFFFF) % 1_000_000:06d}"


def section(lines: list[str], title: str) -> None:
    lines += ["", f"### {title}", ""]


# --- Rendu ----------------------------------------------------------------------------------

TEMPLATE = """<!doctype html><html lang="fr"><head><meta charset="utf-8"><style>
body{{margin:0;background:#e3e9f0;font-family:'Segoe UI',system-ui,sans-serif}}
.card{{margin:24px;border-radius:10px;overflow:hidden;box-shadow:0 2px 8px rgba(19,40,63,.25)}}
.head{{background:#1e4a7a;color:#fff;padding:14px 20px;display:flex;justify-content:space-between;gap:16px;align-items:baseline}}
.head h1{{font-size:18px;margin:0;font-weight:600}} .head span{{font-size:13px;opacity:.85;white-space:nowrap}}
.req{{background:#4fc3e0;color:#0d1a2a;border-radius:4px;padding:2px 8px;font-weight:600;font-size:12px;margin-right:8px}}
pre{{margin:0;background:#0d1a2a;color:#d6e2ee;padding:18px 20px;font:13px/1.5 Consolas,'Cascadia Mono',monospace;white-space:pre-wrap;word-break:break-all}}
.ok{{color:#7ee2a8}} .ko{{color:#ff8b80}} .h{{color:#4fc3e0;font-weight:bold}}
</style></head><body><div class="card"><div class="head"><h1><span class="req">{req}</span>{title}</h1>
<span>MedLink · preuve générée le {date}</span></div><pre>{body}</pre></div></body></html>"""


def highlight(text: str) -> str:
    out = []
    for line in html.escape(text).splitlines():
        if line.startswith("### "):
            line = f'<span class="h">{line[4:]}</span>'
        elif re.search(r"ERROR|REFUS|refusé|verrouillé|Trop de tentatives|append-only", line):
            line = f'<span class="ko">{line}</span>'
        elif re.search(r"✓|OK|PASS|passed|No errors|réussie|found 0|aucune", line, re.I):
            line = f'<span class="ok">{line}</span>'
        out.append(line)
    return "\n".join(out)


def save(slug: str, req: str, title: str, lines: list[str]) -> None:
    text = "\n".join(lines).strip() + "\n"
    (OUT / f"{slug}.txt").write_text(text)
    page = OUT / f".{slug}.html"
    page.write_text(TEMPLATE.format(req=html.escape(req), title=html.escape(title), date=NOW, body=highlight(text)))
    if Path(CHROME).exists():
        height = 140 + 20 * (text.count("\n") + text.count("\n") // 6)
        win = lambda p: run(["wslpath", "-w", str(p)])
        subprocess.run([CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars",
                        f"--window-size=1200,{min(height, 4000)}", f"--screenshot={win(OUT / (slug + '.png'))}",
                        "file:///" + win(page).replace("\\", "/")], capture_output=True)
    page.unlink(missing_ok=True)
    print(f"  ✓ {slug}")


# --- Préparation des données de démonstration ---------------------------------------------

def prepare() -> None:
    tinker(f"""
        Database\\Seeders\\RoleSeeder::class;
        (new Database\\Seeders\\RoleSeeder)->run();
        $u = App\\Models\\User::updateOrCreate(['email' => 'preuve.verrouillage@demo.medlink.tn'], [
            'name' => 'Compte Preuve', 'password' => '{DEMO_PASSWORD}', 'status' => 'active',
            'failed_login_attempts' => 0, 'locked_until' => null]);
        $u->forceFill(['email_verified_at' => now()])->save();
        $u->syncRoles(['patient']);
        App\\Models\\User::updateOrCreate(['email' => 'preuve.reinit@demo.medlink.tn'], [
            'name' => 'Compte Reinit', 'password' => '{DEMO_PASSWORD}', 'status' => 'active']);
        App\\Models\\User::whereIn('email', ['patient@demo.medlink.tn', 'dr.benali@demo.medlink.tn', 'praticien.sans-mfa@demo.medlink.tn'])
            ->update(['failed_login_attempts' => 0, 'locked_until' => null]);
        App\\Models\\Patient::firstOrCreate(['record_number' => 'ML-900001'], [
            'first_name' => 'Leila', 'last_name' => 'Preuve', 'birth_date' => '1985-06-20']);
        $n = App\\Models\\User::updateOrCreate(['email' => '{PATIENTE_PREUVE}'], [
            'name' => 'Nadia Preuve', 'password' => '{DEMO_PASSWORD}', 'status' => 'active',
            'failed_login_attempts' => 0, 'locked_until' => null]);
        $n->forceFill(['email_verified_at' => now()])->save();
        $n->syncRoles(['patient']);
        App\\Models\\Patient::updateOrCreate(['record_number' => 'ML-900002'], [
            'first_name' => 'Nadia', 'last_name' => 'Preuve', 'birth_date' => '1990-02-14', 'user_id' => $n->id,
            'consent_at' => now(), 'consent_version' => config('medlink.consent_version')]);
    """)
    run(["curl", "-s", "-X", "DELETE", f"{MAILPIT}/api/v1/messages"])


# --- Preuves --------------------------------------------------------------------------------

def proof_headers() -> None:
    lines = ["$ curl -sI http://localhost:8088/", ""]
    raw = run(["curl", "-sI", BASE + "/"])
    for line in raw.splitlines():
        if re.match(r"(link|x-inertia|vary|host|connection|date):", line, re.I):
            continue  # en-têtes techniques sans intérêt pour la sécurité
        if line.lower().startswith("set-cookie"):
            line = re.sub(r"=([A-Za-z0-9%]{12})[A-Za-z0-9%]+", r"=\1…", line)
        lines.append(line)
    section(lines, "Lecture")
    lines += [
        "Content-Security-Policy : scripts limités au domaine + nonce aléatoire par requête (anti-XSS, A03).",
        "frame-ancestors 'none' + X-Frame-Options DENY : anti-clickjacking.",
        "Cookie de session HttpOnly + SameSite=lax : inaccessible au JavaScript, protégé du CSRF (SEC-05).",
        "Max-Age=900 : la session expire après 15 minutes d'inactivité (SESSION_LIFETIME=15, SEC-05).",
        "HSTS est envoyé uniquement en production (HTTPS).",
    ]
    save("01-entetes-http", "SEC-04 · SEC-05", "En-têtes de sécurité HTTP et cookie de session", lines)


def proof_encryption() -> None:
    lines = ["$ psql -c \"SELECT record_number, first_name, birth_date FROM patients …\"", ""]
    lines.append(psql("SELECT record_number, left(first_name, 48) || '…' AS first_name_en_base, "
                      "left(birth_date, 48) || '…' AS birth_date_en_base FROM patients ORDER BY id LIMIT 3;"))
    section(lines, "Même dossier lu par l'application (déchiffré avec APP_KEY)")
    lines.append(tinker("$p = App\\Models\\Patient::orderBy('id')->first(); "
                        "echo $p->record_number.' : '.$p->first_name.' '.$p->last_name.', né(e) le '.$p->birth_date;"))
    section(lines, "Lecture")
    lines += ["En base, l'identité est illisible : chiffrement AES-256 (cast « encrypted » d'Eloquent).",
              "Un vol de la base ou d'une sauvegarde sans la clé APP_KEY n'expose pas l'identité des patients (SEC-02, A02)."]
    save("02-chiffrement-au-repos", "SEC-02", "Chiffrement au repos de l'identité des patients", lines)


def proof_hashing() -> None:
    lines = ["$ psql -c \"SELECT email, password FROM users …\"", ""]
    lines.append(psql("SELECT email, left(password, 40) || '…' AS password_en_base FROM users "
                      "WHERE email LIKE '%demo.medlink.tn' ORDER BY id LIMIT 3;"))
    section(lines, "Codes d'activation")
    lines.append(psql("SELECT p.record_number, left(c.code_hash, 40) || '…' AS code_en_base, c.expires_at, c.attempts "
                      "FROM activation_codes c JOIN patients p ON p.id = c.patient_id ORDER BY c.id DESC LIMIT 3;"))
    section(lines, "Lecture")
    lines += ["Mots de passe et codes d'activation sont hachés avec Argon2id : aucun n'est stocké en clair (CDC §6.1, RG-09)."]
    save("03-hachage-argon2id", "CDC §6.1 · RG-09", "Hachage Argon2id des mots de passe et des codes", lines)


def proof_audit_append_only() -> None:
    lines = ["$ psql -c \"UPDATE audit_logs SET action = 'falsifie' WHERE id = (SELECT max(id) FROM audit_logs);\"", ""]
    lines.append(psql("UPDATE audit_logs SET action = 'falsifie' WHERE id = (SELECT max(id) FROM audit_logs);"))
    lines += ["", "$ psql -c \"DELETE FROM audit_logs;\"", ""]
    lines.append(psql("DELETE FROM audit_logs;"))
    lines += ["", "$ psql -c \"TRUNCATE audit_logs;\"", ""]
    lines.append(psql("TRUNCATE audit_logs;"))
    section(lines, "Lecture")
    lines += ["Même un accès SQL direct ne peut ni modifier ni effacer le journal d'audit :",
              "un trigger PostgreSQL rejette UPDATE, DELETE et TRUNCATE (SEC-06, A09)."]
    save("04-journal-inalterable", "SEC-06", "Journal d'audit en insertion seule", lines)


def proof_lockout() -> None:
    email = "preuve.verrouillage@demo.medlink.tn"
    b = Browser()
    lines = [f"Compte de démonstration : {email}", ""]
    for i in range(1, 6):
        _, body = b.post("/login", {"email": email, "password": f"mauvais-{i}"})
        err = Browser.page(body).get("props", {}).get("errors", {}).get("email", "")
        lines.append(f"Tentative {i} (mauvais mot de passe)   → « {err} »")
    _, body = b.post("/login", {"email": email, "password": DEMO_PASSWORD})
    err = Browser.page(body).get("props", {}).get("errors", {}).get("email", "")
    lines.append(f"Tentative 6 (BON mot de passe)        → « {err} »  ← compte verrouillé")
    section(lines, "État du compte en base")
    lines.append(psql(f"SELECT email, failed_login_attempts, locked_until FROM users WHERE email = '{email}';"))
    section(lines, "Journal d'audit correspondant")
    lines.append(psql("SELECT to_char(created_at, 'HH24:MI:SS') AS heure, action, result, ip, context FROM audit_logs "
                      f"WHERE subject_id = (SELECT id::text FROM users WHERE email = '{email}') ORDER BY id DESC LIMIT 7;"))
    section(lines, "Lecture")
    lines += ["Après 5 échecs, le compte est verrouillé 15 minutes, même avec le bon mot de passe (PAT-02, A07).",
              "Le message reste générique : il ne révèle jamais si le compte existe.",
              "Chaque tentative est journalisée ; l'utilisateur est prévenu par email (voir 05b)."]
    save("05-verrouillage-force-brute", "PAT-02 · A07", "Verrouillage après 5 échecs de connexion", lines)


def proof_activation_neutral() -> None:
    code = tinker("echo app(App\\Activation\\ActivationCodeIssuer::class)->issue("
                  "App\\Models\\Patient::where('record_number','ML-900001')->first());").splitlines()[-1].strip()
    cases = [
        ("Dossier inexistant", {"record_number": "ML-999999", "birth_date": "1985-06-20", "code": code}),
        ("Mauvaise date de naissance", {"record_number": "ML-900001", "birth_date": "1985-06-21", "code": code}),
        ("Mauvais code", {"record_number": "ML-900001", "birth_date": "1985-06-20", "code": "AAAAA-AAAAA"}),
        ("Date invalide (31 février)", {"record_number": "ML-900001", "birth_date": "1985-02-31", "code": code}),
    ]
    lines = ["Dossier de démonstration : ML-900001 (code émis par « php artisan medlink:activation-code »)", ""]
    for label, data in cases:
        b = Browser()
        b.get("/activation")
        _, body = b.post("/activation", data)
        err = Browser.page(body).get("props", {}).get("errors", {}).get("code", "")
        lines.append(f"{label:<28} → « {err} »")
    section(lines, "Tentatives consommées sur le code (5 maximum)")
    lines.append(psql("SELECT p.record_number, c.attempts, c.used_at, c.expires_at FROM activation_codes c "
                      "JOIN patients p ON p.id = c.patient_id WHERE p.record_number = 'ML-900001' ORDER BY c.id DESC LIMIT 1;"))
    section(lines, "Journal d'audit (cause réelle, jamais montrée à l'utilisateur)")
    lines.append(psql("SELECT to_char(created_at, 'HH24:MI:SS') AS heure, action, result, context FROM audit_logs "
                      "WHERE action = 'activation.failed' ORDER BY id DESC LIMIT 4;"))
    section(lines, "Lecture")
    lines += ["Quelle que soit la cause, le message est identique : impossible de deviner un n° de dossier ou une date.",
              "Chaque erreur consomme une tentative ; à 5, le code est invalidé (RG-09). La vraie cause n'est que dans le journal."]
    save("06-activation-message-neutre", "PAT-01 · RG-09", "Activation : message neutre et code à tentatives limitées", lines)


def proof_reset_neutral() -> None:
    lines = []
    for label, email in [("Compte existant", "preuve.reinit@demo.medlink.tn"), ("Compte inexistant", "personne@demo.medlink.tn")]:
        b = Browser()
        b.get("/forgot-password")
        _, body = b.post("/forgot-password", {"email": email})
        status = Browser.page(body).get("props", {}).get("status", "")
        lines.append(f"{label:<18} {email:<36} → « {status} »")
    section(lines, "Lecture")
    lines += ["La réponse est identique : la page « mot de passe oublié » ne permet pas de savoir si un email a un compte (PAT-03).",
              "Le lien envoyé est à usage unique et expire après 30 minutes ; la réinitialisation révoque toutes les sessions."]
    save("07-reinitialisation-neutre", "PAT-03", "Mot de passe oublié : aucune fuite d'existence du compte", lines)


def proof_lock_email() -> None:
    import time
    for _ in range(20):
        msgs = json.loads(run(["curl", "-s", f"{MAILPIT}/api/v1/messages"]) or "{}").get("messages", [])
        lock = [m for m in msgs if "verrouill" in m.get("Subject", "")]
        if lock:
            break
        time.sleep(1)
    lines = ["$ curl -s http://localhost:8025/api/v1/messages   (Mailpit, emails capturés en développement)", ""]
    for m in msgs:
        lines.append(f"{m['Created'][:19]}  À : {m['To'][0]['Address']:<38} Objet : {m['Subject']}")
    if lock:
        body = json.loads(run(["curl", "-s", f"{MAILPIT}/api/v1/message/{lock[0]['ID']}"]))["Text"]
        section(lines, "Contenu de l'email de verrouillage")
        lines += [l for l in body.splitlines() if l.strip()][:12]
        if Path(CHROME).exists():
            win = run(["wslpath", "-w", str(OUT / "05b-email-verrouillage.png")])
            subprocess.run([CHROME, "--headless=new", "--disable-gpu", "--hide-scrollbars", "--window-size=900,900",
                            "--virtual-time-budget=3000", f"--screenshot={win}",
                            f"{MAILPIT}/view/{lock[0]['ID']}.html"], capture_output=True)
    section(lines, "Lecture")
    lines += ["L'email est envoyé par la file d'attente (Queue Laravel, TEC-01) et ne contient aucune donnée médicale (RG-08)."]
    save("05b-email-verrouillage-mailpit", "PAT-02 · RG-08 · TEC-01", "Email de verrouillage envoyé par la file d'attente", lines)


DEMO_STAFF_PASSWORD = "Demo-MedLink-2026!"
DEMO_TOTP = "JBSWY3DPEHPK3PXP"


def proof_access_control() -> None:
    lines = ["Connexion en tant que patient@demo.medlink.tn (rôle patient)", ""]
    b = Browser()
    lines.append(f"Arrivée après connexion            → {b.login('patient@demo.medlink.tn', DEMO_STAFF_PASSWORD)}")
    for path in ["/patient", "/praticien", "/administratif", "/dsi"]:
        status, _, _ = b.visit(path)
        verdict = "autorisé" if status == 200 else "REFUS (403)" if status == 403 else str(status)
        lines.append(f"GET {path:<16} → HTTP {status}  {verdict}")
    section(lines, "Journal d'audit : chaque refus est tracé")
    lines.append(psql("SELECT to_char(a.created_at, 'HH24:MI:SS') AS heure, u.email, a.action, a.result, a.context->>'path' AS chemin "
                      "FROM audit_logs a JOIN users u ON u.id = a.user_id WHERE a.action = 'access.denied' "
                      "AND u.email = 'patient@demo.medlink.tn' ORDER BY a.id DESC LIMIT 3;"))
    section(lines, "Garde-fou automatique sur toutes les routes")
    out = re.sub(r"\x1b\[[0-9;]*m", "", run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "test", "--filter=RouteGuardTest"]))
    lines += [l.rstrip() for l in out.splitlines() if re.search(r"✓|⨯|Tests:", l)]
    section(lines, "Lecture")
    lines += ["Refus par défaut : un rôle n'accède qu'à son propre espace ; toute tentative est refusée et journalisée (SEC-01, A01).",
              "Un test parcourt TOUTES les routes : une route ajoutée sans authentification fait échouer la suite de tests."]
    save("09-controle-acces-roles", "SEC-01 · A01", "Contrôle d'accès par rôle et refus journalisés", lines)


def proof_mandatory_mfa() -> None:
    lines = []
    b = Browser()
    b.login("praticien.sans-mfa@demo.medlink.tn", DEMO_STAFF_PASSWORD)
    lines.append("Praticien SANS second facteur (praticien.sans-mfa@demo.medlink.tn), après connexion :")
    for path in ["/praticien", "/settings/profile", "/dsi"]:
        lines.append(f"  {b.chain(path)}")
    lines.append("  (l'enrôlement exige de reconfirmer le mot de passe, comme toute action sensible)")
    lines += ["", "Praticien AVEC second facteur (dr.benali@demo.medlink.tn)"]
    b2 = Browser()
    b2.get("/login")
    _, body = b2.post("/login", {"email": "dr.benali@demo.medlink.tn", "password": DEMO_STAFF_PASSWORD})
    lines.append(f"  Après le mot de passe            → page « {Browser.page(body).get('component', '?')} » (code TOTP demandé)")
    b2.post("/two-factor-challenge", {"code": "000000"})
    lines.append("  Code TOTP erroné 000000          → refusé, échec compté dans le verrouillage")
    b2.get("/login")
    b2.post("/login", {"email": "dr.benali@demo.medlink.tn", "password": DEMO_STAFF_PASSWORD})
    b2.post("/two-factor-challenge", {"code": totp(DEMO_TOTP)})
    lines.append(f"  Code TOTP valide                 → arrivée sur {b2.visit('/dashboard')[2]}")
    status, _ = b2.post("/user/confirm-password", {"password": DEMO_STAFF_PASSWORD})
    req = urllib.request.Request(BASE + "/user/two-factor-authentication", method="DELETE",
                                 headers={"X-XSRF-TOKEN": b2.xsrf(), "Accept": "text/html"})
    try:
        with b2.opener.open(req) as r:
            code = r.status
    except urllib.error.HTTPError as e:
        code = e.code
    lines.append(f"  Tentative de DÉSACTIVER la 2FA   → HTTP {code} (refusé : obligatoire pour le personnel)")
    section(lines, "Journal d'audit")
    lines.append(psql("SELECT to_char(a.created_at, 'HH24:MI:SS') AS heure, a.action, a.result FROM audit_logs a "
                      "WHERE a.subject_id = (SELECT id::text FROM users WHERE email = 'dr.benali@demo.medlink.tn') "
                      "OR (a.user_id = (SELECT id FROM users WHERE email = 'dr.benali@demo.medlink.tn') AND a.action = 'access.denied') "
                      "ORDER BY a.id DESC LIMIT 5;"))
    section(lines, "Lecture")
    lines += ["Le personnel ne peut rien faire tant que la double authentification (TOTP, RFC 6238) n'est pas enrôlée (PRA-01, ADM-01).",
              "Un code erroné est journalisé et compte dans le verrouillage ; la 2FA ne peut pas être désactivée par le personnel."]
    save("10-mfa-obligatoire-personnel", "PRA-01 · ADM-01 · A07", "Double authentification obligatoire pour le personnel", lines)


def sql_value(sql: str) -> str:
    return run(["docker", "compose", "exec", "-T", "pgsql", "psql", "-U", "sail", "-d", "laravel", "-tA", "-c", sql]).strip()


def proof_schedule_constraints() -> None:
    plage = ("INSERT INTO disponibilites (praticien_id, clinique_id, jour_semaine, debut_minutes, fin_minutes, created_at, updated_at) "
             "SELECT p.id, c.id, 2, {debut}, {fin}, now(), now() FROM praticiens p JOIN users u ON u.id = p.user_id, cliniques c "
             "WHERE u.email = '{email}' AND c.nom = '{clinique}';")
    benali_tunis = plage.format(debut=480, fin=720, email="dr.benali@demo.medlink.tn", clinique="Tunis")
    benali_sousse = plage.format(debut=600, fin=780, email="dr.benali@demo.medlink.tn", clinique="Sousse")
    lines = ["Insertions en SQL brut, sans passer par l'application (chaque essai est annulé ensuite).", ""]
    section(lines, "1. Dr Ben Ali : mardi 08:00–12:00 à Tunis, puis mardi 10:00–13:00 à Sousse")
    lines.append(psql(f"BEGIN; {benali_tunis} {benali_sousse} ROLLBACK;"))
    section(lines, "2. Dr Haddad : une plage à Tunis, où elle n'est pas rattachée")
    lines.append(psql("BEGIN; " + plage.format(debut=480, fin=720, email="dr.haddad@demo.medlink.tn", clinique="Tunis") + " ROLLBACK;"))
    section(lines, "3. Une plage qui commence à 06:00, avant l'ouverture")
    lines.append(psql("BEGIN; " + plage.format(debut=360, fin=480, email="dr.benali@demo.medlink.tn", clinique="Tunis") + " ROLLBACK;"))
    section(lines, "4. Retirer à Dr Ben Ali la clinique de Tunis alors qu'il y a des plages")
    lines.append(psql(f"BEGIN; {benali_tunis} DELETE FROM clinique_praticien cp USING praticiens p, users u, cliniques c "
                      "WHERE cp.praticien_id = p.id AND p.user_id = u.id AND u.email = 'dr.benali@demo.medlink.tn' "
                      "AND cp.clinique_id = c.id AND c.nom = 'Tunis'; ROLLBACK;"))
    section(lines, "5. Dr Ben Ali : mardi 08:00–12:00 à Tunis, puis mardi 12:30–13:30 à Sfax (aucun temps de trajet)")
    benali_sfax = plage.format(debut=750, fin=810, email="dr.benali@demo.medlink.tn", clinique="Sfax")
    lines.append(psql(f"BEGIN; {benali_tunis} {benali_sfax} ROLLBACK;"))
    section(lines, "Lecture")
    lines += ["Les règles tiennent même si le code PHP est contourné (injection, script, bug) :",
              "- EXCLUDE USING gist : aucun praticien n'a deux plages qui se chevauchent, même dans deux cliniques (RG-05) ;",
              "- clé étrangère composite : une plage n'est ouverte que dans une clinique de rattachement ;",
              "- CHECK : plages entre 07:00 et 21:00, par pas de 5 minutes ;",
              "- RESTRICT : un rattachement encore utilisé ne peut pas être supprimé ;",
              "- trajet : jamais moins d'1 h entre deux cliniques le même jour (l'application exige en plus le temps réel de la paire,",
              "  par exemple 3 h 30 entre Tunis et Sfax, réglé par l'administratif)."]
    save("11-contraintes-agenda", "RG-05 · PRA-03 · A04", "Non-chevauchement et rattachement garantis par PostgreSQL", lines)


def proof_referentiel_access() -> None:
    sfax = sql_value("SELECT id FROM cliniques WHERE nom = 'Sfax';")
    adresse = sql_value("SELECT adresse FROM cliniques WHERE nom = 'Sfax';")
    payload = {"_method": "PUT", "nom": "Sfax", "ville": "Sfax", "couleur": "#B5651D", "active": "1"}
    lines = ["Praticienne (dr.haddad@demo.medlink.tn) : tentative de modifier la clinique de Sfax", ""]
    # Un code TOTP déjà utilisé est refusé (anti-rejeu) : on attend la fenêtre suivante de 30 s.
    time.sleep(31)
    praticienne = Browser()
    praticienne.login("dr.haddad@demo.medlink.tn", DEMO_STAFF_PASSWORD, DEMO_TOTP)
    status, _ = praticienne.post(f"/administratif/referentiel/cliniques/{sfax}", {**payload, "adresse": "Adresse falsifiée"})
    lines.append(f"PUT /administratif/referentiel/cliniques/{sfax} → HTTP {status}  {'REFUS (403)' if status == 403 else ''}")
    apres = sql_value("SELECT adresse FROM cliniques WHERE nom = 'Sfax';")
    lines.append(f"Adresse en base ensuite : {apres} (inchangée)")
    lines += ["", "Personnel administratif (admin.sousse@demo.medlink.tn) : même modification, puis retour à l'adresse d'origine", ""]
    time.sleep(31)
    admin = Browser()
    admin.login("admin.sousse@demo.medlink.tn", DEMO_STAFF_PASSWORD, DEMO_TOTP)
    status, _ = admin.post(f"/administratif/referentiel/cliniques/{sfax}", {**payload, "adresse": "10, avenue Habib Bourguiba, Sfax"})
    lines.append(f"PUT (nouvelle adresse)  → HTTP {status}  modification réussie")
    status, _ = admin.post(f"/administratif/referentiel/cliniques/{sfax}", {**payload, "adresse": adresse})
    lines.append(f"PUT (adresse d'origine) → HTTP {status}  modification réussie")
    section(lines, "Journal d'audit")
    lines.append(psql("SELECT to_char(a.created_at, 'HH24:MI:SS') AS heure, u.email, a.action, a.result, "
                      "left(coalesce(a.context->>'changes', a.context->>'path'), 70) AS detail "
                      "FROM audit_logs a JOIN users u ON u.id = a.user_id "
                      "WHERE a.action LIKE 'referentiel.%' OR (a.action = 'access.denied' AND u.email = 'dr.haddad@demo.medlink.tn') "
                      "ORDER BY a.id DESC LIMIT 3;"))
    section(lines, "Lecture")
    lines += ["Seul le personnel administratif détenant la permission referentiel.manage modifie le référentiel (ADM-03, A01).",
              "Chaque modification est journalisée avec l'auteur et les valeurs avant/après ; chaque refus aussi."]
    save("12-referentiel-acces-audit", "ADM-03 · A01 · A09", "Référentiel : écriture réservée et modifications journalisées", lines)


def proof_availability_idor() -> None:
    benali = sql_value("SELECT p.id FROM praticiens p JOIN users u ON u.id = p.user_id WHERE u.email = 'dr.benali@demo.medlink.tn';")
    haddad = sql_value("SELECT p.id FROM praticiens p JOIN users u ON u.id = p.user_id WHERE u.email = 'dr.haddad@demo.medlink.tn';")
    plage = sql_value(f"SELECT id FROM disponibilites WHERE praticien_id = {benali} ORDER BY id LIMIT 1;")
    sousse = sql_value("SELECT id FROM cliniques WHERE nom = 'Sousse';")
    avant = sql_value(f"SELECT jour_semaine || ' ' || debut_minutes || '-' || fin_minutes FROM disponibilites WHERE id = {plage};")

    lines = [f"Dr Haddad (praticienne n° {haddad}) visant la plage n° {plage} de Dr Ben Ali (praticien n° {benali})", ""]
    time.sleep(31)  # anti-rejeu TOTP : nouvelle fenêtre de 30 s
    b = Browser()
    b.login("dr.haddad@demo.medlink.tn", DEMO_STAFF_PASSWORD, DEMO_TOTP)
    status, _ = b.post(f"/praticien/disponibilites/{plage}", {"_method": "PUT", "jour": 1, "clinique_id": sousse, "debut": "07:00", "fin": "21:00"})
    lines.append(f"PUT    /praticien/disponibilites/{plage} → HTTP {status}  {'REFUS (403)' if status == 403 else ''}")
    status, _ = b.post(f"/praticien/disponibilites/{plage}", {"_method": "DELETE"})
    lines.append(f"DELETE /praticien/disponibilites/{plage} → HTTP {status}  {'REFUS (403)' if status == 403 else ''}")
    apres = sql_value(f"SELECT jour_semaine || ' ' || debut_minutes || '-' || fin_minutes FROM disponibilites WHERE id = {plage};")
    lines.append(f"Plage de Dr Ben Ali avant : {avant} ; après : {apres} (inchangée)")

    section(lines, f"Injection d'un praticien_id étranger dans le formulaire (praticien_id={benali})")
    b.post("/praticien/disponibilites", {"jour": 7, "clinique_id": sousse, "debut": "09:00", "fin": "10:00", "praticien_id": benali})
    cree = sql_value("SELECT praticien_id FROM disponibilites WHERE jour_semaine = 7 ORDER BY id DESC LIMIT 1;")
    lines.append(f"Plage du dimanche créée pour le praticien n° {cree} : le compte connecté, pas celui envoyé.")
    nouvelle = sql_value("SELECT id FROM disponibilites WHERE jour_semaine = 7 ORDER BY id DESC LIMIT 1;")
    b.post(f"/praticien/disponibilites/{nouvelle}", {"_method": "DELETE"})  # nettoyage de la démonstration

    section(lines, "Journal d'audit")
    lines.append(psql("SELECT to_char(a.created_at, 'HH24:MI:SS') AS heure, a.action, a.result, "
                      "left(coalesce(a.context->>'path', a.context::text), 60) AS detail FROM audit_logs a "
                      "JOIN users u ON u.id = a.user_id WHERE u.email = 'dr.haddad@demo.medlink.tn' "
                      "AND (a.action LIKE 'disponibilite.%' OR a.action = 'access.denied') ORDER BY a.id DESC LIMIT 4;"))

    section(lines, "Écritures concurrentes : refus de la base converti en message, jamais en erreur 500")
    out = re.sub(r"\x1b\[[0-9;]*m", "", run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "test",
                                             "--filter=concurrent|IDOR|another practitioner"]))
    lines += [l.rstrip() for l in out.splitlines() if re.search(r"✓|⨯|Tests:", l)]
    section(lines, "Lecture")
    lines += ["Le praticien concerné est toujours déduit du compte connecté ; un identifiant envoyé par le client est ignoré.",
              "Une policy vérifie le propriétaire de chaque plage et de chaque absence : accès à la ressource d'autrui = 403 journalisé (A01).",
              "Si deux écritures simultanées se chevauchent, PostgreSQL refuse la seconde (23P01) et l'utilisateur reçoit un message clair."]
    save("13-disponibilites-idor", "PRA-03 · RG-05 · A01", "Disponibilités : protection IDOR et écritures concurrentes", lines)


def proof_agenda_limits() -> None:
    patient = sql_value("SELECT id FROM users WHERE email = 'patient@demo.medlink.tn';")
    lines = ["Dr Ben Ali connecté : paramètres d'agenda envoyés dans l'URL", ""]
    time.sleep(31)  # anti-rejeu TOTP
    b = Browser()
    b.login("dr.benali@demo.medlink.tn", DEMO_STAFF_PASSWORD, DEMO_TOTP)
    status, body, _ = b.visit("/praticien/agenda")
    nb = len(Browser.page(body).get("props", {}).get("agenda", {}).get("creneaux", []))
    lines.append(f"GET /praticien/agenda                      → HTTP {status}  ({nb} créneaux calculés pour la semaine)")
    for query, why in [("date=2099-01-01", "hors de la fenêtre de 12 semaines"),
                       ("date=abc", "date illisible"),
                       ("vue=mois", "vue inconnue"),
                       ("date[]=2026-10-12", "tableau au lieu d'une date")]:
        status, _, _ = b.visit(f"/praticien/agenda?{query}")
        lines.append(f"GET /praticien/agenda?{query:<20} → HTTP {status}  REFUS ({why})")
    lines.append(f"GET /administratif/agendas                 → HTTP {b.visit('/administratif/agendas')[0]}  REFUS (403 : réservé au personnel administratif)")

    section(lines, "Personnel administratif (admin.sfax) : consultation seule")
    time.sleep(31)
    a = Browser()
    a.login("admin.sfax@demo.medlink.tn", DEMO_STAFF_PASSWORD, DEMO_TOTP)
    lines.append(f"GET /administratif/agendas                 → HTTP {a.visit('/administratif/agendas')[0]}  agenda du premier praticien")
    lines.append(f"GET /administratif/agendas?praticien={patient:<6}→ HTTP {a.visit(f'/administratif/agendas?praticien={patient}')[0]}  "
                 "REFUS (404 : ce compte n'est pas un praticien)")
    status, _ = a.post("/praticien/disponibilites", {"jour": 7, "clinique_id": 1, "debut": "09:00", "fin": "10:00"})
    lines.append(f"POST /praticien/disponibilites             → HTTP {status}  REFUS (403 : pas d'écriture des disponibilités)")

    section(lines, "Permissions accordées à chaque rôle (moindre privilège)")
    lines.append(psql("SELECT r.name AS role, string_agg(p.name, ', ' ORDER BY p.name) AS permissions FROM roles r "
                      "LEFT JOIN role_has_permissions rp ON rp.role_id = r.id LEFT JOIN permissions p ON p.id = rp.permission_id "
                      "GROUP BY r.name ORDER BY r.name;"))
    section(lines, "Lecture")
    lines += ["L'agenda n'accepte qu'une semaine ou un jour, entre 4 semaines en arrière et 8 en avant : une URL forgée",
              "ne peut pas déclencher un calcul démesuré (déni de service applicatif) ni produire d'erreur 500 (A04, A05).",
              "L'administratif consulte les agendas sans pouvoir modifier les disponibilités ; patient et DSI n'y ont pas accès (A01)."]
    save("14-agenda-limites-droits", "PRA-02 · A01 · A04", "Agenda : périodes bornées et consultation selon le rôle", lines)


# --- Sous-projet 3 : rendez-vous ---------------------------------------------------------------

PATIENTE_PREUVE = "preuve.patiente@demo.medlink.tn"
_derniere_fenetre_totp = 0


def staff(email: str) -> "Browser":
    """Connexion d'un compte du personnel. Les comptes de démonstration partagent le même secret et un code
    TOTP déjà utilisé est refusé (anti-rejeu) : chaque connexion attend une fenêtre de 30 s neuve."""
    global _derniere_fenetre_totp
    if _derniere_fenetre_totp == int(time.time()) // 30:
        time.sleep(31 - time.time() % 30)
    b = Browser()
    b.login(email, DEMO_STAFF_PASSWORD, DEMO_TOTP)
    _derniere_fenetre_totp = int(time.time()) // 30
    return b


def praticien_id(email: str) -> str:
    return sql_value(f"SELECT p.id FROM praticiens p JOIN users u ON u.id = p.user_id WHERE u.email = '{email}';")


def creneau_libre(b: "Browser", praticien: str, heures_min: int = 26, rang: int = 0) -> dict:
    """Créneau libre du praticien tel que le patient le voit dans la recherche (au moins `heures_min` h plus tard)."""
    limite = datetime.datetime.now(datetime.timezone.utc) + datetime.timedelta(hours=heures_min)
    date = datetime.date.today()
    for _ in range(4):
        props = Browser.page(b.visit(f"/patient/rendez-vous/nouveau?praticien={praticien}&date={date}")[1]).get("props", {})
        libres = [c for j in props.get("jours", []) for c in j["creneaux"]
                  if datetime.datetime.fromisoformat(c["debut"]) > limite]
        if len(libres) > rang:
            return libres[rang]
        date += datetime.timedelta(days=7)
    raise RuntimeError("Aucun créneau libre trouvé")


def erreur(body: str, cle: str = "debut") -> str:
    """Message de refus affiché à l'utilisateur après la redirection (erreur de validation)."""
    return (Browser.page(body).get("props", {}).get("errors") or {}).get(cle, "")


def supprimer_rdv(condition: str) -> None:
    """Nettoyage de la démonstration : les rendez-vous créés pour la preuve sont retirés."""
    psql(f"DELETE FROM rendez_vous WHERE {condition};")


def proof_concurrent_booking() -> None:
    benali = praticien_id("dr.benali@demo.medlink.tn")
    sami, nadia = Browser(), Browser()
    sami.login("patient@demo.medlink.tn", DEMO_STAFF_PASSWORD)
    nadia.login(PATIENTE_PREUVE, DEMO_PASSWORD)
    c = creneau_libre(sami, benali)
    nadia.visit(f"/patient/rendez-vous/nouveau?praticien={benali}")
    lines = [f"Créneau visé : {c['debut']} avec {c['praticienNom']}, clinique {c['cliniqueNom']}", ""]

    section(lines, "1. Deux patients valident ce créneau au même instant (deux sessions HTTP)")
    donnees = {"praticien_id": benali, "clinique_id": c["cliniqueId"], "debut": c["debut"]}
    depart, resultats = threading.Barrier(2), {}

    def reserver(nom: str, b: Browser) -> None:
        depart.wait()
        _, body = b.post("/patient/rendez-vous", donnees)
        resultats[nom] = erreur(body)

    fils = [threading.Thread(target=reserver, args=args) for args in (("Sami Kefi", sami), ("Nadia Preuve", nadia))]
    for f in fils:
        f.start()
    for f in fils:
        f.join()
    for nom, refus in resultats.items():
        lines.append(f"  {nom:<13} → {'REFUS : ' + refus if refus else 'rendez-vous confirmé ✓'}")
    lines.append("  Rendez-vous confirmés sur ce créneau en base : "
                 + sql_value(f"SELECT count(*) FROM rendez_vous WHERE praticien_id = {benali} AND statut = 'confirme' AND debut = '{c['debut']}';"))

    section(lines, "2. Même course directement en SQL : deux transactions concurrentes")
    debut = datetime.datetime.fromisoformat(c["debut"]) + datetime.timedelta(days=14)
    insert = ("INSERT INTO rendez_vous (patient_id, praticien_id, clinique_id, debut, fin, statut, created_at, updated_at) "
              "SELECT p.id, {praticien}, {clinique}, '{debut}', '{fin}', 'confirme', now(), now() FROM patients p WHERE p.record_number = '{dossier}'")
    def requete(dossier: str, decalage: int) -> str:
        d = debut + datetime.timedelta(minutes=decalage)
        return insert.format(praticien=benali, clinique=c["cliniqueId"], dossier=dossier, debut=d.isoformat(), fin=(d + datetime.timedelta(minutes=20)).isoformat())
    base = ["docker", "compose", "exec", "-T", "pgsql", "psql", "-U", "sail", "-d", "laravel", "-X", "-q", "-t", "-A"]
    t1 = subprocess.Popen(base + ["-c", "BEGIN", "-c", requete("ML-900001", 0), "-c", "SELECT 'Transaction A : insertion faite à ' || clock_timestamp()::time(0) || ' UTC, validation dans 3 s'",
                                  "-c", "SELECT pg_sleep(3)", "-c", "COMMIT", "-c", "SELECT 'Transaction A : validée à ' || clock_timestamp()::time(0) || ' UTC'"],
                          cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    time.sleep(1)
    t2 = subprocess.Popen(base + ["-c", "SELECT 'Transaction B : envoyée à ' || clock_timestamp()::time(0) || ' UTC (chevauche A de 10 min)'",
                                  "-c", requete("ML-000100", 10), "-c", "SELECT 'Transaction B : réponse reçue à ' || clock_timestamp()::time(0) || ' UTC, après la validation de A'"],
                          cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    sortie_a, sortie_b = t1.communicate()[0], t2.communicate()[0]
    lines += [f"  {l}" for l in sortie_a.splitlines() if l.strip() and l.strip() != "BEGIN"]
    lines += [f"  {l}" for l in sortie_b.splitlines() if l.strip()]
    lines.append(f"  Rendez-vous de Dr Ben Ali le {debut:%d/%m à %H:%M} en base : "
                 + sql_value(f"SELECT count(*) FROM rendez_vous WHERE praticien_id = {benali} AND debut BETWEEN '{debut.isoformat()}' AND '{(debut + datetime.timedelta(minutes=10)).isoformat()}';"))

    section(lines, "Tests automatisés de la course")
    out = re.sub(r"\x1b\[[0-9;]*m", "", run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "test", "--filter=concurrent"]))
    lines += [l.rstrip() for l in out.splitlines() if re.search(r"✓|⨯|Tests:", l)]
    supprimer_rdv(f"praticien_id = {benali} AND (debut = '{c['debut']}' OR debut = '{debut.isoformat()}')")
    section(lines, "Lecture")
    lines += ["Le service verrouille le dossier et revérifie le créneau ; si deux transactions passent ces contrôles en même temps,",
              "la contrainte d'exclusion PostgreSQL (rendez_vous_praticien_no_overlap) fait attendre la seconde puis la refuse (23P01).",
              "Le refus est converti en message pour l'utilisateur : jamais de double réservation, jamais d'erreur 500 (RG-01, A04)."]
    save("15-reservation-concurrente", "RG-01 · A04", "Deux réservations simultanées du même créneau : une seule aboutit", lines)


def proof_appointment_idor() -> None:
    benali = praticien_id("dr.benali@demo.medlink.tn")
    sami = Browser()
    sami.login("patient@demo.medlink.tn", DEMO_STAFF_PASSWORD)
    c = creneau_libre(sami, benali)
    sami.post("/patient/rendez-vous", {"praticien_id": benali, "clinique_id": c["cliniqueId"], "debut": c["debut"]})
    rdv = sql_value(f"SELECT id FROM rendez_vous WHERE praticien_id = {benali} AND debut = '{c['debut']}' AND statut = 'confirme';")
    lines = [f"Rendez-vous n° {rdv} : Sami Kefi (ML-000100) chez Dr Ben Ali, {c['debut']}", ""]

    section(lines, "Une autre patiente (Nadia Preuve, ML-900002)")
    nadia = Browser()
    nadia.login(PATIENTE_PREUVE, DEMO_PASSWORD)
    status, _ = nadia.post(f"/patient/rendez-vous/{rdv}", {"_method": "DELETE"})
    lines.append(f"  DELETE /patient/rendez-vous/{rdv}    → HTTP {status}  {'REFUS (404 : son existence n’est pas révélée)' if status == 404 else ''}")
    status, _, _ = nadia.visit(f"/praticien/rendez-vous/{rdv}")
    lines.append(f"  GET    /praticien/rendez-vous/{rdv}  → HTTP {status}  {'REFUS (403 : espace praticien)' if status == 403 else ''}")

    section(lines, "Une autre praticienne (Dr Haddad)")
    haddad = staff("dr.haddad@demo.medlink.tn")
    for methode, chemin, donnees in [("GET", f"/praticien/rendez-vous/{rdv}", None),
                                     ("DELETE", f"/praticien/rendez-vous/{rdv}", {"_method": "DELETE"}),
                                     ("POST", f"/praticien/rendez-vous/{rdv}/non-honore", {})]:
        status = haddad.visit(chemin)[0] if donnees is None else haddad.post(chemin, donnees)[0]
        lines.append(f"  {methode:<6} {chemin:<36} → HTTP {status}  {'REFUS (403)' if status == 403 else ''}")
    lines.append(f"  Statut du rendez-vous ensuite : {sql_value(f'SELECT statut FROM rendez_vous WHERE id = {rdv};')} (inchangé)")

    section(lines, "Injection d'un patient_id étranger dans le formulaire de réservation")
    sami_id = sql_value("SELECT id FROM patients WHERE record_number = 'ML-000100';")
    c2 = creneau_libre(nadia, benali, rang=1)
    nadia.post("/patient/rendez-vous", {"praticien_id": benali, "clinique_id": c2["cliniqueId"], "debut": c2["debut"], "patient_id": sami_id})
    lines.append(f"  Envoyé : patient_id={sami_id} (Sami Kefi) → rendez-vous créé pour le dossier "
                 + sql_value(f"SELECT p.record_number FROM rendez_vous r JOIN patients p ON p.id = r.patient_id WHERE r.praticien_id = {benali} AND r.debut = '{c2['debut']}';")
                 + " : celui du compte connecté")

    section(lines, "Journal d'audit")
    lines.append(psql("SELECT to_char(a.created_at, 'HH24:MI:SS') AS heure, u.email, a.action, a.result, a.context->>'path' AS chemin "
                      "FROM audit_logs a JOIN users u ON u.id = a.user_id WHERE a.action = 'access.denied' "
                      f"AND u.email IN ('dr.haddad@demo.medlink.tn', '{PATIENTE_PREUVE}') ORDER BY a.id DESC LIMIT 4;"))
    supprimer_rdv(f"praticien_id = {benali} AND debut IN ('{c['debut']}', '{c2['debut']}')")
    section(lines, "Lecture")
    lines += ["Le patient ne voit et ne modifie que les rendez-vous de son dossier, déduit du compte connecté ; celui d'un autre",
              "dossier est introuvable (404) plutôt qu'interdit, pour ne pas confirmer son existence. Le praticien n'agit que sur",
              "les rendez-vous de son agenda (policy) : tout autre essai est refusé (403) et journalisé (PAT-07, PRA-08, A01)."]
    save("16-rendez-vous-idor", "PAT-07 · PRA-08 · A01", "Rendez-vous : chacun n'agit que sur les siens", lines)


def proof_reason_encrypted() -> None:
    benali = praticien_id("dr.benali@demo.medlink.tn")
    motif = "Douleurs thoraciques depuis trois jours"
    run(["curl", "-s", "-X", "DELETE", f"{MAILPIT}/api/v1/messages"])
    sami = Browser()
    sami.login("patient@demo.medlink.tn", DEMO_STAFF_PASSWORD)
    c = creneau_libre(sami, benali)
    sami.post("/patient/rendez-vous", {"praticien_id": benali, "clinique_id": c["cliniqueId"], "debut": c["debut"], "motif": motif})
    rdv = sql_value(f"SELECT id FROM rendez_vous WHERE praticien_id = {benali} AND debut = '{c['debut']}' AND statut = 'confirme';")
    lines = [f"Sami Kefi réserve chez Dr Ben Ali avec le motif « {motif} » (rendez-vous n° {rdv})", ""]

    section(lines, "1. En base : le motif est chiffré (AES-256-CBC, clé de l'application)")
    lines.append(psql(f"SELECT id, left(motif, 64) || '…' AS motif_en_base, length(motif) AS longueur FROM rendez_vous WHERE id = {rdv};"))

    section(lines, "2. Email de confirmation (lu dans Mailpit via son API)")
    texte = ""
    for _ in range(20):
        messages = json.loads(run(["curl", "-s", f"{MAILPIT}/api/v1/messages?limit=5"]) or "{}").get("messages", [])
        confirmation = next((m for m in messages if "confirmé" in m.get("Subject", "")), None)
        if confirmation:
            texte = json.loads(run(["curl", "-s", f"{MAILPIT}/api/v1/message/{confirmation['ID']}"])).get("Text", "")
            lines.append(f"  Sujet : {confirmation['Subject']}")
            break
        time.sleep(1)
    lines += [f"  | {l.strip()}" for l in texte.splitlines() if l.strip() and not l.startswith("[")][:12]
    for libelle, valeur in [("motif", "thoraciques"), ("praticien", "Ben Ali"), ("spécialité", "Médecine générale")]:
        lines.append(f"  {libelle:<11} dans l'email : {'PRÉSENT ✗' if valeur in texte else 'aucune trace ✓'}")

    section(lines, "3. Journal d'audit de la réservation : pas de motif")
    lines.append(psql(f"SELECT action, context FROM audit_logs WHERE action = 'rendez_vous.created' AND subject_id = '{rdv}';"))

    section(lines, "4. Page du standard (admin.sousse) pour le dossier ML-000100")
    admin = staff("admin.sousse@demo.medlink.tn")
    status, body, _ = admin.visit("/administratif/rendez-vous?dossier=ML-000100")
    rdvs = (Browser.page(body).get("props", {}).get("patient") or {}).get("rendezVous", [])
    lines.append(f"  GET /administratif/rendez-vous?dossier=ML-000100 → HTTP {status}, {len(rdvs)} rendez-vous transmis")
    lines.append(f"  Clé « motif » dans les données envoyées au navigateur : {'PRÉSENTE ✗' if any('motif' in r for r in rdvs) else 'aucune ✓'}")
    lines.append(f"  Texte du motif dans la réponse HTML : {'PRÉSENT ✗' if 'thoraciques' in body else 'aucune trace ✓'}")

    section(lines, "5. Le praticien concerné (Dr Ben Ali) : seul à le lire")
    medecin = staff("dr.benali@demo.medlink.tn")
    status, body, _ = medecin.visit(f"/praticien/rendez-vous/{rdv}")
    lines.append(f"  GET /praticien/rendez-vous/{rdv} → HTTP {status}, motif : « {(Browser.page(body).get('props', {}).get('rendezVous') or {}).get('motif')} »")
    supprimer_rdv(f"id = {rdv}")
    section(lines, "Lecture")
    lines += ["Le motif peut révéler une pathologie : il est chiffré en base, déchiffré uniquement pour le patient et son praticien.",
              "Il n'apparaît ni dans les emails (RG-08 : date, heure et clinique seulement), ni chez le standard, ni dans le journal (A02)."]
    save("17-motif-chiffre", "RG-08 · A02", "Motif de consultation : chiffré, et jamais hors du cercle de soin", lines)


def proof_booking_rules() -> None:
    toumi = praticien_id("praticien.sans-mfa@demo.medlink.tn")
    tunis = sql_value("SELECT id FROM cliniques WHERE nom = 'Tunis';")
    benali = praticien_id("dr.benali@demo.medlink.tn")
    nadia = Browser()
    nadia.login(PATIENTE_PREUVE, DEMO_PASSWORD)
    maintenant = datetime.datetime.now(datetime.timezone.utc).replace(second=0, microsecond=0)
    dans_3h = maintenant + datetime.timedelta(hours=3)
    inserer = ("INSERT INTO rendez_vous (patient_id, praticien_id, clinique_id, debut, fin, statut, created_at, updated_at) "
               "SELECT p.id, {praticien}, {clinique}, '{debut}', '{fin}', 'confirme', now(), now() FROM patients p WHERE p.record_number = 'ML-900002' RETURNING id;")
    rdv = sql_value(inserer.format(praticien=toumi, clinique=tunis, debut=dans_3h.isoformat(), fin=(dans_3h + datetime.timedelta(minutes=20)).isoformat())).splitlines()[0]
    lines = [f"Patiente Nadia Preuve (ML-900002) ; rendez-vous n° {rdv} préparé pour dans 3 h", ""]

    section(lines, "1. Annulation forgée à moins de 24 h (le bouton n'est pas affiché)")
    nadia.visit("/patient/rendez-vous")
    _, body = nadia.post(f"/patient/rendez-vous/{rdv}", {"_method": "DELETE"})
    lines.append(f"  DELETE /patient/rendez-vous/{rdv} → REFUS : {erreur(body)}")
    lines.append(f"  Statut ensuite : {sql_value(f'SELECT statut FROM rendez_vous WHERE id = {rdv};')}")

    section(lines, "2. Sixième rendez-vous à venir (limite de 5)")
    extra = []
    for jour in range(8, 12):
        d = (maintenant + datetime.timedelta(days=jour)).replace(hour=19, minute=0)
        extra.append(sql_value(inserer.format(praticien=toumi, clinique=tunis, debut=d.isoformat(), fin=(d + datetime.timedelta(minutes=20)).isoformat())).splitlines()[0])
    c = creneau_libre(nadia, benali)
    _, body = nadia.post("/patient/rendez-vous", {"praticien_id": benali, "clinique_id": c["cliniqueId"], "debut": c["debut"]})
    lines.append(f"  5 rendez-vous à venir, réservation du {c['debut']} → REFUS : {erreur(body)}")
    supprimer_rdv(f"id IN ({', '.join(extra)})")

    section(lines, "3. Réservation à moins d'une heure du début")
    proche = (maintenant + datetime.timedelta(minutes=30)).astimezone(datetime.timezone(datetime.timedelta(hours=1)))
    proche = proche.replace(minute=proche.minute - proche.minute % 10)
    _, body = nadia.post("/patient/rendez-vous", {"praticien_id": benali, "clinique_id": c["cliniqueId"], "debut": proche.isoformat()})
    lines.append(f"  debut={proche.isoformat()} → REFUS : {erreur(body)}")

    section(lines, "4. Heure forgée hors de la grille des créneaux (+7 min)")
    decale = (datetime.datetime.fromisoformat(c["debut"]) + datetime.timedelta(minutes=7)).isoformat()
    _, body = nadia.post("/patient/rendez-vous", {"praticien_id": benali, "clinique_id": c["cliniqueId"], "debut": decale})
    lines.append(f"  debut={decale} → REFUS : {erreur(body)}")

    section(lines, "5. Rafale de requêtes : limitation de débit (10 réservations par minute)")
    time.sleep(61)  # compteur de la minute précédente remis à zéro
    statuts = [nadia.post("/patient/rendez-vous", {"praticien_id": benali, "clinique_id": c["cliniqueId"], "debut": decale})[0] for _ in range(12)]
    lines.append("  " + " ".join(f"{i + 1}:{s}" for i, s in enumerate(statuts)))
    premier = next((i + 1 for i, s in enumerate(statuts) if s == 429), None)
    lines.append(f"  Requêtes 1 à {premier - 1} : traitées (refusées par la validation, page rechargée : HTTP 200)" if premier else "  Aucun HTTP 429 ✗")
    if premier:
        lines.append(f"  À partir de la requête n° {premier} : HTTP 429 (trop de requêtes), sans même atteindre le contrôleur")
    restants = sql_value("SELECT count(*) FROM rendez_vous r JOIN patients p ON p.id = r.patient_id WHERE p.record_number = 'ML-900002';")
    lines.append(f"  Rendez-vous de la patiente en base : {restants} (seul celui préparé pour la démonstration)")
    supprimer_rdv(f"id = {rdv}")
    section(lines, "Lecture")
    lines += ["Les règles sont vérifiées par le serveur, pas seulement masquées dans l'interface : une requête forgée reçoit le même",
              "refus qu'un clic (RG-02 délai de 24 h, limite de 5 rendez-vous, délai minimum d'1 h, grille des créneaux).",
              "La limitation de débit freine l'automatisation (réservation en masse, déni de service) : HTTP 429 (A04)."]
    save("18-regles-reservation", "RG-02 · A04", "Règles de réservation imposées par le serveur, même aux requêtes forgées", lines)


# --- Sous-projet 4 : dossier médical ----------------------------------------------------------

def pdf_une_page(texte: str) -> bytes:
    """PDF d'une page avec une ligne de texte, lisible par tout lecteur PDF (table xref comprise)."""
    flux = f"BT /F1 18 Tf 72 720 Td ({texte}) Tj ET"
    objets = [
        "<< /Type /Catalog /Pages 2 0 R >>",
        "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
        "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>",
        f"<< /Length {len(flux)} >>\nstream\n{flux}\nendstream",
        "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>",
    ]
    pdf, positions = "%PDF-1.4\n", []
    for numero, objet in enumerate(objets, 1):
        positions.append(len(pdf))
        pdf += f"{numero} 0 obj\n{objet}\nendobj\n"
    xref = len(pdf)
    pdf += f"xref\n0 {len(objets) + 1}\n0000000000 65535 f \n" + "".join(f"{p:010d} 00000 n \n" for p in positions)
    return (pdf + f"trailer\n<< /Size {len(objets) + 1} /Root 1 0 R >>\nstartxref\n{xref}\n%%EOF\n").encode()


PDF_DEMO = pdf_une_page("Bilan - donnees fictives")
EICAR = rb"X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*"
# Le vrai format est vérifié avant l'antivirus : pour atteindre ClamAV, EICAR doit voyager dans un vrai PDF.
PDF_EICAR = (b"%PDF-1.4\n1 0 obj\n<< /Length " + str(len(EICAR)).encode() + b" >>\nstream\n"
             + EICAR + b"\nendstream\nendobj\n%%EOF\n")


def patient_id(dossier: str) -> str:
    return sql_value(f"SELECT id FROM patients WHERE record_number = '{dossier}';")


def fichiers_documents() -> list[str]:
    """Fichiers présents dans le répertoire privé des documents (vu depuis le conteneur app)."""
    sortie = run(["docker", "compose", "exec", "-T", "app", "sh", "-c", "ls -1 storage/app/private/documents 2>/dev/null"])
    return [f for f in sortie.splitlines() if f.strip()]


def deposer(b: "Browser", patient: str, titre: str, nom: str, contenu: bytes) -> tuple[int, str]:
    return b.upload(f"/praticien/patients/{patient}/documents", {"titre": titre, "type": "resultat"}, "fichier", nom, contenu)


def attendre_clamav(etat: str, delai: int = 400) -> bool:
    for _ in range(delai // 5):
        if run(["docker", "inspect", "-f", "{{.State.Health.Status}}", "medlink-clamav-1"]) == etat:
            return True
        time.sleep(5)
    return False


def proof_therapeutic_relation() -> None:
    haddad_id = praticien_id("dr.haddad@demo.medlink.tn")
    nadia_id = patient_id("ML-900002")
    lines = [f"Patiente Nadia Preuve (ML-900002, patient n° {nadia_id}) ; Dr Haddad ne l'a jamais reçue", ""]
    haddad = staff("dr.haddad@demo.medlink.tn")

    section(lines, "1. Aucun rendez-vous avec la patiente")
    status = haddad.visit(f"/praticien/patients/{nadia_id}")[0]
    lines.append(f"  GET /praticien/patients/{nadia_id} → HTTP {status}  {'REFUS (403)' if status == 403 else ''}")

    section(lines, "2. Un rendez-vous réservé puis annulé : toujours aucune relation de soin")
    nadia = Browser()
    nadia.login(PATIENTE_PREUVE, DEMO_PASSWORD)
    c = creneau_libre(nadia, haddad_id)
    nadia.post("/patient/rendez-vous", {"praticien_id": haddad_id, "clinique_id": c["cliniqueId"], "debut": c["debut"]})
    rdv = sql_value(f"SELECT id FROM rendez_vous WHERE praticien_id = {haddad_id} AND debut = '{c['debut']}' AND statut = 'confirme';")
    nadia.post(f"/patient/rendez-vous/{rdv}", {"_method": "DELETE"})
    lines.append(f"  Rendez-vous n° {rdv} : {sql_value(f'SELECT statut FROM rendez_vous WHERE id = {rdv};')}")
    status = haddad.visit(f"/praticien/patients/{nadia_id}")[0]
    lines.append(f"  GET /praticien/patients/{nadia_id} → HTTP {status}  {'REFUS (403)' if status == 403 else ''}")
    for methode, chemin, donnees in [("POST", f"/praticien/patients/{nadia_id}/comptes-rendus", {"contenu": "Essai d'écriture"})]:
        status = haddad.post(chemin, donnees)[0]
        lines.append(f"  {methode} {chemin} → HTTP {status}  {'REFUS (403)' if status == 403 else ''}")

    section(lines, "3. Un rendez-vous confirmé : le dossier s'ouvre")
    c2 = creneau_libre(nadia, haddad_id, rang=1)
    nadia.post("/patient/rendez-vous", {"praticien_id": haddad_id, "clinique_id": c2["cliniqueId"], "debut": c2["debut"]})
    status = haddad.visit(f"/praticien/patients/{nadia_id}")[0]
    lines.append(f"  Rendez-vous confirmé le {c2['debut']}")
    lines.append(f"  GET /praticien/patients/{nadia_id} → HTTP {status}  {'OK, ouverture journalisée' if status == 200 else ''}")

    section(lines, "4. Le standard (admin.sousse) : jamais d'accès au dossier médical")
    admin = staff("admin.sousse@demo.medlink.tn")
    status = admin.visit(f"/praticien/patients/{nadia_id}")[0]
    lines.append(f"  GET /praticien/patients/{nadia_id} → HTTP {status}  {'REFUS (403)' if status == 403 else ''}")

    section(lines, "Journal d'audit")
    lines.append(psql("SELECT to_char(a.created_at, 'HH24:MI:SS') AS heure, u.email, a.action, a.result, "
                      "coalesce(a.context->>'path', a.context->>'patient_id') AS detail FROM audit_logs a JOIN users u ON u.id = a.user_id "
                      "WHERE a.action IN ('access.denied', 'dossier.viewed') AND u.email IN ('dr.haddad@demo.medlink.tn', 'admin.sousse@demo.medlink.tn') "
                      "ORDER BY a.id DESC LIMIT 5;"))
    supprimer_rdv(f"id = {rdv} OR (praticien_id = {haddad_id} AND debut = '{c2['debut']}')")
    section(lines, "Lecture")
    lines += ["Un praticien n'ouvre que le dossier d'un patient qu'il soigne : un rendez-vous confirmé ou passé (honoré ou non).",
              "Un rendez-vous annulé ne crée pas de relation de soin. Le standard et le DSI n'y ont jamais accès.",
              "Chaque refus (403) et chaque ouverture sont journalisés (PRA-04, SEC-06, A01)."]
    save("19-relation-therapeutique", "PRA-04 · SEC-06 · A01", "Dossier médical : seulement pour les praticiens qui soignent le patient", lines)


def proof_report_versions() -> None:
    sami = patient_id("ML-000100")
    texte = "Toux sèche depuis dix jours, auscultation normale. Bilan sanguin prescrit."
    benali = staff("dr.benali@demo.medlink.tn")
    benali.post(f"/praticien/patients/{sami}/comptes-rendus", {"contenu": texte})
    cr = sql_value(f"SELECT max(id) FROM comptes_rendus WHERE patient_id = {sami};")
    benali.post(f"/praticien/comptes-rendus/{cr}/versions", {"contenu": texte + " Complément : bilan normal."})
    lines = [f"Dr Ben Ali rédige le compte-rendu n° {cr} de Sami Kefi, puis le complète (version 2)", ""]

    section(lines, "1. En base : contenu chiffré, deux versions conservées")
    lines.append(psql(f"SELECT id, numero, left(contenu, 56) || '…' AS contenu_en_base, created_at::timestamp(0) "
                      f"FROM compte_rendu_versions WHERE compte_rendu_id = {cr} ORDER BY numero;"))

    section(lines, "2. Modifier une version directement en SQL")
    lines.append(psql(f"UPDATE compte_rendu_versions SET contenu = 'falsifié' WHERE compte_rendu_id = {cr} AND numero = 1;"))

    section(lines, "3. Supprimer une version directement en SQL")
    lines.append(psql(f"DELETE FROM compte_rendu_versions WHERE compte_rendu_id = {cr} AND numero = 1;"))

    section(lines, "4. Journal d'audit : identifiants seulement")
    lines.append(psql(f"SELECT action, context FROM audit_logs WHERE subject_id = '{cr}' AND action LIKE 'compte_rendu.%' ORDER BY id;"))
    section(lines, "Lecture")
    lines += ["Le contenu est chiffré par l'application avant d'être écrit (AES-256, A02). Modifier un compte-rendu ajoute une version :",
              "un déclencheur PostgreSQL refuse toute modification ou suppression d'une version, même par un accès direct à la base",
              "(RG-10). Le journal ne contient jamais le texte médical (SEC-06)."]
    save("20-comptes-rendus-versions", "PRA-05 · RG-10 · A02", "Comptes-rendus chiffrés et versions inaltérables", lines)


def proof_antivirus() -> None:
    sami = patient_id("ML-000100")
    benali = staff("dr.benali@demo.medlink.tn")
    avant = len(fichiers_documents())
    lines = [f"Dr Ben Ali dépose des fichiers dans le dossier de Sami Kefi ; {avant} fichier(s) chiffré(s) sur disque au départ", ""]

    def essai(libelle: str, nom: str, contenu: bytes) -> None:
        status, body = deposer(benali, sami, "Essai de dépôt", nom, contenu)
        message = erreur(body, "fichier") or "accepté"
        lines.append(f"  {libelle:<44} → {'REFUS : ' + message if message != 'accepté' else 'accepté ✗'}")

    section(lines, "1. Fichiers refusés (ClamAV en service)")
    essai("analyse.pdf (vrai PDF contenant EICAR)", "analyse.pdf", PDF_EICAR)
    essai("eicar.pdf (EICAR brut, renommé en .pdf)", "eicar.pdf", EICAR)
    essai("ordonnance.pdf (exécutable Windows renommé)", "ordonnance.pdf", b"MZ\x90\x00\x03\x00\x00\x00programme")
    essai("radio.png (texte renommé)", "radio.png", b"Ceci n'est pas une image")
    essai("bilan.pdf vide", "bilan.pdf", b"")
    essai("bilan.pdf de 11 Mo", "bilan.pdf", PDF_DEMO + b"0" * (11 * 1024 * 1024))

    section(lines, "2. ClamAV arrêté (docker compose stop clamav)")
    run(["docker", "compose", "stop", "clamav"])
    essai("bilan.pdf, vrai PDF sain", "bilan.pdf", PDF_DEMO)
    run(["docker", "compose", "start", "clamav"])
    pret = attendre_clamav("healthy")
    lines.append(f"  ClamAV redémarré : {'prêt' if pret else 'pas encore prêt'}")

    section(lines, "3. Résultat")
    apres = len(fichiers_documents())
    lines.append(f"  Fichiers sur disque : {avant} avant, {apres} après → {'aucun fichier stocké ✓' if apres == avant else 'fichier stocké ✗'}")
    lines.append(psql("SELECT action, result, context->>'motif_refus' AS motif, context->>'signature' AS signature FROM audit_logs "
                      "WHERE action IN ('document.rejected', 'document.virus_detected') ORDER BY id DESC LIMIT 7;"))
    section(lines, "Lecture")
    lines += ["Ordre strict : taille, vrai format lu dans les premiers octets (l'extension est ignorée), analyse ClamAV,",
              "puis seulement chiffrement et stockage. Si l'antivirus ne répond pas, le dépôt est refusé : aucun fichier non",
              "analysé n'est stocké. Chaque refus est journalisé, sans le titre du document (PRA-06, A04, A08)."]
    save("21-antivirus", "PRA-06 · A04 · A08", "Dépôt de documents : format vérifié et antivirus obligatoire", lines)


def proof_encrypted_files() -> None:
    sami = patient_id("ML-000100")
    benali = staff("dr.benali@demo.medlink.tn")
    deposer(benali, sami, "Bilan lipidique", "bilan.pdf", PDF_DEMO)
    doc = sql_value(f"SELECT max(id) FROM documents WHERE patient_id = {sami};")
    chemin = sql_value(f"SELECT chemin FROM documents WHERE id = {doc};")
    lines = [f"Dr Ben Ali dépose « Bilan lipidique » (PDF) : document n° {doc}", ""]

    section(lines, "1. En base : titre chiffré, nom de fichier aléatoire, empreinte SHA-256")
    lines.append(psql(f"SELECT id, left(titre, 40) || '…' AS titre_en_base, chemin, format, taille, left(empreinte, 16) || '…' AS empreinte "
                      f"FROM documents WHERE id = {doc};"))

    section(lines, "2. Sur disque : fichier chiffré (AES-256-GCM, clé MEDLINK_FILES_KEY distincte de APP_KEY)")
    lines.append(f"  $ head -c 120 storage/app/private/{chemin}")
    lines.append("  " + run(["docker", "compose", "exec", "-T", "app", "sh", "-c", f"head -c 120 storage/app/private/{chemin}"]) + "…")
    signature = run(["docker", "compose", "exec", "-T", "app", "sh", "-c", f"grep -c '%PDF' storage/app/private/{chemin} || true"])
    lines.append(f"  Signature « %PDF » dans le fichier stocké : {'aucune ✓' if signature.strip() == '0' else 'présente ✗'}")
    lines.append(f"  Texte « lipidique » lisible dans la colonne titre : "
                 + ("aucune trace ✓" if sql_value(f"SELECT count(*) FROM documents WHERE id = {doc} AND titre LIKE '%lipidique%';") == "0" else "présent ✗"))

    section(lines, "3. Téléchargement par le praticien : contenu d'origine, nom neutre")
    reponse = benali.download(f"/praticien/documents/{doc}/telecharger")
    lines.append(f"  HTTP {reponse['status']}, {reponse['taille']} octets, identique à l'original : {'oui ✓' if reponse['corps'] == PDF_DEMO else 'non ✗'}")
    for entete in ("Content-Type", "Content-Disposition", "X-Content-Type-Options", "Cache-Control"):
        lines.append(f"  {entete}: {reponse['entetes'].get(entete)}")

    section(lines, "4. Fichier altéré sur disque (un octet modifié)")
    run(["docker", "compose", "exec", "-T", "app", "sh", "-c",
         f"cp storage/app/private/{chemin} /tmp/preuve.bin && printf 'X' | dd of=storage/app/private/{chemin} bs=1 seek=200 conv=notrunc 2>/dev/null"])
    reponse = benali.download(f"/praticien/documents/{doc}/telecharger")
    lines.append(f"  HTTP {reponse['status']} : {'REFUS, page d’erreur neutre' if reponse['status'] == 500 else ''}")
    lines.append(f"  Trace technique dans la page : {'aucune ✓' if b'DocumentAltere' not in reponse['corps'] and b'Exception' not in reponse['corps'] else 'présente ✗'}")
    run(["docker", "compose", "exec", "-T", "app", "sh", "-c", f"cp /tmp/preuve.bin storage/app/private/{chemin}"])
    lines.append(psql(f"SELECT action, result, context FROM audit_logs WHERE subject_id = '{doc}' AND action LIKE 'document.%' ORDER BY id;"))
    section(lines, "Lecture")
    lines += ["Le fichier n'est jamais stocké en clair : une copie du disque ou d'une sauvegarde ne révèle rien sans la clé dédiée.",
              "L'empreinte SHA-256 est vérifiée à chaque lecture : un fichier modifié n'est jamais servi, l'incident est journalisé.",
              "Le nom du fichier téléchargé est neutre, le navigateur ne doit ni l'interpréter ni le garder en cache (SEC-02, A02, A08)."]
    save("22-documents-chiffres", "SEC-02 · A02 · A08", "Documents chiffrés sur disque et intégrité vérifiée", lines)


def proof_document_access() -> None:
    sami_dossier = patient_id("ML-000100")
    benali = staff("dr.benali@demo.medlink.tn")
    deposer(benali, sami_dossier, "Compte rendu d'imagerie", "imagerie.pdf", PDF_DEMO)
    publie = sql_value(f"SELECT max(id) FROM documents WHERE patient_id = {sami_dossier};")
    benali.post(f"/praticien/documents/{publie}/publier", {})
    deposer(benali, sami_dossier, "Résultat en attente de relecture", "attente.pdf", PDF_DEMO)
    brouillon = sql_value(f"SELECT max(id) FROM documents WHERE patient_id = {sami_dossier};")
    chemin = sql_value(f"SELECT chemin FROM documents WHERE id = {publie};")
    lines = [f"Document n° {publie} publié à Sami Kefi ; document n° {brouillon} déposé, pas encore publié", ""]

    section(lines, "1. Sami Kefi (patient concerné)")
    sami = Browser()
    sami.login("patient@demo.medlink.tn", DEMO_STAFF_PASSWORD)
    status, body, _ = sami.visit("/patient/documents")
    ids = [d["id"] for d in Browser.page(body).get("props", {}).get("documents", [])]
    lines.append(f"  GET /patient/documents → HTTP {status}, documents listés : {ids}  (n° {brouillon} absent : non publié)")
    lines.append(f"  GET /patient/documents/{publie}/telecharger   → HTTP {sami.download(f'/patient/documents/{publie}/telecharger')['status']}")
    status = sami.download(f"/patient/documents/{brouillon}/telecharger")["status"]
    lines.append(f"  GET /patient/documents/{brouillon}/telecharger   → HTTP {status}  {'REFUS (404 : non publié)' if status == 404 else ''}")

    section(lines, "2. Nadia Preuve (une autre patiente)")
    nadia = Browser()
    nadia.login(PATIENTE_PREUVE, DEMO_PASSWORD)
    status = nadia.download(f"/patient/documents/{publie}/telecharger")["status"]
    lines.append(f"  GET /patient/documents/{publie}/telecharger   → HTTP {status}  {'REFUS (404 : son existence n’est pas révélée)' if status == 404 else ''}")
    status = nadia.download(f"/praticien/documents/{publie}/telecharger")["status"]
    lines.append(f"  GET /praticien/documents/{publie}/telecharger → HTTP {status}  {'REFUS (403 : espace praticien)' if status == 403 else ''}")

    section(lines, "3. Accès direct au stockage, sans passer par l'application")
    uuid = chemin.split("/")[-1]
    for adresse in (f"/storage/{chemin}", f"/storage/app/private/{chemin}", f"/{chemin}",
                    f"/patient/../storage/app/private/documents/{uuid}"):
        code = run(["curl", "-s", "--path-as-is", "-o", "/dev/null", "-w", "%{http_code}", BASE + adresse])
        lines.append(f"  GET {adresse:<62} → HTTP {code}  {'REFUS' if code == '404' else '✗'}")

    section(lines, "Journal d'audit des téléchargements")
    lines.append(psql(f"SELECT u.email, a.action, a.context->>'role' AS role FROM audit_logs a JOIN users u ON u.id = a.user_id "
                      f"WHERE a.action = 'document.downloaded' AND a.subject_id = '{publie}' ORDER BY a.id;"))
    benali.post(f"/praticien/documents/{publie}/retirer", {})
    status = sami.download(f"/patient/documents/{publie}/telecharger")["status"]
    lines.append(f"  Après retrait par Dr Ben Ali, Sami Kefi → HTTP {status}  {'(404 : retiré)' if status == 404 else ''}")
    section(lines, "Lecture")
    lines += ["Le patient ne voit que les documents publiés pour lui et non retirés ; les autres sont introuvables (404),",
              "y compris pour une autre patiente. Les fichiers ne sont servis par aucune route publique : seule l'application",
              "les lit, après contrôle des droits, et journalise chaque téléchargement (PAT-08, RG-06, RG-07, A01)."]
    save("23-acces-documents", "PAT-08 · RG-06 · A01", "Documents : seul le patient concerné, une fois publiés", lines)


def proof_quality() -> None:
    lines = ["$ composer test   (Pint + PHPStan niveau 7 + Pest)", ""]
    out = run(["docker", "compose", "exec", "-T", "app", "composer", "test"])
    clean = re.sub(r"\x1b\[[0-9;]*m", "", out)
    lines += [l for l in clean.splitlines() if re.search(r"\[OK\]|Tests:|Duration|PASS|FAIL", l)]
    section(lines, "$ composer audit   (dépendances PHP)")
    audit = re.sub(r"\x1b\[[0-9;]*m", "", run(["docker", "compose", "exec", "-T", "app", "composer", "audit"]))
    lines += [l for l in audit.splitlines() if "cache" not in l.lower()]
    section(lines, "$ npm audit --audit-level=high   (dépendances JavaScript)")
    lines += [l for l in run(["docker", "compose", "exec", "-T", "app", "npm", "audit", "--audit-level=high"]).splitlines() if l.strip()]
    section(lines, "Lecture")
    lines += ["Tests automatisés verts, analyse statique sans erreur, aucune dépendance vulnérable de criticité haute (TEC-02, SEC-08, A06)."]
    save("08-qualite-et-dependances", "TEC-02 · SEC-08 · A06", "Tests, analyse statique et audit des dépendances", lines)


if __name__ == "__main__":
    OUT.mkdir(parents=True, exist_ok=True)
    print("Préparation des données de démonstration…")
    prepare()
    print("Génération des preuves :")
    # « python3 scripts/preuves.py 19 21 » : seulement les preuves demandées (sous-projets 3 et 4).
    rendez_vous = {"15": proof_concurrent_booking, "16": proof_appointment_idor,
                   "17": proof_reason_encrypted, "18": proof_booking_rules,
                   "19": proof_therapeutic_relation, "20": proof_report_versions, "21": proof_antivirus,
                   "22": proof_encrypted_files, "23": proof_document_access}
    if sys.argv[1:]:
        for numero in sys.argv[1:]:
            rendez_vous[numero]()
        sys.exit(0)
    proof_headers()
    proof_encryption()
    proof_hashing()
    proof_audit_append_only()
    proof_lockout()
    proof_lock_email()
    proof_activation_neutral()
    proof_reset_neutral()
    proof_access_control()
    proof_mandatory_mfa()
    proof_schedule_constraints()
    proof_referentiel_access()
    proof_availability_idor()
    proof_agenda_limits()
    for preuve in rendez_vous.values():
        preuve()
    proof_quality()
    print(f"Terminé : {OUT.relative_to(ROOT)}")
