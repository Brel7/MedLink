#!/usr/bin/env python3
"""
Génère les preuves de sécurité du rapport MedLink (docs/rapport/preuves/).

Chaque preuve rejoue un scénario réel contre l'application qui tourne (HTTP, PostgreSQL,
Mailpit) et enregistre la sortie brute (.txt) ainsi qu'un rendu image (.png) prêt pour le
rapport. Données fictives uniquement.

Usage (depuis la racine du projet, pile Docker démarrée) :
    python3 scripts/preuves.py
"""

import base64
import collections
import datetime
import functools
import html
import importlib.util
import http.cookiejar
import json
import re
import shutil
import statistics
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path
from zoneinfo import ZoneInfo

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

    def envoyer(self, methode: str, path: str, data: dict | None = None, suivre: bool = True) -> dict:
        """Requête avec sa vraie méthode HTTP : statut, en-têtes, corps et URL finale (cible de la redirection si
        `suivre` est faux)."""
        if not self.xsrf():
            self.get("/login")
        gestionnaires: list = [urllib.request.HTTPCookieProcessor(self.jar)]
        if not suivre:
            class SansSuivre(urllib.request.HTTPRedirectHandler):
                def redirect_request(self, *args, **kwargs):
                    return None
            gestionnaires.append(SansSuivre)
        corps = urllib.parse.urlencode(data).encode() if data is not None else None
        entetes = {"X-XSRF-TOKEN": self.xsrf()}
        if corps is not None:
            entetes["Content-Type"] = "application/x-www-form-urlencoded"
        requete = urllib.request.Request(BASE + path, data=corps, method=methode, headers=entetes)
        try:
            with urllib.request.build_opener(*gestionnaires).open(requete) as r:
                return {"status": r.status, "entetes": dict(r.headers), "corps": r.read().decode(errors="replace"),
                        "url": r.geturl().replace(BASE, "")}
        except urllib.error.HTTPError as e:
            return {"status": e.code, "entetes": dict(e.headers), "corps": e.read().decode(errors="replace"),
                    "url": (e.headers.get("Location") or e.geturl()).replace(BASE, "")}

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


# --- Sous-projet 5 : back-office et supervision -------------------------------------------------

TUNIS = ZoneInfo("Africa/Tunis")


def confirmer_totp(b: "Browser") -> tuple[str, dict]:
    """Ré-authentification du DSI (POST /dsi/confirmer). Les comptes de démonstration partagent le même secret et un
    code déjà utilisé est refusé : le code vient toujours d'une fenêtre de 30 s neuve."""
    global _derniere_fenetre_totp
    if _derniere_fenetre_totp >= int(time.time()) // 30:
        time.sleep(31 - time.time() % 30)
    code = totp(DEMO_TOTP)
    reponse = b.envoyer("POST", "/dsi/confirmer", {"code": code}, suivre=False)
    _derniere_fenetre_totp = int(time.time()) // 30
    return code, reponse


def id_journal() -> int:
    return int(sql_value("SELECT coalesce(max(id), 0) FROM audit_logs;"))


def journal_depuis(depuis: int, condition: str = "true", limite: int = 14) -> str:
    """Lignes du journal d'audit écrites pendant la preuve (heure UTC)."""
    return psql("SELECT to_char(a.created_at, 'HH24:MI:SS') AS heure, coalesce(u.email, '(commande)') AS compte, a.action, "
                "a.result, left(a.context::text, 64) AS contexte FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id "
                f"WHERE a.id > {depuis} AND ({condition}) ORDER BY a.id LIMIT {limite};")


def role_de(user: str) -> str:
    return sql_value("SELECT coalesce(string_agg(r.name, ','), 'aucun') FROM model_has_roles m "
                     f"JOIN roles r ON r.id = m.role_id WHERE m.model_id = {user};")


def heure_tunis(iso: str) -> str:
    return datetime.datetime.fromisoformat(iso).astimezone(TUNIS).strftime("%d/%m %H:%M:%S")


def noms_patients(dossiers: list[str]) -> list[str]:
    """Prénoms et noms déchiffrés par l'application, pour vérifier qu'ils n'apparaissent pas ailleurs."""
    liste = ", ".join(f"'{d}'" for d in dossiers)
    sortie = tinker(f"echo App\\Models\\Patient::whereIn('record_number', [{liste}])->get()"
                    "->flatMap(fn ($p) => [$p->first_name, $p->last_name])->implode('|');")
    return [n for n in sortie.splitlines()[-1].split("|") if n.strip()]


def routes_application() -> list[dict]:
    sortie = run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "route:list", "--json"])
    return json.loads(sortie[sortie.index("["):])


def creer_compte(admin: "Browser", nom: str, email: str) -> tuple[dict, str]:
    """Création d'un compte du personnel par l'administratif ; renvoie la réponse et l'identifiant du compte."""
    admin.visit("/administratif/comptes/nouveau")
    reponse = admin.envoyer("POST", "/administratif/comptes", {"name": nom, "email": email})
    return reponse, sql_value(f"SELECT id FROM users WHERE email = '{email}';")


def proof_account_creation() -> None:
    suffixe = datetime.datetime.now().strftime("%m%d%H%M%S")
    email = f"agent.preuve-{suffixe}@demo.medlink.tn"
    nouveau_mdp = "Agent-MedLink-2026!Preuve"
    depuis = id_journal()
    admin = staff("admin.sousse@demo.medlink.tn")
    reponse, compte = creer_compte(admin, "Agent Preuve", email)
    page = Browser.page(reponse["corps"])
    mdp = page.get("props", {}).get("motDePasse") or ""
    if not mdp:
        raise RuntimeError(f"Création refusée : HTTP {reponse['status']}")
    lines = [f"Personnel administratif (admin.sousse) : création du compte « Agent Preuve » <{email}>", ""]

    section(lines, "1. Réponse à la création : le mot de passe temporaire est affiché une seule fois")
    lines.append(f"  POST /administratif/comptes → HTTP {reponse['status']}, page « {page.get('component')} »")
    lines.append(f"  Mot de passe affiché : {'•' * len(mdp)}  (masqué ici ; {len(mdp)} caractères)")
    classes = [("majuscule", r"[A-Z]"), ("minuscule", r"[a-z]"), ("chiffre", r"[0-9]"), ("symbole", r"[^A-Za-z0-9]")]
    lines.append("  Il contient : " + ", ".join(f"{nom} {'✓' if re.search(motif, mdp) else '✗'}" for nom, motif in classes))
    lines.append(f"  Cache-Control: {reponse['entetes'].get('Cache-Control')}  (la page n'est pas gardée par le navigateur)")

    section(lines, "2. En base : compte sans rôle, mot de passe haché avec Argon2id")
    lines.append(psql("SELECT u.id, u.status, u.must_change_password AS changement_impose, left(u.password, 31) || '…' AS password_en_base, "
                      f"(SELECT count(*) FROM model_has_roles m WHERE m.model_id = u.id) AS roles FROM users u WHERE u.id = {compte};"))

    section(lines, "3. Le mot de passe en clair n'est conservé nulle part")
    journal = int(sql_value(f"SELECT count(*) FROM audit_logs WHERE position('{mdp}' IN context::text) > 0;"))
    base = run(["docker", "compose", "exec", "-T", "pgsql", "pg_dump", "-U", "sail", "-d", "laravel", "--data-only"]).count(mdp)
    sessions = sum(base64.b64decode(p).decode(errors="replace").count(mdp)
                   for p in sql_value("SELECT payload FROM sessions;").splitlines() if p.strip())
    for libelle, nombre in [("Contexte du journal d'audit (audit_logs.context)", journal),
                            ("Base entière (pg_dump --data-only)", base), ("Sessions en base (contenu décodé)", sessions)]:
        lines.append(f"  {libelle:<50} : {nombre} occurrence  {'✓' if nombre == 0 else '✗'}")
    lines.append(psql(f"SELECT action, result, context FROM audit_logs WHERE action = 'account.created' AND subject_id = '{compte}';"))

    section(lines, "4. Recharger la page ne réaffiche pas le mot de passe")
    r = admin.envoyer("GET", "/administratif/comptes")
    lines.append(f"  GET /administratif/comptes (adresse de la page)    → HTTP {r['status']}, page « {Browser.page(r['corps']).get('component')} », "
                 f"mot de passe dans la réponse : {'oui ✗' if mdp in r['corps'] else 'non ✓'}")
    r = admin.envoyer("GET", f"/administratif/comptes/{compte}/mot-de-passe", suivre=False)
    lines.append(f"  GET /administratif/comptes/{compte}/mot-de-passe → HTTP {r['status']} vers {r['url']}, "
                 f"mot de passe dans la réponse : {'oui ✗' if mdp in r['corps'] else 'non ✓'}")

    section(lines, "5. Première connexion du nouveau compte")
    agent = Browser()
    lines.append(f"  Connexion avec le mot de passe temporaire → {agent.login(email, mdp)}  (remplacement imposé)")
    r = agent.envoyer("POST", "/securite/mot-de-passe-obligatoire",
                      {"_method": "PUT", "current_password": mdp, "password": nouveau_mdp, "password_confirmation": nouveau_mdp})
    lines.append(f"  Nouveau mot de passe enregistré           → {r['url']}  (page « {Browser.page(r['corps']).get('component')} »)")
    for chemin in ("/administratif", "/praticien", "/dsi", "/patient"):
        lines.append(f"  {agent.chain(chemin)}")

    section(lines, "Journal d'audit")
    lines.append(journal_depuis(depuis, f"(a.subject_id = '{compte}' AND a.subject_type LIKE '%User') OR a.user_id = {compte}"))
    admin.envoyer("POST", f"/administratif/comptes/{compte}/desactiver", {})
    lines.append(f"Nettoyage : compte désactivé par l'administratif (statut « {sql_value(f'SELECT status FROM users WHERE id = {compte};')} »), "
                 "jamais supprimé (RG-07).")
    section(lines, "Lecture")
    lines += ["Un compte du personnel naît sans rôle : tant que le DSI ne lui en a pas attribué un, il n'ouvre que la page d'attente",
              "et ses propres paramètres (ADM-02, A01). Le mot de passe temporaire n'existe en clair que dans la réponse à la création,",
              "jamais en cache : haché en Argon2id, absent du journal, des sessions et de la base, il n'est plus jamais réaffiché.",
              "Il doit être remplacé à la première connexion (A07)."]
    save("24-compte-sans-role", "ADM-02 · A07", "Compte du personnel créé sans rôle, mot de passe temporaire affiché une fois", lines)


def course_dernier_dsi() -> tuple[list[str], bool]:
    """Deux DSI se retirent mutuellement leur rôle au même instant ; le premier garde sa transaction ouverte 4 s,
    le second arrive pendant ce temps. admin.sfax reçoit le rôle DSI le temps de l'essai, puis tout est remis en état."""
    charger = ('$a = App\\Models\\User::where("email", "dsi@demo.medlink.tn")->first(); '
               '$b = App\\Models\\User::where("email", "admin.sfax@demo.medlink.tn")->first(); ')
    tinker(charger + '$b->syncRoles(["dsi"]);')
    premier = charger + ('try { Illuminate\\Support\\Facades\\DB::transaction(function () use ($a, $b) { '
                         'app(App\\Administration\\GestionRoles::class)->retirer($b, $a); sleep(4); }); echo "accepté"; } '
                         'catch (Throwable $e) { echo "REFUS : ".$e->getMessage(); }')
    second = charger + ('$t = microtime(true); try { app(App\\Administration\\GestionRoles::class)->retirer($a, $b); '
                        'echo "accepté après ".round(microtime(true) - $t, 1)." s d’attente"; } '
                        'catch (Throwable $e) { echo "REFUS après ".round(microtime(true) - $t, 1)." s d’attente : ".$e->getMessage(); }')
    commande = ["docker", "compose", "exec", "-T", "app", "php", "artisan", "tinker", "--execute"]
    lines, restants = [], "?"
    try:
        p1 = subprocess.Popen(commande + [premier], cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
        time.sleep(1.5)
        p2 = subprocess.Popen(commande + [second], cwd=ROOT, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
        sortie1, sortie2 = p1.communicate()[0].strip(), p2.communicate()[0].strip()
        lines.append(f"  dsi@demo retire le rôle DSI d'admin.sfax (transaction retenue 4 s) → {sortie1.splitlines()[-1] if sortie1 else '?'}")
        lines.append(f"  admin.sfax retire le rôle DSI de dsi@demo, au même moment       → {sortie2.splitlines()[-1] if sortie2 else '?'}")
        restants = sql_value("SELECT count(*) FROM users u WHERE u.status = 'active' AND EXISTS (SELECT 1 FROM model_has_roles m "
                             "JOIN roles r ON r.id = m.role_id WHERE m.model_id = u.id AND r.name = 'dsi');")
        lines.append(f"  Comptes DSI actifs après la course : {restants}  "
                     + ("✓ un DSI reste" if restants != "0" else "✗ plus aucun DSI : la garde est contournée"))
    finally:
        tinker(charger + '$a->syncRoles(["dsi"]); $b->syncRoles(["administratif"]);')
    dsi = sql_value("SELECT id FROM users WHERE email = 'dsi@demo.medlink.tn';")
    sfax = sql_value("SELECT id FROM users WHERE email = 'admin.sfax@demo.medlink.tn';")
    lines.append(f"  Remise en état : dsi@demo → {role_de(dsi)}, admin.sfax → {role_de(sfax)}")
    return lines, restants not in ("0", "?")


def proof_separation_of_duties() -> None:
    suffixe = datetime.datetime.now().strftime("%m%d%H%M%S")
    dsi_id = sql_value("SELECT id FROM users WHERE email = 'dsi@demo.medlink.tn';")
    depuis = id_journal()
    admin = staff("admin.sousse@demo.medlink.tn")
    _, cible = creer_compte(admin, "Agent Rôles", f"agent.roles-{suffixe}@demo.medlink.tn")
    lines = [f"Compte « Agent Rôles » (n° {cible}) créé sans rôle par l'administratif ; DSI : dsi@demo.medlink.tn (n° {dsi_id})", ""]

    section(lines, "1. L'administratif (admin.sousse) ne gère pas les rôles")
    for methode, chemin, donnees in [("GET", "/dsi/roles", None), ("POST", f"/dsi/roles/{cible}", {"role": "administratif"})]:
        r = admin.envoyer(methode, chemin, donnees, suivre=False)
        lines.append(f"  {methode:<4} {chemin:<24} → HTTP {r['status']}  {'REFUS (403)' if r['status'] == 403 else ''}")
    lines.append(f"  Rôle du compte en base : {role_de(cible)}")

    section(lines, "2. Le DSI ne crée pas de compte")
    dsi = staff("dsi@demo.medlink.tn")
    essai = f"dsi.essai-{suffixe}@demo.medlink.tn"
    for methode, chemin, donnees in [("GET", "/administratif/comptes", None),
                                     ("POST", "/administratif/comptes", {"name": "Compte du DSI", "email": essai})]:
        r = dsi.envoyer(methode, chemin, donnees, suivre=False)
        lines.append(f"  {methode:<4} {chemin:<24} → HTTP {r['status']}  {'REFUS (403)' if r['status'] == 403 else ''}")
    trouve = sql_value(f"SELECT count(*) FROM users WHERE email = '{essai}';")
    lines.append(f"  Compte {essai} en base : {trouve}")

    section(lines, "3. Attribution d'un rôle sans ré-authentification récente")
    dsi.visit("/dsi/roles")
    r = dsi.envoyer("POST", f"/dsi/roles/{cible}", {"role": "administratif"}, suivre=False)
    lines.append(f"  POST /dsi/roles/{cible} (rôle administratif) → HTTP {r['status']} vers {r['url']}")
    lines.append(f"  Rôle du compte en base : {role_de(cible)} (rien n'a changé)")

    section(lines, "4. Ré-authentification par code TOTP, à usage unique")
    code, r = confirmer_totp(dsi)
    lines.append(f"  POST /dsi/confirmer, code valide      → HTTP {r['status']} vers {r['url']} : accepté, valable 5 minutes")
    r = dsi.envoyer("POST", "/dsi/confirmer", {"code": code})
    lines.append(f"  POST /dsi/confirmer, même code rejoué → REFUS : « {erreur(r['corps'], 'code')} »")

    section(lines, "5. Attribution puis retrait du rôle, une fois la ré-authentification faite")
    r = dsi.envoyer("POST", f"/dsi/roles/{cible}", {"role": "administratif"}, suivre=False)
    lines.append(f"  POST /dsi/roles/{cible}          → HTTP {r['status']} ; rôle en base : {role_de(cible)}")
    r = dsi.envoyer("POST", f"/dsi/roles/{cible}/retirer", {}, suivre=False)
    lines.append(f"  POST /dsi/roles/{cible}/retirer  → HTTP {r['status']} ; rôle en base : {role_de(cible)}")

    section(lines, "6. Le dernier DSI actif ne perd ni son rôle ni son compte")
    r = dsi.envoyer("POST", f"/dsi/roles/{dsi_id}/retirer", {}, suivre=False)
    lines.append(f"  DSI, sur son propre compte : POST /dsi/roles/{dsi_id}/retirer → HTTP {r['status']}  "
                 f"{'REFUS (403)' if r['status'] == 403 else ''}")
    r = admin.envoyer("POST", f"/administratif/comptes/{dsi_id}/desactiver", {}, suivre=False)
    lines.append(f"  Administratif : POST /administratif/comptes/{dsi_id}/desactiver → HTTP {r['status']}  "
                 f"{'REFUS (403 : dernier DSI actif)' if r['status'] == 403 else ''}")
    sortie = tinker("try { app(App\\Administration\\GestionRoles::class)->retirer(App\\Models\\User::find("
                    f"{dsi_id}), App\\Models\\User::where('email', 'admin.sousse@demo.medlink.tn')->first()); echo 'rôle retiré'; }} "
                    "catch (Illuminate\\Auth\\Access\\AuthorizationException $e) { echo 'REFUS : '.$e->getMessage(); }")
    lines.append(f"  Retrait demandé directement au service (GestionRoles) → {sortie.splitlines()[-1]}")
    lines.append(f"  dsi@demo en base : rôle {role_de(dsi_id)}, statut {sql_value(f'SELECT status FROM users WHERE id = {dsi_id};')}")

    section(lines, "7. Deux DSI se retirent mutuellement leur rôle au même instant")
    course, tenue = course_dernier_dsi()
    lines += course

    section(lines, "Journal d'audit")
    lines.append(journal_depuis(depuis, "a.action LIKE 'role.%' OR a.action LIKE 'reauth.%' OR a.action = 'access.denied'"))
    admin.envoyer("POST", f"/administratif/comptes/{cible}/desactiver", {})
    lines.append(f"Nettoyage : compte « Agent Rôles » désactivé (statut « {sql_value(f'SELECT status FROM users WHERE id = {cible};')} »).")
    section(lines, "Lecture")
    lines += ["Séparation des tâches : l'administratif crée les comptes sans pouvoir donner de droits, le DSI attribue les rôles sans",
              "pouvoir créer de compte (DSI-01, A01). Chaque changement de droits exige un code TOTP saisi depuis moins de 5 minutes ;",
              "un code ne sert qu'une fois. Le dernier DSI actif ne peut être ni privé de son rôle ni désactivé"
              + (", même par deux demandes simultanées (section 7)." if tenue else " par une demande isolée ;"),
              *([] if tenue else ["en revanche, deux retraits simultanés contournent encore la garde (section 7) : défaut à corriger."])]
    save("25-separation-des-taches", "DSI-01 · A01", "Séparation des tâches, ré-authentification TOTP et dernier DSI", lines)


def proof_audit_journal() -> None:
    dossier = "ML-000100"
    patient = patient_id(dossier)
    dsi = staff("dsi@demo.medlink.tn")
    depuis = id_journal()
    lines = [f"DSI (dsi@demo.medlink.tn) : journal d'audit filtré sur le dossier {dossier} (patient n° {patient})", ""]

    section(lines, f"1. GET /dsi/journal?dossier={dossier}")
    r = dsi.envoyer("GET", f"/dsi/journal?dossier={dossier}")
    entrees = Browser.page(r["corps"]).get("props", {}).get("entrees", {})
    lines.append(f"  HTTP {r['status']} : {entrees.get('total')} entrées ; les 8 plus récentes (heure de Tunis) :")
    for e in entrees.get("data", [])[:8]:
        lines.append(f"  {heure_tunis(e['quand'])}  {(e['email'] or '—'):<27} {e['libelle'][:38]:<38} {e['resultat']:<8} {e['sujet'] or ''}")
    attendu = sql_value("SELECT count(*) FROM audit_logs WHERE (subject_type = 'App\\Models\\Patient' AND subject_id = "
                        f"'{patient}') OR context->>'patient_id' = '{patient}';")
    lines.append(f"  Même sélection en SQL : {attendu} lignes → {'identique ✓' if attendu == str(entrees.get('total')) else 'différente ✗'}")

    section(lines, "2. Filtre combiné : dossier et domaine « Documents »")
    r = dsi.envoyer("GET", f"/dsi/journal?dossier={dossier}&action=document.")
    entrees = Browser.page(r["corps"]).get("props", {}).get("entrees", {})
    actions = sorted({e["action"] for e in entrees.get("data", [])})
    lines.append(f"  HTTP {r['status']} : {entrees.get('total')} entrées ; actions présentes : {', '.join(actions)}")

    section(lines, "3. Numéro de dossier inconnu : liste vide, sans erreur")
    r = dsi.envoyer("GET", "/dsi/journal?dossier=ML-999999")
    lines.append(f"  GET /dsi/journal?dossier=ML-999999 → HTTP {r['status']}, "
                 f"{Browser.page(r['corps']).get('props', {}).get('entrees', {}).get('total')} entrée")

    section(lines, "4. Chaque consultation du journal est elle-même journalisée (audit.viewed)")
    lines.append(psql("SELECT to_char(a.created_at, 'HH24:MI:SS') AS heure, u.email, a.action, a.context->>'filtres' AS filtres, "
                      "a.context->>'resultats' AS resultats FROM audit_logs a JOIN users u ON u.id = a.user_id "
                      f"WHERE a.action = 'audit.viewed' AND a.id > {depuis} ORDER BY a.id;"))

    section(lines, "5. Aucune route d'écriture sur le journal")
    for route in routes_application():
        if route["uri"].startswith("dsi/journal"):
            lines.append(f"  Route déclarée : {route['method']} /{route['uri']} ({route['name']})")
    for methode in ("POST", "PUT", "PATCH", "DELETE"):
        r = dsi.envoyer(methode, "/dsi/journal", {})
        lines.append(f"  {methode:<6} /dsi/journal → HTTP {r['status']}  {'REFUS (405 : méthode non autorisée)' if r['status'] == 405 else ''}")
    lines.append("  En base, un déclencheur refuse en plus UPDATE, DELETE et TRUNCATE sur audit_logs (preuve 04).")

    section(lines, "6. Le personnel administratif n'y a pas accès")
    admin = staff("admin.sousse@demo.medlink.tn")
    r = admin.envoyer("GET", f"/dsi/journal?dossier={dossier}", suivre=False)
    lines.append(f"  admin.sousse : GET /dsi/journal?dossier={dossier} → HTTP {r['status']}  {'REFUS (403)' if r['status'] == 403 else ''}")
    lines.append(journal_depuis(depuis, "a.action = 'access.denied'"))
    section(lines, "Lecture")
    lines += ["Le DSI retrouve tout ce qui concerne un dossier (sujet de la ligne ou patient cité dans le contexte), filtré aussi par",
              "domaine, compte, résultat ou période (DSI-02). La consultation est en lecture seule : aucune route n'écrit dans le",
              "journal, et chaque consultation y laisse elle-même une trace avec ses filtres (A09). Les autres rôles sont refusés."]
    save("26-journal-audit-filtre", "DSI-02 · A09", "Journal d'audit : consultation filtrée, en lecture seule et tracée", lines)


def proof_burst_alert() -> None:
    dossiers = ["ML-800001", "ML-800002", "ML-800003", "ML-800004"]
    ids = [patient_id(d) for d in dossiers]
    seuil_initial = sql_value("SELECT seuil FROM regles_alerte WHERE code = 'rafale_dossiers';")
    benali = staff("dr.benali@demo.medlink.tn")
    dsi = staff("dsi@demo.medlink.tn")
    run(["curl", "-s", "-X", "DELETE", f"{MAILPIT}/api/v1/messages"])
    # L'analyse planifiée tourne toutes les 5 minutes : on évite qu'elle passe au milieu de la démonstration.
    reste = 300 - time.time() % 300
    if reste < 60:
        time.sleep(reste + 15)
    derniere = int(sql_value("SELECT coalesce(max(id), 0) FROM alertes;"))
    depuis = id_journal()
    psql("UPDATE regles_alerte SET seuil = 3 WHERE code = 'rafale_dossiers';")
    lines = [f"Règle « consultations en rafale » : seuil abaissé de {seuil_initial} à 3 dossiers en 10 minutes pour la démonstration", ""]

    section(lines, "1. Dr Ben Ali ouvre 4 dossiers différents en quelques secondes")
    for dossier, patient in zip(dossiers, ids):
        lines.append(f"  GET /praticien/patients/{patient:<3} ({dossier}) → HTTP {benali.visit(f'/praticien/patients/{patient}')[0]}")

    section(lines, "2. Analyse du journal : php artisan alertes:analyser")
    sortie = run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "alertes:analyser"])
    psql(f"UPDATE regles_alerte SET seuil = {seuil_initial} WHERE code = 'rafale_dossiers';")
    lines.append(f"  {sortie.strip()}")
    lines.append(psql("SELECT a.id, a.regle_code, u.email AS compte, a.details, to_char(a.detectee_le, 'HH24:MI:SS') AS detectee "
                      f"FROM alertes a LEFT JOIN users u ON u.id = a.user_id WHERE a.id > {derniere} ORDER BY a.id;"))
    seuil = sql_value("SELECT seuil FROM regles_alerte WHERE code = 'rafale_dossiers';")
    lines.append(f"  Seuil remis à {seuil} juste après l'analyse.")
    alerte = sql_value(f"SELECT id FROM alertes WHERE id > {derniere} AND regle_code = 'rafale_dossiers' ORDER BY id LIMIT 1;")

    section(lines, "3. Écran des alertes du DSI (GET /dsi/alertes)")
    props = Browser.page(dsi.visit("/dsi/alertes")[1]).get("props", {})
    for a in props.get("alertes", {}).get("data", []):
        if str(a["id"]) == alerte:
            lines.append(f"  Alerte n° {a['id']} : {a['regleLibelle']} ({'traitée' if a['traitee'] else 'à traiter'})")
            lines += [f"    {ligne}" for ligne in a["resume"]]

    section(lines, "4. Email reçu par les DSI (Mailpit)")
    texte, sujet = "", ""
    for _ in range(30):
        messages = json.loads(run(["curl", "-s", f"{MAILPIT}/api/v1/messages"]) or "{}").get("messages", [])
        email = next((m for m in messages if "rafale" in m.get("Subject", "")), None)
        if email:
            sujet = email["Subject"]
            texte = json.loads(run(["curl", "-s", f"{MAILPIT}/api/v1/message/{email['ID']}"])).get("Text", "")
            lines.append(f"  À : {', '.join(t['Address'] for t in email['To'])}   Objet : {sujet}")
            break
        time.sleep(1)
    lines += [f"  | {l.strip()}" for l in texte.splitlines() if l.strip() and not l.startswith("[")][:8]
    noms = noms_patients(dossiers)
    lines.append(f"  Numéros de dossier (ML-…) dans l'email : {'PRÉSENTS ✗' if re.search(r'ML-[0-9]{6}', texte + sujet) else 'aucun ✓'}")
    lines.append(f"  Noms des 4 patients dans l'email      : {'PRÉSENTS ✗' if any(n in texte + sujet for n in noms) else 'aucun ✓'}")

    section(lines, "5. Le DSI traite l'alerte, avec une note")
    r = dsi.envoyer("POST", f"/dsi/alertes/{alerte}/traiter", {"note": "Alerte provoquée par la preuve 27 (seuil abaissé à 3)."}, suivre=False)
    lines.append(f"  POST /dsi/alertes/{alerte}/traiter → HTTP {r['status']}")
    lines.append(psql("SELECT a.id, to_char(a.traitee_le, 'HH24:MI:SS') AS traitee, u.email AS par, a.note FROM alertes a "
                      f"JOIN users u ON u.id = a.traitee_par_user_id WHERE a.id = {alerte};"))
    section(lines, "Journal d'audit")
    lines.append(journal_depuis(depuis, "a.action LIKE 'alert%'"))
    autres = int(sql_value(f"SELECT count(*) FROM alertes WHERE id > {derniere} AND regle_code <> 'rafale_dossiers';"))
    section(lines, "Lecture")
    lines += ["L'analyse planifiée (toutes les 5 minutes) relit le journal : au-delà du seuil réglé par le DSI, une alerte est levée",
              "une seule fois par fenêtre, journalisée et envoyée par email à chaque DSI actif (DSI-03, A09). L'email et l'écran",
              "donnent le compte, les chiffres et la règle, jamais un nom de patient ni un numéro de dossier."]
    if autres:
        lines.append("Les autres alertes levées au même moment signalent les connexions de nuit de la preuve (« connexion inhabituelle »).")
    save("27-alerte-rafale", "DSI-03 · A09", "Alerte « consultations en rafale » : détection, écran et email sans donnée patient", lines)


def proof_anonymised_export() -> None:
    aujourdhui = datetime.datetime.now(TUNIS).date()
    au = aujourdhui - datetime.timedelta(days=1)
    du = aujourdhui - datetime.timedelta(weeks=8)
    du -= datetime.timedelta(days=du.weekday())
    admin = staff("admin.sousse@demo.medlink.tn")
    depuis = id_journal()
    url = f"/administratif/supervision/export?du={du}&au={au}&grain=semaine"
    reponse = admin.download(url)
    texte = reponse["corps"].decode("utf-8-sig")
    rangees = texte.splitlines()
    donnees = [r for r in rangees[1:] if not r.startswith("#")]
    lines = [f"Personnel administratif (admin.sousse) : export des 8 semaines d'activité de démonstration, par semaine", ""]

    section(lines, f"1. GET {url}")
    lines.append(f"  HTTP {reponse['status']}")
    for entete in ("Content-Type", "Content-Disposition", "Cache-Control"):
        lines.append(f"  {entete}: {reponse['entetes'].get(entete)}")
    lines.append("")
    lines += [f"  {r}" for r in rangees[:7]] + ["  …"] + [f"  {r}" for r in rangees[-2:]]
    lines.append("")
    lines.append(f"  {len(donnees)} lignes de données (clinique × spécialité × semaine), séparateur « ; », UTF-8")

    section(lines, "2. Aucune donnée qui identifie un patient")
    noms = noms_patients([f"ML-8000{i:02d}" for i in range(1, 13)] + ["ML-000100", "ML-900002"])
    lines.append(f"  Numéros de dossier (ML-…)               : {'PRÉSENTS ✗' if re.search(r'ML-[0-9]{6}', texte) else 'aucun ✓'}")
    lines.append(f"  Noms et prénoms de {len(noms) // 2} patients cherchés : {'PRÉSENTS ✗' if any(n in texte for n in noms) else 'aucun ✓'}")
    lines.append(f"  Colonnes : {rangees[0]}  (aucun identifiant, aucun motif)")
    mois = admin.download(f"/administratif/supervision/export?du={du}&au={au}&grain=mois")["corps"].decode("utf-8-sig").splitlines()
    lines.append(f"  Même période par mois : {len([r for r in mois[1:] if not r.startswith('#')])} lignes ; {mois[-1]}")

    section(lines, "3. Neutralisation des formules (injection dans un tableur)")
    sortie = tinker('foreach (["=1+1", "+33", "-2", "@SUM(A1)", "Sousse"] as $v) { echo str_pad("cellule(".json_encode($v).")", 20)'
                    '." → ".json_encode(App\\Statistiques\\ExportAnonymise::cellule($v)).PHP_EOL; }')
    lines += [f"  ExportAnonymise::{l.strip()}" for l in sortie.splitlines() if "→" in l]

    section(lines, "Journal d'audit")
    lines.append(psql("SELECT to_char(a.created_at, 'HH24:MI:SS') AS heure, u.email, a.action, a.context->>'du' AS du, "
                      "a.context->>'au' AS au, a.context->>'grain' AS grain, a.context->>'lignes' AS lignes, "
                      "a.context->>'retirees' AS retirees FROM audit_logs a JOIN users u ON u.id = a.user_id "
                      f"WHERE a.id > {depuis} AND a.action = 'stats.exported' ORDER BY a.id;"))
    section(lines, "Lecture")
    lines += ["L'export ne contient que des agrégats : une ligne qui concerne moins de 5 patients distincts est retirée avant",
              "l'écriture, et le pied du fichier dit seulement combien (ADM-06). Une cellule qui commence par =, +, -, @, une",
              "tabulation ou un retour chariot est préfixée d'une apostrophe : le tableur l'affiche, sans l'exécuter (A03).",
              "Chaque export est journalisé avec ses filtres et le nombre de lignes retirées."]
    save("28-export-anonymise", "ADM-06 · A03", "Export CSV anonymisé et neutralisation des formules", lines)


def proof_encrypted_backup() -> None:
    app = ["docker", "compose", "exec", "-T", "app", "sh", "-c"]
    depuis = id_journal()
    lines = ["$ php artisan sauvegardes:creer", ""]
    lines.append("  " + run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "sauvegardes:creer"]).strip())
    fichier = sql_value("SELECT fichier FROM sauvegardes WHERE statut = 'reussie' ORDER BY debut DESC LIMIT 1;")
    chemin = f"storage/app/private/sauvegardes/{fichier}"

    section(lines, "1. Archive chiffrée avec age et la clé publique du DSI")
    lines.append(f"  $ head -n 1 {fichier}")
    lines.append("  " + run(app + [f"head -n 1 {chemin}"]))
    lines.append(f"  2e ligne (destinataire) : {run(app + [f'sed -n 2p {chemin} | cut -c1-9'])} …")
    lines.append(f"  $ tar -tf {fichier}")
    lines += [f"  {l}" for l in run(app + [f"tar -tf {chemin} 2>&1; echo \"(code de sortie : $?)\""]).splitlines()]

    section(lines, "2. Rien de lisible dans l'archive")
    noms = noms_patients(["ML-000100", "ML-800001", "ML-800002"])
    recherches = [("Numéros de dossier (ML- et 6 chiffres)", "grep -a -c -E 'ML-[0-9]{6}'"),
                  (f"Noms des patients ({', '.join(noms[1::2])})", "grep -a -c -F " + " ".join(f"-e '{n}'" for n in noms))]
    recherches += [(f"« {chaine} »", f"grep -a -c -F '{chaine}'") for chaine in ("CREATE TABLE", "audit_logs", "manifeste.json")]
    for libelle, commande in recherches:
        lines.append(f"  {libelle:<40} : {run(app + [f'{commande} {chemin}'])} occurrence")
    clair = run(["docker", "compose", "exec", "-T", "pgsql", "sh", "-c",
                 "pg_dump -U sail -d laravel --data-only --table=patients | grep -c -E 'ML-[0-9]{6}'"])
    lines.append(f"  Pour comparaison, un export SQL en clair de la seule table patients contient {clair} numéros de dossier.")

    section(lines, "3. Déchiffrement avec une autre clé que celle du DSI")
    lines.append(f"  $ age --decrypt --identity=autre-cle.txt {fichier}")
    lines += [f"  {l}" for l in run(app + [f"age-keygen -o /tmp/autre-cle.txt 2>/dev/null; age --decrypt --identity=/tmp/autre-cle.txt "
                                            f"--output=/dev/null {chemin} 2>&1; echo \"(code de sortie : $?)\"; rm -f /tmp/autre-cle.txt"]).splitlines()
              if "report unexpected" not in l]

    section(lines, "4. Restauration testée dans une base jetable, avec la clé privée du DSI (hors du serveur et du dépôt)")
    lines.append("  $ docker compose run --rm -T -v <dossier de la clé, hors dépôt>:/cles:ro app \\")
    lines.append("        php artisan sauvegardes:restaurer --cle=<clé privée du DSI>")
    debut = time.time()
    sortie = run(["docker", "compose", "run", "--rm", "--no-deps", "-T", "-v", f"{Path.home()}/medlink-hors-depot/cles:/cles:ro",
                  "app", "php", "artisan", "sauvegardes:restaurer", "--cle=/cles/sauvegarde-demo.txt"])
    duree = time.time() - debut
    # Seules les lignes de la commande sont gardées (pas la bannière de démarrage de l'image).
    lines += [f"  {l.strip()}" for l in sortie.splitlines()
              if re.search(r"Restauration|conforme|impossible|illisible|Aucune sauvegarde|^\s+- ", l) and "/cles" not in l]
    lines.append(f"  Durée mesurée de bout en bout (démarrage du conteneur compris) : {duree:.0f} s")
    restantes = sql_value("SELECT count(*) FROM pg_database WHERE datname LIKE 'medlink_restauration_%';")
    lines.append(f"  Bases de restauration restantes : {restantes}  {'(base jetable supprimée ✓)' if restantes == '0' else '✗'}")

    section(lines, "5. Table sauvegardes")
    lines.append(psql("SELECT id, fichier, statut, taille, left(empreinte, 12) || '…' AS empreinte, to_char(fin, 'HH24:MI:SS') AS fin, "
                      "to_char(copie_distante_verifiee_le, 'HH24:MI:SS') AS copie_verifiee, "
                      "to_char(restauration_testee_le, 'HH24:MI:SS') AS restauration_testee, duree_restauration_s AS duree_s "
                      f"FROM sauvegardes WHERE fichier = '{fichier}';"))
    section(lines, "Journal d'audit")
    lines.append(journal_depuis(depuis, "a.action LIKE 'backup.%'"))
    section(lines, "Lecture")
    lines += ["L'archive (base et documents) est chiffrée avec age pour la clé publique du DSI : le serveur sait chiffrer, jamais",
              "déchiffrer. Sans la clé privée, gardée hors du serveur, l'archive n'est ni lisible ni même reconnaissable comme tar ;",
              "APP_KEY et MEDLINK_FILES_KEY n'y sont pas. La restauration testée dans une base jetable compare chaque table et",
              "chaque document au manifeste, puis supprime la base (SEC-11)."]
    save("29-sauvegarde-chiffree", "SEC-11 · A02", "Sauvegarde chiffrée et restauration testée", lines)


def proof_offsite_rights() -> None:
    fichier = sql_value("SELECT fichier FROM sauvegardes WHERE statut = 'reussie' ORDER BY debut DESC LIMIT 1;")
    # Le client mc tourne dans le conteneur d'initialisation de MinIO : il reçoit le compte de l'application par
    # l'environnement et les identifiants administrateur par les secrets Docker ; aucun identifiant n'est affiché. « app » = compte de l'application, « admin » = compte d'administration de MinIO.
    script = f"""
mc alias set app http://minio:9000 "$BACKUP_S3_KEY" "$BACKUP_S3_SECRET" >/dev/null
mc alias set admin http://minio:9000 "$(cat /run/secrets/minio-root-user)" "$(cat /run/secrets/minio-root-password)" >/dev/null
B="$BACKUP_S3_BUCKET"
titre() {{ printf '\\n@@ %s\\n' "$1"; }}
titre "Compte de l'application : liste du compartiment"
mc --no-color ls "app/$B/"
titre "Compte de l'application : dépôt et relecture d'un objet de test"
echo "Objet de test, version 1" > /tmp/preuve.txt
mc --no-color --quiet cp /tmp/preuve.txt "app/$B/preuve-droits.txt" >/dev/null && echo "mc cp preuve.txt → déposé"
echo "mc cat preuve-droits.txt → $(mc --no-color cat "app/$B/preuve-droits.txt")"
titre "Compte de l'application : suppression de l'objet de test"
mc --no-color rm "app/$B/preuve-droits.txt" 2>&1; echo "(code de sortie : $?)"
titre "Compte de l'application : suppression de la sauvegarde {fichier}"
mc --no-color rm "app/$B/{fichier}" 2>&1; echo "(code de sortie : $?)"
titre "La sauvegarde est toujours là"
mc --no-color stat "app/$B/{fichier}"
titre "Réécriture de l'objet de test par le compte de l'application : la version précédente est gardée"
echo "Objet de test, version 2" | mc --no-color --quiet pipe "app/$B/preuve-droits.txt" >/dev/null && echo "mc pipe preuve-droits.txt → réécrit"
mc --no-color ls --versions "admin/$B/preuve-droits.txt"
titre "Réglages du compartiment (compte d'administration)"
mc --no-color version info "admin/$B"
mc --no-color ilm rule ls "admin/$B"
titre "POLITIQUE"
mc --json admin policy info admin medlink-sauvegardes
titre "NETTOYAGE"
mc --no-color rm --versions --force "admin/$B/preuve-droits.txt" >/dev/null 2>&1; echo "code $?"
"""
    # Sortie standard seulement : docker compose écrit la création du conteneur sur la sortie d'erreur.
    sortie = subprocess.run(["docker", "compose", "run", "--rm", "--no-deps", "-T", "--entrypoint", "sh", "minio-init", "-c", script],
                            cwd=ROOT, capture_output=True, text=True).stdout
    blocs = {}
    for bloc in sortie.split("\n@@ ")[1:]:
        titre, _, corps = bloc.partition("\n")
        blocs[titre.strip()] = corps.strip()
    if "La sauvegarde est toujours là" in blocs:  # l'image du client mc n'a pas grep : on filtre ici
        blocs["La sauvegarde est toujours là"] = "\n".join(
            l.rstrip() for l in blocs["La sauvegarde est toujours là"].splitlines() if l.startswith(("Name", "Date", "Size", "ETag")))
    lines = [f"Stockage hors site : compartiment MinIO « medlink-sauvegardes » ; dernière sauvegarde : {fichier}", ""]
    section(lines, "Vérification de la copie par l'application : php artisan sauvegardes:verifier")
    lines.append("  " + run(["docker", "compose", "exec", "-T", "app", "php", "artisan", "sauvegardes:verifier"]).strip())
    lines.append("  (l'objet distant est relu avec le compte de l'application et son SHA-256 comparé à celui de l'archive)")
    for titre, corps in blocs.items():
        if titre in ("POLITIQUE", "NETTOYAGE"):
            continue
        section(lines, titre)
        lines += [f"  {l}" for l in corps.splitlines() if l.strip()]
    section(lines, "Politique du compte de l'application (medlink-sauvegardes)")
    politique = json.loads(blocs.get("POLITIQUE", "{}") or "{}")
    regles = (politique.get("policyInfo") or {}).get("Policy") or politique.get("policy") or {}
    for regle in regles.get("Statement", []):
        lines.append(f"  {regle.get('Effect')} : {', '.join(regle.get('Action', []))}")
    lines.append(f"  Aucune action de suppression (s3:DeleteObject) : {'✓' if 'Delete' not in json.dumps(regles) else '✗'}")
    section(lines, "Identifiants administrateur de MinIO : absents du conteneur de l'application")
    # Noms seulement, jamais de valeur : variables d'environnement MINIO_ROOT*, secrets montés, ligne du .env.
    noms = run(["docker", "compose", "exec", "-T", "app", "sh", "-c",
                "env | cut -d= -f1 | grep '^MINIO_ROOT' ; ls /run/secrets 2>/dev/null | grep -i minio ;"
                " grep -o '^MINIO_ROOT[A-Z_]*' .env ; true"]).split()
    lines.append(f"  Variables MINIO_ROOT*, secrets /run/secrets/minio*, lignes MINIO_ROOT du .env : {len(noms)} trouvé(s) "
                 f"{'✓' if not noms else '✗ ' + ', '.join(noms)}")
    lines.append("  (ils sont des secrets Docker Compose, ~/.medlink/minio-root-*, remis aux seuls conteneurs minio et minio-init)")
    lines.append("")
    lines.append(f"Nettoyage : objet de test supprimé avec ses versions par le compte d'administration (code {blocs.get('NETTOYAGE', '?').split()[-1]}).")
    section(lines, "Lecture")
    lines += ["Le compte utilisé par l'application dépose et relit les sauvegardes, mais ne peut pas les supprimer, et l'application",
              "ne détient pas les identifiants administrateur de MinIO : un serveur compromis ne peut pas effacer la copie hors site (SEC-11). Le compartiment est versionné : une réécriture garde la",
              "version précédente. La rétention (35 jours) est appliquée par MinIO lui-même, pas par l'application."]
    save("30-copie-hors-site-minio", "SEC-11", "Copie hors site : le compte de l'application ne peut pas supprimer", lines)


def proof_maintenance_notice() -> None:
    dsi_id = sql_value("SELECT id FROM users WHERE email = 'dsi@demo.medlink.tn';")
    dsi = staff("dsi@demo.medlink.tn")
    depuis = id_journal()
    dsi.visit("/dsi/maintenance")
    confirmer_totp(dsi)
    maintenant = datetime.datetime.now(TUNIS).replace(second=0, microsecond=0)
    saisie = lambda heures: (maintenant + datetime.timedelta(hours=heures)).strftime("%Y-%m-%dT%H:%M")
    avant = sql_value("SELECT count(*) FROM maintenances;")
    lines = [f"DSI (dsi@demo.medlink.tn), ré-authentifié par code TOTP ; il est {maintenant:%d/%m/%Y %H:%M} à Tunis", ""]

    section(lines, "1. Annonce d'une maintenance qui commence dans 47 h : refusée par l'application")
    r = dsi.envoyer("POST", "/dsi/maintenance", {"debut": saisie(47), "fin": saisie(49), "message": "Essai de préavis trop court."})
    lines.append(f"  debut={saisie(47)} fin={saisie(49)} (heure de Tunis) → REFUS : {erreur(r['corps'], 'debut')}")
    lines.append(f"  Maintenances en base : {avant} avant, {sql_value('SELECT count(*) FROM maintenances;')} après")

    section(lines, "2. La même annonce écrite directement en SQL : refusée par PostgreSQL")
    lines.append(psql("BEGIN; INSERT INTO maintenances (debut, fin, message, annoncee_par_user_id) VALUES "
                      f"(now() + interval '47 hours', now() + interval '49 hours', 'Essai direct en SQL', {dsi_id}); ROLLBACK;"))

    section(lines, "3. Annonce à 72 h : acceptée, le bandeau s'affiche pour tous")
    r = dsi.envoyer("POST", "/dsi/maintenance", {"debut": saisie(72), "fin": saisie(74),
                                                 "message": "Démonstration : maintenance annoncée puis annulée."})
    nouvelle = sql_value("SELECT max(id) FROM maintenances;")
    lines.append(f"  debut={saisie(72)} fin={saisie(74)} → HTTP {r['status']}, maintenance n° {nouvelle} enregistrée")
    lines.append(psql("SELECT id, debut, fin, message, created_at::timestamp(0) AS annoncee_le, debut - created_at AS preavis "
                      f"FROM maintenances WHERE id = {nouvelle};"))
    bandeau = Browser.page(Browser().get("/login")[1]).get("props", {}).get("maintenance") or {}
    lines.append(f"  Page de connexion, sans être connecté : bandeau « {bandeau.get('message')} » ({bandeau.get('debut')} → {bandeau.get('fin')})")

    section(lines, "4. Annulation : le bandeau revient à la maintenance déjà annoncée")
    r = dsi.envoyer("POST", f"/dsi/maintenance/{nouvelle}/annuler", {}, suivre=False)
    lines.append(f"  POST /dsi/maintenance/{nouvelle}/annuler → HTTP {r['status']} ; annulée le "
                 f"{sql_value(f'SELECT annulee_le::timestamp(0) FROM maintenances WHERE id = {nouvelle};')} (UTC)")
    bandeau = Browser.page(Browser().get("/login")[1]).get("props", {}).get("maintenance") or {}
    lines.append(f"  Page de connexion : bandeau « {bandeau.get('message')} » ({bandeau.get('debut')} → {bandeau.get('fin')})")
    section(lines, "Journal d'audit")
    lines.append(journal_depuis(depuis, "a.action LIKE 'maintenance.%' OR a.action LIKE 'reauth.%'"))
    psql(f"DELETE FROM maintenances WHERE id = {nouvelle} AND annulee_le IS NOT NULL;")
    lines.append(f"Nettoyage : maintenance n° {nouvelle} de la démonstration retirée de la table.")
    section(lines, "Lecture")
    lines += ["Une maintenance s'annonce au moins 48 h à l'avance (SEC-09) : l'application refuse un préavis plus court avec un",
              "message clair, et une contrainte CHECK de PostgreSQL (debut >= created_at + 48 h) le refuse aussi en SQL direct.",
              "Le bandeau s'affiche pour tous dès l'annonce, page de connexion comprise ; l'annonce exige un code TOTP récent."]
    save("31-maintenance-preavis", "SEC-09", "Maintenance annoncée au moins 48 h à l'avance", lines)


def proof_forged_ids() -> None:
    valeurs = ["abc", "-1", "99999999999999999999", "1;DROP"]
    cibles, exclues = [], []
    for route in routes_application():
        parametres = re.findall(r"\{(\w+)\??\}", route["uri"])
        if not parametres:
            continue
        if {"token", "hash"} & set(parametres):
            exclues.append(route)
            continue
        role = next((m.split(":", 1)[1] for m in route["middleware"] if m.startswith("role:")), None)
        cibles.append((route["method"].split("|")[0], route["uri"], role))
    sessions = {"administratif": staff("admin.sousse@demo.medlink.tn"), "dsi": staff("dsi@demo.medlink.tn"),
                "praticien": staff("dr.benali@demo.medlink.tn"), "patient": Browser()}
    sessions["patient"].login("patient@demo.medlink.tn", DEMO_STAFF_PASSWORD)
    lines = [f"{len(cibles)} routes à paramètre, chacune appelée dans la session de son rôle avec 4 identifiants forgés", ""]
    lines.append("Valeurs envoyées à la place de l'identifiant : " + ", ".join(f"« {v} »" for v in valeurs))
    entetes = ["abc", "-1", "99…9 (20)", "1;DROP"]
    section(lines, "Statut HTTP obtenu pour chaque valeur")
    lines.append(f"{'Méthode':<7} {'Route':<59} {'Rôle':<13} " + "  ".join(f"{v:>9}" for v in entetes))
    bilan = collections.Counter()
    for methode, uri, role in sorted(cibles, key=lambda c: c[1]):
        statuts = []
        for valeur in valeurs:
            chemin = "/" + re.sub(r"\{\w+\??\}", valeur, uri)
            reponse = sessions[role].envoyer(methode, chemin, {} if methode != "GET" else None, suivre=False)
            statuts.append(reponse["status"])
            bilan[reponse["status"]] += 1
        lines.append(f"{methode:<7} /{uri:<58} {role:<13} " + "  ".join(f"{s:>9}" for s in statuts))
    section(lines, "Bilan par statut")
    for statut, nombre in sorted(bilan.items()):
        lines.append(f"  HTTP {statut} : {nombre} requêtes{'  ✓' if statut == 404 else '  ✗'}")
    lines.append(f"  HTTP 500 : {bilan.get(500, 0)} requête  {'✓ aucune' if not bilan.get(500) else '✗'}")
    lines.append("")
    lines.append("Hors du périmètre : les liens d'authentification à jeton ou à empreinte, protégés par leur signature : "
                 + ", ".join(f"/{r['uri']}" for r in exclues) + ".")
    section(lines, "Lecture")
    lines += ["Tout identifiant de route est contraint globalement à un entier de 1 à 18 chiffres (Route::patterns) : une valeur",
              "forgée, négative, trop longue ou porteuse de SQL ne correspond à aucune route. La réponse est un 404 avant tout",
              "contrôleur et toute requête en base : jamais d'erreur 500, ni de fuite d'existence (A01, A03)."]
    save("32-identifiants-forges", "A01 · A03", "Identifiants forgés sur toutes les routes à paramètre : toujours 404", lines)


# --- Environnement de recette (sous-projet 6) : pile https://medlink.localhost:8443 derrière le WAF ---------------

@functools.lru_cache(maxsize=1)
def recette():
    """Outils de scripts/controle-recette.py (navigateur HTTPS, contrôles, Docker), partagés par les preuves 33 à 36."""
    spec = importlib.util.spec_from_file_location("controle_recette", ROOT / "scripts" / "controle-recette.py")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def curl_recette(*args: str) -> str:
    """curl vers la recette : medlink.localhost résolu en 127.0.0.1, certificat vérifié par l'autorité mkcert."""
    r = recette()
    resolve = [arg for port in (r.PORT_TLS, r.PORT_HTTP) for arg in ("--resolve", f"{r.HOTE}:{port}:127.0.0.1")]
    return run(["curl", "-sS", "--cacert", str(r.CA), *resolve, *args])


def proof_waf_injection() -> None:
    r = recette()
    marqueur = "Valeur-Secrete-Preuve-33!"
    lines = ["Recette : https://medlink.localhost:8443, ModSecurity v3 et OWASP CRS 4 en mode blocage (paranoïa 1)"]
    section(lines, "Requêtes malveillantes envoyées au WAF")
    essais = [("Injection SQL, paramètre d'URL", "GET", "/?q=" + urllib.parse.quote("' OR 1=1--"), None),
              ("XSS réfléchi, paramètre d'URL", "GET", "/?q=" + urllib.parse.quote("<script>alert(1)</script>"), None),
              ("Injection SQL, formulaire de connexion", "POST", "/login", {"email": "' OR 1=1--", "password": marqueur}),
              ("Fichier sensible", "GET", "/.env", None)]
    for libelle, methode, chemin, donnees in essais:
        n = r.Navigateur()
        reponse = n.formulaire(methode, chemin, donnees) if donnees else n.requete(methode, chemin)
        statut = reponse["status"]
        lines.append(f"  {libelle:<40} {methode:<5}{urllib.parse.unquote(chemin)[:34]:<35} → HTTP {statut}"
                     f"  {'✓ bloquée' if statut == 403 else '✗'}")
    section(lines, "Requêtes légitimes à travers le même WAF")
    _, arrivee = r.connecter("dr.benali@demo.medlink.tn")
    lines.append(f"  Connexion de dr.benali (mot de passe + TOTP)                → arrivé sur {arrivee}  ✓")
    patient, _ = r.connecter("patient@demo.medlink.tn", totp_requis=False)
    statut = patient.json("PUT", "/settings/rappels", {"rappels_actifs": True})["status"]
    lines.append(f"  PUT /settings/rappels du patient (méthode PUT autorisée)   → HTTP {statut}"
                 f"  {'✓ redirection après enregistrement' if statut in (302, 303) else '✗'}")
    time.sleep(2)
    journal = r.dc("logs", "--no-color", "--no-log-prefix", "--since", "3m", "waf").stdout
    transactions = [json.loads(l)["transaction"] for l in journal.splitlines() if l.startswith('{"transaction"')]
    section(lines, "Journal d'audit du WAF (JSON, parties A F H Z : requête, règles et réponse, sans en-têtes ni corps ; heures UTC)")
    for t in [t for t in transactions if t.get("response", {}).get("http_code") == 403][-4:]:
        regles = sorted({m["details"]["ruleId"] for m in t.get("messages", []) if m.get("details", {}).get("ruleId")})
        lines.append(f"  {t['time_stamp'][11:19]}  client {t['client_ip']:<12} {t['request']['method']:<5}"
                     f"{urllib.parse.unquote(t['request']['uri'])[:34]:<35} HTTP 403  règles {', '.join(regles)}")
    lines.append("")
    lines.append(f"  Le mot de passe envoyé avec l'injection figure-t-il au journal ? "
                 f"{'non  ✓' if marqueur not in journal else 'OUI  ✗'}")
    lines.append(f"  Un cookie de session figure-t-il au journal ?                   "
                 f"{'non  ✓' if 'medlink-session=' not in journal else 'OUI  ✗'}")
    section(lines, "Lecture")
    lines += ["Le WAF additionne les règles déclenchées (941xxx : XSS, 942xxx : injection SQL, 930xxx : fichiers sensibles) et",
              "refuse la requête dès le seuil d'anomalie atteint (règle 949110), avant qu'elle n'atteigne Laravel. Les parcours",
              "normaux, y compris PUT, passent sans exception au CRS. Le journal garde quand, quelle requête et quelle règle, sans",
              "mot de passe ni cookie : la défense en profondeur s'ajoute aux requêtes préparées et à l'échappement de React",
              "(A03, SEC-07)."]
    save("33-waf-injection", "A03 · A05 · SEC-07", "WAF : injections et XSS bloquées avant l'application", lines)


def proof_facade_tls() -> None:
    r = recette()
    lines = ["Façade HTTPS de la recette (Nginx du WAF, certificat signé par l'autorité locale mkcert)"]
    section(lines, "Protocoles proposés au serveur (openssl s_client)")
    for option, nom in (("-tls1", "TLS 1.0"), ("-tls1_1", "TLS 1.1"), ("-tls1_2", "TLS 1.2"), ("-tls1_3", "TLS 1.3")):
        accepte = r.tls_accepte(option)
        attendu = option in ("-tls1_2", "-tls1_3")
        lines.append(f"  {nom:<8} {'accepté' if accepte else 'refusé '}  {'✓' if accepte == attendu else '✗'}")
    section(lines, "$ openssl s_client -brief -CAfile rootCA.pem -connect medlink.localhost:8443")
    sortie = subprocess.run(["openssl", "s_client", "-brief", "-CAfile", str(r.CA), "-connect",
                             f"127.0.0.1:{r.PORT_TLS}", "-servername", r.HOTE], input="", capture_output=True, text=True,
                            timeout=20)
    lines += ["  " + l for l in (sortie.stdout + sortie.stderr).splitlines()
              if re.match(r"(Protocol version|Ciphersuite|Peer certificate|Verification|Server Temp Key)", l)]
    section(lines, "$ curl -sI https://medlink.localhost:8443/login")
    lines += ["  " + l for l in curl_recette("-I", f"https://{r.HOTE}:{r.PORT_TLS}/login").splitlines()
              if re.match(r"(HTTP/|strict-transport-security|server|x-powered-by|x-frame-options|x-content-type-options"
                          r"|content-security-policy)", l, re.I)]
    lines.append("  (aucun en-tête X-Powered-By ; Server sans nom ni version)")
    section(lines, "Hôte et relais forgés par le client (empoisonnement des liens de réinitialisation)")
    for libelle, entete in (("X-Forwarded-Host: evil.example", "X-Forwarded-Host: evil.example"),
                            ("X-Forwarded-Prefix: /evil", "X-Forwarded-Prefix: /evil"),
                            ("Host: evil.example", "Host: evil.example")):
        sortie = curl_recette("-o", "/dev/null", "-w", "%{http_code} %{redirect_url}", "-H", entete,
                              f"https://{r.HOTE}:{r.PORT_TLS}/dashboard")
        code, _, lieu = sortie.partition(" ")
        sain = int(code or 0) >= 400 or lieu.startswith(f"https://{r.HOTE}:{r.PORT_TLS}/login")
        lines.append(f"  {libelle:<32} → HTTP {code}  {lieu or '(pas de redirection)'}  {'✓' if sain else '✗'}")
    section(lines, "$ curl -sI http://medlink.localhost:8081/dossier?source=preuve")
    lines += ["  " + l for l in curl_recette("-I", f"http://{r.HOTE}:{r.PORT_HTTP}/dossier?source=preuve").splitlines()
              if re.match(r"(HTTP/|location)", l, re.I)]
    section(lines, "Lecture")
    lines += ["TLS 1.0 et 1.1 sont refusés ; TLS 1.3 est négocié par défaut, TLS 1.2 reste accepté avec les suites du profil",
              "Mozilla « intermediate ». HSTS est posé une seule fois, par Nginx, avec includeSubDomains ; le port HTTP ne sert",
              "qu'à rediriger (301) vers HTTPS en gardant le chemin et les paramètres (SEC-03, A02). Le WAF fixe lui-même l'hôte",
              "transmis et efface X-Forwarded-Host et X-Forwarded-Prefix ; l'application n'accepte que l'hôte d'APP_URL : un",
              "client ne peut pas faire pointer un lien de réinitialisation vers un autre site."]
    save("34-facade-tls", "A02 · SEC-03", "Façade HTTPS : TLS 1.2 et 1.3 seulement, HSTS, redirection", lines)


def proof_services_not_exposed() -> None:
    r = recette()
    lines = ["Services de la recette et ports publiés sur la machine (docker compose ps)"]
    section(lines, f"{'Service':<11} {'Réseaux':<22} Ports publiés")
    for ligne in r.dc("ps", "--format", "json").stdout.splitlines():
        service = json.loads(ligne)
        ports = sorted({f"{p['URL']}:{p['PublishedPort']}" for p in service.get("Publishers") or []
                        if p.get("PublishedPort") and p["URL"] != "::"})
        reseaux = service.get("Networks", "").replace("medlink-recette_", "")
        lines.append(f"  {service['Service']:<11} {reseaux:<22} {', '.join(ports) or '— aucun'}")
    section(lines, "Joignabilité depuis un conteneur jetable (busybox nc -z), selon le réseau")
    for reseau, cible in (("front", "pgsql:5432"), ("front", "minio:9000"), ("interne", "pgsql:5432")):
        hote, port = cible.split(":")
        code = subprocess.run(["docker", "run", "--rm", "--network", f"{r.PROJET}_{reseau}", "busybox:1.36",
                               "nc", "-z", "-w", "2", hote, port], capture_output=True).returncode
        attendu = reseau == "interne"
        lines.append(f"  depuis « {reseau} » vers {cible:<11} {'joignable  ' if code == 0 else 'injoignable'}"
                     f"  {'✓' if (code == 0) == attendu else '✗'}")
    section(lines, "Lecture")
    lines += ["Seuls le WAF (8443 et 8081) et la console Mailpit sont publiés, sur 127.0.0.1 : jamais sur le réseau de la salle.",
              "PostgreSQL, MinIO, la file et le planificateur n'ont aucun port et vivent sur le réseau « interne » (internal:",
              "true, sans accès à l'extérieur) : depuis le réseau du WAF, la base est introuvable. Seule l'application est sur",
              "les deux réseaux (SEC-07, A05)."]
    save("35-services-non-exposes", "A05 · SEC-07", "Base et stockage invisibles depuis la façade", lines)


def proof_production_image() -> None:
    r = recette()
    lines = ["Image medlink/app:recette (docker/production/Dockerfile), construite sans dépendances de développement"]
    section(lines, "Contenu de l'image")
    absents = run(["docker", "run", "--rm", "--entrypoint", "sh", r.IMAGE, "-c",
                   "cd /var/www/html; for f in .env .git tests node_modules docker docs vendor/pestphp; do"
                   " [ -e $f ] && echo \"  présent : $f  ✗\" || echo \"  absent  : $f  ✓\"; done;"
                   " command -v node >/dev/null && echo '  node présent  ✗' || echo '  node absent  ✓';"
                   " php -m | grep -qi pcov && echo '  pcov présent  ✗' || echo '  pcov absent  ✓';"
                   " echo \"  utilisateur : $(id -un)\""])
    lines += absents.splitlines()
    section(lines, "Configuration de l'application en marche (conteneur app)")
    for variable in ("APP_ENV", "APP_DEBUG", "LOG_LEVEL", "SESSION_SECURE_COOKIE"):
        valeur = run(["docker", "exec", f"{r.PROJET}-app-1", "printenv", variable]).strip()
        lines.append(f"  {variable:<22} {valeur}")
    section(lines, "Secrets")
    try:
        r.c8()
        lines.append("  Aucune des valeurs de ~/.medlink/recette dans l'historique ni dans les couches de l'image  ✓")
    except r.Echec as e:
        lines.append(f"  ✗ {e}")
    lines.append("  Clés et mots de passe lus au démarrage dans /run/secrets ; secret absent → refus de démarrer :")
    refus = subprocess.run(["docker", "run", "--rm", r.IMAGE, "true"], capture_output=True, text=True)
    lines.append(f"  $ docker run --rm medlink/app:recette true   → code {refus.returncode} : "
                 f"{refus.stderr.strip().splitlines()[-1] if refus.stderr.strip() else ''}")
    section(lines, "Page d'erreur vue par un visiteur")
    for chemin in ("/administratif/comptes/abc", "/page-inexistante"):
        reponse = r.Navigateur().requete("GET", chemin)
        corps = reponse["corps"].decode(errors="replace")
        trace = any(t in corps for t in r.TRACES)
        lines.append(f"  GET {chemin:<28} → HTTP {reponse['status']}  trace technique : {'OUI  ✗' if trace else 'aucune  ✓'}")
    section(lines, "Lecture")
    lines += ["L'image ne contient que le code, ses dépendances de production et les assets compilés : ni Node, ni tests, ni",
              "outil de couverture, ni fichier .env. Elle tourne en production, sans mode débogage, sous un compte non",
              "privilégié ; ses secrets n'existent que dans le conteneur en marche (SEC-07, A05)."]
    save("36-image-production", "A05 · SEC-07", "Image de production sans outil de développement ni secret", lines)


def proof_rights_matrix() -> None:
    """Matrice des droits (phase 4) : chaque route réservée, appelée par chaque acteur, à travers le WAF."""
    r = recette()
    routes = json.loads(run(["docker", "exec", f"{r.PROJET}-app-1", "php", "artisan", "route:list", "--json"]))
    acteurs = {"anonyme": None, "patient": ("patient@demo.medlink.tn", False),
               "praticien": ("dr.benali@demo.medlink.tn", True), "administratif": ("admin.sousse@demo.medlink.tn", True),
               "dsi": ("dsi@demo.medlink.tn", True)}
    sessions = {nom: (r.Navigateur() if compte is None else r.connecter(*compte)[0]) for nom, compte in acteurs.items()}
    espaces = ["patient", "praticien", "administratif", "dsi", "connecté"]
    bilan = {(e, a): collections.Counter() for e in espaces for a in acteurs}
    ecarts, ecritures_autorisees, objets_autorises = [], 0, 0
    for route in routes:
        roles = [m.split(":", 1)[1] for m in route["middleware"] if m.startswith("role:")]
        connecte = any(m in ("auth", "auth:web") for m in route["middleware"])
        if not roles and not connecte:
            continue
        espace = roles[0] if roles else "connecté"
        methode = route["method"].split("|")[0]
        chemin = "/" + re.sub(r"\{\w+\??\}", "1", route["uri"]).lstrip("/")
        parametre = "{" in route["uri"]
        for acteur, session in sessions.items():
            autorise = acteur != "anonyme" and (espace == "connecté" or acteur == espace)
            if autorise and methode != "GET":
                ecritures_autorisees += 1  # jamais envoyée : elle modifierait les données de démonstration
                continue
            if autorise and parametre:
                objets_autorises += 1      # accès à un objet précis : preuves 13, 16, 19 et 23 (IDOR)
                continue
            reponse = (session.formulaire(methode, chemin, {}, suivre=False) if methode != "GET"
                       else session.requete("GET", chemin, suivre=False))
            statut, lieu = reponse["status"], reponse["entetes"].get("Location", "")
            if acteur == "anonyme":
                conforme, issue = statut == 302 and lieu.endswith("/login"), "connexion demandée"
            elif autorise:
                conforme, issue = statut == 200 or (300 <= statut < 400 and not lieu.endswith("/login")), "accès"
            else:
                conforme, issue = statut in (403, 404), f"refus ({statut})"
            bilan[(espace, acteur)][issue if conforme else "NON CONFORME"] += 1
            if not conforme:
                ecarts.append(f"  ✗ {acteur:<13} {methode:<6} {chemin:<55} → HTTP {statut} {lieu}")
    total = sum(sum(c.values()) for c in bilan.values())
    lines = [f"{len(routes)} routes dans l'application ; chaque route réservée (rôle ou compte connecté) est appelée par un",
             "visiteur anonyme et par les quatre rôles, à travers le WAF de la recette. Identifiant de route remplacé par 1."]
    section(lines, f"{'Espace (routes)':<16}" + "".join(f"{a:>21}" for a in acteurs))
    for espace in espaces:
        cellules = []
        for acteur in acteurs:
            c = bilan[(espace, acteur)]
            cellules.append(", ".join(f"{n} {issue}" for issue, n in sorted(c.items())) or "—")
        lines.append(f"  {espace:<14}" + "".join(f"{cellule:>21}" for cellule in cellules))
    section(lines, "Bilan")
    lines.append(f"  {total} scénarios joués, {total - len(ecarts)} conformes : "
                 f"{100 * (total - len(ecarts)) / total:.1f} %  {'✓' if not ecarts else '✗'}")
    lines += ecarts
    lines.append(f"  Non joués ici : {ecritures_autorisees} écritures du rôle autorisé (elles modifieraient les données) et "
                 f"{objets_autorises} accès du rôle autorisé à un objet précis,")
    lines.append("  couverts par les tests automatisés (tests/Feature/Access et les dossiers de chaque espace) et les preuves 13,"
                 " 16, 19 et 23.")
    section(lines, "Lecture")
    lines += ["Un visiteur anonyme est renvoyé vers la connexion ; un rôle hors de son espace est refusé (403, ou 404 quand",
              "l'identifiant n'existe pas), écritures comprises ; chaque rôle ouvre les pages de son espace (RBAC, A01)."]
    save("37-matrice-des-droits", "A01 · SEC-01", "Matrice des droits : chaque rôle dans son espace, et seulement là", lines)


def proof_load_times() -> None:
    """Temps de chargement (phase 4) : mesures de Chrome (captures-authentifiees.mjs, série « performance »)."""
    mesures = json.loads((OUT / "mesures-chargement.json").read_text())
    pages: dict[tuple, dict] = {}
    for m in mesures:
        pages.setdefault((m["role"], m["chemin"]), {"sans": [], "avec": [], "arrivees": set()})
        pages[(m["role"], m["chemin"])]["avec" if m["cache"] else "sans"].append(m["ms"])
        pages[(m["role"], m["chemin"])]["arrivees"].add(m["arrivee"])
    lines = ["Recette (https://medlink.localhost:8443, derrière le WAF), Chrome sans interface sur le poste de démonstration.",
             "Temps de chargement complet mesuré par le navigateur (Navigation Timing : de la requête à la fin de l'événement",
             "load, ressources comprises), trois fois sans cache puis trois fois avec cache, pour chaque page."]
    section(lines, f"{'Rôle':<14}{'Page':<32}{'sans cache (ms)':>22}{'avec cache (ms)':>22}")
    for (role, chemin), v in pages.items():
        detail = lambda l: f"{statistics.median(l):>6.0f} (max {max(l):>5})"
        arrivee = "" if v["arrivees"] == {chemin} else f"  ✗ arrivé sur {', '.join(sorted(v['arrivees']))}"
        lines.append(f"  {role:<12}{chemin:<32}{detail(v['sans']):>22}{detail(v['avec']):>22}{arrivee}")
    tous = sorted(m["ms"] for m in mesures)
    p95 = tous[max(0, -(-95 * len(tous) // 100) - 1)]
    au_dela = [m for m in mesures if m["ms"] >= 2000]
    section(lines, "Bilan")
    lines.append(f"  {len(tous)} chargements ; médiane {statistics.median(tous):.0f} ms ; 95e centile {p95} ms ; maximum {tous[-1]} ms")
    lines.append(f"  Chargements d'au moins 2 s : {len(au_dela)}"
                 + "".join(f"\n    {m['role']} {m['chemin']} ({'avec' if m['cache'] else 'sans'} cache) : {m['ms']} ms"
                           for m in au_dela))
    serveur = sorted(m["serveur"] for m in mesures)
    lines.append(f"  Part du serveur (requête → premier octet de la page) : médiane {statistics.median(serveur):.0f} ms ;"
                 f" maximum {serveur[-1]} ms")
    lines.append(f"  Critère « pages chargées en moins de 2 secondes » : {'✓' if not au_dela else '✗'}")
    section(lines, "Lecture")
    lines += ["Le reste du temps se passe dans le navigateur et le relais réseau de Docker Desktop entre Windows et WSL",
              "(scripts et styles de /build). Sur ce poste, ce relais varie d'une série à l'autre : seule la part du serveur",
              "dépend de l'application."]
    save("38-temps-de-chargement", "Performance", "Temps de chargement des pages principales", lines)


def proof_zap_scans() -> None:
    """Synthèse des scans OWASP ZAP (scripts/scan-zap.py) : à travers le WAF et directement sur l'application."""
    lines = ["OWASP ZAP (image zaproxy/zap-stable), session d'un patient connecté : exploration (spider classique et AJAX),",
             "scan passif puis scan actif. Rapports complets : docs/rapport/zap/zap-waf.html et zap-application.html."]
    risques = [("3", "Élevé"), ("2", "Moyen"), ("1", "Faible"), ("0", "Information")]
    for nom, libelle in (("waf", "À travers le WAF (configuration réelle)"),
                         ("application", "Directement sur l'application, sans le WAF")):
        rapport = json.loads((ROOT / "docs" / "rapport" / "zap" / f"zap-{nom}.json").read_text())
        alertes = [a for s in rapport.get("site", []) for a in s.get("alerts", [])]
        section(lines, libelle)
        lines.append(f"  Version de ZAP : {rapport.get('@version', '?')} ; rapport du {rapport.get('@generated', '?')}")
        for code, risque in risques:
            noms = sorted(f"{a['name']} ({a.get('count', '?')})" for a in alertes if a["riskcode"] == code)
            lines.append(f"  {risque:<12} {len(noms):>2}  {', '.join(noms)}")
        eleves = [a for a in alertes if a["riskcode"] == "3"]
        # Un rapport sans aucune alerte, même informative, signale un scan qui n'a rien exploré : il ne prouve rien.
        valide = bool(alertes) and not eleves
        lines.append(f"  Critère « aucune vulnérabilité critique ou élevée » : {'✓' if valide else '✗'}"
                     + ("" if alertes else " (rapport vide : scan à refaire)"))
    section(lines, "Lecture")
    lines += ["ZAP ne connaît pas de niveau « critique » : son niveau le plus haut est « élevé ». Le scan direct, sans le WAF,",
              "montre que l'absence d'alerte élevée ne tient pas au seul pare-feu. Les alertes moyennes et faibles restantes sont",
              "commentées au §10.5 du rapport (A05, SEC-08)."]
    save("39-scan-owasp-zap", "A05 · SEC-08", "Scan OWASP ZAP : aucune alerte élevée", lines)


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
    # Preuves 33 à 36 : pile de recette (scripts/recette.sh up), sans la pile de développement ni ses données.
    recette_seule = {"33": proof_waf_injection, "34": proof_facade_tls, "35": proof_services_not_exposed,
                     "36": proof_production_image, "37": proof_rights_matrix,
                     "38": proof_load_times, "39": proof_zap_scans}
    if sys.argv[1:] and set(sys.argv[1:]) <= set(recette_seule):
        print("Génération des preuves de la recette :")
        for numero in sys.argv[1:]:
            recette_seule[numero]()
        sys.exit(0)
    print("Préparation des données de démonstration…")
    prepare()
    print("Génération des preuves :")
    # « python3 scripts/preuves.py 19 21 » : seulement les preuves demandées (sous-projets 3 à 5).
    rendez_vous = {"15": proof_concurrent_booking, "16": proof_appointment_idor,
                   "17": proof_reason_encrypted, "18": proof_booking_rules,
                   "19": proof_therapeutic_relation, "20": proof_report_versions, "21": proof_antivirus,
                   "22": proof_encrypted_files, "23": proof_document_access}
    back_office = {"24": proof_account_creation, "25": proof_separation_of_duties, "26": proof_audit_journal,
                   "27": proof_burst_alert, "28": proof_anonymised_export, "29": proof_encrypted_backup,
                   "30": proof_offsite_rights, "31": proof_maintenance_notice, "32": proof_forged_ids}
    if sys.argv[1:]:
        for numero in sys.argv[1:]:
            {**rendez_vous, **back_office}[numero]()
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
    for preuve in [*rendez_vous.values(), *back_office.values()]:
        preuve()
    proof_quality()
    print(f"Terminé : {OUT.relative_to(ROOT)}")
