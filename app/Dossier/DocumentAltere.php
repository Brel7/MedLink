<?php

namespace App\Dossier;

use RuntimeException;

/** Le fichier d'un document est absent, indéchiffrable ou ne correspond plus à son empreinte : il n'est jamais servi. */
class DocumentAltere extends RuntimeException {}
