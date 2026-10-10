<?php

namespace App\Dossier;

use RuntimeException;

/** L'antivirus n'a pas répondu, ou pas de façon lisible : le dépôt est refusé (pas de fichier non analysé). */
class AntivirusIndisponible extends RuntimeException {}
