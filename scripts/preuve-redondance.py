#!/usr/bin/env python3
"""Preuve de la redondance applicative : une panne d'un serveur ne doit interrompre aucune requête.

À lancer depuis WSL, pile de recette démarrée (scripts/recette.sh up) :
    python3 scripts/preuve-redondance.py                  # panne brutale du serveur app2
    python3 scripts/preuve-redondance.py --serveur app    # panne de l'autre serveur
    python3 scripts/preuve-redondance.py --requetes 200

Le script interroge la façade en continu, tue un serveur au tiers du parcours, le relance aux deux tiers, puis
compte les réponses. Code de retour 0 seulement si aucune requête n'a échoué. Le journal du WAF indique quel
serveur a répondu à chaque requête, ce qui montre la répartition avant la panne et le report après.
"""
import argparse
import re
import socket
import ssl
import subprocess
import sys
import time
import urllib.error
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
HOTE, PORT_TLS = "medlink.localhost", 8443
BASE = f"https://{HOTE}:{PORT_TLS}"
CA = Path.home() / ".medlink" / "recette" / "certs" / "rootCA.pem"
COMPOSE = ["docker", "compose", "-f", str(ROOT / "compose.recette.yaml")]

# Seuls les navigateurs envoient d'eux-mêmes *.localhost vers la machine (voir controle-recette.py).
_getaddrinfo = socket.getaddrinfo
socket.getaddrinfo = lambda h, *a, **k: _getaddrinfo("127.0.0.1" if h == HOTE else h, *a, **k)


def compose(*arguments: str) -> str:
    return subprocess.run(COMPOSE + list(arguments), capture_output=True, text=True).stdout.strip()


def requete(contexte: ssl.SSLContext) -> tuple[int, float]:
    """Renvoie le code HTTP et la durée en millisecondes. Le code 0 signale une requête perdue."""
    debut = time.monotonic()
    try:
        with urllib.request.urlopen(f"{BASE}/", context=contexte, timeout=15) as reponse:
            reponse.read(2048)
            code = reponse.status
    except urllib.error.HTTPError as erreur:
        code = erreur.code
    except Exception:
        code = 0
    return code, (time.monotonic() - debut) * 1000


def main() -> int:
    analyseur = argparse.ArgumentParser(description="Preuve de redondance applicative")
    analyseur.add_argument("--serveur", default="app2", choices=["app", "app2"], help="serveur à faire tomber")
    analyseur.add_argument("--requetes", type=int, default=150, help="nombre de requêtes du parcours")
    options = analyseur.parse_args()

    if not CA.is_file():
        print(f"✗ autorité de recette absente ({CA}) : lancez scripts/recette.sh init")
        return 1

    actifs = compose("ps", "--services", "--status", "running").split()
    for service in ("waf", "app", "app2"):
        if service not in actifs:
            print(f"✗ le service {service} ne tourne pas : lancez scripts/recette.sh up")
            return 1
    print(f"✓ façade et deux serveurs applicatifs en marche : {', '.join(sorted(actifs))}")

    contexte = ssl.create_default_context(cafile=str(CA))
    code, _ = requete(contexte)
    if code != 200:
        print(f"✗ la façade ne répond pas normalement avant l'essai (HTTP {code})")
        return 1

    depart = time.strftime("%Y-%m-%dT%H:%M:%S")
    panne, reprise = options.requetes // 3, 2 * options.requetes // 3
    resultats: list[tuple[int, float]] = []

    for numero in range(options.requetes):
        if numero == panne:
            compose("kill", "-s", "SIGKILL", options.serveur)
            print(f"  → panne brutale de {options.serveur} à la requête {numero}")
        if numero == reprise:
            compose("start", options.serveur)
            print(f"  → redémarrage de {options.serveur} à la requête {numero}")
        resultats.append(requete(contexte))

    echecs = [(n, c, d) for n, (c, d) in enumerate(resultats) if c != 200]
    durees = sorted(d for _, d in resultats)
    apres = [d for (c, d) in resultats[panne:panne + 5]]

    print()
    print(f"requêtes émises        : {len(resultats)}")
    print(f"réponses HTTP 200      : {len(resultats) - len(echecs)}")
    print(f"requêtes en échec      : {len(echecs)}")
    print(f"durée médiane          : {durees[len(durees) // 2]:.0f} ms")
    print(f"durée maximale         : {durees[-1]:.0f} ms")
    print(f"pire requête après la panne : {max(apres):.0f} ms")

    journal = compose("logs", "waf", "--since", depart, "--no-log-prefix")
    servis = re.findall(r"servi_par=([0-9.]+):8443", journal)
    if servis:
        print()
        print("serveurs ayant répondu, d'après le journal du WAF :")
        for adresse in sorted(set(servis)):
            print(f"  {adresse:<16} {servis.count(adresse)} requêtes")

    print()
    if echecs:
        for numero, code, duree in echecs[:5]:
            print(f"✗ requête {numero} : HTTP {code or 'perdue'} en {duree:.0f} ms")
        print(f"✗ redondance non démontrée : {len(echecs)} requête(s) perdue(s) pendant la panne")
        return 1

    print(f"✓ redondance démontrée : {len(resultats)} requêtes servies sans interruption pendant la panne "
          f"de {options.serveur}, puis après son retour")
    return 0


if __name__ == "__main__":
    sys.exit(main())
