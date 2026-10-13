#!/usr/bin/env python3
"""
Scan OWASP ZAP de la recette (phase 4, critère « zéro vulnérabilité critique ou élevée au scan final »).

Deux scans, avec la même session de patient connecté et les mêmes pages de départ :
  - « waf » : à travers le WAF, comme un visiteur (configuration réelle) ;
  - « application » : directement sur l'application, sans le WAF, pour vérifier que l'absence d'alerte élevée ne
    tient pas seulement au WAF.
Chaque scan enchaîne exploration (spider classique puis spider AJAX, l'interface étant en React), scan passif et
scan actif, puis écrit ses rapports HTML et JSON dans docs/rapport/zap/.

Usage (WSL, racine du dépôt, recette démarrée) : python3 scripts/scan-zap.py [waf|application ...]
"""

import importlib.util
import json
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
SORTIE = ROOT / "docs" / "rapport" / "zap"
IMAGE_ZAP = "zaproxy/zap-stable"

spec = importlib.util.spec_from_file_location("controle_recette", ROOT / "scripts" / "controle-recette.py")
recette = importlib.util.module_from_spec(spec)
spec.loader.exec_module(recette)

CIBLE = f"https://{recette.HOTE}:{recette.PORT_TLS}"
# Pages du patient et pages publiques : points de départ de l'exploration.
DEPART = ["/", "/login", "/activation", "/forgot-password", "/confidentialite", "/dashboard", "/notifications",
          "/patient", "/patient/documents", "/patient/rendez-vous", "/patient/rendez-vous/nouveau",
          "/settings/profile", "/settings/security", "/settings/appearance"]
# Jamais attaquées : elles fermeraient la session du scan ou désactiveraient le second facteur.
EXCLUES = [r".*/logout.*", r".*/user/two-factor-authentication.*", r".*/user/confirmed-two-factor-authentication.*"]


def ip_conteneur(service: str) -> str:
    return subprocess.run(["docker", "inspect", f"{recette.PROJET}-{service}-1", "--format",
                           '{{(index .NetworkSettings.Networks "' + recette.PROJET + '_front").IPAddress}}'],
                          capture_output=True, text=True, check=True).stdout.strip()


def session_patient() -> str:
    """En-tête Cookie d'un patient connecté à travers le WAF (aucune valeur n'est affichée)."""
    navigateur, arrivee = recette.connecter("patient@demo.medlink.tn", totp_requis=False)
    if arrivee in ("/login", "/two-factor-challenge"):
        sys.exit("connexion du patient impossible")
    return "; ".join(f"{c.name}={c.value}" for c in navigateur.jar)


def plan(nom: str, cookie: str) -> dict:
    contexte = "medlink"
    return {
        "env": {
            "contexts": [{"name": contexte, "urls": [CIBLE + chemin for chemin in DEPART],
                          "includePaths": [CIBLE + ".*"], "excludePaths": EXCLUES}],
            "parameters": {"failOnError": False, "progressToStdout": True},
        },
        "jobs": [
            {"type": "replacer", "rules": [{"description": "session du patient", "url": "", "matchType": "req_header",
                                            "matchString": "Cookie", "matchRegex": False,
                                            "replacementString": cookie}]},
            {"type": "spider", "parameters": {"context": contexte, "maxDuration": 3}},
            {"type": "spiderAjax", "parameters": {"context": contexte, "maxDuration": 4,
                                                  "browserId": "firefox-headless"}},
            {"type": "passiveScan-wait", "parameters": {"maxDuration": 5}},
            {"type": "activeScan", "parameters": {"context": contexte, "maxScanDurationInMins": 25,
                                                  "maxRuleDurationInMins": 3, "threadPerHost": 4}},
            {"type": "report", "parameters": {"template": "traditional-html", "reportDir": "/zap/wrk",
                                              "reportFile": f"zap-{nom}.html",
                                              "reportTitle": f"MedLink — scan OWASP ZAP ({nom})"}},
            {"type": "report", "parameters": {"template": "traditional-json", "reportDir": "/zap/wrk",
                                              "reportFile": f"zap-{nom}.json"}},
        ],
    }


def scanner(nom: str) -> None:
    # Le nom medlink.localhost désigne, dans le conteneur ZAP, soit le WAF, soit directement l'application.
    ip = ip_conteneur("waf" if nom == "waf" else "app")
    fichier = SORTIE / f".plan-{nom}.yaml"
    fichier.write_text(json.dumps(plan(nom, session_patient()), ensure_ascii=False, indent=1))  # JSON ⊂ YAML
    print(f"Scan « {nom} » : {CIBLE} → {ip}", flush=True)
    for ancien in (SORTIE / f"zap-{nom}.json", SORTIE / f"zap-{nom}.html"):
        ancien.unlink(missing_ok=True)  # un scan raté ne doit pas laisser lire le rapport précédent
    try:
        execution = subprocess.run(["docker", "run", "--rm", "--network", f"{recette.PROJET}_front",
                        "--add-host", f"{recette.HOTE}:{ip}", "-v", f"{SORTIE}:/zap/wrk:rw", IMAGE_ZAP,
                        "zap.sh", "-cmd", "-autorun", f"/zap/wrk/{fichier.name}"], stdin=subprocess.DEVNULL,
                       check=False)
    finally:
        fichier.unlink(missing_ok=True)  # contient le cookie de session
    if execution.returncode != 0 or not (SORTIE / f"zap-{nom}.json").exists():
        sys.exit(f"scan « {nom} » en échec (code {execution.returncode}) : aucun rapport")
    resumer(nom)


def resumer(nom: str) -> None:
    rapport = json.loads((SORTIE / f"zap-{nom}.json").read_text())
    par_risque: dict[str, list[str]] = {}
    for site in rapport.get("site", []):
        for alerte in site.get("alerts", []):
            par_risque.setdefault(alerte["riskdesc"].split(" ")[0], []).append(
                f"{alerte['name']} ({alerte.get('count', '?')} occurrence(s))")
    print(f"Résumé « {nom} » :")
    for risque in ("High", "Medium", "Low", "Informational"):
        print(f"  {risque:<14} {len(par_risque.get(risque, []))}")
        for ligne in sorted(par_risque.get(risque, [])):
            print(f"      - {ligne}")


if __name__ == "__main__":
    SORTIE.mkdir(parents=True, exist_ok=True)
    for nom in sys.argv[1:] or ["waf", "application"]:
        scanner(nom)
