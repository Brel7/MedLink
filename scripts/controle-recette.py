#!/usr/bin/env python3
"""Contrôles automatiques de l'environnement de recette (WAF, HTTPS, base non exposée, image de production).

À lancer depuis WSL, pile de recette démarrée (scripts/recette.sh up) :
    python3 scripts/controle-recette.py                 # tous les contrôles
    python3 scripts/controle-recette.py --seulement C1,F2
Une ligne « ✓ » ou « ✗ » par contrôle ; code de retour 0 si tous ceux demandés passent. Aucune valeur de secret
n'est jamais affichée.
"""
import base64
import gzip
import hashlib
import hmac
import http.client
import http.cookiejar
import io
import json
import re
import socket
import ssl
import struct
import subprocess
import sys
import tarfile
import time
import urllib.error
import urllib.parse
import urllib.request
from datetime import date, timedelta
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
HOTE, PORT_TLS, PORT_HTTP = "medlink.localhost", 8443, 8081
BASE = f"https://{HOTE}:{PORT_TLS}"
SECRETS = Path.home() / ".medlink" / "recette"
CA = SECRETS / "certs" / "rootCA.pem"
PROJET = "medlink-recette"
IMAGE = "medlink/app:recette"
MOT_DE_PASSE = "Demo-MedLink-2026!"
SECRET_TOTP = "JBSWY3DPEHPK3PXP"
FICHIERS_SECRETS = ["app_key", "files_key", "db_password", "s3_secret", "minio-root-user", "minio-root-password",
                    "backup_recipient"]
TRACES = ["Stack trace", "vendor/laravel", "Illuminate\\", "#0 /var/www"]

# Seuls les navigateurs envoient d'eux-mêmes *.localhost vers la machine : ici, le nom est résolu en 127.0.0.1
# sans toucher à /etc/hosts, et le certificat reste vérifié pour medlink.localhost.
_getaddrinfo = socket.getaddrinfo


def _resolution(hote, *args, **kwargs):
    return _getaddrinfo("127.0.0.1" if hote == HOTE else hote, *args, **kwargs)


socket.getaddrinfo = _resolution


class Echec(Exception):
    pass


def verifier(condition: bool, detail: str) -> None:
    if not condition:
        raise Echec(detail)


# --- Outils ------------------------------------------------------------------------------------

def dc(*args: str, verifie: bool = False) -> subprocess.CompletedProcess:
    return subprocess.run(["docker", "compose", "-p", PROJET, "-f", "compose.recette.yaml", *args], cwd=ROOT,
                          capture_output=True, text=True, stdin=subprocess.DEVNULL, check=verifie)


def sql(requete: str) -> str:
    r = dc("exec", "-T", "pgsql", "psql", "-U", "medlink", "-d", "medlink", "-Atc", requete)
    verifier(r.returncode == 0, f"psql : {r.stderr.strip()[:200]}")
    return r.stdout.strip()


def contexte_tls() -> ssl.SSLContext:
    verifier(CA.is_file(), f"autorité de recette absente ({CA})")
    return ssl.create_default_context(cafile=str(CA))


def totp(secret: str) -> str:
    cle = base64.b32decode(secret)
    empreinte = hmac.new(cle, struct.pack(">Q", int(time.time()) // 30), hashlib.sha1).digest()
    decalage = empreinte[-1] & 0x0F
    return f"{(struct.unpack('>I', empreinte[decalage:decalage + 4])[0] & 0x7FFFFFFF) % 1_000_000:06d}"


class SansSuivre(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Navigateur:
    """Client HTTPS avec cookies et jeton CSRF, comme un navigateur."""

    def __init__(self) -> None:
        self.jar = http.cookiejar.CookieJar()
        tls = urllib.request.HTTPSHandler(context=contexte_tls())
        self.suivre = urllib.request.build_opener(tls, urllib.request.HTTPCookieProcessor(self.jar))
        self.direct = urllib.request.build_opener(tls, urllib.request.HTTPCookieProcessor(self.jar), SansSuivre)

    def xsrf(self) -> str:
        return next((urllib.parse.unquote(c.value) for c in self.jar if c.name == "XSRF-TOKEN"), "")

    def requete(self, methode: str, chemin: str, corps: bytes | None = None, entetes: dict | None = None,
                suivre: bool = True) -> dict:
        if methode != "GET" and not self.xsrf():
            self.requete("GET", "/login")
        tous = {"X-XSRF-TOKEN": self.xsrf(), **(entetes or {})}
        req = urllib.request.Request(BASE + chemin, data=corps, method=methode, headers=tous)
        try:
            with (self.suivre if suivre else self.direct).open(req, timeout=60) as r:
                return {"status": r.status, "entetes": r.headers, "corps": r.read(), "url": r.geturl()}
        except urllib.error.HTTPError as e:
            return {"status": e.code, "entetes": e.headers, "corps": e.read(), "url": e.headers.get("Location", "")}

    def formulaire(self, methode: str, chemin: str, donnees: dict, suivre: bool = True) -> dict:
        return self.requete(methode, chemin, urllib.parse.urlencode(donnees).encode(),
                            {"Content-Type": "application/x-www-form-urlencoded"}, suivre)

    def json(self, methode: str, chemin: str, donnees: dict) -> dict:
        """Requête comme Inertia : corps JSON et en-têtes X-Inertia."""
        return self.requete(methode, chemin, json.dumps(donnees).encode(),
                            {"Content-Type": "application/json", "X-Inertia": "true",
                             "X-Requested-With": "XMLHttpRequest", "Accept": "text/html, application/xhtml+xml"},
                            suivre=False)

    def fichier(self, chemin: str, donnees: dict, champ: str, nom: str, contenu: bytes) -> dict:
        limite = f"----recette{int(time.time() * 1000)}"
        corps = b"".join(f'--{limite}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
                         for k, v in donnees.items())
        corps += (f'--{limite}\r\nContent-Disposition: form-data; name="{champ}"; filename="{nom}"\r\n'
                  f"Content-Type: application/pdf\r\n\r\n").encode() + contenu + f"\r\n--{limite}--\r\n".encode()
        return self.requete("POST", chemin, corps, {"Content-Type": f"multipart/form-data; boundary={limite}"},
                            suivre=False)


_derniere_fenetre = 0


def connecter(email: str, totp_requis: bool = True) -> tuple[Navigateur, str]:
    """Connexion complète à travers le WAF ; un code TOTP déjà utilisé est refusé, d'où une fenêtre neuve."""
    global _derniere_fenetre
    if totp_requis and _derniere_fenetre == int(time.time()) // 30:
        time.sleep(31 - time.time() % 30)
    n = Navigateur()
    n.requete("GET", "/login")
    n.formulaire("POST", "/login", {"email": email, "password": MOT_DE_PASSE})
    if totp_requis:
        n.formulaire("POST", "/two-factor-challenge", {"code": totp(SECRET_TOTP)})
        _derniere_fenetre = int(time.time()) // 30
    fin = n.requete("GET", "/dashboard")
    # Une erreur du relais (502) garde l'URL demandée : seul un 200 prouve que la connexion a abouti.
    verifier(fin["status"] == 200, f"{email} : tableau de bord en HTTP {fin['status']}")
    return n, urllib.parse.urlparse(fin["url"]).path


def tls_accepte(option: str) -> bool:
    r = subprocess.run(["openssl", "s_client", "-connect", f"127.0.0.1:{PORT_TLS}", "-servername", HOTE, option],
                       input="", capture_output=True, text=True, timeout=20)
    return r.returncode == 0 and "Cipher is (NONE)" not in r.stdout


def journal_waf() -> str:
    return dc("logs", "--no-color", "--since", "10m", "waf").stdout


def pdf(taille: int) -> bytes:
    """PDF valide d'environ `taille` octets (contenu de remplissage dans un commentaire)."""
    debut = b"%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n"
    fin = b"\ntrailer<</Root 1 0 R>>\n%%EOF\n"
    return debut + b"%" + b"0" * max(0, taille - len(debut) - len(fin) - 2) + b"\n" + fin


# --- Contrôles de la spec (§6) -----------------------------------------------------------------

def c1() -> None:
    with socket.create_connection((HOTE, PORT_TLS), timeout=10) as brut:
        with contexte_tls().wrap_socket(brut, server_hostname=HOTE) as s:
            verifier(s.version() == "TLSv1.3", f"protocole négocié {s.version()}")
    verifier(Navigateur().requete("GET", "/login")["status"] == 200, "page de connexion inaccessible")
    verifier(tls_accepte("-tls1_2"), "TLS 1.2 refusé")
    for option in ("-tls1", "-tls1_1"):
        verifier(not tls_accepte(option), f"{option} accepté")


def c2() -> None:
    conn = http.client.HTTPConnection(HOTE, PORT_HTTP, timeout=10)
    conn.request("GET", "/login?x=1")
    r = conn.getresponse()
    verifier(r.status == 301, f"HTTP {r.status}")
    verifier(r.getheader("Location") == f"{BASE}/login?x=1", f"Location {r.getheader('Location')}")


def c3() -> None:
    for chemin in ("/login", "/page-inexistante"):
        r = Navigateur().requete("GET", chemin)
        for entete in ("Strict-Transport-Security", "X-Frame-Options", "X-Content-Type-Options", "Referrer-Policy"):
            valeurs = r["entetes"].get_all(entete) or []
            verifier(len(valeurs) == 1, f"{chemin} : {len(valeurs)} en-tête(s) {entete} {valeurs}")
        serveur = r["entetes"].get("Server", "")
        verifier(not re.search(r"\d", serveur), f"{chemin} : Server « {serveur} » expose une version")
        verifier(r["entetes"].get("X-Powered-By") is None, f"{chemin} : X-Powered-By présent")


def c4() -> None:
    secret_formulaire = "Valeur-Secrete-Recette-42!"
    for chemin in ("/?q=%27%20OR%201%3D1--", "/?q=%3Cscript%3Ealert(1)%3C/script%3E"):
        r = Navigateur().requete("GET", chemin)
        verifier(r["status"] == 403, f"{chemin} : HTTP {r['status']}")
        verifier(len(r["entetes"].get_all("Strict-Transport-Security") or []) == 1, "refus du WAF sans HSTS")
    r = Navigateur().formulaire("POST", "/login", {"email": "' OR 1=1--", "password": secret_formulaire})
    verifier(r["status"] == 403, f"POST /login injecté : HTTP {r['status']}")
    time.sleep(2)
    journal = journal_waf()
    verifier(re.search(r'"ruleId"\s*:\s*"94[12]\d{3}"', journal) is not None, "aucune règle 941/942 au journal")
    verifier(secret_formulaire not in journal, "le journal du WAF contient le mot de passe envoyé")
    verifier("medlink-session=" not in journal, "le journal du WAF contient un cookie de session")


def c5() -> None:
    publies = set()
    for ligne in dc("ps", "--format", "json").stdout.splitlines():
        service = json.loads(ligne)
        for p in service.get("Publishers") or []:
            if p.get("PublishedPort"):
                publies.add((service["Service"], p["URL"], p["PublishedPort"]))
    publies = {(s, u, p) for s, u, p in publies if u != "::"}
    attendu = {("waf", "127.0.0.1", PORT_TLS), ("waf", "127.0.0.1", PORT_HTTP), ("mailpit", "127.0.0.1", 8026)}
    verifier(publies == attendu, f"ports publiés : {sorted(publies)}")
    r = subprocess.run(["docker", "run", "--rm", "--network", f"{PROJET}_front", "busybox:1.36",
                        "nc", "-z", "-w", "2", "pgsql", "5432"], capture_output=True, text=True)
    verifier(r.returncode != 0, "pgsql joignable depuis le réseau du WAF")


def c10() -> None:
    """Le client ne choisit ni l'hôte des liens produits (réinitialisation de mot de passe), ni l'IP journalisée."""
    for entetes in ({"X-Forwarded-Host": "evil.example"}, {"X-Forwarded-Prefix": "/evil"},
                    {"Host": "evil.example"}, {"Host": "evil.example:8443"}):
        r = Navigateur().requete("GET", "/dashboard", entetes=entetes, suivre=False)
        lieu = r["entetes"].get("Location", "")
        verifier(r["status"] >= 400 or lieu.startswith(BASE + "/login"),
                 f"{entetes} : HTTP {r['status']}, Location « {lieu} »")
    n = Navigateur()
    n.requete("GET", "/login")
    n.requete("POST", "/login", urllib.parse.urlencode({"email": "inconnu.c10@demo.medlink.tn",
                                                          "password": "Mauvais-Mot-De-Passe-1!"}).encode(),
              {"Content-Type": "application/x-www-form-urlencoded", "X-Forwarded-For": "203.0.113.9"}, suivre=False)
    ip = sql("SELECT ip FROM audit_logs WHERE action = 'auth.login_failed' ORDER BY id DESC LIMIT 1;")
    verifier(bool(ip) and ip != "203.0.113.9", f"IP journalisée {ip or 'aucune'} : X-Forwarded-For du client cru")

def c7() -> None:
    for chemin in ("/.env", "/storage/app/private/x", "/vendor/autoload.php", "/.git/config"):
        r = Navigateur().requete("GET", chemin)
        verifier(r["status"] in (403, 404), f"{chemin} : HTTP {r['status']}")
    r = Navigateur().requete("GET", "/administratif/comptes/abc")
    corps = r["corps"].decode(errors="replace")
    verifier(r["status"] == 404, f"identifiant forgé : HTTP {r['status']}")
    verifier(not any(t in corps for t in TRACES), "trace technique dans la page d'erreur")


def c8() -> None:
    r = subprocess.run(["docker", "image", "inspect", IMAGE], capture_output=True, text=True)
    verifier(r.returncode == 0, f"image {IMAGE} absente : la construire avant ce contrôle")
    # Le code de retour n'est pas lu : sous sh, « command -v » d'un outil absent sort en 127, ce qui est attendu.
    r = subprocess.run(["docker", "run", "--rm", "--entrypoint", "sh", IMAGE, "-c",
                        "cd /var/www/html; for f in .env tests node_modules .git; do [ -e $f ] && echo $f; done;"
                        " php -m | grep -i pcov; command -v node"], capture_output=True, text=True,
                       stdin=subprocess.DEVNULL)
    verifier(r.stdout.strip() == "", f"présent dans l'image : {r.stdout.split()}")
    # minio-root-user est un identifiant fixe et documenté (medlink-admin), pas une valeur secrète.
    valeurs = [v for v in ((SECRETS / f).read_text().strip() if (SECRETS / f).is_file() else "" for f in FICHIERS_SECRETS
                           if f != "minio-root-user") if len(v) >= 8]
    verifier(valeurs, "secrets de recette absents")
    historique = subprocess.run(["docker", "history", "--no-trunc", IMAGE], capture_output=True, text=True).stdout
    verifier(not any(v in historique for v in valeurs), "un secret figure dans l'historique de l'image")
    archive = subprocess.run(["docker", "image", "save", IMAGE], capture_output=True).stdout
    with tarfile.open(fileobj=io.BytesIO(archive)) as tar:
        for membre in tar.getmembers():
            if not membre.isfile():
                continue
            donnees = tar.extractfile(membre).read()
            if donnees[:2] == b"\x1f\x8b":
                donnees = gzip.decompress(donnees)
            verifier(not any(v.encode() in donnees for v in valeurs), "un secret figure dans une couche de l'image")


def c9() -> None:
    for email, totp_requis in (("dsi@demo.medlink.tn", True), ("admin.sousse@demo.medlink.tn", True),
                               ("dr.benali@demo.medlink.tn", True), ("patient@demo.medlink.tn", False)):
        _, arrivee = connecter(email, totp_requis)
        verifier(arrivee not in ("/login", "/two-factor-challenge"), f"{email} : arrivé sur {arrivee}")


# --- Points de vigilance du plan (Review Focus) ------------------------------------------------

def f1() -> None:
    connecter("dsi@demo.medlink.tn")
    ip = sql("SELECT ip FROM audit_logs WHERE action = 'auth.login' ORDER BY id DESC LIMIT 1;")
    # Docker Desktop présente le poste par la passerelle du réseau « front » : seule l'adresse du conteneur WAF
    # trahirait des en-têtes X-Forwarded-For ignorés.
    waf = subprocess.run(["docker", "inspect", f"{PROJET}-waf-1", "--format",
                          "{{range .NetworkSettings.Networks}}{{.IPAddress}} {{end}}"],
                         capture_output=True, text=True).stdout.split()
    verifier(bool(waf), "conteneur WAF introuvable")
    verifier(bool(ip), "aucune connexion journalisée")
    verifier(ip not in waf, f"IP journalisée {ip} : celle du WAF, pas celle du poste")


def f2() -> None:
    patient, _ = connecter("patient@demo.medlink.tn", totp_requis=False)
    r = patient.json("PUT", "/settings/rappels", {"rappels_actifs": True})
    verifier(r["status"] in (302, 303), f"PUT /settings/rappels : HTTP {r['status']}")


def f3() -> None:
    praticien, _ = connecter("dr.benali@demo.medlink.tn")
    patient = sql("SELECT id FROM patients WHERE record_number = 'ML-000100';")
    chemin = f"/praticien/patients/{patient}/documents"
    r = praticien.fichier(chemin, {"titre": "Contrôle de recette 9,5 Mo", "type": "resultat"}, "fichier",
                          "controle-recette.pdf", pdf(9_500_000))
    verifier(r["status"] not in (403, 413), f"document de 9,5 Mo : HTTP {r['status']}")
    document = sql("SELECT id FROM documents WHERE patient_id = " + patient + " ORDER BY id DESC LIMIT 1;")
    verifier(bool(document), "document de 9,5 Mo non enregistré")
    r = praticien.formulaire("POST", f"/praticien/documents/{document}/publier", {}, suivre=False)
    verifier(r["status"] in (302, 303), f"publication : HTTP {r['status']}")
    r = praticien.fichier(chemin, {"titre": "Trop gros", "type": "resultat"}, "fichier", "gros.pdf", pdf(13_000_000))
    corps = r["corps"].decode(errors="replace")
    verifier(r["status"] == 413, f"document de 13 Mo : HTTP {r['status']}")
    verifier(not any(t in corps for t in TRACES), "trace technique sur le refus de 13 Mo")


def f4() -> None:
    admin, _ = connecter("admin.sousse@demo.medlink.tn")
    au = date.today()
    r = admin.requete("GET", f"/administratif/supervision/export?du={au - timedelta(days=56)}&au={au}&grain=semaine")
    verifier(r["status"] == 200 and "text/csv" in r["entetes"].get("Content-Type", ""),
             f"export CSV : HTTP {r['status']} {r['entetes'].get('Content-Type')}")
    document = sql("SELECT d.id FROM documents d JOIN patients p ON p.id = d.patient_id "
                   "WHERE p.record_number = 'ML-000100' AND d.publie_le IS NOT NULL AND d.retire_le IS NULL "
                   "ORDER BY d.id DESC LIMIT 1;")
    verifier(bool(document), "aucun document publié pour le patient (lancer F3 d'abord)")
    patient, _ = connecter("patient@demo.medlink.tn", totp_requis=False)
    r = patient.requete("GET", f"/patient/documents/{document}/telecharger")
    verifier(r["status"] == 200 and len(r["corps"]) > 0, f"téléchargement : HTTP {r['status']}")


def f5() -> None:
    r = Navigateur().requete("GET", "/login")
    cookies = [c for c in (r["entetes"].get_all("Set-Cookie") or []) if "session" in c.split("=")[0].lower()]
    verifier(cookies, "aucun cookie de session")
    attributs = cookies[0].lower()
    for attendu in ("secure", "httponly", "samesite=lax"):
        verifier(attendu in attributs, f"cookie de session sans {attendu}")


CONTROLES = {
    "C1": ("HTTPS en TLS 1.3, TLS 1.2 accepté, TLS 1.0 et 1.1 refusés", c1),
    "C2": ("HTTP redirigé vers HTTPS en gardant le chemin", c2),
    "C3": ("HSTS et en-têtes de sécurité une seule fois, serveur sans version, pas de X-Powered-By", c3),
    "C4": ("WAF : injection SQL et XSS bloquées, journal sans le corps", c4),
    "C5": ("Seuls 8443, 8081 et la console Mailpit locale publiés ; base injoignable depuis le WAF", c5),
    "C7": ("Fichiers sensibles introuvables, erreur sans trace", c7),
    "C8": ("Image de production sans outil de développement ni secret", c8),
    "C9": ("Connexion des comptes de démonstration à travers le WAF", c9),
    "C10": ("En-têtes d'hôte et de relais forgés sans effet (liens, IP journalisée)", c10),
    "F1": ("Adresse IP du poste journalisée, pas celle du WAF", f1),
    "F2": ("PUT accepté par le WAF", f2),
    "F3": ("Document de 9,5 Mo accepté, 13 Mo refusé sans trace", f3),
    "F4": ("Export CSV et téléchargement d'un document à travers le WAF", f4),
    "F5": ("Cookie de session Secure, HttpOnly, SameSite=Lax", f5),
}


def main() -> int:
    demandes = list(CONTROLES)
    if "--seulement" in sys.argv:
        demandes = [c.strip().upper() for c in sys.argv[sys.argv.index("--seulement") + 1].split(",")]
    echecs = 0
    for code in demandes:
        libelle, fonction = CONTROLES[code]
        try:
            fonction()
            print(f"✓ {code} {libelle}")
        except Exception as e:  # noqa: BLE001 — chaque contrôle rapporte son échec sans arrêter les autres
            echecs += 1
            detail = str(e) if isinstance(e, Echec) else f"{type(e).__name__}: {e}"
            print(f"✗ {code} {libelle} : {detail[:300]}")
    print(f"{len(demandes) - echecs}/{len(demandes)} contrôle(s) réussi(s)")
    return 1 if echecs else 0


if __name__ == "__main__":
    sys.exit(main())
