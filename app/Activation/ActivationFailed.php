<?php

namespace App\Activation;

use RuntimeException;

/**
 * Échec d'activation. La cause n'est jamais révélée à l'utilisateur (message neutre) ;
 * elle n'est conservée que pour le journal d'audit.
 */
class ActivationFailed extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(__('activation.failed'));
    }
}
