<?php

namespace App\Dossier;

use RuntimeException;

/** Le disque des documents refuse une écriture (plein, droits) : rien n'est enregistré comme s'il avait réussi. */
class StockageIndisponible extends RuntimeException {}
