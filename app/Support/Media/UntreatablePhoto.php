<?php

namespace App\Support\Media;

use RuntimeException;

/**
 * The photo cannot be cut without risking damage to the product: nothing is produced and the photo stays as it is.
 */
class UntreatablePhoto extends RuntimeException
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(public readonly array $reasons, public readonly bool $busyBackground = false)
    {
        parent::__construct('Photo non traitable automatiquement sans risque pour le produit : '.implode(' ', $reasons));
    }
}
